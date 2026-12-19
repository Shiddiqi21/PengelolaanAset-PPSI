<?php

namespace Tests\Feature;

use App\Models\Aset;
use App\Models\Dokumen;
use App\Models\Gedung;
use App\Models\ItemMutasi;
use App\Models\ItemPengadaan;
use App\Models\ItemPenghapusan;
use App\Models\ItemPerbaikan;
use App\Models\KategoriAset;
use App\Models\Pengajuan;
use App\Models\Peran;
use App\Models\RiwayatStatusPengajuan;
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

class PengajuanApprovalTest extends TestCase
{
    use RefreshDatabase;

    private function akun(string $namaPeran, array $atribut = []): User
    {
        $peran = Peran::query()->firstOrCreate(['nama_peran' => $namaPeran], ['deskripsi' => $namaPeran]);

        return User::factory()->create(['id_peran' => $peran->id_peran, ...$atribut]);
    }

    private function buatPengajuan(User $pemohon, string $status = 'diajukan', string $jenis = 'pengadaan'): Pengajuan
    {
        $kategori = KategoriAset::query()->firstOrCreate(
            ['kode_kategori' => 'KAT-TEST'],
            ['nama_kategori' => 'Kategori Pengujian', 'masa_manfaat_tahun' => 5]
        );

        $pengajuan = Pengajuan::query()->create([
            'id_pemohon' => $pemohon->id_pengguna,
            'nomor_pengajuan' => 'PGD-2026-' . str_pad((string) rand(1, 9999), 4, '0', STR_PAD_LEFT),
            'jenis_pengajuan' => $jenis,
            'tanggal_pengajuan' => now(),
            'keterangan' => "Perihal: Pengadaan Alat Lab\nUnit: Informatika\nAlasan: Kebutuhan praktikum",
            'status' => $status,
        ]);

        if ($jenis === 'pengadaan') {
            ItemPengadaan::query()->create([
                'id_pengajuan' => $pengajuan->id_pengajuan,
                'id_kategori' => $kategori->id_kategori,
                'nama_barang' => 'Server Komputasi AI',
                'spesifikasi' => 'GPU RTX 4090, 64GB RAM',
                'jumlah' => 1,
                'estimasi_anggaran' => 50000000,
            ]);
        }

        RiwayatStatusPengajuan::query()->create([
            'id_pengajuan' => $pengajuan->id_pengajuan,
            'id_pengguna' => $pemohon->id_pengguna,
            'status_baru' => $status,
            'catatan' => 'Inisiasi pengajuan dalam status ' . $status,
            'waktu' => now(),
        ]);

        return $pengajuan;
    }

    public function test_pemohon_can_view_proposal_list(): void
    {
        $pemohon = $this->akun(PeranNama::PEMOHON);
        $this->buatPengajuan($pemohon, 'diajukan');

        $this->actingAs($pemohon)
            ->get(route('pemohon.pengajuan'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Pengajuan/Index')
                ->has('daftarPengajuan.data', 1)
            );
    }

    public function test_pemohon_can_view_own_proposal_detail(): void
    {
        $pemohon = $this->akun(PeranNama::PEMOHON);
        $pengajuan = $this->buatPengajuan($pemohon, 'diajukan');

        $this->actingAs($pemohon)
            ->get(route('pemohon.pengajuan.show', $pengajuan->id_pengajuan))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Pengajuan/Show')
                ->where('pengajuan.id_pengajuan', $pengajuan->id_pengajuan)
                ->where('pengajuan.nomor_pengajuan', $pengajuan->nomor_pengajuan)
            );
    }

    public function test_pemohon_cannot_view_others_proposal_detail(): void
    {
        $pemohonA = $this->akun(PeranNama::PEMOHON);
        $pemohonB = $this->akun(PeranNama::PEMOHON);
        $pengajuanB = $this->buatPengajuan($pemohonB, 'diajukan');

        $this->actingAs($pemohonA)
            ->get(route('pemohon.pengajuan.show', $pengajuanB->id_pengajuan))
            ->assertForbidden();
    }

    public function test_pemohon_cannot_submit_draft_proposal_without_documents(): void
    {
        $pemohon = $this->akun(PeranNama::PEMOHON);
        $pengajuan = $this->buatPengajuan($pemohon, 'draft');

        $this->actingAs($pemohon)
            ->post(route('pemohon.pengajuan.kirim', $pengajuan->id_pengajuan))
            ->assertRedirect(route('pemohon.pengajuan.show', $pengajuan->id_pengajuan))
            ->assertSessionHasErrors(['status']);

        $pengajuan->refresh();
        $this->assertEquals('draft', $pengajuan->status);
    }

    public function test_pemohon_can_submit_draft_proposal(): void
    {
        $pemohon = $this->akun(PeranNama::PEMOHON);
        $pengajuan = $this->buatPengajuan($pemohon, 'draft');
        $pengajuan->itemPengadaan()->update(['foto_barang_path' => 'dokumen/pengadaan/foto/contoh.jpg']);

        Dokumen::query()->create([
            'id_pengajuan' => $pengajuan->id_pengajuan,
            'id_pengunggah' => $pemohon->id_pengguna,
            'jenis_dokumen' => 'surat_pengajuan',
            'nama_file' => 'surat_pengajuan.pdf',
            'path_file' => 'dokumen/pengadaan/surat_pengajuan.pdf',
            'tanggal_unggah' => now(),
        ]);

        $this->actingAs($pemohon)
            ->post(route('pemohon.pengajuan.kirim', $pengajuan->id_pengajuan))
            ->assertRedirect(route('pemohon.pengajuan.show', $pengajuan->id_pengajuan))
            ->assertSessionHas('status', 'Pengajuan berhasil dikirim.');

        $this->assertDatabaseHas('pengajuan', [
            'id_pengajuan' => $pengajuan->id_pengajuan,
            'status' => 'diajukan',
        ]);

        $this->assertDatabaseHas('riwayat_status_pengajuan', [
            'id_pengajuan' => $pengajuan->id_pengajuan,
            'id_pengguna' => $pemohon->id_pengguna,
            'status_baru' => 'diajukan',
        ]);
    }

    public function test_pemohon_cannot_resubmit_already_submitted_proposal(): void
    {
        $pemohon = $this->akun(PeranNama::PEMOHON);
        $pengajuan = $this->buatPengajuan($pemohon, 'diajukan');

        $this->actingAs($pemohon)
            ->post(route('pemohon.pengajuan.kirim', $pengajuan->id_pengajuan))
            ->assertStatus(422);
    }

    public function test_operator_can_view_pemeriksaan_index(): void
    {
        $operator = $this->akun(PeranNama::OPERATOR);
        $pemohon = $this->akun(PeranNama::PEMOHON);
        $this->buatPengajuan($pemohon, 'disetujui_pimpinan');

        $this->actingAs($operator)
            ->get(route('pemeriksaan.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Pengajuan/PemeriksaanIndex')
                ->has('daftarPemeriksaan.data', 1)
                ->has('daftarPemeriksaan.data.0.riwayat')
            );
    }

    public function test_non_operator_cannot_access_pemeriksaan_index(): void
    {
        $pemohon = $this->akun(PeranNama::PEMOHON);

        $this->actingAs($pemohon)
            ->get(route('pemeriksaan.index'))
            ->assertForbidden();
    }

