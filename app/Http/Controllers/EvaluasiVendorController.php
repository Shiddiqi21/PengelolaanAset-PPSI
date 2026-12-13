<?php

namespace App\Http\Controllers;

use App\Models\EvaluasiHasilVendor;
use App\Models\EvaluasiVendor;
use App\Models\ItemPerbaikan;
use App\Models\ItemPengadaan;
use App\Models\PemeliharaanAset;
use App\Models\PenawaranVendor;
use App\Models\Pengajuan;
use App\Models\RiwayatStatusPengajuan;
use App\Models\Vendor;
use App\Services\ActivityLogger;
use App\Services\PengajuanStatusService;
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

class EvaluasiVendorController extends Controller
{
    public function __construct(
        protected ?PengajuanStatusService $statusService = null
    ) {
        $this->statusService = $statusService ?? app(PengajuanStatusService::class);
    }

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

            $evaluasi = EvaluasiVendor::query()
                ->where($kolomFk, $konteks['id'])
                ->where('status_evaluasi', 'draft_penawaran')
                ->orderByDesc('nomor_siklus')
                ->first();

            if (! $evaluasi) {
                $siklusBerikutnya = ((int) EvaluasiVendor::query()->where($kolomFk, $konteks['id'])->max('nomor_siklus')) + 1;

                $evaluasi = EvaluasiVendor::query()->create([
                    $kolomFk => $konteks['id'],
                    'jenis_pekerjaan' => $tipe,
                    'nomor_siklus' => $siklusBerikutnya,
                    'id_aset' => $entitas->id_aset,
                    'id_teknisi' => $konteks['id_teknisi'],
                    'id_kasi_aset' => $user->id_pengguna,
                    'status_evaluasi' => 'draft_penawaran',
                ]);
            }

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
        $evaluasi = EvaluasiVendor::query()
            ->where($kolomFk, $konteks['id'])
            ->where('status_evaluasi', 'draft_penawaran')
            ->orderByDesc('nomor_siklus')
            ->first()
            ?? EvaluasiVendor::query()->where($kolomFk, $konteks['id'])->orderByDesc('nomor_siklus')->first();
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
                'id_kasi_aset' => $user->id_pengguna,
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

