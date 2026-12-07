<?php

namespace App\Support;

final class PeranNama
{
    public const OPERATOR = 'Operator Aset Fakultas';

    public const KASI_ASET = 'Kasi Aset';

    public const PIMPINAN_1 = 'Pimpinan 1 (Dekan)';

    public const PIMPINAN_2 = 'Pimpinan 2 (Wakil Dekan II)';

    /**
     * Alias kompatibilitas peran Pimpinan utama (Dekan).
     */
    public const PIMPINAN = self::PIMPINAN_1;

    public const KEPALA_KANTOR = 'Kepala Kantor';

    public const PEMOHON = 'Kepala Unit';

    public const PEGAWAI = 'Pegawai/Dosen';

    public const TEKNISI = 'Teknisi Fakultas';

    public const SLUG = [
        'operator' => self::OPERATOR,
        'kasi-aset' => self::KASI_ASET,
        'pimpinan1' => self::PIMPINAN_1,
        'pimpinan2' => self::PIMPINAN_2,
        'kepala-kantor' => self::KEPALA_KANTOR,
        'pemohon' => self::PEMOHON,
        'pegawai' => self::PEGAWAI,
        'teknisi' => self::TEKNISI,
    ];
}
