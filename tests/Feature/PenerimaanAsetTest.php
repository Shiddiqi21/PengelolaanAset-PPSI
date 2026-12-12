<?php

namespace Tests\Feature;

use App\Models\Aset;
use App\Models\Dokumen;
use App\Models\Gedung;
use App\Models\ItemPengadaan;
use App\Models\ItemPenerimaan;
use App\Models\KategoriAset;
use App\Models\PenerimaanAset;
use App\Models\Pengajuan;
use App\Models\PenempatanAset;
use App\Models\Peran;
use App\Models\RiwayatStatusPengajuan;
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

class PenerimaanAsetTest extends TestCase
{
    use RefreshDatabase;

    private function akun(string $namaPeran, array $atribut = []): User
    {
        $peran = Peran::query()->firstOrCreate(['nama_peran' => $namaPeran], ['deskripsi' => $namaPeran]);

        return User::factory()->create(['id_peran' => $peran->id_peran, ...$atribut]);
    }

    private function buatVendor(string $nama = 'PT Mitra Teknologi Mandiri'): Vendor
    {
        return Vendor::query()->create([
            'nama_vendor' => $nama,
            'alamat' => 'Jl. Jendral Sudirman No. 45, Padang',
            'kontak' => '081234567890',
        ]);
    }

    private function buatRuangan(): Ruangan
    {
        $gedung = Gedung::query()->firstOrCreate(
            ['nama_gedung' => 'Gedung FTI'],
            ['kode_gedung' => 'FTI-A']
        );

        $unit = Unit::query()->firstOrCreate(
            ['nama_unit' => 'Departemen Sistem Informasi'],
            ['jenis_unit' => 'departemen']
        );

        $subUnit = SubUnit::query()->firstOrCreate(
            ['id_unit' => $unit->id_unit, 'nama_sub_unit' => 'Laboratorium'],
            ['jenis_sub_unit' => 'lab']
        );

        return Ruangan::query()->create([
            'id_gedung' => $gedung->id_gedung,
            'id_unit' => $unit->id_unit,
            'id_sub_unit' => $subUnit->id_sub_unit,
            'nomor_ruangan' => 'LAB-201',
            'nama_ruangan' => 'Laboratorium Komputer',
            'lantai' => 2,
        ]);
    }

    private function buatPengadaan(User $pemohon, string $status = 'disetujui_pimpinan', int $jumlah = 2): Pengajuan
    {
        $kategori = KategoriAset::query()->firstOrCreate(
            ['kode_kategori' => 'KAT-PC'],
            ['nama_kategori' => 'Peralatan Komputer', 'masa_manfaat_tahun' => 4]
        );

        $pengajuan = Pengajuan::query()->create([
            'id_pemohon' => $pemohon->id_pengguna,
            'nomor_pengajuan' => 'PGD-2026-' . str_pad((string) rand(1000, 9999), 4, '0', STR_PAD_LEFT),
            'jenis_pengajuan' => 'pengadaan',
            'tanggal_pengajuan' => now(),
            'keterangan' => "Perihal: Pengadaan Komputer Lab\nUnit: Informatika\nAlasan: Praktikum mahasiswa",
            'status' => $status,
        ]);

        ItemPengadaan::query()->create([
            'id_pengajuan' => $pengajuan->id_pengajuan,
            'id_kategori' => $kategori->id_kategori,
            'nama_barang' => 'PC All-in-One Core i7',
            'spesifikasi' => 'Intel Core i7 13th Gen, 16GB RAM, 512GB SSD',
            'foto_barang_path' => 'penerimaan/foto-barang/default-pc.jpg',
            'jumlah' => $jumlah,
            'estimasi_anggaran' => 24000000,
        ]);

        RiwayatStatusPengajuan::query()->create([
            'id_pengajuan' => $pengajuan->id_pengajuan,
            'id_pengguna' => $pemohon->id_pengguna,
            'status_baru' => $status,
            'catatan' => 'Pengajuan siap diverifikasi penerimaannya',
            'waktu' => now(),
        ]);

        return $pengajuan;
    }

    public function test_akses_halaman_penerimaan_hanya_untuk_operator_dan_kasi_aset(): void
    {
        $operator = $this->akun(PeranNama::OPERATOR);
        $kasiAset = $this->akun(PeranNama::KASI_ASET);
        $pemohon = $this->akun(PeranNama::PEMOHON);
        $kepalaKantor = $this->akun(PeranNama::KEPALA_KANTOR);
        $pimpinan = $this->akun(PeranNama::PIMPINAN);

        // Operator & Kasi Aset diizinkan
        $this->actingAs($operator)
            ->get(route('penerimaan.index'))
            ->assertOk();

        $this->actingAs($kasiAset)
            ->get(route('penerimaan.index'))
            ->assertOk();

        // Peran lain dilarang (403)
        $this->actingAs($pemohon)
            ->get(route('penerimaan.index'))
            ->assertForbidden();

        $this->actingAs($kepalaKantor)
            ->get(route('penerimaan.index'))
            ->assertForbidden();

        $this->actingAs($pimpinan)
            ->get(route('penerimaan.index'))
            ->assertForbidden();

        // Tamu diarahkan ke login
        auth()->logout();
        $this->get(route('penerimaan.index'))
            ->assertRedirect(route('login'));
    }