    /**
     * Halaman Evaluasi & Perbandingan Vendor Kasi Aset (1 rangkaian 2 tahap + riwayat performa vendor).
     */
    public function index(Request $request): Response
    {
        $daftarVendor = Vendor::query()
            ->orderBy('nama_vendor')
            ->get(['id_vendor', 'nama_vendor', 'kontak', 'alamat']);

        $evaluasiQuery = EvaluasiVendor::query()
            ->with(['vendorTerpilih', 'kasiAset', 'pengajuan'])
            ->whereIn('status_evaluasi', ['pemilihan', 'selesai'])
            ->orderByDesc('created_at')
            ->orderByDesc('id_evaluasi_vendor');

        if ($request->filled('vendor') && is_numeric($request->vendor)) {
            $evaluasiQuery->where('id_vendor_terpilih', (int) $request->vendor);
        }

        if ($request->filled('status') && in_array($request->status, ['pemilihan', 'selesai'], true)) {
            $evaluasiQuery->where('status_evaluasi', $request->status);
        }

        $semuaPengajuanMap = Pengajuan::query()
            ->with('itemPengadaan')
            ->where('jenis_pengajuan', 'pengadaan')
            ->get(['id_pengajuan', 'nomor_pengajuan', 'status'])
            ->keyBy('id_pengajuan');

        $daftarEvaluasi = $evaluasiQuery->get()->map(function (EvaluasiVendor $ev) use ($semuaPengajuanMap) {
            $ids = collect($ev->pengajuan_ids ?: ($ev->id_pengajuan ? [$ev->id_pengajuan] : []))->map(fn ($id) => (int) $id)->values();
            $nomorList = $ids->map(fn ($id) => $semuaPengajuanMap[$id]->nomor_pengajuan ?? "#{$id}")->values()->all();
            $sudahDiteruskanOperator = $ids->contains(function ($id) use ($semuaPengajuanMap) {
                $status = $semuaPengajuanMap[$id]->status ?? null;

                return in_array($status, ['disetujui_pimpinan', 'diproses', 'selesai'], true);
            });
            $bisaUbahVendor = $ev->status_evaluasi === 'pemilihan' && ! $sudahDiteruskanOperator;

            $jumlahItemBelumVendor = 0;
            $pengajuanBelumLengkapVendor = [];
            foreach ($ids as $pid) {
                $pgd = $semuaPengajuanMap[$pid] ?? null;
                if (! $pgd) {
                    continue;
                }
                $belum = $pgd->itemPengadaan
                    ->filter(fn ($it) => ($it->status_persetujuan ?? 'disetujui') !== 'ditolak' && empty($it->id_vendor))
                    ->count();
                if ($belum > 0) {
                    $jumlahItemBelumVendor += $belum;
                    $pengajuanBelumLengkapVendor[] = $pgd->nomor_pengajuan;
                }
            }

            return [
                'id_evaluasi_vendor' => $ev->id_evaluasi_vendor,
                'id_pengajuan' => $ev->id_pengajuan,
                'pengajuan_ids' => $ids->all(),
                'nomor_pengajuan_list' => $nomorList,
                'bisa_ubah_vendor' => $bisaUbahVendor,
                'semua_item_bervendor' => $jumlahItemBelumVendor === 0,
                'jumlah_item_belum_vendor' => $jumlahItemBelumVendor,
                'pengajuan_belum_lengkap_vendor' => $pengajuanBelumLengkapVendor,
                'id_vendor_terpilih' => $ev->id_vendor_terpilih,
                'nama_vendor_terpilih' => $ev->vendorTerpilih?->nama_vendor ?? '-',
                'kasi_nama' => $ev->kasiAset?->nama_lengkap ?? '-',
                'kandidat_vendor' => $ev->kandidat_vendor ?? [],
                'harga_penawaran_terpilih' => (float) $ev->harga_penawaran_terpilih,
                'lama_garansi' => $ev->lama_garansi,
                'metode_pembayaran' => $ev->metode_pembayaran,
                'metode_pembayaran_label' => $ev->metode_pembayaran === 'LS' ? 'LS (Langsung)' : 'GU (Hutang)',
                'estimasi_hari_pengiriman' => (int) $ev->estimasi_hari_pengiriman,
                'alasan_pemilihan' => $ev->alasan_pemilihan,
                'tanggal_pemilihan' => $ev->tanggal_pemilihan?->format('d M Y, H:i') ?? '-',
                'status_evaluasi' => $ev->status_evaluasi,
                'tanggal_diterima' => $ev->tanggal_diterima?->format('d M Y') ?? null,
                'ketepatan_pengiriman' => $ev->ketepatan_pengiriman,
                'kesesuaian_spesifikasi' => $ev->kesesuaian_spesifikasi,
                'kelengkapan_dokumen' => $ev->kelengkapan_dokumen,
                'skor_vendor' => $ev->skor_vendor,
                'catatan_penerimaan' => $ev->catatan_penerimaan,
                'nota_url' => $ev->nota_path ? route('evaluasi-vendor.nota', $ev->id_evaluasi_vendor, false) : null,
                'waktu_evaluasi_penerimaan' => $ev->waktu_evaluasi_penerimaan?->format('d M Y, H:i') ?? null,
            ];
        })->values();

        // Ringkasan performa historis per vendor untuk bahan perbandingan pemesanan berikutnya
        $semuaEvaluasi = EvaluasiVendor::query()
            ->with('vendorTerpilih')
            ->whereIn('status_evaluasi', ['pemilihan', 'selesai'])
            ->whereNotNull('id_vendor_terpilih')
            ->get();
        $performaVendor = $semuaEvaluasi
            ->groupBy('id_vendor_terpilih')
            ->map(function ($group) {
                $terakhir = $group->sortByDesc('created_at')->first();
                $selesai = $group->where('status_evaluasi', 'selesai');
                $tepatWaktu = $selesai->where('ketepatan_pengiriman', 'tepat_waktu')->count();
                $totalSelesai = $selesai->count();

                return [
                    'id_vendor' => $terakhir->id_vendor_terpilih,
                    'nama_vendor' => $terakhir->vendorTerpilih?->nama_vendor ?? '-',
                    'total_dipilih' => $group->count(),
                    'total_selesai' => $totalSelesai,
                    'rata_skor' => $totalSelesai > 0 ? round((float) $selesai->avg('skor_vendor'), 1) : null,
                    'persen_tepat_waktu' => $totalSelesai > 0 ? (int) round(($tepatWaktu / $totalSelesai) * 100) : null,
                    'metode_terakhir' => $terakhir->metode_pembayaran === 'LS' ? 'LS (Langsung)' : 'GU (Hutang)',
                    'garansi_terakhir' => $terakhir->lama_garansi,
                    'estimasi_hari_terakhir' => (int) $terakhir->estimasi_hari_pengiriman,
                    'harga_terakhir' => (float) $terakhir->harga_penawaran_terpilih,
                ];
            })
            ->sortByDesc('rata_skor')
            ->values();

        // Item pengadaan menunggu Kasi Aset (tetap tampilkan pengajuan yang masih memiliki item tanpa vendor)
        $pengadaanMenunggu = Pengajuan::query()
            ->with(['pemohon.unit', 'itemPengadaan.vendor', 'itemPengadaan.kategori'])
            ->where('jenis_pengajuan', 'pengadaan')
            ->where(function ($q) {
                $q->where('status', 'diteruskan_kasi')
                    ->orWhere(function ($sub) {
                        $sub->whereIn('status', ['disetujui_pimpinan', 'diproses'])
                            ->whereHas('itemPengadaan', function ($qi) {
                                $qi->whereNull('id_vendor')
                                    ->where(fn ($s) => $s->whereNull('status_persetujuan')->orWhere('status_persetujuan', '!=', 'ditolak'));
                            });
                    });
            })
            ->orderByDesc('tanggal_pengajuan')
            ->get()
            ->map(function (Pengajuan $p) {
                $itemsAktif = $p->itemPengadaan
                    ->filter(fn ($it) => ($it->status_persetujuan ?? 'disetujui') !== 'ditolak')
                    ->values();

                return [
                    'id_pengajuan' => $p->id_pengajuan,
                    'nomor_pengajuan' => $p->nomor_pengajuan,
                    'unit_nama' => $p->pemohon?->unit?->nama_unit ?? '-',
                    'pemohon_nama' => $p->pemohon?->nama_lengkap ?? '-',
                    'items' => $itemsAktif->map(fn ($it) => [
                        'id_item_pengadaan' => $it->id_item_pengadaan,
                        'nama_barang' => $it->nama_barang,
                        'jumlah' => (int) $it->jumlah,
                        'estimasi_anggaran' => (float) $it->estimasi_anggaran,
                        'id_vendor' => $it->id_vendor,
                        'nama_vendor' => $it->vendor?->nama_vendor,
                    ])->values(),
                ];
            })
            ->filter(fn ($p) => $p['items']->isNotEmpty())
            ->values();

        return Inertia::render('KasiAset/EvaluasiVendor', [
            'daftarEvaluasi' => $daftarEvaluasi,
            'performaVendor' => $performaVendor,
            'daftarVendor' => $daftarVendor,
            'pengadaanMenunggu' => $pengadaanMenunggu,
            'filters' => [
                'vendor' => $request->vendor ?? '',
                'status' => $request->status ?? '',
            ],
        ]);
    }

