<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FeedbackPengadaan extends Model
{
    protected $table = 'feedback_pengadaan';

    protected $primaryKey = 'id_feedback_pengadaan';

    protected $fillable = [
        'id_pengajuan',
        'id_pengguna',
        'rating_kesesuaian',
        'rating_kualitas',
        'rating_kecepatan',
        'barang_berfungsi_baik',
        'komentar',
    ];

    protected function casts(): array
    {
        return [
            'rating_kesesuaian' => 'integer',
            'rating_kualitas' => 'integer',
            'rating_kecepatan' => 'integer',
            'barang_berfungsi_baik' => 'boolean',
        ];
    }

    public function pengajuan()
    {
        return $this->belongsTo(Pengajuan::class, 'id_pengajuan', 'id_pengajuan');
    }

    public function pengguna()
    {
        return $this->belongsTo(User::class, 'id_pengguna', 'id_pengguna');
    }
}