    public function test_verifikasi_penerimaan_sesuai_mencatat_penerimaan_dan_mendaftarkan_unit_aset_serta_ubah_status_selesai(): void
    {
        $operator = $this->akun(PeranNama::OPERATOR);
        $pemohon = $this->akun(PeranNama::PEMOHON);
        $vendor = $this->buatVendor();
        $ruangan = $this->buatRuangan();
        $pj = $this->akun(PeranNama::PEGAWAI);

        $pengajuan = $this->buatPengadaan($pemohon, 'disetujui_pimpinan', 2);
        $item = $pengajuan->itemPengadaan->first();

        $payload = [
            'id_pengajuan' => $pengajuan->id_pengajuan,
            'id_vendor' => $vendor->id_vendor,
            'metode_perolehan' => 'E-Purchasing Katalog Elektronik LKPP',
            'tanggal_terima' => '2026-03-20',
            'nomor_nota' => 'SJ-VENDOR-001',
            'catatan' => 'Penerimaan barang lengkap dalam kardus bersegel',
            'registrasi_aset' => true,
            'id_ruangan' => $ruangan->id_ruangan,
            'id_pengguna_pj' => $pj->id_pengguna,
            'items' => [
                [
                    'id_item_pengadaan' => $item->id_item_pengadaan,
                    'jumlah_diterima' => 2,
                    'spesifikasi_diterima' => 'Intel Core i7 13th Gen, 16GB RAM, 512GB SSD (Sesuai PO)',
                    'hasil_verifikasi' => 'sesuai',
                    'catatan_kekurangan' => '',
                ],
            ],
        ];

        $response = $this->actingAs($operator)
            ->post(route('penerimaan.store'), $payload);

        $penerimaan = PenerimaanAset::where('nomor_nota', 'SJ-VENDOR-001')->first();
        $this->assertNotNull($penerimaan);

        $response->assertRedirect(route('penerimaan.index'));
        $response->assertSessionHas('status');

        // Pastikan tabel penerimaan_aset tercatat termasuk metode_perolehan & rencana penempatan (menunggu BAST)
        $this->assertDatabaseHas('penerimaan_aset', [
            'id_pengajuan' => $pengajuan->id_pengajuan,
            'id_vendor' => $vendor->id_vendor,
            'id_ruangan_tujuan' => $ruangan->id_ruangan,
            'id_pengguna_pj_tujuan' => $pj->id_pengguna,
            'id_verifikator' => $operator->id_pengguna,
            'nomor_nota' => 'SJ-VENDOR-001',
            'metode_perolehan' => 'E-Purchasing Katalog Elektronik LKPP',
            'status_monitoring_kasi' => 'menunggu',
        ]);

        // Pastikan item_penerimaan tercatat
        $this->assertDatabaseHas('item_penerimaan', [
            'id_penerimaan' => $penerimaan->id_penerimaan,
            'id_item_pengadaan' => $item->id_item_pengadaan,
            'jumlah_diterima' => 2,
            'hasil_verifikasi' => 'sesuai',
        ]);

        // Pastikan unit aset didaftarkan sebanyak jumlah_diterima (2 unit) dengan format FTI-YYYY-XXXX
        // Namun penempatan_aset BELUM dibuat sebelum BAST disusun
        $unitAset = Aset::where('nama_barang', 'PC All-in-One Core i7')->get();
        $this->assertCount(2, $unitAset);
        $this->assertEquals(0, PenempatanAset::count());
        foreach ($unitAset as $aset) {
            $this->assertMatchesRegularExpression('/^FTI-[A-Z0-9]+-\d{4}-2026$/', $aset->kode_aset);
            $this->assertEquals('baik', $aset->kondisi);
            $this->assertEquals('aktif', $aset->status_aset);
            $this->assertEquals(12000000.0, (float) $aset->harga_perolehan);
            $this->assertNull($aset->penempatanAktif);
        }

        // Saat BAST dibuat (meskipun Pihak Kedua adalah Kepala Unit), lokasi & PJ pengusul asli (Pegawai) masuk otomatis
        $this->actingAs($operator)
            ->post(route('bast.store'), [
                'jenis_bast' => 'penerimaan',
                'id_penerimaan' => $penerimaan->id_penerimaan,
                'id_pengajuan' => $pengajuan->id_pengajuan,
                'tanggal_bast' => '2026-03-21',
                'pihak_pertama' => $vendor->nama_vendor,
                'pihak_kedua' => $pemohon->nama_lengkap,
                'keterangan' => 'BAST Penerimaan PC All-in-One',
                'items' => $unitAset->map(fn ($a) => [
                    'id_aset' => $a->id_aset,
                    'kode_aset' => $a->kode_aset,
                    'nama_barang' => $a->nama_barang,
                    'jumlah' => 1,
                    'satuan' => 'unit',
                    'kondisi' => 'baik',
                ])->all(),
            ])
            ->assertRedirect(route('bast.index'));

        foreach ($unitAset as $aset) {
            $this->assertDatabaseHas('penempatan_aset', [
                'id_aset' => $aset->id_aset,
                'id_ruangan' => $ruangan->id_ruangan,
                'id_pengguna_pj' => $pj->id_pengguna,
            ]);
        }

        // Pastikan status pengajuan berubah menjadi selesai
        $this->assertEquals('selesai', $pengajuan->fresh()->status);
        $this->assertDatabaseHas('riwayat_status_pengajuan', [
            'id_pengajuan' => $pengajuan->id_pengajuan,
            'status_baru' => 'selesai',
        ]);

        // Pastikan log aktivitas tercatat
        $this->assertDatabaseHas('log_aktivitas', [
            'aksi' => 'verifikasi_penerimaan',
            'nama_tabel' => 'penerimaan_aset',
            'id_data' => $penerimaan->id_penerimaan,
        ]);
    }

