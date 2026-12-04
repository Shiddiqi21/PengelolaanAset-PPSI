<?php

namespace App\Http\Controllers;

use App\Models\Aset;
use App\Models\ItemPenerimaan;
use App\Models\PenerimaanAset;
use App\Models\Pengajuan;
use App\Services\DisposisiPengajuanService;
use App\Services\PengajuanFormatterService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Halaman khusus Kasi Aset & Keuangan untuk monitoring hasil inputan penerimaan aset
 * oleh Operator Aset serta pemantauan progres eksekusi pengadaan di lapangan.
 */
class KasiAsetController extends Controller
{
    public function __construct(
        protected PengajuanFormatterService $formatter
    ) {}

    /**
     * Tampilkan halaman monitoring penerimaan & realisasi pengadaan lapangan (read-only monitoring).
     */
    public function monitoringPenerimaan(Request $request): Response
    {
        $statusEksekusi = array_merge(DisposisiPengajuanService::STATUS_SIAP_EKSEKUSI, ['diproses', 'selesai']);

        // 1. Progres Pengadaan Lapangan (berapa unit diusulkan vs sudah diinput Operator)
        $progresPengadaan = Pengajuan::query()
            ->where('jenis_pengajuan', 'pengadaan')
            ->whereIn('status', $statusEksekusi)
            ->with(['pemohon.unit', 'itemPengadaan.kategori', 'penerimaanAset.vendor'])
            ->orderByDesc('id_pengajuan')
            ->take(20)
            ->get()
            ->map(function (Pengajuan $p) {
                $totalDiusulkan = (int) $p->itemPengadaan->sum('jumlah');
                $itemIds = $p->itemPengadaan->pluck('id_item_pengadaan');
                $totalDiterimaSesuai = (int) ItemPenerimaan::query()
                    ->whereIn('id_item_pengadaan', $itemIds)
                    ->where('hasil_verifikasi', 'sesuai')
                    ->sum('jumlah_diterima');

                $meta = PengajuanFormatterService::getStatusMeta($p->status);
                $persen = $totalDiusulkan > 0
                    ? min(100, (int) round(($totalDiterimaSesuai / $totalDiusulkan) * 100))
                    : 0;

                return [
                    'id_pengajuan' => $p->id_pengajuan,
                    'nomor_pengajuan' => $p->nomor_pengajuan,
                    'perihal' => $this->formatter->ambilPerihal($p->keterangan),
                    'unit_nama' => $p->pemohon?->unit?->nama_unit ?? '-',
                    'pemohon_nama' => $p->pemohon?->nama_lengkap ?? '-',
                    'total_diusulkan' => $totalDiusulkan,
                    'total_diterima' => $totalDiterimaSesuai,
                    'persen_realisasi' => $persen,
                    'jumlah_nota' => $p->penerimaanAset->count(),
                    'total_estimasi' => $this->formatter->hitungTotalEstimasi($p),
                    'status' => $p->status,
                    'status_label' => $meta['label'],
                    'status_nada' => $meta['nada'],
                ];
            })
            ->values();

        // 2. Hasil Inputan Penerimaan oleh Operator Aset
        $queryPenerimaan = PenerimaanAset::query()
            ->with([
                'pengajuan.pemohon.unit',
                'vendor',
                'verifikator',
                'dokumenBukti',
                'itemPenerimaan.itemPengadaan',
                'itemPenerimaan.aset',
                'beritaAcara',
            ]);

        if ($request->filled('q')) {
            $q = trim((string) $request->q);
            $queryPenerimaan->where(function ($sub) use ($q) {
                $sub->where('nomor_nota', 'like', "%{$q}%")
                    ->orWhere('catatan', 'like', "%{$q}%")
                    ->orWhere('asal_hibah', 'like', "%{$q}%")
                    ->orWhereHas('pengajuan', fn ($p) => $p->where('nomor_pengajuan', 'like', "%{$q}%")->orWhere('keterangan', 'like', "%{$q}%"))
                    ->orWhereHas('vendor', fn ($v) => $v->where('nama_vendor', 'like', "%{$q}%"));
            });
        }

        $daftarPenerimaan = $queryPenerimaan
            ->orderByDesc('tanggal_terima')
            ->orderByDesc('id_penerimaan')
            ->paginate(10)
            ->withQueryString()
            ->through(function (PenerimaanAset $terima) {
                $totalUnitDiterima = (int) $terima->itemPenerimaan->sum('jumlah_diterima');
                $totalAsetTeregistrasi = $terima->itemPenerimaan->sum(fn ($ip) => $ip->aset->count());
                $adaKetidaksesuaian = $terima->itemPenerimaan->contains(fn ($ip) => $ip->hasil_verifikasi !== 'sesuai');
                $isHibah = $terima->metode_perolehan === PenerimaanAset::METODE_HIBAH;

                return [
                    'id_penerimaan' => $terima->id_penerimaan,
                    'nomor_nota' => $terima->nomor_nota,
                    'tanggal_terima' => $terima->tanggal_terima?->format('d M Y') ?? '-',
                    'metode_perolehan' => $terima->metode_perolehan ?? PenerimaanAset::METODE_KUITANSI,
                    'metode_label' => PenerimaanAset::labelMetode($terima->metode_perolehan),
                    'asal_hibah' => $terima->asal_hibah,
                    'nomor_pengajuan' => $terima->pengajuan?->nomor_pengajuan ?? ($isHibah ? 'Hibah Langsung' : '-'),
                    'id_pengajuan' => $terima->id_pengajuan,
                    'unit_nama' => $terima->pengajuan?->pemohon?->unit?->nama_unit ?? ($isHibah ? 'Fakultas Teknologi Informasi' : '-'),
                    'vendor_nama' => $terima->vendor?->nama_vendor ?? ($isHibah ? ($terima->asal_hibah ?: 'Pemberi Hibah') : '-'),
                    'operator_nama' => $terima->verifikator?->nama_lengkap ?? '-',
                    'total_unit_diterima' => $totalUnitDiterima,
                    'total_aset_teregistrasi' => $totalAsetTeregistrasi,
                    'ada_ketidaksesuaian' => $adaKetidaksesuaian,
                    'punya_bast' => $terima->beritaAcara->isNotEmpty(),
                    'nomor_bast' => $terima->beritaAcara->first()?->nomor_bast,
                    'dokumen_bukti_nama' => $terima->dokumenBukti?->nama_file,
                    'dokumen_bukti_url' => $terima->dokumenBukti ? route('dokumen.unduh', $terima->dokumenBukti->id_dokumen) : null,
                    'catatan' => $terima->catatan,
                ];
            });

        $statistik = [
            'menunggu_disposisi' => Pengajuan::query()->where('status', 'disetujui_kakan')->count(),
            'pengadaan_berjalan' => Pengajuan::query()
                ->where('jenis_pengajuan', 'pengadaan')
                ->whereIn('status', array_merge(DisposisiPengajuanService::STATUS_SIAP_EKSEKUSI, ['diproses']))
                ->count(),
            'total_penerimaan' => PenerimaanAset::query()->count(),
            'aset_teregistrasi' => Aset::query()->whereNotNull('id_item_penerimaan')->count(),
        ];

        return Inertia::render('KasiAset/MonitoringPenerimaan', [
            'progresPengadaan' => $progresPengadaan,
            'daftarPenerimaan' => $daftarPenerimaan,
            'statistik' => $statistik,
            'filters' => [
                'q' => (string) ($request->q ?? ''),
            ],
        ]);
    }
}
