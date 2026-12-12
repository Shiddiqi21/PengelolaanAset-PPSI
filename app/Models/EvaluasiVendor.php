<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EvaluasiVendor extends Model
{
    protected $table = 'evaluasi_vendor';

    protected $primaryKey = 'id_evaluasi_vendor';

    protected $fillable = [
        // Perbaikan & Pemeliharaan (termasuk multi-siklus)
        'jenis_pekerjaan',
        'nomor_siklus',
        'id_item_perbaikan',
        'id_pemeliharaan',
        'id_aset',
        'id_teknisi',
        'alasan_teknisi',
        'bukti_pemeriksaan_path',
        'diminta_pada',
        'id_penawaran_terpilih',
        'ditetapkan_pada',
        // Pengadaan
        'id_pengajuan',
        'pengajuan_ids',
        'kandidat_vendor',
        'harga_penawaran_terpilih',
        'lama_garansi',
        'metode_pembayaran',
        'estimasi_hari_pengiriman',
        'tanggal_pemilihan',
        'tanggal_diterima',
        'ketepatan_pengiriman',
        'kesesuaian_spesifikasi',
        'kelengkapan_dokumen',
        'skor_vendor',
        'catatan_penerimaan',
        'nota_path',
        'waktu_evaluasi_penerimaan',
        // Bersama (Perbaikan, Pemeliharaan, & Pengadaan)
        'id_kasi_aset',
        'id_vendor_terpilih',
        'alasan_pemilihan',
        'catatan_kasi',
        'status_evaluasi',
    ];

    protected function casts(): array
    {
        return [
            'nomor_siklus' => 'integer',
            'diminta_pada' => 'datetime',
            'ditetapkan_pada' => 'datetime',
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

    public function kasiAset()
    {
        return $this->belongsTo(User::class, 'id_kasi_aset', 'id_pengguna');
    }

    public function pengajuan()
    {
        return $this->belongsTo(Pengajuan::class, 'id_pengajuan', 'id_pengajuan');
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
