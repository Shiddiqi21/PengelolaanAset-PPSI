<?php

namespace App\Services;

use App\Http\Requests\ArsipkanBastRequest;
use App\Http\Requests\StoreBastRequest;
use App\Models\Aset;
use App\Models\BeritaAcara;
use App\Models\BeritaAcaraItem;
use App\Models\Dokumen;
use App\Models\PenerimaanAset;
use App\Models\Pengajuan;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class BastService
{
    public const PEJABAT_WD2_NAMA = 'Husnil Kamil, M.T.';

    public const PEJABAT_WD2_JABATAN = 'Wakil Dekan II Bidang Umum dan Keuangan FTI Universitas Andalas';

    public const PEJABAT_WD2_NIP = '198201182008121002';

    public const PEJABAT_DEKAN_NAMA = 'Dr. Ahmad Syafruddin Indrapriyatna, M.T.';

    public const PEJABAT_DEKAN_JABATAN = 'Dekan Fakultas Teknologi Informasi Universitas Andalas';

    public const PEJABAT_DEKAN_NIP = '196608121993031002';

    public const PEJABAT_KASI_PUSAT_NAMA = 'Kepala Seksi Penatausahaan, Pendayagunaan & Pengendalian Aset';

    public const PEJABAT_KASI_PUSAT_JABATAN = 'Kepala Seksi Penatausahaan, Pendayagunaan & Pengendalian Aset Universitas Andalas';

    public const PEJABAT_KASI_PUSAT_NIP = '-';

    /**
     * Peta view Blade PDF berdasarkan jenis BAST (4 format resmi + kompatibilitas jenis lama).
     */
    public function viewPdfUntukJenis(string $jenisBast): string
    {
        return match ($jenisBast) {
            BeritaAcara::JENIS_DISTRIBUSI_INTERNAL, 'penerimaan' => 'pdf.bast.distribusi_internal',
            BeritaAcara::JENIS_SERAH_TERIMA_ANTAR_UNIT, 'hibah', 'penjualan' => 'pdf.bast.serah_terima_antar_unit',
            BeritaAcara::JENIS_TRANSFER_KELUAR_MASUK, 'mutasi' => 'pdf.bast.transfer_keluar_masuk',
            BeritaAcara::JENIS_PENGEMBALIAN_PUSAT => 'pdf.bast.pengembalian_pusat',
            default => 'pdf.bast.distribusi_internal',
        };
    }

    /**
     * Kelompokkan nilai kolom jenis_bast untuk filter daftar BAST.
     *
     * @return list<string>
     */
    public function kelompokFilterJenis(string $jenis): array
    {
        return match ($jenis) {
            BeritaAcara::JENIS_DISTRIBUSI_INTERNAL => [BeritaAcara::JENIS_DISTRIBUSI_INTERNAL, 'penerimaan'],
            BeritaAcara::JENIS_SERAH_TERIMA_ANTAR_UNIT => [BeritaAcara::JENIS_SERAH_TERIMA_ANTAR_UNIT, 'hibah', 'penjualan'],
            BeritaAcara::JENIS_TRANSFER_KELUAR_MASUK => [BeritaAcara::JENIS_TRANSFER_KELUAR_MASUK, 'mutasi'],
            BeritaAcara::JENIS_PENGEMBALIAN_PUSAT => [BeritaAcara::JENIS_PENGEMBALIAN_PUSAT],
            default => [$jenis],
        };
    }

    /**
     * Hitung statistik ringkas untuk kartu KPI halaman BAST.
     *
     * @return array<string, int>
     */
    public function hitungStatistik(): array
    {
        return [
            'total_bast' => BeritaAcara::count(),
            'draf_menunggu' => BeritaAcara::where('status', 'draft')->count(),
            'arsip_selesai' => BeritaAcara::where('status', 'selesai')->count(),
            'ttd_menunggu_verifikasi' => BeritaAcara::where('status_tanda_tangan', BeritaAcara::TTD_MENUNGGU_VERIFIKASI)->count(),
            'ttd_terverifikasi' => BeritaAcara::where(function ($q) {
                $q->where('status_tanda_tangan', BeritaAcara::TTD_TERVERIFIKASI)
                    ->orWhere('status', 'selesai');
            })->count(),
            'distribusi_internal' => BeritaAcara::whereIn('jenis_bast', $this->kelompokFilterJenis(BeritaAcara::JENIS_DISTRIBUSI_INTERNAL))->count(),
            'serah_terima_antar_unit' => BeritaAcara::whereIn('jenis_bast', $this->kelompokFilterJenis(BeritaAcara::JENIS_SERAH_TERIMA_ANTAR_UNIT))->count(),
            'transfer_keluar_masuk' => BeritaAcara::whereIn('jenis_bast', $this->kelompokFilterJenis(BeritaAcara::JENIS_TRANSFER_KELUAR_MASUK))->count(),
            'pengembalian_pusat' => BeritaAcara::where('jenis_bast', BeritaAcara::JENIS_PENGEMBALIAN_PUSAT)->count(),
        ];
    }

    /**
     * Ambil daftar transaksi referensi yang siap dibuatkan BAST untuk ke-4 format resmi FTI Unand.
     *
     * @return array<string, Collection<int, array<string, mixed>>>
     */
    public function daftarTransaksiSiapBast(): array
    {
        $penerimaanSiap = PenerimaanAset::query()
            ->whereDoesntHave('beritaAcara')
            ->with([
                'pengajuan.pemohon.unit',
                'vendor',
                'itemPenerimaan.itemPengadaan.kategori',
                'itemPenerimaan.aset',
            ])
            ->orderByDesc('id_penerimaan')
            ->get()
            ->map(function (PenerimaanAset $pen) {
                $pemohon = $pen->pengajuan?->pemohon;
                $unitNama = $pemohon?->unit?->nama_unit ?? 'Departemen / Unit FTI';

                return [
                    'jenis' => BeritaAcara::JENIS_DISTRIBUSI_INTERNAL,
                    'sumber' => 'penerimaan',
                    'id_referensi' => $pen->id_penerimaan,
                    'nomor_referensi' => $pen->nomor_nota,
                    'label' => "Penerimaan: {$pen->nomor_nota} — {$unitNama}",
                    'id_penerimaan' => $pen->id_penerimaan,
                    'id_pengajuan' => $pen->id_pengajuan,
                    'tanggal' => $pen->tanggal_terima?->toDateString() ?? now()->toDateString(),
                    'pihak_pertama_default' => self::PEJABAT_WD2_NAMA,
                    'pihak_pertama_jabatan_default' => self::PEJABAT_WD2_JABATAN,
                    'pihak_pertama_nip_default' => self::PEJABAT_WD2_NIP,
                    'pihak_kedua_default' => $pemohon?->nama_lengkap ?? "Ketua {$unitNama}",
                    'pihak_kedua_jabatan_default' => "Ketua Departemen / Pemegang Barang ({$unitNama})",
                    'pihak_kedua_nip_default' => $pemohon?->nip ?? '-',
                    'keterangan_default' => "Penyerahan aset hasil pengadaan melalui Nota Penerimaan {$pen->nomor_nota}",
                    'items' => $pen->itemPenerimaan->map(function ($it) use ($pen) {
                        $aset = $it->aset->first();
                        $tahun = (string) ($aset?->tahun_perolehan ?? $pen->tanggal_terima?->year ?? date('Y'));

                        return [
                            'id_aset' => $aset?->id_aset,
                            'kode_aset' => $aset?->kode_aset ?? '',
                            'nup' => $aset ? (string) $aset->id_aset : '1',
                            'nama_barang' => $it->itemPengadaan?->nama_barang ?? 'Barang BM UNAND',
                            'merek_tipe' => $aset?->merek_tipe ?? ($it->itemPengadaan?->spesifikasi ?? '-'),
                            'tahun_pembuatan' => $tahun,
                            'tahun_perolehan' => $tahun,
                            'tanggal_perolehan' => $pen->tanggal_terima?->toDateString() ?? now()->toDateString(),
                            'nilai_perolehan' => $aset?->harga_perolehan ?? ($it->itemPengadaan?->estimasi_anggaran ?? 0),
                            'spesifikasi' => $it->itemPengadaan?->spesifikasi ?? '-',
                            'nomor_seri' => $aset?->nomor_seri ?? '',
                            'jumlah' => $it->jumlah_diterima ?? 1,
                            'satuan' => 'unit',
                            'kondisi' => 'baik',
                            'keterangan' => $it->catatan_kekurangan,
                            'foto_kondisi_path' => $aset?->foto_path,
                        ];
                    })->values(),
                ];
            });

        $mutasiSiap = Pengajuan::query()
            ->where('jenis_pengajuan', 'mutasi')
            ->where('status', 'selesai')
            ->whereDoesntHave('beritaAcara')
            ->with([
                'pemohon.unit',
                'itemMutasi.aset.kategori',
                'itemMutasi.ruanganAsal.gedung',
                'itemMutasi.ruanganTujuan.gedung',
                'itemMutasi.penanggungJawabTujuan',
            ])
            ->orderByDesc('id_pengajuan')
            ->get();

        $distribusiDariMutasi = $mutasiSiap->map(function (Pengajuan $p) {
            $itemPertama = $p->itemMutasi->first();
            $ruanganTujuan = $itemPertama?->ruanganTujuan?->nama_ruangan ?? 'Unit Tujuan FTI';
            $pjBaru = $itemPertama?->penanggungJawabTujuan;

            return [
                'jenis' => BeritaAcara::JENIS_DISTRIBUSI_INTERNAL,
                'sumber' => 'pengajuan',
                'id_referensi' => $p->id_pengajuan,
                'nomor_referensi' => $p->nomor_pengajuan,
                'label' => "Mutasi Internal: {$p->nomor_pengajuan} → {$ruanganTujuan}",
                'id_penerimaan' => '',
                'id_pengajuan' => $p->id_pengajuan,
                'tanggal' => now()->toDateString(),
                'pihak_pertama_default' => self::PEJABAT_WD2_NAMA,
                'pihak_pertama_jabatan_default' => self::PEJABAT_WD2_JABATAN,
                'pihak_pertama_nip_default' => self::PEJABAT_WD2_NIP,
                'pihak_kedua_default' => $pjBaru?->nama_lengkap ?? $p->pemohon?->nama_lengkap ?? 'Pemegang Barang',
                'pihak_kedua_jabatan_default' => "Penanggung Jawab / Pemegang Barang ({$ruanganTujuan})",
                'pihak_kedua_nip_default' => $pjBaru?->nip ?? '-',
                'keterangan_default' => "Distribusi / mutasi internal berdasarkan pengajuan {$p->nomor_pengajuan}",
                'items' => $this->petaItemDariRelasiAset($p->itemMutasi),
            ];
        });

        $transferDariMutasi = $mutasiSiap->map(function (Pengajuan $p) {
            $itemPertama = $p->itemMutasi->first();
            $ruanganTujuan = $itemPertama?->ruanganTujuan?->nama_ruangan ?? 'Unit Tujuan UNAND';
            $pjBaru = $itemPertama?->penanggungJawabTujuan;

            return [
                'jenis' => BeritaAcara::JENIS_TRANSFER_KELUAR_MASUK,
                'sumber' => 'pengajuan',
                'id_referensi' => $p->id_pengajuan,
                'nomor_referensi' => $p->nomor_pengajuan,
                'label' => "Transfer BM UNAND: {$p->nomor_pengajuan} → {$ruanganTujuan}",
                'id_penerimaan' => '',
                'id_pengajuan' => $p->id_pengajuan,
                'tanggal' => now()->toDateString(),
                'pihak_pertama_default' => self::PEJABAT_DEKAN_NAMA,
                'pihak_pertama_jabatan_default' => self::PEJABAT_DEKAN_JABATAN,
                'pihak_pertama_nip_default' => self::PEJABAT_DEKAN_NIP,
                'pihak_kedua_default' => $pjBaru?->nama_lengkap ?? "Pimpinan {$ruanganTujuan}",
                'pihak_kedua_jabatan_default' => "Kepala Unit / Penerima Transfer ({$ruanganTujuan})",
                'pihak_kedua_nip_default' => $pjBaru?->nip ?? '-',
                'keterangan_default' => "Transfer Keluar – Transfer Masuk BM UNAND berdasarkan usulan {$p->nomor_pengajuan}",
                'items' => $this->petaItemDariRelasiAset($p->itemMutasi),
            ];
        });

        $penghapusanSiap = Pengajuan::query()
            ->where('jenis_pengajuan', 'penghapusan')
            ->where('status', 'selesai')
            ->whereDoesntHave('beritaAcara')
            ->with([
                'pemohon.unit',
                'itemPenghapusan.aset.kategori',
            ])
            ->orderByDesc('id_pengajuan')
            ->get();

        $antarUnitSiap = $penghapusanSiap->map(function (Pengajuan $p) {
            $itemPertama = $p->itemPenghapusan->first();
            $penerima = $itemPertama?->pihak_penerima ?? 'Unit Penerima di Lingkungan Universitas Andalas';

            return [
                'jenis' => BeritaAcara::JENIS_SERAH_TERIMA_ANTAR_UNIT,
                'sumber' => 'pengajuan',
                'id_referensi' => $p->id_pengajuan,
                'nomor_referensi' => $p->nomor_pengajuan,
                'label' => "Serah Terima Antar Unit: {$p->nomor_pengajuan} ({$penerima})",
                'id_penerimaan' => '',
                'id_pengajuan' => $p->id_pengajuan,
                'tanggal' => now()->toDateString(),
                'pihak_pertama_default' => self::PEJABAT_DEKAN_NAMA,
                'pihak_pertama_jabatan_default' => self::PEJABAT_DEKAN_JABATAN,
                'pihak_pertama_nip_default' => self::PEJABAT_DEKAN_NIP,
                'pihak_kedua_default' => $penerima,
                'pihak_kedua_jabatan_default' => 'Pimpinan / Penanggung Jawab Unit Penerima UNAND',
                'pihak_kedua_nip_default' => '-',
                'keterangan_default' => "Serah terima fisik aset antar unit berdasarkan usulan {$p->nomor_pengajuan}",
                'items' => $this->petaItemDariRelasiAset($p->itemPenghapusan),
            ];
        });

        $pengembalianSiap = $penghapusanSiap->map(function (Pengajuan $p) {
            return [
                'jenis' => BeritaAcara::JENIS_PENGEMBALIAN_PUSAT,
                'sumber' => 'pengajuan',
                'id_referensi' => $p->id_pengajuan,
                'nomor_referensi' => $p->nomor_pengajuan,
                'label' => "Pengembalian Pusat: {$p->nomor_pengajuan} (" . $p->itemPenghapusan->count() . ' unit)',
                'id_penerimaan' => '',
                'id_pengajuan' => $p->id_pengajuan,
                'tanggal' => now()->toDateString(),
                'pihak_pertama_default' => self::PEJABAT_WD2_NAMA,
                'pihak_pertama_jabatan_default' => self::PEJABAT_WD2_JABATAN,
                'pihak_pertama_nip_default' => self::PEJABAT_WD2_NIP,
                'pihak_kedua_default' => self::PEJABAT_KASI_PUSAT_NAMA,
                'pihak_kedua_jabatan_default' => self::PEJABAT_KASI_PUSAT_JABATAN,
                'pihak_kedua_nip_default' => self::PEJABAT_KASI_PUSAT_NIP,
                'keterangan_default' => "Pengembalian barang lama/rusak/tidak terpakai ke Universitas Andalas ({$p->nomor_pengajuan})",
                'items' => $this->petaItemDariRelasiAset($p->itemPenghapusan),
            ];
        });

        return [
            BeritaAcara::JENIS_DISTRIBUSI_INTERNAL => $penerimaanSiap->concat($distribusiDariMutasi)->values(),
            BeritaAcara::JENIS_SERAH_TERIMA_ANTAR_UNIT => $antarUnitSiap->values(),
            BeritaAcara::JENIS_TRANSFER_KELUAR_MASUK => $transferDariMutasi->concat($antarUnitSiap)->values(),
            BeritaAcara::JENIS_PENGEMBALIAN_PUSAT => $pengembalianSiap->values(),
        ];
    }

    /**
     * Daftar aset aktif/rusak untuk opsi penambahan item manual saat menyusun BAST.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function daftarAsetUntukPilihan(): Collection
    {
        return Aset::query()
            ->with('kategori')
            ->orderByDesc('id_aset')
            ->limit(100)
            ->get()
            ->map(fn (Aset $a) => [
                'id_aset' => $a->id_aset,
                'kode_aset' => $a->kode_aset,
                'nup' => (string) $a->id_aset,
                'nama_barang' => $a->nama_barang,
                'merek_tipe' => $a->merek_tipe ?? '-',
                'tahun_pembuatan' => (string) ($a->tahun_perolehan ?? date('Y')),
                'tahun_perolehan' => (string) ($a->tahun_perolehan ?? date('Y')),
                'tanggal_perolehan' => $a->tahun_perolehan ? "{$a->tahun_perolehan}-01-01" : now()->toDateString(),
                'nilai_perolehan' => (float) ($a->harga_perolehan ?? 0),
                'spesifikasi' => $a->spesifikasi ?? '-',
                'nomor_seri' => $a->nomor_seri ?? '',
                'jumlah' => 1,
                'satuan' => 'unit',
                'kondisi' => $a->kondisi ?? 'baik',
                'keterangan' => '',
                'foto_kondisi_path' => $a->foto_path,
            ]);
    }

    /**
     * Simpan draf BAST beserta item rincian dan foto kondisi fisik (jika ada).
     */
    public function simpanDraft(StoreBastRequest $request, User $user): BeritaAcara
    {
        return DB::transaction(function () use ($request, $user) {
            $tahun = date('Y');
            $nomorBast = $this->generateNomorBast($tahun);

            $idPengajuan = $request->id_pengajuan ?: null;
            $idPenerimaan = $request->id_penerimaan ?: null;

            if (
                in_array($request->jenis_bast, ['penerimaan', BeritaAcara::JENIS_DISTRIBUSI_INTERNAL], true)
                && $idPenerimaan
                && empty($idPengajuan)
            ) {
                $idPengajuan = PenerimaanAset::find($idPenerimaan)?->id_pengajuan;
            }

            $bast = new BeritaAcara;
            $bast->forceFill([
                'nomor_bast' => $nomorBast,
                'jenis_bast' => $request->jenis_bast,
                'tanggal_bast' => Carbon::parse($request->tanggal_bast),
                'pihak_pertama' => $request->pihak_pertama,
                'pihak_pertama_jabatan' => $request->input('pihak_pertama_jabatan'),
                'pihak_pertama_nip' => $request->input('pihak_pertama_nip'),
                'pihak_kedua' => $request->pihak_kedua,
                'pihak_kedua_jabatan' => $request->input('pihak_kedua_jabatan'),
                'pihak_kedua_nip' => $request->input('pihak_kedua_nip'),
                'id_pengajuan' => $idPengajuan,
                'id_penerimaan' => $idPenerimaan,
                'id_dokumen' => null,
                'status' => 'draft',
                'status_tanda_tangan' => BeritaAcara::TTD_BELUM_DIUNGGAH,
                'keterangan' => $request->keterangan,
                'id_pembuat' => $user->id_pengguna,
            ]);
            $bast->save();

            foreach ($request->input('items', []) as $idx => $item) {
                $fotoPath = $item['foto_kondisi_path'] ?? null;
                $fileFoto = $request->file("items.{$idx}.foto_kondisi");

                if ($fileFoto instanceof UploadedFile) {
                    $namaFoto = Str::uuid() . '.' . $fileFoto->getClientOriginalExtension();
                    $fotoPath = $fileFoto->storeAs("dokumen/bast/kondisi/{$bast->id_bast}", $namaFoto, 'public');
                }

                BeritaAcaraItem::create([
                    'id_bast' => $bast->id_bast,
                    'id_aset' => $item['id_aset'] ?? null,
                    'kode_aset' => $item['kode_aset'] ?? null,
                    'nup' => $item['nup'] ?? null,
                    'nama_barang' => $item['nama_barang'],
                    'merek_tipe' => $item['merek_tipe'] ?? null,
                    'tahun_pembuatan' => $item['tahun_pembuatan'] ?? null,
                    'tahun_perolehan' => $item['tahun_perolehan'] ?? null,
                    'tanggal_perolehan' => ! empty($item['tanggal_perolehan']) ? $item['tanggal_perolehan'] : null,
                    'nilai_perolehan' => isset($item['nilai_perolehan']) && $item['nilai_perolehan'] !== '' ? $item['nilai_perolehan'] : null,
                    'spesifikasi' => $item['spesifikasi'] ?? null,
                    'nomor_seri' => $item['nomor_seri'] ?? null,
                    'jumlah' => $item['jumlah'] ?? 1,
                    'satuan' => $item['satuan'] ?? 'unit',
                    'kondisi' => $item['kondisi'] ?? 'baik',
                    'keterangan' => $item['keterangan'] ?? null,
                    'foto_kondisi_path' => $fotoPath,
                ]);
            }

            ActivityLogger::record(
                'buat_draft_bast',
                'berita_acara',
                $bast->id_bast,
                "Menyusun draf BAST resmi {$bast->nomor_bast} ({$bast->jenis_bast})",
                $user->id_pengguna
            );

            return $bast;
        });
    }

    /**
     * Unggah scan bukti BAST bertanda tangan dan ajukan untuk verifikasi keabsahan tanda tangan.
     */
    public function arsipkanScanTtd(ArsipkanBastRequest $request, BeritaAcara $beritaAcara, User $user): BeritaAcara
    {
        return DB::transaction(function () use ($request, $beritaAcara, $user) {
            $file = $request->file('file_bast');
            $namaAsli = $file->getClientOriginalName();
            $namaSimpan = Str::uuid() . '.' . $file->getClientOriginalExtension();
            $path = $file->storeAs("dokumen/bast/{$beritaAcara->id_bast}", $namaSimpan, 'public');

            $dokumen = Dokumen::create([
                'id_pengajuan' => $beritaAcara->id_pengajuan,
                'id_aset' => $beritaAcara->items->first()?->id_aset,
                'id_pengunggah' => $user->id_pengguna,
                'jenis_dokumen' => 'bast',
                'nama_file' => $namaAsli,
                'path_file' => $path,
                'tanggal_unggah' => now(),
            ]);

            $catatanTambahan = $request->catatan_arsip ? " [Arsip: {$request->catatan_arsip}]" : '';

            $beritaAcara->forceFill([
                'id_dokumen' => $dokumen->id_dokumen,
                'status' => 'selesai',
                'status_tanda_tangan' => BeritaAcara::TTD_TERVERIFIKASI,
                'id_verifikator_ttd' => $user->id_pengguna,
                'waktu_verifikasi_ttd' => now(),
                'catatan_verifikasi_ttd' => $request->catatan_arsip ?: 'Terarsip sah saat unggah bukti scan BAST bertanda tangan.',
                'keterangan' => trim(($beritaAcara->keterangan ?? '') . $catatanTambahan),
            ]);
            $beritaAcara->save();

            // Sinkronkan status pengajuan terkait (pengadaan / penerimaan) menjadi 'selesai'
            $idPengajuan = $beritaAcara->id_pengajuan ?: $beritaAcara->penerimaan?->id_pengajuan;
            if ($idPengajuan) {
                $pengajuan = Pengajuan::find($idPengajuan);
                if ($pengajuan && $pengajuan->status !== 'selesai') {
                    app(PengajuanStatusService::class)->ubahStatus(
                        $pengajuan,
                        'selesai',
                        $user->id_pengguna,
                        "Proses serah terima selesai setelah bukti scan BAST {$beritaAcara->nomor_bast} bertanda tangan diunggah."
                    );
                }
            }

            ActivityLogger::record(
                'arsipkan_bast',
                'berita_acara',
                $beritaAcara->id_bast,
                "Mengunggah scan BAST bertanda tangan {$beritaAcara->nomor_bast} (terarsip sah)",
                $user->id_pengguna
            );

            return $beritaAcara;
        });
    }

    /**
     * Verifikasi keabsahan tanda tangan pada scan BAST yang telah diunggah.
     */
    public function verifikasiTandaTangan(BeritaAcara $beritaAcara, string $keputusan, ?string $catatan, User $user): BeritaAcara
    {
        return DB::transaction(function () use ($beritaAcara, $keputusan, $catatan, $user) {
            $statusBaru = $keputusan === 'terverifikasi'
                ? BeritaAcara::TTD_TERVERIFIKASI
                : BeritaAcara::TTD_PERLU_UNGGAH_ULANG;

            $beritaAcara->forceFill([
                'status_tanda_tangan' => $statusBaru,
                'id_verifikator_ttd' => $user->id_pengguna,
                'waktu_verifikasi_ttd' => now(),
                'catatan_verifikasi_ttd' => $catatan,
            ]);
            $beritaAcara->save();

            ActivityLogger::record(
                'verifikasi_ttd_bast',
                'berita_acara',
                $beritaAcara->id_bast,
                "Verifikasi tanda tangan BAST {$beritaAcara->nomor_bast}: {$statusBaru}",
                $user->id_pengguna
            );

            return $beritaAcara;
        });
    }

    /**
     * Siapkan seluruh variabel dan aset gambar base64 untuk render PDF DomPDF.
     *
     * @return array<string, mixed>
     */
    public function siapkanDataPdf(BeritaAcara $beritaAcara): array
    {
        Carbon::setLocale('id');

        $beritaAcara->load([
            'items.aset',
            'penerimaan.vendor',
            'pengajuan.pemohon.unit',
            'verifikatorTtd',
        ]);

        $tanggal = Carbon::parse($beritaAcara->tanggal_bast);

        $referensiTeks = null;
        if ($beritaAcara->penerimaan) {
            $referensiTeks = "Nota Penerimaan {$beritaAcara->penerimaan->nomor_nota}";
        } elseif ($beritaAcara->pengajuan) {
            $referensiTeks = "Pengajuan {$beritaAcara->pengajuan->nomor_pengajuan}";
        }

        $kandidatLogo = [
            public_path('images/logo-unand.jpg'),
            public_path('images/logo-unand.png'),
            public_path('images/logo-fti-ikon.png'),
        ];
        $logoBase64 = null;
        foreach ($kandidatLogo as $pathLogo) {
            $logoBase64 = $this->gambarKeBase64($pathLogo);
            if ($logoBase64 !== null) {
                break;
            }
        }

        $fotoItems = [];
        foreach ($beritaAcara->items as $item) {
            $pathRelatif = $item->foto_kondisi_path ?: $item->aset?->foto_path;
            $fotoItems[$item->id_item_bast] = $pathRelatif
                ? $this->gambarKeBase64(Storage::disk('public')->path($pathRelatif))
                : null;
        }

        return [
            'bast' => $beritaAcara,
            'namaHari' => $tanggal->translatedFormat('l'),
            'tanggalHari' => ucwords($this->terbilang((int) $tanggal->format('d'))),
            'namaBulan' => $tanggal->translatedFormat('F'),
            'tahunTeks' => ucwords($this->terbilang((int) $tanggal->format('Y'))),
            'tanggalFormatLengkap' => $tanggal->translatedFormat('j F Y'),
            'referensiTeks' => $referensiTeks,
            'logoBase64' => $logoBase64,
            'fotoItems' => $fotoItems,
        ];
    }

    /**
     * @param  Collection<int, mixed>  $relasiItem
     * @return Collection<int, array<string, mixed>>
     */
    private function petaItemDariRelasiAset(Collection $relasiItem): Collection
    {
        return $relasiItem->map(function ($it) {
            $aset = $it->aset;
            $tahun = (string) ($aset?->tahun_perolehan ?? date('Y'));

            return [
                'id_aset' => $it->id_aset,
                'kode_aset' => $aset?->kode_aset ?? '',
                'nup' => $aset ? (string) $aset->id_aset : '1',
                'nama_barang' => $aset?->nama_barang ?? 'Barang BM UNAND',
                'merek_tipe' => $aset?->merek_tipe ?? ($aset?->spesifikasi ?? '-'),
                'tahun_pembuatan' => $tahun,
                'tahun_perolehan' => $tahun,
                'tanggal_perolehan' => $aset?->tahun_perolehan ? "{$aset->tahun_perolehan}-01-01" : now()->toDateString(),
                'nilai_perolehan' => (float) ($aset?->harga_perolehan ?? 0),
                'spesifikasi' => $aset?->spesifikasi ?? '-',
                'nomor_seri' => $aset?->nomor_seri ?? '',
                'jumlah' => 1,
                'satuan' => 'unit',
                'kondisi' => $aset?->kondisi ?? 'baik',
                'keterangan' => '',
                'foto_kondisi_path' => $aset?->foto_path,
            ];
        })->values();
    }

    private function gambarKeBase64(string $pathAbsolut): ?string
    {
        if (! is_file($pathAbsolut)) {
            return null;
        }

        $ekstensi = strtolower(pathinfo($pathAbsolut, PATHINFO_EXTENSION));
        $mime = match ($ekstensi) {
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            default => null,
        };

        if (! $mime) {
            return null;
        }

        // DomPDF merender JPEG secara native tanpa PHP GD, sedangkan PNG/GIF/WebP memerlukan GD.
        if ($mime !== 'image/jpeg' && ! extension_loaded('gd')) {
            return null;
        }

        $isi = @file_get_contents($pathAbsolut);

        return $isi !== false ? "data:{$mime};base64," . base64_encode($isi) : null;
    }

    private function generateNomorBast(string $tahun): string
    {
        $awalan = "BAST-{$tahun}-";

        $nomorTerakhir = BeritaAcara::where('nomor_bast', 'like', "{$awalan}%")
            ->orderByDesc('nomor_bast')
            ->value('nomor_bast');

        $urutan = 1;
        if ($nomorTerakhir && preg_match('/BAST-\d{4}-(\d+)/', $nomorTerakhir, $m)) {
            $urutan = ((int) $m[1]) + 1;
        }

        return sprintf('BAST-%s-%04d', $tahun, $urutan);
    }

    private function terbilang(int $angka): string
    {
        $angka = abs($angka);
        $bilangan = ['', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan', 'sepuluh', 'sebelas'];

        if ($angka < 12) {
            return $bilangan[$angka];
        }
        if ($angka < 20) {
            return $this->terbilang($angka - 10) . ' belas';
        }
        if ($angka < 100) {
            return $this->terbilang((int) ($angka / 10)) . ' puluh' . ($angka % 10 ? ' ' . $this->terbilang($angka % 10) : '');
        }
        if ($angka < 200) {
            return 'seratus' . ($angka % 100 ? ' ' . $this->terbilang($angka % 100) : '');
        }
        if ($angka < 1000) {
            return $this->terbilang((int) ($angka / 100)) . ' ratus' . ($angka % 100 ? ' ' . $this->terbilang($angka % 100) : '');
        }
        if ($angka < 2000) {
            return 'seribu' . ($angka % 1000 ? ' ' . $this->terbilang($angka % 1000) : '');
        }
        if ($angka < 1000000) {
            return $this->terbilang((int) ($angka / 1000)) . ' ribu' . ($angka % 1000 ? ' ' . $this->terbilang($angka % 1000) : '');
        }

        return (string) $angka;
    }
}
