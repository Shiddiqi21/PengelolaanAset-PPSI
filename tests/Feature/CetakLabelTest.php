<?php

namespace Tests\Feature;

use App\Models\Aset;
use App\Models\KategoriAset;
use App\Models\Peran;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CetakLabelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app['env'] = 'local';
        $this->seed(DatabaseSeeder::class);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $response = $this->get('/cetak-label');
        $response->assertRedirect('/login');
    }

    public function test_non_operator_cannot_access_cetak_label(): void
    {
        $teknisi = User::where('username', 'teknisi')->first();
        $response = $this->actingAs($teknisi)->get('/cetak-label');
        $response->assertForbidden();
    }

    public function test_operator_can_view_cetak_label_page_with_seeded_assets(): void
    {
        $operator = User::where('username', 'operator')->first();

        $response = $this->actingAs($operator)->get('/cetak-label');

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Label/Index')
            ->has('daftarAset.data')
            ->has('opsiKategori')
            ->has('filter')
        );
    }

    public function test_filter_by_keyword_searches_code_and_name(): void
    {
        $operator = User::where('username', 'operator')->first();

        $response = $this->actingAs($operator)->get('/cetak-label?q=FTI-2024-0001');

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Label/Index')
            ->where('filter.q', 'FTI-2024-0001')
            ->has('daftarAset.data', 1)
            ->where('daftarAset.data.0.kode_aset', 'FTI-2024-0001')
            ->has('daftarAset.data.0.url_scan')
            ->has('daftarAset.data.0.qr_ringkasan')
            ->has('daftarAset.data.0.perbaikan_terakhir')
        );
    }

    public function test_qr_scan_page_displays_asset_identity_repair_status_and_full_history(): void
    {
        $aset = Aset::where('kode_aset', 'FTI-2024-0001')->firstOrFail();
        $pemohon = User::where('username', 'kadep_si')->firstOrFail();
        $teknisi = User::where('username', 'teknisi')->firstOrFail();

        $pengajuan = \App\Models\Pengajuan::create([
            'id_pemohon' => $pemohon->id_pengguna,
            'nomor_pengajuan' => 'PRB-2026-0999',
            'jenis_pengajuan' => 'perbaikan',
            'tanggal_pengajuan' => now(),
            'keterangan' => 'Perbaikan engsel dan baterai laptop',
            'status' => 'diproses',
        ]);

        \App\Models\ItemPerbaikan::create([
            'id_pengajuan' => $pengajuan->id_pengajuan,
            'id_aset' => $aset->id_aset,
            'id_teknisi' => $teknisi->id_pengguna,
            'deskripsi_kerusakan' => 'Baterai cepat habis dan engsel longgar',
            'status_perbaikan' => 'dalam_perbaikan',
            'tanggal_mulai' => now(),
            'catatan_teknisi' => 'Sedang penggantian sel baterai',
        ]);

        \App\Models\PemeliharaanAset::create([
            'id_aset' => $aset->id_aset,
            'id_pelaksana' => $teknisi->id_pengguna,
            'tanggal_jadwal' => now()->addDays(7),
            'jenis_pemeliharaan' => 'Pembersihan thermal paste & kipas',
            'status' => 'terjadwal',
            'uraian' => 'Jadwal rutin semester ganjil',
        ]);

        // 1. Dapat diakses langsung saat di-scan kamera HP (tanpa login)
        $this->get('/aset-qr/FTI-2024-0001')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Label/ScanAset')
                ->where('aset.kode_aset', 'FTI-2024-0001')
                ->where('perbaikanAktif.nomor_pengajuan', 'PRB-2026-0999')
                ->where('perbaikanAktif.status_perbaikan', 'dalam_perbaikan')
                ->has('riwayatPerbaikan', 1)
                ->has('riwayatPemeliharaan')
                ->has('riwayatPenempatan')
            );

        // 2. Saat dibuka oleh Operator yang sudah login, tautan aksi Master Aset aktif
        $operator = User::where('username', 'operator')->firstOrFail();
        $this->actingAs($operator)->get('/aset-qr/FTI-2024-0001')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Label/ScanAset')
                ->where('tautanAksi.bisa_master_aset', true)
            );
    }
}
