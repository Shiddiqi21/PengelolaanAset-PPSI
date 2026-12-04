<?php

namespace Tests\Feature;

use App\Models\Aset;
use App\Models\Dokumen;
use App\Models\Gedung;
use App\Models\ItemPengadaan;
use App\Models\ItemPenghapusan;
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
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class Tahap3FiturTest extends TestCase
{
    use RefreshDatabase;

    private function akun(string $namaPeran, array $atribut = []): User
    {
        $peran = Peran::query()->firstOrCreate(['nama_peran' => $namaPeran], ['deskripsi' => $namaPeran]);

        return User::factory()->create(['id_peran' => $peran->id_peran, ...$atribut]);
    }

    private function buatKategori(string $kode = 'KAT-T3', string $nama = 'Peralatan Lab'): KategoriAset
    {
        return KategoriAset::query()->firstOrCreate(
            ['kode_kategori' => $kode],
            ['nama_kategori' => $nama, 'masa_manfaat_tahun' => 4]
        );
    }

    private function buatRuangan(?Unit $unit = null): Ruangan
    {
        $gedung = Gedung::query()->firstOrCreate(['nama_gedung' => 'Gedung FTI'], ['kode_gedung' => 'FTI-A']);
        $unit = $unit ?? Unit::query()->firstOrCreate(['nama_unit' => 'Departemen SI'], ['jenis_unit' => 'departemen']);
        $subUnit = SubUnit::query()->firstOrCreate(
            ['id_unit' => $unit->id_unit, 'nama_sub_unit' => 'Lab SI'],
            ['jenis_sub_unit' => 'lab']
        );

        return Ruangan::query()->create([
            'id_gedung' => $gedung->id_gedung,
            'id_unit' => $unit->id_unit,
            'id_sub_unit' => $subUnit->id_sub_unit,
            'nomor_ruangan' => 'R-' . rand(100, 999),
            'nama_ruangan' => 'Ruang Lab Tahap 3',
            'lantai' => 2,
        ]);
    }

    private function buatPengajuanPenghapusanSiap(User $pemohon, Ruangan $ruangan, string $nomor): array
    {
        $kategori = $this->buatKategori();
        $aset = Aset::query()->create([
            'id_kategori' => $kategori->id_kategori,
            'kode_aset' => 'FTI-2020-' . rand(1000, 9999),
            'nama_barang' => 'Komputer Lama ' . $nomor,
            'tahun_perolehan' => 2020,
            'harga_perolehan' => 9500000,
            'kondisi' => 'rusak_berat',
            'status_aset' => 'aktif',
        ]);

        PenempatanAset::query()->create([
            'id_aset' => $aset->id_aset,
            'id_ruangan' => $ruangan->id_ruangan,
            'id_pengguna_pj' => $pemohon->id_pengguna,
            'tanggal_mulai' => now()->subYears(2),
            'tanggal_selesai' => null,
        ]);

        $pengajuan = Pengajuan::query()->create([
            'id_pemohon' => $pemohon->id_pengguna,
            'nomor_pengajuan' => $nomor,
            'jenis_pengajuan' => 'penghapusan',
            'status' => 'disetujui_kasi_aset',
            'keterangan' => "Perihal: Pengembalian {$nomor}\nDasar Usulan: Rusak berat\nAlasan & Penjelasan Kondisi: Tidak layak pakai",
            'tanggal_pengajuan' => now(),
        ]);

        $item = ItemPenghapusan::query()->create([
            'id_pengajuan' => $pengajuan->id_pengajuan,
            'id_aset' => $aset->id_aset,
        ]);

        return [$pengajuan, $aset, $item];
    }

    public function test_tindak_lanjut_fakultas_dilelang_diperbaiki_dan_disimpan_gudang_serta_cetak_pdf_pengembalian(): void
    {
        $unit = Unit::query()->create(['nama_unit' => 'Departemen Informatika', 'jenis_unit' => 'departemen']);
        $pemohon = $this->akun(PeranNama::PEMOHON, ['id_unit' => $unit->id_unit]);
        $operator = $this->akun(PeranNama::OPERATOR);
        $pegawaiLain = $this->akun(PeranNama::PEGAWAI);
        $ruangan = $this->buatRuangan($unit);

        // 1. Tindak Lanjut: DILELANG (tanpa alur penaksiran Rektorat, cukup harga_lelang)
        [$pgLelang, $asetLelang] = $this->buatPengajuanPenghapusanSiap($pemohon, $ruangan, 'HPS-2026-3001');
        $this->actingAs($operator)->post(route('penghapusan.proses', $pgLelang->id_pengajuan), [
            'tindak_lanjut_fakultas' => ItemPenghapusan::TINDAK_LANJUT_DILELANG,
            'tanggal_penghapusan' => '2026-12-03',
            'harga_lelang' => 1750000,
            'catatan_tindak_lanjut' => 'Dilelang sebagai aset tidak terpakai.',
        ])->assertRedirect(route('penghapusan.index'));

        $asetLelang->refresh();
        $itemLelang = ItemPenghapusan::where('id_pengajuan', $pgLelang->id_pengajuan)->first();
        $this->assertEquals('dihapus', $asetLelang->status_aset);
        $this->assertEquals('dilelang', $itemLelang->tindak_lanjut_fakultas);
        $this->assertEquals(1750000, (int) $itemLelang->harga_lelang);

        // Cetak PDF Surat Pengembalian Barang oleh Pemohon & Operator berhasil, Pegawai lain 403
        $pdfRes = $this->actingAs($pemohon)->get(route('pengajuan.surat-pengembalian', $pgLelang->id_pengajuan));
        $pdfRes->assertOk();
        $this->assertStringContainsString('application/pdf', $pdfRes->headers->get('Content-Type'));
        $this->actingAs($pegawaiLain)->get(route('pengajuan.surat-pengembalian', $pgLelang->id_pengajuan))->assertForbidden();

        // 2. Tindak Lanjut: DIPERBAIKI
        [$pgPerbaiki, $asetPerbaiki] = $this->buatPengajuanPenghapusanSiap($pemohon, $ruangan, 'HPS-2026-3002');
        $this->actingAs($operator)->post(route('penghapusan.proses', $pgPerbaiki->id_pengajuan), [
            'tindak_lanjut_fakultas' => ItemPenghapusan::TINDAK_LANJUT_DIPERBAIKI,
            'tanggal_penghapusan' => '2026-12-03',
            'catatan_tindak_lanjut' => 'Aset masih dapat diperbaiki oleh teknisi.',
        ])->assertRedirect(route('penghapusan.index'));

        $asetPerbaiki->refresh();
        $this->assertEquals('dalam_perbaikan', $asetPerbaiki->status_aset);

        // 3. Tindak Lanjut: DISIMPAN DI GUDANG
        [$pgGudang, $asetGudang] = $this->buatPengajuanPenghapusanSiap($pemohon, $ruangan, 'HPS-2026-3003');
        $this->actingAs($operator)->post(route('penghapusan.proses', $pgGudang->id_pengajuan), [
            'tindak_lanjut_fakultas' => ItemPenghapusan::TINDAK_LANJUT_DISIMPAN_GUDANG,
            'tanggal_penghapusan' => '2026-12-03',
            'catatan_tindak_lanjut' => 'Disimpan di Gudang Aset FTI Lantai 1.',
        ])->assertRedirect(route('penghapusan.index'));

        $asetGudang->refresh();
        $this->assertEquals('disimpan_gudang', $asetGudang->status_aset);
    }

    public function test_penerimaan_jalur_hibah_tanpa_pengajuan_dan_vendor_opsional_serta_bukti_dokumen(): void
    {
        Storage::fake('public');

        $operator = $this->akun(PeranNama::OPERATOR);
        $kasiAset = $this->akun(PeranNama::KASI_ASET);
        $pj = $this->akun(PeranNama::PEGAWAI);
        $kategori = $this->buatKategori('KAT-HBH', 'Peralatan Hibah');
        $ruangan = $this->buatRuangan();

        // 1. Validasi: metode_perolehan wajib diisi bila dikirim kosong
        $this->actingAs($operator)->post(route('penerimaan.store'), [
            'metode_perolehan' => '',
            'tanggal_terima' => '2026-12-03',
            'nomor_nota' => 'HBH-ERR-01',
            'items' => [],
        ])->assertSessionHasErrors(['metode_perolehan']);

        // 2. Jalur Hibah: tanpa id_pengajuan, tanpa id_vendor, wajib asal_hibah + unggah surat hibah
        $suratHibah = UploadedFile::fake()->create('surat_hibah_kominfo.pdf', 300, 'application/pdf');

        $this->actingAs($operator)->post(route('penerimaan.store'), [
            'metode_perolehan' => PenerimaanAset::METODE_HIBAH,
            'id_pengajuan' => '',
            'id_vendor' => '',
            'asal_hibah' => 'Kementerian Kominfo RI',
            'tanggal_terima' => '2026-12-03',
            'nomor_nota' => 'HBH-2026-009',
            'catatan' => 'Hibah perangkat jaringan untuk Lab Jaringan FTI',
            'dokumen_bukti' => $suratHibah,
            'registrasi_aset' => true,
            'id_ruangan' => $ruangan->id_ruangan,
            'id_pengguna_pj' => $pj->id_pengguna,
            'items' => [
                [
                    'id_kategori' => $kategori->id_kategori,
                    'nama_barang' => 'Router Mikrotik CCR2004',
                    'harga_satuan' => 12000000,
                    'jumlah_diterima' => 2,
                    'spesifikasi_diterima' => '16-Core ARM, 12x SFP+',
                ],
            ],
        ])->assertRedirect(route('penerimaan.index'));

        $penerimaan = PenerimaanAset::where('nomor_nota', 'HBH-2026-009')->first();
        $this->assertNotNull($penerimaan);
        $this->assertNull($penerimaan->id_pengajuan);
        $this->assertNull($penerimaan->id_vendor);
        $this->assertEquals(PenerimaanAset::METODE_HIBAH, $penerimaan->metode_perolehan);
        $this->assertEquals('Kementerian Kominfo RI', $penerimaan->asal_hibah);
        $this->assertNotNull($penerimaan->id_dokumen_bukti);

        $dokumen = Dokumen::find($penerimaan->id_dokumen_bukti);
        $this->assertNotNull($dokumen);
        $this->assertEquals('surat_hibah', $dokumen->jenis_dokumen);
        Storage::disk('public')->assertExists($dokumen->path_file);

        // 2 unit aset baru teregistrasi di Master Aset & terpasang penempatan
        $asetHibah = Aset::where('nama_barang', 'Router Mikrotik CCR2004')->get();
        $this->assertCount(2, $asetHibah);

        // Monitoring Kasi Aset menampilkan penerimaan hibah & tautan bukti dokumen
        $this->actingAs($kasiAset)
            ->get(route('kasi-aset.monitoring-penerimaan'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('KasiAset/MonitoringPenerimaan')
                ->where('daftarPenerimaan.data.0.metode_perolehan', 'hibah')
                ->where('daftarPenerimaan.data.0.asal_hibah', 'Kementerian Kominfo RI')
                ->where('daftarPenerimaan.data.0.dokumen_bukti_nama', 'surat_hibah_kominfo.pdf')
            );
    }

    public function test_sinkronisasi_laporan_menampilkan_metode_perolehan_hibah_dan_harga_lelang(): void
    {
        $operator = $this->akun(PeranNama::OPERATOR);
        $pemohon = $this->akun(PeranNama::PEMOHON);
        $vendor = Vendor::create(['nama_vendor' => 'PT Vendor Kontrak', 'kontak' => '0811', 'alamat' => 'Padang']);
        $kategori = $this->buatKategori('KAT-LAP', 'Server & Komputer');
        $ruangan = $this->buatRuangan();

        // 1. Penerimaan metode Kontrak (> Rp50 Juta)
        $pengadaan = Pengajuan::create([
            'id_pemohon' => $pemohon->id_pengguna,
            'nomor_pengajuan' => 'PGD-2026-3301',
            'jenis_pengajuan' => 'pengadaan',
            'status' => 'disetujui_kasi_aset',
            'keterangan' => 'Perihal: Pengadaan Server Kontrak',
            'tanggal_pengajuan' => now(),
        ]);
        $itemPgd = ItemPengadaan::create([
            'id_pengajuan' => $pengadaan->id_pengajuan,
            'id_kategori' => $kategori->id_kategori,
            'nama_barang' => 'Server Rack Dell',
            'spesifikasi' => 'Xeon 64GB',
            'jumlah' => 1,
            'estimasi_anggaran' => 75000000,
        ]);

        $this->actingAs($operator)->post(route('penerimaan.store'), [
            'metode_perolehan' => PenerimaanAset::METODE_KONTRAK,
            'id_pengajuan' => $pengadaan->id_pengajuan,
            'id_vendor' => $vendor->id_vendor,
            'tanggal_terima' => '2026-12-03',
            'nomor_nota' => 'KTR-2026-001',
            'items' => [
                [
                    'id_item_pengadaan' => $itemPgd->id_item_pengadaan,
                    'jumlah_diterima' => 1,
                    'hasil_verifikasi' => 'sesuai',
                ],
            ],
        ])->assertRedirect(route('penerimaan.index'));

        // 2. Penerimaan jalur Hibah
        $this->actingAs($operator)->post(route('penerimaan.store'), [
            'metode_perolehan' => PenerimaanAset::METODE_HIBAH,
            'asal_hibah' => 'Alumni FTI UNAND',
            'tanggal_terima' => '2026-12-03',
            'nomor_nota' => 'HBH-2026-010',
            'items' => [
                [
                    'id_kategori' => $kategori->id_kategori,
                    'nama_barang' => 'Smart TV Lab',
                    'harga_satuan' => 8000000,
                    'jumlah_diterima' => 1,
                ],
            ],
        ])->assertRedirect(route('penerimaan.index'));

        // 3. Penghapusan status Dilelang dengan Harga Lelang
        [$pgLelang] = $this->buatPengajuanPenghapusanSiap($pemohon, $ruangan, 'HPS-2026-3399');
        $this->actingAs($operator)->post(route('penghapusan.proses', $pgLelang->id_pengajuan), [
            'tindak_lanjut_fakultas' => ItemPenghapusan::TINDAK_LANJUT_DILELANG,
            'tanggal_penghapusan' => '2026-12-03',
            'harga_lelang' => 2300000,
        ])->assertRedirect(route('penghapusan.index'));

        // 4. Verifikasi halaman Laporan menampilkan metode perolehan & harga lelang
        $this->actingAs($operator)
            ->get(route('laporan.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Laporan/Index')
                ->has('laporanPenerimaan', 2)
                ->has('laporanPenghapusan', 1)
                ->where('laporanPenghapusan.0.tindak_lanjut_fakultas', 'dilelang')
                ->where('laporanPenghapusan.0.harga_lelang', 2300000)
            );

        // 5. Filter metode_perolehan=hibah pada Laporan hanya menampilkan penerimaan hibah
        $this->actingAs($operator)
            ->get(route('laporan.index', ['metode_perolehan' => 'hibah']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('laporanPenerimaan', 1)
                ->where('laporanPenerimaan.0.metode_perolehan', 'hibah')
                ->where('laporanPenerimaan.0.asal_hibah', 'Alumni FTI UNAND')
            );
    }

    public function test_label_peran_wakil_dekan_2_dan_pengadaan_langsung_auto_approve_ke_kepala_kantor(): void
    {
        $this->assertSame('Wakil Dekan II', PeranNama::PIMPINAN);
        $this->assertSame('Wakil Dekan II', PeranNama::SLUG['pimpinan']);

        $dekan = $this->akun(PeranNama::DEKAN);
        $wd2 = $this->akun(PeranNama::PIMPINAN);
        $kakan = $this->akun(PeranNama::KEPALA_KANTOR);
        $kategori = $this->buatKategori('KAT-PIMP', 'Perangkat Rapat');
        $ruangan = $this->buatRuangan();

        // 1. Dekan membuka halaman form dan mengirim pengadaan langsung -> auto-approve disetujui_wd2
        $this->actingAs($dekan)->get(route('dekan.pengadaan'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Pengajuan/PengadaanPimpinanCreate'));

        $this->actingAs($dekan)->post(route('dekan.pengadaan.store'), [
            'perihal' => 'Pengadaan Smartboard Ruang Dekan',
            'sumber_dana' => 'RKAT FTI 2026',
            'id_ruangan' => $ruangan->id_ruangan,
            'alasan' => 'Kebutuhan rapat pimpinan fakultas',
            'items' => [[
                'id_kategori' => $kategori->id_kategori,
                'nama_barang' => 'Smartboard 75 Inch',
                'spesifikasi' => '4K Interactive Display',
                'jumlah' => 1,
                'harga_satuan' => 45000000,
            ]],
        ])->assertRedirect(route('dekan.persetujuan'));

        $pgDekan = Pengajuan::where('id_pemohon', $dekan->id_pengguna)->first();
        $this->assertNotNull($pgDekan);
        $this->assertEquals('disetujui_wd2', $pgDekan->status);

        // 2. Wakil Dekan II membuka halaman form dan mengirim pengadaan langsung -> auto-approve disetujui_wd2
        $this->actingAs($wd2)->get(route('pimpinan.pengadaan'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Pengajuan/PengadaanPimpinanCreate')->where('peranLabel', 'Wakil Dekan II'));

        $this->actingAs($wd2)->post(route('pimpinan.pengadaan.store'), [
            'perihal' => 'Pengadaan Printer Warna WD II',
            'sumber_dana' => 'RKAT FTI 2026',
            'alasan' => 'Operasional administrasi umum & keuangan',
            'items' => [[
                'id_kategori' => $kategori->id_kategori,
                'nama_barang' => 'Printer Epson L15150',
                'spesifikasi' => 'A3 Wi-Fi Duplex',
                'jumlah' => 1,
                'harga_satuan' => 12500000,
            ]],
        ])->assertRedirect(route('pimpinan.persetujuan'));

        $pgWd2 = Pengajuan::where('id_pemohon', $wd2->id_pengguna)->first();
        $this->assertNotNull($pgWd2);
        $this->assertEquals('disetujui_wd2', $pgWd2->status);

        // 3. Keduanya langsung muncul di antrean Kepala Kantor (tab=menunggu) tanpa perlu approval Dekan/WD II
        $this->actingAs($kakan)
            ->get(route('kepala-kantor.pengajuan', ['tab' => 'menunggu']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('daftarPengajuan.data', 2));

        // 4. Kepala Kantor langsung dapat meneruskan ke Kasi Aset
        $this->actingAs($kakan)->post(route('kepala-kantor.pengajuan.proses', $pgDekan->id_pengajuan), [
            'keputusan' => 'teruskan',
            'catatan' => 'Diteruskan langsung ke Kasi Aset.',
        ])->assertRedirect(route('kepala-kantor.pengajuan'));

        $pgDekan->refresh();
        $this->assertEquals('disetujui_kakan', $pgDekan->status);
    }

    public function test_penerimaan_hibah_dengan_pengajuan_opsional_memperbarui_status_pengajuan_selesai(): void
    {
        $operator = $this->akun(PeranNama::OPERATOR);
        $pemohon = $this->akun(PeranNama::PEMOHON);
        $kategori = $this->buatKategori('KAT-HBH2', 'Peralatan Jaringan');
        $ruangan = $this->buatRuangan();

        $pengadaan = Pengajuan::create([
            'id_pemohon' => $pemohon->id_pengguna,
            'nomor_pengajuan' => 'PGD-2026-8801',
            'jenis_pengajuan' => 'pengadaan',
            'status' => 'disetujui_kasi_aset',
            'keterangan' => 'Perihal: Kebutuhan Access Point Lab',
            'tanggal_pengajuan' => now(),
        ]);
        $itemPgd = ItemPengadaan::create([
            'id_pengajuan' => $pengadaan->id_pengajuan,
            'id_kategori' => $kategori->id_kategori,
            'nama_barang' => 'Access Point UniFi 6',
            'spesifikasi' => 'WiFi 6 Dual Band',
            'jumlah' => 2,
            'estimasi_anggaran' => 6000000,
        ]);

        // 1. Metode pembelian tanpa id_pengajuan tetap wajib ditolak
        $this->actingAs($operator)->post(route('penerimaan.store'), [
            'metode_perolehan' => PenerimaanAset::METODE_KUITANSI,
            'id_pengajuan' => '',
            'tanggal_terima' => '2026-12-03',
            'nomor_nota' => 'KWT-ERR-01',
            'items' => [['jumlah_diterima' => 1, 'hasil_verifikasi' => 'sesuai']],
        ])->assertSessionHasErrors(['id_pengajuan']);

        // 2. Metode Hibah dengan memilih pengajuan pengadaan opsional (tanpa vendor) -> status 'diproses' (menunggu unggah scan BAST)
        $this->actingAs($operator)->post(route('penerimaan.store'), [
            'metode_perolehan' => PenerimaanAset::METODE_HIBAH,
            'id_pengajuan' => $pengadaan->id_pengajuan,
            'id_vendor' => '',
            'asal_hibah' => 'Mitra Industri Telkom',
            'tanggal_terima' => '2026-12-03',
            'nomor_nota' => 'HBH-PGD-2026-01',
            'registrasi_aset' => true,
            'id_ruangan' => $ruangan->id_ruangan,
            'id_pengguna_pj' => $pemohon->id_pengguna,
            'items' => [[
                'id_item_pengadaan' => $itemPgd->id_item_pengadaan,
                'jumlah_diterima' => 2,
                'hasil_verifikasi' => 'sesuai',
            ]],
        ])->assertRedirect(route('penerimaan.index'));

        $pengadaan->refresh();
        $this->assertEquals('diproses', $pengadaan->status);
        $penerimaan = PenerimaanAset::where('nomor_nota', 'HBH-PGD-2026-01')->firstOrFail();
        $this->assertDatabaseHas('penerimaan_aset', [
            'id_pengajuan' => $pengadaan->id_pengajuan,
            'metode_perolehan' => 'hibah',
            'asal_hibah' => 'Mitra Industri Telkom',
            'id_vendor' => null,
        ]);
        $this->assertEquals(2, Aset::where('nama_barang', 'Access Point UniFi 6')->count());

        // 3. Susun draf BAST & unggah bukti scan BAST bertanda tangan -> status pengajuan otomatis menjadi 'selesai'
        Storage::fake('public');
        $this->actingAs($operator)->post(route('bast.store'), [
            'jenis_bast' => \App\Models\BeritaAcara::JENIS_DISTRIBUSI_INTERNAL,
            'id_penerimaan' => $penerimaan->id_penerimaan,
            'id_pengajuan' => $pengadaan->id_pengajuan,
            'tanggal_bast' => '2026-12-03',
            'pihak_pertama' => 'Husnil Kamil, M.T.',
            'pihak_kedua' => $pemohon->nama_lengkap,
            'items' => [[
                'nama_barang' => 'Access Point UniFi 6',
                'jumlah' => 2,
                'kondisi' => 'baik',
            ]],
        ])->assertRedirect(route('bast.index'));

        $bast = \App\Models\BeritaAcara::where('id_penerimaan', $penerimaan->id_penerimaan)->firstOrFail();
        $this->actingAs($operator)->post(route('bast.arsipkan', $bast->id_bast), [
            'file_bast' => UploadedFile::fake()->create('bast_hibah_ttd.pdf', 250, 'application/pdf'),
        ])->assertRedirect(route('bast.index'));

        $this->assertEquals('selesai', $pengadaan->fresh()->status);
    }
}
