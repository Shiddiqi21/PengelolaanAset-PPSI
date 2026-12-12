<?php

namespace Tests\Feature;

use App\Models\EvaluasiVendor;
use App\Models\ItemPengadaan;
use App\Models\KategoriAset;
use App\Models\Pengajuan;
use App\Models\Peran;
use App\Models\RiwayatStatusPengajuan;
use App\Models\Unit;
use App\Models\User;
use App\Models\Vendor;
use App\Support\PeranNama;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class EvaluasiVendorDanFeedbackTest extends TestCase
{
    use RefreshDatabase;

    private function akun(string $namaPeran, ?int $idUnit = null): User
    {
        $peran = Peran::query()->firstOrCreate(['nama_peran' => $namaPeran], ['deskripsi' => $namaPeran]);
        $seq = User::query()->count() + 1;

        $atribut = [
            'id_peran' => $peran->id_peran,
            'username' => str_replace(['-', ' '], '_', strtolower($namaPeran)) . '_ev_' . $seq,
            'nama_lengkap' => ucfirst($namaPeran) . ' Uji ' . $seq,
            'is_aktif' => true,
        ];

        if ($idUnit !== null) {
            $atribut['id_unit'] = $idUnit;
        }

        return User::factory()->create($atribut);
    }

    public function test_kasi_aset_melakukan_evaluasi_vendor_dua_tahap_dalam_satu_rangkaian(): void
    {
        $unitSI = Unit::query()->create(['nama_unit' => 'Sistem Informasi', 'jenis_unit' => 'departemen']);
        $unitTK = Unit::query()->create(['nama_unit' => 'Teknik Komputer', 'jenis_unit' => 'departemen']);

        $kadepSI = $this->akun(PeranNama::PEMOHON, $unitSI->id_unit);
        $kadepTK = $this->akun(PeranNama::PEMOHON, $unitTK->id_unit);
        $kasiAset = $this->akun(PeranNama::KASI_ASET);
        $operator = $this->akun(PeranNama::OPERATOR);

        $kategori = KategoriAset::query()->create([
            'kode_kategori' => 'KOMP-EV',
            'nama_kategori' => 'Perangkat Komputer',
            'masa_manfaat_tahun' => 4,
        ]);

        $vendorA = Vendor::query()->create(['nama_vendor' => 'PT Andalas Tech', 'kontak' => '0811111111', 'alamat' => 'Jl. Sudirman Padang']);
        $vendorB = Vendor::query()->create(['nama_vendor' => 'CV Padang Komputer', 'kontak' => '0822222222', 'alamat' => 'Jl. Khatib Sulaiman Padang']);

        $pengajuan1 = Pengajuan::query()->create([
            'id_pemohon' => $kadepSI->id_pengguna,
            'nomor_pengajuan' => 'PGD-2026-EV01',
            'jenis_pengajuan' => 'pengadaan',
            'tanggal_pengajuan' => now(),
            'keterangan' => "Perihal: Pengadaan Laptop SI\nAlasan & Manfaat: Praktikum",
            'status' => 'diteruskan_kasi',
        ]);
        $item1 = ItemPengadaan::query()->create([
            'id_pengajuan' => $pengajuan1->id_pengajuan,
            'id_kategori' => $kategori->id_kategori,
            'nama_barang' => 'Laptop SI',
            'spesifikasi' => 'Core i7 16GB',
            'jumlah' => 2,
            'estimasi_anggaran' => 30000000,
        ]);

        $pengajuan2 = Pengajuan::query()->create([
            'id_pemohon' => $kadepTK->id_pengguna,
            'nomor_pengajuan' => 'PGD-2026-EV02',
            'jenis_pengajuan' => 'pengadaan',
            'tanggal_pengajuan' => now(),
            'keterangan' => "Perihal: Pengadaan Laptop TK\nAlasan & Manfaat: Riset",
            'status' => 'diteruskan_kasi',
        ]);
        $item2 = ItemPengadaan::query()->create([
            'id_pengajuan' => $pengajuan2->id_pengajuan,
            'id_kategori' => $kategori->id_kategori,
            'nama_barang' => 'Laptop TK',
            'spesifikasi' => 'Core i7 16GB',
            'jumlah' => 1,
            'estimasi_anggaran' => 15000000,
        ]);

        // 1. Kasi Aset membuka halaman Evaluasi Vendor
        $this->actingAs($kasiAset)
            ->get(route('kasi-aset.evaluasi-vendor'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('KasiAset/EvaluasiVendor')
                ->has('pengadaanMenunggu', 2)
            );

        // 2a. Kandidat vendor ganda (vendor_id duplikat) ditolak oleh validasi backend
        $this->actingAs($kasiAset)
            ->post(route('kasi-aset.evaluasi-vendor.pemilihan'), [
                'item_ids' => [$item1->id_item_pengadaan],
                'id_vendor_terpilih' => $vendorA->id_vendor,
                'alasan_pemilihan' => 'Tes duplikat kandidat vendor.',
                'kandidat' => [
                    [
                        'id_vendor' => $vendorA->id_vendor,
                        'harga_penawaran' => 43500000,
                        'lama_garansi' => '3 Tahun',
                        'metode_pembayaran' => 'LS',
                        'estimasi_hari_pengiriman' => 5,
                    ],
                    [
                        'id_vendor' => $vendorA->id_vendor,
                        'harga_penawaran' => 44000000,
                        'lama_garansi' => '2 Tahun',
                        'metode_pembayaran' => 'GU',
                        'estimasi_hari_pengiriman' => 7,
                    ],
                ],
            ])
            ->assertSessionHasErrors('kandidat.1.id_vendor');

        // 2. Tahap 1: Kasi Aset membandingkan 2 kandidat vendor (LS vs GU) untuk item lintas departemen + alasan pemilihan
        $this->actingAs($kasiAset)
            ->post(route('kasi-aset.evaluasi-vendor.pemilihan'), [
                'item_ids' => [$item1->id_item_pengadaan, $item2->id_item_pengadaan],
                'id_vendor_terpilih' => $vendorA->id_vendor,
                'alasan_pemilihan' => 'Harga lebih kompetitif, garansi 3 tahun resmi, mendukung pembayaran LS langsung, dan pengiriman lebih cepat (5 hari).',
                'kandidat' => [
                    [
                        'id_vendor' => $vendorA->id_vendor,
                        'harga_penawaran' => 43500000,
                        'lama_garansi' => '3 Tahun Resmi',
                        'metode_pembayaran' => 'LS',
                        'estimasi_hari_pengiriman' => 5,
                    ],
                    [
                        'id_vendor' => $vendorB->id_vendor,
                        'harga_penawaran' => 45000000,
                        'lama_garansi' => '1 Tahun Toko',
                        'metode_pembayaran' => 'GU',
                        'estimasi_hari_pengiriman' => 10,
                    ],
                ],
            ])
            ->assertRedirect();

        $evaluasi = EvaluasiVendor::query()->firstOrFail();
        $this->assertEquals('pemilihan', $evaluasi->status_evaluasi);
        $this->assertEquals('LS', $evaluasi->metode_pembayaran);
        $this->assertEquals('3 Tahun Resmi', $evaluasi->lama_garansi);
        $this->assertEquals(5, $evaluasi->estimasi_hari_pengiriman);
        $this->assertCount(2, $evaluasi->kandidat_vendor);
        $this->assertEquals($vendorA->id_vendor, $item1->fresh()->id_vendor);
        $this->assertEquals($vendorA->id_vendor, $item2->fresh()->id_vendor);

        // 2b. Item yang sudah punya vendor ditolak jika dikirim ulang lewat form buat evaluasi baru
        $this->actingAs($kasiAset)
            ->post(route('kasi-aset.evaluasi-vendor.pemilihan'), [
                'item_ids' => [$item1->id_item_pengadaan],
                'id_vendor_terpilih' => $vendorB->id_vendor,
                'alasan_pemilihan' => 'Mencoba buat duplikat evaluasi pada item yang sudah ada vendor.',
                'kandidat' => [[
                    'id_vendor' => $vendorB->id_vendor,
                    'harga_penawaran' => 45000000,
                    'lama_garansi' => '1 Tahun',
                    'metode_pembayaran' => 'GU',
                    'estimasi_hari_pengiriman' => 10,
                ]],
            ])
            ->assertSessionHasErrors('item_ids');

        // 2c. Ubah Vendor pada riwayat Tahap 1 memperbarui vendor di item tanpa membuat duplikat riwayat
        $this->actingAs($kasiAset)
            ->put(route('kasi-aset.evaluasi-vendor.pemilihan.update', $evaluasi->id_evaluasi_vendor), [
                'id_vendor_terpilih' => $vendorB->id_vendor,
                'alasan_pemilihan' => 'Vendor B memberikan diskon akhir dan stok siap kirim lebih cepat.',
                'kandidat' => [
                    [
                        'id_vendor' => $vendorA->id_vendor,
                        'harga_penawaran' => 43500000,
                        'lama_garansi' => '3 Tahun Resmi',
                        'metode_pembayaran' => 'LS',
                        'estimasi_hari_pengiriman' => 5,
                    ],
                    [
                        'id_vendor' => $vendorB->id_vendor,
                        'harga_penawaran' => 42000000,
                        'lama_garansi' => '2 Tahun Resmi',
                        'metode_pembayaran' => 'LS',
                        'estimasi_hari_pengiriman' => 3,
                    ],
                ],
            ])
            ->assertRedirect();

        $this->assertEquals(1, EvaluasiVendor::query()->count());
        $this->assertEquals($vendorB->id_vendor, $evaluasi->fresh()->id_vendor_terpilih);
        $this->assertEquals($vendorB->id_vendor, $item1->fresh()->id_vendor);
        $this->assertEquals($vendorB->id_vendor, $item2->fresh()->id_vendor);

        // Kembalikan ke vendorA sebelum lanjut ke Tahap 2
        $this->actingAs($kasiAset)
            ->put(route('kasi-aset.evaluasi-vendor.pemilihan.update', $evaluasi->id_evaluasi_vendor), [
                'id_vendor_terpilih' => $vendorA->id_vendor,
                'alasan_pemilihan' => 'Kembali ke Vendor A karena garansi 3 tahun resmi.',
                'kandidat' => [
                    [
                        'id_vendor' => $vendorA->id_vendor,
                        'harga_penawaran' => 43500000,
                        'lama_garansi' => '3 Tahun Resmi',
                        'metode_pembayaran' => 'LS',
                        'estimasi_hari_pengiriman' => 5,
                    ],
                ],
            ])
            ->assertRedirect();

        // 3. Tahap 2 (dalam rangkaian evaluasi yang sama): Saat barang tiba, Kasi Aset mengisi evaluasi penerimaan & meneruskan ke Operator
        $this->actingAs($kasiAset)
            ->post(route('kasi-aset.evaluasi-vendor.penerimaan', $evaluasi->id_evaluasi_vendor), [
                'tanggal_diterima' => now()->format('Y-m-d'),
                'ketepatan_pengiriman' => 'tepat_waktu',
                'kesesuaian_spesifikasi' => 'sesuai',
                'kelengkapan_dokumen' => 'lengkap',
                'skor_vendor' => 5,
                'catatan_penerimaan' => 'Barang lengkap, segel resmi, datang hari ke-4.',
                'teruskan_ke_operator' => true,
            ])
            ->assertRedirect();

        // Setelah Tahap 2 selesai, Ubah Vendor harus ditolak
        $this->actingAs($kasiAset)
            ->put(route('kasi-aset.evaluasi-vendor.pemilihan.update', $evaluasi->id_evaluasi_vendor), [
                'id_vendor_terpilih' => $vendorB->id_vendor,
                'alasan_pemilihan' => 'Coba ubah setelah tahap 2 selesai.',
                'kandidat' => [[
                    'id_vendor' => $vendorB->id_vendor,
                    'harga_penawaran' => 42000000,
                    'lama_garansi' => '2 Tahun',
                    'metode_pembayaran' => 'LS',
                    'estimasi_hari_pengiriman' => 3,
                ]],
            ])
            ->assertSessionHasErrors('evaluasi');

        $evaluasi->refresh();
        $this->assertEquals('selesai', $evaluasi->status_evaluasi);
        $this->assertEquals(5, $evaluasi->skor_vendor);
        $this->assertEquals('disetujui_pimpinan', $pengajuan1->fresh()->status);
        $this->assertEquals('disetujui_pimpinan', $pengajuan2->fresh()->status);

        // 4. Operator kini melihat kedua pengajuan di /penerimaan dan Kasi melihat performa historis vendor
        $this->actingAs($operator)
            ->get(route('penerimaan.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('daftarPengajuan', 2));

        $this->actingAs($kasiAset)
            ->get(route('kasi-aset.evaluasi-vendor'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('performaVendor.0.id_vendor', $vendorA->id_vendor)
                ->where('performaVendor.0.rata_skor', 5)
            );
    }

    public function test_pengusul_wajib_isi_feedback_pengadaan_selesai_sebelum_mengajukan_lagi(): void
    {
        Storage::fake('public');

        $unit = Unit::query()->create(['nama_unit' => 'Informatika', 'jenis_unit' => 'departemen']);
        $kadep = $this->akun(PeranNama::PEMOHON, $unit->id_unit);
        $pegawai = $this->akun(PeranNama::PEGAWAI, $unit->id_unit);

        $kategori = KategoriAset::query()->create([
            'kode_kategori' => 'KOMP-FB',
            'nama_kategori' => 'Perangkat TI',
            'masa_manfaat_tahun' => 4,
        ]);

        // Pengadaan lama yang sudah selesai (diusulkan awal oleh Pegawai, lalu diajukan resmi oleh Kadep)
        $pengadaanSelesai = Pengajuan::query()->create([
            'id_pemohon' => $kadep->id_pengguna,
            'nomor_pengajuan' => 'PGD-2026-FB01',
            'jenis_pengajuan' => 'pengadaan',
            'tanggal_pengajuan' => now()->subDays(10),
            'keterangan' => "Perihal: Pengadaan Monitor Lab\nAlasan & Manfaat: Praktikum",
            'status' => 'selesai',
        ]);

        RiwayatStatusPengajuan::query()->create([
            'id_pengajuan' => $pengadaanSelesai->id_pengajuan,
            'id_pengguna' => $pegawai->id_pengguna,
            'status_baru' => 'draft',
            'catatan' => 'Usulan awal dari Pegawai.',
            'waktu' => now()->subDays(10),
        ]);

        // 1. Kadep mencoba membuka form pengadaan baru -> otomatis diarahkan ke halaman feedback
        $this->actingAs($kadep)
            ->get(route('pemohon.pengadaan'))
            ->assertRedirect(route('feedback-pengadaan.index'));

        // 2. Pegawai mencoba mengirim usulan pengadaan baru -> otomatis diarahkan ke halaman feedback
        $this->actingAs($pegawai)
            ->post(route('pegawai.usulan.pengadaan.store'), [
                'perihal' => 'Usulan Baru Sebelum Feedback',
                'alasan' => 'Butuh perangkat tambahan.',
                'items' => [[
                    'id_kategori' => $kategori->id_kategori,
                    'nama_barang' => 'Keyboard Mekanik',
                    'spesifikasi' => 'USB',
                    'foto_barang' => UploadedFile::fake()->create('kb.jpg', 50, 'image/jpeg'),
                    'jumlah' => 1,
                    'harga_satuan' => 500000,
                ]],
                'lampiran' => [UploadedFile::fake()->create('surat.pdf', 100, 'application/pdf')],
            ])
            ->assertRedirect(route('feedback-pengadaan.index'));

        // 3. Kadep mengisi feedback di halaman feedback
        $this->actingAs($kadep)
            ->post(route('feedback-pengadaan.store', $pengadaanSelesai->id_pengajuan), [
                'rating_kesesuaian' => 5,
                'rating_kualitas' => 5,
                'rating_kecepatan' => 4,
                'barang_berfungsi_baik' => true,
                'komentar' => 'Monitor sudah diterima dengan baik, sesuai spesifikasi, dan berfungsi normal.',
            ])
            ->assertRedirect(route('feedback-pengadaan.index'));

        // 4. Setelah isi feedback, Kadep kini bebas membuka halaman pengadaan baru
        $this->actingAs($kadep)
            ->get(route('pemohon.pengadaan'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Pengadaan/Create'));

        // 5. Pegawai juga mengisi feedback -> setelah itu bisa mengirim usulan pengadaan berikutnya
        $this->actingAs($pegawai)
            ->post(route('feedback-pengadaan.store', $pengadaanSelesai->id_pengajuan), [
                'rating_kesesuaian' => 5,
                'rating_kualitas' => 4,
                'rating_kecepatan' => 5,
                'barang_berfungsi_baik' => true,
                'komentar' => 'Barang diterima sesuai kebutuhan pengajaran.',
            ])
            ->assertRedirect(route('feedback-pengadaan.index'));

        $this->actingAs($pegawai)
            ->post(route('pegawai.usulan.pengadaan.store'), [
                'perihal' => 'Usulan Baru Setelah Feedback',
                'alasan' => 'Butuh perangkat tambahan.',
                'items' => [[
                    'id_kategori' => $kategori->id_kategori,
                    'nama_barang' => 'Keyboard Mekanik',
                    'spesifikasi' => 'USB',
                    'foto_barang' => UploadedFile::fake()->create('kb.jpg', 50, 'image/jpeg'),
                    'jumlah' => 1,
                    'harga_satuan' => 500000,
                ]],
                'lampiran' => [UploadedFile::fake()->create('surat.pdf', 100, 'application/pdf')],
            ])
            ->assertRedirect(route('pegawai.riwayat-pengajuan'));
    }
}
