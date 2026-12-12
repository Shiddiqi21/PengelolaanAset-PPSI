<?php

namespace Tests\Feature;

use App\Models\Aset;
use App\Models\BeritaAcara;
use App\Models\Dokumen;
use App\Models\ItemPerbaikan;
use App\Models\KategoriAset;
use App\Models\PemeliharaanAset;
use App\Models\PenempatanAset;
use App\Models\PenerimaanAset;
use App\Models\Pengajuan;
use App\Models\Peran;
use App\Models\Ruangan;
use App\Models\Unit;
use App\Models\User;
use App\Models\Vendor;
use App\Support\PeranNama;
use Database\Seeders\PeranDanAdminSeeder;
use Database\Seeders\ReferensiSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Simulasi End-to-End 11 Siklus Proses Bisnis Lengkap SIM Aset FTI Universitas Andalas.
 * Menguji seluruh alur nyata dari hulu ke hilir, lintas 8 peran resmi, beserta edge cases & keamanan.
 */
class SimulasiProsesBisnisLengkapTest extends TestCase
{
    use RefreshDatabase;

    private User $operator;
    private User $kasiAset;
    private User $dekan;
    private User $wadek2;
    private User $kepalaKantor;
    private User $kadepSI;
    private User $kadepTK;
    private User $pegawaiTK;
    private User $pegawaiSI;
    private User $teknisi;
    private KategoriAset $katKmp;
    private KategoriAset $katElk;
    private Ruangan $ruangSeminar;
    private Ruangan $ruangLabDev;
    private Ruangan $ruangBergerak;
    private Vendor $vendor;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('local');

        $this->seed(PeranDanAdminSeeder::class);
        $this->seed(ReferensiSeeder::class);

        $this->operator = User::where('username', 'operator')->firstOrFail();
        $this->kasiAset = User::where('username', 'kasiaset')->firstOrFail();
        $this->dekan = User::where('username', 'dekan')->firstOrFail();
        $this->wadek2 = User::where('username', 'wadek')->firstOrFail();
        $this->kepalaKantor = User::where('username', 'kepalakantor')->firstOrFail();
        $this->kadepSI = User::where('username', 'kadep_si')->firstOrFail();
        $this->kadepTK = User::where('username', 'kadep_tk')->firstOrFail();
        $this->pegawaiTK = User::where('username', 'pegawai_tk')->firstOrFail();
        $this->pegawaiSI = User::where('username', 'pegawai_si')->firstOrFail();
        $this->teknisi = User::where('username', 'teknisi')->firstOrFail();

