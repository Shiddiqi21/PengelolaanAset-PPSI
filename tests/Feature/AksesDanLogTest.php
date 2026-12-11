<?php

namespace Tests\Feature;

use App\Models\Peran;
use App\Models\User;
use App\Support\PeranNama;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AksesDanLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_inactive_account_cannot_login(): void
    {
        $user = User::factory()->create(['is_aktif' => false]);

        $this->post('/login', [
            'username' => $user->username,
            'password' => 'password',
        ])->assertSessionHasErrors('username');

        $this->assertGuest();
        $this->assertDatabaseHas('log_aktivitas', [
            'aksi' => 'login_gagal',
            'id_pengguna' => $user->id_pengguna,
        ]);
    }

    public function test_successful_login_is_recorded(): void
    {
        $user = User::factory()->create();

        $this->post('/login', [
            'username' => $user->username,
            'password' => 'password',
        ])->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticated();
        $this->assertDatabaseHas('log_aktivitas', [
            'aksi' => 'login',
            'id_pengguna' => $user->id_pengguna,
        ]);
    }

    public function test_wrong_role_cannot_open_account_management(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/pengguna')->assertForbidden();
    }

    public function test_operator_can_create_account_and_other_role_is_blocked_from_log(): void
    {
        $operator = $this->userWithRole(PeranNama::OPERATOR);
        $pegawai = $this->userWithRole(PeranNama::PEGAWAI);

        $this->actingAs($pegawai)->get('/log-aktivitas')->assertForbidden();

        $this->actingAs($operator)->post('/pengguna', [
            'peran' => [$pegawai->id_peran],
            'id_peran' => $pegawai->id_peran,
            'id_unit' => $operator->id_unit,
            'id_sub_unit' => $operator->id_sub_unit,
            'nip' => '1111111111',
            'nama_lengkap' => 'Akun Baru',
            'email' => 'baru@fti.ac.id',
            'username' => 'akunbaru',
            'password' => 'Password123',
            'password_confirmation' => 'Password123',
        ])->assertRedirect(route('pengguna.index'));

        $this->assertDatabaseHas('pengguna', ['username' => 'akunbaru']);
        $this->assertDatabaseHas('log_aktivitas', [
            'aksi' => 'tambah',
            'nama_tabel' => 'pengguna',
        ]);
    }

    public function test_operator_can_deactivate_another_account(): void
    {
        $operator = $this->userWithRole(PeranNama::OPERATOR);
        $target = User::factory()->create();

        $this->actingAs($operator)
            ->patch(route('pengguna.status', $target))
            ->assertRedirect();

        $this->assertFalse($target->refresh()->is_aktif);
        $this->assertDatabaseHas('log_aktivitas', [
            'aksi' => 'ubah',
            'nama_tabel' => 'pengguna',
            'id_data' => $target->id_pengguna,
        ]);
    }

    public function test_nonaktifkan_pejabat_kritis_terakhir_wajib_pilih_pengganti_dan_sinkron_dokumen(): void
    {
        $operator = $this->userWithRole(PeranNama::OPERATOR);
        $wadekLama = $this->userWithRole(PeranNama::PIMPINAN_2);
        $wadekLama->update(['nama_lengkap' => 'Wadek Lama, M.T.', 'nip' => '198001012008011001']);
        $calonBaru = $this->userWithRole(PeranNama::PEGAWAI);
        $calonBaru->update(['nama_lengkap' => 'Dr. Wadek Baru, M.Kom.', 'nip' => '198505052010051005']);

        // 1. Menonaktifkan Wadek II tunggal TANPA memilih pengganti -> ditolak
        $this->actingAs($operator)
            ->patch(route('pengguna.status', $wadekLama))
            ->assertSessionHasErrors('status');
        $this->assertTrue($wadekLama->refresh()->is_aktif);

        // 2. Mencabut peran Wadek II tunggal via Edit Akun sebelum ada pengganti -> ditolak
        $peranPegawaiId = Peran::where('nama_peran', PeranNama::PEGAWAI)->value('id_peran');
        $this->actingAs($operator)
            ->put(route('pengguna.update', $wadekLama), [
                'nama_lengkap' => $wadekLama->nama_lengkap,
                'username' => $wadekLama->username,
                'email' => $wadekLama->email,
                'nip' => $wadekLama->nip,
                'id_peran' => $peranPegawaiId,
                'peran' => [$peranPegawaiId],
                'id_unit' => $wadekLama->id_unit,
                'id_sub_unit' => $wadekLama->id_sub_unit,
            ])
            ->assertSessionHasErrors('peran');

        // 3. Menonaktifkan Wadek II tunggal DENGAN memilih pengganti -> berhasil, jabatan beralih, dokumen ikut berubah
        $this->actingAs($operator)
            ->patch(route('pengguna.status', $wadekLama), [
                'id_pengganti' => $calonBaru->id_pengguna,
            ])
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertFalse($wadekLama->refresh()->is_aktif);
        $this->assertTrue($calonBaru->refresh()->isWadek2());
        $this->assertDatabaseHas('log_aktivitas', [
            'aksi' => 'serah_terima_jabatan',
            'nama_tabel' => 'pengguna',
            'id_data' => $wadekLama->id_pengguna,
        ]);

        // 4. Penandatangan DIR (Kartu Kendali) & BAST otomatis mengikuti pejabat pengganti yang aktif
        $this->actingAs($operator)
            ->get(route('kartu-kendali.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('penandatangan.uakpb.nama', 'Dr. Wadek Baru, M.Kom.')
                ->where('penandatangan.uakpb.nip', '198505052010051005')
            );

        $this->actingAs($operator)
            ->get(route('bast.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('pejabatDefault.wadek2.nama', 'Dr. Wadek Baru, M.Kom.')
                ->where('pejabatDefault.wadek2.nip', '198505052010051005')
            );
    }

    private function userWithRole(string $namaPeran): User
    {
        $peran = Peran::query()->firstOrCreate(
            ['nama_peran' => $namaPeran],
            ['deskripsi' => $namaPeran]
        );

        return User::factory()->create(['id_peran' => $peran->id_peran]);
    }
}
