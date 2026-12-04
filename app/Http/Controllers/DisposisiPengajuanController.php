<?php

namespace App\Http\Controllers;

use App\Models\KategoriAset;
use App\Models\Pengajuan;
use App\Models\Ruangan;
use App\Services\DisposisiPengajuanService;
use App\Services\PengajuanFormatterService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Menangani alur disposisi pengajuan berjenjang dari atas ke bawah:
 * Dekan -> Wakil Dekan II (Pimpinan) -> Kepala Kantor -> Kasi Aset & Keuangan -> Operator Aset.
 */
class DisposisiPengajuanController extends Controller
{
    public function __construct(
        protected DisposisiPengajuanService $disposisi,
        protected PengajuanFormatterService $formatter
    ) {}

    // ─────────────────────────────────────────────────────────────
    // 1. DEKAN (role:dekan) — Mengetahui / Approval Umum
    // ─────────────────────────────────────────────────────────────

    public function indexDekan(Request $request): Response
    {
        $tab = $this->normalisasiTab($request->query('tab', 'menunggu'), ['menunggu', 'riwayat', 'semua']);

        $query = $this->baseQuery($request);
        if ($tab === 'menunggu') {
            $query->where('status', 'diajukan');
        } elseif ($tab === 'riwayat') {
            $query->whereIn('status', ['disetujui_dekan', 'disetujui_wd2', 'disetujui_kakan', 'disetujui_kasi_aset', 'disetujui_pimpinan', 'diproses', 'selesai', 'ditolak']);
        }

        return Inertia::render('Pengajuan/DekanIndex', [
            'daftarPersetujuan' => $this->paginateRingkas($query),
            'statistik' => [
                'menunggu' => Pengajuan::query()->where('status', 'diajukan')->count(),
                'disetujui' => Pengajuan::query()->whereIn('status', ['disetujui_dekan', 'disetujui_wd2', 'disetujui_kakan', 'disetujui_kasi_aset', 'diproses', 'selesai'])->count(),
                'ditolak' => Pengajuan::query()->where('status', 'ditolak')->count(),
                'total' => Pengajuan::query()->where('status', '!=', 'draft')->count(),
            ],
            'tabAktif' => $tab,
            'filters' => $this->extractFilters($request, $tab),
        ]);
    }

    public function showDekan(Pengajuan $pengajuan): Response
    {
        $this->tolakDraft($pengajuan);

        return Inertia::render('Pengajuan/DekanShow', [
            'pengajuan' => $this->formatter->formatDetail($pengajuan),
            'dapatDiputuskan' => $this->disposisi->menungguDekan($pengajuan),
        ]);
    }

    public function prosesDekan(Request $request, Pengajuan $pengajuan): RedirectResponse
    {
        $this->tolakDraft($pengajuan);

        if (! $this->disposisi->menungguDekan($pengajuan)) {
            abort(403, 'Pengajuan tidak berada pada antrean persetujuan Dekan atau sudah diproses sebelumnya.');
        }

        $validated = $this->validasiKeputusan($request, ['setujui', 'tolak', 'kembalikan']);

        $this->disposisi->prosesDekan(
            $pengajuan,
            $request->user()->id_pengguna,
            $validated['keputusan'],
            $validated['catatan'] ?? ''
        );

        $pesan = match ($validated['keputusan']) {
            'setujui' => 'Pengajuan diketahui & disetujui Dekan, diteruskan ke Wakil Dekan II.',
            'tolak' => 'Pengajuan telah ditolak oleh Dekan.',
            default => 'Pengajuan berhasil dikembalikan untuk revisi.',
        };

        return redirect()->route('dekan.persetujuan')->with('status', $pesan);
    }

    // ─────────────────────────────────────────────────────────────
    // 2. WAKIL DEKAN II / PIMPINAN (role:pimpinan) — Verifikasi & Filter
    // ─────────────────────────────────────────────────────────────

    public function indexPimpinan(Request $request): Response
    {
        $tab = $this->normalisasiTab($request->query('tab', 'menunggu'), ['menunggu', 'riwayat', 'semua', 'antrean']);
        if ($tab === 'antrean') {
            $tab = 'menunggu';
        }

        $query = $this->baseQuery($request);
        if ($tab === 'menunggu') {
            $query->where('status', 'disetujui_dekan');
        } elseif ($tab === 'riwayat') {
            $query->whereIn('status', ['disetujui_wd2', 'disetujui_kakan', 'disetujui_kasi_aset', 'disetujui_pimpinan', 'diproses', 'selesai', 'ditolak']);
        }

        return Inertia::render('Pengajuan/PimpinanIndex', [
            'daftarPersetujuan' => $this->paginateRingkas($query),
            'tabAktif' => $tab,
            'filters' => $this->extractFilters($request, $tab),
        ]);
    }