    public function test_verifikasi_penerimaan_kurang_atau_tidak_sesuai_mewajibkan_catatan_dan_ubah_status_diproses(): void
    {
        $operator = $this->akun(PeranNama::OPERATOR);
        $pemohon = $this->akun(PeranNama::PEMOHON);
        $vendor = $this->buatVendor();

        $pengajuan = $this->buatPengadaan($pemohon, 'disetujui_pimpinan', 3);
        $item = $pengajuan->itemPengadaan->first();

        // 1. Uji validasi gagal jika catatan_kekurangan kosong saat hasil_verifikasi !== 'sesuai'
        $responseGagal = $this->actingAs($operator)
            ->post(route('penerimaan.store'), [
                'id_pengajuan' => $pengajuan->id_pengajuan,
                'id_vendor' => $vendor->id_vendor,
                'metode_perolehan' => 'Pengadaan Langsung',
                'tanggal_terima' => '2026-03-22',
                'nomor_nota' => 'SJ-PARSIAL-001',
                'items' => [
                    [
                        'id_item_pengadaan' => $item->id_item_pengadaan,
                        'jumlah_diterima' => 1,
                        'spesifikasi_diterima' => 'Intel Core i7',
                        'hasil_verifikasi' => 'kurang',
                        'catatan_kekurangan' => '', // Kosong -> harus ditolak
                    ],
                ],
            ]);

        $responseGagal->assertSessionHasErrors('items.0.catatan_kekurangan');

        // 2. Uji kirim dengan catatan_kekurangan yang valid
        $responseSukses = $this->actingAs($operator)
            ->post(route('penerimaan.store'), [
                'id_pengajuan' => $pengajuan->id_pengajuan,
                'id_vendor' => $vendor->id_vendor,
                'metode_perolehan' => 'Pengadaan Langsung',
                'tanggal_terima' => '2026-03-22',
                'nomor_nota' => 'SJ-PARSIAL-001',
                'catatan' => 'Penerimaan bertahap tahap 1',
                'registrasi_aset' => true,
                'items' => [
                    [
                        'id_item_pengadaan' => $item->id_item_pengadaan,
                        'jumlah_diterima' => 1,
                        'spesifikasi_diterima' => 'Intel Core i7',
                        'hasil_verifikasi' => 'kurang',
                        'catatan_kekurangan' => 'Hanya 1 unit yang dikirim vendor hari ini, sisa 2 unit dikirim minggu depan',
                    ],
                ],
            ]);

        $penerimaanParsial = PenerimaanAset::where('nomor_nota', 'SJ-PARSIAL-001')->firstOrFail();
        $responseSukses->assertRedirect(route('penerimaan.index'));

        // Karena hasil_verifikasi adalah 'kurang', unit aset tidak didaftarkan (hanya didaftarkan bila 'sesuai')
        $this->assertEquals(0, Aset::count());

        // Status pengajuan harus diperbarui menjadi 'diproses'
        $this->assertEquals('diproses', $pengajuan->fresh()->status);
        $this->assertDatabaseHas('riwayat_status_pengajuan', [
            'id_pengajuan' => $pengajuan->id_pengajuan,
            'status_baru' => 'diproses',
        ]);
    }

    public function test_verifikasi_penerimaan_tidak_sesuai_mewajibkan_catatan_dan_status_diproses(): void
    {
        $operator = $this->akun(PeranNama::OPERATOR);
        $pemohon = $this->akun(PeranNama::PEMOHON);
        $vendor = $this->buatVendor();

        $pengajuan = $this->buatPengadaan($pemohon, 'disetujui_pimpinan', 1);
        $item = $pengajuan->itemPengadaan->first();

        $response = $this->actingAs($operator)
            ->post(route('penerimaan.store'), [
                'id_pengajuan' => $pengajuan->id_pengajuan,
                'id_vendor' => $vendor->id_vendor,
                'metode_perolehan' => 'Tender Cepat',
                'tanggal_terima' => '2026-03-23',
                'nomor_nota' => 'SJ-REJECT-001',
                'registrasi_aset' => true,
                'items' => [
                    [
                        'id_item_pengadaan' => $item->id_item_pengadaan,
                        'jumlah_diterima' => 1,
                        'spesifikasi_diterima' => 'Intel Core i3 8GB RAM',
                        'hasil_verifikasi' => 'tidak_sesuai',
                        'catatan_kekurangan' => 'Spesifikasi prosesor dan RAM tidak sesuai dengan RAB (dikirim Core i3 bukan i7). Barang ditolak.',
                    ],
                ],
            ]);

        $penerimaanReject = PenerimaanAset::where('nomor_nota', 'SJ-REJECT-001')->firstOrFail();
        $response->assertRedirect(route('penerimaan.index'));

        // Tidak ada unit aset didaftarkan untuk barang yang tidak sesuai
        $this->assertEquals(0, Aset::count());

        // Status pengajuan tetap / menjadi diproses
        $this->assertEquals('diproses', $pengajuan->fresh()->status);
    }

    public function test_penerimaan_bertahap_menyelesaikan_pengajuan_ketika_seluruh_barang_terpenuhi(): void
    {
        $operator = $this->akun(PeranNama::OPERATOR);
        $pemohon = $this->akun(PeranNama::PEMOHON);
        $vendor = $this->buatVendor();

        $pengajuan = $this->buatPengadaan($pemohon, 'disetujui_pimpinan', 2);
        $item = $pengajuan->itemPengadaan->first();

        // Pengiriman Tahap 1: 1 unit diterima sesuai, 1 unit belum
        $this->actingAs($operator)
            ->post(route('penerimaan.store'), [
                'id_pengajuan' => $pengajuan->id_pengajuan,
                'id_vendor' => $vendor->id_vendor,
                'metode_perolehan' => 'E-Purchasing Katalog Elektronik',
                'tanggal_terima' => '2026-03-20',
                'nomor_nota' => 'SJ-TAHAP-1',
                'registrasi_aset' => true,
                'items' => [
                    [
                        'id_item_pengadaan' => $item->id_item_pengadaan,
                        'jumlah_diterima' => 1,
                        'spesifikasi_diterima' => 'Intel Core i7',
                        'hasil_verifikasi' => 'sesuai',
                        'catatan_kekurangan' => 'Pengiriman bertahap tahap 1 (1 unit dari 2)',
                    ],
                ],
            ]);

        // Status masih diproses karena baru 1 dari 2
        $this->assertEquals('diproses', $pengajuan->fresh()->status);
        $this->assertEquals(1, Aset::count());

        // Pengiriman Tahap 2: 1 unit sisa diterima sesuai
        $this->actingAs($operator)
            ->post(route('penerimaan.store'), [
                'id_pengajuan' => $pengajuan->id_pengajuan,
                'id_vendor' => $vendor->id_vendor,
                'metode_perolehan' => 'E-Purchasing Katalog Elektronik',
                'tanggal_terima' => '2026-03-25',
                'nomor_nota' => 'SJ-TAHAP-2',
                'registrasi_aset' => true,
                'items' => [
                    [
                        'id_item_pengadaan' => $item->id_item_pengadaan,
                        'jumlah_diterima' => 1,
                        'spesifikasi_diterima' => 'Intel Core i7',
                        'hasil_verifikasi' => 'sesuai',
                        'catatan_kekurangan' => '',
                    ],
                ],
            ]);

        // Status menjadi selesai karena total diterima sesuai sudah 2 dari 2
        $this->assertEquals('selesai', $pengajuan->fresh()->status);
        $this->assertEquals(2, Aset::count());
    }

