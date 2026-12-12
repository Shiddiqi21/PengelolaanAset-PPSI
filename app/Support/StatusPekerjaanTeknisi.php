<?php

namespace App\Support;

/**
 * Konstanta status dan jenis tindak lanjut untuk tugas perbaikan & pemeliharaan aset.
 */
final class StatusPekerjaanTeknisi
{
    public const STATUS_DITUGASKAN = 'ditugaskan';

    public const STATUS_TERJADWAL = 'terjadwal';

    public const STATUS_DALAM_PEMERIKSAAN = 'dalam_pemeriksaan';

    public const STATUS_DALAM_PERBAIKAN = 'dalam_perbaikan';

    public const STATUS_DALAM_PROSES = 'dalam_proses';

    public const STATUS_DALAM_PENGERJAAN = 'dalam_pengerjaan';

    public const STATUS_MENUNGGU_TINDAK_LANJUT_KASI = 'menunggu_tindak_lanjut_kasi';

    public const STATUS_MENUNGGU_KEPUTUSAN_KASI = 'menunggu_keputusan_kasi';

    public const STATUS_SELESAI = 'selesai';

    public const STATUS_TIDAK_DAPAT_DIPERBAIKI = 'tidak_dapat_diperbaiki';

    public const STATUS_DIBATALKAN = 'dibatalkan';

    public const TINDAK_KERJAKAN_SENDIRI = 'kerjakan_sendiri';

    public const TINDAK_BUTUH_VENDOR = 'butuh_vendor';

    public const TINDAK_BUTUH_PENGADAAN = 'butuh_pengadaan';

    public const TINDAK_TIDAK_DAPAT_DIPERBAIKI = 'tidak_dapat_diperbaiki';

    /**
     * Seluruh status item perbaikan yang menandakan tiket perbaikan masih aktif.
     *
     * @var list<string>
     */
    public const STATUS_PERBAIKAN_AKTIF = [
        'menunggu',
        'diperiksa',
        'disetujui',
        self::STATUS_DITUGASKAN,
        self::STATUS_DALAM_PEMERIKSAAN,
        self::STATUS_DALAM_PENGERJAAN,
        self::STATUS_MENUNGGU_TINDAK_LANJUT_KASI,
        self::STATUS_MENUNGGU_KEPUTUSAN_KASI,
        'dalam_perbaikan',
    ];

    /**
     * Status item perbaikan yang sudah masuk ranah teknisi dan belum ditutup.
     *
     * @var list<string>
     */
    public const STATUS_PERBAIKAN_TEKNISI_AKTIF = [
        self::STATUS_DITUGASKAN,
        self::STATUS_DALAM_PEMERIKSAAN,
        self::STATUS_DALAM_PENGERJAAN,
        self::STATUS_MENUNGGU_TINDAK_LANJUT_KASI,
        self::STATUS_MENUNGGU_KEPUTUSAN_KASI,
        'dalam_perbaikan',
        'diperiksa',
    ];

    /**
     * Status pemeliharaan berkala yang masih aktif (belum selesai/dibatalkan).
     *
     * @var list<string>
     */
    public const STATUS_PEMELIHARAAN_AKTIF = [
        self::STATUS_DITUGASKAN,
        'terjadwal',
        self::STATUS_DALAM_PEMERIKSAAN,
        self::STATUS_DALAM_PENGERJAAN,
        self::STATUS_MENUNGGU_TINDAK_LANJUT_KASI,
        self::STATUS_MENUNGGU_KEPUTUSAN_KASI,
        'dalam_proses',
    ];

    /**
     * Status pemeliharaan yang mengunci jadwal agar tidak dapat dihapus.
     *
     * @var list<string>
     */
    public const STATUS_PEMELIHARAAN_TERKUNCI_HAPUS = [
        self::STATUS_DALAM_PEMERIKSAAN,
        self::STATUS_DALAM_PENGERJAAN,
        self::STATUS_MENUNGGU_TINDAK_LANJUT_KASI,
        self::STATUS_MENUNGGU_KEPUTUSAN_KASI,
        'dalam_proses',
        self::STATUS_SELESAI,
    ];

    /**
     * Status pekerjaan yang menunggu peninjauan / keputusan Kasi Aset.
     *
     * @var list<string>
     */
    public const STATUS_MENUNGGU_KASI = [
        self::STATUS_MENUNGGU_TINDAK_LANJUT_KASI,
        self::STATUS_MENUNGGU_KEPUTUSAN_KASI,
    ];

    /**
     * Status saat teknisi diperbolehkan memperbarui pemeriksaan/pengerjaan/penyelesaian.
     *
     * @var list<string>
     */
    public const STATUS_TEKNISI_DAPAT_PROSES = [
        self::STATUS_DITUGASKAN,
        'terjadwal',
        self::STATUS_DALAM_PEMERIKSAAN,
        self::STATUS_DALAM_PENGERJAAN,
        'dalam_perbaikan',
        'dalam_proses',
        'diperiksa',
    ];

