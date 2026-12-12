<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ItemPerbaikan extends Model
{
    public $timestamps = false;

    protected $table = 'item_perbaikan';
    protected $primaryKey = 'id_item_perbaikan';

    protected $fillable = [
        'id_pengajuan', 'id_aset', 'id_teknisi', 'id_vendor',
        'deskripsi_kerusakan', 'foto_kerusakan_path', 'hasil_pemeriksaan',
        'alasan_tindak_lanjut', 'bukti_pemeriksaan_path', 'catatan_kasi',
        'estimasi_biaya', 'jenis_tindak_lanjut', 'jalur_pengerjaan', 'perlu_vendor', 'harga_penawaran',
        'status_perbaikan', 'tanggal_mulai', 'tanggal_selesai', 'hasil_perbaikan', 'biaya_aktual',
    ];

    protected function casts(): array
    {
        return [
            'perlu_vendor' => 'boolean',
            'tanggal_mulai' => 'datetime',
            'tanggal_selesai' => 'datetime',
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

    public function teknisi()
    {
        return $this->belongsTo(User::class, 'id_teknisi', 'id_pengguna');
    }

    public function vendor()
    {
        return $this->belongsTo(Vendor::class, 'id_vendor', 'id_vendor');
    }

    public function evaluasiVendor()
    {
        return $this->hasOne(EvaluasiVendor::class, 'id_item_perbaikan', 'id_item_perbaikan');
    }

    public function kebutuhanBarang()
    {
        return $this->hasMany(KebutuhanBarangPerbaikan::class, 'id_item_perbaikan', 'id_item_perbaikan')
            ->orderBy('id_kebutuhan_barang');
    }
}
