<?php

namespace App\Http\Controllers;

use App\Models\ItemPerbaikan;
use App\Models\KebutuhanBarangPerbaikan;
use App\Models\PemeliharaanAset;
use App\Models\Pengajuan;
use App\Models\RiwayatStatusPengajuan;
use App\Models\User;
use App\Models\Vendor;
use App\Services\ActivityLogger;
use App\Support\StatusPekerjaanTeknisi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TeknisiTugasController extends Controller
{
    /**
     * Tampilkan daftar tugas teknisi (Perbaikan & Pemeliharaan) (/teknisi/tugas).
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $tabAktif = $request->query('tab', 'perbaikan');
        if (! in_array($tabAktif, ['perbaikan', 'pemeliharaan'], true)) {
            $tabAktif = 'perbaikan';
        }

        // 1. Query Tugas Perbaikan Kerusakan (ItemPerbaikan)
        $queryPerbaikan = ItemPerbaikan::query()
            ->where('id_teknisi', $user->id_pengguna)
            ->whereIn('status_perbaikan', StatusPekerjaanTeknisi::STATUS_PERBAIKAN_TEKNISI_AKTIF)
            ->with([
                'aset.kategori',
                'pengajuan.pemohon.unit',
                'vendor',
                'evaluasiVendor.penawaran.vendor',
                'evaluasiVendor.vendorTerpilih',
                'evaluasiVendor.evaluasiHasil.evaluator',
                'kebutuhanBarang.vendor',
                'kebutuhanBarang.teknisi',
                'kebutuhanBarang.kasiPenyetuju',
                'kebutuhanBarang.riwayat.pengguna',
            ]);

        if ($request->filled('q') && $tabAktif === 'perbaikan') {
            $keyword = '%' . $request->q . '%';
            $queryPerbaikan->where(function ($q) use ($keyword) {
                $q->whereHas('pengajuan', fn ($qp) => $qp->where('nomor_pengajuan', 'like', $keyword))
                    ->orWhereHas('aset', fn ($qa) => $qa->where('nama_barang', 'like', $keyword)->orWhere('kode_aset', 'like', $keyword));
            });
        }

        $daftarTugas = $queryPerbaikan
            ->orderByDesc('id_item_perbaikan')
            ->paginate(10, ['*'], 'page')
            ->withQueryString()
            ->through(fn (ItemPerbaikan $item) => $this->formatItemTugas($item));

        // 2. Query Jadwal Pemeliharaan Aset (PemeliharaanAset)
        $queryPemeliharaan = PemeliharaanAset::query()
            ->where('id_pelaksana', $user->id_pengguna)
            ->whereIn('status', StatusPekerjaanTeknisi::STATUS_PEMELIHARAAN_AKTIF)
            ->with([
                'aset.kategori',
                'vendor',
                'evaluasiVendor.penawaran.vendor',
                'evaluasiVendor.vendorTerpilih',
                'evaluasiVendor.evaluasiHasil.evaluator',
                'kebutuhanBarang.vendor',
                'kebutuhanBarang.teknisi',
                'kebutuhanBarang.kasiPenyetuju',
                'kebutuhanBarang.riwayat.pengguna',
            ]);

        if ($request->filled('q') && $tabAktif === 'pemeliharaan') {
            $keyword = '%' . $request->q . '%';
            $queryPemeliharaan->where(function ($q) use ($keyword) {
                $q->where('jenis_pemeliharaan', 'like', $keyword)
                    ->orWhereHas('aset', fn ($qa) => $qa->where('nama_barang', 'like', $keyword)->orWhere('kode_aset', 'like', $keyword));
            });
        }

        $daftarPemeliharaan = $queryPemeliharaan
            ->orderBy('tanggal_jadwal', 'asc')
            ->orderByDesc('id_pemeliharaan')
            ->paginate(10, ['*'], 'halaman_pemeliharaan')
            ->withQueryString()
            ->through(fn (PemeliharaanAset $p) => $this->formatItemPemeliharaan($p));

        return Inertia::render('Teknisi/TugasIndex', [
            'daftarTugas' => $daftarTugas,
            'daftarPemeliharaan' => $daftarPemeliharaan,
            'tabAktif' => $tabAktif,
            'filters' => [
                'q' => $request->q ?? '',
                'tab' => $tabAktif,
            ],
        ]);
    }

    /**
     * Simpan pembaruan pemeriksaan, keputusan kebutuhan, pengerjaan, atau penyelesaian perbaikan oleh teknisi.
     */
    public function update(Request $request, ItemPerbaikan $itemPerbaikan): RedirectResponse
    {
        $user = $request->user();

        if ((int) $itemPerbaikan->id_teknisi !== (int) $user->id_pengguna) {
            abort(403, 'Anda tidak memiliki hak akses untuk memperbarui tugas perbaikan ini.');
        }

        if (! in_array($itemPerbaikan->status_perbaikan, StatusPekerjaanTeknisi::STATUS_TEKNISI_DAPAT_PROSES, true)) {
            return back()->withErrors([
                'aksi' => 'Tugas perbaikan ini sudah selesai, dibatalkan, atau sedang menunggu tindak lanjut Kasi Aset.',
            ]);
        }

        $aksi = $this->resolveAksiPerbaikan($request);
        $jalurSaatIni = $this->resolveJalurPerbaikan($itemPerbaikan);

        $errorJalur = $this->validasiAksiSesuaiJalur($aksi, $jalurSaatIni);
        if ($errorJalur !== null) {
            return back()->withErrors(['aksi' => $errorJalur]);
        }

        if (
            $aksi === StatusPekerjaanTeknisi::STATUS_SELESAI
            && $itemPerbaikan->kebutuhanBarang()
                ->whereIn('status_pengadaan', KebutuhanBarangPerbaikan::STATUS_MENGHALANGI_SELESAI)
                ->exists()
        ) {
            return back()->withErrors([
                'aksi' => 'Perbaikan belum dapat diselesaikan karena masih terdapat kebutuhan barang tambahan yang belum disetujui atau belum tersedia.',
            ]);
        }

        $validated = $this->validasiAksiTeknisi(
            $request,
            $aksi,
            isPerbaikan: true,
            existingBuktiPath: $itemPerbaikan->bukti_pemeriksaan_path
        );

        $pathBuktiBaru = null;
        if ($request->hasFile('bukti_pemeriksaan')) {
            $pathBuktiBaru = $request->file('bukti_pemeriksaan')->store('pemeriksaan', 'public');
        }

        DB::transaction(function () use ($itemPerbaikan, $validated, $user, $aksi, $pathBuktiBaru) {
            $lockedItem = ItemPerbaikan::query()
                ->where('id_item_perbaikan', $itemPerbaikan->id_item_perbaikan)
                ->lockForUpdate()
                ->firstOrFail();

            $statusTarget = $this->statusDariAksi($aksi, isPerbaikan: true);

            $updateData = [
                'status_perbaikan' => $statusTarget,
                'hasil_pemeriksaan' => $validated['hasil_pemeriksaan'] ?? $lockedItem->hasil_pemeriksaan,
                'hasil_perbaikan' => $validated['hasil_perbaikan'] ?? $lockedItem->hasil_perbaikan,
                'biaya_aktual' => $validated['biaya_aktual'] ?? $lockedItem->biaya_aktual,
            ];

            if ($pathBuktiBaru !== null) {
                $updateData['bukti_pemeriksaan_path'] = $pathBuktiBaru;
            }

            $jenisTindakLanjut = $this->jenisTindakLanjutDariAksi($aksi);
            if ($jenisTindakLanjut !== null) {
                $updateData['jenis_tindak_lanjut'] = $jenisTindakLanjut;
            } elseif ($aksi === 'selesai' && empty($lockedItem->jenis_tindak_lanjut)) {
                $updateData['jenis_tindak_lanjut'] = StatusPekerjaanTeknisi::TINDAK_KERJAKAN_SENDIRI;
            }

            if (array_key_exists('alasan_tindak_lanjut', $validated) && $validated['alasan_tindak_lanjut'] !== null) {
                $updateData['alasan_tindak_lanjut'] = $validated['alasan_tindak_lanjut'];
            }

            if ($aksi === StatusPekerjaanTeknisi::TINDAK_KERJAKAN_SENDIRI) {
                $updateData['jalur_pengerjaan'] = 'internal';
                $updateData['id_vendor'] = null;
            } elseif (in_array($aksi, [StatusPekerjaanTeknisi::TINDAK_BUTUH_VENDOR, 'lanjutkan_vendor'], true)) {
                $updateData['jalur_pengerjaan'] = 'vendor';
            }

            if ($aksi === StatusPekerjaanTeknisi::TINDAK_KERJAKAN_SENDIRI) {
                $updateData['jalur_pengerjaan'] = 'internal';
                $updateData['perlu_vendor'] = false;
                $updateData['id_vendor'] = null;
            } elseif ($aksi === StatusPekerjaanTeknisi::TINDAK_BUTUH_VENDOR) {
                $updateData['jalur_pengerjaan'] = 'vendor';
            } elseif ($aksi === 'lanjutkan_vendor') {
                $updateData['jalur_pengerjaan'] = 'vendor';
            }

            if (in_array($statusTarget, [StatusPekerjaanTeknisi::STATUS_SELESAI, StatusPekerjaanTeknisi::STATUS_DIBATALKAN], true)) {
                $updateData['tanggal_selesai'] = now();
            }

            $lockedItem->update($updateData);
            $lockedItem->loadMissing(['aset', 'pengajuan']);

            if ($statusTarget === StatusPekerjaanTeknisi::STATUS_SELESAI) {
                $kondisiAkhir = $validated['kondisi_akhir'] ?? 'baik';
                $adaTiketLainAktif = ItemPerbaikan::query()
                    ->where('id_aset', $lockedItem->id_aset)
                    ->where('id_item_perbaikan', '!=', $lockedItem->id_item_perbaikan)
                    ->whereIn('status_perbaikan', StatusPekerjaanTeknisi::STATUS_PERBAIKAN_AKTIF)
                    ->exists();

                $updateAset = ['kondisi' => $kondisiAkhir];
                if (! $adaTiketLainAktif) {
                    $updateAset['status_aset'] = 'aktif';
                }
                $lockedItem->aset()->update($updateAset);
            } elseif ($statusTarget === StatusPekerjaanTeknisi::STATUS_DIBATALKAN) {
                $adaTiketLainAktif = ItemPerbaikan::query()
                    ->where('id_aset', $lockedItem->id_aset)
                    ->where('id_item_perbaikan', '!=', $lockedItem->id_item_perbaikan)
                    ->whereIn('status_perbaikan', StatusPekerjaanTeknisi::STATUS_PERBAIKAN_AKTIF)
                    ->exists();

                if (! $adaTiketLainAktif) {
                    $lockedItem->aset()->update(['status_aset' => 'aktif']);
                }
            }

            $catatanRiwayat = $this->susunCatatanRiwayatPerbaikan($lockedItem, $user, $aksi, $validated);
            if ($lockedItem->pengajuan) {
                $this->sinkronStatusPengajuanPerbaikan(
                    $lockedItem->pengajuan,
                    $lockedItem,
                    $user,
                    $catatanRiwayat
                );
            }

            ActivityLogger::record(
                'update_tugas_teknisi',
                'item_perbaikan',
                $lockedItem->id_item_perbaikan,
                "Teknisi {$user->nama_lengkap} memperbarui status perbaikan menjadi {$statusTarget} ({$aksi})",
                $user->id_pengguna
            );
        });

        return redirect()
            ->route('teknisi.tugas', ['tab' => 'perbaikan'])
            ->with('status', $this->pesanSuksesAksi($aksi, 'perbaikan'));
    }

    /**
     * Simpan pembaruan pemeriksaan, keputusan kebutuhan, pengerjaan, atau penyelesaian pemeliharaan oleh teknisi.
     */
    public function updatePemeliharaan(Request $request, PemeliharaanAset $pemeliharaan): RedirectResponse
    {
        $user = $request->user();

        if ((int) $pemeliharaan->id_pelaksana !== (int) $user->id_pengguna) {
            abort(403, 'Anda tidak memiliki hak akses untuk memperbarui jadwal pemeliharaan ini.');
        }

        if (! in_array($pemeliharaan->status, StatusPekerjaanTeknisi::STATUS_TEKNISI_DAPAT_PROSES, true)) {
            return back()->withErrors([
                'status' => 'Jadwal pemeliharaan ini sudah selesai, dibatalkan, atau sedang menunggu tindak lanjut Kasi Aset.',
            ]);
        }

        $aksi = $this->resolveAksiPemeliharaan($request);

        if ($aksi === StatusPekerjaanTeknisi::TINDAK_TIDAK_DAPAT_DIPERBAIKI) {
            return back()->withErrors([
                'status' => 'Status tidak dapat diperbaiki tidak berlaku untuk jadwal pemeliharaan berkala.',
            ]);
        }

        $jalurPmh = $this->resolveJalurPemeliharaan($pemeliharaan);
        $errorJalurPmh = $this->validasiAksiSesuaiJalur($aksi, $jalurPmh, isPerbaikan: false);
        if ($errorJalurPmh !== null) {
            return back()->withErrors(['status' => $errorJalurPmh]);
        }

        if (
            $aksi === StatusPekerjaanTeknisi::STATUS_SELESAI
            && $pemeliharaan->kebutuhanBarang()
                ->whereIn('status_pengadaan', KebutuhanBarangPerbaikan::STATUS_MENGHALANGI_SELESAI)
                ->exists()
        ) {
            return back()->withErrors([
                'status' => 'Pemeliharaan belum dapat diselesaikan karena masih terdapat kebutuhan barang tambahan yang belum disetujui atau belum tersedia.',
            ]);
        }

        // Pengerjaan fisik / penyelesaian baru dapat dilakukan pada atau setelah tanggal jadwal pelaksanaan
        if (
            in_array($aksi, [StatusPekerjaanTeknisi::TINDAK_KERJAKAN_SENDIRI, 'lanjutkan_vendor', StatusPekerjaanTeknisi::STATUS_SELESAI], true)
            && $pemeliharaan->tanggal_jadwal
            && now()->startOfDay()->lt($pemeliharaan->tanggal_jadwal->copy()->startOfDay())
        ) {
            return back()->withErrors([
                'status' => 'Pekerjaan pemeliharaan belum dapat dimulai atau diselesaikan sebelum tanggal jadwal pelaksanaan (' . $pemeliharaan->tanggal_jadwal->format('d M Y') . ').',
            ]);
        }

        $validated = $this->validasiAksiTeknisi(
            $request,
            $aksi,
            isPerbaikan: false,
            existingBuktiPath: $pemeliharaan->bukti_pemeriksaan_path
        );

        $pathBuktiBaru = null;
        if ($request->hasFile('bukti_pemeriksaan')) {
            $pathBuktiBaru = $request->file('bukti_pemeriksaan')->store('pemeriksaan', 'public');
        }

        DB::transaction(function () use ($pemeliharaan, $validated, $user, $aksi, $pathBuktiBaru) {
            $lockedPmh = PemeliharaanAset::query()
                ->where('id_pemeliharaan', $pemeliharaan->id_pemeliharaan)
                ->lockForUpdate()
                ->firstOrFail();

            $statusTarget = $this->statusDariAksi($aksi, isPerbaikan: false);

            $updateData = [
                'status' => $statusTarget,
                'hasil_pemeriksaan' => $validated['hasil_pemeriksaan'] ?? $lockedPmh->hasil_pemeriksaan,
                'uraian' => $validated['uraian'] ?? $lockedPmh->uraian,
                'biaya' => $validated['biaya'] ?? $lockedPmh->biaya,
            ];

            if ($pathBuktiBaru !== null) {
                $updateData['bukti_pemeriksaan_path'] = $pathBuktiBaru;
            }

            $jenisTindakLanjut = $this->jenisTindakLanjutDariAksi($aksi);
            if ($jenisTindakLanjut !== null) {
                $updateData['jenis_tindak_lanjut'] = $jenisTindakLanjut;
            } elseif ($aksi === 'selesai' && empty($lockedPmh->jenis_tindak_lanjut)) {
                $updateData['jenis_tindak_lanjut'] = StatusPekerjaanTeknisi::TINDAK_KERJAKAN_SENDIRI;
            }

            if (array_key_exists('alasan_tindak_lanjut', $validated) && $validated['alasan_tindak_lanjut'] !== null) {
                $updateData['alasan_tindak_lanjut'] = $validated['alasan_tindak_lanjut'];
            }

            if ($aksi === StatusPekerjaanTeknisi::TINDAK_KERJAKAN_SENDIRI) {
                $updateData['jalur_pengerjaan'] = 'internal';
                $updateData['id_vendor'] = null;
            } elseif (in_array($aksi, [StatusPekerjaanTeknisi::TINDAK_BUTUH_VENDOR, 'lanjutkan_vendor'], true)) {
                $updateData['jalur_pengerjaan'] = 'vendor';
            }

            if ($statusTarget === StatusPekerjaanTeknisi::STATUS_SELESAI) {
                $updateData['tanggal_pelaksanaan'] = $validated['tanggal_pelaksanaan'] ?? now();
            } elseif (isset($validated['tanggal_pelaksanaan'])) {
                $updateData['tanggal_pelaksanaan'] = $validated['tanggal_pelaksanaan'];
            }

            $lockedPmh->update($updateData);

            ActivityLogger::record(
                'update_pemeliharaan_teknisi',
                'pemeliharaan_aset',
                $lockedPmh->id_pemeliharaan,
                "Teknisi {$user->nama_lengkap} memperbarui status pemeliharaan menjadi {$statusTarget} ({$aksi})",
                $user->id_pengguna
            );
        });

        return redirect()
            ->route('teknisi.tugas', ['tab' => 'pemeliharaan'])
            ->with('status', $this->pesanSuksesAksi($aksi, 'pemeliharaan'));
    }

    /**
     * Tampilkan riwayat pekerjaan teknisi (Perbaikan & Pemeliharaan selesai) (/teknisi/riwayat).
     */
    public function riwayat(Request $request): Response
    {
        $user = $request->user();
        $tabAktif = $request->query('tab', 'perbaikan');
        if (! in_array($tabAktif, ['perbaikan', 'pemeliharaan'], true)) {
            $tabAktif = 'perbaikan';
        }

        // 1. Query Riwayat Perbaikan Selesai (ItemPerbaikan)
        $queryPerbaikan = ItemPerbaikan::query()
            ->where('id_teknisi', $user->id_pengguna)
            ->where('status_perbaikan', StatusPekerjaanTeknisi::STATUS_SELESAI)
            ->with([
                'aset.kategori',
                'pengajuan.pemohon.unit',
                'vendor',
                'evaluasiVendor.penawaran.vendor',
                'evaluasiVendor.vendorTerpilih',
                'evaluasiVendor.evaluasiHasil.evaluator',
                'kebutuhanBarang.vendor',
                'kebutuhanBarang.teknisi',
                'kebutuhanBarang.kasiPenyetuju',
                'kebutuhanBarang.riwayat.pengguna',
            ]);

        if ($request->filled('q') && $tabAktif === 'perbaikan') {
            $keyword = '%' . $request->q . '%';
            $queryPerbaikan->where(function ($q) use ($keyword) {
                $q->whereHas('pengajuan', fn ($qp) => $qp->where('nomor_pengajuan', 'like', $keyword))
                    ->orWhereHas('aset', fn ($qa) => $qa->where('nama_barang', 'like', $keyword)->orWhere('kode_aset', 'like', $keyword));
            });
        }

        $daftarRiwayat = $queryPerbaikan
            ->orderByDesc('tanggal_selesai')
            ->orderByDesc('id_item_perbaikan')
            ->paginate(10, ['*'], 'page')
            ->withQueryString()
            ->through(fn (ItemPerbaikan $item) => $this->formatItemTugas($item));

        // 2. Query Riwayat Pemeliharaan Selesai (PemeliharaanAset)
        $queryPemeliharaan = PemeliharaanAset::query()
            ->where('id_pelaksana', $user->id_pengguna)
            ->where('status', StatusPekerjaanTeknisi::STATUS_SELESAI)
            ->with([
                'aset.kategori',
                'vendor',
                'evaluasiVendor.penawaran.vendor',
                'evaluasiVendor.vendorTerpilih',
                'evaluasiVendor.evaluasiHasil.evaluator',
                'kebutuhanBarang.vendor',
                'kebutuhanBarang.teknisi',
                'kebutuhanBarang.kasiPenyetuju',
                'kebutuhanBarang.riwayat.pengguna',
            ]);

        if ($request->filled('q') && $tabAktif === 'pemeliharaan') {
            $keyword = '%' . $request->q . '%';
            $queryPemeliharaan->where(function ($q) use ($keyword) {
                $q->where('jenis_pemeliharaan', 'like', $keyword)
                    ->orWhereHas('aset', fn ($qa) => $qa->where('nama_barang', 'like', $keyword)->orWhere('kode_aset', 'like', $keyword));
            });
        }

        $daftarRiwayatPemeliharaan = $queryPemeliharaan
            ->orderByDesc('tanggal_pelaksanaan')
            ->orderByDesc('id_pemeliharaan')
            ->paginate(10, ['*'], 'halaman_pemeliharaan')
            ->withQueryString()
            ->through(fn (PemeliharaanAset $p) => $this->formatItemPemeliharaanSelesai($p));

        return Inertia::render('Teknisi/RiwayatIndex', [
            'daftarRiwayat' => $daftarRiwayat,
            'daftarRiwayatPemeliharaan' => $daftarRiwayatPemeliharaan,
            'tabAktif' => $tabAktif,
            'filters' => [
                'q' => $request->q ?? '',
                'tab' => $tabAktif,
            ],
        ]);
    }

    /**
     * Halaman Tindak Lanjut Kasi Aset atas hasil pemeriksaan teknisi (/kasi-aset/tindak-lanjut-teknisi).
     */
    public function tindakLanjutKasiIndex(Request $request): Response
    {
        $tab = $request->query('tab', 'tindak_lanjut');
        if (! in_array($tab, ['tindak_lanjut', 'tidak_dapat_diperbaiki', 'evaluasi_hasil', 'riwayat'], true)) {
            $tab = 'tindak_lanjut';
        }

        $keyword = trim((string) ($request->q ?? ''));

        // Ambil item perbaikan & pemeliharaan yang membutuhkan tindak lanjut / keputusan / evaluasi / riwayat
        $queryPrb = ItemPerbaikan::query()
            ->with([
                'aset.kategori',
                'pengajuan.pemohon.unit',
                'teknisi',
                'vendor',
                'evaluasiVendor.penawaran.vendor',
                'evaluasiVendor.vendorTerpilih',
                'evaluasiVendor.evaluasiHasil.evaluator',
                'kebutuhanBarang.vendor',
                'kebutuhanBarang.teknisi',
                'kebutuhanBarang.kasiPenyetuju',
                'kebutuhanBarang.riwayat.pengguna',
            ]);
        $queryPmh = PemeliharaanAset::query()
            ->with([
                'aset.kategori',
                'pelaksana',
                'vendor',
                'evaluasiVendor.penawaran.vendor',
                'evaluasiVendor.vendorTerpilih',
                'evaluasiVendor.evaluasiHasil.evaluator',
                'kebutuhanBarang.vendor',
                'kebutuhanBarang.teknisi',
                'kebutuhanBarang.kasiPenyetuju',
                'kebutuhanBarang.riwayat.pengguna',
            ]);

        if ($tab === 'tindak_lanjut') {
            $queryPrb->where(function ($q) {
                $q->where('status_perbaikan', StatusPekerjaanTeknisi::STATUS_MENUNGGU_TINDAK_LANJUT_KASI)
                    ->orWhereHas('kebutuhanBarang', fn ($qk) => $qk->whereIn('status_pengadaan', KebutuhanBarangPerbaikan::STATUS_MENGHALANGI_SELESAI));
            });
            $queryPmh->where(function ($q) {
                $q->where('status', StatusPekerjaanTeknisi::STATUS_MENUNGGU_TINDAK_LANJUT_KASI)
                    ->orWhereHas('kebutuhanBarang', fn ($qk) => $qk->whereIn('status_pengadaan', KebutuhanBarangPerbaikan::STATUS_MENGHALANGI_SELESAI));
            });
        } elseif ($tab === 'tidak_dapat_diperbaiki') {
            $queryPrb->where('status_perbaikan', StatusPekerjaanTeknisi::STATUS_MENUNGGU_KEPUTUSAN_KASI);
            $queryPmh->where('status', StatusPekerjaanTeknisi::STATUS_MENUNGGU_KEPUTUSAN_KASI);
        } elseif ($tab === 'evaluasi_hasil') {
            $queryPrb->where('status_perbaikan', StatusPekerjaanTeknisi::STATUS_SELESAI)
                ->whereHas('evaluasiVendor', fn ($qe) => $qe->where('status_evaluasi', 'vendor_ditetapkan'));
            $queryPmh->where('status', StatusPekerjaanTeknisi::STATUS_SELESAI)
                ->whereHas('evaluasiVendor', fn ($qe) => $qe->where('status_evaluasi', 'vendor_ditetapkan'));
        } else {
            $queryPrb->where(function ($q) {
                $q->whereIn('status_perbaikan', [
                    StatusPekerjaanTeknisi::STATUS_SELESAI,
                    StatusPekerjaanTeknisi::STATUS_TIDAK_DAPAT_DIPERBAIKI,
                    StatusPekerjaanTeknisi::STATUS_DIBATALKAN,
                ])
                    ->orWhereNotNull('catatan_kasi')
                    ->orWhereHas('evaluasiVendor');
            });
            $queryPmh->where(function ($q) {
                $q->whereIn('status', [StatusPekerjaanTeknisi::STATUS_SELESAI, StatusPekerjaanTeknisi::STATUS_DIBATALKAN])
                    ->orWhereNotNull('catatan_kasi')
                    ->orWhereHas('evaluasiVendor');
            });
        }

        if ($keyword !== '') {
            $like = '%' . $keyword . '%';
            $queryPrb->where(function ($q) use ($like) {
                $q->whereHas('pengajuan', fn ($qp) => $qp->where('nomor_pengajuan', 'like', $like))
                    ->orWhereHas('aset', fn ($qa) => $qa->where('nama_barang', 'like', $like)->orWhere('kode_aset', 'like', $like))
                    ->orWhereHas('teknisi', fn ($qt) => $qt->where('nama_lengkap', 'like', $like));
            });
            $queryPmh->where(function ($q) use ($like) {
                $q->where('jenis_pemeliharaan', 'like', $like)
                    ->orWhereHas('aset', fn ($qa) => $qa->where('nama_barang', 'like', $like)->orWhere('kode_aset', 'like', $like))
                    ->orWhereHas('pelaksana', fn ($qp) => $qp->where('nama_lengkap', 'like', $like));
            });
        }

        $perbaikanItems = $queryPrb->orderByDesc('id_item_perbaikan')->limit(50)->get()->map(function (ItemPerbaikan $it) {
            $meta = StatusPekerjaanTeknisi::metaStatus($it->status_perbaikan);

            return [
                'kunci' => "prb-{$it->id_item_perbaikan}",
                'tipe' => 'perbaikan',
                'id_entitas' => $it->id_item_perbaikan,
                'referensi' => $it->pengajuan?->nomor_pengajuan ?? "PRB-#{$it->id_item_perbaikan}",
                'kegiatan' => $it->deskripsi_kerusakan,
                'kode_aset' => $it->aset?->kode_aset ?? '-',
                'nama_barang' => $it->aset?->nama_barang ?? '-',
                'merek_tipe' => $it->aset?->merek_tipe ?? '-',
                'kondisi_aset' => $it->aset?->kondisi ?? '-',
                'unit_nama' => $it->pengajuan?->pemohon?->unit?->nama_unit ?? 'Fakultas',
                'teknisi_nama' => $it->teknisi?->nama_lengkap ?? '-',
                'status' => $it->status_perbaikan,
                'status_label' => $meta['label'],
                'status_nada' => $meta['nada'],
                'jenis_tindak_lanjut' => $it->jenis_tindak_lanjut,
                'jenis_tindak_lanjut_label' => StatusPekerjaanTeknisi::labelJenisTindakLanjut($it->jenis_tindak_lanjut),
                'hasil_pemeriksaan' => $it->hasil_pemeriksaan,
                'alasan_tindak_lanjut' => $it->alasan_tindak_lanjut,
                'catatan_kasi' => $it->catatan_kasi,
                'hasil_akhir' => $it->hasil_perbaikan,
                'harga_penawaran' => (float) ($it->harga_penawaran ?? 0),
                'biaya_aktual' => (float) ($it->biaya_aktual ?? 0),
                'id_vendor' => $it->id_vendor,
                'nama_vendor' => $it->vendor?->nama_vendor,
                'foto_kerusakan_url' => $it->foto_kerusakan_path ? route('perbaikan.foto', $it->id_item_perbaikan, false) : null,
                'bukti_url' => $it->bukti_pemeriksaan_path ? route('perbaikan.bukti', $it->id_item_perbaikan, false) : null,
                'tanggal_mulai' => $it->tanggal_mulai?->format('d M Y') ?? '-',
                'tanggal_selesai' => $it->tanggal_selesai?->format('d M Y, H:i') ?? '-',
                'bisa_ditindaklanjuti' => in_array($it->status_perbaikan, StatusPekerjaanTeknisi::STATUS_MENUNGGU_KASI, true),
                'evaluasi_vendor' => EvaluasiVendorController::formatEvaluasi(
                    $it->evaluasiVendor,
                    $it->status_perbaikan
                ),
                'kebutuhan_barang' => KebutuhanBarangPerbaikanController::formatDaftar($it->kebutuhanBarang),
                'sort_id' => $it->id_item_perbaikan,
            ];
        });

        $pemeliharaanItems = $queryPmh->orderByDesc('id_pemeliharaan')->limit(50)->get()->map(function (PemeliharaanAset $p) {
            $meta = StatusPekerjaanTeknisi::metaStatus($p->status);

            return [
                'kunci' => "pmh-{$p->id_pemeliharaan}",
                'tipe' => 'pemeliharaan',
                'id_entitas' => $p->id_pemeliharaan,
                'referensi' => "PMH-#{$p->id_pemeliharaan}",
                'kegiatan' => $p->jenis_pemeliharaan,
                'kode_aset' => $p->aset?->kode_aset ?? '-',
                'nama_barang' => $p->aset?->nama_barang ?? '-',
                'merek_tipe' => $p->aset?->merek_tipe ?? '-',
                'kondisi_aset' => $p->aset?->kondisi ?? '-',
                'unit_nama' => 'Jadwal Pemeliharaan Berkala',
                'teknisi_nama' => $p->pelaksana?->nama_lengkap ?? '-',
                'status' => $p->status,
                'status_label' => $meta['label'],
                'status_nada' => $meta['nada'],
                'jenis_tindak_lanjut' => $p->jenis_tindak_lanjut,
                'jenis_tindak_lanjut_label' => StatusPekerjaanTeknisi::labelJenisTindakLanjut($p->jenis_tindak_lanjut),
                'hasil_pemeriksaan' => $p->hasil_pemeriksaan,
                'alasan_tindak_lanjut' => $p->alasan_tindak_lanjut,
                'catatan_kasi' => $p->catatan_kasi,
                'hasil_akhir' => $p->uraian,
                'harga_penawaran' => (float) ($p->evaluasiVendor?->penawaranTerpilih?->harga_penawaran ?? 0),
                'biaya_aktual' => (float) ($p->biaya ?? 0),
                'id_vendor' => $p->id_vendor,
                'nama_vendor' => $p->vendor?->nama_vendor,
                'foto_kerusakan_url' => null,
                'bukti_url' => $p->bukti_pemeriksaan_path ? route('pemeliharaan.bukti', $p->id_pemeliharaan, false) : null,
                'tanggal_mulai' => $p->tanggal_jadwal?->format('d M Y') ?? '-',
                'tanggal_selesai' => $p->tanggal_pelaksanaan?->format('d M Y') ?? '-',
                'bisa_ditindaklanjuti' => in_array($p->status, StatusPekerjaanTeknisi::STATUS_MENUNGGU_KASI, true),
                'evaluasi_vendor' => EvaluasiVendorController::formatEvaluasi(
                    $p->evaluasiVendor,
                    $p->status
                ),
                'kebutuhan_barang' => KebutuhanBarangPerbaikanController::formatDaftar($p->kebutuhanBarang),
                'sort_id' => $p->id_pemeliharaan,
            ];
        });

        $daftarGabungan = $perbaikanItems->concat($pemeliharaanItems)->values();

        $statistik = [
            'tindak_lanjut' => ItemPerbaikan::where('status_perbaikan', StatusPekerjaanTeknisi::STATUS_MENUNGGU_TINDAK_LANJUT_KASI)->count()
                + PemeliharaanAset::where('status', StatusPekerjaanTeknisi::STATUS_MENUNGGU_TINDAK_LANJUT_KASI)->count(),
            'tidak_dapat_diperbaiki' => ItemPerbaikan::where('status_perbaikan', StatusPekerjaanTeknisi::STATUS_MENUNGGU_KEPUTUSAN_KASI)->count()
                + PemeliharaanAset::where('status', StatusPekerjaanTeknisi::STATUS_MENUNGGU_KEPUTUSAN_KASI)->count(),
            'evaluasi_hasil' => ItemPerbaikan::where('status_perbaikan', StatusPekerjaanTeknisi::STATUS_SELESAI)
                ->whereHas('evaluasiVendor', fn ($qe) => $qe->where('status_evaluasi', 'vendor_ditetapkan'))
                ->count()
                + PemeliharaanAset::where('status', StatusPekerjaanTeknisi::STATUS_SELESAI)
                    ->whereHas('evaluasiVendor', fn ($qe) => $qe->where('status_evaluasi', 'vendor_ditetapkan'))
                    ->count(),
        ];

        $daftarVendor = Vendor::query()
            ->orderBy('nama_vendor')
            ->get(['id_vendor', 'nama_vendor', 'kontak', 'alamat']);

        return Inertia::render('KasiAset/TindakLanjutTeknisi', [
            'daftarPekerjaan' => $daftarGabungan,
            'daftarVendor' => $daftarVendor,
            'riwayatVendor' => EvaluasiVendorController::ambilRiwayatVendorReferensi(),
            'statistik' => $statistik,
            'tabAktif' => $tab,
            'filters' => [
                'q' => $keyword,
                'tab' => $tab,
            ],
        ]);
    }

    /**
     * Kasi Aset menindaklanjuti hasil pemeriksaan teknisi untuk item perbaikan.
     */
    public function prosesTindakLanjutKasiPerbaikan(Request $request, ItemPerbaikan $itemPerbaikan): RedirectResponse
    {
        if (! in_array($itemPerbaikan->status_perbaikan, StatusPekerjaanTeknisi::STATUS_MENUNGGU_KASI, true)) {
            abort(422, 'Item perbaikan ini tidak sedang menunggu tindak lanjut atau keputusan Kasi Aset.');
        }

        $validated = $request->validate([
            'keputusan' => ['required', 'in:lanjutkan_teknisi,selesai,tidak_dapat_diperbaiki,batalkan'],
            'catatan_kasi' => ['required', 'string', 'max:1500'],
            'hasil_perbaikan' => ['nullable', 'string', 'max:1500'],
            'biaya_aktual' => ['nullable', 'numeric', 'min:0'],
            'kondisi_akhir' => ['nullable', 'in:baik,kurang_baik,rusak_berat'],
        ], [
            'keputusan.required' => 'Pilih keputusan tindak lanjut Kasi Aset.',
            'keputusan.in' => 'Keputusan tindak lanjut tidak valid.',
            'catatan_kasi.required' => 'Catatan tindak lanjut Kasi Aset wajib diisi.',
        ]);

        $keputusan = $validated['keputusan'];

        if (in_array($keputusan, ['lanjutkan_teknisi', 'selesai'], true)) {
            if (
                $itemPerbaikan->jenis_tindak_lanjut === StatusPekerjaanTeknisi::TINDAK_BUTUH_VENDOR
                && empty($itemPerbaikan->id_vendor)
            ) {
                return back()->withErrors([
                    'keputusan' => 'Vendor perbaikan belum ditetapkan. Silakan tetapkan vendor melalui Evaluasi Vendor terlebih dahulu sebelum melanjutkan atau menyelesaikan pekerjaan.',
                ]);
            }

            if ($itemPerbaikan->kebutuhanBarang()
                ->whereIn('status_pengadaan', \App\Models\KebutuhanBarangPerbaikan::STATUS_MENGHALANGI_SELESAI)
                ->exists()) {
                return back()->withErrors([
                    'keputusan' => 'Masih terdapat pengajuan kebutuhan barang tambahan yang belum selesai diproses. Selesaikan kebutuhan barang tersebut terlebih dahulu.',
                ]);
            }
        }

        $user = $request->user();

        DB::transaction(function () use ($itemPerbaikan, $validated, $user) {
            $keputusan = $validated['keputusan'];
            $itemPerbaikan->loadMissing(['aset', 'pengajuan']);
            $statusSebelum = (string) $itemPerbaikan->status_perbaikan;

            $adaTiketLainAktif = ItemPerbaikan::query()
                ->where('id_aset', $itemPerbaikan->id_aset)
                ->where('id_item_perbaikan', '!=', $itemPerbaikan->id_item_perbaikan)
                ->whereIn('status_perbaikan', StatusPekerjaanTeknisi::STATUS_PERBAIKAN_AKTIF)
                ->exists();

            if ($keputusan === 'lanjutkan_teknisi') {
                $itemPerbaikan->update([
                    'status_perbaikan' => StatusPekerjaanTeknisi::STATUS_DALAM_PERBAIKAN,
                    'catatan_kasi' => $validated['catatan_kasi'],
                ]);

                $catatan = "Tindak lanjut Kasi Aset ({$user->nama_lengkap}) untuk {$itemPerbaikan->aset?->nama_barang}: pekerjaan dilanjutkan teknisi. Catatan: {$validated['catatan_kasi']}";
            } elseif ($keputusan === 'selesai') {
                $kondisiAkhir = $validated['kondisi_akhir'] ?? 'baik';
                $hasilAkhir = $validated['hasil_perbaikan'] ?: $validated['catatan_kasi'];

                $itemPerbaikan->update([
                    'status_perbaikan' => StatusPekerjaanTeknisi::STATUS_SELESAI,
                    'catatan_kasi' => $validated['catatan_kasi'],
                    'hasil_perbaikan' => $hasilAkhir,
                    'biaya_aktual' => $validated['biaya_aktual'] ?? $itemPerbaikan->biaya_aktual,
                    'tanggal_selesai' => now(),
                ]);

                $updateAset = ['kondisi' => $kondisiAkhir];
                if (! $adaTiketLainAktif) {
                    $updateAset['status_aset'] = 'aktif';
                }
                $itemPerbaikan->aset()->update($updateAset);

                $catatan = "Tindak lanjut Kasi Aset ({$user->nama_lengkap}) selesai untuk {$itemPerbaikan->aset?->nama_barang}. Catatan: {$validated['catatan_kasi']}";
            } elseif ($keputusan === 'tidak_dapat_diperbaiki') {
                $itemPerbaikan->update([
                    'status_perbaikan' => StatusPekerjaanTeknisi::STATUS_TIDAK_DAPAT_DIPERBAIKI,
                    'catatan_kasi' => $validated['catatan_kasi'],
                    'tanggal_selesai' => now(),
                ]);

                $updateAset = ['kondisi' => 'rusak_berat'];
                if (! $adaTiketLainAktif) {
                    $updateAset['status_aset'] = 'aktif';
                }
                $itemPerbaikan->aset()->update($updateAset);

                $catatan = "Keputusan Kasi Aset ({$user->nama_lengkap}): {$itemPerbaikan->aset?->nama_barang} ditetapkan tidak dapat diperbaiki. Catatan: {$validated['catatan_kasi']}";
            } else {
                $itemPerbaikan->update([
                    'status_perbaikan' => StatusPekerjaanTeknisi::STATUS_DIBATALKAN,
                    'catatan_kasi' => $validated['catatan_kasi'],
                    'tanggal_selesai' => now(),
                ]);

                if (! $adaTiketLainAktif) {
                    $updateAset = ['status_aset' => 'aktif'];
                    if ($itemPerbaikan->jenis_tindak_lanjut === StatusPekerjaanTeknisi::TINDAK_TIDAK_DAPAT_DIPERBAIKI) {
                        $updateAset['kondisi'] = 'rusak_berat';
                    }
                    $itemPerbaikan->aset()->update($updateAset);
                }

                $catatan = "Keputusan Kasi Aset ({$user->nama_lengkap}): perbaikan {$itemPerbaikan->aset?->nama_barang} dibatalkan. Catatan: {$validated['catatan_kasi']}";
            }

            if ($itemPerbaikan->pengajuan) {
                $this->sinkronStatusPengajuanPerbaikan($itemPerbaikan->pengajuan, $itemPerbaikan, $user, $catatan);
            }

            ActivityLogger::record(
                'tindak_lanjut_kasi_perbaikan',
                'item_perbaikan',
                $itemPerbaikan->id_item_perbaikan,
                $catatan,
                $user->id_pengguna
            );
        });

        return back()->with('status', 'Keputusan tindak lanjut Kasi Aset pada item perbaikan berhasil disimpan.');
    }

    /**
     * Kasi Aset menindaklanjuti hasil pemeriksaan teknisi untuk jadwal pemeliharaan.
     */
    public function prosesTindakLanjutKasiPemeliharaan(Request $request, PemeliharaanAset $pemeliharaan): RedirectResponse
    {
        if (! in_array($pemeliharaan->status, StatusPekerjaanTeknisi::STATUS_MENUNGGU_KASI, true)) {
            abort(422, 'Jadwal pemeliharaan ini tidak sedang menunggu tindak lanjut atau keputusan Kasi Aset.');
        }

        $validated = $request->validate([
            'keputusan' => ['required', 'in:lanjutkan_teknisi,selesai,batalkan'],
            'catatan_kasi' => ['required', 'string', 'max:1500'],
            'uraian' => ['nullable', 'string', 'max:1500'],
            'biaya' => ['nullable', 'numeric', 'min:0'],
        ], [
            'keputusan.required' => 'Pilih keputusan tindak lanjut Kasi Aset.',
            'keputusan.in' => 'Keputusan tindak lanjut tidak valid.',
            'catatan_kasi.required' => 'Catatan tindak lanjut Kasi Aset wajib diisi.',
        ]);

        $keputusan = $validated['keputusan'];

        if (in_array($keputusan, ['lanjutkan_teknisi', 'selesai'], true)) {
            if (
                $pemeliharaan->jenis_tindak_lanjut === StatusPekerjaanTeknisi::TINDAK_BUTUH_VENDOR
                && empty($pemeliharaan->id_vendor)
            ) {
                return back()->withErrors([
                    'keputusan' => 'Vendor pemeliharaan belum ditetapkan. Silakan tetapkan vendor melalui Evaluasi Vendor terlebih dahulu sebelum melanjutkan atau menyelesaikan pekerjaan.',
                ]);
            }

            if ($pemeliharaan->kebutuhanBarang()
                ->whereIn('status_pengadaan', \App\Models\KebutuhanBarangPerbaikan::STATUS_MENGHALANGI_SELESAI)
                ->exists()) {
                return back()->withErrors([
                    'keputusan' => 'Masih terdapat pengajuan kebutuhan barang tambahan yang belum selesai diproses. Selesaikan kebutuhan barang tersebut terlebih dahulu.',
                ]);
            }
        }

        $user = $request->user();

        DB::transaction(function () use ($pemeliharaan, $validated, $user) {
            $keputusan = $validated['keputusan'];
            $statusSebelum = (string) $pemeliharaan->status;

            if ($keputusan === 'lanjutkan_teknisi') {
                $pemeliharaan->update([
                    'status' => StatusPekerjaanTeknisi::STATUS_DALAM_PROSES,
                    'catatan_kasi' => $validated['catatan_kasi'],
                ]);
            } elseif ($keputusan === 'selesai') {
                $pemeliharaan->update([
                    'status' => StatusPekerjaanTeknisi::STATUS_SELESAI,
                    'catatan_kasi' => $validated['catatan_kasi'],
                    'uraian' => $validated['uraian'] ?: ($pemeliharaan->uraian ?: $validated['catatan_kasi']),
                    'biaya' => $validated['biaya'] ?? $pemeliharaan->biaya,
                    'tanggal_pelaksanaan' => $pemeliharaan->tanggal_pelaksanaan ?? now(),
                ]);
            } else {
                $pemeliharaan->update([
                    'status' => StatusPekerjaanTeknisi::STATUS_DIBATALKAN,
                    'catatan_kasi' => $validated['catatan_kasi'],
                ]);
            }

            ActivityLogger::record(
                'tindak_lanjut_kasi_pemeliharaan',
                'pemeliharaan_aset',
                $pemeliharaan->id_pemeliharaan,
                "Tindak lanjut Kasi Aset ({$user->nama_lengkap}) pada pemeliharaan #{$pemeliharaan->id_pemeliharaan}: {$keputusan}",
                $user->id_pengguna
            );
        });

        return back()->with('status', 'Keputusan tindak lanjut Kasi Aset pada jadwal pemeliharaan berhasil disimpan.');
    }

    /**
     * Sajikan file bukti pemeriksaan/kebutuhan item perbaikan secara terotorisasi.
     */
    public function lihatBuktiPerbaikan(Request $request, ItemPerbaikan $itemPerbaikan): BinaryFileResponse|StreamedResponse
    {
        $user = $request->user();
        $itemPerbaikan->loadMissing('pengajuan');
        $pengajuan = $itemPerbaikan->pengajuan;

        $pengajuanController = app(PengajuanController::class);
        $berhak = (int) $itemPerbaikan->id_teknisi === (int) $user->id_pengguna
            || $user->hasAnyRole('operator', 'kasi-aset', 'kepala-kantor', 'pimpinan', 'pimpinan1', 'pimpinan2')
            || ($pengajuan && (int) $pengajuan->id_pemohon === (int) $user->id_pengguna)
            || ($pengajuan && $user->hasRole('pegawai') && $pengajuan->riwayatStatus()->where('id_pengguna', $user->id_pengguna)->exists())
            || ($pengajuan && $user->hasRole('pemohon') && $pengajuanController->bolehAksesUnitPemohon($user, $pengajuan));

        if (! $berhak) {
            abort(403, 'Anda tidak memiliki hak akses untuk membuka bukti pemeriksaan ini.');
        }

        return $this->kirimBerkasInline($itemPerbaikan->bukti_pemeriksaan_path, 'Berkas bukti pemeriksaan tidak ditemukan.');
    }

    /**
     * Sajikan file bukti pemeriksaan/kebutuhan jadwal pemeliharaan secara terotorisasi.
     */
    public function lihatBuktiPemeliharaan(Request $request, PemeliharaanAset $pemeliharaan): BinaryFileResponse|StreamedResponse
    {
        $user = $request->user();

        $berhak = (int) $pemeliharaan->id_pelaksana === (int) $user->id_pengguna
            || $user->hasAnyRole('operator', 'kasi-aset', 'kepala-kantor', 'pimpinan', 'pimpinan1', 'pimpinan2');

        if (! $berhak) {
            abort(403, 'Anda tidak memiliki hak akses untuk membuka bukti pemeriksaan pemeliharaan ini.');
        }

        return $this->kirimBerkasInline($pemeliharaan->bukti_pemeriksaan_path, 'Berkas bukti pemeriksaan pemeliharaan tidak ditemukan.');
    }

    private function kirimBerkasInline(?string $path, string $pesanKosong): BinaryFileResponse|StreamedResponse
    {
        $disk = Storage::disk('public');
        if (! $path || ! $disk->exists($path)) {
            abort(404, $pesanKosong);
        }

        $mimeType = $disk->mimeType($path) ?: 'application/octet-stream';
        $namaFile = basename($path);

        return $disk->response($path, $namaFile, [
            'Content-Type' => $mimeType,
        ], 'inline');
    }

    private function resolveAksiPerbaikan(Request $request): string
    {
        if ($request->filled('aksi')) {
            return (string) $request->input('aksi');
        }

        return match ((string) $request->input('status_perbaikan')) {
            'selesai' => 'selesai',
            'dalam_pemeriksaan' => 'mulai_pemeriksaan',
            'dalam_pengerjaan', 'dalam_perbaikan' => StatusPekerjaanTeknisi::TINDAK_KERJAKAN_SENDIRI,
            'dibatalkan' => 'dibatalkan',
            default => (string) $request->input('status_perbaikan'),
        };
    }

    private function resolveAksiPemeliharaan(Request $request): string
    {
        if ($request->filled('aksi')) {
            return (string) $request->input('aksi');
        }

        return match ((string) $request->input('status')) {
            'selesai' => 'selesai',
            'dalam_pemeriksaan' => 'mulai_pemeriksaan',
            'dalam_pengerjaan', 'dalam_proses' => StatusPekerjaanTeknisi::TINDAK_KERJAKAN_SENDIRI,
            'dibatalkan' => 'dibatalkan',
            default => (string) $request->input('status'),
        };
    }

    /**
     * Validasi input aksi teknisi untuk perbaikan & pemeliharaan secara seragam.
     *
     * @return array<string, mixed>
     */
    private function validasiAksiTeknisi(
        Request $request,
        string $aksi,
        bool $isPerbaikan,
        ?string $existingBuktiPath = null
    ): array {
        $aksiValid = [
            'mulai_pemeriksaan',
            StatusPekerjaanTeknisi::TINDAK_KERJAKAN_SENDIRI,
            'lanjutkan_vendor',
            StatusPekerjaanTeknisi::TINDAK_BUTUH_VENDOR,
            StatusPekerjaanTeknisi::TINDAK_BUTUH_PENGADAAN,
            StatusPekerjaanTeknisi::TINDAK_TIDAK_DAPAT_DIPERBAIKI,
            'selesai',
            'dibatalkan',
        ];

        $request->merge(['_aksi_resolved' => $aksi]);

        $perluKeteranganAlasan = in_array($aksi, [
            StatusPekerjaanTeknisi::TINDAK_BUTUH_VENDOR,
            StatusPekerjaanTeknisi::TINDAK_BUTUH_PENGADAAN,
            StatusPekerjaanTeknisi::TINDAK_TIDAK_DAPAT_DIPERBAIKI,
            'dibatalkan',
        ], true);

        $perluBukti = in_array($aksi, [
            StatusPekerjaanTeknisi::TINDAK_BUTUH_VENDOR,
            StatusPekerjaanTeknisi::TINDAK_BUTUH_PENGADAAN,
        ], true) && empty($existingBuktiPath);

        $rules = [
            '_aksi_resolved' => ['required', Rule::in($aksiValid)],
            'hasil_pemeriksaan' => ['nullable', 'string', 'max:1500'],
            'alasan_tindak_lanjut' => [$perluKeteranganAlasan ? 'required' : 'nullable', 'string', 'max:1500'],
            'bukti_pemeriksaan' => [
                $perluBukti ? 'required' : 'nullable',
                'file',
                'mimes:jpeg,jpg,png,webp,pdf',
                'max:5120',
            ],
        ];

        if ($isPerbaikan) {
            $rules['hasil_perbaikan'] = [$aksi === 'selesai' ? 'required' : 'nullable', 'string', 'max:1500'];
            $rules['biaya_aktual'] = ['nullable', 'numeric', 'min:0'];
            $rules['kondisi_akhir'] = ['nullable', 'in:baik,kurang_baik,rusak_berat'];
        } else {
            $rules['tanggal_pelaksanaan'] = [$aksi === 'selesai' ? 'required' : 'nullable', 'date'];
            $rules['uraian'] = [$aksi === 'selesai' ? 'required' : 'nullable', 'string', 'max:1500'];
            $rules['biaya'] = ['nullable', 'numeric', 'min:0'];
        }

        return $request->validate($rules, [
            '_aksi_resolved.in' => 'Jenis tindakan atau status pekerjaan tidak valid.',
            'alasan_tindak_lanjut.required' => match ($aksi) {
                StatusPekerjaanTeknisi::TINDAK_BUTUH_VENDOR => 'Keterangan kebutuhan bantuan vendor wajib diisi.',
                StatusPekerjaanTeknisi::TINDAK_BUTUH_PENGADAAN => 'Keterangan kebutuhan pengadaan barang / suku cadang wajib diisi.',
                StatusPekerjaanTeknisi::TINDAK_TIDAK_DAPAT_DIPERBAIKI => 'Alasan aset tidak dapat diperbaiki wajib diisi.',
                'dibatalkan' => 'Alasan pembatalan pekerjaan wajib diisi.',
                default => 'Keterangan tindak lanjut wajib diisi.',
            },
            'bukti_pemeriksaan.required' => 'Foto bon atau bukti dokumen kebutuhan wajib diunggah untuk tindak lanjut ke Kasi Aset.',
            'bukti_pemeriksaan.mimes' => 'Format bukti harus berupa JPG, JPEG, PNG, WEBP, atau PDF.',
            'bukti_pemeriksaan.max' => 'Ukuran file bukti maksimal 5 MB.',
            'hasil_perbaikan.required' => 'Tindakan hasil perbaikan wajib diisi saat menyelesaikan pekerjaan.',
            'kondisi_akhir.in' => 'Kondisi akhir aset tidak valid.',
            'tanggal_pelaksanaan.required' => 'Tanggal pelaksanaan wajib diisi saat menyelesaikan pemeliharaan.',
            'tanggal_pelaksanaan.date' => 'Format tanggal pelaksanaan tidak valid.',
            'uraian.required' => 'Uraian pekerjaan pemeliharaan wajib diisi saat menyelesaikan pekerjaan.',
            'biaya.numeric' => 'Biaya harus berupa angka.',
            'biaya.min' => 'Biaya tidak boleh bernilai negatif.',
            'biaya_aktual.numeric' => 'Biaya aktual harus berupa angka.',
            'biaya_aktual.min' => 'Biaya aktual tidak boleh bernilai negatif.',
        ]);
    }

    private function statusDariAksi(string $aksi, bool $isPerbaikan = true): string
    {
        return match ($aksi) {
            'mulai_pemeriksaan' => StatusPekerjaanTeknisi::STATUS_DALAM_PEMERIKSAAN,
            StatusPekerjaanTeknisi::TINDAK_KERJAKAN_SENDIRI => $isPerbaikan
                ? StatusPekerjaanTeknisi::STATUS_DALAM_PERBAIKAN
                : StatusPekerjaanTeknisi::STATUS_DALAM_PROSES,
            'lanjutkan_vendor' => $isPerbaikan
                ? StatusPekerjaanTeknisi::STATUS_DALAM_PERBAIKAN
                : StatusPekerjaanTeknisi::STATUS_DALAM_PROSES,
            StatusPekerjaanTeknisi::TINDAK_BUTUH_VENDOR,
            StatusPekerjaanTeknisi::TINDAK_BUTUH_PENGADAAN => StatusPekerjaanTeknisi::STATUS_MENUNGGU_TINDAK_LANJUT_KASI,
            StatusPekerjaanTeknisi::TINDAK_TIDAK_DAPAT_DIPERBAIKI => StatusPekerjaanTeknisi::STATUS_MENUNGGU_KEPUTUSAN_KASI,
            'selesai' => StatusPekerjaanTeknisi::STATUS_SELESAI,
            'dibatalkan' => StatusPekerjaanTeknisi::STATUS_DIBATALKAN,
            default => $isPerbaikan ? StatusPekerjaanTeknisi::STATUS_DALAM_PERBAIKAN : StatusPekerjaanTeknisi::STATUS_DALAM_PROSES,
        };
    }

    private function jenisTindakLanjutDariAksi(string $aksi): ?string
    {
        return match ($aksi) {
            StatusPekerjaanTeknisi::TINDAK_KERJAKAN_SENDIRI,
            StatusPekerjaanTeknisi::TINDAK_BUTUH_VENDOR,
            StatusPekerjaanTeknisi::TINDAK_BUTUH_PENGADAAN,
            StatusPekerjaanTeknisi::TINDAK_TIDAK_DAPAT_DIPERBAIKI => $aksi,
            default => null,
        };
    }

    private function pesanSuksesAksi(string $aksi, string $konteks): string
    {
        return match ($aksi) {
            'mulai_pemeriksaan' => "Pemeriksaan {$konteks} aset dimulai.",
            'lanjutkan_vendor' => 'Progres pengerjaan perbaikan bersama vendor berhasil disimpan.',
            StatusPekerjaanTeknisi::TINDAK_KERJAKAN_SENDIRI => "Progres pengerjaan {$konteks} oleh teknisi berhasil disimpan.",
            StatusPekerjaanTeknisi::TINDAK_BUTUH_VENDOR => 'Laporan kebutuhan bantuan vendor dan bukti pendukung telah dikirim ke Kasi Aset.',
            StatusPekerjaanTeknisi::TINDAK_BUTUH_PENGADAAN => 'Laporan kebutuhan pengadaan barang/suku cadang dan bukti pendukung telah dikirim ke Kasi Aset.',
            StatusPekerjaanTeknisi::TINDAK_TIDAK_DAPAT_DIPERBAIKI => 'Laporan aset tidak dapat diperbaiki beserta alasannya telah diteruskan ke Kasi Aset.',
            'selesai' => ucfirst($konteks) . ' berhasil diselesaikan secara langsung.',
            'dibatalkan' => 'Pekerjaan berhasil dibatalkan dengan alasan tercatat.',
            default => 'Pembaruan pekerjaan berhasil disimpan.',
        };
    }

    private function susunCatatanRiwayatPerbaikan(ItemPerbaikan $item, User $user, string $aksi, array $validated): string
    {
        $asetNama = $item->aset?->nama_barang ?? 'aset';

        return match ($aksi) {
            'mulai_pemeriksaan' => "Teknisi ({$user->nama_lengkap}) memulai pemeriksaan fisik {$asetNama}.",
            'lanjutkan_vendor' => "Teknisi ({$user->nama_lengkap}) melanjutkan perbaikan {$asetNama} bersama vendor.",
            StatusPekerjaanTeknisi::TINDAK_KERJAKAN_SENDIRI => "Teknisi ({$user->nama_lengkap}) mengerjakan perbaikan {$asetNama} secara internal. Hasil pemeriksaan: " . ($validated['hasil_pemeriksaan'] ?? '-'),
            StatusPekerjaanTeknisi::TINDAK_BUTUH_VENDOR => "Teknisi ({$user->nama_lengkap}) melaporkan {$asetNama} membutuhkan bantuan vendor (menunggu tindak lanjut Kasi Aset). Keterangan: {$validated['alasan_tindak_lanjut']}",
            StatusPekerjaanTeknisi::TINDAK_BUTUH_PENGADAAN => "Teknisi ({$user->nama_lengkap}) melaporkan {$asetNama} membutuhkan pengadaan barang/suku cadang (menunggu tindak lanjut Kasi Aset). Keterangan: {$validated['alasan_tindak_lanjut']}",
            StatusPekerjaanTeknisi::TINDAK_TIDAK_DAPAT_DIPERBAIKI => "Teknisi ({$user->nama_lengkap}) menyatakan {$asetNama} tidak dapat diperbaiki (menunggu keputusan Kasi Aset). Alasan: {$validated['alasan_tindak_lanjut']}",
            'selesai' => "Perbaikan aset {$asetNama} diselesaikan oleh teknisi ({$user->nama_lengkap}). Tindakan: " . ($validated['hasil_perbaikan'] ?? '-'),
            'dibatalkan' => "Perbaikan aset {$asetNama} dibatalkan oleh teknisi ({$user->nama_lengkap}). Alasan: {$validated['alasan_tindak_lanjut']}",
            default => "Pembaruan tugas teknisi ({$user->nama_lengkap}) untuk {$asetNama}.",
        };
    }

    private function sinkronStatusPengajuanPerbaikan(Pengajuan $pengajuan, ItemPerbaikan $itemTerbaru, User $actor, string $catatan): void
    {
        $itemTerbaruAktif = ! in_array($itemTerbaru->status_perbaikan, StatusPekerjaanTeknisi::STATUS_PERBAIKAN_TERMINAL, true);
        $masihAdaAktifLainnya = $pengajuan->itemPerbaikan()
            ->where('id_item_perbaikan', '!=', $itemTerbaru->id_item_perbaikan)
            ->whereNotIn('status_perbaikan', StatusPekerjaanTeknisi::STATUS_PERBAIKAN_TERMINAL)
            ->exists();

        if ($itemTerbaruAktif || $masihAdaAktifLainnya) {
            $statusBaru = 'diproses';
        } else {
            $adaYangSelesai = $itemTerbaru->status_perbaikan === StatusPekerjaanTeknisi::STATUS_SELESAI
                || $pengajuan->itemPerbaikan()
                    ->where('id_item_perbaikan', '!=', $itemTerbaru->id_item_perbaikan)
                    ->where('status_perbaikan', StatusPekerjaanTeknisi::STATUS_SELESAI)
                    ->exists();

            $statusBaru = $adaYangSelesai ? 'selesai' : 'ditolak';
        }

        $pengajuan->update(['status' => $statusBaru]);

        RiwayatStatusPengajuan::query()->create([
            'id_pengajuan' => $pengajuan->id_pengajuan,
            'id_pengguna' => $actor->id_pengguna,
            'status_baru' => $statusBaru,
            'catatan' => $catatan,
            'waktu' => now(),
        ]);
    }

    /**
     * Helper pemformat data tugas perbaikan.
     */
    private function formatItemTugas(ItemPerbaikan $item): array
    {
        $metaStatus = StatusPekerjaanTeknisi::metaStatus($item->status_perbaikan);

        return [
            'id_item_perbaikan' => $item->id_item_perbaikan,
            'id_pengajuan' => $item->id_pengajuan,
            'nomor_pengajuan' => $item->pengajuan?->nomor_pengajuan ?? '-',
            'tanggal_mulai' => $item->tanggal_mulai?->format('d M Y') ?? ($item->pengajuan?->tanggal_pengajuan?->format('d M Y') ?? '-'),
            'tanggal_selesai' => $item->tanggal_selesai?->format('d M Y, H:i') ?? '-',
            'pemohon_nama' => $item->pengajuan?->pemohon?->nama_lengkap ?? '-',
            'unit_nama' => $item->pengajuan?->pemohon?->unit?->nama_unit ?? '-',
            'kode_aset' => $item->aset?->kode_aset ?? '-',
            'nama_barang' => $item->aset?->nama_barang ?? '-',
            'merek_tipe' => $item->aset?->merek_tipe ?? '-',
            'kondisi_aset' => $item->aset?->kondisi ?? '-',
            'deskripsi_kerusakan' => $item->deskripsi_kerusakan,
            'foto_url' => $item->foto_kerusakan_path ? route('perbaikan.foto', $item->id_item_perbaikan, false) : null,
            'bukti_url' => $item->bukti_pemeriksaan_path ? route('perbaikan.bukti', $item->id_item_perbaikan, false) : null,
            'estimasi_biaya' => (float) ($item->estimasi_biaya ?? 0),
            'harga_penawaran' => (float) ($item->harga_penawaran ?? 0),
            'biaya_aktual' => (float) ($item->biaya_aktual ?? 0),
            'perlu_vendor' => (bool) $item->perlu_vendor,
            'id_vendor' => $item->id_vendor,
            'nama_vendor' => $item->vendor?->nama_vendor,
            'hasil_pemeriksaan' => $item->hasil_pemeriksaan,
            'jenis_tindak_lanjut' => $item->jenis_tindak_lanjut,
            'jenis_tindak_lanjut_label' => StatusPekerjaanTeknisi::labelJenisTindakLanjut($item->jenis_tindak_lanjut),
            'alasan_tindak_lanjut' => $item->alasan_tindak_lanjut,
            'catatan_kasi' => $item->catatan_kasi,
            'hasil_perbaikan' => $item->hasil_perbaikan,
            'status_perbaikan' => $item->status_perbaikan,
            'status_label' => $metaStatus['label'],
            'status_nada' => $metaStatus['nada'],
            'bisa_diproses' => in_array($item->status_perbaikan, StatusPekerjaanTeknisi::STATUS_TEKNISI_DAPAT_PROSES, true),
            'jalur_pengerjaan' => $this->resolveJalurPerbaikan($item),
            'kebutuhan_barang' => KebutuhanBarangPerbaikanController::formatDaftar($item->kebutuhanBarang),
        ];
    }

    private function resolveJalurPerbaikan(ItemPerbaikan $item): ?string
    {
        if (in_array($item->jalur_pengerjaan, ['internal', 'vendor'], true)) {
            return $item->jalur_pengerjaan;
        }

        if ($item->id_vendor !== null || $item->perlu_vendor || $item->jenis_tindak_lanjut === StatusPekerjaanTeknisi::TINDAK_BUTUH_VENDOR) {
            return 'vendor';
        }

        if (in_array($item->jenis_tindak_lanjut, [StatusPekerjaanTeknisi::TINDAK_KERJAKAN_SENDIRI, StatusPekerjaanTeknisi::TINDAK_BUTUH_PENGADAAN], true)
            || $item->status_perbaikan === StatusPekerjaanTeknisi::STATUS_DALAM_PENGERJAAN) {
            return 'internal';
        }

        return null;
    }

    private function validasiAksiSesuaiJalur(string $aksi, ?string $jalur, bool $isPerbaikan = true): ?string
    {
        if ($jalur === null) {
            $izin = [
                'mulai_pemeriksaan',
                StatusPekerjaanTeknisi::TINDAK_KERJAKAN_SENDIRI,
                StatusPekerjaanTeknisi::TINDAK_BUTUH_VENDOR,
                'dibatalkan',
            ];
            if ($isPerbaikan) {
                $izin[] = StatusPekerjaanTeknisi::TINDAK_TIDAK_DAPAT_DIPERBAIKI;
            }
            if (! in_array($aksi, $izin, true)) {
                return 'Pilih jalur pengerjaan terlebih dahulu (Kerjakan Sendiri atau Butuh Bantuan Vendor) sebelum melakukan tindakan ini.';
            }

            return null;
        }

        if ($jalur === 'internal') {
            $izin = [
                StatusPekerjaanTeknisi::TINDAK_KERJAKAN_SENDIRI,
                StatusPekerjaanTeknisi::TINDAK_BUTUH_PENGADAAN,
                'selesai',
                'dibatalkan',
            ];
            if ($isPerbaikan) {
                $izin[] = StatusPekerjaanTeknisi::TINDAK_TIDAK_DAPAT_DIPERBAIKI;
            }
            if (! in_array($aksi, $izin, true)) {
                return 'Tindakan ini tidak sesuai dengan jalur pengerjaan internal (Kerjakan Sendiri).';
            }

            return null;
        }

        if ($jalur === 'vendor') {
            if ($aksi === StatusPekerjaanTeknisi::TINDAK_BUTUH_PENGADAAN) {
                return 'Pada jalur vendor, pengadaan komponen harus diajukan melalui fitur Ajukan Kebutuhan Barang Tambahan.';
            }
            $izin = [
                'lanjutkan_vendor',
                'selesai',
                'dibatalkan',
            ];
            if ($isPerbaikan) {
                $izin[] = StatusPekerjaanTeknisi::TINDAK_TIDAK_DAPAT_DIPERBAIKI;
            }
            if (! in_array($aksi, $izin, true)) {
                return 'Tindakan ini tidak sesuai dengan jalur pengerjaan vendor yang sedang aktif.';
            }
        }

        return null;
    }

    private function resolveJalurPemeliharaan(PemeliharaanAset $p): ?string
    {
        if (in_array($p->jalur_pengerjaan, ['internal', 'vendor'], true)) {
            return $p->jalur_pengerjaan;
        }

        if ($p->id_vendor !== null || $p->jenis_tindak_lanjut === StatusPekerjaanTeknisi::TINDAK_BUTUH_VENDOR) {
            return 'vendor';
        }

        if (in_array($p->jenis_tindak_lanjut, [StatusPekerjaanTeknisi::TINDAK_KERJAKAN_SENDIRI, StatusPekerjaanTeknisi::TINDAK_BUTUH_PENGADAAN], true)
            || $p->status === StatusPekerjaanTeknisi::STATUS_DALAM_PENGERJAAN) {
            return 'internal';
        }

        return null;
    }

    /**
     * Helper pemformat data jadwal pemeliharaan aktif.
     */
    private function formatItemPemeliharaan(PemeliharaanAset $p): array
    {
        $metaStatus = StatusPekerjaanTeknisi::metaStatus($p->status);
        $belumJadwal = $p->tanggal_jadwal && now()->startOfDay()->lt($p->tanggal_jadwal->copy()->startOfDay());

        return [
            'id_pemeliharaan' => $p->id_pemeliharaan,
            'id_aset' => $p->id_aset,
            'kode_aset' => $p->aset?->kode_aset ?? '-',
            'nama_barang' => $p->aset?->nama_barang ?? '-',
            'merek_tipe' => $p->aset?->merek_tipe ?? '-',
            'kategori' => $p->aset?->kategori?->nama_kategori ?? '-',
            'kondisi' => $p->aset?->kondisi ?? '-',
            'jenis_pemeliharaan' => $p->jenis_pemeliharaan,
            'tanggal_jadwal' => $p->tanggal_jadwal?->format('d M Y') ?? '-',
            'tanggal_jadwal_raw' => $p->tanggal_jadwal?->format('Y-m-d') ?? '',
            'tanggal_pelaksanaan' => $p->tanggal_pelaksanaan?->format('d M Y') ?? '-',
            'tanggal_pelaksanaan_raw' => $p->tanggal_pelaksanaan?->format('Y-m-d') ?? '',
            'status' => $p->status,
            'status_label' => $metaStatus['label'],
            'status_nada' => $metaStatus['nada'],
            'bisa_dikerjakan' => ! $belumJadwal,
            'bisa_diproses' => in_array($p->status, StatusPekerjaanTeknisi::STATUS_TEKNISI_DAPAT_PROSES, true),
            'id_vendor' => $p->id_vendor,
            'nama_vendor' => $p->vendor?->nama_vendor,
            'hasil_pemeriksaan' => $p->hasil_pemeriksaan ?? '',
            'jenis_tindak_lanjut' => $p->jenis_tindak_lanjut,
            'jenis_tindak_lanjut_label' => StatusPekerjaanTeknisi::labelJenisTindakLanjut($p->jenis_tindak_lanjut),
            'alasan_tindak_lanjut' => $p->alasan_tindak_lanjut ?? '',
            'catatan_kasi' => $p->catatan_kasi ?? '',
            'bukti_url' => $p->bukti_pemeriksaan_path ? route('pemeliharaan.bukti', $p->id_pemeliharaan, false) : null,
            'uraian' => $p->uraian ?? '',
            'biaya' => (float) ($p->biaya ?? 0),
            'jalur_pengerjaan' => $this->resolveJalurPemeliharaan($p),
            'kebutuhan_barang' => KebutuhanBarangPerbaikanController::formatDaftar($p->kebutuhanBarang),
        ];
    }

    /**
     * Helper pemformat data riwayat pemeliharaan selesai.
     */
    private function formatItemPemeliharaanSelesai(PemeliharaanAset $p): array
    {
        $metaStatus = StatusPekerjaanTeknisi::metaStatus($p->status);

        return [
            'id_pemeliharaan' => $p->id_pemeliharaan,
            'id_aset' => $p->id_aset,
            'kode_aset' => $p->aset?->kode_aset ?? '-',
            'nama_barang' => $p->aset?->nama_barang ?? '-',
            'merek_tipe' => $p->aset?->merek_tipe ?? '-',
            'kategori' => $p->aset?->kategori?->nama_kategori ?? '-',
            'kondisi' => $p->aset?->kondisi ?? '-',
            'jenis_pemeliharaan' => $p->jenis_pemeliharaan,
            'tanggal_jadwal' => $p->tanggal_jadwal?->format('d M Y') ?? '-',
            'tanggal_pelaksanaan' => $p->tanggal_pelaksanaan?->format('d M Y') ?? '-',
            'hasil_pemeriksaan' => $p->hasil_pemeriksaan,
            'jenis_tindak_lanjut' => $p->jenis_tindak_lanjut,
            'jenis_tindak_lanjut_label' => StatusPekerjaanTeknisi::labelJenisTindakLanjut($p->jenis_tindak_lanjut),
            'alasan_tindak_lanjut' => $p->alasan_tindak_lanjut,
            'catatan_kasi' => $p->catatan_kasi,
            'bukti_url' => $p->bukti_pemeriksaan_path ? route('pemeliharaan.bukti', $p->id_pemeliharaan, false) : null,
            'uraian' => $p->uraian ?? '-',
            'biaya' => (float) ($p->biaya ?? 0),
            'id_vendor' => $p->id_vendor,
            'nama_vendor' => $p->vendor?->nama_vendor,
            'status' => $p->status,
            'status_label' => $metaStatus['label'],
            'status_nada' => $metaStatus['nada'],
            'jalur_pengerjaan' => $this->resolveJalurPemeliharaan($p),
            'kebutuhan_barang' => KebutuhanBarangPerbaikanController::formatDaftar($p->kebutuhanBarang),
        ];
    }
}
