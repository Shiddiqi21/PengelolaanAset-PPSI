<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RiwayatKebutuhanBarang extends Model
{
    protected $table = 'riwayat_kebutuhan_barang_perbaikan';

    protected $primaryKey = 'id_riwayat_kebutuhan';

    protected $fillable = [
        'id_kebutuhan_barang',
        'id_pengguna',
        'peran_pengguna',
        'aksi',
        'status_sebelum',
        'status_sesudah',
        'nilai_biaya',
        'catatan',
        'waktu',
    ];

    protected function casts(): array
    {
        return [
            'nilai_biaya' => 'decimal:2',
            'waktu' => 'datetime',
        ];
    }

    public function kebutuhanBarang()
    {
        return $this->belongsTo(KebutuhanBarangPerbaikan::class, 'id_kebutuhan_barang', 'id_kebutuhan_barang');
    }

    public function pengguna()
    {
        return $this->belongsTo(User::class, 'id_pengguna', 'id_pengguna');
    }

    public static function catat(
        int $idKebutuhanBarang,
        User $pengguna,
        string $aksi,
        ?string $statusSebelum,
        string $statusSesudah,
        ?string $catatan = null,
        ?float $nilaiBiaya = null,
    ): self {
        $pengguna->loadMissing('peran');

        return self::query()->create([
            'id_kebutuhan_barang' => $idKebutuhanBarang,
            'id_pengguna' => $pengguna->id_pengguna,
            'peran_pengguna' => $pengguna->peran?->nama_peran ?? 'Sistem',
            'aksi' => $aksi,
            'status_sebelum' => $statusSebelum,
            'status_sesudah' => $statusSesudah,
            'nilai_biaya' => $nilaiBiaya,
            'catatan' => $catatan,
            'waktu' => now(),
        ]);
    }
}
