<?php

namespace App\Support;

final class PeranNama
{
    public const OPERATOR = 'Operator Aset Fakultas';

    public const DEKAN = 'Dekan';

    public const PIMPINAN = 'Wakil Dekan II';

    public const KEPALA_KANTOR = 'Kepala Kantor';

    public const KASI_ASET = 'Kasi Aset & Keuangan';

    public const PEMOHON = 'Kepala Unit';

    public const PEGAWAI = 'Pegawai/Dosen';

    public const TEKNISI = 'Teknisi Fakultas';

    public const SLUG = [
        'operator' => self::OPERATOR,
        'dekan' => self::DEKAN,
        'pimpinan' => self::PIMPINAN,
        'kepala-kantor' => self::KEPALA_KANTOR,
        'kasi-aset' => self::KASI_ASET,
        'pemohon' => self::PEMOHON,
        'pegawai' => self::PEGAWAI,
        'teknisi' => self::TEKNISI,
    ];
}