    private function siapkanVendorDanTerimaKasi(Pengajuan $pengajuan, User $kasiAset): void
    {
        if ($pengajuan->jenis_pengajuan !== 'pengadaan') {
            return;
        }
        $vendor = \App\Models\Vendor::query()->firstOrCreate(
            ['nama_vendor' => 'CV Mitra Pengadaan Test'],
            ['kontak' => '081234567890', 'alamat' => 'Padang']
        );
        $pengajuan->itemPengadaan()
            ->where(function ($q) {
                $q->whereNull('status_persetujuan')->orWhere('status_persetujuan', '!=', 'ditolak');
            })
            ->update(['id_vendor' => $vendor->id_vendor]);

        \App\Models\EvaluasiVendor::query()->create([
            'id_pengajuan' => $pengajuan->id_pengajuan,
            'pengajuan_ids' => [$pengajuan->id_pengajuan],
            'id_vendor_terpilih' => $vendor->id_vendor,
            'id_kasi_aset' => $kasiAset->id_pengguna,
            'kandidat_vendor' => [],
            'harga_penawaran_terpilih' => 10000000,
            'lama_garansi' => '1 Tahun',
            'metode_pembayaran' => 'LS',
            'estimasi_hari_pengiriman' => 7,
            'alasan_pemilihan' => 'Mitra resmi pengadaan.',
            'status_evaluasi' => 'selesai',
            'tanggal_pemilihan' => now(),
            'waktu_evaluasi_penerimaan' => now(),
        ]);
    }

