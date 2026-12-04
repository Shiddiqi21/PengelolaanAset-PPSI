<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BeritaAcara extends Model
{
    public $timestamps = false;

    protected $table = 'berita_acara';

    protected $primaryKey = 'id_bast';

    public const JENIS_DISTRIBUSI_INTERNAL = 'distribusi_internal';

    public const JENIS_SERAH_TERIMA_ANTAR_UNIT = 'serah_terima_antar_unit';

    public const JENIS_TRANSFER_KELUAR_MASUK = 'transfer_keluar_masuk';

    public const JENIS_PENGEMBALIAN_PUSAT = 'pengembalian_pusat';

    public const JENIS_RESMI = [
        self::JENIS_DISTRIBUSI_INTERNAL,
        self::JENIS_SERAH_TERIMA_ANTAR_UNIT,
        self::JENIS_TRANSFER_KELUAR_MASUK,
        self::JENIS_PENGEMBALIAN_PUSAT,
    ];

    public const JENIS_LEGACY = [
        'penerimaan',
        'mutasi',
        'hibah',
        'penjualan',
    ];

    public const TTD_BELUM_DIUNGGAH = 'belum_diunggah';

    public const TTD_MENUNGGU_VERIFIKASI = 'menunggu_verifikasi';

    public const TTD_TERVERIFIKASI = 'terverifikasi';

    public const TTD_PERLU_UNGGAH_ULANG = 'perlu_unggah_ulang';

    protected $fillable = [
        'id_pengajuan',
        'id_penerimaan',
        'id_dokumen',
        'id_pembuat',
        'nomor_bast',
        'jenis_bast',
        'status',
        'status_tanda_tangan',
        'id_verifikator_ttd',
        'waktu_verifikasi_ttd',
        'catatan_verifikasi_ttd',
        'tanggal_bast',
        'pihak_pertama',
        'pihak_pertama_jabatan',
        'pihak_pertama_nip',
        'pihak_kedua',
        'pihak_kedua_jabatan',
        'pihak_kedua_nip',
        'keterangan',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_bast' => 'date',
            'waktu_verifikasi_ttd' => 'datetime',
        ];
    }

    public function pengajuan()
    {
        return $this->belongsTo(Pengajuan::class, 'id_pengajuan', 'id_pengajuan');
    }

    public function penerimaan()
    {
        return $this->belongsTo(PenerimaanAset::class, 'id_penerimaan', 'id_penerimaan');
    }

    public function dokumen()
    {
        return $this->belongsTo(Dokumen::class, 'id_dokumen', 'id_dokumen');
    }

    public function items()
    {
        return $this->hasMany(BeritaAcaraItem::class, 'id_bast', 'id_bast');
    }

    public function pembuat()
    {
        return $this->belongsTo(User::class, 'id_pembuat', 'id_pengguna');
    }

    public function verifikatorTtd()
    {
        return $this->belongsTo(User::class, 'id_verifikator_ttd', 'id_pengguna');
    }
}
