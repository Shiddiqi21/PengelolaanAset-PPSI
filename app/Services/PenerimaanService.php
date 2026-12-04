<?php

namespace App\Services;

use App\Http\Requests\StorePenerimaanRequest;
use App\Models\Aset;
use App\Models\Dokumen;
use App\Models\ItemPenerimaan;
use App\Models\PenerimaanAset;
use App\Models\Pengajuan;
use App\Models\PenempatanAset;
use App\Models\Ruangan;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PenerimaanService
{
    public function __construct(
        private readonly PengajuanStatusService $statusService
    ) {}

    /**
     * Simpan penerimaan barang (jalur Pengadaan pembelian maupun jalur Hibah langsung tanpa pengajuan).
     */
    public function simpan(StorePenerimaanRequest $request, User $user): PenerimaanAset
    {
        return DB::transaction(function () use ($request, $user) {
            $metode = (string) $request->input('metode_perolehan', PenerimaanAset::METODE_KUITANSI);
            $isHibah = $metode === PenerimaanAset::METODE_HIBAH;
            $pakaiPengajuan = ! $isHibah || $request->filled('id_pengajuan');

            $pengajuan = null;
            if ($pakaiPengajuan) {
                $pengajuan = Pengajuan::with('itemPengadaan')->lockForUpdate()->findOrFail($request->id_pengajuan);

                if (! in_array($pengajuan->status, array_merge(DisposisiPengajuanService::STATUS_SIAP_EKSEKUSI, ['diproses']), true)) {
                    abort(422, 'Pengajuan belum didisposisikan oleh Kasi Aset & Keuangan atau tidak sedang dalam proses penerimaan.');
                }
            }

            $idDokumenBukti = $this->simpanDokumenBukti(
                $request->file('dokumen_bukti'),
                $pengajuan?->id_pengajuan,
                $user,
                $isHibah
            );

            $penerimaan = PenerimaanAset::create([
                'id_pengajuan' => $pengajuan?->id_pengajuan,
                'id_vendor' => $request->filled('id_vendor') ? $request->id_vendor : null,
                'id_verifikator' => $user->id_pengguna,
                'metode_perolehan' => $metode,
                'asal_hibah' => $isHibah ? $request->input('asal_hibah') : null,
                'tanggal_terima' => $request->tanggal_terima,
                'nomor_nota' => $request->nomor_nota,
                'catatan' => $request->catatan,
                'id_dokumen_bukti' => $idDokumenBukti,
            ]);

            $registrasiAset = $request->boolean('registrasi_aset', true);
            $idRuangan = $request->id_ruangan;
            $idPenggunaPj = $request->id_pengguna_pj;

            if ($pengajuan) {
                if (empty($idRuangan) && preg_match('/^Lokasi Penempatan:\s*([^\s-]+)/m', (string) $pengajuan->keterangan, $mRuang)) {
                    $idRuangan = Ruangan::where('nomor_ruangan', trim($mRuang[1]))->value('id_ruangan');
                }
                if (empty($idPenggunaPj)) {
                    $idPenggunaPj = $pengajuan->id_pemohon;
                }
            }

            $tahunTerima = (int) date('Y', strtotime((string) $request->tanggal_terima));
            $prefix = "FTI-{$tahunTerima}-";
            $lastNumber = $this->ambilUrutanKodeAsetTerakhir($prefix);

            if ($isHibah && ! $pengajuan) {
                $this->prosesItemHibah(
                    $request->input('items', []),
                    $penerimaan,
                    $registrasiAset,
                    $idRuangan,
                    $idPenggunaPj,
                    $tahunTerima,
                    $prefix,
                    $lastNumber
                );

                ActivityLogger::record(
                    'verifikasi_penerimaan_hibah',
                    'penerimaan_aset',
                    $penerimaan->id_penerimaan,
                    "Mencatat penerimaan hibah nota/surat {$penerimaan->nomor_nota} dari {$penerimaan->asal_hibah}",
                    $user->id_pengguna
                );

                return $penerimaan;
            }

            $adaKekurangan = $this->prosesItemPengadaan(
                $request->input('items', []),
                $pengajuan,
                $penerimaan,
                $registrasiAset,
                $idRuangan,
                $idPenggunaPj,
                $tahunTerima,
                $prefix,
                $lastNumber,
                $isHibah
            );

            $semuaTerpenuhi = true;
            foreach ($pengajuan->itemPengadaan as $item) {
                $totalDiterimaSesuai = ItemPenerimaan::where('id_item_pengadaan', $item->id_item_pengadaan)
                    ->where('hasil_verifikasi', 'sesuai')
                    ->sum('jumlah_diterima');

                if ($totalDiterimaSesuai < $item->jumlah) {
                    $semuaTerpenuhi = false;
                    break;
                }
            }

            if ($isHibah || ($semuaTerpenuhi && ! $adaKekurangan)) {
                $catatanProses = $isHibah
                    ? "Barang hibah dari {$penerimaan->asal_hibah} telah diterima untuk pengajuan {$pengajuan->nomor_pengajuan}. Menunggu serah terima & unggah bukti scan BAST bertanda tangan."
                    : 'Seluruh barang telah diterima dan diverifikasi lengkap. Menunggu serah terima fisik & unggah bukti scan BAST bertanda tangan.';

                $this->statusService->ubahStatus(
                    $pengajuan,
                    'diproses',
                    $user->id_pengguna,
                    $catatanProses
                );
            } else {
                $this->statusService->ubahStatus(
                    $pengajuan,
                    'diproses',
                    $user->id_pengguna,
                    'Barang diterima sebagian atau terdapat catatan kekurangan verifikasi.'
                );
            }

            ActivityLogger::record(
                $isHibah ? 'verifikasi_penerimaan_hibah' : 'verifikasi_penerimaan',
                'penerimaan_aset',
                $penerimaan->id_penerimaan,
                "Verifikasi penerimaan barang nota {$penerimaan->nomor_nota} (" . PenerimaanAset::labelMetode($metode) . ") untuk pengajuan {$pengajuan->nomor_pengajuan}",
                $user->id_pengguna
            );

            return $penerimaan;
        });
    }

    private function simpanDokumenBukti(?UploadedFile $file, ?int $idPengajuan, User $user, bool $isHibah): ?int
    {
        if (! $file || ! $file->isValid()) {
            return null;
        }

        $namaAsli = $file->getClientOriginalName();
        $namaSimpan = Str::uuid() . '.' . $file->getClientOriginalExtension();
        $path = $file->storeAs('dokumen/penerimaan', $namaSimpan, 'public');

        $dokumen = Dokumen::create([
            'id_pengajuan' => $idPengajuan,
            'id_pengunggah' => $user->id_pengguna,
            'nama_file' => $namaAsli,
            'path_file' => $path,
            'jenis_dokumen' => $isHibah ? 'surat_hibah' : 'faktur',
            'tanggal_unggah' => now(),
        ]);

        return $dokumen->id_dokumen;
    }

    private function ambilUrutanKodeAsetTerakhir(string $prefix): int
    {
        $latestAset = Aset::query()
            ->where('kode_aset', 'like', "{$prefix}%")
            ->orderByDesc('kode_aset')
            ->lockForUpdate()
            ->first();

        if ($latestAset && preg_match('/' . preg_quote($prefix, '/') . '(\d+)/', $latestAset->kode_aset, $matches)) {
            return (int) $matches[1];
        }

        return 0;
    }

    private function prosesItemHibah(
        array $items,
        PenerimaanAset $penerimaan,
        bool $registrasiAset,
        mixed $idRuangan,
        mixed $idPenggunaPj,
        int $tahunTerima,
        string $prefix,
        int &$lastNumber
    ): void {
        foreach ($items as $itemData) {
            $jumlahDiterima = (int) ($itemData['jumlah_diterima'] ?? 1);
            $hargaSatuan = isset($itemData['harga_satuan']) && $itemData['harga_satuan'] !== ''
                ? (float) $itemData['harga_satuan']
                : 0.0;
            $spesifikasi = $itemData['spesifikasi_diterima'] ?? null;

            $itemPenerimaan = ItemPenerimaan::create([
                'id_penerimaan' => $penerimaan->id_penerimaan,
                'id_item_pengadaan' => null,
                'id_kategori' => $itemData['id_kategori'],
                'nama_barang' => $itemData['nama_barang'],
                'harga_satuan' => $hargaSatuan,
                'jumlah_diterima' => $jumlahDiterima,
                'spesifikasi_diterima' => $spesifikasi,
                'hasil_verifikasi' => 'sesuai',
                'catatan_kekurangan' => $itemData['catatan_kekurangan'] ?? null,
            ]);

            if ($registrasiAset && $jumlahDiterima > 0) {
                $this->registrasiUnitAset(
                    (int) $itemData['id_kategori'],
                    $itemPenerimaan->id_item_penerimaan,
                    (string) $itemData['nama_barang'],
                    $spesifikasi,
                    $tahunTerima,
                    $hargaSatuan,
                    $jumlahDiterima,
                    $idRuangan,
                    $idPenggunaPj,
                    "Penempatan awal penerimaan hibah ({$penerimaan->asal_hibah}) nota {$penerimaan->nomor_nota}",
                    $prefix,
                    $lastNumber
                );
            }
        }
    }

    private function prosesItemPengadaan(
        array $items,
        Pengajuan $pengajuan,
        PenerimaanAset $penerimaan,
        bool $registrasiAset,
        mixed $idRuangan,
        mixed $idPenggunaPj,
        int $tahunTerima,
        string $prefix,
        int &$lastNumber,
        bool $isHibah = false
    ): bool {
        $daftarItemPengadaan = $pengajuan->itemPengadaan->keyBy('id_item_pengadaan');
        $adaKekurangan = false;

        foreach ($items as $itemData) {
            $itemPengadaan = $daftarItemPengadaan->get($itemData['id_item_pengadaan'] ?? null);
            if (! $itemPengadaan) {
                continue;
            }

            $jumlahDiterima = (int) ($itemData['jumlah_diterima'] ?? 0);
            $hasilVerifikasi = $itemData['hasil_verifikasi'] ?: 'sesuai';
            $spesifikasiDiterima = $itemData['spesifikasi_diterima'] ?? $itemPengadaan->spesifikasi;
            $catatanKekurangan = $itemData['catatan_kekurangan'] ?? null;

            if ($hasilVerifikasi !== 'sesuai') {
                $adaKekurangan = true;
            }

            $itemPenerimaan = ItemPenerimaan::create([
                'id_penerimaan' => $penerimaan->id_penerimaan,
                'id_item_pengadaan' => $itemPengadaan->id_item_pengadaan,
                'id_kategori' => $itemPengadaan->id_kategori,
                'nama_barang' => $itemPengadaan->nama_barang,
                'jumlah_diterima' => $jumlahDiterima,
                'spesifikasi_diterima' => $spesifikasiDiterima,
                'hasil_verifikasi' => $hasilVerifikasi,
                'catatan_kekurangan' => $catatanKekurangan,
            ]);

            if ($registrasiAset && $hasilVerifikasi === 'sesuai' && $jumlahDiterima > 0) {
                $hargaSatuan = $itemPengadaan->jumlah > 0
                    ? (float) $itemPengadaan->estimasi_anggaran / $itemPengadaan->jumlah
                    : 0;

                $ketPenempatan = $isHibah
                    ? "Penempatan awal penerimaan hibah ({$penerimaan->asal_hibah}) nota {$penerimaan->nomor_nota}"
                    : 'Penempatan awal dari penerimaan ' . $penerimaan->nomor_nota;

                $this->registrasiUnitAset(
                    (int) $itemPengadaan->id_kategori,
                    $itemPenerimaan->id_item_penerimaan,
                    (string) $itemPengadaan->nama_barang,
                    $spesifikasiDiterima ?: $itemPengadaan->spesifikasi,
                    $tahunTerima,
                    $hargaSatuan,
                    $jumlahDiterima,
                    $idRuangan,
                    $idPenggunaPj,
                    $ketPenempatan,
                    $prefix,
                    $lastNumber
                );
            }
        }

        return $adaKekurangan;
    }

    private function registrasiUnitAset(
        int $idKategori,
        int $idItemPenerimaan,
        string $namaBarang,
        ?string $spesifikasi,
        int $tahunTerima,
        float $hargaSatuan,
        int $jumlah,
        mixed $idRuangan,
        mixed $idPenggunaPj,
        string $keteranganPenempatan,
        string $prefix,
        int &$lastNumber
    ): void {
        for ($i = 0; $i < $jumlah; $i++) {
            $lastNumber++;
            $kodeAset = sprintf('%s%04d', $prefix, $lastNumber);
            while (Aset::where('kode_aset', $kodeAset)->exists()) {
                $lastNumber++;
                $kodeAset = sprintf('%s%04d', $prefix, $lastNumber);
            }

            $asetBaru = Aset::create([
                'id_kategori' => $idKategori,
                'id_item_penerimaan' => $idItemPenerimaan,
                'kode_aset' => $kodeAset,
                'nama_barang' => $namaBarang,
                'merek_tipe' => null,
                'nomor_seri' => null,
                'spesifikasi' => $spesifikasi,
                'foto_path' => null,
                'tahun_perolehan' => $tahunTerima,
                'harga_perolehan' => $hargaSatuan,
                'kondisi' => 'baik',
                'status_aset' => 'aktif',
            ]);

            if (! empty($idRuangan) && ! empty($idPenggunaPj)) {
                PenempatanAset::create([
                    'id_aset' => $asetBaru->id_aset,
                    'id_ruangan' => $idRuangan,
                    'id_pengguna_pj' => $idPenggunaPj,
                    'id_item_mutasi' => null,
                    'tanggal_mulai' => now(),
                    'tanggal_selesai' => null,
                    'keterangan' => $keteranganPenempatan,
                ]);
            }
        }
    }
}