    public function test_filter_dan_pencarian_riwayat_penerimaan(): void
    {
        $operator = $this->akun(PeranNama::OPERATOR);
        $pemohon = $this->akun(PeranNama::PEMOHON);
        $vendor1 = $this->buatVendor('CV Mitra Solusi');
        $vendor2 = $this->buatVendor('PT Global Perdana');

        $pengajuan = $this->buatPengadaan($pemohon, 'disetujui_pimpinan', 1);
        $item = $pengajuan->itemPengadaan->first();

        // Simpan penerimaan 1
        $this->actingAs($operator)->post(route('penerimaan.store'), [
            'id_pengajuan' => $pengajuan->id_pengajuan,
            'id_vendor' => $vendor1->id_vendor,
            'metode_perolehan' => 'Pengadaan Langsung',
            'tanggal_terima' => '2026-03-20',
            'nomor_nota' => 'NOTA-SOLUSI-001',
            'registrasi_aset' => false,
            'items' => [
                [
                    'id_item_pengadaan' => $item->id_item_pengadaan,
                    'jumlah_diterima' => 1,
                    'spesifikasi_diterima' => 'Spek',
                    'hasil_verifikasi' => 'sesuai',
                    'catatan_kekurangan' => '',
                ],
            ],
        ]);

        // Simpan penerimaan 2
        $pengajuan2 = $this->buatPengadaan($pemohon, 'disetujui_pimpinan', 1);
        $item2 = $pengajuan2->itemPengadaan->first();

        $this->actingAs($operator)->post(route('penerimaan.store'), [
            'id_pengajuan' => $pengajuan2->id_pengajuan,
            'id_vendor' => $vendor2->id_vendor,
            'metode_perolehan' => 'E-Purchasing',
            'tanggal_terima' => '2026-03-21',
            'nomor_nota' => 'NOTA-GLOBAL-002',
            'registrasi_aset' => false,
            'items' => [
                [
                    'id_item_pengadaan' => $item2->id_item_pengadaan,
                    'jumlah_diterima' => 1,
                    'spesifikasi_diterima' => 'Spek',
                    'hasil_verifikasi' => 'kurang',
                    'catatan_kekurangan' => 'Kekurangan unit',
                ],
            ],
        ]);

        // Cari dengan query nota
        $responseQ = $this->actingAs($operator)
            ->get(route('penerimaan.index', ['q' => 'SOLUSI']));
        $responseQ->assertOk();

        // Filter dengan hasil_verifikasi
        $responseHasil = $this->actingAs($operator)
            ->get(route('penerimaan.index', ['hasil_verifikasi' => 'kurang']));
        $responseHasil->assertOk();
    }

    public function test_input_penerimaan_wajib_mencatat_metode_perolehan_manual(): void
    {
        $operator = $this->akun(PeranNama::OPERATOR);
        $pemohon = $this->akun(PeranNama::PEMOHON);
        $vendor = $this->buatVendor();
        $pengajuan = $this->buatPengadaan($pemohon, 'disetujui_pimpinan', 1);
        $item = $pengajuan->itemPengadaan->first();

        $this->actingAs($operator)
            ->post(route('penerimaan.store'), [
                'id_pengajuan' => $pengajuan->id_pengajuan,
                'id_vendor' => $vendor->id_vendor,
                'metode_perolehan' => '', // Kosong -> wajib gagal validasi
                'tanggal_terima' => '2026-03-25',
                'nomor_nota' => 'SJ-NO-METODE',
                'items' => [
                    [
                        'id_item_pengadaan' => $item->id_item_pengadaan,
                        'jumlah_diterima' => 1,
                        'spesifikasi_diterima' => 'Intel Core i7',
                        'hasil_verifikasi' => 'sesuai',
                    ],
                ],
            ])
            ->assertSessionHasErrors(['metode_perolehan']);
    }

