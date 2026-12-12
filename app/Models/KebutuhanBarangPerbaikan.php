<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class KebutuhanBarangPerbaikan extends Model
{
    public const PENYEDIA_VENDOR = 'vendor';

    public const PENYEDIA_FAKULTAS = 'fakultas';

    public const STATUS_MENUNGGU_PERSETUJUAN = 'menunggu_persetujuan';

    public const STATUS_PERLU_REVISI = 'perlu_perbaikan_pengajuan';

    public const STATUS_DISETUJUI = 'disetujui';

    public const STATUS_SEDANG_DIADAKAN = 'sedang_diadakan';

    public const STATUS_TERSEDIA = 'tersedia';

    public const STATUS_DITOLAK = 'ditolak';

    /**
     * Status yang menandakan pengajuan belum tuntas sehingga pekerjaan perbaikan belum boleh selesai.
     *
     * @var list<string>
     */
    public const STATUS_MENGHALANGI_SELESAI = [
        self::STATUS_MENUNGGU_PERSETUJUAN,
        self::STATUS_PERLU_REVISI,
        self::STATUS_DISETUJUI,
        self::STATUS_SEDANG_DIADAKAN,
    ];

    protected $table = 'kebutuhan_barang_perbaikan';

    protected $primaryKey = 'id_kebutuhan_barang';

    protected $fillable = [
        'id_item_perbaikan',
        'id_pemeliharaan',
        'id_evaluasi_vendor',
        'id_vendor',
        'id_teknisi',
        'penyedia_barang',
        'nama_barang',
        'spesifikasi',
        'jumlah',
        'alasan_kebutuhan',
        'perkiraan_harga',
        'biaya_disetujui',
        'dokumen_pendukung_path',
        'status_pengadaan',
        'id_kasi_penyetuju',
        'catatan_kasi',
        'alasan_penolakan',
        'diajukan_pada',
        'diputuskan_pada',
        'tersedia_pada',
    ];

    protected function casts(): array
    {
        return [
            'jumlah' => 'integer',
            'perkiraan_harga' => 'decimal:2',
            'biaya_disetujui' => 'decimal:2',
            'diajukan_pada' => 'datetime',
            'diputuskan_pada' => 'datetime',
            'tersedia_pada' => 'datetime',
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

    public function evaluasiVendor()
    {
        return $this->belongsTo(EvaluasiVendor::class, 'id_evaluasi_vendor', 'id_evaluasi_vendor');
    }

    public function vendor()
    {
        return $this->belongsTo(Vendor::class, 'id_vendor', 'id_vendor');
    }

    public function teknisi()
    {
        return $this->belongsTo(User::class, 'id_teknisi', 'id_pengguna');
    }

    public function kasiPenyetuju()
    {
        return $this->belongsTo(User::class, 'id_kasi_penyetuju', 'id_pengguna');
    }

    public function riwayat()
    {
        return $this->hasMany(RiwayatKebutuhanBarang::class, 'id_kebutuhan_barang', 'id_kebutuhan_barang')
            ->orderBy('waktu')
            ->orderBy('id_riwayat_kebutuhan');
    }
}
