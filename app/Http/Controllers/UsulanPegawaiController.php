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
use App\Services\PengajuanFormatterService;
use App\Support\PeranNama;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Menangani seluruh usulan aset yang diajukan oleh Pegawai/Dosen
 * untuk ditampung oleh Kepala Unit (role:pemohon) sebelum diteruskan ke alur disposisi Fakultas.
 */
class UsulanPegawaiController extends Controller
{
    public function __construct(
        protected PengajuanFormatterService $formatter
    ) {}

    /**
     * Halaman Pegawai/Dosen untuk menyampaikan usulan kebutuhan/perbaikan/mutasi/penghapusan aset.
     */
    public function index(Request $request): Response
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
                    'lokasi' => $ruangan ? "{$ruangan->nama_ruangan} (R. {$ruangan->nomor_ruangan})" : 'Belum ditempatkan',
                    'id_ruangan_asal' => $penempatan?->id_ruangan,
                    'ruangan_asal_nama' => $ruangan
                        ? ($gedung ? "{$gedung->nama_gedung} - {$ruangan->nama_ruangan}" : $ruangan->nama_ruangan)
                        : 'Belum ditentukan',
                    'id_pengguna_pj_asal' => $penempatan?->id_pengguna_pj,
                    'pj_asal_nama' => $penempatan?->penanggungJawab?->nama_lengkap ?? 'Belum ditentukan',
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
                $meta = PengajuanFormatterService::getStatusMeta($p->status, $isRevisi);
                $labelStatus = $p->status === 'draft' && ! $isRevisi ? 'Ditampung Kepala Unit' : $meta['label'];

                return [
                    'id_pengajuan' => $p->id_pengajuan,
                    'nomor_pengajuan' => $p->nomor_pengajuan,
                    'jenis_pengajuan' => $p->jenis_pengajuan,
                    'jenis_label' => $p->jenis_pengajuan === 'penghapusan' ? 'Pengembalian Aset' : ucfirst($p->jenis_pengajuan),
                    'tanggal_pengajuan' => $p->tanggal_pengajuan?->format('d M Y') ?? '-',
                    'perihal' => $this->formatter->ambilPerihal($p->keterangan),
                    'penanggung_jawab_usulan' => $p->pemohon?->nama_lengkap ?? '-',
                    'items' => $this->formatter->formatItems($p),
                    'total_estimasi' => $this->formatter->hitungTotalEstimasi($p),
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
     * Simpan usulan pengadaan dari Pegawai/Dosen untuk ditampung Kepala Unit (status: draft).
     */
    public function storePengadaan(Request $request): RedirectResponse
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
            $nomor = $this->generateNomorPengajuan('PGD');
            $tahun = now()->format('Y');
            $sumberDana = ! empty($validated['sumber_dana']) ? $validated['sumber_dana'] : "RKAT FTI {$tahun}";

            $keteranganParts = [
                "Perihal: {$validated['perihal']}",
                'Unit Pengusul: ' . $this->labelUnitPengusul($user),
                "Pengusul Awal (Pegawai/Dosen): {$user->nama_lengkap} (NIP: " . ($user->nip ?? '-') . ')',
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

            $this->simpanLampiranOpsional($request, $pengajuan, $user, 'dokumen/pengadaan', 'surat_pengajuan');
            $this->catatRiwayatDanLogUsulan(
                $pengajuan,
                $user,
                "Usulan kebutuhan aset disampaikan oleh {$user->nama_lengkap} (Pegawai/Dosen) dan ditampung oleh Kepala Unit.",
                'usulan_pegawai_ke_unit',
                "Usulan pengadaan {$nomor} dikirim oleh Pegawai/Dosen {$user->nama_lengkap} untuk ditampung Kepala Unit"
            );

            return $pengajuan;
        });

