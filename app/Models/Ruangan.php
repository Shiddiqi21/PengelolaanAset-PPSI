<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Ruangan extends Model
{
    public $timestamps = false;

    protected $table = 'ruangan';
    protected $primaryKey = 'id_ruangan';

    protected $fillable = ['id_gedung', 'id_unit', 'id_sub_unit', 'lantai', 'nomor_ruangan', 'kode_upb', 'unit_pemakai', 'nama_ruangan'];

    public function gedung()
    {
        return $this->belongsTo(Gedung::class, 'id_gedung', 'id_gedung');
    }

    public function unit()
    {
        return $this->belongsTo(Unit::class, 'id_unit', 'id_unit');
    }

    public function subUnit()
    {
        return $this->belongsTo(SubUnit::class, 'id_sub_unit', 'id_sub_unit');
    }

    public function penempatan()
    {
        return $this->hasMany(PenempatanAset::class, 'id_ruangan', 'id_ruangan');
    }

    public function penempatanAktif()
    {
        return $this->hasMany(PenempatanAset::class, 'id_ruangan', 'id_ruangan')
            ->whereNull('tanggal_selesai');
    }

    public function kodeRuangan(): string
    {
        $nomor = trim((string) $this->nomor_ruangan);
        if ($nomor === '') {
            return 'FTI-'.$this->id_ruangan;
        }

        if (str_starts_with(strtoupper($nomor), 'FTI-')) {
            return strtoupper($nomor);
        }

        return 'FTI-'.$nomor;
    }

    public function itemMutasi()
    {
        return $this->hasMany(ItemMutasi::class, 'id_ruangan_tujuan', 'id_ruangan');
    }
}
