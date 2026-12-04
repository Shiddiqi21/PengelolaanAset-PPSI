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
        // Sinkronkan nama peran lama 'Pemohon' jika sudah ada di database menjadi 'Kepala Unit'
        Peran::query()->where('nama_peran', 'Pemohon')->update([
            'nama_peran' => PeranNama::PEMOHON,
            'deskripsi' => 'Menampung usulan anggota unit serta mengajukan pengadaan, perbaikan, mutasi, dan penghapusan aset unit ke tingkat fakultas.',
        ]);

        // Sinkronkan nama peran lama 'Pimpinan' jika sudah ada di database menjadi 'Wakil Dekan II'
        Peran::query()->where('nama_peran', 'Pimpinan')->update([
            'nama_peran' => PeranNama::PIMPINAN,
            'deskripsi' => 'Wakil Dekan II: memverifikasi, memfilter kelayakan/anggaran pengajuan, dan memantau laporan aset fakultas.',
        ]);

        $peranData = [
            [PeranNama::OPERATOR, 'Fokus pada input data penerimaan aset, distribusi barang, mutasi, perbaikan, penghapusan, dan pengelolaan master inventaris.'],
            [PeranNama::DEKAN, 'Mengetahui dan memberikan persetujuan umum tingkat pimpinan tertinggi fakultas pada awal alur disposisi pengajuan.'],
            [PeranNama::PIMPINAN, 'Wakil Dekan II: memverifikasi, memfilter kelayakan/anggaran pengajuan, dan memantau laporan aset fakultas.'],
            [PeranNama::KEPALA_KANTOR, 'Meneruskan disposisi dari Wakil Dekan II, mengonfirmasi revisi pengajuan, serta menampung titipan pengajuan pimpinan.'],
            [PeranNama::KASI_ASET, 'Fokus pada monitoring hasil inputan penerimaan aset, eksekusi pengadaan lapangan, dan mendisposisikan pekerjaan ke Operator Aset.'],
            [PeranNama::PEMOHON, 'Menampung usulan anggota unit serta mengajukan pengadaan, perbaikan, mutasi, dan penghapusan aset unit ke tingkat fakultas.'],
            [PeranNama::PEGAWAI, 'Melihat aset yang menjadi tanggung jawabnya dan menyampaikan usulan kebutuhan/perbaikan aset ke Kepala Unit.'],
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
        // Data riil Tenaga Kependidikan & Tenaga Pendidik FTI Universitas Andalas
        $akun = [
            // 1. OPERATOR ASET FAKULTAS (Input Penerimaan & Distribusi Aset)
            ['admin', 'rikibasra@fti.unand.ac.id', null, 'Riki Basra, A.Md', PeranNama::OPERATOR, $fakultas, $tataUsaha, []],

            // 1B. DEKAN FAKULTAS (Mengetahui / Approval Umum Awal)
            ['dekan', 'dekan@fti.unand.ac.id', '197608152006042041', 'Prof. Dr. Lusi Susanti', PeranNama::DEKAN, $fakultas, $tataUsaha, []],

            // 1C. KASI ASET & KEUANGAN (Monitoring Penerimaan & Eksekusi Pengadaan Lapangan)
            ['kasiaset', 'kasiaset@fti.unand.ac.id', '198305142009122001', 'Yuliana Fitri, S.E.', PeranNama::KASI_ASET, $fakultas, $tataUsaha, []],

            // 2. PIMPINAN FAKULTAS / WAKIL DEKAN II (Verifikasi & Filter Pengajuan)
            ['pimpinan', 'lusisusanti@fti.unand.ac.id', '197608152006042040', 'Lusi Susanti', PeranNama::PIMPINAN, $fakultas, $tataUsaha, []],
            ['rianferdian', 'rianferdian@fti.unand.ac.id', '198609162014041001', 'Rian Ferdian', PeranNama::PIMPINAN, $deptTK, $subTk, [PeranNama::PEGAWAI]],
            ['husnilkamil', 'husnilkamil@fti.unand.ac.id', '198201182008121002', 'Husnil Kamil', PeranNama::PIMPINAN, $deptSI, $subSiEnterprise, [PeranNama::PEGAWAI]],

            // 3. KEPALA KANTOR SEKRETARIAT
            ['kepala', 'khairismanfedra@fti.unand.ac.id', null, 'Khairisman Fedra, S.Pt', PeranNama::KEPALA_KANTOR, $fakultas, $tataUsaha, []],

            // 4. KEPALA UNIT / KETUA DEPARTEMEN (3 Jurusan FTI Unand)
            // - Kepala Unit Departemen Sistem Informasi: Ricky Akbar
            ['pemohon', 'rickyakbar@fti.unand.ac.id', '198410062012121001', 'Ricky Akbar', PeranNama::PEMOHON, $deptSI, $subSiEnterprise, [PeranNama::PEGAWAI]],
            // - Kepala Unit Departemen Teknik Komputer: Dr. Eng. Tati Erlina
            ['tatierlina', 'tatierlina@fti.unand.ac.id', '197804142002122003', 'Dr. Eng. Tati Erlina', PeranNama::PEMOHON, $deptTK, $subTk, [PeranNama::PEGAWAI]],
            // - Kepala Unit Departemen Informatika: Dr. Wahyudi, S.T., M.T.
            ['wahyudi', 'wahyudi@fti.unand.ac.id', '198105052014041001', 'Dr. Wahyudi, S.T., M.T.', PeranNama::PEMOHON, $deptIF, $subIf, [PeranNama::PEGAWAI]],

            // 5. TEKNISI FAKULTAS
            ['teknisi', 'khalifatulamin@fti.unand.ac.id', null, 'Khalifatul Amin, A.Md', PeranNama::TEKNISI, $fakultas, $tataUsaha, []],
            ['divajannatul', 'divajannatul@fti.unand.ac.id', null, 'Diva Jannatul Makwa, A.Md.T', PeranNama::TEKNISI, $fakultas, $tataUsaha, []],

            // 6A. DOSEN DEPARTEMEN SISTEM INFORMASI (Sesuai laman resmi FTI Unand)
            ['suryaafnarius', 'suryaafnarius@fti.unand.ac.id', '196404091995121001', 'Surya Afnarius', PeranNama::PEGAWAI, $deptSI, $subSiEnterprise, []],
            ['fajrilakbar', 'fajrilakbar@fti.unand.ac.id', '198001102008121001', 'Fajril Akbar', PeranNama::PEGAWAI, $deptSI, $subSiEnterprise, []],
            ['hasdiputra', 'hasdiputra@fti.unand.ac.id', '198307272008121003', 'Hasdi Putra', PeranNama::PEGAWAI, $deptSI, $subSiEnterprise, []],
            ['mezasilvana', 'mezasilvana@fti.unand.ac.id', '198103252008122003', 'Meza Silvana', PeranNama::PEGAWAI, $deptSI, $subSiEnterprise, []],
            ['harissuryamen', 'harissuryamen@fti.unand.ac.id', '197503232012121001', 'Haris Suryamen', PeranNama::PEGAWAI, $deptSI, $subSiEnterprise, []],
            ['dwiwelly', 'dwiwelly@fti.unand.ac.id', '199108122019032018', 'Dwi Welly Sukma Nirad', PeranNama::PEGAWAI, $deptSI, $subSiEnterprise, []],
            ['jefrilrahmadoni', 'jefrilrahmadoni@fti.unand.ac.id', '198904152019031009', 'Jefril Rahmadoni', PeranNama::PEGAWAI, $deptSI, $subSiEnterprise, []],
            ['afriyantidwi', 'afriyantidwi@fti.unand.ac.id', '198904212019032024', 'Afriyanti Dwi Kartika', PeranNama::PEGAWAI, $deptSI, $subSiEnterprise, []],
            ['ullyamega', 'ullyamega@fti.unand.ac.id', '199011032019032008', 'Ullya Mega Wahyuni', PeranNama::PEGAWAI, $deptSI, $subSiEnterprise, []],
            ['adiarga', 'adiarga@fti.unand.ac.id', '199208202019031005', 'Adi Arga Arifnur', PeranNama::PEGAWAI, $deptSI, $subSiEnterprise, []],
            ['hafizahhanim', 'hafizahhanim@fti.unand.ac.id', '199309292019032022', 'Hafizah Hanim', PeranNama::PEGAWAI, $deptSI, $subSiEnterprise, []],
            ['rahmatikapratama', 'rahmatikapratama@fti.unand.ac.id', '199308152022032017', 'Rahmatika Pratama Santi', PeranNama::PEGAWAI, $deptSI, $subSiEnterprise, []],
            ['nisadwi', 'nisadwi@fti.unand.ac.id', '199206042024062001', 'Nisa Dwi Angresti', PeranNama::PEGAWAI, $deptSI, $subSiEnterprise, []],
            ['hafzatinnurlatifa', 'hafzatinnurlatifa@fti.unand.ac.id', '199601222024062002', 'Hafzatin Nurlatifa', PeranNama::PEGAWAI, $deptSI, $subSiEnterprise, []],
            ['ainahubby', 'ainahubby@fti.unand.ac.id', null, 'Aina Hubby Aziira, M.Eng.', PeranNama::PEGAWAI, $deptSI, $subSiEnterprise, []],
            ['febbyapri', 'febbyapri@fti.unand.ac.id', null, 'Febby Apri Wenando, M.Eng.', PeranNama::PEGAWAI, $deptSI, $subSiEnterprise, []],

            // 6B. DOSEN DEPARTEMEN TEKNIK KOMPUTER (Sesuai laman resmi FTI Unand)
            ['pegawai', 'ratnaaisuwarya@fti.unand.ac.id', '198410302008122002', 'Ratna Aisuwarya', PeranNama::PEGAWAI, $deptTK, $subTk, []],
            ['wermankasoep', 'wermankasoep@fti.unand.ac.id', null, 'Ir. Werman Kasoep, M.Kom.', PeranNama::PEGAWAI, $deptTK, $subTk, []],
            ['budirahmadya', 'budirahmadya@fti.unand.ac.id', '198112222008121004', 'Budi Rahmadya', PeranNama::PEGAWAI, $deptTK, $subTk, []],
            ['rahmiekaputri', 'rahmiekaputri@fti.unand.ac.id', '198407232008012001', 'Rahmi Eka Putri', PeranNama::PEGAWAI, $deptTK, $subTk, []],
            ['derisma', 'derisma@fti.unand.ac.id', '198204192010122001', 'Derisma', PeranNama::PEGAWAI, $deptTK, $subTk, []],
            ['dodonyendri', 'dodonyendri@fti.unand.ac.id', '196303091986031001', 'Dodon Yendri', PeranNama::PEGAWAI, $deptTK, $subTk, []],
            ['hafizhersyah', 'hafizhersyah@fti.unand.ac.id', '198502112008011003', 'Mohammad Hafiz Hersyah', PeranNama::PEGAWAI, $deptTK, $subTk, []],
            ['dodyichwana', 'dodyichwana@fti.unand.ac.id', '198611072015041001', 'Dody Ichwana Putra', PeranNama::PEGAWAI, $deptTK, $subTk, []],
            ['lathifaharief', 'lathifaharief@fti.unand.ac.id', '198109122014042001', 'Lathifah Arief', PeranNama::PEGAWAI, $deptTK, $subTk, []],
            ['nefyputery', 'nefyputery@fti.unand.ac.id', '199111192018032001', 'Nefy Putery Novani', PeranNama::PEGAWAI, $deptTK, $subTk, []],
            ['destayolanda', 'destayolanda@fti.unand.ac.id', '199112152024062001', 'Desta Yolanda', PeranNama::PEGAWAI, $deptTK, $subTk, []],
            ['rifkisuwandi', 'rifkisuwandi@fti.unand.ac.id', '199402062022031004', 'Rifki Suwandi', PeranNama::PEGAWAI, $deptTK, $subTk, []],
            ['yoanpurbolingga', 'yoanpurbolingga@fti.unand.ac.id', '199303272024061002', 'Yoan Purbolingga', PeranNama::PEGAWAI, $deptTK, $subTk, []],
            ['rizkahadelina', 'rizkahadelina@fti.unand.ac.id', null, 'Rizka Hadelina, M.T.', PeranNama::PEGAWAI, $deptTK, $subTk, []],
            ['arryaanandika', 'arryaanandika@fti.unand.ac.id', null, 'Arrya Anandika, M.T.', PeranNama::PEGAWAI, $deptTK, $subTk, []],

            // 6C. DOSEN DEPARTEMEN INFORMATIKA
            ['afdhaldinilhak', 'afdhaldinilhak@fti.unand.ac.id', '199006232024061001', 'Afdhal Dinilhak, M.Kom', PeranNama::PEGAWAI, $deptIF, $subIf, []],
            ['ajengdwiasti', 'ajengdwiasti@fti.unand.ac.id', '199506032024062001', 'Ajeng Dwi Asti, S.Komp, M.Kom', PeranNama::PEGAWAI, $deptIF, $subIf, []],
            ['anggihadi', 'anggihadi@fti.unand.ac.id', '199309242024061003', 'Anggi Hadi Wijaya', PeranNama::PEGAWAI, $deptIF, $subIf, []],
            ['arifanrahman', 'arifanrahman@fti.unand.ac.id', '199408282024061001', 'Arifan Rahman', PeranNama::PEGAWAI, $deptIF, $subIf, []],
            ['budysatria', 'budysatria@fti.unand.ac.id', '110199204202405101', 'Budy Satria', PeranNama::PEGAWAI, $deptIF, $subIf, []],
            ['luthfilkhairi', 'luthfilkhairi@fti.unand.ac.id', '110199406202405102', 'Luthfil Khairi', PeranNama::PEGAWAI, $deptIF, $subIf, []],
            ['nurfiah', 'nurfiah@fti.unand.ac.id', '110199108202405101', 'Nurfiah', PeranNama::PEGAWAI, $deptIF, $subIf, []],
        ];

        $passwordAkun = 'password';

        // Di production akun contoh tidak dibuat. Hanya admin awal, dan hanya bila
        // ADMIN_AWAL_PASSWORD diisi di .env. Setelah masuk, segera ganti kata sandinya.
        if (app()->environment('production')) {
            $passwordAkun = env('ADMIN_AWAL_PASSWORD');

            if (! $passwordAkun) {
                $this->command?->warn('Production: akun admin awal dilewati. Isi ADMIN_AWAL_PASSWORD di .env lalu jalankan seeder lagi.');

                return;
            }

            $akun = [$akun[0]];
        }

        foreach ($akun as [$username, $email, $nip, $nama, $peran, $unit, $subUnit, $peranTambahan]) {
            $role = Peran::query()->where('nama_peran', $peran)->first();

            $user = User::query()->updateOrCreate(
                ['username' => $username],
                [
                    'id_peran' => $role->id_peran,
                    'id_unit' => $unit->id_unit,
                    'id_sub_unit' => $subUnit->id_sub_unit,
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
