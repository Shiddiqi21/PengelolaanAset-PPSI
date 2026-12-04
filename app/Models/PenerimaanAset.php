<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PenerimaanAset extends Model
{
    public $timestamps = false;

    protected $table = 'penerimaan_aset';

    protected $primaryKey = 'id_penerimaan';

    protected $fillable = [
        'id_pengajuan',
        'id_vendor',
        'id_verifikator',
        'jenis_penerimaan',
        'metode_perolehan',
        'pemberi_barang',
        'tanggal_terima',
        'nomor_nota',
        'catatan',
        'status_monitoring_kasi',
        'catatan_monitoring_kasi',
        'id_kasi_pemeriksa',
        'waktu_monitoring_kasi',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_terima' => 'date',
            'waktu_monitoring_kasi' => 'datetime',
        ];
    }

    public function pengajuan()
    {
        return $this->belongsTo(Pengajuan::class, 'id_pengajuan', 'id_pengajuan');
    }

    public function vendor()
    {
        return $this->belongsTo(Vendor::class, 'id_vendor', 'id_vendor');
    }

    public function verifikator()
    {
        return $this->belongsTo(User::class, 'id_verifikator', 'id_pengguna');
    }

    public function kasiPemeriksa()
    {
        return $this->belongsTo(User::class, 'id_kasi_pemeriksa', 'id_pengguna');
    }

    public function itemPenerimaan()
    {
        return $this->hasMany(ItemPenerimaan::class, 'id_penerimaan', 'id_penerimaan');
    }

    public function beritaAcara()
    {
        return $this->hasMany(BeritaAcara::class, 'id_penerimaan', 'id_penerimaan');
    }
}
