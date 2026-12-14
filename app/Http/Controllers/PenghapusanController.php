<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProsesPenghapusanRequest;
use App\Http\Requests\StorePenghapusanRequest;
use App\Http\Requests\UpdatePenghapusanRequest;
use App\Models\Aset;
use App\Models\Dokumen;
use App\Models\ItemPenghapusan;
use App\Models\ItemPerbaikan;
use App\Models\Pengajuan;
use App\Models\PenempatanAset;
use App\Models\RiwayatStatusPengajuan;
use App\Models\Ruangan;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\PengajuanStatusService;
use App\Support\StatusPekerjaanTeknisi;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class PenghapusanController extends Controller
{
    public function __construct(
        protected ?PengajuanStatusService $statusService = null
    ) {
        $this->statusService = $statusService ?? app(PengajuanStatusService::class);
    }

    /**
     * Tampilkan formulir pengajuan penghapusan aset baru untuk Pemohon.
     */
    public function create(Request $request): Response
    {
        $user = $request->user()->load(['unit', 'subUnit']);

        // Ambil daftar aset aktif unit pemohon yang tidak bentrok transaksi aktif (non-draft)
        $asetIdsBentrok = array_values(array_unique(array_merge(
            \App\Support\AsetGuard::asetIdsPerbaikanAktif(),
            \App\Support\AsetGuard::asetIdsMutasiAktif(),
            \App\Support\AsetGuard::asetIdsPenghapusanAktif()
        )));

        $queryAset = Aset::query()
            ->where('status_aset', 'aktif')
            ->whereHas('penempatan', fn ($q) => $q->whereNull('tanggal_selesai'))
            ->with([
                'kategori',
                'penempatanAktif.ruangan.gedung',
                'penempatanAktif.penanggungJawab',
            ]);

        if (! empty($asetIdsBentrok)) {
            $queryAset->whereNotIn('id_aset', $asetIdsBentrok);
        }

        if (! empty($user->id_unit)) {
            $queryAset->whereHas('penempatan', function ($q) use ($user) {
                $q->whereNull('tanggal_selesai')
                    ->whereHas('ruangan', fn ($qr) => $qr->where('id_unit', $user->id_unit));
            });
        }

        $daftarAset = $queryAset->orderBy('nama_barang')->get()->map(function (Aset $aset) {
            $penempatan = $aset->penempatanAktif;
            $ruangan = $penempatan?->ruangan;
            $gedung = $ruangan?->gedung;
            $pj = $penempatan?->penanggungJawab;

            return [
                'id_aset' => $aset->id_aset,
                'kode_aset' => $aset->kode_aset,
                'nama_barang' => $aset->nama_barang,
                'kategori' => $aset->kategori?->nama_kategori ?? '-',
                'kondisi' => $aset->kondisi,
                'tahun_perolehan' => $aset->tahun_perolehan ?? '-',
                'harga_perolehan' => (float) ($aset->harga_perolehan ?? 0),
                'spesifikasi' => $aset->spesifikasi,
                'ruangan_nama' => $ruangan ? ($gedung ? "{$gedung->nama_gedung} - {$ruangan->nama_ruangan}" : $ruangan->nama_ruangan) : 'Belum ditentukan',
                'pj_nama' => $pj?->nama_lengkap ?? 'Belum ditentukan',
            ];
        });

        return Inertia::render('Penghapusan/Create', [
            'pemohon' => [
                'id_pengguna' => $user->id_pengguna,
                'nama_lengkap' => $user->nama_lengkap,
                'nip' => $user->nip,
                'unit_nama' => $user->unit?->nama_unit ?? 'Fakultas Teknologi Informasi',
                'sub_unit_nama' => $user->subUnit?->nama_sub_unit,
            ],
            'daftarAset' => $daftarAset,
        ]);
    }

    /**
     * Simpan pengajuan usulan penghapusan baru (draf atau diajukan).
     */
    public function store(StorePenghapusanRequest $request): RedirectResponse
    {
        $user = $request->user()->load(['unit', 'subUnit']);
        $status = $request->input('aksi') === 'draft' ? 'draft' : 'diajukan';

        $pengajuan = DB::transaction(function () use ($request, $user, $status) {
            $nomorPengajuan = $this->generateNomorPengajuan();

            $unitPengusul = $user->unit?->nama_unit ?? '-';
            if ($user->subUnit) {
                $unitPengusul .= ' (' . $user->subUnit->nama_sub_unit . ')';
            }

            $keteranganParts = [
                "Perihal: {$request->input('perihal')}",
                "Unit Pengusul: {$unitPengusul}",
                "Dasar Usulan: {$request->input('dasar_usulan')}",
                "Alasan & Penjelasan Kondisi: {$request->input('alasan_penghapusan')}",
            ];
            $keterangan = implode("\n", $keteranganParts);

            // 1. Simpan tabel pengajuan (Pengembalian Aset ke Fakultas)
            $pengajuan = Pengajuan::create([
                'id_pemohon' => $user->id_pengguna,
                'nomor_pengajuan' => $nomorPengajuan,
                'jenis_pengajuan' => 'pengembalian',
                'tanggal_pengajuan' => now(),
                'keterangan' => $keterangan,
                'status' => $status,
            ]);

            // 2. Simpan item_penghapusan
            foreach ($request->input('items', []) as $itemData) {
                ItemPenghapusan::create([
                    'id_pengajuan' => $pengajuan->id_pengajuan,
                    'id_aset' => $itemData['id_aset'],
                    'jalur_penghapusan' => null,
                    'catatan_tim_penilai' => null,
                    'pihak_penerima' => null,
                    'nilai_penjualan' => null,
                    'tanggal_penghapusan' => null,
                ]);
            }

            // 3. Simpan dokumen lampiran
            if ($request->hasFile('lampiran')) {
                foreach ($request->file('lampiran') as $file) {
                    if (! $file->isValid()) {
                        continue;
                    }

                    $namaAsli = $file->getClientOriginalName();
                    $namaSimpan = Str::uuid() . '.' . $file->getClientOriginalExtension();
                    $path = $file->storeAs("dokumen/penghapusan/{$pengajuan->id_pengajuan}", $namaSimpan, 'public');

                    Dokumen::create([
                        'id_pengajuan' => $pengajuan->id_pengajuan,
                        'id_pengunggah' => $user->id_pengguna,
                        'nama_file' => $namaAsli,
                        'path_file' => $path,
                        'jenis_dokumen' => 'surat_pengajuan',
                        'tanggal_unggah' => now(),
                    ]);
                }
            }

            // 4. Catat riwayat status
            $catatanRiwayat = $status === 'draft'
                ? 'Draf usulan pengembalian aset disimpan'
                : 'Usulan pengembalian aset diajukan oleh Ketua Departemen langsung ke Dekan';

            RiwayatStatusPengajuan::create([
                'id_pengajuan' => $pengajuan->id_pengajuan,
                'id_pengguna' => $user->id_pengguna,
                'status_baru' => $status,
                'catatan' => $catatanRiwayat,
                'waktu' => now(),
            ]);

            // 5. Audit log
            ActivityLogger::record(
                $status === 'draft' ? 'simpan_draft_pengembalian' : 'kirim_pengajuan_pengembalian',
                'pengajuan',
                $pengajuan->id_pengajuan,
                $status === 'draft'
                    ? "Menyimpan draf usulan pengembalian aset {$pengajuan->nomor_pengajuan}"
                    : "Mengirimkan usulan pengembalian aset {$pengajuan->nomor_pengajuan} ke Dekan",
                $user->id_pengguna
            );

            return $pengajuan;
        });

        $pesanStatus = $status === 'draft'
            ? 'Draf usulan pengembalian aset berhasil disimpan.'
            : 'Usulan pengembalian aset berhasil diajukan langsung kepada Dekan.';

        return redirect()
            ->route('pemohon.pengajuan.show', $pengajuan->id_pengajuan)
            ->with('status', $pesanStatus);
    }

    /**
     * Cek apakah Kepala Unit berhak mengedit usulan penghapusan ini (milik sendiri atau usulan pegawai di unitnya).
     */
    protected function berhakAksesPenghapusan(User $user, Pengajuan $pengajuan): bool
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

        return ! $pembuat->hasRole('pemohon');
    }

    /**
     * Tampilkan formulir edit usulan penghapusan (status 'draft' / perlu revisi).
     */
    public function edit(Request $request, Pengajuan $pengajuan): Response
    {
        $user = $request->user();

        if (! $this->berhakAksesPenghapusan($user, $pengajuan)) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengubah usulan penghapusan ini.');
        }

        if ($pengajuan->status !== 'draft') {
            abort(403, 'Usulan penghapusan yang sudah diproses atau disetujui tidak dapat diedit.');
        }

        if (! in_array($pengajuan->jenis_pengajuan, ['penghapusan', 'pengembalian'], true)) {
            abort(404, 'Formulir edit ini hanya untuk usulan pengembalian / penghapusan aset.');
        }

        $pengajuan->load([
            'itemPenghapusan.aset.kategori',
            'itemPenghapusan.aset.penempatanAktif.ruangan.gedung',
            'itemPenghapusan.aset.penempatanAktif.penanggungJawab',
            'dokumen',
            'riwayatStatus.pengguna',
        ]);

        // Ekstraksi data keterangan
        $perihal = '';
        if (preg_match('/^Perihal:\s*(.*)$/m', $pengajuan->keterangan, $m)) {
            $perihal = trim($m[1]);
        }
        $dasarUsulan = 'Rusak berat / tidak ekonomis';
        if (preg_match('/^Dasar Usulan:\s*(.*)$/m', $pengajuan->keterangan, $m)) {
            $dasarUsulan = trim($m[1]);
        }
        $alasan = '';
        if (preg_match('/^Alasan & Penjelasan Kondisi:\s*(.*)$/ms', $pengajuan->keterangan, $m)) {
            $alasan = trim($m[1]);
        } else {
            $alasan = $pengajuan->keterangan;
        }

        if (empty($perihal)) {
            $perihal = $pengajuan->keterangan;
        }

        $isRevisi = $pengajuan->is_revisi;
        $catatanRevisiTerakhir = null;
        if ($isRevisi) {
            $riwayatRevisi = $pengajuan->riwayatStatus
                ->filter(function ($r) {
                    $catatan = strtolower($r->catatan ?? '');
                    return str_contains($catatan, 'kembali') || str_contains($catatan, 'revisi') || str_contains($catatan, 'perbaikan');
                })
                ->sortByDesc('id_riwayat_status')
                ->first();
            $catatanRevisiTerakhir = $riwayatRevisi?->catatan;
        }

        // Ambil daftar aset yang dapat dipilih
        $asetTerpilihIds = $pengajuan->itemPenghapusan->pluck('id_aset')->all();

        $queryAset = Aset::query()
            ->where('status_aset', 'aktif')
            ->whereDoesntHave('perbaikan', fn ($q) => $q->whereIn('status_perbaikan', StatusPekerjaanTeknisi::STATUS_PERBAIKAN_AKTIF))
            ->whereHas('penempatan', fn ($q) => $q->whereNull('tanggal_selesai'))
            ->with(['kategori', 'penempatanAktif.ruangan.gedung', 'penempatanAktif.penanggungJawab']);

        if (! empty($user->id_unit)) {
            $queryAset->whereHas('penempatan', function ($q) use ($user) {
                $q->whereNull('tanggal_selesai')
                    ->whereHas('ruangan', fn ($qr) => $qr->where('id_unit', $user->id_unit));
            });
        }

        $queryAset->where(function ($q) use ($pengajuan, $asetTerpilihIds) {
            $q->whereIn('id_aset', $asetTerpilihIds)
                ->orWhere(function ($sub) use ($pengajuan) {
                    $sub->whereDoesntHave('mutasi', function ($qm) {
                        $qm->whereHas('pengajuan', function ($qp) {
                            $qp->whereIn('status', ['draft', 'diajukan', 'disetujui_kadep', 'disetujui_pimpinan', 'diproses']);
                        });
                    })->whereDoesntHave('penghapusan', function ($qp) use ($pengajuan) {
                        $qp->where('id_pengajuan', '!=', $pengajuan->id_pengajuan)
                            ->whereHas('pengajuan', function ($qpp) {
                                $qpp->whereIn('status', ['draft', 'diajukan', 'disetujui_kadep', 'disetujui_pimpinan', 'diproses']);
                            });
                    });
                });
        });

        $daftarAset = $queryAset->orderBy('nama_barang')->get()->map(function (Aset $aset) {
            $penempatan = $aset->penempatanAktif;
            $ruangan = $penempatan?->ruangan;
            $gedung = $ruangan?->gedung;
            $pj = $penempatan?->penanggungJawab;

            return [
                'id_aset' => $aset->id_aset,
                'kode_aset' => $aset->kode_aset,
                'nama_barang' => $aset->nama_barang,
                'kategori' => $aset->kategori?->nama_kategori ?? '-',
                'kondisi' => $aset->kondisi,
                'tahun_perolehan' => $aset->tahun_perolehan ?? '-',
                'harga_perolehan' => (float) ($aset->harga_perolehan ?? 0),
                'spesifikasi' => $aset->spesifikasi,
                'ruangan_nama' => $ruangan ? ($gedung ? "{$gedung->nama_gedung} - {$ruangan->nama_ruangan}" : $ruangan->nama_ruangan) : 'Belum ditentukan',
                'pj_nama' => $pj?->nama_lengkap ?? 'Belum ditentukan',
            ];
        });

        $user->load(['unit', 'subUnit']);

        return Inertia::render('Penghapusan/Edit', [
            'pemohon' => [
                'id_pengguna' => $user->id_pengguna,
                'nama_lengkap' => $user->nama_lengkap,
                'nip' => $user->nip,
                'unit_nama' => $user->unit?->nama_unit ?? 'Fakultas Teknologi Informasi',
                'sub_unit_nama' => $user->subUnit?->nama_sub_unit,
            ],
            'pengajuan' => [
                'id_pengajuan' => $pengajuan->id_pengajuan,
                'nomor_pengajuan' => $pengajuan->nomor_pengajuan,
                'status' => $pengajuan->status,
                'is_revisi' => $isRevisi,
                'catatan_revisi_terakhir' => $catatanRevisiTerakhir,
                'perihal' => $perihal,
                'dasar_usulan' => $dasarUsulan,
                'alasan_penghapusan' => $alasan,
                'items' => $pengajuan->itemPenghapusan->map(function ($it) {
                    $aset = $it->aset;
                    $penempatan = $aset?->penempatanAktif;
                    return [
                        'id_item_penghapusan' => $it->id_item_penghapusan,
                        'id_aset' => $it->id_aset,
                        'kode_aset' => $aset?->kode_aset,
                        'nama_barang' => $aset?->nama_barang,
                        'kategori' => $aset?->kategori?->nama_kategori ?? '-',
                        'kondisi' => $aset?->kondisi,
                        'tahun_perolehan' => $aset?->tahun_perolehan ?? '-',
                        'harga_perolehan' => (float) ($aset?->harga_perolehan ?? 0),
                        'ruangan_nama' => $penempatan?->ruangan?->nama_ruangan ?? '-',
                    ];
                }),
                'dokumen' => $pengajuan->dokumen->map(fn ($doc) => [
                    'id_dokumen' => $doc->id_dokumen,
                    'nama_file' => $doc->nama_file,
                    'path_file' => $doc->path_file,
                    'url' => route('dokumen.unduh', $doc->id_dokumen),
                    'tanggal_unggah' => $doc->tanggal_unggah?->format('d M Y, H:i') ?? '-',
                ]),
            ],
            'daftarAset' => $daftarAset,
        ]);
    }

    /**
     * Perbarui pengajuan penghapusan aset draf/revisi.
     */
    public function update(UpdatePenghapusanRequest $request, Pengajuan $pengajuan): RedirectResponse
    {
        $user = $request->user()->load(['unit', 'subUnit']);
        $statusTujuan = $request->input('aksi') === 'diajukan' ? 'diajukan' : 'draft';

        DB::transaction(function () use ($request, $user, $pengajuan, $statusTujuan) {
            $unitPengusul = $user->unit?->nama_unit ?? '-';
            if ($user->subUnit) {
                $unitPengusul .= ' (' . $user->subUnit->nama_sub_unit . ')';
            }

            $pengusulAwalLine = null;
            if (preg_match('/^Pengusul Awal \(Pegawai\/Dosen\):\s*(.*)$/m', (string) $pengajuan->keterangan, $mPengusul)) {
                $pengusulAwalLine = 'Pengusul Awal (Pegawai/Dosen): ' . trim($mPengusul[1]);
            } elseif ((int) $pengajuan->id_pemohon !== (int) $user->id_pengguna) {
                $pengajuan->loadMissing('pemohon');
                if ($pengajuan->pemohon) {
                    $pengusulAwalLine = "Pengusul Awal (Pegawai/Dosen): {$pengajuan->pemohon->nama_lengkap} (NIP: " . ($pengajuan->pemohon->nip ?? '-') . ')';
                }
            }

            $keteranganParts = [
                "Perihal: {$request->input('perihal')}",
                "Unit Pengusul: {$unitPengusul}",
            ];
            if ($pengusulAwalLine) {
                $keteranganParts[] = $pengusulAwalLine;
            }
            $keteranganParts[] = "Dasar Usulan: {$request->input('dasar_usulan')}";
            $keteranganParts[] = "Alasan & Penjelasan Kondisi: {$request->input('alasan_penghapusan')}";

            $keterangan = implode("\n", $keteranganParts);

            // 1. Update tabel pengajuan
            $updatePayload = [
                'keterangan' => $keterangan,
            ];
            if ($statusTujuan === 'diajukan' && (int) $pengajuan->id_pemohon !== (int) $user->id_pengguna) {
                $updatePayload['id_pemohon'] = $user->id_pengguna;
            }
            $pengajuan->update($updatePayload);

            // 2. Sync item_penghapusan
            ItemPenghapusan::where('id_pengajuan', $pengajuan->id_pengajuan)->delete();
            foreach ($request->input('items', []) as $itemData) {
                ItemPenghapusan::create([
                    'id_pengajuan' => $pengajuan->id_pengajuan,
                    'id_aset' => $itemData['id_aset'],
                    'jalur_penghapusan' => null,
                    'catatan_tim_penilai' => null,
                    'pihak_penerima' => null,
                    'nilai_penjualan' => null,
                    'tanggal_penghapusan' => null,
                ]);
            }

            // 3. Hapus dokumen yang ditandai
            if ($request->filled('hapus_dokumen')) {
                $dokumenDihapus = Dokumen::where('id_pengajuan', $pengajuan->id_pengajuan)
                    ->whereIn('id_dokumen', $request->input('hapus_dokumen'))
                    ->get();

                foreach ($dokumenDihapus as $dok) {
                    Storage::disk('public')->delete($dok->path_file);
                    $dok->delete();
                }
            }

            // 4. Unggah dokumen baru
            if ($request->hasFile('lampiran')) {
                foreach ($request->file('lampiran') as $file) {
                    if (! $file->isValid()) {
                        continue;
                    }

                    $namaAsli = $file->getClientOriginalName();
                    $namaSimpan = Str::uuid() . '.' . $file->getClientOriginalExtension();
                    $path = $file->storeAs("dokumen/penghapusan/{$pengajuan->id_pengajuan}", $namaSimpan, 'public');

                    Dokumen::create([
                        'id_pengajuan' => $pengajuan->id_pengajuan,
                        'id_pengunggah' => $user->id_pengguna,
                        'nama_file' => $namaAsli,
                        'path_file' => $path,
                        'jenis_dokumen' => 'surat_pengajuan',
                        'tanggal_unggah' => now(),
                    ]);
                }
            }

            // 5. Update status
            if ($statusTujuan === 'diajukan') {
                $this->statusService->kirimDraft($pengajuan, $user->id_pengguna);

                ActivityLogger::record(
                    'kirim_ulang_penghapusan',
                    'pengajuan',
                    $pengajuan->id_pengajuan,
                    "Mengirimkan usulan penghapusan aset {$pengajuan->nomor_pengajuan} ke antrean pemeriksaan",
                    $user->id_pengguna
                );
            } else {
                $riwayatDraftTerakhir = RiwayatStatusPengajuan::where('id_pengajuan', $pengajuan->id_pengajuan)
                    ->where('status_baru', 'draft')
                    ->orderByDesc('id_riwayat_status')
                    ->first();

                if ($riwayatDraftTerakhir) {
                    $riwayatDraftTerakhir->update(['waktu' => now()]);
                }

                ActivityLogger::record(
                    'update_draft_penghapusan',
                    'pengajuan',
                    $pengajuan->id_pengajuan,
                    "Memperbarui draf usulan penghapusan aset {$pengajuan->nomor_pengajuan}",
                    $user->id_pengguna
                );
            }
        });

        $pesanStatus = $statusTujuan === 'diajukan'
            ? 'Usulan penghapusan aset berhasil dikirim ke antrean verifikasi Operator.'
            : 'Perubahan draf usulan penghapusan aset berhasil disimpan.';

        return redirect()
            ->route('pemohon.pengajuan.show', $pengajuan->id_pengajuan)
            ->with('status', $pesanStatus);
    }

    /**
     * Tampilkan meja kerja Operator untuk pemrosesan penghapusan aset 3 jalur.
     */
    public function indexOperator(Request $request): Response
    {
        // 1. Antrean pengembalian aset siap ditindaklanjuti Fakultas
        $antreanPenghapusan = Pengajuan::query()
            ->whereIn('jenis_pengajuan', ['penghapusan', 'pengembalian'])
            ->whereIn('status', ['diteruskan_kasi', 'disetujui_pimpinan', 'diproses'])
            ->with([
                'pemohon.unit',
                'itemPenghapusan.aset.kategori',
                'itemPenghapusan.aset.penempatanAktif.ruangan.gedung',
                'itemPenghapusan.aset.penempatanAktif.penanggungJawab',
                'dokumen',
                'riwayatStatus.pengguna',
            ])
            ->orderByDesc('id_pengajuan')
            ->get();

        // 2. Riwayat pengembalian & tindak lanjut Fakultas yang telah selesai
        $queryRiwayat = Pengajuan::query()
            ->whereIn('jenis_pengajuan', ['penghapusan', 'pengembalian'])
            ->where('status', 'selesai')
            ->with([
                'pemohon.unit',
                'itemPenghapusan.aset.kategori',
                'itemPenghapusan.aset.penempatanAktif.ruangan.gedung',
                'dokumen',
                'beritaAcara',
                'riwayatStatus.pengguna',
            ]);

        if ($request->filled('q')) {
            $q = trim($request->q);
            $queryRiwayat->where(function ($sub) use ($q) {
                $sub->where('nomor_pengajuan', 'like', "%{$q}%")
                    ->orWhere('keterangan', 'like', "%{$q}%")
                    ->orWhereHas('pemohon', fn ($qp) => $qp->where('nama_lengkap', 'like', "%{$q}%"))
                    ->orWhereHas('itemPenghapusan.aset', fn ($qa) => $qa->where('nama_barang', 'like', "%{$q}%")->orWhere('kode_aset', 'like', "%{$q}%"))
                    ->orWhereHas('itemPenghapusan', fn ($qi) => $qi->where('pihak_penerima', 'like', "%{$q}%")->orWhere('jalur_penghapusan', 'like', "%{$q}%"));
            });
        }

        $riwayatPenghapusan = $queryRiwayat->orderByDesc('id_pengajuan')
            ->paginate(10)
            ->withQueryString();

        $daftarRuangan = Ruangan::query()
            ->with('gedung')
            ->orderBy('nama_ruangan')
            ->get(['id_ruangan', 'id_gedung', 'nomor_ruangan', 'nama_ruangan']);

        // 3. Statistik Meja Kerja Fakultas
        $statistik = [
            'siap_diproses' => Pengajuan::whereIn('jenis_pengajuan', ['penghapusan', 'pengembalian'])
                ->whereIn('status', ['diteruskan_kasi', 'disetujui_pimpinan', 'diproses'])->count(),
            'menunggu_persetujuan' => Pengajuan::whereIn('jenis_pengajuan', ['penghapusan', 'pengembalian'])
                ->whereIn('status', ['diajukan', 'disetujui_dekan', 'ditolak_dekan', 'disetujui_wadek2', 'ditolak_wadek2', 'disetujui_kadep'])->count(),
            'penghapusan_selesai' => Pengajuan::whereIn('jenis_pengajuan', ['penghapusan', 'pengembalian'])
                ->where('status', 'selesai')->count(),
            'total_aset_dihapus' => ItemPenghapusan::whereHas('pengajuan', fn ($q) => $q->where('status', 'selesai'))->count(),
        ];

        return Inertia::render('Penghapusan/Index', [
            'antreanPenghapusan' => $antreanPenghapusan,
            'riwayatPenghapusan' => $riwayatPenghapusan,
            'daftarRuangan' => $daftarRuangan,
            'statistik' => $statistik,
            'filters' => [
                'q' => $request->input('q', ''),
            ],
        ]);
    }

    /**
     * Eksekusi tindak lanjut barang dikembalikan ke Fakultas (mendukung pilihan tindak lanjut per aset):
     * 1. Dihapus ('dihapus' -> status_aset = dihapus)
     * 2. Diperbaiki ('diperbaiki' -> status_aset = dalam_perbaikan + buat tiket ItemPerbaikan Fakultas)
     * 3. Disimpan di Gudang ('disimpan_gudang' -> status_aset = disimpan_gudang)
     * 4. Dilelang ('dilelang' -> status_aset = dilelang + catat harga lelang khusus aset tersebut)
     */
    public function proses(ProsesPenghapusanRequest $request, Pengajuan $pengajuan): RedirectResponse
    {
        $user = $request->user();

        if (! in_array($pengajuan->jenis_pengajuan, ['penghapusan', 'pengembalian'], true)) {
            abort(422, 'Pengajuan ini bukan pengajuan pengembalian / penghapusan aset.');
        }

        $statusDiizinkan = $user->isKasiAset()
            ? ['diteruskan_kasi', 'disetujui_pimpinan', 'diproses']
            : ['disetujui_pimpinan', 'diproses'];

        if (! in_array($pengajuan->status, $statusDiizinkan, true)) {
            abort(422, 'Pengajuan pengembalian aset belum didisposisikan oleh Kasi Aset atau sudah selesai diproses.');
        }

        DB::transaction(function () use ($request, $user, $pengajuan, $statusDiizinkan) {
            $pengajuanLocked = Pengajuan::query()->with(['itemPenghapusan.aset'])->lockForUpdate()->findOrFail($pengajuan->id_pengajuan);
            if (! in_array($pengajuanLocked->status, $statusDiizinkan, true)) {
                abort(422, 'Pengajuan pengembalian aset sudah selesai diproses atau tidak siap dieksekusi.');
            }
            foreach ($pengajuanLocked->itemPenghapusan as $itemCek) {
                if (! $itemCek->aset || $itemCek->aset->status_aset !== 'aktif') {
                    abort(422, "Aset {$itemCek->aset?->kode_aset} tidak lagi berstatus aktif sehingga pengembalian/penghapusan tidak dapat dieksekusi.");
                }
            }
            $pengajuan = $pengajuanLocked;
            $tanggalPenghapusan = Carbon::parse($request->tanggal_penghapusan);

            $catatanPenilaiParts = [];
            if ($request->filled('catatan_tindak_lanjut')) {
                $catatanPenilaiParts[] = 'Catatan Fakultas: ' . trim((string) $request->catatan_tindak_lanjut);
            }
            if ($request->filled('catatan_tim_peneliti')) {
                $catatanPenilaiParts[] = "Kajian Tim Peneliti: {$request->catatan_tim_peneliti}";
            }
            if ($request->filled('catatan_tim_penilai')) {
                $catatanPenilaiParts[] = "Tim Penilai Rektorat: {$request->catatan_tim_penilai}";
            }
            if ($request->filled('nomor_persetujuan_rektor')) {
                $catatanPenilaiParts[] = "Referensi Surat / SK: {$request->nomor_persetujuan_rektor}";
            }
            $catatanPenilai = ! empty($catatanPenilaiParts) ? implode("\n", $catatanPenilaiParts) : null;

            $itemsById = [];
            if ($request->has('items')) {
                foreach ($request->input('items', []) as $row) {
                    $itemsById[(int) $row['id_item_penghapusan']] = $row;
                }
            }

            $rekapJalur = [];
            $totalHargaLelang = 0.0;

            foreach ($pengajuan->itemPenghapusan as $item) {
                $konfig = $itemsById[(int) $item->id_item_penghapusan] ?? null;

                $jalurItem = $konfig
                    ? (string) $konfig['jalur_penghapusan']
                    : (string) $request->input('jalur_penghapusan');

                $pihakPenerimaInput = $konfig
                    ? ($konfig['pihak_penerima'] ?? $request->input('pihak_penerima'))
                    : $request->input('pihak_penerima');

                $ruanganGudangItem = $konfig
                    ? ($konfig['id_ruangan_gudang'] ?? $request->input('id_ruangan_gudang'))
                    : $request->input('id_ruangan_gudang');

                $hargaLelangInput = $konfig
                    ? ($konfig['harga_lelang'] ?? $request->input('nilai_taksiran'))
                    : ($request->input('harga_lelang') ?? $request->input('nilai_taksiran'));

                $pihakPenerima = in_array($jalurItem, ['sharing_internal', 'hibah_luar', 'hibah'], true)
                    ? $pihakPenerimaInput
                    : ($jalurItem === 'disimpan_gudang' ? 'Gudang Aset Fakultas Teknologi Informasi' : null);

                $nilaiPenjualan = in_array($jalurItem, ['dilelang', 'penjualan_lelang', 'penjualan'], true)
                    ? (float) ($hargaLelangInput ?? 0)
                    : null;

                if ($nilaiPenjualan !== null) {
                    $totalHargaLelang += $nilaiPenjualan;
                }

                $rekapJalur[$jalurItem] = ($rekapJalur[$jalurItem] ?? 0) + 1;

                $item->update([
                    'jalur_penghapusan' => $jalurItem,
                    'tanggal_penghapusan' => $tanggalPenghapusan,
                    'pihak_penerima' => $pihakPenerima,
                    'catatan_tim_penilai' => $catatanPenilai,
                    'nilai_penjualan' => $nilaiPenjualan,
                ]);

                if ($item->aset) {
                    // Tutup penempatan aktif di departemen asal untuk seluruh aset yang dieksekusi
                    PenempatanAset::where('id_aset', $item->id_aset)
                        ->whereNull('tanggal_selesai')
                        ->update([
                            'tanggal_selesai' => $tanggalPenghapusan,
                            'keterangan' => "Dikembalikan ke Fakultas (Tindak lanjut: {$jalurItem}) - {$pengajuan->nomor_pengajuan}",
                        ]);

                    if ($jalurItem === 'diperbaiki') {
                        $item->aset->update(['status_aset' => 'dalam_perbaikan']);

                        ItemPerbaikan::query()->create([
                            'id_pengajuan' => $pengajuan->id_pengajuan,
                            'id_aset' => $item->id_aset,
                            'deskripsi_kerusakan' => "Tindak lanjut pengembalian aset ke Fakultas ({$pengajuan->nomor_pengajuan}). "
                                . ($request->catatan_tindak_lanjut ?: 'Perlu perbaikan tingkat Fakultas.'),
                            'status_perbaikan' => 'disetujui',
                        ]);
                    } elseif ($jalurItem === 'disimpan_gudang') {
                        $item->aset->update(['status_aset' => 'disimpan_gudang']);

                        if (! empty($ruanganGudangItem)) {
                            PenempatanAset::create([
                                'id_aset' => $item->id_aset,
                                'id_ruangan' => (int) $ruanganGudangItem,
                                'id_pengguna_pj' => $user->id_pengguna,
                                'id_item_mutasi' => null,
                                'tanggal_mulai' => $tanggalPenghapusan,
                                'tanggal_selesai' => null,
                                'keterangan' => "Disimpan di Gudang Fakultas dari pengembalian {$pengajuan->nomor_pengajuan}",
                            ]);
                        }
                    } elseif ($jalurItem === 'dilelang') {
                        $item->aset->update(['status_aset' => 'dilelang']);
                    } else {
                        // 'dihapus' maupun jalur penghapusan legacy
                        $dataUpdateAset = ['status_aset' => 'dihapus'];
                        if (! in_array($jalurItem, ['sharing_internal', 'hibah_luar', 'hibah'], true)) {
                            $dataUpdateAset['kondisi'] = 'rusak_berat';
                        }
                        $item->aset->update($dataUpdateAset);
                    }
                }
            }

            if ($request->hasFile('dokumen_sk')) {
                $file = $request->file('dokumen_sk');
                if ($file->isValid()) {
                    $namaAsli = $file->getClientOriginalName();
                    $namaSimpan = Str::uuid() . '.' . $file->getClientOriginalExtension();
                    $path = $file->storeAs("dokumen/penghapusan/{$pengajuan->id_pengajuan}", $namaSimpan, 'public');

                    Dokumen::create([
                        'id_pengajuan' => $pengajuan->id_pengajuan,
                        'id_pengunggah' => $user->id_pengguna,
                        'nama_file' => $namaAsli,
                        'path_file' => $path,
                        'jenis_dokumen' => 'surat_persetujuan',
                        'tanggal_unggah' => now(),
                    ]);
                }
            }

            $ringkasanParts = [];
            foreach ($rekapJalur as $kodeJalur => $jumlahUnit) {
                $label = match ($kodeJalur) {
                    'dihapus' => 'Dihapuskan',
                    'diperbaiki' => 'Diperbaiki oleh Fakultas',
                    'disimpan_gudang' => 'Disimpan di Gudang Fakultas',
                    'dilelang' => 'Dilelang',
                    'sharing_internal' => 'Sharing Internal UNAND',
                    'hibah_luar', 'hibah' => 'Hibah Pihak Luar',
                    'penjualan_lelang', 'penjualan' => 'Penjualan / Lelang',
                    default => ucfirst(str_replace('_', ' ', $kodeJalur)),
                };

                if (count($rekapJalur) === 1 && $jumlahUnit === 1) {
                    $ringkasanParts[] = $kodeJalur === 'dilelang'
                        ? "{$label} (Harga Lelang: Rp " . number_format($totalHargaLelang, 0, ',', '.') . ')'
                        : $label;
                } else {
                    $ringkasanParts[] = $kodeJalur === 'dilelang'
                        ? "{$jumlahUnit} unit {$label} (Total Harga Lelang: Rp " . number_format($totalHargaLelang, 0, ',', '.') . ')'
                        : "{$jumlahUnit} unit {$label}";
                }
            }
            $jalurLabel = implode(', ', $ringkasanParts);

            $catatanSelesai = "Tindak lanjut pengembalian aset ditetapkan Fakultas: {$jalurLabel}.";
            if ($request->filled('catatan_tindak_lanjut')) {
                $catatanSelesai .= ' Catatan: ' . trim((string) $request->catatan_tindak_lanjut) . '.';
            }

            $this->statusService->ubahStatus(
                $pengajuan,
                'selesai',
                $user->id_pengguna,
                $catatanSelesai
            );

            ActivityLogger::record(
                'tindak_lanjut_pengembalian',
                'pengajuan',
                $pengajuan->id_pengajuan,
                "Tindak lanjut pengembalian aset {$pengajuan->nomor_pengajuan} ({$jalurLabel}) berhasil dieksekusi",
                $user->id_pengguna
            );
        });

        return redirect()
            ->route('penghapusan.index')
            ->with('status', "Tindak lanjut pengembalian aset ({$pengajuan->nomor_pengajuan}) berhasil dieksekusi dan status aset telah diperbarui.");
    }

    /**
     * Generate nomor pengajuan unik dengan format PKB-YYYY-XXXX.
     */
    protected function generateNomorPengajuan(): string
    {
        $tahun = date('Y');
        $prefix = "PKB-{$tahun}-";

        $terakhir = Pengajuan::query()
            ->where('nomor_pengajuan', 'like', "{$prefix}%")
            ->orderByDesc('nomor_pengajuan')
            ->lockForUpdate()
            ->first();

        $urutan = 1;
        if ($terakhir && preg_match('/' . preg_quote($prefix, '/') . '(\d+)/', $terakhir->nomor_pengajuan, $matches)) {
            $urutan = (int) $matches[1] + 1;
        }

        $nomor = sprintf('%s%04d', $prefix, $urutan);
        while (Pengajuan::where('nomor_pengajuan', $nomor)->exists()) {
            $urutan++;
            $nomor = sprintf('%s%04d', $prefix, $urutan);
        }

        return $nomor;
    }
}
