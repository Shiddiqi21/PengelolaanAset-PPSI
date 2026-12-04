<?php

namespace App\Http\Controllers;

use App\Models\Aset;
use App\Models\ItemPerbaikan;
use App\Models\PemeliharaanAset;
use App\Models\PenempatanAset;
use App\Models\PenerimaanAset;
use App\Models\Pengajuan;
use App\Models\Ruangan;
use App\Models\User;
use App\Support\DataContohDashboard;
use App\Support\MenuPeran;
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
        $contoh = DataContohDashboard::operator();
        $totalAset = Aset::query()->count();

        if ($totalAset > 0) {
            $perluEksekusi = Pengajuan::query()->whereIn('status', ['disetujui_pimpinan', 'diproses'])->count();
            $perbaikanAktif = ItemPerbaikan::query()->whereIn('status_perbaikan', ['disetujui', 'dalam_perbaikan'])->count();
            $jadwalPemeliharaan = PemeliharaanAset::query()->where('status', 'terjadwal')->count();

            $contoh['kpi'] = [
                [
                    'label' => 'Master aset',
                    'nilai' => number_format($totalAset, 0, ',', '.'),
                    'keterangan' => 'Aset tercatat pada master inventaris',
                    'nada' => 'sukses',
                ],
                [
                    'label' => 'Siap dieksekusi',
                    'nilai' => (string) $perluEksekusi,
                    'keterangan' => 'Didisposisikan Kasi Aset ke Operator',
                    'nada' => 'peringatan',
                ],
                [
                    'label' => 'Perbaikan aktif',
                    'nilai' => (string) $perbaikanAktif,
                    'keterangan' => 'Sedang ditangani teknisi / vendor',
                    'nada' => 'sukses',
                ],
                [
                    'label' => 'Jadwal pemeliharaan',
                    'nilai' => (string) $jadwalPemeliharaan,
                    'keterangan' => 'Terjadwal untuk pelaksanaan',
                    'nada' => 'sukses',
                ],
            ];
            $contoh['kondisi'] = $this->hitungKondisiAktual($totalAset);
        }

        return Inertia::render('Dashboard/Operator', [
            'judul' => 'Dashboard operator aset',
            'deskripsi' => $this->sapaan($request->user()).' Berikut pekerjaan eksekusi inventaris yang perlu ditindaklanjuti.',
            ...$contoh,
        ]);
    }

    public function kasiAset(Request $request): Response
    {
        $totalAset = Aset::query()->count();
        $menungguMonitoring = PenerimaanAset::query()->where('status_monitoring_kasi', 'menunggu')->count();
        $terverifikasiMonitoring = PenerimaanAset::query()->where('status_monitoring_kasi', 'terverifikasi')->count();
        $menungguDisposisi = Pengajuan::query()->where('status', 'diteruskan_kasi')->count();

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
                ],
                [
                    'label' => 'Penerimaan terverifikasi',
                    'nilai' => (string) $terverifikasiMonitoring,
                    'keterangan' => 'Telah dimonitor Kasi Aset',
                    'nada' => 'sukses',
                ],
                [
                    'label' => 'Menunggu disposisi',
                    'nilai' => (string) $menungguDisposisi,
                    'keterangan' => 'Diteruskan oleh Kepala Kantor',
                    'nada' => 'info',
                ],
                [
                    'label' => 'Total aset fakultas',
                    'nilai' => number_format($totalAset, 0, ',', '.'),
                    'keterangan' => 'Tercatat pada master inventaris',
                    'nada' => 'sukses',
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

        $contoh = DataContohDashboard::pimpinan();
        $totalAset = Aset::query()->count();

        if ($totalAset > 0) {
            $jumlahRuangan = max(1, Ruangan::query()->count());
            $totalPerolehan = (float) Aset::query()->sum('harga_perolehan');
            $nilaiFormatted = $totalPerolehan >= 1_000_000_000
                ? 'Rp'.number_format($totalPerolehan / 1_000_000_000, 2, ',', '.').' M'
                : 'Rp'.number_format($totalPerolehan / 1_000_000, 2, ',', '.').' Jt';

            $menungguPimpinan = Pengajuan::query()->whereIn('status', $statusTarget)->count();
            $baikCount = Aset::query()->where('kondisi', 'baik')->count();
            $persenBaik = round(($baikCount / $totalAset) * 100);

            $contoh['kpi'] = [
                [
                    'label' => 'Total aset tercatat',
                    'nilai' => number_format($totalAset, 0, ',', '.'),
                    'keterangan' => "Tersebar di {$jumlahRuangan} ruangan",
                    'nada' => 'sukses',
                ],
                [
                    'label' => 'Nilai perolehan',
                    'nilai' => $nilaiFormatted,
                    'keterangan' => 'Per '.now()->locale('id')->translatedFormat('j F Y'),
                    'nada' => 'sukses',
                ],
                [
                    'label' => $isWadek2 ? 'Perlu verifikasi Wadek II' : 'Perlu persetujuan Dekan',
                    'nilai' => (string) $menungguPimpinan,
                    'keterangan' => $isWadek2 ? 'Dari keputusan Dekan' : 'Pengajuan Ketua Departemen',
                    'nada' => 'peringatan',
                ],
                [
                    'label' => 'Kondisi baik',
                    'nilai' => "{$persenBaik}%",
                    'keterangan' => "{$baikCount} aset siap digunakan",
                    'nada' => 'sukses',
                ],
            ];
            $contoh['kondisi'] = $this->hitungKondisiAktual($totalAset);
        }

        $pengajuanMenunggu = Pengajuan::query()
            ->with('pemohon:id_pengguna,nama_lengkap')
            ->whereIn('status', $statusTarget)
            ->latest('tanggal_pengajuan')
            ->take(5)
            ->get();

        if ($pengajuanMenunggu->isNotEmpty()) {
            $contoh['persetujuan'] = $pengajuanMenunggu->map(fn (Pengajuan $p) => [
                'nomor' => $p->nomor_pengajuan,
                'jenis' => PengajuanController::getJenisLabel($p->jenis_pengajuan).' • '.($p->keterangan ?: 'Pengajuan unit'),
                'pemohon' => $p->pemohon?->nama_lengkap ?? '-',
                'tanggal' => $p->tanggal_pengajuan?->locale('id')->translatedFormat('j M Y') ?? '-',
                'status' => $isWadek2 ? 'Menunggu verifikasi Wadek II' : 'Menunggu persetujuan Dekan',
                'nada' => 'peringatan',
                'aksi' => 'Tinjau',
                'href' => route('pimpinan.persetujuan.show', $p->id_pengajuan, false),
            ])->all();
        }

        return Inertia::render('Dashboard/Pimpinan', [
            'judul' => $isWadek2 ? 'Dashboard Wakil Dekan II' : 'Dashboard Dekan',
            'deskripsi' => $isWadek2
                ? 'Ringkasan aset fakultas dan verifikasi pengajuan dari Dekan sebelum diteruskan ke Kepala Kantor.'
                : 'Ringkasan aset fakultas dan persetujuan pengajuan dari Ketua Departemen.',
            ...$contoh,
        ]);
    }

    public function kepalaKantor(): Response
    {
        $contoh = DataContohDashboard::kepalaKantor();

        $pengajuanMasuk = Pengajuan::query()
            ->with('pemohon:id_pengguna,nama_lengkap')
            ->whereIn('status', ['disetujui_wadek2', 'ditolak_wadek2', 'diteruskan_kasi'])
            ->latest('tanggal_pengajuan')
            ->take(5)
            ->get();

        if ($pengajuanMasuk->isNotEmpty()) {
            $contoh['pemeriksaan'] = [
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
        }

        return Inertia::render('Dashboard/KepalaKantor', [
            'judul' => 'Dashboard kepala kantor',
            'deskripsi' => 'Konfirmasi hasil verifikasi Dekan & Wakil Dekan II untuk diteruskan ke Kasi Aset atau dikembalikan ke Ketua Departemen.',
            ...$contoh,
        ]);
    }

    public function pemohon(Request $request): Response
    {
        $user = $request->user();
        $data = DataContohDashboard::pemohon();

        $queryUnitDanSaya = function ($q) use ($user) {
            $q->where('id_pemohon', $user->id_pengguna);
            if ($user->id_unit) {
                $q->orWhereHas('pemohon', function ($qp) use ($user) {
                    $qp->where('id_unit', $user->id_unit)
                        ->whereDoesntHave('semuaPeran', fn ($qr) => $qr->where('nama_peran', \App\Support\PeranNama::PEMOHON));
                });
            }
        };

        $pengajuanSaya = Pengajuan::query()
            ->with('pemohon')
            ->where($queryUnitDanSaya)
            ->latest('tanggal_pengajuan')
            ->take(5)
            ->get();

        if ($pengajuanSaya->isNotEmpty()) {
            $totalSaya = Pengajuan::query()->where($queryUnitDanSaya)->count();
            $diprosesSaya = Pengajuan::query()
                ->where($queryUnitDanSaya)
                ->whereNotIn('status', ['draft', 'selesai', 'ditolak'])
                ->count();
            $selesaiSaya = Pengajuan::query()
                ->where($queryUnitDanSaya)
                ->where('status', 'selesai')
                ->count();

            $asetUnitCount = PenempatanAset::query()
                ->whereNull('tanggal_selesai')
                ->whereHas('ruangan', fn ($q) => $q->where('id_unit', $user->id_unit))
                ->count();

            $data['kpi'] = [
                ['label' => 'Aset unit', 'nilai' => (string) $asetUnitCount, 'keterangan' => $user->unit?->nama_unit ?? 'Unit Kerja FTI', 'nada' => 'sukses'],
                ['label' => 'Pengajuan unit', 'nilai' => (string) $totalSaya, 'keterangan' => 'Termasuk tampungan anggota unit', 'nada' => 'sukses'],
                ['label' => 'Sedang diproses', 'nilai' => (string) $diprosesSaya, 'keterangan' => 'Dalam alur persetujuan Fakultas', 'nada' => 'peringatan'],
                ['label' => 'Pengajuan selesai', 'nilai' => (string) $selesaiSaya, 'keterangan' => 'Telah ditindaklanjuti', 'nada' => 'sukses'],
            ];

            $data['pengajuan'] = [
                'total' => $totalSaya,
                'baris' => $pengajuanSaya->map(function (Pengajuan $p) use ($user) {
                    $isTampungan = (int) $p->id_pemohon !== (int) $user->id_pengguna && $p->status === 'draft';
                    $meta = PengajuanController::getStatusMeta($p->status, $p->is_revisi);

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
        }

        $data['banner'] = $user->hasRole('pegawai')
            ? ['nada' => 'info', 'teks' => 'Anda memiliki hak akses Pegawai/Dosen dan Kepala Unit. Menu aset pribadi tersedia di kelompok Pegawai/Dosen; penampungan usulan dan pengajuan resmi unit tersedia melalui peran Kepala Unit.']
            : null;

        return Inertia::render('Dashboard/Pemohon', [
            'judul' => 'Dashboard kepala unit',
            'deskripsi' => $this->sapaan($user).' Tampung usulan anggota unit dan kelola pengajuan aset unit Anda langsung ke Dekan.',
            ...$data,
        ]);
    }

    public function pegawai(Request $request): Response
    {
        $user = $request->user();
        $data = DataContohDashboard::pegawai();

        $penempatanPribadi = PenempatanAset::query()
            ->with(['aset', 'ruangan'])
            ->where('id_pengguna_pj', $user->id_pengguna)
            ->whereNull('tanggal_selesai')
            ->get();

        if ($penempatanPribadi->isNotEmpty()) {
            $totalPribadi = $penempatanPribadi->count();
            $baikPribadi = $penempatanPribadi->filter(fn ($p) => ($p->aset?->kondisi ?? 'baik') === 'baik')->count();
            $nilaiTotal = (float) $penempatanPribadi->sum(fn ($p) => (float) ($p->aset?->harga_perolehan ?? 0));
            $nilaiFormatted = 'Rp'.number_format($nilaiTotal / 1_000_000, 2, ',', '.').' jt';

            $data['kpi'] = [
                ['label' => 'Aset tanggung jawab', 'nilai' => (string) $totalPribadi, 'keterangan' => 'Sesuai penetapan inventaris', 'nada' => 'sukses'],
                ['label' => 'Kondisi baik', 'nilai' => (string) $baikPribadi, 'keterangan' => 'Siap digunakan', 'nada' => 'sukses'],
                ['label' => 'Nilai perolehan', 'nilai' => $nilaiFormatted, 'keterangan' => 'Total aset tanggung jawab', 'nada' => 'sukses'],
                ['label' => 'Konfirmasi terakhir', 'nilai' => now()->locale('id')->translatedFormat('j M'), 'keterangan' => 'Pemeriksaan fisik tahun '.now()->year, 'nada' => 'sukses'],
            ];

            $data['aset'] = [
                'total' => $totalPribadi,
                'baris' => $penempatanPribadi->map(fn (PenempatanAset $p) => [
                    'kode' => $p->aset?->kode_aset ?? '-',
                    'nama' => $p->aset?->nama_barang ?? '-',
                    'lokasi' => $p->ruangan?->nama_ruangan ?? 'Ruang Dosen SI',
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
        }

        $data['banner'] = [
            'nada' => 'info',
            'teks' => 'Hak akses akun: Pegawai/Dosen. Informasi di halaman ini terbatas pada aset yang ditetapkan atas nama '.$user->nama_lengkap.'.',
        ];

        return Inertia::render('Dashboard/Pegawai', [
            'judul' => 'Dashboard pegawai / dosen',
            'deskripsi' => $this->sapaan($user, 'Selamat datang').' Berikut aset yang menjadi tanggung jawab pribadi Anda.',
            ...$data,
        ]);
    }

    public function teknisi(Request $request): Response
    {
        $user = $request->user();
        $data = DataContohDashboard::teknisi();

        $tugasTeknisi = ItemPerbaikan::query()
            ->with(['aset.penempatanAktif.ruangan', 'pengajuan'])
            ->where('id_teknisi', $user->id_pengguna)
            ->get();

        if ($tugasTeknisi->isNotEmpty()) {
            $aktifCount = $tugasTeknisi->whereIn('status_perbaikan', ['menunggu', 'dalam_perbaikan'])->count();
            $selesaiCount = $tugasTeknisi->where('status_perbaikan', 'selesai')->count();

            $data['kpi'][0]['nilai'] = (string) $aktifCount;
            $data['kpi'][2]['nilai'] = (string) $selesaiCount;
        }

        return Inertia::render('Dashboard/Teknisi', [
            'judul' => 'Dashboard teknisi',
            'deskripsi' => $this->sapaan($user).' Pantau pekerjaan perbaikan yang ditugaskan kepada Anda.',
            ...$data,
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
}