    public function showPimpinan(Pengajuan $pengajuan): Response
    {
        $this->tolakDraft($pengajuan);

        return Inertia::render('Pengajuan/PimpinanShow', [
            'pengajuan' => $this->formatter->formatDetail($pengajuan),
            'dapatDiputuskan' => $this->disposisi->menungguWd2($pengajuan),
        ]);
    }

    public function prosesPimpinan(Request $request, Pengajuan $pengajuan): RedirectResponse
    {
        $this->tolakDraft($pengajuan);

        if (! $this->disposisi->menungguWd2($pengajuan)) {
            abort(403, 'Pengajuan belum disetujui Dekan atau sudah diputuskan Wakil Dekan II sebelumnya.');
        }

        $validated = $this->validasiKeputusan($request, ['setujui', 'tolak', 'kembalikan']);

        $this->disposisi->prosesWd2(
            $pengajuan,
            $request->user()->id_pengguna,
            $validated['keputusan'],
            $validated['catatan'] ?? ''
        );

        $pesan = match ($validated['keputusan']) {
            'setujui' => 'Pengajuan lolos verifikasi Wakil Dekan II dan diteruskan ke Kepala Kantor.',
            'tolak' => 'Pengajuan telah ditolak oleh Wakil Dekan II.',
            default => 'Pengajuan berhasil dikembalikan untuk perbaikan.',
        };

        return redirect()->route('pimpinan.persetujuan')->with('status', $pesan);
    }

    // ─────────────────────────────────────────────────────────────
    // 3. KEPALA KANTOR (role:kepala-kantor) — Meneruskan & Konfirmasi Revisi
    // ─────────────────────────────────────────────────────────────

    public function indexKepalaKantor(Request $request): Response
    {
        $tab = $request->query('tab', '');
        $query = $this->baseQuery($request);

        if ($tab === 'menunggu') {
            $query->where('status', 'disetujui_wd2');
        } elseif ($tab === 'rekomendasi' || $tab === 'direkomendasikan') {
            $query->where('status', 'disetujui_kakan');
        } elseif ($tab === 'riwayat') {
            $query->whereIn('status', ['disetujui_kakan', 'disetujui_kasi_aset', 'disetujui_pimpinan', 'diproses', 'selesai', 'ditolak']);
        } elseif ($request->filled('status') && $request->status !== 'draft') {
            $query->where('status', $request->status);
        }

        return Inertia::render('Pengajuan/KepalaKantorIndex', [
            'daftarPengajuan' => $this->paginateRingkas($query),
            'statistik' => [
                'menunggu' => Pengajuan::query()->where('status', 'disetujui_wd2')->count(),
                'direkomendasikan' => Pengajuan::query()->where('status', 'disetujui_kakan')->count(),
                'perlu_revisi' => Pengajuan::query()->where('status', 'draft')->count(),
                'diputuskan' => Pengajuan::query()->whereIn('status', ['disetujui_kasi_aset', 'disetujui_pimpinan', 'diproses', 'selesai', 'ditolak'])->count(),
                'total' => Pengajuan::query()->where('status', '!=', 'draft')->count(),
            ],
            'referensiTitipan' => $this->referensiTitipan(),
            'filters' => [
                'q' => $request->q ?? '',
                'jenis' => $request->jenis ?? '',
                'status' => $request->status ?? '',
                'tab' => $tab,
            ],
        ]);
    }

    public function showKepalaKantor(Pengajuan $pengajuan): Response
    {
        $this->tolakDraft($pengajuan);

        return Inertia::render('Pengajuan/KepalaKantorShow', [
            'pengajuan' => $this->formatter->formatDetail($pengajuan),
            'dapatDiputuskan' => $this->disposisi->menungguKepalaKantor($pengajuan),
        ]);
    }

