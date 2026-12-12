<?php

namespace App\Http\Controllers;

use App\Models\Aset;
use App\Models\ItemPerbaikan;
use App\Models\LogAktivitas;
use App\Models\PemeliharaanAset;
use App\Models\PenempatanAset;
use App\Models\PenerimaanAset;
use App\Models\Pengajuan;
use App\Models\RiwayatStatusPengajuan;
use App\Models\Ruangan;
use App\Models\User;
use App\Support\MenuPeran;
use App\Support\PeranNama;
use App\Support\StatusPekerjaanTeknisi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $beranda = MenuPeran::beranda($request->user());

        return $beranda ? redirect($beranda) : redirect()->route('profile.edit');
    }

    public function operator(Request $request): Response
    {
        $totalAset = Aset::query()->count();
        $perluEksekusi = Pengajuan::query()->whereIn('status', ['disetujui_pimpinan', 'diproses'])->count();
        $perbaikanAktif = ItemPerbaikan::query()->whereIn('status_perbaikan', ['disetujui', ...StatusPekerjaanTeknisi::STATUS_PERBAIKAN_TEKNISI_AKTIF])->count();
        $jadwalPemeliharaan = PemeliharaanAset::query()->whereIn('status', StatusPekerjaanTeknisi::STATUS_PEMELIHARAAN_AKTIF)->count();

        $kpi = [
            [
                'label' => 'Master aset',
                'nilai' => number_format($totalAset, 0, ',', '.'),
                'keterangan' => 'Aset tercatat pada master inventaris',
                'nada' => 'sukses',
                'href' => route('aset.index', absolute: false),
            ],
            [
                'label' => 'Siap dieksekusi',
                'nilai' => (string) $perluEksekusi,
                'keterangan' => 'Didisposisikan Kasi Aset ke Operator',
                'nada' => 'peringatan',
                'href' => route('pemeriksaan.index', absolute: false),
            ],
            [
                'label' => 'Perbaikan aktif',
                'nilai' => (string) $perbaikanAktif,
                'keterangan' => 'Sedang ditangani teknisi / vendor',
                'nada' => 'sukses',
                'href' => route('perbaikan.index', absolute: false),
            ],
            [
                'label' => 'Jadwal pemeliharaan',
                'nilai' => (string) $jadwalPemeliharaan,
                'keterangan' => 'Terjadwal untuk pelaksanaan',
                'nada' => 'sukses',
                'href' => route('pemeliharaan.index', absolute: false),
            ],
        ];

        $banner = $perluEksekusi > 0
            ? [
                'nada' => 'peringatan',
                'teks' => "Terdapat {$perluEksekusi} pengajuan yang siap dieksekusi oleh Operator. Buka menu Antrean Eksekusi untuk menindaklanjuti.",
            ]
            : null;

        $antrean = Pengajuan::query()
            ->with('pemohon:id_pengguna,nama_lengkap')
            ->whereIn('status', ['disetujui_pimpinan', 'diproses'])
            ->latest('tanggal_pengajuan')
            ->take(5)
            ->get()
            ->map(function (Pengajuan $p) {
                $href = match ($p->jenis_pengajuan) {
                    'pengadaan' => route('penerimaan.index', absolute: false),
                    'perbaikan' => route('perbaikan.index', absolute: false),
                    'mutasi' => route('mutasi.index', absolute: false),
                    'penghapusan', 'pengembalian' => route('penghapusan.index', absolute: false),
                    default => route('pemeriksaan.index', absolute: false),
                };

                return [
                    'referensi' => $p->nomor_pengajuan,
                    'pekerjaan' => PengajuanController::getJenisLabel($p->jenis_pengajuan).' • '.($p->pemohon?->nama_lengkap ?? 'Unit Kerja'),
                    'batas' => $p->tanggal_pengajuan?->locale('id')->translatedFormat('j M Y') ?? '-',
                    'aksi' => 'Proses',
                    'href' => $href,
                ];
            })
            ->all();

        $aktivitas = LogAktivitas::query()
            ->with('pengguna:id_pengguna,nama_lengkap')
            ->whereNotIn('aksi', ['login', 'logout', 'login_gagal', 'tambah', 'ubah', 'hapus'])
            ->latest('waktu')
            ->take(5)
            ->get()
            ->map(fn (LogAktivitas $log) => $this->formatAktivitasDashboard($log, true))
            ->all();

        $jadwal = PemeliharaanAset::query()
            ->with([
                'aset:id_aset,kode_aset,nama_barang',
                'pelaksana:id_pengguna,nama_lengkap',
                'vendor:id_vendor,nama_vendor',
            ])
            ->whereIn('status', StatusPekerjaanTeknisi::STATUS_PEMELIHARAAN_AKTIF)
            ->orderBy('tanggal_jadwal')
            ->take(5)
            ->get()
            ->map(function (PemeliharaanAset $item) {
                $pelaksana = $item->pelaksana?->nama_lengkap ?? $item->vendor?->nama_vendor ?? 'Belum ditentukan';
                $asetLabel = $item->aset ? "{$item->aset->kode_aset} • {$item->aset->nama_barang}" : 'Aset FTI';

                return [
                    'ikon' => 'jadwal',
                    'judul' => ($item->jenis_pemeliharaan ? ucfirst($item->jenis_pemeliharaan).' — ' : 'Pemeliharaan — ').($item->aset?->nama_barang ?? 'Aset'),
                    'detail' => "{$asetLabel} • {$pelaksana}",
                    'waktu' => $item->tanggal_jadwal?->locale('id')->translatedFormat('j M Y') ?? '-',
                ];
            })
            ->all();

        return Inertia::render('Dashboard/Operator', [
            'judul' => 'Dashboard operator aset',
            'deskripsi' => $this->sapaan($request->user()).' Berikut pekerjaan eksekusi inventaris yang perlu ditindaklanjuti.',
            'kpi' => $kpi,
            'banner' => $banner,
            'antrean' => $antrean,
            'kondisi' => $this->hitungKondisiAktual($totalAset),
            'aktivitas' => $aktivitas,
            'jadwal' => $jadwal,
        ]);
    }

    public function kasiAset(Request $request): Response
    {
        $totalAset = Aset::query()->count();
        $menungguMonitoring = PenerimaanAset::query()->where('status_monitoring_kasi', 'menunggu')->count();
        $terverifikasiMonitoring = PenerimaanAset::query()->where('status_monitoring_kasi', 'terverifikasi')->count();
        $menungguDisposisi = Pengajuan::query()->where('status', 'diteruskan_kasi')->count();
        $tindakLanjutPerbaikan = ItemPerbaikan::query()
            ->whereIn('status_perbaikan', StatusPekerjaanTeknisi::STATUS_MENUNGGU_KASI)
            ->count()
            + ItemPerbaikan::query()
                ->where('status_perbaikan', StatusPekerjaanTeknisi::STATUS_SELESAI)
                ->whereHas('evaluasiVendor', fn ($qe) => $qe->where('status_evaluasi', 'vendor_ditetapkan'))
                ->count();
        $tindakLanjutPemeliharaan = PemeliharaanAset::query()
            ->whereIn('status', StatusPekerjaanTeknisi::STATUS_MENUNGGU_KASI)
            ->count()
            + PemeliharaanAset::query()
                ->where('status', StatusPekerjaanTeknisi::STATUS_SELESAI)
                ->whereHas('evaluasiVendor', fn ($qe) => $qe->where('status_evaluasi', 'vendor_ditetapkan'))
                ->count();
        $menungguTindakLanjutTeknisi = $tindakLanjutPerbaikan + $tindakLanjutPemeliharaan;
        $hrefTindakLanjut = $tindakLanjutPemeliharaan > 0 && $tindakLanjutPerbaikan === 0
            ? route('pemeliharaan.index', ['tab' => 'tindak_lanjut'], false)
            : route('perbaikan.index', ['tab' => 'tindak_lanjut'], false);

        $penerimaanTerbaru = PenerimaanAset::query()
            ->with(['vendor', 'verifikator', 'pengajuan'])
            ->orderByDesc('id_penerimaan')
            ->take(5)
            ->get()
            ->map(fn (PenerimaanAset $p) => [
                'id_penerimaan' => $p->id_penerimaan,
                'nomor_nota' => $p->nomor_nota,
                'jenis' => $p->jenis_penerimaan === 'hibah' ? 'Hibah Langsung' : 'Pengadaan',
                'metode_perolehan' => $p->metode_perolehan ?: '-',
                'sumber' => $p->vendor?->nama_vendor ?? $p->pemberi_barang ?? '-',
                'operator' => $p->verifikator?->nama_lengkap ?? 'Operator',
                'tanggal' => $p->tanggal_terima?->format('d M Y') ?? '-',
                'status_monitoring' => $p->status_monitoring_kasi ?: 'menunggu',
            ]);

        $disposisiTerbaru = Pengajuan::query()
            ->with('pemohon.unit')
            ->where('status', 'diteruskan_kasi')
            ->orderByDesc('id_pengajuan')
            ->take(5)
            ->get()
            ->map(fn (Pengajuan $p) => [
                'id_pengajuan' => $p->id_pengajuan,
                'nomor_pengajuan' => $p->nomor_pengajuan,
                'jenis' => PengajuanController::getJenisLabel($p->jenis_pengajuan),
                'unit' => $p->pemohon?->unit?->nama_unit ?? 'FTI',
                'pemohon' => $p->pemohon?->nama_lengkap ?? '-',
                'tanggal' => $p->tanggal_pengajuan?->format('d M Y') ?? '-',
            ]);

        return Inertia::render('Dashboard/KasiAset', [
            'judul' => 'Dashboard Kasi Aset',
            'deskripsi' => $this->sapaan($request->user()).' Pantau hasil input penerimaan barang Operator dan disposisikan pengajuan masuk.',
            'kpi' => [
                [
                    'label' => 'Menunggu monitoring',
                    'nilai' => (string) $menungguMonitoring,
                    'keterangan' => 'Input penerimaan barang dari Operator',
                    'nada' => 'peringatan',
                    'href' => route('kasi-aset.monitoring-penerimaan', absolute: false),
                ],
                [
                    'label' => 'Penerimaan terverifikasi',
                    'nilai' => (string) $terverifikasiMonitoring,
                    'keterangan' => 'Telah dimonitor Kasi Aset',
                    'nada' => 'sukses',
                    'href' => route('kasi-aset.monitoring-penerimaan', ['status' => 'terverifikasi'], false),
                ],
                [
                    'label' => 'Menunggu disposisi',
                    'nilai' => (string) $menungguDisposisi,
                    'keterangan' => 'Diteruskan oleh Kepala Kantor',
                    'nada' => 'info',
                    'href' => route('kasi-aset.disposisi', absolute: false),
                ],
                [
                    'label' => 'Tindak lanjut teknisi',
                    'nilai' => (string) $menungguTindakLanjutTeknisi,
                    'keterangan' => "Perbaikan: {$tindakLanjutPerbaikan} · Pemeliharaan: {$tindakLanjutPemeliharaan}",
                    'nada' => $menungguTindakLanjutTeknisi > 0 ? 'peringatan' : 'sukses',
                    'href' => $hrefTindakLanjut,
                ],
            ],
            'penerimaanTerbaru' => $penerimaanTerbaru,
            'disposisiTerbaru' => $disposisiTerbaru,
            'kondisi' => $this->hitungKondisiAktual($totalAset),
        ]);
    }

    public function pimpinan(Request $request): Response
    {
        $user = $request->user();
        $isWadek2 = $user->isWadek2() && ! $user->isDekan();
        $statusTarget = $isWadek2 ? ['disetujui_dekan', 'ditolak_dekan'] : ['diajukan'];

        $totalAset = Aset::query()->count();
        $jumlahRuangan = Ruangan::query()->count();
        $totalPerolehan = (float) Aset::query()->sum('harga_perolehan');
        $nilaiFormatted = $totalPerolehan >= 1_000_000_000
            ? 'Rp'.number_format($totalPerolehan / 1_000_000_000, 2, ',', '.').' M'
            : 'Rp'.number_format($totalPerolehan / 1_000_000, 2, ',', '.').' Jt';

        $menungguPimpinan = Pengajuan::query()->whereIn('status', $statusTarget)->count();
        $baikCount = Aset::query()->where('kondisi', 'baik')->count();
        $persenBaik = $totalAset > 0 ? round(($baikCount / $totalAset) * 100) : 0;

        $kpi = [
            [
                'label' => 'Total aset tercatat',
                'nilai' => number_format($totalAset, 0, ',', '.'),
                'keterangan' => "Tersebar di {$jumlahRuangan} ruangan",
                'nada' => 'sukses',
                'href' => route('pimpinan.laporan', absolute: false),
            ],
            [
                'label' => 'Nilai perolehan',
                'nilai' => $nilaiFormatted,
                'keterangan' => 'Per '.now()->locale('id')->translatedFormat('j F Y'),
                'nada' => 'sukses',
                'href' => route('pimpinan.laporan', absolute: false),
            ],
            [
                'label' => $isWadek2 ? 'Perlu verifikasi Wadek II' : 'Perlu persetujuan Dekan',
                'nilai' => (string) $menungguPimpinan,
                'keterangan' => $isWadek2 ? 'Dari keputusan Dekan' : 'Pengajuan Ketua Departemen',
                'nada' => 'peringatan',
                'href' => route('pimpinan.persetujuan', absolute: false),
            ],
            [
                'label' => 'Kondisi baik',
                'nilai' => "{$persenBaik}%",
                'keterangan' => "{$baikCount} aset siap digunakan",
                'nada' => 'sukses',
                'href' => route('pimpinan.laporan', absolute: false),
            ],
        ];

        $banner = $menungguPimpinan > 0
            ? [
                'nada' => 'info',
                'teks' => $isWadek2
                    ? "Terdapat {$menungguPimpinan} pengajuan dari Dekan yang menunggu verifikasi Wakil Dekan II."
                    : "Terdapat {$menungguPimpinan} pengajuan unit yang menunggu keputusan Dekan.",
            ]
            : null;

        // Grafik aktual 6 tahun terakhir: perolehan vs akumulasi penyusutan (dalam juta rupiah)
        $tahunSekarang = (int) now()->year;
        $tahunMulai = $tahunSekarang - 5;
        $semuaAset = Aset::query()
            ->with('kategori:id_kategori,masa_manfaat_tahun')
            ->get(['id_aset', 'id_kategori', 'tahun_perolehan', 'harga_perolehan']);

        $dataGrafik = [];
        for ($th = $tahunMulai; $th <= $tahunSekarang; $th++) {
            $asetTahun = $semuaAset->where('tahun_perolehan', $th);
            $perolehanJt = round(((float) $asetTahun->sum('harga_perolehan')) / 1_000_000, 1);
            $penyusutanJt = round(
                $asetTahun->sum(fn (Aset $a) => (float) ($a->hitungPenyusutan()['akumulasi_penyusutan'] ?? 0)) / 1_000_000,
                1
            );

            $dataGrafik[] = [
                'label' => (string) $th,
                'a' => $perolehanJt,
                'b' => $penyusutanJt,
            ];
        }

        $grafik = [
            'periode' => "{$tahunMulai}–{$tahunSekarang}",
            'seriA' => 'Perolehan aset',
            'seriB' => 'Penyusutan',
            'satuan' => 'Dalam juta rupiah',
            'data' => $dataGrafik,
        ];

        $persetujuan = Pengajuan::query()
            ->with('pemohon:id_pengguna,nama_lengkap')
            ->whereIn('status', $statusTarget)
            ->latest('tanggal_pengajuan')
            ->take(10)
            ->get()
            ->map(function (Pengajuan $p) use ($isWadek2) {
                $perihal = 'Pengajuan unit';
                if (preg_match('/^Perihal:\s*(.*)$/m', (string) $p->keterangan, $m)) {
                    $perihal = trim($m[1]);
                } elseif (! empty($p->keterangan)) {
                    $perihal = trim(strtok($p->keterangan, "\n"));
                }

                return [
                    'nomor' => $p->nomor_pengajuan,
                    'jenis' => PengajuanController::getJenisLabel($p->jenis_pengajuan).' • '.\Illuminate\Support\Str::limit($perihal, 55),
                    'pemohon' => $p->pemohon?->nama_lengkap ?? '-',
                    'tanggal' => $p->tanggal_pengajuan?->locale('id')->translatedFormat('j M Y') ?? '-',
                    'status' => $isWadek2 ? 'Menunggu verifikasi Wadek II' : 'Menunggu persetujuan Dekan',
                    'nada' => 'peringatan',
                    'aksi' => 'Tinjau',
                    'href' => route('pimpinan.persetujuan.show', $p->id_pengajuan, false),
                ];
            })
            ->all();

        return Inertia::render('Dashboard/Pimpinan', [
            'judul' => $isWadek2 ? 'Dashboard Wakil Dekan II' : 'Dashboard Dekan',
            'deskripsi' => $isWadek2
                ? 'Ringkasan aset fakultas dan verifikasi pengajuan dari Dekan sebelum diteruskan ke Kepala Kantor.'
                : 'Ringkasan aset fakultas dan persetujuan pengajuan dari Ketua Departemen.',
            'banner' => $banner,
            'kpi' => $kpi,
            'grafik' => $grafik,
            'kondisi' => $this->hitungKondisiAktual($totalAset),
            'persetujuan' => $persetujuan,
        ]);
    }

    public function kepalaKantor(): Response
    {
        $href = route('kepala-kantor.pengajuan', absolute: false);

        $menungguKonfirmasi = Pengajuan::query()->whereIn('status', ['disetujui_wadek2', 'ditolak_wadek2'])->count();
        $diteruskanKasi = Pengajuan::query()->whereIn('status', ['diteruskan_kasi', 'disetujui_pimpinan', 'diproses', 'selesai'])->count();
        $dikembalikan = Pengajuan::query()->where('status', 'ditolak')->count();
        $totalAset = Aset::query()->count();

        $kpi = [
            [
                'label' => 'Menunggu konfirmasi',
                'nilai' => (string) $menungguKonfirmasi,
                'keterangan' => 'Hasil verifikasi Wakil Dekan II',
                'nada' => 'peringatan',
                'href' => $href,
            ],
            [
                'label' => 'Diteruskan ke Kasi Aset',
                'nilai' => (string) $diteruskanKasi,
                'keterangan' => 'Telah dikonfirmasi Kepala Kantor',
                'nada' => 'sukses',
                'href' => $href,
            ],
            [
                'label' => 'Dikembalikan / ditolak',
                'nilai' => (string) $dikembalikan,
                'keterangan' => 'Dikembalikan ke Ketua Departemen',
                'nada' => 'netral',
                'href' => $href,
            ],
            [
                'label' => 'Total aset fakultas',
                'nilai' => number_format($totalAset, 0, ',', '.'),
                'keterangan' => 'Tercatat pada master inventaris',
                'nada' => 'sukses',
                'href' => route('kepala-kantor.laporan', absolute: false),
            ],
        ];

        $banner = $menungguKonfirmasi > 0
            ? [
                'nada' => 'peringatan',
                'teks' => "Terdapat {$menungguKonfirmasi} pengajuan yang menunggu konfirmasi Kepala Kantor untuk diteruskan ke Kasi Aset atau dikembalikan ke unit.",
            ]
            : null;

        $pengajuanMasuk = Pengajuan::query()
            ->with('pemohon:id_pengguna,nama_lengkap')
            ->whereIn('status', ['disetujui_wadek2', 'ditolak_wadek2', 'diteruskan_kasi'])
            ->latest('tanggal_pengajuan')
            ->take(10)
            ->get();

        $pemeriksaan = [
            'total' => $pengajuanMasuk->count(),
            'baris' => $pengajuanMasuk->map(fn (Pengajuan $p) => [
                'nomor' => $p->nomor_pengajuan,
                'jenis' => PengajuanController::getJenisLabel($p->jenis_pengajuan).' • '.($p->keterangan ?: 'Pengajuan unit'),
                'pemohon' => $p->pemohon?->nama_lengkap ?? '-',
                'tanggal' => $p->tanggal_pengajuan?->locale('id')->translatedFormat('j M Y') ?? '-',
                'status' => in_array($p->status, ['disetujui_wadek2', 'ditolak_wadek2'], true)
                    ? 'Menunggu konfirmasi Kakan'
                    : 'Diteruskan ke Kasi Aset',
                'nada' => in_array($p->status, ['disetujui_wadek2', 'ditolak_wadek2'], true) ? 'peringatan' : 'sukses',
                'aksi' => 'Konfirmasi',
                'href' => route('kepala-kantor.pengajuan.show', $p->id_pengajuan, false),
            ])->all(),
        ];

        $aktivitas = RiwayatStatusPengajuan::query()
            ->with(['pengajuan:id_pengajuan,nomor_pengajuan,jenis_pengajuan', 'pengguna:id_pengguna,nama_lengkap'])
            ->whereIn('status_baru', ['diteruskan_kasi', 'ditolak', 'disetujui_wadek2', 'ditolak_wadek2'])
            ->latest('waktu')
            ->take(5)
            ->get()
            ->map(function (RiwayatStatusPengajuan $r) {
                $meta = PengajuanController::getStatusMeta($r->status_baru, false, $r->pengajuan?->jenis_pengajuan);

                return [
                    'ikon' => 'selesai',
                    'judul' => ($r->pengajuan?->nomor_pengajuan ?? 'Pengajuan').' — '.$meta['label'],
                    'detail' => ($r->pengguna?->nama_lengkap ?? 'Sistem').($r->catatan ? ' • '.$r->catatan : ''),
                    'waktu' => $r->waktu?->locale('id')->translatedFormat('j M Y, H.i').' WIB',
                ];
            })
            ->all();

        $agenda = PemeliharaanAset::query()
            ->with('aset:id_aset,kode_aset,nama_barang')
            ->whereIn('status', ['terjadwal', 'dalam_proses'])
            ->orderBy('tanggal_jadwal')
            ->take(5)
            ->get()
            ->map(fn (PemeliharaanAset $item) => [
                'ikon' => 'jadwal',
                'judul' => ($item->jenis_pemeliharaan ? ucfirst($item->jenis_pemeliharaan).' — ' : 'Pemeliharaan — ').($item->aset?->nama_barang ?? 'Aset'),
                'detail' => $item->aset ? "{$item->aset->kode_aset} • {$item->aset->nama_barang}" : 'Aset FTI',
                'waktu' => $item->tanggal_jadwal?->locale('id')->translatedFormat('j M Y') ?? '-',
            ])
            ->all();

        return Inertia::render('Dashboard/KepalaKantor', [
            'judul' => 'Dashboard kepala kantor',
            'deskripsi' => 'Konfirmasi hasil verifikasi Dekan & Wakil Dekan II untuk diteruskan ke Kasi Aset atau dikembalikan ke Ketua Departemen.',
            'kpi' => $kpi,
            'banner' => $banner,
            'pemeriksaan' => $pemeriksaan,
            'aktivitas' => $aktivitas,
            'agenda' => $agenda,
        ]);
    }

    public function pemohon(Request $request): Response
    {
        $user = $request->user();

        $queryUnitDanSaya = function ($q) use ($user) {
            $q->where('id_pemohon', $user->id_pengguna);
            if ($user->id_unit) {
                $q->orWhereHas('pemohon', function ($qp) use ($user) {
                    $qp->where('id_unit', $user->id_unit)
                        ->whereDoesntHave('semuaPeran', fn ($qr) => $qr->where('nama_peran', PeranNama::PEMOHON));
                });
            }
        };

        $totalSaya = Pengajuan::query()->where($queryUnitDanSaya)->count();
        $diprosesSaya = Pengajuan::query()
            ->where($queryUnitDanSaya)
            ->whereNotIn('status', ['draft', 'selesai', 'ditolak'])
            ->count();
        $selesaiSaya = Pengajuan::query()
            ->where($queryUnitDanSaya)
            ->where('status', 'selesai')
            ->count();

        $asetUnitCount = $user->id_unit
            ? PenempatanAset::query()
                ->whereNull('tanggal_selesai')
                ->whereHas('ruangan', fn ($q) => $q->where('id_unit', $user->id_unit))
                ->count()
            : 0;

        $kpi = [
            ['label' => 'Aset unit', 'nilai' => (string) $asetUnitCount, 'keterangan' => $user->unit?->nama_unit ?? 'Unit Kerja FTI', 'nada' => 'sukses', 'href' => route('pemohon.aset-unit', absolute: false)],
            ['label' => 'Pengajuan unit', 'nilai' => (string) $totalSaya, 'keterangan' => 'Termasuk tampungan anggota unit', 'nada' => 'sukses', 'href' => route('pemohon.pengajuan', absolute: false)],
            ['label' => 'Sedang diproses', 'nilai' => (string) $diprosesSaya, 'keterangan' => 'Dalam alur persetujuan Fakultas', 'nada' => 'peringatan', 'href' => route('pemohon.pengajuan', absolute: false)],
            ['label' => 'Pengajuan selesai', 'nilai' => (string) $selesaiSaya, 'keterangan' => 'Telah ditindaklanjuti', 'nada' => 'sukses', 'href' => route('pemohon.pengajuan', ['status' => 'selesai'], false)],
        ];

        $pengajuanSaya = Pengajuan::query()
            ->with('pemohon')
            ->where($queryUnitDanSaya)
            ->latest('tanggal_pengajuan')
            ->take(5)
            ->get();

        $pengajuan = [
            'total' => $totalSaya,
            'baris' => $pengajuanSaya->map(function (Pengajuan $p) use ($user) {
                $isTampungan = (int) $p->id_pemohon !== (int) $user->id_pengguna && $p->status === 'draft';
                $meta = PengajuanController::getStatusMeta($p->status, $p->is_revisi, $p->jenis_pengajuan);

                return [
                    'nomor' => $p->nomor_pengajuan,
                    'jenis' => PengajuanController::getJenisLabel($p->jenis_pengajuan).' • '.($isTampungan ? '[Usulan '.$p->pemohon?->nama_lengkap.'] ' : '').($p->keterangan ?: 'Pengajuan unit'),
                    'tanggal' => $p->tanggal_pengajuan?->locale('id')->translatedFormat('j M Y') ?? '-',
                    'status' => $isTampungan ? 'Tampungan Usulan Unit' : $meta['label'],
                    'nada' => $isTampungan ? 'info' : $meta['nada'],
                    'aksi' => $isTampungan ? 'Tindak Lanjuti' : 'Lihat',
                    'href' => route('pemohon.pengajuan.show', $p->id_pengajuan, false),
                ];
            })->all(),
        ];

        $perkembangan = RiwayatStatusPengajuan::query()
            ->with(['pengajuan:id_pengajuan,nomor_pengajuan,jenis_pengajuan', 'pengguna:id_pengguna,nama_lengkap'])
            ->whereHas('pengajuan', $queryUnitDanSaya)
            ->latest('waktu')
            ->take(5)
            ->get()
            ->map(function (RiwayatStatusPengajuan $r) {
                $meta = PengajuanController::getStatusMeta($r->status_baru, false, $r->pengajuan?->jenis_pengajuan);

                return [
                    'ikon' => 'selesai',
                    'judul' => ($r->pengajuan?->nomor_pengajuan ?? 'Pengajuan').' — '.$meta['label'],
                    'detail' => ($r->pengguna?->nama_lengkap ?? 'Sistem').($r->catatan ? ' • '.$r->catatan : ''),
                    'waktu' => $r->waktu?->locale('id')->translatedFormat('j M Y, H.i').' WIB',
                ];
            })
            ->all();

        $aksiCepat = [
            ['label' => 'Pengadaan', 'href' => route('pemohon.pengadaan', absolute: false)],
            ['label' => 'Perbaikan', 'href' => route('pemohon.perbaikan', absolute: false)],
            ['label' => 'Mutasi', 'href' => route('pemohon.mutasi', absolute: false)],
            ['label' => 'Penghapusan', 'href' => route('pemohon.penghapusan', absolute: false)],
        ];

        $banner = $user->hasRole('pegawai')
            ? ['nada' => 'info', 'teks' => 'Anda memiliki hak akses Pegawai/Dosen dan Kepala Unit. Menu aset pribadi tersedia di kelompok Pegawai/Dosen; penampungan usulan dan pengajuan resmi unit tersedia melalui peran Kepala Unit.']
            : null;

        return Inertia::render('Dashboard/Pemohon', [
            'judul' => 'Dashboard kepala unit',
            'deskripsi' => $this->sapaan($user).' Tampung usulan anggota unit dan kelola pengajuan aset unit Anda langsung ke Dekan.',
            'banner' => $banner,
            'kpi' => $kpi,
            'pengajuan' => $pengajuan,
            'perkembangan' => $perkembangan,
            'aksiCepat' => $aksiCepat,
        ]);
    }

    public function pegawai(Request $request): Response
    {
        $user = $request->user();

        $penempatanPribadi = PenempatanAset::query()
            ->with(['aset', 'ruangan'])
            ->where('id_pengguna_pj', $user->id_pengguna)
            ->whereNull('tanggal_selesai')
            ->get();

        $totalPribadi = $penempatanPribadi->count();
        $baikPribadi = $penempatanPribadi->filter(fn ($p) => ($p->aset?->kondisi ?? 'baik') === 'baik')->count();
        $perluPerhatianPribadi = $penempatanPribadi->filter(fn ($p) => in_array($p->aset?->kondisi, ['kurang_baik', 'rusak_berat'], true))->count();
        $nilaiTotal = (float) $penempatanPribadi->sum(fn ($p) => (float) ($p->aset?->harga_perolehan ?? 0));
        $nilaiFormatted = 'Rp'.number_format($nilaiTotal / 1_000_000, 2, ',', '.').' jt';
        $bisaUsulanPegawai = $user->hasRole('pegawai') && ! $user->hasRole('pemohon');
        $totalUsulan = $bisaUsulanPegawai
            ? Pengajuan::query()->where('id_pemohon', $user->id_pengguna)->count()
            : 0;

        $kpiKeempat = $bisaUsulanPegawai
            ? ['label' => 'Usulan saya', 'nilai' => (string) $totalUsulan, 'keterangan' => 'Riwayat usulan ke Kepala Unit', 'nada' => 'sukses', 'href' => route('pegawai.riwayat-pengajuan', absolute: false)]
            : ['label' => 'Perlu perhatian', 'nilai' => (string) $perluPerhatianPribadi, 'keterangan' => 'Aset rusak ringan / berat', 'nada' => $perluPerhatianPribadi > 0 ? 'peringatan' : 'sukses', 'href' => route('pegawai.aset', absolute: false)];

        $kpi = [
            ['label' => 'Aset tanggung jawab', 'nilai' => (string) $totalPribadi, 'keterangan' => 'Sesuai penetapan inventaris', 'nada' => 'sukses', 'href' => route('pegawai.aset', absolute: false)],
            ['label' => 'Kondisi baik', 'nilai' => (string) $baikPribadi, 'keterangan' => 'Siap digunakan', 'nada' => 'sukses', 'href' => route('pegawai.aset', absolute: false)],
            ['label' => 'Nilai perolehan', 'nilai' => $nilaiFormatted, 'keterangan' => 'Total aset tanggung jawab', 'nada' => 'sukses', 'href' => route('pegawai.aset', absolute: false)],
            $kpiKeempat,
        ];

        $aset = [
            'total' => $totalPribadi,
            'baris' => $penempatanPribadi->map(fn (PenempatanAset $p) => [
                'kode' => $p->aset?->kode_aset ?? '-',
                'nama' => $p->aset?->nama_barang ?? '-',
                'lokasi' => $p->ruangan?->nama_ruangan ?? 'Belum ditempatkan',
                'kondisi' => match ($p->aset?->kondisi) {
                    'baik' => 'Baik',
                    'kurang_baik' => 'Rusak ringan',
                    'rusak_berat' => 'Rusak berat',
                    default => 'Baik',
                },
                'nada' => ($p->aset?->kondisi ?? 'baik') === 'baik' ? 'sukses' : 'peringatan',
                'aksi' => 'Lihat',
                'href' => $p->aset ? route('pegawai.aset.show', $p->aset->id_aset, false) : route('pegawai.aset', absolute: false),
            ])->all(),
        ];

        $aktivitas = LogAktivitas::query()
            ->where('id_pengguna', $user->id_pengguna)
            ->whereNotIn('aksi', ['login', 'logout', 'login_gagal', 'tambah', 'ubah', 'hapus'])
            ->where('nama_tabel', '!=', 'pengguna')
            ->latest('waktu')
            ->take(5)
            ->get()
            ->map(fn (LogAktivitas $log) => $this->formatAktivitasDashboard($log, false))
            ->all();

        $namaOperator = User::query()
            ->whereHas('semuaPeran', fn ($q) => $q->where('nama_peran', PeranNama::OPERATOR))
            ->value('nama_lengkap') ?? 'Operator Aset FTI';

        $layanan = [
            ['label' => 'Operator aset', 'nilai' => $namaOperator],
            ['label' => 'Unit layanan', 'nilai' => 'Kantor FTI • Tata Usaha Fakultas'],
            ['label' => 'Jam layanan', 'nilai' => 'Senin–Jumat, 08.00–16.00 WIB'],
        ];

        $banner = [
            'nada' => 'info',
            'teks' => 'Informasi di halaman ini menampilkan ringkasan aset yang ditetapkan sebagai tanggung jawab pribadi atas nama '.rtrim($user->nama_lengkap, '.').'.',
        ];

        return Inertia::render('Dashboard/Pegawai', [
            'judul' => 'Dashboard Pribadi',
            'deskripsi' => $this->sapaan($user, 'Selamat datang').' Berikut aset yang menjadi tanggung jawab pribadi Anda.',
            'banner' => $banner,
            'kpi' => $kpi,
            'aset' => $aset,
            'aktivitas' => $aktivitas,
            'layanan' => $layanan,
        ]);
    }

    public function teknisi(Request $request): Response
    {
        $user = $request->user();
        $hrefTugas = route('teknisi.tugas', absolute: false);
        $hrefRiwayat = route('teknisi.riwayat', absolute: false);

        $semuaPerbaikan = ItemPerbaikan::query()
            ->with(['aset.penempatanAktif.ruangan', 'pengajuan'])
            ->where('id_teknisi', $user->id_pengguna)
            ->orderByDesc('id_item_perbaikan')
            ->get();

        $semuaPemeliharaan = PemeliharaanAset::query()
            ->with('aset:id_aset,kode_aset,nama_barang')
            ->where('id_pelaksana', $user->id_pengguna)
            ->orderBy('tanggal_jadwal')
            ->get();

        $perbaikanAktif = $semuaPerbaikan->whereIn('status_perbaikan', ['menunggu', 'disetujui', ...StatusPekerjaanTeknisi::STATUS_PERBAIKAN_TEKNISI_AKTIF]);
        $sedangDikerjakan = $semuaPerbaikan->whereIn('status_perbaikan', [
            StatusPekerjaanTeknisi::STATUS_DALAM_PEMERIKSAAN,
            StatusPekerjaanTeknisi::STATUS_DALAM_PENGERJAAN,
            'dalam_perbaikan',
        ])->count();
        $pemeliharaanAktif = $semuaPemeliharaan->whereIn('status', StatusPekerjaanTeknisi::STATUS_PEMELIHARAAN_AKTIF);
        $totalSelesai = $semuaPerbaikan->where('status_perbaikan', 'selesai')->count()
            + $semuaPemeliharaan->where('status', 'selesai')->count();

        $kpi = [
            ['label' => 'Tugas perbaikan aktif', 'nilai' => (string) $perbaikanAktif->count(), 'keterangan' => "{$sedangDikerjakan} sedang dikerjakan", 'nada' => 'sukses', 'href' => $hrefTugas],
            ['label' => 'Jadwal pemeliharaan', 'nilai' => (string) $pemeliharaanAktif->count(), 'keterangan' => 'Ditugaskan kepada Anda', 'nada' => 'peringatan', 'href' => $hrefTugas],
            ['label' => 'Pekerjaan selesai', 'nilai' => (string) $totalSelesai, 'keterangan' => 'Perbaikan & pemeliharaan tercatat', 'nada' => 'sukses', 'href' => $hrefRiwayat],
            ['label' => 'Total penugasan', 'nilai' => (string) ($semuaPerbaikan->count() + $semuaPemeliharaan->count()), 'keterangan' => 'Seluruh riwayat tugas teknis', 'nada' => 'netral', 'href' => $hrefRiwayat],
        ];

        $totalAktif = $perbaikanAktif->count() + $pemeliharaanAktif->count();
        $banner = $totalAktif > 0
            ? [
                'nada' => 'peringatan',
                'teks' => "Anda memiliki {$totalAktif} penugasan aktif ({$perbaikanAktif->count()} perbaikan dan {$pemeliharaanAktif->count()} pemeliharaan). Perbarui progres pada menu Daftar Tugas.",
            ]
            : null;

        $tugas = [
            'total' => $perbaikanAktif->count(),
            'baris' => $perbaikanAktif->take(10)->map(function (ItemPerbaikan $item) use ($hrefTugas) {
                $meta = StatusPekerjaanTeknisi::metaStatus($item->status_perbaikan);

                return [
                    'nomor' => $item->pengajuan?->nomor_pengajuan ?? 'PRB-'.$item->id_item_perbaikan,
                    'aset' => $item->aset ? "{$item->aset->kode_aset} • {$item->aset->nama_barang}" : '-',
                    'lokasi' => $item->aset?->penempatanAktif?->ruangan?->nama_ruangan ?? 'Belum ditempatkan',
                    'target' => $item->tanggal_mulai?->locale('id')->translatedFormat('j M Y') ?? 'Segera',
                    'status' => $meta['label'],
                    'nada' => $meta['nada'],
                    'aksi' => 'Kerjakan',
                    'href' => $hrefTugas,
                ];
            })->values()->all(),
        ];

        $aktivitas = $semuaPerbaikan
            ->where('status_perbaikan', 'selesai')
            ->take(5)
            ->map(fn (ItemPerbaikan $item) => [
                'ikon' => 'selesai',
                'judul' => ($item->pengajuan?->nomor_pengajuan ?? 'Perbaikan').' selesai — '.($item->aset?->nama_barang ?? 'Aset'),
                'detail' => $item->hasil_perbaikan ?: 'Perbaikan telah diselesaikan',
                'waktu' => $item->tanggal_selesai?->locale('id')->translatedFormat('j M Y, H.i').' WIB',
            ])
            ->values()
            ->all();

        $agenda = $pemeliharaanAktif
            ->take(5)
            ->map(fn (PemeliharaanAset $item) => [
                'ikon' => 'jadwal',
                'judul' => ($item->jenis_pemeliharaan ? ucfirst($item->jenis_pemeliharaan).' — ' : 'Pemeliharaan — ').($item->aset?->nama_barang ?? 'Aset'),
                'detail' => $item->aset ? "{$item->aset->kode_aset} • {$item->aset->nama_barang}" : 'Aset FTI',
                'waktu' => $item->tanggal_jadwal?->locale('id')->translatedFormat('j M Y') ?? '-',
            ])
            ->values()
            ->all();

        return Inertia::render('Dashboard/Teknisi', [
            'judul' => 'Dashboard teknisi',
            'deskripsi' => $this->sapaan($user).' Pantau pekerjaan perbaikan dan pemeliharaan yang ditugaskan kepada Anda.',
            'kpi' => $kpi,
            'banner' => $banner,
            'tugas' => $tugas,
            'aktivitas' => $aktivitas,
            'agenda' => $agenda,
        ]);
    }

    private function hitungKondisiAktual(int $totalAset): array
    {
        $baik = Aset::query()->where('kondisi', 'baik')->count();
        $ringan = Aset::query()->where('kondisi', 'kurang_baik')->count();
        $berat = Aset::query()->where('kondisi', 'rusak_berat')->count();

        $pBaik = round(($baik / max(1, $totalAset)) * 100, 1);
        $pRingan = round(($ringan / max(1, $totalAset)) * 100, 1);
        $pBerat = round(($berat / max(1, $totalAset)) * 100, 1);

        return [
            ['label' => 'Baik', 'nilai' => "{$baik} aset • ".str_replace('.', ',', (string) $pBaik).'%', 'persen' => $pBaik, 'nada' => 'sukses'],
            ['label' => 'Rusak ringan', 'nilai' => "{$ringan} aset • ".str_replace('.', ',', (string) $pRingan).'%', 'persen' => $pRingan, 'nada' => 'peringatan'],
            ['label' => 'Rusak berat', 'nilai' => "{$berat} aset • ".str_replace('.', ',', (string) $pBerat).'%', 'persen' => $pBerat, 'nada' => 'bahaya'],
        ];
    }

    private function sapaan(User $user, ?string $salam = null): string
    {
        $jam = (int) now()->format('G');
        $salam ??= 'Selamat '.match (true) {
            $jam < 11 => 'pagi',
            $jam < 15 => 'siang',
            $jam < 18 => 'sore',
            default => 'malam',
        };

        $nama = collect(preg_split('/\s+/', trim($user->nama_lengkap)) ?: [])
            ->map(fn (string $kata) => rtrim($kata, ','))
            ->first(fn (string $kata) => $kata !== '' && ! str_ends_with($kata, '.'))
            ?? $user->nama_lengkap;

        return "{$salam}, {$nama}.";
    }

    /**
     * Format entri LogAktivitas untuk ditampilkan rapi pada kartu Timeline dashboard
     * tanpa menampilkan JSON mentah atau nama tabel teknis.
     *
     * @return array{ikon: string, judul: string, detail: string, waktu: string}
     */
    private function formatAktivitasDashboard(LogAktivitas $log, bool $sertakanPengguna): array
    {
        $rawDetail = trim((string) ($log->detail ?? ''));
        $judul = '';
        $subDetail = '';

        if ($rawDetail !== '' && str_starts_with($rawDetail, '{')) {
            $decoded = json_decode($rawDetail, true);
            if (is_array($decoded)) {
                $judul = trim((string) ($decoded['judul'] ?? $decoded['kegiatan'] ?? ''));
                $subDetail = trim((string) ($decoded['ringkasan'] ?? $decoded['catatan'] ?? ''));
            }
        } else {
            $judul = $rawDetail;
        }

        if ($judul === '') {
            $judul = ucfirst(str_replace('_', ' ', (string) $log->aksi));
        }

        $labelTabel = match ((string) $log->nama_tabel) {
            'aset' => 'Inventaris Aset',
            'pengajuan' => 'Pengajuan',
            'penempatan_aset' => 'Penempatan Aset',
            'penerimaan_aset' => 'Penerimaan Aset',
            'berita_acara' => 'Arsip BAST',
            'pemeliharaan_aset' => 'Pemeliharaan Aset',
            'item_perbaikan' => 'Perbaikan Aset',
            'ruangan' => 'Lokasi Ruangan',
            'unit', 'sub_unit' => 'Unit Kerja',
            'panduan' => 'Panduan',
            default => ucwords(str_replace('_', ' ', (string) $log->nama_tabel)),
        };

        $bagianDetail = [];
        if ($sertakanPengguna) {
            $bagianDetail[] = $log->pengguna?->nama_lengkap ?? 'Sistem';
        }
        $bagianDetail[] = $labelTabel;
        if ($subDetail !== '' && $subDetail !== $judul) {
            $bagianDetail[] = $subDetail;
        }

        return [
            'ikon' => 'selesai',
            'judul' => $judul,
            'detail' => implode(' • ', $bagianDetail),
            'waktu' => $log->waktu?->locale('id')->translatedFormat('j M Y, H.i').' WIB',
        ];
    }
}