        $this->katKmp = KategoriAset::where('kode_kategori', 'KMP')->firstOrFail();
        $this->katElk = KategoriAset::where('kode_kategori', 'ELK')->firstOrFail();
        $this->ruangSeminar = Ruangan::where('nomor_ruangan', 'SI-201')->firstOrFail();
        $this->ruangLabDev = Ruangan::where('nomor_ruangan', 'SI-203')->firstOrFail();
        $this->ruangBergerak = Ruangan::where('nomor_ruangan', 'MOV-01')->firstOrFail();
        $this->vendor = Vendor::firstOrFail();
    }

    private function setujuiBerjenjangSampaiDisposisi(Pengajuan $pengajuan): void
    {
        // 1. Dekan setujui
        $this->actingAs($this->dekan)
            ->post(route('pimpinan.persetujuan.proses', $pengajuan->id_pengajuan), [
                'keputusan' => 'setujui',
                'catatan' => 'Disetujui Dekan FTI.',
            ])
            ->assertRedirect(route('pimpinan.persetujuan'));

        $this->assertSame('disetujui_dekan', $pengajuan->fresh()->status);

        // 2. Wakil Dekan II verifikasi
        $this->actingAs($this->wadek2)
            ->post(route('pimpinan.persetujuan.proses', $pengajuan->id_pengajuan), [
                'keputusan' => 'setujui',
                'catatan' => 'Anggaran & kelayakan terverifikasi Wadek II.',
            ])
            ->assertRedirect(route('pimpinan.persetujuan'));

        $this->assertSame('disetujui_wadek2', $pengajuan->fresh()->status);

        // 3. Kepala Kantor konfirmasi & teruskan ke Kasi Aset
        $this->actingAs($this->kepalaKantor)
            ->post(route('kepala-kantor.pengajuan.proses', $pengajuan->id_pengajuan), [
                'keputusan' => 'teruskan_kasi',
                'catatan' => 'Diteruskan ke Kasi Keuangan & Aset.',
            ])
            ->assertRedirect(route('kepala-kantor.pengajuan'));

        $this->assertSame('diteruskan_kasi', $pengajuan->fresh()->status);

        // 4. Kasi Aset disposisi ke Operator (untuk pengadaan: pastikan vendor & penerimaan Kasi sudah tercatat)
        if ($pengajuan->jenis_pengajuan === 'pengadaan') {
            $pengajuan->itemPengadaan()
                ->where(function ($q) {
                    $q->whereNull('status_persetujuan')->orWhere('status_persetujuan', '!=', 'ditolak');
                })
                ->update(['id_vendor' => $this->vendor->id_vendor]);

            \App\Models\EvaluasiVendor::query()->create([
                'id_pengajuan' => $pengajuan->id_pengajuan,
                'pengajuan_ids' => [$pengajuan->id_pengajuan],
                'id_vendor_terpilih' => $this->vendor->id_vendor,
                'id_kasi_aset' => $this->kasiAset->id_pengguna,
                'kandidat_vendor' => [],
                'harga_penawaran_terpilih' => 15000000,
                'lama_garansi' => '1 Tahun',
                'metode_pembayaran' => 'LS',
                'estimasi_hari_pengiriman' => 7,
                'alasan_pemilihan' => 'Vendor rekanan FTI.',
                'status_evaluasi' => 'selesai',
                'tanggal_pemilihan' => now(),
                'waktu_evaluasi_penerimaan' => now(),
            ]);
        }

        $this->actingAs($this->kasiAset)
            ->post(route('kasi-aset.disposisi.proses', $pengajuan->id_pengajuan), [
                'catatan' => 'Silakan dieksekusi oleh Operator Aset.',
            ])
            ->assertRedirect(route('kasi-aset.disposisi'));

        $this->assertSame('disetujui_pimpinan', $pengajuan->fresh()->status);
    }

    private function buatAsetAktif(string $kode, string $nama, Ruangan $ruangan, User $pj, string $kondisi = 'baik'): Aset
    {
        $aset = Aset::create([
            'id_kategori' => $this->katKmp->id_kategori,
            'kode_aset' => $kode,
            'nama_barang' => $nama,
            'merek_tipe' => 'Merek Standar FTI',
            'nomor_seri' => 'SN-'.$kode,
            'spesifikasi' => json_encode(['tanggal_perolehan' => '10 Januari 2026', 'sumber_dana' => 'RKAT FTI 2026']),
            'tahun_perolehan' => 2026,
            'harga_perolehan' => 10000000,
            'kondisi' => $kondisi,
            'status_aset' => 'aktif',
        ]);

        PenempatanAset::create([
            'id_aset' => $aset->id_aset,
            'id_ruangan' => $ruangan->id_ruangan,
            'id_pengguna_pj' => $pj->id_pengguna,
            'tanggal_mulai' => now()->subMonths(2),
            'tanggal_selesai' => null,
            'keterangan' => 'Penempatan awal simulasi',
        ]);

        return $aset;
    }

    // =========================================================================
    // SIKLUS 1: PENGADAAN BERJENJANG PENUH (PEGAWAI -> KADEP -> DEKAN -> WADEK2
    //           -> KAKAN -> KASI -> OPERATOR TERIMA -> MONITORING -> BAST PDF)
    // =========================================================================
    public function test_siklus_01_pengadaan_berjenjang_penuh_hingga_aset_dan_bast_final(): void
    {
        // Pegawai TK membuka halaman usulan dan melihat opsi MOV-01 Aset Bergerak
        $this->actingAs($this->pegawaiTK)
            ->get(route('pegawai.usulan'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('ruanganUnit', fn ($list) => collect($list)->contains('nomor_ruangan', 'MOV-01'))
            );

        // Pegawai TK mengusulkan laptop (lokasi MOV-01)
        $this->actingAs($this->pegawaiTK)
            ->post(route('pegawai.usulan.pengadaan.store'), [
                'perihal' => 'Usulan Laptop Penelitian Dosen TK',
                'sumber_dana' => 'RKAT FTI 2026',
                'id_ruangan' => $this->ruangBergerak->id_ruangan,
                'alasan' => 'Mendukung penelitian dan bimbingan tugas akhir.',
                'items' => [[
                    'id_kategori' => $this->katKmp->id_kategori,
                    'nama_barang' => 'Laptop ThinkPad X1 Carbon',
                    'spesifikasi' => 'Core i7, RAM 16GB, SSD 1TB',
                    'foto_barang' => UploadedFile::fake()->create('thinkpad.jpg', 50, 'image/jpeg'),
                    'jumlah' => 1,
                    'harga_satuan' => 22000000,
                ]],
                'lampiran' => [UploadedFile::fake()->create('surat-pengajuan-laptop.pdf', 120, 'application/pdf')],
            ])
            ->assertRedirect(route('pegawai.riwayat-pengajuan'));

        $pengajuan = Pengajuan::where('jenis_pengajuan', 'pengadaan')->latest('id_pengajuan')->firstOrFail();
        $this->assertSame('draft', $pengajuan->status);

        // Kepala Unit TK (Dr. Eng. Tati Erlina) menampung dan mengirim resmi ke Dekan
        $this->actingAs($this->kadepTK)
            ->get(route('pemohon.pengajuan.show', $pengajuan->id_pengajuan))
            ->assertOk();

        $this->actingAs($this->kadepTK)
            ->post(route('pemohon.pengajuan.kirim', $pengajuan->id_pengajuan))
            ->assertRedirect();

        $this->assertSame('diajukan', $pengajuan->fresh()->status);

        // Approval berjenjang: Dekan -> Wadek II -> Kepala Kantor -> Kasi Aset
        $this->setujuiBerjenjangSampaiDisposisi($pengajuan);

        // Operator mencatat penerimaan barang (otomatis masuk Master Aset)
        $itemPengadaan = $pengajuan->itemPengadaan()->firstOrFail();
        $this->actingAs($this->operator)
            ->post(route('penerimaan.store'), [
                'jenis_penerimaan' => 'pengadaan',
                'id_pengajuan' => $pengajuan->id_pengajuan,
                'id_vendor' => $this->vendor->id_vendor,
                'metode_perolehan' => 'E-Purchasing / E-Katalog',
                'nomor_nota' => 'NOTA-SIM-001',
                'tanggal_terima' => now()->toDateString(),
                'catatan' => 'Unit diterima lengkap dan tersegel.',
                'bukti_nota' => UploadedFile::fake()->create('nota-sim-001.pdf', 150, 'application/pdf'),
                'registrasi_aset' => true,
                'id_ruangan' => $this->ruangBergerak->id_ruangan,
                'id_pengguna_pj' => $this->pegawaiTK->id_pengguna,
                'items' => [[
                    'id_item_pengadaan' => $itemPengadaan->id_item_pengadaan,
                    'jumlah_diterima' => 1,
                    'spesifikasi_diterima' => 'Core i7, RAM 16GB, SSD 1TB',
                    'hasil_verifikasi' => 'sesuai',
                    'catatan_kekurangan' => '',
                ]],
            ])
            ->assertRedirect(route('penerimaan.index'));

        $penerimaan = PenerimaanAset::where('nomor_nota', 'NOTA-SIM-001')->firstOrFail();
        $asetBaru = Aset::where('nama_barang', 'Laptop ThinkPad X1 Carbon')->firstOrFail();
        $this->assertSame('aktif', $asetBaru->status_aset);
        // Sebelum BAST dibuat, penempatan (ruangan & PJ) belum aktif di Master Aset
        $this->assertNull($asetBaru->penempatanAktif);

        // Kasi Aset memverifikasi monitoring penerimaan
        $this->actingAs($this->kasiAset)
            ->post(route('kasi-aset.monitoring-penerimaan.verifikasi', $penerimaan->id_penerimaan), [
                'status_monitoring_kasi' => 'terverifikasi',
                'catatan_monitoring_kasi' => 'Sesuai nota dan fisik barang.',
            ])
            ->assertRedirect();
        $this->assertSame('terverifikasi', $penerimaan->fresh()->status_monitoring_kasi);

        // Operator menyusun BAST Penerimaan, cetak PDF, dan arsipkan final
        $this->actingAs($this->operator)
            ->post(route('bast.store'), [
                'jenis_bast' => 'penerimaan',
                'id_penerimaan' => $penerimaan->id_penerimaan,
                'id_pengajuan' => $pengajuan->id_pengajuan,
                'tanggal_bast' => now()->toDateString(),
                'pihak_pertama' => $this->vendor->nama_vendor,
                'pihak_kedua' => $this->wadek2->nama_lengkap,
                'keterangan' => 'BAST Penerimaan Laptop ThinkPad X1 Carbon',
                'items' => [[
                    'id_aset' => $asetBaru->id_aset,
                    'kode_aset' => $asetBaru->kode_aset,
                    'nama_barang' => $asetBaru->nama_barang,
                    'spesifikasi' => 'Core i7, RAM 16GB, SSD 1TB',
                    'nomor_seri' => 'SN-X1C-2026-01',
                    'jumlah' => 1,
                    'satuan' => 'unit',
                    'kondisi' => 'baik',
                    'keterangan' => 'Lengkap',
                ]],
            ])
            ->assertRedirect(route('bast.index'));

        $bast = BeritaAcara::latest('id_bast')->firstOrFail();

        // Setelah BAST dibuat, lokasi & PJ pengusul asli (Pegawai TK) otomatis ditetapkan
        $asetBaru->refresh();
        $this->assertNotNull($asetBaru->penempatanAktif);
        $this->assertSame($this->ruangBergerak->id_ruangan, $asetBaru->penempatanAktif->id_ruangan);
        $this->assertSame($this->pegawaiTK->id_pengguna, $asetBaru->penempatanAktif->id_pengguna_pj);

        // Cetak PDF BAST
        $this->actingAs($this->operator)
            ->get(route('bast.pdf', $bast->id_bast))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        // Arsipkan final (upload scan)
        $this->actingAs($this->operator)
            ->post(route('bast.arsipkan', $bast->id_bast), [
                'file_bast' => UploadedFile::fake()->create('bast-signed.pdf', 200, 'application/pdf'),
            ])
            ->assertRedirect(route('bast.index'));

        $this->assertSame('selesai', $bast->fresh()->status);

        // Aset baru langsung tampil di Aset Pribadi Pegawai TK & dapat dipindai QR publik
        $this->actingAs($this->pegawaiTK)
            ->get(route('pegawai.aset.show', $asetBaru->id_aset))
            ->assertOk();

        $this->get(route('label.scan', $asetBaru->kode_aset))->assertOk();
    }

    // =========================================================================
    // SIKLUS 2: PENERIMAAN HIBAH LANGSUNG (TANPA PENGAJUAN) + MONITORING KASI
    // =========================================================================
    public function test_siklus_02_penerimaan_hibah_langsung_dan_monitoring_kasi(): void
    {
        $this->actingAs($this->operator)
            ->post(route('penerimaan.store'), [
                'jenis_penerimaan' => 'hibah',
                'pemberi_barang' => 'Alumni FTI Unand 2015',
                'metode_perolehan' => 'Hibah Langsung',
                'nomor_nota' => 'HIBAH-SIM-2026',
                'tanggal_terima' => now()->toDateString(),
                'catatan' => 'Sumbangan layar interaktif untuk ruang seminar.',
                'bukti_nota' => UploadedFile::fake()->create('ba-hibah.pdf', 100, 'application/pdf'),
                'registrasi_aset' => true,
                'id_ruangan' => $this->ruangSeminar->id_ruangan,
                'id_pengguna_pj' => $this->kadepSI->id_pengguna,
                'items' => [[
                    'id_kategori' => $this->katElk->id_kategori,
                    'nama_barang' => 'Smart TV 65 Inch Samsung',
                    'spesifikasi_diterima' => '4K UHD Smart Display',
                    'jumlah_diterima' => 1,
                    'harga_satuan' => 14000000,
                    'hasil_verifikasi' => 'sesuai',
                ]],
            ])
            ->assertRedirect();

        $hibah = PenerimaanAset::where('nomor_nota', 'HIBAH-SIM-2026')->firstOrFail();
        $this->assertSame('hibah', $hibah->jenis_penerimaan);
        $this->assertDatabaseHas('aset', ['nama_barang' => 'Smart TV 65 Inch Samsung', 'status_aset' => 'aktif']);

        $this->actingAs($this->kasiAset)
            ->post(route('kasi-aset.monitoring-penerimaan.verifikasi', $hibah->id_penerimaan), [
                'status_monitoring_kasi' => 'terverifikasi',
                'catatan_monitoring_kasi' => 'Hibah terverifikasi Kasi Aset.',
            ])
            ->assertRedirect();

        $this->assertSame('terverifikasi', $hibah->fresh()->status_monitoring_kasi);
    }

    // =========================================================================
    // SIKLUS 3: ALUR PENOLAKAN -> REVISI BERJENJANG -> KIRIM ULANG -> DISETUJUI
    // =========================================================================
    public function test_siklus_03_penolakan_dan_revisi_berjenjang_hingga_disetujui(): void
    {
        // Kepala Unit SI mengajukan pengadaan langsung
        $this->actingAs($this->kadepSI)
            ->post(route('pemohon.pengadaan.store'), [
                'aksi' => 'diajukan',
                'perihal' => 'Pengadaan Switch Jaringan Lab',
                'sumber_dana' => 'RKAT FTI 2026',
                'id_ruangan' => $this->ruangLabDev->id_ruangan,
                'alasan' => 'Upgrade bandwidth jaringan lab.',
                'items' => [[
                    'id_kategori' => $this->katElk->id_kategori,
                    'nama_barang' => 'Switch Manageable 24 Port',
                    'spesifikasi' => 'Gigabit PoE+',
                    'foto_barang' => UploadedFile::fake()->create('switch_24p.jpg', 50, 'image/jpeg'),
                    'jumlah' => 1,
                    'harga_satuan' => 7500000,
                ]],
                'lampiran' => [UploadedFile::fake()->create('surat-pengajuan-switch.pdf', 80, 'application/pdf')],
            ])
            ->assertRedirect(route('pemohon.pengajuan'));

        $pengajuan = Pengajuan::latest('id_pengajuan')->firstOrFail();
        $this->assertSame('diajukan', $pengajuan->status);

        // Dekan menolak -> diteruskan ke Wadek II -> Kepala Kantor kembalikan untuk revisi
        $this->actingAs($this->dekan)
            ->post(route('pimpinan.persetujuan.proses', $pengajuan->id_pengajuan), [
                'keputusan' => 'tolak',
                'catatan' => 'Mohon lampirkan perbandingan harga 2 vendor.',
            ])
            ->assertRedirect(route('pimpinan.persetujuan'));
        $this->assertSame('ditolak_dekan', $pengajuan->fresh()->status);

        $this->actingAs($this->wadek2)
            ->post(route('pimpinan.persetujuan.proses', $pengajuan->id_pengajuan), [
                'keputusan' => 'tolak',
                'catatan' => 'Sepakat dengan Dekan, kembalikan untuk revisi RAB.',
            ])
            ->assertRedirect(route('pimpinan.persetujuan'));
        $this->assertSame('ditolak_wadek2', $pengajuan->fresh()->status);

        $this->actingAs($this->kepalaKantor)
            ->post(route('kepala-kantor.pengajuan.proses', $pengajuan->id_pengajuan), [
                'keputusan' => 'kembalikan',
                'catatan' => 'Silakan revisi dan kirim ulang sesuai arahan pimpinan.',
            ])
            ->assertRedirect(route('kepala-kantor.pengajuan'));

        $this->assertSame('draft', $pengajuan->fresh()->status);

        // Kepala Unit SI dapat membuka form edit dan mengirim ulang
        $this->actingAs($this->kadepSI)
            ->get(route('pemohon.pengajuan.edit', $pengajuan->id_pengajuan))
            ->assertOk();

        $this->actingAs($this->kadepSI)
            ->post(route('pemohon.pengajuan.kirim', $pengajuan->id_pengajuan))
            ->assertRedirect();

        $this->assertSame('diajukan', $pengajuan->fresh()->status);

        // Disetujui berjenjang sampai disposisi
        $this->setujuiBerjenjangSampaiDisposisi($pengajuan);
    }

    // =========================================================================
    // SIKLUS 4: PERBAIKAN ASET (TEKNISI INTERNAL + VENDOR EKSTERNAL + FOTO AKSES)
    // =========================================================================
    public function test_siklus_04_perbaikan_internal_dan_vendor_serta_sinkronisasi_status_aset(): void
    {
        $asetInternal = $this->buatAsetAktif('FTI-SIM-PRB1', 'PC Lab Sistem Enterprise', $this->ruangLabDev, $this->pegawaiSI, 'kurang_baik');
        $asetVendor = $this->buatAsetAktif('FTI-SIM-PRB2', 'Proyektor Ruang Seminar', $this->ruangSeminar, $this->kadepSI, 'kurang_baik');

        // Kepala Unit SI mengajukan perbaikan 2 aset + foto kerusakan
        $this->actingAs($this->kadepSI)
            ->post(route('pemohon.perbaikan.store'), [
                'aksi' => 'kirim',
                'perihal' => 'Perbaikan PC Lab & Proyektor Seminar',
                'items' => [
                    [
                        'id_aset' => $asetInternal->id_aset,
                        'deskripsi_kerusakan' => 'PSU mati mendadak saat praktikum',
                        'foto_kerusakan' => UploadedFile::fake()->create('psu-rusak.jpg', 50, 'image/jpeg'),
                    ],
                    [
                        'id_aset' => $asetVendor->id_aset,
                        'deskripsi_kerusakan' => 'Lampu proyektor redup dan bergaris',
                        'foto_kerusakan' => UploadedFile::fake()->create('lampu-redup.jpg', 50, 'image/jpeg'),
                    ],
                ],
            ])
            ->assertRedirect(route('pemohon.perbaikan'));

        $pengajuan = Pengajuan::where('jenis_pengajuan', 'perbaikan')->latest('id_pengajuan')->firstOrFail();
        $this->setujuiBerjenjangSampaiDisposisi($pengajuan);

        $item1 = ItemPerbaikan::where('id_aset', $asetInternal->id_aset)->firstOrFail();
        $item2 = ItemPerbaikan::where('id_aset', $asetVendor->id_aset)->firstOrFail();

        // PJ aset (pegawaiSI) & Kadep SI berhak membuka foto kerusakan, sedangkan pegawai asing (pegawaiTK) ditolak 403
        $this->actingAs($this->pegawaiSI)->get(route('perbaikan.foto', $item1->id_item_perbaikan))->assertOk();
        $this->actingAs($this->kadepSI)->get(route('perbaikan.foto', $item1->id_item_perbaikan))->assertOk();
        $this->actingAs($this->pegawaiTK)->get(route('perbaikan.foto', $item1->id_item_perbaikan))->assertForbidden();

        // Jalur A: Operator tugaskan Teknisi internal -> aset otomatis jadi 'dalam_perbaikan'
        $this->actingAs($this->operator)
            ->post(route('perbaikan.tugaskan', $item1->id_item_perbaikan), [
                'jenis_pelaksana' => 'teknisi',
                'id_teknisi' => $this->teknisi->id_pengguna,
                'catatan' => 'Ganti PSU cadangan fakultas.',
            ])
            ->assertRedirect(route('perbaikan.index'));

        $this->assertSame('dalam_perbaikan', $asetInternal->fresh()->status_aset);

        // Teknisi memilih jalur kerjakan sendiri lalu menyelesaikan -> aset otomatis kembali 'aktif' & kondisi 'baik'
        $this->actingAs($this->teknisi)
            ->post(route('teknisi.tugas.update', $item1->id_item_perbaikan), [
                'aksi' => 'kerjakan_sendiri',
                'hasil_pemeriksaan' => 'PSU rusak terbakar, bisa diganti internal.',
            ])
            ->assertRedirect(route('teknisi.tugas', ['tab' => 'perbaikan']));

        $this->actingAs($this->teknisi)
            ->post(route('teknisi.tugas.update', $item1->id_item_perbaikan), [
                'aksi' => 'selesai',
                'status_perbaikan' => 'selesai',
                'hasil_pemeriksaan' => 'PSU rusak terbakar.',
                'hasil_perbaikan' => 'PSU diganti baru dan lulus uji nyala 2 jam.',
                'biaya_aktual' => 450000,
                'kondisi_akhir' => 'baik',
            ])
            ->assertRedirect(route('teknisi.tugas', ['tab' => 'perbaikan']));

        $this->assertSame('aktif', $asetInternal->fresh()->status_aset);
        $this->assertSame('baik', $asetInternal->fresh()->kondisi);

        // Jalur B: Operator tugaskan Teknisi -> Teknisi lapor butuh vendor + bukti -> Kasi Aset setujui vendor -> selesaikan vendor -> aset kembali 'aktif'
        $this->actingAs($this->operator)
            ->post(route('perbaikan.tugaskan', $item2->id_item_perbaikan), [
                'jenis_pelaksana' => 'teknisi',
                'id_teknisi' => $this->teknisi->id_pengguna,
                'catatan' => 'Periksa lampu proyektor terlebih dahulu.',
            ])
            ->assertRedirect(route('perbaikan.index'));

        $this->assertSame('dalam_perbaikan', $asetVendor->fresh()->status_aset);

        $this->actingAs($this->teknisi)
            ->post(route('teknisi.tugas.update', $item2->id_item_perbaikan), [
                'aksi' => 'butuh_vendor',
                'hasil_pemeriksaan' => 'Lampu proyektor perlu diganti di service center resmi.',
                'alasan_tindak_lanjut' => 'Suku cadang lampu khusus vendor resmi.',
                'bukti_pemeriksaan' => UploadedFile::fake()->create('bukti_lampu.jpg', 50, 'image/jpeg'),
            ])
            ->assertRedirect(route('teknisi.tugas', ['tab' => 'perbaikan']));

        $this->actingAs($this->kasiAset)
            ->post(route('kasi-aset.evaluasi-vendor.penawaran.store', [
                'tipe' => 'perbaikan',
                'id' => $item2->id_item_perbaikan,
            ]), [
                'id_vendor' => $this->vendor->id_vendor,
                'harga_penawaran' => 1850000,
                'rincian_pekerjaan' => 'Penggantian lampu proyektor original',
                'garansi_pekerjaan' => '6 Bulan',
                'metode_pembayaran' => 'langsung',
            ])
            ->assertRedirect();

        $penawaran = \App\Models\PenawaranVendor::query()->latest('id_penawaran_vendor')->firstOrFail();

        $this->actingAs($this->kasiAset)
            ->post(route('kasi-aset.evaluasi-vendor.tetapkan', [
                'tipe' => 'perbaikan',
                'id' => $item2->id_item_perbaikan,
            ]), [
                'id_penawaran_vendor' => $penawaran->id_penawaran_vendor,
                'alasan_pemilihan' => 'Vendor resmi dengan suku cadang original.',
                'catatan_kasi' => 'Lanjutkan penggantian lampu ke vendor resmi.',
            ])
            ->assertRedirect();

        $this->actingAs($this->operator)
            ->post(route('perbaikan.selesai-vendor', $item2->id_item_perbaikan), [
                'hasil_perbaikan' => 'Lampu proyektor diganti resmi oleh vendor.',
                'biaya_aktual' => 1850000,
                'kondisi_akhir' => 'baik',
            ])
            ->assertRedirect(route('perbaikan.index', ['tab' => 'selesai']));

        $this->assertSame('aktif', $asetVendor->fresh()->status_aset);
        $this->assertSame('baik', $asetVendor->fresh()->kondisi);
    }

    // =========================================================================
    // SIKLUS 5: AUTO-SYNC PJ RUANGAN (ASET TETAP vs BERGERAK) & MUTASI + BAST
    // =========================================================================
    public function test_siklus_05_auto_sync_pj_ruangan_dan_mutasi_antar_ruangan_dengan_bast(): void
    {
        $asetTetap = $this->buatAsetAktif('FTI-SIM-TTP1', 'AC Split Ruang Seminar', $this->ruangSeminar, $this->kadepSI);
        $asetPortabel = $this->buatAsetAktif('FTI-SIM-MOV1', 'Laptop Portabel Dosen', $this->ruangBergerak, $this->kadepSI);

        // Operator mengganti PJ Ruang Seminar dari Ricky Akbar -> Surya Afnarius
        $this->actingAs($this->operator)
            ->post(route('lokasi.penetapan-pj'), [
                'id_ruangan' => $this->ruangSeminar->id_ruangan,
                'id_pengguna_pj' => $this->pegawaiSI->id_pengguna,
                'keterangan' => 'Serah terima PJ Ruang Seminar',
            ])
            ->assertRedirect();

        // Aset tetap di Ruang Seminar OTOMATIS berpindah PJ ke Surya Afnarius
        $this->assertSame($this->pegawaiSI->id_pengguna, $asetTetap->fresh()->penempatanAktif->id_pengguna_pj);
        // Aset bergerak (MOV-01) TIDAK ikut berpindah (tetap Ricky Akbar)
        $this->assertSame($this->kadepSI->id_pengguna, $asetPortabel->fresh()->penempatanAktif->id_pengguna_pj);

        // Mutasi aset tetap dari Ruang Seminar (PJ: Surya Afnarius) ke Lab Dev (PJ: Ricky Akbar)
        $this->actingAs($this->kadepSI)
            ->post(route('pemohon.pengajuan.mutasi.store'), [
                'aksi' => 'diajukan',
                'perihal' => 'Mutasi AC ke Lab System Development',
                'jenis_mutasi' => 'Antarruangan dalam fakultas',
                'tanggal_mutasi' => now()->addDays(2)->toDateString(),
                'alasan_mutasi' => 'Kebutuhan pendinginan tambahan di Lab Dev.',
                'items' => [[
                    'id_aset' => $asetTetap->id_aset,
                    'id_ruangan_tujuan' => $this->ruangLabDev->id_ruangan,
                    'id_pengguna_pj_tujuan' => $this->kadepSI->id_pengguna,
                ]],
                'lampiran' => [UploadedFile::fake()->create('persetujuan-mutasi.pdf', 90, 'application/pdf')],
            ])
            ->assertRedirect();

        $mutasi = Pengajuan::where('jenis_pengajuan', 'mutasi')->latest('id_pengajuan')->firstOrFail();
        $this->setujuiBerjenjangSampaiDisposisi($mutasi);

        // Operator eksekusi mutasi
        $this->actingAs($this->operator)
            ->post(route('mutasi.proses', $mutasi->id_pengajuan), [
                'tanggal_eksekusi' => now()->toDateString(),
                'catatan_mutasi' => 'Unit sudah dipindahkan dan dipasang di Lab Dev.',
            ])
            ->assertRedirect(route('mutasi.index'));

        $this->assertSame('selesai', $mutasi->fresh()->status);
        $this->assertSame($this->ruangLabDev->id_ruangan, $asetTetap->fresh()->penempatanAktif->id_ruangan);
        $this->assertSame($this->kadepSI->id_pengguna, $asetTetap->fresh()->penempatanAktif->id_pengguna_pj);

        // Verifikasi BAST Mutasi otomatis mengisi Pihak Pertama = PJ Asal (Surya Afnarius), bukan Pemohon
        $this->actingAs($this->operator)
            ->get(route('bast.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('transaksiSiapBast.mutasi', fn ($list) => collect($list)
                    ->firstWhere('id_pengajuan', $mutasi->id_pengajuan)['pihak_pertama_default'] === $this->pegawaiSI->nama_lengkap)
            );
    }

    // =========================================================================
    // SIKLUS 6: PENGEMBALIAN & 4 TINDAK LANJUT FAKULTAS DALAM 1 PENGAJUAN
    // =========================================================================
    public function test_siklus_06_pengembalian_multi_tindak_lanjut_empat_jalur(): void
    {
        $aHapus = $this->buatAsetAktif('FTI-SIM-PKB1', 'Printer Rusak Total', $this->ruangSeminar, $this->kadepSI, 'rusak_berat');
        $aPerbaiki = $this->buatAsetAktif('FTI-SIM-PKB2', 'Monitor Kedip', $this->ruangSeminar, $this->kadepSI, 'kurang_baik');
        $aGudang = $this->buatAsetAktif('FTI-SIM-PKB3', 'Kursi Cadangan', $this->ruangSeminar, $this->kadepSI, 'baik');
        $aLelang = $this->buatAsetAktif('FTI-SIM-PKB4', 'PC Lama 2016', $this->ruangSeminar, $this->kadepSI, 'rusak_berat');

        $this->actingAs($this->kadepSI)
            ->post(route('pemohon.pengajuan.penghapusan.store'), [
                'aksi' => 'diajukan',
                'perihal' => 'Pengembalian 4 Aset Tidak Terpakai SI',
                'dasar_usulan' => 'Aset tidak terpakai / rusak berat',
                'alasan_penghapusan' => 'Penertiban ruangan semester baru.',
                'items' => [
                    ['id_aset' => $aHapus->id_aset],
                    ['id_aset' => $aPerbaiki->id_aset],
                    ['id_aset' => $aGudang->id_aset],
                    ['id_aset' => $aLelang->id_aset],
                ],
                'lampiran' => [UploadedFile::fake()->create('usulan-pkb.pdf', 100, 'application/pdf')],
            ])
            ->assertRedirect();

        $pkb = Pengajuan::whereIn('jenis_pengajuan', ['penghapusan', 'pengembalian'])->latest('id_pengajuan')->firstOrFail();
        $this->setujuiBerjenjangSampaiDisposisi($pkb);

        $itemsPkb = $pkb->itemPenghapusan()->get()->keyBy('id_aset');

        $this->actingAs($this->operator)
            ->post(route('penghapusan.proses', $pkb->id_pengajuan), [
                'tanggal_penghapusan' => now()->toDateString(),
                'catatan_tindak_lanjut' => 'Keputusan rapat penertiban aset Fakultas.',
                'items' => [
                    [
                        'id_item_penghapusan' => $itemsPkb[$aHapus->id_aset]->id_item_penghapusan,
                        'jalur_penghapusan' => 'dihapus',
                    ],
                    [
                        'id_item_penghapusan' => $itemsPkb[$aPerbaiki->id_aset]->id_item_penghapusan,
                        'jalur_penghapusan' => 'diperbaiki',
                    ],
                    [
                        'id_item_penghapusan' => $itemsPkb[$aGudang->id_aset]->id_item_penghapusan,
                        'jalur_penghapusan' => 'disimpan_gudang',
                        'id_ruangan_gudang' => $this->ruangLabDev->id_ruangan,
                    ],
                    [
                        'id_item_penghapusan' => $itemsPkb[$aLelang->id_aset]->id_item_penghapusan,
                        'jalur_penghapusan' => 'dilelang',
                        'harga_lelang' => 750000,
                    ],
                ],
            ])
            ->assertRedirect(route('penghapusan.index'));

        $this->assertSame('dihapus', $aHapus->fresh()->status_aset);
        $this->assertSame('dalam_perbaikan', $aPerbaiki->fresh()->status_aset);
        $this->assertDatabaseHas('item_perbaikan', ['id_aset' => $aPerbaiki->id_aset, 'status_perbaikan' => 'disetujui']);
        $this->assertSame('disimpan_gudang', $aGudang->fresh()->status_aset);
        $this->assertSame('dilelang', $aLelang->fresh()->status_aset);
    }

    // =========================================================================
    // SIKLUS 7: PEMELIHARAAN BERKALA & PENGUNCIAN AUDIT (LOCK)
    // =========================================================================
    public function test_siklus_07_pemeliharaan_berkala_dan_penguncian_audit(): void
    {
        $aset = $this->buatAsetAktif('FTI-SIM-PMH1', 'AC Ruang Seminar', $this->ruangSeminar, $this->kadepSI);

        // Operator jadwalkan pemeliharaan
        $this->actingAs($this->operator)
            ->post(route('pemeliharaan.store'), [
                'id_aset' => $aset->id_aset,
                'jenis_pemeliharaan' => 'berkala',
                'tanggal_jadwal' => now()->toDateString(),
                'id_pelaksana' => $this->teknisi->id_pengguna,
                'uraian' => 'Cuci filter dan cek freon AC berkala.',
            ])
            ->assertRedirect();

        $jadwal = PemeliharaanAset::latest('id_pemeliharaan')->firstOrFail();
        $this->assertSame('terjadwal', $jadwal->status);

        // Teknisi memilih kerjakan sendiri lalu menyelesaikan pemeliharaan
        $this->actingAs($this->teknisi)
            ->put(route('teknisi.pemeliharaan.update', $jadwal->id_pemeliharaan), [
                'aksi' => 'kerjakan_sendiri',
                'hasil_pemeriksaan' => 'Filter kotor, bisa dicuci internal.',
            ])
            ->assertRedirect();

        $this->actingAs($this->teknisi)
            ->put(route('teknisi.pemeliharaan.update', $jadwal->id_pemeliharaan), [
                'aksi' => 'selesai',
                'status' => 'selesai',
                'tanggal_pelaksanaan' => now()->toDateString(),
                'uraian' => 'Filter dibersihkan, tekanan freon normal.',
                'biaya' => 150000,
            ])
            ->assertRedirect();

        $this->assertSame('selesai', $jadwal->fresh()->status);

        // Jadwal yang sudah selesai terkunci dari penghapusan
        $this->actingAs($this->operator)
            ->delete(route('pemeliharaan.destroy', $jadwal->id_pemeliharaan))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('pemeliharaan_aset', ['id_pemeliharaan' => $jadwal->id_pemeliharaan]);
    }

    // =========================================================================
    // SIKLUS 8: LAPORAN, REKONSILIASI DUA ARAH, PRATINJAU PDF, EXCEL & DIR
    // =========================================================================
    public function test_siklus_08_laporan_rekonsiliasi_dua_arah_pratinjau_dan_ekspor_excel(): void
    {
        // Aset 'dalam_perbaikan' TANPA tiket perbaikan aktif -> harus terdeteksi rekonsiliasi!
        $asetOrphan = $this->buatAsetAktif('FTI-SIM-REK1', 'Server Orphan Perbaikan', $this->ruangLabDev, $this->kadepSI);
        $asetOrphan->update(['status_aset' => 'dalam_perbaikan']);

        $this->actingAs($this->operator)
            ->get(route('laporan.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('daftarSelisih', fn ($list) => collect($list)->contains(
                    fn ($row) => $row['kode_aset'] === 'FTI-SIM-REK1' && $row['data_pembanding'] === 'Tidak ada tiket perbaikan aktif'
                ))
            );

        // Pratinjau laporan PDF Dekan, Wadek II, & Kepala Kantor dapat diakses tanpa bocor link edit Operator
        foreach ([$this->dekan, $this->wadek2] as $pim) {
            $this->actingAs($pim)->get(route('pimpinan.laporan'))->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->where('daftarSelisih', fn ($list) => collect($list)->every(fn ($r) => $r['href'] === null && $r['href_alternatif'] === null))
                );
            $this->actingAs($pim)->get(route('pimpinan.laporan.pratinjau'))->assertOk();
        }

        $this->actingAs($this->kepalaKantor)->get(route('kepala-kantor.laporan'))->assertOk();
        $this->actingAs($this->kepalaKantor)->get(route('kepala-kantor.laporan.pratinjau'))->assertOk();

        // Ekspor Excel .xlsx Master Aset & Lokasi + Cetak PDF DIR Kartu Kendali
        $this->actingAs($this->operator)
            ->get(route('aset.export'))
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $this->actingAs($this->operator)
            ->get(route('lokasi.export'))
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $this->actingAs($this->operator)
            ->get(route('kartu-kendali.pdf'))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    // =========================================================================
    // SIKLUS 9: DASHBOARD PRIBADI 8 PERAN, DOKUMEN BAST PRIBADI & KEAMANAN 403
    // =========================================================================
    public function test_siklus_09_dashboard_pribadi_semua_peran_dokumen_bast_dan_keamanan_silang(): void
    {
        $asetDekan = $this->buatAsetAktif('FTI-SIM-DKN1', 'Laptop Dekan FTI', $this->ruangBergerak, $this->dekan);

        Storage::disk('public')->put('dokumen/BAST-DEKAN-SIM.pdf', '%PDF-1.4 dummy');
        $dokDekan = Dokumen::create([
            'id_aset' => $asetDekan->id_aset,
            'id_pengunggah' => $this->operator->id_pengguna,
            'jenis_dokumen' => 'bast',
            'nama_file' => 'BAST-DEKAN-SIM.pdf',
            'path_file' => 'dokumen/BAST-DEKAN-SIM.pdf',
            'tanggal_unggah' => now(),
        ]);

        // Dekan membuka Dashboard Pribadi (KPI ke-4 bukan 'Usulan saya', melainkan 'Perlu perhatian')
        $this->actingAs($this->dekan)
            ->get(route('pegawai.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('judul', 'Dashboard Pribadi')
                ->where('kpi.3.label', 'Perlu perhatian')
            );

        // Dekan membuka Aset Pribadi dan mengunduh dokumen penetapan BAST (HTTP 200)
        $this->actingAs($this->dekan)->get(route('pegawai.aset'))->assertOk();
        $this->actingAs($this->dekan)->get(route('dokumen.unduh', $dokDekan->id_dokumen))->assertOk();

        // Pegawai lain (bukan PJ aset) ditolak 403 saat mencoba mengunduh BAST aset Dekan
        $this->actingAs($this->pegawaiTK)->get(route('dokumen.unduh', $dokDekan->id_dokumen))->assertForbidden();

        // Uji keamanan akses lintas peran (semua harus 403)
        $this->actingAs($this->pegawaiTK)->get(route('operator.dashboard'))->assertForbidden();
        $this->actingAs($this->pegawaiTK)->get(route('pengguna.index'))->assertForbidden();
        $this->actingAs($this->dekan)->get(route('aset.index'))->assertForbidden();
        $this->actingAs($this->teknisi)->get(route('pimpinan.persetujuan'))->assertForbidden();
        $this->actingAs($this->kadepSI)->get(route('kasi-aset.disposisi'))->assertForbidden();
    }

    // =========================================================================
    // SIKLUS 10: MANAJEMEN AKUN (SUB UNIT NULLABLE, PERAN GANDA), FILTER PJ & PANDUAN
    // =========================================================================
    public function test_siklus_10_manajemen_akun_sub_unit_nullable_filter_pj_dan_panduan(): void
    {
        $unitSI = Unit::where('nama_unit', 'Departemen Sistem Informasi')->firstOrFail();
        $peranPegawai = Peran::where('nama_peran', PeranNama::PEGAWAI)->firstOrFail();

        // Operator membuat akun dosen baru TANPA sub_unit (nullable)
        $this->actingAs($this->operator)
            ->post(route('pengguna.store'), [
                'nama_lengkap' => 'Dr. Simulasi Baru, M.T.',
                'username' => 'simulasibaru',
                'email' => 'simulasibaru@fti.unand.ac.id',
                'nip' => '199009092020091099',
                'id_peran' => $peranPegawai->id_peran,
                'peran' => [$peranPegawai->id_peran],
                'id_unit' => $unitSI->id_unit,
                'id_sub_unit' => null,
                'password' => 'SandiAman123',
                'password_confirmation' => 'SandiAman123',
            ])
            ->assertRedirect(route('pengguna.index'));

        $userBaru = User::where('username', 'simulasibaru')->firstOrFail();
        $this->assertNull($userBaru->id_sub_unit);

        // Assign aset ke user baru -> Operator filter Master Aset berdasarkan PJ & kata kunci nama PJ
        $this->buatAsetAktif('FTI-SIM-PJ1', 'Tablet Uji Simulasi', $this->ruangBergerak, $userBaru);

        $this->actingAs($this->operator)
            ->get(route('aset.index', ['pj' => $userBaru->id_pengguna]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('aset.data', 1)
                ->where('aset.data.0.kode_aset', 'FTI-SIM-PJ1')
            );

        $this->actingAs($this->operator)
            ->get(route('aset.index', ['q' => 'Simulasi Baru']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('aset.data', 1)
                ->where('aset.data.0.kode_aset', 'FTI-SIM-PJ1')
            );

        // Semua 8 peran bisa buka Panduan, hanya Operator yang boleh edit
        $this->actingAs($this->dekan)->get(route('panduan'))->assertOk();
        $this->actingAs($this->dekan)->put(route('panduan.update', 'operator'), [
            'judul' => 'Hack',
            'ringkasan' => 'Hack',
            'langkah' => ['Hack'],
        ])->assertForbidden();
    }

    // =========================================================================
    // SIKLUS 11: EDGE CASES & INTEGRITAS (DUPLIKAT PERBAIKAN, LOG BERSIH)
    // =========================================================================
    public function test_siklus_11_edge_cases_duplikat_perbaikan_dan_aktivitas_dashboard_bersih(): void
    {
        $aset = $this->buatAsetAktif('FTI-SIM-EDGE1', 'Scanner Dokumen', $this->ruangSeminar, $this->kadepSI, 'kurang_baik');

        // Pengajuan perbaikan pertama berhasil
        $this->actingAs($this->kadepSI)
            ->post(route('pemohon.perbaikan.store'), [
                'aksi' => 'kirim',
                'perihal' => 'Perbaikan Scanner 1',
                'items' => [[
                    'id_aset' => $aset->id_aset,
                    'deskripsi_kerusakan' => 'Roller macet',
                    'foto_kerusakan' => UploadedFile::fake()->create('roller.jpg', 50, 'image/jpeg'),
                ]],
            ])
            ->assertRedirect(route('pemohon.perbaikan'));

        // Pengajuan perbaikan kedua untuk aset yang SAMA saat tiket masih aktif harus ditolak validasi
        $this->actingAs($this->kadepSI)
            ->post(route('pemohon.perbaikan.store'), [
                'aksi' => 'kirim',
                'perihal' => 'Perbaikan Scanner Duplikat',
                'items' => [[
                    'id_aset' => $aset->id_aset,
                    'deskripsi_kerusakan' => 'Pengajuan dobel',
                    'foto_kerusakan' => UploadedFile::fake()->create('roller2.jpg', 50, 'image/jpeg'),
                ]],
            ])
            ->assertSessionHasErrors();

        // Aktivitas di Dashboard Operator & Dashboard Pribadi tidak boleh mengandung JSON mentah atau 'Login'/'Logout'
        $this->actingAs($this->operator)
            ->get(route('operator.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('aktivitas', fn ($list) => collect($list)->every(
                    fn ($row) => ! str_starts_with(trim((string) $row['judul']), '{')
                        && ! in_array(strtolower((string) $row['judul']), ['login', 'logout'], true)
                ))
            );

        $this->actingAs($this->kadepSI)
            ->get(route('pegawai.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('aktivitas', fn ($list) => collect($list)->every(
                    fn ($row) => ! str_starts_with(trim((string) $row['judul']), '{')
                        && ! in_array(strtolower((string) $row['judul']), ['login', 'logout'], true)
                ))
            );
    }
}