    public function prosesKepalaKantor(Request $request, Pengajuan $pengajuan): RedirectResponse
    {
        $this->tolakDraft($pengajuan);

        if (! $this->disposisi->menungguKepalaKantor($pengajuan)) {
            abort(403, 'Pengajuan ini belum diverifikasi oleh Wakil Dekan II atau sudah diteruskan sebelumnya.');
        }

        $validated = $this->validasiKeputusan($request, ['teruskan', 'rekomendasikan', 'kembalikan', 'tolak'], true);

        $this->disposisi->prosesKepalaKantor(
            $pengajuan,
            $request->user()->id_pengguna,
            $validated['keputusan'],
            $validated['catatan'] ?? ''
        );

        $pesan = match ($validated['keputusan']) {
            'tolak' => 'Pengajuan telah ditolak oleh Kepala Kantor.',
            'kembalikan' => 'Pengajuan berhasil dikembalikan untuk revisi.',
            default => 'Pengajuan berhasil diteruskan ke Kasi Aset & Keuangan.',
        };

        return redirect()->route('kepala-kantor.pengajuan')->with('status', $pesan);
    }

    // ─────────────────────────────────────────────────────────────
    // 4. KASI ASET & KEUANGAN (role:kasi-aset) — Disposisi Lapangan & Monitoring
    // ─────────────────────────────────────────────────────────────

    public function indexKasiAset(Request $request): Response
    {
        $tab = $this->normalisasiTab($request->query('tab', 'menunggu'), ['menunggu', 'riwayat', 'semua']);

        $query = $this->baseQuery($request);
        if ($tab === 'menunggu') {
            $query->where('status', 'disetujui_kakan');
        } elseif ($tab === 'riwayat') {
            $query->whereIn('status', ['disetujui_kasi_aset', 'disetujui_pimpinan', 'diproses', 'selesai', 'ditolak']);
        }

        return Inertia::render('Pengajuan/KasiAsetIndex', [
            'daftarPengajuan' => $this->paginateRingkas($query),
            'statistik' => [
                'menunggu' => Pengajuan::query()->where('status', 'disetujui_kakan')->count(),
                'didisposisikan' => Pengajuan::query()->whereIn('status', ['disetujui_kasi_aset', 'disetujui_pimpinan', 'diproses'])->count(),
                'selesai' => Pengajuan::query()->where('status', 'selesai')->count(),
                'total' => Pengajuan::query()->where('status', '!=', 'draft')->count(),
            ],
            'referensiTitipan' => $this->referensiTitipan(),
            'tabAktif' => $tab,
            'filters' => $this->extractFilters($request, $tab),
        ]);
    }

    public function showKasiAset(Pengajuan $pengajuan): Response
    {
        $this->tolakDraft($pengajuan);

        return Inertia::render('Pengajuan/KasiAsetShow', [
            'pengajuan' => $this->formatter->formatDetail($pengajuan),
            'dapatDiputuskan' => $this->disposisi->menungguKasiAset($pengajuan),
        ]);
    }

    public function prosesKasiAset(Request $request, Pengajuan $pengajuan): RedirectResponse
    {
        $this->tolakDraft($pengajuan);

        if (! $this->disposisi->menungguKasiAset($pengajuan)) {
            abort(403, 'Pengajuan ini belum diteruskan oleh Kepala Kantor atau sudah didisposisikan sebelumnya.');
        }

        $validated = $this->validasiKeputusan($request, ['teruskan', 'setujui', 'kembalikan', 'tolak']);

        $this->disposisi->prosesKasiAset(
            $pengajuan,
            $request->user()->id_pengguna,
            $validated['keputusan'],
            $validated['catatan'] ?? ''
        );

        $pesan = match ($validated['keputusan']) {
            'tolak' => 'Pengajuan telah ditolak oleh Kasi Aset & Keuangan.',
            'kembalikan' => 'Pengajuan berhasil dikembalikan untuk revisi.',
            default => 'Disposisi berhasil diteruskan ke Operator Aset untuk eksekusi.',
        };

        return redirect()->route('kasi-aset.pengajuan')->with('status', $pesan);
    }

    // ─────────────────────────────────────────────────────────────
    // 5. OPERATOR ASET (role:operator) — Eksekusi Tindak Lanjut
    // ─────────────────────────────────────────────────────────────

