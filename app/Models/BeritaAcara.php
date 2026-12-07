<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BeritaAcara extends Model
{
    public $timestamps = false;

    protected $table = 'berita_acara';

    protected $primaryKey = 'id_bast';

    protected $fillable = [
        'id_pengajuan',
        'id_penerimaan',
        'id_dokumen',
        'id_pembuat',
        'nomor_bast',
        'jenis_bast',
        'judul_bast',
        'format_template',
        'status',
        'tanggal_bast',
        'pihak_pertama',
        'pihak_pertama_nip',
        'pihak_pertama_jabatan',
        'pihak_pertama_unit',
        'pihak_pertama_selaku',
        'pihak_kedua',
        'pihak_kedua_nip',
        'pihak_kedua_jabatan',
        'pihak_kedua_unit',
        'pihak_kedua_selaku',
        'keterangan',
        'dasar_hukum',
        'ketentuan',
        'tampilkan_mengetahui',
        'mengetahui_nama',
        'mengetahui_nip',
        'mengetahui_jabatan',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_bast' => 'date',
            'tampilkan_mengetahui' => 'boolean',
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
}