    public function test_penerimaan_barang_hibah_langsung_tanpa_pengajuan_dan_bast_pihak_manual_tanpa_vendor(): void
    {
        $operator = $this->akun(PeranNama::OPERATOR);
        $kasiAset = $this->akun(PeranNama::KASI_ASET);
        $ruangan = $this->buatRuangan();
        $pj = $this->akun(PeranNama::PEGAWAI);
        $kategori = KategoriAset::query()->firstOrCreate(
            ['kode_kategori' => 'KAT-LAB'],
            ['nama_kategori' => 'Peralatan Laboratorium', 'masa_manfaat_tahun' => 5]
        );

        // 1. Input barang hibah langsung melalui menu Penerimaan TANPA pengajuan & TANPA vendor
        $this->actingAs($operator)
            ->post(route('penerimaan.store'), [
                'jenis_penerimaan' => 'hibah',
                'metode_perolehan' => 'Hibah Langsung Ikatan Alumni FTI Unand',
                'pemberi_barang' => 'Ikatan Alumni FTI Universitas Andalas',
                'tanggal_terima' => '2026-04-02',
                'nomor_nota' => 'BA-HIBAH-IKA-001',
                'catatan' => 'Hibah langsung perangkat jaringan laboratorium',
                'registrasi_aset' => true,
                'id_ruangan' => $ruangan->id_ruangan,
                'id_pengguna_pj' => $pj->id_pengguna,
                'items' => [
                    [
                        'id_kategori' => $kategori->id_kategori,
                        'nama_barang' => 'Router Mikrotik CCR2004',
                        'merek_tipe' => 'Mikrotik CCR2004-16G-2S+',
                        'harga_satuan' => 9500000,
                        'jumlah_diterima' => 2,
                        'spesifikasi_diterima' => '16x Gigabit Ethernet, 2x 10G SFP+ Cage',
                        'hasil_verifikasi' => 'sesuai',
                    ],
                ],
            ])
            ->assertRedirect();

        $penerimaan = PenerimaanAset::where('nomor_nota', 'BA-HIBAH-IKA-001')->first();
        $this->assertNotNull($penerimaan);
        $this->assertNull($penerimaan->id_pengajuan);
        $this->assertNull($penerimaan->id_vendor);
        $this->assertEquals('hibah', $penerimaan->jenis_penerimaan);
        $this->assertEquals('Hibah Langsung Ikatan Alumni FTI Unand', $penerimaan->metode_perolehan);
        $this->assertEquals('Ikatan Alumni FTI Universitas Andalas', $penerimaan->pemberi_barang);
        $this->assertEquals('menunggu', $penerimaan->status_monitoring_kasi);

        // Pastikan 2 unit aset hibah otomatis terdaftar di Master Aset
        $asetHibah = Aset::where('nama_barang', 'Router Mikrotik CCR2004')->get();
        $this->assertCount(2, $asetHibah);

        // 2. Kasi Aset memonitor & memverifikasi hasil input penerimaan hibah
        $this->actingAs($kasiAset)
            ->get(route('kasi-aset.monitoring-penerimaan'))
            ->assertOk();

        $this->actingAs($kasiAset)
            ->post(route('kasi-aset.monitoring-penerimaan.verifikasi', $penerimaan->id_penerimaan), [
                'status_monitoring_kasi' => 'terverifikasi',
                'catatan_monitoring_kasi' => 'Fisik dan dokumen hibah alumni sudah sesuai.',
            ])
            ->assertRedirect();

        $penerimaan->refresh();
        $this->assertEquals('terverifikasi', $penerimaan->status_monitoring_kasi);
        $this->assertEquals($kasiAset->id_pengguna, $penerimaan->id_kasi_pemeriksa);

        // 3. Buat BAST Hibah tanpa vendor (Pihak Pertama & Pihak Kedua diketik manual) dan unduh PDF
        $this->actingAs($operator)
            ->post(route('bast.store'), [
                'jenis_bast' => 'hibah',
                'id_penerimaan' => $penerimaan->id_penerimaan,
                'tanggal_bast' => '2026-04-02',
                'pihak_pertama' => 'Ketua Ikatan Alumni FTI Unand (Ir. Hendra Pratama)',
                'pihak_kedua' => 'Dekan Fakultas Teknologi Informasi Universitas Andalas',
                'keterangan' => 'Serah terima hibah perangkat laboratorium jaringan tanpa vendor.',
                'items' => [
                    [
                        'id_aset' => $asetHibah->first()->id_aset,
                        'kode_aset' => $asetHibah->first()->kode_aset,
                        'nama_barang' => 'Router Mikrotik CCR2004',
                        'spesifikasi' => '16x Gigabit Ethernet, 2x 10G SFP+',
                        'jumlah' => 2,
                        'satuan' => 'Unit',
                        'kondisi' => 'Baik',
                    ],
                ],
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('berita_acara', [
            'id_penerimaan' => $penerimaan->id_penerimaan,
            'jenis_bast' => 'hibah',
            'pihak_pertama' => 'Ketua Ikatan Alumni FTI Unand (Ir. Hendra Pratama)',
            'pihak_kedua' => 'Dekan Fakultas Teknologi Informasi Universitas Andalas',
        ]);

        $bast = \App\Models\BeritaAcara::where('id_penerimaan', $penerimaan->id_penerimaan)->firstOrFail();

        $pdfResponse = $this->actingAs($operator)->get(route('bast.pdf', $bast->id_bast));
        $pdfResponse->assertOk();
    }

    public function test_unggah_bukti_nota_opsional_khusus_penerimaan_pengadaan_dan_tampil_di_riwayat(): void
    {
        Storage::fake('public');

        $operator = $this->akun(PeranNama::OPERATOR);
        $pemohon = $this->akun(PeranNama::PEMOHON);
        $vendor = $this->buatVendor();
        $pengajuan = $this->buatPengadaan($pemohon, 'disetujui_pimpinan', 1);
        $item = $pengajuan->itemPengadaan->first();

        // 1. Validasi gagal jika format berkas bukan PDF/JPG/PNG
        $berkasSalah = UploadedFile::fake()->create('nota.txt', 100, 'text/plain');
        $this->actingAs($operator)
            ->post(route('penerimaan.store'), [
                'jenis_penerimaan' => 'pengadaan',
                'id_pengajuan' => $pengajuan->id_pengajuan,
                'id_vendor' => $vendor->id_vendor,
                'metode_perolehan' => 'E-Purchasing',
                'tanggal_terima' => '2026-04-10',
                'nomor_nota' => 'SJ-SALAH-001',
                'bukti_nota' => $berkasSalah,
                'items' => [
                    [
                        'id_item_pengadaan' => $item->id_item_pengadaan,
                        'jumlah_diterima' => 1,
                        'spesifikasi_diterima' => 'Core i7',
                        'hasil_verifikasi' => 'sesuai',
                    ],
                ],
            ])
            ->assertSessionHasErrors('bukti_nota');

        // 2. Unggah bukti nota PDF yang valid pada mode Penerimaan Pengadaan
        $berkasNota = UploadedFile::fake()->create('surat_jalan_vendor.pdf', 512, 'application/pdf');
        $this->actingAs($operator)
            ->post(route('penerimaan.store'), [
                'jenis_penerimaan' => 'pengadaan',
                'id_pengajuan' => $pengajuan->id_pengajuan,
                'id_vendor' => $vendor->id_vendor,
                'metode_perolehan' => 'E-Purchasing',
                'tanggal_terima' => '2026-04-10',
                'nomor_nota' => 'SJ-BUKTI-001',
                'bukti_nota' => $berkasNota,
                'items' => [
                    [
                        'id_item_pengadaan' => $item->id_item_pengadaan,
                        'jumlah_diterima' => 1,
                        'spesifikasi_diterima' => 'Core i7',
                        'hasil_verifikasi' => 'sesuai',
                    ],
                ],
            ])
            ->assertRedirect();

        $penerimaan = PenerimaanAset::where('nomor_nota', 'SJ-BUKTI-001')->firstOrFail();
        $dokumen = Dokumen::query()
            ->where('id_pengajuan', $pengajuan->id_pengajuan)
            ->where('nama_file', 'surat_jalan_vendor.pdf')
            ->first();

        $this->assertNotNull($dokumen);
        $this->assertEquals('lainnya', $dokumen->jenis_dokumen);
        $this->assertStringStartsWith("penerimaan/penerimaan-{$penerimaan->id_penerimaan}-", $dokumen->path_file);
        Storage::disk('public')->assertExists($dokumen->path_file);

        // 3. Pastikan bukti nota muncul pada riwayat penerimaan & dapat diakses melalui route dokumen.unduh
        $this->actingAs($operator)
            ->get(route('penerimaan.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Penerimaan/Index')
                ->where('riwayatPenerimaan.data.0.dokumen_bukti.id_dokumen', $dokumen->id_dokumen)
                ->where('riwayatPenerimaan.data.0.dokumen_bukti.nama_file', 'surat_jalan_vendor.pdf')
            );

        $this->actingAs($operator)
            ->get(route('dokumen.unduh', $dokumen->id_dokumen))
            ->assertOk();
    }

    public function test_kepala_kantor_memilih_sebagian_item_pengadaan_dan_item_ditolak_tidak_masuk_penerimaan(): void
    {
        $pemohon = $this->akun(PeranNama::PEMOHON);
        $kepalaKantor = $this->akun(PeranNama::KEPALA_KANTOR);
        $operator = $this->akun(PeranNama::OPERATOR);
        $kategori = KategoriAset::query()->firstOrCreate(
            ['kode_kategori' => 'KOMP'],
            ['nama_kategori' => 'Komputer & Perangkat TI', 'masa_manfaat_tahun' => 5]
        );

        $pengajuan = Pengajuan::create([
            'nomor_pengajuan' => 'PGD-SELEKSI-001',
            'jenis_pengajuan' => 'pengadaan',
            'id_pemohon' => $pemohon->id_pengguna,
            'tanggal_pengajuan' => '2026-04-12',
            'keterangan' => 'Usulan pengadaan laboratorium oleh Kepala Departemen',
            'status' => 'disetujui_wadek2',
        ]);

        $itemDisetujui = ItemPengadaan::create([
            'id_pengajuan' => $pengajuan->id_pengajuan,
            'id_kategori' => $kategori->id_kategori,
            'nama_barang' => 'Server Rack Mount',
            'spesifikasi' => 'Xeon Silver, 64GB RAM',
            'jumlah' => 2,
            'estimasi_anggaran' => 40000000,
        ]);

        $itemDitolak = ItemPengadaan::create([
            'id_pengajuan' => $pengajuan->id_pengajuan,
            'id_kategori' => $kategori->id_kategori,
            'nama_barang' => 'Drone Dokumentasi',
            'spesifikasi' => 'Kamera 4K',
            'jumlah' => 1,
            'estimasi_anggaran' => 15000000,
        ]);

        // Kepala Kantor gagal jika tidak memilih satu pun barang
        $this->actingAs($kepalaKantor)
            ->post(route('kepala-kantor.pengajuan.proses', $pengajuan->id_pengajuan), [
                'keputusan' => 'teruskan_kasi',
                'catatan' => 'Tes tanpa pilihan item',
                'item_disetujui' => [],
            ])
            ->assertSessionHasErrors('item_disetujui');

        // Kepala Kantor hanya menyetujui Server Rack Mount (item 1) dan tidak memilih Drone (item 2)
        $this->actingAs($kepalaKantor)
            ->post(route('kepala-kantor.pengajuan.proses', $pengajuan->id_pengajuan), [
                'keputusan' => 'teruskan_kasi',
                'catatan' => 'Prioritas perangkat inti lab.',
                'item_disetujui' => [$itemDisetujui->id_item_pengadaan],
            ])
            ->assertRedirect(route('kepala-kantor.pengajuan'));

        $this->assertEquals('disetujui', $itemDisetujui->fresh()->status_persetujuan);
        $this->assertEquals('ditolak', $itemDitolak->fresh()->status_persetujuan);

        // Sebelum Kasi Aset menekan "Barang Diterima & Teruskan ke Operator", Operator belum melihat pengadaan di /penerimaan
        $this->actingAs($operator)
            ->get(route('penerimaan.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Penerimaan/Index')
                ->has('daftarPengajuan', 0)
            );

        // Kasi Aset menetapkan vendor & mencatat penerimaan tahap 1 lalu meneruskan ke Operator
        $kasiAset = $this->akun(PeranNama::KASI_ASET);
        $vendorDisposisi = $this->buatVendor('CV Mitra Server FTI');
        $itemDisetujui->update(['id_vendor' => $vendorDisposisi->id_vendor]);
        \App\Models\EvaluasiVendor::query()->create([
            'id_pengajuan' => $pengajuan->id_pengajuan,
            'pengajuan_ids' => [$pengajuan->id_pengajuan],
            'id_vendor_terpilih' => $vendorDisposisi->id_vendor,
            'id_kasi_aset' => $kasiAset->id_pengguna,
            'kandidat_vendor' => [],
            'harga_penawaran_terpilih' => 15000000,
            'lama_garansi' => '1 Tahun',
            'metode_pembayaran' => 'LS',
            'estimasi_hari_pengiriman' => 7,
            'alasan_pemilihan' => 'Sesuai spesifikasi.',
            'status_evaluasi' => 'selesai',
            'tanggal_pemilihan' => now(),
            'waktu_evaluasi_penerimaan' => now(),
        ]);

        $this->actingAs($kasiAset)
            ->post(route('kasi-aset.disposisi.proses', $pengajuan->id_pengajuan), [
                'catatan' => 'Barang Server Rack Mount telah tiba dan diterima Kasi Aset.',
            ])
            ->assertRedirect(route('kasi-aset.disposisi'));

        // Setelah Kasi Aset konfirmasi barang diterima, Operator melihat pengadaan di /penerimaan (hanya item yang disetujui Fakultas)
        $this->actingAs($operator)
            ->get(route('penerimaan.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Penerimaan/Index')
                ->where('daftarPengajuan.0.id_pengajuan', $pengajuan->id_pengajuan)
                ->has('daftarPengajuan.0.item_pengadaan', 1)
                ->where('daftarPengajuan.0.item_pengadaan.0.id_item_pengadaan', $itemDisetujui->id_item_pengadaan)
            );
    }

    public function test_penerimaan_multi_vendor_pada_satu_pengajuan_pengadaan(): void
    {
        $operator = $this->akun(PeranNama::OPERATOR);
        $pemohon = $this->akun(PeranNama::PEMOHON);
        $kategori = KategoriAset::query()->firstOrCreate(
            ['kode_kategori' => 'KOMP'],
            ['nama_kategori' => 'Komputer & Perangkat TI', 'masa_manfaat_tahun' => 5]
        );

        $vendorA = $this->buatVendor('CV Komputer Prima');
        $vendorB = $this->buatVendor('PT Meubel Jaya');

        $pengajuan = Pengajuan::create([
            'nomor_pengajuan' => 'PGD-MULTI-VENDOR-001',
            'jenis_pengajuan' => 'pengadaan',
            'id_pemohon' => $pemohon->id_pengguna,
            'tanggal_pengajuan' => '2026-04-15',
            'keterangan' => 'Pengadaan 10 barang ditangani 2 vendor berbeda',
            'status' => 'disetujui_pimpinan',
        ]);

        $itemLaptop = ItemPengadaan::create([
            'id_pengajuan' => $pengajuan->id_pengajuan,
            'id_kategori' => $kategori->id_kategori,
            'nama_barang' => 'Laptop Lab SI',
            'spesifikasi' => 'Core i7 16GB',
            'foto_barang_path' => 'penerimaan/foto-barang/default-laptop.jpg',
            'jumlah' => 6,
            'estimasi_anggaran' => 90000000,
            'status_persetujuan' => 'disetujui',
        ]);

        $itemMeja = ItemPengadaan::create([
            'id_pengajuan' => $pengajuan->id_pengajuan,
            'id_kategori' => $kategori->id_kategori,
            'nama_barang' => 'Meja Kerja Lab',
            'spesifikasi' => 'Kayu Jati 120x60',
            'foto_barang_path' => 'penerimaan/foto-barang/default-meja.jpg',
            'jumlah' => 4,
            'estimasi_anggaran' => 8000000,
            'status_persetujuan' => 'disetujui',
        ]);

        // Tahap 1: Vendor A hanya mengirim 6 unit Laptop (Meja dikirim 0 / tidak dicentang)
        $resVendorA = $this->actingAs($operator)
            ->post(route('penerimaan.store'), [
                'jenis_penerimaan' => 'pengadaan',
                'id_pengajuan' => $pengajuan->id_pengajuan,
                'id_vendor' => $vendorA->id_vendor,
                'metode_perolehan' => 'E-Purchasing',
                'tanggal_terima' => '2026-04-16',
                'nomor_nota' => 'NOTA-VENDOR-A-01',
                'registrasi_aset' => true,
                'items' => [
                    [
                        'id_item_pengadaan' => $itemLaptop->id_item_pengadaan,
                        'jumlah_diterima' => 6,
                        'spesifikasi_diterima' => 'Core i7 16GB SSD 512GB',
                        'hasil_verifikasi' => 'sesuai',
                    ],
                    [
                        'id_item_pengadaan' => $itemMeja->id_item_pengadaan,
                        'jumlah_diterima' => 0,
                        'spesifikasi_diterima' => '',
                        'hasil_verifikasi' => 'sesuai',
                    ],
                ],
            ]);

        $penerimaanA = PenerimaanAset::where('nomor_nota', 'NOTA-VENDOR-A-01')->firstOrFail();
        $resVendorA->assertRedirect(route('penerimaan.index'));

        // Hanya 1 baris item_penerimaan tercipta untuk Vendor A (Laptop saja), 6 aset laptop teregistrasi, pengajuan masih 'diproses'
        $this->assertEquals(1, $penerimaanA->itemPenerimaan()->count());
        $this->assertEquals(6, Aset::where('nama_barang', 'Laptop Lab SI')->count());
        $this->assertEquals('diproses', $pengajuan->fresh()->status);

        // Tahap 2: Vendor B mengirim 4 unit Meja Kerja Lab -> seluruh kebutuhan 10 unit terpenuhi -> pengajuan 'selesai'
        $resVendorB = $this->actingAs($operator)
            ->post(route('penerimaan.store'), [
                'jenis_penerimaan' => 'pengadaan',
                'id_pengajuan' => $pengajuan->id_pengajuan,
                'id_vendor' => $vendorB->id_vendor,
                'metode_perolehan' => 'Pengadaan Langsung',
                'tanggal_terima' => '2026-04-17',
                'nomor_nota' => 'NOTA-VENDOR-B-02',
                'registrasi_aset' => true,
                'items' => [
                    [
                        'id_item_pengadaan' => $itemLaptop->id_item_pengadaan,
                        'jumlah_diterima' => 0,
                        'spesifikasi_diterima' => '',
                        'hasil_verifikasi' => 'sesuai',
                    ],
                    [
                        'id_item_pengadaan' => $itemMeja->id_item_pengadaan,
                        'jumlah_diterima' => 4,
                        'spesifikasi_diterima' => 'Kayu Jati 120x60',
                        'hasil_verifikasi' => 'sesuai',
                    ],
                ],
            ]);

        $penerimaanB = PenerimaanAset::where('nomor_nota', 'NOTA-VENDOR-B-02')->firstOrFail();
        $resVendorB->assertRedirect(route('penerimaan.index'));

        $this->assertEquals(1, $penerimaanB->itemPenerimaan()->count());
        $this->assertEquals(4, Aset::where('nama_barang', 'Meja Kerja Lab')->count());
        $this->assertEquals('selesai', $pengajuan->fresh()->status);
    }

    public function test_kepala_kantor_mengelompokkan_dan_mendisposisikan_pengadaan_berdasarkan_vendor_yang_sama(): void
    {
        $pemohon = $this->akun(PeranNama::PEMOHON);
        $kepalaKantor = $this->akun(PeranNama::KEPALA_KANTOR);
        $kategori = KategoriAset::query()->firstOrCreate(
            ['kode_kategori' => 'KOMP'],
            ['nama_kategori' => 'Komputer & Perangkat TI', 'masa_manfaat_tahun' => 5]
        );

        $vendorA = $this->buatVendor('CV Sentosa Komputer');
        $vendorB = $this->buatVendor('PT Karya Furnitur');

        $pengajuan1 = Pengajuan::create([
            'nomor_pengajuan' => 'PGD-GRUP-001',
            'jenis_pengajuan' => 'pengadaan',
            'id_pemohon' => $pemohon->id_pengguna,
            'tanggal_pengajuan' => '2026-04-20',
            'keterangan' => 'Usulan pengadaan Departemen SI',
            'status' => 'disetujui_wadek2',
        ]);

        $item1 = ItemPengadaan::create([
            'id_pengajuan' => $pengajuan1->id_pengajuan,
            'id_kategori' => $kategori->id_kategori,
            'nama_barang' => 'PC Lab SI',
            'spesifikasi' => 'Core i7',
            'jumlah' => 5,
            'estimasi_anggaran' => 75000000,
        ]);

        $pengajuan2 = Pengajuan::create([
            'nomor_pengajuan' => 'PGD-GRUP-002',
            'jenis_pengajuan' => 'pengadaan',
            'id_pemohon' => $pemohon->id_pengguna,
            'tanggal_pengajuan' => '2026-04-21',
            'keterangan' => 'Usulan pengadaan Departemen TK',
            'status' => 'disetujui_wadek2',
        ]);

        $item2 = ItemPengadaan::create([
            'id_pengajuan' => $pengajuan2->id_pengajuan,
            'id_kategori' => $kategori->id_kategori,
            'nama_barang' => 'Laptop Lab TK',
            'spesifikasi' => 'Core i7',
            'jumlah' => 3,
            'estimasi_anggaran' => 45000000,
        ]);

        $pengajuan3 = Pengajuan::create([
            'nomor_pengajuan' => 'PGD-GRUP-003',
            'jenis_pengajuan' => 'pengadaan',
            'id_pemohon' => $pemohon->id_pengguna,
            'tanggal_pengajuan' => '2026-04-21',
            'keterangan' => 'Usulan pengadaan Meubel',
            'status' => 'disetujui_wadek2',
        ]);

        $item3 = ItemPengadaan::create([
            'id_pengajuan' => $pengajuan3->id_pengajuan,
            'id_kategori' => $kategori->id_kategori,
            'nama_barang' => 'Lemari Arsip',
            'spesifikasi' => 'Besi 2 pintu',
            'jumlah' => 2,
            'estimasi_anggaran' => 6000000,
        ]);

        // 1. Kepala Kantor menetapkan Vendor A untuk item1 & item2, dan Vendor B untuk item3
        $this->actingAs($kepalaKantor)
            ->post(route('kepala-kantor.pengajuan.tetapkan-vendor'), [
                'item_ids' => [$item1->id_item_pengadaan, $item2->id_item_pengadaan],
                'id_vendor' => $vendorA->id_vendor,
            ])
            ->assertRedirect();

        $this->actingAs($kepalaKantor)
            ->post(route('kepala-kantor.pengajuan.tetapkan-vendor'), [
                'item_ids' => [$item3->id_item_pengadaan],
                'id_vendor' => $vendorB->id_vendor,
            ])
            ->assertRedirect();

        $this->assertEquals($vendorA->id_vendor, $item1->fresh()->id_vendor);
        $this->assertEquals($vendorA->id_vendor, $item2->fresh()->id_vendor);
        $this->assertEquals($vendorB->id_vendor, $item3->fresh()->id_vendor);

        // 2. Filter daftar pengajuan Kepala Kantor berdasarkan Vendor A hanya menampilkan pengajuan1 & pengajuan2
        $this->actingAs($kepalaKantor)
            ->get(route('kepala-kantor.pengajuan', ['vendor' => $vendorA->id_vendor]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Pengajuan/KepalaKantorIndex')
                ->has('daftarPengajuan.data', 2)
            );

        // 3. Disposisi massal grup Vendor A -> pengajuan1 & pengajuan2 diteruskan ke Kasi Aset, pengajuan3 tetap menunggu
        $this->actingAs($kepalaKantor)
            ->post(route('kepala-kantor.pengajuan.disposisi-vendor'), [
                'id_vendor' => $vendorA->id_vendor,
                'pengajuan_ids' => [$pengajuan1->id_pengajuan, $pengajuan2->id_pengajuan],
                'catatan' => 'Gabungkan SPK untuk CV Sentosa Komputer.',
            ])
            ->assertRedirect(route('kepala-kantor.pengajuan'));

        $this->assertEquals('diteruskan_kasi', $pengajuan1->fresh()->status);
        $this->assertEquals('diteruskan_kasi', $pengajuan2->fresh()->status);
        $this->assertEquals('disetujui_wadek2', $pengajuan3->fresh()->status);
    }
}
