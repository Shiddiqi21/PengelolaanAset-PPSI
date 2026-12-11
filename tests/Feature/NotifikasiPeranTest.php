<?php

namespace Tests\Feature;

use App\Models\Aset;
use App\Models\ItemPerbaikan;
use App\Models\KategoriAset;
use App\Models\PemeliharaanAset;
use App\Models\PenempatanAset;
use App\Models\PenerimaanAset;
use App\Models\Pengajuan;
use App\Models\Peran;
use App\Models\RiwayatStatusPengajuan;
use App\Models\Ruangan;
use App\Models\User;
use App\Models\Vendor;
use App\Support\NotifikasiPeran;
use App\Support\PeranNama;
use Database\Seeders\PeranDanAdminSeeder;
use Database\Seeders\ReferensiSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class NotifikasiPeranTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PeranDanAdminSeeder::class);
        $this->seed(ReferensiSeeder::class);
    }

    public function test_setiap_peran_hanya_menerima_notifikasi_sesuai_kewenangannya_dan_semua_tautan_valid(): void
    {
        $operator = User::where('username', 'operator')->firstOrFail();
        $kasi = User::where('username', 'kasiaset')->firstOrFail();
        $dekan = User::where('username', 'dekan')->firstOrFail();
        $wadek2 = User::where('username', 'wadek')->firstOrFail();
        $kakan = User::where('username', 'kepalakantor')->firstOrFail();
        $kadepSI = User::where('username', 'kadep_si')->firstOrFail();
        $pegawaiSI = User::where('username', 'pegawai_si')->firstOrFail();
        $teknisi = User::where('username', 'teknisi')->firstOrFail();

        $kat = KategoriAset::firstOrFail();
        $ruang = Ruangan::where('nomor_ruangan', 'SI-201')->firstOrFail();
        $vendor = Vendor::firstOrFail();

        // 1. Pengajuan untuk Dekan (diajukan)
        $pgjDekan = Pengajuan::create([
            'id_pemohon' => $kadepSI->id_pengguna,
            'nomor_pengajuan' => 'PGD-NOTIF-DEKAN',
            'jenis_pengajuan' => 'pengadaan',
            'status' => 'diajukan',
            'tanggal_pengajuan' => now(),
            'keterangan' => 'Usulan untuk Dekan',
        ]);

        // 2. Pengajuan untuk Wadek II (disetujui_dekan)
        $pgjWadek = Pengajuan::create([
            'id_pemohon' => $kadepSI->id_pengguna,
            'nomor_pengajuan' => 'PGD-NOTIF-WADEK',
            'jenis_pengajuan' => 'pengadaan',
            'status' => 'disetujui_dekan',
            'tanggal_pengajuan' => now(),
            'keterangan' => 'Usulan untuk Wadek II',
        ]);

        // 3. Pengajuan untuk Kepala Kantor (disetujui_wadek2)
        $pgjKakan = Pengajuan::create([
            'id_pemohon' => $kadepSI->id_pengguna,
            'nomor_pengajuan' => 'PGD-NOTIF-KAKAN',
            'jenis_pengajuan' => 'pengadaan',
            'status' => 'disetujui_wadek2',
            'tanggal_pengajuan' => now(),
            'keterangan' => 'Usulan untuk Kepala Kantor',
        ]);

        // 4. Pengajuan untuk Kasi Aset (diteruskan_kasi) + Penerimaan menunggu monitoring
        $pgjKasi = Pengajuan::create([
            'id_pemohon' => $kadepSI->id_pengguna,
            'nomor_pengajuan' => 'PGD-NOTIF-KASI',
            'jenis_pengajuan' => 'pengadaan',
            'status' => 'diteruskan_kasi',
            'tanggal_pengajuan' => now(),
            'keterangan' => 'Usulan untuk Kasi Aset',
        ]);

        PenerimaanAset::create([
            'jenis_penerimaan' => 'hibah',
            'pemberi_barang' => 'Alumni FTI',
            'metode_perolehan' => 'Hibah Langsung',
            'id_verifikator' => $operator->id_pengguna,
            'nomor_nota' => 'NOTA-NOTIF-KASI',
            'tanggal_terima' => now()->toDateString(),
            'status_monitoring_kasi' => 'menunggu',
        ]);

        // 5. Pengajuan siap eksekusi Operator (disetujui_pimpinan)
        $pgjOp = Pengajuan::create([
            'id_pemohon' => $kadepSI->id_pengguna,
            'nomor_pengajuan' => 'PGD-NOTIF-OP',
            'jenis_pengajuan' => 'pengadaan',
            'status' => 'disetujui_pimpinan',
            'tanggal_pengajuan' => now(),
            'keterangan' => 'Siap dieksekusi Operator',
        ]);

        // 6. Usulan tampungan dari Pegawai SI untuk Kepala Unit SI
        $pgjTampung = Pengajuan::create([
            'id_pemohon' => $pegawaiSI->id_pengguna,
            'nomor_pengajuan' => 'PGD-NOTIF-TAMPUNG',
            'jenis_pengajuan' => 'pengadaan',
            'status' => 'draft',
            'tanggal_pengajuan' => now(),
            'keterangan' => 'Usulan pegawai SI',
        ]);

        // Pembaruan status usulan pegawai oleh Kepala Unit
        RiwayatStatusPengajuan::create([
            'id_pengajuan' => $pgjTampung->id_pengajuan,
            'id_pengguna' => $kadepSI->id_pengguna,
            'status_baru' => 'diajukan',
            'catatan' => 'Usulan diteruskan ke Fakultas',
            'waktu' => now(),
        ]);

        // 7. Aset + Tugas Perbaikan & Jadwal Pemeliharaan untuk Teknisi
        $aset = Aset::create([
            'id_kategori' => $kat->id_kategori,
            'kode_aset' => 'FTI-NOTIF-01',
            'nama_barang' => 'Proyektor Lab SI',
            'tahun_perolehan' => 2026,
            'harga_perolehan' => 8000000,
            'kondisi' => 'kurang_baik',
            'status_aset' => 'dalam_perbaikan',
        ]);

        PenempatanAset::create([
            'id_aset' => $aset->id_aset,
            'id_ruangan' => $ruang->id_ruangan,
            'id_pengguna_pj' => $pegawaiSI->id_pengguna,
            'tanggal_mulai' => now(),
            'tanggal_selesai' => null,
        ]);

        ItemPerbaikan::create([
            'id_pengajuan' => $pgjOp->id_pengajuan,
            'id_aset' => $aset->id_aset,
            'id_teknisi' => $teknisi->id_pengguna,
            'id_vendor' => $vendor->id_vendor,
            'deskripsi_kerusakan' => 'Lampu redup',
            'status_perbaikan' => 'dalam_perbaikan',
            'tanggal_mulai' => now(),
        ]);

        PemeliharaanAset::create([
            'id_aset' => $aset->id_aset,
            'id_pelaksana' => $teknisi->id_pengguna,
            'jenis_pemeliharaan' => 'berkala',
            'tanggal_jadwal' => now()->addDays(2)->toDateString(),
            'status' => 'terjadwal',
            'uraian' => 'Pembersihan lensa',
        ]);

        // Verifikasi isolasi peran + validitas 100% semua href yang dikirim ke setiap peran
        $skenario = [
            ['user' => $dekan, 'harusAda' => 'PGD-NOTIF-DEKAN', 'tidakBolehAda' => 'PGD-NOTIF-WADEK'],
            ['user' => $wadek2, 'harusAda' => 'PGD-NOTIF-WADEK', 'tidakBolehAda' => 'PGD-NOTIF-DEKAN'],
            ['user' => $kakan, 'harusAda' => 'PGD-NOTIF-KAKAN', 'tidakBolehAda' => 'PGD-NOTIF-KASI'],
            ['user' => $kasi, 'harusAda' => 'NOTA-NOTIF-KASI', 'tidakBolehAda' => 'PGD-NOTIF-DEKAN'],
            ['user' => $operator, 'harusAda' => 'PGD-NOTIF-OP', 'tidakBolehAda' => 'PGD-NOTIF-DEKAN'],
            ['user' => $kadepSI, 'harusAda' => 'PGD-NOTIF-TAMPUNG', 'tidakBolehAda' => 'NOTA-NOTIF-KASI'],
            ['user' => $teknisi, 'harusAda' => 'Proyektor Lab SI', 'tidakBolehAda' => 'PGD-NOTIF-DEKAN'],
            ['user' => $pegawaiSI, 'harusAda' => 'PGD-NOTIF-TAMPUNG', 'tidakBolehAda' => 'PGD-NOTIF-OP'],
        ];

        foreach ($skenario as $s) {
            $notif = NotifikasiPeran::untuk($s['user']);
            $teksGabungan = collect($notif['items'])
                ->map(fn ($i) => $i['judul'].' '.$i['detail'])
                ->implode(' | ');

            $this->assertGreaterThan(0, $notif['total'], "Notifikasi kosong untuk {$s['user']->username}");
            $this->assertStringContainsString($s['harusAda'], $teksGabungan);
            $this->assertStringNotContainsString($s['tidakBolehAda'], $teksGabungan);

            // Pastikan SETIAP tautan notifikasi dapat dibuka tanpa 403/404/500 oleh peran tersebut
            foreach ($notif['items'] as $item) {
                $this->actingAs($s['user'])
                    ->get($item['href'])
                    ->assertOk();
            }
        }

        // Pastikan Inertia shared prop 'notifikasi' terkirim pada halaman dashboard
        $this->actingAs($dekan)
            ->get(route('pimpinan.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('notifikasi.items')
                ->where('notifikasi.total', fn ($t) => $t >= 1)
            );
    }

    public function test_akun_peran_ganda_menerima_notifikasi_gabungan_kedua_perannya(): void
    {
        $kakan = User::where('username', 'kepalakantor')->firstOrFail();
        $kadepSI = User::where('username', 'kadep_si')->firstOrFail();
        $peranPemohon = Peran::where('nama_peran', PeranNama::PEMOHON)->firstOrFail();
        $kakan->semuaPeran()->syncWithoutDetaching([$peranPemohon->id_peran]);
        $kakan->update(['id_unit' => $kadepSI->id_unit]);
        $kakan->refresh();

        $pegawaiSI = User::where('username', 'pegawai_si')->firstOrFail();

        Pengajuan::create([
            'id_pemohon' => $kadepSI->id_pengguna,
            'nomor_pengajuan' => 'PGD-GANDA-KAKAN',
            'jenis_pengajuan' => 'pengadaan',
            'status' => 'disetujui_wadek2',
            'tanggal_pengajuan' => now(),
            'keterangan' => 'Untuk Kepala Kantor',
        ]);

        Pengajuan::create([
            'id_pemohon' => $pegawaiSI->id_pengguna,
            'nomor_pengajuan' => 'PGD-GANDA-UNIT',
            'jenis_pengajuan' => 'pengadaan',
            'status' => 'draft',
            'tanggal_pengajuan' => now(),
            'keterangan' => 'Usulan anggota unit',
        ]);

        $notif = NotifikasiPeran::untuk($kakan);
        $teks = collect($notif['items'])->pluck('judul')->implode(' | ');

        $this->assertStringContainsString('PGD-GANDA-KAKAN', $teks);
        $this->assertStringContainsString('PGD-GANDA-UNIT', $teks);
    }
}
