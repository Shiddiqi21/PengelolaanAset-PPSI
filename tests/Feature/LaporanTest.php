<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LaporanTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $response = $this->get('/laporan');
        $response->assertRedirect('/login');
    }

    public function test_operator_can_view_laporan_page(): void
    {
        $operator = User::where('username', 'admin')->first();

        $response = $this->actingAs($operator)->get('/laporan');

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Laporan/Index')
            ->has('kpi')
            ->has('periode')
            ->has('sumberPembanding')
            ->has('daftarSelisih')
            ->has('daftarSesuai')
            ->has('rekapPerKategori')
            ->has('totalRekap')
        );
    }

    public function test_pimpinan_can_view_laporan_page(): void
    {
        $pimpinan = User::where('username', 'pimpinan')->first();

        $response = $this->actingAs($pimpinan)->get('/pimpinan/laporan');

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Laporan/Index')
            ->has('kpi')
        );
    }

    public function test_pimpinan_can_view_pratinjau_laporan_page(): void
    {
        $pimpinan = User::where('username', 'pimpinan')->first();

        $response = $this->actingAs($pimpinan)->get('/pimpinan/laporan/pratinjau');

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Laporan/Pratinjau')
            ->has('kpi')
            ->has('rekapPerKategori')
            ->has('totalRekap')
        );
    }

    public function test_kepala_kantor_can_view_laporan_page(): void
    {
        $kepala = User::where('username', 'kepala')->first();

        $response = $this->actingAs($kepala)->get('/kepala-kantor/laporan');

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Laporan/Index')
            ->has('kpi')
        );
    }

    public function test_operator_cannot_close_period_when_discrepancies_exist(): void
    {
        $operator = User::where('username', 'admin')->first();
        $kategori = \App\Models\KategoriAset::query()->first();

        // Buat 1 aset tanpa nomor seri agar pasti muncul selisih
        \App\Models\Aset::create([
            'kode_aset' => 'FTI-TEST-0001',
            'id_kategori' => $kategori->id_kategori,
            'nama_barang' => 'Laptop Uji Selisih',
            'merek' => 'Dell',
            'nomor_seri' => null,
            'tahun_perolehan' => 2026,
            'harga_perolehan' => 10000000,
            'kondisi' => 'baik',
            'status_aset' => 'aktif',
        ]);

        $response = $this->actingAs($operator)->post('/laporan/tutup-periode', [
            'sumber' => 'Inventaris fisik & dokumen perolehan',
        ]);

        $response->assertSessionHasErrors('periode');
        $this->assertDatabaseMissing('log_aktivitas', [
            'aksi' => 'tutup_periode',
            'nama_tabel' => 'laporan_rekonsiliasi',
        ]);
    }

    public function test_operator_can_close_period_when_clear_and_active_period_advances(): void
    {
        $operator = User::where('username', 'admin')->first();

        // Bersihkan seluruh aset agar 0 selisih untuk menguji penutupan periode
        \Illuminate\Support\Facades\Schema::disableForeignKeyConstraints();
        \App\Models\Aset::query()->delete();
        \Illuminate\Support\Facades\Schema::enableForeignKeyConstraints();

        $sebelum = $this->actingAs($operator)->get('/laporan');
        $sebelum->assertInertia(fn (Assert $page) => $page
            ->where('bisaTutupPeriode', true)
            ->where('modeArsipPeriode', false)
        );

        $response = $this->actingAs($operator)->post('/laporan/tutup-periode', [
            'sumber' => 'Inventaris fisik & dokumen perolehan',
        ]);

        $response->assertRedirect(route('laporan.index', ['sumber' => 'Inventaris fisik & dokumen perolehan']));
        $this->assertDatabaseHas('log_aktivitas', [
            'aksi' => 'tutup_periode',
            'nama_tabel' => 'laporan_rekonsiliasi',
        ]);

        $log = \App\Models\LogAktivitas::where('aksi', 'tutup_periode')
            ->where('nama_tabel', 'laporan_rekonsiliasi')
            ->firstOrFail();
        $detail = json_decode((string) $log->detail, true);
        $namaPeriodeDitutup = $detail['nama_periode'];

        // Setelah ditutup, riwayat berisi 1 periode & periode aktif maju 1 bulan
        $sesudah = $this->actingAs($operator)->get('/laporan');
        $sesudah->assertInertia(fn (Assert $page) => $page
            ->has('riwayatPeriode', 1)
            ->where('riwayatPeriode.0.periode', $namaPeriodeDitutup)
            ->where('periodeAktif', fn ($aktif) => $aktif !== $namaPeriodeDitutup)
        );

        // Arsip periode lama dapat dibuka dalam mode arsip (read-only)
        $arsip = $this->actingAs($operator)->get('/laporan?periode='.urlencode($namaPeriodeDitutup));
        $arsip->assertOk();
        $arsip->assertInertia(fn (Assert $page) => $page
            ->where('modeArsipPeriode', true)
            ->where('periode', $namaPeriodeDitutup)
            ->where('bisaTutupPeriode', false)
        );
    }

    public function test_pimpinan_cannot_close_period(): void
    {
        $pimpinan = User::where('username', 'pimpinan')->first();

        $response = $this->actingAs($pimpinan)->post('/laporan/tutup-periode');
        $response->assertForbidden();
    }
}
