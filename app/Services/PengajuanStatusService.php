<?php

namespace App\Services;

use App\Models\Pengajuan;
use App\Models\RiwayatStatusPengajuan;
use Illuminate\Support\Facades\DB;

class PengajuanStatusService
{
    public function ubahStatus(
        Pengajuan $pengajuan,
        string $statusBaru,
        int $idPengguna,
        ?string $catatan = null
    ): RiwayatStatusPengajuan {
        return DB::transaction(function () use ($pengajuan, $statusBaru, $idPengguna, $catatan) {
            $pengajuan->update(['status' => $statusBaru]);

            $riwayat = RiwayatStatusPengajuan::query()->create([
                'id_pengajuan' => $pengajuan->id_pengajuan,
                'id_pengguna' => $idPengguna,
                'status_baru' => $statusBaru,
                'catatan' => $catatan ?: "Status diubah menjadi {$statusBaru}",
                'waktu' => now(),
            ]);

            ActivityLogger::record(
                'ubah_status',
                'pengajuan',
                $pengajuan->id_pengajuan,
                "Status diubah ke {$statusBaru}. Catatan: {$catatan}",
                $idPengguna
            );

            return $riwayat;
        });
    }

    public function kirimDraft(
        Pengajuan $pengajuan,
        int $idPengguna,
        ?string $catatan = null
    ): void {
        DB::transaction(function () use ($pengajuan, $idPengguna, $catatan) {
            $pengajuan->update(['status' => 'diajukan']);

            RiwayatStatusPengajuan::query()->create([
                'id_pengajuan' => $pengajuan->id_pengajuan,
                'id_pengguna' => $idPengguna,
                'status_baru' => 'diajukan',
                'catatan' => $catatan ?: 'Pengajuan dikirim oleh Ketua Departemen langsung kepada Dekan',
                'waktu' => now(),
            ]);

            ActivityLogger::record(
                'kirim',
                'pengajuan',
                $pengajuan->id_pengajuan,
                'Pengajuan dikirim oleh Ketua Departemen ke Dekan',
                $idPengguna
            );
        });
    }

    public function perbaruiWaktuDraft(Pengajuan $pengajuan, int $idPengguna): void
    {
        $riwayatDraftTerakhir = RiwayatStatusPengajuan::query()
            ->where('id_pengajuan', $pengajuan->id_pengajuan)
            ->where('status_baru', 'draft')
            ->orderByDesc('id_riwayat_status')
            ->first();

        if ($riwayatDraftTerakhir) {
            $riwayatDraftTerakhir->update([
                'waktu' => now(),
            ]);
        } else {
            RiwayatStatusPengajuan::query()->create([
                'id_pengajuan' => $pengajuan->id_pengajuan,
                'id_pengguna' => $idPengguna,
                'status_baru' => 'draft',
                'catatan' => 'Draf pengajuan disimpan',
                'waktu' => now(),
            ]);
        }
    }

    public function catatKeputusanDekan(
        Pengajuan $pengajuan,
        int $idPengguna,
        string $keputusan,
        string $catatan
    ): void {
        DB::transaction(function () use ($pengajuan, $idPengguna, $keputusan, $catatan) {
            if ($keputusan === 'setujui') {
                $pengajuan->update(['status' => 'disetujui_dekan']);

                $riwayatCatatan = 'Disetujui oleh Dekan: '
                    . ($catatan ?: 'Pengajuan disetujui Dekan dan diarahkan ke Wakil Dekan II untuk verifikasi.');

                RiwayatStatusPengajuan::query()->create([
                    'id_pengajuan' => $pengajuan->id_pengajuan,
                    'id_pengguna' => $idPengguna,
                    'status_baru' => 'disetujui_dekan',
                    'catatan' => $riwayatCatatan,
                    'waktu' => now(),
                ]);

                ActivityLogger::record(
                    'persetujuan_dekan',
                    'pengajuan',
                    $pengajuan->id_pengajuan,
                    "Disetujui Dekan, diteruskan ke Wakil Dekan II. Catatan: {$catatan}",
                    $idPengguna
                );
            } else {
                $pengajuan->update(['status' => 'ditolak_dekan']);

                $riwayatCatatan = "Ditolak oleh Dekan (Diteruskan ke Wakil Dekan II): {$catatan}";

                RiwayatStatusPengajuan::query()->create([
                    'id_pengajuan' => $pengajuan->id_pengajuan,
                    'id_pengguna' => $idPengguna,
                    'status_baru' => 'ditolak_dekan',
                    'catatan' => $riwayatCatatan,
                    'waktu' => now(),
                ]);

                ActivityLogger::record(
                    'penolakan_dekan',
                    'pengajuan',
                    $pengajuan->id_pengajuan,
                    "Ditolak Dekan, diteruskan ke Wakil Dekan II. Alasan: {$catatan}",
                    $idPengguna
                );
            }
        });
    }

