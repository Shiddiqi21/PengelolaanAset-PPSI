<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EvaluasiHasilVendor extends Model
{
    protected $table = 'evaluasi_hasil_vendor';

    protected $primaryKey = 'id_evaluasi_hasil';

    protected $fillable = [
        'id_evaluasi_vendor',
        'id_vendor',
        'id_evaluator',
        'kesesuaian_kebutuhan',
        'kualitas_pekerjaan',
        'ketepatan_waktu',
        'biaya_aktual',
        'kesesuaian_biaya',
        'kesesuaian_material',
        'garansi_realisasi',
        'kelebihan_vendor',
        'kekurangan_vendor',
        'catatan_evaluasi',
        'bukti_hasil_path',
        'dievaluasi_pada',
    ];

    protected function casts(): array
    {
        return [
            'biaya_aktual' => 'decimal:2',
            'dievaluasi_pada' => 'datetime',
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

    public function evaluator()
    {
        return $this->belongsTo(User::class, 'id_evaluator', 'id_pengguna');
    }
}
