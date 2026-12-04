<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ItemPenghapusan extends Model
{
    public $timestamps = false;

    protected $table = 'item_penghapusan';

    protected $primaryKey = 'id_item_penghapusan';

    public const TINDAK_LANJUT_DIHAPUS = 'dihapus';

    public const TINDAK_LANJUT_DIPERBAIKI = 'diperbaiki';

    public const TINDAK_LANJUT_DISIMPAN_GUDANG = 'disimpan_gudang';

    public const TINDAK_LANJUT_DILELANG = 'dilelang';

    public const DAFTAR_TINDAK_LANJUT = [
        self::TINDAK_LANJUT_DIHAPUS => 'Dihapus',
        self::TINDAK_LANJUT_DIPERBAIKI => 'Diperbaiki',
        self::TINDAK_LANJUT_DISIMPAN_GUDANG => 'Disimpan di Gudang',
        self::TINDAK_LANJUT_DILELANG => 'Dilelang',
    ];

    protected $fillable = [
        'id_pengajuan',
        'id_aset',
        'jalur_penghapusan',
        'tindak_lanjut_fakultas',
        'catatan_tim_penilai',
        'pihak_penerima',
        'nilai_penjualan',
        'harga_lelang',
        'tanggal_penghapusan',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_penghapusan' => 'date',
            'nilai_penjualan' => 'decimal:2',
            'harga_lelang' => 'decimal:2',
        ];
    }

    public function pengajuan()
    {
        return $this->belongsTo(Pengajuan::class, 'id_pengajuan', 'id_pengajuan');
    }

    public function aset()
    {
        return $this->belongsTo(Aset::class, 'id_aset', 'id_aset');
    }
}
