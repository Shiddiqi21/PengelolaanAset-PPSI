<?php

namespace App\Http\Controllers;

use App\Models\Aset;
use App\Models\Dokumen;
use App\Models\ItemMutasi;
use App\Models\ItemPengadaan;
use App\Models\ItemPenghapusan;
use App\Models\ItemPerbaikan;
use App\Models\KategoriAset;
use App\Models\Pengajuan;
use App\Models\RiwayatStatusPengajuan;
use App\Models\Ruangan;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\PengajuanStatusService;
use App\Support\PeranNama;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PengajuanController extends Controller
{
    public function __construct(
        protected PengajuanStatusService $statusService
    ) {}

    /**
     * Cek apakah Kepala Unit (role:pemohon) berhak mengakses/menampung pengajuan ini.
     * Kepala Unit dapat mengakses pengajuan miliknya sendiri ATAU usulan yang dikirim
     * oleh Pegawai/Dosen dari unit kerja yang sama.
     */
    protected function berhakAksesKepalaUnit(User $user, Pengajuan $pengajuan): bool
    {
        if ((int) $pengajuan->id_pemohon === (int) $user->id_pengguna) {
            return true;
        }

        if (! $user->id_unit) {
            return false;
        }

        $pengajuan->loadMissing('pemohon.peran', 'pemohon.semuaPeran');
        $pembuat = $pengajuan->pemohon;

        if (! $pembuat || (int) $pembuat->id_unit !== (int) $user->id_unit) {
            return false;
        }

        // Hanya menampung usulan dari akun Pegawai/Dosen (bukan Kepala Unit lain)
        return ! $pembuat->hasRole('pemohon');
    }

    // ─────────────────────────────────────────────────────────────
    // 1. KEPALA UNIT (role:pemohon)
    // ─────────────────────────────────────────────────────────────

    /**
     * Tampilkan daftar seluruh pengajuan milik Kepala Unit beserta usulan tampungan dari Pegawai unitnya.
     */
    public function indexPemohon(Request $request): Response
    {
        $user = $request->user();

        $query = Pengajuan::query()
            ->where(function ($q) use ($user) {
                $q->where('id_pemohon', $user->id_pengguna);

                if ($user->id_unit) {
                    $q->orWhereHas('pemohon', function ($qp) use ($user) {
                        $qp->where('id_unit', $user->id_unit)
                            ->whereDoesntHave('semuaPeran', fn ($qr) => $qr->where('nama_peran', PeranNama::PEMOHON));
                    });
                }
            })
            ->with(['pemohon', 'itemPengadaan', 'itemPerbaikan', 'itemMutasi', 'itemPenghapusan', 'riwayatStatus'])
            ->orderByDesc('tanggal_pengajuan')
            ->orderByDesc('id_pengajuan');

        if ($request->filled('jenis')) {
            $query->where('jenis_pengajuan', $request->jenis);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('q')) {
            $keyword = '%' . $request->q . '%';
            $query->where(function ($q) use ($keyword) {
                $q->where('nomor_pengajuan', 'like', $keyword)
                    ->orWhere('keterangan', 'like', $keyword)
                    ->orWhereHas('pemohon', fn ($qp) => $qp->where('nama_lengkap', 'like', $keyword));
            });
        }

        $daftarPengajuan = $query->paginate(10)->withQueryString()->through(function (Pengajuan $p) use ($user) {
            $isRevisi = $p->is_revisi;
            $meta = self::getStatusMeta($p->status, $isRevisi);
            $totalEstimasi = $this->hitungTotalEstimasi($p);
            $isTampunganPegawai = (int) $p->id_pemohon !== (int) $user->id_pengguna
                || str_contains($p->keterangan ?? '', 'Pengusul Awal (Pegawai/Dosen):');

            return [
                'id_pengajuan' => $p->id_pengajuan,
                'nomor_pengajuan' => $p->nomor_pengajuan,
                'jenis_pengajuan' => $p->jenis_pengajuan,
                'jenis_label' => ucfirst($p->jenis_pengajuan),
                'tanggal_pengajuan' => $p->tanggal_pengajuan?->format('d M Y') ?? '-',
                'keterangan_singkat' => $this->ambilPerihal($p->keterangan),
                'keterangan' => $p->keterangan,
                'pengusul_nama' => $p->pemohon?->nama_lengkap ?? '-',
                'is_tampungan_pegawai' => $isTampunganPegawai,
                'jumlah_dokumen' => $p->dokumen()->count(),
                'items' => $this->formatItems($p),
                'total_estimasi' => $totalEstimasi,
                'status' => $p->status,
                'is_revisi' => $isRevisi,
                'status_label' => $isTampunganPegawai && $p->status === 'draft' && ! $isRevisi
                    ? 'Tampungan Usulan Unit'
                    : $meta['label'],
                'status_nada' => $meta['nada'],
            ];
        });

        // Hitung jumlah usulan tampungan dari pegawai/dosen di unit yang masih menunggu ditindaklanjuti (status: draft)
        $jumlahTampunganMenunggu = Pengajuan::query()
            ->where('status', 'draft')
            ->where(function ($q) use ($user) {
                if ($user->id_unit) {
                    $q->whereHas('pemohon', function ($qp) use ($user) {
                        $qp->where('id_unit', $user->id_unit)
                            ->whereDoesntHave('semuaPeran', fn ($qr) => $qr->where('nama_peran', PeranNama::PEMOHON));
                    });
                } else {
                    $q->whereRaw('1 = 0');
                }
            })
            ->count();

        return Inertia::render('Pengajuan/Index', [
            'daftarPengajuan' => $daftarPengajuan,
            'jumlahTampunganMenunggu' => $jumlahTampunganMenunggu,
            'filters' => [
                'q' => $request->q ?? '',
                'jenis' => $request->jenis ?? '',
                'status' => $request->status ?? '',
            ],
        ]);
    }

    /**
     * Tampilkan detail pengajuan dan pelacakan status milik Kepala Unit / tampungan unit.
     */
    public function showPemohon(Request $request, Pengajuan $pengajuan): Response
    {
        if (! $this->berhakAksesKepalaUnit($request->user(), $pengajuan)) {
            abort(403, 'Anda tidak memiliki hak akses untuk melihat pengajuan ini.');
        }

        $detail = $this->formatPengajuanDetail($pengajuan);

        return Inertia::render('Pengajuan/Show', [
            'pengajuan' => $detail,
        ]);
    }

    /**
     * Kirim draf pengajuan oleh Kepala Unit ke Fakultas (draft -> diajukan).
     */
    public function kirimDraft(Request $request, Pengajuan $pengajuan): RedirectResponse
    {
        $user = $request->user();

        if (! $this->berhakAksesKepalaUnit($user, $pengajuan)) {
            abort(403, 'Anda tidak memiliki akses ke pengajuan ini.');
        }

        if ($pengajuan->status !== 'draft') {
            abort(422, 'Hanya pengajuan draf yang dapat dikirim.');
        }

        if ($pengajuan->jenis_pengajuan === 'pengadaan' && $pengajuan->dokumen()->count() < 1) {
            return redirect()->route('pemohon.pengajuan.show', $pengajuan->id_pengajuan)
                ->withErrors([
                    'status' => 'Pengajuan tidak dapat dikirim karena belum ada dokumen lampiran (RAB/spesifikasi). Silakan klik Edit pengajuan untuk mengunggah berkas terlebih dahulu.',
                ]);
        }

        if ($pengajuan->jenis_pengajuan === 'mutasi' && $pengajuan->dokumen()->count() < 1) {
            return redirect()->route('pemohon.pengajuan.show', $pengajuan->id_pengajuan)
                ->withErrors([
                    'status' => 'Pengajuan mutasi tidak dapat dikirim karena belum ada dokumen persetujuan/pendukung yang dilampirkan. Silakan klik Edit pengajuan untuk mengunggah berkas terlebih dahulu.',
                ]);
        }

        if ($pengajuan->jenis_pengajuan === 'penghapusan' && $pengajuan->dokumen()->count() < 1) {
            return redirect()->route('pemohon.pengajuan.show', $pengajuan->id_pengajuan)
                ->withErrors([
                    'status' => 'Pengajuan penghapusan tidak dapat dikirim karena belum ada dokumen foto fisik atau surat usulan yang dilampirkan. Silakan klik Edit pengajuan untuk mengunggah berkas terlebih dahulu.',
                ]);
        }

        // Jika berasal dari tampungan usulan pegawai unit, saat Kepala Unit mengirim resmi ke Fakultas
        // pengajuan diambil alih atas nama Kepala Unit sebagai pengaju resmi unit
        $catatanKirim = null;
        if ((int) $pengajuan->id_pemohon !== (int) $user->id_pengguna) {
            $namaPengusulAwal = $pengajuan->pemohon?->nama_lengkap ?? 'Pegawai Unit';
            $pengajuan->update(['id_pemohon' => $user->id_pengguna]);
            $catatanKirim = "Usulan dari {$namaPengusulAwal} telah ditampung, disetujui Kepala Unit ({$user->nama_lengkap}), dan diajukan resmi ke Fakultas.";
        }

        $this->statusService->kirimDraft($pengajuan, $user->id_pengguna, $catatanKirim);

        return redirect()->route('pemohon.pengajuan.show', $pengajuan->id_pengajuan)
            ->with('status', 'Pengajuan berhasil dikirim.');
    }

    // ─────────────────────────────────────────────────────────────
    // 1B. USULAN PEGAWAI / DOSEN KE KEPALA UNIT (role:pegawai)
    // ─────────────────────────────────────────────────────────────

    /**
     * Halaman Pegawai/Dosen untuk menyampaikan usulan kebutuhan/perbaikan aset agar ditampung Kepala Unit.
     */
    public function indexPegawai(Request $request): Response
    {
        $user = $request->user()->load(['unit', 'subUnit']);

        $kategoriAset = KategoriAset::query()
            ->orderBy('nama_kategori')
            ->get(['id_kategori', 'kode_kategori', 'nama_kategori']);

        $ruanganUnit = Ruangan::query()
            ->when($user->id_unit, fn ($q) => $q->where('id_unit', $user->id_unit))
            ->orderBy('nomor_ruangan')
            ->get(['id_ruangan', 'nomor_ruangan', 'nama_ruangan']);

        $asetUnit = Aset::query()
            ->where('status_aset', 'aktif')
            ->when($user->id_unit, function ($q) use ($user) {
                $q->whereHas('penempatanAktif', function ($qp) use ($user) {
                    $qp->where('id_pengguna_pj', $user->id_pengguna)
                        ->orWhereHas('ruangan', fn ($qr) => $qr->where('id_unit', $user->id_unit));
                });
            })
            ->with([
                'kategori:id_kategori,nama_kategori',
                'penempatanAktif.ruangan.gedung',
                'penempatanAktif.penanggungJawab:id_pengguna,nama_lengkap',
            ])
            ->orderBy('nama_barang')
            ->get()
            ->map(function (Aset $a) {
                $penempatan = $a->penempatanAktif;
                $ruangan = $penempatan?->ruangan;
                $gedung = $ruangan?->gedung;
                $pj = $penempatan?->penanggungJawab;

                return [
                    'id_aset' => $a->id_aset,
                    'kode_aset' => $a->kode_aset,
                    'nama_barang' => $a->nama_barang,
                    'merek_tipe' => $a->merek_tipe ?? '-',
                    'kategori' => $a->kategori?->nama_kategori ?? '-',
                    'kondisi' => $a->kondisi,
                    'tahun_perolehan' => $a->tahun_perolehan ?? '-',
                    'harga_perolehan' => (float) ($a->harga_perolehan ?? 0),
                    'spesifikasi' => $a->spesifikasi,
                    'lokasi' => $ruangan
                        ? "{$ruangan->nama_ruangan} (R. {$ruangan->nomor_ruangan})"
                        : 'Belum ditempatkan',
                    'id_ruangan_asal' => $penempatan?->id_ruangan,
                    'ruangan_asal_nama' => $ruangan
                        ? ($gedung ? "{$gedung->nama_gedung} - {$ruangan->nama_ruangan}" : $ruangan->nama_ruangan)
                        : 'Belum ditentukan',
                    'id_pengguna_pj_asal' => $penempatan?->id_pengguna_pj,
                    'pj_asal_nama' => $pj?->nama_lengkap ?? 'Belum ditentukan',
                ];
            });

        $daftarRuangan = Ruangan::query()
            ->with(['gedung', 'unit'])
            ->orderBy('nama_ruangan')
            ->get()
            ->map(fn (Ruangan $r) => [
                'id_ruangan' => $r->id_ruangan,
                'nomor_ruangan' => $r->nomor_ruangan,
                'nama_ruangan' => $r->nama_ruangan,
                'gedung_nama' => $r->gedung?->nama_gedung ?? '-',
                'unit_nama' => $r->unit?->nama_unit ?? '-',
                'label' => ($r->gedung ? "{$r->gedung->nama_gedung} - " : '') . "{$r->nomor_ruangan} ({$r->nama_ruangan})",
            ]);

        $daftarPengguna = User::query()
            ->where('is_aktif', true)
            ->orderBy('nama_lengkap')
            ->get(['id_pengguna', 'nama_lengkap', 'nip', 'email']);

        $kepalaUnit = User::query()
            ->where('is_aktif', true)
            ->when($user->id_unit, fn ($q) => $q->where('id_unit', $user->id_unit))
            ->whereHas('semuaPeran', fn ($q) => $q->where('nama_peran', PeranNama::PEMOHON))
            ->first(['id_pengguna', 'nama_lengkap', 'nip']);

        $riwayatUsulan = Pengajuan::query()
            ->where(function ($q) use ($user) {
                $q->where('id_pemohon', $user->id_pengguna)
                    ->orWhereHas('riwayatStatus', fn ($qr) => $qr->where('id_pengguna', $user->id_pengguna));
            })
            ->with(['pemohon', 'itemPengadaan', 'itemPerbaikan.aset', 'itemMutasi.aset', 'itemPenghapusan.aset', 'riwayatStatus'])
            ->orderByDesc('id_pengajuan')
            ->get()
            ->map(function (Pengajuan $p) {
                $isRevisi = $p->is_revisi;
                $meta = self::getStatusMeta($p->status, $isRevisi);
                $labelStatus = $p->status === 'draft' && ! $isRevisi
                    ? 'Ditampung Kepala Unit'
                    : $meta['label'];

                return [
                    'id_pengajuan' => $p->id_pengajuan,
                    'nomor_pengajuan' => $p->nomor_pengajuan,
                    'jenis_pengajuan' => $p->jenis_pengajuan,
                    'jenis_label' => ucfirst($p->jenis_pengajuan),
                    'tanggal_pengajuan' => $p->tanggal_pengajuan?->format('d M Y') ?? '-',
                    'perihal' => $this->ambilPerihal($p->keterangan),
                    'penanggung_jawab_usulan' => $p->pemohon?->nama_lengkap ?? '-',
                    'items' => $this->formatItems($p),
                    'total_estimasi' => $this->hitungTotalEstimasi($p),
                    'status' => $p->status,
                    'status_label' => $labelStatus,
                    'status_nada' => $p->status === 'draft' && ! $isRevisi ? 'info' : $meta['nada'],
                ];
            });

        return Inertia::render('Pegawai/Usulan/Index', [
            'pegawai' => [
                'id_pengguna' => $user->id_pengguna,
                'nama_lengkap' => $user->nama_lengkap,
                'nip' => $user->nip ?? '-',
                'unit_nama' => $user->unit?->nama_unit ?? 'Fakultas Teknologi Informasi',
                'sub_unit_nama' => $user->subUnit?->nama_sub_unit ?? 'Unit Kerja',
            ],
            'kepalaUnit' => $kepalaUnit ? [
                'nama_lengkap' => $kepalaUnit->nama_lengkap,
                'nip' => $kepalaUnit->nip ?? '-',
            ] : null,
            'kategoriAset' => $kategoriAset,
            'ruanganUnit' => $ruanganUnit,
            'asetUnit' => $asetUnit,
            'daftarRuangan' => $daftarRuangan,
            'daftarPengguna' => $daftarPengguna,
            'riwayatUsulan' => $riwayatUsulan,
        ]);
    }

    /**
     * Simpan usulan kebutuhan pengadaan dari Pegawai/Dosen untuk ditampung oleh Kepala Unit (status: draft).
     */
    public function storeUsulanPengadaanPegawai(Request $request): RedirectResponse
    {
        $user = $request->user()->load(['unit', 'subUnit']);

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
            'lampiran' => ['nullable', 'array'],
            'lampiran.*' => ['file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ], [
            'perihal.required' => 'Perihal usulan kebutuhan wajib diisi.',
            'alasan.required' => 'Alasan kebutuhan wajib diisi.',
            'items.required' => 'Minimal satu barang harus diisi.',
        ]);

        $pengajuan = DB::transaction(function () use ($request, $user, $validated) {
            $tahun = now()->format('Y');
            $prefix = "PGD-{$tahun}-";
            $terakhir = Pengajuan::query()
                ->where('nomor_pengajuan', 'like', "{$prefix}%")
                ->lockForUpdate()
                ->orderByDesc('nomor_pengajuan')
                ->value('nomor_pengajuan');

            $urut = 1;
            if ($terakhir && preg_match('/^PGD-\d{4}-(\d{4})$/', $terakhir, $m)) {
                $urut = ((int) $m[1]) + 1;
            }
            $nomor = $prefix . str_pad((string) $urut, 4, '0', STR_PAD_LEFT);
            while (Pengajuan::query()->where('nomor_pengajuan', $nomor)->exists()) {
                $urut++;
                $nomor = $prefix . str_pad((string) $urut, 4, '0', STR_PAD_LEFT);
            }

            $unitPengusul = $user->unit?->nama_unit ?? '-';
            if ($user->subUnit) {
                $unitPengusul .= " ({$user->subUnit->nama_sub_unit})";
            }

            $sumberDana = ! empty($validated['sumber_dana']) ? $validated['sumber_dana'] : "RKAT FTI {$tahun}";

            $keteranganParts = [
                "Perihal: {$validated['perihal']}",
                "Unit Pengusul: {$unitPengusul}",
                "Pengusul Awal (Pegawai/Dosen): {$user->nama_lengkap} (NIP: " . ($user->nip ?? '-') . ")",
                "Sumber Dana: {$sumberDana}",
            ];

            if (! empty($validated['id_ruangan'])) {
                $r = Ruangan::find($validated['id_ruangan']);
                if ($r) {
                    $keteranganParts[] = "Lokasi Penempatan: {$r->nomor_ruangan} - {$r->nama_ruangan}";
                }
            }

            $keteranganParts[] = "Alasan & Manfaat: {$validated['alasan']}";

            $pengajuan = Pengajuan::query()->create([
                'id_pemohon' => $user->id_pengguna,
                'nomor_pengajuan' => $nomor,
                'jenis_pengajuan' => 'pengadaan',
                'tanggal_pengajuan' => now(),
                'keterangan' => implode("\n", $keteranganParts),
                'status' => 'draft',
            ]);

            foreach ($validated['items'] as $item) {
                $jumlah = (int) $item['jumlah'];
                $harga = (float) $item['harga_satuan'];

                ItemPengadaan::query()->create([
                    'id_pengajuan' => $pengajuan->id_pengajuan,
                    'id_kategori' => $item['id_kategori'],
                    'nama_barang' => $item['nama_barang'],
                    'spesifikasi' => $item['spesifikasi'],
                    'jumlah' => $jumlah,
                    'estimasi_anggaran' => $jumlah * $harga,
                ]);
            }

            if ($request->hasFile('lampiran')) {
                foreach ($request->file('lampiran') as $berkas) {
                    $path = $berkas->store('dokumen/pengadaan', 'public');
                    Dokumen::query()->create([
                        'id_pengajuan' => $pengajuan->id_pengajuan,
                        'id_aset' => null,
                        'id_pengunggah' => $user->id_pengguna,
                        'jenis_dokumen' => 'surat_pengajuan',
                        'nama_file' => Str::limit($berkas->getClientOriginalName(), 145),
                        'path_file' => $path,
                        'tanggal_unggah' => now(),
                    ]);
                }
            }

            RiwayatStatusPengajuan::query()->create([
                'id_pengajuan' => $pengajuan->id_pengajuan,
                'id_pengguna' => $user->id_pengguna,
                'status_baru' => 'draft',
                'catatan' => "Usulan kebutuhan aset disampaikan oleh {$user->nama_lengkap} (Pegawai/Dosen) dan ditampung oleh Kepala Unit.",
                'waktu' => now(),
            ]);

            ActivityLogger::record(
                'usulan_pegawai_ke_unit',
                'pengajuan',
                $pengajuan->id_pengajuan,
                "Usulan pengadaan {$nomor} dikirim oleh Pegawai/Dosen {$user->nama_lengkap} untuk ditampung Kepala Unit",
                $user->id_pengguna
            );

            return $pengajuan;
        });

        return redirect()
            ->route('pegawai.riwayat-pengajuan')
            ->with('status', "Usulan kebutuhan aset ({$pengajuan->nomor_pengajuan}) berhasil dikirim dan telah ditampung di daftar pengajuan Kepala Unit.");
    }

    /**
     * Simpan usulan perbaikan aset dari Pegawai/Dosen untuk ditampung oleh Kepala Unit (status: draft).
     * Mendukung satu atau banyak barang sekaligus beserta unggah foto bukti kerusakan.
     */
    public function storeUsulanPerbaikanPegawai(Request $request): RedirectResponse
    {
        $user = $request->user()->load(['unit', 'subUnit']);

        if (! $request->has('items') && $request->has('id_aset')) {
            $request->merge([
                'items' => [
                    [
                        'id_aset' => $request->input('id_aset'),
                        'tingkat_kerusakan' => $request->input('tingkat_kerusakan'),
                        'deskripsi_kerusakan' => $request->input('deskripsi_kerusakan'),
                        'lokasi_fisik' => $request->input('lokasi_fisik'),
                        'foto_kerusakan' => $request->file('foto_kerusakan'),
                    ],
                ],
            ]);
        }

        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.id_aset' => ['required', 'integer', 'distinct', 'exists:aset,id_aset'],
            'items.*.tingkat_kerusakan' => ['nullable', 'string', 'in:kurang_baik,rusak_berat'],
            'items.*.deskripsi_kerusakan' => ['required', 'string', 'max:1500'],
            'items.*.lokasi_fisik' => ['nullable', 'string', 'max:255'],
            'items.*.foto_kerusakan' => ['nullable', 'file', 'image', 'mimes:jpeg,jpg,png,webp', 'max:2048'],
            'keterangan' => ['nullable', 'string', 'max:1000'],
        ], [
            'items.required' => 'Minimal satu aset yang mengalami kerusakan harus dipilih.',
            'items.*.id_aset.required' => 'Pilih aset yang mengalami kerusakan.',
            'items.*.id_aset.distinct' => 'Aset yang sama tidak boleh dipilih lebih dari satu kali.',
            'items.*.deskripsi_kerusakan.required' => 'Deskripsi kerusakan wajib diisi.',
            'items.*.foto_kerusakan.image' => 'Bukti kerusakan harus berupa berkas gambar.',
            'items.*.foto_kerusakan.max' => 'Ukuran foto kerusakan maksimal 2 MB per barang.',
        ]);

        $itemsInput = $validated['items'];
        $asetIds = collect($itemsInput)->pluck('id_aset')->unique()->values();
        $asetMap = Aset::query()->whereIn('id_aset', $asetIds)->get()->keyBy('id_aset');

        $pengajuan = DB::transaction(function () use ($request, $user, $validated, $itemsInput, $asetMap) {
            $tahun = now()->format('Y');
            $prefix = "PRB-{$tahun}-";
            $terakhir = Pengajuan::query()
                ->where('nomor_pengajuan', 'like', "{$prefix}%")
                ->lockForUpdate()
                ->orderByDesc('nomor_pengajuan')
                ->value('nomor_pengajuan');

            $urut = 1;
            if ($terakhir && preg_match('/^PRB-\d{4}-(\d{4})$/', $terakhir, $m)) {
                $urut = ((int) $m[1]) + 1;
            }
            $nomor = $prefix . str_pad((string) $urut, 4, '0', STR_PAD_LEFT);
            while (Pengajuan::query()->where('nomor_pengajuan', $nomor)->exists()) {
                $urut++;
                $nomor = $prefix . str_pad((string) $urut, 4, '0', STR_PAD_LEFT);
            }

            $unitPengusul = $user->unit?->nama_unit ?? '-';
            if ($user->subUnit) {
                $unitPengusul .= " ({$user->subUnit->nama_sub_unit})";
            }

            $jumlahBarang = count($itemsInput);
            if ($jumlahBarang === 1) {
                $asetPertama = $asetMap->get((int) $itemsInput[0]['id_aset']);
                $perihalText = "Perbaikan {$asetPertama->nama_barang} ({$asetPertama->kode_aset})";
            } else {
                $namaDaftar = collect($itemsInput)
                    ->map(fn ($it) => $asetMap->get((int) $it['id_aset'])?->nama_barang)
                    ->filter()
                    ->take(2)
                    ->implode(', ');
                $sisa = $jumlahBarang - 2;
                $ekor = $sisa > 0 ? " dan {$sisa} aset lainnya" : '';
                $perihalText = "Perbaikan {$jumlahBarang} Aset ({$namaDaftar}{$ekor})";
            }

            $keteranganParts = [
                "Perihal: {$perihalText}",
                "Unit Pengusul: {$unitPengusul}",
                "Pengusul Awal (Pegawai/Dosen): {$user->nama_lengkap} (NIP: " . ($user->nip ?? '-') . ")",
            ];

            if (! empty($validated['keterangan'])) {
                $keteranganParts[] = "Catatan Tambahan: {$validated['keterangan']}";
            }

            $pengajuan = Pengajuan::query()->create([
                'id_pemohon' => $user->id_pengguna,
                'nomor_pengajuan' => $nomor,
                'jenis_pengajuan' => 'perbaikan',
                'tanggal_pengajuan' => now(),
                'keterangan' => implode("\n", $keteranganParts),
                'status' => 'draft',
            ]);

            foreach ($itemsInput as $index => $itemData) {
                $aset = $asetMap->get((int) $itemData['id_aset']);
                if (! $aset) {
                    continue;
                }

                $fotoPath = null;
                $fileFoto = $request->file("items.{$index}.foto_kerusakan");
                if (! $fileFoto && $index === 0 && $request->hasFile('foto_kerusakan')) {
                    $fileFoto = $request->file('foto_kerusakan');
                }

                if ($fileFoto) {
                    $fotoPath = $fileFoto->store('kerusakan', 'public');
                }

                $deskripsi = trim((string) $itemData['deskripsi_kerusakan']);
                if (! empty($itemData['lokasi_fisik'])) {
                    $deskripsi .= "\n(Lokasi Fisik: " . trim((string) $itemData['lokasi_fisik']) . ')';
                }

                ItemPerbaikan::query()->create([
                    'id_pengajuan' => $pengajuan->id_pengajuan,
                    'id_aset' => $aset->id_aset,
                    'deskripsi_kerusakan' => $deskripsi,
                    'foto_kerusakan_path' => $fotoPath,
                    'status_perbaikan' => 'menunggu',
                ]);
            }

            RiwayatStatusPengajuan::query()->create([
                'id_pengajuan' => $pengajuan->id_pengajuan,
                'id_pengguna' => $user->id_pengguna,
                'status_baru' => 'draft',
                'catatan' => "Laporan kerusakan aset ({$jumlahBarang} barang) disampaikan oleh {$user->nama_lengkap} (Pegawai/Dosen) dan ditampung oleh Kepala Unit.",
                'waktu' => now(),
            ]);

            ActivityLogger::record(
                'usulan_perbaikan_pegawai_ke_unit',
                'pengajuan',
                $pengajuan->id_pengajuan,
                "Usulan perbaikan {$nomor} ({$jumlahBarang} barang) dikirim oleh Pegawai/Dosen {$user->nama_lengkap} untuk ditampung Kepala Unit",
                $user->id_pengguna
            );

            return $pengajuan;
        });

        return redirect()
            ->route('pegawai.riwayat-pengajuan')
            ->with('status', "Usulan perbaikan aset ({$pengajuan->nomor_pengajuan}) berhasil dikirim dan telah ditampung oleh Kepala Unit.");
    }

    /**
     * Simpan usulan mutasi aset dari Pegawai/Dosen untuk ditampung oleh Kepala Unit (status: draft).
     */
    public function storeUsulanMutasiPegawai(Request $request): RedirectResponse
    {
        $user = $request->user()->load(['unit', 'subUnit']);

        $validated = $request->validate([
            'perihal' => ['required', 'string', 'max:255'],
            'jenis_mutasi' => ['required', 'string', 'max:100'],
            'tanggal_mutasi' => ['required', 'date'],
            'alasan_mutasi' => ['required', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.id_aset' => ['required', 'integer', 'distinct', 'exists:aset,id_aset'],
            'items.*.id_ruangan_tujuan' => ['required', 'integer', 'exists:ruangan,id_ruangan'],
            'items.*.id_pengguna_pj_tujuan' => ['nullable', 'integer', 'exists:pengguna,id_pengguna'],
            'lampiran' => ['nullable', 'array'],
            'lampiran.*' => ['file', 'mimes:pdf,jpg,jpeg,png,doc,docx,xls,xlsx', 'max:10240'],
        ], [
            'perihal.required' => 'Perihal usulan mutasi wajib diisi.',
            'jenis_mutasi.required' => 'Jenis mutasi wajib dipilih.',
            'tanggal_mutasi.required' => 'Tanggal usulan pemindahan wajib diisi.',
            'alasan_mutasi.required' => 'Alasan dan pertimbangan mutasi wajib diisi.',
            'items.required' => 'Minimal satu aset wajib dipilih untuk usulan mutasi.',
            'items.*.id_aset.required' => 'Aset wajib dipilih.',
            'items.*.id_ruangan_tujuan.required' => 'Lokasi ruangan tujuan wajib dipilih.',
        ]);

        $pengajuan = DB::transaction(function () use ($request, $user, $validated) {
            $tahun = now()->format('Y');
            $prefix = "MTS-{$tahun}-";
            $terakhir = Pengajuan::query()
                ->where('nomor_pengajuan', 'like', "{$prefix}%")
                ->lockForUpdate()
                ->orderByDesc('nomor_pengajuan')
                ->value('nomor_pengajuan');

            $urut = 1;
            if ($terakhir && preg_match('/^MTS-\d{4}-(\d{4})$/', $terakhir, $m)) {
                $urut = ((int) $m[1]) + 1;
            }
            $nomor = $prefix . str_pad((string) $urut, 4, '0', STR_PAD_LEFT);
            while (Pengajuan::query()->where('nomor_pengajuan', $nomor)->exists()) {
                $urut++;
                $nomor = $prefix . str_pad((string) $urut, 4, '0', STR_PAD_LEFT);
            }

            $unitPengusul = $user->unit?->nama_unit ?? '-';
            if ($user->subUnit) {
                $unitPengusul .= " ({$user->subUnit->nama_sub_unit})";
            }

            $keteranganParts = [
                "Perihal: {$validated['perihal']}",
                "Unit Pengusul: {$unitPengusul}",
                "Pengusul Awal (Pegawai/Dosen): {$user->nama_lengkap} (NIP: " . ($user->nip ?? '-') . ")",
                "Jenis Mutasi: {$validated['jenis_mutasi']}",
                "Tanggal Usulan Pemindahan: {$validated['tanggal_mutasi']}",
                "Alasan & Manfaat: {$validated['alasan_mutasi']}",
            ];

            $pengajuan = Pengajuan::query()->create([
                'id_pemohon' => $user->id_pengguna,
                'nomor_pengajuan' => $nomor,
                'jenis_pengajuan' => 'mutasi',
                'tanggal_pengajuan' => now(),
                'keterangan' => implode("\n", $keteranganParts),
                'status' => 'draft',
            ]);

            foreach ($validated['items'] as $itemData) {
                ItemMutasi::query()->create([
                    'id_pengajuan' => $pengajuan->id_pengajuan,
                    'id_aset' => $itemData['id_aset'],
                    'id_ruangan_tujuan' => $itemData['id_ruangan_tujuan'],
                    'id_pengguna_pj' => $itemData['id_pengguna_pj_tujuan'] ?? null,
                ]);
            }

            if ($request->hasFile('lampiran')) {
                foreach ($request->file('lampiran') as $file) {
                    if (! $file->isValid()) {
                        continue;
                    }
                    $namaAsli = Str::limit($file->getClientOriginalName(), 145);
                    $namaSimpan = Str::uuid() . '.' . $file->getClientOriginalExtension();
                    $path = $file->storeAs("dokumen/mutasi/{$pengajuan->id_pengajuan}", $namaSimpan, 'public');

                    Dokumen::query()->create([
                        'id_pengajuan' => $pengajuan->id_pengajuan,
                        'id_pengunggah' => $user->id_pengguna,
                        'nama_file' => $namaAsli,
                        'path_file' => $path,
                        'jenis_dokumen' => 'surat_persetujuan',
                        'tanggal_unggah' => now(),
                    ]);
                }
            }

            $jumlahAset = count($validated['items']);

            RiwayatStatusPengajuan::query()->create([
                'id_pengajuan' => $pengajuan->id_pengajuan,
                'id_pengguna' => $user->id_pengguna,
                'status_baru' => 'draft',
                'catatan' => "Usulan mutasi aset ({$jumlahAset} aset) disampaikan oleh {$user->nama_lengkap} (Pegawai/Dosen) dan ditampung oleh Kepala Unit.",
                'waktu' => now(),
            ]);

            ActivityLogger::record(
                'usulan_mutasi_pegawai_ke_unit',
                'pengajuan',
                $pengajuan->id_pengajuan,
                "Usulan mutasi {$nomor} ({$jumlahAset} aset) dikirim oleh Pegawai/Dosen {$user->nama_lengkap} untuk ditampung Kepala Unit",
                $user->id_pengguna
            );

            return $pengajuan;
        });

        return redirect()
            ->route('pegawai.riwayat-pengajuan')
            ->with('status', "Usulan mutasi aset ({$pengajuan->nomor_pengajuan}) berhasil dikirim dan telah ditampung di daftar pengajuan Kepala Unit.");
    }

    /**
     * Simpan usulan penghapusan aset dari Pegawai/Dosen untuk ditampung oleh Kepala Unit (status: draft).
     */
    public function storeUsulanPenghapusanPegawai(Request $request): RedirectResponse
    {
        $user = $request->user()->load(['unit', 'subUnit']);

        $validated = $request->validate([
            'perihal' => ['required', 'string', 'max:255'],
            'dasar_usulan' => ['required', 'string', 'max:150'],
            'alasan_penghapusan' => ['required', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.id_aset' => ['required', 'integer', 'distinct', 'exists:aset,id_aset'],
            'lampiran' => ['nullable', 'array'],
            'lampiran.*' => ['file', 'mimes:pdf,jpg,jpeg,png,doc,docx,xls,xlsx', 'max:10240'],
        ], [
            'perihal.required' => 'Perihal usulan penghapusan wajib diisi.',
            'dasar_usulan.required' => 'Dasar usulan penghapusan wajib dipilih.',
            'alasan_penghapusan.required' => 'Alasan penghapusan dan penjelasan kondisi fisik wajib diisi.',
            'items.required' => 'Minimal satu aset wajib dipilih untuk usulan penghapusan.',
            'items.*.id_aset.required' => 'Aset wajib dipilih.',
        ]);

        $pengajuan = DB::transaction(function () use ($request, $user, $validated) {
            $tahun = now()->format('Y');
            $prefix = "HPS-{$tahun}-";
            $terakhir = Pengajuan::query()
                ->where('nomor_pengajuan', 'like', "{$prefix}%")
                ->lockForUpdate()
                ->orderByDesc('nomor_pengajuan')
                ->value('nomor_pengajuan');

            $urut = 1;
            if ($terakhir && preg_match('/^HPS-\d{4}-(\d{4})$/', $terakhir, $m)) {
                $urut = ((int) $m[1]) + 1;
            }
            $nomor = $prefix . str_pad((string) $urut, 4, '0', STR_PAD_LEFT);
            while (Pengajuan::query()->where('nomor_pengajuan', $nomor)->exists()) {
                $urut++;
                $nomor = $prefix . str_pad((string) $urut, 4, '0', STR_PAD_LEFT);
            }

            $unitPengusul = $user->unit?->nama_unit ?? '-';
            if ($user->subUnit) {
                $unitPengusul .= " ({$user->subUnit->nama_sub_unit})";
            }

            $keteranganParts = [
                "Perihal: {$validated['perihal']}",
                "Unit Pengusul: {$unitPengusul}",
                "Pengusul Awal (Pegawai/Dosen): {$user->nama_lengkap} (NIP: " . ($user->nip ?? '-') . ")",
                "Dasar Usulan: {$validated['dasar_usulan']}",
                "Alasan & Penjelasan Kondisi: {$validated['alasan_penghapusan']}",
            ];

            $pengajuan = Pengajuan::query()->create([
                'id_pemohon' => $user->id_pengguna,
                'nomor_pengajuan' => $nomor,
                'jenis_pengajuan' => 'penghapusan',
                'tanggal_pengajuan' => now(),
                'keterangan' => implode("\n", $keteranganParts),
                'status' => 'draft',
            ]);

            foreach ($validated['items'] as $itemData) {
                ItemPenghapusan::query()->create([
                    'id_pengajuan' => $pengajuan->id_pengajuan,
                    'id_aset' => $itemData['id_aset'],
                    'jalur_penghapusan' => null,
                    'catatan_tim_penilai' => null,
                    'pihak_penerima' => null,
                    'nilai_penjualan' => null,
                    'tanggal_penghapusan' => null,
                ]);
            }

            if ($request->hasFile('lampiran')) {
                foreach ($request->file('lampiran') as $file) {
                    if (! $file->isValid()) {
                        continue;
                    }
                    $namaAsli = Str::limit($file->getClientOriginalName(), 145);
                    $namaSimpan = Str::uuid() . '.' . $file->getClientOriginalExtension();
                    $path = $file->storeAs("dokumen/penghapusan/{$pengajuan->id_pengajuan}", $namaSimpan, 'public');

                    Dokumen::query()->create([
                        'id_pengajuan' => $pengajuan->id_pengajuan,
                        'id_pengunggah' => $user->id_pengguna,
                        'nama_file' => $namaAsli,
                        'path_file' => $path,
                        'jenis_dokumen' => 'surat_pengajuan',
                        'tanggal_unggah' => now(),
                    ]);
                }
            }

            $jumlahAset = count($validated['items']);

            RiwayatStatusPengajuan::query()->create([
                'id_pengajuan' => $pengajuan->id_pengajuan,
                'id_pengguna' => $user->id_pengguna,
                'status_baru' => 'draft',
                'catatan' => "Usulan penghapusan aset ({$jumlahAset} aset) disampaikan oleh {$user->nama_lengkap} (Pegawai/Dosen) dan ditampung oleh Kepala Unit.",
                'waktu' => now(),
            ]);

            ActivityLogger::record(
                'usulan_penghapusan_pegawai_ke_unit',
                'pengajuan',
                $pengajuan->id_pengajuan,
                "Usulan penghapusan {$nomor} ({$jumlahAset} aset) dikirim oleh Pegawai/Dosen {$user->nama_lengkap} untuk ditampung Kepala Unit",
                $user->id_pengguna
            );

            return $pengajuan;
        });

        return redirect()
            ->route('pegawai.riwayat-pengajuan')
            ->with('status', "Usulan penghapusan aset ({$pengajuan->nomor_pengajuan}) berhasil dikirim dan telah ditampung di daftar pengajuan Kepala Unit.");
    }

    /**
     * Halaman terpisah daftar riwayat pengajuan milik Pegawai/Dosen.
     */
    public function riwayatPegawai(Request $request): Response
    {
        $user = $request->user()->load(['unit', 'subUnit']);

        $query = Pengajuan::query()
            ->where(function ($q) use ($user) {
                $q->where('id_pemohon', $user->id_pengguna)
                    ->orWhereHas('riwayatStatus', fn ($qr) => $qr->where('id_pengguna', $user->id_pengguna));
            })
            ->with(['pemohon', 'itemPengadaan', 'itemPerbaikan.aset', 'itemMutasi.aset', 'itemPenghapusan.aset', 'riwayatStatus'])
            ->orderByDesc('tanggal_pengajuan')
            ->orderByDesc('id_pengajuan');

        if ($request->filled('jenis')) {
            $query->where('jenis_pengajuan', $request->jenis);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('q')) {
            $keyword = '%' . $request->q . '%';
            $query->where(function ($q) use ($keyword) {
                $q->where('nomor_pengajuan', 'like', $keyword)
                    ->orWhere('keterangan', 'like', $keyword);
            });
        }

        $daftarRiwayat = $query->paginate(10)->withQueryString()->through(function (Pengajuan $p) {
            $isRevisi = $p->is_revisi;
            $meta = self::getStatusMeta($p->status, $isRevisi);
            $labelStatus = $p->status === 'draft' && ! $isRevisi
                ? 'Ditampung Kepala Unit'
                : $meta['label'];

            return [
                'id_pengajuan' => $p->id_pengajuan,
                'nomor_pengajuan' => $p->nomor_pengajuan,
                'jenis_pengajuan' => $p->jenis_pengajuan,
                'jenis_label' => ucfirst($p->jenis_pengajuan),
                'tanggal_pengajuan' => $p->tanggal_pengajuan?->format('d M Y') ?? '-',
                'keterangan_singkat' => $this->ambilPerihal($p->keterangan),
                'penanggung_jawab_usulan' => $p->pemohon?->nama_lengkap ?? '-',
                'items' => $this->formatItems($p),
                'total_estimasi' => $this->hitungTotalEstimasi($p),
                'status' => $p->status,
                'is_revisi' => $isRevisi,
                'status_label' => $labelStatus,
                'status_nada' => $p->status === 'draft' && ! $isRevisi ? 'info' : $meta['nada'],
            ];
        });

        return Inertia::render('Pegawai/Usulan/Riwayat', [
            'daftarPengajuan' => $daftarRiwayat,
            'filters' => [
                'q' => $request->q ?? '',
                'jenis' => $request->jenis ?? '',
                'status' => $request->status ?? '',
            ],
        ]);
    }

    /**
     * Halaman detail pengajuan bagi Pegawai/Dosen untuk melacak progres usulannya.
     */
    public function showPegawai(Request $request, Pengajuan $pengajuan): Response
    {
        $user = $request->user();

        $berhak = (int) $pengajuan->id_pemohon === (int) $user->id_pengguna
            || $pengajuan->riwayatStatus()->where('id_pengguna', $user->id_pengguna)->exists();

        if (! $berhak) {
            abort(403, 'Anda tidak memiliki hak akses untuk melihat pengajuan ini.');
        }

        $detail = $this->formatPengajuanDetail($pengajuan);
        if ($detail['status'] === 'draft' && ! $detail['is_revisi']) {
            $detail['status_label'] = 'Ditampung Kepala Unit';
            $detail['status_nada'] = 'info';
        }

        return Inertia::render('Pengajuan/Show', [
            'pengajuan' => $detail,
            'modePegawai' => true,
        ]);
    }

    // ─────────────────────────────────────────────────────────────
    // 2. OPERATOR ASET FAKULTAS (role:operator)
    // ─────────────────────────────────────────────────────────────

    /**
     * Tampilkan antrean pemeriksaan pengajuan masuk bagi Operator.
     */
    public function indexOperator(Request $request): Response
    {
        $tab = $request->query('tab', 'antrean');
        if (! in_array($tab, ['antrean', 'menunggu', 'semua', 'riwayat'], true)) {
            $tab = 'antrean';
        }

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
            // Pengajuan masuk yang belum diverifikasi oleh Operator
            $query->where('status', 'diajukan')
                ->whereNotExists(function ($sub) {
                    $sub->selectRaw(1)
                        ->from('riwayat_status_pengajuan as r')
                        ->whereColumn('r.id_pengajuan', 'pengajuan.id_pengajuan')
                        ->where('r.catatan', 'like', 'Pemeriksaan Operator:%')
                        ->whereRaw('r.id_riwayat_status = (select max(r2.id_riwayat_status) from riwayat_status_pengajuan r2 where r2.id_pengajuan = pengajuan.id_pengajuan)');
                });
        } elseif ($tab === 'riwayat') {
            $query->where('status', '!=', 'diajukan');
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
            $meta = self::getStatusMeta($p->status);
            $totalEstimasi = $this->hitungTotalEstimasi($p);

            $terakhir = $p->riwayatStatus->sortByDesc('id_riwayat_status')->first();
            $sudahDiperiksaOperator = $p->status !== 'diajukan'
                ? (! in_array($p->status, ['draft'], true))
                : (bool) ($terakhir && str_contains($terakhir->catatan ?? '', 'Pemeriksaan Operator:'));
            $bisaDiperiksa = $p->status === 'diajukan' && ! $sudahDiperiksaOperator;
            $catatanOperator = $p->riwayatStatus->filter(fn ($r) => str_contains($r->catatan ?? '', 'Pemeriksaan Operator:'))->sortByDesc('id_riwayat_status')->first()?->catatan;

            $riwayat = $p->riwayatStatus
                ->sortByDesc('waktu')
                ->values()
                ->map(fn ($r) => [
                    'id_riwayat_status' => $r->id_riwayat_status,
                    'status_baru' => $r->status_baru,
                    'catatan' => $r->catatan,
                    'waktu' => $r->waktu?->format('d M Y, H:i') ?? '-',
                    'pengguna_nama' => $r->pengguna?->nama_lengkap ?? 'Sistem',
                    'pengguna_peran' => $r->pengguna?->peran?->nama_peran ?? '-',
                ]);

            $mutasiMeta = $p->jenis_pengajuan === 'mutasi' ? $this->ekstrakMutasiMeta($p) : null;
            $penghapusanMeta = $p->jenis_pengajuan === 'penghapusan' ? $this->ekstrakPenghapusanMeta($p) : null;
            $items = $this->formatItemsByJenis($p, $mutasiMeta);
            $totalNilaiPerolehan = $p->jenis_pengajuan === 'penghapusan' ? (float) $items->sum('harga_perolehan') : 0.0;

            return [
                'id_pengajuan' => $p->id_pengajuan,
                'nomor_pengajuan' => $p->nomor_pengajuan,
                'jenis_pengajuan' => $p->jenis_pengajuan,
                'jenis_label' => ucfirst($p->jenis_pengajuan),
                'pemohon_nama' => $p->pemohon?->nama_lengkap ?? '-',
                'unit_nama' => $p->pemohon?->unit?->nama_unit ?? '-',
                'tanggal_pengajuan' => $p->tanggal_pengajuan?->format('d M Y') ?? '-',
                'keterangan_singkat' => $this->ambilPerihal($p->keterangan),
                'keterangan' => $p->keterangan ?? '-',
                'total_estimasi' => $totalEstimasi,
                'total_nilai_perolehan' => $totalNilaiPerolehan,
                'sudah_diperiksa_operator' => $sudahDiperiksaOperator,
                'bisa_diperiksa' => $bisaDiperiksa,
                'catatan_operator' => $catatanOperator,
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
            ];
        });

        $detailAktif = null;
        if ($request->filled('detail')) {
            $pengajuanDetail = Pengajuan::query()->find($request->detail);
            if ($pengajuanDetail) {
                $detailAktif = $this->formatPengajuanDetail($pengajuanDetail);
            }
        }

        return Inertia::render('Pengajuan/PemeriksaanIndex', [
            'daftarPemeriksaan' => $daftarPemeriksaan,
            'detailAktif' => $detailAktif,
            'tabAktif' => $tab,
            'filters' => [
                'q' => $request->q ?? '',
                'jenis' => $request->jenis ?? '',
                'tab' => $tab,
            ],
        ]);
    }

    /**
     * Proses hasil pemeriksaan oleh Operator (teruskan / kembalikan).
     */
    public function prosesPemeriksaanOperator(Request $request, Pengajuan $pengajuan): RedirectResponse
    {
        if ($pengajuan->status === 'draft') {
            abort(404, 'Pengajuan berstatus draf tidak dapat diproses.');
        }

        $pengajuan->load('riwayatStatus');
        $terakhir = $pengajuan->riwayatStatus->sortByDesc('id_riwayat_status')->first();
        $sudahDiperiksaOperator = $pengajuan->status !== 'diajukan'
            || ($terakhir && str_contains($terakhir->catatan ?? '', 'Pemeriksaan Operator:'));

        if ($sudahDiperiksaOperator) {
            abort(403, 'Pengajuan ini sudah diverifikasi oleh Operator dan tidak dapat diubah kembali.');
        }

        $validated = $request->validate([
            'keputusan' => ['required', 'string', 'in:teruskan,kembalikan'],
            'catatan' => [
                $request->input('keputusan') === 'kembalikan' ? 'required' : 'nullable',
                'string',
                'max:1000',
            ],
        ], [
            'keputusan.required' => 'Pilih keputusan pemeriksaan.',
            'keputusan.in' => 'Keputusan pemeriksaan tidak valid.',
            'catatan.required' => 'Catatan kekurangan wajib diisi jika mengembalikan pengajuan.',
            'catatan.max' => 'Catatan maksimal 1000 karakter.',
        ]);

        $this->statusService->catatPemeriksaanOperator(
            $pengajuan,
            $request->user()->id_pengguna,
            $validated['keputusan'],
            $validated['catatan'] ?? ''
        );

        $pesan = $validated['keputusan'] === 'teruskan'
            ? 'Pemeriksaan pengajuan berhasil diverifikasi dan diteruskan ke Kepala Kantor.'
            : 'Pengajuan berhasil dikembalikan ke pemohon untuk revisi.';

        return redirect()->route('pemeriksaan.index')->with('status', $pesan);
    }

    // ─────────────────────────────────────────────────────────────
    // 3. KEPALA KANTOR (role:kepala-kantor)
    // ─────────────────────────────────────────────────────────────

    /**
     * Tampilkan daftar pengajuan dan statistik ringkas bagi Kepala Kantor.
     */
    public function indexKepalaKantor(Request $request): Response
    {
        // Helper callback: pengajuan 'diajukan' yang SUDAH diverifikasi oleh Operator
        $sudahDiverifikasiOperator = function ($q) {
            $q->where('status', 'diajukan')
                ->whereExists(function ($sub) {
                    $sub->selectRaw(1)
                        ->from('riwayat_status_pengajuan as r')
                        ->whereColumn('r.id_pengajuan', 'pengajuan.id_pengajuan')
                        ->where('r.catatan', 'like', 'Pemeriksaan Operator:%')
                        ->whereRaw('r.id_riwayat_status = (select max(r2.id_riwayat_status) from riwayat_status_pengajuan r2 where r2.id_pengajuan = pengajuan.id_pengajuan)');
                });
        };

        // Statistik ringkas (SELALU mengecualikan draft)
        $statMenunggu = Pengajuan::query()->where($sudahDiverifikasiOperator)->count();
        $statRekomendasi = Pengajuan::query()->where('status', 'disetujui_kadep')->count();
        $statDiputuskan = Pengajuan::query()->whereIn('status', ['disetujui_pimpinan', 'selesai', 'ditolak'])->count();
        $statTotal = Pengajuan::query()->where('status', '!=', 'draft')->count();

        $query = Pengajuan::query()
            ->with(['pemohon.unit', 'itemPengadaan', 'riwayatStatus'])
            ->where('status', '!=', 'draft')
            ->orderByDesc('tanggal_pengajuan');

        $tab = $request->query('tab');

        if ($tab === 'menunggu') {
            $query->where($sudahDiverifikasiOperator);
        } elseif ($tab === 'rekomendasi' || $tab === 'direkomendasikan') {
            $query->where('status', 'disetujui_kadep');
        } elseif ($tab === 'riwayat') {
            $query->whereIn('status', ['disetujui_kadep', 'disetujui_pimpinan', 'ditolak', 'selesai']);
        } elseif ($request->filled('status') && $request->status !== 'draft') {
            if ($request->status === 'diajukan') {
                $query->where($sudahDiverifikasiOperator);
            } else {
                $query->where('status', $request->status);
            }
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

        $daftarPengajuan = $query->paginate(10)->withQueryString()->through(function (Pengajuan $p) {
            $meta = self::getStatusMeta($p->status);
            $totalEstimasi = $this->hitungTotalEstimasi($p);

            // Periksa apakah pada siklus berjalan sudah diverifikasi operator
            $terakhir = $p->riwayatStatus->sortByDesc('id_riwayat_status')->first();
            $sudahDiperiksaOperator = $p->status !== 'diajukan'
                ? (! in_array($p->status, ['draft'], true))
                : (bool) ($terakhir && str_contains($terakhir->catatan ?? '', 'Pemeriksaan Operator:'));

            return [
                'id_pengajuan' => $p->id_pengajuan,
                'nomor_pengajuan' => $p->nomor_pengajuan,
                'jenis_pengajuan' => $p->jenis_pengajuan,
                'jenis_label' => ucfirst($p->jenis_pengajuan),
                'pemohon_nama' => $p->pemohon?->nama_lengkap ?? '-',
                'unit_nama' => $p->pemohon?->unit?->nama_unit ?? '-',
                'tanggal_pengajuan' => $p->tanggal_pengajuan?->format('d M Y') ?? '-',
                'total_estimasi' => $totalEstimasi,
                'sudah_diperiksa_operator' => $sudahDiperiksaOperator,
                'status' => $p->status,
                'status_label' => $meta['label'],
                'status_nada' => $meta['nada'],
            ];
        });

        return Inertia::render('Pengajuan/KepalaKantorIndex', [
            'daftarPengajuan' => $daftarPengajuan,
            'statistik' => [
                'menunggu' => $statMenunggu,
                'direkomendasikan' => $statRekomendasi,
                'perlu_revisi' => 0,
                'diputuskan' => $statDiputuskan,
                'total' => $statTotal,
            ],
            'filters' => [
                'q' => $request->q ?? '',
                'jenis' => $request->jenis ?? '',
                'status' => $request->status ?? '',
                'tab' => $tab ?? '',
            ],
        ]);
    }

    /**
     * Tampilkan detail pengajuan untuk tinjauan dan rekomendasi Kepala Kantor.
     */
    public function showKepalaKantor(Pengajuan $pengajuan): Response
    {
        if ($pengajuan->status === 'draft') {
            abort(404, 'Pengajuan berstatus draf tidak dapat diakses.');
        }

        $detail = $this->formatPengajuanDetail($pengajuan);

        return Inertia::render('Pengajuan/KepalaKantorShow', [
            'pengajuan' => $detail,
        ]);
    }

    /**
     * Proses hasil verifikasi Kepala Kantor (rekomendasikan / kembalikan).
     */
    public function prosesKepalaKantor(Request $request, Pengajuan $pengajuan): RedirectResponse
    {
        if ($pengajuan->status === 'draft') {
            abort(404, 'Pengajuan berstatus draf tidak dapat diproses.');
        }

        $pengajuan->load('riwayatStatus');
        $terakhir = $pengajuan->riwayatStatus->sortByDesc('id_riwayat_status')->first();
        $sudahDiverifikasiOperator = $pengajuan->status !== 'diajukan'
            ? (! in_array($pengajuan->status, ['draft'], true))
            : (bool) ($terakhir && str_contains($terakhir->catatan ?? '', 'Pemeriksaan Operator:'));

        if (! $sudahDiverifikasiOperator) {
            abort(403, 'Pengajuan ini belum diverifikasi kelengkapan berkasnya oleh Operator Aset Fakultas.');
        }

        $validated = $request->validate([
            'keputusan' => ['required', 'string', 'in:rekomendasikan,kembalikan'],
            'catatan' => ['required', 'string', 'max:1000'],
        ], [
            'keputusan.required' => 'Pilih keputusan rekomendasi.',
            'keputusan.in' => 'Keputusan rekomendasi tidak valid.',
            'catatan.required' => 'Catatan rekomendasi / perbaikan wajib diisi.',
            'catatan.max' => 'Catatan maksimal 1000 karakter.',
        ]);

        $this->statusService->catatPemeriksaanKepalaKantor(
            $pengajuan,
            $request->user()->id_pengguna,
            $validated['keputusan'],
            $validated['catatan']
        );

        $pesan = $validated['keputusan'] === 'rekomendasikan'
            ? 'Pengajuan berhasil direkomendasikan ke Pimpinan.'
            : 'Pengajuan berhasil dikembalikan untuk revisi.';

        return redirect()->route('kepala-kantor.pengajuan')->with('status', $pesan);
    }

    // ─────────────────────────────────────────────────────────────
    // 4. PIMPINAN (role:pimpinan)
    // ─────────────────────────────────────────────────────────────

    /**
     * Tampilkan daftar pengajuan yang memerlukan keputusan Pimpinan.
     */
    public function indexPimpinan(Request $request): Response
    {
        $tab = $request->query('tab', 'menunggu');

        if (! in_array($tab, ['menunggu', 'riwayat', 'semua', 'antrean'], true)) {
            $tab = 'menunggu';
        }
        if ($tab === 'antrean') {
            $tab = 'menunggu';
        }

        $query = Pengajuan::query()
            ->with(['pemohon.unit', 'itemPengadaan', 'riwayatStatus'])
            ->orderByDesc('tanggal_pengajuan');

        if ($tab === 'menunggu') {
            // 1. Tab "Menunggu persetujuan" (menunggu): menampilkan pengajuan berstatus 'disetujui_kadep'
            $query->where('status', 'disetujui_kadep');
        } elseif ($tab === 'riwayat') {
            // 2. Tab "Riwayat keputusan" (riwayat): menampilkan pengajuan yang sudah diputuskan
            $query->whereIn('status', ['disetujui_pimpinan', 'ditolak', 'diproses', 'selesai']);
        } elseif ($tab === 'semua') {
            // 3. Tab "Semua usulan" (semua): menampilkan seluruh pengajuan non-draft (status !== 'draft')
            $query->where('status', '!=', 'draft');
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

        $daftarPersetujuan = $query->paginate(10)->withQueryString()->through(function (Pengajuan $p) {
            $meta = $this->getStatusMeta($p->status, $p->is_revisi);
            $totalEstimasi = $this->hitungTotalEstimasi($p);

            // Waktu rekomendasi kadep
            $riwayatKadep = $p->riwayatStatus->firstWhere('status_baru', 'disetujui_kadep');

            return [
                'id_pengajuan' => $p->id_pengajuan,
                'nomor_pengajuan' => $p->nomor_pengajuan,
                'jenis_pengajuan' => $p->jenis_pengajuan,
                'jenis_label' => ucfirst($p->jenis_pengajuan),
                'pemohon_nama' => $p->pemohon?->nama_lengkap ?? '-',
                'unit_nama' => $p->pemohon?->unit?->nama_unit ?? '-',
                'tanggal_pengajuan' => $p->tanggal_pengajuan?->format('d M Y') ?? '-',
                'tanggal_rekomendasi' => $riwayatKadep?->waktu?->format('d M Y') ?? '-',
                'total_estimasi' => $totalEstimasi,
                'status' => $p->status,
                'status_label' => $meta['label'],
                'status_nada' => $meta['nada'],
            ];
        });

        return Inertia::render('Pengajuan/PimpinanIndex', [
            'daftarPersetujuan' => $daftarPersetujuan,
            'tabAktif' => $tab,
            'filters' => [
                'q' => $request->q ?? '',
                'jenis' => $request->jenis ?? '',
                'tab' => $tab,
            ],
        ]);
    }

    /**
     * Tampilkan detail pengajuan dan formulir keputusan Pimpinan (Frame Figma 5-58373).
     */
    public function showPimpinan(Pengajuan $pengajuan): Response
    {
        if ($pengajuan->status === 'draft') {
            abort(404, 'Pengajuan berstatus draf tidak dapat diakses.');
        }

        $detail = $this->formatPengajuanDetail($pengajuan);
        $dapatDiputuskan = $pengajuan->status === 'disetujui_kadep';

        return Inertia::render('Pengajuan/PimpinanShow', [
            'pengajuan' => $detail,
            'dapatDiputuskan' => $dapatDiputuskan,
        ]);
    }

    /**
     * Simpan keputusan Pimpinan (setujui / tolak / kembalikan).
     */
    public function prosesPimpinan(Request $request, Pengajuan $pengajuan): RedirectResponse
    {
        if ($pengajuan->status === 'draft') {
            abort(404, 'Pengajuan berstatus draf tidak dapat diproses.');
        }

        if ($pengajuan->status !== 'disetujui_kadep') {
            abort(403, 'Pengajuan belum direkomendasikan oleh Kepala Kantor atau sudah diputuskan sebelumnya.');
        }

        $validated = $request->validate([
            'keputusan' => ['required', 'string', 'in:setujui,tolak,kembalikan'],
            'catatan' => [
                in_array($request->input('keputusan'), ['tolak', 'kembalikan'], true) ? 'required' : 'nullable',
                'string',
                'max:1000',
            ],
        ], [
            'keputusan.required' => 'Pilih keputusan persetujuan.',
            'keputusan.in' => 'Keputusan persetujuan tidak valid.',
            'catatan.required' => 'Alasan wajib diisi jika menolak atau mengembalikan pengajuan.',
            'catatan.max' => 'Catatan maksimal 1000 karakter.',
        ]);

        $this->statusService->catatKeputusanPimpinan(
            $pengajuan,
            $request->user()->id_pengguna,
            $validated['keputusan'],
            $validated['catatan'] ?? ''
        );

        $pesan = match ($validated['keputusan']) {
            'setujui' => 'Pengajuan berhasil disetujui.',
            'tolak' => 'Pengajuan telah ditolak.',
            default => 'Pengajuan berhasil dikembalikan untuk perbaikan.',
        };

        return redirect()->route('pimpinan.persetujuan')->with('status', $pesan);
    }

    /**
     * Unduh atau pratinjau berkas dokumen lampiran pengajuan.
     */
    public function unduhDokumen(Request $request, Dokumen $dokumen): BinaryFileResponse|StreamedResponse
    {
        $user = $request->user();

        // Verifikasi hak akses pengguna terhadap dokumen
        $pengajuan = $dokumen->pengajuan;
        $isPengunggah = $dokumen->id_pengunggah === $user->id_pengguna;
        $isPemohon = $pengajuan && $pengajuan->id_pemohon === $user->id_pengguna;
        $hasRole = $user->hasAnyRole(
            'operator',
            'kepala-kantor',
            'pimpinan',
            'teknisi'
        );

        if (! $isPengunggah && ! $isPemohon && ! $hasRole) {
            abort(403, 'Anda tidak memiliki hak akses untuk membuka dokumen ini.');
        }

        $disk = Storage::disk('public');
        if (! $disk->exists($dokumen->path_file)) {
            abort(404, 'Berkas dokumen tidak ditemukan di penyimpanan server.');
        }

        $fullPath = $disk->path($dokumen->path_file);
        $mimeType = $disk->mimeType($dokumen->path_file) ?: 'application/octet-stream';
        $namaFile = $dokumen->nama_file ?: basename($dokumen->path_file);

        // Buka inline di browser jika PDF atau gambar, selain itu download
        if (str_starts_with($mimeType, 'application/pdf') || str_starts_with($mimeType, 'image/')) {
            return response()->file($fullPath, [
                'Content-Type' => $mimeType,
                'Content-Disposition' => 'inline; filename="' . addslashes($namaFile) . '"',
            ]);
        }

        return response()->download($fullPath, $namaFile);
    }

    // ─────────────────────────────────────────────────────────────
    // HELPER & FORMATTER
    // ─────────────────────────────────────────────────────────────

    /**
     * Format rincian item pengajuan sesuai jenisnya.
     */
    public function formatItems(Pengajuan $pengajuan): \Illuminate\Support\Collection
    {
        return match ($pengajuan->jenis_pengajuan) {
            'pengadaan' => $pengajuan->itemPengadaan->map(fn ($item) => [
                'id' => $item->id_item_pengadaan,
                'kategori' => $item->kategori?->nama_kategori ?? '-',
                'nama_barang' => $item->nama_barang,
                'spesifikasi' => $item->spesifikasi,
                'jumlah' => $item->jumlah,
                'harga_satuan' => $item->jumlah > 0 ? (float) $item->estimasi_anggaran / $item->jumlah : (float) $item->estimasi_anggaran,
                'subtotal' => (float) $item->estimasi_anggaran,
            ])->values(),
            'perbaikan' => $pengajuan->itemPerbaikan->map(function ($item) {
                $aset = $item->aset;
                $penempatan = $aset?->penempatanAktif;
                $ruangan = $penempatan?->ruangan;
                $lokasiRuangan = $ruangan
                    ? ($ruangan->gedung ? "{$ruangan->gedung->nama_gedung} - {$ruangan->nama_ruangan}" : $ruangan->nama_ruangan)
                    : null;

                return [
                    'id' => $item->id_item_perbaikan,
                    'kategori' => 'Perbaikan Aset',
                    'nama_barang' => $aset?->nama_barang ?? "Aset #{$item->id_aset}",
                    'kode_aset' => $aset?->kode_aset ?? '-',
                    'merek_tipe' => $aset?->merek_tipe ?? '-',
                    'kondisi' => $aset?->kondisi ?? '-',
                    'lokasi_ruangan' => $lokasiRuangan,
                    'spesifikasi' => $item->deskripsi_kerusakan,
                    'deskripsi_kerusakan' => $item->deskripsi_kerusakan,
                    'foto_url' => $item->foto_kerusakan_path ? asset('storage/' . $item->foto_kerusakan_path) : null,
                    'status_perbaikan' => $item->status_perbaikan ?? 'menunggu',
                    'jumlah' => 1,
                    'harga_satuan' => (float) ($item->estimasi_biaya ?? 0),
                    'subtotal' => (float) ($item->estimasi_biaya ?? 0),
                ];
            })->values(),
            'mutasi' => $pengajuan->itemMutasi->map(fn ($item) => [
                'id' => $item->id_item_mutasi,
                'kategori' => 'Mutasi Aset',
                'nama_barang' => $item->aset?->nama_barang ?? "Aset #{$item->id_aset}",
                'kode_aset' => $item->aset?->kode_aset ?? '-',
                'spesifikasi' => 'Tujuan: ' . ($item->ruanganTujuan?->nama_ruangan ?? '-'),
                'jumlah' => 1,
                'harga_satuan' => 0,
                'subtotal' => 0,
            ])->values(),
            'penghapusan' => $pengajuan->itemPenghapusan->map(fn ($item) => [
                'id' => $item->id_item_penghapusan,
                'kategori' => 'Penghapusan Aset',
                'nama_barang' => $item->aset?->nama_barang ?? "Aset #{$item->id_aset}",
                'kode_aset' => $item->aset?->kode_aset ?? '-',
                'spesifikasi' => "Jalur: {$item->jalur_penghapusan}" . ($item->catatan_tim_penilai ? " — {$item->catatan_tim_penilai}" : ''),
                'jumlah' => 1,
                'harga_satuan' => (float) $item->nilai_penjualan,
                'subtotal' => (float) $item->nilai_penjualan,
            ])->values(),
            default => collect(),
        };
    }

    /**
     * Format detail pengajuan lengkap beserta relasi lintas jenis.
     */
    protected function formatPengajuanDetail(Pengajuan $pengajuan): array
    {
        $pengajuan->load([
            'pemohon.unit',
            'pemohon.subUnit',
            'dokumen.pengunggah',
            'riwayatStatus.pengguna.peran',
            'itemPengadaan.kategori',
            'itemPerbaikan.aset.kategori',
            'itemPerbaikan.aset.penempatanAktif.ruangan.gedung',
            'itemPerbaikan.teknisi',
            'itemMutasi.aset.kategori',
            'itemMutasi.aset.penempatanAktif.ruangan.gedung',
            'itemMutasi.aset.penempatanAktif.penanggungJawab',
            'itemMutasi.ruanganTujuan.gedung',
            'itemMutasi.penanggungJawabTujuan',
            'itemPenghapusan.aset.kategori',
            'itemPenghapusan.aset.penempatanAktif.ruangan.gedung',
        ]);

        $isRevisi = $pengajuan->is_revisi;
        $meta = self::getStatusMeta($pengajuan->status, $isRevisi);

        $mutasiMeta = $pengajuan->jenis_pengajuan === 'mutasi' ? $this->ekstrakMutasiMeta($pengajuan) : null;
        $penghapusanMeta = $pengajuan->jenis_pengajuan === 'penghapusan' ? $this->ekstrakPenghapusanMeta($pengajuan) : null;
        $items = $this->formatItemsByJenis($pengajuan, $mutasiMeta);

        $totalEstimasi = $pengajuan->jenis_pengajuan === 'penghapusan' ? 0.0 : $items->sum('subtotal');
        $totalNilaiPerolehan = $pengajuan->jenis_pengajuan === 'penghapusan' ? (float) $items->sum('harga_perolehan') : 0.0;

        $dokumen = $pengajuan->dokumen->map(fn ($d) => [
            'id_dokumen' => $d->id_dokumen,
            'nama_file' => $d->nama_file,
            'path_file' => $d->path_file,
            'url' => route('dokumen.unduh', $d->id_dokumen),
            'jenis_dokumen' => $d->jenis_dokumen,
            'tanggal_unggah' => $d->tanggal_unggah?->format('d M Y H:i') ?? '-',
            'pengunggah' => $d->pengunggah?->nama_lengkap ?? '-',
        ])->values();

        $riwayat = $pengajuan->riwayatStatus
            ->sortByDesc('waktu')
            ->values()
            ->map(fn ($r) => [
                'id_riwayat_status' => $r->id_riwayat_status,
                'status_baru' => $r->status_baru,
                'catatan' => $r->catatan,
                'waktu' => $r->waktu?->format('d M Y, H:i') ?? '-',
                'pengguna_nama' => $r->pengguna?->nama_lengkap ?? 'Sistem',
                'pengguna_peran' => $r->pengguna?->peran?->nama_peran ?? '-',
            ]);

        // Catatan khusus per tahap
        $pemeriksaanOperator = $pengajuan->riwayatStatus
            ->filter(fn ($r) => str_starts_with($r->catatan ?? '', 'Pemeriksaan Operator') || str_starts_with($r->catatan ?? '', 'Dikembalikan oleh Operator'))
            ->sortByDesc('waktu')
            ->first();

        $rekomendasiKepalaKantor = $pengajuan->riwayatStatus
            ->filter(fn ($r) => str_starts_with($r->catatan ?? '', 'Rekomendasi Kepala Kantor') || str_starts_with($r->catatan ?? '', 'Dikembalikan untuk revisi oleh Kepala Kantor'))
            ->sortByDesc('waktu')
            ->first();

        $keputusanPimpinan = $pengajuan->riwayatStatus
            ->filter(fn ($r) => $r->status_baru === 'disetujui_pimpinan' || $r->status_baru === 'ditolak' || str_starts_with($r->catatan ?? '', 'Disetujui oleh Pimpinan') || str_starts_with($r->catatan ?? '', 'Ditolak oleh Pimpinan'))
            ->sortByDesc('waktu')
            ->first();

        // Ambil catatan pengembalian revisi terakhir jika status draft dengan is_revisi true
        $catatanRevisiTerakhir = null;
        if ($isRevisi) {
            $catatanRevisiTerakhir = $pengajuan->riwayatStatus
                ->filter(function ($r) {
                    $c = strtolower($r->catatan ?? '');
                    return str_contains($c, 'dikembalikan') || str_contains($c, 'revisi') || str_contains($c, 'perbaikan');
                })
                ->sortByDesc('waktu')
                ->first()?->catatan;
        }

        // Cek apakah pengajuan sudah diverifikasi oleh Operator Aset Fakultas
        $terakhir = $pengajuan->riwayatStatus->sortByDesc('id_riwayat_status')->first();
        $sudahDiverifikasiOperator = $pengajuan->status !== 'diajukan'
            ? (! in_array($pengajuan->status, ['draft'], true))
            : (bool) ($terakhir && str_contains($terakhir->catatan ?? '', 'Pemeriksaan Operator:'));

        return [
            'id_pengajuan' => $pengajuan->id_pengajuan,
            'nomor_pengajuan' => $pengajuan->nomor_pengajuan,
            'jenis_pengajuan' => $pengajuan->jenis_pengajuan,
            'jenis_label' => ucfirst($pengajuan->jenis_pengajuan),
            'tanggal_pengajuan' => $pengajuan->tanggal_pengajuan?->format('d M Y, H:i') ?? '-',
            'tanggal_singkat' => $pengajuan->tanggal_pengajuan?->format('d M Y') ?? '-',
            'status' => $pengajuan->status,
            'is_revisi' => $isRevisi,
            'catatan_revisi_terakhir' => $catatanRevisiTerakhir,
            'sudah_diverifikasi_operator' => $sudahDiverifikasiOperator,
            'status_label' => $meta['label'],
            'status_nada' => $meta['nada'],
            'keterangan' => $pengajuan->keterangan ?? '-',
            'pemohon' => [
                'id_pengguna' => $pengajuan->pemohon?->id_pengguna,
                'nama_lengkap' => $pengajuan->pemohon?->nama_lengkap ?? '-',
                'nip' => $pengajuan->pemohon?->nip,
                'unit_nama' => $pengajuan->pemohon?->unit?->nama_unit ?? '-',
                'sub_unit_nama' => $pengajuan->pemohon?->subUnit?->nama_sub_unit,
            ],
            'items' => $items,
            'mutasi_meta' => $mutasiMeta,
            'penghapusan_meta' => $penghapusanMeta,
            'total_estimasi' => $totalEstimasi,
            'total_nilai_perolehan' => $totalNilaiPerolehan,
            'dokumen' => $dokumen,
            'riwayat' => $riwayat,
            'catatan_operator' => $pemeriksaanOperator?->catatan,
            'catatan_kepala_kantor' => $rekomendasiKepalaKantor?->catatan,
            'catatan_pimpinan' => $keputusanPimpinan?->catatan,
        ];
    }

    /**
     * Hitung total estimasi anggaran pengajuan secara dinamis.
     */
    protected function hitungTotalEstimasi(Pengajuan $p): float
    {
        return match ($p->jenis_pengajuan) {
            'pengadaan' => (float) $p->itemPengadaan->sum('estimasi_anggaran'),
            'perbaikan' => (float) $p->itemPerbaikan->sum('estimasi_biaya'),
            'penghapusan' => 0.0,
            default => 0.0,
        };
    }

    /**
     * Ambil baris perihal dari teks keterangan terstruktur.
     */
    protected function ambilPerihal(?string $keterangan): string
    {
        if (! $keterangan) {
            return '-';
        }

        $lines = explode("\n", $keterangan);
        foreach ($lines as $line) {
            if (str_starts_with($line, 'Perihal:')) {
                return trim(substr($line, strlen('Perihal:')));
            }
        }

        return $lines[0] ?: '-';
    }

    /**
     * Ekstraksi metadata mutasi dari teks keterangan terstruktur jika jenis mutasi.
     *
     * @return array{perihal: string, jenis_mutasi: string, tanggal_mutasi: string, alasan_mutasi: string}|null
     */
    public function ekstrakMutasiMeta(Pengajuan $pengajuan): ?array
    {
        if ($pengajuan->jenis_pengajuan !== 'mutasi') {
            return null;
        }

        $jenisMutasi = 'Antarruangan dalam fakultas';
        if (preg_match('/^Jenis Mutasi:\s*(.*)$/m', $pengajuan->keterangan ?? '', $m)) {
            $jenisMutasi = trim($m[1]);
        }
        $tanggalMutasi = '-';
        if (preg_match('/^Tanggal Usulan Pemindahan:\s*(.*)$/m', $pengajuan->keterangan ?? '', $m)) {
            $tanggalMutasi = trim($m[1]);
        }
        $alasanMutasi = '';
        if (preg_match('/^Alasan & Manfaat:\s*(.*)$/ms', $pengajuan->keterangan ?? '', $m)) {
            $alasanMutasi = trim($m[1]);
        } else {
            $alasanMutasi = $pengajuan->keterangan ?? '-';
        }

        return [
            'perihal' => $this->ambilPerihal($pengajuan->keterangan),
            'jenis_mutasi' => $jenisMutasi,
            'tanggal_mutasi' => $tanggalMutasi,
            'alasan_mutasi' => $alasanMutasi,
        ];
    }

    /**
     * Ekstraksi metadata penghapusan dari teks keterangan terstruktur jika jenis penghapusan.
     *
     * @return array{perihal: string, dasar_usulan: string, alasan_penghapusan: string}|null
     */
    public function ekstrakPenghapusanMeta(Pengajuan $pengajuan): ?array
    {
        if ($pengajuan->jenis_pengajuan !== 'penghapusan') {
            return null;
        }

        $dasarUsulan = 'Kerusakan berat / tidak ekonomis';
        if (preg_match('/^Dasar Usulan:\s*(.*)$/m', $pengajuan->keterangan ?? '', $m)) {
            $dasarUsulan = trim($m[1]);
        }
        $alasanPenghapusan = '';
        if (preg_match('/^Alasan & Penjelasan Kondisi:\s*(.*)$/ms', $pengajuan->keterangan ?? '', $m)) {
            $alasanPenghapusan = trim($m[1]);
        } else {
            $alasanPenghapusan = $pengajuan->keterangan ?? '-';
        }

        return [
            'perihal' => $this->ambilPerihal($pengajuan->keterangan),
            'dasar_usulan' => $dasarUsulan,
            'alasan_penghapusan' => $alasanPenghapusan,
        ];
    }

    /**
     * Format rincian item berdasarkan jenis pengajuan.
     */
    public function formatItemsByJenis(Pengajuan $pengajuan, ?array $mutasiMeta = null)
    {
        if ($pengajuan->jenis_pengajuan === 'mutasi' && $mutasiMeta === null) {
            $mutasiMeta = $this->ekstrakMutasiMeta($pengajuan);
        }

        return match ($pengajuan->jenis_pengajuan) {
            'pengadaan' => $pengajuan->itemPengadaan->map(fn ($item) => [
                'id' => $item->id_item_pengadaan,
                'kategori' => $item->kategori?->nama_kategori ?? '-',
                'nama_barang' => $item->nama_barang,
                'spesifikasi' => $item->spesifikasi,
                'jumlah' => $item->jumlah,
                'harga_satuan' => $item->jumlah > 0 ? (float) $item->estimasi_anggaran / $item->jumlah : (float) $item->estimasi_anggaran,
                'subtotal' => (float) $item->estimasi_anggaran,
            ])->values(),
            'perbaikan' => $pengajuan->itemPerbaikan->map(function ($item) {
                $aset = $item->aset;
                $penempatan = $aset?->penempatanAktif;
                $ruangan = $penempatan?->ruangan;
                $lokasiRuangan = $ruangan
                    ? ($ruangan->gedung ? "{$ruangan->gedung->nama_gedung} - {$ruangan->nama_ruangan}" : $ruangan->nama_ruangan)
                    : null;

                $fotoUrl = $item->foto_kerusakan_path ? asset('storage/' . $item->foto_kerusakan_path) : null;

                return [
                    'id' => $item->id_item_perbaikan,
                    'id_item_perbaikan' => $item->id_item_perbaikan,
                    'id_aset' => $item->id_aset,
                    'kode_aset' => $aset?->kode_aset ?? '-',
                    'nama_barang' => $aset?->nama_barang ?? "Aset #{$item->id_aset}",
                    'merek_tipe' => $aset?->merek_tipe ?? '-',
                    'kategori' => $aset?->kategori?->nama_kategori ?? 'Perbaikan Aset',
                    'kondisi' => $aset?->kondisi ?? '-',
                    'lokasi_ruangan' => $lokasiRuangan,
                    'spesifikasi' => $item->deskripsi_kerusakan,
                    'deskripsi_kerusakan' => $item->deskripsi_kerusakan,
                    'foto_url' => $fotoUrl,
                    'foto_kerusakan_path' => $item->foto_kerusakan_path,
                    'status_perbaikan' => $item->status_perbaikan ?? 'menunggu',
                    'teknisi_nama' => $item->teknisi?->nama_lengkap,
                    'hasil_pemeriksaan' => $item->hasil_pemeriksaan,
                    'hasil_perbaikan' => $item->hasil_perbaikan,
                    'biaya_aktual' => (float) ($item->biaya_aktual ?? 0),
                    'estimasi_biaya' => (float) ($item->estimasi_biaya ?? 0),
                    'harga_satuan' => (float) ($item->estimasi_biaya ?? 0),
                    'subtotal' => (float) ($item->estimasi_biaya ?? 0),
                    'jumlah' => 1,
                ];
            })->values(),
            'mutasi' => $pengajuan->itemMutasi->map(function ($item) use ($mutasiMeta) {
                $penempatanAktif = $item->aset?->penempatanAktif;
                $ruanganAsalObj = $penempatanAktif?->ruangan;
                $gedungAsal = $ruanganAsalObj?->gedung?->nama_gedung;
                $ruanganAsal = $ruanganAsalObj ? ($gedungAsal ? "{$gedungAsal} - {$ruanganAsalObj->nama_ruangan}" : $ruanganAsalObj->nama_ruangan) : '-';

                $ruanganTujuanObj = $item->ruanganTujuan;
                $gedungTujuan = $ruanganTujuanObj?->gedung?->nama_gedung;
                $ruanganTujuan = $ruanganTujuanObj ? ($gedungTujuan ? "{$gedungTujuan} - {$ruanganTujuanObj->nama_ruangan}" : $ruanganTujuanObj->nama_ruangan) : '-';

                $pjAsal = $penempatanAktif?->penanggungJawab?->nama_lengkap ?? '-';
                $pjTujuan = $item->penanggungJawabTujuan?->nama_lengkap ?? '-';

                return [
                    'id' => $item->id_item_mutasi,
                    'id_aset' => $item->id_aset,
                    'kode_aset' => $item->aset?->kode_aset ?? '-',
                    'nama_barang' => $item->aset?->nama_barang ?? "Aset #{$item->id_aset}",
                    'kategori' => $item->aset?->kategori?->nama_kategori ?? 'Mutasi Aset',
                    'kondisi' => $item->aset?->kondisi ?? 'baik',
                    'spesifikasi' => $item->aset?->spesifikasi ?? '-',
                    'jumlah' => 1,
                    'harga_satuan' => 0,
                    'subtotal' => 0,
                    'ruangan_asal' => $ruanganAsal,
                    'ruangan_tujuan' => $ruanganTujuan,
                    'pj_asal' => $pjAsal,
                    'pj_tujuan' => $pjTujuan,
                    'jenis_mutasi' => $mutasiMeta['jenis_mutasi'] ?? 'Antarruangan dalam fakultas',
                    'tanggal_mutasi' => $mutasiMeta['tanggal_mutasi'] ?? '-',
                    'alasan_mutasi' => $mutasiMeta['alasan_mutasi'] ?? '-',
                ];
            })->values(),
            'penghapusan' => $pengajuan->itemPenghapusan->map(function ($item) {
                $aset = $item->aset;
                $spesifikasi = $item->jalur_penghapusan
                    ? "Jalur: " . ucfirst(str_replace('_', ' ', $item->jalur_penghapusan)) . ($item->pihak_penerima ? " (Penerima: {$item->pihak_penerima})" : '') . ($item->catatan_tim_penilai ? " — {$item->catatan_tim_penilai}" : '')
                    : ("Kondisi: " . ucfirst($aset?->kondisi ?? 'rusak_berat') . ($aset?->tahun_perolehan ? " • Tahun: {$aset->tahun_perolehan}" : ''));

                return [
                    'id' => $item->id_item_penghapusan,
                    'id_aset' => $item->id_aset,
                    'kategori' => $aset?->kategori?->nama_kategori ?? 'Penghapusan Aset',
                    'nama_barang' => $aset ? "{$aset->nama_barang} ({$aset->kode_aset})" : "Aset #{$item->id_aset}",
                    'spesifikasi' => $spesifikasi,
                    'jumlah' => 1,
                    'harga_satuan' => (float) ($item->nilai_penjualan ?? $aset?->harga_perolehan ?? 0),
                    'subtotal' => (float) ($item->nilai_penjualan ?? 0),
                    'kode_aset' => $aset?->kode_aset,
                    'kondisi' => $aset?->kondisi,
                    'tahun_perolehan' => $aset?->tahun_perolehan,
                    'harga_perolehan' => (float) ($aset?->harga_perolehan ?? 0),
                    'jalur_penghapusan' => $item->jalur_penghapusan,
                    'pihak_penerima' => $item->pihak_penerima,
                    'nilai_penjualan' => (float) ($item->nilai_penjualan ?? 0),
                    'catatan_tim_penilai' => $item->catatan_tim_penilai,
                ];
            })->values(),
            default => collect(),
        };
    }

    /**
     * Ambil label dan nada badge untuk status pengajuan.
     *
     * @return array{label: string, nada: string}
     */
    public static function getStatusMeta(string $status, bool $isRevisi = false): array
    {
        if ($status === 'draft' && $isRevisi) {
            return ['label' => 'Perlu Revisi', 'nada' => 'peringatan'];
        }

        return match ($status) {
            'draft' => ['label' => 'Draf', 'nada' => 'netral'],
            'diajukan' => ['label' => 'Diajukan', 'nada' => 'peringatan'],
            'disetujui_kadep' => ['label' => 'Direkomendasikan Kepala Kantor', 'nada' => 'info'],
            'disetujui_pimpinan' => ['label' => 'Disetujui Pimpinan', 'nada' => 'sukses'],
            'diproses' => ['label' => 'Sedang Diproses', 'nada' => 'info'],
            'selesai' => ['label' => 'Selesai', 'nada' => 'sukses'],
            'ditolak' => ['label' => 'Ditolak', 'nada' => 'bahaya'],
            default => ['label' => ucfirst($status), 'nada' => 'netral'],
        };
    }
}
