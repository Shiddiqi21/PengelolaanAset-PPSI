<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ItemPengadaan extends Model
{
    public $timestamps = false;

    protected $table = 'item_pengadaan';
    protected $primaryKey = 'id_item_pengadaan';

    protected $fillable = [
        'id_pengajuan', 'id_kategori', 'id_vendor',
        'tanggal_diterima_kasi', 'catatan_penerimaan_kasi', 'nota_path', 'diteruskan_operator_at',
        'nama_barang', 'spesifikasi', 'foto_barang_path', 'jumlah', 'jumlah_usulan', 'estimasi_anggaran', 'status_persetujuan',
    ];

    protected function casts(): array
    {
        return [
            'jumlah' => 'integer',
            'estimasi_anggaran' => 'decimal:2',
            'tanggal_diterima_kasi' => 'date',
            'diteruskan_operator_at' => 'datetime',
        ];
    }

    public function pengajuan()
    {
        return $this->belongsTo(Pengajuan::class, 'id_pengajuan', 'id_pengajuan');
    }

    public function kategori()
    {
        return $this->belongsTo(KategoriAset::class, 'id_kategori', 'id_kategori');
    }

    public function vendor()
    {
        return $this->belongsTo(Vendor::class, 'id_vendor', 'id_vendor');
    }

    public function itemPenerimaan()
    {
        return $this->hasMany(ItemPenerimaan::class, 'id_item_pengadaan', 'id_item_pengadaan');
    }
}