    public function indexOperator(Request $request): Response
    {
        $tab = $this->normalisasiTab($request->query('tab', 'antrean'), ['antrean', 'menunggu', 'semua', 'riwayat']);

        $query = Pengajuan::query()
            ->with([
                'pemohon.unit',
                'itemPengadaan.kategori',
                'itemPerbaikan.aset.kategori',
                'itemMutasi.aset.kategori',
                'itemMutasi.aset.penempatanAktif.ruangan.gedung',
                'itemMutasi.aset.penempatanAktif.penanggungJawab',
                'itemMutasi.ruanganTujuan.gedung',
                'itemMutasi.penanggungJawabTujuan',
                'itemPenghapusan.aset.kategori',
                'dokumen',
                'riwayatStatus.pengguna.peran',
            ])
            ->where('status', '!=', 'draft')
            ->orderByDesc('tanggal_pengajuan');

        if ($tab === 'antrean' || $tab === 'menunggu') {
            $query->whereIn('status', DisposisiPengajuanService::STATUS_SIAP_EKSEKUSI);
        } elseif ($tab === 'riwayat') {
            $query->whereIn('status', ['diproses', 'selesai', 'ditolak']);
        }

        if ($request->filled('jenis')) {
            $query->where('jenis_pengajuan', $request->jenis);
        }
        if ($request->filled('q')) {
            $keyword = '%' . $request->q . '%';
            $query->where(function ($q) use ($keyword) {
                $q->where('nomor_pengajuan', 'like', $keyword)
                    ->orWhere('keterangan', 'like', $keyword)
                    ->orWhereHas('pemohon', fn ($qp) => $qp->where('nama_lengkap', 'like', $keyword));
            });
        }

        $daftarPemeriksaan = $query->paginate(10)->withQueryString()->through(function (Pengajuan $p) {
            $meta = PengajuanFormatterService::getStatusMeta($p->status);
            $bisaDiperiksa = $this->disposisi->menungguOperator($p);
            $mutasiMeta = $p->jenis_pengajuan === 'mutasi' ? $this->formatter->ekstrakMutasiMeta($p) : null;
            $penghapusanMeta = $p->jenis_pengajuan === 'penghapusan' ? $this->formatter->ekstrakPenghapusanMeta($p) : null;
            $items = $this->formatter->formatItemsByJenis($p, $mutasiMeta);

            $riwayat = $p->riwayatStatus->sortByDesc('id_riwayat_status')->values()->map(fn ($r) => [
                'id_riwayat_status' => $r->id_riwayat_status,
                'status_baru' => $r->status_baru,
                'catatan' => $r->catatan,
                'waktu' => $r->waktu?->format('d M Y, H:i') ?? '-',
                'pengguna_nama' => $r->pengguna?->nama_lengkap ?? 'Sistem',
                'pengguna_peran' => $r->pengguna?->peran?->nama_peran ?? '-',
            ]);

            $targetEksekusi = $this->targetHalamanEksekusi($p->jenis_pengajuan);

            return [
                'id_pengajuan' => $p->id_pengajuan,
                'nomor_pengajuan' => $p->nomor_pengajuan,
                'jenis_pengajuan' => $p->jenis_pengajuan,
                'jenis_label' => $p->jenis_pengajuan === 'penghapusan' ? 'Pengembalian & Penghapusan' : ucfirst($p->jenis_pengajuan),
                'pemohon_nama' => $p->pemohon?->nama_lengkap ?? '-',
                'unit_nama' => $p->pemohon?->unit?->nama_unit ?? '-',
                'tanggal_pengajuan' => $p->tanggal_pengajuan?->format('d M Y') ?? '-',
                'keterangan_singkat' => $this->formatter->ambilPerihal($p->keterangan),
                'keterangan' => $p->keterangan ?? '-',
                'total_estimasi' => $this->formatter->hitungTotalEstimasi($p),
                'total_nilai_perolehan' => $p->jenis_pengajuan === 'penghapusan' ? (float) $items->sum('harga_perolehan') : 0.0,
                'sudah_diperiksa_operator' => ! $bisaDiperiksa && in_array($p->status, ['diproses', 'selesai'], true),
                'bisa_diperiksa' => $bisaDiperiksa,
                'eksekusi_url' => $targetEksekusi['url'],
                'eksekusi_label' => $targetEksekusi['label'],
                'items' => $items,
                'mutasi_meta' => $mutasiMeta,
                'penghapusan_meta' => $penghapusanMeta,
                'dokumen' => $p->dokumen->map(fn ($d) => [
                    'id_dokumen' => $d->id_dokumen,
                    'nama_file' => $d->nama_file,
                    'url' => route('dokumen.unduh', $d->id_dokumen),
                ])->values(),
                'riwayat' => $riwayat,
                'status' => $p->status,
                'status_label' => $meta['label'],
                'status_nada' => $meta['nada'],
                'surat_penolakan_url' => $p->status === 'ditolak' ? route('pengajuan.surat-penolakan', $p->id_pengajuan) : null,
            ];
        });

        $detailAktif = null;
        if ($request->filled('detail')) {
            $pengajuanDetail = Pengajuan::query()->find($request->detail);
            if ($pengajuanDetail) {
                $targetDetail = $this->targetHalamanEksekusi($pengajuanDetail->jenis_pengajuan);
                $detailAktif = [
                    ...$this->formatter->formatDetail($pengajuanDetail),
                    'bisa_diperiksa' => $this->disposisi->menungguOperator($pengajuanDetail),
                    'eksekusi_url' => $targetDetail['url'],
                    'eksekusi_label' => $targetDetail['label'],
                ];
            }
        }

        return Inertia::render('Pengajuan/PemeriksaanIndex', [
            'daftarPemeriksaan' => $daftarPemeriksaan,
            'detailAktif' => $detailAktif,
            'tabAktif' => $tab,
            'filters' => $this->extractFilters($request, $tab),
        ]);
    }

