<?php

namespace App\Services;

use App\Http\Requests\ProsesPenghapusanRequest;
use App\Models\Dokumen;
use App\Models\ItemPenghapusan;
use App\Models\Pengajuan;
use App\Models\PenempatanAset;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PenghapusanEksekusiService
{
    public function __construct(
        private readonly PengajuanStatusService $statusService
    ) {}

    /**
     * Eksekusi tindak lanjut fakultas (Dihapus / Diperbaiki / Disimpan di Gudang / Dilelang)
     * untuk pengajuan pengembalian atau penghapusan aset.
     */
    public function eksekusi(ProsesPenghapusanRequest $request, Pengajuan $pengajuan, User $user): string
    {
        return DB::transaction(function () use ($request, $pengajuan, $user) {
            $tanggal = Carbon::parse($request->tanggal_penghapusan);

            $tindakLanjut = $request->input('tindak_lanjut_fakultas');
            $jalurInput = $request->input('jalur_penghapusan');

            // Tentukan tindak lanjut efektif (kompatibel penuh dengan request legacy tanpa tindak_lanjut_fakultas)
            if (empty($tindakLanjut)) {
                $tindakLanjut = in_array($jalurInput, ['penjualan_lelang', 'penjualan', 'dilelang'], true)
                    ? ItemPenghapusan::TINDAK_LANJUT_DILELANG
                    : ItemPenghapusan::TINDAK_LANJUT_DIHAPUS;
            }

            $jalur = $jalurInput ?: match ($tindakLanjut) {
                ItemPenghapusan::TINDAK_LANJUT_DILELANG => 'penjualan_lelang',
                ItemPenghapusan::TINDAK_LANJUT_DIPERBAIKI => 'diperbaiki',
                ItemPenghapusan::TINDAK_LANJUT_DISIMPAN_GUDANG => 'disimpan_gudang',
                default => 'pemusnahan',
            };

            $pihakPenerima = in_array($jalur, ['sharing_internal', 'hibah_luar', 'hibah'], true)
                ? $request->pihak_penerima
                : null;

            $hargaLelang = null;
            if ($tindakLanjut === ItemPenghapusan::TINDAK_LANJUT_DILELANG || in_array($jalur, ['penjualan_lelang', 'penjualan'], true)) {
                if ($request->filled('harga_lelang')) {
                    $hargaLelang = (float) $request->input('harga_lelang');
                } elseif ($request->filled('nilai_taksiran')) {
                    $hargaLelang = (float) $request->input('nilai_taksiran');
                }
            }

            $nilaiPenjualan = $request->filled('nilai_taksiran')
                ? (float) $request->input('nilai_taksiran')
                : $hargaLelang;

            $catatanBagian = [];
            if ($request->filled('catatan_tim_peneliti')) {
                $catatanBagian[] = "Kajian Tim Peneliti: {$request->catatan_tim_peneliti}";
            }
            if ($request->filled('catatan_tim_penilai')) {
                $catatanBagian[] = "Tim Penilai Rektorat: {$request->catatan_tim_penilai}";
            }
            if ($request->filled('catatan_tindak_lanjut')) {
                $catatanBagian[] = "Catatan Fakultas: {$request->catatan_tindak_lanjut}";
            }
            if ($request->filled('nomor_persetujuan_rektor')) {
                $catatanBagian[] = "SK/Persetujuan: {$request->nomor_persetujuan_rektor}";
            }
            $catatanPenilai = $catatanBagian !== [] ? implode("\n", $catatanBagian) : null;

            $pengajuan->load(['itemPenghapusan.aset']);

            foreach ($pengajuan->itemPenghapusan as $item) {
                $item->update([
                    'jalur_penghapusan' => $jalur,
                    'tindak_lanjut_fakultas' => $tindakLanjut,
                    'tanggal_penghapusan' => $tanggal,
                    'pihak_penerima' => $pihakPenerima,
                    'catatan_tim_penilai' => $catatanPenilai,
                    'nilai_penjualan' => $nilaiPenjualan,
                    'harga_lelang' => $hargaLelang,
                ]);

                if (! $item->aset) {
                    continue;
                }

                if ($tindakLanjut === ItemPenghapusan::TINDAK_LANJUT_DIPERBAIKI) {
                    $item->aset->update(['status_aset' => 'dalam_perbaikan']);
                } elseif ($tindakLanjut === ItemPenghapusan::TINDAK_LANJUT_DISIMPAN_GUDANG) {
                    $item->aset->update(['status_aset' => 'disimpan_gudang']);
                    PenempatanAset::where('id_aset', $item->id_aset)
                        ->whereNull('tanggal_selesai')
                        ->update([
                            'tanggal_selesai' => $tanggal,
                            'keterangan' => "Dikembalikan ke Fakultas dan disimpan di gudang ({$pengajuan->nomor_pengajuan})",
                        ]);
                } else {
                    // Dihapus atau Dilelang
                    $dataUpdateAset = ['status_aset' => 'dihapus'];
                    if (! in_array($jalur, ['sharing_internal', 'hibah_luar', 'hibah'], true)) {
                        $dataUpdateAset['kondisi'] = 'rusak_berat';
                    }
                    $item->aset->update($dataUpdateAset);

                    PenempatanAset::where('id_aset', $item->id_aset)
                        ->whereNull('tanggal_selesai')
                        ->update([
                            'tanggal_selesai' => $tanggal,
                            'keterangan' => "Tindak lanjut fakultas ({$tindakLanjut}) via {$jalur} berdasarkan usulan {$pengajuan->nomor_pengajuan}",
                        ]);
                }
            }

            if ($request->hasFile('dokumen_sk')) {
                $file = $request->file('dokumen_sk');
                if ($file->isValid()) {
                    $namaAsli = $file->getClientOriginalName();
                    $namaSimpan = Str::uuid() . '.' . $file->getClientOriginalExtension();
                    $path = $file->storeAs("dokumen/penghapusan/{$pengajuan->id_pengajuan}", $namaSimpan, 'public');

                    Dokumen::create([
                        'id_pengajuan' => $pengajuan->id_pengajuan,
                        'id_pengunggah' => $user->id_pengguna,
                        'nama_file' => $namaAsli,
                        'path_file' => $path,
                        'jenis_dokumen' => 'surat_persetujuan',
                        'tanggal_unggah' => now(),
                    ]);
                }
            }

            $labelTindakLanjut = ItemPenghapusan::DAFTAR_TINDAK_LANJUT[$tindakLanjut] ?? ucfirst($tindakLanjut);
            $catatanSelesai = "Tindak lanjut fakultas selesai dieksekusi: {$labelTindakLanjut}.";
            if ($pihakPenerima) {
                $catatanSelesai .= " Penerima: {$pihakPenerima}.";
            }
            if ($hargaLelang !== null) {
                $catatanSelesai .= ' Harga lelang: Rp ' . number_format($hargaLelang, 0, ',', '.') . '.';
            }

            $this->statusService->ubahStatus(
                $pengajuan,
                'selesai',
                $user->id_pengguna,
                $catatanSelesai
            );

            ActivityLogger::record(
                'eksekusi_penghapusan',
                'pengajuan',
                $pengajuan->id_pengajuan,
                "Eksekusi tindak lanjut {$labelTindakLanjut} untuk pengajuan {$pengajuan->nomor_pengajuan}",
                $user->id_pengguna
            );

            return $labelTindakLanjut;
        });
    }
}