    /**
     * Tahap 1 Rangkaian Evaluasi: Simpan perbandingan kandidat vendor + alasan pemilihan,
     * sekaligus menetapkan vendor terpilih ke item-item pengadaan yang dicakup.
     */
    public function storePemilihan(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'item_ids' => ['required', 'array', 'min:1'],
            'item_ids.*' => ['integer', 'exists:item_pengadaan,id_item_pengadaan'],
            'id_vendor_terpilih' => ['required', 'integer', 'exists:vendor,id_vendor'],
            'alasan_pemilihan' => ['required', 'string', 'min:5', 'max:2000'],
            'kandidat' => ['required', 'array', 'min:1'],
            'kandidat.*.id_vendor' => ['required', 'integer', 'distinct', 'exists:vendor,id_vendor'],
            'kandidat.*.harga_penawaran' => ['required', 'numeric', 'min:0'],
            'kandidat.*.lama_garansi' => ['required', 'string', 'max:100'],
            'kandidat.*.metode_pembayaran' => ['required', 'string', 'in:LS,GU'],
            'kandidat.*.estimasi_hari_pengiriman' => ['required', 'integer', 'min:1', 'max:365'],
        ], [
            'item_ids.required' => 'Pilih minimal satu item pengadaan yang akan dievaluasi vendornya.',
            'id_vendor_terpilih.required' => 'Pilih satu vendor pemenang dari daftar kandidat.',
            'alasan_pemilihan.required' => 'Alasan pemilihan vendor wajib diisi untuk pertanggungjawaban.',
            'alasan_pemilihan.min' => 'Alasan pemilihan vendor minimal 5 karakter.',
            'kandidat.required' => 'Minimal satu kandidat vendor wajib dimasukkan untuk perbandingan.',
            'kandidat.*.id_vendor.distinct' => 'Vendor yang sama tidak boleh dipilih lebih dari satu kali pada baris kandidat.',
            'kandidat.*.metode_pembayaran.in' => 'Metode pembayaran harus LS (Langsung) atau GU (Hutang).',
        ]);

        $items = ItemPengadaan::query()
            ->with(['pengajuan', 'vendor'])
            ->whereIn('id_item_pengadaan', $validated['item_ids'])
            ->get()
            ->filter(fn ($it) => $it->pengajuan
                && $it->pengajuan->jenis_pengajuan === 'pengadaan'
                && in_array($it->pengajuan->status, ['diteruskan_kasi', 'disetujui_pimpinan', 'diproses'], true)
                && ($it->status_persetujuan ?? 'disetujui') !== 'ditolak');

        if ($items->isEmpty()) {
            return back()->withErrors([
                'item_ids' => 'Tidak ada item pengadaan aktif yang sedang menunggu di Kasi Aset.',
            ]);
        }

        // Tolak jika ada item yang sudah memiliki vendor aktif agar tidak duplikat evaluasi
        $itemSudahBervendor = $items->first(fn ($it) => ! empty($it->id_vendor));
        if ($itemSudahBervendor) {
            $namaVendorLama = $itemSudahBervendor->vendor?->nama_vendor ?? 'vendor terpilih';

            return back()->withErrors([
                'item_ids' => "Item \"{$itemSudahBervendor->nama_barang}\" sudah memiliki vendor ({$namaVendorLama}). Gunakan tombol Ubah Vendor pada riwayat evaluasi jika ingin mengganti vendor.",
            ]);
        }

        $vendorMap = Vendor::query()
            ->whereIn('id_vendor', collect($validated['kandidat'])->pluck('id_vendor')->push($validated['id_vendor_terpilih'])->unique())
            ->pluck('nama_vendor', 'id_vendor');

        $kandidatTerpilih = collect($validated['kandidat'])
            ->first(fn ($k) => (int) $k['id_vendor'] === (int) $validated['id_vendor_terpilih']);

        if (! $kandidatTerpilih) {
            return back()->withErrors([
                'id_vendor_terpilih' => 'Vendor terpilih harus termasuk dalam daftar kandidat vendor yang dibandingkan.',
            ]);
        }

        $kandidatFormatted = collect($validated['kandidat'])->map(fn ($k) => [
            'id_vendor' => (int) $k['id_vendor'],
            'nama_vendor' => $vendorMap[(int) $k['id_vendor']] ?? 'Vendor',
            'harga_penawaran' => (float) $k['harga_penawaran'],
            'lama_garansi' => trim($k['lama_garansi']),
            'metode_pembayaran' => $k['metode_pembayaran'],
            'estimasi_hari_pengiriman' => (int) $k['estimasi_hari_pengiriman'],
            'terpilih' => (int) $k['id_vendor'] === (int) $validated['id_vendor_terpilih'],
        ])->values()->all();

        $pengajuanIds = $items->pluck('id_pengajuan')->unique()->values()->all();

        DB::transaction(function () use ($request, $items, $validated, $kandidatTerpilih, $kandidatFormatted, $pengajuanIds, $vendorMap) {
            foreach ($items as $item) {
                $item->update(['id_vendor' => (int) $validated['id_vendor_terpilih']]);
            }

            $evaluasi = EvaluasiVendor::query()->create([
                'id_pengajuan' => $pengajuanIds[0] ?? null,
                'pengajuan_ids' => $pengajuanIds,
                'id_vendor_terpilih' => (int) $validated['id_vendor_terpilih'],
                'id_kasi_aset' => $request->user()->id_pengguna,
                'kandidat_vendor' => $kandidatFormatted,
                'harga_penawaran_terpilih' => (float) $kandidatTerpilih['harga_penawaran'],
                'lama_garansi' => trim($kandidatTerpilih['lama_garansi']),
                'metode_pembayaran' => $kandidatTerpilih['metode_pembayaran'],
                'estimasi_hari_pengiriman' => (int) $kandidatTerpilih['estimasi_hari_pengiriman'],
                'alasan_pemilihan' => trim($validated['alasan_pemilihan']),
                'tanggal_pemilihan' => now(),
                'status_evaluasi' => 'pemilihan',
            ]);

            $namaVendor = $vendorMap[(int) $validated['id_vendor_terpilih']] ?? 'Vendor';
            ActivityLogger::record(
                'evaluasi_pemilihan_vendor',
                'evaluasi_vendor',
                $evaluasi->id_evaluasi_vendor,
                "Evaluasi pemilihan vendor {$namaVendor} ({$kandidatTerpilih['metode_pembayaran']}, garansi {$kandidatTerpilih['lama_garansi']}, estimasi {$kandidatTerpilih['estimasi_hari_pengiriman']} hari). Alasan: {$validated['alasan_pemilihan']}",
                $request->user()->id_pengguna
            );
        });

        $namaVendor = $vendorMap[(int) $validated['id_vendor_terpilih']] ?? 'Vendor';

        return back()->with(
            'status',
            "Evaluasi pemilihan vendor ({$namaVendor}) tersimpan dan ditetapkan pada {$items->count()} item pengadaan. Lengkapi tahap penerimaan saat barang tiba."
        );
    }

    /**
     * Ubah Vendor & Perbandingan Kandidat pada riwayat evaluasi yang masih di Tahap 1
     * (belum masuk Tahap 2 / belum diteruskan ke Operator) tanpa membuat duplikat riwayat.
     */
    public function updatePemilihan(Request $request, EvaluasiVendor $evaluasiVendor): RedirectResponse
    {
        if ($evaluasiVendor->status_evaluasi !== 'pemilihan') {
            return back()->withErrors([
                'evaluasi' => 'Vendor tidak dapat diubah karena evaluasi sudah masuk Tahap 2 (barang sudah diterima).',
            ]);
        }

        $idsPengajuan = collect($evaluasiVendor->pengajuan_ids ?: ($evaluasiVendor->id_pengajuan ? [$evaluasiVendor->id_pengajuan] : []))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $sudahDiteruskanOperator = Pengajuan::query()
            ->whereIn('id_pengajuan', $idsPengajuan)
            ->whereIn('status', ['disetujui_pimpinan', 'diproses', 'selesai'])
            ->exists();

        if ($sudahDiteruskanOperator) {
            return back()->withErrors([
                'evaluasi' => 'Vendor tidak dapat diubah karena pengajuan terkait sudah diteruskan ke Operator.',
            ]);
        }

        $validated = $request->validate([
            'id_vendor_terpilih' => ['required', 'integer', 'exists:vendor,id_vendor'],
            'alasan_pemilihan' => ['required', 'string', 'min:5', 'max:2000'],
            'kandidat' => ['required', 'array', 'min:1'],
            'kandidat.*.id_vendor' => ['required', 'integer', 'distinct', 'exists:vendor,id_vendor'],
            'kandidat.*.harga_penawaran' => ['required', 'numeric', 'min:0'],
            'kandidat.*.lama_garansi' => ['required', 'string', 'max:100'],
            'kandidat.*.metode_pembayaran' => ['required', 'string', 'in:LS,GU'],
            'kandidat.*.estimasi_hari_pengiriman' => ['required', 'integer', 'min:1', 'max:365'],
        ], [
            'id_vendor_terpilih.required' => 'Pilih satu vendor pemenang dari daftar kandidat.',
            'alasan_pemilihan.required' => 'Alasan pemilihan vendor wajib diisi untuk pertanggungjawaban.',
            'alasan_pemilihan.min' => 'Alasan pemilihan vendor minimal 5 karakter.',
            'kandidat.required' => 'Minimal satu kandidat vendor wajib dimasukkan untuk perbandingan.',
            'kandidat.*.id_vendor.distinct' => 'Vendor yang sama tidak boleh dipilih lebih dari satu kali pada baris kandidat.',
            'kandidat.*.metode_pembayaran.in' => 'Metode pembayaran harus LS (Langsung) atau GU (Hutang).',
        ]);

        $vendorMap = Vendor::query()
            ->whereIn('id_vendor', collect($validated['kandidat'])->pluck('id_vendor')->push($validated['id_vendor_terpilih'])->unique())
            ->pluck('nama_vendor', 'id_vendor');

        $kandidatTerpilih = collect($validated['kandidat'])
            ->first(fn ($k) => (int) $k['id_vendor'] === (int) $validated['id_vendor_terpilih']);

        if (! $kandidatTerpilih) {
            return back()->withErrors([
                'id_vendor_terpilih' => 'Vendor terpilih harus termasuk dalam daftar kandidat vendor yang dibandingkan.',
            ]);
        }

        $kandidatFormatted = collect($validated['kandidat'])->map(fn ($k) => [
            'id_vendor' => (int) $k['id_vendor'],
            'nama_vendor' => $vendorMap[(int) $k['id_vendor']] ?? 'Vendor',
            'harga_penawaran' => (float) $k['harga_penawaran'],
            'lama_garansi' => trim($k['lama_garansi']),
            'metode_pembayaran' => $k['metode_pembayaran'],
            'estimasi_hari_pengiriman' => (int) $k['estimasi_hari_pengiriman'],
            'terpilih' => (int) $k['id_vendor'] === (int) $validated['id_vendor_terpilih'],
        ])->values()->all();

        $idVendorLama = (int) $evaluasiVendor->id_vendor_terpilih;
        $idVendorBaru = (int) $validated['id_vendor_terpilih'];

        DB::transaction(function () use ($request, $evaluasiVendor, $idsPengajuan, $idVendorLama, $idVendorBaru, $validated, $kandidatTerpilih, $kandidatFormatted, $vendorMap) {
            if (! empty($idsPengajuan) && $idVendorLama !== $idVendorBaru) {
                ItemPengadaan::query()
                    ->whereIn('id_pengajuan', $idsPengajuan)
                    ->where('id_vendor', $idVendorLama)
                    ->update(['id_vendor' => $idVendorBaru]);
            }

            $evaluasiVendor->update([
                'id_vendor_terpilih' => $idVendorBaru,
                'kandidat_vendor' => $kandidatFormatted,
                'harga_penawaran_terpilih' => (float) $kandidatTerpilih['harga_penawaran'],
                'lama_garansi' => trim($kandidatTerpilih['lama_garansi']),
                'metode_pembayaran' => $kandidatTerpilih['metode_pembayaran'],
                'estimasi_hari_pengiriman' => (int) $kandidatTerpilih['estimasi_hari_pengiriman'],
                'alasan_pemilihan' => trim($validated['alasan_pemilihan']),
            ]);

            $namaVendor = $vendorMap[$idVendorBaru] ?? 'Vendor';
            ActivityLogger::record(
                'ubah_evaluasi_vendor',
                'evaluasi_vendor',
                $evaluasiVendor->id_evaluasi_vendor,
                "Memperbarui pilihan vendor menjadi {$namaVendor} ({$kandidatTerpilih['metode_pembayaran']}, garansi {$kandidatTerpilih['lama_garansi']}, estimasi {$kandidatTerpilih['estimasi_hari_pengiriman']} hari). Alasan: {$validated['alasan_pemilihan']}",
                $request->user()->id_pengguna
            );
        });

        $namaVendor = $vendorMap[$idVendorBaru] ?? 'Vendor';

        return back()->with('status', "Pilihan vendor pada riwayat evaluasi berhasil diperbarui menjadi {$namaVendor}.");
    }

    /**
     * Tahap 2 Rangkaian Evaluasi: Evaluasi kinerja vendor saat barang diterima oleh Kasi Aset,
     * sekaligus meneruskan pengajuan terkait ke Operator untuk pengecekan fisik & distribusi.
     */
    public function storePenerimaan(Request $request, EvaluasiVendor $evaluasiVendor): RedirectResponse
    {
        if ($evaluasiVendor->status_evaluasi !== 'pemilihan') {
            return back()->withErrors([
                'evaluasi' => 'Evaluasi penerimaan hanya dapat diisi untuk rangkaian evaluasi pengadaan berstatus pemilihan yang belum selesai.',
            ]);
        }

        $aturanTanggalDiterima = ['required', 'date'];
        if ($evaluasiVendor->tanggal_pemilihan) {
            $aturanTanggalDiterima[] = 'after_or_equal:' . $evaluasiVendor->tanggal_pemilihan->format('Y-m-d');
        }

        $validated = $request->validate([
            'tanggal_diterima' => $aturanTanggalDiterima,
            'ketepatan_pengiriman' => ['required', 'string', 'in:tepat_waktu,terlambat'],
            'kesesuaian_spesifikasi' => ['required', 'string', 'in:sesuai,kurang_sesuai,tidak_sesuai'],
            'kelengkapan_dokumen' => ['required', 'string', 'in:lengkap,tidak_lengkap'],
            'skor_vendor' => ['required', 'integer', 'min:1', 'max:5'],
            'catatan_penerimaan' => ['nullable', 'string', 'max:2000'],
            'nota_pembelian' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
            'teruskan_ke_operator' => ['nullable', 'boolean'],
        ], [
            'tanggal_diterima.required' => 'Tanggal aktual barang diterima wajib diisi.',
            'ketepatan_pengiriman.required' => 'Pilih penilaian ketepatan waktu pengiriman.',
            'kesesuaian_spesifikasi.required' => 'Pilih penilaian kesesuaian spesifikasi barang.',
            'kelengkapan_dokumen.required' => 'Pilih penilaian kelengkapan dokumen/faktur.',
            'skor_vendor.required' => 'Berikan skor penilaian vendor (1 sampai 5).',
            'nota_pembelian.mimes' => 'Format nota/faktur harus berupa PDF, JPG, JPEG, atau PNG.',
            'nota_pembelian.max' => 'Ukuran file nota/faktur maksimal 5 MB.',
        ]);

        $teruskan = $request->boolean('teruskan_ke_operator', true);
        $diteruskanCount = 0;

        // Validasi tegas: input Barang Diterima (Tahap 2) terkunci sampai 100% item pengajuan terkait memiliki vendor
        $idsCek = collect($evaluasiVendor->pengajuan_ids ?: ($evaluasiVendor->id_pengajuan ? [$evaluasiVendor->id_pengajuan] : []))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $pengajuanCek = Pengajuan::query()
            ->with('itemPengadaan')
            ->whereIn('id_pengajuan', $idsCek)
            ->where('jenis_pengajuan', 'pengadaan')
            ->get();

        $belumLengkapNomor = [];
        $totalItemBelum = 0;
        foreach ($pengajuanCek as $pgd) {
            $belumCount = $pgd->itemPengadaan
                ->filter(fn ($it) => ($it->status_persetujuan ?? 'disetujui') !== 'ditolak' && empty($it->id_vendor))
                ->count();
            if ($belumCount > 0) {
                $totalItemBelum += $belumCount;
                $belumLengkapNomor[] = $pgd->nomor_pengajuan;
            }
        }

        if ($totalItemBelum > 0) {
            $daftarNomor = implode(', ', $belumLengkapNomor);
            $pesanError = "Pengajuan ({$daftarNomor}) belum dapat dicatat barang diterima atau diteruskan ke Operator karena masih terdapat {$totalItemBelum} item yang belum ditetapkan vendornya. Lengkapi pemilihan vendor untuk seluruh item terlebih dahulu.";

            return back()->withErrors([
                'evaluasi' => $pesanError,
                'teruskan_ke_operator' => $pesanError,
            ]);
        }

        $notaPath = $evaluasiVendor->nota_path;
        if ($request->hasFile('nota_pembelian')) {
            $fileNota = $request->file('nota_pembelian');
            $ext = strtolower($fileNota->getClientOriginalExtension() ?: $fileNota->extension() ?: 'pdf');
            $notaPath = $fileNota->storeAs(
                'nota-penerimaan',
                "eval-{$evaluasiVendor->id_evaluasi_vendor}-" . Str::uuid() . ".{$ext}",
                'public'
            );
        }

        DB::transaction(function () use ($request, $evaluasiVendor, $validated, $teruskan, $idsCek, $notaPath, &$diteruskanCount) {
            $evaluasiVendor->update([
                'status_evaluasi' => 'selesai',
                'tanggal_diterima' => $validated['tanggal_diterima'],
                'ketepatan_pengiriman' => $validated['ketepatan_pengiriman'],
                'kesesuaian_spesifikasi' => $validated['kesesuaian_spesifikasi'],
                'kelengkapan_dokumen' => $validated['kelengkapan_dokumen'],
                'skor_vendor' => (int) $validated['skor_vendor'],
                'catatan_penerimaan' => trim((string) ($validated['catatan_penerimaan'] ?? '')) ?: null,
                'nota_path' => $notaPath,
                'waktu_evaluasi_penerimaan' => now(),
            ]);

            // Tandai item milik vendor terpilih pada pengajuan terkait sudah diterima Kasi Aset
            $updateItemPayload = [
                'tanggal_diterima_kasi' => $validated['tanggal_diterima'],
                'diteruskan_operator_at' => $teruskan ? now() : null,
            ];
            if ($notaPath) {
                $updateItemPayload['nota_path'] = $notaPath;
            }
            ItemPengadaan::query()
                ->whereIn('id_pengajuan', $idsCek)
                ->where('id_vendor', $evaluasiVendor->id_vendor_terpilih)
                ->where(fn ($q) => $q->whereNull('status_persetujuan')->orWhere('status_persetujuan', '!=', 'ditolak'))
                ->update($updateItemPayload);

            if ($teruskan) {
                $ids = collect($evaluasiVendor->pengajuan_ids ?: ($evaluasiVendor->id_pengajuan ? [$evaluasiVendor->id_pengajuan] : []))
                    ->map(fn ($id) => (int) $id)
                    ->unique()
                    ->values()
                    ->all();

                $daftarPengajuan = Pengajuan::query()
                    ->whereIn('id_pengajuan', $ids)
                    ->where('jenis_pengajuan', 'pengadaan')
                    ->where('status', 'diteruskan_kasi')
                    ->get();

                $namaVendor = $evaluasiVendor->vendorTerpilih?->nama_vendor ?? 'Vendor';
                $catatanBase = trim((string) ($validated['catatan_penerimaan'] ?? ''));
                $catatanLengkap = ($catatanBase !== '' ? "{$catatanBase} " : '')
                    . "[Barang Diterima Kasi & Evaluasi Vendor: {$namaVendor}, Skor {$validated['skor_vendor']}/5, Pengiriman: {$validated['ketepatan_pengiriman']}]";

                foreach ($daftarPengajuan as $pengajuan) {
                    // Jangan pindahkan status pengajuan keluar dari 'diteruskan_kasi' bila masih ada item lain yang belum punya vendor
                    $pengajuan->loadMissing('itemPengadaan');
                    $adaItemBelumVendor = $pengajuan->itemPengadaan
                        ->filter(fn ($it) => ($it->status_persetujuan ?? 'disetujui') !== 'ditolak')
                        ->contains(fn ($it) => empty($it->id_vendor));

                    if ($adaItemBelumVendor) {
                        continue;
                    }

                    $this->statusService->catatDisposisiKasiAset(
                        $pengajuan,
                        $request->user()->id_pengguna,
                        $catatanLengkap
                    );
                    $diteruskanCount++;
                }
            }

            ActivityLogger::record(
                'evaluasi_penerimaan_vendor',
                'evaluasi_vendor',
                $evaluasiVendor->id_evaluasi_vendor,
                "Evaluasi penerimaan barang selesai (Skor {$validated['skor_vendor']}/5, {$validated['ketepatan_pengiriman']}, {$validated['kesesuaian_spesifikasi']}).",
                $request->user()->id_pengguna
            );
        });

        $pesan = $diteruskanCount > 0
            ? "Evaluasi penerimaan vendor selesai disimpan dan {$diteruskanCount} pengajuan pengadaan otomatis diteruskan ke Operator untuk pengecekan & distribusi."
            : 'Evaluasi penerimaan vendor berhasil disimpan.';

        return back()->with('status', $pesan);
    }

    /**
     * Tampilkan file Nota / Faktur Pembelian yang diunggah pada Evaluasi Vendor (Tahap 2).
     */
    public function lihatNota(EvaluasiVendor $evaluasiVendor): BinaryFileResponse
    {
        if (! $evaluasiVendor->nota_path || ! Storage::disk('public')->exists($evaluasiVendor->nota_path)) {
            abort(404, 'Berkas nota pembelian tidak ditemukan.');
        }

        return response()->file(Storage::disk('public')->path($evaluasiVendor->nota_path));
    }
}
