<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EvaluasiVendor extends Model
{
    protected $table = 'evaluasi_vendor';

    protected $primaryKey = 'id_evaluasi_vendor';

    protected $fillable = [
        'id_pengajuan',
        'pengajuan_ids',
        'id_vendor_terpilih',
        'id_kasi_aset',
        'kandidat_vendor',
        'harga_penawaran_terpilih',
        'lama_garansi',
        'metode_pembayaran',
        'estimasi_hari_pengiriman',
        'alasan_pemilihan',
        'tanggal_pemilihan',
        'status_evaluasi',
        'tanggal_diterima',
        'ketepatan_pengiriman',
        'kesesuaian_spesifikasi',
        'kelengkapan_dokumen',
        'skor_vendor',
        'catatan_penerimaan',
        'nota_path',
        'waktu_evaluasi_penerimaan',
    ];

    protected function casts(): array
    {
        return [
            'pengajuan_ids' => 'array',
            'kandidat_vendor' => 'array',
            'harga_penawaran_terpilih' => 'decimal:2',
            'estimasi_hari_pengiriman' => 'integer',
            'skor_vendor' => 'integer',
            'tanggal_pemilihan' => 'datetime',
            'tanggal_diterima' => 'date',
            'waktu_evaluasi_penerimaan' => 'datetime',
        ];
    }

    public function pengajuan()
    {
        return $this->belongsTo(Pengajuan::class, 'id_pengajuan', 'id_pengajuan');
    }

    public function vendorTerpilih()
    {
        return $this->belongsTo(Vendor::class, 'id_vendor_terpilih', 'id_vendor');
    }

    public function kasiAset()
    {
        return $this->belongsTo(User::class, 'id_kasi_aset', 'id_pengguna');
    }
}
