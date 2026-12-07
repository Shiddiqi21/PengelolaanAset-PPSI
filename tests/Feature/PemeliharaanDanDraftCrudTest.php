<?php

namespace Tests\Feature;

use App\Models\Aset;
use App\Models\ItemPengadaan;
use App\Models\KategoriAset;
use App\Models\PemeliharaanAset;
use App\Models\Pengajuan;
use App\Models\Peran;
use App\Models\User;
use App\Support\PeranNama;
use Database\Seeders\PeranDanAdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PemeliharaanDanDraftCrudTest extends TestCase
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

    public function test_operator_dapat_menghapus_jadwal_pemeliharaan_terjadwal_dan_dibatasi_saat_selesai(): void
    {
        $operator = $this->akun(PeranNama::OPERATOR);
        $teknisi = $this->akun(PeranNama::TEKNISI);

        $kategori = KategoriAset::query()->create([
            'kode_kategori' => 'KAT-TEST',
            'nama_kategori' => 'Elektronik',
            'masa_manfaat_tahun' => 5,
        ]);

        $aset = Aset::query()->create([
            'kode_aset' => 'FTI-2026-0999',
            'id_kategori' => $kategori->id_kategori,
            'nama_barang' => 'AC Split Daikin',
            'merek_tipe' => 'Daikin 2PK',
            'tahun_perolehan' => 2026,
            'harga_perolehan' => 7500000,
            'kondisi' => 'baik',
            'status_aset' => 'aktif',
        ]);

        $jadwalTerjadwal = PemeliharaanAset::query()->create([
            'id_aset' => $aset->id_aset,
            'jenis_pemeliharaan' => 'Cuci AC Rutin',
            'tanggal_jadwal' => now()->addDays(5)->toDateString(),
            'id_pelaksana' => $teknisi->id_pengguna,
            'status' => 'terjadwal',
        ]);

        $jadwalSelesai = PemeliharaanAset::query()->create([
            'id_aset' => $aset->id_aset,
            'jenis_pemeliharaan' => 'Isi Freon AC',
            'tanggal_jadwal' => now()->subDays(2)->toDateString(),
            'tanggal_pelaksanaan' => now()->subDay()->toDateString(),
            'id_pelaksana' => $teknisi->id_pengguna,
            'status' => 'selesai',
        ]);

        // Status terjadwal -> boleh dihapus
        $this->actingAs($operator)
            ->delete(route('pemeliharaan.destroy', $jadwalTerjadwal->id_pemeliharaan))
            ->assertRedirect(route('pemeliharaan.index'))
            ->assertSessionHas('status');

        $this->assertDatabaseMissing('pemeliharaan_aset', [
            'id_pemeliharaan' => $jadwalTerjadwal->id_pemeliharaan,
        ]);

        // Status selesai -> ditolak demi menjaga riwayat aset
        $this->actingAs($operator)
            ->delete(route('pemeliharaan.destroy', $jadwalSelesai->id_pemeliharaan))
            ->assertRedirect(route('pemeliharaan.index'))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('pemeliharaan_aset', [
            'id_pemeliharaan' => $jadwalSelesai->id_pemeliharaan,
        ]);
    }

    public function test_pemohon_dapat_menghapus_draft_pengajuan_dan_dibatasi_saat_sudah_diajukan(): void
    {
        $pemohon = $this->akun(PeranNama::PEMOHON);

        $kategori = KategoriAset::query()->create([
            'kode_kategori' => 'KAT-PGD',
            'nama_kategori' => 'Komputer',
            'masa_manfaat_tahun' => 4,
        ]);

        $draft = Pengajuan::query()->create([
            'id_pemohon' => $pemohon->id_pengguna,
            'nomor_pengajuan' => 'PGD-2026-DRFT1',
            'jenis_pengajuan' => 'pengadaan',
            'tanggal_pengajuan' => now(),
            'keterangan' => 'Draf pengadaan salah input',
            'status' => 'draft',
        ]);

        ItemPengadaan::query()->create([
            'id_pengajuan' => $draft->id_pengajuan,
            'id_kategori' => $kategori->id_kategori,
            'nama_barang' => 'Monitor 24 Inch',
            'spesifikasi' => 'IPS Full HD',
            'jumlah' => 2,
            'estimasi_anggaran' => 4000000,
        ]);

        $diajukan = Pengajuan::query()->create([
            'id_pemohon' => $pemohon->id_pengguna,
            'nomor_pengajuan' => 'PGD-2026-SUBM1',
            'jenis_pengajuan' => 'pengadaan',
            'tanggal_pengajuan' => now(),
            'keterangan' => 'Pengadaan sudah dikirim ke Dekan',
            'status' => 'diajukan',
        ]);

        // Draf murni -> boleh dihapus beserta item-nya
        $this->actingAs($pemohon)
            ->delete(route('pemohon.pengajuan.destroy', $draft->id_pengajuan))
            ->assertRedirect(route('pemohon.pengajuan'))
            ->assertSessionHas('status');

        $this->assertDatabaseMissing('pengajuan', ['id_pengajuan' => $draft->id_pengajuan]);
        $this->assertDatabaseMissing('item_pengadaan', ['id_pengajuan' => $draft->id_pengajuan]);

        // Sudah diajukan -> ditolak
        $this->actingAs($pemohon)
            ->delete(route('pemohon.pengajuan.destroy', $diajukan->id_pengajuan))
            ->assertRedirect(route('pemohon.pengajuan'))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('pengajuan', ['id_pengajuan' => $diajukan->id_pengajuan]);
    }
}