    public function prosesPemeriksaanOperator(Request $request, Pengajuan $pengajuan): RedirectResponse
    {
        $this->tolakDraft($pengajuan);

        if (! $this->disposisi->menungguOperator($pengajuan)) {
            abort(403, 'Pengajuan belum didisposisikan oleh Kasi Aset & Keuangan atau sudah diproses Operator.');
        }

        $validated = $request->validate([
            'keputusan' => ['nullable', 'string', 'in:proses,teruskan'],
            'catatan' => ['nullable', 'string', 'max:1000'],
            'buka_halaman_eksekusi' => ['nullable', 'boolean'],
        ], [
            'keputusan.in' => 'Operator Aset hanya dapat memulai eksekusi pengajuan yang sudah didisposisikan.',
            'catatan.max' => 'Catatan operasional maksimal 1000 karakter.',
        ]);

        $this->disposisi->prosesOperator(
            $pengajuan,
            $request->user()->id_pengguna,
            $validated['keputusan'] ?? 'proses',
            $validated['catatan'] ?? ''
        );

        $targetEksekusi = $this->targetHalamanEksekusi($pengajuan->jenis_pengajuan);
        $pesan = "Pengajuan {$pengajuan->nomor_pengajuan} mulai dieksekusi (status: Sedang Diproses). Silakan lanjutkan pada menu {$targetEksekusi['nama']}.";

        if ($request->boolean('buka_halaman_eksekusi')) {
            return redirect()->to($targetEksekusi['url'])->with('status', $pesan);
        }

        return redirect()->route('pemeriksaan.index')->with('status', $pesan);
    }

    /**
     * Petakan jenis pengajuan ke rute dan label halaman eksekusi operasional terkait.
     *
     * @return array{nama: string, label: string, url: string}
     */
    private function targetHalamanEksekusi(string $jenisPengajuan): array
    {
        return match ($jenisPengajuan) {
            'pengadaan' => [
                'nama' => 'Penerimaan Aset',
                'label' => 'Buka Penerimaan Aset',
                'url' => route('penerimaan.index'),
            ],
            'mutasi' => [
                'nama' => 'Mutasi Aset',
                'label' => 'Buka Mutasi Aset',
                'url' => route('mutasi.index'),
            ],
            'penghapusan', 'pengembalian' => [
                'nama' => 'Pengembalian & Penghapusan',
                'label' => 'Buka Pengembalian & Penghapusan',
                'url' => route('penghapusan.index'),
            ],
            'perbaikan' => [
                'nama' => 'Perbaikan Aset',
                'label' => 'Buka Perbaikan Aset',
                'url' => route('perbaikan.index'),
            ],
            default => [
                'nama' => 'Penerimaan Aset',
                'label' => 'Buka Halaman Eksekusi',
                'url' => route('penerimaan.index'),
            ],
        };
    }

