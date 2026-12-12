<?php

namespace Database\Seeders;

use App\Models\Peran;
use App\Models\SubUnit;
use App\Models\Unit;
use App\Models\User;
use App\Support\PeranNama;
use Illuminate\Database\Seeder;

class PeranDanAdminSeeder extends Seeder
{
    public function run(): void
    {
        // Sinkronkan nama peran lama jika sudah ada di database
        Peran::query()->where('nama_peran', 'Pemohon')->update([
            'nama_peran' => PeranNama::PEMOHON,
            'deskripsi' => 'Menampung usulan anggota unit serta mengajukan pengadaan, perbaikan, mutasi, dan pengembalian aset unit ke tingkat fakultas.',
        ]);

        Peran::query()->where('nama_peran', 'Pimpinan')->update([
            'nama_peran' => PeranNama::PIMPINAN_1,
            'deskripsi' => 'Menyetujui atau menolak pengajuan dari Ketua Departemen sebelum diverifikasi Wakil Dekan II.',
        ]);

        $peranData = [
            [PeranNama::OPERATOR, 'Mengelola data aset, akun pengguna, dan eksekusi teknis administrasi aset.'],
            [PeranNama::KASI_ASET, 'Mendisposisikan pengajuan ke Operator, memiliki akses eksekusi, dan memonitor hasil input penerimaan barang.'],
            [PeranNama::PIMPINAN_1, 'Menyetujui atau menolak pengajuan dari Ketua Departemen sebelum diverifikasi Wakil Dekan II.'],
            [PeranNama::PIMPINAN_2, 'Memverifikasi diterima atau ditolaknya pengajuan dari Dekan sebelum diteruskan ke Kepala Kantor.'],
            [PeranNama::KEPALA_KANTOR, 'Mengonfirmasi hasil verifikasi pimpinan untuk diteruskan ke Kasi Aset atau dikembalikan ke Ketua Departemen.'],
            [PeranNama::PEMOHON, 'Menampung usulan anggota unit serta mengajukan pengadaan, perbaikan, mutasi, dan pengembalian aset unit ke tingkat fakultas.'],
            [PeranNama::PEGAWAI, 'Melihat aset yang menjadi tanggung jawabnya dan menyampaikan usulan kebutuhan/perbaikan/mutasi/pengembalian aset ke Kepala Unit.'],
            [PeranNama::TEKNISI, 'Mengerjakan tugas perbaikan dan pemeliharaan aset.'],
        ];

        foreach ($peranData as [$nama, $deskripsi]) {
            Peran::query()->updateOrCreate(
                ['nama_peran' => $nama],
                ['deskripsi' => $deskripsi]
            );
        }

        // 1. Unit Tingkat Fakultas + 3 Jurusan/Departemen Resmi FTI Unand
        $fakultas = Unit::query()->firstOrCreate(
            ['nama_unit' => 'Fakultas Teknologi Informasi'],
            ['jenis_unit' => 'fakultas']
        );

        $deptSI = Unit::query()->firstOrCreate(
            ['nama_unit' => 'Departemen Sistem Informasi'],
            ['jenis_unit' => 'departemen']
        );

        $deptTK = Unit::query()->firstOrCreate(
            ['nama_unit' => 'Departemen Teknik Komputer'],
            ['jenis_unit' => 'departemen']
        );

        $deptIF = Unit::query()->firstOrCreate(
            ['nama_unit' => 'Departemen Informatika'],
            ['jenis_unit' => 'departemen']
        );

        // 2. Sub-Unit Fakultas & Departemen
        $tataUsaha = SubUnit::query()->firstOrCreate(
            ['id_unit' => $fakultas->id_unit, 'nama_sub_unit' => 'Tata Usaha Fakultas'],
            ['jenis_sub_unit' => 'tata_usaha']
        );

        // Sub-Unit Departemen Sistem Informasi
        $subSiEnterprise = SubUnit::query()->firstOrCreate(
            ['id_unit' => $deptSI->id_unit, 'nama_sub_unit' => 'Lab System Enterprise'],
            ['jenis_sub_unit' => 'laboratorium']
        );
        SubUnit::query()->firstOrCreate(
            ['id_unit' => $deptSI->id_unit, 'nama_sub_unit' => 'Lab System Development'],
            ['jenis_sub_unit' => 'laboratorium']
        );
        SubUnit::query()->firstOrCreate(
            ['id_unit' => $deptSI->id_unit, 'nama_sub_unit' => 'Lab Rekayasa Data dan Business Intelligence'],
            ['jenis_sub_unit' => 'laboratorium']
        );
        SubUnit::query()->firstOrCreate(
            ['id_unit' => $deptSI->id_unit, 'nama_sub_unit' => 'Lab Tata Kelola dan Infrastruktur Teknologi Informasi'],
            ['jenis_sub_unit' => 'laboratorium']
        );
        SubUnit::query()->firstOrCreate(
            ['id_unit' => $deptSI->id_unit, 'nama_sub_unit' => 'Ruang Seminar Sistem Informasi'],
            ['jenis_sub_unit' => 'administrasi']
        );

        // Sub-Unit Departemen Teknik Komputer & Informatika
        $subTk = SubUnit::query()->firstOrCreate(
            ['id_unit' => $deptTK->id_unit, 'nama_sub_unit' => 'Laboratorium Teknik Komputer'],
            ['jenis_sub_unit' => 'laboratorium']
        );
        $subIf = SubUnit::query()->firstOrCreate(
            ['id_unit' => $deptIF->id_unit, 'nama_sub_unit' => 'Laboratorium Informatika'],
            ['jenis_sub_unit' => 'laboratorium']
        );

        // [username, email, nip, nama_lengkap, peran_utama, unit, sub_unit, peran_tambahan]
        // 12 akun ringkas per peran & departemen FTI Universitas Andalas (password default local: password123)
        $akun = [
            // 1. OPERATOR ASET FAKULTAS
            ['operator', 'operator@fti.unand.ac.id', '199001012020011001', 'Operator Aset', PeranNama::OPERATOR, $fakultas, $tataUsaha, []],

            // 2. PIMPINAN 1 (DEKAN) & PIMPINAN 2 (WAKIL DEKAN II)
            ['dekan', 'dekan@fti.unand.ac.id', '197601012005011001', 'Dekan', PeranNama::PIMPINAN_1, $fakultas, null, []],
            ['wadek', 'wadek2@fti.unand.ac.id', '198001012008011001', 'Wakil Dekan II', PeranNama::PIMPINAN_2, $fakultas, null, []],

            // 3. KEPALA KANTOR, KASI ASET, & TEKNISI FAKULTAS
            ['kepalakantor', 'kepalakantor@fti.unand.ac.id', '197901012006011001', 'Kepala Kantor', PeranNama::KEPALA_KANTOR, $fakultas, $tataUsaha, []],
            ['kasiaset', 'kasiaset@fti.unand.ac.id', '198501012012011001', 'Kasi Aset', PeranNama::KASI_ASET, $fakultas, $tataUsaha, []],
            ['teknisi', 'teknisi@fti.unand.ac.id', '199201012021011001', 'Teknisi', PeranNama::TEKNISI, $fakultas, $tataUsaha, []],

            // 4. DEPARTEMEN SISTEM INFORMASI (Kepala Unit & Pegawai/Dosen)
            ['kadep_si', 'kadep.si@fti.unand.ac.id', '198201012010011001', 'Kepala Departemen SI', PeranNama::PEMOHON, $deptSI, null, []],
            ['pegawai_si', 'pegawai.si@fti.unand.ac.id', '199101012019011001', 'Pegawai SI', PeranNama::PEGAWAI, $deptSI, null, []],

            // 5. DEPARTEMEN TEKNIK KOMPUTER (Kepala Unit & Pegawai/Dosen)
            ['kadep_tk', 'kadep.tk@fti.unand.ac.id', '198301012010011002', 'Kepala Departemen TK', PeranNama::PEMOHON, $deptTK, null, []],
            ['pegawai_tk', 'pegawai.tk@fti.unand.ac.id', '199101012019011002', 'Pegawai TK', PeranNama::PEGAWAI, $deptTK, null, []],

            // 6. DEPARTEMEN INFORMATIKA (Kepala Unit & Pegawai/Dosen)
            ['kadep_if', 'kadep.if@fti.unand.ac.id', '198401012010011003', 'Kepala Departemen IF', PeranNama::PEMOHON, $deptIF, null, []],
            ['pegawai_if', 'pegawai.if@fti.unand.ac.id', '199101012019011003', 'Pegawai IF', PeranNama::PEGAWAI, $deptIF, null, []],
        ];

        $passwordAkun = 'password123';

        // Di production wajib mengisi ADMIN_AWAL_PASSWORD di .env.
        // Secara bawaan seluruh 12 akun 8 peran awal dibuat agar seluruh alur peran siap digunakan;
        // set SEED_ONLY_ADMIN=true bila hanya ingin membuat akun operator awal saja.
        if (app()->environment('production')) {
            $passwordAkun = env('ADMIN_AWAL_PASSWORD');

            if (! $passwordAkun) {
                $this->command?->warn('Production: akun admin awal dilewati. Isi ADMIN_AWAL_PASSWORD di .env lalu jalankan seeder lagi.');

                return;
            }

            if (filter_var(env('SEED_ONLY_ADMIN', false), FILTER_VALIDATE_BOOL)) {
                $akun = [$akun[0]];
            }
        }

        foreach ($akun as [$username, $email, $nip, $nama, $peran, $unit, $subUnit, $peranTambahan]) {
            $role = Peran::query()->where('nama_peran', $peran)->first();

            $user = User::query()->updateOrCreate(
                ['username' => $username],
                [
                    'id_peran' => $role->id_peran,
                    'id_unit' => $unit->id_unit,
                    'id_sub_unit' => $subUnit?->id_sub_unit,
                    'nip' => $nip,
                    'nama_lengkap' => $nama,
                    'email' => $email,
                    'password_hash' => $passwordAkun,
                    'is_aktif' => true,
                ]
            );

            $idPeranSemua = [$role->id_peran];
            foreach ($peranTambahan as $namaTambahan) {
                $idTambahan = Peran::query()->where('nama_peran', $namaTambahan)->value('id_peran');
                if ($idTambahan) {
                    $idPeranSemua[] = $idTambahan;
                }
            }
            $user->semuaPeran()->sync(array_unique($idPeranSemua));
        }
    }
}
