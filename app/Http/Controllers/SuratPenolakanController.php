<?php

namespace App\Http\Controllers;

use App\Models\Pengajuan;
use App\Services\PengajuanFormatterService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Generator PDF resmi Surat Penolakan untuk pengajuan aset yang berstatus ditolak.
 */
class SuratPenolakanController extends Controller
{
    public function __construct(
        protected PengajuanFormatterService $formatter
    ) {}

    public function cetakPdf(Request $request, Pengajuan $pengajuan): Response
    {
        $user = $request->user();

        $pengajuan->loadMissing('pemohon.peran', 'pemohon.semuaPeran');
        $pembuat = $pengajuan->pemohon;

        $isPemilik = (int) $pengajuan->id_pemohon === (int) $user->id_pengguna;
        $isKepalaUnitPenampung = $user->hasRole('pemohon')
            && $user->id_unit
            && $pembuat
            && (int) $pembuat->id_unit === (int) $user->id_unit
            && ! $pembuat->hasRole('pemohon');
        $isPengusulRiwayat = $pengajuan->riwayatStatus()->where('id_pengguna', $user->id_pengguna)->exists();
        $isPengelolaAtauPimpinan = $user->hasAnyRole(
            'operator',
            'dekan',
            'pimpinan',
            'kepala-kantor',
            'kasi-aset'
        );

        if (! $isPemilik && ! $isKepalaUnitPenampung && ! $isPengusulRiwayat && ! $isPengelolaAtauPimpinan) {
            abort(403, 'Anda tidak memiliki hak akses untuk mencetak Surat Penolakan ini.');
        }

        if ($pengajuan->status !== 'ditolak') {
            abort(422, 'Surat Penolakan hanya tersedia untuk pengajuan yang berstatus ditolak.');
        }

        Carbon::setLocale('id');

        $detail = $this->formatter->formatDetail($pengajuan);
        $infoPenolakan = $detail['info_penolakan'];
        $nomorSurat = sprintf('SPN/%s/%s', $pengajuan->nomor_pengajuan, now()->format('Y'));
        $tanggalCetak = Carbon::now()->translatedFormat('d F Y');

        $pdf = Pdf::loadView('pdf.surat-penolakan', [
            'pengajuan' => $detail,
            'infoPenolakan' => $infoPenolakan,
            'nomorSurat' => $nomorSurat,
            'tanggalCetak' => $tanggalCetak,
        ])->setPaper('a4', 'portrait');

        $namaFile = 'Surat_Penolakan_' . str_replace(['/', '\\', ' '], '_', $pengajuan->nomor_pengajuan) . '.pdf';

        return $pdf->stream($namaFile);
    }
}
