<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePerbaikanRequest;
use App\Models\Aset;
use App\Models\ItemPerbaikan;
use App\Models\KebutuhanBarangPerbaikan;
use App\Models\Pengajuan;
use App\Models\RiwayatStatusPengajuan;
use App\Models\User;
use App\Models\Vendor;
use App\Services\ActivityLogger;
use App\Support\AsetGuard;
use App\Support\PeranNama;
use App\Support\StatusPekerjaanTeknisi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class PerbaikanController extends Controller
{
    /**
     * Status pengajuan yang sudah melewati persetujuan pimpinan & konfirmasi Kepala Kantor
     * sehingga item perbaikannya siap ditugaskan (baik sebelum maupun saat sebagian item diproses).
     */
    private const STATUS_PENGAJUAN_SIAP_EKSEKUSI = [
        'disetujui_pimpinan',
        'diproses',
    ];
    /**
     * Tampilan form pengajuan perbaikan untuk peran Pemohon (/pemohon/pengajuan/perbaikan)
     */
    public function pengajuanPemohon(Request $request): Response
    {
        $user = $request->user();

        // Ambil daftar aset aktif di unit pemohon yang tidak memiliki transaksi perbaikan/mutasi/penghapusan aktif (non-draft)
        $asetIdsBentrok = array_values(array_unique(array_merge(
            AsetGuard::asetIdsPerbaikanAktif(),
            AsetGuard::asetIdsMutasiAktif(),
            AsetGuard::asetIdsPenghapusanAktif()
        )));

        $queryAset = Aset::query()
            ->with(['kategori:id_kategori,nama_kategori', 'penempatan' => function ($q) {
                $q->whereNull('tanggal_selesai')->with('ruangan:id_ruangan,nama_ruangan,nomor_ruangan');
            }])
            ->where('status_aset', 'aktif');

        if (! empty($asetIdsBentrok)) {
            $queryAset->whereNotIn('id_aset', $asetIdsBentrok);
        }

        if (! empty($user->id_unit)) {
            $queryAset->whereHas('penempatan', function ($q) use ($user) {
                $q->whereNull('tanggal_selesai')
                    ->whereHas('ruangan', fn ($qr) => $qr->where('id_unit', $user->id_unit));
            });
        }

        $daftarAset = $queryAset
            ->orderBy('nama_barang')
            ->get()
            ->map(function (Aset $aset) {
                $penempatanAktif = $aset->penempatan->first();
                $ruangan = $penempatanAktif?->ruangan;
                $lokasiTeks = $ruangan
                    ? "{$ruangan->nama_ruangan} (R. {$ruangan->nomor_ruangan})"
                    : 'Belum ditempatkan';

                return [
                    'id_aset' => $aset->id_aset,
                    'kode_aset' => $aset->kode_aset,
                    'nama_barang' => $aset->nama_barang,
                    'merek_tipe' => $aset->merek_tipe ?? '-',
                    'kategori' => $aset->kategori?->nama_kategori ?? '-',
                    'kondisi' => $aset->kondisi,
                    'status_aset' => $aset->status_aset,
                    'lokasi' => $lokasiTeks,
                ];
            });

        // Riwayat pengajuan perbaikan milik pemohon / unit
        $riwayatPengajuan = Pengajuan::query()
            ->with(['itemPerbaikan.aset'])
            ->where('jenis_pengajuan', 'perbaikan')
            ->where('id_pemohon', $user->id_pengguna)
            ->orderByDesc('id_pengajuan')
            ->limit(10)
            ->get()
            ->map(function (Pengajuan $p) {
                $items = $p->itemPerbaikan;
                $itemPertama = $items->first();
                $totalItem = $items->count();

                $namaBarang = $itemPertama?->aset?->nama_barang ?? 'Aset tidak ditemukan';
                if ($totalItem > 1) {
                    $namaBarang .= ' (+' . ($totalItem - 1) . ' barang lainnya)';
                }

                $kodeAset = $itemPertama?->aset?->kode_aset ?? '-';
                if ($totalItem > 1) {
                    $kodeAset .= ' (' . $totalItem . ' aset)';
                }

                $nadaStatus = match ($p->status) {
                    'selesai' => 'sukses',
                    'diproses' => 'info',
                    'ditolak' => 'bahaya',
                    default => 'peringatan',
                };

                return [
                    'id_pengajuan' => $p->id_pengajuan,
                    'nomor_pengajuan' => $p->nomor_pengajuan,
                    'tanggal' => $p->tanggal_pengajuan ? $p->tanggal_pengajuan->translatedFormat('d M Y') : '-',
                    'nama_barang' => $namaBarang,
                    'kode_aset' => $kodeAset,
                    'deskripsi_kerusakan' => $itemPertama?->deskripsi_kerusakan ?? '-',
                    'jumlah_barang' => $totalItem,
                    'status' => ucfirst(str_replace('_', ' ', $p->status)),
                    'nada' => $nadaStatus,
                    'href' => route('pemohon.pengajuan.show', $p->id_pengajuan, false),
                ];
            });

        return Inertia::render('Perbaikan/Pengajuan', [
            'daftarAset' => $daftarAset,
            'riwayatPengajuan' => $riwayatPengajuan,
            'pemohon' => [
                'nama_lengkap' => $user->nama_lengkap,
                'nip' => $user->nip ?? '-',
                'unit' => $user->unit?->nama_unit ?? 'Fakultas Teknologi Informasi',
                'sub_unit' => $user->subUnit?->nama_sub_unit ?? 'Unit Kerja',
            ],
        ]);
    }

    /**
     * Simpan pengajuan perbaikan baru dari peran Pemohon.
     */
    public function store(StorePerbaikanRequest $request): RedirectResponse
    {
        $user = $request->user()->load(['unit', 'subUnit']);
        $validated = $request->validated();
        $items = $validated['items'] ?? [];

        // Validasi setiap aset yang diajukan
        foreach ($items as $idx => $item) {
            $asetCek = Aset::query()->find($item['id_aset']);

            if (! $asetCek || $asetCek->status_aset !== 'aktif') {
                return back()->withErrors(array_filter([
                    "items.{$idx}.id_aset" => 'Hanya aset berstatus aktif yang dapat diajukan perbaikannya.',
                    'id_aset' => $idx === 0 ? 'Hanya aset berstatus aktif yang dapat diajukan perbaikannya.' : null,
                ]))->withInput();
            }

            $alasanBentrok = AsetGuard::alasanTransaksiAktif((int) $asetCek->id_aset);

            if ($alasanBentrok !== null) {
                return back()->withErrors(array_filter([
                    "items.{$idx}.id_aset" => "Aset '{$asetCek->nama_barang}' {$alasanBentrok}.",
                    'id_aset' => $idx === 0 ? "Aset '{$asetCek->nama_barang}' {$alasanBentrok}." : null,
                ]))->withInput();
            }

            if (! empty($user->id_unit)) {
                $diUnitPemohon = $asetCek->penempatan()
                    ->whereNull('tanggal_selesai')
                    ->whereHas('ruangan', fn ($qr) => $qr->where('id_unit', $user->id_unit))
                    ->exists();

                if (! $diUnitPemohon) {
                    return back()->withErrors(array_filter([
                        "items.{$idx}.id_aset" => "Aset '{$asetCek->nama_barang}' bukan milik unit kerja Anda.",
                        'id_aset' => $idx === 0 ? "Aset '{$asetCek->nama_barang}' bukan milik unit kerja Anda." : null,
                    ]))->withInput();
                }
            }
        }

        $pengajuan = DB::transaction(function () use ($request, $user, $validated, $items) {
            $nomorPengajuan = $this->generateNomorPengajuan();
            $itemCount = count($items);

            // Susun keterangan pengajuan
            $unitPengusul = $user->unit?->nama_unit ?? '-';
            if ($user->subUnit) {
                $unitPengusul .= " ({$user->subUnit->nama_sub_unit})";
            }

            // Ambil data aset pertama untuk ringkasan perihal
            $asetPertama = Aset::find($items[0]['id_aset']);
            $namaAsetPertama = $asetPertama ? "{$asetPertama->nama_barang} ({$asetPertama->kode_aset})" : "Aset #{$items[0]['id_aset']}";

            if ($itemCount > 1) {
                $perihal = "Perbaikan {$namaAsetPertama} dan " . ($itemCount - 1) . " barang lainnya ({$itemCount} barang)";
            } else {
                $perihal = "Perbaikan {$namaAsetPertama}";
            }

            $keteranganParts = [
                "Perihal: {$perihal}",
                "Jumlah Barang: {$itemCount} barang",
                "Unit Pengusul: {$unitPengusul}",
                "Pengusul: {$user->nama_lengkap} (NIP: " . ($user->nip ?? '-') . ")",
            ];

            if (! empty($validated['keterangan'])) {
                $keteranganParts[] = "Catatan Tambahan: {$validated['keterangan']}";
            }

            $keterangan = implode("\n", $keteranganParts);

            // 1. Simpan tabel pengajuan induk
            $pengajuan = Pengajuan::query()->create([
                'id_pemohon' => $user->id_pengguna,
                'nomor_pengajuan' => $nomorPengajuan,
                'jenis_pengajuan' => 'perbaikan',
                'tanggal_pengajuan' => now(),
                'keterangan' => $keterangan,
                'status' => 'diajukan',
            ]);

            // 2. Simpan setiap item_perbaikan
            foreach ($items as $idx => $itemData) {
                $fotoPath = null;
                if ($request->hasFile("items.{$idx}.foto_kerusakan")) {
                    $fotoPath = $request->file("items.{$idx}.foto_kerusakan")->store('kerusakan', 'public');
                } elseif (isset($itemData['foto_kerusakan']) && $itemData['foto_kerusakan'] instanceof \Illuminate\Http\UploadedFile) {
                    $fotoPath = $itemData['foto_kerusakan']->store('kerusakan', 'public');
                }

                $deskripsi = $itemData['deskripsi_kerusakan'];
                if (! empty($itemData['lokasi_fisik'])) {
                    $deskripsi .= "\n[Lokasi fisik: {$itemData['lokasi_fisik']}]";
                }

                ItemPerbaikan::query()->create([
                    'id_pengajuan' => $pengajuan->id_pengajuan,
                    'id_aset' => $itemData['id_aset'],
                    'deskripsi_kerusakan' => $deskripsi,
                    'foto_kerusakan_path' => $fotoPath,
                    'status_perbaikan' => 'menunggu',
                ]);

                // Perbarui kondisi aset jika pengusul memilih rusak_berat atau kurang_baik
                if (! empty($itemData['tingkat_kerusakan'])) {
                    Aset::query()
                        ->where('id_aset', $itemData['id_aset'])
                        ->update(['kondisi' => $itemData['tingkat_kerusakan']]);
                }
            }

            // 3. Catat riwayat status pengajuan pertama
            RiwayatStatusPengajuan::query()->create([
                'id_pengajuan' => $pengajuan->id_pengajuan,
                'id_pengguna' => $user->id_pengguna,
                'status_baru' => 'diajukan',
                'catatan' => $itemCount > 1
                    ? "Pengajuan perbaikan diajukan oleh pemohon ({$itemCount} barang)"
                    : 'Pengajuan perbaikan diajukan oleh pemohon',
                'waktu' => now(),
            ]);

            // 4. Catat log aktivitas
            ActivityLogger::record(
                'buat_pengajuan_perbaikan',
                'pengajuan',
                $pengajuan->id_pengajuan,
                "Pengajuan perbaikan aset {$nomorPengajuan} ({$itemCount} barang) berhasil diajukan oleh {$user->nama_lengkap}",
                $user->id_pengguna
            );

            return $pengajuan;
        });

        return redirect()
            ->route('pemohon.perbaikan')
            ->with('status', "Pengajuan perbaikan berhasil dikirim dengan nomor {$pengajuan->nomor_pengajuan}.");
    }

    /**
     * Tampilan daftar pemrosesan perbaikan bagi Operator Aset (/perbaikan)
     */
    public function indexOperator(Request $request): Response
    {
        $tab = $request->query('tab', 'antrean');
        if (! in_array($tab, ['antrean', 'proses', 'tindak_lanjut', 'selesai', 'semua'], true)) {
            $tab = 'antrean';
        }

        $query = ItemPerbaikan::query()
            ->with([
                'aset.kategori',
                'pengajuan.pemohon.unit',
                'teknisi',
                'vendor',
                'evaluasiVendor.penawaran.vendor',
                'evaluasiVendor.vendorTerpilih',
                'evaluasiVendor.evaluasiHasil.evaluator',
                'kebutuhanBarang.vendor',
                'kebutuhanBarang.teknisi',
                'kebutuhanBarang.kasiPenyetuju',
                'kebutuhanBarang.riwayat.pengguna',
            ])
            ->whereHas('pengajuan', fn ($q) => $q->where('status', '!=', 'draft'));

        $isKasiAset = $request->user()?->hasRole('kasi-aset') ?? false;

        // Filter tab
        if ($tab === 'antrean') {
            $statusSiapEksekusi = $this->statusPengajuanSiapEksekusi($isKasiAset);
            // Sudah disetujui pimpinan / siap ditugaskan (termasuk item diteruskan_kasi bila diakses langsung Kasi Aset)
            $query->where(function ($q) use ($statusSiapEksekusi) {
                $q->where('status_perbaikan', 'disetujui')
                    ->orWhere(function ($q2) use ($statusSiapEksekusi) {
                        $q2->where('status_perbaikan', 'menunggu')
                            ->whereHas('pengajuan', fn ($qp) => $qp->whereIn('status', $statusSiapEksekusi));
                    });
            });
        } elseif ($tab === 'proses') {
            $query->whereIn('status_perbaikan', StatusPekerjaanTeknisi::STATUS_PERBAIKAN_TEKNISI_AKTIF);
        } elseif ($tab === 'tindak_lanjut') {
            $query->where(function ($q) use ($isKasiAset) {
                $q->whereIn('status_perbaikan', StatusPekerjaanTeknisi::STATUS_MENUNGGU_KASI);
                if ($isKasiAset) {
                    $q->orWhere(function ($q2) {
                        $q2->where('status_perbaikan', StatusPekerjaanTeknisi::STATUS_SELESAI)
                            ->whereHas('evaluasiVendor', fn ($qe) => $qe->where('status_evaluasi', 'vendor_ditetapkan'));
                    })->orWhereHas('kebutuhanBarang', fn ($qk) => $qk->whereIn('status_pengadaan', [
                        KebutuhanBarangPerbaikan::STATUS_MENUNGGU_PERSETUJUAN,
                        KebutuhanBarangPerbaikan::STATUS_DISETUJUI,
                        KebutuhanBarangPerbaikan::STATUS_SEDANG_DIADAKAN,
                    ]));
                }
            });
        } elseif ($tab === 'selesai') {
            $query->whereIn('status_perbaikan', [
                StatusPekerjaanTeknisi::STATUS_SELESAI,
                StatusPekerjaanTeknisi::STATUS_TIDAK_DAPAT_DIPERBAIKI,
                StatusPekerjaanTeknisi::STATUS_DIBATALKAN,
            ]);
        }

        // Filter pencarian
        if ($request->filled('q')) {
            $keyword = '%' . $request->q . '%';
            $query->where(function ($q) use ($keyword) {
                $q->whereHas('pengajuan', fn ($qp) => $qp->where('nomor_pengajuan', 'like', $keyword))
                    ->orWhereHas('aset', fn ($qa) => $qa->where('nama_barang', 'like', $keyword)->orWhere('kode_aset', 'like', $keyword))
                    ->orWhereHas('teknisi', fn ($qt) => $qt->where('nama_lengkap', 'like', $keyword))
                    ->orWhereHas('vendor', fn ($qv) => $qv->where('nama_vendor', 'like', $keyword));
            });
        }

        $daftarPerbaikan = $query
            ->orderByDesc('id_item_perbaikan')
            ->paginate(10)
            ->withQueryString()
            ->through(function (ItemPerbaikan $item) use ($isKasiAset) {
                $metaStatus = StatusPekerjaanTeknisi::metaStatus($item->status_perbaikan);
                $nadaStatus = $metaStatus['nada'];
                $labelStatus = $metaStatus['label'];

                $pelaksanaTeks = match (true) {
                    (bool) $item->perlu_vendor && $item->vendor !== null && $item->teknisi !== null => "Teknisi: {$item->teknisi->nama_lengkap} (Vendor: {$item->vendor->nama_vendor})",
                    $item->teknisi !== null => "Teknisi: {$item->teknisi->nama_lengkap}",
                    default => '-',
                };

                return [
                    'kunci' => "prb-{$item->id_item_perbaikan}",
                    'tipe' => 'perbaikan',
                    'id_entitas' => $item->id_item_perbaikan,
                    'id_item_perbaikan' => $item->id_item_perbaikan,
                    'id_pengajuan' => $item->id_pengajuan,
                    'nomor_pengajuan' => $item->pengajuan?->nomor_pengajuan ?? '-',
                    'tanggal_pengajuan' => $item->pengajuan?->tanggal_pengajuan?->format('d M Y') ?? '-',
                    'tanggal_pemeriksaan' => $item->tanggal_mulai?->format('d M Y') ?? ($item->pengajuan?->tanggal_pengajuan?->format('d M Y') ?? '-'),
                    'pemohon_nama' => $item->pengajuan?->pemohon?->nama_lengkap ?? '-',
                    'unit_nama' => $item->pengajuan?->pemohon?->unit?->nama_unit ?? '-',
                    'kode_aset' => $item->aset?->kode_aset ?? '-',
                    'nama_barang' => $item->aset?->nama_barang ?? '-',
                    'merek_tipe' => $item->aset?->merek_tipe ?? '-',
                    'kondisi_aset' => $item->aset?->kondisi ?? '-',
                    'deskripsi_kerusakan' => $item->deskripsi_kerusakan,
                    'foto_url' => $item->foto_kerusakan_path ? route('perbaikan.foto', $item->id_item_perbaikan, false) : null,
                    'bukti_url' => $item->bukti_pemeriksaan_path ? route('perbaikan.bukti', $item->id_item_perbaikan, false) : null,
                    'estimasi_biaya' => (float) ($item->estimasi_biaya ?? 0),
                    'harga_penawaran' => (float) ($item->harga_penawaran ?? 0),
                    'biaya_aktual' => (float) ($item->biaya_aktual ?? 0),
                    'perlu_vendor' => (bool) $item->perlu_vendor,
                    'nama_vendor' => $item->vendor?->nama_vendor,
                    'pelaksana' => $pelaksanaTeks,
                    'status_perbaikan' => $item->status_perbaikan,
                    'status_label' => $labelStatus,
                    'status_nada' => $nadaStatus,
                    'bisa_ditugaskan' => $this->itemBisaDitugaskan($item, $isKasiAset),
                    'bisa_tindak_lanjut_kasi' => $isKasiAset && in_array($item->status_perbaikan, StatusPekerjaanTeknisi::STATUS_MENUNGGU_KASI, true),
                    'bisa_ditindaklanjuti' => $isKasiAset && in_array($item->status_perbaikan, StatusPekerjaanTeknisi::STATUS_MENUNGGU_KASI, true),
                    'hasil_pemeriksaan' => $item->hasil_pemeriksaan,
                    'jenis_tindak_lanjut' => $item->jenis_tindak_lanjut,
                    'jenis_tindak_lanjut_label' => StatusPekerjaanTeknisi::labelJenisTindakLanjut($item->jenis_tindak_lanjut),
                    'alasan_tindak_lanjut' => $item->alasan_tindak_lanjut,
                    'catatan_kasi' => $item->catatan_kasi,
                    'hasil_perbaikan' => $item->hasil_perbaikan,
                    'hasil_akhir' => $item->hasil_perbaikan,
                    'tanggal_mulai' => $item->tanggal_mulai?->format('d M Y, H:i') ?? '-',
                    'tanggal_selesai' => $item->tanggal_selesai?->format('d M Y, H:i') ?? '-',
                    'evaluasi_vendor' => $isKasiAset
                        ? EvaluasiVendorController::formatEvaluasi($item->evaluasiVendor, $item->status_perbaikan)
                        : null,
                    'kebutuhan_barang' => KebutuhanBarangPerbaikanController::formatDaftar($item->kebutuhanBarang),
                ];
            });

        // Daftar teknisi fakultas aktif
        $daftarTeknisi = User::query()
            ->whereHas('semuaPeran', fn ($q) => $q->where('nama_peran', PeranNama::TEKNISI))
            ->where('is_aktif', true)
            ->orderBy('nama_lengkap')
            ->get(['id_pengguna', 'nama_lengkap', 'nip']);

        $jumlahMenungguKasi = ItemPerbaikan::query()
            ->whereHas('pengajuan', fn ($q) => $q->where('status', '!=', 'draft'))
            ->where(function ($q) use ($isKasiAset) {
                $q->whereIn('status_perbaikan', StatusPekerjaanTeknisi::STATUS_MENUNGGU_KASI);
                if ($isKasiAset) {
                    $q->orWhere(function ($q2) {
                        $q2->where('status_perbaikan', StatusPekerjaanTeknisi::STATUS_SELESAI)
                            ->whereHas('evaluasiVendor', fn ($qe) => $qe->where('status_evaluasi', 'vendor_ditetapkan'));
                    })->orWhereHas('kebutuhanBarang', fn ($qk) => $qk->whereIn('status_pengadaan', [
                        KebutuhanBarangPerbaikan::STATUS_MENUNGGU_PERSETUJUAN,
                        KebutuhanBarangPerbaikan::STATUS_DISETUJUI,
                        KebutuhanBarangPerbaikan::STATUS_SEDANG_DIADAKAN,
                    ]));
                }
            })
            ->count();

        return Inertia::render('Perbaikan/Index', [
            'daftarPerbaikan' => $daftarPerbaikan,
            'daftarTeknisi' => $daftarTeknisi,
            'daftarVendor' => $isKasiAset
                ? Vendor::query()->orderBy('nama_vendor')->get(['id_vendor', 'nama_vendor', 'kontak', 'alamat'])
                : [],
            'riwayatVendor' => $isKasiAset ? EvaluasiVendorController::ambilRiwayatVendorReferensi() : [],
            'jumlahMenungguKasi' => $jumlahMenungguKasi,
            'tabAktif' => $tab,
            'filters' => [
                'q' => $request->q ?? '',
                'tab' => $tab,
            ],
        ]);
    }

    /**
     * Operator / Kasi Aset menugaskan teknisi internal fakultas untuk item perbaikan.
     */
    public function tugaskanTeknisi(Request $request, ItemPerbaikan $itemPerbaikan): RedirectResponse
    {
        $itemPerbaikan->loadMissing('pengajuan');
        $isKasiAset = $request->user()?->hasRole('kasi-aset') ?? false;

        if (! $this->itemBisaDitugaskan($itemPerbaikan, $isKasiAset)) {
            abort(422, 'Item perbaikan belum berstatus disetujui untuk ditugaskan.');
        }

        $validated = $request->validate([
            'jenis_pelaksana' => ['nullable', 'in:teknisi'],
            'id_vendor' => ['prohibited'],
            'id_teknisi' => [
                'required',
                'integer',
                'exists:pengguna,id_pengguna',
                function (string $attribute, mixed $value, \Closure $fail) {
                    if (empty($value)) {
                        return;
                    }

                    $isTeknisiAktif = User::query()
                        ->where('id_pengguna', $value)
                        ->where('is_aktif', true)
                        ->whereHas('semuaPeran', fn ($q) => $q->where('nama_peran', PeranNama::TEKNISI))
                        ->exists();

                    if (! $isTeknisiAktif) {
                        $fail('Teknisi yang dipilih tidak valid atau tidak berstatus aktif.');
                    }
                },
            ],
            'estimasi_biaya' => ['nullable', 'numeric', 'min:0'],
            'catatan' => ['nullable', 'string', 'max:500'],
        ], [
            'jenis_pelaksana.in' => 'Penugasan awal hanya dapat diberikan kepada teknisi internal fakultas.',
            'id_vendor.prohibited' => 'Vendor tidak dipilih pada saat penugasan awal. Keputusan kebutuhan vendor ditentukan teknisi setelah pemeriksaan.',
            'id_teknisi.required' => 'Pilih teknisi internal fakultas yang ditugaskan.',
            'id_teknisi.exists' => 'Teknisi yang dipilih tidak ditemukan dalam sistem.',
        ]);

        DB::transaction(function () use ($itemPerbaikan, $validated, $request) {
            $itemPerbaikan->update([
                'id_teknisi' => $validated['id_teknisi'],
                'id_vendor' => null,
                'perlu_vendor' => false,
                'jenis_tindak_lanjut' => null,
                'jalur_pengerjaan' => null,
                'harga_penawaran' => null,
                'estimasi_biaya' => $validated['estimasi_biaya'] ?? $itemPerbaikan->estimasi_biaya,
                'status_perbaikan' => StatusPekerjaanTeknisi::STATUS_DITUGASKAN,
                'tanggal_mulai' => now(),
            ]);

            $itemPerbaikan->load('teknisi');
            $namaPelaksana = 'Teknisi ' . ($itemPerbaikan->teknisi?->nama_lengkap ?? '');

            $pengajuan = $itemPerbaikan->pengajuan;
            $pengajuan->update(['status' => 'diproses']);

            RiwayatStatusPengajuan::query()->create([
                'id_pengajuan' => $pengajuan->id_pengajuan,
                'id_pengguna' => $request->user()->id_pengguna,
                'status_baru' => 'diproses',
                'catatan' => "Perbaikan aset {$itemPerbaikan->aset?->nama_barang} ditugaskan kepada {$namaPelaksana}. " . ($validated['catatan'] ?? ''),
                'waktu' => now(),
            ]);

            // Perbarui status aset menjadi dalam_perbaikan
            $itemPerbaikan->aset()->update(['status_aset' => 'dalam_perbaikan']);

            ActivityLogger::record(
                'tugaskan_perbaikan',
                'item_perbaikan',
                $itemPerbaikan->id_item_perbaikan,
                "Perbaikan aset {$itemPerbaikan->aset?->kode_aset} ditugaskan kepada {$namaPelaksana}",
                $request->user()->id_pengguna
            );
        });

        return redirect()->route('perbaikan.index')->with('status', 'Penugasan teknisi perbaikan berhasil disimpan.');
    }

    /**
     * Operator mencatat penyelesaian perbaikan yang ditangani oleh Vendor Eksternal.
     */
    public function selesaikanVendor(Request $request, ItemPerbaikan $itemPerbaikan): RedirectResponse
    {
        if (! $itemPerbaikan->perlu_vendor || $itemPerbaikan->status_perbaikan !== 'dalam_perbaikan') {
            abort(422, 'Item perbaikan vendor ini tidak dalam status dapat diselesaikan oleh operator.');
        }

        if ($itemPerbaikan->kebutuhanBarang()
            ->whereIn('status_pengadaan', KebutuhanBarangPerbaikan::STATUS_MENGHALANGI_SELESAI)
            ->exists()) {
            return back()->withErrors([
                'hasil_perbaikan' => 'Perbaikan tidak dapat diselesaikan karena masih terdapat pengajuan kebutuhan barang tambahan yang belum selesai.',
            ]);
        }

        $validated = $request->validate([
            'hasil_perbaikan' => ['required', 'string', 'max:1500'],
            'biaya_aktual' => ['nullable', 'numeric', 'min:0'],
            'kondisi_akhir' => ['nullable', 'in:baik,kurang_baik,rusak_berat'],
        ], [
            'hasil_perbaikan.required' => 'Tindakan / hasil perbaikan dari vendor wajib diisi.',
            'kondisi_akhir.in' => 'Kondisi akhir aset tidak valid.',
        ]);

        DB::transaction(function () use ($itemPerbaikan, $validated, $request) {
            $kondisiAkhir = $validated['kondisi_akhir'] ?? 'baik';

            $itemPerbaikan->update([
                'status_perbaikan' => 'selesai',
                'tanggal_selesai' => now(),
                'hasil_perbaikan' => $validated['hasil_perbaikan'],
                'biaya_aktual' => $validated['biaya_aktual'] ?? $itemPerbaikan->biaya_aktual,
            ]);

            $pengajuan = $itemPerbaikan->pengajuan;
            $masihAdaBelumSelesai = $pengajuan->itemPerbaikan()
                ->where('id_item_perbaikan', '!=', $itemPerbaikan->id_item_perbaikan)
                ->whereNotIn('status_perbaikan', StatusPekerjaanTeknisi::STATUS_PERBAIKAN_TERMINAL)
                ->exists();
            $statusPengajuanBaru = $masihAdaBelumSelesai ? 'diproses' : 'selesai';
            $pengajuan->update(['status' => $statusPengajuanBaru]);

            $itemPerbaikan->aset()->update([
                'kondisi' => $kondisiAkhir,
                'status_aset' => 'aktif',
            ]);

            $itemPerbaikan->load('vendor');
            $namaVendor = $itemPerbaikan->vendor?->nama_vendor ?? 'Vendor Eksternal';

            $labelKondisi = match ($kondisiAkhir) {
                'baik' => 'Baik',
                'kurang_baik' => 'Rusak Ringan',
                'rusak_berat' => 'Rusak Berat (Direkomendasikan untuk diusulkan penghapusan)',
                default => $kondisiAkhir,
            };

            RiwayatStatusPengajuan::query()->create([
                'id_pengajuan' => $pengajuan->id_pengajuan,
                'id_pengguna' => $request->user()->id_pengguna,
                'status_baru' => $statusPengajuanBaru,
                'catatan' => "Perbaikan oleh vendor ({$namaVendor}) selesai dicatat Operator. Kondisi akhir aset: {$labelKondisi}. Tindakan: {$validated['hasil_perbaikan']}"
                    . ($masihAdaBelumSelesai ? ' Menunggu penyelesaian barang lainnya.' : ''),
                'waktu' => now(),
            ]);

            ActivityLogger::record(
                'selesaikan_perbaikan_vendor',
                'item_perbaikan',
                $itemPerbaikan->id_item_perbaikan,
                "Penyelesaian perbaikan vendor {$namaVendor} untuk aset {$itemPerbaikan->aset?->kode_aset} (kondisi akhir: {$labelKondisi})",
                $request->user()->id_pengguna
            );
        });

        return redirect()->route('perbaikan.index', ['tab' => 'selesai'])->with('status', 'Penyelesaian perbaikan oleh vendor berhasil dicatat.');
    }

    /**
     * Hasilkan nomor pengajuan unik dengan format PRB-YYYY-XXXX.
     */
    private function generateNomorPengajuan(): string
    {
        $tahun = now()->format('Y');
        $prefix = "PRB-{$tahun}-";

        $terakhir = Pengajuan::query()
            ->where('nomor_pengajuan', 'like', "{$prefix}%")
            ->lockForUpdate()
            ->orderByDesc('nomor_pengajuan')
            ->value('nomor_pengajuan');

        $nomorUrut = 1;
        if ($terakhir && preg_match('/^PRB-\d{4}-(\d{4})$/', $terakhir, $matches)) {
            $nomorUrut = ((int) $matches[1]) + 1;
        }

        $nomorPengajuan = $prefix . str_pad((string) $nomorUrut, 4, '0', STR_PAD_LEFT);

        while (Pengajuan::query()->where('nomor_pengajuan', $nomorPengajuan)->exists()) {
            $nomorUrut++;
            $nomorPengajuan = $prefix . str_pad((string) $nomorUrut, 4, '0', STR_PAD_LEFT);
        }

        return $nomorPengajuan;
    }

    /**
     * Daftar status pengajuan yang dapat langsung ditugaskan pada modul Perbaikan.
     *
     * @return list<string>
     */
    private function statusPengajuanSiapEksekusi(bool $isKasiAset = false): array
    {
        return $isKasiAset
            ? ['diteruskan_kasi', ...self::STATUS_PENGAJUAN_SIAP_EKSEKUSI]
            : self::STATUS_PENGAJUAN_SIAP_EKSEKUSI;
    }

    /**
     * Tentukan apakah item perbaikan sudah memenuhi syarat untuk ditugaskan.
     */
    private function itemBisaDitugaskan(ItemPerbaikan $item, bool $isKasiAset = false): bool
    {
        return $item->status_perbaikan === 'disetujui'
            || (
                $item->status_perbaikan === 'menunggu'
                && in_array($item->pengajuan?->status, $this->statusPengajuanSiapEksekusi($isKasiAset), true)
            );
    }
}
