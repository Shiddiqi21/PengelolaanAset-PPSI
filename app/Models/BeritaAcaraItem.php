<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BeritaAcaraItem extends Model
{
    public $timestamps = false;

    protected $table = 'berita_acara_item';

    protected $primaryKey = 'id_item_bast';

    protected $fillable = [
        'id_bast',
        'id_aset',
        'kode_aset',
        'nup',
        'nama_barang',
        'merek_tipe',
        'tahun_pembuatan',
        'tahun_perolehan',
        'tanggal_perolehan',
        'nilai_perolehan',
        'spesifikasi',
        'nomor_seri',
        'jumlah',
        'satuan',
        'kondisi',
        'keterangan',
        'foto_kondisi_path',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_perolehan' => 'date',
            'nilai_perolehan' => 'decimal:2',
        ];
    }

    public function beritaAcara()
    {
        return $this->belongsTo(BeritaAcara::class, 'id_bast', 'id_bast');
    }

    public function aset()
    {
        return $this->belongsTo(Aset::class, 'id_aset', 'id_aset');
    }
}
