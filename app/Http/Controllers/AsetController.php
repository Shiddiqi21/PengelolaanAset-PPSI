<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreAsetRequest;
use App\Http\Requests\UpdateAsetRequest;
use App\Models\Aset;
use App\Models\Dokumen;
use App\Models\ItemPenghapusan;
use App\Models\KategoriAset;
use App\Models\LogAktivitas;
use App\Models\PenempatanAset;
use App\Models\PenerimaanAset;
use App\Models\Ruangan;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\ExcelXlsxExporter;
use App\Support\AsetGuard;
use App\Support\StatusPekerjaanTeknisi;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AsetController extends Controller
{
    public function index(Request $request): Response
    {
        $filter = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:aktif,dalam_perbaikan,dihapus,dimutasi,disimpan_gudang,dilelang'],
            'kategori' => ['nullable', 'integer'],
            'kondisi' => ['nullable', 'in:baik,kurang_baik,rusak_berat'],
            'lokasi' => ['nullable', 'string', 'regex:/^(\d+|belum_ditempatkan)$/'],
            'pj' => ['nullable', 'string', 'regex:/^(\d+|sudah_ada|belum_ada)$/'],
            'tahun' => ['nullable', 'integer', 'min:1990', 'max:2100'],
        ]);

        $aset = $this->bangunQueryFilter($filter)
            ->with([
                'kategori:id_kategori,kode_kategori,nama_kategori,masa_manfaat_tahun',
                'penempatanAktif.ruangan:id_ruangan,nomor_ruangan,nama_ruangan',
                'penempatanAktif.penanggungJawab:id_pengguna,nama_lengkap',
            ])
            ->orderByDesc('tahun_perolehan')
            ->orderBy('kode_aset')
            ->paginate(6)
            ->withQueryString()
            ->through(fn (Aset $item) => [
                'id_aset' => $item->id_aset,
                'kode_aset' => $item->kode_aset,
                'nama_barang' => $item->nama_barang,
                'merek_tipe' => $item->merek_tipe,
                'nomor_seri' => $item->nomor_seri,
                'kategori' => $item->kategori?->nama_kategori,
                'lokasi' => $item->penempatanAktif?->ruangan?->nama_ruangan
                    ?? $item->penempatanAktif?->ruangan?->nomor_ruangan
                    ?? 'Belum ditempatkan',
                'penanggung_jawab' => $item->penempatanAktif?->penanggungJawab?->nama_lengkap,
                'kondisi' => $item->kondisi,
                'kondisi_label' => self::labelKondisi($item->kondisi),
                'kondisi_nada' => self::nadaKondisi($item->kondisi),
                'status_aset' => $item->status_aset,
                'status_label' => self::labelStatus($item->status_aset),
                'harga_perolehan' => (float) ($item->harga_perolehan ?? 0),
                'harga_perolehan_label' => self::formatRupiah((float) ($item->harga_perolehan ?? 0)),
                'tahun_perolehan' => $item->tahun_perolehan,
            ]);

        return Inertia::render('Aset/Index', [
            'kpi' => $this->ringkasanKpi(),
            'aset' => $aset,
            'filter' => [
                'q' => $filter['q'] ?? '',
                'status' => $filter['status'] ?? '',
                'kategori' => isset($filter['kategori']) ? (string) $filter['kategori'] : '',
                'kondisi' => $filter['kondisi'] ?? '',
                'lokasi' => isset($filter['lokasi']) ? (string) $filter['lokasi'] : '',
                'pj' => isset($filter['pj']) ? (string) $filter['pj'] : '',
                'tahun' => isset($filter['tahun']) ? (string) $filter['tahun'] : '',
            ],
            'opsiTahun' => Aset::query()
                ->whereNotNull('tahun_perolehan')
                ->distinct()
                ->orderByDesc('tahun_perolehan')
                ->pluck('tahun_perolehan')
                ->map(fn ($t) => (int) $t)
                ->values(),
            'opsiKategori' => KategoriAset::query()
                ->withCount(['aset', 'itemPengadaan'])
                ->orderBy('kode_kategori')
                ->get(['id_kategori', 'kode_kategori', 'nama_kategori', 'masa_manfaat_tahun']),
            'opsiLokasi' => Ruangan::query()
                ->orderBy('nama_ruangan')
                ->get(['id_ruangan', 'nomor_ruangan', 'nama_ruangan']),
            'opsiPj' => User::query()
                ->where('is_aktif', true)
                ->orderBy('nama_lengkap')
                ->get(['id_pengguna', 'nama_lengkap']),
        ]);
    }

    public function asetUnit(Request $request): Response
    {
        $filter = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'kategori' => ['nullable', 'integer'],
            'kondisi' => ['nullable', 'in:baik,kurang_baik,rusak_berat'],
            'lokasi' => ['nullable', 'string', 'regex:/^(\d+|belum_ditempatkan)$/'],
            'pj' => ['nullable', 'string', 'regex:/^(\d+|sudah_ada|belum_ada)$/'],
            'tahun' => ['nullable', 'integer', 'min:1990', 'max:2100'],
        ]);

        $user = $request->user();
        $queryBasis = $this->bangunQueryAsetUnit($user);

        $totalUnit = (clone $queryBasis)->count();
        $totalBaik = (clone $queryBasis)->where('kondisi', 'baik')->count();
        $totalRusakRingan = (clone $queryBasis)->where('kondisi', 'kurang_baik')->count();
        $totalRusakBerat = (clone $queryBasis)->where('kondisi', 'rusak_berat')->count();

        $namaUnit = $user?->unit?->nama_unit ?? 'Program Studi Sistem Informasi';
        $namaUnitRingkas = preg_replace('/^(Departemen|Program Studi|Fakultas)\s+/i', '', $namaUnit) ?: $namaUnit;

        $kpi = [
            [
                'label' => 'Total aset unit',
                'nilai' => number_format($totalUnit, 0, ',', '.'),
                'keterangan' => $namaUnitRingkas,
                'nada' => 'sukses',
                'href' => route('pemohon.aset-unit', absolute: false),
            ],
            [
                'label' => 'Baik',
                'nilai' => number_format($totalBaik, 0, ',', '.'),
                'keterangan' => 'Siap digunakan',
                'nada' => 'sukses',
                'href' => route('pemohon.aset-unit', ['kondisi' => 'baik'], false),
            ],
            [
                'label' => 'Rusak ringan',
                'nilai' => number_format($totalRusakRingan, 0, ',', '.'),
                'keterangan' => 'Perlu perawatan / perbaikan',
                'nada' => 'peringatan',
                'href' => route('pemohon.aset-unit', ['kondisi' => 'kurang_baik'], false),
            ],
            [
                'label' => 'Rusak berat',
                'nilai' => number_format($totalRusakBerat, 0, ',', '.'),
                'keterangan' => 'Evaluasi kelayakan penggunaan',
                'nada' => 'peringatan',
                'href' => route('pemohon.aset-unit', ['kondisi' => 'rusak_berat'], false),
            ],
        ];

        $aset = (clone $queryBasis)
            ->when($filter['q'] ?? null, function (Builder $query, string $kata) {
                $query->where(function (Builder $where) use ($kata) {
                    $where->where('kode_aset', 'like', "%{$kata}%")
                        ->orWhere('nama_barang', 'like', "%{$kata}%")
                        ->orWhere('merek_tipe', 'like', "%{$kata}%")
                        ->orWhere('nomor_seri', 'like', "%{$kata}%");
                });
            })
            ->when($filter['kategori'] ?? null, fn (Builder $query, $kategori) => $query->where('id_kategori', (int) $kategori))
            ->when($filter['kondisi'] ?? null, fn (Builder $query, string $kondisi) => $query->where('kondisi', $kondisi))
            ->when($filter['tahun'] ?? null, fn (Builder $query, $tahun) => $query->where('tahun_perolehan', (int) $tahun))
            ->when($filter['lokasi'] ?? null, function (Builder $query, $lokasi) {
                $query->whereHas('penempatanAktif', fn (Builder $q) => $q->where('id_ruangan', (int) $lokasi));
            })
            ->with([
                'kategori:id_kategori,kode_kategori,nama_kategori',
                'penempatanAktif.ruangan:id_ruangan,nomor_ruangan,nama_ruangan',
            ])
            ->orderByDesc('tahun_perolehan')
            ->orderBy('kode_aset')
            ->paginate(6)
            ->withQueryString()
            ->through(fn (Aset $item) => [
                'id_aset' => $item->id_aset,
                'kode_aset' => $item->kode_aset,
                'nama_barang' => $item->nama_barang,
                'lokasi' => $item->penempatanAktif?->ruangan?->nama_ruangan
                    ?? $item->penempatanAktif?->ruangan?->nomor_ruangan
                    ?? 'Belum ditempatkan',
                'kondisi' => $item->kondisi,
                'kondisi_label' => self::labelKondisi($item->kondisi),
                'kondisi_nada' => self::nadaKondisi($item->kondisi),
                'harga_perolehan_label' => self::formatRupiah((float) ($item->harga_perolehan ?? 0)),
            ]);

        $opsiLokasi = Ruangan::query()
            ->when($user?->id_unit, function (Builder $q, int $idUnit) use ($user) {
                $q->where(function (Builder $sub) use ($idUnit, $user) {
                    $sub->where('id_unit', $idUnit)
                        ->orWhere('nomor_ruangan', 'MOV-01')
                        ->orWhere('nama_ruangan', 'like', '%Aset Bergerak%')
                        ->orWhereHas('penempatanAktif', fn (Builder $p) => $p->where('id_pengguna_pj', $user->id_pengguna));
                });
            })
            ->orderBy('nama_ruangan')
            ->get(['id_ruangan', 'nomor_ruangan', 'nama_ruangan']);

        if ($opsiLokasi->isEmpty()) {
            $opsiLokasi = Ruangan::query()->orderBy('nama_ruangan')->get(['id_ruangan', 'nomor_ruangan', 'nama_ruangan']);
        }

        return Inertia::render('Pemohon/AsetUnit/Index', [
            'unitInfo' => [
                'nama_unit' => $namaUnit,
                'nama_ringkas' => $namaUnitRingkas,
            ],
            'kpi' => $kpi,
            'aset' => $aset,
            'filter' => [
                'q' => $filter['q'] ?? '',
                'kategori' => isset($filter['kategori']) ? (string) $filter['kategori'] : '',
                'kondisi' => $filter['kondisi'] ?? '',
                'lokasi' => isset($filter['lokasi']) ? (string) $filter['lokasi'] : '',
            ],
            'opsiKategori' => KategoriAset::query()
                ->withCount(['aset', 'itemPengadaan'])
                ->orderBy('kode_kategori')
                ->get(['id_kategori', 'kode_kategori', 'nama_kategori', 'masa_manfaat_tahun']),
            'opsiLokasi' => $opsiLokasi,
        ]);
    }

    public function showAsetUnit(Request $request, Aset $aset): Response
    {
        return Inertia::render('Aset/Show', [
            'aset' => $this->bangunDataDetailAset($aset),
            'modePemohon' => true,
        ]);
    }

    public function riwayatPerpindahan(Request $request): Response
    {
        $filter = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:aktif,selesai'],
        ]);

        $user = $request->user()?->loadMissing('unit');
        $namaUnit = $user?->unit?->nama_unit ?? 'Fakultas Teknologi Informasi';
        $namaUnitRingkas = preg_replace('/^(Departemen|Program Studi|Fakultas)\s+/i', '', $namaUnit) ?: $namaUnit;

        $queryBasis = PenempatanAset::query()
            ->with([
                'aset.kategori:id_kategori,kode_kategori,nama_kategori',
                'ruangan.gedung:id_gedung,nama_gedung',
                'penanggungJawab:id_pengguna,nama_lengkap',
                'itemMutasi.pengajuan:id_pengajuan,id_pemohon,nomor_pengajuan',
            ]);

        if (! empty($user?->id_unit)) {
            $queryBasis->where(function (Builder $q) use ($user) {
                $q->whereHas('ruangan', fn (Builder $qr) => $qr->where('id_unit', $user->id_unit))
                    ->orWhere('id_pengguna_pj', $user->id_pengguna)
                    ->orWhereHas('itemMutasi.pengajuan', fn (Builder $qp) => $qp->where('id_pemohon', $user->id_pengguna));
            });
        }

        $totalPencatatan = (clone $queryBasis)->count();
        $penempatanAktif = (clone $queryBasis)->whereNull('tanggal_selesai')->count();
        $selesaiBerpindah = (clone $queryBasis)->whereNotNull('tanggal_selesai')->count();
        $dariMutasiResmi = (clone $queryBasis)->whereNotNull('id_item_mutasi')->count();

        $kpi = [
            [
                'label' => 'Total pencatatan',
                'nilai' => number_format($totalPencatatan, 0, ',', '.'),
                'keterangan' => $namaUnitRingkas,
                'nada' => 'sukses',
            ],
            [
                'label' => 'Penempatan aktif',
                'nilai' => number_format($penempatanAktif, 0, ',', '.'),
                'keterangan' => 'Lokasi aset saat ini',
                'nada' => 'sukses',
            ],
            [
                'label' => 'Selesai / berpindah',
                'nilai' => number_format($selesaiBerpindah, 0, ',', '.'),
                'keterangan' => 'Riwayat lokasi sebelumnya',
                'nada' => 'netral',
            ],
            [
                'label' => 'Dari mutasi resmi',
                'nilai' => number_format($dariMutasiResmi, 0, ',', '.'),
                'keterangan' => 'Terkait pengajuan mutasi',
                'nada' => 'peringatan',
            ],
        ];

        $riwayat = (clone $queryBasis)
            ->when($filter['q'] ?? null, function (Builder $query, string $kata) {
                $query->where(function (Builder $where) use ($kata) {
                    $where->whereHas('aset', function (Builder $qa) use ($kata) {
                        $qa->where('kode_aset', 'like', "%{$kata}%")
                            ->orWhere('nama_barang', 'like', "%{$kata}%");
                    })
                        ->orWhereHas('ruangan', function (Builder $qr) use ($kata) {
                            $qr->where('nama_ruangan', 'like', "%{$kata}%")
                                ->orWhere('nomor_ruangan', 'like', "%{$kata}%");
                        })
                        ->orWhereHas('penanggungJawab', fn (Builder $qp) => $qp->where('nama_lengkap', 'like', "%{$kata}%"))
                        ->orWhereHas('itemMutasi.pengajuan', fn (Builder $qm) => $qm->where('nomor_pengajuan', 'like', "%{$kata}%"));
                });
            })
            ->when($filter['status'] ?? null, function (Builder $query, string $status) {
                if ($status === 'aktif') {
                    $query->whereNull('tanggal_selesai');
                } elseif ($status === 'selesai') {
                    $query->whereNotNull('tanggal_selesai');
                }
            })
            ->orderByDesc('tanggal_mulai')
            ->orderByDesc('id_penempatan')
            ->paginate(10)
            ->withQueryString()
            ->through(function (PenempatanAset $p) {
                $ruangan = $p->ruangan;
                $namaRuangan = $ruangan
                    ? trim(($ruangan->gedung?->nama_gedung ? $ruangan->gedung->nama_gedung.' - ' : '').($ruangan->nama_ruangan ?: "R. {$ruangan->nomor_ruangan}"))
                    : 'Belum ditempatkan';

                return [
                    'id_penempatan' => $p->id_penempatan,
                    'id_aset' => $p->id_aset,
                    'kode_aset' => $p->aset?->kode_aset ?? '-',
                    'nama_barang' => $p->aset?->nama_barang ?? 'Aset tidak ditemukan',
                    'kategori' => $p->aset?->kategori?->nama_kategori ?? '-',
                    'ruangan' => $namaRuangan,
                    'penanggung_jawab' => $p->penanggungJawab?->nama_lengkap ?? 'Belum ditentukan',
                    'tanggal_mulai_label' => $p->tanggal_mulai?->locale('id')->translatedFormat('j M Y') ?? '-',
                    'tanggal_selesai_label' => $p->tanggal_selesai?->locale('id')->translatedFormat('j M Y') ?? 'Sekarang',
                    'aktif' => $p->tanggal_selesai === null,
                    'nomor_mutasi' => $p->itemMutasi?->pengajuan?->nomor_pengajuan,
                    'id_pengajuan_mutasi' => $p->itemMutasi?->id_pengajuan,
                    'keterangan' => $p->keterangan ?: '-',
                ];
            });

        return Inertia::render('Pemohon/RiwayatPerpindahan/Index', [
            'unitInfo' => [
                'nama_unit' => $namaUnit,
                'nama_ringkas' => $namaUnitRingkas,
            ],
            'kpi' => $kpi,
            'riwayat' => $riwayat,
            'filter' => [
                'q' => $filter['q'] ?? '',
                'status' => $filter['status'] ?? '',
            ],
        ]);
    }

    public function asetPribadi(Request $request): Response
    {
        $filter = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'kategori' => ['nullable', 'integer'],
            'kondisi' => ['nullable', 'in:baik,kurang_baik,rusak_berat'],
            'tab' => ['nullable', 'in:aktif,riwayat'],
        ]);

        $user = $request->user();
        $idUser = $user->id_pengguna;
        $tab = $filter['tab'] ?? 'aktif';

        $basis = Aset::query()
            ->where('status_aset', '!=', 'dihapus')
            ->whereHas('penempatanAktif', fn (Builder $q) => $q->where('id_pengguna_pj', $idUser));

        $jumlahAktif = (clone $basis)->count();

        $aset = (clone $basis)
            ->when($filter['q'] ?? null, function (Builder $query, string $kata) {
                $query->where(function (Builder $where) use ($kata) {
                    $where->where('kode_aset', 'like', "%{$kata}%")
                        ->orWhere('nama_barang', 'like', "%{$kata}%")
                        ->orWhere('merek_tipe', 'like', "%{$kata}%");
                });
            })
            ->when($filter['kategori'] ?? null, fn (Builder $query, $kategori) => $query->where('id_kategori', (int) $kategori))
            ->when($filter['kondisi'] ?? null, fn (Builder $query, string $kondisi) => $query->where('kondisi', $kondisi))
            ->when($filter['tahun'] ?? null, fn (Builder $query, $tahun) => $query->where('tahun_perolehan', (int) $tahun))
            ->with([
                'kategori:id_kategori,kode_kategori,nama_kategori',
                'penempatanAktif.ruangan:id_ruangan,nomor_ruangan,nama_ruangan',
            ])
            ->orderBy('kode_aset')
            ->paginate(5)
            ->withQueryString()
            ->through(fn (Aset $item) => [
                'id_aset' => $item->id_aset,
                'kode_aset' => $item->kode_aset,
                'nama_barang' => $item->nama_barang,
                'tanggal_penetapan' => $item->penempatanAktif?->tanggal_mulai?->locale('id')->translatedFormat('j M Y') ?? '-',
                'kondisi_label' => self::labelKondisi($item->kondisi),
                'kondisi_nada' => self::nadaKondisi($item->kondisi),
                'harga_perolehan_label' => self::formatRupiah((float) ($item->harga_perolehan ?? 0)),
            ]);

        $riwayat = PenempatanAset::query()
            ->where('id_pengguna_pj', $idUser)
            ->with(['aset:id_aset,kode_aset,nama_barang', 'ruangan:id_ruangan,nomor_ruangan,nama_ruangan'])
            ->orderByDesc('tanggal_mulai')
            ->limit(50)
            ->get()
            ->map(fn (PenempatanAset $p) => [
                'id_penempatan' => $p->id_penempatan,
                'id_aset' => $p->id_aset,
                'kode_aset' => $p->aset?->kode_aset ?? '-',
                'nama_barang' => $p->aset?->nama_barang ?? '-',
                'ruangan' => $p->ruangan?->nama_ruangan ?? $p->ruangan?->nomor_ruangan ?? '-',
                'tanggal_mulai' => $p->tanggal_mulai?->locale('id')->translatedFormat('j M Y'),
                'tanggal_selesai' => $p->tanggal_selesai?->locale('id')->translatedFormat('j M Y'),
                'aktif' => $p->tanggal_selesai === null,
            ])
            ->values();

        $idAsetSaya = (clone $basis)->pluck('id_aset');

        $penempatanSaya = PenempatanAset::query()
            ->whereNull('tanggal_selesai')
            ->where('id_pengguna_pj', $idUser)
            ->with('ruangan:id_ruangan,nomor_ruangan,nama_ruangan')
            ->get();

        $daftarRuanganUnik = $penempatanSaya
            ->filter(fn (PenempatanAset $p) => $p->ruangan !== null)
            ->unique('id_ruangan')
            ->map(function (PenempatanAset $p) {
                $r = $p->ruangan;
                $kode = $r->nomor_ruangan ? 'FTI-'.$r->nomor_ruangan : '';

                return trim($kode.' • '.($r->nama_ruangan ?? ''), ' •');
            })
            ->values();

        $namaUnit = $user->unit?->nama_unit ?? '-';
        $unitRingkas = preg_replace('/^(Departemen|Program Studi|Fakultas)\s+/i', '', $namaUnit) ?: $namaUnit;

        $dokumen = Dokumen::query()
            ->whereIn('id_aset', $idAsetSaya)
            ->where('jenis_dokumen', 'bast')
            ->orderByDesc('tanggal_unggah')
            ->get()
            ->map(fn (Dokumen $d) => $this->formatSatuDokumen($d))
            ->values();

        return Inertia::render('Pegawai/Aset/Index', [
            'pj' => [
                'nama' => $user->nama_lengkap,
                'unit' => $unitRingkas,
                'unit_lengkap' => $namaUnit,
                'lokasi' => $daftarRuanganUnik->isNotEmpty()
                    ? $daftarRuanganUnik->implode(', ')
                    : 'Belum ditentukan',
                'lokasi_list' => $daftarRuanganUnik->all(),
                'dasar' => $jumlahAktif > 0
                    ? 'Berita acara serah terima dan penetapan inventaris'
                    : 'Belum ada penetapan inventaris',
            ],
            'jumlahAktif' => $jumlahAktif,
            'aset' => $aset,
            'riwayat' => $riwayat,
            'dokumen' => $dokumen,
            'tab' => $tab,
            'filter' => [
                'q' => $filter['q'] ?? '',
                'kategori' => isset($filter['kategori']) ? (string) $filter['kategori'] : '',
                'kondisi' => $filter['kondisi'] ?? '',
            ],
            'opsiKategori' => KategoriAset::query()
                ->withCount(['aset', 'itemPengadaan'])
                ->orderBy('kode_kategori')
                ->get(['id_kategori', 'kode_kategori', 'nama_kategori', 'masa_manfaat_tahun']),
        ]);
    }

    public function showAsetPribadi(Request $request, Aset $aset): Response
    {
        $user = $request->user();
        $aset->load('penempatanAktif');

        abort_unless(
            $aset->penempatanAktif && (int) $aset->penempatanAktif->id_pengguna_pj === (int) $user->id_pengguna,
            403,
            'Aset ini bukan dalam tanggung jawab Anda.'
        );

        $data = $this->bangunDataDetailAset($aset);
        $meta = $aset->metaPerolehan();

        $logTerakhir = LogAktivitas::query()
            ->where('nama_tabel', 'aset')
            ->where('id_data', $aset->id_aset)
            ->orderByDesc('waktu')
            ->first();

        $tanggalKondisi = ($logTerakhir?->waktu ?? $aset->penempatanAktif->tanggal_mulai)
            ?->locale('id')->translatedFormat('j F Y');

        $data['spesifikasi'] = $meta['catatan'] !== '' ? $meta['catatan'] : '-';
        $data['kondisi_terakhir'] = self::labelKondisi($aset->kondisi).' • '.$tanggalKondisi;
        $data['kode_lokasi'] = $data['lokasi_lengkap'];
        $data['riwayat_pencatatan'] = $this->bangunRiwayatPencatatan($aset);

        return Inertia::render('Pegawai/Aset/Show', [
            'aset' => $data,
            'pegawai' => ['nama' => $user->nama_lengkap],
        ]);
    }

    /**
     * Riwayat pencatatan aset: perolehan, serah terima (penempatan), dan pembaruan inventaris.
     *
     * @return list<array{id: string, tanggal: string, kegiatan: string, dokumen: string, pelaksana: string}>
     */
    private function bangunRiwayatPencatatan(Aset $aset): array
    {
        $aset->loadMissing(['penempatan.penanggungJawab', 'dokumen']);
        $meta = $aset->metaPerolehan();

        $namaOperator = User::query()
            ->whereHas('peran', fn (Builder $q) => $q->where('nama_peran', \App\Support\PeranNama::OPERATOR))
            ->value('nama_lengkap') ?? 'Operator Aset Fakultas';

        $bast = $aset->dokumen->firstWhere('jenis_dokumen', 'bast');
        $namaBast = $bast ? pathinfo($bast->nama_file, PATHINFO_FILENAME) : '-';

        $baris = [];

        $logs = LogAktivitas::query()
            ->where('nama_tabel', 'aset')
            ->where('id_data', $aset->id_aset)
            ->whereIn('aksi', ['perolehan_aset', 'perbarui_inventaris'])
            ->orderByDesc('waktu')
            ->get();

        $adaPerolehan = false;

        foreach ($logs as $log) {
            $decoded = json_decode((string) $log->detail, true);
            if (! is_array($decoded)) {
                continue;
            }

            if ($log->aksi === 'perolehan_aset') {
                $adaPerolehan = true;
            }

            $baris[] = [
                'id' => 'log-'.$log->id_log,
                'ts' => $log->waktu?->timestamp ?? 0,
                'tanggal' => $log->waktu?->locale('id')->translatedFormat('j M Y') ?? '-',
                'kegiatan' => (string) ($decoded['kegiatan'] ?? $decoded['judul'] ?? 'Pembaruan data aset'),
                'dokumen' => (string) ($decoded['referensi'] ?? '-'),
                'pelaksana' => (string) ($decoded['pelaksana'] ?? $namaOperator),
            ];
        }

        foreach ($aset->penempatan as $p) {
            $baris[] = [
                'id' => 'pnp-'.$p->id_penempatan,
                'ts' => $p->tanggal_mulai?->timestamp ?? 0,
                'tanggal' => $p->tanggal_mulai?->locale('id')->translatedFormat('j M Y') ?? '-',
                'kegiatan' => 'Serah terima kepada '.($p->penanggungJawab?->nama_lengkap ?? '-'),
                'dokumen' => $namaBast,
                'pelaksana' => $namaOperator,
            ];
        }

        if (! $adaPerolehan) {
            $tahun = (int) ($aset->tahun_perolehan ?: now()->year);
            $baris[] = [
                'id' => 'prl-'.$aset->id_aset,
                'ts' => \Carbon\Carbon::create($tahun, 1, 1)->timestamp,
                'tanggal' => $meta['tanggal_perolehan'],
                'kegiatan' => 'Pencatatan perolehan aset',
                'dokumen' => $meta['nomor_dokumen_sumber'],
                'pelaksana' => $namaOperator,
            ];
        }

        usort($baris, fn (array $a, array $b) => $b['ts'] <=> $a['ts']);

        return array_map(function (array $b) {
            unset($b['ts']);

            return $b;
        }, $baris);
    }

    /**
     * @return array{id_dokumen: int, nama_file: string, ukuran_label: string, jenis_dokumen: string, tanggal_unggah: string|null, url: string|null}
     */
    private function formatSatuDokumen(Dokumen $d): array
    {
        $adaDiDisk = $d->path_file && Storage::disk('public')->exists($d->path_file);
        $ukuranBytes = $adaDiDisk ? Storage::disk('public')->size($d->path_file) : 225280;

        return [
            'id_dokumen' => $d->id_dokumen,
            'nama_file' => $d->nama_file,
            'ukuran_label' => max(1, (int) round($ukuranBytes / 1024)).' KB',
            'jenis_dokumen' => $d->jenis_dokumen,
            'tanggal_unggah' => $d->tanggal_unggah?->locale('id')->translatedFormat('j M Y'),
            'url' => $adaDiDisk ? route('dokumen.unduh', $d->id_dokumen, false) : null,
        ];
    }

    public function create(): Response
    {
        $penerimaanTerbaru = PenerimaanAset::query()
            ->with(['pengajuan:id_pengajuan,nomor_pengajuan', 'vendor:id_vendor,nama_vendor'])
            ->latest('id_penerimaan')
            ->first();

        $opsi = $this->opsiForm();
        $tahunSekarang = now()->year;
        $kodeOtomatisPerKategori = [];
        foreach ($opsi['kategori'] as $kat) {
            $kodeOtomatisPerKategori[(string) $kat->id_kategori] = Aset::buatKodeAset((int) $kat->id_kategori, $tahunSekarang);
        }
        $kategoriPertamaId = $opsi['kategori']->first()?->id_kategori;
        $kodeOtomatis = $kategoriPertamaId
            ? ($kodeOtomatisPerKategori[(string) $kategoriPertamaId] ?? $this->buatKodeOtomatis((int) $kategoriPertamaId, $tahunSekarang))
            : $this->buatKodeOtomatis(null, $tahunSekarang);

        return Inertia::render('Aset/Form', [
            'mode' => 'create',
            'kodeOtomatis' => $kodeOtomatis,
            'kodeOtomatisPerKategori' => $kodeOtomatisPerKategori,
            'tanggalHariIni' => now()->locale('id')->translatedFormat('j F Y'),
            'referensiPenerimaan' => [
                'nomor_penerimaan' => $penerimaanTerbaru?->nomor_nota ?? 'TER-2026-0021',
                'pemasok' => $penerimaanTerbaru?->vendor?->nama_vendor ?? 'CV Minang Teknologi',
                'status_dokumen' => 'Menunggu verifikasi',
                'pengajuan_asal' => $penerimaanTerbaru?->pengajuan?->nomor_pengajuan ?? 'PGD-2026-0080',
            ],
            ...$opsi,
        ]);
    }

    public function store(StoreAsetRequest $request): RedirectResponse
    {
        $tahunPerolehan = (int) ($request->input('tahun_perolehan') ?: now()->year);
        $kodeAset = $request->filled('kode_aset')
            ? trim((string) $request->input('kode_aset'))
            : Aset::buatKodeAset((int) $request->input('id_kategori'), $tahunPerolehan);
        $tanggalPerolehan = trim((string) ($request->input('tanggal_perolehan') ?: now()->locale('id')->translatedFormat('j F Y')));
        $sumberDana = trim((string) ($request->input('sumber_dana') ?: "RKAT FTI {$tahunPerolehan}"));
        $nomorDokSumber = trim((string) ($request->input('nomor_dokumen_sumber') ?: "TER-{$tahunPerolehan}-0021"));

        $spesifikasiJson = json_encode([
            'tanggal_perolehan' => $tanggalPerolehan,
            'sumber_dana' => $sumberDana,
            'nomor_dokumen_sumber' => $nomorDokSumber,
            'catatan' => (string) ($request->input('spesifikasi') ?? ''),
        ], JSON_UNESCAPED_UNICODE);

        $fotoPath = null;
        if ($request->hasFile('foto')) {
            $fotoPath = $request->file('foto')->store('aset', 'public');
        }

        $berkasUnggahan = $request->file('berkas_perolehan');
        if ($berkasUnggahan) {
            $ext = strtolower((string) $berkasUnggahan->getClientOriginalExtension());
            $storedPath = $berkasUnggahan->store('aset', 'public');
            if (! $fotoPath && in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'svg'], true)) {
                $fotoPath = $storedPath;
            }
        } else {
            $storedPath = null;
        }

        $aset = DB::transaction(function () use ($request, $kodeAset, $tahunPerolehan, $spesifikasiJson, $fotoPath, $berkasUnggahan, $storedPath, $nomorDokSumber) {
            $aset = Aset::query()->create([
                'id_kategori' => (int) $request->input('id_kategori'),
                'kode_aset' => $kodeAset,
                'nama_barang' => $request->string('nama_barang')->toString(),
                'merek_tipe' => $request->input('merek_tipe'),
                'nomor_seri' => $request->input('nomor_seri'),
                'spesifikasi' => $spesifikasiJson,
                'foto_path' => $fotoPath,
                'tahun_perolehan' => $tahunPerolehan,
                'harga_perolehan' => $request->input('harga_perolehan'),
                'kondisi' => $request->string('kondisi')->toString(),
                'status_aset' => $request->input('status_aset') ?: 'aktif',
            ]);

            if ($request->filled('id_ruangan') && $request->filled('id_pengguna_pj')) {
                PenempatanAset::query()->create([
                    'id_aset' => $aset->id_aset,
                    'id_ruangan' => (int) $request->input('id_ruangan'),
                    'id_pengguna_pj' => (int) $request->input('id_pengguna_pj'),
                    'id_item_mutasi' => null,
                    'tanggal_mulai' => now(),
                    'tanggal_selesai' => null,
                    'keterangan' => $request->input('keterangan_penempatan') ?: "Penempatan awal ({$nomorDokSumber})",
                ]);
            }

            if ($berkasUnggahan && $storedPath) {
                $ext = strtolower((string) $berkasUnggahan->getClientOriginalExtension());
                $jenisDokumen = $request->input('jenis_dokumen_unggah')
                    ?: (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true) ? 'foto' : 'bast');
                Dokumen::query()->create([
                    'id_pengajuan' => null,
                    'id_aset' => $aset->id_aset,
                    'id_pengunggah' => $request->user()?->id_pengguna ?? User::query()->value('id_pengguna'),
                    'jenis_dokumen' => $jenisDokumen,
                    'nama_file' => $berkasUnggahan->getClientOriginalName(),
                    'path_file' => $storedPath,
                    'tanggal_unggah' => now(),
                ]);
            }

            ActivityLogger::record(
                'perolehan_aset',
                'aset',
                $aset->id_aset,
                json_encode([
                    'judul' => 'Data inventaris dibuat',
                    'ringkasan' => "Pencatatan perolehan aset {$tahunPerolehan}",
                    'kegiatan' => "Pencatatan inventaris baru {$aset->nama_barang}",
                    'referensi' => $nomorDokSumber,
                    'pelaksana' => $request->user()?->nama_lengkap ?? 'Operator Aset Fakultas',
                ], JSON_UNESCAPED_UNICODE)
            );

            return $aset;
        });

        return redirect()
            ->route('aset.show', $aset->id_aset)
            ->with('status', 'Data aset berhasil disimpan.');
    }

    public function show(Aset $aset): Response
    {
        return Inertia::render('Aset/Show', [
            'aset' => $this->bangunDataDetailAset($aset),
            'modePemohon' => false,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function bangunDataDetailAset(Aset $aset): array
    {
        $aset->load([
            'kategori',
            'penempatanAktif.ruangan.gedung',
            'penempatanAktif.ruangan.unit',
            'penempatanAktif.ruangan.subUnit',
            'penempatanAktif.penanggungJawab',
            'penempatan' => fn ($q) => $q->with(['ruangan.gedung', 'penanggungJawab'])->orderByDesc('tanggal_mulai')->orderByDesc('id_penempatan'),
            'perbaikan' => fn ($q) => $q->with(['pengajuan', 'teknisi', 'vendor'])->orderByDesc('id_item_perbaikan'),
            'pemeliharaan' => fn ($q) => $q->with(['pelaksana', 'vendor'])->orderByRaw('COALESCE(tanggal_pelaksanaan, tanggal_jadwal) DESC')->orderByDesc('id_pemeliharaan'),
            'dokumen' => fn ($q) => $q->with('pengunggah')->orderByDesc('tanggal_unggah'),
        ]);

        $meta = $aset->metaPerolehan();
        $penyusutan = $aset->hitungPenyusutan();
        $penempatanAktif = $aset->penempatanAktif;
        $namaKategori = $aset->kategori?->nama_kategori ?? 'Peralatan dan mesin';
        $namaRuangan = $penempatanAktif?->ruangan?->nama_ruangan
            ?? $penempatanAktif?->ruangan?->nomor_ruangan
            ?? 'Belum ditempatkan';
        $nomorRuangan = $penempatanAktif?->ruangan?->nomor_ruangan;
        $kodeRuangan = $nomorRuangan ? "FTI-{$nomorRuangan}" : null;

        $perbaikanAktif = $aset->perbaikan->first();
        $dataPerbaikanBerjalan = null;

        if ($perbaikanAktif) {
            $tanggalPerbaikan = ($perbaikanAktif->tanggal_mulai ?? $perbaikanAktif->pengajuan?->tanggal_pengajuan ?? now())
                ->locale('id')
                ->translatedFormat('j M Y');

            $statusPerbaikanLabel = StatusPekerjaanTeknisi::metaStatus($perbaikanAktif->status_perbaikan)['label'];

            $dataPerbaikanBerjalan = [
                'nomor' => $perbaikanAktif->pengajuan?->nomor_pengajuan ?? 'PRB-2026-0031',
                'teknisi' => $perbaikanAktif->teknisi?->nama_lengkap ?? 'Belum ditugaskan',
                'status' => "{$statusPerbaikanLabel} • {$tanggalPerbaikan}",
                'catatan' => $perbaikanAktif->hasil_pemeriksaan
                    ?: $perbaikanAktif->deskripsi_kerusakan
                    ?: 'Pemeriksaan komponen dan pemeliharaan unit aset.',
            ];
        }

        $dokumenList = $this->formatDokumenAset($aset);
        $riwayatPengelolaan = $this->bangunRiwayatPengelolaan($aset);

        return [
            'id_aset' => $aset->id_aset,
            'kode_aset' => $aset->kode_aset,
            'nup' => $aset->nup(),
            'nama_barang' => $aset->nama_barang,
            'merek_tipe' => $aset->merek_tipe ?: '-',
            'nomor_seri' => $aset->nomor_seri ?: '-',
            'tanggal_perolehan' => $meta['tanggal_perolehan'],
            'sumber_dana' => $meta['sumber_dana'],
            'nomor_dokumen_sumber' => $meta['nomor_dokumen_sumber'],
            'spesifikasi' => $meta['catatan'],
            'foto_url' => self::urlFotoAset($aset),
            'tahun_perolehan' => $aset->tahun_perolehan,
            'harga_perolehan' => (float) ($aset->harga_perolehan ?? 0),
            'harga_perolehan_label' => self::formatRupiah((float) ($aset->harga_perolehan ?? 0)),
            'kondisi' => $aset->kondisi,
            'kondisi_label' => self::labelKondisi($aset->kondisi),
            'kondisi_nada' => self::nadaKondisi($aset->kondisi),
            'status_aset' => $aset->status_aset,
            'status_label' => self::labelStatus($aset->status_aset),
            'status_nada' => self::nadaStatus($aset->status_aset),
            'kategori' => [
                'id_kategori' => $aset->kategori?->id_kategori,
                'kode_kategori' => $aset->kategori?->kode_kategori,
                'nama_kategori' => $namaKategori,
                'masa_manfaat_tahun' => $aset->kategori?->masa_manfaat_tahun ?? 4,
            ],
            'lokasi_ringkas' => $namaRuangan,
            'lokasi_lengkap' => $kodeRuangan ? "{$namaRuangan} • {$kodeRuangan}" : $namaRuangan,
            'penanggung_jawab' => $penempatanAktif?->penanggungJawab?->nama_lengkap ?? '-',
            'penyusutan' => [
                ...$penyusutan,
                'penyusutan_per_tahun_label' => self::formatRupiah($penyusutan['penyusutan_per_tahun']),
                'akumulasi_penyusutan_label' => self::formatRupiah($penyusutan['akumulasi_penyusutan']),
                'nilai_buku_label' => self::formatRupiah($penyusutan['nilai_buku']),
            ],
            'perbaikan_berjalan' => $dataPerbaikanBerjalan,
            'dokumen_aset' => $dokumenList,
            'riwayat_pengelolaan' => $riwayatPengelolaan,
            'riwayat_penempatan' => $aset->penempatan->map(fn (PenempatanAset $p) => [
                'id_penempatan' => $p->id_penempatan,
                'ruangan' => $p->ruangan?->nama_ruangan ?? $p->ruangan?->nomor_ruangan ?? '-',
                'gedung' => $p->ruangan?->gedung?->nama_gedung ?? '-',
                'penanggung_jawab' => $p->penanggungJawab?->nama_lengkap ?? '-',
                'tanggal_mulai' => $p->tanggal_mulai?->locale('id')->translatedFormat('j M Y, H:i'),
                'tanggal_selesai' => $p->tanggal_selesai?->locale('id')->translatedFormat('j M Y, H:i'),
                'aktif' => $p->tanggal_selesai === null,
                'keterangan' => $p->keterangan,
            ])->values(),
            'riwayat_pemeliharaan' => $aset->pemeliharaan->map(function ($m) {
                $metaStatus = StatusPekerjaanTeknisi::metaStatus($m->status);
                $statusLabel = $metaStatus['label'];
                $statusNada = $metaStatus['nada'];

                return [
                    'id' => 'pmh-'.$m->id_pemeliharaan,
                    'id_pemeliharaan' => $m->id_pemeliharaan,
                    'jenis' => $m->jenis_pemeliharaan,
                    'jenis_pemeliharaan' => $m->jenis_pemeliharaan,
                    'pelaksana' => $m->pelaksana?->nama_lengkap ?? '-',
                    'tipe_pelaksana' => $m->id_pelaksana ? 'Teknisi' : '-',
                    'tanggal' => $m->tanggal_pelaksanaan
                        ? \Carbon\Carbon::parse($m->tanggal_pelaksanaan)->locale('id')->translatedFormat('j M Y')
                        : \Carbon\Carbon::parse($m->tanggal_jadwal)->locale('id')->translatedFormat('j M Y'),
                    'tanggal_jadwal' => $m->tanggal_jadwal
                        ? \Carbon\Carbon::parse($m->tanggal_jadwal)->locale('id')->translatedFormat('j M Y')
                        : '-',
                    'tanggal_pelaksanaan' => $m->tanggal_pelaksanaan
                        ? \Carbon\Carbon::parse($m->tanggal_pelaksanaan)->locale('id')->translatedFormat('j M Y')
                        : '-',
                    'status' => $m->status,
                    'status_label' => $statusLabel,
                    'status_nada' => $statusNada,
                    'uraian' => $m->uraian ?? '-',
                    'biaya' => (float) ($m->biaya ?? 0),
                    'biaya_label' => $m->biaya !== null && $m->biaya > 0 ? self::formatRupiah((float) $m->biaya) : '-',
                ];
            })->values(),
        ];
    }

    private function bangunQueryAsetUnit(?User $user): Builder
    {
        $query = Aset::query()->where('status_aset', '!=', 'dihapus');

        if (! $user || ! $user->id_unit) {
            return $query;
        }

        $punyaPenempatanUnit = (clone $query)
            ->whereHas('penempatanAktif', function (Builder $q) use ($user) {
                $q->where('id_pengguna_pj', $user->id_pengguna)
                    ->orWhereHas('ruangan', fn (Builder $r) => $r->where('id_unit', $user->id_unit));
            })
            ->exists();

        if (! $punyaPenempatanUnit) {
            return $query;
        }

        return $query->whereHas('penempatanAktif', function (Builder $q) use ($user) {
            $q->where('id_pengguna_pj', $user->id_pengguna)
                ->orWhereHas('ruangan', fn (Builder $r) => $r->where('id_unit', $user->id_unit));
        });
    }

    public function edit(Request $request, Aset $aset): Response
    {
        $aset->load(['kategori', 'penempatanAktif.ruangan', 'dokumen']);
        $meta = $aset->metaPerolehan();
        $namaRuangan = $aset->penempatanAktif?->ruangan?->nama_ruangan
            ?? $aset->penempatanAktif?->ruangan?->nomor_ruangan
            ?? 'Belum ditempatkan';
        $fokus = (string) $request->query('fokus', '');

        $alasanDefault = match ($fokus) {
            'nomor_seri' => 'Melengkapi nomor seri fisik unit hasil rekonsiliasi inventaris.',
            'dokumen_bast' => 'Mengunggah dokumen BAST perolehan aset hasil rekonsiliasi inventaris.',
            'penempatan' => 'Menetapkan ruangan dan penanggung jawab aktif hasil rekonsiliasi inventaris.',
            'status_aset' => 'Menyesuaikan status operasional aset dengan tiket perbaikan aktif.',
            'kondisi' => 'Memperbarui kondisi fisik aset hasil pemeriksaan rekonsiliasi.',
            default => $aset->kode_aset === 'FTI-2023-0042'
                ? 'Pembaruan kondisi setelah laporan gangguan lampu proyektor, mengacu PRB-2026-0031.'
                : '',
        };

        $opsi = $this->opsiForm();
        $tahunKode = (int) ($aset->tahun_perolehan ?: now()->year);
        $kodeOtomatisPerKategori = [];
        foreach ($opsi['kategori'] as $kat) {
            $kodeOtomatisPerKategori[(string) $kat->id_kategori] = (int) $kat->id_kategori === (int) $aset->id_kategori
                ? $aset->kode_aset
                : Aset::buatKodeAset((int) $kat->id_kategori, $tahunKode);
        }

        return Inertia::render('Aset/Form', [
            'mode' => 'edit',
            'fokus' => $fokus,
            'kodeOtomatisPerKategori' => $kodeOtomatisPerKategori,
            'aset' => [
                'id_aset' => $aset->id_aset,
                'kode_aset' => $aset->kode_aset,
                'id_kategori' => $aset->id_kategori,
                'nama_kategori' => $aset->kategori?->nama_kategori ?? 'Peralatan dan mesin',
                'lokasi_ringkas' => $namaRuangan,
                'nama_barang' => $aset->nama_barang,
                'merek_tipe' => $aset->merek_tipe ?? '',
                'nomor_seri' => $aset->nomor_seri ?? '',
                'tanggal_perolehan' => $meta['tanggal_perolehan'],
                'sumber_dana' => $meta['sumber_dana'],
                'nomor_dokumen_sumber' => $meta['nomor_dokumen_sumber'],
                'spesifikasi' => $meta['catatan'],
                'tahun_perolehan' => $aset->tahun_perolehan ?? '',
                'harga_perolehan' => self::formatRupiah((float) ($aset->harga_perolehan ?? 0)),
                'harga_perolehan_angka' => $aset->harga_perolehan !== null ? (string) (float) $aset->harga_perolehan : '',
                'kondisi' => $aset->kondisi,
                'kondisi_label' => self::labelKondisi($aset->kondisi),
                'kondisi_nada' => self::nadaKondisi($aset->kondisi),
                'status_aset' => $aset->status_aset,
                'foto_url' => self::urlFotoAset($aset),
                'id_ruangan' => $aset->penempatanAktif?->id_ruangan ?? '',
                'id_pengguna_pj' => $aset->penempatanAktif?->id_pengguna_pj ?? '',
                'keterangan_penempatan' => $aset->penempatanAktif?->keterangan ?? '',
                'alasan_default' => $alasanDefault,
                'riwayat_perubahan' => $this->bangunRiwayatPerubahan($aset),
                'dokumen_sumber' => $this->formatDokumenAset($aset),
            ],
            ...$opsi,
        ]);
    }

    public function update(UpdateAsetRequest $request, Aset $aset): RedirectResponse
    {
        $statusBaru = (string) ($request->input('status_aset') ?: $aset->status_aset);
        $alasanAktif = AsetGuard::alasanTransaksiAktif($aset->id_aset, null, true);

        // Cegah bypass persetujuan Penghapusan melalui edit manual Master Aset
        if (
            in_array($statusBaru, ['dihapus', 'dilelang'], true)
            && ! in_array($aset->status_aset, ['dihapus', 'dilelang'], true)
        ) {
            return back()->withErrors([
                'status_aset' => 'Perubahan status aset menjadi Dihapus atau Dilelang wajib melalui alur persetujuan modul Penghapusan / Pengembalian Aset.',
            ])->withInput();
        }

        // Cegah perubahan status atau pemindahan ruangan manual saat aset sedang dalam transaksi aktif
        if ($alasanAktif !== null && ! $request->boolean('dari_rekonsiliasi')) {
            if ($statusBaru !== $aset->status_aset) {
                return back()->withErrors([
                    'status_aset' => "Status aset tidak dapat diubah manual karena aset {$alasanAktif}.",
                ])->withInput();
            }

            if ($request->filled('id_ruangan')) {
                $aktifCek = $aset->penempatanAktif()->first();
                if ($aktifCek && (int) $aktifCek->id_ruangan !== (int) $request->input('id_ruangan')) {
                    return back()->withErrors([
                        'id_ruangan' => "Ruangan aset tidak dapat dipindahkan manual karena aset {$alasanAktif}.",
                    ])->withInput();
                }
            }
        }

        $metaLama = $aset->metaPerolehan();
        $kondisiLama = $aset->kondisi;
        $kondisiBaru = $request->string('kondisi')->toString();

        $tahunPerolehan = (int) ($request->input('tahun_perolehan') ?: $aset->tahun_perolehan ?: now()->year);
        $tanggalPerolehan = trim((string) ($request->input('tanggal_perolehan') ?: $metaLama['tanggal_perolehan']));
        $sumberDana = trim((string) ($request->input('sumber_dana') ?: $metaLama['sumber_dana']));
        $nomorDokSumber = trim((string) ($request->input('nomor_dokumen_sumber') ?: $metaLama['nomor_dokumen_sumber']));

        $spesifikasiJson = json_encode([
            'tanggal_perolehan' => $tanggalPerolehan,
            'sumber_dana' => $sumberDana,
            'nomor_dokumen_sumber' => $nomorDokSumber,
            'catatan' => (string) ($request->input('spesifikasi') ?? $metaLama['catatan']),
        ], JSON_UNESCAPED_UNICODE);

        $idKategoriBaru = (int) $request->input('id_kategori');
        $kategoriBerubah = $idKategoriBaru !== (int) $aset->id_kategori;
        $kodeAsetLama = $aset->kode_aset;
        $kodeAsetBaru = $kategoriBerubah
            ? Aset::buatKodeAset($idKategoriBaru, $tahunPerolehan)
            : ($request->filled('kode_aset') ? trim((string) $request->input('kode_aset')) : $aset->kode_aset);

        $dataUpdate = [
            'kode_aset' => $kodeAsetBaru,
            'id_kategori' => $idKategoriBaru,
            'nama_barang' => $request->string('nama_barang')->toString(),
            'merek_tipe' => $request->input('merek_tipe'),
            'nomor_seri' => $request->input('nomor_seri'),
            'spesifikasi' => $spesifikasiJson,
            'tahun_perolehan' => $tahunPerolehan,
            'harga_perolehan' => $request->filled('harga_perolehan') ? $request->input('harga_perolehan') : $aset->harga_perolehan,
            'kondisi' => $kondisiBaru,
            'status_aset' => $request->input('status_aset') ?: $aset->status_aset,
        ];

        if ($request->hasFile('foto')) {
            $dataUpdate['foto_path'] = $request->file('foto')->store('aset', 'public');
        }

        $berkasUnggahan = $request->file('berkas_perolehan');
        if ($berkasUnggahan) {
            $ext = strtolower((string) $berkasUnggahan->getClientOriginalExtension());
            $storedPath = $berkasUnggahan->store('aset', 'public');
            if (! isset($dataUpdate['foto_path']) && in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'svg'], true)) {
                $dataUpdate['foto_path'] = $storedPath;
            }
        } else {
            $storedPath = null;
        }

        $alasan = trim((string) $request->input('alasan_perubahan'));
        $referensi = $aset->kode_aset;
        if (preg_match('/((?:PRB|PGD|MTS|HPS|TER|BAST)-\d{4}-\d{3,5})/i', $alasan, $cocokRef)) {
            $referensi = strtoupper($cocokRef[1]);
        }

        $namaPelaksana = $request->user()?->nama_lengkap ?? 'Operator Aset Fakultas';
        $judulLog = $kategoriBerubah
            ? 'Kategori & kode aset diperbarui'
            : ($kondisiLama !== $kondisiBaru ? 'Kondisi diperbarui' : 'Data inventaris diperbarui');
        $catatanKode = $kategoriBerubah ? "Kode aset: {$kodeAsetLama} → {$kodeAsetBaru}. " : '';
        $ringkasanLog = $kondisiLama !== $kondisiBaru
            ? $catatanKode.self::labelKondisi($kondisiLama).' → '.self::labelKondisi($kondisiBaru)." • {$namaPelaksana}"
            : "{$catatanKode}{$alasan} • {$namaPelaksana}";

        DB::transaction(function () use ($aset, $dataUpdate, $request, $berkasUnggahan, $storedPath, $judulLog, $ringkasanLog, $alasan, $referensi, $namaPelaksana) {
            $aset->update($dataUpdate);

            if ($berkasUnggahan && $storedPath) {
                $ext = strtolower((string) $berkasUnggahan->getClientOriginalExtension());
                $jenisDokumen = $request->input('jenis_dokumen_unggah')
                    ?: (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true) ? 'foto' : 'bast');
                Dokumen::query()->create([
                    'id_pengajuan' => null,
                    'id_aset' => $aset->id_aset,
                    'id_pengunggah' => $request->user()?->id_pengguna ?? User::query()->value('id_pengguna'),
                    'jenis_dokumen' => $jenisDokumen,
                    'nama_file' => $berkasUnggahan->getClientOriginalName(),
                    'path_file' => $storedPath,
                    'tanggal_unggah' => now(),
                ]);
            }

            if ($request->filled('id_ruangan') && $request->filled('id_pengguna_pj')) {
                $aktif = $aset->penempatanAktif()->first();
                $idRuanganBaru = (int) $request->input('id_ruangan');
                $idPjBaru = (int) $request->input('id_pengguna_pj');
                $keteranganBaru = $request->input('keterangan_penempatan');

                $berubahPenempatan = ! $aktif
                    || (int) $aktif->id_ruangan !== $idRuanganBaru
                    || (int) $aktif->id_pengguna_pj !== $idPjBaru;

                if ($berubahPenempatan) {
                    if ($aktif) {
                        $aktif->update(['tanggal_selesai' => now()]);
                    }

                    PenempatanAset::query()->create([
                        'id_aset' => $aset->id_aset,
                        'id_ruangan' => $idRuanganBaru,
                        'id_pengguna_pj' => $idPjBaru,
                        'id_item_mutasi' => null,
                        'tanggal_mulai' => now(),
                        'tanggal_selesai' => null,
                        'keterangan' => $keteranganBaru ?: $alasan,
                    ]);
                }
            }

            ActivityLogger::record(
                'perbarui_inventaris',
                'aset',
                $aset->id_aset,
                json_encode([
                    'judul' => $judulLog,
                    'ringkasan' => $ringkasanLog,
                    'kegiatan' => $alasan,
                    'referensi' => $referensi,
                    'pelaksana' => $namaPelaksana,
                ], JSON_UNESCAPED_UNICODE)
            );
        });

        if ($request->boolean('dari_rekonsiliasi')) {
            return redirect()
                ->route('laporan.index')
                ->with('status', "Tindak lanjut rekonsiliasi untuk aset {$aset->kode_aset} ({$aset->nama_barang}) berhasil disimpan.");
        }

        return redirect()
            ->route('aset.show', $aset->id_aset)
            ->with('status', 'Data aset berhasil diperbarui.');
    }

    public function destroy(Aset $aset): RedirectResponse
    {
        $alasanAktif = AsetGuard::alasanTransaksiAktif($aset->id_aset, null, true);
        if ($alasanAktif !== null) {
            return redirect()
                ->route('aset.index')
                ->withErrors([
                    'aset' => "Aset {$aset->kode_aset} tidak dapat dihapus karena {$alasanAktif}. Selesaikan atau batalkan proses tersebut terlebih dahulu.",
                ]);
        }

        $punyaRiwayatTransaksi = $aset->perbaikan()->exists()
            || $aset->pemeliharaan()->exists()
            || $aset->mutasi()->exists()
            || $aset->penghapusan()->exists()
            || \App\Models\BeritaAcaraItem::where('id_aset', $aset->id_aset)->exists();

        if ($punyaRiwayatTransaksi) {
            $aset->update(['status_aset' => 'dihapus']);

            $aktif = $aset->penempatanAktif()->first();
            if ($aktif) {
                $aktif->update(['tanggal_selesai' => now()]);
            }

            return redirect()
                ->route('aset.index')
                ->with('status', 'Aset memiliki histori transaksi dan telah ditandai dengan status Dihapus.');
        }

        DB::transaction(function () use ($aset) {
            $aset->penempatan()->delete();
            $aset->dokumen()->delete();
            if ($aset->foto_path) {
                Storage::disk('public')->delete($aset->foto_path);
            }
            $aset->delete();
        });

        return redirect()
            ->route('aset.index')
            ->with('status', 'Data aset berhasil dihapus.');
    }

    public function export(Request $request): StreamedResponse
    {
        $filter = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:aktif,dalam_perbaikan,dihapus,dimutasi,disimpan_gudang,dilelang'],
            'kategori' => ['nullable', 'integer'],
            'kondisi' => ['nullable', 'in:baik,kurang_baik,rusak_berat'],
            'lokasi' => ['nullable', 'string', 'regex:/^(\d+|belum_ditempatkan)$/'],
            'pj' => ['nullable', 'string', 'regex:/^(\d+|sudah_ada|belum_ada)$/'],
            'tahun' => ['nullable', 'integer', 'min:1990', 'max:2100'],
        ]);

        $baris = $this->bangunQueryFilter($filter)
            ->with([
                'kategori:id_kategori,kode_kategori,nama_kategori,masa_manfaat_tahun',
                'penempatanAktif.ruangan:id_ruangan,nomor_ruangan,nama_ruangan',
                'penempatanAktif.penanggungJawab:id_pengguna,nama_lengkap',
            ])
            ->orderBy('kode_aset')
            ->get();

        ActivityLogger::record('ekspor_aset', 'aset', null, 'Ekspor Excel daftar inventaris master aset ('.$baris->count().' baris)');

        if ($request->query('format') === 'csv') {
            $namaBerkas = 'inventaris-aset-fti-'.now()->format('Y-m-d').'.csv';

            return response()->streamDownload(function () use ($baris) {
                $out = fopen('php://output', 'w');
                fwrite($out, "\xEF\xBB\xBF");

                fputcsv($out, [
                    'Kode Aset',
                    'Nama Aset',
                    'Kategori',
                    'Merek / Tipe',
                    'Nomor Seri',
                    'Tahun Perolehan',
                    'Lokasi Ruangan',
                    'Penanggung Jawab',
                    'Kondisi',
                    'Status Aset',
                    'Nilai Perolehan (Rp)',
                    'Nilai Buku Saat Ini (Rp)',
                ]);

                foreach ($baris as $item) {
                    $penyusutan = $item->hitungPenyusutan();

                    fputcsv($out, [
                        $item->kode_aset,
                        $item->nama_barang,
                        $item->kategori?->nama_kategori ?? '-',
                        $item->merek_tipe ?? '-',
                        $item->nomor_seri ?? '-',
                        $item->tahun_perolehan ?? '-',
                        $item->penempatanAktif?->ruangan?->nama_ruangan ?? 'Belum ditempatkan',
                        $item->penempatanAktif?->penanggungJawab?->nama_lengkap ?? '-',
                        self::labelKondisi($item->kondisi),
                        self::labelStatus($item->status_aset),
                        (float) ($item->harga_perolehan ?? 0),
                        $penyusutan['nilai_buku'],
                    ]);
                }

                fclose($out);
            }, $namaBerkas, [
                'Content-Type' => 'text/csv; charset=UTF-8',
            ]);
        }

        $kolom = [
            ['label' => 'No', 'tipe' => 'int', 'width' => 6],
            ['label' => 'Kode Aset', 'tipe' => 'text', 'width' => 18],
            ['label' => 'Nama Aset', 'tipe' => 'text', 'width' => 30],
            ['label' => 'Kategori', 'tipe' => 'text', 'width' => 22],
            ['label' => 'Merek / Tipe', 'tipe' => 'text', 'width' => 22],
            ['label' => 'Nomor Seri', 'tipe' => 'text', 'width' => 18],
            ['label' => 'Tahun Perolehan', 'tipe' => 'int', 'width' => 16],
            ['label' => 'Lokasi Ruangan', 'tipe' => 'text', 'width' => 24],
            ['label' => 'Penanggung Jawab', 'tipe' => 'text', 'width' => 24],
            ['label' => 'Kondisi', 'tipe' => 'text', 'width' => 15],
            ['label' => 'Status Aset', 'tipe' => 'text', 'width' => 16],
            ['label' => 'Nilai Perolehan (Rp)', 'tipe' => 'currency', 'width' => 22, 'sum' => true],
            ['label' => 'Nilai Buku Saat Ini (Rp)', 'tipe' => 'currency', 'width' => 24, 'sum' => true],
        ];

        $dataExcel = [];
        foreach ($baris as $idx => $item) {
            $penyusutan = $item->hitungPenyusutan();

            $dataExcel[] = [
                $idx + 1,
                $item->kode_aset,
                $item->nama_barang,
                $item->kategori?->nama_kategori ?? '-',
                $item->merek_tipe ?? '-',
                $item->nomor_seri ?? '-',
                $item->tahun_perolehan ? (int) $item->tahun_perolehan : '-',
                $item->penempatanAktif?->ruangan?->nama_ruangan ?? 'Belum ditempatkan',
                $item->penempatanAktif?->penanggungJawab?->nama_lengkap ?? '-',
                self::labelKondisi($item->kondisi),
                self::labelStatus($item->status_aset),
                (float) ($item->harga_perolehan ?? 0),
                (float) ($penyusutan['nilai_buku'] ?? 0),
            ];
        }

        $subjudul = sprintf(
            'Diekspor pada %s WIB  |  Total: %d unit aset',
            now()->format('d/m/Y H:i'),
            count($dataExcel)
        );

        return ExcelXlsxExporter::download(
            'DAFTAR INVENTARIS ASET TETAP — FAKULTAS TEKNOLOGI INFORMASI UNAND',
            $subjudul,
            'Inventaris Aset FTI',
            $kolom,
            $dataExcel,
            'inventaris-aset-fti-'.now()->format('Y-m-d').'.xlsx'
        );
    }

    public function import(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'berkas' => ['required', 'file', 'mimes:xlsx,csv,txt', 'max:5120'],
            'mode_duplikat' => ['nullable', 'in:lewati,perbarui'],
        ], [
            'berkas.required' => 'Pilih berkas Excel (.xlsx) atau CSV (.csv) yang akan diimpor.',
            'berkas.mimes' => 'Format berkas harus berupa Excel (.xlsx) atau CSV (.csv).',
            'berkas.max' => 'Ukuran berkas maksimal 5 MB.',
        ]);

        $modeDuplikat = $validated['mode_duplikat'] ?? 'lewati';
        $file = $request->file('berkas');
        $ext = strtolower((string) $file->getClientOriginalExtension());
        $path = $file->getRealPath();

        // 1. Baca semua baris dari berkas (.xlsx atau .csv dengan deteksi pemisah otomatis)
        try {
            if ($ext === 'xlsx') {
                $semuaBaris = ExcelXlsxExporter::readRows($path);
            } else {
                $semuaBaris = $this->bacaBarisCsv($path);
            }
        } catch (\Throwable $e) {
            return back()->withErrors(['berkas' => 'Berkas tidak dapat dibaca: '.$e->getMessage()]);
        }

        if ($semuaBaris === []) {
            return back()->withErrors(['berkas' => 'Berkas kosong — tidak ada data yang dapat diimpor.']);
        }

        // 2. Temukan baris header (mendukung format ekspor .xlsx dengan kop judul maupun CSV standar)
        $indeksHeader = null;
        $petaKolom = null;
        foreach ($semuaBaris as $idx => $baris) {
            $hasilPeta = $this->deteksiPetaKolomImpor($baris);
            if ($hasilPeta !== null) {
                $indeksHeader = $idx;
                $petaKolom = $hasilPeta;
                break;
            }
        }

        // Jika tidak ada baris header, cek apakah baris pertama memiliki minimal 2 kolom (format positional CSV)
        if ($petaKolom === null) {
            $barisPertama = array_values(array_filter($semuaBaris, fn (array $r) => implode('', array_map('trim', $r)) !== ''))[0] ?? [];
            if (count($barisPertama) < 2) {
                return back()->withErrors([
                    'berkas' => 'Format kolom tidak sesuai. Pastikan berkas memiliki minimal kolom "Kode Aset" dan "Nama Aset" (atau gunakan hasil Ekspor Excel / CSV dengan pemisah koma atau titik koma).',
                ]);
            }

            $petaKolom = [
                'kode_aset' => 0,
                'nama_barang' => 1,
                'kategori' => 2,
                'merek_tipe' => 3,
                'nomor_seri' => 4,
                'tahun_perolehan' => 5,
                'harga_perolehan' => 6,
                'kondisi' => 7,
                'status_aset' => 8,
                'nama_lokasi' => 9,
            ];
            $indeksMulai = 0;
        } else {
            $indeksMulai = $indeksHeader + 1;
        }

        $kategoriByKode = KategoriAset::query()->get()->keyBy(fn (KategoriAset $k) => strtoupper(trim($k->kode_kategori)));
        $kategoriByNama = KategoriAset::query()->get()->keyBy(fn (KategoriAset $k) => mb_strtolower(trim($k->nama_kategori)));
        $kategoriDefault = $kategoriByKode->first()?->id_kategori ?? KategoriAset::query()->value('id_kategori');
        $ruanganMap = Ruangan::query()->get()->keyBy(fn (Ruangan $r) => mb_strtolower(trim((string) $r->nama_ruangan)));
        $defaultPj = $request->user()?->id_pengguna ?? User::query()->value('id_pengguna');

        $jumlahBaru = 0;
        $jumlahDiperbarui = 0;
        $jumlahDuplikatDilewati = 0;
        $jumlahTidakValid = 0;
        $contohDuplikat = [];
        $contohError = [];
        $kodeTerlihat = [];

        DB::transaction(function () use (
            $semuaBaris,
            $indeksMulai,
            $petaKolom,
            $modeDuplikat,
            $kategoriByKode,
            $kategoriByNama,
            $kategoriDefault,
            $ruanganMap,
            $defaultPj,
            &$jumlahBaru,
            &$jumlahDiperbarui,
            &$jumlahDuplikatDilewati,
            &$jumlahTidakValid,
            &$contohDuplikat,
            &$contohError,
            &$kodeTerlihat
        ) {
            for ($i = $indeksMulai, $total = count($semuaBaris); $i < $total; $i++) {
                $kolom = $semuaBaris[$i];
                $nomorBaris = $i + 1;

                // Lewati baris kosong sepenuhnya
                $semuaTeks = trim(implode('', array_map(fn ($v) => trim((string) $v), $kolom)));
                if ($semuaTeks === '') {
                    continue;
                }

                // Hentikan bila menemukan baris ringkasan TOTAL (hasil ekspor .xlsx)
                $selAwal = strtoupper(trim((string) ($kolom[0] ?? '')));
                $selKedua = strtoupper(trim((string) ($kolom[1] ?? '')));
                if ($selAwal === 'TOTAL' || $selKedua === 'TOTAL') {
                    continue;
                }

                $ambil = fn (string $kunci): string => isset($petaKolom[$kunci])
                    ? trim((string) ($kolom[$petaKolom[$kunci]] ?? ''))
                    : '';

                $kodeAset = $ambil('kode_aset');
                $namaBarang = $ambil('nama_barang');

                if ($kodeAset === '' || $namaBarang === '') {
                    $jumlahTidakValid++;
                    if (count($contohError) < 3) {
                        $alasan = $kodeAset === '' ? 'Kode Aset kosong' : 'Nama Aset kosong';
                        $contohError[] = "Baris {$nomorBaris} ({$alasan})";
                    }

                    continue;
                }

                $kodeNorm = mb_strtolower($kodeAset);
                $asetAda = Aset::query()->where('kode_aset', $kodeAset)->first();
                $sudahAdaDiBerkas = isset($kodeTerlihat[$kodeNorm]);

                if (($asetAda !== null || $sudahAdaDiBerkas) && $modeDuplikat === 'lewati') {
                    $jumlahDuplikatDilewati++;
                    if (count($contohDuplikat) < 3) {
                        $contohDuplikat[] = $kodeAset;
                    }

                    continue;
                }

                $kodeTerlihat[$kodeNorm] = true;

                // Cocokkan kategori berdasarkan kode ATAU nama kategori (agar hasil ekspor .xlsx langsung cocok)
                $katInput = $ambil('kategori');
                $idKategori = $kategoriByKode->get(strtoupper($katInput))?->id_kategori
                    ?? $kategoriByNama->get(mb_strtolower($katInput))?->id_kategori
                    ?? $kategoriDefault;

                if (! $idKategori) {
                    $jumlahTidakValid++;
                    if (count($contohError) < 3) {
                        $contohError[] = "Baris {$nomorBaris} (kategori tidak tersedia)";
                    }

                    continue;
                }

                $merek = $ambil('merek_tipe');
                $merek = ($merek === '' || $merek === '-') ? null : $merek;

                $nomorSeri = $ambil('nomor_seri');
                $nomorSeri = ($nomorSeri === '' || $nomorSeri === '-') ? null : $nomorSeri;

                $tahunInput = $ambil('tahun_perolehan');
                $tahun = (is_numeric($tahunInput) && (int) $tahunInput >= 1980 && (int) $tahunInput <= 2100)
                    ? (int) $tahunInput
                    : (int) now()->year;

                $hargaBersih = preg_replace('/[^0-9.]/', '', $ambil('harga_perolehan'));
                $harga = is_numeric($hargaBersih) ? (float) $hargaBersih : 0;

                $kondisiInput = mb_strtolower($ambil('kondisi'));
                $kondisi = match ($kondisiInput) {
                    'rusak ringan', 'kurang_baik', 'kurang baik' => 'kurang_baik',
                    'rusak berat', 'rusak_berat' => 'rusak_berat',
                    default => 'baik',
                };

                $statusInput = mb_strtolower($ambil('status_aset'));
                $statusAset = match ($statusInput) {
                    'dalam pemeliharaan', 'dalam_perbaikan', 'dalam perbaikan' => 'dalam_perbaikan',
                    'dihapus' => 'dihapus',
                    'dimutasi' => 'dimutasi',
                    'disimpan_gudang', 'disimpan di gudang' => 'disimpan_gudang',
                    'dilelang' => 'dilelang',
                    default => 'aktif',
                };

                $namaLokasi = mb_strtolower($ambil('nama_lokasi'));

                $dataSimpan = [
                    'id_kategori' => $idKategori,
                    'nama_barang' => $namaBarang,
                    'merek_tipe' => $merek,
                    'nomor_seri' => $nomorSeri,
                    'tahun_perolehan' => $tahun,
                    'harga_perolehan' => $harga,
                    'kondisi' => $kondisi,
                    'status_aset' => $statusAset,
                ];

                if ($asetAda) {
                    $adaTransaksiAktif = AsetGuard::alasanTransaksiAktif($asetAda->id_aset, null, true) !== null;
                    if ($adaTransaksiAktif) {
                        unset($dataSimpan['status_aset']);
                    } elseif (
                        in_array($dataSimpan['status_aset'], ['dihapus', 'dilelang'], true)
                        && ! in_array($asetAda->status_aset, ['dihapus', 'dilelang'], true)
                    ) {
                        $dataSimpan['status_aset'] = $asetAda->status_aset;
                    }
                    $asetAda->update($dataSimpan);
                    $aset = $asetAda;
                    $jumlahDiperbarui++;
                } else {
                    $aset = Aset::query()->create(['kode_aset' => $kodeAset, ...$dataSimpan]);
                    $jumlahBaru++;
                }

                $bolehUbahLokasi = ! $asetAda || AsetGuard::alasanTransaksiAktif($aset->id_aset, null, true) === null;
                if ($bolehUbahLokasi && $namaLokasi !== '' && $namaLokasi !== 'belum ditempatkan' && isset($ruanganMap[$namaLokasi]) && $defaultPj) {
                    $ruangan = $ruanganMap[$namaLokasi];
                    $aktif = $aset->penempatanAktif()->first();

                    if (! $aktif || (int) $aktif->id_ruangan !== (int) $ruangan->id_ruangan) {
                        if ($aktif) {
                            $aktif->update(['tanggal_selesai' => now()]);
                        }

                        PenempatanAset::query()->create([
                            'id_aset' => $aset->id_aset,
                            'id_ruangan' => $ruangan->id_ruangan,
                            'id_pengguna_pj' => $defaultPj,
                            'id_item_mutasi' => null,
                            'tanggal_mulai' => now(),
                            'tanggal_selesai' => null,
                            'keterangan' => 'Impor data inventaris',
                        ]);
                    }
                }
            }
        });

        $totalSukses = $jumlahBaru + $jumlahDiperbarui;

        if ($totalSukses === 0) {
            if ($jumlahDuplikatDilewati > 0) {
                $infoDup = implode(', ', $contohDuplikat);

                return redirect()
                    ->route('aset.index')
                    ->with('warning', "Tidak ada aset baru ditambahkan — {$jumlahDuplikatDilewati} baris dilewati karena kode aset sudah terdaftar ({$infoDup}). Pilih opsi \"Perbarui data lama\" jika ingin menimpa data yang sudah ada.");
            }

            $detailErr = $contohError !== [] ? ' Contoh: '.implode('; ', $contohError).'.' : '';

            return back()->withErrors([
                'berkas' => "Tidak ada baris data valid yang dapat diimpor. Periksa format kolom berkas Anda.{$detailErr}",
            ]);
        }

        ActivityLogger::record(
            'impor_aset',
            'aset',
            null,
            "Impor inventaris ({$ext}): {$jumlahBaru} baru, {$jumlahDiperbarui} diperbarui, {$jumlahDuplikatDilewati} duplikat dilewati, {$jumlahTidakValid} tidak valid"
        );

        $bagianPesan = [];
        if ($jumlahBaru > 0) {
            $bagianPesan[] = "{$jumlahBaru} aset baru ditambahkan";
        }
        if ($jumlahDiperbarui > 0) {
            $bagianPesan[] = "{$jumlahDiperbarui} aset diperbarui";
        }
        if ($jumlahDuplikatDilewati > 0) {
            $bagianPesan[] = "{$jumlahDuplikatDilewati} kode duplikat dilewati (".implode(', ', $contohDuplikat).')';
        }
        if ($jumlahTidakValid > 0) {
            $bagianPesan[] = "{$jumlahTidakValid} baris tidak valid dilewati (".implode('; ', $contohError).')';
        }

        $pesan = 'Impor selesai: '.implode(', ', $bagianPesan).'.';
        $flashKey = ($jumlahDuplikatDilewati > 0 || $jumlahTidakValid > 0) ? 'warning' : 'status';

        return redirect()
            ->route('aset.index')
            ->with($flashKey, $pesan);
    }

    /**
     * Membaca berkas CSV dengan auto-deteksi pemisah (koma, titik koma, atau tab).
     *
     * @return list<list<string>>
     */
    private function bacaBarisCsv(string $path): array
    {
        $handle = fopen($path, 'r');
        if (! $handle) {
            throw new \RuntimeException('Gagal membuka berkas CSV.');
        }

        // Deteksi delimiter dari baris non-kosong pertama
        $barisContoh = '';
        while (($line = fgets($handle)) !== false) {
            $bersih = preg_replace('/^\xEF\xBB\xBF/', '', trim($line));
            if ($bersih !== '') {
                $barisContoh = $bersih;
                break;
            }
        }
        rewind($handle);

        $jumlahKoma = substr_count($barisContoh, ',');
        $jumlahTitikKoma = substr_count($barisContoh, ';');
        $jumlahTab = substr_count($barisContoh, "\t");

        $delimiter = ',';
        if ($jumlahTitikKoma > $jumlahKoma && $jumlahTitikKoma >= $jumlahTab) {
            $delimiter = ';';
        } elseif ($jumlahTab > $jumlahKoma && $jumlahTab > $jumlahTitikKoma) {
            $delimiter = "\t";
        }

        $rows = [];
        $pertama = true;
        while (($kolom = fgetcsv($handle, 4000, $delimiter)) !== false) {
            if ($pertama && isset($kolom[0])) {
                $kolom[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $kolom[0]);
                $pertama = false;
            }
            $rows[] = array_map(fn ($v) => (string) $v, $kolom);
        }
        fclose($handle);

        return $rows;
    }

    /**
     * Mendeteksi apakah sebuah baris adalah header tabel impor inventaris dan memetakan indeks kolomnya.
     *
     * @param  list<string>  $baris
     * @return array<string, int>|null
     */
    private function deteksiPetaKolomImpor(array $baris): ?array
    {
        $peta = [];
        foreach ($baris as $idx => $nilai) {
            $label = mb_strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', $nilai)));
            if ($label === '') {
                continue;
            }

            if (str_contains($label, 'kode_aset') || str_contains($label, 'kode aset')) {
                $peta['kode_aset'] = $idx;
            } elseif (str_contains($label, 'nama_barang') || str_contains($label, 'nama aset') || str_contains($label, 'nama barang')) {
                $peta['nama_barang'] = $idx;
            } elseif (str_contains($label, 'kategori')) {
                $peta['kategori'] = $idx;
            } elseif (str_contains($label, 'merek')) {
                $peta['merek_tipe'] = $idx;
            } elseif (str_contains($label, 'seri')) {
                $peta['nomor_seri'] = $idx;
            } elseif (str_contains($label, 'tahun')) {
                $peta['tahun_perolehan'] = $idx;
            } elseif (str_contains($label, 'harga') || str_contains($label, 'nilai perolehan')) {
                $peta['harga_perolehan'] = $idx;
            } elseif (str_contains($label, 'kondisi')) {
                $peta['kondisi'] = $idx;
            } elseif (str_contains($label, 'status')) {
                $peta['status_aset'] = $idx;
            } elseif (str_contains($label, 'lokasi') || str_contains($label, 'ruangan')) {
                $peta['nama_lokasi'] = $idx;
            }
        }

        if (isset($peta['kode_aset'], $peta['nama_barang'])) {
            return $peta;
        }

        return null;
    }

    /**
     * @return list<array{id_dokumen: int, nama_file: string, ukuran_label: string, jenis_dokumen: string, tanggal_unggah: string|null, url: string|null}>
     */
    private function formatDokumenAset(Aset $aset): array
    {
        $daftar = $aset->dokumen->map(function (Dokumen $d) {
            $adaDiDisk = $d->path_file && Storage::disk('public')->exists($d->path_file);
            $ukuranBytes = $adaDiDisk ? Storage::disk('public')->size($d->path_file) : 225280;
            $ukuranKb = max(1, (int) round($ukuranBytes / 1024));

            return [
                'id_dokumen' => $d->id_dokumen,
                'nama_file' => $d->nama_file,
                'ukuran_label' => "{$ukuranKb} KB",
                'jenis_dokumen' => $d->jenis_dokumen,
                'tanggal_unggah' => $d->tanggal_unggah?->locale('id')->translatedFormat('j M Y'),
                'url' => $adaDiDisk ? route('dokumen.unduh', $d->id_dokumen, false) : null,
            ];
        })->values()->all();

        if ($daftar === []) {
            $tahun = $aset->tahun_perolehan ?: 2024;
            $nup = str_pad($aset->nup(), 4, '0', STR_PAD_LEFT);

            return [
                [
                    'id_dokumen' => 1,
                    'nama_file' => "BAST-{$tahun}-{$nup}.pdf",
                    'ukuran_label' => '320 KB',
                    'jenis_dokumen' => 'bast',
                    'tanggal_unggah' => "12 Sep {$tahun}",
                    'url' => null,
                ],
                [
                    'id_dokumen' => 2,
                    'nama_file' => "Faktur_Perolehan_{$tahun}.pdf",
                    'ukuran_label' => '220 KB',
                    'jenis_dokumen' => 'lainnya',
                    'tanggal_unggah' => "12 Sep {$tahun}",
                    'url' => null,
                ],
            ];
        }

        return $daftar;
    }

    /**
     * Riwayat perubahan untuk kartu kanan pada halaman Edit aset.
     *
     * @return list<array{ikon: string, judul: string, detail: string, waktu: string}>
     */
    private function bangunRiwayatPerubahan(Aset $aset): array
    {
        $logs = LogAktivitas::query()
            ->with('pengguna:id_pengguna,nama_lengkap')
            ->where('nama_tabel', 'aset')
            ->where('id_data', $aset->id_aset)
            ->whereIn('aksi', ['perbarui_inventaris', 'perolehan_aset'])
            ->orderByDesc('waktu')
            ->orderByDesc('id_log')
            ->limit(5)
            ->get();

        $item = [];

        foreach ($logs as $log) {
            $decoded = json_decode((string) $log->detail, true);
            if (is_array($decoded) && isset($decoded['judul'])) {
                $item[] = [
                    'ikon' => 'selesai',
                    'judul' => (string) $decoded['judul'],
                    'detail' => (string) ($decoded['ringkasan'] ?? $decoded['kegiatan'] ?? ''),
                    'waktu' => $log->waktu?->locale('id')->translatedFormat('j M Y, H.i').' WIB',
                ];
            }
        }

        if ($item === []) {
            if ($aset->kondisi !== 'baik') {
                $item[] = [
                    'ikon' => 'selesai',
                    'judul' => 'Kondisi diperbarui',
                    'detail' => 'Baik → '.self::labelKondisi($aset->kondisi).' • Riki Basra, A.Md',
                    'waktu' => '18 Okt 2026, 14.15 WIB',
                ];
            }

            $tahun = $aset->tahun_perolehan ?: 2023;
            $item[] = [
                'ikon' => 'selesai',
                'judul' => 'Data inventaris dibuat',
                'detail' => "Pencatatan perolehan aset {$tahun}",
                'waktu' => "12 Sep {$tahun}, 10.00 WIB",
            ];
        }

        return $item;
    }

    /**
     * Riwayat pengelolaan terbaru untuk tabel bawah pada halaman Detail aset.
     *
     * @return list<array{id: string, tanggal: string, kegiatan: string, referensi: string, pelaksana: string, pelaksana_tujuan: string|null}>
     */
    private function bangunRiwayatPengelolaan(Aset $aset): array
    {
        $baris = [];

        foreach ($aset->perbaikan as $prb) {
            $nomor = $prb->pengajuan?->nomor_pengajuan ?? 'PRB-2026-0031';
            $teknisi = $prb->teknisi?->nama_lengkap ?? $prb->vendor?->nama_vendor;
            $tanggal = ($prb->tanggal_mulai ?? $prb->pengajuan?->tanggal_pengajuan ?? now())
                ->locale('id')
                ->translatedFormat('j M Y');

            $baris[] = [
                'id' => 'prb-'.$prb->id_item_perbaikan,
                'tanggal' => $tanggal,
                'kegiatan' => 'Penugasan perbaikan '.strtolower($aset->nama_barang),
                'referensi' => $nomor,
                'pelaksana' => 'Riki Basra, A.Md',
                'pelaksana_tujuan' => $teknisi,
            ];
        }

        $logs = LogAktivitas::query()
            ->with('pengguna:id_pengguna,nama_lengkap')
            ->where('nama_tabel', 'aset')
            ->where('id_data', $aset->id_aset)
            ->whereIn('aksi', ['perbarui_inventaris', 'perolehan_aset'])
            ->orderByDesc('waktu')
            ->orderByDesc('id_log')
            ->limit(6)
            ->get();

        foreach ($logs as $log) {
            $decoded = json_decode((string) $log->detail, true);
            if (! is_array($decoded)) {
                continue;
            }

            $baris[] = [
                'id' => 'log-'.$log->id_log,
                'tanggal' => $log->waktu?->locale('id')->translatedFormat('j M Y') ?? '-',
                'kegiatan' => (string) ($decoded['kegiatan'] ?? $decoded['judul'] ?? 'Pembaruan data aset'),
                'referensi' => (string) ($decoded['referensi'] ?? $aset->kode_aset),
                'pelaksana' => (string) ($decoded['pelaksana'] ?? $log->pengguna?->nama_lengkap ?? 'Riki Basra, A.Md'),
                'pelaksana_tujuan' => null,
            ];
        }

        if ($baris === []) {
            $meta = $aset->metaPerolehan();
            $baris[] = [
                'id' => 'awal-'.$aset->id_aset,
                'tanggal' => $meta['tanggal_perolehan'],
                'kegiatan' => 'Pencatatan dan penempatan awal inventaris',
                'referensi' => $meta['nomor_dokumen_sumber'],
                'pelaksana' => 'Riki Basra, A.Md',
                'pelaksana_tujuan' => null,
            ];
        }

        return $baris;
    }

    /**
     * @param  array<string, mixed>  $filter
     */
    private function bangunQueryFilter(array $filter): Builder
    {
        return Aset::query()
            ->when($filter['q'] ?? null, function (Builder $query, string $kata) {
                $query->where(function (Builder $where) use ($kata) {
                    $where->where('kode_aset', 'like', "%{$kata}%")
                        ->orWhere('nama_barang', 'like', "%{$kata}%")
                        ->orWhere('merek_tipe', 'like', "%{$kata}%")
                        ->orWhere('nomor_seri', 'like', "%{$kata}%")
                        ->orWhereHas('penempatanAktif.penanggungJawab', function (Builder $qp) use ($kata) {
                            $qp->where('nama_lengkap', 'like', "%{$kata}%")
                                ->orWhere('nip', 'like', "%{$kata}%");
                        });
                });
            })
            ->when($filter['status'] ?? null, fn (Builder $query, string $status) => $query->where('status_aset', $status))
            ->when($filter['kategori'] ?? null, fn (Builder $query, $kategori) => $query->where('id_kategori', (int) $kategori))
            ->when($filter['kondisi'] ?? null, fn (Builder $query, string $kondisi) => $query->where('kondisi', $kondisi))
            ->when($filter['tahun'] ?? null, fn (Builder $query, $tahun) => $query->where('tahun_perolehan', (int) $tahun))
            ->when($filter['lokasi'] ?? null, function (Builder $query, $lokasi) {
                if ($lokasi === 'belum_ditempatkan') {
                    $query->whereDoesntHave('penempatanAktif');

                    return;
                }

                $query->whereHas('penempatanAktif', fn (Builder $q) => $q->where('id_ruangan', (int) $lokasi));
            })
            ->when($filter['pj'] ?? null, function (Builder $query, $pj) {
                if ($pj === 'sudah_ada') {
                    $query->whereHas('penempatanAktif', fn (Builder $q) => $q->whereNotNull('id_pengguna_pj'));

                    return;
                }

                if ($pj === 'belum_ada') {
                    $query->whereDoesntHave('penempatanAktif', fn (Builder $q) => $q->whereNotNull('id_pengguna_pj'));

                    return;
                }

                $query->whereHas('penempatanAktif', fn (Builder $q) => $q->where('id_pengguna_pj', (int) $pj));
            });
    }

    /**
     * @return list<array{label: string, nilai: string, keterangan: string, nada: string}>
     */
    private function ringkasanKpi(): array
    {
        $totalAset = Aset::query()->count();
        $totalNilai = (float) Aset::query()->sum('harga_perolehan');
        $asetAktif = Aset::query()->where('status_aset', 'aktif')->count();
        $rusakBerat = Aset::query()->where('kondisi', 'rusak_berat')->count();

        $dalamUsulanPenghapusan = ItemPenghapusan::query()
            ->whereHas('pengajuan', fn (Builder $q) => $q->whereNotIn('status', ['ditolak', 'selesai']))
            ->distinct('id_aset')
            ->count('id_aset');

        $perluDilengkapi = Aset::query()
            ->where(function (Builder $q) {
                $q->whereNull('nomor_seri')
                    ->orWhere('nomor_seri', '')
                    ->orWhere(function (Builder $sub) {
                        $sub->whereNull('id_item_penerimaan')
                            ->whereDoesntHave('dokumen');
                    });
            })
            ->count();

        return [
            [
                'label' => 'Seluruh aset',
                'nilai' => number_format($totalAset, 0, ',', '.'),
                'keterangan' => 'Nilai perolehan '.self::formatNilaiRingkas($totalNilai),
                'nada' => 'sukses',
                'href' => route('aset.index', absolute: false),
            ],
            [
                'label' => 'Aset aktif',
                'nilai' => number_format($asetAktif, 0, ',', '.'),
                'keterangan' => 'Baik dan rusak ringan',
                'nada' => 'sukses',
                'href' => route('aset.index', ['status' => 'aktif'], false),
            ],
            [
                'label' => 'Rusak berat',
                'nilai' => number_format($rusakBerat, 0, ',', '.'),
                'keterangan' => "{$dalamUsulanPenghapusan} dalam usulan penghapusan",
                'nada' => 'peringatan',
                'href' => route('aset.index', ['kondisi' => 'rusak_berat'], false),
            ],
            [
                'label' => 'Data perlu dilengkapi',
                'nilai' => number_format($perluDilengkapi, 0, ',', '.'),
                'keterangan' => 'Nomor seri / dokumen sumber',
                'nada' => 'netral',
                'href' => route('aset.index', absolute: false),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function opsiForm(): array
    {
        return [
            'kategori' => KategoriAset::query()
                ->orderBy('nama_kategori')
                ->get(['id_kategori', 'kode_kategori', 'nama_kategori', 'masa_manfaat_tahun']),
            'ruangan' => Ruangan::query()
                ->with('gedung:id_gedung,nama_gedung')
                ->orderBy('nama_ruangan')
                ->get(['id_ruangan', 'id_gedung', 'nomor_ruangan', 'nama_ruangan', 'lantai']),
            'pengguna' => User::query()
                ->where('is_aktif', true)
                ->orderBy('nama_lengkap')
                ->get(['id_pengguna', 'nama_lengkap', 'nip']),
            'opsiSumberDana' => [
                'RKAT FTI 2026',
                'RKAT FTI 2025',
                'RKAT FTI 2024',
                'RKAT FTI 2023',
                'APBN / DIPA Unand',
                'PNBP Universitas Andalas',
                'Hibah / Kerjasama',
            ],
        ];
    }

    private function buatKodeOtomatis(?int $idKategori = null, ?int $tahun = null): string
    {
        $kategoriId = $idKategori ?? (int) (KategoriAset::query()->orderBy('kode_kategori')->value('id_kategori') ?: 0);

        return Aset::buatKodeAset($kategoriId ?: null, $tahun ?? now()->year);
    }

    public static function labelKondisi(?string $kondisi): string
    {
        return match ($kondisi) {
            'baik' => 'Baik',
            'kurang_baik' => 'Rusak ringan',
            'rusak_berat' => 'Rusak berat',
            default => '-',
        };
    }

    public static function nadaKondisi(?string $kondisi): string
    {
        return match ($kondisi) {
            'baik' => 'sukses',
            'kurang_baik' => 'peringatan',
            'rusak_berat' => 'bahaya',
            default => 'netral',
        };
    }

    public static function labelStatus(?string $status): string
    {
        return match ($status) {
            'aktif' => 'Aktif',
            'dalam_perbaikan' => 'Dalam perbaikan',
            'disimpan_gudang' => 'Disimpan di gudang',
            'dilelang' => 'Dilelang',
            'dimutasi' => 'Dimutasi',
            'dihapus' => 'Dihapus',
            default => '-',
        };
    }

    public static function nadaStatus(?string $status): string
    {
        return match ($status) {
            'aktif' => 'sukses',
            'dalam_perbaikan' => 'peringatan',
            'disimpan_gudang' => 'info',
            'dilelang' => 'peringatan',
            'dimutasi' => 'info',
            'dihapus' => 'bahaya',
            default => 'netral',
        };
    }

    public static function formatRupiah(float $nilai): string
    {
        return 'Rp'.number_format($nilai, 0, ',', '.');
    }

    public static function formatNilaiRingkas(float $nilai): string
    {
        if ($nilai >= 1_000_000_000) {
            return 'Rp'.number_format($nilai / 1_000_000_000, 2, ',', '.').' M';
        }

        if ($nilai >= 1_000_000) {
            $juta = $nilai / 1_000_000;
            $desimal = fmod($juta, 1.0) === 0.0 ? 0 : 2;

            return 'Rp'.number_format($juta, $desimal, ',', '.').' jt';
        }

        return self::formatRupiah($nilai);
    }

    public static function urlFotoAset(Aset $aset): ?string
    {
        if ($aset->foto_path) {
            if (str_starts_with($aset->foto_path, 'http') || str_starts_with($aset->foto_path, '/')) {
                return $aset->foto_path;
            }

            return '/storage/'.ltrim($aset->foto_path, '/');
        }

        $dokumenFoto = $aset->relationLoaded('dokumen')
            ? $aset->dokumen->firstWhere('jenis_dokumen', 'foto')
            : $aset->dokumen()->where('jenis_dokumen', 'foto')->first();

        if ($dokumenFoto && $dokumenFoto->path_file) {
            return '/storage/'.ltrim($dokumenFoto->path_file, '/');
        }

        return null;
    }
}
