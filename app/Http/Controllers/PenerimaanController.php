<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePenerimaanRequest;
use App\Models\Aset;
use App\Models\ItemPenerimaan;
use App\Models\KategoriAset;
use App\Models\PenerimaanAset;
use App\Models\Pengajuan;
use App\Models\Ruangan;
use App\Models\User;
use App\Models\Vendor;
use App\Services\DisposisiPengajuanService;
use App\Services\PenerimaanService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PenerimaanController extends Controller
{
    public function __construct(
        protected ?PenerimaanService $penerimaanService = null
    ) {
        $this->penerimaanService = $penerimaanService ?? app(PenerimaanService::class);
    }

    /**
     * Tampilkan halaman utama verifikasi penerimaan barang (pembelian & jalur hibah) dan riwayat.
     */
    public function index(Request $request): Response
    {
        $ruanganByNomor = Ruangan::query()->pluck('id_ruangan', 'nomor_ruangan');

        $pengajuanList = Pengajuan::query()
            ->where('jenis_pengajuan', 'pengadaan')
            ->whereIn('status', array_merge(DisposisiPengajuanService::STATUS_SIAP_EKSEKUSI, ['diproses']))
            ->with([
                'pemohon.unit',
                'itemPengadaan.kategori',
                'penerimaanAset.itemPenerimaan',
                'riwayatStatus.pengguna',
            ])
            ->orderByDesc('id_pengajuan')
            ->get()
            ->map(function ($pengajuan) use ($ruanganByNomor) {
                $pengajuan->itemPengadaan->each(function ($item) {
                    $totalSesuai = ItemPenerimaan::query()
                        ->where('id_item_pengadaan', $item->id_item_pengadaan)
                        ->where('hasil_verifikasi', 'sesuai')
                        ->sum('jumlah_diterima');

                    $item->jumlah_diterima_sesuai = (int) $totalSesuai;
                    $item->sisa_jumlah = max(0, $item->jumlah - (int) $totalSesuai);
                });

                $pengajuan->total_sisa = $pengajuan->itemPengadaan->sum('sisa_jumlah');

                $perihal = $pengajuan->keterangan ?? '-';
                if (preg_match('/^Perihal:\s*(.*)$/m', $pengajuan->keterangan ?? '', $mPerihal)) {
                    $perihal = trim($mPerihal[1]);
                }
                $pengajuan->perihal = $perihal;

                $idRuanganDefault = null;
                $lokasiDefaultLabel = null;
                if (preg_match('/^Lokasi Penempatan:\s*([^\s-]+)\s*-\s*(.*)$/m', $pengajuan->keterangan ?? '', $mRuang)) {
                    $nomorRuang = trim($mRuang[1]);
                    $idRuanganDefault = $ruanganByNomor[$nomorRuang] ?? null;
                    $lokasiDefaultLabel = trim($mRuang[1]) . ' - ' . trim($mRuang[2]);
                }
                if (! $idRuanganDefault && $pengajuan->pemohon?->id_unit) {
                    $ruangUnit = Ruangan::query()
                        ->where('id_unit', $pengajuan->pemohon->id_unit)
                        ->when($pengajuan->pemohon->id_sub_unit, fn ($q) => $q->where('id_sub_unit', $pengajuan->pemohon->id_sub_unit))
                        ->first();
                    if ($ruangUnit) {
                        $idRuanganDefault = $ruangUnit->id_ruangan;
                        $lokasiDefaultLabel = "{$ruangUnit->nomor_ruangan} - {$ruangUnit->nama_ruangan}";
                    }
                }

                $riwayatPertama = $pengajuan->riwayatStatus->sortBy('id_riwayat_status')->first();
                $pengajuan->id_ruangan_default = $idRuanganDefault;
                $pengajuan->lokasi_default_label = $lokasiDefaultLabel;
                $pengajuan->id_pengguna_pj_default = $riwayatPertama?->id_pengguna ?? $pengajuan->id_pemohon;
                $pengajuan->nama_pj_default = $riwayatPertama?->pengguna?->nama_lengkap ?? $pengajuan->pemohon?->nama_lengkap;

                return $pengajuan;
            })
            ->filter(fn ($p) => $p->total_sisa > 0)
            ->values();

        $query = PenerimaanAset::query()
            ->with([
                'pengajuan.pemohon.unit',
                'vendor',
                'verifikator',
                'dokumenBukti',
                'itemPenerimaan.itemPengadaan.kategori',
                'itemPenerimaan.kategori',
                'itemPenerimaan.aset',
                'beritaAcara',
            ]);

        if ($request->filled('q')) {
            $q = trim((string) $request->q);
            $query->where(function ($sub) use ($q) {
                $sub->where('nomor_nota', 'like', "%{$q}%")
                    ->orWhere('catatan', 'like', "%{$q}%")
                    ->orWhere('asal_hibah', 'like', "%{$q}%")
                    ->orWhereHas('pengajuan', fn ($p) => $p->where('nomor_pengajuan', 'like', "%{$q}%")->orWhere('keterangan', 'like', "%{$q}%"))
                    ->orWhereHas('vendor', fn ($v) => $v->where('nama_vendor', 'like', "%{$q}%"));
            });
        }

        if ($request->filled('hasil_verifikasi')) {
            $hasilVerifikasi = (string) $request->hasil_verifikasi;
            if (in_array($hasilVerifikasi, ['sesuai', 'kurang', 'tidak_sesuai'], true)) {
                $query->whereHas('itemPenerimaan', fn ($ip) => $ip->where('hasil_verifikasi', $hasilVerifikasi));
            }
        }

        if ($request->filled('metode_perolehan') && array_key_exists((string) $request->metode_perolehan, PenerimaanAset::DAFTAR_METODE_PEROLEHAN)) {
            $query->where('metode_perolehan', (string) $request->metode_perolehan);
        }

        $riwayatPenerimaan = $query
            ->orderByDesc('tanggal_terima')
            ->orderByDesc('id_penerimaan')
            ->paginate(10)
            ->withQueryString();

        return Inertia::render('Penerimaan/Index', [
            'daftarPengajuan' => $pengajuanList,
            'riwayatPenerimaan' => $riwayatPenerimaan,
            'daftarVendor' => Vendor::query()
                ->withCount(['penerimaanAset', 'perbaikan', 'pemeliharaan'])
                ->orderBy('nama_vendor')
                ->get(['id_vendor', 'nama_vendor', 'kontak', 'alamat']),
            'daftarKategori' => KategoriAset::query()
                ->orderBy('nama_kategori')
                ->get(['id_kategori', 'kode_kategori', 'nama_kategori']),
            'daftarRuangan' => Ruangan::query()
                ->with('gedung')
                ->orderBy('nama_ruangan')
                ->get(['id_ruangan', 'id_gedung', 'nomor_ruangan', 'nama_ruangan']),
            'daftarPengguna' => User::query()
                ->where('is_aktif', true)
                ->orderBy('nama_lengkap')
                ->get(['id_pengguna', 'nama_lengkap', 'nip', 'email']),
            'statistik' => [
                'menunggu_penerimaan' => Pengajuan::query()
                    ->where('jenis_pengajuan', 'pengadaan')
                    ->whereIn('status', DisposisiPengajuanService::STATUS_SIAP_EKSEKUSI)
                    ->count(),
                'dalam_proses' => Pengajuan::query()
                    ->where('jenis_pengajuan', 'pengadaan')
                    ->where('status', 'diproses')
                    ->count(),
                'total_penerimaan' => PenerimaanAset::query()->count(),
                'total_hibah' => PenerimaanAset::query()->where('metode_perolehan', PenerimaanAset::METODE_HIBAH)->count(),
                'total_aset_teregistrasi' => Aset::query()->whereNotNull('id_item_penerimaan')->count(),
            ],
            'filters' => [
                'q' => $request->input('q', ''),
                'hasil_verifikasi' => $request->input('hasil_verifikasi', ''),
                'metode_perolehan' => $request->input('metode_perolehan', ''),
            ],
        ]);
    }

    /**
     * Simpan hasil penerimaan barang (pembelian maupun hibah langsung) dan daftarkan unit aset baru.
     */
    public function store(StorePenerimaanRequest $request): RedirectResponse
    {
        $penerimaan = $this->penerimaanService->simpan($request, $request->user());

        $pesan = $penerimaan->metode_perolehan === PenerimaanAset::METODE_HIBAH
            ? "Penerimaan barang jalur Hibah ({$penerimaan->nomor_nota}) dari {$penerimaan->asal_hibah} berhasil dicatat dan unit aset telah didaftarkan."
            : 'Verifikasi penerimaan barang berhasil disimpan dan unit aset baru telah didaftarkan. Lanjutkan serah terima & unggah scan BAST di menu Arsip BAST untuk menyelesaikan pengajuan.';

        return redirect()
            ->route('penerimaan.index')
            ->with('status', $pesan);
    }
}
