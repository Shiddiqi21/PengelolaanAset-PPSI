<?php

namespace App\Http\Controllers;

use App\Models\EvaluasiHasilVendor;
use App\Models\EvaluasiVendor;
use App\Models\ItemPerbaikan;
use App\Models\PemeliharaanAset;
use App\Models\PenawaranVendor;
use App\Models\RiwayatStatusPengajuan;
use App\Services\ActivityLogger;
use App\Support\StatusPekerjaanTeknisi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EvaluasiVendorController extends Controller
{
    /**
     * Tambahkan penawaran vendor ke rangkaian evaluasi pekerjaan (perbaikan atau pemeliharaan).
     * Status pekerjaan tetap menunggu_tindak_lanjut_kasi selama penetapan belum dikonfirmasi.
     */
    public function simpanPenawaran(Request $request, string $tipe, int $id): RedirectResponse
    {
        $konteks = $this->resolveKonteks($tipe, $id);
        $entitas = $konteks['entitas'];
        $statusSaatIni = $konteks['status'];

        if (
            $statusSaatIni !== StatusPekerjaanTeknisi::STATUS_MENUNGGU_TINDAK_LANJUT_KASI
            || $entitas->jenis_tindak_lanjut !== StatusPekerjaanTeknisi::TINDAK_BUTUH_VENDOR
        ) {
            abort(422, 'Pekerjaan ini tidak sedang berada pada tahap tindak lanjut kebutuhan vendor.');
        }

        $validated = $request->validate([
            'id_vendor' => ['required', 'integer', 'exists:vendor,id_vendor'],
            'harga_penawaran' => ['required', 'numeric', 'min:0'],
            'rincian_pekerjaan' => ['required', 'string', 'max:2000'],
            'garansi_pekerjaan' => ['nullable', 'string', 'max:150'],
            'garansi_suku_cadang' => ['nullable', 'string', 'max:150'],
            'metode_pembayaran' => ['required', 'in:langsung,gu,utang'],
            'estimasi_waktu_pengerjaan' => ['nullable', 'string', 'max:100'],
            'estimasi_waktu_pengiriman' => ['nullable', 'string', 'max:100'],
            'ketersediaan_suku_cadang' => ['nullable', 'string', 'max:150'],
            'masa_berlaku_penawaran' => ['nullable', 'date'],
            'dokumen_penawaran' => ['nullable', 'file', 'mimes:jpeg,jpg,png,webp,pdf', 'max:5120'],
            'catatan_penawaran' => ['nullable', 'string', 'max:1000'],
        ], [
            'id_vendor.required' => 'Pilih vendor calon penyedia jasa.',
            'id_vendor.exists' => 'Vendor yang dipilih tidak terdaftar di master vendor.',
            'harga_penawaran.required' => 'Harga penawaran wajib diisi.',
            'harga_penawaran.numeric' => 'Harga penawaran harus berupa angka.',
            'rincian_pekerjaan.required' => 'Rincian pekerjaan yang ditawarkan wajib diisi.',
            'metode_pembayaran.required' => 'Pilih metode pembayaran penawaran.',
            'metode_pembayaran.in' => 'Metode pembayaran harus langsung, GU, atau utang.',
            'dokumen_penawaran.mimes' => 'Dokumen penawaran harus berformat JPG, JPEG, PNG, WEBP, atau PDF.',
            'dokumen_penawaran.max' => 'Ukuran dokumen penawaran maksimal 5 MB.',
        ]);

        $dokumenPath = null;
        if ($request->hasFile('dokumen_penawaran')) {
            $dokumenPath = $request->file('dokumen_penawaran')->store('evaluasi-vendor/penawaran', 'public');
        }

        $user = $request->user();

        DB::transaction(function () use ($konteks, $entitas, $tipe, $validated, $dokumenPath, $user) {
            $kolomFk = $tipe === 'perbaikan' ? 'id_item_perbaikan' : 'id_pemeliharaan';

            $evaluasi = EvaluasiVendor::query()->firstOrCreate(
                [$kolomFk => $konteks['id']],
                [
                    'jenis_pekerjaan' => $tipe,
                    'id_aset' => $entitas->id_aset,
                    'id_teknisi' => $konteks['id_teknisi'],
                    'id_kasi' => $user->id_pengguna,
                    'status_evaluasi' => 'draft_penawaran',
                ]
            );

            $penawaran = PenawaranVendor::query()->create([
                'id_evaluasi_vendor' => $evaluasi->id_evaluasi_vendor,
                'id_vendor' => $validated['id_vendor'],
                'harga_penawaran' => $validated['harga_penawaran'],
                'rincian_pekerjaan' => $validated['rincian_pekerjaan'],
                'garansi_pekerjaan' => $validated['garansi_pekerjaan'] ?? null,
                'garansi_suku_cadang' => $validated['garansi_suku_cadang'] ?? null,
                'metode_pembayaran' => $validated['metode_pembayaran'],
                'estimasi_waktu_pengerjaan' => $validated['estimasi_waktu_pengerjaan'] ?? null,
                'estimasi_waktu_pengiriman' => $validated['estimasi_waktu_pengiriman'] ?? null,
                'ketersediaan_suku_cadang' => $validated['ketersediaan_suku_cadang'] ?? null,
                'masa_berlaku_penawaran' => $validated['masa_berlaku_penawaran'] ?? null,
                'dokumen_penawaran_path' => $dokumenPath,
                'catatan_penawaran' => $validated['catatan_penawaran'] ?? null,
                'is_terpilih' => false,
            ]);

            $vendorNama = $penawaran->vendor?->nama_vendor ?? "Vendor #{$validated['id_vendor']}";

            ActivityLogger::record(
                'tambah_penawaran_vendor',
                'evaluasi_vendor',
                $evaluasi->id_evaluasi_vendor,
                "Kasi Aset ({$user->nama_lengkap}) mencatat penawaran dari {$vendorNama} untuk {$tipe} #{$konteks['id']}",
                $user->id_pengguna
            );
        });

        return back()->with('status', 'Penawaran vendor berhasil ditambahkan ke daftar evaluasi transaksi ini.');
    }

    /**
     * Hapus penawaran draft sebelum vendor ditetapkan oleh Kasi Aset.
     */
    public function hapusPenawaran(Request $request, PenawaranVendor $penawaranVendor): RedirectResponse
    {
        $penawaranVendor->loadMissing('evaluasiVendor');
        $evaluasi = $penawaranVendor->evaluasiVendor;

        if (! $evaluasi || $evaluasi->status_evaluasi !== 'draft_penawaran') {
            abort(422, 'Penawaran pada evaluasi yang sudah ditetapkan tidak dapat dihapus.');
        }

        if ($penawaranVendor->dokumen_penawaran_path) {
            Storage::disk('public')->delete($penawaranVendor->dokumen_penawaran_path);
        }

        $idEvaluasi = $evaluasi->id_evaluasi_vendor;
        $penawaranVendor->delete();

        ActivityLogger::record(
            'hapus_penawaran_vendor',
            'evaluasi_vendor',
            $idEvaluasi,
            "Kasi Aset ({$request->user()->nama_lengkap}) menghapus penawaran draft pada evaluasi #{$idEvaluasi}",
            $request->user()->id_pengguna
        );

        return back()->with('status', 'Penawaran draft berhasil dihapus.');
    }

    /**
     * Kasi Aset menetapkan vendor terpilih dari penawaran yang masuk dan melanjutkan pekerjaan ke teknisi.
     * Status perbaikan berubah menjadi dalam_perbaikan; pemeliharaan menjadi dalam_proses.
     */
    public function tetapkanVendor(Request $request, string $tipe, int $id): RedirectResponse
    {
        $konteks = $this->resolveKonteks($tipe, $id);
        $entitas = $konteks['entitas'];
        $statusSaatIni = $konteks['status'];

        if (
            $statusSaatIni !== StatusPekerjaanTeknisi::STATUS_MENUNGGU_TINDAK_LANJUT_KASI
            || $entitas->jenis_tindak_lanjut !== StatusPekerjaanTeknisi::TINDAK_BUTUH_VENDOR
        ) {
            abort(422, 'Pekerjaan ini tidak sedang menunggu penetapan vendor oleh Kasi Aset.');
        }

        $validated = $request->validate([
            'id_penawaran_vendor' => ['required', 'integer', 'exists:penawaran_vendor,id_penawaran_vendor'],
            'alasan_pemilihan' => ['required', 'string', 'max:1500'],
            'catatan_kasi' => ['required', 'string', 'max:1500'],
        ], [
            'id_penawaran_vendor.required' => 'Pilih salah satu penawaran vendor sebagai vendor terpilih.',
            'id_penawaran_vendor.exists' => 'Penawaran vendor yang dipilih tidak ditemukan.',
            'alasan_pemilihan.required' => 'Alasan pemilihan vendor wajib diisi.',
            'catatan_kasi.required' => 'Catatan / arahan untuk teknisi wajib diisi.',
        ]);

        $kolomFk = $tipe === 'perbaikan' ? 'id_item_perbaikan' : 'id_pemeliharaan';
        $evaluasi = EvaluasiVendor::query()->where($kolomFk, $konteks['id'])->first();
        if (! $evaluasi) {
            abort(422, 'Tambahkan minimal satu penawaran vendor sebelum menetapkan vendor terpilih.');
        }

        $penawaranTerpilih = PenawaranVendor::query()
            ->with('vendor')
            ->where('id_evaluasi_vendor', $evaluasi->id_evaluasi_vendor)
            ->where('id_penawaran_vendor', $validated['id_penawaran_vendor'])
            ->first();

        if (! $penawaranTerpilih) {
            return back()->withErrors([
                'id_penawaran_vendor' => 'Penawaran vendor yang dipilih bukan bagian dari evaluasi transaksi ini.',
            ]);
        }

        $user = $request->user();

        DB::transaction(function () use ($tipe, $entitas, $evaluasi, $penawaranTerpilih, $validated, $user) {
            PenawaranVendor::query()
                ->where('id_evaluasi_vendor', $evaluasi->id_evaluasi_vendor)
                ->update(['is_terpilih' => false]);

            $penawaranTerpilih->update(['is_terpilih' => true]);

            $evaluasi->update([
                'id_kasi' => $user->id_pengguna,
                'id_vendor_terpilih' => $penawaranTerpilih->id_vendor,
                'id_penawaran_terpilih' => $penawaranTerpilih->id_penawaran_vendor,
                'alasan_pemilihan' => $validated['alasan_pemilihan'],
                'catatan_kasi' => $validated['catatan_kasi'],
                'status_evaluasi' => 'vendor_ditetapkan',
                'ditetapkan_pada' => now(),
            ]);

            $namaVendor = $penawaranTerpilih->vendor?->nama_vendor ?? 'Vendor terpilih';

            if ($tipe === 'perbaikan') {
                /** @var ItemPerbaikan $entitas */
                $entitas->update([
                    'id_vendor' => $penawaranTerpilih->id_vendor,
                    'perlu_vendor' => true,
                    'harga_penawaran' => $penawaranTerpilih->harga_penawaran,
                    'catatan_kasi' => $validated['catatan_kasi'],
                    'status_perbaikan' => StatusPekerjaanTeknisi::STATUS_DALAM_PERBAIKAN,
                ]);

                $entitas->loadMissing(['aset', 'pengajuan']);
                if ($entitas->pengajuan) {
                    $entitas->pengajuan->update(['status' => 'diproses']);

                    RiwayatStatusPengajuan::query()->create([
                        'id_pengajuan' => $entitas->pengajuan->id_pengajuan,
                        'id_pengguna' => $user->id_pengguna,
                        'status_baru' => 'diproses',
                        'catatan' => "Kasi Aset ({$user->nama_lengkap}) menetapkan vendor {$namaVendor} untuk {$entitas->aset?->nama_barang}. Alasan: {$validated['alasan_pemilihan']}. Arahan: {$validated['catatan_kasi']}",
                        'waktu' => now(),
                    ]);
                }
            } else {
                /** @var PemeliharaanAset $entitas */
                $entitas->update([
                    'id_vendor' => $penawaranTerpilih->id_vendor,
                    'catatan_kasi' => $validated['catatan_kasi'],
                    'status' => StatusPekerjaanTeknisi::STATUS_DALAM_PROSES,
                ]);
            }

            ActivityLogger::record(
                'tetapkan_vendor_kasi',
                'evaluasi_vendor',
                $evaluasi->id_evaluasi_vendor,
                "Kasi Aset ({$user->nama_lengkap}) menetapkan {$namaVendor} pada {$tipe} #{$evaluasi->id_evaluasi_vendor}. Alasan: {$validated['alasan_pemilihan']}",
                $user->id_pengguna
            );
        });

        return back()->with('status', "Vendor {$penawaranTerpilih->vendor?->nama_vendor} berhasil ditetapkan dan pekerjaan diteruskan ke teknisi.");
    }

    /**
     * Kasi Aset mengisi evaluasi hasil pekerjaan vendor setelah pekerjaan diselesaikan oleh teknisi.
     */
    public function simpanEvaluasiHasil(Request $request, EvaluasiVendor $evaluasiVendor): RedirectResponse
    {
        $evaluasiVendor->loadMissing(['itemPerbaikan', 'pemeliharaan', 'vendorTerpilih', 'evaluasiHasil']);

        if ($evaluasiVendor->status_evaluasi !== 'vendor_ditetapkan' || ! $evaluasiVendor->id_vendor_terpilih) {
            abort(422, 'Vendor terpilih belum ditetapkan atau evaluasi hasil sudah pernah dicatat.');
        }

        if ($evaluasiVendor->evaluasiHasil !== null) {
            abort(422, 'Evaluasi hasil pekerjaan untuk transaksi ini sudah pernah diisi dan tidak dapat ditimpa.');
        }

        $statusPekerjaan = $evaluasiVendor->jenis_pekerjaan === 'perbaikan'
            ? $evaluasiVendor->itemPerbaikan?->status_perbaikan
            : $evaluasiVendor->pemeliharaan?->status;

        if ($statusPekerjaan !== StatusPekerjaanTeknisi::STATUS_SELESAI) {
            abort(422, 'Evaluasi hasil pekerjaan vendor baru dapat diisi setelah pekerjaan berstatus selesai.');
        }

        $validated = $request->validate([
            'kesesuaian_kebutuhan' => ['required', 'in:sesuai,sebagian_sesuai,tidak_sesuai'],
            'kualitas_pekerjaan' => ['required', 'in:sangat_baik,baik,cukup,kurang'],
            'ketepatan_waktu' => ['required', 'in:lebih_cepat,tepat_waktu,terlambat'],
            'biaya_aktual' => ['required', 'numeric', 'min:0'],
            'kesesuaian_biaya' => ['required', 'in:sesuai_penawaran,lebih_hemat,melebihi_penawaran'],
            'kesesuaian_material' => ['required', 'string', 'max:150'],
            'garansi_realisasi' => ['required', 'string', 'max:150'],
            'kelebihan_vendor' => ['required', 'string', 'max:1500'],
            'kekurangan_vendor' => ['required', 'string', 'max:1500'],
            'catatan_evaluasi' => ['required', 'string', 'max:1500'],
            'bukti_hasil' => ['required', 'file', 'mimes:jpeg,jpg,png,webp,pdf', 'max:5120'],
        ], [
            'kesesuaian_kebutuhan.required' => 'Pilih tingkat kesesuaian hasil dengan kebutuhan awal.',
            'kualitas_pekerjaan.required' => 'Pilih penilaian kualitas pekerjaan vendor.',
            'ketepatan_waktu.required' => 'Pilih penilaian ketepatan waktu pengerjaan.',
            'biaya_aktual.required' => 'Biaya aktual wajib diisi.',
            'biaya_aktual.numeric' => 'Biaya aktual harus berupa angka.',
            'kesesuaian_biaya.required' => 'Pilih kesesuaian biaya aktual dengan penawaran.',
            'kesesuaian_material.required' => 'Kesesuaian suku cadang / material wajib diisi.',
            'garansi_realisasi.required' => 'Garansi yang direalisasikan wajib diisi.',
            'kelebihan_vendor.required' => 'Kelebihan vendor wajib diisi.',
            'kekurangan_vendor.required' => 'Kekurangan vendor wajib diisi.',
            'catatan_evaluasi.required' => 'Catatan evaluasi Kasi wajib diisi.',
            'bukti_hasil.required' => 'Bukti hasil pekerjaan wajib diunggah.',
            'bukti_hasil.mimes' => 'Bukti hasil pekerjaan harus berformat JPG, JPEG, PNG, WEBP, atau PDF.',
            'bukti_hasil.max' => 'Ukuran file bukti hasil maksimal 5 MB.',
        ]);

        $buktiPath = null;
        if ($request->hasFile('bukti_hasil')) {
            $buktiPath = $request->file('bukti_hasil')->store('evaluasi-vendor/hasil', 'public');
        }

        $user = $request->user();
        $biayaDefault = $evaluasiVendor->jenis_pekerjaan === 'perbaikan'
            ? $evaluasiVendor->itemPerbaikan?->biaya_aktual
            : $evaluasiVendor->pemeliharaan?->biaya;

        DB::transaction(function () use ($evaluasiVendor, $validated, $buktiPath, $user, $biayaDefault) {
            EvaluasiHasilVendor::query()->create([
                'id_evaluasi_vendor' => $evaluasiVendor->id_evaluasi_vendor,
                'id_vendor' => $evaluasiVendor->id_vendor_terpilih,
                'id_evaluator' => $user->id_pengguna,
                'kesesuaian_kebutuhan' => $validated['kesesuaian_kebutuhan'],
                'kualitas_pekerjaan' => $validated['kualitas_pekerjaan'],
                'ketepatan_waktu' => $validated['ketepatan_waktu'],
                'biaya_aktual' => $validated['biaya_aktual'] ?? $biayaDefault,
                'kesesuaian_biaya' => $validated['kesesuaian_biaya'],
                'kesesuaian_material' => $validated['kesesuaian_material'] ?? null,
                'garansi_realisasi' => $validated['garansi_realisasi'] ?? null,
                'kelebihan_vendor' => $validated['kelebihan_vendor'] ?? null,
                'kekurangan_vendor' => $validated['kekurangan_vendor'] ?? null,
                'catatan_evaluasi' => $validated['catatan_evaluasi'] ?? null,
                'bukti_hasil_path' => $buktiPath,
                'dievaluasi_pada' => now(),
            ]);

            $evaluasiVendor->update([
                'status_evaluasi' => 'selesai_dievaluasi',
            ]);

            ActivityLogger::record(
                'evaluasi_hasil_vendor',
                'evaluasi_vendor',
                $evaluasiVendor->id_evaluasi_vendor,
                "Kasi Aset ({$user->nama_lengkap}) mengisi evaluasi hasil pekerjaan vendor {$evaluasiVendor->vendorTerpilih?->nama_vendor}",
                $user->id_pengguna
            );
        });

        return back()->with('status', 'Evaluasi hasil pekerjaan vendor berhasil disimpan sebagai riwayat transaksi.');
    }

    /**
     * Sajikan dokumen penawaran vendor secara terotorisasi.
     */
    public function lihatDokumenPenawaran(Request $request, PenawaranVendor $penawaranVendor): BinaryFileResponse|StreamedResponse
    {
        $penawaranVendor->loadMissing('evaluasiVendor');
        $this->pastikanBerhakAksesDokumen($request->user(), $penawaranVendor->evaluasiVendor);

        return $this->kirimBerkasInline(
            $penawaranVendor->dokumen_penawaran_path,
            'Dokumen penawaran vendor tidak ditemukan.'
        );
    }

    /**
     * Sajikan bukti hasil pekerjaan pada evaluasi vendor secara terotorisasi.
     */
    public function lihatBuktiHasil(Request $request, EvaluasiHasilVendor $evaluasiHasil): BinaryFileResponse|StreamedResponse
    {
        $evaluasiHasil->loadMissing('evaluasiVendor');
        $this->pastikanBerhakAksesDokumen($request->user(), $evaluasiHasil->evaluasiVendor);

        return $this->kirimBerkasInline(
            $evaluasiHasil->bukti_hasil_path,
            'Bukti hasil pekerjaan vendor tidak ditemukan.'
        );
    }

    /**
     * Format satu objek evaluasi vendor (penawaran + terpilih + evaluasi hasil) untuk Inertia.
     *
     * @return array<string, mixed>|null
     */
    public static function formatEvaluasi(?EvaluasiVendor $evaluasi, ?string $statusPekerjaan = null): ?array
    {
        if (! $evaluasi) {
            return null;
        }

        $evaluasi->loadMissing(['penawaran.vendor', 'vendorTerpilih', 'penawaranTerpilih', 'evaluasiHasil.evaluator']);

        $penawaranList = $evaluasi->penawaran->map(function (PenawaranVendor $p) {
            return [
                'id_penawaran_vendor' => $p->id_penawaran_vendor,
                'id_vendor' => $p->id_vendor,
                'nama_vendor' => $p->vendor?->nama_vendor ?? '-',
                'kontak_vendor' => $p->vendor?->kontak ?? '-',
                'harga_penawaran' => (float) $p->harga_penawaran,
                'rincian_pekerjaan' => $p->rincian_pekerjaan,
                'garansi_pekerjaan' => $p->garansi_pekerjaan,
                'garansi_suku_cadang' => $p->garansi_suku_cadang,
                'metode_pembayaran' => $p->metode_pembayaran,
                'metode_pembayaran_label' => self::labelMetodePembayaran($p->metode_pembayaran),
                'estimasi_waktu_pengerjaan' => $p->estimasi_waktu_pengerjaan,
                'estimasi_waktu_pengiriman' => $p->estimasi_waktu_pengiriman,
                'ketersediaan_suku_cadang' => $p->ketersediaan_suku_cadang,
                'masa_berlaku_penawaran' => $p->masa_berlaku_penawaran?->format('d M Y'),
                'dokumen_url' => $p->dokumen_penawaran_path
                    ? route('evaluasi-vendor.penawaran.dokumen', $p->id_penawaran_vendor, false)
                    : null,
                'catatan_penawaran' => $p->catatan_penawaran,
                'is_terpilih' => (bool) $p->is_terpilih,
            ];
        })->values()->all();

        $hasil = $evaluasi->evaluasiHasil;
        $hasilPayload = $hasil ? [
            'id_evaluasi_hasil' => $hasil->id_evaluasi_hasil,
            'kesesuaian_kebutuhan' => $hasil->kesesuaian_kebutuhan,
            'kesesuaian_kebutuhan_label' => self::labelKesesuaianKebutuhan($hasil->kesesuaian_kebutuhan),
            'kualitas_pekerjaan' => $hasil->kualitas_pekerjaan,
            'kualitas_pekerjaan_label' => self::labelKualitas($hasil->kualitas_pekerjaan),
            'ketepatan_waktu' => $hasil->ketepatan_waktu,
            'ketepatan_waktu_label' => self::labelKetepatanWaktu($hasil->ketepatan_waktu),
            'biaya_aktual' => (float) ($hasil->biaya_aktual ?? 0),
            'kesesuaian_biaya' => $hasil->kesesuaian_biaya,
            'kesesuaian_biaya_label' => self::labelKesesuaianBiaya($hasil->kesesuaian_biaya),
            'kesesuaian_material' => $hasil->kesesuaian_material,
            'garansi_realisasi' => $hasil->garansi_realisasi,
            'kelebihan_vendor' => $hasil->kelebihan_vendor,
            'kekurangan_vendor' => $hasil->kekurangan_vendor,
            'catatan_evaluasi' => $hasil->catatan_evaluasi,
            'evaluator_nama' => $hasil->evaluator?->nama_lengkap ?? '-',
            'dievaluasi_pada' => $hasil->dievaluasi_pada?->format('d M Y, H:i') ?? '-',
            'bukti_url' => $hasil->bukti_hasil_path
                ? route('evaluasi-vendor.hasil.bukti', $hasil->id_evaluasi_hasil, false)
                : null,
        ] : null;

        return [
            'id_evaluasi_vendor' => $evaluasi->id_evaluasi_vendor,
            'status_evaluasi' => $evaluasi->status_evaluasi,
            'id_vendor_terpilih' => $evaluasi->id_vendor_terpilih,
            'nama_vendor_terpilih' => $evaluasi->vendorTerpilih?->nama_vendor,
            'id_penawaran_terpilih' => $evaluasi->id_penawaran_terpilih,
            'alasan_pemilihan' => $evaluasi->alasan_pemilihan,
            'catatan_kasi' => $evaluasi->catatan_kasi,
            'ditetapkan_pada' => $evaluasi->ditetapkan_pada?->format('d M Y, H:i'),
            'penawaran' => $penawaranList,
            'evaluasi_hasil' => $hasilPayload,
            'bisa_kelola_penawaran' => $evaluasi->status_evaluasi === 'draft_penawaran',
            'bisa_evaluasi_hasil' => $statusPekerjaan === StatusPekerjaanTeknisi::STATUS_SELESAI
                && $evaluasi->status_evaluasi === 'vendor_ditetapkan'
                && $hasil === null,
        ];
    }

    /**
     * Ambil seluruh riwayat transaksi vendor historis sebagai referensi Kasi Aset pada transaksi baru.
     *
     * @return list<array<string, mixed>>
     */
    public static function ambilRiwayatVendorReferensi(): array
    {
        return EvaluasiVendor::query()
            ->with([
                'vendorTerpilih',
                'penawaranTerpilih',
                'evaluasiHasil.evaluator',
                'aset',
                'itemPerbaikan.pengajuan',
                'pemeliharaan',
            ])
            ->whereNotNull('id_vendor_terpilih')
            ->whereIn('status_evaluasi', ['vendor_ditetapkan', 'selesai_dievaluasi'])
            ->orderByDesc('ditetapkan_pada')
            ->orderByDesc('id_evaluasi_vendor')
            ->limit(150)
            ->get()
            ->map(function (EvaluasiVendor $ev) {
                $penawaran = $ev->penawaranTerpilih;
                $hasil = $ev->evaluasiHasil;
                $referensi = $ev->jenis_pekerjaan === 'perbaikan'
                    ? ($ev->itemPerbaikan?->pengajuan?->nomor_pengajuan ?? "PRB-#{$ev->id_item_perbaikan}")
                    : "PMH-#{$ev->id_pemeliharaan}";

                $detailPekerjaan = $ev->jenis_pekerjaan === 'perbaikan'
                    ? ($ev->itemPerbaikan?->deskripsi_kerusakan ?? 'Perbaikan Aset')
                    : ($ev->pemeliharaan?->jenis_pemeliharaan ?? 'Pemeliharaan Berkala');

                $biayaAktual = $hasil?->biaya_aktual
                    ?? ($ev->jenis_pekerjaan === 'perbaikan' ? $ev->itemPerbaikan?->biaya_aktual : $ev->pemeliharaan?->biaya);

                $garansiParts = array_filter([
                    $penawaran?->garansi_pekerjaan ? "Pekerjaan: {$penawaran->garansi_pekerjaan}" : null,
                    $penawaran?->garansi_suku_cadang ? "Suku cadang: {$penawaran->garansi_suku_cadang}" : null,
                    $hasil?->garansi_realisasi ? "Realisasi: {$hasil->garansi_realisasi}" : null,
                ]);

                return [
                    'id_evaluasi_vendor' => $ev->id_evaluasi_vendor,
                    'id_vendor' => $ev->id_vendor_terpilih,
                    'nama_vendor' => $ev->vendorTerpilih?->nama_vendor ?? '-',
                    'jenis_pekerjaan' => $ev->jenis_pekerjaan === 'perbaikan' ? 'Perbaikan Aset' : 'Pemeliharaan Berkala',
                    'detail_pekerjaan' => $detailPekerjaan,
                    'referensi' => $referensi,
                    'kode_aset' => $ev->aset?->kode_aset ?? '-',
                    'nama_aset' => $ev->aset?->nama_barang ?? '-',
                    'harga_penawaran' => (float) ($penawaran?->harga_penawaran ?? 0),
                    'garansi' => count($garansiParts) > 0 ? implode(' · ', $garansiParts) : '-',
                    'ketepatan_waktu' => $hasil ? self::labelKetepatanWaktu($hasil->ketepatan_waktu) : 'Belum dievaluasi',
                    'kualitas_pekerjaan' => $hasil ? self::labelKualitas($hasil->kualitas_pekerjaan) : 'Belum dievaluasi',
                    'kesesuaian_kebutuhan' => $hasil ? self::labelKesesuaianKebutuhan($hasil->kesesuaian_kebutuhan) : '-',
                    'biaya_aktual' => $biayaAktual !== null ? (float) $biayaAktual : null,
                    'catatan_evaluasi' => $hasil?->catatan_evaluasi
                        ?: ($hasil?->kelebihan_vendor || $hasil?->kekurangan_vendor
                            ? trim(($hasil->kelebihan_vendor ? "+ {$hasil->kelebihan_vendor} " : '') . ($hasil->kekurangan_vendor ? "- {$hasil->kekurangan_vendor}" : ''))
                            : $ev->alasan_pemilihan),
                    'tanggal_transaksi' => ($hasil?->dievaluasi_pada ?? $ev->ditetapkan_pada ?? $ev->created_at)?->format('d M Y') ?? '-',
                    'sudah_dievaluasi' => $hasil !== null,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return array{entitas: ItemPerbaikan|PemeliharaanAset, id: int, status: string, id_teknisi: int|null}
     */
    private function resolveKonteks(string $tipe, int $id): array
    {
        if ($tipe === 'perbaikan') {
            $item = ItemPerbaikan::query()->findOrFail($id);

            return [
                'entitas' => $item,
                'id' => $item->id_item_perbaikan,
                'status' => (string) $item->status_perbaikan,
                'id_teknisi' => $item->id_teknisi ? (int) $item->id_teknisi : null,
            ];
        }

        if ($tipe === 'pemeliharaan') {
            $pmh = PemeliharaanAset::query()->findOrFail($id);

            return [
                'entitas' => $pmh,
                'id' => $pmh->id_pemeliharaan,
                'status' => (string) $pmh->status,
                'id_teknisi' => $pmh->id_pelaksana ? (int) $pmh->id_pelaksana : null,
            ];
        }

        abort(404, 'Jenis pekerjaan tidak dikenali.');
    }

    private function pastikanBerhakAksesDokumen($user, ?EvaluasiVendor $evaluasi): void
    {
        $berhak = $user->hasAnyRole('kasi-aset', 'operator', 'kepala-kantor', 'pimpinan', 'pimpinan1', 'pimpinan2')
            || ($evaluasi && (int) $evaluasi->id_teknisi === (int) $user->id_pengguna);

        if (! $berhak) {
            abort(403, 'Anda tidak memiliki hak akses untuk membuka dokumen evaluasi vendor ini.');
        }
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

    private static function labelMetodePembayaran(?string $metode): string
    {
        return match ($metode) {
            'langsung' => 'Pembayaran Langsung',
            'gu' => 'GU (Ganti Uang)',
            'utang' => 'Utang / Termin',
            default => (string) ($metode ?? '-'),
        };
    }

    private static function labelKesesuaianKebutuhan(?string $nilai): string
    {
        return match ($nilai) {
            'sesuai' => 'Sesuai Kebutuhan',
            'sebagian_sesuai' => 'Sebagian Sesuai',
            'tidak_sesuai' => 'Tidak Sesuai',
            default => '-',
        };
    }

    private static function labelKualitas(?string $nilai): string
    {
        return match ($nilai) {
            'sangat_baik' => 'Sangat Baik',
            'baik' => 'Baik',
            'cukup' => 'Cukup',
            'kurang' => 'Kurang',
            default => '-',
        };
    }

    private static function labelKetepatanWaktu(?string $nilai): string
    {
        return match ($nilai) {
            'lebih_cepat' => 'Lebih Cepat dari Jadwal',
            'tepat_waktu' => 'Tepat Waktu',
            'terlambat' => 'Terlambat',
            default => '-',
        };
    }

    private static function labelKesesuaianBiaya(?string $nilai): string
    {
        return match ($nilai) {
            'sesuai_penawaran' => 'Sesuai Penawaran',
            'lebih_hemat' => 'Lebih Hemat',
            'melebihi_penawaran' => 'Melebihi Penawaran',
            default => '-',
        };
    }
}
