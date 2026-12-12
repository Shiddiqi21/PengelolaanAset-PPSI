<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EvaluasiVendor extends Model
{
    protected $table = 'evaluasi_vendor';

    protected $primaryKey = 'id_evaluasi_vendor';

    protected $fillable = [
        'jenis_pekerjaan',
        'id_item_perbaikan',
        'id_pemeliharaan',
        'id_aset',
        'id_teknisi',
        'id_kasi',
        'id_vendor_terpilih',
        'id_penawaran_terpilih',
        'alasan_pemilihan',
        'catatan_kasi',
        'status_evaluasi',
        'ditetapkan_pada',
    ];

    protected function casts(): array
    {
        return [
            'ditetapkan_pada' => 'datetime',
        ];
    }

    public function itemPerbaikan()
    {
        return $this->belongsTo(ItemPerbaikan::class, 'id_item_perbaikan', 'id_item_perbaikan');
    }

    public function pemeliharaan()
    {
        return $this->belongsTo(PemeliharaanAset::class, 'id_pemeliharaan', 'id_pemeliharaan');
    }

    public function aset()
    {
        return $this->belongsTo(Aset::class, 'id_aset', 'id_aset');
    }

    public function teknisi()
    {
        return $this->belongsTo(User::class, 'id_teknisi', 'id_pengguna');
    }

    public function kasi()
    {
        return $this->belongsTo(User::class, 'id_kasi', 'id_pengguna');
    }

    public function vendorTerpilih()
    {
        return $this->belongsTo(Vendor::class, 'id_vendor_terpilih', 'id_vendor');
    }

    public function penawaran()
    {
        return $this->hasMany(PenawaranVendor::class, 'id_evaluasi_vendor', 'id_evaluasi_vendor')
            ->orderBy('id_penawaran_vendor');
    }

    public function penawaranTerpilih()
    {
        return $this->belongsTo(PenawaranVendor::class, 'id_penawaran_terpilih', 'id_penawaran_vendor');
    }

    public function evaluasiHasil()
    {
        return $this->hasOne(EvaluasiHasilVendor::class, 'id_evaluasi_vendor', 'id_evaluasi_vendor');
    }
}
