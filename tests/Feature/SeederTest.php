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
        $this->assertSame(12, User::count());
        $this->assertTrue(User::where('username', 'operator')->first()->isOperator());
        $this->assertSame('Operator Aset', User::where('username', 'operator')->first()->nama_lengkap);
        $this->assertTrue(User::where('username', 'kasiaset')->first()->isKasiAset());
        $this->assertSame('Kasi Aset', User::where('username', 'kasiaset')->first()->nama_lengkap);
        $this->assertTrue(User::where('username', 'dekan')->first()->isDekan());
        $this->assertSame('Dekan', User::where('username', 'dekan')->first()->nama_lengkap);
        $this->assertTrue(User::where('username', 'wadek')->first()->isWadek2());
        $this->assertSame('Wakil Dekan II', User::where('username', 'wadek')->first()->nama_lengkap);
        $this->assertSame('Kepala Kantor', User::where('username', 'kepalakantor')->first()->nama_lengkap);
        $this->assertSame('Kepala Departemen SI', User::where('username', 'kadep_si')->first()->nama_lengkap);
        $this->assertSame('Kepala Departemen TK', User::where('username', 'kadep_tk')->first()->nama_lengkap);
        $this->assertSame('Kepala Departemen IF', User::where('username', 'kadep_if')->first()->nama_lengkap);
        $this->assertTrue(\Hash::check('password123', User::where('username', 'operator')->first()->password_hash));

        // Akun Kepala Unit ('kadep_si') berperan tunggal Kepala Unit (menu aset pribadi sudah tersedia untuk semua peran).
        $this->assertSame(
            ['Kepala Unit'],
            User::where('username', 'kadep_si')->first()->namaSemuaPeran()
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
        putenv('SEED_ONLY_ADMIN=true');
        $this->app['env'] = 'production';

        try {
            $this->jalankanSeeder();
        } finally {
            putenv('ADMIN_AWAL_PASSWORD');
            putenv('SEED_ONLY_ADMIN');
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