        return redirect()
            ->route('pegawai.riwayat-pengajuan')
            ->with('status', "Usulan kebutuhan aset ({$pengajuan->nomor_pengajuan}) berhasil dikirim dan telah ditampung di daftar pengajuan Kepala Unit.");
    }

    /**
     * Simpan usulan perbaikan aset dari Pegawai/Dosen untuk ditampung Kepala Unit (status: draft).
     */
    public function storePerbaikan(Request $request): RedirectResponse
    {
        $user = $request->user()->load(['unit', 'subUnit']);

        if (! $request->has('items') && $request->has('id_aset')) {
            $request->merge([
                'items' => [[
                    'id_aset' => $request->input('id_aset'),
                    'tingkat_kerusakan' => $request->input('tingkat_kerusakan'),
                    'deskripsi_kerusakan' => $request->input('deskripsi_kerusakan'),
                    'lokasi_fisik' => $request->input('lokasi_fisik'),
                    'foto_kerusakan' => $request->file('foto_kerusakan'),
                ]],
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
        $asetMap = Aset::query()->whereIn('id_aset', collect($itemsInput)->pluck('id_aset')->unique())->get()->keyBy('id_aset');

        $pengajuan = DB::transaction(function () use ($request, $user, $validated, $itemsInput, $asetMap) {
            $nomor = $this->generateNomorPengajuan('PRB');
            $jumlahBarang = count($itemsInput);

            if ($jumlahBarang === 1) {
                $asetPertama = $asetMap->get((int) $itemsInput[0]['id_aset']);
                $perihalText = "Perbaikan {$asetPertama->nama_barang} ({$asetPertama->kode_aset})";
            } else {
                $namaDaftar = collect($itemsInput)->map(fn ($it) => $asetMap->get((int) $it['id_aset'])?->nama_barang)->filter()->take(2)->implode(', ');
                $sisa = $jumlahBarang - 2;
                $perihalText = "Perbaikan {$jumlahBarang} Aset ({$namaDaftar}" . ($sisa > 0 ? " dan {$sisa} aset lainnya" : '') . ')';
            }

            $keteranganParts = [
                "Perihal: {$perihalText}",
                'Unit Pengusul: ' . $this->labelUnitPengusul($user),
                "Pengusul Awal (Pegawai/Dosen): {$user->nama_lengkap} (NIP: " . ($user->nip ?? '-') . ')',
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

                $fileFoto = $request->file("items.{$index}.foto_kerusakan")
                    ?? ($index === 0 && $request->hasFile('foto_kerusakan') ? $request->file('foto_kerusakan') : null);
                $fotoPath = $fileFoto ? $fileFoto->store('kerusakan', 'public') : null;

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

            $this->catatRiwayatDanLogUsulan(
                $pengajuan,
                $user,
                "Laporan kerusakan aset ({$jumlahBarang} barang) disampaikan oleh {$user->nama_lengkap} (Pegawai/Dosen) dan ditampung oleh Kepala Unit.",
                'usulan_perbaikan_pegawai_ke_unit',
                "Usulan perbaikan {$nomor} ({$jumlahBarang} barang) dikirim oleh Pegawai/Dosen {$user->nama_lengkap} untuk ditampung Kepala Unit"
            );

            return $pengajuan;
        });

        return redirect()
            ->route('pegawai.riwayat-pengajuan')
            ->with('status', "Usulan perbaikan aset ({$pengajuan->nomor_pengajuan}) berhasil dikirim dan telah ditampung oleh Kepala Unit.");
    }

    /**
     * Simpan usulan mutasi aset dari Pegawai/Dosen untuk ditampung Kepala Unit (status: draft).
     */
    public function storeMutasi(Request $request): RedirectResponse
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
            $nomor = $this->generateNomorPengajuan('MTS');
            $keteranganParts = [
                "Perihal: {$validated['perihal']}",
                'Unit Pengusul: ' . $this->labelUnitPengusul($user),
                "Pengusul Awal (Pegawai/Dosen): {$user->nama_lengkap} (NIP: " . ($user->nip ?? '-') . ')',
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

            $this->simpanLampiranOpsional($request, $pengajuan, $user, "dokumen/mutasi/{$pengajuan->id_pengajuan}", 'surat_persetujuan');
            $jumlahAset = count($validated['items']);
            $this->catatRiwayatDanLogUsulan(
                $pengajuan,
                $user,
                "Usulan mutasi aset ({$jumlahAset} aset) disampaikan oleh {$user->nama_lengkap} (Pegawai/Dosen) dan ditampung oleh Kepala Unit.",
                'usulan_mutasi_pegawai_ke_unit',
                "Usulan mutasi {$nomor} ({$jumlahAset} aset) dikirim oleh Pegawai/Dosen {$user->nama_lengkap} untuk ditampung Kepala Unit"
            );

            return $pengajuan;
        });

        return redirect()
            ->route('pegawai.riwayat-pengajuan')
            ->with('status', "Usulan mutasi aset ({$pengajuan->nomor_pengajuan}) berhasil dikirim dan telah ditampung di daftar pengajuan Kepala Unit.");
    }

    /**
     * Simpan usulan penghapusan aset dari Pegawai/Dosen untuk ditampung Kepala Unit (status: draft).
     */
    public function storePenghapusan(Request $request): RedirectResponse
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
            $nomor = $this->generateNomorPengajuan('HPS');
            $keteranganParts = [
                "Perihal: {$validated['perihal']}",
                'Unit Pengusul: ' . $this->labelUnitPengusul($user),
                "Pengusul Awal (Pegawai/Dosen): {$user->nama_lengkap} (NIP: " . ($user->nip ?? '-') . ')',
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
                ]);
            }

            $this->simpanLampiranOpsional($request, $pengajuan, $user, "dokumen/penghapusan/{$pengajuan->id_pengajuan}", 'surat_pengajuan');
            $jumlahAset = count($validated['items']);
            $this->catatRiwayatDanLogUsulan(
                $pengajuan,
                $user,
                "Usulan penghapusan aset ({$jumlahAset} aset) disampaikan oleh {$user->nama_lengkap} (Pegawai/Dosen) dan ditampung oleh Kepala Unit.",
                'usulan_penghapusan_pegawai_ke_unit',
                "Usulan penghapusan {$nomor} ({$jumlahAset} aset) dikirim oleh Pegawai/Dosen {$user->nama_lengkap} untuk ditampung Kepala Unit"
            );

            return $pengajuan;
        });

        return redirect()
            ->route('pegawai.riwayat-pengajuan')
            ->with('status', "Usulan penghapusan aset ({$pengajuan->nomor_pengajuan}) berhasil dikirim dan telah ditampung di daftar pengajuan Kepala Unit.");
    }

    /**
     * Halaman daftar riwayat pengajuan milik Pegawai/Dosen.
     */
    public function riwayat(Request $request): Response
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
            $query->where(fn ($q) => $q->where('nomor_pengajuan', 'like', $keyword)->orWhere('keterangan', 'like', $keyword));
        }

        $daftarRiwayat = $query->paginate(10)->withQueryString()->through(function (Pengajuan $p) {
            $isRevisi = $p->is_revisi;
            $meta = PengajuanFormatterService::getStatusMeta($p->status, $isRevisi);
            $labelStatus = $p->status === 'draft' && ! $isRevisi ? 'Ditampung Kepala Unit' : $meta['label'];

            return [
                'id_pengajuan' => $p->id_pengajuan,
                'nomor_pengajuan' => $p->nomor_pengajuan,
                'jenis_pengajuan' => $p->jenis_pengajuan,
                'jenis_label' => $p->jenis_pengajuan === 'penghapusan' ? 'Pengembalian Aset' : ucfirst($p->jenis_pengajuan),
                'tanggal_pengajuan' => $p->tanggal_pengajuan?->format('d M Y') ?? '-',
                'keterangan_singkat' => $this->formatter->ambilPerihal($p->keterangan),
                'penanggung_jawab_usulan' => $p->pemohon?->nama_lengkap ?? '-',
                'items' => $this->formatter->formatItems($p),
                'total_estimasi' => $this->formatter->hitungTotalEstimasi($p),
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
    public function show(Request $request, Pengajuan $pengajuan): Response
    {
        $user = $request->user();
        $berhak = (int) $pengajuan->id_pemohon === (int) $user->id_pengguna
            || $pengajuan->riwayatStatus()->where('id_pengguna', $user->id_pengguna)->exists();

        if (! $berhak) {
            abort(403, 'Anda tidak memiliki hak akses untuk melihat pengajuan ini.');
        }

        $detail = $this->formatter->formatDetail($pengajuan);
        if ($detail['status'] === 'draft' && ! $detail['is_revisi']) {
            $detail['status_label'] = 'Ditampung Kepala Unit';
            $detail['status_nada'] = 'info';
        }

        return Inertia::render('Pengajuan/Show', [
            'pengajuan' => $detail,
            'modePegawai' => true,
        ]);
    }

    private function generateNomorPengajuan(string $kode): string
    {
        $tahun = now()->format('Y');
        $prefix = "{$kode}-{$tahun}-";
        $terakhir = Pengajuan::query()
            ->where('nomor_pengajuan', 'like', "{$prefix}%")
            ->lockForUpdate()
            ->orderByDesc('nomor_pengajuan')
            ->value('nomor_pengajuan');

        $urut = 1;
        if ($terakhir && preg_match('/^' . preg_quote($kode, '/') . '-\d{4}-(\d{4})$/', $terakhir, $m)) {
            $urut = ((int) $m[1]) + 1;
        }
        $nomor = $prefix . str_pad((string) $urut, 4, '0', STR_PAD_LEFT);
        while (Pengajuan::query()->where('nomor_pengajuan', $nomor)->exists()) {
            $urut++;
            $nomor = $prefix . str_pad((string) $urut, 4, '0', STR_PAD_LEFT);
        }

        return $nomor;
    }

    private function labelUnitPengusul(User $user): string
    {
        $unit = $user->unit?->nama_unit ?? '-';

        return $user->subUnit ? "{$unit} ({$user->subUnit->nama_sub_unit})" : $unit;
    }

    private function simpanLampiranOpsional(Request $request, Pengajuan $pengajuan, User $user, string $folder, string $jenisDokumen): void
    {
        if (! $request->hasFile('lampiran')) {
            return;
        }

        foreach ($request->file('lampiran') as $file) {
            if (! $file->isValid()) {
                continue;
            }
            $namaSimpan = Str::uuid() . '.' . $file->getClientOriginalExtension();
            $path = $file->storeAs($folder, $namaSimpan, 'public');

            Dokumen::query()->create([
                'id_pengajuan' => $pengajuan->id_pengajuan,
                'id_aset' => null,
                'id_pengunggah' => $user->id_pengguna,
                'jenis_dokumen' => $jenisDokumen,
                'nama_file' => Str::limit($file->getClientOriginalName(), 145),
                'path_file' => $path,
                'tanggal_unggah' => now(),
            ]);
        }
    }

    private function catatRiwayatDanLogUsulan(Pengajuan $pengajuan, User $user, string $catatan, string $aksi, string $deskripsiLog): void
    {
        RiwayatStatusPengajuan::query()->create([
            'id_pengajuan' => $pengajuan->id_pengajuan,
            'id_pengguna' => $user->id_pengguna,
            'status_baru' => 'draft',
            'catatan' => $catatan,
            'waktu' => now(),
        ]);

        ActivityLogger::record($aksi, 'pengajuan', $pengajuan->id_pengajuan, $deskripsiLog, $user->id_pengguna);
    }
}