    public function catatVerifikasiWadek2(
        Pengajuan $pengajuan,
        int $idPengguna,
        string $keputusan,
        string $catatan
    ): void {
        DB::transaction(function () use ($pengajuan, $idPengguna, $keputusan, $catatan) {
            if ($keputusan === 'setujui') {
                $pengajuan->update(['status' => 'disetujui_wadek2']);

                $riwayatCatatan = 'Diverifikasi & Diterima oleh Wakil Dekan II: '
                    . ($catatan ?: 'Pengajuan diterima dan diteruskan ke Kepala Kantor untuk konfirmasi pelaksanaan.');

                RiwayatStatusPengajuan::query()->create([
                    'id_pengajuan' => $pengajuan->id_pengajuan,
                    'id_pengguna' => $idPengguna,
                    'status_baru' => 'disetujui_wadek2',
                    'catatan' => $riwayatCatatan,
                    'waktu' => now(),
                ]);

                ActivityLogger::record(
                    'verifikasi_wadek2',
                    'pengajuan',
                    $pengajuan->id_pengajuan,
                    "Diterima Wakil Dekan II, diteruskan ke Kepala Kantor. Catatan: {$catatan}",
                    $idPengguna
                );
            } else {
                $pengajuan->update(['status' => 'ditolak_wadek2']);

                $riwayatCatatan = 'Diverifikasi Ditolak / Perlu Revisi oleh Wakil Dekan II (Menunggu Konfirmasi Kepala Kantor): '
                    . ($catatan ?: 'Diteruskan ke Kepala Kantor untuk dikembalikan ke Ketua Departemen.');

                RiwayatStatusPengajuan::query()->create([
                    'id_pengajuan' => $pengajuan->id_pengajuan,
                    'id_pengguna' => $idPengguna,
                    'status_baru' => 'ditolak_wadek2',
                    'catatan' => $riwayatCatatan,
                    'waktu' => now(),
                ]);

                ActivityLogger::record(
                    'penolakan_wadek2',
                    'pengajuan',
                    $pengajuan->id_pengajuan,
                    "Ditolak/revisi Wakil Dekan II, diteruskan ke Kepala Kantor. Catatan: {$catatan}",
                    $idPengguna
                );
            }
        });
    }

