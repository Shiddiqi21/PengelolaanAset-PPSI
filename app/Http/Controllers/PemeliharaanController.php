<?php

namespace App\Http\Controllers;

use App\Models\Aset;
use App\Models\KebutuhanBarangPerbaikan;
use App\Models\PemeliharaanAset;
use App\Models\User;
use App\Models\Vendor;
use App\Services\ActivityLogger;
use App\Support\AsetGuard;
use App\Support\PeranNama;
use App\Support\StatusPekerjaanTeknisi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PemeliharaanController extends Controller
{
    /**
     * Tampilkan jadwal dan riwayat pemeliharaan aset bagi Operator Aset (/pemeliharaan)
     */
    public function index(Request $request): Response
    {
        $tab = $request->query('tab', 'terjadwal');
        if (! in_array($tab, ['terjadwal', 'dalam_proses', 'tindak_lanjut', 'selesai', 'semua'], true)) {
            $tab = 'terjadwal';
        }

        $query = PemeliharaanAset::query()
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

        $isKasiAset = $request->user()?->hasRole('kasi-aset') ?? false;

        if ($tab === 'terjadwal') {
            $query->whereIn('status', [StatusPekerjaanTeknisi::STATUS_DITUGASKAN, 'terjadwal']);
        } elseif ($tab === 'dalam_proses') {
            $query->whereIn('status', [
                StatusPekerjaanTeknisi::STATUS_DALAM_PEMERIKSAAN,
                StatusPekerjaanTeknisi::STATUS_DALAM_PENGERJAAN,
                StatusPekerjaanTeknisi::STATUS_MENUNGGU_TINDAK_LANJUT_KASI,
                StatusPekerjaanTeknisi::STATUS_MENUNGGU_KEPUTUSAN_KASI,
                'dalam_proses',
            ]);
        } elseif ($tab === 'tindak_lanjut') {
            $query->where(function ($q) use ($isKasiAset) {
                $q->whereIn('status', StatusPekerjaanTeknisi::STATUS_MENUNGGU_KASI);
                if ($isKasiAset) {
                    $q->orWhere(function ($q2) {
                        $q2->where('status', StatusPekerjaanTeknisi::STATUS_SELESAI)
                            ->whereHas('evaluasiVendor', fn ($qe) => $qe->where('status_evaluasi', 'vendor_ditetapkan'));
                    })->orWhereHas('kebutuhanBarang', fn ($qk) => $qk->whereIn('status_pengadaan', [
                        KebutuhanBarangPerbaikan::STATUS_MENUNGGU_PERSETUJUAN,
                        KebutuhanBarangPerbaikan::STATUS_DISETUJUI,
                        KebutuhanBarangPerbaikan::STATUS_SEDANG_DIADAKAN,
                    ]));
                }
            });
        } elseif ($tab === 'selesai') {
            $query->whereIn('status', [
                StatusPekerjaanTeknisi::STATUS_SELESAI,
                StatusPekerjaanTeknisi::STATUS_DIBATALKAN,
            ]);
        }

        if ($request->filled('q')) {
            $keyword = '%' . $request->q . '%';
            $query->where(function ($q) use ($keyword) {
                $q->where('jenis_pemeliharaan', 'like', $keyword)
                    ->orWhereHas('aset', fn ($qa) => $qa->where('nama_barang', 'like', $keyword)->orWhere('kode_aset', 'like', $keyword))
                    ->orWhereHas('pelaksana', fn ($qp) => $qp->where('nama_lengkap', 'like', $keyword));
            });
        }

        $daftarPemeliharaan = $query
            ->orderBy($tab === 'selesai' ? 'tanggal_pelaksanaan' : 'tanggal_jadwal', $tab === 'selesai' ? 'desc' : 'asc')
            ->paginate(10)
            ->withQueryString()
            ->through(function (PemeliharaanAset $p) use ($isKasiAset) {
                $metaStatus = StatusPekerjaanTeknisi::metaStatus($p->status);
                $nadaStatus = $metaStatus['nada'];
                $labelStatus = $metaStatus['label'];

                $pelaksanaTeks = match (true) {
                    $p->vendor !== null && $p->pelaksana !== null => "Teknisi: {$p->pelaksana->nama_lengkap} (Vendor: {$p->vendor->nama_vendor})",
                    $p->pelaksana !== null => "Teknisi: {$p->pelaksana->nama_lengkap}",
                    default => '-',
                };

                return [
                    'kunci' => "pmh-{$p->id_pemeliharaan}",
                    'tipe' => 'pemeliharaan',
                    'id_entitas' => $p->id_pemeliharaan,
                    'id_pemeliharaan' => $p->id_pemeliharaan,
                    'id_aset' => $p->id_aset,
                    'kode_aset' => $p->aset?->kode_aset ?? '-',
                    'nama_barang' => $p->aset?->nama_barang ?? '-',
                    'merek_tipe' => $p->aset?->merek_tipe ?? '-',
                    'jenis_pemeliharaan' => $p->jenis_pemeliharaan,
                    'tanggal_jadwal' => $p->tanggal_jadwal?->format('d M Y') ?? '-',
                    'tanggal_jadwal_raw' => $p->tanggal_jadwal?->format('Y-m-d') ?? '',
                    'tanggal_pelaksanaan' => $p->tanggal_pelaksanaan?->format('d M Y') ?? '-',
                    'tanggal_pemeriksaan' => $p->tanggal_pelaksanaan?->format('d M Y') ?? ($p->tanggal_jadwal?->format('d M Y') ?? '-'),
                    'pelaksana' => $pelaksanaTeks,
                    'id_pelaksana' => $p->id_pelaksana,
                    'uraian' => $p->uraian ?? '-',
                    'hasil_akhir' => $p->uraian,
                    'biaya' => (float) ($p->biaya ?? 0),
                    'biaya_aktual' => (float) ($p->biaya ?? 0),
                    'status' => $p->status,
                    'status_label' => $labelStatus,
                    'status_nada' => $nadaStatus,
                    'hasil_pemeriksaan' => $p->hasil_pemeriksaan,
                    'jenis_tindak_lanjut' => $p->jenis_tindak_lanjut,
                    'jenis_tindak_lanjut_label' => StatusPekerjaanTeknisi::labelJenisTindakLanjut($p->jenis_tindak_lanjut),
                    'alasan_tindak_lanjut' => $p->alasan_tindak_lanjut,
                    'catatan_kasi' => $p->catatan_kasi,
                    'bukti_url' => $p->bukti_pemeriksaan_path ? route('pemeliharaan.bukti', $p->id_pemeliharaan, false) : null,
                    'bisa_tindak_lanjut_kasi' => $isKasiAset && in_array($p->status, StatusPekerjaanTeknisi::STATUS_MENUNGGU_KASI, true),
                    'bisa_ditindaklanjuti' => $isKasiAset && in_array($p->status, StatusPekerjaanTeknisi::STATUS_MENUNGGU_KASI, true),
                    'evaluasi_vendor' => $isKasiAset
                        ? EvaluasiVendorController::formatEvaluasi($p->evaluasiVendor, $p->status)
                        : null,
                    'kebutuhan_barang' => KebutuhanBarangPerbaikanController::formatDaftar($p->kebutuhanBarang),
                ];
            });

        // Opsi aset aktif untuk jadwal baru (kecualikan aset dalam perbaikan aktif non-draft, disimpan di gudang, dilelang, atau dihapus)
        $asetIdsPerbaikan = AsetGuard::asetIdsPerbaikanAktif();
        $daftarAsetQuery = Aset::query()->where('status_aset', 'aktif');
        if (! empty($asetIdsPerbaikan)) {
            $daftarAsetQuery->whereNotIn('id_aset', $asetIdsPerbaikan);
        }
        $daftarAset = $daftarAsetQuery
            ->orderBy('nama_barang')
            ->get(['id_aset', 'kode_aset', 'nama_barang', 'merek_tipe']);

        // Opsi teknisi fakultas
        $daftarTeknisi = User::query()
            ->whereHas('semuaPeran', fn ($q) => $q->where('nama_peran', PeranNama::TEKNISI))
            ->where('is_aktif', true)
            ->orderBy('nama_lengkap')
            ->get(['id_pengguna', 'nama_lengkap', 'nip']);

        $jumlahMenungguKasi = PemeliharaanAset::query()
            ->where(function ($q) use ($isKasiAset) {
                $q->whereIn('status', StatusPekerjaanTeknisi::STATUS_MENUNGGU_KASI);
                if ($isKasiAset) {
                    $q->orWhere(function ($q2) {
                        $q2->where('status', StatusPekerjaanTeknisi::STATUS_SELESAI)
                            ->whereHas('evaluasiVendor', fn ($qe) => $qe->where('status_evaluasi', 'vendor_ditetapkan'));
                    })->orWhereHas('kebutuhanBarang', fn ($qk) => $qk->whereIn('status_pengadaan', [
                        KebutuhanBarangPerbaikan::STATUS_MENUNGGU_PERSETUJUAN,
                        KebutuhanBarangPerbaikan::STATUS_DISETUJUI,
                        KebutuhanBarangPerbaikan::STATUS_SEDANG_DIADAKAN,
                    ]));
                }
            })
            ->count();

        return Inertia::render('Pemeliharaan/Index', [
            'daftarPemeliharaan' => $daftarPemeliharaan,
            'daftarAset' => $daftarAset,
            'daftarTeknisi' => $daftarTeknisi,
            'daftarVendor' => $isKasiAset
                ? Vendor::query()->orderBy('nama_vendor')->get(['id_vendor', 'nama_vendor', 'kontak', 'alamat'])
                : [],
            'riwayatVendor' => $isKasiAset ? EvaluasiVendorController::ambilRiwayatVendorReferensi() : [],
            'jumlahMenungguKasi' => $jumlahMenungguKasi,
            'tabAktif' => $tab,
            'tanggalHariIni' => now()->toDateString(),
            'filters' => [
                'q' => $request->q ?? '',
                'tab' => $tab,
            ],
        ]);
    }

    /**
     * Tambahkan jadwal pemeliharaan baru dengan teknisi internal.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validasiJadwal($request);

        $pemeliharaan = PemeliharaanAset::query()->create([
            'id_aset' => $validated['id_aset'],
            'jenis_pemeliharaan' => $validated['jenis_pemeliharaan'],
            'tanggal_jadwal' => $validated['tanggal_jadwal'],
            'id_pelaksana' => $validated['id_pelaksana'],
            'id_vendor' => null,
            'jalur_pengerjaan' => null,
            'status' => StatusPekerjaanTeknisi::STATUS_TERJADWAL,
            'uraian' => $validated['uraian'] ?? null,
            'biaya' => $validated['biaya'] ?? null,
        ]);

        ActivityLogger::record(
            'tambah_jadwal_pemeliharaan',
            'pemeliharaan_aset',
            $pemeliharaan->id_pemeliharaan,
            "Jadwal pemeliharaan baru: {$pemeliharaan->jenis_pemeliharaan}",
            $request->user()->id_pengguna
        );

        return redirect()->route('pemeliharaan.index')->with('status', 'Jadwal pemeliharaan berhasil ditambahkan.');
    }

    /**
     * Edit jadwal pemeliharaan & teknisi yang ditugaskan oleh Operator Aset.
     */
    public function update(Request $request, PemeliharaanAset $pemeliharaan): RedirectResponse
    {
        // Jika request berasal dari form Edit Jadwal Operator (mengubah jadwal/teknisi/aset)
        if ($request->has('tanggal_jadwal') || $request->has('id_pelaksana') || $request->has('jenis_pemeliharaan')) {
            if (! in_array($pemeliharaan->status, [StatusPekerjaanTeknisi::STATUS_TERJADWAL, StatusPekerjaanTeknisi::STATUS_DITUGASKAN], true)) {
                return back()->withErrors([
                    'status' => 'Jadwal pemeliharaan yang sedang dikerjakan, menunggu tindak lanjut Kasi, atau sudah selesai tidak dapat diubah lagi.',
                ]);
            }

            $validated = $this->validasiJadwal($request, $pemeliharaan);

            $pemeliharaan->update([
                'id_aset' => $validated['id_aset'],
                'jenis_pemeliharaan' => $validated['jenis_pemeliharaan'],
                'tanggal_jadwal' => $validated['tanggal_jadwal'],
                'id_pelaksana' => $validated['id_pelaksana'],
                'uraian' => $validated['uraian'] ?? null,
                'biaya' => $validated['biaya'] ?? null,
            ]);

            ActivityLogger::record(
                'update_jadwal_pemeliharaan',
                'pemeliharaan_aset',
                $pemeliharaan->id_pemeliharaan,
                "Jadwal pemeliharaan {$pemeliharaan->jenis_pemeliharaan} diperbarui oleh Operator",
                $request->user()->id_pengguna
            );

            return redirect()->route('pemeliharaan.index')->with('status', 'Jadwal pemeliharaan berhasil diperbarui.');
        }

        $validated = $request->validate([
            'status' => ['required', 'in:dalam_proses,selesai,dibatalkan'],
            'tanggal_pelaksanaan' => ['nullable', 'date'],
            'uraian' => ['nullable', 'string', 'max:1500'],
            'biaya' => ['nullable', 'numeric', 'min:0'],
        ]);

        if (in_array($pemeliharaan->status, [StatusPekerjaanTeknisi::STATUS_SELESAI, StatusPekerjaanTeknisi::STATUS_DIBATALKAN], true)) {
            return back()->withErrors([
                'status' => 'Status pemeliharaan yang sudah selesai atau dibatalkan tidak dapat diubah kembali.',
            ]);
        }

        if (
            in_array($validated['status'], ['selesai', 'dibatalkan'], true)
            && in_array($pemeliharaan->status, StatusPekerjaanTeknisi::STATUS_MENUNGGU_KASI, true)
        ) {
            return back()->withErrors([
                'status' => 'Jadwal pemeliharaan sedang menunggu tindak lanjut/keputusan Kasi Aset dan belum dapat ditutup langsung oleh Operator.',
            ]);
        }

        if (
            $validated['status'] === 'selesai'
            && $pemeliharaan->kebutuhanBarang()
                ->whereIn('status_pengadaan', KebutuhanBarangPerbaikan::STATUS_MENGHALANGI_SELESAI)
                ->exists()
        ) {
            return back()->withErrors([
                'status' => 'Pemeliharaan tidak dapat diselesaikan karena masih terdapat pengajuan kebutuhan barang tambahan yang belum selesai.',
            ]);
        }

        $pemeliharaan->update([
            'status' => $validated['status'],
            'tanggal_pelaksanaan' => $validated['tanggal_pelaksanaan'] ?? ($validated['status'] === 'selesai' ? now() : null),
            'uraian' => $validated['uraian'] ?? $pemeliharaan->uraian,
            'biaya' => $validated['biaya'] ?? $pemeliharaan->biaya,
        ]);

        ActivityLogger::record(
            'update_pemeliharaan',
            'pemeliharaan_aset',
            $pemeliharaan->id_pemeliharaan,
            "Status pemeliharaan diubah menjadi {$validated['status']}",
            $request->user()->id_pengguna
        );

        return redirect()->route('pemeliharaan.index')->with('status', 'Status pemeliharaan berhasil diperbarui.');
    }

    /**
     * Hapus jadwal pemeliharaan (hanya diizinkan jika belum dikerjakan / belum selesai).
     */
    public function destroy(Request $request, PemeliharaanAset $pemeliharaan): RedirectResponse
    {
        if (in_array($pemeliharaan->status, StatusPekerjaanTeknisi::STATUS_PEMELIHARAAN_TERKUNCI_HAPUS, true)) {
            return redirect()
                ->route('pemeliharaan.index')
                ->with('error', 'Jadwal pemeliharaan yang sedang berjalan, menunggu tindak lanjut, atau sudah selesai tidak dapat dihapus demi menjaga riwayat aset.');
        }

        $id = $pemeliharaan->id_pemeliharaan;
        $jenis = $pemeliharaan->jenis_pemeliharaan;
        $pemeliharaan->delete();

        ActivityLogger::record(
            'hapus_jadwal_pemeliharaan',
            'pemeliharaan_aset',
            $id,
            "Menghapus jadwal pemeliharaan: {$jenis}",
            $request->user()->id_pengguna
        );

        return redirect()
            ->route('pemeliharaan.index')
            ->with('status', "Jadwal pemeliharaan \"{$jenis}\" berhasil dihapus.");
    }

    /**
     * Validasi input pembuatan dan pembaruan jadwal pemeliharaan oleh Operator.
     *
     * @return array<string, mixed>
     */
    private function validasiJadwal(Request $request, ?PemeliharaanAset $pemeliharaan = null): array
    {
        $tanggalTetap = $pemeliharaan !== null
            && $request->input('tanggal_jadwal') === $pemeliharaan->tanggal_jadwal?->format('Y-m-d');

        $aturanTanggal = ['required', 'date'];
        if (! $tanggalTetap) {
            $aturanTanggal[] = 'after_or_equal:today';
        }

        return $request->validate([
            'id_aset' => [
                'required',
                'integer',
                'exists:aset,id_aset',
                function (string $attribute, mixed $value, \Closure $fail) {
                    $aset = Aset::query()->find($value);
                    if (! $aset || $aset->status_aset !== 'aktif') {
                        $fail('Hanya aset berstatus aktif yang dapat dijadwalkan pemeliharaan berkala.');

                        return;
                    }
                    if (in_array((int) $aset->id_aset, AsetGuard::asetIdsPerbaikanAktif(), true)) {
                        $fail('Aset sedang memiliki pengajuan atau tiket perbaikan aktif sehingga belum dapat dijadwalkan pemeliharaan.');
                    }
                },
            ],
            'jenis_pemeliharaan' => ['required', 'string', 'max:150'],
            'tanggal_jadwal' => $aturanTanggal,
            'id_vendor' => ['prohibited'],
            'id_pelaksana' => [
                'required',
                'integer',
                'exists:pengguna,id_pengguna',
                function (string $attribute, mixed $value, \Closure $fail) {
                    $isTeknisiAktif = User::query()
                        ->where('id_pengguna', $value)
                        ->where('is_aktif', true)
                        ->whereHas('semuaPeran', fn ($q) => $q->where('nama_peran', PeranNama::TEKNISI))
                        ->exists();

                    if (! $isTeknisiAktif) {
                        $fail('Teknisi yang dipilih tidak valid atau tidak berstatus aktif.');
                    }
                },
            ],
            'uraian' => ['nullable', 'string', $pemeliharaan ? 'max:1500' : 'max:1000'],
            'biaya' => ['nullable', 'numeric', 'min:0'],
        ], [
            'id_aset.required' => 'Pilih aset yang akan dijadwalkan pemeliharaannya.',
            'jenis_pemeliharaan.required' => 'Jenis pemeliharaan wajib diisi.',
            'tanggal_jadwal.required' => 'Tanggal jadwal wajib ditentukan.',
            'tanggal_jadwal.after_or_equal' => 'Tanggal jadwal pemeliharaan tidak boleh mundur dari tanggal hari ini.',
            'id_pelaksana.required' => 'Pilih teknisi fakultas yang ditugaskan.',
            'id_pelaksana.exists' => 'Teknisi yang dipilih tidak ditemukan dalam sistem.',
            'id_vendor.prohibited' => 'Vendor tidak dipilih pada penjadwalan pemeliharaan. Keputusan kebutuhan vendor ditentukan teknisi setelah pemeriksaan.',
        ]);
    }
}
