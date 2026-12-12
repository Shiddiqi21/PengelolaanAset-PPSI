<?php

namespace App\Http\Controllers;

use App\Models\ItemPerbaikan;
use App\Models\KebutuhanBarangPerbaikan;
use App\Models\PemeliharaanAset;
use App\Models\RiwayatKebutuhanBarang;
use App\Models\RiwayatStatusPengajuan;
use App\Services\ActivityLogger;
use App\Support\StatusPekerjaanTeknisi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class KebutuhanBarangPerbaikanController extends Controller
{
    /**
     * Teknisi mengajukan kebutuhan barang tambahan pada item perbaikan.
     */
    public function store(Request $request, ItemPerbaikan $itemPerbaikan): RedirectResponse
    {
        return $this->simpanPengajuan($request, $itemPerbaikan, isPerbaikan: true);
    }

    /**
     * Teknisi mengajukan kebutuhan barang tambahan pada jadwal pemeliharaan berkala.
     */
    public function storePemeliharaan(Request $request, PemeliharaanAset $pemeliharaan): RedirectResponse
    {
        return $this->simpanPengajuan($request, $pemeliharaan, isPerbaikan: false);
    }

    private function simpanPengajuan(Request $request, ItemPerbaikan|PemeliharaanAset $entitas, bool $isPerbaikan): RedirectResponse
    {
        $user = $request->user();
        $idTeknisiPemilik = $isPerbaikan ? (int) $entitas->id_teknisi : (int) $entitas->id_pelaksana;

        if ($idTeknisiPemilik !== (int) $user->id_pengguna) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengajukan kebutuhan barang pada pekerjaan ini.');
        }

        $statusSaatIni = $isPerbaikan ? (string) $entitas->status_perbaikan : (string) $entitas->status;
        $statusBolehAjukan = array_merge(
            StatusPekerjaanTeknisi::STATUS_TEKNISI_DAPAT_PROSES,
            [StatusPekerjaanTeknisi::STATUS_MENUNGGU_TINDAK_LANJUT_KASI]
        );
        if (! in_array($statusSaatIni, $statusBolehAjukan, true)) {
            abort(422, 'Pengajuan kebutuhan barang hanya dapat dilakukan pada pekerjaan yang masih aktif.');
        }

        $validated = $this->validasiInputBarang($request);

        $entitas->loadMissing($isPerbaikan ? ['evaluasiVendor', 'aset', 'pengajuan'] : ['evaluasiVendor', 'aset']);
        $idVendorAktif = $entitas->id_vendor ?? $entitas->evaluasiVendor?->id_vendor_terpilih;
        $jalur = $this->resolveJalurEntitas($entitas, $isPerbaikan, $idVendorAktif);

        if ($jalur === null) {
            return back()->withErrors([
                'penyedia_barang' => 'Pilih jalur pengerjaan terlebih dahulu (Kerjakan Sendiri atau Butuh Bantuan Vendor) sebelum mengajukan kebutuhan barang.',
            ]);
        }

        if ($jalur === 'internal' && $validated['penyedia_barang'] === KebutuhanBarangPerbaikan::PENYEDIA_VENDOR) {
            return back()->withErrors([
                'penyedia_barang' => 'Pada jalur Kerjakan Sendiri, pengadaan barang hanya dapat diajukan melalui pihak fakultas.',
            ]);
        }

        if ($validated['penyedia_barang'] === KebutuhanBarangPerbaikan::PENYEDIA_VENDOR && ! $idVendorAktif) {
            return back()->withErrors([
                'penyedia_barang' => 'Penyedia vendor hanya dapat dipilih apabila Kasi Aset sudah menetapkan vendor pada pekerjaan ini.',
            ]);
        }

        if ($jalur === 'vendor' && ! $idVendorAktif) {
            return back()->withErrors([
                'penyedia_barang' => 'Tunggu Kasi Aset menetapkan vendor sebelum mengajukan kebutuhan barang tambahan pada jalur vendor.',
            ]);
        }

        $dokumenPath = null;
        if ($request->hasFile('dokumen_pendukung')) {
            $dokumenPath = $request->file('dokumen_pendukung')->store('kebutuhan-barang', 'public');
        }

        DB::transaction(function () use ($entitas, $isPerbaikan, $validated, $user, $idVendorAktif, $dokumenPath) {
            $kolomFk = $isPerbaikan ? 'id_item_perbaikan' : 'id_pemeliharaan';
            $lockedEntitas = $isPerbaikan
                ? ItemPerbaikan::query()->where('id_item_perbaikan', $entitas->id_item_perbaikan)->lockForUpdate()->firstOrFail()
                : PemeliharaanAset::query()->where('id_pemeliharaan', $entitas->id_pemeliharaan)->lockForUpdate()->firstOrFail();

            $kebutuhan = KebutuhanBarangPerbaikan::query()->create([
                $kolomFk => $lockedEntitas->getKey(),
                'id_evaluasi_vendor' => $lockedEntitas->evaluasiVendor?->id_evaluasi_vendor,
                'id_vendor' => $validated['penyedia_barang'] === KebutuhanBarangPerbaikan::PENYEDIA_VENDOR
                    ? $idVendorAktif
                    : null,
                'id_teknisi' => $user->id_pengguna,
                'penyedia_barang' => $validated['penyedia_barang'],
                'nama_barang' => $validated['nama_barang'],
                'spesifikasi' => $validated['spesifikasi'] ?? null,
                'jumlah' => (int) $validated['jumlah'],
                'alasan_kebutuhan' => $validated['alasan_kebutuhan'],
                'perkiraan_harga' => $validated['perkiraan_harga'] ?? null,
                'dokumen_pendukung_path' => $dokumenPath,
                'status_pengadaan' => KebutuhanBarangPerbaikan::STATUS_MENUNGGU_PERSETUJUAN,
                'diajukan_pada' => now(),
            ]);

            $statusKolom = $isPerbaikan ? 'status_perbaikan' : 'status';
            $lockedEntitas->update([
                $statusKolom => StatusPekerjaanTeknisi::STATUS_MENUNGGU_TINDAK_LANJUT_KASI,
                'jenis_tindak_lanjut' => StatusPekerjaanTeknisi::TINDAK_BUTUH_PENGADAAN,
                'alasan_tindak_lanjut' => "Pengajuan barang tambahan ({$validated['nama_barang']} x{$validated['jumlah']}): {$validated['alasan_kebutuhan']}",
            ]);

            $labelPenyedia = $validated['penyedia_barang'] === KebutuhanBarangPerbaikan::PENYEDIA_VENDOR
                ? 'Vendor Penanggung Jawab'
                : 'Pengadaan Fakultas';

            RiwayatKebutuhanBarang::catat(
                idKebutuhanBarang: $kebutuhan->id_kebutuhan_barang,
                pengguna: $user,
                aksi: 'ajukan',
                statusSebelum: null,
                statusSesudah: KebutuhanBarangPerbaikan::STATUS_MENUNGGU_PERSETUJUAN,
                catatan: "Mengajukan {$kebutuhan->nama_barang} ({$kebutuhan->jumlah} unit) via {$labelPenyedia}. Alasan: {$kebutuhan->alasan_kebutuhan}",
                nilaiBiaya: $kebutuhan->perkiraan_harga !== null ? (float) $kebutuhan->perkiraan_harga : null,
            );

            if ($isPerbaikan && $lockedEntitas->pengajuan) {
                $lockedEntitas->pengajuan->update(['status' => 'diproses']);
                RiwayatStatusPengajuan::query()->create([
                    'id_pengajuan' => $lockedEntitas->pengajuan->id_pengajuan,
                    'id_pengguna' => $user->id_pengguna,
                    'status_baru' => 'diproses',
                    'catatan' => "Teknisi ({$user->nama_lengkap}) mengajukan kebutuhan barang tambahan '{$kebutuhan->nama_barang}' ({$labelPenyedia}) untuk {$lockedEntitas->aset?->nama_barang}.",
                    'waktu' => now(),
                ]);
            }

            ActivityLogger::record(
                'ajukan_kebutuhan_barang_perbaikan',
                'kebutuhan_barang_perbaikan',
                $kebutuhan->id_kebutuhan_barang,
                "Teknisi {$user->nama_lengkap} mengajukan barang tambahan '{$kebutuhan->nama_barang}' ({$labelPenyedia}) pada " . ($isPerbaikan ? 'perbaikan' : 'pemeliharaan') . " #{$lockedEntitas->getKey()}",
                $user->id_pengguna
            );
        });

        return back()->with('status', 'Pengajuan kebutuhan barang tambahan berhasil dikirim ke Kasi Aset untuk persetujuan.');
    }

    /**
     * Teknisi memperbaiki / melengkapi pengajuan kebutuhan barang yang diminta revisi oleh Kasi Aset.
     */
    public function perbaiki(Request $request, KebutuhanBarangPerbaikan $kebutuhanBarang): RedirectResponse
    {
        $user = $request->user();
        $kebutuhanBarang->loadMissing(['itemPerbaikan.evaluasiVendor', 'pemeliharaan.evaluasiVendor']);
        $isPerbaikan = $kebutuhanBarang->id_item_perbaikan !== null;
        $entitas = $isPerbaikan ? $kebutuhanBarang->itemPerbaikan : $kebutuhanBarang->pemeliharaan;
        $idPemilik = $entitas ? ($isPerbaikan ? (int) $entitas->id_teknisi : (int) $entitas->id_pelaksana) : 0;

        if (! $entitas || $idPemilik !== (int) $user->id_pengguna) {
            abort(403, 'Anda tidak memiliki hak akses untuk memperbaiki pengajuan barang ini.');
        }

        if ($kebutuhanBarang->status_pengadaan !== KebutuhanBarangPerbaikan::STATUS_PERLU_REVISI) {
            abort(422, 'Pengajuan barang ini tidak sedang berada pada status perlu perbaikan.');
        }

        $validated = $this->validasiInputBarang($request);
        $idVendorAktif = $entitas->id_vendor ?? $entitas->evaluasiVendor?->id_vendor_terpilih;

        if ($validated['penyedia_barang'] === KebutuhanBarangPerbaikan::PENYEDIA_VENDOR && ! $idVendorAktif) {
            return back()->withErrors([
                'penyedia_barang' => 'Penyedia vendor hanya dapat dipilih apabila vendor sudah ditetapkan.',
            ]);
        }

        $dokumenPath = $kebutuhanBarang->dokumen_pendukung_path;
        if ($request->hasFile('dokumen_pendukung')) {
            $dokumenPath = $request->file('dokumen_pendukung')->store('kebutuhan-barang', 'public');
        }

        DB::transaction(function () use ($kebutuhanBarang, $entitas, $isPerbaikan, $validated, $user, $idVendorAktif, $dokumenPath) {
            $statusSebelum = $kebutuhanBarang->status_pengadaan;

            $kebutuhanBarang->update([
                'penyedia_barang' => $validated['penyedia_barang'],
                'id_vendor' => $validated['penyedia_barang'] === KebutuhanBarangPerbaikan::PENYEDIA_VENDOR
                    ? $idVendorAktif
                    : null,
                'nama_barang' => $validated['nama_barang'],
                'spesifikasi' => $validated['spesifikasi'] ?? null,
                'jumlah' => (int) $validated['jumlah'],
                'alasan_kebutuhan' => $validated['alasan_kebutuhan'],
                'perkiraan_harga' => $validated['perkiraan_harga'] ?? null,
                'dokumen_pendukung_path' => $dokumenPath,
                'status_pengadaan' => KebutuhanBarangPerbaikan::STATUS_MENUNGGU_PERSETUJUAN,
                'alasan_penolakan' => null,
            ]);

            $statusKolom = $isPerbaikan ? 'status_perbaikan' : 'status';
            $entitas->update([
                $statusKolom => StatusPekerjaanTeknisi::STATUS_MENUNGGU_TINDAK_LANJUT_KASI,
                'jenis_tindak_lanjut' => StatusPekerjaanTeknisi::TINDAK_BUTUH_PENGADAAN,
            ]);

            RiwayatKebutuhanBarang::catat(
                idKebutuhanBarang: $kebutuhanBarang->id_kebutuhan_barang,
                pengguna: $user,
                aksi: 'perbaiki_pengajuan',
                statusSebelum: $statusSebelum,
                statusSesudah: KebutuhanBarangPerbaikan::STATUS_MENUNGGU_PERSETUJUAN,
                catatan: "Pengajuan diperbaiki & dikirim ulang: {$validated['nama_barang']} ({$validated['jumlah']} unit).",
                nilaiBiaya: $kebutuhanBarang->perkiraan_harga !== null ? (float) $kebutuhanBarang->perkiraan_harga : null,
            );
        });

        return back()->with('status', 'Perbaikan pengajuan barang berhasil dikirim ulang ke Kasi Aset.');
    }

    /**
     * Kasi Aset memproses persetujuan, penolakan, permintaan revisi, atau status ketersediaan barang tambahan.
     */
    public function prosesKasi(Request $request, KebutuhanBarangPerbaikan $kebutuhanBarang): RedirectResponse
    {
        $kebutuhanBarang->loadMissing(['itemPerbaikan.aset', 'itemPerbaikan.pengajuan', 'pemeliharaan.aset', 'vendor']);
        $isPerbaikan = $kebutuhanBarang->id_item_perbaikan !== null;
        $entitas = $isPerbaikan ? $kebutuhanBarang->itemPerbaikan : $kebutuhanBarang->pemeliharaan;
        if (! $entitas) {
            abort(404, 'Pekerjaan terkait pengajuan barang ini tidak ditemukan.');
        }

        $validated = $request->validate([
            'keputusan' => ['required', 'in:setujui,tolak,minta_revisi,tersedia'],
            'biaya_disetujui' => ['nullable', 'numeric', 'min:0'],
            'catatan_kasi' => ['nullable', 'string', 'max:1500'],
            'alasan_penolakan' => ['nullable', 'string', 'max:1500'],
        ], [
            'keputusan.required' => 'Pilih keputusan untuk pengajuan barang ini.',
            'keputusan.in' => 'Keputusan tidak valid.',
            'biaya_disetujui.numeric' => 'Biaya disetujui harus berupa angka.',
            'biaya_disetujui.min' => 'Biaya disetujui tidak boleh negatif.',
        ]);

        $keputusan = $validated['keputusan'];
        $statusSaatIni = $kebutuhanBarang->status_pengadaan;

        if (in_array($keputusan, ['setujui', 'tolak', 'minta_revisi'], true)
            && $statusSaatIni !== KebutuhanBarangPerbaikan::STATUS_MENUNGGU_PERSETUJUAN) {
            abort(422, 'Pengajuan barang ini tidak sedang menunggu persetujuan Kasi Aset.');
        }

        if ($keputusan === 'tersedia'
            && ! in_array($statusSaatIni, [KebutuhanBarangPerbaikan::STATUS_DISETUJUI, KebutuhanBarangPerbaikan::STATUS_SEDANG_DIADAKAN], true)) {
            abort(422, 'Hanya barang yang sudah disetujui atau sedang diadakan yang dapat ditandai tersedia.');
        }

        if ($keputusan === 'tolak' && trim((string) ($validated['alasan_penolakan'] ?? '')) === '') {
            return back()->withErrors([
                'alasan_penolakan' => 'Alasan penolakan wajib diisi saat menolak pengajuan barang.',
            ]);
        }

        if ($keputusan === 'minta_revisi' && trim((string) ($validated['catatan_kasi'] ?? '')) === '') {
            return back()->withErrors([
                'catatan_kasi' => 'Catatan perbaikan wajib diisi saat meminta teknisi melengkapi pengajuan.',
            ]);
        }

        $biayaDisetujui = $validated['biaya_disetujui'] ?? $kebutuhanBarang->perkiraan_harga;
        if ($keputusan === 'setujui'
            && $kebutuhanBarang->penyedia_barang === KebutuhanBarangPerbaikan::PENYEDIA_VENDOR
            && ($biayaDisetujui === null || $biayaDisetujui === '')) {
            return back()->withErrors([
                'biaya_disetujui' => 'Biaya tambahan vendor wajib dicatat dan disetujui sebelum disetujui.',
            ]);
        }

        $user = $request->user();

        DB::transaction(function () use ($kebutuhanBarang, $entitas, $isPerbaikan, $keputusan, $validated, $biayaDisetujui, $user, $statusSaatIni) {
            $lockedKebutuhan = KebutuhanBarangPerbaikan::query()
                ->where('id_kebutuhan_barang', $kebutuhanBarang->id_kebutuhan_barang)
                ->lockForUpdate()
                ->firstOrFail();

            $kolomFk = $isPerbaikan ? 'id_item_perbaikan' : 'id_pemeliharaan';
            $lockedEntitas = $isPerbaikan
                ? ItemPerbaikan::query()->where('id_item_perbaikan', $entitas->id_item_perbaikan)->lockForUpdate()->firstOrFail()
                : PemeliharaanAset::query()->where('id_pemeliharaan', $entitas->id_pemeliharaan)->lockForUpdate()->firstOrFail();

            if ($keputusan === 'setujui') {
                $statusBaru = $lockedKebutuhan->penyedia_barang === KebutuhanBarangPerbaikan::PENYEDIA_VENDOR
                    ? KebutuhanBarangPerbaikan::STATUS_DISETUJUI
                    : KebutuhanBarangPerbaikan::STATUS_SEDANG_DIADAKAN;

                $lockedKebutuhan->update([
                    'status_pengadaan' => $statusBaru,
                    'biaya_disetujui' => $biayaDisetujui !== '' ? $biayaDisetujui : null,
                    'id_kasi_penyetuju' => $user->id_pengguna,
                    'catatan_kasi' => $validated['catatan_kasi'] ?? null,
                    'diputuskan_pada' => now(),
                ]);

                $pesanCatatan = $lockedKebutuhan->penyedia_barang === KebutuhanBarangPerbaikan::PENYEDIA_VENDOR
                    ? 'Pengadaan melalui vendor disetujui.' . (! empty($validated['catatan_kasi']) ? " Catatan: {$validated['catatan_kasi']}" : '')
                    : 'Pengadaan oleh fakultas disetujui dan berstatus sedang diadakan.' . (! empty($validated['catatan_kasi']) ? " Catatan: {$validated['catatan_kasi']}" : '');
            } elseif ($keputusan === 'tolak') {
                $statusBaru = KebutuhanBarangPerbaikan::STATUS_DITOLAK;
                $lockedKebutuhan->update([
                    'status_pengadaan' => $statusBaru,
                    'id_kasi_penyetuju' => $user->id_pengguna,
                    'alasan_penolakan' => $validated['alasan_penolakan'],
                    'catatan_kasi' => $validated['catatan_kasi'] ?? null,
                    'diputuskan_pada' => now(),
                ]);
                $pesanCatatan = "Pengajuan ditolak. Alasan: {$validated['alasan_penolakan']}";
            } elseif ($keputusan === 'minta_revisi') {
                $statusBaru = KebutuhanBarangPerbaikan::STATUS_PERLU_REVISI;
                $lockedKebutuhan->update([
                    'status_pengadaan' => $statusBaru,
                    'id_kasi_penyetuju' => $user->id_pengguna,
                    'catatan_kasi' => $validated['catatan_kasi'],
                    'diputuskan_pada' => now(),
                ]);
                $pesanCatatan = "Diminta perbaikan pengajuan: {$validated['catatan_kasi']}";
            } else {
                $statusBaru = KebutuhanBarangPerbaikan::STATUS_TERSEDIA;
                $lockedKebutuhan->update([
                    'status_pengadaan' => $statusBaru,
                    'id_kasi_penyetuju' => $lockedKebutuhan->id_kasi_penyetuju ?? $user->id_pengguna,
                    'catatan_kasi' => ! empty($validated['catatan_kasi']) ? $validated['catatan_kasi'] : $lockedKebutuhan->catatan_kasi,
                    'tersedia_pada' => now(),
                ]);
                $pesanCatatan = 'Barang telah tersedia dan siap digunakan oleh teknisi.' . (! empty($validated['catatan_kasi']) ? " Catatan: {$validated['catatan_kasi']}" : '');
            }

            RiwayatKebutuhanBarang::catat(
                idKebutuhanBarang: $lockedKebutuhan->id_kebutuhan_barang,
                pengguna: $user,
                aksi: $keputusan,
                statusSebelum: $statusSaatIni,
                statusSesudah: $statusBaru,
                catatan: $pesanCatatan,
                nilaiBiaya: $lockedKebutuhan->biaya_disetujui !== null ? (float) $lockedKebutuhan->biaya_disetujui : null,
            );

            $masihMenungguKasi = KebutuhanBarangPerbaikan::query()
                ->where($kolomFk, $lockedEntitas->getKey())
                ->where('status_pengadaan', KebutuhanBarangPerbaikan::STATUS_MENUNGGU_PERSETUJUAN)
                ->exists();

            $statusKolom = $isPerbaikan ? 'status_perbaikan' : 'status';
            $statusLanjut = $isPerbaikan
                ? StatusPekerjaanTeknisi::STATUS_DALAM_PERBAIKAN
                : StatusPekerjaanTeknisi::STATUS_DALAM_PROSES;

            if (! $masihMenungguKasi && $lockedEntitas->{$statusKolom} === StatusPekerjaanTeknisi::STATUS_MENUNGGU_TINDAK_LANJUT_KASI) {
                $lockedEntitas->update([
                    $statusKolom => $statusLanjut,
                    'catatan_kasi' => $validated['catatan_kasi'] ?? $validated['alasan_penolakan'] ?? $lockedEntitas->catatan_kasi,
                ]);
            }

            ActivityLogger::record(
                'proses_kebutuhan_barang_kasi',
                'kebutuhan_barang_perbaikan',
                $lockedKebutuhan->id_kebutuhan_barang,
                "Kasi Aset ({$user->nama_lengkap}) memproses kebutuhan barang '{$lockedKebutuhan->nama_barang}': {$keputusan} -> {$statusBaru}",
                $user->id_pengguna
            );
        });

        return back()->with('status', 'Keputusan kebutuhan barang tambahan berhasil disimpan.');
    }

    /**
     * Sajikan dokumen pendukung kebutuhan barang secara terotorisasi.
     */
    public function lihatDokumen(Request $request, KebutuhanBarangPerbaikan $kebutuhanBarang): BinaryFileResponse|StreamedResponse
    {
        $kebutuhanBarang->loadMissing(['itemPerbaikan', 'pemeliharaan']);
        $user = $request->user();
        $idPemilik = $kebutuhanBarang->itemPerbaikan
            ? (int) $kebutuhanBarang->itemPerbaikan->id_teknisi
            : ($kebutuhanBarang->pemeliharaan ? (int) $kebutuhanBarang->pemeliharaan->id_pelaksana : 0);

        $berhak = $user->hasAnyRole('kasi-aset', 'operator', 'kepala-kantor', 'pimpinan', 'pimpinan1', 'pimpinan2')
            || ($idPemilik > 0 && $idPemilik === (int) $user->id_pengguna);

        if (! $berhak) {
            abort(403, 'Anda tidak memiliki hak akses untuk membuka dokumen pendukung kebutuhan barang ini.');
        }

        $disk = Storage::disk('public');
        if (! $kebutuhanBarang->dokumen_pendukung_path || ! $disk->exists($kebutuhanBarang->dokumen_pendukung_path)) {
            abort(404, 'Dokumen pendukung kebutuhan barang tidak ditemukan.');
        }

        $mimeType = $disk->mimeType($kebutuhanBarang->dokumen_pendukung_path) ?: 'application/octet-stream';
        $namaFile = basename($kebutuhanBarang->dokumen_pendukung_path);

        return $disk->response($kebutuhanBarang->dokumen_pendukung_path, $namaFile, [
            'Content-Type' => $mimeType,
        ], 'inline');
    }

    /**
     * @return array<string, mixed>
     */
    private function validasiInputBarang(Request $request): array
    {
        return $request->validate([
            'penyedia_barang' => ['required', 'in:vendor,fakultas'],
            'nama_barang' => ['required', 'string', 'max:150'],
            'spesifikasi' => ['nullable', 'string', 'max:1500'],
            'jumlah' => ['required', 'integer', 'min:1', 'max:1000'],
            'alasan_kebutuhan' => ['required', 'string', 'max:1500'],
            'perkiraan_harga' => ['nullable', 'numeric', 'min:0'],
            'dokumen_pendukung' => ['nullable', 'file', 'mimes:jpeg,jpg,png,webp,pdf', 'max:5120'],
        ], [
            'penyedia_barang.required' => 'Pilih pihak penyedia barang (Vendor atau Pengadaan Fakultas).',
            'penyedia_barang.in' => 'Pilihan penyedia barang tidak valid.',
            'nama_barang.required' => 'Nama barang atau komponen wajib diisi.',
            'jumlah.required' => 'Jumlah barang wajib diisi.',
            'jumlah.integer' => 'Jumlah barang harus berupa bilangan bulat.',
            'jumlah.min' => 'Jumlah barang minimal 1.',
            'alasan_kebutuhan.required' => 'Alasan atau fungsi barang wajib diisi.',
            'perkiraan_harga.numeric' => 'Perkiraan harga harus berupa angka.',
            'perkiraan_harga.min' => 'Perkiraan harga tidak boleh negatif.',
            'dokumen_pendukung.mimes' => 'Dokumen pendukung harus berformat JPG, JPEG, PNG, WEBP, atau PDF.',
            'dokumen_pendukung.max' => 'Ukuran dokumen pendukung maksimal 5 MB.',
        ]);
    }

    private function resolveJalurEntitas(ItemPerbaikan|PemeliharaanAset $entitas, bool $isPerbaikan, ?int $idVendorAktif): ?string
    {
        if (in_array($entitas->jalur_pengerjaan, ['internal', 'vendor'], true)) {
            return $entitas->jalur_pengerjaan;
        }

        if ($idVendorAktif || ($isPerbaikan && $entitas->perlu_vendor) || $entitas->jenis_tindak_lanjut === StatusPekerjaanTeknisi::TINDAK_BUTUH_VENDOR) {
            return 'vendor';
        }

        $statusSaatIni = $isPerbaikan ? $entitas->status_perbaikan : $entitas->status;
        if (in_array($entitas->jenis_tindak_lanjut, [StatusPekerjaanTeknisi::TINDAK_KERJAKAN_SENDIRI, StatusPekerjaanTeknisi::TINDAK_BUTUH_PENGADAAN], true)
            || $statusSaatIni === StatusPekerjaanTeknisi::STATUS_DALAM_PENGERJAAN) {
            return 'internal';
        }

        return null;
    }

    /**
     * Format daftar kebutuhan barang untuk dikirim ke frontend.
     *
     * @param  iterable<KebutuhanBarangPerbaikan>  $daftar
     * @return list<array<string, mixed>>
     */
    public static function formatDaftar(iterable $daftar): array
    {
        $hasil = [];
        foreach ($daftar as $kb) {
            $meta = self::metaStatus($kb->status_pengadaan);
            $hasil[] = [
                'id_kebutuhan_barang' => $kb->id_kebutuhan_barang,
                'id_item_perbaikan' => $kb->id_item_perbaikan,
                'id_pemeliharaan' => $kb->id_pemeliharaan,
                'id_evaluasi_vendor' => $kb->id_evaluasi_vendor,
                'id_vendor' => $kb->id_vendor,
                'nama_vendor' => $kb->vendor?->nama_vendor,
                'penyedia_barang' => $kb->penyedia_barang,
                'penyedia_label' => $kb->penyedia_barang === KebutuhanBarangPerbaikan::PENYEDIA_VENDOR
                    ? 'Vendor Penanggung Jawab'
                    : 'Pengadaan Fakultas',
                'nama_barang' => $kb->nama_barang,
                'spesifikasi' => $kb->spesifikasi,
                'jumlah' => (int) $kb->jumlah,
                'alasan_kebutuhan' => $kb->alasan_kebutuhan,
                'perkiraan_harga' => $kb->perkiraan_harga !== null ? (float) $kb->perkiraan_harga : null,
                'biaya_disetujui' => $kb->biaya_disetujui !== null ? (float) $kb->biaya_disetujui : null,
                'dokumen_url' => $kb->dokumen_pendukung_path
                    ? route('perbaikan.kebutuhan-barang.dokumen', $kb->id_kebutuhan_barang, false)
                    : null,
                'status_pengadaan' => $kb->status_pengadaan,
                'status_label' => $meta['label'],
                'status_nada' => $meta['nada'],
                'catatan_kasi' => $kb->catatan_kasi,
                'alasan_penolakan' => $kb->alasan_penolakan,
                'teknisi_nama' => $kb->teknisi?->nama_lengkap,
                'kasi_nama' => $kb->kasiPenyetuju?->nama_lengkap,
                'diajukan_pada' => $kb->diajukan_pada?->format('d M Y, H:i'),
                'diputuskan_pada' => $kb->diputuskan_pada?->format('d M Y, H:i'),
                'tersedia_pada' => $kb->tersedia_pada?->format('d M Y, H:i'),
                'menghalangi_selesai' => in_array($kb->status_pengadaan, KebutuhanBarangPerbaikan::STATUS_MENGHALANGI_SELESAI, true),
                'riwayat' => $kb->riwayat->map(fn (RiwayatKebutuhanBarang $r) => [
                    'id_riwayat_kebutuhan' => $r->id_riwayat_kebutuhan,
                    'aksi' => $r->aksi,
                    'status_sebelum' => $r->status_sebelum,
                    'status_sesudah' => $r->status_sesudah,
                    'status_sesudah_label' => self::metaStatus($r->status_sesudah)['label'],
                    'nilai_biaya' => $r->nilai_biaya !== null ? (float) $r->nilai_biaya : null,
                    'catatan' => $r->catatan,
                    'pengguna_nama' => $r->pengguna?->nama_lengkap ?? 'Sistem',
                    'peran_pengguna' => $r->peran_pengguna,
                    'waktu' => $r->waktu?->format('d M Y, H:i') ?? '-',
                ])->values()->all(),
            ];
        }

        return $hasil;
    }

    /**
     * @return array{label: string, nada: string}
     */
    public static function metaStatus(?string $status): array
    {
        return match ($status) {
            KebutuhanBarangPerbaikan::STATUS_MENUNGGU_PERSETUJUAN => ['label' => 'Menunggu Persetujuan', 'nada' => 'peringatan'],
            KebutuhanBarangPerbaikan::STATUS_PERLU_REVISI => ['label' => 'Perlu Revisi Pengajuan', 'nada' => 'peringatan'],
            KebutuhanBarangPerbaikan::STATUS_DISETUJUI => ['label' => 'Disetujui (Vendor)', 'nada' => 'info'],
            KebutuhanBarangPerbaikan::STATUS_SEDANG_DIADAKAN => ['label' => 'Sedang Diadakan (Fakultas)', 'nada' => 'info'],
            KebutuhanBarangPerbaikan::STATUS_TERSEDIA => ['label' => 'Barang Tersedia', 'nada' => 'sukses'],
            KebutuhanBarangPerbaikan::STATUS_DITOLAK => ['label' => 'Ditolak', 'nada' => 'bahaya'],
            default => ['label' => $status ? ucfirst(str_replace('_', ' ', $status)) : '-', 'nada' => 'netral'],
        };
    }
}
