<?php

namespace Tests\Feature;

use App\Models\Aset;
use App\Models\Dokumen;
use App\Models\Gedung;
use App\Models\ItemMutasi;
use App\Models\KategoriAset;
use App\Models\Pengajuan;
use App\Models\PenempatanAset;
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
use Tests\TestCase;

class MutasiAsetTest extends TestCase
{
    use RefreshDatabase;

    private function akun(string $namaPeran, array $atribut = []): User
    {
        $peran = Peran::query()->firstOrCreate(['nama_peran' => $namaPeran], ['deskripsi' => $namaPeran]);

        return User::factory()->create(['id_peran' => $peran->id_peran, ...$atribut]);
    }

    private function buatRuangan(string $namaRuangan = 'Laboratorium Komputer', string $nomorRuangan = 'LAB-201', ?Unit $unit = null): Ruangan
    {
        $gedung = Gedung::query()->firstOrCreate(
            ['nama_gedung' => 'Gedung FTI'],
            ['kode_gedung' => 'FTI-A']
        );

        $unit = $unit ?? Unit::query()->firstOrCreate(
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
            'nomor_ruangan' => $nomorRuangan,
            'nama_ruangan' => $namaRuangan,
            'lantai' => 2,
        ]);
    }

    private function buatAsetAktif(Ruangan $ruangan, User $penanggungJawab): Aset
    {
        $kategori = KategoriAset::query()->firstOrCreate(
            ['kode_kategori' => 'KAT-PC'],
            ['nama_kategori' => 'Peralatan Komputer', 'masa_manfaat_tahun' => 4]
        );

        $tahun = date('Y');
        $kodeAset = 'FTI-' . $tahun . '-' . str_pad((string) rand(1000, 9999), 4, '0', STR_PAD_LEFT);

        $aset = Aset::query()->create([
            'id_kategori' => $kategori->id_kategori,
            'kode_aset' => $kodeAset,
            'nama_barang' => 'PC All-in-One Core i7',
            'spesifikasi' => 'Intel Core i7, 16GB RAM',
            'tahun_perolehan' => (int) $tahun,
            'harga_perolehan' => 15000000,
            'kondisi' => 'baik',
            'status_aset' => 'aktif',
        ]);

        PenempatanAset::query()->create([
            'id_aset' => $aset->id_aset,
            'id_ruangan' => $ruangan->id_ruangan,
            'id_pengguna_pj' => $penanggungJawab->id_pengguna,
            'id_item_mutasi' => null,
            'tanggal_mulai' => now()->subMonths(6),
            'tanggal_selesai' => null,
            'keterangan' => 'Penempatan awal',
        ]);

        return $aset;
    }

    public function test_akses_halaman_mutasi_sesuai_peran(): void
    {
        $unit = Unit::query()->create(['nama_unit' => 'Departemen TI', 'jenis_unit' => 'departemen']);
        $pemohon = $this->akun(PeranNama::PEMOHON, ['id_unit' => $unit->id_unit]);
        $operator = $this->akun(PeranNama::OPERATOR);
        $pegawai = $this->akun(PeranNama::PEGAWAI);

        // Pemohon dapat membuka formulir pengajuan mutasi
        $this->actingAs($pemohon)
            ->get(route('pemohon.mutasi'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Mutasi/Create'));

        // Operator dapat membuka meja kerja mutasi
        $this->actingAs($operator)
            ->get(route('mutasi.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Mutasi/Index'));

        // Pegawai tidak dapat mengakses halaman mutasi pemohon/operator
        $this->actingAs($pegawai)
            ->get(route('pemohon.mutasi'))
            ->assertForbidden();

        $this->actingAs($pegawai)
            ->get(route('mutasi.index'))
            ->assertForbidden();
    }

    public function test_pemohon_dapat_menyimpan_draf_mutasi_tanpa_lampiran(): void
    {
        $unit = Unit::query()->create(['nama_unit' => 'Departemen TI', 'jenis_unit' => 'departemen']);
        $pemohon = $this->akun(PeranNama::PEMOHON, ['id_unit' => $unit->id_unit]);
        $ruanganAsal = $this->buatRuangan('Lab Pemrograman', 'LAB-101', $unit);
        $ruanganTujuan = $this->buatRuangan('Ruang Dosen TI', 'DSN-201', $unit);
        $aset = $this->buatAsetAktif($ruanganAsal, $pemohon);

        $payload = [
            'aksi' => 'draft',
            'perihal' => 'Draf Usulan Pemindahan Komputer',
            'jenis_mutasi' => 'Antarruangan dalam fakultas',
            'tanggal_mutasi' => now()->addDays(3)->toDateString(),
            'alasan_mutasi' => 'Pemindahan aset untuk persiapan semester baru',
            'items' => [
                [
                    'id_aset' => $aset->id_aset,
                    'id_ruangan_tujuan' => $ruanganTujuan->id_ruangan,
                    'id_pengguna_pj_tujuan' => null,
                ],
            ],
        ];

        $response = $this->actingAs($pemohon)
            ->post(route('pemohon.pengajuan.mutasi.store'), $payload);

        $pengajuan = Pengajuan::where('id_pemohon', $pemohon->id_pengguna)
            ->where('jenis_pengajuan', 'mutasi')
            ->first();

        $this->assertNotNull($pengajuan);
        $this->assertEquals('draft', $pengajuan->status);
        $this->assertStringStartsWith('MTS-', $pengajuan->nomor_pengajuan);
        $this->assertCount(1, $pengajuan->itemMutasi);
        $this->assertEquals($ruanganTujuan->id_ruangan, $pengajuan->itemMutasi->first()->id_ruangan_tujuan);

        $response->assertRedirect(route('pemohon.pengajuan.show', $pengajuan->id_pengajuan));
    }

    public function test_pemohon_wajib_lampiran_dan_ruangan_berbeda_saat_mengirim_mutasi(): void
    {
        $unit = Unit::query()->create(['nama_unit' => 'Departemen TI', 'jenis_unit' => 'departemen']);
        $pemohon = $this->akun(PeranNama::PEMOHON, ['id_unit' => $unit->id_unit]);
        $ruanganAsal = $this->buatRuangan('Lab Pemrograman', 'LAB-101', $unit);
        $ruanganTujuan = $this->buatRuangan('Ruang Dosen TI', 'DSN-201', $unit);
        $aset = $this->buatAsetAktif($ruanganAsal, $pemohon);

        // 1. Gagal jika kirim (diajukan) tanpa berkas lampiran
        $this->actingAs($pemohon)
            ->post(route('pemohon.pengajuan.mutasi.store'), [
                'aksi' => 'diajukan',
                'perihal' => 'Usulan Mutasi PC',
                'jenis_mutasi' => 'Antarruangan dalam fakultas',
                'tanggal_mutasi' => now()->toDateString(),
                'alasan_mutasi' => 'Kebutuhan mendesak',
                'items' => [
                    [
                        'id_aset' => $aset->id_aset,
                        'id_ruangan_tujuan' => $ruanganTujuan->id_ruangan,
                    ],
                ],
            ])
            ->assertSessionHasErrors(['lampiran']);

        // 2. Gagal jika ruangan tujuan sama dengan ruangan asal tanpa pergantian penanggung jawab
        Storage::fake('public');
        $berkas = UploadedFile::fake()->create('surat_persetujuan.pdf', 200, 'application/pdf');

        $this->actingAs($pemohon)
            ->post(route('pemohon.pengajuan.mutasi.store'), [
                'aksi' => 'diajukan',
                'perihal' => 'Usulan Mutasi PC Sama Ruangan',
                'jenis_mutasi' => 'Antarruangan dalam fakultas',
                'tanggal_mutasi' => now()->toDateString(),
                'alasan_mutasi' => 'Uji coba',
                'lampiran' => [$berkas],
                'items' => [
                    [
                        'id_aset' => $aset->id_aset,
                        'id_ruangan_tujuan' => $ruanganAsal->id_ruangan, // Sama dengan asal!
                        'id_pengguna_pj_tujuan' => null,
                    ],
                ],
            ])
            ->assertSessionHasErrors(['items.0.id_ruangan_tujuan']);

        // 3. Berhasil jika lengkap berkas dan ruangan tujuan valid
        $response = $this->actingAs($pemohon)
            ->post(route('pemohon.pengajuan.mutasi.store'), [
                'aksi' => 'diajukan',
                'perihal' => 'Usulan Mutasi PC Valid',
                'jenis_mutasi' => 'Antarruangan dalam fakultas',
                'tanggal_mutasi' => now()->toDateString(),
                'alasan_mutasi' => 'Kebutuhan mendesak di ruang dosen',
                'lampiran' => [$berkas],
                'items' => [
                    [
                        'id_aset' => $aset->id_aset,
                        'id_ruangan_tujuan' => $ruanganTujuan->id_ruangan,
                        'id_pengguna_pj_tujuan' => null,
                    ],
                ],
            ]);

        $pengajuan = Pengajuan::where('id_pemohon', $pemohon->id_pengguna)
            ->where('status', 'diajukan')
            ->first();

        $this->assertNotNull($pengajuan);
        $this->assertEquals('diajukan', $pengajuan->status);
        $this->assertCount(1, $pengajuan->dokumen);
        $response->assertRedirect(route('pemohon.pengajuan.show', $pengajuan->id_pengajuan));
    }

    public function test_alur_lengkap_mutasi_sampai_eksekusi_operator(): void
    {
        Storage::fake('public');

        $unit = Unit::query()->create(['nama_unit' => 'Departemen TI', 'jenis_unit' => 'departemen']);
        $pemohon = $this->akun(PeranNama::PEMOHON, ['id_unit' => $unit->id_unit]);
        $dekan = $this->akun(PeranNama::PIMPINAN_1);
        $wadek2 = $this->akun(PeranNama::PIMPINAN_2);
        $kepalaKantor = $this->akun(PeranNama::KEPALA_KANTOR);
        $kasiAset = $this->akun(PeranNama::KASI_ASET);
        $operator = $this->akun(PeranNama::OPERATOR);
        $pjBaru = $this->akun(PeranNama::PEGAWAI);

        $ruanganAsal = $this->buatRuangan('Lab Pemrograman', 'LAB-101', $unit);
        $ruanganTujuan = $this->buatRuangan('Ruang Server FTI', 'SRV-01', $unit);
        $aset = $this->buatAsetAktif($ruanganAsal, $pemohon);

        // 1. Ketua Departemen Mengajukan Mutasi langsung ke Dekan
        $berkas = UploadedFile::fake()->create('memo_mutasi.pdf', 300, 'application/pdf');

        $this->actingAs($pemohon)->post(route('pemohon.pengajuan.mutasi.store'), [
            'aksi' => 'diajukan',
            'perihal' => 'Pemindahan Server ke Ruang Server',
            'jenis_mutasi' => 'Antarruangan dalam fakultas',
            'tanggal_mutasi' => now()->toDateString(),
            'alasan_mutasi' => 'Konsolidasi infrastruktur server',
            'lampiran' => [$berkas],
            'items' => [
                [
                    'id_aset' => $aset->id_aset,
                    'id_ruangan_tujuan' => $ruanganTujuan->id_ruangan,
                    'id_pengguna_pj_tujuan' => $pjBaru->id_pengguna,
                ],
            ],
        ]);

        $pengajuan = Pengajuan::where('id_pemohon', $pemohon->id_pengguna)->first();
        $this->assertEquals('diajukan', $pengajuan->status);

        // 2. Dekan (Pimpinan 1) Menyetujui -> diarahkan ke Wakil Dekan II
        $this->actingAs($dekan)->post(route('pimpinan.persetujuan.proses', $pengajuan->id_pengajuan), [
            'keputusan' => 'setujui',
            'catatan' => 'Disetujui Dekan, arahkan ke Wadek II',
        ]);

        $pengajuan->refresh();
        $this->assertEquals('disetujui_dekan', $pengajuan->status);

        // 3. Wakil Dekan II (Pimpinan 2) Memverifikasi Diterima -> diteruskan ke Kepala Kantor
        $this->actingAs($wadek2)->post(route('pimpinan.persetujuan.proses', $pengajuan->id_pengajuan), [
            'keputusan' => 'setujui',
            'catatan' => 'Diverifikasi diterima oleh Wadek II',
        ]);

        $pengajuan->refresh();
        $this->assertEquals('disetujui_wadek2', $pengajuan->status);

        // 4. Kepala Kantor Mengonfirmasi & Meneruskan ke Kasi Aset
        $this->actingAs($kepalaKantor)->post(route('kepala-kantor.pengajuan.proses', $pengajuan->id_pengajuan), [
            'keputusan' => 'teruskan_kasi',
            'catatan' => 'Dikonfirmasi untuk diteruskan ke Kasi Aset',
        ]);

        $pengajuan->refresh();
        $this->assertEquals('diteruskan_kasi', $pengajuan->status);

        // 5. Kasi Aset Mendisposisikan ke Operator
        $this->actingAs($kasiAset)->post(route('kasi-aset.disposisi.proses', $pengajuan->id_pengajuan), [
            'catatan' => 'Silakan segera dieksekusi pemindahannya oleh Operator',
        ]);

        $pengajuan->refresh();
        $this->assertEquals('disetujui_pimpinan', $pengajuan->status);

        // 6. Operator Mengeksekusi Mutasi di /mutasi/{pengajuan}/proses
        $itemMutasi = $pengajuan->itemMutasi->first();
        $tanggalEksekusi = now()->toDateString();

        $response = $this->actingAs($operator)->post(route('mutasi.proses', $pengajuan->id_pengajuan), [
            'tanggal_eksekusi' => $tanggalEksekusi,
            'nomor_disposisi' => 'DSP-FTI-2026-001',
            'catatan_mutasi' => 'Fisik barang telah dipindahkan ke rak server A-1',
            'items' => [
                [
                    'id_item_mutasi' => $itemMutasi->id_item_mutasi,
                    'id_ruangan_tujuan' => $ruanganTujuan->id_ruangan,
                    'id_pengguna_pj_tujuan' => $pjBaru->id_pengguna,
                ],
            ],
        ]);

        $response->assertRedirect(route('mutasi.index'));

        // 7. Verifikasi Integritas Database Setelah Eksekusi
        $pengajuan->refresh();
        $this->assertEquals('selesai', $pengajuan->status);

        // Penempatan lama harus berstatus selesai (tanggal_selesai != null)
        $penempatanLama = PenempatanAset::where('id_aset', $aset->id_aset)
            ->where('id_ruangan', $ruanganAsal->id_ruangan)
            ->first();

        $this->assertNotNull($penempatanLama);
        $this->assertNotNull($penempatanLama->tanggal_selesai);

        // Penempatan baru harus aktif (tanggal_selesai == null)
        $penempatanBaru = PenempatanAset::where('id_aset', $aset->id_aset)
            ->where('id_ruangan', $ruanganTujuan->id_ruangan)
            ->whereNull('tanggal_selesai')
            ->first();

        $this->assertNotNull($penempatanBaru);
        $this->assertEquals($pjBaru->id_pengguna, $penempatanBaru->id_pengguna_pj);
        $this->assertEquals($itemMutasi->id_item_mutasi, $penempatanBaru->id_item_mutasi);
        $this->assertStringContainsString('DSP-FTI-2026-001', $penempatanBaru->keterangan);
    }

    public function test_pemohon_dapat_mengedit_draf_mutasi_dan_kirim_ulang(): void
    {
        Storage::fake('public');

        $unit = Unit::query()->create(['nama_unit' => 'Departemen TI', 'jenis_unit' => 'departemen']);
        $pemohon = $this->akun(PeranNama::PEMOHON, ['id_unit' => $unit->id_unit]);
        $ruanganAsal = $this->buatRuangan('Lab Pemrograman', 'LAB-101', $unit);
        $ruanganTujuanAwal = $this->buatRuangan('Ruang Baca', 'RBC-01', $unit);
        $ruanganTujuanBaru = $this->buatRuangan('Ruang Sidang', 'RS-01', $unit);
        $aset = $this->buatAsetAktif($ruanganAsal, $pemohon);

        // Simpan draf awal
        $this->actingAs($pemohon)->post(route('pemohon.pengajuan.mutasi.store'), [
            'aksi' => 'draft',
            'perihal' => 'Draf Usulan Awal',
            'jenis_mutasi' => 'Antarruangan dalam fakultas',
            'tanggal_mutasi' => now()->toDateString(),
            'alasan_mutasi' => 'Alasan awal',
            'items' => [
                [
                    'id_aset' => $aset->id_aset,
                    'id_ruangan_tujuan' => $ruanganTujuanAwal->id_ruangan,
                ],
            ],
        ]);

        $pengajuan = Pengajuan::where('id_pemohon', $pemohon->id_pengguna)->first();

        // Pemohon membuka formulir edit
        $this->actingAs($pemohon)
            ->get(route('pemohon.mutasi.edit', $pengajuan->id_pengajuan))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Mutasi/Edit'));

        // Pemohon memperbarui draf dan mengirimkan (diajukan) dengan melampirkan berkas
        $berkas = UploadedFile::fake()->create('dokumen_revisi.pdf', 250, 'application/pdf');

        $this->actingAs($pemohon)->put(route('pemohon.mutasi.update', $pengajuan->id_pengajuan), [
            'aksi' => 'diajukan',
            'perihal' => 'Usulan Mutasi Hasil Perbaikan',
            'jenis_mutasi' => 'Antarruangan dalam fakultas',
            'tanggal_mutasi' => now()->addDays(2)->toDateString(),
            'alasan_mutasi' => 'Alasan yang sudah direvisi dan disetujui',
            'lampiran' => [$berkas],
            'items' => [
                [
                    'id_aset' => $aset->id_aset,
                    'id_ruangan_tujuan' => $ruanganTujuanBaru->id_ruangan,
                ],
            ],
        ])->assertRedirect(route('pemohon.pengajuan.show', $pengajuan->id_pengajuan));

        $pengajuan->refresh();
        $this->assertEquals('diajukan', $pengajuan->status);
        $this->assertStringContainsString('Hasil Perbaikan', $pengajuan->keterangan);
        $this->assertEquals($ruanganTujuanBaru->id_ruangan, $pengajuan->itemMutasi->first()->id_ruangan_tujuan);
    }

    public function test_operator_tidak_bisa_eksekusi_mutasi_sebelum_disetujui_pimpinan(): void
    {
        $unit = Unit::query()->create(['nama_unit' => 'Departemen TI', 'jenis_unit' => 'departemen']);
        $pemohon = $this->akun(PeranNama::PEMOHON, ['id_unit' => $unit->id_unit]);
        $operator = $this->akun(PeranNama::OPERATOR);
        $ruanganAsal = $this->buatRuangan('Lab Pemrograman', 'LAB-101', $unit);
        $ruanganTujuan = $this->buatRuangan('Ruang Dosen TI', 'DSN-201', $unit);
        $aset = $this->buatAsetAktif($ruanganAsal, $pemohon);

        $pengajuan = Pengajuan::query()->create([
            'id_pemohon' => $pemohon->id_pengguna,
            'nomor_pengajuan' => 'MTS-2026-0099',
            'jenis_pengajuan' => 'mutasi',
            'status' => 'diajukan', // Belum disetujui_pimpinan!
            'keterangan' => 'Usulan mutasi baru diajukan',
            'tanggal_pengajuan' => now(),
        ]);

        $itemMutasi = ItemMutasi::query()->create([
            'id_pengajuan' => $pengajuan->id_pengajuan,
            'id_aset' => $aset->id_aset,
            'id_ruangan_tujuan' => $ruanganTujuan->id_ruangan,
        ]);

        // Coba eksekusi langsung saat masih diajukan -> harus ditolak (422)
        $this->actingAs($operator)
            ->post(route('mutasi.proses', $pengajuan->id_pengajuan), [
                'tanggal_eksekusi' => now()->toDateString(),
                'items' => [
                    [
                        'id_item_mutasi' => $itemMutasi->id_item_mutasi,
                        'id_ruangan_tujuan' => $ruanganTujuan->id_ruangan,
                    ],
                ],
            ])
            ->assertStatus(422);

        // Ubah status ke disetujui_kadep -> tetap ditolak (422)
        $pengajuan->update(['status' => 'disetujui_kadep']);

        $this->actingAs($operator)
            ->post(route('mutasi.proses', $pengajuan->id_pengajuan), [
                'tanggal_eksekusi' => now()->toDateString(),
                'items' => [
                    [
                        'id_item_mutasi' => $itemMutasi->id_item_mutasi,
                        'id_ruangan_tujuan' => $ruanganTujuan->id_ruangan,
                    ],
                ],
            ])
            ->assertStatus(422);
    }

    public function test_detail_pengajuan_mutasi_menampilkan_informasi_dan_rincian_lengkap(): void
    {
        $unit = Unit::query()->create(['nama_unit' => 'Departemen TI', 'jenis_unit' => 'departemen']);
        $pemohon = $this->akun(PeranNama::PEMOHON, ['id_unit' => $unit->id_unit]);
        $ruanganAsal = $this->buatRuangan('Lab Pemrograman', 'LAB-101', $unit);
        $ruanganTujuan = $this->buatRuangan('Ruang Dosen TI', 'DSN-201', $unit);
        $aset = $this->buatAsetAktif($ruanganAsal, $pemohon);

        $keteranganParts = [
            'Perihal: Pemindahan Komputer Dosen',
            'Unit Pengusul: Departemen TI',
            'Jenis Mutasi: Antarruangan dalam fakultas',
            'Tanggal Usulan Pemindahan: 2026-11-25',
            'Alasan & Manfaat: Kebutuhan persiapan akreditasi dan ruang dosen',
        ];

        $pengajuan = Pengajuan::query()->create([
            'id_pemohon' => $pemohon->id_pengguna,
            'nomor_pengajuan' => 'MTS-2026-0077',
            'jenis_pengajuan' => 'mutasi',
            'status' => 'diajukan',
            'keterangan' => implode("\n", $keteranganParts),
            'tanggal_pengajuan' => now(),
        ]);

        ItemMutasi::query()->create([
            'id_pengajuan' => $pengajuan->id_pengajuan,
            'id_aset' => $aset->id_aset,
            'id_ruangan_tujuan' => $ruanganTujuan->id_ruangan,
            'id_pengguna_pj' => $pemohon->id_pengguna,
        ]);

        $this->actingAs($pemohon)
            ->get(route('pemohon.pengajuan.show', $pengajuan->id_pengajuan))
            ->assertOk()
            ->assertInertia(function ($page) use ($ruanganAsal, $ruanganTujuan, $aset) {
                $p = $page->toArray()['props']['pengajuan'];
                $this->assertEquals('mutasi', $p['jenis_pengajuan']);
                $this->assertEquals(0, $p['total_estimasi']);
                $this->assertNotNull($p['mutasi_meta']);
                $this->assertEquals('Antarruangan dalam fakultas', $p['mutasi_meta']['jenis_mutasi']);
                $this->assertEquals('2026-11-25', $p['mutasi_meta']['tanggal_mutasi']);

                $item = $p['items'][0];
                $this->assertEquals($aset->kode_aset, $item['kode_aset']);
                $this->assertStringContainsString($ruanganAsal->nama_ruangan, $item['ruangan_asal']);
                $this->assertStringContainsString($ruanganTujuan->nama_ruangan, $item['ruangan_tujuan']);
                $this->assertEquals('Antarruangan dalam fakultas', $item['jenis_mutasi']);
                $this->assertStringContainsString('akreditasi', $item['alasan_mutasi']);
            });
    }

    public function test_pemeriksaan_index_operator_memuat_rincian_lengkap_dan_metadata_mutasi(): void
    {
        $unit = Unit::query()->create(['nama_unit' => 'Departemen SI', 'jenis_unit' => 'departemen']);
        $pemohon = $this->akun(PeranNama::PEMOHON, ['id_unit' => $unit->id_unit]);
        $operator = $this->akun(PeranNama::OPERATOR, ['id_unit' => $unit->id_unit]);
        $ruanganAsal = $this->buatRuangan('Lab Sistem Informasi', 'LSI-101', $unit);
        $ruanganTujuan = $this->buatRuangan('Ruang Riset Data', 'RRD-201', $unit);
        $aset = $this->buatAsetAktif($ruanganAsal, $pemohon);

        $keteranganParts = [
            'Perihal: Pemindahan Server Lab',
            'Unit Pengusul: Departemen SI',
            'Jenis Mutasi: Antarruangan dalam fakultas',
            'Tanggal Usulan Pemindahan: 2026-12-01',
            'Alasan & Manfaat: Optimalisasi utilitas server dan pendingin ruangan',
        ];

        $pengajuan = Pengajuan::query()->create([
            'id_pemohon' => $pemohon->id_pengguna,
            'nomor_pengajuan' => 'MTS-2026-0099',
            'jenis_pengajuan' => 'mutasi',
            'status' => 'disetujui_pimpinan',
            'keterangan' => implode("\n", $keteranganParts),
            'tanggal_pengajuan' => now(),
        ]);

        ItemMutasi::query()->create([
            'id_pengajuan' => $pengajuan->id_pengajuan,
            'id_aset' => $aset->id_aset,
            'id_ruangan_tujuan' => $ruanganTujuan->id_ruangan,
            'id_pengguna_pj' => $pemohon->id_pengguna,
        ]);

        $this->actingAs($operator)
            ->get(route('pemeriksaan.index', ['tab' => 'antrean']))
            ->assertOk()
            ->assertInertia(function ($page) use ($ruanganAsal, $ruanganTujuan, $aset) {
                $daftar = $page->toArray()['props']['daftarPemeriksaan']['data'];
                $this->assertNotEmpty($daftar);

                $target = collect($daftar)->firstWhere('nomor_pengajuan', 'MTS-2026-0099');
                $this->assertNotNull($target);
                $this->assertEquals('mutasi', $target['jenis_pengajuan']);
                $this->assertNotNull($target['items']);
                $this->assertCount(1, $target['items']);

                $item = $target['items'][0];
                $this->assertEquals($aset->kode_aset, $item['kode_aset']);
                $this->assertStringContainsString($ruanganAsal->nama_ruangan, $item['ruangan_asal']);
                $this->assertStringContainsString($ruanganTujuan->nama_ruangan, $item['ruangan_tujuan']);
                $this->assertEquals('Antarruangan dalam fakultas', $item['jenis_mutasi']);
                $this->assertEquals('2026-12-01', $item['tanggal_mutasi']);
                $this->assertStringContainsString('Optimalisasi', $item['alasan_mutasi']);
            });
    }

    public function test_validasi_antarruangan_departemen_unit_dan_kompatibilitas_label_lama(): void
    {
        [$unitA, $unitB, $ruanganA1, $ruanganA2, $ruanganB1, $pemohon, $pegawai, $pjBaru, $aset] =
            $this->siapkanDataValidasiJenisMutasi();

        // Tolak jika ruangan tujuan sama dengan ruangan asal (label baru)
        $this->actingAs($pemohon)
            ->post(route('pemohon.pengajuan.mutasi.store'), [
                'aksi' => 'draft',
                'perihal' => 'Mutasi ruangan sama',
                'jenis_mutasi' => 'Antarruangan dalam departemen/unit',
                'tanggal_mutasi' => now()->format('Y-m-d'),
                'alasan_mutasi' => 'Uji validasi ruangan sama',
                'items' => [[
                    'id_aset' => $aset->id_aset,
                    'id_ruangan_tujuan' => $ruanganA1->id_ruangan,
                    'id_pengguna_pj_tujuan' => null,
                ]],
            ])
            ->assertSessionHasErrors('items.0.id_ruangan_tujuan');

        // Tolak jika ruangan tujuan berada di unit BERBEDA
        $this->actingAs($pemohon)
            ->post(route('pemohon.pengajuan.mutasi.store'), [
                'aksi' => 'draft',
                'perihal' => 'Mutasi beda unit tapi pilih antarruangan',
                'jenis_mutasi' => 'Antarruangan dalam departemen/unit',
                'tanggal_mutasi' => now()->format('Y-m-d'),
                'alasan_mutasi' => 'Uji validasi beda unit',
                'items' => [[
                    'id_aset' => $aset->id_aset,
                    'id_ruangan_tujuan' => $ruanganB1->id_ruangan,
                    'id_pengguna_pj_tujuan' => null,
                ]],
            ])
            ->assertSessionHasErrors('items.0.id_ruangan_tujuan');

        // Lolos jika ruangan berbeda dalam unit yang sama (label baru)
        $this->actingAs($pemohon)
            ->post(route('pemohon.pengajuan.mutasi.store'), [
                'aksi' => 'draft',
                'perihal' => 'Mutasi valid antarruangan',
                'jenis_mutasi' => 'Antarruangan dalam departemen/unit',
                'tanggal_mutasi' => now()->format('Y-m-d'),
                'alasan_mutasi' => 'Uji lolos antarruangan',
                'items' => [[
                    'id_aset' => $aset->id_aset,
                    'id_ruangan_tujuan' => $ruanganA2->id_ruangan,
                    'id_pengguna_pj_tujuan' => null,
                ]],
            ])
            ->assertSessionHasNoErrors();

        // Kompatibilitas label lama "Antarruangan dalam fakultas" tetap berlaku aturan yang sama
        $this->actingAs($pegawai)
            ->post(route('pegawai.usulan.mutasi.store'), [
                'perihal' => 'Usulan label lama beda unit',
                'jenis_mutasi' => 'Antarruangan dalam fakultas',
                'tanggal_mutasi' => now()->format('Y-m-d'),
                'alasan_mutasi' => 'Uji kompatibilitas label lama',
                'items' => [[
                    'id_aset' => $aset->id_aset,
                    'id_ruangan_tujuan' => $ruanganB1->id_ruangan,
                    'id_pengguna_pj_tujuan' => null,
                ]],
            ])
            ->assertSessionHasErrors('items.0.id_ruangan_tujuan');
    }

    public function test_validasi_antarunit_internal_fti(): void
    {
        [$unitA, $unitB, $ruanganA1, $ruanganA2, $ruanganB1, $pemohon, $pegawai, $pjBaru, $aset] =
            $this->siapkanDataValidasiJenisMutasi();

        // Tolak jika ruangan tujuan masih satu unit dengan ruangan asal
        $this->actingAs($pegawai)
            ->post(route('pegawai.usulan.mutasi.store'), [
                'perihal' => 'Usulan antarunit satu unit',
                'jenis_mutasi' => 'Antarunit kerja internal FTI',
                'tanggal_mutasi' => now()->format('Y-m-d'),
                'alasan_mutasi' => 'Uji tolak satu unit',
                'items' => [[
                    'id_aset' => $aset->id_aset,
                    'id_ruangan_tujuan' => $ruanganA2->id_ruangan,
                    'id_pengguna_pj_tujuan' => null,
                ]],
            ])
            ->assertSessionHasErrors('items.0.id_ruangan_tujuan');

        // Lolos jika ruangan tujuan di unit berbeda
        $this->actingAs($pegawai)
            ->post(route('pegawai.usulan.mutasi.store'), [
                'perihal' => 'Usulan antarunit valid',
                'jenis_mutasi' => 'Antarunit kerja internal FTI',
                'tanggal_mutasi' => now()->format('Y-m-d'),
                'alasan_mutasi' => 'Uji lolos beda unit',
                'items' => [[
                    'id_aset' => $aset->id_aset,
                    'id_ruangan_tujuan' => $ruanganB1->id_ruangan,
                    'id_pengguna_pj_tujuan' => null,
                ]],
            ])
            ->assertSessionHasNoErrors();
    }

    public function test_validasi_perubahan_penanggung_jawab_dan_auto_ruangan_asal(): void
    {
        [$unitA, $unitB, $ruanganA1, $ruanganA2, $ruanganB1, $pemohon, $pegawai, $pjBaru, $aset] =
            $this->siapkanDataValidasiJenisMutasi();

        // Tolak jika PJ baru kosong
        $this->actingAs($pemohon)
            ->post(route('pemohon.pengajuan.mutasi.store'), [
                'aksi' => 'draft',
                'perihal' => 'Mutasi PJ kosong',
                'jenis_mutasi' => 'Perubahan penanggung jawab',
                'tanggal_mutasi' => now()->format('Y-m-d'),
                'alasan_mutasi' => 'Uji PJ wajib',
                'items' => [[
                    'id_aset' => $aset->id_aset,
                    'id_ruangan_tujuan' => $ruanganA2->id_ruangan,
                    'id_pengguna_pj_tujuan' => null,
                ]],
            ])
            ->assertSessionHasErrors('items.0.id_pengguna_pj_tujuan');

        // Tolak jika PJ baru sama dengan PJ asal
        $this->actingAs($pemohon)
            ->post(route('pemohon.pengajuan.mutasi.store'), [
                'aksi' => 'draft',
                'perihal' => 'Mutasi PJ sama',
                'jenis_mutasi' => 'Perubahan penanggung jawab',
                'tanggal_mutasi' => now()->format('Y-m-d'),
                'alasan_mutasi' => 'Uji PJ sama',
                'items' => [[
                    'id_aset' => $aset->id_aset,
                    'id_ruangan_tujuan' => $ruanganA1->id_ruangan,
                    'id_pengguna_pj_tujuan' => $pegawai->id_pengguna,
                ]],
            ])
            ->assertSessionHasErrors('items.0.id_pengguna_pj_tujuan');

        // Lolos meskipun kirim ruangan berbeda / kosong -> otomatis disimpan sama dengan ruangan asal
        $this->actingAs($pegawai)
            ->post(route('pegawai.usulan.mutasi.store'), [
                'perihal' => 'Mutasi PJ valid',
                'jenis_mutasi' => 'Perubahan penanggung jawab',
                'tanggal_mutasi' => now()->format('Y-m-d'),
                'alasan_mutasi' => 'Uji auto ruangan asal',
                'items' => [[
                    'id_aset' => $aset->id_aset,
                    'id_ruangan_tujuan' => $ruanganB1->id_ruangan,
                    'id_pengguna_pj_tujuan' => $pjBaru->id_pengguna,
                ]],
            ])
            ->assertSessionHasNoErrors();

        $item = ItemMutasi::query()->where('id_aset', $aset->id_aset)->latest('id_item_mutasi')->first();
        $this->assertNotNull($item);
        $this->assertSame($ruanganA1->id_ruangan, $item->id_ruangan_tujuan);
        $this->assertSame($pjBaru->id_pengguna, $item->id_pengguna_pj);
    }

    public function test_aset_dalam_mutasi_aktif_disembunyikan_dari_form_kepala_unit_dan_pegawai(): void
    {
        Storage::fake('public');
        [$unitA, $unitB, $ruanganA1, $ruanganA2, $ruanganB1, $pemohon, $pegawai, $pjBaru, $aset] =
            $this->siapkanDataValidasiJenisMutasi();

        $this->actingAs($pemohon)
            ->post(route('pemohon.pengajuan.mutasi.store'), [
                'aksi' => 'diajukan',
                'perihal' => 'Mutasi aktif mengunci pilihan aset',
                'jenis_mutasi' => 'Antarruangan dalam departemen/unit',
                'tanggal_mutasi' => now()->format('Y-m-d'),
                'alasan_mutasi' => 'Uji aset aktif tidak muncul di form baru',
                'items' => [[
                    'id_aset' => $aset->id_aset,
                    'id_ruangan_tujuan' => $ruanganA2->id_ruangan,
                    'id_pengguna_pj_tujuan' => null,
                ]],
                'lampiran' => [UploadedFile::fake()->create('surat-mutasi.pdf', 120, 'application/pdf')],
            ])
            ->assertSessionHasNoErrors();

        $this->actingAs($pemohon)
            ->get(route('pemohon.mutasi'))
            ->assertOk()
            ->assertInertia(function ($page) use ($aset) {
                $ids = collect($page->toArray()['props']['daftarAset'])->pluck('id_aset')->all();
                $this->assertNotContains($aset->id_aset, $ids);
            });

        $this->actingAs($pegawai)
            ->get(route('pegawai.usulan'))
            ->assertOk()
            ->assertInertia(function ($page) use ($aset) {
                $ids = collect($page->toArray()['props']['asetUnit'])->pluck('id_aset')->all();
                $this->assertNotContains($aset->id_aset, $ids);
            });
    }

    public function test_kirim_draft_mutasi_lama_ditolak_saat_proses_dekan_maupun_setelah_aset_sudah_pindah(): void
    {
        Storage::fake('public');
        [$unitA, $unitB, $ruanganA1, $ruanganA2, $ruanganB1, $pemohon, $pegawai, $pjBaru, $aset] =
            $this->siapkanDataValidasiJenisMutasi();

        // 1. Buat Draf 1 (pindah ke Ruang A2) lengkap dengan lampiran
        $this->actingAs($pemohon)
            ->post(route('pemohon.pengajuan.mutasi.store'), [
                'aksi' => 'draft',
                'perihal' => 'Draf Mutasi Lama ke Ruang A2',
                'jenis_mutasi' => 'Antarruangan dalam departemen/unit',
                'tanggal_mutasi' => now()->format('Y-m-d'),
                'alasan_mutasi' => 'Draf disimpan lebih dulu',
                'items' => [[
                    'id_aset' => $aset->id_aset,
                    'id_ruangan_tujuan' => $ruanganA2->id_ruangan,
                    'id_pengguna_pj_tujuan' => null,
                ]],
                'lampiran' => [UploadedFile::fake()->create('draf-lama.pdf', 100, 'application/pdf')],
            ])
            ->assertSessionHasNoErrors();

        $draftLama = Pengajuan::query()
            ->where('id_pemohon', $pemohon->id_pengguna)
            ->where('status', 'draft')
            ->latest('id_pengajuan')
            ->firstOrFail();

        // 2. Buat Pengajuan Baru 2 untuk aset yang sama dan langsung kirim (sedang proses di Dekan)
        $this->actingAs($pemohon)
            ->post(route('pemohon.pengajuan.mutasi.store'), [
                'aksi' => 'diajukan',
                'perihal' => 'Pengajuan Mutasi Aktif di Dekan',
                'jenis_mutasi' => 'Antarruangan dalam departemen/unit',
                'tanggal_mutasi' => now()->format('Y-m-d'),
                'alasan_mutasi' => 'Langsung dikirim ke pimpinan',
                'items' => [[
                    'id_aset' => $aset->id_aset,
                    'id_ruangan_tujuan' => $ruanganA2->id_ruangan,
                    'id_pengguna_pj_tujuan' => null,
                ]],
                'lampiran' => [UploadedFile::fake()->create('mutasi-aktif.pdf', 100, 'application/pdf')],
            ])
            ->assertSessionHasNoErrors();

        $mutasiAktif = Pengajuan::query()
            ->where('id_pemohon', $pemohon->id_pengguna)
            ->where('status', 'diajukan')
            ->latest('id_pengajuan')
            ->firstOrFail();

        // Saat Mutasi 2 masih proses di Dekan, klik Kirim pada Draf 1 WAJIB ditolak
        $this->actingAs($pemohon)
            ->post(route('pemohon.pengajuan.kirim', $draftLama->id_pengajuan))
            ->assertSessionHasErrors('status');
        $this->assertSame('draft', $draftLama->fresh()->status);

        // 3. Simulasikan Mutasi 2 selesai dieksekusi: aset kini sudah resmi berada di Ruang A2
        $mutasiAktif->update(['status' => 'selesai']);
        PenempatanAset::query()
            ->where('id_aset', $aset->id_aset)
            ->whereNull('tanggal_selesai')
            ->update(['tanggal_selesai' => now()]);
        PenempatanAset::query()->create([
            'id_aset' => $aset->id_aset,
            'id_ruangan' => $ruanganA2->id_ruangan,
            'id_pengguna_pj' => $pegawai->id_pengguna,
            'tanggal_mulai' => now(),
            'tanggal_selesai' => null,
            'keterangan' => 'Hasil eksekusi mutasi aktif',
        ]);

        // Klik Kirim langsung pada Draf 1 (yang tujuannya juga Ruang A2) tetap WAJIB ditolak
        $this->actingAs($pemohon)
            ->post(route('pemohon.pengajuan.kirim', $draftLama->id_pengajuan))
            ->assertSessionHasErrors('status');
        $this->assertSame('draft', $draftLama->fresh()->status);
    }

    public function test_operator_eksekusi_mutasi_ditolak_jika_override_tujuan_kembali_ke_ruangan_asal(): void
    {
        [$unitA, $unitB, $ruanganA1, $ruanganA2, $ruanganB1, $pemohon, $pegawai, $pjBaru, $aset] =
            $this->siapkanDataValidasiJenisMutasi();
        $operator = $this->akun(PeranNama::OPERATOR);

        $pengajuan = Pengajuan::query()->create([
            'id_pemohon' => $pemohon->id_pengguna,
            'nomor_pengajuan' => 'MTS-2026-8899',
            'jenis_pengajuan' => 'mutasi',
            'tanggal_pengajuan' => now(),
            'keterangan' => "Perihal: Uji Override Eksekusi\nJenis Mutasi: Antarruangan dalam departemen/unit\nTanggal Usulan Pemindahan: " . now()->toDateString() . "\nAlasan & Manfaat: Uji",
            'status' => 'disetujui_pimpinan',
        ]);

        $itemMutasi = ItemMutasi::query()->create([
            'id_pengajuan' => $pengajuan->id_pengajuan,
            'id_aset' => $aset->id_aset,
            'id_ruangan_tujuan' => $ruanganA2->id_ruangan,
            'id_pengguna_pj' => null,
        ]);

        // Operator mencoba override ruangan tujuan kembali ke Ruang A1 (ruangan asal) -> wajib ditolak
        $this->actingAs($operator)
            ->post(route('mutasi.proses', $pengajuan->id_pengajuan), [
                'tanggal_eksekusi' => now()->toDateString(),
                'items' => [[
                    'id_item_mutasi' => $itemMutasi->id_item_mutasi,
                    'id_ruangan_tujuan' => $ruanganA1->id_ruangan,
                    'id_pengguna_pj_tujuan' => null,
                ]],
            ])
            ->assertSessionHasErrors('items.0.id_ruangan_tujuan');

        $this->assertSame('disetujui_pimpinan', $pengajuan->fresh()->status);
        $this->assertSame($ruanganA1->id_ruangan, $aset->fresh()->penempatanAktif->id_ruangan);

        // Eksekusi valid tanpa mengisi PJ baru -> ruangan pindah ke Ruang A2 dan PJ lama tetap dipertahankan di Master Aset
        $this->actingAs($operator)
            ->post(route('mutasi.proses', $pengajuan->id_pengajuan), [
                'tanggal_eksekusi' => now()->toDateString(),
                'items' => [[
                    'id_item_mutasi' => $itemMutasi->id_item_mutasi,
                    'id_ruangan_tujuan' => $ruanganA2->id_ruangan,
                    'id_pengguna_pj_tujuan' => null,
                ]],
            ])
            ->assertRedirect(route('mutasi.index'));

        $penempatanBaru = $aset->fresh()->penempatanAktif;
        $this->assertNotNull($penempatanBaru);
        $this->assertSame($ruanganA2->id_ruangan, $penempatanBaru->id_ruangan);
        $this->assertSame($pegawai->id_pengguna, $penempatanBaru->id_pengguna_pj);
    }

    private function siapkanDataValidasiJenisMutasi(): array
    {
        $unitA = Unit::create(['nama_unit' => 'Departemen Uji A', 'jenis_unit' => 'departemen']);
        $unitB = Unit::create(['nama_unit' => 'Departemen Uji B', 'jenis_unit' => 'departemen']);

        $ruanganA1 = $this->buatRuangan('Ruang A1', 'UA-101', $unitA);
        $ruanganA2 = $this->buatRuangan('Ruang A2', 'UA-102', $unitA);
        $ruanganB1 = $this->buatRuangan('Ruang B1', 'UB-201', $unitB);

        $pemohon = $this->akun(PeranNama::PEMOHON, ['id_unit' => $unitA->id_unit]);
        $pegawai = $this->akun(PeranNama::PEGAWAI, ['id_unit' => $unitA->id_unit]);
        $pjBaru = $this->akun(PeranNama::PEGAWAI, ['id_unit' => $unitA->id_unit]);

        $aset = $this->buatAsetAktif($ruanganA1, $pegawai);

        return [$unitA, $unitB, $ruanganA1, $ruanganA2, $ruanganB1, $pemohon, $pegawai, $pjBaru, $aset];
    }
}
