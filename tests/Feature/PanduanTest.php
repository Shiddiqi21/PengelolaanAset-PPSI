<?php

namespace Tests\Feature;

use App\Models\Peran;
use App\Models\User;
use App\Support\PeranNama;
use Database\Seeders\PeranDanAdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PanduanTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PeranDanAdminSeeder::class);
    }

    private function akun(string $peran): User
    {
        $p = Peran::where('nama_peran', $peran)->firstOrFail();

        return User::factory()->create([
            'id_peran' => $p->id_peran,
            'is_aktif' => true,
        ]);
    }

    public function test_semua_peran_dapat_membuka_halaman_panduan_dan_melihat_8_peran(): void
    {
        Storage::fake('local');

        $pegawai = $this->akun(PeranNama::PEGAWAI);

        $this->actingAs($pegawai)
            ->get(route('panduan'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Panduan/Index')
                ->where('peranAktifDefault', 'pegawai')
                ->where('bolehEdit', false)
                ->has('daftarPanduan', 8)
            );
    }

    public function test_operator_dapat_mengedit_dan_mereset_panduan_peran_serta_non_operator_ditolak(): void
    {
        Storage::fake('local');

        $operator = $this->akun(PeranNama::OPERATOR);
        $pegawai = $this->akun(PeranNama::PEGAWAI);

        // Non-operator tidak boleh edit panduan -> 403
        $this->actingAs($pegawai)
            ->put(route('panduan.update', 'pegawai'), [
                'judul' => 'Diubah Pegawai',
                'ringkasan' => 'Tidak boleh',
                'langkah' => ['Langkah 1'],
            ])
            ->assertForbidden();

        // Operator edit panduan peran 'pegawai'
        $this->actingAs($operator)
            ->put(route('panduan.update', 'pegawai'), [
                'judul' => 'Panduan Khusus Pegawai FTI 2026',
                'ringkasan' => 'Ringkasan terbaru untuk pegawai dan dosen FTI.',
                'langkah' => [
                    'Masuk menggunakan akun institusi FTI.',
                    'Periksa aset pribadi dan ajukan usulan melalui menu Usulan Aset ke Unit.',
                ],
                'catatan' => 'Hubungi Operator bila ada selisih data aset.',
            ])
            ->assertRedirect(route('panduan', ['peran' => 'pegawai']))
            ->assertSessionHas('status');

        // Verifikasi perubahan tersimpan dan muncul saat dibuka kembali
        $this->actingAs($pegawai)
            ->get(route('panduan'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('daftarPanduan.6.judul', 'Panduan Khusus Pegawai FTI 2026')
                ->where('daftarPanduan.6.is_kustom', true)
            );

        // Operator reset ke standar bawaan
        $this->actingAs($operator)
            ->post(route('panduan.reset', 'pegawai'))
            ->assertRedirect(route('panduan', ['peran' => 'pegawai']))
            ->assertSessionHas('status');

        $this->actingAs($pegawai)
            ->get(route('panduan'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('daftarPanduan.6.judul', 'Panduan Pegawai / Dosen')
                ->where('daftarPanduan.6.is_kustom', false)
            );
    }
}
