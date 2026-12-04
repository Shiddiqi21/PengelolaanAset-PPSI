<?php

namespace App\Http\Controllers;

use App\Models\ItemPenghapusan;
use App\Models\Pengajuan;
use App\Support\PeranNama;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;

class SuratPengembalianController extends Controller
{
    /**
     * Cetak / unduh PDF resmi Surat Pengembalian Barang ke Fakultas.
     */
    public function cetakPdf(Request $request, Pengajuan $pengajuan): HttpResponse
    {
        $user = $request->user();

        if (! in_array($pengajuan->jenis_pengajuan, ['penghapusan', 'pengembalian'], true)) {
            abort(404, 'Surat Pengembalian Barang hanya tersedia untuk pengajuan pengembalian / penghapusan aset.');
        }

        $berhak = $user->hasAnyRole(
            PeranNama::OPERATOR,
            PeranNama::DEKAN,
            PeranNama::PIMPINAN,
            PeranNama::KEPALA_KANTOR,
            PeranNama::KASI_ASET,
            'admin'
        ) || (int) $pengajuan->id_pemohon === (int) $user->id_pengguna;

        if (! $berhak && $user->hasRole(PeranNama::PEMOHON) && $user->id_unit) {
            $pengajuan->loadMissing('pemohon.peran', 'pemohon.semuaPeran');
            $pembuat = $pengajuan->pemohon;
            if ($pembuat && (int) $pembuat->id_unit === (int) $user->id_unit && ! $pembuat->hasRole(PeranNama::PEMOHON)) {
                $berhak = true;
            }
        }

        if (! $berhak) {
            abort(403, 'Anda tidak memiliki hak akses untuk mencetak Surat Pengembalian Barang ini.');
        }

        Carbon::setLocale('id');

        $pengajuan->load([
            'pemohon.unit',
            'pemohon.subUnit',
            'itemPenghapusan.aset.kategori',
            'itemPenghapusan.aset.penempatanAktif.ruangan.gedung',
            'riwayatStatus.pengguna',
        ]);

        $perihal = 'Pengembalian Barang Rusak / Tidak Terpakai';
        if (preg_match('/^Perihal:\s*(.*)$/m', (string) $pengajuan->keterangan, $m)) {
            $perihal = trim($m[1]);
        }

        $dasarUsulan = '-';
        if (preg_match('/^Dasar Usulan:\s*(.*)$/m', (string) $pengajuan->keterangan, $m)) {
            $dasarUsulan = trim($m[1]);
        }

        $alasan = (string) $pengajuan->keterangan;
        if (preg_match('/^Alasan & Penjelasan Kondisi:\s*(.*)$/ms', (string) $pengajuan->keterangan, $m)) {
            $alasan = trim($m[1]);
        }

        $itemPertama = $pengajuan->itemPenghapusan->first();
        $tindakLanjut = $itemPertama?->tindak_lanjut_fakultas;
        $labelTindakLanjut = $tindakLanjut
            ? (ItemPenghapusan::DAFTAR_TINDAK_LANJUT[$tindakLanjut] ?? ucfirst($tindakLanjut))
            : 'Menunggu Penetapan Fakultas';

        $logoPath = public_path('images/logo-fti-ikon.png');
        $logoBase64 = (extension_loaded('gd') && is_file($logoPath))
            ? 'data:image/png;base64,' . base64_encode((string) file_get_contents($logoPath))
            : null;

        $pdf = Pdf::loadView('pdf.surat-pengembalian', [
            'pengajuan' => $pengajuan,
            'perihal' => $perihal,
            'dasarUsulan' => $dasarUsulan,
            'alasan' => $alasan,
            'tindakLanjut' => $tindakLanjut,
            'labelTindakLanjut' => $labelTindakLanjut,
            'hargaLelang' => $itemPertama?->harga_lelang,
            'tanggalSurat' => Carbon::parse($itemPertama?->tanggal_penghapusan ?? $pengajuan->tanggal_pengajuan ?? now())->translatedFormat('d F Y'),
            'logoBase64' => $logoBase64,
        ])->setPaper('a4', 'portrait');

        $namaFile = 'Surat_Pengembalian_' . str_replace(['/', '\\', ' '], '_', $pengajuan->nomor_pengajuan) . '.pdf';

        if ($request->query('mode') === 'unduh') {
            return $pdf->download($namaFile);
        }

        return $pdf->stream($namaFile);
    }
}
