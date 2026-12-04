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

    // ─────────────────────────────────────────────────────────────
    // 1. PEMOHON (KEPALA UNIT) & LAMPIRAN OPSIONAL
    // ─────────────────────────────────────────────────────────────

    public function test_pemohon_can_view_proposal_list_and_own_detail(): void
    {
        $pemohon = $this->akun(PeranNama::PEMOHON);
        $pengajuan = $this->buatPengajuan($pemohon, 'diajukan');

        $this->actingAs($pemohon)
            ->get(route('pemohon.pengajuan'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Pengajuan/Index')->has('daftarPengajuan.data', 1));

        $this->actingAs($pemohon)
            ->get(route('pemohon.pengajuan.show', $pengajuan->id_pengajuan))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Pengajuan/Show')->where('pengajuan.id_pengajuan', $pengajuan->id_pengajuan));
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

    public function test_pemohon_can_submit_draft_without_mandatory_document(): void
    {
        $pemohon = $this->akun(PeranNama::PEMOHON);
        $pengajuan = $this->buatPengajuan($pemohon, 'draft');

        $this->actingAs($pemohon)
            ->post(route('pemohon.pengajuan.kirim', $pengajuan->id_pengajuan))
            ->assertRedirect(route('pemohon.pengajuan.show', $pengajuan->id_pengajuan))
            ->assertSessionHas('status', 'Pengajuan berhasil dikirim ke Dekan.');

        $this->assertDatabaseHas('pengajuan', [
            'id_pengajuan' => $pengajuan->id_pengajuan,
            'status' => 'diajukan',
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

    // ─────────────────────────────────────────────────────────────
    // 2. DEKAN -> WAKIL DEKAN II -> KEPALA KANTOR -> KASI ASET -> OPERATOR
    // ─────────────────────────────────────────────────────────────

    public function test_dekan_can_approve_reject_and_return_proposal(): void
    {
        $dekan = $this->akun(PeranNama::DEKAN);
        $pemohon = $this->akun(PeranNama::PEMOHON);

        $p1 = $this->buatPengajuan($pemohon, 'diajukan');
        $this->actingAs($dekan)
            ->post(route('dekan.persetujuan.proses', $p1->id_pengajuan), [
                'keputusan' => 'setujui',
                'catatan' => 'Mengetahui, teruskan ke WD II.',
            ])
            ->assertRedirect(route('dekan.persetujuan'));
        $this->assertDatabaseHas('pengajuan', ['id_pengajuan' => $p1->id_pengajuan, 'status' => 'disetujui_dekan']);

        $p2 = $this->buatPengajuan($pemohon, 'diajukan');
        $this->actingAs($dekan)
            ->post(route('dekan.persetujuan.proses', $p2->id_pengajuan), [
                'keputusan' => 'kembalikan',
                'catatan' => 'Lengkapi justifikasi kebutuhan.',
            ])
            ->assertRedirect(route('dekan.persetujuan'));
        $this->assertDatabaseHas('pengajuan', ['id_pengajuan' => $p2->id_pengajuan, 'status' => 'draft']);

        $p3 = $this->buatPengajuan($pemohon, 'diajukan');
        $this->actingAs($dekan)
            ->post(route('dekan.persetujuan.proses', $p3->id_pengajuan), [
                'keputusan' => 'tolak',
                'catatan' => 'Tidak sesuai rencana strategis fakultas.',
            ])
            ->assertRedirect(route('dekan.persetujuan'));
        $this->assertDatabaseHas('pengajuan', ['id_pengajuan' => $p3->id_pengajuan, 'status' => 'ditolak']);
    }

    public function test_wd2_tabs_and_decisions_work_correctly(): void
    {
        $wd2 = $this->akun(PeranNama::PIMPINAN);
        $pemohon = $this->akun(PeranNama::PEMOHON);

        $pMenunggu = $this->buatPengajuan($pemohon, 'disetujui_dekan');
        $this->buatPengajuan($pemohon, 'disetujui_wd2');
        $this->buatPengajuan($pemohon, 'ditolak');
        $this->buatPengajuan($pemohon, 'draft');

        $this->actingAs($wd2)
            ->get(route('pimpinan.persetujuan', ['tab' => 'menunggu']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Pengajuan/PimpinanIndex')
                ->where('tabAktif', 'menunggu')
                ->has('daftarPersetujuan.data', 1)
                ->where('daftarPersetujuan.data.0.id_pengajuan', $pMenunggu->id_pengajuan));

        $this->actingAs($wd2)
            ->get(route('pimpinan.persetujuan', ['tab' => 'riwayat']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('daftarPersetujuan.data', 2));

        $this->actingAs($wd2)
            ->post(route('pimpinan.persetujuan.proses', $pMenunggu->id_pengajuan), [
                'keputusan' => 'setujui',
                'catatan' => 'Lolos filter anggaran WD II.',
            ])
            ->assertRedirect(route('pimpinan.persetujuan'));

        $this->assertDatabaseHas('pengajuan', ['id_pengajuan' => $pMenunggu->id_pengajuan, 'status' => 'disetujui_wd2']);
    }

    public function test_wd2_cannot_process_before_dekan_approval(): void
    {
        $wd2 = $this->akun(PeranNama::PIMPINAN);
        $pemohon = $this->akun(PeranNama::PEMOHON);
        $pengajuan = $this->buatPengajuan($pemohon, 'diajukan');

        $this->actingAs($wd2)
            ->get(route('pimpinan.persetujuan.show', $pengajuan->id_pengajuan))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('dapatDiputuskan', false));

        $this->actingAs($wd2)
            ->post(route('pimpinan.persetujuan.proses', $pengajuan->id_pengajuan), [
                'keputusan' => 'setujui',
                'catatan' => 'Mencoba melewati Dekan.',
            ])
            ->assertForbidden();
    }

    public function test_kepala_kantor_forwards_to_kasi_aset_and_blocks_out_of_order(): void
    {
        $kakan = $this->akun(PeranNama::KEPALA_KANTOR);
        $pemohon = $this->akun(PeranNama::PEMOHON);

        // Belum diverifikasi WD II -> ditolak 403
        $pBelum = $this->buatPengajuan($pemohon, 'diajukan');
        $this->actingAs($kakan)
            ->post(route('kepala-kantor.pengajuan.proses', $pBelum->id_pengajuan), [
                'keputusan' => 'teruskan',
                'catatan' => 'Mencoba meneruskan sebelum WD II.',
            ])
            ->assertForbidden();

        // Sudah diverifikasi WD II -> berhasil diteruskan ke Kasi Aset
        $pSiap = $this->buatPengajuan($pemohon, 'disetujui_wd2');
        $this->actingAs($kakan)
            ->post(route('kepala-kantor.pengajuan.proses', $pSiap->id_pengajuan), [
                'keputusan' => 'teruskan',
                'catatan' => 'Diteruskan ke Kasi Aset & Keuangan.',
            ])
            ->assertRedirect(route('kepala-kantor.pengajuan'));

        $this->assertDatabaseHas('pengajuan', ['id_pengajuan' => $pSiap->id_pengajuan, 'status' => 'disetujui_kakan']);
    }

    public function test_operator_only_sees_disposed_queue_and_processes_execution(): void
    {
        $operator = $this->akun(PeranNama::OPERATOR);
        $pemohon = $this->akun(PeranNama::PEMOHON);

        $this->buatPengajuan($pemohon, 'diajukan');
        $pDisposisi = $this->buatPengajuan($pemohon, 'disetujui_kasi_aset');

        $this->actingAs($operator)
            ->get(route('pemeriksaan.index', ['tab' => 'antrean']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Pengajuan/PemeriksaanIndex')
                ->has('daftarPemeriksaan.data', 1)
                ->where('daftarPemeriksaan.data.0.id_pengajuan', $pDisposisi->id_pengajuan)
                ->where('daftarPemeriksaan.data.0.eksekusi_url', route('penerimaan.index')));

        // Operator tidak lagi diizinkan mengembalikan berkas ke Kepala Unit
        $this->actingAs($operator)
            ->post(route('pemeriksaan.proses', $pDisposisi->id_pengajuan), [
                'keputusan' => 'kembalikan',
                'catatan' => 'Coba kembalikan.',
            ])
            ->assertSessionHasErrors(['keputusan']);

        $this->actingAs($operator)
            ->post(route('pemeriksaan.proses', $pDisposisi->id_pengajuan), [
                'keputusan' => 'proses',
                'catatan' => 'Mulai proses input penerimaan dan distribusi.',
            ])
            ->assertRedirect(route('pemeriksaan.index'));

        $this->assertDatabaseHas('pengajuan', ['id_pengajuan' => $pDisposisi->id_pengajuan, 'status' => 'diproses']);

        // Mulai eksekusi sambil langsung diarahkan ke halaman eksekusi terkait (contoh: Mutasi)
        $pMutasi = $this->buatPengajuan($pemohon, 'disetujui_kasi_aset', 'mutasi');
        $this->actingAs($operator)
            ->post(route('pemeriksaan.proses', $pMutasi->id_pengajuan), [
                'catatan' => 'Mulai pemindahan aset antarruangan.',
                'buka_halaman_eksekusi' => true,
            ])
            ->assertRedirect(route('mutasi.index'));

        $this->assertDatabaseHas('pengajuan', ['id_pengajuan' => $pMutasi->id_pengajuan, 'status' => 'diproses']);

        // Mencoba memproses ulang -> 403
        $this->actingAs($operator)
            ->post(route('pemeriksaan.proses', $pDisposisi->id_pengajuan), [
                'keputusan' => 'proses',
                'catatan' => 'Proses ulang.',
            ])
            ->assertForbidden();
    }

    public function test_draft_vs_perlu_revisi_differentiation(): void
    {
        $pemohon = $this->akun(PeranNama::PEMOHON);
        $dekan = $this->akun(PeranNama::DEKAN);

        $drafMurni = $this->buatPengajuan($pemohon, 'draft');
        $this->assertFalse($drafMurni->is_revisi);

        $usulanRevisi = $this->buatPengajuan($pemohon, 'diajukan');
        $this->actingAs($dekan)->post(route('dekan.persetujuan.proses', $usulanRevisi->id_pengajuan), [
            'keputusan' => 'kembalikan',
            'catatan' => 'Mohon sesuaikan spesifikasi perangkat.',
        ]);

        $usulanRevisi->refresh();
        $this->assertEquals('draft', $usulanRevisi->status);
        $this->assertTrue($usulanRevisi->is_revisi);
    }

    public function test_draft_proposals_are_hidden_from_disposisi_roles(): void
    {
        $pemohon = $this->akun(PeranNama::PEMOHON);
        $draft = $this->buatPengajuan($pemohon, 'draft');

        foreach ([
            [PeranNama::DEKAN, 'dekan.persetujuan.show'],
            [PeranNama::PIMPINAN, 'pimpinan.persetujuan.show'],
            [PeranNama::KEPALA_KANTOR, 'kepala-kantor.pengajuan.show'],
            [PeranNama::KASI_ASET, 'kasi-aset.pengajuan.show'],
        ] as [$peran, $routeName]) {
            $this->actingAs($this->akun($peran))
                ->get(route($routeName, $draft->id_pengajuan))
                ->assertNotFound();
        }
    }

    public function test_detail_view_supports_all_proposal_types(): void
    {
        $pemohon = $this->akun(PeranNama::PEMOHON);
        $unit = Unit::query()->first();
        $subUnit = SubUnit::query()->first();
        $kategori = KategoriAset::query()->firstOrCreate(['kode_kategori' => 'KAT-PC'], ['nama_kategori' => 'Komputer', 'masa_manfaat_tahun' => 4]);
        $gedung = Gedung::query()->firstOrCreate(['kode_gedung' => 'GD-TEST'], ['nama_gedung' => 'Gedung Uji']);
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

        $pPerbaikan = $this->buatPengajuan($pemohon, 'diajukan', 'perbaikan');
        ItemPerbaikan::query()->create(['id_pengajuan' => $pPerbaikan->id_pengajuan, 'id_aset' => $aset->id_aset, 'deskripsi_kerusakan' => 'Layar bergaris', 'status_perbaikan' => 'menunggu']);

        $pMutasi = $this->buatPengajuan($pemohon, 'diajukan', 'mutasi');
        ItemMutasi::query()->create(['id_pengajuan' => $pMutasi->id_pengajuan, 'id_aset' => $aset->id_aset, 'id_ruangan_tujuan' => $ruangan->id_ruangan, 'id_pengguna_pj' => $pemohon->id_pengguna]);

        $pHapus = $this->buatPengajuan($pemohon, 'diajukan', 'penghapusan');
        ItemPenghapusan::query()->create(['id_pengajuan' => $pHapus->id_pengajuan, 'id_aset' => $aset->id_aset, 'jalur_penghapusan' => 'penjualan', 'nilai_penjualan' => 1000000]);

        foreach ([$pPerbaikan, $pMutasi, $pHapus] as $p) {
            $this->actingAs($pemohon)
                ->get(route('pemohon.pengajuan.show', $p->id_pengajuan))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page->component('Pengajuan/Show')->has('pengajuan.items', 1));
        }
    }

    public function test_dokumen_download_and_authorization(): void
    {
        Storage::fake('public');
        $pemohon = $this->akun(PeranNama::PEMOHON);
        $pemohonLain = $this->akun(PeranNama::PEMOHON);
        $dekan = $this->akun(PeranNama::DEKAN);
        $kasiAset = $this->akun(PeranNama::KASI_ASET);

        $pengajuan = $this->buatPengajuan($pemohon, 'diajukan');
        $path = 'dokumen/pengadaan/test_rab.pdf';
        Storage::disk('public')->put($path, '%PDF-1.4 dummy');

        $dokumen = Dokumen::query()->create([
            'id_pengajuan' => $pengajuan->id_pengajuan,
            'id_pengunggah' => $pemohon->id_pengguna,
            'jenis_dokumen' => 'surat_pengajuan',
            'nama_file' => 'test_rab.pdf',
            'path_file' => $path,
            'tanggal_unggah' => now(),
        ]);

        $this->actingAs($pemohon)->get(route('dokumen.unduh', $dokumen->id_dokumen))->assertOk();
        $this->actingAs($dekan)->get(route('dokumen.unduh', $dokumen->id_dokumen))->assertOk();
        $this->actingAs($kasiAset)->get(route('dokumen.unduh', $dokumen->id_dokumen))->assertOk();
        $this->actingAs($pemohonLain)->get(route('dokumen.unduh', $dokumen->id_dokumen))->assertForbidden();
    }

    public function test_pegawai_proposes_to_kepala_unit_and_flows_through_top_down_disposisi(): void
    {
        $unit = Unit::query()->create(['nama_unit' => 'Departemen SI', 'jenis_unit' => 'departemen']);
        $subUnit = SubUnit::query()->create(['id_unit' => $unit->id_unit, 'nama_sub_unit' => 'Lab Enterprise', 'jenis_sub_unit' => 'laboratorium']);
        $kategori = KategoriAset::query()->firstOrCreate(['kode_kategori' => 'KAT-PEG'], ['nama_kategori' => 'Elektronik', 'masa_manfaat_tahun' => 4]);

        $pegawai = $this->akun(PeranNama::PEGAWAI, ['id_unit' => $unit->id_unit, 'id_sub_unit' => $subUnit->id_sub_unit]);
        $kepalaUnit = $this->akun(PeranNama::PEMOHON, ['id_unit' => $unit->id_unit, 'id_sub_unit' => $subUnit->id_sub_unit]);
        $dekan = $this->akun(PeranNama::DEKAN);
        $wd2 = $this->akun(PeranNama::PIMPINAN);
        $kakan = $this->akun(PeranNama::KEPALA_KANTOR);
        $kasiAset = $this->akun(PeranNama::KASI_ASET);

        $this->actingAs($pegawai)->post(route('pegawai.usulan.pengadaan.store'), [
            'perihal' => 'Kebutuhan Proyektor Ruang Kuliah',
            'alasan' => 'Proyektor lama redup',
            'items' => [[
                'id_kategori' => $kategori->id_kategori,
                'nama_barang' => 'Proyektor Epson',
                'spesifikasi' => '4000 Lumens',
                'jumlah' => 1,
                'harga_satuan' => 8500000,
            ]],
        ])->assertRedirect(route('pegawai.riwayat-pengajuan'));

        $usulan = Pengajuan::query()->firstOrFail();
        $this->assertEquals('draft', $usulan->status);

        // Kepala Unit mengirim langsung tanpa wajib upload surat permohonan
        $this->actingAs($kepalaUnit)->post(route('pemohon.pengajuan.kirim', $usulan->id_pengajuan))
            ->assertRedirect(route('pemohon.pengajuan.show', $usulan->id_pengajuan));

        $usulan->refresh();
        $this->assertEquals('diajukan', $usulan->status);

        // Disposisi atas-ke-bawah: Dekan -> WD II -> Kakan -> Kasi Aset
        $this->actingAs($dekan)->post(route('dekan.persetujuan.proses', $usulan->id_pengajuan), ['keputusan' => 'setujui', 'catatan' => 'OK Dekan']);
        $this->actingAs($wd2)->post(route('pimpinan.persetujuan.proses', $usulan->id_pengajuan), ['keputusan' => 'setujui', 'catatan' => 'OK WD II']);
        $this->actingAs($kakan)->post(route('kepala-kantor.pengajuan.proses', $usulan->id_pengajuan), ['keputusan' => 'teruskan', 'catatan' => 'OK Kakan']);
        $this->actingAs($kasiAset)->post(route('kasi-aset.pengajuan.proses', $usulan->id_pengajuan), ['keputusan' => 'teruskan', 'catatan' => 'OK Kasi Aset']);

        $usulan->refresh();
        $this->assertEquals('disetujui_kasi_aset', $usulan->status);

        $this->actingAs($pegawai)
            ->get(route('pegawai.usulan'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('riwayatUsulan.0.status', 'disetujui_kasi_aset'));
    }
}
