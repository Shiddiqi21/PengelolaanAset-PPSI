<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PenawaranVendor extends Model
{
    protected $table = 'penawaran_vendor';

    protected $primaryKey = 'id_penawaran_vendor';

    protected $fillable = [
        'id_evaluasi_vendor',
        'id_vendor',
        'harga_penawaran',
        'rincian_pekerjaan',
        'garansi_pekerjaan',
        'garansi_suku_cadang',
        'metode_pembayaran',
        'estimasi_waktu_pengerjaan',
        'estimasi_waktu_pengiriman',
        'ketersediaan_suku_cadang',
        'masa_berlaku_penawaran',
        'dokumen_penawaran_path',
        'catatan_penawaran',
        'is_terpilih',
    ];

    protected function casts(): array
    {
        return [
            'harga_penawaran' => 'decimal:2',
            'masa_berlaku_penawaran' => 'date',
            'is_terpilih' => 'boolean',
        ];
    }

    public function evaluasiVendor()
    {
        return $this->belongsTo(EvaluasiVendor::class, 'id_evaluasi_vendor', 'id_evaluasi_vendor');
    }

    public function vendor()
    {
        return $this->belongsTo(Vendor::class, 'id_vendor', 'id_vendor');
    }
}