    // ─────────────────────────────────────────────────────────────
    // 6. PENGAJUAN PENGADAAN LANGSUNG DEKAN / WAKIL DEKAN II (AUTO-APPROVE -> KEPALA KANTOR)
    // ─────────────────────────────────────────────────────────────

    public function createPengadaanPimpinan(Request $request): Response
    {
        $isDekan = $request->routeIs('dekan.*');

        return Inertia::render('Pengajuan/PengadaanPimpinanCreate', [
            'peranLabel' => $isDekan ? 'Dekan' : 'Wakil Dekan II',
            'postRoute' => route($isDekan ? 'dekan.pengadaan.store' : 'pimpinan.pengadaan.store'),
            'kembaliRoute' => route($isDekan ? 'dekan.persetujuan' : 'pimpinan.persetujuan'),
            'referensi' => $this->referensiTitipan(),
        ]);
    }

    public function storePengadaanPimpinan(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'perihal' => ['required', 'string', 'max:200'],
            'sumber_dana' => ['nullable', 'string', 'max:100'],
            'id_ruangan' => ['nullable', 'integer', 'exists:ruangan,id_ruangan'],
            'alasan' => ['required', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.id_kategori' => ['required', 'integer', 'exists:kategori_aset,id_kategori'],
            'items.*.nama_barang' => ['required', 'string', 'max:150'],
            'items.*.spesifikasi' => ['required', 'string'],
            'items.*.jumlah' => ['required', 'integer', 'min:1'],
            'items.*.harga_satuan' => ['required', 'numeric', 'min:0'],
        ], [
            'perihal.required' => 'Perihal pengajuan wajib diisi.',
            'alasan.required' => 'Alasan kebutuhan wajib diisi.',
            'items.required' => 'Minimal satu barang harus diusulkan.',
            'items.*.id_kategori.required' => 'Kategori aset wajib dipilih.',
            'items.*.nama_barang.required' => 'Nama barang wajib diisi.',
            'items.*.spesifikasi.required' => 'Spesifikasi barang wajib diisi.',
        ]);

        $pengajuan = $this->disposisi->buatPengajuanPengadaanPimpinan($request->user(), $validated);
        $targetRoute = $request->routeIs('dekan.*') ? 'dekan.persetujuan' : 'pimpinan.persetujuan';

