<?php

namespace App\Http\Controllers;

use App\Models\Aset;
use App\Models\ItemPenghapusan;
use App\Models\ItemPerbaikan;
use App\Models\KategoriAset;
use App\Models\PemeliharaanAset;
use App\Models\PenempatanAset;
use App\Models\Ruangan;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CetakLabelController extends Controller
{
    /**
     * Tampilkan halaman pilih aset dan pratinjau cetak label sesuai desain Figma.
     */
    public function index(Request $request): Response
    {
        $filter = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'kategori' => ['nullable', 'integer'],
            'ruangan' => ['nullable', 'integer'],
            'kondisi' => ['nullable', 'in:baik,kurang_baik,rusak_berat'],
            'status' => ['nullable', 'in:aktif,dalam_perbaikan,dihapus,dimutasi'],
        ]);

        $query = Aset::query()
            ->with([
                'kategori:id_kategori,kode_kategori,nama_kategori',
                'penempatanAktif.ruangan.gedung',
                'penempatanAktif.ruangan.unit',
                'penempatanAktif.penanggungJawab:id_pengguna,nama_lengkap,nip',
                'penempatan' => fn ($q) => $q->with([
                    'ruangan.gedung',
                    'penanggungJawab:id_pengguna,nama_lengkap',
                ])->orderByDesc('tanggal_mulai')->orderByDesc('id_penempatan'),
                'perbaikan' => fn ($q) => $q->with(['pengajuan:id_pengajuan,nomor_pengajuan,tanggal_pengajuan', 'teknisi:id_pengguna,nama_lengkap', 'vendor:id_vendor,nama_vendor'])
                    ->orderByDesc('id_item_perbaikan'),
                'pemeliharaan' => fn ($q) => $q->with('vendor:id_vendor,nama_vendor')->orderByDesc('tanggal_jadwal')->orderByDesc('id_pemeliharaan'),
            ])
            ->when($filter['q'] ?? null, function ($q, string $keyword) {
                $q->where(function ($w) use ($keyword) {
                    $w->where('nama_barang', 'like', "%{$keyword}%")
                        ->orWhere('kode_aset', 'like', "%{$keyword}%")
                        ->orWhere('merek_tipe', 'like', "%{$keyword}%");
                });
            })
            ->when($filter['kategori'] ?? null, fn ($q, $katId) => $q->where('id_kategori', $katId))
            ->when($filter['ruangan'] ?? null, function ($q, $ruangId) {
                $q->whereHas('penempatan', function ($pen) use ($ruangId) {
                    $pen->whereNull('tanggal_selesai')->where('id_ruangan', $ruangId);
                });
            })
            ->when($filter['kondisi'] ?? null, fn ($q, $kondisi) => $q->where('kondisi', $kondisi))
            ->when($filter['status'] ?? null, fn ($q, $status) => $q->where('status_aset', $status))
            ->orderBy('kode_aset');

        $hostUrl = $request->getSchemeAndHttpHost();
        if (in_array($request->getHost(), ['127.0.0.1', 'localhost'], true)) {
            $lanIp = self::deteksiIpLokal();
            if ($lanIp) {
                $port = $request->getPort();
                $hostUrl = $request->getScheme().'://'.$lanIp.($port && ! in_array($port, [80, 443], true) ? ':'.$port : '');
            }
        }

        $daftarAset = $query
            ->paginate(50)
            ->withQueryString()
            ->through(function (Aset $aset) use ($hostUrl) {
                $ruangan = $aset->penempatanAktif?->ruangan;
                $lokasiStr = $ruangan
                    ? "{$ruangan->kodeRuangan()} • ".($ruangan->nama_ruangan ?: "Ruangan {$ruangan->nomor_ruangan}")
                    : 'SI-202 • Lab System Enterprise';
                $gedungStr = $ruangan?->gedung?->nama_gedung ?? 'Gedung Fakultas Teknologi Informasi';
                $lantaiStr = $ruangan?->lantai ? "Lantai {$ruangan->lantai}" : 'Lantai 2';
                $unitStr = $ruangan?->unit?->nama_unit ?? 'Departemen Sistem Informasi';

                $pjNama = $aset->penempatanAktif?->penanggungJawab?->nama_lengkap ?: 'Belum ditetapkan';
                $kondisiLabel = AsetController::labelKondisi($aset->kondisi);
                $statusLabel = AsetController::labelStatus($aset->status_aset);
                $kategoriNama = $aset->kategori?->nama_kategori ?? '-';

                $perbaikanTerakhir = $aset->perbaikan->first();
                $ringkasanPerbaikan = 'Tidak ada riwayat perbaikan';
                if ($perbaikanTerakhir) {
                    $noPrb = $perbaikanTerakhir->pengajuan?->nomor_pengajuan ?? "PRB-#{$perbaikanTerakhir->id_item_perbaikan}";
                    $lblPrb = self::labelStatusPerbaikan($perbaikanTerakhir->status_perbaikan);
                    $ringkasanPerbaikan = "{$noPrb} ({$lblPrb})";
                }

                // 3. Susun daftar Riwayat Perbaikan & Pemeliharaan (maks 3 terbaru agar QR tetap tajam & mudah dipindai)
                $barisPerbaikan = [];
                foreach ($aset->perbaikan->take(2) as $prb) {
                    $tglPrb = ($prb->tanggal_mulai ?? $prb->pengajuan?->tanggal_pengajuan)?->format('d/m/Y') ?? '-';
                    $pelaksanaPrb = $prb->teknisi?->nama_lengkap ?? $prb->vendor?->nama_vendor ?? 'Belum ditugaskan';
                    $statusPrb = self::labelStatusPerbaikan($prb->status_perbaikan);
                    $keluhanPrb = $prb->deskripsi_kerusakan ?: '-';
                    $barisPerbaikan[] = "- [Perbaikan {$tglPrb}] {$keluhanPrb} | Teknisi: {$pelaksanaPrb} | Status: {$statusPrb}";
                }
                foreach ($aset->pemeliharaan->take(1) as $pml) {
                    $tglPml = ($pml->tanggal_pelaksanaan ?? $pml->tanggal_jadwal)?->format('d/m/Y') ?? '-';
                    $pelaksanaPml = $pml->vendor?->nama_vendor ?? 'Teknisi Internal FTI';
                    $statusPml = ucfirst((string) ($pml->status_pemeliharaan ?? 'Terjadwal'));
                    $ketPml = $pml->keterangan ?? $pml->jenis_pemeliharaan ?? 'Pemeliharaan berkala';
                    $barisPerbaikan[] = "- [Pemeliharaan {$tglPml}] {$ketPml} | Pelaksana: {$pelaksanaPml} | Status: {$statusPml}";
                }
                if ($barisPerbaikan === []) {
                    $barisPerbaikan[] = '- Belum ada riwayat kerusakan / perbaikan';
                }

                // 4. Susun daftar Riwayat Penempatan & Mutasi Ruangan (maks 3 terbaru)
                $barisPenempatan = [];
                foreach ($aset->penempatan->take(3) as $pen) {
                    $namaRuangPen = $pen->ruangan
                        ? "{$pen->ruangan->kodeRuangan()} ({$pen->ruangan->nama_ruangan})"
                        : '-';
                    $pjPen = $pen->penanggungJawab?->nama_lengkap ?? 'Belum ditetapkan';
                    $tglMulaiPen = $pen->tanggal_mulai?->format('d/m/Y') ?? '-';
                    $tglSelesaiPen = $pen->tanggal_selesai ? $pen->tanggal_selesai->format('d/m/Y') : 'Sekarang';
                    $barisPenempatan[] = "- {$tglMulaiPen} s/d {$tglSelesaiPen}: {$namaRuangPen} | PJ: {$pjPen}";
                }
                if ($barisPenempatan === []) {
                    $barisPenempatan[] = "- Sekarang: {$lokasiStr} | PJ: {$pjNama}";
                }

                $pathScan = route('label.scan', $aset->kode_aset, false);
                $urlScanLokal = route('label.scan', $aset->kode_aset);
                $urlScanHp = rtrim($hostUrl, '/').$pathScan;

                $qrRingkasan = implode("\n", [
                    '1. IDENTITAS & KONDISI ASET',
                    "Kode Aset : {$aset->kode_aset}",
                    "Nama Aset : {$aset->nama_barang}",
                    'Merek/Tipe: '.($aset->merek_tipe ?: '-'),
                    'No. Seri  : '.($aset->nomor_seri ?: '-'),
                    "Kategori  : {$kategoriNama}",
                    'Tahun     : '.($aset->tahun_perolehan ?: '-'),
                    "Kondisi   : {$kondisiLabel}",
                    "Status    : {$statusLabel}",
                    '',
                    '2. LOKASI & PENANGGUNG JAWAB SAAT INI',
                    "Ruangan   : {$lokasiStr}",
                    "Gedung    : {$gedungStr} ({$lantaiStr})",
                    "Unit      : {$unitStr}",
                    "PJ Aset   : {$pjNama}",
                    '',
                    '3. RIWAYAT PERBAIKAN & PEMELIHARAAN',
                    ...$barisPerbaikan,
                    '',
                    '4. RIWAYAT PENEMPATAN & MUTASI RUANGAN',
                    ...$barisPenempatan,
                ]);

                return [
                    'id_aset' => $aset->id_aset,
                    'kode_aset' => $aset->kode_aset,
                    'nama_barang' => $aset->nama_barang,
                    'merek_tipe' => $aset->merek_tipe ?? '-',
                    'nomor_seri' => $aset->nomor_seri ?? '-',
                    'tahun_perolehan' => $aset->tahun_perolehan ?? '-',
                    'kondisi' => $aset->kondisi,
                    'kondisi_label' => $kondisiLabel,
                    'status_aset' => $aset->status_aset,
                    'status_label' => $statusLabel,
                    'kategori' => $kategoriNama,
                    'kode_kategori' => $aset->kategori?->kode_kategori ?? '-',
                    'id_ruangan' => $ruangan?->id_ruangan,
                    'lokasi' => $lokasiStr,
                    'penanggung_jawab' => $pjNama,
                    'perbaikan_terakhir' => $ringkasanPerbaikan,
                    'jumlah_perbaikan' => $aset->perbaikan->count(),
                    'jumlah_pemeliharaan' => $aset->pemeliharaan->count(),
                    'url_scan' => $pathScan,
                    'url_scan_hp' => $urlScanHp,
                    'url_scan_lokal' => $urlScanLokal,
                    'qr_ringkasan' => $qrRingkasan,
                ];
            });

        $opsiKategori = KategoriAset::query()
            ->orderBy('nama_kategori')
            ->get(['id_kategori', 'kode_kategori', 'nama_kategori']);

        $opsiRuangan = Ruangan::query()
            ->with('gedung:id_gedung,nama_gedung')
            ->orderBy('nomor_ruangan')
            ->get(['id_ruangan', 'id_gedung', 'nomor_ruangan', 'nama_ruangan'])
            ->map(fn (Ruangan $r) => [
                'id_ruangan' => $r->id_ruangan,
                'id_gedung' => $r->id_gedung,
                'nomor_ruangan' => $r->nomor_ruangan,
                'kode_ruangan' => $r->kodeRuangan(),
                'nama_ruangan' => $r->nama_ruangan,
                'gedung' => $r->gedung,
            ]);

        return Inertia::render('Label/Index', [
            'daftarAset' => $daftarAset,
            'opsiKategori' => $opsiKategori,
            'opsiRuangan' => $opsiRuangan,
            'filter' => [
                'q' => $filter['q'] ?? '',
                'kategori' => ! empty($filter['kategori']) ? (string) $filter['kategori'] : '',
                'ruangan' => ! empty($filter['ruangan']) ? (string) $filter['ruangan'] : '',
                'kondisi' => $filter['kondisi'] ?? '',
                'status' => $filter['status'] ?? '',
            ],
        ]);
    }

    /**
     * Halaman hasil pindai (scan) QR Code aset: menampilkan kartu identitas aset,
     * status perbaikan terkini, riwayat perbaikan, pemeliharaan berkala,
     * riwayat perpindahan ruangan/mutasi, serta status penghapusan.
     */
    public function scan(Request $request, string $kodeAset): Response
    {
        $aset = Aset::query()
            ->with([
                'kategori',
                'itemPenerimaan.penerimaan.vendor',
                'itemPenerimaan.penerimaan.pengajuan',
                'penempatanAktif.ruangan.gedung',
                'penempatanAktif.ruangan.unit',
                'penempatanAktif.penanggungJawab',
                'penempatan' => fn ($q) => $q->with([
                    'ruangan.gedung',
                    'ruangan.unit',
                    'penanggungJawab',
                    'itemMutasi.pengajuan',
                ])->orderByDesc('tanggal_mulai')->orderByDesc('id_penempatan'),
                'perbaikan' => fn ($q) => $q->with([
                    'pengajuan.pemohon.unit',
                    'teknisi',
                    'vendor',
                ])->orderByDesc('id_item_perbaikan'),
                'pemeliharaan' => fn ($q) => $q->with(['pelaksana', 'vendor'])
                    ->orderByDesc('tanggal_jadwal')
                    ->orderByDesc('id_pemeliharaan'),
                'penghapusan' => fn ($q) => $q->with('pengajuan.pemohon')
                    ->orderByDesc('id_item_penghapusan'),
                'dokumen',
            ])
            ->where('kode_aset', $kodeAset)
            ->firstOrFail();

        $ruanganAktif = $aset->penempatanAktif?->ruangan;
        $pjAktif = $aset->penempatanAktif?->penanggungJawab;
        $penyusutan = $aset->hitungPenyusutan();
        $metaPerolehan = $aset->metaPerolehan();

        $lokasiAktifLabel = $ruanganAktif
            ? "{$ruanganAktif->kodeRuangan()} • ".($ruanganAktif->nama_ruangan ?: "Ruangan {$ruanganAktif->nomor_ruangan}")
            : 'Belum ditempatkan pada ruangan';
        $gedungAktifLabel = $ruanganAktif?->gedung?->nama_gedung ?? 'Gedung FTI Universitas Andalas';
        $unitAktifLabel = $ruanganAktif?->unit?->nama_unit ?? 'Fakultas Teknologi Informasi';

        // 1. Riwayat & Status Perbaikan
        $riwayatPerbaikan = $aset->perbaikan->map(function (ItemPerbaikan $prb) {
            $pelaksana = 'Belum ditugaskan';
            $jenisPelaksana = 'Belum ditugaskan';
            if ($prb->id_teknisi && $prb->teknisi) {
                $pelaksana = $prb->teknisi->nama_lengkap;
                $jenisPelaksana = 'Teknisi Internal FTI';
            } elseif ($prb->id_vendor && $prb->vendor) {
                $pelaksana = $prb->vendor->nama_vendor;
                $jenisPelaksana = 'Vendor Eksternal';
            }

            return [
                'id_item_perbaikan' => $prb->id_item_perbaikan,
                'nomor_pengajuan' => $prb->pengajuan?->nomor_pengajuan ?? "PRB-#{$prb->id_item_perbaikan}",
                'tanggal_pengajuan' => $prb->pengajuan?->tanggal_pengajuan?->locale('id')->translatedFormat('j M Y') ?? '-',
                'pemohon' => $prb->pengajuan?->pemohon?->nama_lengkap ?? '-',
                'unit_pemohon' => $prb->pengajuan?->pemohon?->unit?->nama_unit ?? '-',
                'deskripsi_kerusakan' => $prb->deskripsi_kerusakan ?: '-',
                'status_perbaikan' => $prb->status_perbaikan,
                'status_label' => self::labelStatusPerbaikan($prb->status_perbaikan),
                'status_nada' => self::nadaStatusPerbaikan($prb->status_perbaikan),
                'status_pengajuan' => $prb->pengajuan?->status ?? '-',
                'pelaksana' => $pelaksana,
                'jenis_pelaksana' => $jenisPelaksana,
                'tanggal_mulai' => $prb->tanggal_mulai?->locale('id')->translatedFormat('j M Y') ?? '-',
                'tanggal_selesai' => $prb->tanggal_selesai?->locale('id')->translatedFormat('j M Y') ?? '-',
                'catatan_teknisi' => $prb->catatan_teknisi ?: '-',
                'biaya_label' => $prb->biaya_perbaikan !== null
                    ? AsetController::formatRupiah((float) $prb->biaya_perbaikan)
                    : '-',
            ];
        })->values();

        $perbaikanAktif = $riwayatPerbaikan->first(fn (array $p) => in_array($p['status_perbaikan'], ['menunggu', 'disetujui', 'dalam_perbaikan'], true));
        $perbaikanTerakhir = $riwayatPerbaikan->first();

        // 2. Riwayat Pemeliharaan Berkala
        $riwayatPemeliharaan = $aset->pemeliharaan->map(function (PemeliharaanAset $pml) {
            $pelaksanaNama = $pml->pelaksana?->nama_lengkap
                ?? $pml->vendor?->nama_vendor
                ?? 'Belum ditentukan';

            return [
                'id_pemeliharaan' => $pml->id_pemeliharaan,
                'jenis_pemeliharaan' => $pml->jenis_pemeliharaan ?: 'Pemeliharaan Berkala',
                'tanggal_jadwal' => $pml->tanggal_jadwal?->locale('id')->translatedFormat('j M Y') ?? '-',
                'tanggal_realisasi' => $pml->tanggal_pelaksanaan?->locale('id')->translatedFormat('j M Y') ?? 'Belum direalisasikan',
                'teknisi' => $pelaksanaNama,
                'status' => $pml->status,
                'status_label' => match ($pml->status) {
                    'terjadwal' => 'Terjadwal',
                    'selesai' => 'Selesai',
                    'dibatalkan' => 'Dibatalkan',
                    default => ucfirst((string) $pml->status),
                },
                'status_nada' => match ($pml->status) {
                    'selesai' => 'sukses',
                    'terjadwal' => 'info',
                    'dibatalkan' => 'bahaya',
                    default => 'netral',
                },
                'biaya_label' => $pml->biaya !== null
                    ? AsetController::formatRupiah((float) $pml->biaya)
                    : '-',
                'catatan' => $pml->uraian ?: '-',
            ];
        })->values();

        // 3. Riwayat Penempatan & Perpindahan Lokasi (Mutasi)
        $riwayatPenempatan = $aset->penempatan->map(function (PenempatanAset $p) {
            $ruangan = $p->ruangan;
            $lokasiLabel = $ruangan
                ? "{$ruangan->kodeRuangan()} • ".($ruangan->nama_ruangan ?: "Ruangan {$ruangan->nomor_ruangan}")
                : 'Belum ditempatkan';

            return [
                'id_penempatan' => $p->id_penempatan,
                'lokasi' => $lokasiLabel,
                'gedung' => $ruangan?->gedung?->nama_gedung ?? '-',
                'unit' => $ruangan?->unit?->nama_unit ?? '-',
                'penanggung_jawab' => $p->penanggungJawab?->nama_lengkap ?? 'Belum ditetapkan',
                'tanggal_mulai' => $p->tanggal_mulai?->locale('id')->translatedFormat('j M Y') ?? '-',
                'tanggal_selesai' => $p->tanggal_selesai?->locale('id')->translatedFormat('j M Y') ?? 'Sekarang (Aktif)',
                'aktif' => $p->tanggal_selesai === null,
                'nomor_mutasi' => $p->itemMutasi?->pengajuan?->nomor_pengajuan,
                'keterangan' => $p->keterangan ?: '-',
            ];
        })->values();

        // 4. Riwayat / Usulan Penghapusan (jika ada)
        $riwayatPenghapusan = $aset->penghapusan->map(function (ItemPenghapusan $hps) {
            $jalurLabel = match ($hps->jalur_penghapusan) {
                'sharing_internal' => 'Sharing Internal UNAND',
                'hibah_luar', 'hibah' => 'Hibah Pihak Luar',
                'penjualan_lelang', 'penjualan' => 'Penjualan / Lelang',
                default => $hps->jalur_penghapusan ?: 'Menunggu Eksekusi',
            };

            return [
                'id_item_penghapusan' => $hps->id_item_penghapusan,
                'nomor_pengajuan' => $hps->pengajuan?->nomor_pengajuan ?? '-',
                'alasan' => $hps->alasan_penghapusan ?: '-',
                'jalur_label' => $jalurLabel,
                'tanggal_penghapusan' => $hps->tanggal_penghapusan?->locale('id')->translatedFormat('j M Y') ?? '-',
                'pihak_penerima' => $hps->pihak_penerima ?: '-',
                'status_pengajuan' => $hps->pengajuan?->status ?? '-',
            ];
        })->values();

        $user = $request->user();

        return Inertia::render('Label/ScanAset', [
            'waktuPindai' => now()->locale('id')->translatedFormat('j F Y, H:i').' WIB',
            'aset' => [
                'id_aset' => $aset->id_aset,
                'kode_aset' => $aset->kode_aset,
                'nup' => $aset->nup(),
                'nama_barang' => $aset->nama_barang,
                'merek_tipe' => $aset->merek_tipe ?: '-',
                'nomor_seri' => $aset->nomor_seri ?: '-',
                'kategori' => $aset->kategori?->nama_kategori ?? '-',
                'kode_kategori' => $aset->kategori?->kode_kategori ?? '-',
                'tahun_perolehan' => $aset->tahun_perolehan ?: '-',
                'tanggal_perolehan' => $metaPerolehan['tanggal_perolehan'],
                'sumber_dana' => $metaPerolehan['sumber_dana'],
                'nomor_dokumen_sumber' => $metaPerolehan['nomor_dokumen_sumber'],
                'spesifikasi_catatan' => $metaPerolehan['catatan'] ?: '-',
                'kondisi' => $aset->kondisi,
                'kondisi_label' => AsetController::labelKondisi($aset->kondisi),
                'kondisi_nada' => AsetController::nadaKondisi($aset->kondisi),
                'status_aset' => $aset->status_aset,
                'status_label' => AsetController::labelStatus($aset->status_aset),
                'status_nada' => AsetController::nadaStatus($aset->status_aset),
                'harga_perolehan_label' => AsetController::formatRupiah($penyusutan['harga_perolehan']),
                'nilai_buku_label' => AsetController::formatRupiah($penyusutan['nilai_buku']),
                'akumulasi_penyusutan_label' => AsetController::formatRupiah($penyusutan['akumulasi_penyusutan']),
                'masa_manfaat_tahun' => $penyusutan['masa_manfaat_tahun'],
                'umur_pemakaian' => $penyusutan['umur_pemakaian'],
                'lokasi_aktif' => $lokasiAktifLabel,
                'gedung_aktif' => $gedungAktifLabel,
                'unit_aktif' => $unitAktifLabel,
                'penanggung_jawab' => $pjAktif?->nama_lengkap ?? 'Belum ditetapkan',
                'nip_pj' => $pjAktif?->nip ?? '-',
                'tanggal_penempatan_aktif' => $aset->penempatanAktif?->tanggal_mulai?->locale('id')->translatedFormat('j M Y') ?? '-',
                'foto_url' => AsetController::urlFotoAset($aset),
                'url_scan' => route('label.scan', $aset->kode_aset),
            ],
            'perbaikanAktif' => $perbaikanAktif,
            'perbaikanTerakhir' => $perbaikanTerakhir,
            'riwayatPerbaikan' => $riwayatPerbaikan,
            'riwayatPemeliharaan' => $riwayatPemeliharaan,
            'riwayatPenempatan' => $riwayatPenempatan,
            'riwayatPenghapusan' => $riwayatPenghapusan,
            'tautanAksi' => [
                'bisa_master_aset' => (bool) ($user && $user->hasRole('operator')),
                'url_master_aset' => ($user && $user->hasRole('operator')) ? route('aset.show', $aset->id_aset) : null,
                'bisa_ajukan_perbaikan' => (bool) ($user && $user->hasRole('pemohon') && $aset->status_aset === 'aktif' && ! $perbaikanAktif),
                'url_ajukan_perbaikan' => ($user && $user->hasRole('pemohon')) ? route('pemohon.perbaikan') : null,
                'bisa_tugas_teknisi' => (bool) ($user && $user->hasRole('teknisi')),
                'url_tugas_teknisi' => ($user && $user->hasRole('teknisi')) ? route('teknisi.tugas') : null,
            ],
        ]);
    }

    private static function labelStatusPerbaikan(?string $status): string
    {
        return match ($status) {
            'menunggu' => 'Menunggu Verifikasi & Persetujuan',
            'disetujui' => 'Disetujui • Menunggu Penugasan Teknisi/Vendor',
            'dalam_perbaikan' => 'Sedang Dalam Perbaikan',
            'selesai' => 'Selesai Diperbaiki',
            'ditolak' => 'Pengajuan Perbaikan Ditolak',
            default => ucfirst((string) $status),
        };
    }

    private static function nadaStatusPerbaikan(?string $status): string
    {
        return match ($status) {
            'selesai' => 'sukses',
            'dalam_perbaikan' => 'info',
            'disetujui', 'menunggu' => 'peringatan',
            'ditolak' => 'bahaya',
            default => 'netral',
        };
    }

    /**
     * Deteksi alamat IPv4 jaringan lokal (Wi-Fi/LAN) laptop agar URL QR dapat dibuka dari HP di jaringan yang sama.
     */
    private static function deteksiIpLokal(): ?string
    {
        $hostname = @gethostname();
        if (! $hostname) {
            return null;
        }

        $daftarIp = @gethostbynamel($hostname);
        if (! is_array($daftarIp)) {
            return null;
        }

        foreach ($daftarIp as $ip) {
            if (
                filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)
                && ! str_starts_with($ip, '127.')
                && ! str_starts_with($ip, '169.254.')
            ) {
                return $ip;
            }
        }

        return null;
    }
}
