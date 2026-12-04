<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PenerimaanAset extends Model
{
    public $timestamps = false;

    protected $table = 'penerimaan_aset';

    protected $primaryKey = 'id_penerimaan';

    public const METODE_KONTRAK = 'kontrak';

    public const METODE_EKATALOG = 'e_katalog';

    public const METODE_KUITANSI = 'kuitansi';

    public const METODE_HIBAH = 'hibah';

    public const DAFTAR_METODE_PEROLEHAN = [
        self::METODE_KONTRAK => 'Kontrak (> Rp50 Juta)',
        self::METODE_EKATALOG => 'e-Katalog',
        self::METODE_KUITANSI => 'Kuitansi / Beli Langsung (< Rp50 Juta)',
        self::METODE_HIBAH => 'Hibah',
    ];

    protected $fillable = [
        'id_pengajuan',
        'id_vendor',
        'id_verifikator',
        'metode_perolehan',
        'asal_hibah',
        'tanggal_terima',
        'nomor_nota',
        'catatan',
        'id_dokumen_bukti',
    ];

    protected function casts(): array
    {
        return ['tanggal_terima' => 'date'];
    }

    public static function labelMetode(?string $metode): string
    {
        return self::DAFTAR_METODE_PEROLEHAN[$metode ?? ''] ?? 'Kuitansi / Beli Langsung (< Rp50 Juta)';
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

    public function dokumenBukti()
    {
        return $this->belongsTo(Dokumen::class, 'id_dokumen_bukti', 'id_dokumen');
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
