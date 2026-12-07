<?php

namespace Tests\Feature;

use App\Models\Aset;
use App\Models\KategoriAset;
use App\Models\PenempatanAset;
use App\Models\Ruangan;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class KartuKendaliTest extends TestCase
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
        $response = $this->get('/kartu-kendali');
        $response->assertRedirect('/login');
    }

    public function test_non_operator_cannot_access_kartu_kendali(): void
    {
        $teknisi = User::where('username', 'teknisi')->first();
        $response = $this->actingAs($teknisi)->get('/kartu-kendali');
        $response->assertForbidden();
    }

    public function test_operator_can_view_kartu_kendali_page(): void
    {
        $operator = User::where('username', 'admin')->first();

        $response = $this->actingAs($operator)->get('/kartu-kendali');

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('KartuKendali/Index')
            ->has('daftarRuangan')
            ->has('ruanganAktif')
            ->has('penanggungJawab')
            ->has('daftarAset')
            ->has('tanggalPosisi')
            ->has('nomorDokumen')
            ->has('operatorNama')
        );
    }

    public function test_operator_can_switch_room_filter(): void
    {
        $operator = User::where('username', 'admin')->first();
        $ruangan = Ruangan::first();

        $this->assertNotNull($ruangan);

        $response = $this->actingAs($operator)->get('/kartu-kendali?ruangan=' . $ruangan->id_ruangan);

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('KartuKendali/Index')
            ->where('ruanganAktif.id_ruangan', $ruangan->id_ruangan)
            ->has('daftarAsetDir')
            ->where('penandatangan.uakpb.nama', 'Husnil Kamil, M.T.')
            ->where('penandatangan.pj_ruangan.nama', 'Widya Astuti, SE., M.Si')
        );
    }

    public function test_operator_can_update_dir_identitas_and_download_dir_pdf(): void
    {
        $operator = User::where('username', 'admin')->first();
        $ruangan = Ruangan::firstOrFail();

        $this->actingAs($operator)
            ->withSession(['_token' => 'dir-token'])
            ->patch(route('kartu-kendali.identitas.update', $ruangan->id_ruangan), [
                '_token' => 'dir-token',
                'kode_upb' => '018',
                'unit_pemakai' => 'Wakil Dekan 2',
            ])
            ->assertRedirect();

        $ruangan->refresh();
        $this->assertSame('018', $ruangan->kode_upb);
        $this->assertSame('Wakil Dekan 2', $ruangan->unit_pemakai);

        $this->actingAs($operator)
            ->get(route('kartu-kendali.pdf', ['ruangan' => $ruangan->id_ruangan, 'mode_tabel' => 'dir']))
            ->assertOk();
    }

    public function test_dir_displays_historical_snapshot_when_past_date_is_selected(): void
    {
        $operator = User::where('username', 'admin')->firstOrFail();
        $ruangan = Ruangan::firstOrFail();
        $kategori = KategoriAset::firstOrFail();

        // Aset lama: masuk 10 Jan 2025, dipindah keluar 15 Jun 2025
        $asetLama = Aset::create([
            'id_kategori' => $kategori->id_kategori,
            'kode_aset' => 'FTI-SNAP-LAMA',
            'nama_barang' => 'Proyektor Lama Snapshot',
            'tahun_perolehan' => 2025,
            'harga_perolehan' => 5000000,
            'kondisi' => 'baik',
            'status_aset' => 'aktif',
        ]);
        PenempatanAset::create([
            'id_aset' => $asetLama->id_aset,
            'id_ruangan' => $ruangan->id_ruangan,
            'id_pengguna_pj' => $operator->id_pengguna,
            'tanggal_mulai' => '2025-01-10 09:00:00',
            'tanggal_selesai' => '2025-06-15 10:00:00',
            'keterangan' => 'Penempatan awal',
        ]);

        // Aset baru: baru masuk 20 Jun 2025, masih aktif sampai sekarang
        $asetBaru = Aset::create([
            'id_kategori' => $kategori->id_kategori,
            'kode_aset' => 'FTI-SNAP-BARU',
            'nama_barang' => 'Kursi Baru Snapshot',
            'tahun_perolehan' => 2025,
            'harga_perolehan' => 1500000,
            'kondisi' => 'baik',
            'status_aset' => 'aktif',
        ]);
        PenempatanAset::create([
            'id_aset' => $asetBaru->id_aset,
            'id_ruangan' => $ruangan->id_ruangan,
            'id_pengguna_pj' => $operator->id_pengguna,
            'tanggal_mulai' => '2025-06-20 09:00:00',
            'tanggal_selesai' => null,
            'keterangan' => 'Penempatan baru',
        ]);

        // 1. Cek posisi riwayat per 1 Maret 2025 -> asetLama ADA, asetBaru BELUM ADA
        $this->actingAs($operator)
            ->get(route('kartu-kendali.index', ['ruangan' => $ruangan->id_ruangan, 'tanggal' => '2025-03-01']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('modeArsip', true)
                ->where('daftarAset', function ($list) {
                    $kodes = collect($list)->pluck('kode_aset');
                    return $kodes->contains('FTI-SNAP-LAMA') && ! $kodes->contains('FTI-SNAP-BARU');
                })
            );

        // 2. Cek posisi terkini (hari ini) -> asetBaru ADA, asetLama SUDAH KELUAR
        $this->actingAs($operator)
            ->get(route('kartu-kendali.index', ['ruangan' => $ruangan->id_ruangan]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('modeArsip', false)
                ->where('daftarAset', function ($list) {
                    $kodes = collect($list)->pluck('kode_aset');
                    return $kodes->contains('FTI-SNAP-BARU') && ! $kodes->contains('FTI-SNAP-LAMA');
                })
            );
    }
}
