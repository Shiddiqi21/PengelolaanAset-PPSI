<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePenerimaanRequest;
use App\Models\Aset;
use App\Models\Dokumen;
use App\Models\ItemPenerimaan;
use App\Models\KategoriAset;
use App\Models\PenerimaanAset;
use App\Models\PenempatanAset;
use App\Models\Pengajuan;
use App\Models\Ruangan;
use App\Models\User;
use App\Models\Vendor;
use App\Services\ActivityLogger;
use App\Services\PengajuanStatusService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class PenerimaanController extends Controller
{
    public function __construct(
        protected ?PengajuanStatusService $statusService = null
    ) {
        $this->statusService = $statusService ?? app(PengajuanStatusService::class);
    }

    /**
     * Tampilkan halaman utama verifikasi penerimaan aset (Pengadaan & Barang Hibah Langsung) beserta riwayat.
     */
    public function index(Request $request): Response
    {
        $ruanganByNomor = Ruangan::query()->pluck('id_ruangan', 'nomor_ruangan');

        $pengajuanList = Pengajuan::query()
            ->where('jenis_pengajuan', 'pengadaan')
            ->whereIn('status', ['diteruskan_kasi', 'disetujui_pimpinan', 'diproses'])
            ->with([
                'pemohon.unit',
                'itemPengadaan.kategori',
                'itemPengadaan.vendor',
                'penerimaanAset.itemPenerimaan',
                'riwayatStatus.pengguna',
            ])
            ->orderByDesc('id_pengajuan')
            ->get()
            ->map(function ($pengajuan) use ($ruanganByNomor) {
                $itemDisetujui = $pengajuan->itemPengadaan
                    ->filter(fn ($item) => ($item->status_persetujuan ?? 'disetujui') !== 'ditolak')
                    ->values();

                $itemDisetujui->each(function ($item) {
                    $totalSesuai = ItemPenerimaan::query()
                        ->where('id_item_pengadaan', $item->id_item_pengadaan)
                        ->where('hasil_verifikasi', 'sesuai')
                        ->sum('jumlah_diterima');

                    $item->jumlah_diterima_sesuai = (int) $totalSesuai;
                    $item->sisa_jumlah = max(0, $item->jumlah - (int) $totalSesuai);
                });

                $pengajuan->setRelation('itemPengadaan', $itemDisetujui);
                $pengajuan->total_sisa = $itemDisetujui->sum('sisa_jumlah');

                $perihal = $pengajuan->keterangan ?? '-';
                if (preg_match('/^Perihal:\s*(.*)$/m', $pengajuan->keterangan ?? '', $mPerihal)) {
                    $perihal = trim($mPerihal[1]);
                }
                $pengajuan->perihal = $perihal;

                $idRuanganDefault = null;
                $lokasiDefaultLabel = null;
                if (preg_match('/^Lokasi Penempatan:\s*(.+?)\s+-\s+(.*)$/m', $pengajuan->keterangan ?? '', $mRuang)) {
                    $nomorRuang = trim($mRuang[1]);
                    $idRuanganDefault = $ruanganByNomor[$nomorRuang] ?? null;
                    $lokasiDefaultLabel = $nomorRuang . ' - ' . trim($mRuang[2]);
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
                $idPjDefault = $riwayatPertama?->id_pengguna ?? $pengajuan->id_pemohon;
                $namaPjDefault = $riwayatPertama?->pengguna?->nama_lengkap ?? $pengajuan->pemohon?->nama_lengkap;

                $pengajuan->id_ruangan_default = $idRuanganDefault;
                $pengajuan->lokasi_default_label = $lokasiDefaultLabel;
                $pengajuan->id_pengguna_pj_default = $idPjDefault;
                $pengajuan->nama_pj_default = $namaPjDefault;

                return $pengajuan;
            })
            ->filter(fn ($p) => $p->total_sisa > 0 || $p->status === 'diproses')
            ->values();

        $query = PenerimaanAset::query()
            ->with([
                'pengajuan.pemohon.unit',
                'vendor',
                'verifikator',
                'kasiPemeriksa',
                'itemPenerimaan.itemPengadaan.kategori',
                'itemPenerimaan.kategori',
                'itemPenerimaan.aset',
                'beritaAcara',
            ]);

        if ($request->filled('q')) {
            $q = trim($request->q);
            $query->where(function ($sub) use ($q) {
                $sub->where('nomor_nota', 'like', "%{$q}%")
                    ->orWhere('metode_perolehan', 'like', "%{$q}%")
                    ->orWhere('pemberi_barang', 'like', "%{$q}%")
                    ->orWhere('catatan', 'like', "%{$q}%")
                    ->orWhereHas('pengajuan', function ($p) use ($q) {
                        $p->where('nomor_pengajuan', 'like', "%{$q}%")
                            ->orWhere('keterangan', 'like', "%{$q}%");
                    })
                    ->orWhereHas('vendor', function ($v) use ($q) {
                        $v->where('nama_vendor', 'like', "%{$q}%");
                    });
            });
        }

        if ($request->filled('hasil_verifikasi')) {
            $hasilVerifikasi = $request->hasil_verifikasi;
            if (in_array($hasilVerifikasi, ['sesuai', 'kurang', 'tidak_sesuai'], true)) {
                $query->whereHas('itemPenerimaan', function ($ip) use ($hasilVerifikasi) {
                    $ip->where('hasil_verifikasi', $hasilVerifikasi);
                });
            }
        }

        if ($request->filled('jenis_penerimaan') && in_array($request->jenis_penerimaan, ['pengadaan', 'hibah'], true)) {
            $query->where('jenis_penerimaan', $request->jenis_penerimaan);
        }

        $riwayatPenerimaan = $query->orderByDesc('tanggal_terima')
            ->orderByDesc('id_penerimaan')
            ->paginate(10)
            ->withQueryString();

        $this->sematkanDokumenBukti($riwayatPenerimaan);

        $daftarVendor = Vendor::query()
            ->withCount(['penerimaanAset', 'perbaikan', 'pemeliharaan'])
            ->orderBy('nama_vendor')
            ->get(['id_vendor', 'nama_vendor', 'kontak', 'alamat']);

        $daftarKategori = KategoriAset::query()
            ->orderBy('nama_kategori')
            ->get(['id_kategori', 'kode_kategori', 'nama_kategori']);

        $daftarRuangan = Ruangan::query()
            ->with('gedung')
            ->orderBy('nama_ruangan')
            ->get(['id_ruangan', 'id_gedung', 'nomor_ruangan', 'nama_ruangan']);

        $daftarPengguna = User::query()
            ->where('is_aktif', true)
            ->orderBy('nama_lengkap')
            ->get(['id_pengguna', 'nama_lengkap', 'nip', 'email']);

        $statistik = [
            'menunggu_penerimaan' => Pengajuan::query()
                ->where('jenis_pengajuan', 'pengadaan')
                ->whereIn('status', ['diteruskan_kasi', 'disetujui_pimpinan'])
                ->count(),
            'dalam_proses' => Pengajuan::query()
                ->where('jenis_pengajuan', 'pengadaan')
                ->where('status', 'diproses')
                ->count(),
            'total_penerimaan' => PenerimaanAset::query()->count(),
            'total_hibah' => PenerimaanAset::query()->where('jenis_penerimaan', 'hibah')->count(),
            'total_aset_teregistrasi' => Aset::query()
                ->whereNotNull('id_item_penerimaan')
                ->count(),
        ];

        return Inertia::render('Penerimaan/Index', [
            'daftarPengajuan' => $pengajuanList,
            'riwayatPenerimaan' => $riwayatPenerimaan,
            'daftarVendor' => $daftarVendor,
            'daftarKategori' => $daftarKategori,
            'daftarRuangan' => $daftarRuangan,
            'daftarPengguna' => $daftarPengguna,
            'statistik' => $statistik,
            'isKasiAset' => $request->user()->isKasiAset(),
            'filters' => [
                'q' => $request->input('q', ''),
                'hasil_verifikasi' => $request->input('hasil_verifikasi', ''),
                'jenis_penerimaan' => $request->input('jenis_penerimaan', ''),
            ],
        ]);
    }

    /**
     * Simpan hasil verifikasi penerimaan barang (Pengadaan maupun Barang Hibah langsung tanpa pengajuan)
     * dan daftarkan unit aset baru.
     */
    public function store(StorePenerimaanRequest $request): RedirectResponse
    {
        $user = $request->user();
        $isHibah = $request->input('jenis_penerimaan') === 'hibah';

        $penerimaanBaru = DB::transaction(function () use ($request, $user, $isHibah) {
            $pengajuan = null;
            if (! $isHibah) {
                $pengajuan = Pengajuan::with('itemPengadaan')->lockForUpdate()->findOrFail($request->id_pengajuan);

                if (! in_array($pengajuan->status, ['diteruskan_kasi', 'disetujui_pimpinan', 'diproses'], true)) {
                    abort(422, 'Pengajuan belum didisposisikan atau tidak sedang dalam proses penerimaan.');
                }
            }

            $statusMonitoringAwal = $user->isKasiAset() ? 'terverifikasi' : 'menunggu';

            $penerimaan = PenerimaanAset::create([
                'id_pengajuan' => $pengajuan?->id_pengajuan,
                'id_vendor' => $request->filled('id_vendor') ? $request->id_vendor : null,
                'id_verifikator' => $user->id_pengguna,
                'jenis_penerimaan' => $isHibah ? 'hibah' : 'pengadaan',
                'metode_perolehan' => trim((string) $request->metode_perolehan),
                'pemberi_barang' => $request->filled('pemberi_barang') ? trim((string) $request->pemberi_barang) : null,
                'tanggal_terima' => $request->tanggal_terima,
                'nomor_nota' => $request->nomor_nota,
                'catatan' => $request->catatan,
                'status_monitoring_kasi' => $statusMonitoringAwal,
                'id_kasi_pemeriksa' => $user->isKasiAset() ? $user->id_pengguna : null,
                'waktu_monitoring_kasi' => $user->isKasiAset() ? now() : null,
            ]);

            $registrasiAset = $request->boolean('registrasi_aset', true);
            $idRuangan = $request->id_ruangan;
            $idPenggunaPj = $request->id_pengguna_pj;

            if (! $isHibah && $pengajuan) {
                if (empty($idRuangan) && preg_match('/^Lokasi Penempatan:\s*([^\s-]+)/m', $pengajuan->keterangan ?? '', $mRuang)) {
                    $idRuangan = Ruangan::where('nomor_ruangan', trim($mRuang[1]))->value('id_ruangan');
                }
                if (empty($idPenggunaPj)) {
                    $idPenggunaPj = $pengajuan->id_pemohon;
                }
            }

            $tahunTerima = date('Y', strtotime($request->tanggal_terima));
            $prefix = "FTI-{$tahunTerima}-";
            $latestAset = Aset::query()
                ->where('kode_aset', 'like', "{$prefix}%")
                ->orderByDesc('kode_aset')
                ->lockForUpdate()
                ->first();

            $lastNumber = 0;
            if ($latestAset && preg_match('/' . preg_quote($prefix, '/') . '(\d+)/', $latestAset->kode_aset, $matches)) {
                $lastNumber = (int) $matches[1];
            }

            // ALUR A: PENERIMAAN LANGSUNG BARANG HIBAH (TANPA PENGAJUAN)
            if ($isHibah) {
                foreach ($request->items as $itemData) {
                    $jumlahDiterima = (int) ($itemData['jumlah_diterima'] ?? 1);
                    $hasilVerifikasi = $itemData['hasil_verifikasi'] ?? 'sesuai';
                    $spesifikasiDiterima = $itemData['spesifikasi_diterima'] ?? '-';
                    $hargaSatuan = isset($itemData['harga_satuan']) ? (float) $itemData['harga_satuan'] : 0.0;
                    $merekTipe = $itemData['merek_tipe'] ?? null;

                    $itemPenerimaan = ItemPenerimaan::create([
                        'id_penerimaan' => $penerimaan->id_penerimaan,
                        'id_item_pengadaan' => null,
                        'id_kategori' => (int) $itemData['id_kategori'],
                        'nama_barang' => trim((string) $itemData['nama_barang']),
                        'merek_tipe' => $merekTipe,
                        'harga_satuan' => $hargaSatuan,
                        'jumlah_diterima' => $jumlahDiterima,
                        'spesifikasi_diterima' => $spesifikasiDiterima,
                        'hasil_verifikasi' => $hasilVerifikasi,
                        'catatan_kekurangan' => $itemData['catatan_kekurangan'] ?? null,
                    ]);

                    if ($registrasiAset && $hasilVerifikasi === 'sesuai' && $jumlahDiterima > 0) {
                        for ($i = 0; $i < $jumlahDiterima; $i++) {
                            $lastNumber++;
                            $kodeAset = sprintf('%s%04d', $prefix, $lastNumber);
                            while (Aset::where('kode_aset', $kodeAset)->exists()) {
                                $lastNumber++;
                                $kodeAset = sprintf('%s%04d', $prefix, $lastNumber);
                            }

                            $spesifikasiLengkap = trim($spesifikasiDiterima . "\n[Metode Perolehan: {$penerimaan->metode_perolehan}]");

                            $asetBaru = Aset::create([
                                'id_kategori' => (int) $itemData['id_kategori'],
                                'id_item_penerimaan' => $itemPenerimaan->id_item_penerimaan,
                                'kode_aset' => $kodeAset,
                                'nama_barang' => trim((string) $itemData['nama_barang']),
                                'merek_tipe' => $merekTipe,
                                'nomor_seri' => null,
                                'spesifikasi' => $spesifikasiLengkap,
                                'foto_path' => null,
                                'tahun_perolehan' => (int) $tahunTerima,
                                'harga_perolehan' => $hargaSatuan,
                                'kondisi' => 'baik',
                                'status_aset' => 'aktif',
                            ]);

                            if (! empty($idRuangan)) {
                                PenempatanAset::create([
                                    'id_aset' => $asetBaru->id_aset,
                                    'id_ruangan' => $idRuangan,
                                    'id_pengguna_pj' => $idPenggunaPj ?: $user->id_pengguna,
                                    'id_item_mutasi' => null,
                                    'tanggal_mulai' => now(),
                                    'tanggal_selesai' => null,
                                    'keterangan' => 'Penempatan awal barang hibah ' . $penerimaan->nomor_nota,
                                ]);
                            }
                        }
                    }
                }

                ActivityLogger::record(
                    'penerimaan_hibah',
                    'penerimaan_aset',
                    $penerimaan->id_penerimaan,
                    "Penerimaan langsung barang hibah nota {$penerimaan->nomor_nota} (Metode: {$penerimaan->metode_perolehan})",
                    $user->id_pengguna
                );

                return $penerimaan;
            }

            // ALUR B: PENERIMAAN BERDASARKAN PENGAJUAN PENGADAAN
            $itemPengadaanDisetujui = $pengajuan->itemPengadaan
                ->filter(fn ($item) => ($item->status_persetujuan ?? 'disetujui') !== 'ditolak');
            $daftarItemPengadaan = $itemPengadaanDisetujui->keyBy('id_item_pengadaan');
            $adaKekurangan = false;

            foreach ($request->items as $itemData) {
                $itemPengadaan = $daftarItemPengadaan->get($itemData['id_item_pengadaan']);
                if (! $itemPengadaan) {
                    continue;
                }

                $jumlahDiterima = (int) ($itemData['jumlah_diterima'] ?? 0);
                $hasilVerifikasi = $itemData['hasil_verifikasi'];
                $spesifikasiDiterima = $itemData['spesifikasi_diterima'] ?? $itemPengadaan->spesifikasi;
                $catatanKekurangan = $itemData['catatan_kekurangan'] ?? null;

                // Lewati item yang tidak dikirim pada nota/vendor ini (penerimaan multi-vendor / bertahap)
                if ($jumlahDiterima <= 0 && $hasilVerifikasi === 'sesuai') {
                    continue;
                }

                if ($hasilVerifikasi !== 'sesuai') {
                    $adaKekurangan = true;
                }

                $hargaSatuan = $itemPengadaan->jumlah > 0
                    ? (float) $itemPengadaan->estimasi_anggaran / $itemPengadaan->jumlah
                    : 0;

                $itemPenerimaan = ItemPenerimaan::create([
                    'id_penerimaan' => $penerimaan->id_penerimaan,
                    'id_item_pengadaan' => $itemPengadaan->id_item_pengadaan,
                    'id_kategori' => $itemPengadaan->id_kategori,
                    'nama_barang' => $itemPengadaan->nama_barang,
                    'harga_satuan' => $hargaSatuan,
                    'jumlah_diterima' => $jumlahDiterima,
                    'spesifikasi_diterima' => $spesifikasiDiterima,
                    'hasil_verifikasi' => $hasilVerifikasi,
                    'catatan_kekurangan' => $catatanKekurangan,
                ]);

                if ($registrasiAset && $hasilVerifikasi === 'sesuai' && $jumlahDiterima > 0) {
                    for ($i = 0; $i < $jumlahDiterima; $i++) {
                        $lastNumber++;
                        $kodeAset = sprintf('%s%04d', $prefix, $lastNumber);
                        while (Aset::where('kode_aset', $kodeAset)->exists()) {
                            $lastNumber++;
                            $kodeAset = sprintf('%s%04d', $prefix, $lastNumber);
                        }

                        $spesifikasiLengkap = trim(($spesifikasiDiterima ?: $itemPengadaan->spesifikasi) . " [Metode Perolehan: {$penerimaan->metode_perolehan}]");

                        $asetBaru = Aset::create([
                            'id_kategori' => $itemPengadaan->id_kategori,
                            'id_item_penerimaan' => $itemPenerimaan->id_item_penerimaan,
                            'kode_aset' => $kodeAset,
                            'nama_barang' => $itemPengadaan->nama_barang,
                            'merek_tipe' => null,
                            'nomor_seri' => null,
                            'spesifikasi' => $spesifikasiLengkap,
                            'foto_path' => null,
                            'tahun_perolehan' => (int) $tahunTerima,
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
                                'keterangan' => 'Penempatan awal dari penerimaan ' . $penerimaan->nomor_nota,
                            ]);
                        }
                    }
                }
            }

            $semuaTerpenuhi = true;
            foreach ($itemPengadaanDisetujui as $item) {
                $totalDiterimaSesuai = ItemPenerimaan::where('id_item_pengadaan', $item->id_item_pengadaan)
                    ->where('hasil_verifikasi', 'sesuai')
                    ->sum('jumlah_diterima');

                if ($totalDiterimaSesuai < $item->jumlah) {
                    $semuaTerpenuhi = false;
                    break;
                }
            }

            if ($semuaTerpenuhi && ! $adaKekurangan) {
                $this->statusService->ubahStatus(
                    $pengajuan,
                    'selesai',
                    $user->id_pengguna,
                    "Seluruh barang telah diterima (Metode: {$penerimaan->metode_perolehan}) dan diverifikasi lengkap dengan hasil sesuai."
                );
            } else {
                $this->statusService->ubahStatus(
                    $pengajuan,
                    'diproses',
                    $user->id_pengguna,
                    'Barang diterima sebagian atau terdapat catatan kekurangan verifikasi.'
                );
            }

            // Simpan dokumen bukti nota / surat jalan khusus Mode 1 (Penerimaan Pengadaan) bila diunggah
            if ($request->hasFile('bukti_nota')) {
                $file = $request->file('bukti_nota');
                $ekstensi = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: 'bin');
                $namaSimpan = "penerimaan-{$penerimaan->id_penerimaan}-" . Str::uuid() . ".{$ekstensi}";
                $pathBukti = $file->storeAs('penerimaan', $namaSimpan, 'public');

                Dokumen::create([
                    'id_pengajuan' => $pengajuan->id_pengajuan,
                    'id_aset' => null,
                    'id_pengunggah' => $user->id_pengguna,
                    'jenis_dokumen' => 'lainnya',
                    'nama_file' => mb_substr($file->getClientOriginalName(), 0, 150),
                    'path_file' => $pathBukti,
                    'tanggal_unggah' => now(),
                ]);
            }

            ActivityLogger::record(
                'verifikasi_penerimaan',
                'penerimaan_aset',
                $penerimaan->id_penerimaan,
                "Verifikasi penerimaan barang nota {$penerimaan->nomor_nota} untuk pengajuan {$pengajuan->nomor_pengajuan} (Metode: {$penerimaan->metode_perolehan})",
                $user->id_pengguna
            );

            return $penerimaan;
        });

        $pesanSukses = $isHibah
            ? "Penerimaan barang hibah ({$penerimaanBaru->nomor_nota}) berhasil disimpan & unit aset teregistrasi. Silakan lanjutkan pembuatan BAST."
            : "Verifikasi penerimaan barang ({$penerimaanBaru->nomor_nota}) berhasil disimpan & unit aset teregistrasi. Silakan lanjutkan pembuatan BAST.";

        return redirect()
            ->route('bast.index', [
                'buat' => $isHibah ? 'hibah' : 'penerimaan',
                'id_penerimaan' => $penerimaanBaru->id_penerimaan,
            ])
            ->with('status', $pesanSukses);
    }

    /**
     * Halaman Monitoring Hasil Input Penerimaan Barang khusus Kasi Aset.
     */
    public function monitoringKasi(Request $request): Response
    {
        $query = PenerimaanAset::query()
            ->with([
                'pengajuan.pemohon.unit',
                'vendor',
                'verifikator',
                'kasiPemeriksa',
                'itemPenerimaan.itemPengadaan.kategori',
                'itemPenerimaan.kategori',
                'itemPenerimaan.aset',
                'beritaAcara',
            ]);

        if ($request->filled('q')) {
            $q = trim($request->q);
            $query->where(function ($sub) use ($q) {
                $sub->where('nomor_nota', 'like', "%{$q}%")
                    ->orWhere('metode_perolehan', 'like', "%{$q}%")
                    ->orWhere('pemberi_barang', 'like', "%{$q}%")
                    ->orWhereHas('verifikator', fn ($u) => $u->where('nama_lengkap', 'like', "%{$q}%"))
                    ->orWhereHas('vendor', fn ($v) => $v->where('nama_vendor', 'like', "%{$q}%"))
                    ->orWhereHas('pengajuan', fn ($p) => $p->where('nomor_pengajuan', 'like', "%{$q}%"));
            });
        }

        if ($request->filled('status_monitoring') && in_array($request->status_monitoring, ['menunggu', 'terverifikasi', 'perlu_pengecekan'], true)) {
            $query->where('status_monitoring_kasi', $request->status_monitoring);
        }

        if ($request->filled('jenis_penerimaan') && in_array($request->jenis_penerimaan, ['pengadaan', 'hibah'], true)) {
            $query->where('jenis_penerimaan', $request->jenis_penerimaan);
        }

        $daftarPenerimaan = $query
            ->orderByRaw("CASE WHEN status_monitoring_kasi = 'menunggu' THEN 0 ELSE 1 END")
            ->orderByDesc('tanggal_terima')
            ->orderByDesc('id_penerimaan')
            ->paginate(10)
            ->withQueryString();

        $this->sematkanDokumenBukti($daftarPenerimaan);

        $statistik = [
            'menunggu' => PenerimaanAset::query()->where('status_monitoring_kasi', 'menunggu')->count(),
            'terverifikasi' => PenerimaanAset::query()->where('status_monitoring_kasi', 'terverifikasi')->count(),
            'perlu_pengecekan' => PenerimaanAset::query()->where('status_monitoring_kasi', 'perlu_pengecekan')->count(),
            'total_hibah' => PenerimaanAset::query()->where('jenis_penerimaan', 'hibah')->count(),
        ];

        return Inertia::render('KasiAset/MonitoringPenerimaan', [
            'daftarPenerimaan' => $daftarPenerimaan,
            'statistik' => $statistik,
            'filters' => [
                'q' => $request->input('q', ''),
                'status_monitoring' => $request->input('status_monitoring', ''),
                'jenis_penerimaan' => $request->input('jenis_penerimaan', ''),
            ],
        ]);
    }

    /**
     * Simpan hasil monitoring Kasi Aset terhadap input penerimaan barang Operator.
     */
    public function verifikasiMonitoringKasi(Request $request, PenerimaanAset $penerimaan): RedirectResponse
    {
        $validated = $request->validate([
            'status_monitoring_kasi' => ['required', 'string', 'in:terverifikasi,perlu_pengecekan'],
            'catatan_monitoring_kasi' => [
                $request->input('status_monitoring_kasi') === 'perlu_pengecekan' ? 'required' : 'nullable',
                'string',
                'max:1000',
            ],
        ], [
            'status_monitoring_kasi.required' => 'Pilih status hasil monitoring.',
            'catatan_monitoring_kasi.required' => 'Catatan pengecekan wajib diisi bila terdapat ketidaksesuaian input Operator.',
        ]);

        $penerimaan->update([
            'status_monitoring_kasi' => $validated['status_monitoring_kasi'],
            'catatan_monitoring_kasi' => $validated['catatan_monitoring_kasi'] ?? null,
            'id_kasi_pemeriksa' => $request->user()->id_pengguna,
            'waktu_monitoring_kasi' => now(),
        ]);

        ActivityLogger::record(
            'monitoring_penerimaan_kasi',
            'penerimaan_aset',
            $penerimaan->id_penerimaan,
            "Monitoring Kasi Aset nota {$penerimaan->nomor_nota}: {$validated['status_monitoring_kasi']}",
            $request->user()->id_pengguna
        );

        return redirect()->back()->with('status', "Hasil monitoring penerimaan ({$penerimaan->nomor_nota}) berhasil disimpan.");
    }

    /**
     * Pasangkan referensi dokumen bukti nota / surat jalan (dari tabel dokumen) ke tiap baris penerimaan.
     */
    private function sematkanDokumenBukti($paginator): void
    {
        $ids = $paginator->getCollection()->pluck('id_penerimaan')->filter()->values();
        if ($ids->isEmpty()) {
            return;
        }

        $dokumenList = Dokumen::query()
            ->where('jenis_dokumen', 'lainnya')
            ->where('path_file', 'like', 'penerimaan/penerimaan-%')
            ->orderByDesc('id_dokumen')
            ->get(['id_dokumen', 'id_pengajuan', 'nama_file', 'path_file', 'tanggal_unggah']);

        $dokumenPerPenerimaan = [];
        foreach ($dokumenList as $dok) {
            if (preg_match('#^penerimaan/penerimaan-(\d+)-#', (string) $dok->path_file, $match)) {
                $idPen = (int) $match[1];
                if (! isset($dokumenPerPenerimaan[$idPen]) && $ids->contains($idPen)) {
                    $dokumenPerPenerimaan[$idPen] = [
                        'id_dokumen' => $dok->id_dokumen,
                        'nama_file' => $dok->nama_file,
                        'url' => route('dokumen.unduh', $dok->id_dokumen),
                    ];
                }
            }
        }

        $paginator->getCollection()->transform(function ($penerimaan) use ($dokumenPerPenerimaan) {
            $penerimaan->setAttribute(
                'dokumen_bukti',
                $dokumenPerPenerimaan[$penerimaan->id_penerimaan] ?? null
            );

            return $penerimaan;
        });
    }
}
