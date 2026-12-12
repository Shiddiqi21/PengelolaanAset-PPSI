<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PemeliharaanAset extends Model
{
    public $timestamps = false;

    protected $table = 'pemeliharaan_aset';
    protected $primaryKey = 'id_pemeliharaan';

    protected $fillable = [
        'id_aset', 'id_pelaksana', 'id_vendor', 'jenis_pemeliharaan',
        'tanggal_jadwal', 'status', 'tanggal_pelaksanaan', 'uraian', 'biaya',
        'hasil_pemeriksaan', 'jenis_tindak_lanjut', 'jalur_pengerjaan', 'alasan_tindak_lanjut',
        'bukti_pemeriksaan_path', 'catatan_kasi',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_jadwal' => 'date',
            'tanggal_pelaksanaan' => 'date',
        ];
    }

    public function aset()
    {
        return $this->belongsTo(Aset::class, 'id_aset', 'id_aset');
    }

    public function pelaksana()
    {
        return $this->belongsTo(User::class, 'id_pelaksana', 'id_pengguna');
    }

    public function vendor()
    {
        return $this->belongsTo(Vendor::class, 'id_vendor', 'id_vendor');
    }

    public function evaluasiVendor()
    {
        return $this->hasOne(EvaluasiVendor::class, 'id_pemeliharaan', 'id_pemeliharaan');
    }

    public function kebutuhanBarang()
    {
        return $this->hasMany(KebutuhanBarangPerbaikan::class, 'id_pemeliharaan', 'id_pemeliharaan')
            ->orderBy('id_kebutuhan_barang');
    }
}
