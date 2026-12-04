<?php

namespace App\Http\Controllers;

use App\Http\Requests\ArsipkanBastRequest;
use App\Http\Requests\StoreBastRequest;
use App\Http\Requests\VerifikasiTtdBastRequest;
use App\Models\BeritaAcara;
use App\Services\BastService;
use App\Support\PeranNama;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

class BastController extends Controller
{
    public function __construct(
        private readonly BastService $bastService
    ) {}

    /**
     * Tampilkan meja kerja Pembuatan, Cetak, dan Verifikasi TTD BAST.
     */
    public function index(Request $request): Response
    {
        Carbon::setLocale('id');

        $queryBast = BeritaAcara::query()
            ->with([
                'items.aset',
                'penerimaan.vendor',
                'penerimaan.pengajuan.pemohon.unit',
                'pengajuan.pemohon.unit',
                'dokumen.pengunggah',
                'pembuat',
                'verifikatorTtd',
            ]);

        if ($request->filled('q')) {
            $q = trim((string) $request->q);
            $queryBast->where(function ($sub) use ($q) {
                $sub->where('nomor_bast', 'like', "%{$q}%")
                    ->orWhere('pihak_pertama', 'like', "%{$q}%")
                    ->orWhere('pihak_kedua', 'like', "%{$q}%")
                    ->orWhere('keterangan', 'like', "%{$q}%")
                    ->orWhereHas('penerimaan', fn ($qp) => $qp->where('nomor_nota', 'like', "%{$q}%"))
                    ->orWhereHas('pengajuan', fn ($qj) => $qj->where('nomor_pengajuan', 'like', "%{$q}%"))
                    ->orWhereHas('items', fn ($qi) => $qi->where('nama_barang', 'like', "%{$q}%")->orWhere('kode_aset', 'like', "%{$q}%"));
            });
        }

        if ($request->filled('jenis') && $request->jenis !== 'semua') {
            $queryBast->whereIn('jenis_bast', $this->bastService->kelompokFilterJenis((string) $request->jenis));
        }

        if ($request->filled('tahun') && $request->tahun !== 'semua') {
            $queryBast->whereYear('tanggal_bast', (int) $request->tahun);
        }

        if ($request->filled('status') && $request->status !== 'semua') {
            $queryBast->where('status', (string) $request->status);
        }

        if ($request->filled('status_ttd') && $request->status_ttd !== 'semua') {
            $queryBast->where('status_tanda_tangan', (string) $request->status_ttd);
        }

        $daftarBast = $queryBast
            ->orderByDesc('id_bast')
            ->paginate(10)
            ->withQueryString();

        $user = $request->user();
        $bisaSusunBast = $user && $user->hasAnyRole(PeranNama::OPERATOR, 'admin');
        $bisaVerifikasiTtd = $user && $user->hasAnyRole(PeranNama::OPERATOR, PeranNama::KASI_ASET, 'admin');

        return Inertia::render('Bast/Index', [
            'daftarBast' => $daftarBast,
            'transaksiSiapBast' => $bisaSusunBast ? $this->bastService->daftarTransaksiSiapBast() : [],
            'daftarAsetPilihan' => $bisaSusunBast ? $this->bastService->daftarAsetUntukPilihan() : [],
            'statistik' => $this->bastService->hitungStatistik(),
            'hakAkses' => [
                'bisaSusun' => $bisaSusunBast,
                'bisaUnggahScan' => $bisaSusunBast,
                'bisaVerifikasiTtd' => $bisaVerifikasiTtd,
            ],
            'filters' => [
                'q' => $request->input('q', ''),
                'jenis' => $request->input('jenis', 'semua'),
                'tahun' => $request->input('tahun', 'semua'),
                'status' => $request->input('status', 'semua'),
                'status_ttd' => $request->input('status_ttd', 'semua'),
            ],
        ]);
    }

    /**
     * Susun dan simpan Draf BAST baru (Langkah 1).
     */
    public function store(StoreBastRequest $request): RedirectResponse
    {
        $bast = $this->bastService->simpanDraft($request, $request->user());

        return redirect()
            ->route('bast.index')
            ->with('status', "Draf BAST {$bast->nomor_bast} berhasil disusun. Unduh PDF resmi untuk tanda tangan basah para pihak.");
    }

    /**
     * Unduh atau cetak dokumen PDF BAST sesuai 4 template resmi FTI Unand (Langkah 2).
     */
    public function cetakPdf(Request $request, BeritaAcara $beritaAcara): HttpResponse
    {
        $dataPdf = $this->bastService->siapkanDataPdf($beritaAcara);
        $viewName = $this->bastService->viewPdfUntukJenis($beritaAcara->jenis_bast);

        $pdf = Pdf::loadView($viewName, $dataPdf)->setPaper('a4', 'portrait');

        $namaFile = 'BAST_' . str_replace(['/', '\\', ' '], '_', $beritaAcara->nomor_bast) . '.pdf';

        if ($request->query('mode') === 'unduh') {
            return $pdf->download($namaFile);
        }

        return $pdf->stream($namaFile);
    }

