<?php

namespace Tests\Feature;

use App\Support\PeranNama;
use App\Models\EvaluasiVendor;
use App\Models\Gedung;
use App\Models\ItemPengadaan;
use App\Models\ItemPenerimaan;
use App\Models\KategoriAset;
use App\Models\PenerimaanAset;
use App\Models\Pengajuan;
use App\Models\Peran;
use App\Models\Ruangan;
use App\Models\SubUnit;
use App\Models\Unit;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class RevisiSembilanTemuanUatTest extends TestCase
{
    use RefreshDatabase;

    private function buatAkun(string $peranNama, ?Unit $unit = null): User
    {
        $peran = Peran::query()->firstOrCreate(
            ['nama_peran' => $peranNama],
            ['deskripsi' => $peranNama]
        );

        $unit ??= Unit::query()->firstOrCreate(
            ['nama_unit' => 'Departemen Teknik Komputer'],
            ['kode_unit' => 'TK', 'jenis_unit' => 'departemen']
        );

        $uid = uniqid();

        return User::query()->create([
            'id_peran' => $peran->id_peran,
            'id_unit' => $unit->id_unit,
            'nama_lengkap' => 'Uji ' . $peranNama,
            'nip' => (string) rand(100000000000000000, 999999999999999999),
            'username' => 'uji_' . $uid,
            'email' => 'uji_' . $uid . '@fti.unand.ac.id',
            'password_hash' => Hash::make('Password123!'),
            'is_aktif' => true,
        ]);
    }

    public function test_01_surat_pengajuan_hanya_menerima_pdf_atau_word(): void
    {
        Storage::fake('public');
        $pemohon = $this->buatAkun(PeranNama::PEMOHON);
        $kategori = KategoriAset::query()->create([
            'kode_kategori' => 'KOMP-PDF',
            'nama_kategori' => 'Komputer',
            'masa_manfaat_tahun' => 4,
        ]);

        // Unggah JPG sebagai surat pengajuan harus ditolak
        $this->actingAs($pemohon)
            ->post(route('pemohon.pengadaan.store'), [
                'aksi' => 'diajukan',
                'perihal' => 'Pengadaan PC Lab',
                'alasan' => 'Praktikum',
                'items' => [[
                    'id_kategori' => $kategori->id_kategori,
                    'nama_barang' => 'PC Lab',
                    'spesifikasi' => 'Core i7',
                    'jumlah' => 1,
                    'harga_satuan' => 10000000,
                    'foto_barang' => UploadedFile::fake()->create('barang.jpg', 100, 'image/jpeg'),
                ]],
                'lampiran' => [
                    UploadedFile::fake()->create('surat.jpg', 100, 'image/jpeg'),
                ],
            ])
            ->assertSessionHasErrors('lampiran.0');

        // Unggah PDF harus diterima
        $this->actingAs($pemohon)
            ->post(route('pemohon.pengadaan.store'), [
                'aksi' => 'diajukan',
                'perihal' => 'Pengadaan PC Lab PDF',
                'alasan' => 'Praktikum',
                'items' => [[
                    'id_kategori' => $kategori->id_kategori,
                    'nama_barang' => 'PC Lab',
                    'spesifikasi' => 'Core i7',
                    'jumlah' => 1,
                    'harga_satuan' => 10000000,
                    'foto_barang' => UploadedFile::fake()->create('barang.jpg', 100, 'image/jpeg'),
                ]],
                'lampiran' => [
                    UploadedFile::fake()->create('surat.pdf', 100, 'application/pdf'),
                ],
            ])
            ->assertSessionHasNoErrors();
    }

    public function test_02_validasi_keputusan_wadek2_tiga_opsi(): void
    {
        $pemohon = $this->buatAkun(PeranNama::PEMOHON);
        $wadek2 = $this->buatAkun(PeranNama::PIMPINAN_2);
        $kategori = KategoriAset::query()->create([
            'kode_kategori' => 'WD2-VAL',
            'nama_kategori' => 'Elektronik',
            'masa_manfaat_tahun' => 4,
        ]);

        $pengajuan = Pengajuan::query()->create([
            'id_pemohon' => $pemohon->id_pengguna,
            'nomor_pengajuan' => 'PGD-WD2-VAL-01',
            'jenis_pengajuan' => 'pengadaan',
            'tanggal_pengajuan' => now(),
            'keterangan' => 'Perihal: Uji Validasi Wadek 2',
            'status' => 'disetujui_dekan',
        ]);

        $item1 = ItemPengadaan::query()->create([
            'id_pengajuan' => $pengajuan->id_pengajuan,
            'id_kategori' => $kategori->id_kategori,
            'nama_barang' => 'Laptop A',
            'spesifikasi' => '16GB',
            'jumlah' => 2,
            'estimasi_anggaran' => 20000000,
        ]);

        $item2 = ItemPengadaan::query()->create([
            'id_pengajuan' => $pengajuan->id_pengajuan,
            'id_kategori' => $kategori->id_kategori,
            'nama_barang' => 'Printer B',
            'spesifikasi' => 'Laser',
            'jumlah' => 1,
            'estimasi_anggaran' => 5000000,
        ]);

        // Setujui Sebagian tanpa memilih item apa pun -> ditolak validasi
        $this->actingAs($wadek2)
            ->post(route('pimpinan.persetujuan.proses', $pengajuan->id_pengajuan), [
                'keputusan' => 'sebagian_disetujui',
                'item_disetujui' => [],
                'item_jumlah_disetujui' => [
                    $item1->id_item_pengadaan => 0,
                    $item2->id_item_pengadaan => 0,
                ],
            ])
            ->assertSessionHasErrors('item_disetujui');

        // Tolak tanpa catatan -> ditolak validasi
        $this->actingAs($wadek2)
            ->post(route('pimpinan.persetujuan.proses', $pengajuan->id_pengajuan), [
                'keputusan' => 'tolak',
                'catatan' => '',
            ])
            ->assertSessionHasErrors('catatan');

        // Setujui Sebagian dengan memilih 1 unit item1 saja -> sukses
        $this->actingAs($wadek2)
            ->post(route('pimpinan.persetujuan.proses', $pengajuan->id_pengajuan), [
                'keputusan' => 'sebagian_disetujui',
                'catatan' => 'Disetujui sebagian sesuai pagu.',
                'item_disetujui' => [$item1->id_item_pengadaan],
                'item_jumlah_disetujui' => [
                    $item1->id_item_pengadaan => 1,
                    $item2->id_item_pengadaan => 0,
                ],
            ])
            ->assertRedirect(route('pimpinan.persetujuan'));

        $this->assertEquals('disetujui_wadek2', $pengajuan->fresh()->status);
        $this->assertEquals('disetujui', $item1->fresh()->status_persetujuan);
        $this->assertEquals(1, $item1->fresh()->jumlah);
        $this->assertEquals('ditolak', $item2->fresh()->status_persetujuan);
    }

    public function test_03_dan_04_blokir_disposisi_tanpa_vendor_dan_bug_lintas_departemen(): void
    {
        $kasiAset = $this->buatAkun(PeranNama::KASI_ASET);
        $unitA = Unit::query()->create(['nama_unit' => 'Departemen A', 'kode_unit' => 'DA', 'jenis_unit' => 'departemen']);
        $unitB = Unit::query()->create(['nama_unit' => 'Departemen B', 'kode_unit' => 'DB', 'jenis_unit' => 'departemen']);
        $pemohonA = $this->buatAkun(PeranNama::PEMOHON, $unitA);
        $pemohonB = $this->buatAkun(PeranNama::PEMOHON, $unitB);

        $kategori = KategoriAset::query()->create([
            'kode_kategori' => 'LINTAS-01',
            'nama_kategori' => 'Perangkat Lab',
            'masa_manfaat_tahun' => 4,
        ]);

        $vendor = Vendor::query()->create([
            'nama_vendor' => 'PT Mitra Satu',
            'kontak' => '081111111',
            'alamat' => 'Padang',
        ]);

        $pgdA = Pengajuan::query()->create([
            'id_pemohon' => $pemohonA->id_pengguna,
            'nomor_pengajuan' => 'PGD-DEPT-A',
            'jenis_pengajuan' => 'pengadaan',
            'tanggal_pengajuan' => now(),
            'keterangan' => 'Perihal: Pengadaan Dept A',
            'status' => 'diteruskan_kasi',
        ]);

        $pgdB = Pengajuan::query()->create([
            'id_pemohon' => $pemohonB->id_pengguna,
            'nomor_pengajuan' => 'PGD-DEPT-B',
            'jenis_pengajuan' => 'pengadaan',
            'tanggal_pengajuan' => now(),
            'keterangan' => 'Perihal: Pengadaan Dept B',
            'status' => 'diteruskan_kasi',
        ]);

        $itemA1 = ItemPengadaan::query()->create([
            'id_pengajuan' => $pgdA->id_pengajuan,
            'id_kategori' => $kategori->id_kategori,
            'nama_barang' => 'Barang A1',
            'spesifikasi' => 'Spec A1',
            'jumlah' => 1,
            'estimasi_anggaran' => 1000000,
        ]);
        $itemA2 = ItemPengadaan::query()->create([
            'id_pengajuan' => $pgdA->id_pengajuan,
            'id_kategori' => $kategori->id_kategori,
            'nama_barang' => 'Barang A2',
            'spesifikasi' => 'Spec A2',
            'jumlah' => 1,
            'estimasi_anggaran' => 1000000,
        ]);

        $itemB1 = ItemPengadaan::query()->create([
            'id_pengajuan' => $pgdB->id_pengajuan,
            'id_kategori' => $kategori->id_kategori,
            'nama_barang' => 'Barang B1',
            'spesifikasi' => 'Spec B1',
            'jumlah' => 1,
            'estimasi_anggaran' => 1000000,
        ]);
        $itemB2 = ItemPengadaan::query()->create([
            'id_pengajuan' => $pgdB->id_pengajuan,
            'id_kategori' => $kategori->id_kategori,
            'nama_barang' => 'Barang B2',
            'spesifikasi' => 'Spec B2',
            'jumlah' => 1,
            'estimasi_anggaran' => 1000000,
        ]);

        // #3: Blokir Teruskan ke Operator bila belum ada vendor
        $this->actingAs($kasiAset)
            ->post(route('kasi-aset.disposisi.proses', $pgdA->id_pengajuan))
            ->assertSessionHasErrors('disposisi');

        // #4: Tetapkan vendor HANYA untuk itemA1 dan itemB1 (lintas departemen)
        $this->actingAs($kasiAset)
            ->post(route('kasi-aset.evaluasi-vendor.pemilihan'), [
                'id_vendor_terpilih' => $vendor->id_vendor,
                'item_ids' => [$itemA1->id_item_pengadaan, $itemB1->id_item_pengadaan],
                'alasan_pemilihan' => 'Harga terbaik dan garansi resmi',
                'kandidat' => [[
                    'id_vendor' => $vendor->id_vendor,
                    'harga_penawaran' => 2000000,
                    'lama_garansi' => '1 Tahun',
                    'metode_pembayaran' => 'LS',
                    'estimasi_hari_pengiriman' => 5,
                ]],
            ])
            ->assertSessionHasNoErrors();

        $this->assertEquals($vendor->id_vendor, $itemA1->fresh()->id_vendor);
        $this->assertEquals($vendor->id_vendor, $itemB1->fresh()->id_vendor);
        $this->assertNull($itemA2->fresh()->id_vendor);
        $this->assertNull($itemB2->fresh()->id_vendor);

        // Kedua pengajuan masih harus tetap muncul di daftar tunggu pemilihan vendor Kasi Aset
        $this->actingAs($kasiAset)
            ->get(route('kasi-aset.evaluasi-vendor'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('pengadaanMenunggu', 2)
                ->where('daftarEvaluasi.0.semua_item_bervendor', false)
            );

        // Tahap 2: Mencoba meneruskan ke Operator saat masih ada item belum punya vendor -> DITOLAK tegas
        $evaluasiLintas = EvaluasiVendor::query()->firstOrFail();
        $this->actingAs($kasiAset)
            ->post(route('kasi-aset.evaluasi-vendor.penerimaan', $evaluasiLintas->id_evaluasi_vendor), [
                'tanggal_diterima' => now()->toDateString(),
                'ketepatan_pengiriman' => 'tepat_waktu',
                'kesesuaian_spesifikasi' => 'sesuai',
                'kelengkapan_dokumen' => 'lengkap',
                'skor_vendor' => 5,
                'teruskan_ke_operator' => true,
            ])
            ->assertSessionHasErrors('teruskan_ke_operator');

        // Status pengajuan tetap diteruskan_kasi (tidak diteruskan ke Operator)
        $this->assertEquals('diteruskan_kasi', $pgdA->fresh()->status);
        $this->assertEquals('diteruskan_kasi', $pgdB->fresh()->status);

        // Catat penerimaan per item ditolak bila masih ada item tanpa vendor pada pengajuan tersebut
        $this->actingAs($kasiAset)
            ->post(route('kasi-aset.disposisi.item.terima', $itemA1->id_item_pengadaan))
            ->assertSessionHasErrors('disposisi');

        // Setelah semua item pada pgdA punya vendor -> Kasi Aset catat penerimaan beserta Nota PDF & teruskan itemA1 saja ke Operator
        Storage::fake('public');
        $itemA2->update(['id_vendor' => $vendor->id_vendor]);
        $this->actingAs($kasiAset)
            ->post(route('kasi-aset.disposisi.item.terima', $itemA1->id_item_pengadaan), [
                'tanggal_diterima_kasi' => now()->toDateString(),
                'ketepatan_pengiriman' => 'tepat_waktu',
                'kesesuaian_spesifikasi' => 'sesuai',
                'kelengkapan_dokumen' => 'lengkap',
                'skor_vendor' => 5,
                'nota_pembelian' => UploadedFile::fake()->create('nota-vendor.pdf', 120, 'application/pdf'),
            ])
            ->assertSessionHasNoErrors();

        $this->assertNotNull($itemA1->fresh()->nota_path);
        $this->assertStringStartsWith('nota-penerimaan/', $itemA1->fresh()->nota_path);

        $this->actingAs($kasiAset)
            ->post(route('kasi-aset.disposisi.item.teruskan', $itemA1->id_item_pengadaan))
            ->assertSessionHasNoErrors();

        // Proteksi duplikat: item yang sudah diteruskan ke Operator tidak bisa diteruskan ulang
        $this->actingAs($kasiAset)
            ->post(route('kasi-aset.disposisi.item.teruskan', $itemA1->id_item_pengadaan))
            ->assertSessionHasErrors('disposisi');

        // Operator langsung melihat itemA1 di halaman penerimaan, sedangkan itemA2 belum masuk ke Operator
        $operator = $this->buatAkun(PeranNama::OPERATOR);
        $this->actingAs($operator)
            ->get(route('penerimaan.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('daftarPengajuan', 1)
                ->where('daftarPengajuan.0.id_pengajuan', $pgdA->id_pengajuan)
                ->has('daftarPengajuan.0.item_pengadaan', 1)
                ->where('daftarPengajuan.0.item_pengadaan.0.id_item_pengadaan', $itemA1->id_item_pengadaan)
            );
    }

    public function test_05_06_07_08_09_operator_vendor_blocked_draft_foto_dan_monitoring_kasi(): void
    {
        Storage::fake('public');
        $operator = $this->buatAkun(PeranNama::OPERATOR);
        $kasiAset = $this->buatAkun(PeranNama::KASI_ASET);
        $pemohon = $this->buatAkun(PeranNama::PEMOHON);

        $vendor = Vendor::query()->create([
            'nama_vendor' => 'CV Vendor Khusus Kasi',
            'kontak' => '082222222',
            'alamat' => 'Padang',
        ]);

        // #6: Operator dilarang mengakses endpoint CRUD vendor maupun tambah vendor cepat
        $this->actingAs($operator)
            ->post(route('referensi.vendor.store'), [
                'nama_vendor' => 'Vendor Ilegal',
                'kontak' => '0812',
                'alamat' => 'Padang',
            ])
            ->assertForbidden();

        $this->actingAs($operator)
            ->post(route('referensi.vendor.cepat'), [
                'nama_vendor' => 'Vendor Cepat Ilegal',
            ])
            ->assertForbidden();

        // Kasi Aset tetap bisa menambah vendor cepat
        $this->actingAs($kasiAset)
            ->post(route('referensi.vendor.cepat'), [
                'nama_vendor' => 'Vendor Resmi Kasi',
                'kontak' => '08123',
                'alamat' => 'Padang',
            ])
            ->assertCreated();

        $kategori = KategoriAset::query()->create([
            'kode_kategori' => 'OP-PNS',
            'nama_kategori' => 'Komputer',
            'masa_manfaat_tahun' => 4,
        ]);

        $gedung = Gedung::query()->create(['kode_gedung' => 'GD-FTI', 'nama_gedung' => 'Gedung FTI']);
        $unit = Unit::query()->first();
        $subUnit = SubUnit::query()->create([
            'id_unit' => $unit->id_unit,
            'nama_sub_unit' => 'Lab Jaringan',
            'jenis_sub_unit' => 'lab',
        ]);
        $ruangan = Ruangan::query()->create([
            'id_gedung' => $gedung->id_gedung,
            'id_unit' => $unit->id_unit,
            'id_sub_unit' => $subUnit->id_sub_unit,
            'nomor_ruangan' => 'R-101',
            'nama_ruangan' => 'Ruang Lab Jaringan',
            'lantai' => 1,
        ]);

        $pengajuan = Pengajuan::query()->create([
            'id_pemohon' => $pemohon->id_pengguna,
            'nomor_pengajuan' => 'PGD-OP-DRAFT-01',
            'jenis_pengajuan' => 'pengadaan',
            'tanggal_pengajuan' => now(),
            'keterangan' => 'Perihal: Pengadaan Router Lab',
            'status' => 'disetujui_pimpinan',
        ]);

        $item = ItemPengadaan::query()->create([
            'id_pengajuan' => $pengajuan->id_pengajuan,
            'id_kategori' => $kategori->id_kategori,
            'id_vendor' => $vendor->id_vendor,
            'nama_barang' => 'Router Mikrotik',
            'spesifikasi' => 'RB4011',
            'jumlah' => 2,
            'estimasi_anggaran' => 6000000,
        ]);

        // #7: Submit TANPA bukti foto barang -> ditolak validasi
        $this->actingAs($operator)
            ->post(route('penerimaan.store'), [
                'jenis_penerimaan' => 'pengadaan',
                'id_pengajuan' => $pengajuan->id_pengajuan,
                'metode_perolehan' => 'Pengadaan Langsung',
                'tanggal_terima' => now()->toDateString(),
                'items' => [[
                    'id_item_pengadaan' => $item->id_item_pengadaan,
                    'jumlah_diterima' => 2,
                    'hasil_verifikasi' => 'sesuai',
                    'kesesuaian_jumlah' => 'sesuai',
                    'kesesuaian_spesifikasi' => 'sesuai',
                    'kondisi_fisik' => 'baik',
                    'status_fungsi' => 'berfungsi',
                ]],
            ])
            ->assertSessionHasErrors('items.0.foto_barang');

        // #5, #7: Submit langsung ke Kasi Aset DENGAN bukti foto barang, TANPA nomor_nota/id_vendor manual -> sukses & foto tersimpan di item_pengadaan.foto_barang_path
        $this->actingAs($operator)
            ->post(route('penerimaan.store'), [
                'jenis_penerimaan' => 'pengadaan',
                'id_pengajuan' => $pengajuan->id_pengajuan,
                'metode_perolehan' => 'Pengadaan Langsung',
                'tanggal_terima' => now()->toDateString(),
                'catatan' => 'Semua unit lengkap dan berfungsi normal',
                'id_ruangan' => $ruangan->id_ruangan,
                'id_pengguna_pj' => $pemohon->id_pengguna,
                'items' => [[
                    'id_item_pengadaan' => $item->id_item_pengadaan,
                    'jumlah_diterima' => 2,
                    'hasil_verifikasi' => 'sesuai',
                    'kesesuaian_jumlah' => 'sesuai',
                    'kesesuaian_spesifikasi' => 'sesuai',
                    'kondisi_fisik' => 'baik',
                    'status_fungsi' => 'berfungsi',
                    'foto_barang' => UploadedFile::fake()->create('router.jpg', 120, 'image/jpeg'),
                ]],
            ])
            ->assertRedirect(route('penerimaan.index'));

        $this->assertNotNull($item->fresh()->foto_barang_path);
        $penerimaanFinal = PenerimaanAset::query()->where('id_pengajuan', $pengajuan->id_pengajuan)->firstOrFail();
        $this->assertFalse($penerimaanFinal->is_draft);
        $this->assertEquals('menunggu', $penerimaanFinal->status_monitoring_kasi);
        $this->assertEquals($vendor->id_vendor, $penerimaanFinal->id_vendor);

        // #9: Monitoring Kasi Aset menampilkan 4 indikator, penempatan tujuan, dan foto_url
        $this->actingAs($kasiAset)
            ->get(route('kasi-aset.monitoring-penerimaan'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('KasiAset/MonitoringPenerimaan')
                ->has('daftarPenerimaan.data', 1)
                ->where('daftarPenerimaan.data.0.ruangan_tujuan.id_ruangan', $ruangan->id_ruangan)
                ->where('daftarPenerimaan.data.0.item_penerimaan.0.kesesuaian_jumlah', 'sesuai')
                ->where('daftarPenerimaan.data.0.item_penerimaan.0.kondisi_fisik', 'baik')
                ->where('daftarPenerimaan.data.0.item_penerimaan.0.status_fungsi', 'berfungsi')
                ->whereNot('daftarPenerimaan.data.0.item_penerimaan.0.foto_url', null)
            );
    }
}
