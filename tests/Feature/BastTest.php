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
        $this->assertEquals(BeritaAcara::TTD_TERVERIFIKASI, $bast->status_tanda_tangan);
        $this->assertNotNull($bast->id_dokumen);
        $this->assertNotNull($bast->waktu_verifikasi_ttd);

        // Pengajuan terkait otomatis berubah status menjadi 'selesai' saat scan BAST bertanda tangan diunggah
        $this->assertEquals('selesai', $penerimaan->pengajuan->fresh()->status);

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

    private function fileGambarFake(string $nama = 'foto_kondisi.png'): UploadedFile
    {
        $pngBytes = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO7+X3cAAAAASUVORK5CYII='
        );

        return UploadedFile::fake()->createWithContent($nama, $pngBytes);
    }

    public function test_keempat_template_pdf_bast_resmi_fti_unand_dapat_disusun_dan_dicetak(): void
    {
        Storage::fake('public');

        $operator = $this->akun(PeranNama::OPERATOR);
        $bastService = app(\App\Services\BastService::class);

        $kasus = [
            [
                'jenis' => BeritaAcara::JENIS_DISTRIBUSI_INTERNAL,
                'view' => 'pdf.bast.distribusi_internal',
                'wajib_muncul' => ['Jenis BM UNAND', 'Merk/Type', 'Tahun Pembuatan', 'Tahun Perolehan', 'Nilai (Rp)', 'Fakultas Teknologi Informasi'],
                'p1' => 'Husnil Kamil, M.T.',
                'p1_jabatan' => 'Wakil Dekan II FTI UNAND',
                'p1_nip' => '198201182008121002',
                'p2' => 'Dr. Ketua Departemen SI',
                'p2_jabatan' => 'Ketua Departemen Sistem Informasi',
                'p2_nip' => '197905102005011001',
            ],
            [
                'jenis' => BeritaAcara::JENIS_SERAH_TERIMA_ANTAR_UNIT,
                'view' => 'pdf.bast.serah_terima_antar_unit',
                'wajib_muncul' => ['Pasal 1', 'Pasal 2', 'Kode Barang', 'NUP', 'Nilai Perolehan', 'Meterai Rp10.000'],
                'p1' => 'Dr. Ahmad Syafruddin Indrapriyatna, M.T.',
                'p1_jabatan' => 'Dekan FTI UNAND',
                'p1_nip' => '196608121993031002',
                'p2' => 'Dekan Fakultas Teknik',
                'p2_jabatan' => 'Dekan Fakultas Teknik Universitas Andalas',
                'p2_nip' => '197001011998021001',
            ],
            [
                'jenis' => BeritaAcara::JENIS_TRANSFER_KELUAR_MASUK,
                'view' => 'pdf.bast.transfer_keluar_masuk',
                'wajib_muncul' => ['Transfer Keluar', 'Transfer Masuk', 'Universitas Andalas', 'LAMPIRAN BERITA ACARA'],
                'p1' => 'Dr. Ahmad Syafruddin Indrapriyatna, M.T.',
                'p1_jabatan' => 'Dekan FTI UNAND',
                'p1_nip' => '196608121993031002',
                'p2' => 'Kepala Perpustakaan UNAND',
                'p2_jabatan' => 'Kepala UPT Perpustakaan Universitas Andalas',
                'p2_nip' => '197203121999031002',
            ],
            [
                'jenis' => BeritaAcara::JENIS_PENGEMBALIAN_PUSAT,
                'view' => 'pdf.bast.pengembalian_pusat',
                'wajib_muncul' => ['Lampiran I: Daftar Pengembalian Barang dan Foto Kondisi Fisik Barang', 'Dokumentasi Foto Kondisi Fisik Barang'],
                'p1' => 'Husnil Kamil, M.T.',
                'p1_jabatan' => 'Wakil Dekan II FTI UNAND',
                'p1_nip' => '198201182008121002',
                'p2' => 'Kasi Penatausahaan Aset UNAND',
                'p2_jabatan' => 'Kasi Penatausahaan, Pendayagunaan & Pengendalian Aset UNAND',
                'p2_nip' => '197504112002121003',
            ],
        ];

        foreach ($kasus as $itemKasus) {
            $payloadItem = [
                'kode_aset' => '3.10.01.02.001',
                'nup' => '12',
                'nama_barang' => 'Komputer PC All-in-One ' . $itemKasus['jenis'],
                'merek_tipe' => 'Lenovo ThinkCentre M90a',
                'tahun_pembuatan' => '2024',
                'tahun_perolehan' => '2024',
                'tanggal_perolehan' => '2024-06-15',
                'nilai_perolehan' => 14500000,
                'jumlah' => 1,
                'kondisi' => $itemKasus['jenis'] === BeritaAcara::JENIS_PENGEMBALIAN_PUSAT ? 'rusak_berat' : 'baik',
            ];

            if ($itemKasus['jenis'] === BeritaAcara::JENIS_PENGEMBALIAN_PUSAT) {
                $payloadItem['foto_kondisi'] = $this->fileGambarFake('kondisi_rusak.png');
            }

            $res = $this->actingAs($operator)->post(route('bast.store'), [
                'jenis_bast' => $itemKasus['jenis'],
                'tanggal_bast' => '2026-12-01',
                'pihak_pertama' => $itemKasus['p1'],
                'pihak_pertama_jabatan' => $itemKasus['p1_jabatan'],
                'pihak_pertama_nip' => $itemKasus['p1_nip'],
                'pihak_kedua' => $itemKasus['p2'],
                'pihak_kedua_jabatan' => $itemKasus['p2_jabatan'],
                'pihak_kedua_nip' => $itemKasus['p2_nip'],
                'keterangan' => 'Pengujian template resmi ' . $itemKasus['jenis'],
                'items' => [$payloadItem],
            ]);

            $res->assertRedirect(route('bast.index'));

            $bast = BeritaAcara::query()->where('jenis_bast', $itemKasus['jenis'])->latest('id_bast')->first();
            $this->assertNotNull($bast);
            $this->assertEquals($itemKasus['p1_jabatan'], $bast->pihak_pertama_jabatan);
            $this->assertEquals($itemKasus['p1_nip'], $bast->pihak_pertama_nip);
            $this->assertEquals($itemKasus['p2_jabatan'], $bast->pihak_kedua_jabatan);
            $this->assertEquals($itemKasus['p2_nip'], $bast->pihak_kedua_nip);
            $this->assertEquals(BeritaAcara::TTD_BELUM_DIUNGGAH, $bast->status_tanda_tangan);

            if ($itemKasus['jenis'] === BeritaAcara::JENIS_PENGEMBALIAN_PUSAT) {
                $pathFoto = $bast->items->first()->foto_kondisi_path;
                $this->assertNotNull($pathFoto);
                Storage::disk('public')->assertExists($pathFoto);
            }

            // Pastikan view yang dipakai benar & konten wajib muncul di HTML template
            $this->assertEquals($itemKasus['view'], $bastService->viewPdfUntukJenis($bast->jenis_bast));
            $html = view($itemKasus['view'], $bastService->siapkanDataPdf($bast))->render();
            foreach ($itemKasus['wajib_muncul'] as $teksWajib) {
                $this->assertStringContainsString($teksWajib, $html);
            }
            $this->assertStringContainsString($itemKasus['p1_nip'], $html);
            $this->assertStringContainsString($itemKasus['p2_nip'], $html);
            $this->assertStringNotContainsString('Tanda Tangan Elektronik', $html);
            $this->assertStringNotContainsString('Ditandatangani secara elektronik', $html);

            // Pastikan endpoint cetak PDF menghasilkan application/pdf
            $pdfRes = $this->actingAs($operator)->get(route('bast.pdf', $bast->id_bast));
            $pdfRes->assertOk();
            $this->assertStringContainsString('application/pdf', $pdfRes->headers->get('Content-Type'));
        }
    }

    public function test_kasi_aset_dapat_memverifikasi_tanda_tangan_bast_dan_meminta_unggah_ulang(): void
    {
        Storage::fake('public');

        $operator = $this->akun(PeranNama::OPERATOR);
        $kasiAset = $this->akun(PeranNama::KASI_ASET);
        $pegawai = $this->akun(PeranNama::PEGAWAI);

        // 1. Operator menyusun BAST Distribusi Internal
        $this->actingAs($operator)->post(route('bast.store'), [
            'jenis_bast' => BeritaAcara::JENIS_DISTRIBUSI_INTERNAL,
            'tanggal_bast' => '2026-12-02',
            'pihak_pertama' => 'Husnil Kamil, M.T.',
            'pihak_pertama_jabatan' => 'Wakil Dekan II FTI UNAND',
            'pihak_pertama_nip' => '198201182008121002',
            'pihak_kedua' => 'Ketua Departemen Teknik Komputer',
            'pihak_kedua_jabatan' => 'Ketua Departemen Teknik Komputer',
            'pihak_kedua_nip' => '198001012006041001',
            'items' => [
                [
                    'nama_barang' => 'Proyektor Epson EB-X500',
                    'merek_tipe' => 'Epson EB-X500',
                    'tahun_pembuatan' => '2026',
                    'tahun_perolehan' => '2026',
                    'nilai_perolehan' => 7800000,
                    'jumlah' => 1,
                    'kondisi' => 'baik',
                ],
            ],
        ])->assertRedirect(route('bast.index'));

        $bast = BeritaAcara::query()->latest('id_bast')->first();
        $this->assertEquals(BeritaAcara::TTD_BELUM_DIUNGGAH, $bast->status_tanda_tangan);

        // 2. Kasi Aset dapat mengakses halaman BAST & PDF, tetapi Pegawai tetap ditolak (403)
        $this->actingAs($kasiAset)->get(route('bast.index'))->assertOk();
        $this->actingAs($kasiAset)->get(route('bast.pdf', $bast->id_bast))->assertOk();
        $this->actingAs($pegawai)->post(route('bast.verifikasi-ttd', $bast->id_bast), [
            'keputusan' => BeritaAcara::TTD_TERVERIFIKASI,
        ])->assertForbidden();

        // 3. Operator unggah scan bukti TTD (gambar PNG) -> langsung otomatis Terarsip (Sah) / terverifikasi
        $scanAwal = $this->fileGambarFake('scan_bast_ttd.png');
        $this->actingAs($operator)->post(route('bast.arsipkan', $bast->id_bast), [
            'file_bast' => $scanAwal,
            'catatan_arsip' => 'Scan tahap pertama',
        ])->assertRedirect(route('bast.index'));

        $bast->refresh();
        $this->assertEquals(BeritaAcara::TTD_TERVERIFIKASI, $bast->status_tanda_tangan);
        $this->assertEquals($operator->id_pengguna, $bast->id_verifikator_ttd);
        $this->assertNotNull($bast->waktu_verifikasi_ttd);

        // 4. Endpoint verifikasi tetap mendukung perubahan status bila dipanggil langsung
        $this->actingAs($kasiAset)->post(route('bast.verifikasi-ttd', $bast->id_bast), [
            'keputusan' => BeritaAcara::TTD_PERLU_UNGGAH_ULANG,
            'catatan_verifikasi_ttd' => 'Tanda tangan Pihak Kedua belum terbaca jelas.',
        ])->assertRedirect(route('bast.index'));

        $bast->refresh();
        $this->assertEquals(BeritaAcara::TTD_PERLU_UNGGAH_ULANG, $bast->status_tanda_tangan);
        $this->assertEquals($kasiAset->id_pengguna, $bast->id_verifikator_ttd);
        $this->assertEquals('Tanda tangan Pihak Kedua belum terbaca jelas.', $bast->catatan_verifikasi_ttd);

        // 5. Operator mengunggah ulang scan PDF yang jelas -> langsung kembali terverifikasi (sah)
        $scanRevisi = UploadedFile::fake()->create('scan_bast_ttd_jelas.pdf', 400, 'application/pdf');
        $this->actingAs($operator)->post(route('bast.arsipkan', $bast->id_bast), [
            'file_bast' => $scanRevisi,
            'catatan_arsip' => 'Scan ulang resolusi tinggi',
        ])->assertRedirect(route('bast.index'));

        $bast->refresh();
        $this->assertEquals(BeritaAcara::TTD_TERVERIFIKASI, $bast->status_tanda_tangan);
        $this->assertEquals($operator->id_pengguna, $bast->id_verifikator_ttd);
        $this->assertNotNull($bast->waktu_verifikasi_ttd);
    }

    public function test_operator_dan_kasi_aset_dapat_mengunduh_bast_format_word(): void
    {
        $operator = $this->akun(PeranNama::OPERATOR);
        $kasiAset = $this->akun(PeranNama::KASI_ASET);
        $pegawai = $this->akun(PeranNama::PEGAWAI);

        $this->actingAs($operator)->post(route('bast.store'), [
            'jenis_bast' => BeritaAcara::JENIS_DISTRIBUSI_INTERNAL,
            'tanggal_bast' => '2026-12-03',
            'pihak_pertama' => 'Husnil Kamil, M.T.',
            'pihak_pertama_jabatan' => 'Wakil Dekan II Bidang Umum dan Keuangan FTI Universitas Andalas',
            'pihak_pertama_nip' => '198201182008121002',
            'pihak_kedua' => 'Dr. Ketua Departemen SI',
            'pihak_kedua_jabatan' => 'Ketua Departemen Sistem Informasi FTI Universitas Andalas',
            'pihak_kedua_nip' => '197905102005011001',
            'items' => [
                [
                    'nama_barang' => 'Laptop Lenovo ThinkPad X1',
                    'merek_tipe' => 'ThinkPad X1 Carbon',
                    'tahun_pembuatan' => '2025',
                    'tahun_perolehan' => '2026',
                    'nilai_perolehan' => 24500000,
                    'jumlah' => 1,
                    'kondisi' => 'baik',
                ],
            ],
        ])->assertRedirect(route('bast.index'));

        $bast = BeritaAcara::query()->latest('id_bast')->first();

        // Operator dapat mengunduh file Word (.doc) dengan header & isi kompatibel Microsoft Word
        $resOperator = $this->actingAs($operator)->get(route('arsip-bast.word', $bast->id_bast));
        $resOperator->assertOk();
        $this->assertStringContainsString('application/msword', (string) $resOperator->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment; filename="BAST_', (string) $resOperator->headers->get('Content-Disposition'));
        $this->assertStringContainsString('.doc"', (string) $resOperator->headers->get('Content-Disposition'));

        $isiWord = $resOperator->getContent();
        $this->assertStringContainsString('xmlns:w="urn:schemas-microsoft-com:office:word"', $isiWord);
        $this->assertStringContainsString('Times New Roman', $isiWord);
        $this->assertStringContainsString('Laptop Lenovo ThinkPad X1', $isiWord);
        $this->assertStringContainsString('sekretariat@it.unand.ac.id', $isiWord);
        $this->assertStringContainsString('data:image/jpeg;base64,', $isiWord);

        // Kasi Aset juga dapat mengunduh file Word, sedangkan Pegawai ditolak (403)
        $this->actingAs($kasiAset)->get(route('arsip-bast.word', $bast->id_bast))->assertOk();
        $this->actingAs($pegawai)->get(route('arsip-bast.word', $bast->id_bast))->assertForbidden();
    }
}
