<?php

namespace Tests\Feature;

use App\Models\Gedung;
use App\Models\ItemPengadaan;
use App\Models\KategoriAset;
use App\Models\Pengajuan;
use App\Models\Peran;
use App\Models\Ruangan;
use App\Models\SubUnit;
use App\Models\Unit;
use App\Models\User;
use App\Support\PeranNama;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PengadaanTest extends TestCase
{
    use RefreshDatabase;

    private function akun(string $namaPeran, array $atribut = []): User
    {
        $peran = Peran::query()->firstOrCreate(['nama_peran' => $namaPeran], ['deskripsi' => $namaPeran]);

        return User::factory()->create(['id_peran' => $peran->id_peran, ...$atribut]);
    }

    public function test_pemohon_can_view_create_pengadaan_page(): void
    {
        $pemohon = $this->akun(PeranNama::PEMOHON);

        KategoriAset::query()->create([
            'kode_kategori' => 'KAT-TI',
            'nama_kategori' => 'Peralatan Komputer',
            'masa_manfaat_tahun' => 4,
        ]);

        $this->actingAs($pemohon)
            ->get('/pemohon/pengajuan/pengadaan')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Pengadaan/Create')
                ->has('pemohon')
                ->has('kategoriAset')
                ->has('ruangan')
            );
    }

    public function test_non_pemohon_cannot_access_create_pengadaan_page(): void
    {
        $teknisi = $this->akun(PeranNama::TEKNISI);

        $this->actingAs($teknisi)
            ->get('/pemohon/pengajuan/pengadaan')
            ->assertForbidden();
    }

    public function test_pemohon_can_save_pengadaan_as_draft(): void
    {
        $pemohon = $this->akun(PeranNama::PEMOHON);

        $kategori = KategoriAset::query()->create([
            'kode_kategori' => 'KAT-01',
            'nama_kategori' => 'Elektronik Kantor',
            'masa_manfaat_tahun' => 5,
        ]);

        $payload = [
            'aksi' => 'draft',
            'perihal' => 'Draf Usulan Laptop Pengajar',
            'sumber_dana' => 'RKAT FTI 2026',
            'alasan' => 'Laptop pengajar lama mengalami kerusakan motherboard.',
            'items' => [
                [
                    'id_kategori' => $kategori->id_kategori,
                    'nama_barang' => 'Laptop Core i5 16GB',
                    'spesifikasi' => 'RAM 16GB, SSD 512GB, Layar 14 inch',
                    'jumlah' => 2,
                    'harga_satuan' => 12000000,
                ],
            ],
        ];

        $this->actingAs($pemohon)
            ->post('/pemohon/pengajuan/pengadaan', $payload)
            ->assertRedirect(route('pemohon.pengajuan'))
            ->assertSessionHas('status', 'Draf pengajuan pengadaan berhasil disimpan.');

        $this->assertDatabaseHas('pengajuan', [
            'id_pemohon' => $pemohon->id_pengguna,
            'jenis_pengajuan' => 'pengadaan',
            'status' => 'draft',
        ]);

        $this->assertDatabaseHas('item_pengadaan', [
            'nama_barang' => 'Laptop Core i5 16GB',
            'jumlah' => 2,
            'estimasi_anggaran' => 24000000,
        ]);

        $this->assertDatabaseHas('riwayat_status_pengajuan', [
            'status_baru' => 'draft',
            'catatan' => 'Draf pengajuan pengadaan disimpan',
        ]);
    }

    public function test_pemohon_can_submit_pengadaan_with_attachment_and_room(): void
    {
        Storage::fake('public');

        $pemohon = $this->akun(PeranNama::PEMOHON);

        $kategori = KategoriAset::query()->create([
            'kode_kategori' => 'KAT-PC',
            'nama_kategori' => 'Komputer & Jaringan',
            'masa_manfaat_tahun' => 4,
        ]);

        $unit = Unit::query()->first();
        $subUnit = SubUnit::query()->first();

        $gedung = Gedung::query()->create([
            'kode_gedung' => 'GD-FTI',
            'nama_gedung' => 'Gedung Utama FTI',
        ]);

        $ruangan = Ruangan::query()->create([
            'id_gedung' => $gedung->id_gedung,
            'id_unit' => $unit->id_unit,
            'id_sub_unit' => $subUnit->id_sub_unit,
            'lantai' => 2,
            'nomor_ruangan' => 'LAB-201',
            'nama_ruangan' => 'Laboratorium Rekayasa Perangkat Lunak',
        ]);

        $fileRab = UploadedFile::fake()->create('surat_pengajuan.pdf', 500, 'application/pdf');
        $fotoBarang = UploadedFile::fake()->create('pc_rakitan.jpg', 50, 'image/jpeg');

        $payload = [
            'aksi' => 'diajukan',
            'perihal' => 'Pengadaan 10 PC Laboratorium RPL',
            'sumber_dana' => 'BOPTN 2026',
            'id_ruangan' => $ruangan->id_ruangan,
            'alasan' => 'Penambahan kapasitas praktikum pemrograman mahasiswa.',
            'items' => [
                [
                    'id_kategori' => $kategori->id_kategori,
                    'nama_barang' => 'PC Rakitan Core i7',
                    'spesifikasi' => 'Core i7-13700, RAM 32GB, RTX 3060, Monitor 24 inch',
                    'foto_barang' => $fotoBarang,
                    'jumlah' => 10,
                    'harga_satuan' => 15000000,
                ],
            ],
            'lampiran' => [$fileRab],
        ];

        $response = $this->actingAs($pemohon)
            ->post('/pemohon/pengajuan/pengadaan', $payload);

        $response->assertRedirect(route('pemohon.pengajuan'))
            ->assertSessionHas('status', 'Pengajuan pengadaan berhasil dikirim.');

        $itemTersimpan = ItemPengadaan::query()->where('nama_barang', 'PC Rakitan Core i7')->firstOrFail();
        $this->assertNotNull($itemTersimpan->foto_barang_path);
        $this->actingAs($pemohon)
            ->get(route('pengadaan.foto', $itemTersimpan->id_item_pengadaan))
            ->assertOk();

        $this->assertDatabaseHas('pengajuan', [
            'id_pemohon' => $pemohon->id_pengguna,
            'jenis_pengajuan' => 'pengadaan',
            'status' => 'diajukan',
        ]);

        $this->assertDatabaseHas('item_pengadaan', [
            'nama_barang' => 'PC Rakitan Core i7',
            'jumlah' => 10,
            'estimasi_anggaran' => 150000000,
        ]);

        $this->assertDatabaseHas('riwayat_status_pengajuan', [
            'status_baru' => 'diajukan',
            'catatan' => 'Pengajuan pengadaan dikirim oleh pemohon',
        ]);

        $this->assertDatabaseHas('dokumen', [
            'jenis_dokumen' => 'surat_pengajuan',
            'id_pengunggah' => $pemohon->id_pengguna,
        ]);
    }

    public function test_pengadaan_requires_valid_data(): void
    {
        $pemohon = $this->akun(PeranNama::PEMOHON);

        $this->actingAs($pemohon)
            ->post('/pemohon/pengajuan/pengadaan', [
                'aksi' => 'diajukan',
                'perihal' => '',
                'sumber_dana' => '',
                'alasan' => '',
                'items' => [],
            ])
            ->assertSessionHasErrors(['perihal', 'alasan', 'items']);
    }

    public function test_pengusul_tidak_dapat_memilih_vendor_dan_kasi_aset_mengelompokkan_serta_terima_barang(): void
    {
        $pemohon = $this->akun(PeranNama::PEMOHON);
        $pegawai = $this->akun(PeranNama::PEGAWAI);
        $kasiAset = $this->akun(PeranNama::KASI_ASET);
        $operator = $this->akun(PeranNama::OPERATOR);

        $kategori = KategoriAset::query()->create([
            'kode_kategori' => 'KOMP-VND',
            'nama_kategori' => 'Perangkat TI',
            'masa_manfaat_tahun' => 4,
        ]);

        // 1. Pemohon dan Pegawai dilarang menambah vendor cepat (403)
        $this->actingAs($pemohon)
            ->postJson(route('referensi.vendor.cepat'), [
                'nama_vendor' => 'PT Ilegal Pemohon',
            ])
            ->assertForbidden();

        $this->actingAs($pegawai)
            ->postJson(route('referensi.vendor.cepat'), [
                'nama_vendor' => 'PT Ilegal Pegawai',
            ])
            ->assertForbidden();

        // 2. Kasi Aset dapat menambah vendor baru secara cepat
        $resVendor = $this->actingAs($kasiAset)
            ->postJson(route('referensi.vendor.cepat'), [
                'nama_vendor' => 'PT Andalas Solusi Mandiri',
                'kontak' => '081277778888',
                'alamat' => 'Jl. Khatib Sulaiman No. 10, Padang',
            ]);

        $resVendor->assertCreated()
            ->assertJsonPath('vendor.nama_vendor', 'PT Andalas Solusi Mandiri');

        $idVendorBaru = $resVendor->json('vendor.id_vendor');

        // 3. Meski pengusul mencoba menyelipkan id_vendor di payload, sistem tetap menyimpan id_vendor = null
        $this->actingAs($pemohon)
            ->post('/pemohon/pengajuan/pengadaan', [
                'aksi' => 'draft',
                'perihal' => 'Pengadaan Switch Jaringan Baru',
                'alasan' => 'Perluasan jaringan lab.',
                'items' => [[
                    'id_kategori' => $kategori->id_kategori,
                    'id_vendor' => $idVendorBaru,
                    'nama_barang' => 'Switch 24 Port Managed',
                    'spesifikasi' => 'Gigabit PoE+',
                    'jumlah' => 2,
                    'harga_satuan' => 4500000,
                ]],
            ])
            ->assertRedirect(route('pemohon.pengajuan'));

        $item = ItemPengadaan::query()->where('nama_barang', 'Switch 24 Port Managed')->firstOrFail();
        $this->assertNull($item->id_vendor);

        // 4. Setelah pengajuan masuk ke Kasi Aset (status diteruskan_kasi), Kasi Aset menentukan vendornya
        $pengajuan = Pengajuan::query()->findOrFail($item->id_pengajuan);
        $pengajuan->update(['status' => 'diteruskan_kasi']);

        $this->actingAs($kasiAset)
            ->post(route('kasi-aset.disposisi.tetapkan-vendor'), [
                'item_ids' => [$item->id_item_pengadaan],
                'id_vendor' => $idVendorBaru,
            ])
            ->assertRedirect();

        $this->assertEquals($idVendorBaru, $item->fresh()->id_vendor);

        // 5. Sebelum Kasi Aset klik "Barang Diterima", Operator tidak dapat melihat atau menerima pengadaan ini
        $this->actingAs($operator)
            ->get(route('penerimaan.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Penerimaan/Index')
                ->has('daftarPengajuan', 0)
            );

        // 5b. Tanpa Evaluasi Pemilihan Vendor, Kasi Aset tidak boleh langsung mengonfirmasi barang diterima
        $this->actingAs($kasiAset)
            ->post(route('kasi-aset.disposisi.terima-grup-vendor'), [
                'id_vendor' => $idVendorBaru,
                'pengajuan_ids' => [$pengajuan->id_pengajuan],
                'catatan' => 'Coba bypass tanpa evaluasi vendor.',
            ])
            ->assertSessionHasErrors('pengajuan_ids');

        // 5c. Kasi Aset mengisi Evaluasi Pemilihan Vendor terlebih dahulu
        \App\Models\EvaluasiVendor::query()->create([
            'id_pengajuan' => $pengajuan->id_pengajuan,
            'pengajuan_ids' => [$pengajuan->id_pengajuan],
            'id_vendor_terpilih' => $idVendorBaru,
            'id_kasi_penilai' => $kasiAset->id_pengguna,
            'status_evaluasi' => 'pemilihan',
            'tanggal_pemilihan' => now()->toDateString(),
            'metode_pembayaran' => 'LS',
            'alasan_pemilihan' => 'Harga kompetitif dan garansi resmi.',
        ]);

        // 6. Kasi Aset menekan "Barang Diterima & Teruskan ke Operator" per grup vendor
        $this->actingAs($kasiAset)
            ->post(route('kasi-aset.disposisi.terima-grup-vendor'), [
                'id_vendor' => $idVendorBaru,
                'pengajuan_ids' => [$pengajuan->id_pengajuan],
                'catatan' => 'Barang dari PT Andalas Solusi Mandiri sudah diterima di ruang Kasi Aset.',
            ])
            ->assertRedirect(route('kasi-aset.disposisi'));

        $this->assertEquals('disetujui_pimpinan', $pengajuan->fresh()->status);

        // 7. Kini pengadaan otomatis muncul di menu penerimaan Operator untuk pengecekan & distribusi
        $this->actingAs($operator)
            ->get(route('penerimaan.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Penerimaan/Index')
                ->where('daftarPengajuan.0.id_pengajuan', $pengajuan->id_pengajuan)
            );
    }

    public function test_pengajuan_pengadaan_wajib_foto_barang_dan_surat_pengajuan(): void
    {
        $pemohon = $this->akun(PeranNama::PEMOHON);
        $pegawai = $this->akun(PeranNama::PEGAWAI);
        $kategori = KategoriAset::query()->create([
            'kode_kategori' => 'KOMP-FT',
            'nama_kategori' => 'Perangkat TI',
            'masa_manfaat_tahun' => 4,
        ]);

        // Kepala Unit mengirim pengadaan tanpa foto_barang dan tanpa Surat Pengajuan -> ditolak
        $this->actingAs($pemohon)
            ->post('/pemohon/pengajuan/pengadaan', [
                'aksi' => 'diajukan',
                'perihal' => 'Pengadaan Proyektor Ruang Kuliah',
                'alasan' => 'Penggantian unit lama.',
                'items' => [[
                    'id_kategori' => $kategori->id_kategori,
                    'nama_barang' => 'Proyektor Epson EB-X51',
                    'spesifikasi' => '3800 Lumens XGA',
                    'jumlah' => 1,
                    'harga_satuan' => 6500000,
                ]],
            ])
            ->assertSessionHasErrors(['items.0.foto_barang', 'lampiran']);

        // Pegawai mengusulkan pengadaan tanpa foto_barang dan tanpa Surat Pengajuan -> ditolak
        $this->actingAs($pegawai)
            ->post(route('pegawai.usulan.pengadaan.store'), [
                'perihal' => 'Usulan Printer Ruang Administrasi',
                'alasan' => 'Kebutuhan cetak berkas akademik.',
                'items' => [[
                    'id_kategori' => $kategori->id_kategori,
                    'nama_barang' => 'Printer Epson L3250',
                    'spesifikasi' => 'EcoTank Wi-Fi All-in-One',
                    'jumlah' => 1,
                    'harga_satuan' => 3200000,
                ]],
            ])
            ->assertSessionHasErrors(['items.0.foto_barang', 'lampiran']);
    }
}