    /**
     * Unduh dokumen BAST dalam format Word (.doc) yang kompatibel dengan Microsoft Word.
     */
    public function unduhWord(BeritaAcara $beritaAcara): HttpResponse
    {
        $dataPdf = $this->bastService->siapkanDataPdf($beritaAcara);
        $viewName = $this->bastService->viewPdfUntukJenis($beritaAcara->jenis_bast);

        $htmlTemplate = view($viewName, $dataPdf)->render();

        $judul = 'BAST - ' . e($beritaAcara->nomor_bast);
        if (preg_match('/<title>(.*?)<\/title>/is', $htmlTemplate, $mJudul)) {
            $judul = trim($mJudul[1]);
        }

        $gayaCss = '';
        if (preg_match('/<style[^>]*>(.*?)<\/style>/is', $htmlTemplate, $mStyle)) {
            $gayaCss = $mStyle[1];
        }

        $isiBody = $htmlTemplate;
        if (preg_match('/<body[^>]*>(.*?)<\/body>/is', $htmlTemplate, $mBody)) {
            $isiBody = $mBody[1];
        }

        $isiBody = str_replace(
            '<div class="page-break"></div>',
            '<br clear="all" style="page-break-before: always; mso-break-type: section-break;">',
            $isiBody
        );

        $dokumenWord = <<<HTML
<!DOCTYPE html>
<html xmlns:o="urn:schemas-microsoft-com:office:office"
      xmlns:w="urn:schemas-microsoft-com:office:word"
      xmlns="http://www.w3.org/TR/REC-html40"
      lang="id">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8">
    <title>{$judul}</title>
    <!--[if gte mso 9]>
    <xml>
        <w:WordDocument>
            <w:View>Print</w:View>
            <w:Zoom>100</w:Zoom>
            <w:DoNotOptimizeForBrowser/>
        </w:WordDocument>
    </xml>
    <![endif]-->
    <style>
        @page WordSection1 {
            size: 21cm 29.7cm;
            margin: 1.5cm 2cm 1.5cm 2.2cm;
            mso-page-orientation: portrait;
        }
        div.WordSection1 {
            page: WordSection1;
        }
        {$gayaCss}
    </style>
</head>
<body style="font-family: 'Times New Roman', Times, serif; color: #000000;">
    <div class="WordSection1">
        {$isiBody}
    </div>
</body>
</html>
HTML;

        $namaFile = 'BAST_' . str_replace(['/', '\\', ' '], '_', $beritaAcara->nomor_bast) . '.doc';

        return response($dokumenWord, 200, [
            'Content-Type' => 'application/msword; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $namaFile . '"',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }

    /**
     * Unggah bukti scan BAST bertanda tangan (Langkah 3).
     */
    public function arsipkan(ArsipkanBastRequest $request, BeritaAcara $beritaAcara): RedirectResponse
    {
        $this->bastService->arsipkanScanTtd($request, $beritaAcara, $request->user());

        return redirect()
            ->route('bast.index')
            ->with('status', "Scan BAST {$beritaAcara->nomor_bast} bertanda tangan berhasil diunggah dan tercatat Terarsip (Sah).");
    }

    /**
     * Verifikasi keabsahan tanda tangan pada scan BAST yang telah diunggah (Langkah 4).
     */
    public function verifikasiTandaTangan(VerifikasiTtdBastRequest $request, BeritaAcara $beritaAcara): RedirectResponse
    {
        if (! $beritaAcara->id_dokumen) {
            return redirect()
                ->route('bast.index')
                ->withErrors(['verifikasi_ttd' => 'Unggah terlebih dahulu bukti scan BAST bertanda tangan sebelum melakukan verifikasi.']);
        }

        $this->bastService->verifikasiTandaTangan(
            $beritaAcara,
            (string) $request->input('keputusan'),
            $request->input('catatan_verifikasi_ttd'),
            $request->user()
        );

        $pesan = $request->input('keputusan') === BeritaAcara::TTD_TERVERIFIKASI
            ? "Tanda tangan BAST {$beritaAcara->nomor_bast} dinyatakan SAH dan TERVERIFIKASI secara administratif."
            : "Scan BAST {$beritaAcara->nomor_bast} ditandai PERLU UNGGAH ULANG.";

        return redirect()
            ->route('bast.index')
            ->with('status', $pesan);
    }
}
