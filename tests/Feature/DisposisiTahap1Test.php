<?php

namespace Tests\Feature;

use App\Models\ItemPengadaan;
use App\Models\KategoriAset;
use App\Models\PenerimaanAset;
use App\Models\Pengajuan;
use App\Models\Peran;
use App\Models\User;
use App\Models\Vendor;
use App\Support\PeranNama;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DisposisiTahap1Test extends TestCase
{
    use RefreshDatabase;

    private function akun(string $namaPeran, array $atribut = []): User
    {
        $peran = Peran::query()->firstOrCreate(['nama_peran' => $namaPeran], ['deskripsi' => $namaPeran]);

        return User::factory()->create(['id_peran' => $peran->id_peran, ...$atribut]);
    }

    public function test_peran_baru_dekan_dan_kasi_aset_memiliki_dashboard_dan_proteksi_akses(): void
    {
        $dekan = $this->akun(PeranNama::DEKAN);
        $kasiAset = $this->akun(PeranNama::KASI_ASET);
        $operator = $this->akun(PeranNama::OPERATOR);

        // Dekan akses dashboard & menu miliknya
        $this->actingAs($dekan)->get('/dekan')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Dashboard/Dekan'));
        $this->actingAs($dekan)->get('/dekan/persetujuan')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Pengajuan/DekanIndex'));
        $this->actingAs($dekan)->get('/dekan/laporan')->assertOk();

        // Kasi Aset akses dashboard, disposisi, monitoring penerimaan, & laporan
        $this->actingAs($kasiAset)->get('/kasi-aset')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Dashboard/KasiAset'));
        $this->actingAs($kasiAset)->get('/kasi-aset/pengajuan')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Pengajuan/KasiAsetIndex'));
        $this->actingAs($kasiAset)->get('/kasi-aset/monitoring-penerimaan')->assertOk()->assertInertia(fn (Assert $p) => $p->component('KasiAset/MonitoringPenerimaan'));
        $this->actingAs($kasiAset)->get('/kasi-aset/laporan')->assertOk();

        // Pemisahan wewenang: Kasi Aset tidak boleh mengakses endpoint input penerimaan milik Operator
        $this->actingAs($kasiAset)->get('/penerimaan')->assertForbidden();
        $this->actingAs($kasiAset)->post('/penerimaan', [])->assertForbidden();

        // Operator tidak boleh mengakses endpoint disposisi Dekan maupun Kasi Aset
        $this->actingAs($operator)->get('/dekan')->assertForbidden();
        $this->actingAs($operator)->get('/kasi-aset')->assertForbidden();
        $this->actingAs($operator)->get('/kasi-aset/monitoring-penerimaan')->assertForbidden();
    }

    public function test_alur_disposisi_atas_ke_bawah_lengkap_hingga_monitoring_kasi_aset(): void
    {
        $pemohon = $this->akun(PeranNama::PEMOHON);
        $dekan = $this->akun(PeranNama::DEKAN);
        $wd2 = $this->akun(PeranNama::PIMPINAN);
        $kakan = $this->akun(PeranNama::KEPALA_KANTOR);
        $kasiAset = $this->akun(PeranNama::KASI_ASET);
        $operator = $this->akun(PeranNama::OPERATOR);

        $kategori = KategoriAset::query()->create(['kode_kategori' => 'KMP', 'nama_kategori' => 'Komputer', 'masa_manfaat_tahun' => 4]);
        $vendor = Vendor::query()->create(['nama_vendor' => 'PT Mitra Teknologi', 'alamat' => 'Padang', 'kontak' => '08120000']);

        // 1. Pemohon mengajukan pengadaan TANPA upload surat permohonan terpisah
        $this->actingAs($pemohon)->post(route('pemohon.pengadaan.store'), [
            'aksi' => 'diajukan',
            'perihal' => 'Pengadaan PC Lab Jaringan',
            'sumber_dana' => 'RKAT FTI 2026',
            'alasan' => 'Penggantian unit usang',
            'items' => [[
                'id_kategori' => $kategori->id_kategori,
                'nama_barang' => 'PC Workstation',
                'spesifikasi' => 'Core i7, 16GB RAM',
                'jumlah' => 2,
                'harga_satuan' => 12000000,
            ]],
        ])->assertRedirect(route('pemohon.pengajuan'));

        $pengajuan = Pengajuan::query()->firstOrFail();
        $this->assertEquals('diajukan', $pengajuan->status);

        // Tidak boleh lompat ke WD II, Kakan, Kasi Aset, atau Operator sebelum Dekan menyetujui
        $this->actingAs($wd2)->post(route('pimpinan.persetujuan.proses', $pengajuan->id_pengajuan), ['keputusan' => 'setujui'])->assertForbidden();
        $this->actingAs($kakan)->post(route('kepala-kantor.pengajuan.proses', $pengajuan->id_pengajuan), ['keputusan' => 'teruskan', 'catatan' => 'Lompat'])->assertForbidden();
        $this->actingAs($kasiAset)->post(route('kasi-aset.pengajuan.proses', $pengajuan->id_pengajuan), ['keputusan' => 'teruskan'])->assertForbidden();
        $this->actingAs($operator)->post(route('pemeriksaan.proses', $pengajuan->id_pengajuan), ['keputusan' => 'teruskan'])->assertForbidden();

        // 2. Dekan (Mengetahui / Approval Umum)
        $this->actingAs($dekan)->post(route('dekan.persetujuan.proses', $pengajuan->id_pengajuan), [
            'keputusan' => 'setujui',
            'catatan' => 'Mengetahui dan setuju diteruskan ke WD II.',
        ])->assertRedirect(route('dekan.persetujuan'));
        $this->assertEquals('disetujui_dekan', $pengajuan->fresh()->status);

        // 3. WD II (Verifikasi & Filter)
        $this->actingAs($wd2)->post(route('pimpinan.persetujuan.proses', $pengajuan->id_pengajuan), [
            'keputusan' => 'setujui',
            'catatan' => 'Anggaran RKAT tersedia, lanjutkan ke Kepala Kantor.',
        ])->assertRedirect(route('pimpinan.persetujuan'));
        $this->assertEquals('disetujui_wd2', $pengajuan->fresh()->status);

        // 4. Kepala Kantor (Meneruskan ke Kasi Aset)
        $this->actingAs($kakan)->post(route('kepala-kantor.pengajuan.proses', $pengajuan->id_pengajuan), [
            'keputusan' => 'teruskan',
            'catatan' => 'Diteruskan ke Kasi Aset & Keuangan untuk eksekusi.',
        ])->assertRedirect(route('kepala-kantor.pengajuan'));
        $this->assertEquals('disetujui_kakan', $pengajuan->fresh()->status);

        // 5. Kasi Aset & Keuangan (Disposisi ke Operator)
        $this->actingAs($kasiAset)->post(route('kasi-aset.pengajuan.proses', $pengajuan->id_pengajuan), [
            'keputusan' => 'teruskan',
            'catatan' => 'Silakan Operator Aset mencatat penerimaan setelah barang tiba.',
        ])->assertRedirect(route('kasi-aset.pengajuan'));
        $this->assertEquals('disetujui_kasi_aset', $pengajuan->fresh()->status);

        // 6. Operator Aset menginput data penerimaan barang
        $itemPengadaan = ItemPengadaan::query()->where('id_pengajuan', $pengajuan->id_pengajuan)->firstOrFail();
        $this->actingAs($operator)->post(route('penerimaan.store'), [
            'id_pengajuan' => $pengajuan->id_pengajuan,
            'id_vendor' => $vendor->id_vendor,
            'tanggal_terima' => now()->toDateString(),
            'nomor_nota' => 'NOTA-FTI-2026-01',
            'catatan' => 'Diterima lengkap dan baik',
            'registrasi_aset' => true,
            'items' => [[
                'id_item_pengadaan' => $itemPengadaan->id_item_pengadaan,
                'jumlah_diterima' => 2,
                'hasil_verifikasi' => 'sesuai',
            ]],
        ])->assertRedirect(route('penerimaan.index'));

        $this->assertEquals('diproses', $pengajuan->fresh()->status);
        $this->assertDatabaseHas('penerimaan_aset', ['nomor_nota' => 'NOTA-FTI-2026-01']);

        // 7. Kasi Aset memantau hasil inputan penerimaan Operator pada halaman monitoring
        $this->actingAs($kasiAset)
            ->get(route('kasi-aset.monitoring-penerimaan'))
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p
                ->component('KasiAset/MonitoringPenerimaan')
                ->where('statistik.total_penerimaan', 1)
                ->where('statistik.aset_teregistrasi', 2)
                ->where('daftarPenerimaan.data.0.nomor_nota', 'NOTA-FTI-2026-01')
                ->where('progresPengadaan.0.persen_realisasi', 100));
    }

    public function test_titipan_pengajuan_pimpinan_via_kakan_dan_kasi_aset_tetap_memakai_alur_sama(): void
    {
        $kakan = $this->akun(PeranNama::KEPALA_KANTOR);
        $kasiAset = $this->akun(PeranNama::KASI_ASET);
        $kategori = KategoriAset::query()->create(['kode_kategori' => 'ELK', 'nama_kategori' => 'Elektronik', 'masa_manfaat_tahun' => 5]);

        $payload = [
            'atas_nama' => 'Dekan FTI Universitas Andalas',
            'perihal' => 'Pengadaan Televisi Ruang Rapat Dekanat',
            'alasan' => 'Kebutuhan presentasi rapat pimpinan',
            'items' => [[
                'id_kategori' => $kategori->id_kategori,
                'nama_barang' => 'Smart TV 65 Inch',
                'spesifikasi' => '4K UHD',
                'jumlah' => 1,
                'harga_satuan' => 14000000,
            ]],
        ];

        $this->actingAs($kakan)->post(route('kepala-kantor.pengajuan.titipan'), $payload)
            ->assertRedirect(route('kepala-kantor.pengajuan'));

        $this->actingAs($kasiAset)->post(route('kasi-aset.pengajuan.titipan'), $payload)
            ->assertRedirect(route('kasi-aset.pengajuan'));

        $semua = Pengajuan::query()->orderBy('id_pengajuan')->get();
        $this->assertCount(2, $semua);
        $this->assertEquals('diajukan', $semua[0]->status);
        $this->assertEquals('diajukan', $semua[1]->status);
        $this->assertStringContainsString('Usulan Pimpinan (Atas Nama): Dekan FTI Universitas Andalas', $semua[0]->keterangan);
    }

    public function test_penolakan_menampilkan_alasan_dan_menghasilkan_pdf_surat_penolakan(): void
    {
        $pemohon = $this->akun(PeranNama::PEMOHON);
        $pemohonLain = $this->akun(PeranNama::PEMOHON);
        $dekan = $this->akun(PeranNama::DEKAN);
        $wd2 = $this->akun(PeranNama::PIMPINAN);
        $kategori = KategoriAset::query()->create(['kode_kategori' => 'KMP', 'nama_kategori' => 'Komputer', 'masa_manfaat_tahun' => 4]);

        $pengajuan = Pengajuan::query()->create([
            'id_pemohon' => $pemohon->id_pengguna,
            'nomor_pengajuan' => 'PGD-2026-0888',
            'jenis_pengajuan' => 'pengadaan',
            'tanggal_pengajuan' => now(),
            'keterangan' => "Perihal: Pengadaan Server Tambahan\nAlasan: Cadangan",
            'status' => 'diajukan',
        ]);
        ItemPengadaan::query()->create([
            'id_pengajuan' => $pengajuan->id_pengajuan,
            'id_kategori' => $kategori->id_kategori,
            'nama_barang' => 'Server Rackmount',
            'spesifikasi' => 'Dual Xeon',
            'jumlah' => 1,
            'estimasi_anggaran' => 80000000,
        ]);

        // Belum ditolak -> cetak surat penolakan harus 422
        $this->actingAs($pemohon)
            ->get(route('pengajuan.surat-penolakan', $pengajuan->id_pengajuan))
            ->assertStatus(422);

        // Dekan setujui -> WD II menolak dengan alasan jelas
        $this->actingAs($dekan)->post(route('dekan.persetujuan.proses', $pengajuan->id_pengajuan), [
            'keputusan' => 'setujui',
            'catatan' => 'Mengetahui',
        ]);

        $alasanTolak = 'Pagu anggaran belanja modal RKAT tahun berjalan sudah teralokasi penuh.';
        $this->actingAs($wd2)->post(route('pimpinan.persetujuan.proses', $pengajuan->id_pengajuan), [
            'keputusan' => 'tolak',
            'catatan' => $alasanTolak,
        ])->assertRedirect(route('pimpinan.persetujuan'));

        // Pemohon melihat alasan penolakan & URL cetak PDF di halaman detail
        $this->actingAs($pemohon)
            ->get(route('pemohon.pengajuan.show', $pengajuan->id_pengajuan))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Pengajuan/Show')
                ->where('pengajuan.status', 'ditolak')
                ->where('pengajuan.info_penolakan.alasan', $alasanTolak)
                ->where('pengajuan.surat_penolakan_url', route('pengajuan.surat-penolakan', $pengajuan->id_pengajuan)));

        // Cetak PDF Surat Penolakan oleh Pemohon berhasil menghasilkan PDF valid
        $pdfResponse = $this->actingAs($pemohon)
            ->get(route('pengajuan.surat-penolakan', $pengajuan->id_pengajuan))
            ->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdfResponse->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF-', $pdfResponse->getContent());

        // Pemohon unit lain tidak berhak mengakses Surat Penolakan
        $this->actingAs($pemohonLain)
            ->get(route('pengajuan.surat-penolakan', $pengajuan->id_pengajuan))
            ->assertForbidden();
    }
}
