<?php

namespace App\Http\Controllers;

use App\Models\Aset;
use App\Models\BeritaAcaraItem;
use App\Models\KategoriAset;
use App\Models\LogAktivitas;
use App\Models\User;
use App\Support\PeranNama;
use App\Support\AsetGuard;
use App\Support\StatusPekerjaanTeknisi;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class LaporanController extends Controller
{
    private const AKSI_TUTUP_PERIODE = 'tutup_periode';

    private const TABEL_REKONSILIASI = 'laporan_rekonsiliasi';
    /**
     * Tampilkan halaman Laporan dan Rekonsiliasi Aset untuk Operator (/laporan).
     */
    public function index(Request $request): Response
    {
        return $this->renderLaporan($request, 'operator');
    }

    /**
     * Tampilkan halaman Laporan Aset untuk Pimpinan (/pimpinan/laporan).
     */
    public function pimpinan(Request $request): Response
    {
        return $this->renderLaporan($request, 'pimpinan');
    }

    /**
     * Tampilkan halaman Pratinjau Laporan Aset untuk Pimpinan (/pimpinan/laporan/pratinjau).
     */
    public function pratinjau(Request $request): Response
    {
        $payload = $this->susunDataLaporan($request, 'pimpinan');

        return Inertia::render('Laporan/Pratinjau', $payload);
    }

    /**
     * Tampilkan halaman Laporan Aset untuk Kepala Kantor (/kepala-kantor/laporan).
     */
    public function kepalaKantor(Request $request): Response
    {
        return $this->renderLaporan($request, 'kepala-kantor');
    }

    /**
     * Tampilkan halaman Pratinjau Laporan Aset untuk Kepala Kantor (/kepala-kantor/laporan/pratinjau).
     */
    public function pratinjauKepalaKantor(Request $request): Response
    {
        $payload = $this->susunDataLaporan($request, 'kepala-kantor');

        return Inertia::render('Laporan/Pratinjau', $payload);
    }

    /**
     * Tutup periode rekonsiliasi aktif apabila seluruh selisih data telah diselesaikan.
     */
    public function tutupPeriode(Request $request): RedirectResponse
    {
        // Selalu evaluasi terhadap keseluruhan data (Fisik & BAST) agar tidak bisa dibypass lewat filter parsial
        $sumberPembanding = 'Semua Data (Fisik & Dokumen BAST)';
        $request->query->set('sumber', $sumberPembanding);
        $request->query->remove('periode');

        $data = $this->susunDataLaporan($request, 'operator');
        $jumlahSelisih = count($data['daftarSelisih']);

        if ($jumlahSelisih > 0) {
            return back()->withErrors([
                'periode' => "Periode {$data['periodeAktif']} belum dapat ditutup karena masih terdapat {$jumlahSelisih} selisih data yang belum diselesaikan.",
            ]);
        }

        $periodeAktif = $this->hitungPeriodeAktif();
        $user = $request->user();
        $kodeBulan = ($periodeAktif['tahun'] * 100) + $periodeAktif['bulan'];

        LogAktivitas::create([
            'id_pengguna' => $user?->id_pengguna,
            'waktu' => Carbon::now(),
            'aksi' => self::AKSI_TUTUP_PERIODE,
            'nama_tabel' => self::TABEL_REKONSILIASI,
            'id_data' => $kodeBulan,
            'detail' => json_encode([
                'tahun' => $periodeAktif['tahun'],
                'bulan' => $periodeAktif['bulan'],
                'nama_periode' => $periodeAktif['nama'],
                'sumber_pembanding' => $sumberPembanding,
                'status' => 'ditutup',
                'total_aset' => (int) ($data['metaTutup']['total_aset'] ?? 0),
                'total_sesuai' => (int) ($data['metaTutup']['total_sesuai'] ?? 0),
                'total_selisih' => 0,
                'total_nilai_perolehan' => (float) ($data['totalRekap']['harga_perolehan'] ?? 0),
                'total_nilai_buku' => (float) ($data['totalRekap']['nilai_buku'] ?? 0),
                'nama_operator' => $user?->nama_lengkap ?? 'Operator Aset',
            ], JSON_UNESCAPED_UNICODE),
        ]);

        $periodeBerikutnya = $this->hitungPeriodeAktif();

        return redirect()
            ->route('laporan.index', ['sumber' => $sumberPembanding])
            ->with('status', "Periode {$periodeAktif['nama']} resmi ditutup dan masuk ke Riwayat Periode. Periode aktif kini berpindah ke {$periodeBerikutnya['nama']}.");
    }

    private function renderLaporan(Request $request, string $peranKonteks): Response
    {
        $data = $this->susunDataLaporan($request, $peranKonteks);
        unset($data['metaTutup']);

        return Inertia::render('Laporan/Index', $data);
    }

    /**
     * Susun seluruh data laporan dan rekonsiliasi secara otomatis dari database.
     *
     * @return array<string, mixed>
     */
    private function susunDataLaporan(Request $request, string $peranKonteks): array
    {
        $riwayatCollection = $this->ambilRiwayatTutupPeriode();
        $periodeAktifInfo = $this->hitungPeriodeAktif($riwayatCollection);

        $periodeDiminta = trim((string) $request->query('periode', ''));
        $arsipDipilih = $periodeDiminta !== ''
            ? $riwayatCollection->firstWhere('nama_periode', $periodeDiminta)
            : null;

        // Pengguna hanya bisa melihat Periode Aktif atau arsip periode yang sudah ditutup (tidak bisa lompat ke bulan depan)
        $modeArsipPeriode = $arsipDipilih !== null;
        $periode = $modeArsipPeriode ? $arsipDipilih['nama_periode'] : $periodeAktifInfo['nama'];
        $sumberPembanding = (string) $request->query(
            'sumber',
            $modeArsipPeriode ? $arsipDipilih['sumber_pembanding'] : 'Semua Data (Fisik & Dokumen BAST)'
        );

        $asetList = Aset::with([
            'kategori',
            'penempatanAktif.ruangan.gedung',
            'penempatanAktif.penanggungJawab',
            'dokumen',
            'perbaikan.pengajuan',
            'mutasi.pengajuan',
            'mutasi.ruanganTujuan',
        ])
            ->orderBy('kode_aset')
            ->get();

        $totalAsetCount = $asetList->count();
        $tahunBerjalan = (int) Carbon::now()->year;

        $totalHargaPerolehan = 0.0;
        $totalAkumulasiPenyusutan = 0.0;
        $totalNilaiBuku = 0.0;

        $rekapPerKategori = [];
        $kategoriList = KategoriAset::query()->orderBy('kode_kategori')->get();

        foreach ($kategoriList as $kat) {
            $rekapPerKategori[$kat->id_kategori] = [
                'kode' => $kat->kode_kategori,
                'nama' => $kat->nama_kategori,
                'masa_manfaat' => $kat->masa_manfaat_tahun,
                'jumlah_aset' => 0,
                'harga_perolehan' => 0.0,
                'penyusutan' => 0.0,
                'nilai_buku' => 0.0,
            ];
        }

        $daftarSelisih = [];
        $daftarSesuai = [];
        $idAsetBermasalah = [];
        $nomorUrutSelisih = 1;

        $asetIdsBastSelesai = BeritaAcaraItem::query()
            ->whereNotNull('id_aset')
            ->whereHas('beritaAcara', fn ($q) => $q->where('status', 'selesai'))
            ->pluck('id_aset')
            ->map(fn ($id) => (int) $id)
            ->flip();

        foreach ($asetList as $aset) {
            $hitung = $aset->hitungPenyusutan($tahunBerjalan);
            $harga = $hitung['harga_perolehan'];
            $akumulasiPenyusutan = $hitung['akumulasi_penyusutan'];
            $nilaiBuku = $hitung['nilai_buku'];

            $totalHargaPerolehan += $harga;
            $totalAkumulasiPenyusutan += $akumulasiPenyusutan;
            $totalNilaiBuku += $nilaiBuku;

            if ($aset->id_kategori && isset($rekapPerKategori[$aset->id_kategori])) {
                $rekapPerKategori[$aset->id_kategori]['jumlah_aset']++;
                $rekapPerKategori[$aset->id_kategori]['harga_perolehan'] += $harga;
                $rekapPerKategori[$aset->id_kategori]['penyusutan'] += $akumulasiPenyusutan;
                $rekapPerKategori[$aset->id_kategori]['nilai_buku'] += $nilaiBuku;
            }

            $penempatan = $aset->penempatanAktif;
            $ruangan = $penempatan?->ruangan;
            $lokasi = $ruangan
                ? "{$ruangan->kodeRuangan()} • ".($ruangan->nama_ruangan ?: "R. {$ruangan->nomor_ruangan}")
                : 'Belum ditempatkan';

            $kondisiLabel = match ($aset->kondisi) {
                'baik' => 'Baik',
                'kurang_baik', 'rusak_ringan' => 'Rusak ringan',
                'rusak_berat' => 'Rusak berat',
                default => ucfirst((string) ($aset->kondisi ?: 'Baik')),
            };

            $meta = $aset->metaPerolehan();
            $temuanAsetIni = [];
            $isAsetTerminal = in_array($aset->status_aset, ['dihapus', 'dilelang'], true);

            // 1. Cek kelengkapan Nomor Seri fisik (lewati aset yang sudah dihapus/dilelang)
            if (! $isAsetTerminal && empty(trim((string) $aset->nomor_seri))) {
                $temuanAsetIni[] = [
                    'id' => $nomorUrutSelisih++,
                    'id_aset' => $aset->id_aset,
                    'kode_aset' => $aset->kode_aset,
                    'nama_barang' => $aset->nama_barang,
                    'kategori_sumber' => 'sensus',
                    'elemen_data' => 'Nomor seri',
                    'master_aset' => 'Belum terisi',
                    'data_pembanding' => 'Wajib nomor seri fisik unit',
                    'status' => 'Perlu dilengkapi',
                    'status_tipe' => 'peringatan',
                    'aksi' => 'Lengkapi',
                    'href' => route('aset.edit', ['aset' => $aset->id_aset, 'fokus' => 'nomor_seri'], false),
                    'label_tautan' => 'Isi Nomor Seri di Edit Aset →',
                    'keterangan_detail' => "Aset {$aset->nama_barang} ({$aset->kode_aset}) belum memiliki catatan nomor seri pabrik pada Master Aset. Klik tombol di bawah untuk langsung mengisi Nomor Seri pada form Edit Aset.",
                ];
            }

            // 2. Cek kelengkapan Penempatan Ruangan & Penanggung Jawab aktif (lewati aset yang sudah dihapus/dilelang)
            if (! $isAsetTerminal && (! $penempatan || ! $penempatan->id_ruangan || ! $penempatan->id_pengguna_pj)) {
                $temuanAsetIni[] = [
                    'id' => $nomorUrutSelisih++,
                    'id_aset' => $aset->id_aset,
                    'kode_aset' => $aset->kode_aset,
                    'nama_barang' => $aset->nama_barang,
                    'kategori_sumber' => 'sensus',
                    'elemen_data' => 'Penanggung jawab & ruangan',
                    'master_aset' => 'Belum ditetapkan',
                    'data_pembanding' => 'Wajib ruangan & PJ aktif',
                    'status' => 'Perlu penetapan',
                    'status_tipe' => 'peringatan',
                    'aksi' => 'Tetapkan',
                    'href' => route('aset.edit', ['aset' => $aset->id_aset, 'fokus' => 'penempatan'], false),
                    'label_tautan' => 'Tetapkan Ruangan & PJ di Edit Aset →',
                    'href_alternatif' => route('lokasi.index', absolute: false),
                    'label_alternatif' => 'Kelola Daftar Ruangan →',
                    'keterangan_detail' => "Aset {$aset->nama_barang} ({$aset->kode_aset}) belum memiliki penetapan ruangan atau penanggung jawab aktif. Klik tombol di bawah untuk menetapkan ruangan dan penanggung jawab aset.",
                ];
            }

            // 3. Cek keberadaan Dokumen BAST pada tabel dokumen atau BeritaAcaraItem berstatus selesai
            $punyaBast = $isAsetTerminal
                || $aset->dokumen->contains(fn ($d) => $d->jenis_dokumen === 'bast')
                || $asetIdsBastSelesai->has((int) $aset->id_aset);
            if (! $punyaBast) {
                $noRef = $meta['nomor_dokumen_sumber'] ?: 'Dokumen perolehan';
                $temuanAsetIni[] = [
                    'id' => $nomorUrutSelisih++,
                    'id_aset' => $aset->id_aset,
                    'kode_aset' => $aset->kode_aset,
                    'nama_barang' => $aset->nama_barang,
                    'kategori_sumber' => 'bast',
                    'elemen_data' => 'Dokumen BAST',
                    'master_aset' => 'Belum diunggah',
                    'data_pembanding' => "Ref: {$noRef}",
                    'status' => 'Perlu unggah BAST',
                    'status_tipe' => 'peringatan',
                    'aksi' => 'Unggah BAST',
                    'href' => route('aset.edit', ['aset' => $aset->id_aset, 'fokus' => 'dokumen_bast'], false),
                    'label_tautan' => 'Unggah Berkas BAST di Edit Aset →',
                    'href_alternatif' => route('bast.index', ['q' => $aset->kode_aset], false),
                    'label_alternatif' => 'Buka Arsip BAST →',
                    'keterangan_detail' => "Berkas BAST untuk aset {$aset->nama_barang} ({$aset->kode_aset}) dengan referensi {$noRef} belum terlampir. Klik tombol di bawah untuk langsung mengunggah dokumen BAST pada form Edit Aset.",
                ];
            }

            // 4. Cek sinkronisasi laporan perbaikan aktif (yang sudah masuk ranah teknisi, bukan draft/menunggu persetujuan) vs status Master Aset
            $perbaikanAktif = $aset->perbaikan
                ->filter(fn ($p) => in_array($p->status_perbaikan, StatusPekerjaanTeknisi::STATUS_PERBAIKAN_TEKNISI_AKTIF, true)
                    && in_array($p->pengajuan?->status, AsetGuard::STATUS_PENGAJUAN_AKTIF, true))
                ->first();

            if ($perbaikanAktif && $aset->status_aset === 'aktif') {
                $noPrb = $perbaikanAktif->pengajuan?->nomor_pengajuan ?? 'Laporan Perbaikan';
                $temuanAsetIni[] = [
                    'id' => $nomorUrutSelisih++,
                    'id_aset' => $aset->id_aset,
                    'kode_aset' => $aset->kode_aset,
                    'nama_barang' => $aset->nama_barang,
                    'kategori_sumber' => 'sensus',
                    'elemen_data' => 'Status & kondisi fisik',
                    'master_aset' => "{$kondisiLabel} (Status: Aktif)",
                    'data_pembanding' => "Dalam perbaikan ({$noPrb})",
                    'status' => 'Perlu sinkronisasi',
                    'status_tipe' => 'peringatan',
                    'aksi' => 'Sesuaikan',
                    'href' => route('aset.edit', ['aset' => $aset->id_aset, 'fokus' => 'status_aset'], false),
                    'label_tautan' => 'Sesuaikan Status di Edit Aset →',
                    'href_alternatif' => route('perbaikan.index', ['q' => $aset->kode_aset], false),
                    'label_alternatif' => 'Buka Modul Perbaikan Aset →',
                    'keterangan_detail' => "Terdapat pekerjaan perbaikan aktif ({$noPrb}: {$perbaikanAktif->deskripsi_kerusakan}), namun status pada Master Aset masih tercatat Aktif. Anda dapat mengubah status aset menjadi Dalam Perbaikan atau menyelesaikan tiket perbaikannya.",
                ];
            } elseif (! $perbaikanAktif && $aset->status_aset === 'dalam_perbaikan') {
                $temuanAsetIni[] = [
                    'id' => $nomorUrutSelisih++,
                    'id_aset' => $aset->id_aset,
                    'kode_aset' => $aset->kode_aset,
                    'nama_barang' => $aset->nama_barang,
                    'kategori_sumber' => 'sensus',
                    'elemen_data' => 'Status operasional aset',
                    'master_aset' => "{$kondisiLabel} (Status: Dalam perbaikan)",
                    'data_pembanding' => 'Tidak ada tiket perbaikan aktif',
                    'status' => 'Perlu sinkronisasi',
                    'status_tipe' => 'peringatan',
                    'aksi' => 'Sesuaikan',
                    'href' => route('aset.edit', ['aset' => $aset->id_aset, 'fokus' => 'status_aset'], false),
                    'label_tautan' => 'Sesuaikan Status di Edit Aset →',
                    'href_alternatif' => route('perbaikan.index', ['q' => $aset->kode_aset], false),
                    'label_alternatif' => 'Buka Modul Perbaikan Aset →',
                    'keterangan_detail' => "Aset {$aset->nama_barang} ({$aset->kode_aset}) berstatus Dalam perbaikan pada Master Aset, namun tidak memiliki tiket perbaikan aktif pada modul Pemrosesan Perbaikan. Kembalikan status aset menjadi Aktif jika perbaikan sudah selesai.",
                ];
            }

            // 5. Cek aset kondisi Rusak Berat yang masih berstatus Aktif
            if ($aset->kondisi === 'rusak_berat' && $aset->status_aset === 'aktif') {
                $temuanAsetIni[] = [
                    'id' => $nomorUrutSelisih++,
                    'id_aset' => $aset->id_aset,
                    'kode_aset' => $aset->kode_aset,
                    'nama_barang' => $aset->nama_barang,
                    'kategori_sumber' => 'sensus',
                    'elemen_data' => 'Kondisi fisik',
                    'master_aset' => 'Rusak berat (Aktif)',
                    'data_pembanding' => 'Rekomendasi penghapusan aset',
                    'status' => 'Perlu tindak lanjut',
                    'status_tipe' => 'peringatan',
                    'aksi' => 'Tindak Lanjuti',
                    'href' => route('penghapusan.index', ['q' => $aset->kode_aset], false),
                    'label_tautan' => 'Proses di Modul Penghapusan Aset →',
                    'href_alternatif' => route('aset.edit', ['aset' => $aset->id_aset, 'fokus' => 'kondisi'], false),
                    'label_alternatif' => 'Ubah Kondisi / Status di Edit Aset →',
                    'keterangan_detail' => "Aset {$aset->nama_barang} ({$aset->kode_aset}) berstatus kondisi Rusak Berat di {$lokasi}. Klik tombol di bawah untuk memproses penghapusan aset atau memperbarui kondisi/status aset.",
                ];
            }

            // 6. Cek mutasi yang sedang berjalan (mencakup seluruh status berjenjang aktif)
            $mutasiAktif = $aset->mutasi
                ->filter(fn ($m) => in_array($m->pengajuan?->status, AsetGuard::STATUS_PENGAJUAN_AKTIF, true))
                ->first();

            if ($mutasiAktif) {
                $noMts = $mutasiAktif->pengajuan?->nomor_pengajuan ?? 'Usulan Mutasi';
                $ruangTujuan = $mutasiAktif->ruanganTujuan?->nama_ruangan ?? 'Ruangan tujuan';
                $temuanAsetIni[] = [
                    'id' => $nomorUrutSelisih++,
                    'id_aset' => $aset->id_aset,
                    'kode_aset' => $aset->kode_aset,
                    'nama_barang' => $aset->nama_barang,
                    'kategori_sumber' => 'bast',
                    'elemen_data' => 'Lokasi ruangan',
                    'master_aset' => $lokasi,
                    'data_pembanding' => "Mutasi ke {$ruangTujuan} ({$noMts})",
                    'status' => 'Perlu verifikasi',
                    'status_tipe' => 'peringatan',
                    'aksi' => 'Proses Mutasi',
                    'href' => route('mutasi.index', ['q' => $noMts], false),
                    'label_tautan' => 'Selesaikan di Modul Mutasi Aset →',
                    'keterangan_detail' => "Terdapat pengajuan mutasi {$noMts} menuju {$ruangTujuan} yang menunggu eksekusi pemindahan atau penyelesaian BAST serah terima.",
                ];
            }

            // Filter berdasarkan sumber pembanding bila dipilih spesifik
            if ($sumberPembanding === 'Data Fisik, Kondisi & Lokasi Aset') {
                $temuanAsetIni = array_values(array_filter($temuanAsetIni, fn ($t) => $t['kategori_sumber'] === 'sensus'));
            } elseif ($sumberPembanding === 'Kelengkapan Dokumen BAST & Mutasi') {
                $temuanAsetIni = array_values(array_filter($temuanAsetIni, fn ($t) => $t['kategori_sumber'] === 'bast'));
            }

            if (! empty($temuanAsetIni)) {
                $idAsetBermasalah[$aset->id_aset] = true;
                foreach ($temuanAsetIni as $temuan) {
                    if ($peranKonteks !== 'operator') {
                        $temuan['href'] = null;
                        $temuan['href_alternatif'] = null;
                        $temuan['keterangan_detail'] = preg_replace(
                            '/Klik tombol di bawah untuk[^.]*\./i',
                            'Tindak lanjut pembaruan data dilakukan oleh Operator Aset Fakultas.',
                            (string) ($temuan['keterangan_detail'] ?? '')
                        );
                    }
                    $daftarSelisih[] = $temuan;
                }
            }

            $daftarSesuai[] = [
                'id_aset' => $aset->id_aset,
                'kode_aset' => $aset->kode_aset,
                'nama_barang' => $aset->nama_barang,
                'kategori' => $aset->kategori?->nama_kategori ?? 'Peralatan',
                'kode_kategori' => $aset->kategori?->kode_kategori ?? '-',
                'tahun_perolehan' => $aset->tahun_perolehan ?? $tahunBerjalan,
                'masa_manfaat' => $hitung['masa_manfaat_tahun'],
                'umur_pemakaian' => $hitung['umur_pemakaian'],
                'harga_perolehan' => $harga,
                'penyusutan_per_tahun' => $hitung['penyusutan_per_tahun'],
                'akumulasi_penyusutan' => $akumulasiPenyusutan,
                'nilai_buku' => $nilaiBuku,
                'lokasi' => $lokasi,
                'penanggung_jawab' => $penempatan?->penanggungJawab?->nama_lengkap ?? 'Belum ditetapkan',
                'kondisi' => $kondisiLabel,
                'punya_selisih' => isset($idAsetBermasalah[$aset->id_aset]),
                'status' => isset($idAsetBermasalah[$aset->id_aset]) ? 'Ada catatan' : 'Cocok',
            ];
        }

        // Hitung KPI 100% otomatis dari hasil pemeriksaan database aktual
        $jumlahAsetBermasalah = count($idAsetBermasalah);
        $jumlahAsetCocok = max(0, $totalAsetCount - $jumlahAsetBermasalah);
        $jumlahTemuanSelisih = count($daftarSelisih);

        $persentaseCocok = $totalAsetCount > 0
            ? number_format(($jumlahAsetCocok / $totalAsetCount) * 100, 1, ',', '.').'%'
            : '100%';

        $nilaiPerolehanFormatted = $this->formatRingkasRupiah($totalHargaPerolehan);
        $nilaiBukuFormatted = $this->formatRingkasRupiah($totalNilaiBuku);

        $now = Carbon::now();
        $tanggalFormatted = $this->formatTanggalIndo($now);

        $riwayatPeriode = $riwayatCollection->map(fn (array $r) => [
            'id' => $r['id'],
            'periode' => $r['nama_periode'],
            'tanggal_tutup' => $this->formatTanggalIndo($r['ditutup_pada']),
            'operator' => $r['nama_operator'],
            'sumber_pembanding' => $r['sumber_pembanding'],
            'total_aset' => $r['total_aset'],
            'total_sesuai' => $r['total_sesuai'],
            'nilai_perolehan' => $this->formatRingkasRupiah($r['total_nilai_perolehan']),
            'nilai_buku' => $this->formatRingkasRupiah($r['total_nilai_buku']),
            'status' => 'Ditutup',
        ])->values()->all();

        $infoArsipPeriode = $arsipDipilih ? [
            'periode' => $arsipDipilih['nama_periode'],
            'tanggal_tutup' => $this->formatTanggalIndo($arsipDipilih['ditutup_pada']),
            'operator' => $arsipDipilih['nama_operator'],
            'sumber_pembanding' => $arsipDipilih['sumber_pembanding'],
            'total_aset' => number_format($arsipDipilih['total_aset'], 0, ',', '.'),
            'total_sesuai' => number_format($arsipDipilih['total_sesuai'], 0, ',', '.'),
            'nilai_perolehan' => $this->formatRingkasRupiah($arsipDipilih['total_nilai_perolehan']),
            'nilai_buku' => $this->formatRingkasRupiah($arsipDipilih['total_nilai_buku']),
        ] : null;

        return [
            'peranKonteks' => $peranKonteks,
            'kpi' => [
                'totalAset' => $modeArsipPeriode
                    ? number_format($arsipDipilih['total_aset'], 0, ',', '.')
                    : number_format($totalAsetCount, 0, ',', '.'),
                'sudahDicocokkan' => $modeArsipPeriode
                    ? number_format($arsipDipilih['total_sesuai'], 0, ',', '.')
                    : number_format($jumlahAsetCocok, 0, ',', '.'),
                'persentaseCocok' => $modeArsipPeriode ? '100,0%' : $persentaseCocok,
                'selisihData' => $modeArsipPeriode ? 0 : $jumlahTemuanSelisih,
                'nilaiPerolehan' => $modeArsipPeriode
                    ? $this->formatRingkasRupiah($arsipDipilih['total_nilai_perolehan'])
                    : $nilaiPerolehanFormatted,
                'nilaiBuku' => $modeArsipPeriode
                    ? $this->formatRingkasRupiah($arsipDipilih['total_nilai_buku'])
                    : $nilaiBukuFormatted,
                'tanggalPosisi' => $modeArsipPeriode
                    ? $this->formatTanggalIndo($arsipDipilih['ditutup_pada'])
                    : $tanggalFormatted,
            ],
            'periode' => $periode,
            'periodeAktif' => $periodeAktifInfo['nama'],
            'modeArsipPeriode' => $modeArsipPeriode,
            'infoArsipPeriode' => $infoArsipPeriode,
            'riwayatPeriode' => $riwayatPeriode,
            'bisaTutupPeriode' => $peranKonteks === 'operator' && ! $modeArsipPeriode && $jumlahTemuanSelisih === 0,
            'sumberPembanding' => $sumberPembanding,
            'daftarSelisih' => $modeArsipPeriode ? [] : array_values($daftarSelisih),
            'daftarSesuai' => array_values(array_filter($daftarSesuai, fn ($item) => ! $item['punya_selisih'])),
            'daftarInventarisSemua' => $daftarSesuai,
            'rekapPerKategori' => array_values($rekapPerKategori),
            'totalRekap' => [
                'harga_perolehan' => $totalHargaPerolehan,
                'penyusutan' => $totalAkumulasiPenyusutan,
                'nilai_buku' => $totalNilaiBuku,
            ],
            'penandatangan' => [
                'kasi_aset' => User::query()
                    ->where('is_aktif', true)
                    ->whereHas('semuaPeran', fn ($q) => $q->where('nama_peran', PeranNama::KASI_ASET))
                    ->orderBy('id_pengguna')
                    ->value('nama_lengkap') ?? 'Widya Astuti, SE., M.Si',
                'operator' => User::query()
                    ->where('is_aktif', true)
                    ->whereHas('semuaPeran', fn ($q) => $q->where('nama_peran', PeranNama::KASI_ASET))
                    ->orderBy('id_pengguna')
                    ->value('nama_lengkap') ?? 'Widya Astuti, SE., M.Si',
                'pimpinan' => User::query()
                    ->where('is_aktif', true)
                    ->whereHas('semuaPeran', fn ($q) => $q->where('nama_peran', PeranNama::PIMPINAN_1))
                    ->orderBy('id_pengguna')
                    ->value('nama_lengkap') ?? 'Prof. Dr. Lusi Susanti, S.T., M.Eng.',
            ],
            'metaTutup' => [
                'total_aset' => $totalAsetCount,
                'total_sesuai' => $jumlahAsetCocok,
            ],
        ];
    }

    /**
     * Ambil riwayat penutupan periode rekonsiliasi dari tabel log_aktivitas yang sudah ada (tanpa tabel baru).
     *
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    private function ambilRiwayatTutupPeriode(): \Illuminate\Support\Collection
    {
        return LogAktivitas::query()
            ->with('pengguna:id_pengguna,nama_lengkap')
            ->where('aksi', self::AKSI_TUTUP_PERIODE)
            ->where('nama_tabel', self::TABEL_REKONSILIASI)
            ->orderByDesc('id_data')
            ->orderByDesc('id_log')
            ->get()
            ->map(function (LogAktivitas $log) {
                $detail = json_decode((string) $log->detail, true);
                if (! is_array($detail)) {
                    $detail = [];
                }

                $kodeBulan = (int) ($log->id_data ?? 0);
                $tahun = (int) ($detail['tahun'] ?? intdiv($kodeBulan, 100));
                $bulan = (int) ($detail['bulan'] ?? ($kodeBulan % 100));
                if ($tahun < 2000 || $bulan < 1 || $bulan > 12) {
                    return null;
                }

                return [
                    'id' => $log->id_log,
                    'tahun' => $tahun,
                    'bulan' => $bulan,
                    'nama_periode' => (string) ($detail['nama_periode'] ?? ($this->namaBulanIndo($bulan).' '.$tahun)),
                    'sumber_pembanding' => (string) ($detail['sumber_pembanding'] ?? 'Semua Data (Fisik & Dokumen BAST)'),
                    'total_aset' => (int) ($detail['total_aset'] ?? 0),
                    'total_sesuai' => (int) ($detail['total_sesuai'] ?? 0),
                    'total_nilai_perolehan' => (float) ($detail['total_nilai_perolehan'] ?? 0),
                    'total_nilai_buku' => (float) ($detail['total_nilai_buku'] ?? 0),
                    'nama_operator' => (string) ($detail['nama_operator'] ?? $log->pengguna?->nama_lengkap ?? 'Operator Aset'),
                    'ditutup_pada' => $log->waktu,
                ];
            })
            ->filter()
            ->unique('nama_periode')
            ->values();
    }

    /**
     * Tentukan periode rekonsiliasi aktif secara berurutan per bulan.
     * Jika sudah ada periode ditutup, periode aktif otomatis maju 1 bulan setelahnya.
     *
     * @return array{tahun: int, bulan: int, nama: string}
     */
    private function hitungPeriodeAktif(?\Illuminate\Support\Collection $riwayat = null): array
    {
        $riwayat = $riwayat ?? $this->ambilRiwayatTutupPeriode();
        $terakhir = $riwayat->first();

        $tanggal = $terakhir
            ? Carbon::create($terakhir['tahun'], $terakhir['bulan'], 1)->addMonth()
            : Carbon::now()->startOfMonth();

        return [
            'tahun' => (int) $tanggal->year,
            'bulan' => (int) $tanggal->month,
            'nama' => $this->namaBulanIndo((int) $tanggal->month).' '.$tanggal->year,
        ];
    }

    private function namaBulanIndo(int $bulan): string
    {
        $nama = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];

        return $nama[$bulan] ?? 'Januari';
    }

    private function formatTanggalIndo(?Carbon $tanggal): string
    {
        if (! $tanggal) {
            return '-';
        }

        return $tanggal->day.' '.$this->namaBulanIndo((int) $tanggal->month).' '.$tanggal->year;
    }

    /**
     * Format nominal rupiah secara ringkas (Miliar / Juta / Rupiah) sesuai ruang kartu KPI.
     */
    private function formatRingkasRupiah(float $nominal): string
    {
        if ($nominal >= 1_000_000_000) {
            return 'Rp'.number_format($nominal / 1_000_000_000, 2, ',', '.').' M';
        }

        if ($nominal >= 1_000_000) {
            return 'Rp'.number_format($nominal / 1_000_000, 2, ',', '.').' Jt';
        }

        return 'Rp'.number_format($nominal, 0, ',', '.');
    }
}
