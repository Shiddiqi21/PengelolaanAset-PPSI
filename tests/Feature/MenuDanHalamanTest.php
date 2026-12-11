<?php

namespace Tests\Feature;

use App\Models\Peran;
use App\Models\User;
use App\Support\PeranNama;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MenuDanHalamanTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Menu tiap peran mengikuti desain Figma.
     *
     * @return array<string, array{0: string, 1: string, 2: list<string>}>
     */
    public static function peranDanMenu(): array
    {
        return [
            'operator' => [PeranNama::OPERATOR, '/operator', [
                'Dashboard',
                'Master aset', 'Lokasi & penanggung jawab', 'Cetak label aset', 'Kartu kendali ruangan',
                'Antrean eksekusi', 'Penerimaan aset', 'Mutasi aset', 'Pengembalian & tindak lanjut',
                'Perbaikan aset', 'Pemeliharaan',
                'Arsip BAST', 'Laporan & rekonsiliasi',
                'Pengguna & hak akses',
            ]],
            'kasi aset' => [PeranNama::KASI_ASET, '/kasi-aset', [
                'Dashboard',
                'Monitoring penerimaan', 'Disposisi pengajuan', 'Evaluasi vendor',
                'Penerimaan aset', 'Mutasi aset', 'Pengembalian & tindak lanjut', 'Perbaikan aset', 'Pemeliharaan',
                'Master aset', 'Lokasi & penanggung jawab', 'Arsip BAST', 'Laporan & rekonsiliasi',
            ]],
            'pimpinan 1 dekan' => [PeranNama::PIMPINAN_1, '/pimpinan', ['Dashboard Dekan', 'Persetujuan Dekan', 'Laporan aset']],
            'pimpinan 2 wadek ii' => [PeranNama::PIMPINAN_2, '/pimpinan', ['Dashboard Wadek II', 'Verifikasi Wadek II', 'Laporan aset']],
            'kepala kantor' => [PeranNama::KEPALA_KANTOR, '/kepala-kantor', ['Dashboard', 'Konfirmasi pengajuan', 'Laporan aset']],
            'pemohon' => [PeranNama::PEMOHON, '/pemohon', [
                'Dashboard',
                'Daftar aset unit', 'Riwayat perpindahan',
                'Daftar pengajuan', 'Pengajuan pengadaan', 'Pengajuan perbaikan', 'Pengajuan mutasi', 'Pengajuan pengembalian', 'Feedback pengadaan',
            ]],
            'pegawai' => [PeranNama::PEGAWAI, '/pegawai', ['Dashboard', 'Aset tanggung jawab pribadi', 'Usulan aset ke unit', 'Riwayat pengajuan saya', 'Feedback pengadaan']],
            'teknisi' => [PeranNama::TEKNISI, '/teknisi', ['Dashboard', 'Tugas perbaikan', 'Riwayat pekerjaan']],
        ];
    }

    /**
     * @param  list<string>  $menuDiharapkan
     */
    #[DataProvider('peranDanMenu')]
    public function test_each_role_sees_its_own_dashboard_and_menu(string $namaPeran, string $beranda, array $menuDiharapkan): void
    {
        $user = $this->akun($namaPeran);

        $this->actingAs($user)->get($beranda)->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('menu', fn ($menu) => collect($menu)->count() === 1
                    && $menu[0]['peran'] === $namaPeran
                    && collect($menu[0]['item'])->pluck('label')->all() === $menuDiharapkan));
    }

    #[DataProvider('peranDanMenu')]
    public function test_dashboard_url_redirects_to_the_role_home(string $namaPeran, string $beranda): void
    {
        $this->actingAs($this->akun($namaPeran))->get('/dashboard')->assertRedirect($beranda);
    }

    public function test_role_dashboard_is_blocked_for_other_roles(): void
    {
        $pegawai = $this->akun(PeranNama::PEGAWAI);

        foreach (['/operator', '/kasi-aset', '/pimpinan', '/kepala-kantor', '/pemohon', '/teknisi', '/master-aset', '/pemohon/pengajuan'] as $url) {
            $this->actingAs($pegawai)->get($url)->assertForbidden();
        }
    }

    public function test_every_menu_item_opens_a_page(): void
    {
        foreach (self::peranDanMenu() as [$namaPeran]) {
            $user = $this->akun($namaPeran);

            $this->actingAs($user)->get('/dashboard')->assertRedirect();

            $menu = null;
            $this->actingAs($user)->get(route('profile.edit'))
                ->assertInertia(function (Assert $page) use (&$menu) {
                    $page->where('menu', function ($nilai) use (&$menu) {
                        $menu = $nilai;

                        return true;
                    });
                });

            foreach ($menu as $kelompok) {
                foreach ($kelompok['item'] as $item) {
                    $this->actingAs($user)->get($item['href'])->assertOk();
                }
            }
        }
    }

    public function test_active_menu_item_and_active_role_follow_current_route(): void
    {
        $this->actingAs($this->akun(PeranNama::OPERATOR))->get('/pengguna')
            ->assertInertia(fn (Assert $page) => $page
                ->where('peranAktif', PeranNama::OPERATOR)
                ->where('menu', function ($menu) {
                    $item = collect($menu[0]['item']);

                    return $item->firstWhere('label', 'Pengguna & hak akses')['aktif'] === true
                        && $item->firstWhere('label', 'Dashboard')['aktif'] === false;
                }));
    }

    public function test_operator_account_pages_keep_the_account_menu_active(): void
    {
        $operator = $this->akun(PeranNama::OPERATOR);

        foreach (['/hak-akses', '/log-aktivitas', '/pengguna/create', '/referensi'] as $url) {
            $this->actingAs($operator)->get($url)
                ->assertInertia(fn (Assert $page) => $page->where(
                    'menu',
                    fn ($menu) => collect($menu[0]['item'])->firstWhere('label', 'Pengguna & hak akses')['aktif'] === true
                ));
        }
    }

    public function test_access_page_lists_every_role_with_its_menu(): void
    {
        foreach (PeranNama::SLUG as $nama) {
            Peran::query()->firstOrCreate(['nama_peran' => $nama], ['deskripsi' => $nama]);
        }

        $this->actingAs($this->akun(PeranNama::OPERATOR))->get('/hak-akses')
            ->assertInertia(fn (Assert $page) => $page->component('HakAkses/Index')->has('peran', 8)
                ->where('peran.2.menu', ['Dashboard Dekan', 'Persetujuan Dekan', 'Laporan aset'])
                ->where('peran.3.menu', ['Dashboard Wadek II', 'Verifikasi Wadek II', 'Laporan aset']));
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
        $this->get('/pengguna')->assertRedirect('/login');
        $this->get('/operator')->assertRedirect('/login');
    }

    public function test_profile_page_shows_account_details(): void
    {
        $user = $this->akun(PeranNama::PEGAWAI);

        $this->actingAs($user)->get('/profile')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('akun.username', $user->username)
                ->where('akun.peran', PeranNama::PEGAWAI));
    }

    public function test_shared_props_carry_date_and_role_label(): void
    {
        $this->actingAs($this->akun(PeranNama::PEGAWAI))->get('/pegawai')
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.user.peran_label', PeranNama::PEGAWAI)
                ->where('tanggal', now()->locale('id')->translatedFormat('j F Y')));
    }

    public function test_component_gallery_is_only_available_in_local(): void
    {
        $this->actingAs($this->akun(PeranNama::PEGAWAI))->get('/komponen')->assertNotFound();
    }

    public function test_operator_and_pemohon_menus_are_grouped_logically(): void
    {
        $this->actingAs($this->akun(PeranNama::OPERATOR))->get('/operator')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('menu', function ($menu) {
                $item = collect($menu[0]['item']);
                $grupUnik = $item->pluck('grup')->filter()->unique()->values()->all();

                return $item->first()['label'] === 'Dashboard'
                    && $item->first()['grup'] === null
                    && $grupUnik === [
                        'Data & Inventaris',
                        'Pengajuan & Siklus Aset',
                        'Perawatan Aset',
                        'Dokumen & Laporan',
                        'Administrasi',
                    ]
                    && $item->firstWhere('label', 'Pengguna & hak akses')['grup'] === 'Administrasi';
            }));

        $this->actingAs($this->akun(PeranNama::PEMOHON))->get('/pemohon')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('menu', function ($menu) {
                $item = collect($menu[0]['item']);
                $grupUnik = $item->pluck('grup')->filter()->unique()->values()->all();
                $grupPengajuan = $item
                    ->filter(fn ($m) => in_array($m['label'], [
                        'Daftar pengajuan',
                        'Pengajuan pengadaan',
                        'Pengajuan perbaikan',
                        'Pengajuan mutasi',
                        'Pengajuan pengembalian',
                    ], true))
                    ->pluck('grup')
                    ->unique()
                    ->values()
                    ->all();

                return $item->first()['label'] === 'Dashboard'
                    && $item->first()['grup'] === null
                    && $grupUnik === ['Inventaris Unit', 'Pengajuan']
                    && $item->firstWhere('label', 'Riwayat perpindahan')['grup'] === 'Inventaris Unit'
                    && $grupPengajuan === ['Pengajuan'];
            }));

        foreach ([
            [PeranNama::PEGAWAI, '/pegawai'],
            [PeranNama::TEKNISI, '/teknisi'],
        ] as [$peran, $url]) {
            $this->actingAs($this->akun($peran))->get($url)->assertOk()
                ->assertInertia(fn (Assert $page) => $page->where(
                    'menu',
                    fn ($menu) => collect($menu[0]['item'])->every(fn ($m) => $m['grup'] === null)
                ));
        }
    }

    private function akun(string $namaPeran): User
    {
        $peran = Peran::query()->firstOrCreate(['nama_peran' => $namaPeran], ['deskripsi' => $namaPeran]);

        return User::factory()->create(['id_peran' => $peran->id_peran]);
    }
}
