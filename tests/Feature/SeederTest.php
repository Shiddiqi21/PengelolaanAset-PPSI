<?php

namespace Tests\Feature;

use App\Models\Aset;
use App\Models\Peran;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_creates_roles_and_one_account_per_role_and_is_repeatable(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(8, Peran::count());
        $this->assertSame(49, User::count());
        $this->assertTrue(User::where('username', 'admin')->first()->isOperator());
        $this->assertSame('Riki Basra, A.Md', User::where('username', 'admin')->first()->nama_lengkap);
        $this->assertTrue(User::where('username', 'kasiaset')->first()->isKasiAset());
        $this->assertSame('Widya Astuti, SE., M.Si', User::where('username', 'kasiaset')->first()->nama_lengkap);
        $this->assertSame('198404202010122004', User::where('username', 'kasiaset')->first()->nip);
        $this->assertTrue(User::where('username', 'pimpinan')->first()->isDekan());
        $this->assertSame('Prof. Dr. Lusi Susanti, S.T., M.Eng.', User::where('username', 'pimpinan')->first()->nama_lengkap);
        $this->assertTrue(User::where('username', 'husnilkamil')->first()->isWadek2());
        $this->assertSame('Husnil Kamil, M.T.', User::where('username', 'husnilkamil')->first()->nama_lengkap);
        $this->assertSame('Khairisman Fedra, S.Pt', User::where('username', 'kepala')->first()->nama_lengkap);
        $this->assertSame('Ricky Akbar', User::where('username', 'pemohon')->first()->nama_lengkap);
        $this->assertSame('Dr. Eng. Tati Erlina', User::where('username', 'tatierlina')->first()->nama_lengkap);
        $this->assertSame('Dr. Wahyudi, S.T., M.T.', User::where('username', 'wahyudi')->first()->nama_lengkap);

        // Akun Kepala Unit ('pemohon' / Ricky Akbar) cukup berperan tunggal Kepala Unit (menu aset pribadi sudah tersedia untuk semua peran).
        $this->assertSame(
            ['Kepala Unit'],
            User::where('username', 'pemohon')->first()->namaSemuaPeran()
        );
    }

    public function test_sample_assets_are_only_seeded_in_local(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->assertSame(0, Aset::count());

        $this->app['env'] = 'local';
        $this->seed(DatabaseSeeder::class);
        $this->assertGreaterThan(0, Aset::count());
    }

    public function test_production_seeding_skips_sample_accounts_without_initial_password(): void
    {
        putenv('ADMIN_AWAL_PASSWORD');
        $this->app['env'] = 'production';

        $this->jalankanSeeder();

        $this->assertSame(8, Peran::count());
        $this->assertSame(0, User::count());
    }

    public function test_production_seeding_creates_only_admin_with_initial_password(): void
    {
        putenv('ADMIN_AWAL_PASSWORD=Rahasia-awal-1');
        $this->app['env'] = 'production';

        try {
            $this->jalankanSeeder();
        } finally {
            putenv('ADMIN_AWAL_PASSWORD');
        }

        $this->assertSame(1, User::count());
        $this->assertTrue(\Hash::check('Rahasia-awal-1', User::first()->password_hash));
    }

    /**
     * Perintah db:seed menolak berjalan di production tanpa --force, jadi seeder dipanggil langsung.
     */
    private function jalankanSeeder(): void
    {
        $this->app->make(DatabaseSeeder::class)->setContainer($this->app)->__invoke();
    }
}