    public function catatPemeriksaanKepalaKantor(
        Pengajuan $pengajuan,
        int $idPengguna,
        string $keputusan,
        string $catatan
    ): void {
        DB::transaction(function () use ($pengajuan, $idPengguna, $keputusan, $catatan) {
            if (in_array($keputusan, ['teruskan_kasi', 'rekomendasikan'], true)) {
                $pengajuan->update(['status' => 'diteruskan_kasi']);

                $riwayatCatatan = 'Konfirmasi Kepala Kantor (Diteruskan ke Kasi Aset): '
                    . ($catatan ?: 'Telah dikonfirmasi Kepala Kantor dan diteruskan ke Kasi Aset.');

                RiwayatStatusPengajuan::query()->create([
                    'id_pengajuan' => $pengajuan->id_pengajuan,
                    'id_pengguna' => $idPengguna,
                    'status_baru' => 'diteruskan_kasi',
                    'catatan' => $riwayatCatatan,
                    'waktu' => now(),
                ]);

                ActivityLogger::record(
                    'konfirmasi_kakan',
                    'pengajuan',
                    $pengajuan->id_pengajuan,
                    "Dikonfirmasi Kepala Kantor, diteruskan ke Kasi Aset. Catatan: {$catatan}",
                    $idPengguna
                );
            } elseif ($keputusan === 'konfirmasi_tolak') {
                $pengajuan->update(['status' => 'ditolak']);

                if ($pengajuan->jenis_pengajuan === 'perbaikan') {
                    $pengajuan->itemPerbaikan()->update(['status_perbaikan' => 'ditolak']);
                }

                $riwayatCatatan = "Konfirmasi Penolakan oleh Kepala Kantor kepada Ketua Departemen: {$catatan}";

                RiwayatStatusPengajuan::query()->create([
                    'id_pengajuan' => $pengajuan->id_pengajuan,
                    'id_pengguna' => $idPengguna,
                    'status_baru' => 'ditolak',
                    'catatan' => $riwayatCatatan,
                    'waktu' => now(),
                ]);

                ActivityLogger::record(
                    'konfirmasi_tolak_kakan',
                    'pengajuan',
                    $pengajuan->id_pengajuan,
                    "Penolakan dikonfirmasi Kepala Kantor ke Ketua Departemen. Catatan: {$catatan}",
                    $idPengguna
                );
            } else {
                $pengajuan->update(['status' => 'draft']);

                $riwayatCatatan = "Dikembalikan untuk revisi oleh Kepala Kantor kepada Ketua Departemen: {$catatan}";

                RiwayatStatusPengajuan::query()->create([
                    'id_pengajuan' => $pengajuan->id_pengajuan,
                    'id_pengguna' => $idPengguna,
                    'status_baru' => 'draft',
                    'catatan' => $riwayatCatatan,
                    'waktu' => now(),
                ]);

                ActivityLogger::record(
                    'kembalikan',
                    'pengajuan',
                    $pengajuan->id_pengajuan,
                    "Pengajuan dikembalikan ke Ketua Departemen oleh Kepala Kantor. Alasan: {$catatan}",
                    $idPengguna
                );
            }
        });
    }

    public function catatDisposisiKasiAset(
        Pengajuan $pengajuan,
        int $idPengguna,
        string $catatan = ''
    ): void {
        DB::transaction(function () use ($pengajuan, $idPengguna, $catatan) {
            $pengajuan->update(['status' => 'disetujui_pimpinan']);

            if ($pengajuan->jenis_pengajuan === 'perbaikan') {
                $pengajuan->itemPerbaikan()->update(['status_perbaikan' => 'disetujui']);
            }

            $isPengadaan = $pengajuan->jenis_pengajuan === 'pengadaan';
            $riwayatCatatan = $isPengadaan
                ? 'Barang Diterima Kasi Aset & Diteruskan ke Operator: '
                    . ($catatan ?: 'Barang pengadaan telah diterima oleh Kasi Aset dan diteruskan ke Operator Aset Fakultas untuk pengecekan fisik dan distribusi.')
                : 'Disposisi Kasi Aset ke Operator: '
                    . ($catatan ?: 'Pengajuan diteruskan ke Operator Aset Fakultas untuk dieksekusi.');

            RiwayatStatusPengajuan::query()->create([
                'id_pengajuan' => $pengajuan->id_pengajuan,
                'id_pengguna' => $idPengguna,
                'status_baru' => 'disetujui_pimpinan',
                'catatan' => $riwayatCatatan,
                'waktu' => now(),
            ]);

            ActivityLogger::record(
                'disposisi_kasi_aset',
                'pengajuan',
                $pengajuan->id_pengajuan,
                $isPengadaan
                    ? "Barang pengadaan diterima Kasi Aset dan diteruskan ke Operator. Catatan: {$catatan}"
                    : "Didisposisikan oleh Kasi Aset ke Operator. Catatan: {$catatan}",
                $idPengguna
            );
        });
    }

    public function catatPemeriksaanOperator(
        Pengajuan $pengajuan,
        int $idPengguna,
        string $keputusan,
        string $catatan
    ): void {
        if ($keputusan === 'teruskan' && $pengajuan->status === 'diteruskan_kasi') {
            $this->catatDisposisiKasiAset($pengajuan, $idPengguna, $catatan);
        }
    }

    public function catatKeputusanPimpinan(
        Pengajuan $pengajuan,
        int $idPengguna,
        string $keputusan,
        string $catatan
    ): void {
        $this->catatKeputusanDekan($pengajuan, $idPengguna, $keputusan === 'setujui' ? 'setujui' : 'tolak', $catatan);
    }
}