    /**
     * Status terminal (ditutup) bagi item perbaikan.
     *
     * @var list<string>
     */
    public const STATUS_PERBAIKAN_TERMINAL = [
        self::STATUS_SELESAI,
        self::STATUS_TIDAK_DAPAT_DIPERBAIKI,
        self::STATUS_DIBATALKAN,
        'ditolak',
    ];

    /**
     * Label dan nada badge konsisten untuk status perbaikan/pemeliharaan.
     *
     * @return array{label: string, nada: string}
     */
    public static function metaStatus(?string $status): array
    {
        return match ($status) {
            self::STATUS_DITUGASKAN => ['label' => 'Ditugaskan', 'nada' => 'peringatan'],
            self::STATUS_TERJADWAL => ['label' => 'Terjadwal', 'nada' => 'peringatan'],
            self::STATUS_DALAM_PEMERIKSAAN => ['label' => 'Dalam Pemeriksaan', 'nada' => 'info'],
            self::STATUS_DALAM_PERBAIKAN => ['label' => 'Dalam Perbaikan', 'nada' => 'info'],
            self::STATUS_DALAM_PROSES => ['label' => 'Dalam Proses', 'nada' => 'info'],
            self::STATUS_DALAM_PENGERJAAN => ['label' => 'Dalam Pengerjaan', 'nada' => 'info'],
            self::STATUS_MENUNGGU_TINDAK_LANJUT_KASI => ['label' => 'Menunggu Tindak Lanjut Kasi', 'nada' => 'peringatan'],
            self::STATUS_MENUNGGU_KEPUTUSAN_KASI => ['label' => 'Menunggu Keputusan Kasi', 'nada' => 'bahaya'],
            self::STATUS_SELESAI => ['label' => 'Selesai', 'nada' => 'sukses'],
            self::STATUS_TIDAK_DAPAT_DIPERBAIKI => ['label' => 'Tidak Dapat Diperbaiki', 'nada' => 'bahaya'],
            self::STATUS_DIBATALKAN => ['label' => 'Dibatalkan', 'nada' => 'bahaya'],
            'disetujui' => ['label' => 'Siap Ditugaskan', 'nada' => 'peringatan'],
            'diperiksa' => ['label' => 'Dalam Pemeriksaan', 'nada' => 'info'],
            'ditolak' => ['label' => 'Ditolak', 'nada' => 'bahaya'],
            'menunggu' => ['label' => 'Menunggu', 'nada' => 'netral'],
            default => ['label' => ucfirst(str_replace('_', ' ', (string) $status)), 'nada' => 'netral'],
        };
    }

    /**
     * Label status ringkas & ramah pengguna untuk Pemohon dan Pegawai (tanpa istilah internal Kasi/vendor).
     *
     * @return array{label: string, nada: string}
     */
    public static function metaStatusPublik(?string $status): array
    {
        return match ($status) {
            self::STATUS_DITUGASKAN => ['label' => 'Teknisi Ditugaskan', 'nada' => 'info'],
            self::STATUS_DALAM_PEMERIKSAAN, 'diperiksa' => ['label' => 'Sedang Diperiksa', 'nada' => 'info'],
            self::STATUS_MENUNGGU_TINDAK_LANJUT_KASI,
            self::STATUS_MENUNGGU_KEPUTUSAN_KASI => ['label' => 'Sedang Ditindaklanjuti', 'nada' => 'peringatan'],
            self::STATUS_DALAM_PERBAIKAN,
            self::STATUS_DALAM_PROSES,
            self::STATUS_DALAM_PENGERJAAN => ['label' => 'Dalam Perbaikan', 'nada' => 'info'],
            self::STATUS_SELESAI => ['label' => 'Selesai', 'nada' => 'sukses'],
            self::STATUS_TIDAK_DAPAT_DIPERBAIKI => ['label' => 'Tidak Dapat Diperbaiki', 'nada' => 'bahaya'],
            self::STATUS_DIBATALKAN => ['label' => 'Dibatalkan', 'nada' => 'bahaya'],
            'ditolak' => ['label' => 'Ditolak', 'nada' => 'bahaya'],
            'disetujui' => ['label' => 'Disetujui', 'nada' => 'info'],
            'menunggu' => ['label' => 'Menunggu', 'nada' => 'netral'],
            default => ['label' => ucfirst(str_replace('_', ' ', (string) $status)), 'nada' => 'netral'],
        };
    }

    public static function labelJenisTindakLanjut(?string $jenis): ?string
    {
        return match ($jenis) {
            self::TINDAK_KERJAKAN_SENDIRI => 'Dikerjakan Sendiri oleh Teknisi',
            self::TINDAK_BUTUH_VENDOR => 'Membutuhkan Bantuan Vendor',
            self::TINDAK_BUTUH_PENGADAAN => 'Membutuhkan Pengadaan Barang / Suku Cadang',
            self::TINDAK_TIDAK_DAPAT_DIPERBAIKI => 'Aset Tidak Dapat Diperbaiki',
            default => null,
        };
    }
}
