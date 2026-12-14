<?php

namespace Tests\Feature;

use App\Models\Aset;
use App\Models\BeritaAcara;
use App\Models\Dokumen;
use App\Models\Gedung;
use App\Models\ItemPenerimaan;
use App\Models\ItemPengadaan;
use App\Models\KategoriAset;
use App\Models\PenerimaanAset;
use App\Models\Pengajuan;
use App\Models\PenempatanAset;
use App\Models\Peran;
use App\Models\Ruangan;
use App\Models\SubUnit;
use App\Models\Unit;
use App\Models\User;
use App\Models\Vendor;
use App\Support\PeranNama;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BastTest extends TestCase
{
    use RefreshDatabase;

    private function akun(string $namaPeran, array $atribut = []): User
    {
        $peran = Peran::query()->firstOrCreate(['nama_peran' => $namaPeran], ['deskripsi' => $namaPeran]);

        return User::factory()->create(['id_peran' => $peran->id_peran, ...$atribut]);
    }

    private function buatPenerimaanLengkap(User $pemohon, User $operator): PenerimaanAset
    {
        $vendor = Vendor::query()->create([
            'nama_vendor' => 'PT Mitra Solusi Mandiri',
            'kontak' => '08123456789',
            'alamat' => 'Jl. Veteran No. 12 Padang',
        ]);

        $pengajuan = Pengajuan::query()->create([
            'id_pemohon' => $pemohon->id_pengguna,
            'nomor_pengajuan' => 'PNG-2026-0001',
            'jenis_pengajuan' => 'pengadaan',
            'status' => 'disetujui_pimpinan',
            'keterangan' => 'Pengadaan Laptop dan Monitor',
            'tanggal_pengajuan' => now()->subDays(5),
        ]);

        $kategori = KategoriAset::query()->firstOrCreate(
            ['kode_kategori' => 'KAT-KOMP'],
            ['nama_kategori' => 'Peralatan Komputer', 'masa_manfaat_tahun' => 4]
        );

        $itemPengadaan = ItemPengadaan::query()->create([
            'id_pengajuan' => $pengajuan->id_pengajuan,
            'id_kategori' => $kategori->id_kategori,
            'nama_barang' => 'Laptop ThinkPad T14',
            'spesifikasi' => 'Intel Core i7, 16GB RAM, 512GB SSD',
            'jumlah' => 2,
            'estimasi_anggaran' => 18000000,
        ]);

        $penerimaan = PenerimaanAset::query()->create([
            'id_pengajuan' => $pengajuan->id_pengajuan,
            'id_vendor' => $vendor->id_vendor,
            'id_verifikator' => $operator->id_pengguna,
            'nomor_nota' => 'NOTA-2026-0001',
            'tanggal_terima' => now()->toDateString(),
            'catatan' => 'Barang diterima lengkap dan berfungsi normal',
        ]);

        ItemPenerimaan::query()->create([
            'id_penerimaan' => $penerimaan->id_penerimaan,
            'id_item_pengadaan' => $itemPengadaan->id_item_pengadaan,
            'jumlah_diterima' => 2,
            'spesifikasi_diterima' => 'Intel Core i7, 16GB RAM, 512GB SSD',
            'hasil_verifikasi' => 'sesuai',
            'catatan_kekurangan' => 'Kondisi mulus dan tersegel',
        ]);

        return $penerimaan;
    }

    public function test_akses_halaman_bast_sesuai_peran(): void
    {
        $operator = $this->akun(PeranNama::OPERATOR);
        $pegawai = $this->akun(PeranNama::PEGAWAI);

        // Operator dapat membuka meja kerja BAST
        $this->actingAs($operator)
            ->get(route('bast.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Bast/Index'));

        // Pegawai tidak diizinkan mengakses meja kerja BAST (403)
        $this->actingAs($pegawai)
            ->get(route('bast.index'))
            ->assertForbidden();
    }

    public function test_operator_dapat_menyusun_draft_bast_penerimaan(): void
    {
        $pemohon = $this->akun(PeranNama::PEMOHON);
        $operator = $this->akun(PeranNama::OPERATOR);
        $penerimaan = $this->buatPenerimaanLengkap($pemohon, $operator);

        $response = $this->actingAs($operator)->post(route('bast.store'), [
            'jenis_bast' => 'penerimaan',
            'id_penerimaan' => $penerimaan->id_penerimaan,
            'id_pengajuan' => $penerimaan->id_pengajuan,
            'tanggal_bast' => now()->toDateString(),
            'pihak_pertama' => 'PT Mitra Solusi Mandiri (Vendor)',
            'pihak_kedua' => 'Operator BMN FTI Universitas Andalas',
            'keterangan' => 'Serah terima pengadaan laptop FTI 2026',
            'items' => [
                [
                    'id_aset' => null,
                    'kode_aset' => 'FTI-2026-9001',
                    'nama_barang' => 'Laptop ThinkPad T14',
                    'spesifikasi' => 'Intel Core i7, 16GB RAM',
                    'nomor_seri' => 'SN-TP14-9981',
                    'jumlah' => 2,
                    'satuan' => 'unit',
                    'kondisi' => 'baik',
                    'keterangan' => 'Kondisi baru tersegel',
                ],
            ],
        ]);

        $bast = BeritaAcara::query()->where('id_penerimaan', $penerimaan->id_penerimaan)->first();

        $this->assertNotNull($bast);
        $this->assertEquals('penerimaan', $bast->jenis_bast);
        $this->assertEquals('draft', $bast->status);
        $this->assertStringStartsWith('BAST-', $bast->nomor_bast);
        $this->assertEquals('PT Mitra Solusi Mandiri (Vendor)', $bast->pihak_pertama);
        $this->assertNull($bast->id_dokumen);
        $this->assertCount(1, $bast->items);
        $this->assertEquals('Laptop ThinkPad T14', $bast->items->first()->nama_barang);
        $this->assertEquals(2, $bast->items->first()->jumlah);

        $response->assertRedirect(route('bast.index'));
        $response->assertSessionHas('status');
    }

    public function test_cetak_pdf_bast_menghasilkan_dokumen_pdf(): void
    {
        $pemohon = $this->akun(PeranNama::PEMOHON);
        $operator = $this->akun(PeranNama::OPERATOR);
        $penerimaan = $this->buatPenerimaanLengkap($pemohon, $operator);

        // Susun draf BAST
        $response = $this->actingAs($operator)->post(route('bast.store'), [
            'jenis_bast' => 'penerimaan',
            'id_penerimaan' => $penerimaan->id_penerimaan,
            'id_pengajuan' => $penerimaan->id_pengajuan,
            'tanggal_bast' => now()->toDateString(),
            'pihak_pertama' => 'PT Mitra Solusi Mandiri',
            'pihak_kedua' => 'Operator Aset FTI',
            'keterangan' => 'Uji cetak dokumen PDF',
            'items' => [
                [
                    'nama_barang' => 'Laptop ThinkPad T14',
                    'jumlah' => 2,
                    'kondisi' => 'baik',
                ],
            ],
        ]);

        $bast = BeritaAcara::query()->where('id_penerimaan', $penerimaan->id_penerimaan)->first();

        // 1. Stream PDF
        $responseStream = $this->actingAs($operator)->get(route('bast.pdf', $bast->id_bast));
        $responseStream->assertOk();
        $this->assertStringContainsString('application/pdf', $responseStream->headers->get('Content-Type'));

        // 2. Unduh PDF
        $responseUnduh = $this->actingAs($operator)->get(route('bast.pdf', ['beritaAcara' => $bast->id_bast, 'mode' => 'unduh']));
        $responseUnduh->assertOk();
        $this->assertStringContainsString('attachment', $responseUnduh->headers->get('Content-Disposition') ?? '');
    }

    public function test_operator_dapat_mengunggah_arsip_bast_bertanda_tangan(): void
    {
        Storage::fake('public');

        $pemohon = $this->akun(PeranNama::PEMOHON);
        $operator = $this->akun(PeranNama::OPERATOR);
        $penerimaan = $this->buatPenerimaanLengkap($pemohon, $operator);

        // Susun draf BAST
        $response = $this->actingAs($operator)->post(route('bast.store'), [
            'jenis_bast' => 'penerimaan',
            'id_penerimaan' => $penerimaan->id_penerimaan,
            'id_pengajuan' => $penerimaan->id_pengajuan,
            'tanggal_bast' => now()->toDateString(),
            'pihak_pertama' => 'PT Mitra Solusi Mandiri',
            'pihak_kedua' => 'Operator Aset FTI',
            'keterangan' => 'Pengadaan Laptop',
            'items' => [
                [
                    'nama_barang' => 'Laptop ThinkPad T14',
                    'jumlah' => 2,
                    'kondisi' => 'baik',
                ],
            ],
        ]);

        $bast = BeritaAcara::query()->where('id_penerimaan', $penerimaan->id_penerimaan)->first();
        $this->assertEquals('draft', $bast->status);
        $this->assertNull($bast->id_dokumen);

        // Unggah scan PDF bertanda tangan
        $scanFile = UploadedFile::fake()->create('bast_bertandatangan_resmi.pdf', 500, 'application/pdf');

        $response = $this->actingAs($operator)->post(route('bast.arsipkan', $bast->id_bast), [
            'file_bast' => $scanFile,
            'catatan_arsip' => 'Ditandatangani lengkap bermaterai Rp 10.000',
        ]);

        $response->assertRedirect(route('bast.index'));
        $response->assertSessionHas('status');

        $bast->refresh();
        $this->assertEquals('selesai', $bast->status);
        $this->assertNotNull($bast->id_dokumen);

        $dokumen = Dokumen::find($bast->id_dokumen);
        $this->assertNotNull($dokumen);
        $this->assertEquals('bast', $dokumen->jenis_dokumen);
        $this->assertEquals('bast_bertandatangan_resmi.pdf', $dokumen->nama_file);
        Storage::disk('public')->assertExists($dokumen->path_file);
    }

    public function test_operator_dapat_menyusun_draft_bast_mutasi(): void
    {
        $pemohon = $this->akun(PeranNama::PEMOHON);
        $operator = $this->akun(PeranNama::OPERATOR);

        $pengajuan = Pengajuan::query()->create([
            'id_pemohon' => $pemohon->id_pengguna,
            'nomor_pengajuan' => 'MTS-2026-0010',
            'jenis_pengajuan' => 'mutasi',
            'status' => 'selesai',
            'keterangan' => 'Mutasi PC ke Lab Sistem Informasi',
            'tanggal_pengajuan' => now()->subDays(3),
        ]);

        $response = $this->actingAs($operator)->post(route('bast.store'), [
            'jenis_bast' => 'mutasi',
            'id_pengajuan' => $pengajuan->id_pengajuan,
            'tanggal_bast' => now()->toDateString(),
            'pihak_pertama' => 'Dr. Ahmad (Lab Komputer Dasar)',
            'pihak_kedua' => 'Siti Nurhaliza (Lab Sistem Informasi)',
            'keterangan' => 'Mutasi 3 unit PC All-in-One',
            'items' => [
                [
                    'kode_aset' => 'FTI-2024-1011',
                    'nama_barang' => 'PC All-in-One Dell OptiPlex',
                    'spesifikasi' => 'Core i5, 8GB RAM',
                    'jumlah' => 3,
                    'kondisi' => 'baik',
                ],
            ],
        ]);

        $bast = BeritaAcara::query()->where('id_pengajuan', $pengajuan->id_pengajuan)->first();

        $this->assertNotNull($bast);
        $this->assertEquals('mutasi', $bast->jenis_bast);
        $this->assertEquals('draft', $bast->status);
        $this->assertCount(1, $bast->items);
        $this->assertEquals('PC All-in-One Dell OptiPlex', $bast->items->first()->nama_barang);

        $response->assertRedirect(route('bast.index'));
    }

    public function test_operator_dapat_menyusun_draft_bast_penghapusan_hibah(): void
    {
        $pemohon = $this->akun(PeranNama::PEMOHON);
        $operator = $this->akun(PeranNama::OPERATOR);

        $pengajuan = Pengajuan::query()->create([
            'id_pemohon' => $pemohon->id_pengguna,
            'nomor_pengajuan' => 'HPS-2026-0020',
            'jenis_pengajuan' => 'penghapusan',
            'status' => 'selesai',
            'keterangan' => 'Hibah peralatan ke SMKN 1 Pariaman',
            'tanggal_pengajuan' => now()->subDays(2),
        ]);

        $response = $this->actingAs($operator)->post(route('bast.store'), [
            'jenis_bast' => 'hibah',
            'id_pengajuan' => $pengajuan->id_pengajuan,
            'tanggal_bast' => now()->toDateString(),
            'pihak_pertama' => 'Fakultas Teknologi Informasi Universitas Andalas',
            'pihak_kedua' => 'Kepala SMKN 1 Pariaman',
            'keterangan' => 'Penyerahan hibah resmi',
            'items' => [
                [
                    'kode_aset' => 'FTI-2018-0055',
                    'nama_barang' => 'Switch Cisco Catalyst',
                    'spesifikasi' => '24 Port 10/100',
                    'jumlah' => 1,
                    'kondisi' => 'rusak_berat',
                ],
            ],
        ]);

        $bast = BeritaAcara::query()->where('id_pengajuan', $pengajuan->id_pengajuan)->first();

        $this->assertNotNull($bast);
        $this->assertEquals('hibah', $bast->jenis_bast);
        $this->assertEquals('draft', $bast->status);
        $this->assertEquals('Kepala SMKN 1 Pariaman', $bast->pihak_kedua);

        $response->assertRedirect(route('bast.index'));
    }

    public function test_bast_fleksibel_wadek2_ke_kadep_hibah_ke_wadek2_dan_transfer_keluar_fti(): void
    {
        $operator = $this->akun(PeranNama::OPERATOR);

        // 1. Format 1: BAST Wadek II -> Ketua Departemen (seperti BAST Wadek ke Kadep.pdf)
        $this->actingAs($operator)->post(route('bast.store'), [
            'nomor_bast' => '32/UN16.15.WDII/PL.15/2026',
            'jenis_bast' => 'penerimaan',
            'format_template' => 'serah_terima',
            'judul_bast' => 'BERITA ACARA SERAH TERIMA (BAST)',
            'tanggal_bast' => '2026-07-01',
            'pihak_pertama' => 'Husnil Kamil, M.T.',
            'pihak_pertama_nip' => '198201182008121002',
            'pihak_pertama_jabatan' => 'Wakil Dekan II',
            'pihak_pertama_unit' => 'Fakultas Teknologi Informasi Universitas Andalas',
            'pihak_pertama_selaku' => 'Penanggung Jawab Barang Milik UNAND',
            'pihak_kedua' => 'Dr. Eng Tati Erlina',
            'pihak_kedua_nip' => '197804142002122003',
            'pihak_kedua_jabatan' => 'Ketua Departemen Teknik Komputer',
            'pihak_kedua_unit' => 'Fakultas Teknologi Informasi Universitas Andalas',
            'pihak_kedua_selaku' => 'Pemegang/Pengguna Barang Milik UNAND',
            'tampilkan_mengetahui' => false,
            'items' => [
                [
                    'nama_barang' => 'Laptop',
                    'spesifikasi' => 'Macbook Air M5 13" 16gb/512gb Starlight',
                    'tahun_pembuatan' => '2026',
                    'tahun_perolehan' => '2026',
                    'nilai_perolehan' => 24500000,
                    'jumlah' => 1,
                    'kondisi' => 'Baik dan Lengkap',
                ],
            ],
        ])->assertRedirect(route('bast.index'));

        $bastWadek = BeritaAcara::where('nomor_bast', '32/UN16.15.WDII/PL.15/2026')->firstOrFail();
        $this->assertEquals('Husnil Kamil, M.T.', $bastWadek->pihak_pertama);
        $this->assertEquals('Dr. Eng Tati Erlina', $bastWadek->pihak_kedua);
        $this->assertFalse($bastWadek->tampilkan_mengetahui);
        $this->assertEquals('2026', $bastWadek->items->first()->tahun_pembuatan);
        $this->actingAs($operator)->get(route('bast.pdf', $bastWadek->id_bast))->assertOk();

        // 2. Format 1 (Arah Terbalik): Barang Hibah Masuk -> Penerimanya Wakil Dekan II
        $this->actingAs($operator)->post(route('bast.store'), [
            'jenis_bast' => 'hibah',
            'format_template' => 'serah_terima',
            'judul_bast' => 'BERITA ACARA SERAH TERIMA BARANG HIBAH',
            'tanggal_bast' => '2026-08-10',
            'pihak_pertama' => 'Ir. Hendra Pratama (Ketua Ikatan Alumni FTI)',
            'pihak_pertama_jabatan' => 'Pemberi Hibah',
            'pihak_pertama_unit' => 'Ikatan Alumni FTI Universitas Andalas',
            'pihak_pertama_selaku' => 'Pihak Pemberi Barang Hibah',
            'pihak_kedua' => 'Husnil Kamil, M.T.',
            'pihak_kedua_nip' => '198201182008121002',
            'pihak_kedua_jabatan' => 'Wakil Dekan II',
            'pihak_kedua_unit' => 'Fakultas Teknologi Informasi Universitas Andalas',
            'pihak_kedua_selaku' => 'Penanggung Jawab Barang Milik UNAND (Penerima Hibah)',
            'items' => [
                [
                    'nama_barang' => 'Smart TV 65 Inch',
                    'spesifikasi' => '4K UHD Display',
                    'tahun_pembuatan' => '2026',
                    'tahun_perolehan' => '2026',
                    'jumlah' => 2,
                    'kondisi' => 'baik',
                ],
            ],
        ])->assertRedirect(route('bast.index'));

        $bastHibah = BeritaAcara::where('jenis_bast', 'hibah')->latest('id_bast')->firstOrFail();
        $this->assertEquals('Husnil Kamil, M.T.', $bastHibah->pihak_kedua);
        $this->actingAs($operator)->get(route('bast.pdf', $bastHibah->id_bast))->assertOk();

        // 3. Format 2: Transfer Keluar FTI ke Luar FTI (seperti BAST Barang FTI Ke Luar FTI.pdf)
        $this->actingAs($operator)->post(route('bast.store'), [
            'nomor_bast' => '1069/UN16.15.D/PL.9/2026',
            'jenis_bast' => 'transfer_keluar',
            'format_template' => 'transfer_keluar',
            'judul_bast' => 'BERITA ACARA TRANSFER KELUAR – TRANSFER MASUK BARANG MILIK UNAND DARI FAKULTAS TEKNOLOGI INFORMASI KEPADA UPT PERPUSTAKAAN UNIVERSITAS ANDALAS',
            'tanggal_bast' => '2026-10-20',
            'pihak_pertama' => 'Dr. Eng. Lusi Susanti, S.T., M.Eng.',
            'pihak_pertama_nip' => '197608152006042040',
            'pihak_pertama_jabatan' => 'Dekan Fakultas Teknologi Informasi',
            'pihak_pertama_unit' => 'Fakultas Teknologi Informasi',
            'pihak_pertama_selaku' => 'Penanggung Jawab Barang Milik UNAND pada Unit Kerja Fakultas Teknologi Informasi',
            'pihak_kedua' => 'Yori Yuliandra, Ph.D.',
            'pihak_kedua_nip' => '198507142012121002',
            'pihak_kedua_jabatan' => 'Kepala UPT Perpustakaan',
            'pihak_kedua_unit' => 'UPT Perpustakaan Universitas Andalas',
            'pihak_kedua_selaku' => 'Pengelola Barang Milik UNAND',
            'items' => [
                [
                    'kode_aset' => '3050201009',
                    'nomor_seri' => '64',
                    'nama_barang' => 'Meja Komputer',
                    'spesifikasi' => 'Meja Kayu Custom 80x60x120',
                    'tahun_perolehan' => '17-05-2022',
                    'nilai_perolehan' => 1637250,
                    'jumlah' => 1,
                    'kondisi' => 'baik',
                ],
            ],
        ])->assertRedirect(route('bast.index'));

        $bastTransfer = BeritaAcara::where('nomor_bast', '1069/UN16.15.D/PL.9/2026')->firstOrFail();
        $this->assertEquals('transfer_keluar', $bastTransfer->format_template);
        $this->actingAs($operator)->get(route('bast.pdf', $bastTransfer->id_bast))->assertOk();
    }

    public function test_operator_dapat_edit_dan_hapus_draft_bast(): void
    {
        $operator = $this->akun(PeranNama::OPERATOR);

        $this->actingAs($operator)->post(route('bast.store'), [
            'nomor_bast' => 'BAST-2026-EDIT-01',
            'jenis_bast' => 'manual',
            'judul_bast' => 'BERITA ACARA AWAL',
            'tanggal_bast' => '2026-12-01',
            'pihak_pertama' => 'Husnil Kamil, M.T.',
            'pihak_kedua' => 'Dr. Ahmad',
            'items' => [
                [
                    'nama_barang' => 'Proyektor Epson',
                    'jumlah' => 1,
                    'kondisi' => 'baik',
                ],
            ],
        ])->assertRedirect(route('bast.index'));

        $bast = BeritaAcara::where('nomor_bast', 'BAST-2026-EDIT-01')->firstOrFail();

        // Edit draf dengan nomor_bast yang sama + ubah rincian & daftar barang
        $this->actingAs($operator)->put(route('bast.update', $bast->id_bast), [
            'nomor_bast' => 'BAST-2026-EDIT-01',
            'jenis_bast' => 'pengembalian',
            'judul_bast' => 'BERITA ACARA REVISI',
            'tanggal_bast' => '2026-12-04',
            'pihak_pertama' => 'Dr. Ahmad',
            'pihak_kedua' => 'Husnil Kamil, M.T.',
            'keterangan' => 'Revisi arah serah terima',
            'items' => [
                [
                    'nama_barang' => 'Proyektor Epson EB-X51',
                    'jumlah' => 2,
                    'kondisi' => 'kurang_baik',
                ],
                [
                    'nama_barang' => 'Kabel HDMI 5m',
                    'jumlah' => 2,
                    'kondisi' => 'baik',
                ],
            ],
        ])->assertRedirect(route('bast.index'))
            ->assertSessionHas('status');

        $bast->refresh();
        $this->assertEquals('pengembalian', $bast->jenis_bast);
        $this->assertEquals('BERITA ACARA REVISI', $bast->judul_bast);
        $this->assertEquals('Dr. Ahmad', $bast->pihak_pertama);
        $this->assertEquals('Husnil Kamil, M.T.', $bast->pihak_kedua);
        $this->assertCount(2, $bast->items);
        $this->assertEquals('Proyektor Epson EB-X51', $bast->items->first()->nama_barang);

        // Hapus draf BAST
        $this->actingAs($operator)->delete(route('bast.destroy', $bast->id_bast))
            ->assertRedirect(route('bast.index'))
            ->assertSessionHas('status');

        $this->assertDatabaseMissing('berita_acara', ['id_bast' => $bast->id_bast]);
        $this->assertDatabaseMissing('berita_acara_item', ['id_bast' => $bast->id_bast]);
    }

    public function test_bast_yang_sudah_diarsipkan_tidak_dapat_diedit_atau_dihapus(): void
    {
        Storage::fake('public');
        $operator = $this->akun(PeranNama::OPERATOR);

        $this->actingAs($operator)->post(route('bast.store'), [
            'nomor_bast' => 'BAST-2026-LOCK-01',
            'jenis_bast' => 'manual',
            'tanggal_bast' => '2026-12-04',
            'pihak_pertama' => 'Husnil Kamil, M.T.',
            'pihak_kedua' => 'Riki Basra, A.Md',
            'items' => [
                [
                    'nama_barang' => 'Laptop Dell',
                    'jumlah' => 1,
                    'kondisi' => 'baik',
                ],
            ],
        ])->assertRedirect(route('bast.index'));

        $bast = BeritaAcara::where('nomor_bast', 'BAST-2026-LOCK-01')->firstOrFail();

        // Finalisasi arsip -> status menjadi 'selesai'
        $scanFile = UploadedFile::fake()->create('bast_final.pdf', 200, 'application/pdf');
        $this->actingAs($operator)->post(route('bast.arsipkan', $bast->id_bast), [
            'file_bast' => $scanFile,
        ])->assertRedirect(route('bast.index'));

        $bast->refresh();
        $this->assertEquals('selesai', $bast->status);

        // Coba edit -> ditolak
        $this->actingAs($operator)->put(route('bast.update', $bast->id_bast), [
            'nomor_bast' => 'BAST-2026-LOCK-01',
            'jenis_bast' => 'manual',
            'tanggal_bast' => '2026-12-04',
            'pihak_pertama' => 'Nama Diubah',
            'pihak_kedua' => 'Riki Basra, A.Md',
            'items' => [
                [
                    'nama_barang' => 'Laptop Diubah',
                    'jumlah' => 1,
                    'kondisi' => 'baik',
                ],
            ],
        ])->assertRedirect(route('bast.index'))
            ->assertSessionHas('error');

        $bast->refresh();
        $this->assertEquals('Husnil Kamil, M.T.', $bast->pihak_pertama);

        // Coba hapus -> ditolak
        $this->actingAs($operator)->delete(route('bast.destroy', $bast->id_bast))
            ->assertRedirect(route('bast.index'))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('berita_acara', ['id_bast' => $bast->id_bast]);
    }

    public function test_halaman_bast_menyediakan_daftar_master_aset_untuk_autofill_dan_mendukung_campuran_manual(): void
    {
        $operator = $this->akun(PeranNama::OPERATOR);
        $kategori = KategoriAset::query()->firstOrCreate(
            ['kode_kategori' => 'KAT-KOMP'],
            ['nama_kategori' => 'Peralatan Komputer', 'masa_manfaat_tahun' => 4]
        );

        $asetJsonMeta = Aset::query()->create([
            'id_kategori' => $kategori->id_kategori,
            'kode_aset' => 'FTI-2024-0101',
            'nama_barang' => 'Laptop ThinkPad X1 Carbon',
            'merek_tipe' => 'Lenovo ThinkPad X1 Gen 11',
            'nomor_seri' => 'SN-X1C-2024-88',
            'spesifikasi' => json_encode([
                'tanggal_perolehan' => '15 Agustus 2024',
                'sumber_dana' => 'RKAT FTI 2024',
                'catatan' => 'Intel Core i7, 16GB RAM, 1TB SSD',
            ], JSON_UNESCAPED_UNICODE),
            'tahun_perolehan' => 2024,
            'harga_perolehan' => 23500000,
            'kondisi' => 'baik',
            'status_aset' => 'aktif',
        ]);

        $asetPlainSpek = Aset::query()->create([
            'id_kategori' => $kategori->id_kategori,
            'kode_aset' => 'FTI-2021-0042',
            'nama_barang' => 'Proyektor Ruang Kuliah',
            'merek_tipe' => 'Epson EB-X500',
            'nomor_seri' => null,
            'spesifikasi' => '3600 Lumens XGA',
            'tahun_perolehan' => 2021,
            'harga_perolehan' => 7500000,
            'kondisi' => 'kurang_baik',
            'status_aset' => 'aktif',
        ]);

        // 1. Pastikan GET /bast mengirim prop daftarAset lengkap dengan field auto-fill tanpa JSON mentah
        $this->actingAs($operator)
            ->get(route('bast.index'))
            ->assertOk()
            ->assertInertia(function ($page) use ($asetJsonMeta, $asetPlainSpek) {
                $daftarAset = collect($page->toArray()['props']['daftarAset']);

                $first = $daftarAset->firstWhere('id_aset', $asetJsonMeta->id_aset);
                $this->assertNotNull($first);
                $this->assertEquals('FTI-2024-0101', $first['kode_aset']);
                $this->assertEquals('Laptop ThinkPad X1 Carbon', $first['nama_barang']);
                $this->assertEquals('Lenovo ThinkPad X1 Gen 11', $first['merek_tipe']);
                $this->assertStringContainsString('Lenovo ThinkPad X1 Gen 11', $first['spesifikasi']);
                $this->assertStringContainsString('Intel Core i7', $first['spesifikasi']);
                $this->assertStringNotContainsString('{', $first['spesifikasi']);
                $this->assertEquals('SN-X1C-2024-88', $first['nomor_seri']);
                $this->assertEquals('2024', $first['tahun_pembuatan']);
                $this->assertEquals('15 Agustus 2024', $first['tahun_perolehan']);
                $this->assertEquals(23500000, $first['nilai_perolehan']);
                $this->assertEquals('baik', $first['kondisi']);

                $second = $daftarAset->firstWhere('id_aset', $asetPlainSpek->id_aset);
                $this->assertNotNull($second);
                $this->assertEquals('', $second['nomor_seri']);
                $this->assertEquals('2021', $second['tahun_pembuatan']);
                $this->assertEquals('2021', $second['tahun_perolehan']);
                $this->assertEquals('kurang_baik', $second['kondisi']);
            });

        // 2. Simpan draf BAST dengan 1 baris dari Master Aset (diedit manual) + 1 baris manual penuh (tanpa id_aset)
        $this->actingAs($operator)->post(route('bast.store'), [
            'nomor_bast' => 'BAST-2026-MIX-01',
            'jenis_bast' => 'transfer_keluar',
            'format_template' => 'transfer_keluar',
            'tanggal_bast' => '2026-12-05',
            'pihak_pertama' => 'Prof. Dr. Lusi Susanti, S.T., M.Eng.',
            'pihak_kedua' => 'Kepala UPT Perpustakaan UNAND',
            'items' => [
                [
                    'id_aset' => $asetJsonMeta->id_aset,
                    'kode_aset' => $asetJsonMeta->kode_aset,
                    'nama_barang' => $asetJsonMeta->nama_barang,
                    'spesifikasi' => 'Lenovo ThinkPad X1 Gen 11 (sudah disesuaikan manual)',
                    'nomor_seri' => 'SN-X1C-2024-88',
                    'tahun_pembuatan' => '2024',
                    'tahun_perolehan' => '15 Agustus 2024',
                    'nilai_perolehan' => 23500000,
                    'jumlah' => 1,
                    'kondisi' => 'baik',
                ],
                [
                    'id_aset' => null,
                    'kode_aset' => 'EXT-2026-0009',
                    'nama_barang' => 'Meja Baca Kayu (Transfer Masuk Manual)',
                    'spesifikasi' => 'Kayu jati 120x60cm',
                    'nomor_seri' => 'NUP-09',
                    'tahun_pembuatan' => '2025',
                    'tahun_perolehan' => '2025',
                    'nilai_perolehan' => 1850000,
                    'jumlah' => 2,
                    'kondisi' => 'baik',
                ],
            ],
        ])->assertRedirect(route('bast.index'));

        $bast = BeritaAcara::where('nomor_bast', 'BAST-2026-MIX-01')->with('items')->firstOrFail();
        $this->assertCount(2, $bast->items);
        $this->assertEquals($asetJsonMeta->id_aset, $bast->items[0]->id_aset);
        $this->assertEquals('Lenovo ThinkPad X1 Gen 11 (sudah disesuaikan manual)', $bast->items[0]->spesifikasi);
        $this->assertNull($bast->items[1]->id_aset);
        $this->assertEquals('Meja Baca Kayu (Transfer Masuk Manual)', $bast->items[1]->nama_barang);
        $this->assertEquals(2, $bast->items[1]->jumlah);
    }

    public function test_bast_menolak_pihak_pertama_dan_pihak_kedua_yang_sama(): void
    {
        $operator = $this->akun(PeranNama::OPERATOR);
        $items = [[
            'nama_barang' => 'Laptop Uji BAST',
            'jumlah' => 1,
            'kondisi' => 'baik',
        ]];

        // 1. Tolak jika nama Pihak Pertama dan Pihak Kedua sama (abaikan huruf besar/kecil & spasi ganda)
        $this->actingAs($operator)
            ->post(route('bast.store'), [
                'jenis_bast' => 'manual',
                'tanggal_bast' => '2026-12-14',
                'pihak_pertama' => 'Husnil Kamil, M.T.',
                'pihak_kedua' => '  husnil   kamil, m.t. ',
                'items' => $items,
            ])
            ->assertSessionHasErrors('pihak_kedua');

        // 2. Tolak jika NIP Pihak Pertama dan Pihak Kedua sama meskipun penulisan nama berbeda
        $this->actingAs($operator)
            ->post(route('bast.store'), [
                'jenis_bast' => 'manual',
                'tanggal_bast' => '2026-12-14',
                'pihak_pertama' => 'Husnil Kamil, M.T.',
                'pihak_pertama_nip' => '19820118 200812 1 002',
                'pihak_kedua' => 'Husnil Kamil',
                'pihak_kedua_nip' => '198201182008121002',
                'items' => $items,
            ])
            ->assertSessionHasErrors('pihak_kedua_nip');

        // 3. Lolos jika para pihak berbeda, lalu tolak saat di-update menjadi pihak yang sama
        $this->actingAs($operator)
            ->post(route('bast.store'), [
                'nomor_bast' => 'BAST-2026-BEDA-01',
                'jenis_bast' => 'manual',
                'tanggal_bast' => '2026-12-14',
                'pihak_pertama' => 'Husnil Kamil, M.T.',
                'pihak_pertama_nip' => '198201182008121002',
                'pihak_kedua' => 'Dr. Eng Tati Erlina',
                'pihak_kedua_nip' => '197804142002122003',
                'items' => $items,
            ])
            ->assertSessionHasNoErrors();

        $bast = BeritaAcara::where('nomor_bast', 'BAST-2026-BEDA-01')->firstOrFail();

        $this->actingAs($operator)
            ->put(route('bast.update', $bast->id_bast), [
                'nomor_bast' => 'BAST-2026-BEDA-01',
                'jenis_bast' => 'manual',
                'tanggal_bast' => '2026-12-14',
                'pihak_pertama' => 'Dr. Eng Tati Erlina',
                'pihak_kedua' => 'Dr. Eng Tati Erlina',
                'items' => $items,
            ])
            ->assertSessionHasErrors('pihak_kedua');

        // 4. Jika tampilkan_mengetahui = true, Pejabat Mengetahui wajib diisi dan tidak boleh sama dengan Pihak 1 atau Pihak 2
        $this->actingAs($operator)
            ->post(route('bast.store'), [
                'jenis_bast' => 'manual',
                'tanggal_bast' => '2026-12-14',
                'pihak_pertama' => 'Husnil Kamil, M.T.',
                'pihak_pertama_nip' => '198201182008121002',
                'pihak_kedua' => 'Dr. Eng Tati Erlina',
                'pihak_kedua_nip' => '197804142002122003',
                'tampilkan_mengetahui' => true,
                'mengetahui_nama' => 'Husnil Kamil, M.T.',
                'mengetahui_nip' => '198201182008121002',
                'items' => $items,
            ])
            ->assertSessionHasErrors('mengetahui_nama');

        // 5. Jika tampilkan_mengetahui = false, isi mengetahui_nama yang sama tidak memicu error
        $this->actingAs($operator)
            ->post(route('bast.store'), [
                'nomor_bast' => 'BAST-2026-TANPA-MENGETAHUI',
                'jenis_bast' => 'manual',
                'tanggal_bast' => '2026-12-14',
                'pihak_pertama' => 'Husnil Kamil, M.T.',
                'pihak_kedua' => 'Dr. Eng Tati Erlina',
                'tampilkan_mengetahui' => false,
                'mengetahui_nama' => 'Husnil Kamil, M.T.',
                'items' => $items,
            ])
            ->assertSessionHasNoErrors();

        // 6. Jika tampilkan_mengetahui = true dengan pejabat ketiga (Dekan), lolos
        $this->actingAs($operator)
            ->post(route('bast.store'), [
                'nomor_bast' => 'BAST-2026-TIGA-PIHAK',
                'jenis_bast' => 'manual',
                'tanggal_bast' => '2026-12-14',
                'pihak_pertama' => 'Husnil Kamil, M.T.',
                'pihak_pertama_nip' => '198201182008121002',
                'pihak_kedua' => 'Dr. Eng Tati Erlina',
                'pihak_kedua_nip' => '197804142002122003',
                'tampilkan_mengetahui' => true,
                'mengetahui_nama' => 'Dr. Eng. Lusi Susanti, S.T., M.Eng.',
                'mengetahui_nip' => '197608152006042040',
                'mengetahui_jabatan' => 'Dekan Fakultas Teknologi Informasi',
                'items' => $items,
            ])
            ->assertSessionHasNoErrors();

        // 7. Tolak jika satu kode/id aset master yang sama dipilih dua kali dalam satu BAST
        $kategori = KategoriAset::query()->firstOrCreate(
            ['kode_kategori' => 'KAT-ELK'],
            ['nama_kategori' => 'Elektronik', 'masa_manfaat_tahun' => 4]
        );
        $asetMaster = Aset::query()->create([
            'id_kategori' => $kategori->id_kategori,
            'kode_aset' => 'FTI-2026-DUP1',
            'nama_barang' => 'Laptop Uji Duplikat BAST',
            'kondisi' => 'baik',
            'status_aset' => 'aktif',
        ]);

        $this->actingAs($operator)
            ->post(route('bast.store'), [
                'jenis_bast' => 'manual',
                'tanggal_bast' => '2026-12-14',
                'pihak_pertama' => 'Husnil Kamil, M.T.',
                'pihak_kedua' => 'Dr. Eng Tati Erlina',
                'items' => [
                    [
                        'id_aset' => $asetMaster->id_aset,
                        'kode_aset' => $asetMaster->kode_aset,
                        'nama_barang' => $asetMaster->nama_barang,
                        'jumlah' => 1,
                        'kondisi' => 'baik',
                    ],
                    [
                        'id_aset' => $asetMaster->id_aset,
                        'kode_aset' => $asetMaster->kode_aset,
                        'nama_barang' => $asetMaster->nama_barang,
                        'jumlah' => 1,
                        'kondisi' => 'baik',
                    ],
                ],
            ])
            ->assertSessionHasErrors('items.1.id_aset');
    }
}
