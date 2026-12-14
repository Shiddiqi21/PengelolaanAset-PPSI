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
use App\Models\Vendor;
use App\Services\ActivityLogger;
use App\Services\PengajuanStatusService;
use App\Support\AsetGuard;
use App\Support\PeranNama;
use App\Support\StatusPekerjaanTeknisi;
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

    /**
     * Pembungkus publik untuk pengecekan akses kepala unit dari controller lain.
     */
    public function bolehAksesUnitPemohon(User $user, Pengajuan $pengajuan): bool
    {
        return $this->berhakAksesKepalaUnit($user, $pengajuan);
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
            if (in_array($request->jenis, ['penghapusan', 'pengembalian'], true)) {
                $query->whereIn('jenis_pengajuan', ['penghapusan', 'pengembalian']);
            } else {
                $query->where('jenis_pengajuan', $request->jenis);
            }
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
            $meta = self::getStatusMeta($p->status, $isRevisi, $p->jenis_pengajuan);
            $totalEstimasi = $this->hitungTotalEstimasi($p);
            $isTampunganPegawai = (int) $p->id_pemohon !== (int) $user->id_pengguna
                || str_contains($p->keterangan ?? '', 'Pengusul Awal (Pegawai/Dosen):');

            return [
                'id_pengajuan' => $p->id_pengajuan,
                'nomor_pengajuan' => $p->nomor_pengajuan,
                'jenis_pengajuan' => $p->jenis_pengajuan,
                'jenis_label' => self::getJenisLabel($p->jenis_pengajuan),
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

        $detail = $this->formatPengajuanDetail($pengajuan, modePublik: true);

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

        if ($pengajuan->jenis_pengajuan === 'pengadaan') {
            $belumFeedback = FeedbackPengadaanController::pengadaanBelumFeedbackUntuk($user);
            if ($belumFeedback->isNotEmpty()) {
                $daftarNomor = $belumFeedback->pluck('nomor_pengajuan')->implode(', ');

                return redirect()->route('feedback-pengadaan.index')
                    ->withErrors([
                        'feedback' => "Anda wajib mengisi feedback pengadaan sebelumnya ({$daftarNomor}) terlebih dahulu sebelum mengirim usulan pengadaan baru.",
                    ]);
            }
        }

        if ($pengajuan->jenis_pengajuan === 'pengadaan' && $pengajuan->dokumen()->count() < 1) {
            return redirect()->route('pemohon.pengajuan.show', $pengajuan->id_pengajuan)
                ->withErrors([
                    'status' => 'Pengajuan tidak dapat dikirim karena Surat Pengajuan belum diunggah. Silakan klik Edit pengajuan untuk mengunggah berkas terlebih dahulu.',
                ]);
        }

        if ($pengajuan->jenis_pengajuan === 'pengadaan' && $pengajuan->itemPengadaan()->whereNull('foto_barang_path')->exists()) {
            return redirect()->route('pemohon.pengajuan.show', $pengajuan->id_pengajuan)
                ->withErrors([
                    'status' => 'Pengajuan tidak dapat dikirim karena masih ada item barang yang belum memiliki foto barang. Silakan klik Edit pengajuan untuk melengkapi foto barang.',
                ]);
        }

        if ($pengajuan->jenis_pengajuan === 'mutasi' && $pengajuan->dokumen()->count() < 1) {
            return redirect()->route('pemohon.pengajuan.show', $pengajuan->id_pengajuan)
                ->withErrors([
                    'status' => 'Pengajuan mutasi tidak dapat dikirim karena belum ada dokumen persetujuan/pendukung yang dilampirkan. Silakan klik Edit pengajuan untuk mengunggah berkas terlebih dahulu.',
                ]);
        }

        if (in_array($pengajuan->jenis_pengajuan, ['penghapusan', 'pengembalian'], true) && $pengajuan->dokumen()->count() < 1) {
            return redirect()->route('pemohon.pengajuan.show', $pengajuan->id_pengajuan)
                ->withErrors([
                    'status' => 'Pengajuan pengembalian aset tidak dapat dikirim karena belum ada dokumen foto fisik atau surat usulan yang dilampirkan. Silakan klik Edit pengajuan untuk mengunggah berkas terlebih dahulu.',
                ]);
        }

        if (in_array($pengajuan->jenis_pengajuan, ['perbaikan', 'mutasi', 'penghapusan', 'pengembalian'], true)) {
            $asetIdsDraft = match ($pengajuan->jenis_pengajuan) {
                'perbaikan' => $pengajuan->itemPerbaikan()->pluck('id_aset')->all(),
                'mutasi' => $pengajuan->itemMutasi()->pluck('id_aset')->all(),
                default => $pengajuan->itemPenghapusan()->pluck('id_aset')->all(),
            };
            if (! empty($asetIdsDraft)) {
                $errorAset = AsetGuard::validasiAsetUntukUsulan(
                    array_map('intval', $asetIdsDraft),
                    $user,
                    true,
                    $pengajuan->id_pengajuan
                );
                if ($errorAset !== null) {
                    return redirect()->route('pemohon.pengajuan.show', $pengajuan->id_pengajuan)
                        ->withErrors(['status' => $errorAset]);
                }
            }

            if ($pengajuan->jenis_pengajuan === 'mutasi') {
                $jenisMutasiDraft = $this->ekstrakMutasiMeta($pengajuan)['jenis_mutasi']
                    ?? AsetGuard::JENIS_MUTASI_ANTARRUANGAN;
                $itemsDraftMutasi = $pengajuan->itemMutasi()
                    ->with(['aset.penempatanAktif.ruangan', 'aset.penempatanAktif.penanggungJawab', 'ruanganTujuan.unit'])
                    ->get();

                foreach ($itemsDraftMutasi as $idx => $itemDraft) {
                    $asetDraft = $itemDraft->aset;
                    if (! $asetDraft || ! $asetDraft->penempatanAktif) {
                        return redirect()->route('pemohon.pengajuan.show', $pengajuan->id_pengajuan)
                            ->withErrors(['status' => 'Salah satu aset pada draf mutasi belum memiliki penempatan aktif.']);
                    }

                    $errorItemMutasi = AsetGuard::validasiItemMutasi(
                        $asetDraft,
                        $jenisMutasiDraft,
                        $itemDraft->id_ruangan_tujuan ? (int) $itemDraft->id_ruangan_tujuan : null,
                        $itemDraft->id_pengguna_pj ? (int) $itemDraft->id_pengguna_pj : null,
                        (int) $idx,
                        $itemDraft->ruanganTujuan
                    );

                    if ($errorItemMutasi !== []) {
                        return redirect()->route('pemohon.pengajuan.show', $pengajuan->id_pengajuan)
                            ->withErrors(['status' => (string) reset($errorItemMutasi)]);
                    }

                    if (
                        $jenisMutasiDraft === AsetGuard::JENIS_MUTASI_PERUBAHAN_PJ
                        && (int) $itemDraft->id_ruangan_tujuan !== (int) $asetDraft->penempatanAktif->id_ruangan
                    ) {
                        $itemDraft->update(['id_ruangan_tujuan' => $asetDraft->penempatanAktif->id_ruangan]);
                    }
                }
            }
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

    /**
     * Hapus draf pengajuan milik unit/pemohon (hanya jika status masih draft dan belum masuk alur transaksi).
     */
    public function destroyDraft(Request $request, Pengajuan $pengajuan): RedirectResponse
    {
        $user = $request->user();

        if (! $this->berhakAksesKepalaUnit($user, $pengajuan)) {
            abort(403, 'Anda tidak memiliki akses untuk menghapus pengajuan ini.');
        }

        if ($pengajuan->status !== 'draft') {
            return redirect()
                ->route('pemohon.pengajuan')
                ->with('error', "Pengajuan {$pengajuan->nomor_pengajuan} sudah diajukan/diproses dan tidak dapat dihapus.");
        }

        $punyaTransaksiTerkait = $pengajuan->penerimaanAset()->exists()
            || $pengajuan->beritaAcara()->exists();

        if ($punyaTransaksiTerkait) {
            return redirect()
                ->route('pemohon.pengajuan')
                ->with('error', "Pengajuan {$pengajuan->nomor_pengajuan} sudah memiliki transaksi penerimaan atau BAST terkait sehingga tidak dapat dihapus.");
        }

        $nomor = $pengajuan->nomor_pengajuan;
        $id = $pengajuan->id_pengajuan;

        DB::transaction(function () use ($pengajuan, $user, $nomor, $id) {
            foreach ($pengajuan->dokumen as $dok) {
                if ($dok->path_file) {
                    Storage::disk('public')->delete($dok->path_file);
                }
            }
            $pengajuan->dokumen()->delete();
            $pengajuan->itemPengadaan()->delete();
            $pengajuan->itemPerbaikan()->delete();
            $pengajuan->itemMutasi()->delete();
            $pengajuan->itemPenghapusan()->delete();
            $pengajuan->riwayatStatus()->delete();
            $pengajuan->delete();

            ActivityLogger::record(
                'hapus_draft_pengajuan',
                'pengajuan',
                $id,
                "Menghapus draf pengajuan {$nomor}",
                $user->id_pengguna
            );
        });

        return redirect()
            ->route('pemohon.pengajuan')
            ->with('status', "Draf pengajuan {$nomor} berhasil dihapus.");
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
            ->when($user->id_unit, function ($q) use ($user) {
                $q->where(function ($sub) use ($user) {
                    $sub->where('id_unit', $user->id_unit)
                        ->orWhere('nomor_ruangan', 'MOV-01')
                        ->orWhere('nama_ruangan', 'like', '%Aset Bergerak%');
                });
            })
            ->orderBy('nomor_ruangan')
            ->get(['id_ruangan', 'nomor_ruangan', 'nama_ruangan']);

        $asetIdsBentrok = array_values(array_unique(array_merge(
            AsetGuard::asetIdsPerbaikanAktif(),
            AsetGuard::asetIdsMutasiAktif(),
            AsetGuard::asetIdsPenghapusanAktif()
        )));

        $asetUnit = Aset::query()
            ->where('status_aset', 'aktif')
            ->when(! empty($asetIdsBentrok), fn ($q) => $q->whereNotIn('id_aset', $asetIdsBentrok))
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
                    'id_unit_asal' => $ruangan?->id_unit,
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
                'id_unit' => $r->id_unit,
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
                $meta = self::getStatusMeta($p->status, $isRevisi, $p->jenis_pengajuan);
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
            'daftarVendor' => Vendor::query()
                ->select(['id_vendor', 'nama_vendor', 'kontak'])
                ->orderBy('nama_vendor')
                ->get(),
            'riwayatUsulan' => $riwayatUsulan,
            'jumlahBelumFeedback' => FeedbackPengadaanController::pengadaanBelumFeedbackUntuk($user)->count(),
        ]);
    }

    /**
     * Simpan usulan kebutuhan pengadaan dari Pegawai/Dosen untuk ditampung oleh Kepala Unit (status: draft).
     */
    public function storeUsulanPengadaanPegawai(Request $request): RedirectResponse
    {
        $user = $request->user()->load(['unit', 'subUnit']);

        $belumFeedback = FeedbackPengadaanController::pengadaanBelumFeedbackUntuk($user)->count();
        if ($belumFeedback > 0) {
            return redirect()
                ->route('feedback-pengadaan.index')
                ->with('warning', "Anda memiliki {$belumFeedback} pengadaan selesai yang belum diisi feedback. Harap isi feedback terlebih dahulu sebelum mengusulkan pengadaan berikutnya.");
        }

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
            'items.*.foto_barang' => ['required', 'file', 'mimes:jpg,jpeg,png', 'max:5120'],
            'lampiran' => ['required', 'array', 'min:1'],
            'lampiran.*' => ['file', 'mimes:pdf,doc,docx', 'max:10240'],
        ], [
            'perihal.required' => 'Perihal usulan kebutuhan wajib diisi.',
            'alasan.required' => 'Alasan kebutuhan wajib diisi.',
            'items.required' => 'Minimal satu barang harus diisi.',
            'items.*.foto_barang.required' => 'Foto barang wajib diunggah untuk setiap item usulan pengadaan.',
            'items.*.foto_barang.image' => 'Foto barang harus berupa gambar (JPG, JPEG, atau PNG).',
            'items.*.foto_barang.mimes' => 'Foto barang harus berformat JPG, JPEG, atau PNG.',
            'items.*.foto_barang.max' => 'Ukuran foto barang maksimal 5 MB.',
            'lampiran.required' => 'Surat Pengajuan wajib diunggah.',
            'lampiran.min' => 'Surat Pengajuan wajib diunggah.',
            'lampiran.*.mimes' => 'Berkas Surat Pengajuan hanya boleh berformat PDF atau Word (DOC/DOCX).',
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

            $keteranganParts = [
                "Perihal: {$validated['perihal']}",
                "Unit Pengusul: {$unitPengusul}",
                "Pengusul Awal (Pegawai/Dosen): {$user->nama_lengkap} (NIP: " . ($user->nip ?? '-') . ")",
            ];

            if (! empty($validated['sumber_dana'])) {
                $keteranganParts[] = "Sumber Dana: {$validated['sumber_dana']}";
            }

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

            foreach ($validated['items'] as $idx => $item) {
                $jumlah = (int) $item['jumlah'];
                $harga = (float) $item['harga_satuan'];
                $fotoPath = $request->hasFile("items.{$idx}.foto_barang")
                    ? $request->file("items.{$idx}.foto_barang")->store('dokumen/pengadaan/foto', 'public')
                    : null;

                ItemPengadaan::query()->create([
                    'id_pengajuan' => $pengajuan->id_pengajuan,
                    'id_kategori' => $item['id_kategori'],
                    'id_vendor' => null,
                    'nama_barang' => $item['nama_barang'],
                    'spesifikasi' => $item['spesifikasi'],
                    'foto_barang_path' => $fotoPath,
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
        $asetIds = collect($itemsInput)->pluck('id_aset')->map(fn ($id) => (int) $id)->unique()->values();
        $errorAset = AsetGuard::validasiAsetUntukUsulan($asetIds->all(), $user, true);
        if ($errorAset !== null) {
            return back()->withErrors(['items' => $errorAset])->withInput();
        }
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

        $isPerubahanPj = $request->input('jenis_mutasi') === AsetGuard::JENIS_MUTASI_PERUBAHAN_PJ;

        $validated = $request->validate([
            'perihal' => ['required', 'string', 'max:255'],
            'jenis_mutasi' => ['required', 'string', 'max:100'],
            'tanggal_mutasi' => ['required', 'date'],
            'alasan_mutasi' => ['required', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.id_aset' => ['required', 'integer', 'distinct', 'exists:aset,id_aset'],
            'items.*.id_ruangan_tujuan' => [$isPerubahanPj ? 'nullable' : 'required', 'integer', 'exists:ruangan,id_ruangan'],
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

        $asetIdsMutasi = collect($validated['items'])->pluck('id_aset')->map(fn ($id) => (int) $id)->unique()->values()->all();
        $errorAsetMutasi = AsetGuard::validasiAsetUntukUsulan($asetIdsMutasi, $user, true);
        if ($errorAsetMutasi !== null) {
            return back()->withErrors(['items' => $errorAsetMutasi])->withInput();
        }

        $asetsMutasi = Aset::query()
            ->with(['penempatanAktif.ruangan', 'penempatanAktif.penanggungJawab'])
            ->whereIn('id_aset', $asetIdsMutasi)
            ->get()
            ->keyBy('id_aset');
        $ruanganIdsTujuan = collect($validated['items'])->pluck('id_ruangan_tujuan')->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
        $ruangansTujuan = $ruanganIdsTujuan !== []
            ? Ruangan::query()->with('unit')->whereIn('id_ruangan', $ruanganIdsTujuan)->get()->keyBy('id_ruangan')
            : collect();

        $errorsJenisMutasi = [];
        foreach ($validated['items'] as $idx => $itemData) {
            $aset = $asetsMutasi->get((int) $itemData['id_aset']);
            if (! $aset) {
                continue;
            }
            if (! $aset->penempatanAktif) {
                $errorsJenisMutasi["items.{$idx}.id_aset"] = "Aset \"{$aset->nama_barang}\" ({$aset->kode_aset}) belum memiliki penempatan aktif.";
                continue;
            }
            $idRuanganItem = ! empty($itemData['id_ruangan_tujuan']) ? (int) $itemData['id_ruangan_tujuan'] : null;
            $ruanganTujuan = $idRuanganItem ? $ruangansTujuan->get($idRuanganItem) : null;
            $itemErrors = AsetGuard::validasiItemMutasi(
                $aset,
                (string) $validated['jenis_mutasi'],
                $idRuanganItem,
                ! empty($itemData['id_pengguna_pj_tujuan']) ? (int) $itemData['id_pengguna_pj_tujuan'] : null,
                (int) $idx,
                $ruanganTujuan
            );
            foreach ($itemErrors as $field => $pesan) {
                $errorsJenisMutasi[$field] = $pesan;
            }
        }

        if ($errorsJenisMutasi !== []) {
            return back()->withErrors($errorsJenisMutasi)->withInput();
        }

        $pengajuan = DB::transaction(function () use ($request, $user, $validated, $isPerubahanPj, $asetsMutasi) {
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
                $idRuanganTujuan = $isPerubahanPj
                    ? ($asetsMutasi->get((int) $itemData['id_aset'])?->penempatanAktif?->id_ruangan ?? ($itemData['id_ruangan_tujuan'] ?? null))
                    : $itemData['id_ruangan_tujuan'];

                ItemMutasi::query()->create([
                    'id_pengajuan' => $pengajuan->id_pengajuan,
                    'id_aset' => $itemData['id_aset'],
                    'id_ruangan_tujuan' => $idRuanganTujuan,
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
     * Simpan usulan pengembalian aset dari Pegawai/Dosen untuk ditampung oleh Kepala Unit (status: draft).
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
            'perihal.required' => 'Perihal usulan pengembalian aset wajib diisi.',
            'dasar_usulan.required' => 'Dasar usulan pengembalian wajib dipilih.',
            'alasan_penghapusan.required' => 'Alasan pengembalian dan penjelasan kondisi fisik wajib diisi.',
            'items.required' => 'Minimal satu aset wajib dipilih untuk usulan pengembalian.',
            'items.*.id_aset.required' => 'Aset wajib dipilih.',
        ]);

        $asetIdsHapus = collect($validated['items'])->pluck('id_aset')->map(fn ($id) => (int) $id)->unique()->values()->all();
        $errorAsetHapus = AsetGuard::validasiAsetUntukUsulan($asetIdsHapus, $user, true);
        if ($errorAsetHapus !== null) {
            return back()->withErrors(['items' => $errorAsetHapus])->withInput();
        }

        $pengajuan = DB::transaction(function () use ($request, $user, $validated) {
            $tahun = now()->format('Y');
            $prefix = "PKB-{$tahun}-";
            $terakhir = Pengajuan::query()
                ->where('nomor_pengajuan', 'like', "{$prefix}%")
                ->lockForUpdate()
                ->orderByDesc('nomor_pengajuan')
                ->value('nomor_pengajuan');

            $urut = 1;
            if ($terakhir && preg_match('/^PKB-\d{4}-(\d{4})$/', $terakhir, $m)) {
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
                'jenis_pengajuan' => 'pengembalian',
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
                'catatan' => "Usulan pengembalian aset ke Fakultas ({$jumlahAset} aset) disampaikan oleh {$user->nama_lengkap} (Pegawai/Dosen) dan ditampung oleh Kepala Unit.",
                'waktu' => now(),
            ]);

            ActivityLogger::record(
                'usulan_pengembalian_pegawai_ke_unit',
                'pengajuan',
                $pengajuan->id_pengajuan,
                "Usulan pengembalian {$nomor} ({$jumlahAset} aset) dikirim oleh Pegawai/Dosen {$user->nama_lengkap} untuk ditampung Kepala Unit",
                $user->id_pengguna
            );

            return $pengajuan;
        });

        return redirect()
            ->route('pegawai.riwayat-pengajuan')
            ->with('status', "Usulan pengembalian aset ({$pengajuan->nomor_pengajuan}) berhasil dikirim dan telah ditampung di daftar pengajuan Kepala Unit.");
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
            if (in_array($request->jenis, ['penghapusan', 'pengembalian'], true)) {
                $query->whereIn('jenis_pengajuan', ['penghapusan', 'pengembalian']);
            } else {
                $query->where('jenis_pengajuan', $request->jenis);
            }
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
            $meta = self::getStatusMeta($p->status, $isRevisi, $p->jenis_pengajuan);
            $labelStatus = $p->status === 'draft' && ! $isRevisi
                ? 'Ditampung Kepala Unit'
                : $meta['label'];

            return [
                'id_pengajuan' => $p->id_pengajuan,
                'nomor_pengajuan' => $p->nomor_pengajuan,
                'jenis_pengajuan' => $p->jenis_pengajuan,
                'jenis_label' => self::getJenisLabel($p->jenis_pengajuan),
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

        $detail = $this->formatPengajuanDetail($pengajuan, modePublik: true);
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
    // 2. KASI ASET & OPERATOR ASET FAKULTAS (Disposisi & Eksekusi)
    // ─────────────────────────────────────────────────────────────

    /**
     * Halaman Disposisi Kasi Aset: meneruskan pengajuan yang dikonfirmasi Kepala Kantor ke Operator.
     */
    public function disposisiKasiIndex(Request $request): Response
    {
        return $this->renderAntreanKasiAtauOperator($request, true);
    }

    /**
     * Proses Disposisi oleh Kasi Aset ke Operator ('diteruskan_kasi' -> 'disetujui_pimpinan').
     */
    public function prosesDisposisiKasi(Request $request, Pengajuan $pengajuan): RedirectResponse
    {
        $validated = $request->validate([
            'catatan' => ['nullable', 'string', 'max:1000'],
        ]);

        $errorMsg = null;

        DB::transaction(function () use ($request, $pengajuan, $validated, &$errorMsg) {
            $pengajuanLocked = Pengajuan::query()
                ->with(['itemPengadaan', 'penerimaanAset'])
                ->lockForUpdate()
                ->findOrFail($pengajuan->id_pengajuan);

            if ($pengajuanLocked->status !== 'diteruskan_kasi') {
                abort(403, 'Pengajuan ini tidak sedang menunggu disposisi Kasi Aset.');
            }

            // Blokir "Teruskan ke Operator" pada pengadaan bila vendor belum ditetapkan atau tahap penerimaan Kasi belum selesai
            if ($pengajuanLocked->jenis_pengajuan === 'pengadaan') {
                $itemAktif = $pengajuanLocked->itemPengadaan
                    ->filter(fn ($it) => ($it->status_persetujuan ?? 'disetujui') !== 'ditolak');

                if ($itemAktif->isNotEmpty()) {
                    $adaBelumVendor = $itemAktif->contains(fn ($it) => empty($it->id_vendor));
                    if ($adaBelumVendor) {
                        $errorMsg = 'Tidak dapat meneruskan ke Operator: seluruh barang yang disetujui wajib ditetapkan vendornya terlebih dahulu.';

                        return;
                    }

                    $sudahEvaluasiPenerimaan = \App\Models\EvaluasiVendor::query()
                        ->where('status_evaluasi', 'selesai')
                        ->where(function ($q) use ($pengajuanLocked) {
                            $q->where('id_pengajuan', $pengajuanLocked->id_pengajuan)
                                ->orWhereJsonContains('pengajuan_ids', $pengajuanLocked->id_pengajuan);
                        })
                        ->exists();

                    $semuaItemDiterima = $itemAktif->every(fn ($it) => ! empty($it->tanggal_diterima_kasi));
                    $sudahTerimaKasi = $sudahEvaluasiPenerimaan || $pengajuanLocked->penerimaanAset->isNotEmpty() || $semuaItemDiterima;

                    if (! $sudahTerimaKasi) {
                        $errorMsg = 'Tidak dapat meneruskan ke Operator: seluruh barang yang disetujui wajib dicatat penerimaannya (atau evaluasi penerimaan vendor selesai) di Kasi Aset terlebih dahulu.';

                        return;
                    }

                    $pengajuanLocked->itemPengadaan()
                        ->where(fn ($q) => $q->whereNull('status_persetujuan')->orWhere('status_persetujuan', '!=', 'ditolak'))
                        ->whereNull('tanggal_diterima_kasi')
                        ->update(['tanggal_diterima_kasi' => now()->toDateString()]);

                    $pengajuanLocked->itemPengadaan()
                        ->where(fn ($q) => $q->whereNull('status_persetujuan')->orWhere('status_persetujuan', '!=', 'ditolak'))
                        ->whereNull('diteruskan_operator_at')
                        ->update(['diteruskan_operator_at' => now()]);
                }
            }

            $this->statusService->catatDisposisiKasiAset(
                $pengajuanLocked,
                $request->user()->id_pengguna,
                $validated['catatan'] ?? ''
            );
        });

        if ($errorMsg !== null) {
            return back()->withErrors(['disposisi' => $errorMsg]);
        }

        $pesanSukses = $pengajuan->jenis_pengajuan === 'pengadaan'
            ? "Barang pengadaan {$pengajuan->nomor_pengajuan} dikonfirmasi diterima oleh Kasi Aset dan diteruskan ke Operator untuk pengecekan & distribusi."
            : "Pengajuan {$pengajuan->nomor_pengajuan} berhasil didisposisikan ke Operator Aset Fakultas untuk dieksekusi.";

        return redirect()
            ->route('kasi-aset.disposisi')
            ->with('status', $pesanSukses);
    }

    /**
     * Kasi Aset memilih Eksekusi Langsung untuk pengajuan perbaikan:
     * mengeluarkan pengajuan dari antrean disposisi ('diteruskan_kasi' -> 'diproses')
     * lalu mengarahkan ke halaman modul Perbaikan (/perbaikan).
     */
    public function eksekusiLangsungKasi(Request $request, Pengajuan $pengajuan): RedirectResponse
    {
        $user = $request->user();

        DB::transaction(function () use ($pengajuan, $user) {
            $locked = Pengajuan::query()
                ->lockForUpdate()
                ->findOrFail($pengajuan->id_pengajuan);

            if ($locked->status !== 'diteruskan_kasi' || $locked->jenis_pengajuan !== 'perbaikan') {
                abort(422, 'Pengajuan ini tidak dapat diproses melalui eksekusi langsung.');
            }

            $locked->update(['status' => 'diproses']);

            RiwayatStatusPengajuan::query()->create([
                'id_pengajuan' => $locked->id_pengajuan,
                'id_pengguna' => $user->id_pengguna,
                'status_baru' => 'diproses',
                'catatan' => "Kasi Aset ({$user->nama_lengkap}) memilih eksekusi langsung pada pengajuan perbaikan {$locked->nomor_pengajuan}.",
                'waktu' => now(),
            ]);

            ActivityLogger::record(
                'eksekusi_langsung_kasi',
                'pengajuan',
                $locked->id_pengajuan,
                "Kasi Aset ({$user->nama_lengkap}) memilih eksekusi langsung pada pengajuan {$locked->nomor_pengajuan}",
                $user->id_pengguna
            );
        });

        return redirect()
            ->route('perbaikan.index')
            ->with('status', "Pengajuan {$pengajuan->nomor_pengajuan} diambil untuk eksekusi langsung. Silakan tugaskan teknisi perbaikan.");
    }

    /**
     * Catat penerimaan barang per item oleh Kasi Aset (syarat: seluruh item pengajuan sudah punya vendor).
     */
    public function catatPenerimaanItemKasi(Request $request, ItemPengadaan $itemPengadaan): RedirectResponse
    {
        $itemPengadaan->loadMissing(['pengajuan.itemPengadaan', 'vendor']);
        $pengajuan = $itemPengadaan->pengajuan;

        if (! $pengajuan || $pengajuan->jenis_pengajuan !== 'pengadaan' || ! in_array($pengajuan->status, ['diteruskan_kasi', 'disetujui_pimpinan', 'diproses'], true)) {
            abort(403, 'Item pengadaan ini tidak sedang menunggu penerimaan di Kasi Aset.');
        }

        if (($itemPengadaan->status_persetujuan ?? 'disetujui') === 'ditolak') {
            return back()->withErrors(['disposisi' => 'Item yang ditolak tidak dapat dicatat penerimaannya.']);
        }

        $itemAktif = $pengajuan->itemPengadaan
            ->filter(fn ($it) => ($it->status_persetujuan ?? 'disetujui') !== 'ditolak');

        if ($itemAktif->contains(fn ($it) => empty($it->id_vendor))) {
            return back()->withErrors([
                'disposisi' => 'Catat Penerimaan belum dapat dilakukan: seluruh item dalam pengajuan ini wajib ditetapkan vendornya terlebih dahulu di Evaluasi Vendor.',
            ]);
        }

        $adaEvaluasiPemilihan = \App\Models\EvaluasiVendor::query()
            ->where('id_vendor_terpilih', $itemPengadaan->id_vendor)
            ->where(function ($q) use ($pengajuan) {
                $q->where('id_pengajuan', $pengajuan->id_pengajuan)
                    ->orWhereJsonContains('pengajuan_ids', $pengajuan->id_pengajuan);
            })
            ->exists();

        if (! $adaEvaluasiPemilihan) {
            return back()->withErrors([
                'disposisi' => 'Catat Penerimaan belum dapat dilakukan: Form Evaluasi Pemilihan Vendor untuk pengadaan ini wajib diisi terlebih dahulu di menu Evaluasi Vendor.',
            ]);
        }

        $validated = $request->validate([
            'tanggal_diterima_kasi' => ['nullable', 'date'],
            'catatan_penerimaan_kasi' => ['nullable', 'string', 'max:500'],
            'ketepatan_pengiriman' => ['nullable', 'string', 'in:tepat_waktu,terlambat'],
            'kesesuaian_spesifikasi' => ['nullable', 'string', 'in:sesuai,kurang_sesuai,tidak_sesuai'],
            'kelengkapan_dokumen' => ['nullable', 'string', 'in:lengkap,tidak_lengkap'],
            'skor_vendor' => ['nullable', 'integer', 'min:1', 'max:5'],
            'nota_pembelian' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ], [
            'nota_pembelian.mimes' => 'Format nota/faktur harus berupa PDF, JPG, JPEG, atau PNG.',
            'nota_pembelian.max' => 'Ukuran file nota/faktur maksimal 5 MB.',
        ]);

        $tanggalDiterima = $validated['tanggal_diterima_kasi'] ?? now()->toDateString();

        $notaPath = $itemPengadaan->nota_path;
        if ($request->hasFile('nota_pembelian')) {
            $fileNota = $request->file('nota_pembelian');
            $ext = strtolower($fileNota->getClientOriginalExtension() ?: $fileNota->extension() ?: 'pdf');
            $notaPath = $fileNota->storeAs(
                'nota-penerimaan',
                "item-{$itemPengadaan->id_item_pengadaan}-" . Str::uuid() . ".{$ext}",
                'public'
            );
        }

        $itemPengadaan->update([
            'tanggal_diterima_kasi' => $tanggalDiterima,
            'catatan_penerimaan_kasi' => $validated['catatan_penerimaan_kasi'] ?? null,
            'nota_path' => $notaPath,
        ]);

        // Sinkronkan evaluasi penerimaan vendor (Tahap 2) pada tabel evaluasi_vendor jika ada rangkaian pemilihan terkait
        if (! empty($itemPengadaan->id_vendor) && (isset($validated['skor_vendor']) || $notaPath)) {
            $evaluasi = \App\Models\EvaluasiVendor::query()
                ->where('id_vendor_terpilih', $itemPengadaan->id_vendor)
                ->where(function ($q) use ($pengajuan) {
                    $q->where('id_pengajuan', $pengajuan->id_pengajuan)
                        ->orWhereJsonContains('pengajuan_ids', $pengajuan->id_pengajuan);
                })
                ->orderByDesc('id_evaluasi_vendor')
                ->first();

            if ($evaluasi) {
                $payloadEval = [];
                if ($notaPath) {
                    $payloadEval['nota_path'] = $notaPath;
                }
                if (isset($validated['skor_vendor'])) {
                    $payloadEval = array_merge($payloadEval, [
                        'status_evaluasi' => 'selesai',
                        'tanggal_diterima' => $tanggalDiterima,
                        'ketepatan_pengiriman' => $validated['ketepatan_pengiriman'] ?? 'tepat_waktu',
                        'kesesuaian_spesifikasi' => $validated['kesesuaian_spesifikasi'] ?? 'sesuai',
                        'kelengkapan_dokumen' => $validated['kelengkapan_dokumen'] ?? 'lengkap',
                        'skor_vendor' => (int) $validated['skor_vendor'],
                        'catatan_penerimaan' => $validated['catatan_penerimaan_kasi'] ?? null,
                        'waktu_evaluasi_penerimaan' => now(),
                    ]);
                }
                if (! empty($payloadEval)) {
                    $evaluasi->update($payloadEval);
                }
            }
        }

        ActivityLogger::record(
            'terima_item_kasi',
            'item_pengadaan',
            $itemPengadaan->id_item_pengadaan,
            "Kasi Aset mencatat penerimaan barang \"{$itemPengadaan->nama_barang}\" ({$pengajuan->nomor_pengajuan}).",
            $request->user()->id_pengguna
        );

        return back()
            ->with('updated_pengajuan_id', $pengajuan->id_pengajuan)
            ->with('status', "Penerimaan barang \"{$itemPengadaan->nama_barang}\" berhasil dicatat. Klik Teruskan ke Operator untuk mengirim item ini ke antrean Operator.");
    }

    /**
     * Teruskan item pengadaan yang sudah dicatat penerimaannya oleh Kasi Aset ke antrean Operator.
     */
    public function teruskanItemKeOperatorKasi(Request $request, ItemPengadaan $itemPengadaan): RedirectResponse
    {
        $itemPengadaan->loadMissing(['pengajuan.itemPengadaan', 'vendor']);
        $pengajuan = $itemPengadaan->pengajuan;

        if (! $pengajuan || $pengajuan->jenis_pengajuan !== 'pengadaan' || ! in_array($pengajuan->status, ['diteruskan_kasi', 'disetujui_pimpinan', 'diproses'], true)) {
            abort(403, 'Item pengadaan ini tidak dapat diteruskan ke Operator.');
        }

        // Proteksi backend: cegah penerusan ulang item yang sudah diteruskan ke Operator
        if (! empty($itemPengadaan->diteruskan_operator_at)) {
            return back()
                ->with('updated_pengajuan_id', $pengajuan->id_pengajuan)
                ->withErrors([
                    'disposisi' => "Item \"{$itemPengadaan->nama_barang}\" sudah diteruskan ke Operator sebelumnya.",
                ]);
        }

        $itemAktif = $pengajuan->itemPengadaan
            ->filter(fn ($it) => ($it->status_persetujuan ?? 'disetujui') !== 'ditolak');

        if ($itemAktif->contains(fn ($it) => empty($it->id_vendor))) {
            return back()->withErrors([
                'disposisi' => 'Tidak dapat meneruskan ke Operator: seluruh item dalam pengajuan wajib ditetapkan vendornya terlebih dahulu.',
            ]);
        }

        if (empty($itemPengadaan->tanggal_diterima_kasi)) {
            return back()->withErrors([
                'disposisi' => "Catat penerimaan barang untuk \"{$itemPengadaan->nama_barang}\" terlebih dahulu sebelum meneruskannya ke Operator.",
            ]);
        }

        $itemPengadaan->update([
            'diteruskan_operator_at' => now(),
        ]);

        $pengajuan->load('itemPengadaan');
        $semuaItemDiteruskan = $pengajuan->itemPengadaan
            ->filter(fn ($it) => ($it->status_persetujuan ?? 'disetujui') !== 'ditolak')
            ->every(fn ($it) => ! empty($it->diteruskan_operator_at));

        if ($semuaItemDiteruskan && $pengajuan->status === 'diteruskan_kasi') {
            $this->statusService->catatDisposisiKasiAset(
                $pengajuan,
                $request->user()->id_pengguna,
                "Seluruh item pada pengajuan {$pengajuan->nomor_pengajuan} telah diterima Kasi Aset dan diteruskan ke Operator."
            );
        }

        ActivityLogger::record(
            'teruskan_item_operator',
            'item_pengadaan',
            $itemPengadaan->id_item_pengadaan,
            "Kasi Aset meneruskan item \"{$itemPengadaan->nama_barang}\" ({$pengajuan->nomor_pengajuan}) ke antrean Operator.",
            $request->user()->id_pengguna
        );

        return back()
            ->with('updated_pengajuan_id', $pengajuan->id_pengajuan)
            ->with('status', "Item \"{$itemPengadaan->nama_barang}\" berhasil diteruskan ke antrean Monitoring Penerimaan Operator.");
    }

    /**
     * Tampilkan file Nota / Faktur Pembelian yang diunggah saat pencatatan penerimaan item di Kasi Aset.
     */
    public function lihatNotaItem(ItemPengadaan $itemPengadaan): BinaryFileResponse
    {
        if (! $itemPengadaan->nota_path || ! Storage::disk('public')->exists($itemPengadaan->nota_path)) {
            abort(404, 'Berkas nota pembelian tidak ditemukan.');
        }

        return response()->file(Storage::disk('public')->path($itemPengadaan->nota_path));
    }

    /**
     * Tetapkan / perbarui vendor untuk item pengadaan oleh Kasi Aset (status diteruskan_kasi)
     * agar Kasi Aset dapat mengelompokkan pengadaan lintas unit dalam 1 vendor.
     */
    public function tetapkanVendorKasi(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'item_ids' => ['required', 'array', 'min:1'],
            'item_ids.*' => ['integer', 'exists:item_pengadaan,id_item_pengadaan'],
            'id_vendor' => ['nullable', 'integer', 'exists:vendor,id_vendor'],
        ], [
            'item_ids.required' => 'Pilih minimal satu item pengadaan.',
            'id_vendor.exists' => 'Vendor yang dipilih tidak ditemukan.',
        ]);

        $items = ItemPengadaan::query()
            ->with('pengajuan')
            ->whereIn('id_item_pengadaan', $validated['item_ids'])
            ->get();

        $diperbarui = 0;
        foreach ($items as $item) {
            if (
                $item->pengajuan
                && $item->pengajuan->jenis_pengajuan === 'pengadaan'
                && in_array($item->pengajuan->status, ['diteruskan_kasi', 'disetujui_pimpinan'], true)
            ) {
                $item->update(['id_vendor' => $validated['id_vendor'] ?: null]);
                $diperbarui++;
            }
        }

        if ($diperbarui === 0) {
            return back()->withErrors([
                'item_ids' => 'Tidak ada item pengadaan berstatus menunggu Kasi Aset yang dapat diperbarui vendornya.',
            ]);
        }

        $namaVendor = $validated['id_vendor']
            ? (Vendor::find($validated['id_vendor'])?->nama_vendor ?? 'Vendor terpilih')
            : 'Belum ditentukan';

        return back()->with('status', "Vendor untuk {$diperbarui} item pengadaan berhasil ditetapkan: {$namaVendor}.");
    }

    /**
     * Konfirmasi "Barang Diterima" oleh Kasi Aset sekaligus untuk seluruh pengajuan pengadaan
     * dalam satu grup vendor, lalu meneruskannya ke Operator untuk pengecekan & distribusi.
     */
    public function terimaBarangGrupVendorKasi(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'id_vendor' => ['required', 'integer', 'exists:vendor,id_vendor'],
            'pengajuan_ids' => ['required', 'array', 'min:1'],
            'pengajuan_ids.*' => ['integer', 'exists:pengajuan,id_pengajuan'],
            'catatan' => ['nullable', 'string', 'max:1000'],
        ], [
            'id_vendor.required' => 'Pilih vendor terlebih dahulu sebelum mengonfirmasi penerimaan barang.',
            'pengajuan_ids.required' => 'Tidak ada pengajuan yang dipilih untuk dikonfirmasi.',
        ]);

        $vendor = Vendor::findOrFail($validated['id_vendor']);

        $daftarPengajuan = Pengajuan::query()
            ->whereIn('id_pengajuan', $validated['pengajuan_ids'])
            ->where('jenis_pengajuan', 'pengadaan')
            ->where('status', 'diteruskan_kasi')
            ->whereHas('itemPengadaan', function ($q) use ($vendor) {
                $q->where('id_vendor', $vendor->id_vendor)
                    ->where(function ($sub) {
                        $sub->whereNull('status_persetujuan')->orWhere('status_persetujuan', '!=', 'ditolak');
                    });
            })
            ->get();

        if ($daftarPengajuan->isEmpty()) {
            return back()->withErrors([
                'pengajuan_ids' => 'Tidak ada pengajuan pengadaan pada grup vendor tersebut yang siap dikonfirmasi.',
            ]);
        }

        $catatanBase = trim((string) ($validated['catatan'] ?? ''));
        $catatanLengkap = $catatanBase !== ''
            ? "{$catatanBase} [Barang Diterima Kasi - Grup Vendor: {$vendor->nama_vendor}]"
            : "Barang dari Vendor {$vendor->nama_vendor} telah diterima Kasi Aset dan diteruskan ke Operator untuk pengecekan fisik serta distribusi.";

        $diteruskanCount = 0;
        $masihMenungguVendorLain = 0;
        $belumEvaluasiVendor = 0;
        foreach ($daftarPengajuan as $pengajuan) {
            $pengajuan->loadMissing('itemPengadaan');
            $adaItemBelumVendor = $pengajuan->itemPengadaan
                ->filter(fn ($it) => ($it->status_persetujuan ?? 'disetujui') !== 'ditolak')
                ->contains(fn ($it) => empty($it->id_vendor));

            if ($adaItemBelumVendor) {
                $masihMenungguVendorLain++;
                continue;
            }

            $adaEval = \App\Models\EvaluasiVendor::query()
                ->where('id_vendor_terpilih', $vendor->id_vendor)
                ->where(function ($q) use ($pengajuan) {
                    $q->where('id_pengajuan', $pengajuan->id_pengajuan)
                        ->orWhereJsonContains('pengajuan_ids', $pengajuan->id_pengajuan);
                })
                ->exists();

            if (! $adaEval) {
                $belumEvaluasiVendor++;
                continue;
            }

            $pengajuan->itemPengadaan()
                ->where(fn ($q) => $q->whereNull('status_persetujuan')->orWhere('status_persetujuan', '!=', 'ditolak'))
                ->whereNull('tanggal_diterima_kasi')
                ->update(['tanggal_diterima_kasi' => now()->toDateString()]);

            $pengajuan->itemPengadaan()
                ->where(fn ($q) => $q->whereNull('status_persetujuan')->orWhere('status_persetujuan', '!=', 'ditolak'))
                ->whereNull('diteruskan_operator_at')
                ->update(['diteruskan_operator_at' => now()]);

            $this->statusService->catatDisposisiKasiAset(
                $pengajuan,
                $request->user()->id_pengguna,
                $catatanLengkap
            );
            $diteruskanCount++;
        }

        if ($diteruskanCount === 0 && $belumEvaluasiVendor > 0) {
            return back()->withErrors([
                'pengajuan_ids' => 'Konfirmasi barang diterima gagal: Form Evaluasi Pemilihan Vendor wajib diisi terlebih dahulu di menu Evaluasi Vendor sebelum barang diteruskan ke Operator.',
            ]);
        }

        $pesan = "Barang untuk {$diteruskanCount} pengajuan pengadaan (Vendor: {$vendor->nama_vendor}) dikonfirmasi diterima dan diteruskan ke Operator.";
        if ($masihMenungguVendorLain > 0) {
            $pesan .= " {$masihMenungguVendorLain} pengajuan tetap di daftar tunggu Kasi Aset karena masih ada item lain yang belum ditetapkan vendornya.";
        }
        if ($belumEvaluasiVendor > 0) {
            $pesan .= " {$belumEvaluasiVendor} pengajuan dilewati karena Evaluasi Pemilihan Vendor belum diisi.";
        }

        return redirect()
            ->route('kasi-aset.disposisi')
            ->with('status', $pesan);
    }

    /**
     * Tampilkan antrean eksekusi pengajuan masuk bagi Operator (dan Kasi Aset).
     */
    public function indexOperator(Request $request): Response
    {
        return $this->renderAntreanKasiAtauOperator($request, false);
    }

    protected function renderAntreanKasiAtauOperator(Request $request, bool $modeKasiDisposisi): Response
    {
        $tab = $request->query('tab', 'antrean');
        if (! in_array($tab, ['antrean', 'menunggu', 'semua', 'riwayat'], true)) {
            $tab = 'antrean';
        }

        $query = Pengajuan::query()
            ->with([
                'pemohon.unit',
                'itemPengadaan.kategori',
            'itemPengadaan.vendor',
                'itemPerbaikan.aset.kategori',
                'itemMutasi.aset.kategori',
                'itemMutasi.aset.penempatanAktif.ruangan.gedung',
                'itemMutasi.aset.penempatanAktif.penanggungJawab',
                'itemMutasi.ruanganTujuan.gedung',
                'itemMutasi.penanggungJawabTujuan',
                'itemPenghapusan.aset.kategori',
                'penerimaanAset',
                'dokumen',
                'riwayatStatus.pengguna.peran',
            ])
            ->where('status', '!=', 'draft')
            ->orderByDesc('tanggal_pengajuan')
            ->orderByDesc('id_pengajuan');

        if ($tab === 'antrean' || $tab === 'menunggu') {
            if ($modeKasiDisposisi) {
                $query->where(function ($q) {
                    $q->where('status', 'diteruskan_kasi')
                        ->orWhere(function ($sub) {
                            $sub->where('jenis_pengajuan', 'pengadaan')
                                ->where('status', 'diproses')
                                ->whereHas('itemPengadaan', function ($qi) {
                                    $qi->whereNull('diteruskan_operator_at')
                                        ->where(fn ($s) => $s->whereNull('status_persetujuan')->orWhere('status_persetujuan', '!=', 'ditolak'));
                                });
                        });
                });
            } else {
                $query->whereIn('status', ['disetujui_pimpinan', 'diproses']);
            }
        } elseif ($tab === 'riwayat') {
            $query->whereIn('status', ['disetujui_pimpinan', 'diproses', 'selesai']);
        }

        if ($request->filled('jenis')) {
            if (in_array($request->jenis, ['penghapusan', 'pengembalian'], true)) {
                $query->whereIn('jenis_pengajuan', ['penghapusan', 'pengembalian']);
            } else {
                $query->where('jenis_pengajuan', $request->jenis);
            }
        }

        if ($modeKasiDisposisi && $request->filled('vendor')) {
            $vendorFilter = $request->query('vendor');
            $query->where('jenis_pengajuan', 'pengadaan');
            if ($vendorFilter === 'belum') {
                $query->whereHas('itemPengadaan', function ($qItem) {
                    $qItem->where(function ($sub) {
                        $sub->whereNull('status_persetujuan')->orWhere('status_persetujuan', '!=', 'ditolak');
                    })->whereNull('id_vendor');
                });
            } elseif (is_numeric($vendorFilter)) {
                $query->whereHas('itemPengadaan', function ($qItem) use ($vendorFilter) {
                    $qItem->where(function ($sub) {
                        $sub->whereNull('status_persetujuan')->orWhere('status_persetujuan', '!=', 'ditolak');
                    })->where('id_vendor', (int) $vendorFilter);
                });
            }
        }

        if ($request->filled('q')) {
            $keyword = '%' . $request->q . '%';
            $query->where(function ($q) use ($keyword) {
                $q->where('nomor_pengajuan', 'like', $keyword)
                    ->orWhere('keterangan', 'like', $keyword)
                    ->orWhereHas('pemohon', fn ($qp) => $qp->where('nama_lengkap', 'like', $keyword));
            });
        }

        $formatRow = function (Pengajuan $p) use ($modeKasiDisposisi) {
            $meta = self::getStatusMeta($p->status, false, $p->jenis_pengajuan);
            $totalEstimasi = $this->hitungTotalEstimasi($p);
            $isPengembalian = in_array($p->jenis_pengajuan, ['penghapusan', 'pengembalian'], true);

            $adaItemBelumDiteruskan = $p->jenis_pengajuan === 'pengadaan'
                && $p->itemPengadaan
                    ->filter(fn ($it) => ($it->status_persetujuan ?? 'disetujui') !== 'ditolak')
                    ->contains(fn ($it) => empty($it->diteruskan_operator_at));

            $bisaDisposisiKasi = $modeKasiDisposisi
                && ($p->status === 'diteruskan_kasi' || ($p->status === 'diproses' && $adaItemBelumDiteruskan));
            $bisaDieksekusi = in_array($p->status, ['diteruskan_kasi', 'disetujui_pimpinan', 'diproses'], true);

            $urlEksekusi = match ($p->jenis_pengajuan) {
                'pengadaan' => route('penerimaan.index'),
                'mutasi' => route('mutasi.index'),
                'penghapusan', 'pengembalian' => route('penghapusan.index'),
                'perbaikan' => route('perbaikan.index'),
                default => route('aset.index'),
            };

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
            $penghapusanMeta = $isPengembalian ? $this->ekstrakPenghapusanMeta($p) : null;
            $items = $this->formatItemsByJenis($p, $mutasiMeta);
            $totalNilaiPerolehan = $isPengembalian ? (float) $items->sum('harga_perolehan') : 0.0;
            $itemAktifPengadaan = $p->jenis_pengajuan === 'pengadaan'
                ? $p->itemPengadaan->filter(fn ($it) => ($it->status_persetujuan ?? 'disetujui') !== 'ditolak')
                : collect();

            $semuaItemBervendor = $p->jenis_pengajuan !== 'pengadaan'
                || $itemAktifPengadaan->isEmpty()
                || ! $itemAktifPengadaan->contains(fn ($it) => empty($it->id_vendor));

            $sudahTerimaKasi = true;
            if ($p->jenis_pengajuan === 'pengadaan' && $modeKasiDisposisi) {
                $sudahEvalSelesai = \App\Models\EvaluasiVendor::query()
                    ->where('status_evaluasi', 'selesai')
                    ->where(function ($qEval) use ($p) {
                        $qEval->where('id_pengajuan', $p->id_pengajuan)
                            ->orWhereJsonContains('pengajuan_ids', $p->id_pengajuan);
                    })
                    ->exists();
                $sudahTerimaItem = $itemAktifPengadaan->contains(fn ($it) => ! empty($it->tanggal_diterima_kasi));
                $sudahTerimaKasi = $sudahEvalSelesai || $p->penerimaanAset->isNotEmpty() || $sudahTerimaItem;
            }

            $siapTeruskanOperator = $p->jenis_pengajuan !== 'pengadaan'
                || ($semuaItemBervendor && $sudahTerimaKasi);

            $totalItemAktif = $itemAktifPengadaan->count();
            $jumlahItemDiterimaKasi = $itemAktifPengadaan->filter(fn ($it) => ! empty($it->tanggal_diterima_kasi))->count();
            $jumlahItemDiteruskanOperator = $itemAktifPengadaan->filter(fn ($it) => ! empty($it->diteruskan_operator_at))->count();

            $vendorLabels = $p->jenis_pengajuan === 'pengadaan'
                ? $itemAktifPengadaan
                    ->map(fn ($it) => $it->vendor?->nama_vendor)
                    ->filter()
                    ->unique()
                    ->values()
                    ->all()
                : [];

            return [
                'id_pengajuan' => $p->id_pengajuan,
                'nomor_pengajuan' => $p->nomor_pengajuan,
                'jenis_pengajuan' => $p->jenis_pengajuan,
                'jenis_label' => self::getJenisLabel($p->jenis_pengajuan),
                'pemohon_nama' => $p->pemohon?->nama_lengkap ?? '-',
                'unit_nama' => $p->pemohon?->unit?->nama_unit ?? '-',
                'tanggal_pengajuan' => $p->tanggal_pengajuan?->format('d M Y') ?? '-',
                'keterangan_singkat' => $this->ambilPerihal($p->keterangan),
                'keterangan' => $p->keterangan ?? '-',
                'total_estimasi' => $totalEstimasi,
                'total_nilai_perolehan' => $totalNilaiPerolehan,
                'vendor_labels' => $vendorLabels,
                'semua_item_bervendor' => $semuaItemBervendor,
                'sudah_terima_kasi' => $sudahTerimaKasi,
                'siap_teruskan_operator' => $siapTeruskanOperator,
                'total_item_aktif' => $totalItemAktif,
                'jumlah_item_diterima_kasi' => $jumlahItemDiterimaKasi,
                'jumlah_item_diteruskan_operator' => $jumlahItemDiteruskanOperator,
                'bisa_diperiksa' => $bisaDisposisiKasi,
                'bisa_dieksekusi' => $bisaDieksekusi,
                'url_eksekusi' => $urlEksekusi,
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
        };

        $daftarPemeriksaan = $query->paginate(10)->withQueryString()->through($formatRow);

        $pengajuanDiperbarui = null;
        if ($request->session()->has('updated_pengajuan_id')) {
            $updatedModel = Pengajuan::query()
                ->with([
                    'pemohon.unit',
                    'itemPengadaan.kategori',
                    'itemPengadaan.vendor',
                    'itemPerbaikan.aset.kategori',
                    'itemMutasi.aset.kategori',
                    'itemPenghapusan.aset.kategori',
                    'penerimaanAset',
                    'dokumen',
                    'riwayatStatus.pengguna.peran',
                ])
                ->find($request->session()->get('updated_pengajuan_id'));
            if ($updatedModel) {
                $pengajuanDiperbarui = $formatRow($updatedModel);
            }
        }

        $detailAktif = null;
        if ($request->filled('detail')) {
            $pengajuanDetail = Pengajuan::query()->find($request->detail);
            if ($pengajuanDetail) {
                $detailAktif = $this->formatPengajuanDetail($pengajuanDetail);
            }
        }

        $daftarVendor = [];
        $grupVendorPengadaan = [];

        if ($modeKasiDisposisi) {
            $daftarVendor = Vendor::query()
                ->orderBy('nama_vendor')
                ->get(['id_vendor', 'nama_vendor', 'kontak']);

            $pengadaanMenungguKasi = Pengajuan::query()
                ->with(['pemohon.unit', 'itemPengadaan.kategori', 'itemPengadaan.vendor'])
                ->where('jenis_pengajuan', 'pengadaan')
                ->where('status', 'diteruskan_kasi')
                ->orderByDesc('tanggal_pengajuan')
                ->orderByDesc('id_pengajuan')
                ->get();

            $grupMap = [];
            foreach ($pengadaanMenungguKasi as $p) {
                foreach ($p->itemPengadaan as $item) {
                    if (($item->status_persetujuan ?? 'disetujui') === 'ditolak') {
                        continue;
                    }

                    $key = $item->id_vendor ? (string) $item->id_vendor : 'belum';
                    if (! isset($grupMap[$key])) {
                        $grupMap[$key] = [
                            'vendor_key' => $key,
                            'id_vendor' => $item->id_vendor,
                            'nama_vendor' => $item->vendor?->nama_vendor ?? 'Belum ditentukan vendor',
                            'kontak_vendor' => $item->vendor?->kontak,
                            'pengajuan_ids' => [],
                            'total_estimasi' => 0,
                            'total_unit' => 0,
                            'items' => [],
                        ];
                    }

                    if (! in_array($p->id_pengajuan, $grupMap[$key]['pengajuan_ids'], true)) {
                        $grupMap[$key]['pengajuan_ids'][] = $p->id_pengajuan;
                    }

                    $grupMap[$key]['total_estimasi'] += (float) $item->estimasi_anggaran;
                    $grupMap[$key]['total_unit'] += (int) $item->jumlah;
                    $grupMap[$key]['items'][] = [
                        'id_item_pengadaan' => $item->id_item_pengadaan,
                        'id_pengajuan' => $p->id_pengajuan,
                        'nomor_pengajuan' => $p->nomor_pengajuan,
                        'pemohon_nama' => $p->pemohon?->nama_lengkap ?? '-',
                        'unit_nama' => $p->pemohon?->unit?->nama_unit ?? '-',
                        'kategori' => $item->kategori?->nama_kategori ?? '-',
                        'nama_barang' => $item->nama_barang,
                        'spesifikasi' => $item->spesifikasi,
                        'jumlah' => (int) $item->jumlah,
                        'estimasi_anggaran' => (float) $item->estimasi_anggaran,
                        'id_vendor' => $item->id_vendor,
                    ];
                }
            }

            $grupVendorPengadaan = collect($grupMap)
                ->sortBy(fn ($g) => ($g['vendor_key'] === 'belum' ? 'zzzz_' : 'aaaa_') . strtolower($g['nama_vendor']))
                ->values()
                ->all();
        }

        return Inertia::render('Pengajuan/PemeriksaanIndex', [
            'daftarPemeriksaan' => $daftarPemeriksaan,
            'detailAktif' => $detailAktif,
            'pengajuanDiperbarui' => $pengajuanDiperbarui,
            'tabAktif' => $tab,
            'modeKasiDisposisi' => $modeKasiDisposisi,
            'daftarVendor' => $daftarVendor,
            'grupVendorPengadaan' => $grupVendorPengadaan,
            'filters' => [
                'q' => $request->q ?? '',
                'jenis' => $request->jenis ?? '',
                'vendor' => $request->vendor ?? '',
                'tab' => $tab,
            ],
        ]);
    }

    /**
     * Proses disposisi cepat ke Operator (kompatibilitas endpoint /pemeriksaan/{pengajuan}).
     */
    public function prosesPemeriksaanOperator(Request $request, Pengajuan $pengajuan): RedirectResponse
    {
        if (! $request->user()->isKasiAset()) {
            abort(403, 'Hanya Kasi Aset yang berwenang mendisposisikan pengajuan ke Operator.');
        }

        return $this->prosesDisposisiKasi($request, $pengajuan);
    }

    // ─────────────────────────────────────────────────────────────
    // 3. KEPALA KANTOR (role:kepala-kantor)
    // ─────────────────────────────────────────────────────────────

    /**
     * Tampilkan daftar pengajuan dan statistik ringkas bagi Kepala Kantor.
     */
    public function indexKepalaKantor(Request $request): Response
    {
        $statMenunggu = Pengajuan::query()->whereIn('status', ['disetujui_wadek2', 'ditolak_wadek2'])->count();
        $statDiteruskanKasi = Pengajuan::query()->whereIn('status', ['diteruskan_kasi', 'disetujui_pimpinan', 'diproses', 'selesai'])->count();
        $statPerluKonfirmasiTolak = Pengajuan::query()->where('status', 'ditolak_wadek2')->count();
        $statTotal = Pengajuan::query()->where('status', '!=', 'draft')->count();

        $query = Pengajuan::query()
            ->with(['pemohon.unit', 'itemPengadaan.vendor', 'riwayatStatus'])
            ->where('status', '!=', 'draft')
            ->orderByRaw("CASE WHEN status IN ('disetujui_wadek2', 'ditolak_wadek2') THEN 0 ELSE 1 END")
            ->orderByDesc('tanggal_pengajuan')
            ->orderByDesc('id_pengajuan');

        $tab = $request->query('tab');

        if ($tab === 'menunggu') {
            $query->whereIn('status', ['disetujui_wadek2', 'ditolak_wadek2']);
        } elseif ($tab === 'rekomendasi' || $tab === 'direkomendasikan') {
            $query->whereIn('status', ['diteruskan_kasi', 'disetujui_pimpinan']);
        } elseif ($tab === 'riwayat') {
            $query->whereIn('status', ['diteruskan_kasi', 'disetujui_pimpinan', 'diproses', 'ditolak', 'selesai']);
        } elseif ($request->filled('status') && $request->status !== 'draft') {
            $query->where('status', $request->status);
        }

        if ($request->filled('jenis')) {
            if (in_array($request->jenis, ['penghapusan', 'pengembalian'], true)) {
                $query->whereIn('jenis_pengajuan', ['penghapusan', 'pengembalian']);
            } else {
                $query->where('jenis_pengajuan', $request->jenis);
            }
        }

        if ($request->filled('vendor')) {
            $vendorFilter = $request->query('vendor');
            $query->where('jenis_pengajuan', 'pengadaan');
            if ($vendorFilter === 'belum') {
                $query->whereHas('itemPengadaan', function ($qItem) {
                    $qItem->where(function ($sub) {
                        $sub->whereNull('status_persetujuan')->orWhere('status_persetujuan', '!=', 'ditolak');
                    })->whereNull('id_vendor');
                });
            } elseif (is_numeric($vendorFilter)) {
                $query->whereHas('itemPengadaan', function ($qItem) use ($vendorFilter) {
                    $qItem->where(function ($sub) {
                        $sub->whereNull('status_persetujuan')->orWhere('status_persetujuan', '!=', 'ditolak');
                    })->where('id_vendor', (int) $vendorFilter);
                });
            }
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
            $meta = self::getStatusMeta($p->status, false, $p->jenis_pengajuan);
            $totalEstimasi = $this->hitungTotalEstimasi($p);
            $siapKonfirmasi = in_array($p->status, ['disetujui_wadek2', 'ditolak_wadek2'], true);
            $vendorLabels = $p->jenis_pengajuan === 'pengadaan'
                ? $p->itemPengadaan
                    ->filter(fn ($it) => ($it->status_persetujuan ?? 'disetujui') !== 'ditolak')
                    ->map(fn ($it) => $it->vendor?->nama_vendor)
                    ->filter()
                    ->unique()
                    ->values()
                    ->all()
                : [];

            return [
                'id_pengajuan' => $p->id_pengajuan,
                'nomor_pengajuan' => $p->nomor_pengajuan,
                'jenis_pengajuan' => $p->jenis_pengajuan,
                'jenis_label' => self::getJenisLabel($p->jenis_pengajuan),
                'pemohon_nama' => $p->pemohon?->nama_lengkap ?? '-',
                'unit_nama' => $p->pemohon?->unit?->nama_unit ?? '-',
                'tanggal_pengajuan' => $p->tanggal_pengajuan?->format('d M Y') ?? '-',
                'total_estimasi' => $totalEstimasi,
                'vendor_labels' => $vendorLabels,
                'siap_konfirmasi' => $siapKonfirmasi,
                'status' => $p->status,
                'status_label' => $meta['label'],
                'status_nada' => $meta['nada'],
            ];
        });

        $daftarVendor = Vendor::query()
            ->orderBy('nama_vendor')
            ->get(['id_vendor', 'nama_vendor', 'kontak']);

        // Pengelompokan item pengadaan (status disetujui_wadek2) berdasarkan vendor untuk disposisi per vendor
        $pengadaanSiapDisposisi = Pengajuan::query()
            ->with(['pemohon.unit', 'itemPengadaan.kategori', 'itemPengadaan.vendor'])
            ->where('jenis_pengajuan', 'pengadaan')
            ->where('status', 'disetujui_wadek2')
            ->orderByDesc('tanggal_pengajuan')
            ->orderByDesc('id_pengajuan')
            ->get();

        $grupMap = [];
        foreach ($pengadaanSiapDisposisi as $p) {
            foreach ($p->itemPengadaan as $item) {
                if (($item->status_persetujuan ?? 'disetujui') === 'ditolak') {
                    continue;
                }

                $key = $item->id_vendor ? (string) $item->id_vendor : 'belum';
                if (! isset($grupMap[$key])) {
                    $grupMap[$key] = [
                        'vendor_key' => $key,
                        'id_vendor' => $item->id_vendor,
                        'nama_vendor' => $item->vendor?->nama_vendor ?? 'Belum ditentukan vendor',
                        'kontak_vendor' => $item->vendor?->kontak,
                        'pengajuan_ids' => [],
                        'total_estimasi' => 0,
                        'total_unit' => 0,
                        'items' => [],
                    ];
                }

                if (! in_array($p->id_pengajuan, $grupMap[$key]['pengajuan_ids'], true)) {
                    $grupMap[$key]['pengajuan_ids'][] = $p->id_pengajuan;
                }

                $grupMap[$key]['total_estimasi'] += (float) $item->estimasi_anggaran;
                $grupMap[$key]['total_unit'] += (int) $item->jumlah;
                $grupMap[$key]['items'][] = [
                    'id_item_pengadaan' => $item->id_item_pengadaan,
                    'id_pengajuan' => $p->id_pengajuan,
                    'nomor_pengajuan' => $p->nomor_pengajuan,
                    'pemohon_nama' => $p->pemohon?->nama_lengkap ?? '-',
                    'unit_nama' => $p->pemohon?->unit?->nama_unit ?? '-',
                    'kategori' => $item->kategori?->nama_kategori ?? '-',
                    'nama_barang' => $item->nama_barang,
                    'spesifikasi' => $item->spesifikasi,
                    'jumlah' => (int) $item->jumlah,
                    'estimasi_anggaran' => (float) $item->estimasi_anggaran,
                    'id_vendor' => $item->id_vendor,
                ];
            }
        }

        // Urutkan grup: yang sudah punya vendor di atas (alfabetis), 'belum' di paling bawah
        $grupVendorPengadaan = collect($grupMap)
            ->sortBy(fn ($g) => ($g['vendor_key'] === 'belum' ? 'zzzz_' : 'aaaa_') . strtolower($g['nama_vendor']))
            ->values()
            ->all();

        return Inertia::render('Pengajuan/KepalaKantorIndex', [
            'daftarPengajuan' => $daftarPengajuan,
            'daftarVendor' => $daftarVendor,
            'grupVendorPengadaan' => $grupVendorPengadaan,
            'statistik' => [
                'menunggu' => $statMenunggu,
                'direkomendasikan' => $statDiteruskanKasi,
                'perlu_revisi' => $statPerluKonfirmasiTolak,
                'diputuskan' => $statDiteruskanKasi,
                'total' => $statTotal,
            ],
            'filters' => [
                'q' => $request->q ?? '',
                'jenis' => $request->jenis ?? '',
                'status' => $request->status ?? '',
                'vendor' => $request->vendor ?? '',
                'tab' => $tab ?? '',
            ],
        ]);
    }

    /**
     * Tampilkan detail pengajuan untuk konfirmasi Kepala Kantor.
     */
    public function showKepalaKantor(Pengajuan $pengajuan): Response
    {
        if ($pengajuan->status === 'draft') {
            abort(404, 'Pengajuan berstatus draf tidak dapat diakses.');
        }

        $detail = $this->formatPengajuanDetail($pengajuan);
        $daftarVendor = Vendor::query()
            ->orderBy('nama_vendor')
            ->get(['id_vendor', 'nama_vendor', 'kontak']);

        return Inertia::render('Pengajuan/KepalaKantorShow', [
            'pengajuan' => $detail,
            'daftarVendor' => $daftarVendor,
        ]);
    }

    /**
     * Tetapkan / perbarui vendor untuk item pengadaan (status disetujui_wadek2)
     * agar Kepala Kantor dapat mengelompokkan pengadaan per vendor sebelum didisposisikan.
     */
    public function tetapkanVendorItem(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'item_ids' => ['required', 'array', 'min:1'],
            'item_ids.*' => ['integer', 'exists:item_pengadaan,id_item_pengadaan'],
            'id_vendor' => ['nullable', 'integer', 'exists:vendor,id_vendor'],
        ], [
            'item_ids.required' => 'Pilih minimal satu item pengadaan.',
            'id_vendor.exists' => 'Vendor yang dipilih tidak ditemukan.',
        ]);

        $items = ItemPengadaan::query()
            ->with('pengajuan')
            ->whereIn('id_item_pengadaan', $validated['item_ids'])
            ->get();

        $diperbarui = 0;
        foreach ($items as $item) {
            if (
                $item->pengajuan
                && $item->pengajuan->jenis_pengajuan === 'pengadaan'
                && $item->pengajuan->status === 'disetujui_wadek2'
            ) {
                $item->update(['id_vendor' => $validated['id_vendor'] ?: null]);
                $diperbarui++;
            }
        }

        if ($diperbarui === 0) {
            return back()->withErrors([
                'item_ids' => 'Tidak ada item pengadaan berstatus siap konfirmasi yang dapat diperbarui vendornya.',
            ]);
        }

        $namaVendor = $validated['id_vendor']
            ? (Vendor::find($validated['id_vendor'])?->nama_vendor ?? 'Vendor terpilih')
            : 'Belum ditentukan';

        return back()->with('status', "Vendor untuk {$diperbarui} item pengadaan diperbarui menjadi: {$namaVendor}.");
    }

    /**
     * Disposisikan sekaligus seluruh pengajuan pengadaan dalam satu grup vendor ke Kasi Aset.
     */
    public function disposisiGrupVendor(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'id_vendor' => ['required', 'integer', 'exists:vendor,id_vendor'],
            'pengajuan_ids' => ['required', 'array', 'min:1'],
            'pengajuan_ids.*' => ['integer', 'exists:pengajuan,id_pengajuan'],
            'catatan' => ['nullable', 'string', 'max:1000'],
        ], [
            'id_vendor.required' => 'Pilih vendor terlebih dahulu sebelum mendisposisikan grup pengadaan.',
            'pengajuan_ids.required' => 'Tidak ada pengajuan yang dipilih untuk didisposisikan.',
        ]);

        $vendor = Vendor::findOrFail($validated['id_vendor']);

        $daftarPengajuan = Pengajuan::query()
            ->whereIn('id_pengajuan', $validated['pengajuan_ids'])
            ->where('jenis_pengajuan', 'pengadaan')
            ->where('status', 'disetujui_wadek2')
            ->whereHas('itemPengadaan', function ($q) use ($vendor) {
                $q->where('id_vendor', $vendor->id_vendor)
                    ->where(function ($sub) {
                        $sub->whereNull('status_persetujuan')->orWhere('status_persetujuan', '!=', 'ditolak');
                    });
            })
            ->get();

        if ($daftarPengajuan->isEmpty()) {
            return back()->withErrors([
                'pengajuan_ids' => 'Tidak ada pengajuan pengadaan siap disposisi pada grup vendor tersebut.',
            ]);
        }

        $catatanBase = trim((string) ($validated['catatan'] ?? ''));
        $catatanLengkap = $catatanBase !== ''
            ? "{$catatanBase} [Disposisi Grup Vendor: {$vendor->nama_vendor}]"
            : "Disposisi pengadaan dikelompokkan untuk Vendor: {$vendor->nama_vendor}.";

        foreach ($daftarPengajuan as $pengajuan) {
            $this->statusService->catatPemeriksaanKepalaKantor(
                $pengajuan,
                $request->user()->id_pengguna,
                'teruskan_kasi',
                $catatanLengkap
            );
        }

        $jumlah = $daftarPengajuan->count();

        return redirect()
            ->route('kepala-kantor.pengajuan')
            ->with('status', "{$jumlah} pengajuan pengadaan untuk vendor {$vendor->nama_vendor} berhasil didisposisikan ke Kasi Aset.");
    }

    /**
     * Proses konfirmasi Kepala Kantor:
     * - Dari 'disetujui_wadek2': 'teruskan_kasi' (atau 'rekomendasikan') -> Kasi Aset, atau 'kembalikan' -> Ketua Departemen.
     * - Dari 'ditolak_wadek2': 'kembalikan' (revisi ke Ketua Departemen) atau 'konfirmasi_tolak' (tolak final ke Ketua Departemen).
     */
    public function prosesKepalaKantor(Request $request, Pengajuan $pengajuan): RedirectResponse
    {
        if ($pengajuan->status === 'draft') {
            abort(404, 'Pengajuan berstatus draf tidak dapat diproses.');
        }

        if (! in_array($pengajuan->status, ['disetujui_wadek2', 'ditolak_wadek2'], true)) {
            abort(403, 'Pengajuan ini belum selesai diverifikasi oleh Dekan & Wakil Dekan II atau sudah dikonfirmasi sebelumnya.');
        }

        $opsiValid = $pengajuan->status === 'disetujui_wadek2'
            ? 'teruskan_kasi,rekomendasikan,kembalikan'
            : 'kembalikan,konfirmasi_tolak';

        $keputusanInput = $request->input('keputusan');
        $wajibCatatan = in_array($keputusanInput, ['kembalikan', 'konfirmasi_tolak'], true);

        $validated = $request->validate([
            'keputusan' => ['required', 'string', "in:{$opsiValid}"],
            'catatan' => [$wajibCatatan ? 'required' : 'nullable', 'string', 'max:1000'],
            'item_disetujui' => ['nullable', 'array'],
            'item_disetujui.*' => ['integer'],
            'item_vendor' => ['nullable', 'array'],
            'item_vendor.*' => ['nullable', 'integer', 'exists:vendor,id_vendor'],
        ], [
            'keputusan.required' => 'Pilih tindakan konfirmasi Kepala Kantor.',
            'keputusan.in' => 'Keputusan konfirmasi tidak sesuai dengan status verifikasi Wakil Dekan II.',
            'catatan.required' => 'Catatan konfirmasi pengembalian / penolakan wajib diisi agar Ketua Departemen mengetahui alasannya.',
            'catatan.max' => 'Catatan maksimal 1000 karakter.',
        ]);

        $catatan = trim((string) ($validated['catatan'] ?? ''));
        $errorKakan = null;

        DB::transaction(function () use ($request, $pengajuan, $validated, &$catatan, &$errorKakan) {
            $pengajuanLocked = Pengajuan::query()->lockForUpdate()->findOrFail($pengajuan->id_pengajuan);
            if (! in_array($pengajuanLocked->status, ['disetujui_wadek2', 'ditolak_wadek2'], true)) {
                abort(403, 'Pengajuan ini sudah dikonfirmasi sebelumnya.');
            }

            if (
                $pengajuanLocked->jenis_pengajuan === 'pengadaan'
                && in_array($validated['keputusan'], ['teruskan_kasi', 'rekomendasikan'], true)
            ) {
                // Jangan izinkan Kepala Kantor menghidupkan kembali item yang sudah ditolak Wakil Dekan II
                $semuaItem = $pengajuanLocked->itemPengadaan()
                    ->where(fn ($q) => $q->whereNull('status_persetujuan')->orWhere('status_persetujuan', '!=', 'ditolak'))
                    ->get();
                $itemVendorMap = $validated['item_vendor'] ?? [];

                if ($request->has('item_disetujui')) {
                    $semuaIdValid = $semuaItem->pluck('id_item_pengadaan')->map(fn ($id) => (int) $id)->all();
                    $idDipilih = collect($validated['item_disetujui'] ?? [])
                        ->map(fn ($id) => (int) $id)
                        ->filter(fn ($id) => in_array($id, $semuaIdValid, true))
                        ->unique()
                        ->values()
                        ->all();

                    if (count($semuaIdValid) > 0 && count($idDipilih) === 0) {
                        $errorKakan = 'Pilih minimal satu barang yang disetujui Fakultas untuk diteruskan ke Kasi Aset.';

                        return;
                    }

                    foreach ($semuaItem as $item) {
                        $statusItem = in_array((int) $item->id_item_pengadaan, $idDipilih, true)
                            ? 'disetujui'
                            : 'ditolak';

                        $updateData = ['status_persetujuan' => $statusItem];
                        if (array_key_exists($item->id_item_pengadaan, $itemVendorMap)) {
                            $updateData['id_vendor'] = $statusItem === 'disetujui'
                                ? ($itemVendorMap[$item->id_item_pengadaan] ?: null)
                                : null;
                        }

                        $item->update($updateData);
                    }

                    $infoSeleksi = 'Item disetujui Fakultas: ' . count($idDipilih) . ' dari ' . count($semuaIdValid) . ' barang.';
                    $catatan = $catatan !== '' ? "{$catatan} [{$infoSeleksi}]" : $infoSeleksi;
                } elseif (! empty($itemVendorMap)) {
                    foreach ($semuaItem as $item) {
                        if (array_key_exists($item->id_item_pengadaan, $itemVendorMap)) {
                            $item->update(['id_vendor' => $itemVendorMap[$item->id_item_pengadaan] ?: null]);
                        }
                    }
                }
            }

            $this->statusService->catatPemeriksaanKepalaKantor(
                $pengajuanLocked,
                $request->user()->id_pengguna,
                $validated['keputusan'],
                $catatan
            );
        });

        if ($errorKakan !== null) {
            return back()->withErrors(['item_disetujui' => $errorKakan]);
        }

        $pesan = match ($validated['keputusan']) {
            'teruskan_kasi', 'rekomendasikan' => 'Pengajuan telah dikonfirmasi dan diteruskan kepada Kasi Aset.',
            'konfirmasi_tolak' => 'Penolakan pengajuan telah dikonfirmasi dan diinformasikan ke Ketua Departemen.',
            default => 'Pengajuan telah dikembalikan ke Ketua Departemen untuk diperbaiki/direvisi.',
        };

        return redirect()->route('kepala-kantor.pengajuan')->with('status', $pesan);
    }

    // ─────────────────────────────────────────────────────────────
    // 4. PIMPINAN 1 (DEKAN) & PIMPINAN 2 (WAKIL DEKAN II)
    // ─────────────────────────────────────────────────────────────

    /**
     * Tampilkan daftar pengajuan yang memerlukan keputusan Dekan atau verifikasi Wakil Dekan II.
     */
    public function indexPimpinan(Request $request): Response
    {
        $user = $request->user();
        $isWadek2 = $user->isWadek2() && ! $user->isDekan();
        $peranPimpinan = $isWadek2 ? 'wadek2' : 'dekan';

        $tab = $request->query('tab', 'menunggu');

        if (! in_array($tab, ['menunggu', 'riwayat', 'semua', 'antrean'], true)) {
            $tab = 'menunggu';
        }
        if ($tab === 'antrean') {
            $tab = 'menunggu';
        }

        $query = Pengajuan::query()
            ->with(['pemohon.unit', 'itemPengadaan', 'riwayatStatus'])
            ->orderByDesc('tanggal_pengajuan')
            ->orderByDesc('id_pengajuan');

        if ($tab === 'menunggu') {
            if ($isWadek2) {
                $query->whereIn('status', ['disetujui_dekan', 'ditolak_dekan']);
            } else {
                $query->where('status', 'diajukan');
            }
        } elseif ($tab === 'riwayat') {
            if ($isWadek2) {
                $query->whereIn('status', ['disetujui_wadek2', 'ditolak_wadek2', 'diteruskan_kasi', 'disetujui_pimpinan', 'diproses', 'selesai', 'ditolak']);
            } else {
                $query->whereIn('status', ['disetujui_dekan', 'ditolak_dekan', 'disetujui_wadek2', 'ditolak_wadek2', 'diteruskan_kasi', 'disetujui_pimpinan', 'diproses', 'selesai', 'ditolak']);
            }
        } else {
            $query->where('status', '!=', 'draft');
        }

        if ($request->filled('jenis')) {
            if (in_array($request->jenis, ['penghapusan', 'pengembalian'], true)) {
                $query->whereIn('jenis_pengajuan', ['penghapusan', 'pengembalian']);
            } else {
                $query->where('jenis_pengajuan', $request->jenis);
            }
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
            $meta = $this->getStatusMeta($p->status, $p->is_revisi, $p->jenis_pengajuan);
            $totalEstimasi = $this->hitungTotalEstimasi($p);
            $riwayatDekan = $p->riwayatStatus->whereIn('status_baru', ['disetujui_dekan', 'ditolak_dekan'])->sortByDesc('id_riwayat_status')->first();

            return [
                'id_pengajuan' => $p->id_pengajuan,
                'nomor_pengajuan' => $p->nomor_pengajuan,
                'jenis_pengajuan' => $p->jenis_pengajuan,
                'jenis_label' => self::getJenisLabel($p->jenis_pengajuan),
                'pemohon_nama' => $p->pemohon?->nama_lengkap ?? '-',
                'unit_nama' => $p->pemohon?->unit?->nama_unit ?? '-',
                'tanggal_pengajuan' => $p->tanggal_pengajuan?->format('d M Y') ?? '-',
                'tanggal_rekomendasi' => $riwayatDekan?->waktu?->format('d M Y') ?? ($p->tanggal_pengajuan?->format('d M Y') ?? '-'),
                'total_estimasi' => $totalEstimasi,
                'status' => $p->status,
                'status_label' => $meta['label'],
                'status_nada' => $meta['nada'],
            ];
        });

        return Inertia::render('Pengajuan/PimpinanIndex', [
            'daftarPersetujuan' => $daftarPersetujuan,
            'tabAktif' => $tab,
            'peranPimpinan' => $peranPimpinan,
            'filters' => [
                'q' => $request->q ?? '',
                'jenis' => $request->jenis ?? '',
                'tab' => $tab,
            ],
        ]);
    }

    /**
     * Tampilkan detail pengajuan dan formulir keputusan Dekan / Wakil Dekan II.
     */
    public function showPimpinan(Request $request, Pengajuan $pengajuan): Response
    {
        if ($pengajuan->status === 'draft') {
            abort(404, 'Pengajuan berstatus draf tidak dapat diakses.');
        }

        $user = $request->user();
        $isWadek2 = $user->isWadek2() && ! $user->isDekan();
        $peranPimpinan = $isWadek2 ? 'wadek2' : 'dekan';

        $detail = $this->formatPengajuanDetail($pengajuan);
        $dapatDiputuskan = $isWadek2
            ? in_array($pengajuan->status, ['disetujui_dekan', 'ditolak_dekan'], true)
            : $pengajuan->status === 'diajukan';

        return Inertia::render('Pengajuan/PimpinanShow', [
            'pengajuan' => $detail,
            'dapatDiputuskan' => $dapatDiputuskan,
            'peranPimpinan' => $peranPimpinan,
        ]);
    }

    /**
     * Simpan keputusan Dekan (Pimpinan 1) atau verifikasi Wakil Dekan II (Pimpinan 2).
     */
    public function prosesPimpinan(Request $request, Pengajuan $pengajuan): RedirectResponse
    {
        if ($pengajuan->status === 'draft') {
            abort(404, 'Pengajuan berstatus draf tidak dapat diproses.');
        }

        $user = $request->user();
        $isWadek2 = $user->isWadek2() && ! $user->isDekan();

        if ($isWadek2) {
            if (! in_array($pengajuan->status, ['disetujui_dekan', 'ditolak_dekan'], true)) {
                abort(403, 'Pengajuan ini belum diputuskan oleh Dekan atau sudah diverifikasi sebelumnya.');
            }

            $opsiKeputusan = ($pengajuan->jenis_pengajuan === 'pengadaan' && $pengajuan->status === 'disetujui_dekan')
                ? 'setujui,sebagian_disetujui,tolak'
                : 'setujui,tolak';

            $keputusanInput = $request->input('keputusan');
            $wajibCatatan = $keputusanInput === 'tolak' && $pengajuan->status !== 'ditolak_dekan';

            $validated = $request->validate([
                'keputusan' => ['required', 'string', "in:{$opsiKeputusan}"],
                'catatan' => [
                    $wajibCatatan ? 'required' : 'nullable',
                    'string',
                    'max:1000',
                ],
                'item_disetujui' => ['nullable', 'array'],
                'item_disetujui.*' => ['integer'],
                'item_jumlah_disetujui' => ['nullable', 'array'],
                'item_jumlah_disetujui.*' => ['integer', 'min:0'],
            ], [
                'keputusan.required' => 'Pilih hasil verifikasi Wakil Dekan II.',
                'keputusan.in' => 'Pilihan verifikasi tidak valid.',
                'catatan.required' => 'Alasan penolakan/revisi wajib diisi agar Kepala Kantor dapat mengonfirmasi ke Ketua Departemen.',
                'catatan.max' => 'Catatan maksimal 1000 karakter.',
            ]);

            $keputusanWadek = $pengajuan->status === 'ditolak_dekan' ? 'tolak' : $validated['keputusan'];
            $catatanWadek = trim((string) ($validated['catatan'] ?? ''));

            if ($pengajuan->jenis_pengajuan === 'pengadaan') {
                $semuaItem = $pengajuan->itemPengadaan()->get();
                $semuaIdValid = $semuaItem->pluck('id_item_pengadaan')->map(fn ($id) => (int) $id)->all();

                if ($keputusanWadek === 'sebagian_disetujui') {
                    $pakaiJumlah = $request->has('item_jumlah_disetujui') && is_array($validated['item_jumlah_disetujui'] ?? null);
                    $idDipilih = collect($validated['item_disetujui'] ?? [])
                        ->map(fn ($id) => (int) $id)
                        ->filter(fn ($id) => in_array($id, $semuaIdValid, true))
                        ->unique()
                        ->values()
                        ->all();

                    $totalUnitUsulan = 0;
                    $totalUnitSetuju = 0;
                    $rencana = [];

                    foreach ($semuaItem as $item) {
                        $qtyUsulan = (int) ($item->jumlah_usulan ?: $item->jumlah);
                        $totalUnitUsulan += $qtyUsulan;
                        $qtySetuju = $pakaiJumlah
                            ? max(0, min($qtyUsulan, (int) ($validated['item_jumlah_disetujui'][$item->id_item_pengadaan] ?? 0)))
                            : (in_array((int) $item->id_item_pengadaan, $idDipilih, true) ? $qtyUsulan : 0);
                        $totalUnitSetuju += $qtySetuju;
                        $rencana[] = ['item' => $item, 'usulan' => $qtyUsulan, 'setuju' => $qtySetuju];
                    }

                    if ($totalUnitSetuju < 1) {
                        return back()->withErrors([
                            'item_disetujui' => 'Pilih minimal satu barang/unit yang disetujui untuk keputusan Setujui Sebagian.',
                        ]);
                    }
                    if ($totalUnitSetuju >= $totalUnitUsulan && count($semuaIdValid) > 0) {
                        return back()->withErrors([
                            'item_disetujui' => 'Pada keputusan Setujui Sebagian, kurangi jumlah atau batalkan centang minimal satu barang/unit. Jika semua disetujui penuh, pilih Setujui Semua.',
                        ]);
                    }

                    foreach ($rencana as $r) {
                        $it = $r['item'];
                        $hargaSatuan = $it->jumlah > 0 ? ((float) $it->estimasi_anggaran / $it->jumlah) : 0;
                        if ($r['setuju'] === 0) {
                            $it->update(['jumlah_usulan' => $r['usulan'], 'status_persetujuan' => 'ditolak']);
                        } else {
                            $it->update([
                                'jumlah_usulan' => $r['usulan'],
                                'jumlah' => $r['setuju'],
                                'estimasi_anggaran' => $hargaSatuan * $r['setuju'],
                                'status_persetujuan' => 'disetujui',
                            ]);
                        }
                    }

                    $infoSeleksi = "Disetujui sebagian Wakil Dekan II: {$totalUnitSetuju} dari {$totalUnitUsulan} unit.";
                    $catatanWadek = $catatanWadek !== '' ? "{$catatanWadek} [{$infoSeleksi}]" : $infoSeleksi;
                } elseif ($keputusanWadek === 'setujui') {
                    if ($request->has('item_disetujui') && ! $request->boolean('setujui_semua')) {
                        $idDipilih = collect($validated['item_disetujui'] ?? [])
                            ->map(fn ($id) => (int) $id)
                            ->filter(fn ($id) => in_array($id, $semuaIdValid, true))
                            ->unique()
                            ->values()
                            ->all();

                        if (count($semuaIdValid) > 0 && count($idDipilih) === 0) {
                            return back()->withErrors([
                                'item_disetujui' => 'Pilih minimal satu barang yang disetujui Wakil Dekan II untuk diteruskan ke Kepala Kantor.',
                            ]);
                        }

                        foreach ($semuaItem as $item) {
                            $statusItem = in_array((int) $item->id_item_pengadaan, $idDipilih, true)
                                ? 'disetujui'
                                : 'ditolak';
                            $item->update(['status_persetujuan' => $statusItem]);
                        }

                        $infoSeleksi = 'Item disetujui Wakil Dekan II: ' . count($idDipilih) . ' dari ' . count($semuaIdValid) . ' barang.';
                        $catatanWadek = $catatanWadek !== '' ? "{$catatanWadek} [{$infoSeleksi}]" : $infoSeleksi;
                    } else {
                        foreach ($semuaItem as $item) {
                            $qtyPenuh = (int) ($item->jumlah_usulan ?: $item->jumlah);
                            $hargaSatuan = $item->jumlah > 0 ? ((float) $item->estimasi_anggaran / $item->jumlah) : 0;
                            $item->update([
                                'jumlah' => $qtyPenuh,
                                'jumlah_usulan' => $qtyPenuh,
                                'estimasi_anggaran' => $hargaSatuan * $qtyPenuh,
                                'status_persetujuan' => 'disetujui',
                            ]);
                        }
                    }
                } elseif ($keputusanWadek === 'tolak') {
                    $pengajuan->itemPengadaan()->update(['status_persetujuan' => 'ditolak']);
                }
            }

            $keputusanUntukService = $keputusanWadek === 'sebagian_disetujui' ? 'setujui' : $keputusanWadek;

            DB::transaction(function () use ($pengajuan, $user, $keputusanUntukService, $catatanWadek) {
                $locked = Pengajuan::query()->lockForUpdate()->findOrFail($pengajuan->id_pengajuan);
                if (! in_array($locked->status, ['disetujui_dekan', 'ditolak_dekan'], true)) {
                    abort(403, 'Pengajuan ini sudah diverifikasi sebelumnya.');
                }

                $this->statusService->catatVerifikasiWadek2(
                    $locked,
                    $user->id_pengguna,
                    $keputusanUntukService,
                    $catatanWadek
                );
            });

            $pesan = $keputusanUntukService === 'setujui'
                ? 'Pengajuan disetujui Wakil Dekan II dan didisposisikan ke Kepala Kantor untuk diteruskan ke Kasi Aset.'
                : 'Pengajuan ditolak Wakil Dekan II dan didisposisikan ke Kepala Kantor untuk dikembalikan ke Ketua Departemen.';

            return redirect()->route('pimpinan.persetujuan')->with('status', $pesan);
        }

        if ($pengajuan->status !== 'diajukan') {
            abort(403, 'Pengajuan ini sudah diputuskan sebelumnya.');
        }

        $validated = $request->validate([
            'keputusan' => ['required', 'string', 'in:setujui,tolak'],
            'catatan' => [
                $request->input('keputusan') === 'tolak' ? 'required' : 'nullable',
                'string',
                'max:1000',
            ],
        ], [
            'keputusan.required' => 'Pilih keputusan persetujuan Dekan.',
            'keputusan.in' => 'Keputusan persetujuan tidak valid.',
            'catatan.required' => 'Alasan penolakan wajib diisi sebelum diteruskan ke Wakil Dekan II dan Kepala Kantor.',
            'catatan.max' => 'Catatan maksimal 1000 karakter.',
        ]);

        DB::transaction(function () use ($pengajuan, $user, $validated) {
            $locked = Pengajuan::query()->lockForUpdate()->findOrFail($pengajuan->id_pengajuan);
            if ($locked->status !== 'diajukan') {
                abort(403, 'Pengajuan ini sudah diputuskan sebelumnya.');
            }

            $this->statusService->catatKeputusanDekan(
                $locked,
                $user->id_pengguna,
                $validated['keputusan'],
                $validated['catatan'] ?? ''
            );
        });

        $pesan = $validated['keputusan'] === 'setujui'
            ? 'Pengajuan disetujui Dekan dan langsung diarahkan ke Wakil Dekan II untuk verifikasi.'
            : 'Penolakan Dekan telah dicatat dan diarahkan ke Wakil Dekan II serta Kepala Kantor.';

        return redirect()->route('pimpinan.persetujuan')->with('status', $pesan);
    }

    /**
     * Cek apakah pengguna berhak mengakses lampiran/foto milik suatu pengajuan.
     */
    protected function berhakAksesLampiranPengajuan(
        User $user,
        ?Pengajuan $pengajuan,
        ?int $idPengunggah = null,
        ?int $idTeknisi = null,
        bool $izinkanSemuaTeknisi = false
    ): bool {
        if ($idPengunggah !== null && $idPengunggah === (int) $user->id_pengguna) {
            return true;
        }

        if ($idTeknisi !== null && $idTeknisi === (int) $user->id_pengguna) {
            return true;
        }

        if ($pengajuan && (int) $pengajuan->id_pemohon === (int) $user->id_pengguna) {
            return true;
        }

        if ($pengajuan && $user->hasRole('pemohon') && $this->berhakAksesKepalaUnit($user, $pengajuan)) {
            return true;
        }

        if (
            $pengajuan
            && $user->hasRole('pegawai')
            && $pengajuan->riwayatStatus()->where('id_pengguna', $user->id_pengguna)->exists()
        ) {
            return true;
        }

        $roles = [
            'operator',
            'kasi-aset',
            'kepala-kantor',
            'pimpinan',
            'pimpinan1',
            'pimpinan2',
        ];

        if ($izinkanSemuaTeknisi) {
            $roles[] = 'teknisi';
        }

        return $user->hasAnyRole(...$roles);
    }

    /**
     * Tampilkan pratinjau foto kerusakan item perbaikan secara aman (terotorisasi).
     */
    public function lihatFotoPerbaikan(Request $request, ItemPerbaikan $itemPerbaikan): BinaryFileResponse|StreamedResponse
    {
        $user = $request->user();
        $pengajuan = $itemPerbaikan->pengajuan;

        $berhak = $this->berhakAksesLampiranPengajuan(
            user: $user,
            pengajuan: $pengajuan,
            idTeknisi: $itemPerbaikan->id_teknisi ? (int) $itemPerbaikan->id_teknisi : null,
        );

        // Izinkan juga PJ aset (aktif/riwayat) & Kepala Unit pemilik ruangan aset
        if (! $berhak && $itemPerbaikan->id_aset) {
            $berhak = \App\Models\PenempatanAset::query()
                ->where('id_aset', $itemPerbaikan->id_aset)
                ->where(function ($q) use ($user) {
                    $q->where('id_pengguna_pj', $user->id_pengguna);

                    if ($user->hasRole('pemohon') && $user->id_unit) {
                        $q->orWhereHas('ruangan', fn ($r) => $r->where('id_unit', $user->id_unit));
                    }
                })
                ->exists();
        }

        if (! $berhak) {
            abort(403, 'Anda tidak memiliki hak akses untuk membuka foto ini.');
        }

        $path = $itemPerbaikan->foto_kerusakan_path;
        $disk = Storage::disk('public');

        if (! $path || ! $disk->exists($path)) {
            abort(404, 'Berkas foto kerusakan tidak ditemukan di penyimpanan server.');
        }

        $fullPath = $disk->path($path);
        $mimeType = $disk->mimeType($path) ?: 'application/octet-stream';
        $namaFile = basename($path);

        return response()->file($fullPath, [
            'Content-Type' => $mimeType,
            'Content-Disposition' => 'inline; filename="' . addslashes($namaFile) . '"',
        ]);
    }

    /**
     * Tampilkan pratinjau foto barang item pengadaan secara aman (terotorisasi).
     */
    public function lihatFotoPengadaan(Request $request, ItemPengadaan $itemPengadaan): BinaryFileResponse|StreamedResponse
    {
        $user = $request->user();
        $pengajuan = $itemPengadaan->pengajuan;

        $berhak = $this->berhakAksesLampiranPengajuan(
            user: $user,
            pengajuan: $pengajuan,
        );

        if (! $berhak) {
            abort(403, 'Anda tidak memiliki hak akses untuk membuka foto barang ini.');
        }

        $path = $itemPengadaan->foto_barang_path;
        $disk = Storage::disk('public');

        if (! $path || ! $disk->exists($path)) {
            abort(404, 'Berkas foto barang tidak ditemukan di penyimpanan server.');
        }

        $fullPath = $disk->path($path);
        $mimeType = $disk->mimeType($path) ?: 'application/octet-stream';
        $namaFile = basename($path);

        return response()->file($fullPath, [
            'Content-Type' => $mimeType,
            'Content-Disposition' => 'inline; filename="' . addslashes($namaFile) . '"',
        ]);
    }

    /**
     * Unduh atau pratinjau berkas dokumen lampiran pengajuan.
     */
    public function unduhDokumen(Request $request, Dokumen $dokumen): BinaryFileResponse|StreamedResponse
    {
        $user = $request->user();
        $pengajuan = $dokumen->pengajuan;

        $berhak = $this->berhakAksesLampiranPengajuan(
            user: $user,
            pengajuan: $pengajuan,
            idPengunggah: $dokumen->id_pengunggah ? (int) $dokumen->id_pengunggah : null,
            izinkanSemuaTeknisi: true,
        );

        // Jika dokumen terlampir langsung pada aset (mis. BAST penetapan / faktur aset),
        // izinkan penanggung jawab aset (aktif/riwayat) dan Kepala Unit pemilik ruangan aset.
        if (! $berhak && $dokumen->id_aset) {
            $berhak = \App\Models\PenempatanAset::query()
                ->where('id_aset', $dokumen->id_aset)
                ->where(function ($q) use ($user) {
                    $q->where('id_pengguna_pj', $user->id_pengguna);

                    if ($user->hasRole('pemohon') && $user->id_unit) {
                        $q->orWhereHas('ruangan', fn ($r) => $r->where('id_unit', $user->id_unit));
                    }
                })
                ->exists();
        }

        if (! $berhak) {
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
                'id_vendor' => $item->id_vendor,
                'nama_vendor' => $item->vendor?->nama_vendor,
                'tanggal_diterima_kasi' => $item->tanggal_diterima_kasi?->format('d M Y'),
                'catatan_penerimaan_kasi' => $item->catatan_penerimaan_kasi,
                'nota_url' => $item->nota_path ? route('disposisi.item.nota', $item->id_item_pengadaan, false) : null,
                'sudah_diterima_kasi' => ! empty($item->tanggal_diterima_kasi),
                'sudah_diteruskan_operator' => ! empty($item->diteruskan_operator_at),
                'diteruskan_operator_at' => $item->diteruskan_operator_at?->format('d M Y, H:i'),
                'nama_barang' => $item->nama_barang,
                'spesifikasi' => $item->spesifikasi,
                'foto_url' => $item->foto_barang_path ? route('pengadaan.foto', $item->id_item_pengadaan, false) : null,
                'jumlah' => $item->jumlah,
                'harga_satuan' => $item->jumlah > 0 ? (float) $item->estimasi_anggaran / $item->jumlah : (float) $item->estimasi_anggaran,
                'subtotal' => (float) $item->estimasi_anggaran,
                'status_persetujuan' => $item->status_persetujuan ?? 'disetujui',
            ])->values(),
            'perbaikan' => $pengajuan->itemPerbaikan->map(function ($item) {
                $aset = $item->aset;
                $penempatan = $aset?->penempatanAktif;
                $ruangan = $penempatan?->ruangan;
                $lokasiRuangan = $ruangan
                    ? ($ruangan->gedung ? "{$ruangan->gedung->nama_gedung} - {$ruangan->nama_ruangan}" : $ruangan->nama_ruangan)
                    : null;

                $metaStatusItem = StatusPekerjaanTeknisi::metaStatus($item->status_perbaikan ?? 'menunggu');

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
                    'foto_url' => $item->foto_kerusakan_path ? route('perbaikan.foto', $item->id_item_perbaikan, false) : null,
                    'bukti_url' => $item->bukti_pemeriksaan_path ? route('perbaikan.bukti', $item->id_item_perbaikan, false) : null,
                    'status_perbaikan' => $item->status_perbaikan ?? 'menunggu',
                    'status_perbaikan_label' => $metaStatusItem['label'],
                    'status_perbaikan_nada' => $metaStatusItem['nada'],
                    'jenis_tindak_lanjut' => $item->jenis_tindak_lanjut,
                    'jenis_tindak_lanjut_label' => StatusPekerjaanTeknisi::labelJenisTindakLanjut($item->jenis_tindak_lanjut),
                    'alasan_tindak_lanjut' => $item->alasan_tindak_lanjut,
                    'catatan_kasi' => $item->catatan_kasi,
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
            'penghapusan', 'pengembalian' => $pengajuan->itemPenghapusan->map(fn ($item) => [
                'id' => $item->id_item_penghapusan,
                'kategori' => 'Pengembalian Aset',
                'nama_barang' => $item->aset?->nama_barang ?? "Aset #{$item->id_aset}",
                'kode_aset' => $item->aset?->kode_aset ?? '-',
                'spesifikasi' => $item->jalur_penghapusan
                    ? "Tindak lanjut: {$item->jalur_penghapusan}" . ($item->catatan_tim_penilai ? " — {$item->catatan_tim_penilai}" : '')
                    : 'Menunggu tindak lanjut Fakultas',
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
    protected function formatPengajuanDetail(Pengajuan $pengajuan, bool $modePublik = false): array
    {
        $pengajuan->load([
            'pemohon.unit',
            'pemohon.subUnit',
            'dokumen.pengunggah',
            'riwayatStatus.pengguna.peran',
            'itemPengadaan.kategori',
            'itemPengadaan.vendor',
            'itemPerbaikan.aset.kategori',
            'itemPerbaikan.aset.penempatanAktif.ruangan.gedung',
            'itemPerbaikan.teknisi',
            'itemPerbaikan.vendor',
            'itemMutasi.aset.kategori',
            'itemMutasi.aset.penempatanAktif.ruangan.gedung',
            'itemMutasi.aset.penempatanAktif.penanggungJawab',
            'itemMutasi.ruanganTujuan.gedung',
            'itemMutasi.penanggungJawabTujuan',
            'itemPenghapusan.aset.kategori',
            'itemPenghapusan.aset.penempatanAktif.ruangan.gedung',
        ]);

        $isRevisi = $pengajuan->is_revisi;
        $meta = self::getStatusMeta($pengajuan->status, $isRevisi, $pengajuan->jenis_pengajuan);

        $isPengembalian = in_array($pengajuan->jenis_pengajuan, ['penghapusan', 'pengembalian'], true);
        $mutasiMeta = $pengajuan->jenis_pengajuan === 'mutasi' ? $this->ekstrakMutasiMeta($pengajuan) : null;
        $penghapusanMeta = $isPengembalian ? $this->ekstrakPenghapusanMeta($pengajuan) : null;
        $items = $this->formatItemsByJenis($pengajuan, $mutasiMeta, $modePublik);

        $totalEstimasi = $isPengembalian ? 0.0 : $items->sum('subtotal');
        $totalNilaiPerolehan = $isPengembalian ? (float) $items->sum('harga_perolehan') : 0.0;

        $dokumen = $pengajuan->dokumen->map(fn ($d) => [
            'id_dokumen' => $d->id_dokumen,
            'nama_file' => $d->nama_file,
            'path_file' => $d->path_file,
            'url' => route('dokumen.unduh', $d->id_dokumen),
            'jenis_dokumen' => $d->jenis_dokumen,
            'tanggal_unggah' => $d->tanggal_unggah?->format('d M Y H:i') ?? '-',
            'pengunggah' => $d->pengunggah?->nama_lengkap ?? '-',
        ])->values();

        $isPerbaikanPublik = $modePublik && $pengajuan->jenis_pengajuan === 'perbaikan';

        $riwayat = $pengajuan->riwayatStatus
            ->sortByDesc('waktu')
            ->values()
            ->map(function ($r) use ($isPerbaikanPublik) {
                $catatanTampil = $isPerbaikanPublik
                    ? $this->sanitasiCatatanRiwayatPublik($r->status_baru, $r->catatan)
                    : $r->catatan;

                return [
                    'id_riwayat_status' => $r->id_riwayat_status,
                    'status_baru' => $r->status_baru,
                    'catatan' => $catatanTampil,
                    'waktu' => $r->waktu?->format('d M Y, H:i') ?? '-',
                    'pengguna_nama' => $isPerbaikanPublik ? 'Tim Penanganan Aset' : ($r->pengguna?->nama_lengkap ?? 'Sistem'),
                    'pengguna_peran' => $isPerbaikanPublik ? 'Sistem / Fakultas' : ($r->pengguna?->peran?->nama_peran ?? '-'),
                ];
            });

        // Catatan khusus per tahap
        $catatanDekan = $pengajuan->riwayatStatus
            ->whereIn('status_baru', ['disetujui_dekan', 'ditolak_dekan'])
            ->sortByDesc('id_riwayat_status')
            ->first();

        $catatanWadek2 = $pengajuan->riwayatStatus
            ->whereIn('status_baru', ['disetujui_wadek2', 'ditolak_wadek2'])
            ->sortByDesc('id_riwayat_status')
            ->first();

        $rekomendasiKepalaKantor = $pengajuan->riwayatStatus
            ->filter(fn ($r) => in_array($r->status_baru, ['diteruskan_kasi', 'disetujui_kadep'], true) || str_contains($r->catatan ?? '', 'Kepala Kantor'))
            ->sortByDesc('id_riwayat_status')
            ->first();

        $disposisiKasi = $pengajuan->riwayatStatus
            ->filter(fn ($r) => str_contains($r->catatan ?? '', 'Disposisi Kasi Aset'))
            ->sortByDesc('id_riwayat_status')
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

        return [
            'id_pengajuan' => $pengajuan->id_pengajuan,
            'nomor_pengajuan' => $pengajuan->nomor_pengajuan,
            'jenis_pengajuan' => $pengajuan->jenis_pengajuan,
            'jenis_label' => self::getJenisLabel($pengajuan->jenis_pengajuan),
            'tanggal_pengajuan' => $pengajuan->tanggal_pengajuan?->format('d M Y, H:i') ?? '-',
            'tanggal_singkat' => $pengajuan->tanggal_pengajuan?->format('d M Y') ?? '-',
            'status' => $pengajuan->status,
            'is_revisi' => $isRevisi,
            'catatan_revisi_terakhir' => $catatanRevisiTerakhir,
            'siap_konfirmasi_kakan' => in_array($pengajuan->status, ['disetujui_wadek2', 'ditolak_wadek2'], true),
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
            'catatan_dekan' => $catatanDekan?->catatan,
            'catatan_wadek2' => $catatanWadek2?->catatan,
            'catatan_kepala_kantor' => $rekomendasiKepalaKantor?->catatan,
            'catatan_kasi_aset' => $disposisiKasi?->catatan,
            'catatan_pimpinan' => $catatanWadek2?->catatan ?? $catatanDekan?->catatan,
        ];
    }

    /**
     * Hitung total estimasi anggaran pengajuan secara dinamis.
     */
    protected function hitungTotalEstimasi(Pengajuan $p): float
    {
        return match ($p->jenis_pengajuan) {
            'pengadaan' => (float) $p->itemPengadaan
                ->filter(fn ($it) => ($it->status_persetujuan ?? 'disetujui') !== 'ditolak')
                ->sum('estimasi_anggaran'),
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

        $jenisMutasi = 'Antarruangan dalam departemen/unit';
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
        if (! in_array($pengajuan->jenis_pengajuan, ['penghapusan', 'pengembalian'], true)) {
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
     * Terjemahkan catatan riwayat status pengajuan perbaikan menjadi pesan umum untuk Pemohon & Pegawai
     * tanpa mengubah catatan audit asli di database.
     */
    private function sanitasiCatatanRiwayatPublik(?string $statusBaru, ?string $catatanAsli): string
    {
        $teks = strtolower((string) $catatanAsli);

        if ($statusBaru === 'diajukan') {
            return 'Pengajuan perbaikan aset telah dikirim.';
        }

        if ($statusBaru === 'diteruskan_kasi' || $statusBaru === 'disetujui_pimpinan') {
            return 'Pengajuan perbaikan disetujui dan diteruskan untuk penanganan.';
        }

        if ($statusBaru === 'diproses') {
            if (str_contains($teks, 'ditugaskan kepada') || str_contains($teks, 'penugasan')) {
                return 'Teknisi telah ditugaskan untuk menangani aset.';
            }
            if (str_contains($teks, 'memulai pemeriksaan')) {
                return 'Aset sedang dalam proses pemeriksaan.';
            }
            if (
                str_contains($teks, 'vendor')
                || str_contains($teks, 'pengadaan')
                || str_contains($teks, 'kebutuhan barang')
                || str_contains($teks, 'suku cadang')
                || str_contains($teks, 'menunggu tindak lanjut')
                || str_contains($teks, 'menunggu keputusan')
            ) {
                return 'Aset sedang dalam proses tindak lanjut untuk memenuhi kebutuhan perbaikan.';
            }
            if (str_contains($teks, 'tidak dapat diperbaiki')) {
                return 'Aset dinyatakan tidak dapat diperbaiki dan sedang ditindaklanjuti.';
            }
            if (str_contains($teks, 'dibatalkan')) {
                return 'Pekerjaan perbaikan dibatalkan.';
            }
            if (str_contains($teks, 'diselesaikan')) {
                return 'Perbaikan aset telah diselesaikan.';
            }

            return 'Perbaikan sedang dalam proses pengerjaan.';
        }

        if ($statusBaru === 'selesai') {
            return 'Perbaikan aset telah diselesaikan.';
        }

        if ($statusBaru === 'ditolak') {
            if (str_contains($teks, 'tidak dapat diperbaiki')) {
                return 'Aset tidak dapat diperbaiki.';
            }
            if (str_contains($teks, 'dibatalkan')) {
                return 'Pengajuan / pekerjaan perbaikan dibatalkan.';
            }

            return $catatanAsli ?: 'Pengajuan perbaikan ditolak.';
        }

        return $catatanAsli ?: 'Pembaruan status pengajuan perbaikan.';
    }

    /**
     * Format rincian item berdasarkan jenis pengajuan.
     */
    public function formatItemsByJenis(Pengajuan $pengajuan, ?array $mutasiMeta = null, bool $modePublik = false)
    {
        if ($pengajuan->jenis_pengajuan === 'mutasi' && $mutasiMeta === null) {
            $mutasiMeta = $this->ekstrakMutasiMeta($pengajuan);
        }

        return match ($pengajuan->jenis_pengajuan) {
            'pengadaan' => $pengajuan->itemPengadaan->map(fn ($item) => [
                'id' => $item->id_item_pengadaan,
                'kategori' => $item->kategori?->nama_kategori ?? '-',
                'id_vendor' => $item->id_vendor,
                'nama_vendor' => $item->vendor?->nama_vendor,
                'tanggal_diterima_kasi' => $item->tanggal_diterima_kasi?->format('d M Y'),
                'catatan_penerimaan_kasi' => $item->catatan_penerimaan_kasi,
                'nota_url' => $item->nota_path ? route('disposisi.item.nota', $item->id_item_pengadaan, false) : null,
                'sudah_diterima_kasi' => ! empty($item->tanggal_diterima_kasi),
                'sudah_diteruskan_operator' => ! empty($item->diteruskan_operator_at),
                'diteruskan_operator_at' => $item->diteruskan_operator_at?->format('d M Y, H:i'),
                'nama_barang' => $item->nama_barang,
                'spesifikasi' => $item->spesifikasi,
                'foto_url' => $item->foto_barang_path ? route('pengadaan.foto', $item->id_item_pengadaan, false) : null,
                'jumlah' => $item->jumlah,
                'harga_satuan' => $item->jumlah > 0 ? (float) $item->estimasi_anggaran / $item->jumlah : (float) $item->estimasi_anggaran,
                'subtotal' => (float) $item->estimasi_anggaran,
                'status_persetujuan' => $item->status_persetujuan ?? 'disetujui',
            ])->values(),
            'perbaikan' => $pengajuan->itemPerbaikan->map(function ($item) use ($modePublik) {
                $aset = $item->aset;
                $penempatan = $aset?->penempatanAktif;
                $ruangan = $penempatan?->ruangan;
                $lokasiRuangan = $ruangan
                    ? ($ruangan->gedung ? "{$ruangan->gedung->nama_gedung} - {$ruangan->nama_ruangan}" : $ruangan->nama_ruangan)
                    : null;

                $fotoUrl = $item->foto_kerusakan_path ? route('perbaikan.foto', $item->id_item_perbaikan, false) : null;

                $userAktif = request()->user();
                $isInternalPerbaikan = ! $modePublik && $userAktif && $userAktif->hasAnyRole('operator', 'kasi-aset', 'kepala-kantor', 'pimpinan', 'pimpinan1', 'pimpinan2', 'teknisi');

                $statusItem = $item->status_perbaikan ?? 'menunggu';
                $metaStatusItem = $isInternalPerbaikan
                    ? StatusPekerjaanTeknisi::metaStatus($statusItem)
                    : StatusPekerjaanTeknisi::metaStatusPublik($statusItem);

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
                    'bukti_url' => $isInternalPerbaikan && $item->bukti_pemeriksaan_path
                        ? route('perbaikan.bukti', $item->id_item_perbaikan, false)
                        : null,
                    'foto_kerusakan_path' => $item->foto_kerusakan_path,
                    'status_perbaikan' => $statusItem,
                    'status_perbaikan_label' => $metaStatusItem['label'],
                    'status_perbaikan_nada' => $metaStatusItem['nada'],
                    'teknisi_nama' => $item->teknisi?->nama_lengkap,
                    'nama_vendor' => $isInternalPerbaikan ? $item->vendor?->nama_vendor : null,
                    'hasil_pemeriksaan' => $isInternalPerbaikan ? $item->hasil_pemeriksaan : null,
                    'jenis_tindak_lanjut' => $isInternalPerbaikan ? $item->jenis_tindak_lanjut : null,
                    'jenis_tindak_lanjut_label' => $isInternalPerbaikan
                        ? StatusPekerjaanTeknisi::labelJenisTindakLanjut($item->jenis_tindak_lanjut)
                        : null,
                    'alasan_tindak_lanjut' => $isInternalPerbaikan ? $item->alasan_tindak_lanjut : null,
                    'catatan_kasi' => $isInternalPerbaikan ? $item->catatan_kasi : null,
                    'hasil_perbaikan' => $item->hasil_perbaikan,
                    'biaya_aktual' => $isInternalPerbaikan ? (float) ($item->biaya_aktual ?? 0) : 0.0,
                    'estimasi_biaya' => $isInternalPerbaikan ? (float) ($item->estimasi_biaya ?? 0) : 0.0,
                    'harga_satuan' => $isInternalPerbaikan ? (float) ($item->estimasi_biaya ?? 0) : 0.0,
                    'subtotal' => $isInternalPerbaikan ? (float) ($item->estimasi_biaya ?? 0) : 0.0,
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
                    'jenis_mutasi' => $mutasiMeta['jenis_mutasi'] ?? 'Antarruangan dalam departemen/unit',
                    'tanggal_mutasi' => $mutasiMeta['tanggal_mutasi'] ?? '-',
                    'alasan_mutasi' => $mutasiMeta['alasan_mutasi'] ?? '-',
                ];
            })->values(),
            'penghapusan', 'pengembalian' => $pengajuan->itemPenghapusan->map(function ($item) {
                $aset = $item->aset;
                $spesifikasi = $item->jalur_penghapusan
                    ? "Tindak Lanjut: " . ucfirst(str_replace('_', ' ', $item->jalur_penghapusan)) . ($item->pihak_penerima ? " (Penerima: {$item->pihak_penerima})" : '') . ($item->catatan_tim_penilai ? " — {$item->catatan_tim_penilai}" : '')
                    : ("Kondisi: " . ucfirst($aset?->kondisi ?? 'rusak_berat') . ($aset?->tahun_perolehan ? " • Tahun: {$aset->tahun_perolehan}" : ''));

                return [
                    'id' => $item->id_item_penghapusan,
                    'id_aset' => $item->id_aset,
                    'kategori' => $aset?->kategori?->nama_kategori ?? 'Pengembalian Aset',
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

    public static function getJenisLabel(string $jenis): string
    {
        return match ($jenis) {
            'pengembalian' => 'Pengembalian Aset',
            'penghapusan' => 'Pengembalian / Penghapusan',
            default => ucfirst($jenis),
        };
    }

    /**
     * Ambil label dan nada badge untuk status pengajuan.
     *
     * @return array{label: string, nada: string}
     */
    public static function getStatusMeta(string $status, bool $isRevisi = false, ?string $jenisPengajuan = null): array
    {
        if ($status === 'draft' && $isRevisi) {
            return ['label' => 'Perlu Revisi', 'nada' => 'peringatan'];
        }

        return match ($status) {
            'draft' => ['label' => 'Draf', 'nada' => 'netral'],
            'diajukan' => ['label' => 'Menunggu Persetujuan Dekan', 'nada' => 'peringatan'],
            'disetujui_dekan' => ['label' => 'Disetujui Dekan (Verifikasi Wadek II)', 'nada' => 'info'],
            'ditolak_dekan' => ['label' => 'Ditolak Dekan (Verifikasi Wadek II)', 'nada' => 'bahaya'],
            'disetujui_wadek2' => ['label' => 'Diterima Wadek II (Konfirmasi Kakan)', 'nada' => 'info'],
            'ditolak_wadek2' => ['label' => 'Ditolak / Revisi (Konfirmasi Kakan)', 'nada' => 'peringatan'],
            'diteruskan_kasi' => ['label' => 'Menunggu Disposisi Kasi Aset', 'nada' => 'info'],
            'disetujui_kadep' => ['label' => 'Direkomendasikan Kepala Kantor', 'nada' => 'info'],
            'disetujui_pimpinan' => ['label' => 'Didisposisikan ke Operator', 'nada' => 'sukses'],
            'diproses' => [
                'label' => $jenisPengajuan === 'perbaikan' ? 'Dalam Perbaikan' : 'Diproses Operator',
                'nada' => 'info',
            ],
            'selesai' => ['label' => 'Selesai', 'nada' => 'sukses'],
            'ditolak' => ['label' => 'Ditolak', 'nada' => 'bahaya'],
            default => ['label' => ucfirst(str_replace('_', ' ', $status)), 'nada' => 'netral'],
        };
    }
}