    public function test_kasi_aset_can_dispose_confirmed_proposal_to_operator(): void
    {
        $kasiAset = $this->akun(PeranNama::KASI_ASET);
        $pemohon = $this->akun(PeranNama::PEMOHON);
        $pengajuan = $this->buatPengajuan($pemohon, 'diteruskan_kasi');

        $this->actingAs($kasiAset)
            ->get(route('kasi-aset.disposisi'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Pengajuan/PemeriksaanIndex')
                ->where('modeKasiDisposisi', true)
                ->has('daftarPemeriksaan.data', 1)
            );

        $this->siapkanVendorDanTerimaKasi($pengajuan, $kasiAset);

        $this->actingAs($kasiAset)
            ->post(route('kasi-aset.disposisi.proses', $pengajuan->id_pengajuan), [
                'catatan' => 'Silakan dieksekusi oleh Operator Aset Fakultas.',
            ])
            ->assertRedirect(route('kasi-aset.disposisi'));

        $this->assertDatabaseHas('pengajuan', [
            'id_pengajuan' => $pengajuan->id_pengajuan,
            'status' => 'disetujui_pimpinan',
        ]);

        $this->assertDatabaseHas('riwayat_status_pengajuan', [
            'id_pengajuan' => $pengajuan->id_pengajuan,
            'id_pengguna' => $kasiAset->id_pengguna,
            'status_baru' => 'disetujui_pimpinan',
        ]);

        $this->assertDatabaseHas('log_aktivitas', [
            'aksi' => 'disposisi_kasi_aset',
            'nama_tabel' => 'pengajuan',
            'id_data' => $pengajuan->id_pengajuan,
        ]);
    }

    public function test_kasi_aset_cannot_reprocess_already_disposed_proposal(): void
    {
        $kasiAset = $this->akun(PeranNama::KASI_ASET);
        $pemohon = $this->akun(PeranNama::PEMOHON);
        $pengajuan = $this->buatPengajuan($pemohon, 'diteruskan_kasi');

        $this->siapkanVendorDanTerimaKasi($pengajuan, $kasiAset);

        $this->actingAs($kasiAset)
            ->post(route('kasi-aset.disposisi.proses', $pengajuan->id_pengajuan), [
                'catatan' => 'Disposisi pertama.',
            ])
            ->assertRedirect(route('kasi-aset.disposisi'));

        $this->actingAs($kasiAset)
            ->post(route('kasi-aset.disposisi.proses', $pengajuan->id_pengajuan), [
                'catatan' => 'Mencoba disposisi ulang.',
            ])
            ->assertForbidden();
    }

    public function test_kepala_kantor_can_view_proposals_and_detail(): void
    {
        $kepalaKantor = $this->akun(PeranNama::KEPALA_KANTOR);
        $pemohon = $this->akun(PeranNama::PEMOHON);
        $pengajuan = $this->buatPengajuan($pemohon, 'disetujui_wadek2');

        $this->actingAs($kepalaKantor)
            ->get(route('kepala-kantor.pengajuan'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Pengajuan/KepalaKantorIndex')
                ->has('daftarPengajuan.data')
                ->has('statistik')
            );

        $this->actingAs($kepalaKantor)
            ->get(route('kepala-kantor.pengajuan.show', $pengajuan->id_pengajuan))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Pengajuan/KepalaKantorShow')
                ->where('pengajuan.id_pengajuan', $pengajuan->id_pengajuan)
            );
    }

    public function test_non_kepala_kantor_cannot_access_kepala_kantor_routes(): void
    {
        $pemohon = $this->akun(PeranNama::PEMOHON);

        $this->actingAs($pemohon)
            ->get(route('kepala-kantor.pengajuan'))
            ->assertForbidden();
    }

    public function test_kepala_kantor_can_confirm_and_forward_proposal_to_kasi_aset(): void
    {
        $kepalaKantor = $this->akun(PeranNama::KEPALA_KANTOR);
        $pemohon = $this->akun(PeranNama::PEMOHON);
        $pengajuan = $this->buatPengajuan($pemohon, 'disetujui_wadek2');

        $this->actingAs($kepalaKantor)
            ->post(route('kepala-kantor.pengajuan.proses', $pengajuan->id_pengajuan), [
                'keputusan' => 'teruskan_kasi',
                'catatan' => 'Telah diverifikasi Dekan dan Wadek II, diteruskan ke Kasi Aset.',
            ])
            ->assertRedirect(route('kepala-kantor.pengajuan'))
            ->assertSessionHas('status', 'Pengajuan telah dikonfirmasi dan diteruskan kepada Kasi Aset.');

        $this->assertDatabaseHas('pengajuan', [
            'id_pengajuan' => $pengajuan->id_pengajuan,
            'status' => 'diteruskan_kasi',
        ]);

        $this->assertDatabaseHas('riwayat_status_pengajuan', [
            'id_pengajuan' => $pengajuan->id_pengajuan,
            'id_pengguna' => $kepalaKantor->id_pengguna,
            'status_baru' => 'diteruskan_kasi',
        ]);
    }

    public function test_kepala_kantor_can_return_proposal_for_revision_or_confirm_rejection(): void
    {
        $kepalaKantor = $this->akun(PeranNama::KEPALA_KANTOR);
        $pemohon = $this->akun(PeranNama::PEMOHON);

        $pengajuanRevisi = $this->buatPengajuan($pemohon, 'ditolak_wadek2');

        $this->actingAs($kepalaKantor)
            ->post(route('kepala-kantor.pengajuan.proses', $pengajuanRevisi->id_pengajuan), [
                'keputusan' => 'kembalikan',
                'catatan' => 'Mohon sesuaikan spesifikasi dan pagu anggaran sesuai catatan Wadek II.',
            ])
            ->assertRedirect(route('kepala-kantor.pengajuan'))
            ->assertSessionHas('status', 'Pengajuan telah dikembalikan ke Ketua Departemen untuk diperbaiki/direvisi.');

        $this->assertDatabaseHas('pengajuan', [
            'id_pengajuan' => $pengajuanRevisi->id_pengajuan,
            'status' => 'draft',
        ]);

        $pengajuanTolak = $this->buatPengajuan($pemohon, 'ditolak_wadek2');

        $this->actingAs($kepalaKantor)
            ->post(route('kepala-kantor.pengajuan.proses', $pengajuanTolak->id_pengajuan), [
                'keputusan' => 'konfirmasi_tolak',
                'catatan' => 'Ditolak karena pagu anggaran tahun berjalan telah habis.',
            ])
            ->assertRedirect(route('kepala-kantor.pengajuan'))
            ->assertSessionHas('status', 'Penolakan pengajuan telah dikonfirmasi dan diinformasikan ke Ketua Departemen.');

        $this->assertDatabaseHas('pengajuan', [
            'id_pengajuan' => $pengajuanTolak->id_pengajuan,
            'status' => 'ditolak',
        ]);
    }

    public function test_kepala_kantor_cannot_process_proposal_before_verified_by_wadek2(): void
    {
        $kepalaKantor = $this->akun(PeranNama::KEPALA_KANTOR);
        $pemohon = $this->akun(PeranNama::PEMOHON);
        $pengajuanBaru = $this->buatPengajuan($pemohon, 'diajukan');
        $pengajuanBaruDekan = $this->buatPengajuan($pemohon, 'disetujui_dekan');

        foreach ([$pengajuanBaru, $pengajuanBaruDekan] as $p) {
            $this->actingAs($kepalaKantor)
                ->post(route('kepala-kantor.pengajuan.proses', $p->id_pengajuan), [
                    'keputusan' => 'teruskan_kasi',
                    'catatan' => 'Mencoba memproses sebelum Wadek II memverifikasi.',
                ])
                ->assertForbidden();
        }
    }

    public function test_dekan_and_wadek2_can_view_their_respective_queues_and_details(): void
    {
        $dekan = $this->akun(PeranNama::PIMPINAN_1);
        $wadek2 = $this->akun(PeranNama::PIMPINAN_2);
        $pemohon = $this->akun(PeranNama::PEMOHON);

        $pengajuanDekan = $this->buatPengajuan($pemohon, 'diajukan');
        $pengajuanWadek = $this->buatPengajuan($pemohon, 'disetujui_dekan');

        $this->actingAs($dekan)
            ->get(route('pimpinan.persetujuan'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Pengajuan/PimpinanIndex')
                ->where('tabAktif', 'menunggu')
                ->where('peranPimpinan', 'dekan')
                ->has('daftarPersetujuan.data', 1)
                ->where('daftarPersetujuan.data.0.id_pengajuan', $pengajuanDekan->id_pengajuan)
            );

        $this->actingAs($dekan)
            ->get(route('pimpinan.persetujuan.show', $pengajuanDekan->id_pengajuan))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Pengajuan/PimpinanShow')
                ->where('pengajuan.id_pengajuan', $pengajuanDekan->id_pengajuan)
                ->where('dapatDiputuskan', true)
                ->where('peranPimpinan', 'dekan')
            );

        $this->actingAs($wadek2)
            ->get(route('pimpinan.persetujuan'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Pengajuan/PimpinanIndex')
                ->where('tabAktif', 'menunggu')
                ->where('peranPimpinan', 'wadek2')
                ->has('daftarPersetujuan.data', 1)
                ->where('daftarPersetujuan.data.0.id_pengajuan', $pengajuanWadek->id_pengajuan)
            );

        $this->actingAs($wadek2)
            ->get(route('pimpinan.persetujuan.show', $pengajuanWadek->id_pengajuan))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Pengajuan/PimpinanShow')
                ->where('pengajuan.id_pengajuan', $pengajuanWadek->id_pengajuan)
                ->where('dapatDiputuskan', true)
                ->where('peranPimpinan', 'wadek2')
            );
    }

    public function test_pimpinan_tabs_filter_proposals_correctly(): void
    {
        $dekan = $this->akun(PeranNama::PIMPINAN_1);
        $pemohon = $this->akun(PeranNama::PEMOHON);

        $pengajuanMenunggu = $this->buatPengajuan($pemohon, 'diajukan');
        $pengajuanDisetujui = $this->buatPengajuan($pemohon, 'disetujui_pimpinan');
        $pengajuanDitolak = $this->buatPengajuan($pemohon, 'ditolak');
        $pengajuanDraft = $this->buatPengajuan($pemohon, 'draft');

        $this->actingAs($dekan)
            ->get(route('pimpinan.persetujuan', ['tab' => 'menunggu']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Pengajuan/PimpinanIndex')
                ->where('tabAktif', 'menunggu')
                ->has('daftarPersetujuan.data', 1)
                ->where('daftarPersetujuan.data.0.id_pengajuan', $pengajuanMenunggu->id_pengajuan)
            );

        $this->actingAs($dekan)
            ->get(route('pimpinan.persetujuan', ['tab' => 'riwayat']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Pengajuan/PimpinanIndex')
                ->where('tabAktif', 'riwayat')
                ->has('daftarPersetujuan.data', 2)
            );

        $this->actingAs($dekan)
            ->get(route('pimpinan.persetujuan', ['tab' => 'semua']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Pengajuan/PimpinanIndex')
                ->where('tabAktif', 'semua')
                ->has('daftarPersetujuan.data', 3)
            );
    }

    public function test_operator_tabs_filter_correctly(): void
    {
        $operator = $this->akun(PeranNama::OPERATOR);
        $pemohon = $this->akun(PeranNama::PEMOHON);

        $pengajuanSiapEksekusi = $this->buatPengajuan($pemohon, 'disetujui_pimpinan');
        $pengajuanDiajukan = $this->buatPengajuan($pemohon, 'diajukan');
        $pengajuanDraft = $this->buatPengajuan($pemohon, 'draft');

        $this->actingAs($operator)
            ->get(route('pemeriksaan.index', ['tab' => 'antrean']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Pengajuan/PemeriksaanIndex')
                ->where('tabAktif', 'antrean')
                ->has('daftarPemeriksaan.data', 1)
                ->where('daftarPemeriksaan.data.0.id_pengajuan', $pengajuanSiapEksekusi->id_pengajuan)
            );

        $this->actingAs($operator)
            ->get(route('pemeriksaan.index', ['tab' => 'semua']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Pengajuan/PemeriksaanIndex')
                ->where('tabAktif', 'semua')
                ->has('daftarPemeriksaan.data', 2)
            );
    }

    public function test_non_pimpinan_cannot_access_persetujuan(): void
    {
        $operator = $this->akun(PeranNama::OPERATOR);

        $this->actingAs($operator)
            ->get(route('pimpinan.persetujuan'))
            ->assertForbidden();
    }

    public function test_dekan_approval_routes_directly_to_wadek2_and_wadek2_accepts(): void
    {
        $dekan = $this->akun(PeranNama::PIMPINAN_1);
        $wadek2 = $this->akun(PeranNama::PIMPINAN_2);
        $pemohon = $this->akun(PeranNama::PEMOHON);
        $pengajuan = $this->buatPengajuan($pemohon, 'diajukan');

        $this->actingAs($dekan)
            ->post(route('pimpinan.persetujuan.proses', $pengajuan->id_pengajuan), [
                'keputusan' => 'setujui',
                'catatan' => 'Disetujui Dekan, arahkan ke Wakil Dekan II.',
            ])
            ->assertRedirect(route('pimpinan.persetujuan'))
            ->assertSessionHas('status', 'Pengajuan disetujui Dekan dan langsung diarahkan ke Wakil Dekan II untuk verifikasi.');

        $this->assertDatabaseHas('pengajuan', [
            'id_pengajuan' => $pengajuan->id_pengajuan,
            'status' => 'disetujui_dekan',
        ]);

        $this->actingAs($wadek2)
            ->post(route('pimpinan.persetujuan.proses', $pengajuan->id_pengajuan), [
                'keputusan' => 'setujui',
                'catatan' => 'Anggaran RKAT tersedia, diteruskan ke Kepala Kantor.',
            ])
            ->assertRedirect(route('pimpinan.persetujuan'))
            ->assertSessionHas('status', 'Pengajuan disetujui Wakil Dekan II dan didisposisikan ke Kepala Kantor untuk diteruskan ke Kasi Aset.');

        $this->assertDatabaseHas('pengajuan', [
            'id_pengajuan' => $pengajuan->id_pengajuan,
            'status' => 'disetujui_wadek2',
        ]);
    }

    public function test_rejection_by_dekan_or_wadek2_still_flows_through_wadek2_and_kepala_kantor(): void
    {
        $dekan = $this->akun(PeranNama::PIMPINAN_1);
        $wadek2 = $this->akun(PeranNama::PIMPINAN_2);
        $kepalaKantor = $this->akun(PeranNama::KEPALA_KANTOR);
        $pemohon = $this->akun(PeranNama::PEMOHON);

        $pengajuanA = $this->buatPengajuan($pemohon, 'diajukan');

        $this->actingAs($dekan)
            ->post(route('pimpinan.persetujuan.proses', $pengajuanA->id_pengajuan), [
                'keputusan' => 'tolak',
                'catatan' => 'Belum masuk prioritas semester ini.',
            ])
            ->assertRedirect(route('pimpinan.persetujuan'))
            ->assertSessionHas('status', 'Penolakan Dekan telah dicatat dan diarahkan ke Wakil Dekan II serta Kepala Kantor.');

        $this->assertEquals('ditolak_dekan', $pengajuanA->fresh()->status);

        $this->actingAs($wadek2)
            ->post(route('pimpinan.persetujuan.proses', $pengajuanA->id_pengajuan), [
                'keputusan' => 'tolak',
                'catatan' => 'Diteruskan ke Kepala Kantor untuk pengembalian ke Kadep.',
            ])
            ->assertRedirect(route('pimpinan.persetujuan'));

        $this->assertEquals('ditolak_wadek2', $pengajuanA->fresh()->status);

        $this->actingAs($kepalaKantor)
            ->post(route('kepala-kantor.pengajuan.proses', $pengajuanA->id_pengajuan), [
                'keputusan' => 'konfirmasi_tolak',
                'catatan' => 'Penolakan telah dikonfirmasi oleh Kepala Kantor kepada Ketua Departemen.',
            ])
            ->assertRedirect(route('kepala-kantor.pengajuan'));

        $this->assertEquals('ditolak', $pengajuanA->fresh()->status);

        $pengajuanB = $this->buatPengajuan($pemohon, 'disetujui_dekan');

        $this->actingAs($wadek2)
            ->post(route('pimpinan.persetujuan.proses', $pengajuanB->id_pengajuan), [
                'keputusan' => 'tolak',
                'catatan' => 'Rincian harga satuan melebihi standar biaya masukan.',
            ])
            ->assertRedirect(route('pimpinan.persetujuan'));

        $this->assertEquals('ditolak_wadek2', $pengajuanB->fresh()->status);

        $this->actingAs($kepalaKantor)
            ->post(route('kepala-kantor.pengajuan.proses', $pengajuanB->id_pengajuan), [
                'keputusan' => 'kembalikan',
                'catatan' => 'Silakan revisi RAB sesuai catatan Wakil Dekan II.',
            ])
            ->assertRedirect(route('kepala-kantor.pengajuan'));

        $this->assertEquals('draft', $pengajuanB->fresh()->status);
        $this->assertTrue($pengajuanB->fresh()->is_revisi);
    }

    public function test_wadek2_cannot_process_proposal_before_dekan_decides(): void
    {
        $wadek2 = $this->akun(PeranNama::PIMPINAN_2);
        $pemohon = $this->akun(PeranNama::PEMOHON);
        $pengajuan = $this->buatPengajuan($pemohon, 'diajukan');

        $this->actingAs($wadek2)
            ->get(route('pimpinan.persetujuan.show', $pengajuan->id_pengajuan))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Pengajuan/PimpinanShow')
                ->where('pengajuan.id_pengajuan', $pengajuan->id_pengajuan)
                ->where('dapatDiputuskan', false)
            );

        $this->actingAs($wadek2)
            ->post(route('pimpinan.persetujuan.proses', $pengajuan->id_pengajuan), [
                'keputusan' => 'setujui',
                'catatan' => 'Mencoba mendahului Dekan.',
            ])
            ->assertForbidden();
    }

    public function test_dekan_cannot_process_already_decided_proposal(): void
    {
        $dekan = $this->akun(PeranNama::PIMPINAN_1);
        $pemohon = $this->akun(PeranNama::PEMOHON);
        $pengajuan = $this->buatPengajuan($pemohon, 'disetujui_pimpinan');

        $this->actingAs($dekan)
            ->get(route('pimpinan.persetujuan.show', $pengajuan->id_pengajuan))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Pengajuan/PimpinanShow')
                ->where('dapatDiputuskan', false)
            );

        $this->actingAs($dekan)
            ->post(route('pimpinan.persetujuan.proses', $pengajuan->id_pengajuan), [
                'keputusan' => 'setujui',
                'catatan' => 'Mencoba persetujuan ulang.',
            ])
            ->assertForbidden();
    }

    public function test_detail_view_supports_all_proposal_types(): void
    {
        $pemohon = $this->akun(PeranNama::PEMOHON);
        $unit = Unit::query()->first();
        $subUnit = SubUnit::query()->first();
        $kategori = KategoriAset::query()->firstOrCreate(
            ['kode_kategori' => 'KAT-PC'],
            ['nama_kategori' => 'Komputer', 'masa_manfaat_tahun' => 4]
        );

        $gedung = Gedung::query()->firstOrCreate(
            ['kode_gedung' => 'GD-TEST'],
            ['nama_gedung' => 'Gedung Uji']
        );

        $ruangan = Ruangan::query()->create([
            'id_gedung' => $gedung->id_gedung,
            'id_unit' => $unit->id_unit,
            'id_sub_unit' => $subUnit->id_sub_unit,
            'lantai' => 1,
            'nomor_ruangan' => 'R-101',
            'nama_ruangan' => 'Ruang Dosen',
        ]);

        $aset = Aset::query()->create([
            'id_kategori' => $kategori->id_kategori,
            'kode_aset' => 'AST-TEST-001',
            'nama_barang' => 'Laptop ThinkPad',
            'spesifikasi' => 'Core i7',
            'kondisi' => 'baik',
            'status_aset' => 'aktif',
            'tahun_perolehan' => 2024,
            'harga_perolehan' => 15000000,
        ]);

        $pengajuanPerbaikan = $this->buatPengajuan($pemohon, 'diajukan', 'perbaikan');
        ItemPerbaikan::query()->create([
            'id_pengajuan' => $pengajuanPerbaikan->id_pengajuan,
            'id_aset' => $aset->id_aset,
            'deskripsi_kerusakan' => 'Layar bergaris',
            'estimasi_biaya' => 2500000,
            'status_perbaikan' => 'menunggu',
        ]);

        $pengajuanMutasi = $this->buatPengajuan($pemohon, 'diajukan', 'mutasi');
        ItemMutasi::query()->create([
            'id_pengajuan' => $pengajuanMutasi->id_pengajuan,
            'id_aset' => $aset->id_aset,
            'id_ruangan_tujuan' => $ruangan->id_ruangan,
            'id_pengguna_pj' => $pemohon->id_pengguna,
        ]);

        $pengajuanPenghapusan = $this->buatPengajuan($pemohon, 'diajukan', 'penghapusan');
        ItemPenghapusan::query()->create([
            'id_pengajuan' => $pengajuanPenghapusan->id_pengajuan,
            'id_aset' => $aset->id_aset,
            'jalur_penghapusan' => 'penjualan',
            'nilai_penjualan' => 1000000,
            'catatan_tim_penilai' => 'Kondisi rusak berat',
        ]);

        $this->actingAs($pemohon)
            ->get(route('pemohon.pengajuan.show', $pengajuanPerbaikan->id_pengajuan))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Pengajuan/Show')
                ->where('pengajuan.jenis_pengajuan', 'perbaikan')
                ->has('pengajuan.items', 1)
            );

        $this->actingAs($pemohon)
            ->get(route('pemohon.pengajuan.show', $pengajuanMutasi->id_pengajuan))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Pengajuan/Show')
                ->where('pengajuan.jenis_pengajuan', 'mutasi')
                ->has('pengajuan.items', 1)
            );

        $this->actingAs($pemohon)
            ->get(route('pemohon.pengajuan.show', $pengajuanPenghapusan->id_pengajuan))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Pengajuan/Show')
                ->where('pengajuan.jenis_pengajuan', 'penghapusan')
                ->has('pengajuan.items', 1)
            );
    }

    public function test_draft_proposals_are_hidden_from_operator_kepala_kantor_and_pimpinan(): void
    {
        $pemohon = $this->akun(PeranNama::PEMOHON);
        $operator = $this->akun(PeranNama::OPERATOR);
        $kepalaKantor = $this->akun(PeranNama::KEPALA_KANTOR);
        $pimpinan = $this->akun(PeranNama::PIMPINAN);

        $draftPengajuan = $this->buatPengajuan($pemohon, 'draft');

        $this->actingAs($operator)
            ->get(route('pemeriksaan.index', ['tab' => 'semua']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Pengajuan/PemeriksaanIndex')
                ->has('daftarPemeriksaan.data', 0)
            );

        $this->actingAs($kepalaKantor)
            ->get(route('kepala-kantor.pengajuan'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Pengajuan/KepalaKantorIndex')
                ->has('daftarPengajuan.data', 0)
            );

        $this->actingAs($kepalaKantor)
            ->get(route('kepala-kantor.pengajuan.show', $draftPengajuan->id_pengajuan))
            ->assertNotFound();

        $this->actingAs($pimpinan)
            ->get(route('pimpinan.persetujuan', ['tab' => 'semua']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Pengajuan/PimpinanIndex')
                ->has('daftarPersetujuan.data', 0)
            );

        $this->actingAs($pimpinan)
            ->get(route('pimpinan.persetujuan.show', $draftPengajuan->id_pengajuan))
            ->assertNotFound();
    }

    public function test_draft_vs_perlu_revisi_differentiation(): void
    {
        $pemohon = $this->akun(PeranNama::PEMOHON);
        $kepalaKantor = $this->akun(PeranNama::KEPALA_KANTOR);

        $drafMurni = $this->buatPengajuan($pemohon, 'draft');
        $this->assertFalse($drafMurni->is_revisi);

        $this->actingAs($pemohon)
            ->get(route('pemohon.pengajuan.show', $drafMurni->id_pengajuan))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Pengajuan/Show')
                ->where('pengajuan.status_label', 'Draf')
                ->where('pengajuan.is_revisi', false)
            );

        $usulanRevisi = $this->buatPengajuan($pemohon, 'ditolak_wadek2');
        $this->actingAs($kepalaKantor)
            ->post(route('kepala-kantor.pengajuan.proses', $usulanRevisi->id_pengajuan), [
                'keputusan' => 'kembalikan',
                'catatan' => 'Mohon sesuaikan rincian harga satuan.',
            ]);

        $usulanRevisi->refresh();
        $this->assertEquals('draft', $usulanRevisi->status);
        $this->assertTrue($usulanRevisi->is_revisi);

        $this->actingAs($pemohon)
            ->get(route('pemohon.pengajuan.show', $usulanRevisi->id_pengajuan))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Pengajuan/Show')
                ->where('pengajuan.status_label', 'Perlu Revisi')
                ->where('pengajuan.is_revisi', true)
                ->where('pengajuan.catatan_revisi_terakhir', 'Dikembalikan untuk revisi oleh Kepala Kantor kepada Ketua Departemen: Mohon sesuaikan rincian harga satuan.')
            );
    }

    public function test_dokumen_download_and_authorization(): void
    {
        Storage::fake('public');

        $pemohon = $this->akun(PeranNama::PEMOHON);
        $operator = $this->akun(PeranNama::OPERATOR);
        $unrelatedUser = $this->akun(PeranNama::PEMOHON);

        $pengajuan = $this->buatPengajuan($pemohon, 'diajukan');

        $fileContent = 'PDF TEST CONTENT';
        $path = 'dokumen/pengadaan/test_rab.pdf';
        Storage::disk('public')->put($path, $fileContent);

        $dokumen = Dokumen::query()->create([
            'id_pengajuan' => $pengajuan->id_pengajuan,
            'id_pengunggah' => $pemohon->id_pengguna,
            'jenis_dokumen' => 'surat_pengajuan',
            'nama_file' => 'test_rab.pdf',
            'path_file' => $path,
            'tanggal_unggah' => now(),
        ]);

        $this->actingAs($pemohon)
            ->get(route('dokumen.unduh', $dokumen->id_dokumen))
            ->assertOk();

        $this->actingAs($operator)
            ->get(route('dokumen.unduh', $dokumen->id_dokumen))
            ->assertOk();

        $this->actingAs($unrelatedUser)
            ->get(route('dokumen.unduh', $dokumen->id_dokumen))
            ->assertForbidden();
    }

    public function test_pemohon_can_edit_draft_and_revisi_proposal(): void
    {
        $pemohon = $this->akun(PeranNama::PEMOHON);

        $pengajuan = $this->buatPengajuan($pemohon, 'draft');
        $kategori = KategoriAset::query()->first();

        $this->actingAs($pemohon)
            ->get(route('pemohon.pengajuan.edit', $pengajuan->id_pengajuan))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Pengadaan/Edit')
                ->where('pengajuan.id_pengajuan', $pengajuan->id_pengajuan)
                ->where('pengajuan.status', 'draft')
                ->where('pengajuan.is_revisi', false)
            );

        $this->actingAs($pemohon)
            ->put(route('pemohon.pengajuan.update', $pengajuan->id_pengajuan), [
                'aksi' => 'draft',
                'perihal' => 'Pengadaan Server AI Lab Terpadu (Revisi Spek)',
                'sumber_dana' => 'BOPTN 2026',
                'alasan' => 'Dukungan riset mahasiswa semester akhir.',
                'items' => [
                    [
                        'id_kategori' => $kategori->id_kategori,
                        'nama_barang' => 'Server GPU RTX 4090 Dual',
                        'spesifikasi' => '128GB RAM, 2TB NVMe',
                        'jumlah' => 2,
                        'harga_satuan' => 60000000,
                    ],
                ],
            ])
            ->assertRedirect(route('pemohon.pengajuan.show', $pengajuan->id_pengajuan))
            ->assertSessionHas('status', 'Perubahan draf pengajuan pengadaan berhasil disimpan.');

        $pengajuan->refresh();
        $this->assertEquals('draft', $pengajuan->status);
        $this->assertDatabaseHas('item_pengadaan', [
            'id_pengajuan' => $pengajuan->id_pengajuan,
            'nama_barang' => 'Server GPU RTX 4090 Dual',
            'jumlah' => 2,
        ]);
        $this->assertEquals(1, RiwayatStatusPengajuan::where('id_pengajuan', $pengajuan->id_pengajuan)->count());

        Storage::fake('public');
        $this->actingAs($pemohon)
            ->put(route('pemohon.pengajuan.update', $pengajuan->id_pengajuan), [
                'aksi' => 'diajukan',
                'perihal' => 'Pengadaan Server AI Lab Terpadu (Final)',
                'sumber_dana' => 'BOPTN 2026',
                'alasan' => 'Dukungan riset mahasiswa semester akhir.',
                'items' => [
                    [
                        'id_kategori' => $kategori->id_kategori,
                        'nama_barang' => 'Server GPU RTX 4090 Dual',
                        'spesifikasi' => '128GB RAM, 2TB NVMe',
                        'foto_barang' => UploadedFile::fake()->create('server_gpu.jpg', 50, 'image/jpeg'),
                        'jumlah' => 2,
                        'harga_satuan' => 60000000,
                    ],
                ],
                'lampiran' => [
                    UploadedFile::fake()->create('surat_pengajuan_final.pdf', 200, 'application/pdf'),
                ],
            ])
            ->assertRedirect(route('pemohon.pengajuan.show', $pengajuan->id_pengajuan))
            ->assertSessionHas('status', 'Pengajuan pengadaan berhasil dikirim.');

        $pengajuan->refresh();
        $this->assertEquals('diajukan', $pengajuan->status);
        $this->assertEquals(2, RiwayatStatusPengajuan::where('id_pengajuan', $pengajuan->id_pengajuan)->count());
    }

    public function test_pemohon_cannot_edit_non_draft_proposal_or_others_proposal(): void
    {
        $pemohonA = $this->akun(PeranNama::PEMOHON);
        $pemohonB = $this->akun(PeranNama::PEMOHON);

        $pengajuanDiajukan = $this->buatPengajuan($pemohonA, 'diajukan');
        $pengajuanB = $this->buatPengajuan($pemohonB, 'draft');
        $kategori = KategoriAset::query()->first();

        $this->actingAs($pemohonA)
            ->get(route('pemohon.pengajuan.edit', $pengajuanDiajukan->id_pengajuan))
            ->assertForbidden();

        $this->actingAs($pemohonA)
            ->put(route('pemohon.pengajuan.update', $pengajuanDiajukan->id_pengajuan), [
                'aksi' => 'draft',
                'perihal' => 'Edit Coba',
                'sumber_dana' => 'RKAT',
                'alasan' => 'Coba',
                'items' => [
                    [
                        'id_kategori' => $kategori->id_kategori,
                        'nama_barang' => 'Barang Coba',
                        'spesifikasi' => 'Spek',
                        'jumlah' => 1,
                        'harga_satuan' => 1000,
                    ],
                ],
            ])
            ->assertForbidden();

        $this->actingAs($pemohonA)
            ->get(route('pemohon.pengajuan.edit', $pengajuanB->id_pengajuan))
            ->assertForbidden();

        $this->actingAs($pemohonA)
            ->put(route('pemohon.pengajuan.update', $pengajuanB->id_pengajuan), [
                'aksi' => 'draft',
                'perihal' => 'Edit Coba',
                'sumber_dana' => 'RKAT',
                'alasan' => 'Coba',
                'items' => [
                    [
                        'id_kategori' => $kategori->id_kategori,
                        'nama_barang' => 'Barang Coba',
                        'spesifikasi' => 'Spek',
                        'jumlah' => 1,
                        'harga_satuan' => 1000,
                    ],
                ],
            ])
            ->assertForbidden();
    }

    public function test_strict_hierarchical_queues_dekan_wadek2_kepala_kantor_kasi_aset_operator(): void
    {
        $pemohon = $this->akun(PeranNama::PEMOHON);
        $dekan = $this->akun(PeranNama::PIMPINAN_1);
        $wadek2 = $this->akun(PeranNama::PIMPINAN_2);
        $kepalaKantor = $this->akun(PeranNama::KEPALA_KANTOR);
        $kasiAset = $this->akun(PeranNama::KASI_ASET);
        $operator = $this->akun(PeranNama::OPERATOR);

        $pengajuan = $this->buatPengajuan($pemohon, 'diajukan');

        $this->actingAs($dekan)
            ->get(route('pimpinan.persetujuan', ['tab' => 'menunggu']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('daftarPersetujuan.data.0.id_pengajuan', $pengajuan->id_pengajuan)
            );

        $this->actingAs($wadek2)
            ->get(route('pimpinan.persetujuan', ['tab' => 'menunggu']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('daftarPersetujuan.data', 0));

        $this->actingAs($kepalaKantor)
            ->get(route('kepala-kantor.pengajuan', ['tab' => 'menunggu']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('daftarPengajuan.data', 0));

        $this->actingAs($operator)
            ->get(route('pemeriksaan.index', ['tab' => 'antrean']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('daftarPemeriksaan.data', 0));

        $this->actingAs($dekan)
            ->post(route('pimpinan.persetujuan.proses', $pengajuan->id_pengajuan), [
                'keputusan' => 'setujui',
                'catatan' => 'Disetujui Dekan.',
            ]);

        $this->actingAs($wadek2)
            ->get(route('pimpinan.persetujuan', ['tab' => 'menunggu']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('daftarPersetujuan.data.0.id_pengajuan', $pengajuan->id_pengajuan)
            );

        $this->actingAs($wadek2)
            ->post(route('pimpinan.persetujuan.proses', $pengajuan->id_pengajuan), [
                'keputusan' => 'setujui',
                'catatan' => 'Diverifikasi Wadek II.',
            ]);

        $this->actingAs($kepalaKantor)
            ->get(route('kepala-kantor.pengajuan', ['tab' => 'menunggu']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('daftarPengajuan.data.0.id_pengajuan', $pengajuan->id_pengajuan)
            );

        $this->actingAs($kepalaKantor)
            ->post(route('kepala-kantor.pengajuan.proses', $pengajuan->id_pengajuan), [
                'keputusan' => 'teruskan_kasi',
                'catatan' => 'Diteruskan ke Kasi Aset.',
            ]);

        $this->actingAs($kasiAset)
            ->get(route('kasi-aset.disposisi', ['tab' => 'antrean']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('daftarPemeriksaan.data.0.id_pengajuan', $pengajuan->id_pengajuan)
            );

        $this->siapkanVendorDanTerimaKasi($pengajuan, $kasiAset);

        $this->actingAs($kasiAset)
            ->post(route('kasi-aset.disposisi.proses', $pengajuan->id_pengajuan), [
                'catatan' => 'Silakan dieksekusi oleh Operator.',
            ]);

        $this->actingAs($operator)
            ->get(route('pemeriksaan.index', ['tab' => 'antrean']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('daftarPemeriksaan.data.0.id_pengajuan', $pengajuan->id_pengajuan)
            );
    }

    public function test_submission_requires_attachment_when_diajukan(): void
    {
        $pemohon = $this->akun(PeranNama::PEMOHON);
        $kategori = KategoriAset::query()->firstOrCreate(
            ['kode_kategori' => 'KAT-TEST'],
            ['nama_kategori' => 'Kategori Pengujian', 'masa_manfaat_tahun' => 5]
        );

        $this->actingAs($pemohon)
            ->post('/pemohon/pengajuan/pengadaan', [
                'aksi' => 'diajukan',
                'perihal' => 'Pengadaan Tanpa Lampiran',
                'sumber_dana' => 'RKAT',
                'alasan' => 'Coba',
                'items' => [
                    [
                        'id_kategori' => $kategori->id_kategori,
                        'nama_barang' => 'Barang',
                        'spesifikasi' => 'Spek',
                        'jumlah' => 1,
                        'harga_satuan' => 1000,
                    ],
                ],
            ])
            ->assertSessionHasErrors(['lampiran']);

        $pengajuan = $this->buatPengajuan($pemohon, 'draft');

        $this->actingAs($pemohon)
            ->put(route('pemohon.pengajuan.update', $pengajuan->id_pengajuan), [
                'aksi' => 'diajukan',
                'perihal' => 'Kirim Tanpa Lampiran',
                'sumber_dana' => 'RKAT',
                'alasan' => 'Coba',
                'items' => [
                    [
                        'id_kategori' => $kategori->id_kategori,
                        'nama_barang' => 'Barang',
                        'spesifikasi' => 'Spek',
                        'jumlah' => 1,
                        'harga_satuan' => 1000,
                    ],
                ],
            ])
            ->assertSessionHasErrors(['lampiran']);
    }

    public function test_pegawai_can_propose_to_kepala_unit_and_kepala_unit_submits_to_faculty(): void
    {
        $unit = Unit::query()->create([
            'nama_unit' => 'Departemen Sistem Informasi',
            'jenis_unit' => 'departemen',
        ]);
        $subUnit = SubUnit::query()->create([
            'id_unit' => $unit->id_unit,
            'nama_sub_unit' => 'Lab Enterprise',
            'jenis_sub_unit' => 'laboratorium',
        ]);

        $pegawai = $this->akun(PeranNama::PEGAWAI, [
            'id_unit' => $unit->id_unit,
            'id_sub_unit' => $subUnit->id_sub_unit,
            'nama_lengkap' => 'Dr. Maya Sari',
        ]);

        $kepalaUnit = $this->akun(PeranNama::PEMOHON, [
            'id_unit' => $unit->id_unit,
            'id_sub_unit' => $subUnit->id_sub_unit,
            'nama_lengkap' => 'Dr. Andi Pratama',
        ]);

        $kategori = KategoriAset::query()->firstOrCreate(
            ['kode_kategori' => 'KAT-UNIT'],
            ['nama_kategori' => 'Peralatan Lab', 'masa_manfaat_tahun' => 5]
        );

        $this->actingAs($pegawai)
            ->get(route('pegawai.usulan'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Pegawai/Usulan/Index')
                ->where('kepalaUnit.nama_lengkap', 'Dr. Andi Pratama')
            );

        Storage::fake('public');
        $this->actingAs($pegawai)
            ->post(route('pegawai.usulan.pengadaan.store'), [
                'perihal' => 'Usulan Monitor Tambahan Ruang Dosen',
                'alasan' => 'Kebutuhan pengajaran dan pembimbingan tugas akhir.',
                'items' => [
                    [
                        'id_kategori' => $kategori->id_kategori,
                        'nama_barang' => 'Monitor IPS 27 Inch',
                        'spesifikasi' => 'Resolusi 2K QHD, HDMI',
                        'foto_barang' => UploadedFile::fake()->create('monitor_ips.jpg', 50, 'image/jpeg'),
                        'jumlah' => 2,
                        'harga_satuan' => 3500000,
                    ],
                ],
                'lampiran' => [
                    UploadedFile::fake()->create('surat_pengajuan_monitor.pdf', 150, 'application/pdf'),
                ],
            ])
            ->assertRedirect(route('pegawai.riwayat-pengajuan'));

        $usulan = Pengajuan::query()->latest('id_pengajuan')->firstOrFail();
        $this->assertEquals('draft', $usulan->status);
        $this->assertEquals($pegawai->id_pengguna, $usulan->id_pemohon);

        $this->actingAs($pegawai)
            ->get(route('pegawai.riwayat-pengajuan'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Pegawai/Usulan/Riwayat')
                ->where('daftarPengajuan.data.0.id_pengajuan', $usulan->id_pengajuan)
            );

        $this->actingAs($pegawai)
            ->get(route('pegawai.riwayat-pengajuan.show', $usulan->id_pengajuan))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Pengajuan/Show')
                ->where('modePegawai', true)
                ->where('pengajuan.id_pengajuan', $usulan->id_pengajuan)
            );

        $this->actingAs($kepalaUnit)
            ->get(route('pemohon.pengajuan'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('daftarPengajuan.data.0.id_pengajuan', $usulan->id_pengajuan)
                ->where('daftarPengajuan.data.0.is_tampungan_pegawai', true)
                ->where('daftarPengajuan.data.0.status_label', 'Tampungan Usulan Unit')
            );

        $fotoBarangPegawai = $usulan->itemPengadaan()->firstOrFail()->foto_barang_path;
        $this->actingAs($kepalaUnit)
            ->put(route('pemohon.pengajuan.update', $usulan->id_pengajuan), [
                'aksi' => 'diajukan',
                'perihal' => 'Usulan Monitor Tambahan Ruang Dosen (Disetujui Kepala Unit)',
                'sumber_dana' => 'RKAT FTI 2026',
                'alasan' => 'Kebutuhan pengajaran dan pembimbingan tugas akhir.',
                'items' => [
                    [
                        'id_kategori' => $kategori->id_kategori,
                        'nama_barang' => 'Monitor IPS 27 Inch',
                        'spesifikasi' => 'Resolusi 2K QHD, HDMI',
                        'foto_barang_lama' => $fotoBarangPegawai,
                        'jumlah' => 2,
                        'harga_satuan' => 3500000,
                    ],
                ],
                'lampiran' => [
                    UploadedFile::fake()->create('surat_pengantar_kepala_unit.pdf', 200, 'application/pdf'),
                ],
            ])
            ->assertRedirect(route('pemohon.pengajuan.show', $usulan->id_pengajuan));

        $usulan->refresh();
        $this->assertEquals('diajukan', $usulan->status);
        $this->assertEquals($kepalaUnit->id_pengguna, $usulan->id_pemohon);
        $this->assertStringContainsString('Pengusul Awal (Pegawai/Dosen): Dr. Maya Sari', $usulan->keterangan);

        $dekan = $this->akun(PeranNama::PIMPINAN_1);
        $wadek2 = $this->akun(PeranNama::PIMPINAN_2);
        $kepalaKantor = $this->akun(PeranNama::KEPALA_KANTOR);
        $kasiAset = $this->akun(PeranNama::KASI_ASET);

        $this->actingAs($dekan)
            ->post(route('pimpinan.persetujuan.proses', $usulan->id_pengajuan), [
                'keputusan' => 'setujui',
                'catatan' => 'Disetujui Dekan.',
            ])
            ->assertRedirect(route('pimpinan.persetujuan'));

        $this->actingAs($wadek2)
            ->post(route('pimpinan.persetujuan.proses', $usulan->id_pengajuan), [
                'keputusan' => 'setujui',
                'catatan' => 'Diverifikasi diterima oleh Wadek II.',
            ])
            ->assertRedirect(route('pimpinan.persetujuan'));

        $this->actingAs($kepalaKantor)
            ->post(route('kepala-kantor.pengajuan.proses', $usulan->id_pengajuan), [
                'keputusan' => 'teruskan_kasi',
                'catatan' => 'Diteruskan ke Kasi Aset.',
            ])
            ->assertRedirect(route('kepala-kantor.pengajuan'));

        $this->siapkanVendorDanTerimaKasi($usulan, $kasiAset);

        $this->actingAs($kasiAset)
            ->post(route('kasi-aset.disposisi.proses', $usulan->id_pengajuan), [
                'catatan' => 'Didisposisikan ke Operator.',
            ])
            ->assertRedirect(route('kasi-aset.disposisi'));

        $usulan->refresh();
        $this->assertEquals('disetujui_pimpinan', $usulan->status);

        $this->actingAs($pegawai)
            ->get(route('pegawai.usulan'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('riwayatUsulan.0.id_pengajuan', $usulan->id_pengajuan)
                ->where('riwayatUsulan.0.status', 'disetujui_pimpinan')
                ->where('riwayatUsulan.0.status_label', 'Didisposisikan ke Operator')
            );
    }

    public function test_wadek2_dapat_memilih_sebagian_item_pengadaan_lalu_diteruskan_kepala_kantor_ke_kasi(): void
    {
        $pemohon = $this->akun(PeranNama::PEMOHON);
        $dekan = $this->akun(PeranNama::PIMPINAN_1);
        $wadek2 = $this->akun(PeranNama::PIMPINAN_2);
        $kepalaKantor = $this->akun(PeranNama::KEPALA_KANTOR);
        $kasiAset = $this->akun(PeranNama::KASI_ASET);
        $operator = $this->akun(PeranNama::OPERATOR);

        $kategori = KategoriAset::query()->create([
            'kode_kategori' => 'KOMP-WD2',
            'nama_kategori' => 'Perangkat TI',
            'masa_manfaat_tahun' => 4,
        ]);

        $pengajuan = Pengajuan::query()->create([
            'id_pemohon' => $pemohon->id_pengguna,
            'nomor_pengajuan' => 'PGD-2026-WD201',
            'jenis_pengajuan' => 'pengadaan',
            'tanggal_pengajuan' => now(),
            'keterangan' => "Perihal: Pengadaan 2 Perangkat Lab\nAlasan & Manfaat: Kebutuhan praktikum.",
            'status' => 'diajukan',
        ]);

        $item1 = ItemPengadaan::query()->create([
            'id_pengajuan' => $pengajuan->id_pengajuan,
            'id_kategori' => $kategori->id_kategori,
            'nama_barang' => 'PC Workstation Lab',
            'spesifikasi' => 'Core i7, RAM 32GB',
            'foto_barang_path' => 'dokumen/pengadaan/foto/pc.jpg',
            'jumlah' => 2,
            'estimasi_anggaran' => 30000000,
        ]);

        $item2 = ItemPengadaan::query()->create([
            'id_pengajuan' => $pengajuan->id_pengajuan,
            'id_kategori' => $kategori->id_kategori,
            'nama_barang' => 'Drone Kamera',
            'spesifikasi' => '4K Gimbal',
            'foto_barang_path' => 'dokumen/pengadaan/foto/drone.jpg',
            'jumlah' => 1,
            'estimasi_anggaran' => 15000000,
        ]);

        $this->actingAs($dekan)
            ->post(route('pimpinan.persetujuan.proses', $pengajuan->id_pengajuan), [
                'keputusan' => 'setujui',
                'catatan' => 'Disposisi ke Wakil Dekan II untuk pemilihan prioritas.',
            ])
            ->assertRedirect(route('pimpinan.persetujuan'));

        $this->actingAs($wadek2)
            ->post(route('pimpinan.persetujuan.proses', $pengajuan->id_pengajuan), [
                'keputusan' => 'setujui',
                'catatan' => 'Coba tanpa item',
                'item_disetujui' => [],
            ])
            ->assertSessionHasErrors('item_disetujui');

        $this->actingAs($wadek2)
            ->post(route('pimpinan.persetujuan.proses', $pengajuan->id_pengajuan), [
                'keputusan' => 'setujui',
                'catatan' => 'Hanya PC Workstation yang diprioritaskan tahun ini.',
                'item_disetujui' => [$item1->id_item_pengadaan],
            ])
            ->assertRedirect(route('pimpinan.persetujuan'));

        $this->assertEquals('disetujui_wadek2', $pengajuan->fresh()->status);
        $this->assertEquals('disetujui', $item1->fresh()->status_persetujuan);
        $this->assertEquals('ditolak', $item2->fresh()->status_persetujuan);

        $this->actingAs($kepalaKantor)
            ->post(route('kepala-kantor.pengajuan.proses', $pengajuan->id_pengajuan), [
                'keputusan' => 'teruskan_kasi',
                'catatan' => 'Diteruskan ke Kasi Aset untuk proses pembelian.',
            ])
            ->assertRedirect(route('kepala-kantor.pengajuan'));

        $this->assertEquals('diteruskan_kasi', $pengajuan->fresh()->status);
        $this->assertEquals('disetujui', $item1->fresh()->status_persetujuan);
        $this->assertEquals('ditolak', $item2->fresh()->status_persetujuan);

        $this->siapkanVendorDanTerimaKasi($pengajuan, $kasiAset);

        $this->actingAs($kasiAset)
            ->post(route('kasi-aset.disposisi.proses', $pengajuan->id_pengajuan), [
                'catatan' => 'Barang PC Workstation telah diterima Kasi Aset.',
            ])
            ->assertRedirect(route('kasi-aset.disposisi'));

        $this->actingAs($operator)
            ->get(route('penerimaan.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Penerimaan/Index')
                ->where('daftarPengajuan.0.id_pengajuan', $pengajuan->id_pengajuan)
                ->has('daftarPengajuan.0.item_pengadaan', 1)
                ->where('daftarPengajuan.0.item_pengadaan.0.id_item_pengadaan', $item1->id_item_pengadaan)
            );
    }
}
