<?php

namespace Tests\Feature;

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
}
