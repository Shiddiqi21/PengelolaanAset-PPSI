<?php

namespace Tests\Feature;

use App\Models\BeritaAcara;
use App\Models\Peran;
use App\Models\User;
use App\Support\PeranNama;
use Database\Seeders\PeranDanAdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class KnfKeamananUploadTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PeranDanAdminSeeder::class);
    }

    public function test_upload_file_berbahaya_dan_melebihi_batas_ukuran_ditolak_server(): void
    {
        Storage::fake('public');

        $peranOp = Peran::where('nama_peran', PeranNama::OPERATOR)->firstOrFail();
        $operator = User::factory()->create([
            'id_peran' => $peranOp->id_peran,
            'is_aktif' => true,
        ]);

        $bast = BeritaAcara::query()->create([
            'nomor_bast' => 'BAST-2026-KNF-UPL',
            'jenis_bast' => 'manual',
            'tanggal_bast' => now()->toDateString(),
            'pihak_pertama' => 'Husnil Kamil, M.T.',
            'pihak_kedua' => 'Riki Basra, A.Md',
            'status' => 'draft',
            'id_pembuat' => $operator->id_pengguna,
        ]);

        // 1. File berbahaya (.php) -> harus ditolak validasi MIME
        $filePhp = UploadedFile::fake()->create('exploit.php', 10, 'application/x-httpd-php');
        $this->actingAs($operator)
            ->post(route('bast.arsipkan', $bast->id_bast), ['file_bast' => $filePhp])
            ->assertSessionHasErrors('file_bast');

        // 2. File melebihi batas ukuran (12 MB > maks 10 MB) -> harus ditolak
        $fileBesar = UploadedFile::fake()->create('scan_raksasa.pdf', 12288, 'application/pdf');
        $this->actingAs($operator)
            ->post(route('bast.arsipkan', $bast->id_bast), ['file_bast' => $fileBesar])
            ->assertSessionHasErrors('file_bast');

        // 3. File PDF valid (500 KB) -> diterima
        $fileValid = UploadedFile::fake()->create('bast_sah.pdf', 500, 'application/pdf');
        $this->actingAs($operator)
            ->post(route('bast.arsipkan', $bast->id_bast), ['file_bast' => $fileValid])
            ->assertRedirect(route('bast.index'))
            ->assertSessionHas('status');
    }
}