        return redirect()->route($targetRoute)
            ->with('status', "Pengajuan pengadaan {$pengajuan->nomor_pengajuan} berhasil dibuat (auto-approve tingkat pimpinan) dan langsung masuk ke antrean Kepala Kantor.");
    }

    // ─────────────────────────────────────────────────────────────
    // 7. TITIPAN PENGAJUAN DARI DEKAN/PIMPINAN (via Kakan / Kasi Aset)
    // ─────────────────────────────────────────────────────────────

    public function storeTitipanPimpinan(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'atas_nama' => ['required', 'string', 'max:150'],
            'perihal' => ['required', 'string', 'max:200'],
            'sumber_dana' => ['nullable', 'string', 'max:100'],
            'id_ruangan' => ['nullable', 'integer', 'exists:ruangan,id_ruangan'],
            'alasan' => ['required', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.id_kategori' => ['required', 'integer', 'exists:kategori_aset,id_kategori'],
            'items.*.nama_barang' => ['required', 'string', 'max:150'],
            'items.*.spesifikasi' => ['required', 'string'],
            'items.*.jumlah' => ['required', 'integer', 'min:1'],
            'items.*.harga_satuan' => ['required', 'numeric', 'min:0'],
        ], [
            'atas_nama.required' => 'Nama pimpinan pengusul wajib diisi.',
            'perihal.required' => 'Perihal pengajuan wajib diisi.',
            'alasan.required' => 'Alasan kebutuhan wajib diisi.',
            'items.required' => 'Minimal satu barang harus diusulkan.',
        ]);

        $pengajuan = $this->disposisi->buatPengajuanTitipanPimpinan($request->user(), $validated);

        $targetRoute = $request->routeIs('kasi-aset.*')
            ? 'kasi-aset.pengajuan'
            : 'kepala-kantor.pengajuan';

        return redirect()->route($targetRoute)
            ->with('status', "Pengajuan titipan pimpinan ({$pengajuan->nomor_pengajuan}) berhasil dibuat dan masuk alur disposisi Dekan.");
    }

    // ─────────────────────────────────────────────────────────────
    // HELPER INTERNAL
    // ─────────────────────────────────────────────────────────────

    private function baseQuery(Request $request)
    {
        $query = Pengajuan::query()
            ->with(['pemohon.unit', 'itemPengadaan', 'itemPerbaikan', 'riwayatStatus'])
            ->where('status', '!=', 'draft')
            ->orderByDesc('tanggal_pengajuan')
            ->orderByDesc('id_pengajuan');

        if ($request->filled('jenis')) {
            $query->where('jenis_pengajuan', $request->jenis);
        }

        if ($request->filled('q')) {
            $keyword = '%' . $request->q . '%';
            $query->where(function ($q) use ($keyword) {
                $q->where('nomor_pengajuan', 'like', $keyword)
                    ->orWhere('keterangan', 'like', $keyword)
                    ->orWhereHas('pemohon', fn ($qp) => $qp->where('nama_lengkap', 'like', $keyword));
            });
        }

        return $query;
    }

    private function paginateRingkas($query)
    {
        return $query->paginate(10)->withQueryString()->through(function (Pengajuan $p) {
            $meta = PengajuanFormatterService::getStatusMeta($p->status, $p->is_revisi);
            $riwayatTerakhir = $p->riwayatStatus->sortByDesc('id_riwayat_status')->first();

            return [
                'id_pengajuan' => $p->id_pengajuan,
                'nomor_pengajuan' => $p->nomor_pengajuan,
                'jenis_pengajuan' => $p->jenis_pengajuan,
                'jenis_label' => $p->jenis_pengajuan === 'penghapusan' ? 'Pengembalian & Penghapusan' : ucfirst($p->jenis_pengajuan),
                'pemohon_nama' => $p->pemohon?->nama_lengkap ?? '-',
                'unit_nama' => $p->pemohon?->unit?->nama_unit ?? '-',
                'keterangan_singkat' => $this->formatter->ambilPerihal($p->keterangan),
                'tanggal_pengajuan' => $p->tanggal_pengajuan?->format('d M Y') ?? '-',
                'tanggal_rekomendasi' => $riwayatTerakhir?->waktu?->format('d M Y') ?? '-',
                'total_estimasi' => $this->formatter->hitungTotalEstimasi($p),
                'status' => $p->status,
                'status_label' => $meta['label'],
                'status_nada' => $meta['nada'],
            ];
        });
    }

    private function normalisasiTab(string $tab, array $valid): string
    {
        return in_array($tab, $valid, true) ? $tab : $valid[0];
    }

    private function tolakDraft(Pengajuan $pengajuan): void
    {
        if ($pengajuan->status === 'draft') {
            abort(404, 'Pengajuan berstatus draf tidak dapat diakses.');
        }
    }

    /**
     * @param  list<string>  $opsi
     * @return array{keputusan: string, catatan?: ?string}
     */
    private function validasiKeputusan(Request $request, array $opsi, bool $wajibCatatanSelalu = false): array
    {
        $keputusan = (string) $request->input('keputusan');
        $wajibCatatan = $wajibCatatanSelalu || in_array($keputusan, ['tolak', 'kembalikan'], true);

        return $request->validate([
            'keputusan' => ['required', 'string', 'in:' . implode(',', $opsi)],
            'catatan' => [$wajibCatatan ? 'required' : 'nullable', 'string', 'max:1000'],
        ], [
            'keputusan.required' => 'Pilih keputusan disposisi terlebih dahulu.',
            'keputusan.in' => 'Keputusan disposisi tidak valid.',
            'catatan.required' => 'Alasan atau catatan wajib diisi untuk keputusan ini.',
            'catatan.max' => 'Catatan maksimal 1000 karakter.',
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function extractFilters(Request $request, string $tab): array
    {
        return [
            'q' => (string) ($request->q ?? ''),
            'jenis' => (string) ($request->jenis ?? ''),
            'tab' => $tab,
        ];
    }

    /**
     * @return array{kategoriAset: mixed, daftarRuangan: mixed}
     */
    private function referensiTitipan(): array
    {
        return [
            'kategoriAset' => KategoriAset::query()->orderBy('nama_kategori')->get(['id_kategori', 'kode_kategori', 'nama_kategori']),
            'daftarRuangan' => Ruangan::query()->orderBy('nomor_ruangan')->get(['id_ruangan', 'nomor_ruangan', 'nama_ruangan']),
        ];
    }
}
