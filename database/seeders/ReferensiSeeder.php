<?php

namespace Database\Seeders;

use App\Models\Gedung;
use App\Models\KategoriAset;
use App\Models\Ruangan;
use App\Models\SubUnit;
use App\Models\Unit;
use App\Models\Vendor;
use Illuminate\Database\Seeder;

/**
 * Data referensi awal Fakultas Teknologi Informasi Universitas Andalas.
 */
class ReferensiSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            ['MSN', 'Peralatan dan mesin', 4],
            ['KMP', 'Komputer dan perangkat pengolah data', 4],
            ['JRG', 'Peralatan jaringan', 4],
            ['ELK', 'Peralatan elektronik', 4],
            ['PRB', 'Perabot kantor dan ruang kuliah', 8],
            ['LAB', 'Peralatan laboratorium', 5],
            ['AC', 'Pendingin ruangan', 8],
        ] as [$kode, $nama, $masaManfaat]) {
            KategoriAset::query()->firstOrCreate(
                ['kode_kategori' => $kode],
                ['nama_kategori' => $nama, 'masa_manfaat_tahun' => $masaManfaat]
            );
        }

        $gedung = Gedung::query()->firstOrCreate(
            ['kode_gedung' => 'GFTI'],
            ['nama_gedung' => 'Gedung Fakultas Teknologi Informasi']
        );

        foreach ([
            ['PT Sumber Alat Kantor', 'Padang', '0751000000'],
            ['CV Mitra Teknologi Padang', 'Padang', '0751000001'],
            ['UD Andalas Elektronik', 'Padang', '0751000002'],
            ['CV Furnitur Andalas', 'Jl. Khatib Sulaiman Padang', '081234567899'],
        ] as [$nama, $alamat, $kontak]) {
            Vendor::query()->firstOrCreate(
                ['nama_vendor' => $nama],
                ['alamat' => $alamat, 'kontak' => $kontak]
            );
        }

        $deptSI = Unit::query()->where('nama_unit', 'Departemen Sistem Informasi')->first();

        if ($deptSI) {
            $subSeminar = SubUnit::query()->firstOrCreate(
                ['id_unit' => $deptSI->id_unit, 'nama_sub_unit' => 'Ruang Seminar Sistem Informasi'],
                ['jenis_sub_unit' => 'administrasi']
            );
            $subEnterprise = SubUnit::query()->firstOrCreate(
                ['id_unit' => $deptSI->id_unit, 'nama_sub_unit' => 'Lab System Enterprise'],
                ['jenis_sub_unit' => 'laboratorium']
            );
            $subDevelopment = SubUnit::query()->firstOrCreate(
                ['id_unit' => $deptSI->id_unit, 'nama_sub_unit' => 'Lab System Development'],
                ['jenis_sub_unit' => 'laboratorium']
            );
            $subRekayasaData = SubUnit::query()->firstOrCreate(
                ['id_unit' => $deptSI->id_unit, 'nama_sub_unit' => 'Lab Rekayasa Data dan Business Intelligence'],
                ['jenis_sub_unit' => 'laboratorium']
            );
            $subTataKelola = SubUnit::query()->firstOrCreate(
                ['id_unit' => $deptSI->id_unit, 'nama_sub_unit' => 'Lab Tata Kelola dan Infrastruktur Teknologi Informasi'],
                ['jenis_sub_unit' => 'laboratorium']
            );

            $ruanganSI = [
                [$deptSI, $subSeminar, 2, 'SI-201', 'Ruang Seminar'],
                [$deptSI, $subEnterprise, 2, 'SI-202', 'Lab System Enterprise'],
                [$deptSI, $subDevelopment, 2, 'SI-203', 'Lab System Development'],
                [$deptSI, $subRekayasaData, 2, 'SI-204', 'Lab Rekayasa Data dan Business Intelligence'],
                [$deptSI, $subTataKelola, 2, 'SI-205', 'Lab Tata Kelola dan Infrastruktur Teknologi Informasi'],
            ];

            foreach ($ruanganSI as [$unit, $subUnit, $lantai, $nomor, $nama]) {
                Ruangan::query()->updateOrCreate(
                    ['id_gedung' => $gedung->id_gedung, 'nomor_ruangan' => $nomor],
                    [
                        'id_unit' => $unit->id_unit,
                        'id_sub_unit' => $subUnit->id_sub_unit,
                        'lantai' => $lantai,
                        'nama_ruangan' => $nama,
                    ]
                );
            }
        }

        // Opsi lokasi khusus untuk aset bergerak / portabel (laptop, kamera, perangkat pinjam pakai pribadi)
        $fakultas = Unit::query()->where('nama_unit', 'Fakultas Teknologi Informasi')->first();
        if ($fakultas) {
            $subTu = SubUnit::query()->firstOrCreate(
                ['id_unit' => $fakultas->id_unit, 'nama_sub_unit' => 'Tata Usaha Fakultas'],
                ['jenis_sub_unit' => 'tata_usaha']
            );

            Ruangan::query()->updateOrCreate(
                ['id_gedung' => $gedung->id_gedung, 'nomor_ruangan' => 'MOV-01'],
                [
                    'id_unit' => $fakultas->id_unit,
                    'id_sub_unit' => $subTu->id_sub_unit,
                    'lantai' => 1,
                    'nama_ruangan' => 'Aset Bergerak (Perangkat Portabel)',
                ]
            );
        }

        $deptTK = Unit::query()->where('nama_unit', 'Departemen Teknik Komputer')->first();
        if ($deptTK) {
            $subTk = SubUnit::query()->firstOrCreate(
                ['id_unit' => $deptTK->id_unit, 'nama_sub_unit' => 'Laboratorium Teknik Komputer'],
                ['jenis_sub_unit' => 'laboratorium']
            );

            foreach ([
                ['TK-101', 'Laboratorium Teknik Komputer'],
                ['TK-102', 'Ruang Dosen Teknik Komputer'],
            ] as [$nomor, $nama]) {
                Ruangan::query()->updateOrCreate(
                    ['id_gedung' => $gedung->id_gedung, 'nomor_ruangan' => $nomor],
                    [
                        'id_unit' => $deptTK->id_unit,
                        'id_sub_unit' => $subTk->id_sub_unit,
                        'lantai' => 1,
                        'nama_ruangan' => $nama,
                    ]
                );
            }
        }

        $deptIF = Unit::query()->where('nama_unit', 'Departemen Informatika')->first();
        if ($deptIF) {
            $subIf = SubUnit::query()->firstOrCreate(
                ['id_unit' => $deptIF->id_unit, 'nama_sub_unit' => 'Laboratorium Informatika'],
                ['jenis_sub_unit' => 'laboratorium']
            );

            foreach ([
                ['IF-101', 'Laboratorium Informatika'],
                ['IF-102', 'Ruang Kuliah Informatika'],
            ] as [$nomor, $nama]) {
                Ruangan::query()->updateOrCreate(
                    ['id_gedung' => $gedung->id_gedung, 'nomor_ruangan' => $nomor],
                    [
                        'id_unit' => $deptIF->id_unit,
                        'id_sub_unit' => $subIf->id_sub_unit,
                        'lantai' => 1,
                        'nama_ruangan' => $nama,
                    ]
                );
            }
        }
    }
}
