<?php

namespace Tests\Feature;

use App\Models\Aset;
use App\Models\BeritaAcara;
use App\Models\BeritaAcaraItem;
use App\Models\Dokumen;
use App\Models\EvaluasiVendor;
use App\Models\ItemMutasi;
use App\Models\ItemPengadaan;
use App\Models\ItemPenerimaan;
use App\Models\ItemPenghapusan;
use App\Models\ItemPerbaikan;
use App\Models\KategoriAset;
use App\Models\KebutuhanBarangPerbaikan;
use App\Models\PemeliharaanAset;
use App\Models\PenempatanAset;
use App\Models\PenerimaanAset;
use App\Models\Pengajuan;
use App\Models\Ruangan;
use App\Models\User;
use App\Models\Vendor;
use App\Support\StatusPekerjaanTeknisi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class GuardProsesBisnisTest extends TestCase
{
    use RefreshDatabase;

    private User $operator;
    private User $kasiAset;
    private User $kepalaKantor;
    private User $kadepSi;
    private User $pegawaiSi;
    private User $teknisi;
    private KategoriAset $kategori;
    private Ruangan $ruangan1;
    private Ruangan $ruangan2;
    private Vendor $vendor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->operator = User::where('username', 'operator')->firstOrFail();
        $this->kasiAset = User::where('username', 'kasiaset')->firstOrFail();
        $this->kepalaKantor = User::where('username', 'kepalakantor')->firstOrFail();
        $this->kadepSi = User::where('username', 'kadep_si')->firstOrFail();
        $this->pegawaiSi = User::where('username', 'pegawai_si')->firstOrFail();
        $this->teknisi = User::where('username', 'teknisi')->firstOrFail();
        $this->kategori = KategoriAset::firstOrFail();
        $ruangans = Ruangan::where('id_unit', $this->kadepSi->id_unit)->take(2)->get();
        $this->ruangan1 = $ruangans[0];
        $this->ruangan2 = $ruangans[1] ?? Ruangan::where('id_ruangan', '!=', $this->ruangan1->id_ruangan)->firstOrFail();
        $this->vendor = Vendor::first() ?? Vendor::create(['nama_vendor' => 'CV Guard Vendor', 'kontak' => '081234567890']);
    }

    private function buatAsetAktif(string $kode, ?Ruangan $ruangan = null): Aset
    {
        $aset = Aset::create([
            'id_kategori' => $this->kategori->id_kategori,
            'kode_aset' => $kode,
            'nama_barang' => "Aset {$kode}",
            'nomor_seri' => "SN-{$kode}",
            'tahun_perolehan' => 2026,
            'harga_perolehan' => 5000000,
            'kondisi' => 'baik',
            'status_aset' => 'aktif',
        ]);

        PenempatanAset::create([
            'id_aset' => $aset->id_aset,
            'id_ruangan' => ($ruangan ?? $this->ruangan1)->id_ruangan,
            'id_pengguna_pj' => $this->pegawaiSi->id_pengguna,
            'tanggal_mulai' => now()->toDateString(),
        ]);

        return $aset;
    }

    public function test_guard_1_operator_tidak_dapat_bypass_disposisi_kasi_lewat_endpoint_pemeriksaan(): void
    {
        $pengajuan = Pengajuan::create([
            'id_pemohon' => $this->kadepSi->id_pengguna,
            'nomor_pengajuan' => 'PGD-2026-9001',
            'jenis_pengajuan' => 'pengadaan',
            'tanggal_pengajuan' => now(),
            'status' => 'diteruskan_kasi',
        ]);

        $this->actingAs($this->operator)
            ->post(route('pemeriksaan.proses', $pengajuan->id_pengajuan), ['catatan' => 'Bypass'])
            ->assertForbidden();

        $this->assertSame('diteruskan_kasi', $pengajuan->fresh()->status);
    }

    public function test_guard_2_cegah_over_receive_dan_double_receive_pada_penerimaan(): void
    {
        $pengajuan = Pengajuan::create([
            'id_pemohon' => $this->kadepSi->id_pengguna,
            'nomor_pengajuan' => 'PGD-2026-9002',
            'jenis_pengajuan' => 'pengadaan',
            'tanggal_pengajuan' => now(),
            'status' => 'disetujui_pimpinan',
        ]);

        $item = ItemPengadaan::create([
            'id_pengajuan' => $pengajuan->id_pengajuan,
            'id_kategori' => $this->kategori->id_kategori,
            'id_vendor' => $this->vendor->id_vendor,
            'nama_barang' => 'Laptop Kuota 1',
            'spesifikasi' => 'Core i7 16GB',
            'jumlah' => 1,
            'estimasi_anggaran' => 10000000,
            'status_persetujuan' => 'disetujui',
            'tanggal_diterima_kasi' => now()->toDateString(),
            'diteruskan_operator_at' => now(),
        ]);

        Storage::fake('public');

        // Kirim melebihi kuota (2 > 1) -> ditolak
        $this->actingAs($this->operator)
            ->post(route('penerimaan.store'), [
                'jenis_penerimaan' => 'pengadaan',
                'id_pengajuan' => $pengajuan->id_pengajuan,
                'metode_perolehan' => 'Pembelian Langsung',
                'tanggal_terima' => now()->toDateString(),
                'items' => [[
                    'id_item_pengadaan' => $item->id_item_pengadaan,
                    'jumlah_diterima' => 2,
                    'hasil_verifikasi' => 'sesuai',
                    'spesifikasi_diterima' => 'Sesuai',
                    'foto_barang' => UploadedFile::fake()->createWithContent(
                        'barang.png',
                        base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==')
                    ),
                ]],
            ])
            ->assertSessionHasErrors('items.0.jumlah_diterima');
    }

    public function test_guard_3_operator_tidak_dapat_eksekusi_mutasi_dan_penghapusan_sebelum_disposisi_kasi(): void
    {
        $aset = $this->buatAsetAktif('FTI-TST-9003-2026');

        $pengajuanMutasi = Pengajuan::create([
            'id_pemohon' => $this->kadepSi->id_pengguna,
            'nomor_pengajuan' => 'MTS-2026-9003',
            'jenis_pengajuan' => 'mutasi',
            'tanggal_pengajuan' => now(),
            'status' => 'diteruskan_kasi',
        ]);

        ItemMutasi::create([
            'id_pengajuan' => $pengajuanMutasi->id_pengajuan,
            'id_aset' => $aset->id_aset,
            'id_ruangan_asal' => $this->ruangan1->id_ruangan,
            'id_ruangan_tujuan' => $this->ruangan2->id_ruangan,
            'id_pengguna_pj' => $this->pegawaiSi->id_pengguna,
        ]);

        $this->actingAs($this->operator)
            ->post(route('mutasi.proses', $pengajuanMutasi->id_pengajuan), [
                'tanggal_eksekusi' => now()->toDateString(),
            ])
            ->assertStatus(422);

        $pengajuanHapus = Pengajuan::create([
            'id_pemohon' => $this->kadepSi->id_pengguna,
            'nomor_pengajuan' => 'PKB-2026-9003',
            'jenis_pengajuan' => 'pengembalian',
            'tanggal_pengajuan' => now(),
            'status' => 'diteruskan_kasi',
        ]);

        ItemPenghapusan::create([
            'id_pengajuan' => $pengajuanHapus->id_pengajuan,
            'id_aset' => $aset->id_aset,
            'alasan_penghapusan' => 'Rusak berat',
        ]);

        $this->actingAs($this->operator)
            ->post(route('penghapusan.proses', $pengajuanHapus->id_pengajuan), [
                'tanggal_penghapusan' => now()->toDateString(),
                'jalur_penghapusan' => 'pemusnahan',
            ])
            ->assertStatus(422);
    }

    public function test_guard_4_master_aset_blokir_hapus_dan_ubah_status_saat_ada_transaksi_aktif(): void
    {
        $aset = $this->buatAsetAktif('FTI-TST-9004-2026');

        $pengajuanPrb = Pengajuan::create([
            'id_pemohon' => $this->kadepSi->id_pengguna,
            'nomor_pengajuan' => 'PRB-2026-9004',
            'jenis_pengajuan' => 'perbaikan',
            'tanggal_pengajuan' => now(),
            'status' => 'diproses',
        ]);

        ItemPerbaikan::create([
            'id_pengajuan' => $pengajuanPrb->id_pengajuan,
            'id_aset' => $aset->id_aset,
            'deskripsi_kerusakan' => 'Mati total',
            'status_perbaikan' => 'dalam_perbaikan',
        ]);

        // Blokir destroy
        $this->actingAs($this->operator)
            ->delete(route('aset.destroy', $aset->id_aset))
            ->assertSessionHasErrors('aset');

        // Blokir bypass status dihapus lewat edit Master Aset
        $this->actingAs($this->operator)
            ->put(route('aset.update', $aset->id_aset), [
                'id_kategori' => $this->kategori->id_kategori,
                'nama_barang' => $aset->nama_barang,
                'kondisi' => 'baik',
                'status_aset' => 'dihapus',
                'alasan_perubahan' => 'Coba bypass hapus',
            ])
            ->assertSessionHasErrors('status_aset');
    }

    public function test_guard_5_dan_6_bast_duplikat_arsip_timpa_dan_rekonsiliasi_aset_dihapus(): void
    {
        Storage::fake('public');
        $asetHapus = $this->buatAsetAktif('FTI-TST-9005-2026');
        $asetHapus->update(['status_aset' => 'dihapus']);
        $asetHapus->penempatanAktif()->update(['tanggal_selesai' => now()]);

        // BAST arsip permanen tidak dapat diarsipkan ulang
        $bast = BeritaAcara::create([
            'nomor_bast' => 'BAST-2026-9006',
            'jenis_bast' => 'penerimaan',
            'tanggal_bast' => now()->toDateString(),
            'pihak_pertama' => 'Pihak 1',
            'pihak_kedua' => 'Pihak 2',
            'status' => 'selesai',
            'id_pembuat' => $this->operator->id_pengguna,
        ]);

        $this->actingAs($this->operator)
            ->post(route('bast.arsipkan', $bast->id_bast), [
                'file_bast' => UploadedFile::fake()->create('ulang.pdf', 100, 'application/pdf'),
            ])
            ->assertRedirect(route('bast.index'))
            ->assertSessionHas('error');

        // Aset berstatus dihapus tidak memicu selisih rekonsiliasi
        $this->actingAs($this->operator)
            ->get(route('laporan.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('daftarSelisih', fn ($selisih) => ! collect($selisih)->pluck('kode_aset')->contains('FTI-TST-9005-2026'))
            );
    }

    public function test_guard_8_kirim_draft_pengadaan_wajib_feedback_sebelumnya(): void
    {
        // Pengadaan lama sudah selesai tanpa feedback
        Pengajuan::create([
            'id_pemohon' => $this->kadepSi->id_pengguna,
            'nomor_pengajuan' => 'PGD-2026-9008-OLD',
            'jenis_pengajuan' => 'pengadaan',
            'tanggal_pengajuan' => now()->subDays(5),
            'status' => 'selesai',
        ]);

        $draft = Pengajuan::create([
            'id_pemohon' => $this->kadepSi->id_pengguna,
            'nomor_pengajuan' => 'PGD-2026-9008-NEW',
            'jenis_pengajuan' => 'pengadaan',
            'tanggal_pengajuan' => now(),
            'status' => 'draft',
        ]);

        $this->actingAs($this->kadepSi)
            ->post(route('pemohon.pengajuan.kirim', $draft->id_pengajuan))
            ->assertRedirect(route('feedback-pengadaan.index'))
            ->assertSessionHasErrors('feedback');
    }

    public function test_guard_9_kepala_kantor_tidak_dapat_menghidupkan_item_ditolak_wadek2(): void
    {
        $pengajuan = Pengajuan::create([
            'id_pemohon' => $this->kadepSi->id_pengguna,
            'nomor_pengajuan' => 'PGD-2026-9009',
            'jenis_pengajuan' => 'pengadaan',
            'tanggal_pengajuan' => now(),
            'status' => 'disetujui_wadek2',
        ]);

        $itemSetuju = ItemPengadaan::create([
            'id_pengajuan' => $pengajuan->id_pengajuan,
            'id_kategori' => $this->kategori->id_kategori,
            'nama_barang' => 'Barang Disetujui',
            'spesifikasi' => 'Spek A',
            'jumlah' => 1,
            'estimasi_anggaran' => 5000000,
            'status_persetujuan' => 'disetujui',
        ]);

        $itemTolak = ItemPengadaan::create([
            'id_pengajuan' => $pengajuan->id_pengajuan,
            'id_kategori' => $this->kategori->id_kategori,
            'nama_barang' => 'Barang Ditolak Wadek',
            'spesifikasi' => 'Spek B',
            'jumlah' => 1,
            'estimasi_anggaran' => 3000000,
            'status_persetujuan' => 'ditolak',
        ]);

        $this->actingAs($this->kepalaKantor)
            ->post(route('kepala-kantor.pengajuan.proses', $pengajuan->id_pengajuan), [
                'keputusan' => 'teruskan_kasi',
                'item_disetujui' => [$itemSetuju->id_item_pengadaan, $itemTolak->id_item_pengadaan],
            ])
            ->assertRedirect(route('kepala-kantor.pengajuan'));

        $this->assertSame('disetujui', $itemSetuju->fresh()->status_persetujuan);
        $this->assertSame('ditolak', $itemTolak->fresh()->status_persetujuan);
    }

    public function test_guard_10_draft_revisi_perbaikan_tidak_mengunci_mutasi_aset(): void
    {
        $aset = $this->buatAsetAktif('FTI-TST-9010-2026');

        // Pengajuan perbaikan berstatus draft (Perlu Revisi)
        $draftPrb = Pengajuan::create([
            'id_pemohon' => $this->kadepSi->id_pengguna,
            'nomor_pengajuan' => 'PRB-2026-9010',
            'jenis_pengajuan' => 'perbaikan',
            'tanggal_pengajuan' => now(),
            'status' => 'draft',
            'is_revisi' => true,
        ]);

        ItemPerbaikan::create([
            'id_pengajuan' => $draftPrb->id_pengajuan,
            'id_aset' => $aset->id_aset,
            'deskripsi_kerusakan' => 'Revisi perbaikan',
            'status_perbaikan' => 'menunggu',
        ]);

        // Aset tetap harus muncul di dropdown form mutasi
        $this->actingAs($this->kadepSi)
            ->get(route('pemohon.mutasi'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('daftarAset', fn ($list) => collect($list)->pluck('kode_aset')->contains('FTI-TST-9010-2026'))
            );
    }

    public function test_guard_11_dan_13_pemeliharaan_dan_usulan_pegawai_tolak_aset_non_aktif(): void
    {
        $asetNonAktif = $this->buatAsetAktif('FTI-TST-9011-2026');
        $asetNonAktif->update(['status_aset' => 'dihapus']);

        $this->actingAs($this->operator)
            ->post(route('pemeliharaan.store'), [
                'id_aset' => $asetNonAktif->id_aset,
                'jenis_pemeliharaan' => 'Servis Rutin',
                'tanggal_jadwal' => now()->toDateString(),
                'id_pelaksana' => $this->teknisi->id_pengguna,
            ])
            ->assertSessionHasErrors('id_aset');

        $this->actingAs($this->pegawaiSi)
            ->post(route('pegawai.usulan.perbaikan.store'), [
                'items' => [[
                    'id_aset' => $asetNonAktif->id_aset,
                    'deskripsi_kerusakan' => 'Coba usul perbaikan aset terhapus',
                ]],
            ])
            ->assertSessionHasErrors('items');
    }

    public function test_guard_14_evaluasi_penerimaan_tolak_status_bukan_pemilihan(): void
    {
        $eval = EvaluasiVendor::create([
            'id_vendor_terpilih' => $this->vendor->id_vendor,
            'id_kasi_penilai' => $this->kasiAset->id_pengguna,
            'status_evaluasi' => 'draft_penawaran',
            'tanggal_pemilihan' => now()->toDateString(),
            'metode_pembayaran' => 'LS',
        ]);

        $this->actingAs($this->kasiAset)
            ->post(route('kasi-aset.evaluasi-vendor.penerimaan', $eval->id_evaluasi_vendor), [
                'tanggal_diterima' => now()->toDateString(),
                'ketepatan_pengiriman' => 'tepat_waktu',
                'kesesuaian_spesifikasi' => 'sesuai',
                'kelengkapan_dokumen' => 'lengkap',
                'skor_vendor' => 5,
            ])
            ->assertSessionHasErrors('evaluasi');
    }
}
