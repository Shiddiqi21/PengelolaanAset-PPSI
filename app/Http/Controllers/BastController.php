<?php

namespace App\Http\Controllers;

use App\Http\Requests\ArsipkanBastRequest;
use App\Http\Requests\StoreBastRequest;
use App\Models\Aset;
use App\Models\BeritaAcara;
use App\Models\BeritaAcaraItem;
use App\Models\Dokumen;
use App\Models\PenempatanAset;
use App\Models\PenerimaanAset;
use App\Models\Pengajuan;
use App\Models\Ruangan;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\BastDocumentService;
use App\Support\PeranNama;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class BastController extends Controller
{
    private const DASAR_HUKUM_DEFAULT = BastDocumentService::DASAR_HUKUM_DEFAULT;

    public function __construct(
        protected ?BastDocumentService $bastDocumentService = null
    ) {
        $this->bastDocumentService = $bastDocumentService ?? app(BastDocumentService::class);
    }

    /**
     * Tampilkan meja kerja Pembuatan dan Arsip BAST fleksibel untuk seluruh kondisi siklus aset.
     */
    public function index(Request $request): Response
    {
        Carbon::setLocale('id');

        $pejabatDefault = $this->ambilPejabatDefault();
        $wadek2 = $pejabatDefault['wadek2'];
        $dekan = $pejabatDefault['dekan'];

        $daftarPejabat = User::query()
            ->where('is_aktif', true)
            ->with(['peran', 'unit'])
            ->orderBy('nama_lengkap')
            ->get()
            ->map(function (User $u) {
                $jabatan = $u->peran?->nama_peran ?? 'Pegawai/Dosen';
                if ($u->isWadek2()) {
                    $jabatan = 'Wakil Dekan II';
                } elseif ($u->isDekan()) {
                    $jabatan = 'Dekan Fakultas Teknologi Informasi';
                } elseif ($u->hasRole('pemohon') && $u->unit) {
                    $jabatan = 'Ketua ' . $u->unit->nama_unit;
                } elseif ($u->hasRole('kepala-kantor')) {
                    $jabatan = 'Kepala Kantor Fakultas Teknologi Informasi';
                } elseif ($u->isKasiAset()) {
                    $jabatan = 'Kasi Keuangan dan Aset';
                }

                return [
                    'id_pengguna' => $u->id_pengguna,
                    'nama' => $u->nama_lengkap,
                    'nip' => $u->nip ?? '',
                    'jabatan' => $jabatan,
                    'unit' => $u->unit
                        ? "{$u->unit->nama_unit}, Fakultas Teknologi Informasi Universitas Andalas"
                        : 'Fakultas Teknologi Informasi Universitas Andalas',
                    'peran' => $u->peran?->nama_peran ?? '',
                ];
            })
            ->values();

        $queryBast = BeritaAcara::query()
            ->with([
                'items.aset',
                'penerimaan.vendor',
                'penerimaan.pengajuan.pemohon.unit',
                'pengajuan.pemohon.unit',
                'pengajuan.itemPenghapusan',
                'dokumen.pengunggah',
                'pembuat',
            ]);

        if ($request->filled('q')) {
            $q = trim($request->q);
            $queryBast->where(function ($sub) use ($q) {
                $sub->where('nomor_bast', 'like', "%{$q}%")
                    ->orWhere('judul_bast', 'like', "%{$q}%")
                    ->orWhere('pihak_pertama', 'like', "%{$q}%")
                    ->orWhere('pihak_kedua', 'like', "%{$q}%")
                    ->orWhere('keterangan', 'like', "%{$q}%")
                    ->orWhereHas('penerimaan', fn ($qp) => $qp->where('nomor_nota', 'like', "%{$q}%"))
                    ->orWhereHas('pengajuan', fn ($qj) => $qj->where('nomor_pengajuan', 'like', "%{$q}%"))
                    ->orWhereHas('items', fn ($qi) => $qi->where('nama_barang', 'like', "%{$q}%")->orWhere('kode_aset', 'like', "%{$q}%"));
            });
        }

        if ($request->filled('jenis') && $request->jenis !== 'semua') {
            if ($request->jenis === 'penjualan') {
                $queryBast->whereIn('jenis_bast', ['penjualan', 'lelang']);
            } elseif ($request->jenis === 'pengembalian') {
                $queryBast->whereIn('jenis_bast', ['pengembalian', 'penghapusan']);
            } else {
                $queryBast->where('jenis_bast', $request->jenis);
            }
        }

        if ($request->filled('tahun') && $request->tahun !== 'semua') {
            $queryBast->whereYear('tanggal_bast', (int) $request->tahun);
        }

        if ($request->filled('status') && $request->status !== 'semua') {
            $queryBast->where('status', $request->status);
        }

        $daftarBast = $queryBast->orderByDesc('id_bast')
            ->paginate(10)
            ->withQueryString();

        $daftarBast->getCollection()->transform(function (BeritaAcara $item) {
            $item->setAttribute(
                'keterangan_ringkas',
                $this->bastDocumentService->susunKeteranganRingkas($item)
            );

            $item->items->each(function (BeritaAcaraItem $bi) {
                $bi->spesifikasi = self::bersihkanSpesifikasi($bi->spesifikasi, $bi->aset?->merek_tipe);
            });

            return $item;
        });

        // 2A. Penerimaan Pengadaan & Penerimaan Hibah Langsung yang belum memiliki BAST
        $semuaPenerimaanSiap = PenerimaanAset::query()
            ->whereDoesntHave('beritaAcara')
            ->with([
                'pengajuan.pemohon.unit',
                'vendor',
                'itemPenerimaan.itemPengadaan.kategori',
                'itemPenerimaan.kategori',
                'itemPenerimaan.aset',
            ])
            ->orderByDesc('id_penerimaan')
            ->get();

        $formatItemPenerimaan = function (PenerimaanAset $pen) {
            $baris = [];
            $tahunTerima = $pen->tanggal_terima ? $pen->tanggal_terima->format('Y') : date('Y');

            foreach ($pen->itemPenerimaan as $it) {
                $namaBarang = $it->nama_barang ?: ($it->itemPengadaan?->nama_barang ?? 'Barang Penerimaan');
                $spesifikasi = $it->spesifikasi_diterima ?: ($it->itemPengadaan?->spesifikasi ?? '-');
                $hargaEst = $it->harga_satuan
                    ?? ($it->itemPengadaan && $it->itemPengadaan->jumlah > 0
                        ? round((float) $it->itemPengadaan->estimasi_anggaran / $it->itemPengadaan->jumlah, 2)
                        : null);

                if ($it->aset && $it->aset->count() > 0) {
                    foreach ($it->aset as $asetUnit) {
                        $baris[] = [
                            'id_aset' => $asetUnit->id_aset,
                            'kode_aset' => $asetUnit->kode_aset ?? '',
                            'nama_barang' => $asetUnit->nama_barang ?: $namaBarang,
                            'spesifikasi' => $spesifikasi,
                            'nomor_seri' => $asetUnit->nomor_seri ?? '',
                            'tahun_pembuatan' => (string) ($asetUnit->tahun_perolehan ?? $tahunTerima),
                            'tahun_perolehan' => (string) ($asetUnit->tahun_perolehan ?? $tahunTerima),
                            'nilai_perolehan' => $asetUnit->harga_perolehan ?? $hargaEst ?? '',
                            'jumlah' => 1,
                            'satuan' => 'unit',
                            'kondisi' => $asetUnit->kondisi ?? 'baik',
                            'keterangan' => $it->catatan_kekurangan,
                        ];
                    }
                } else {
                    $baris[] = [
                        'id_aset' => null,
                        'kode_aset' => '',
                        'nama_barang' => $namaBarang,
                        'spesifikasi' => $spesifikasi,
                        'nomor_seri' => '',
                        'tahun_pembuatan' => $tahunTerima,
                        'tahun_perolehan' => $tahunTerima,
                        'nilai_perolehan' => $hargaEst ?? '',
                        'jumlah' => $it->jumlah_diterima ?? 1,
                        'satuan' => 'unit',
                        'kondisi' => 'baik',
                        'keterangan' => $it->catatan_kekurangan,
                    ];
                }
            }

            return $baris;
        };

        // Serah terima barang pengadaan: Default sesuai SOP FTI (Wadek II → Pemohon / Ketua Departemen)
        $penerimaanPengadaanSiap = $semuaPenerimaanSiap
            ->filter(fn (PenerimaanAset $pen) => ($pen->jenis_penerimaan ?? 'pengadaan') !== 'hibah')
            ->values()
            ->map(function (PenerimaanAset $pen) use ($formatItemPenerimaan, $wadek2) {
                $tanpaVendor = ! $pen->vendor;
                $sumberLabel = $pen->vendor?->nama_vendor ?? ($pen->pemberi_barang ?: 'Tanpa Vendor');
                $metodeInfo = $pen->metode_perolehan ? " • Metode: {$pen->metode_perolehan}" : '';
                $pemohon = $pen->pengajuan?->pemohon;
                $unitPemohon = $pemohon?->unit?->nama_unit;

                return [
                    'jenis' => 'penerimaan',
                    'format_template' => 'serah_terima',
                    'judul_default' => 'BERITA ACARA SERAH TERIMA (BAST)',
                    'ref_tipe' => 'penerimaan',
                    'id_referensi' => 'pen-' . $pen->id_penerimaan,
                    'id_penerimaan' => $pen->id_penerimaan,
                    'id_pengajuan' => $pen->id_pengajuan,
                    'tanpa_vendor' => $tanpaVendor,
                    'nomor_referensi' => $pen->nomor_nota,
                    'label' => "Serah Terima Pengadaan: {$pen->nomor_nota} — {$sumberLabel}{$metodeInfo}",
                    'tanggal' => $pen->tanggal_terima?->toDateString(),
                    'pihak_pertama_default' => $wadek2['nama'],
                    'pihak_pertama_nip_default' => $wadek2['nip'],
                    'pihak_pertama_jabatan_default' => $wadek2['jabatan'],
                    'pihak_pertama_unit_default' => $wadek2['unit'],
                    'pihak_pertama_selaku_default' => 'Penanggung Jawab Barang Milik UNAND',
                    'pihak_kedua_default' => $pemohon?->nama_lengkap ?? '',
                    'pihak_kedua_nip_default' => $pemohon?->nip ?? '',
                    'pihak_kedua_jabatan_default' => $unitPemohon ? "Ketua {$unitPemohon}" : 'Pemohon / Unit Penerima',
                    'pihak_kedua_unit_default' => 'Fakultas Teknologi Informasi Universitas Andalas',
                    'pihak_kedua_selaku_default' => 'Pemegang/Pengguna Barang Milik UNAND',
                    'dasar_hukum_default' => self::DASAR_HUKUM_DEFAULT,
                    'keterangan_default' => "serah terima barang pengadaan berdasarkan Nota {$pen->nomor_nota}"
                        . ($pen->metode_perolehan ? ", metode perolehan {$pen->metode_perolehan}" : ''),
                    'items' => $formatItemPenerimaan($pen),
                ];
            });

        // Barang Hibah Masuk: Pemberi Hibah (Pihak Pertama) → Wakil Dekan II (Pihak Kedua / Penerima)
        $hibahMasukSiap = $semuaPenerimaanSiap
            ->filter(fn (PenerimaanAset $pen) => ($pen->jenis_penerimaan ?? '') === 'hibah')
            ->values()
            ->map(function (PenerimaanAset $pen) use ($formatItemPenerimaan, $wadek2) {
                $tanpaVendor = ! $pen->vendor;
                $pemberi = $pen->vendor?->nama_vendor ?? ($pen->pemberi_barang ?: 'Pemberi Hibah');

                return [
                    'jenis' => 'hibah',
                    'format_template' => 'serah_terima',
                    'judul_default' => 'BERITA ACARA SERAH TERIMA BARANG HIBAH',
                    'ref_tipe' => 'penerimaan',
                    'id_referensi' => 'pen-' . $pen->id_penerimaan,
                    'id_penerimaan' => $pen->id_penerimaan,
                    'id_pengajuan' => null,
                    'tanpa_vendor' => $tanpaVendor,
                    'nomor_referensi' => $pen->nomor_nota,
                    'label' => "Hibah Masuk (Tanpa Pengajuan): {$pen->nomor_nota} — {$pemberi}",
                    'tanggal' => $pen->tanggal_terima?->toDateString(),
                    'pihak_pertama_default' => $pen->vendor?->nama_vendor ?? ($pen->pemberi_barang ?: ''),
                    'pihak_pertama_nip_default' => '',
                    'pihak_pertama_jabatan_default' => 'Pemberi Hibah',
                    'pihak_pertama_unit_default' => $pen->pemberi_barang ?: ($pen->vendor?->nama_vendor ?? ''),
                    'pihak_pertama_selaku_default' => 'Pihak Pemberi Barang Hibah',
                    'pihak_kedua_default' => $wadek2['nama'],
                    'pihak_kedua_nip_default' => $wadek2['nip'],
                    'pihak_kedua_jabatan_default' => $wadek2['jabatan'],
                    'pihak_kedua_unit_default' => $wadek2['unit'],
                    'pihak_kedua_selaku_default' => 'Penanggung Jawab Barang Milik UNAND (Penerima Hibah)',
                    'dasar_hukum_default' => self::DASAR_HUKUM_DEFAULT,
                    'keterangan_default' => "penerimaan langsung barang hibah berdasarkan dokumen {$pen->nomor_nota}"
                        . ($pen->metode_perolehan ? ", metode perolehan {$pen->metode_perolehan}" : ''),
                    'items' => $formatItemPenerimaan($pen),
                ];
            });

        // 2B. Mutasi selesai yang belum memiliki BAST
        $mutasiSiap = Pengajuan::query()
            ->where('jenis_pengajuan', 'mutasi')
            ->where('status', 'selesai')
            ->whereDoesntHave('beritaAcara')
            ->with([
                'pemohon.unit',
                'itemMutasi.aset.kategori',
                'itemMutasi.ruanganAsal.gedung',
                'itemMutasi.ruanganTujuan.gedung',
                'itemMutasi.penanggungJawabAsal.unit',
                'itemMutasi.penanggungJawabTujuan.unit',
            ])
            ->orderByDesc('id_pengajuan')
            ->get()
            ->map(function (Pengajuan $p) {
                $itemPertama = $p->itemMutasi->first();
                $ruanganAsal = $itemPertama?->ruanganAsal?->nama_ruangan ?? $p->pemohon?->unit?->nama_unit ?? 'Unit Asal';
                $ruanganTujuan = $itemPertama?->ruanganTujuan?->nama_ruangan ?? 'Unit Tujuan';
                $pjAsal = $itemPertama?->penanggungJawabAsal ?? $p->pemohon;
                $kandidatPjBaru = $itemPertama?->penanggungJawabTujuan;
                if ($kandidatPjBaru && $pjAsal && (int) $kandidatPjBaru->id_pengguna === (int) $pjAsal->id_pengguna) {
                    $kandidatPjBaru = null;
                }
                if (! $kandidatPjBaru && $p->pemohon && (! $pjAsal || (int) $p->pemohon->id_pengguna !== (int) $pjAsal->id_pengguna)) {
                    $kandidatPjBaru = $p->pemohon;
                }
                $pjBaru = $kandidatPjBaru;

                return [
                    'jenis' => 'mutasi',
                    'format_template' => 'serah_terima',
                    'judul_default' => 'BERITA ACARA SERAH TERIMA MUTASI ASET',
                    'ref_tipe' => 'pengajuan',
                    'id_referensi' => 'peng-' . $p->id_pengajuan,
                    'id_penerimaan' => null,
                    'id_pengajuan' => $p->id_pengajuan,
                    'tanpa_vendor' => true,
                    'nomor_referensi' => $p->nomor_pengajuan,
                    'label' => "Mutasi: {$p->nomor_pengajuan} ({$ruanganAsal} → {$ruanganTujuan})",
                    'tanggal' => now()->toDateString(),
                    'pihak_pertama_default' => $pjAsal?->nama_lengkap ?? '',
                    'pihak_pertama_nip_default' => $pjAsal?->nip ?? '',
                    'pihak_pertama_jabatan_default' => $pjAsal?->unit ? "Penanggung Jawab Asal ({$pjAsal->unit->nama_unit})" : 'Penanggung Jawab Asal',
                    'pihak_pertama_unit_default' => 'Fakultas Teknologi Informasi Universitas Andalas',
                    'pihak_pertama_selaku_default' => "Penanggung Jawab Barang Asal ({$ruanganAsal})",
                    'pihak_kedua_default' => $pjBaru?->nama_lengkap ?? '',
                    'pihak_kedua_nip_default' => $pjBaru?->nip ?? '',
                    'pihak_kedua_jabatan_default' => 'Penanggung Jawab Penerima',
                    'pihak_kedua_unit_default' => $ruanganTujuan . ', Fakultas Teknologi Informasi Universitas Andalas',
                    'pihak_kedua_selaku_default' => "Pemegang/Pengguna Barang Tujuan ({$ruanganTujuan})",
                    'dasar_hukum_default' => self::DASAR_HUKUM_DEFAULT,
                    'keterangan_default' => "Pemindahan fisik aset berdasarkan pengajuan mutasi {$p->nomor_pengajuan}",
                    'items' => $p->itemMutasi->map(function ($it) {
                        return [
                            'id_aset' => $it->id_aset,
                            'kode_aset' => $it->aset?->kode_aset ?? '',
                            'nama_barang' => $it->aset?->nama_barang ?? 'Aset Mutasi',
                            'spesifikasi' => self::bersihkanSpesifikasi($it->aset?->spesifikasi, $it->aset?->merek_tipe) ?: '-',
                            'nomor_seri' => $it->aset?->nomor_seri ?? '',
                            'tahun_pembuatan' => (string) ($it->aset?->tahun_perolehan ?? ''),
                            'tahun_perolehan' => (string) ($it->aset?->tahun_perolehan ?? ''),
                            'nilai_perolehan' => $it->aset?->harga_perolehan ?? '',
                            'jumlah' => 1,
                            'satuan' => 'unit',
                            'kondisi' => $it->aset?->kondisi ?? 'baik',
                            'keterangan' => "Mutasi ke {$it->ruanganTujuan?->nama_ruangan}",
                        ];
                    }),
                ];
            });

        // 2C. Pengembalian Aset ke Fakultas / Tindak Lanjut (Kadep → Wadek II) & Lelang / Transfer Keluar
        $pengembalianDanPenghapusanSelesai = Pengajuan::query()
            ->whereIn('jenis_pengajuan', ['penghapusan', 'pengembalian'])
            ->where('status', 'selesai')
            ->whereDoesntHave('beritaAcara')
            ->with([
                'pemohon.unit',
                'itemPenghapusan.aset.kategori',
            ])
            ->orderByDesc('id_pengajuan')
            ->get()
            ->map(function (Pengajuan $p) use ($wadek2, $dekan) {
                $itemPertama = $p->itemPenghapusan->first();
                $jalur = $itemPertama?->jalur_penghapusan ?? 'pengembalian';
                $isHibahKeluar = in_array($jalur, ['hibah_luar', 'hibah', 'sharing_internal'], true);
                $isLelang = in_array($jalur, ['dilelang', 'penjualan_lelang', 'penjualan'], true);

                $jenisBast = $isHibahKeluar ? 'transfer_keluar' : ($isLelang ? 'penjualan' : 'pengembalian');
                $unitPengusul = $p->pemohon?->unit?->nama_unit ?? 'Departemen Pengusul';
                $namaKadep = $p->pemohon?->nama_lengkap ?? '';

                if ($isHibahKeluar) {
                    $formatTemplate = 'transfer_keluar';
                    $judulDefault = 'BERITA ACARA TRANSFER KELUAR DAN TRANSFER MASUK BARANG MILIK UNAND DARI FAKULTAS TEKNOLOGI INFORMASI';
                    $p1Nama = $dekan['nama'];
                    $p1Nip = $dekan['nip'];
                    $p1Jabatan = $dekan['jabatan'];
                    $p1Unit = $dekan['unit'];
                    $p1Selaku = 'Penanggung Jawab Barang Milik UNAND pada Unit Kerja Fakultas Teknologi Informasi';
                    $p2Nama = $itemPertama?->pihak_penerima ?: '';
                    $p2Nip = '';
                    $p2Jabatan = 'Pimpinan / Pengelola Unit Penerima';
                    $p2Unit = $itemPertama?->pihak_penerima ?: '';
                    $p2Selaku = 'Pengelola Barang Milik UNAND';
                    $label = "Transfer Keluar / Hibah Keluar: {$p->nomor_pengajuan}";
                    $ketDefault = "Transfer keluar / pelepasan aset via {$jalur} ({$p->nomor_pengajuan})";
                } elseif ($isLelang) {
                    $hargaLelang = $itemPertama?->nilai_penjualan
                        ? 'Rp ' . number_format((float) $itemPertama->nilai_penjualan, 0, ',', '.')
                        : '-';
                    $formatTemplate = 'serah_terima';
                    $judulDefault = 'BERITA ACARA SERAH TERIMA ASET LELANG';
                    $p1Nama = $wadek2['nama'];
                    $p1Nip = $wadek2['nip'];
                    $p1Jabatan = $wadek2['jabatan'];
                    $p1Unit = $wadek2['unit'];
                    $p1Selaku = 'Penanggung Jawab Barang Milik UNAND';
                    $p2Nama = $itemPertama?->pihak_penerima ?: '';
                    $p2Nip = '';
                    $p2Jabatan = 'Pihak Penerima / Pelaksana Lelang';
                    $p2Unit = '';
                    $p2Selaku = 'Pihak Penerima Barang Lelang';
                    $label = "Lelang Aset: {$p->nomor_pengajuan} (Harga Lelang: {$hargaLelang})";
                    $ketDefault = "Berita acara penetapan lelang aset {$p->nomor_pengajuan} dengan Harga Lelang {$hargaLelang}";
                } else {
                    $tindakLanjutLabel = match ($jalur) {
                        'dihapus' => 'Dihapuskan',
                        'diperbaiki' => 'Diperbaiki Fakultas',
                        'disimpan_gudang' => 'Disimpan di Gudang Fakultas',
                        default => ucfirst(str_replace('_', ' ', $jalur)),
                    };
                    $formatTemplate = 'serah_terima';
                    $judulDefault = 'BERITA ACARA PENGEMBALIAN BARANG MILIK UNAND';
                    $p1Nama = $namaKadep;
                    $p1Nip = $p->pemohon?->nip ?? '';
                    $p1Jabatan = "Ketua {$unitPengusul}";
                    $p1Unit = 'Fakultas Teknologi Informasi Universitas Andalas';
                    $p1Selaku = 'Pemegang/Pengguna Barang Milik UNAND';
                    $p2Nama = $wadek2['nama'];
                    $p2Nip = $wadek2['nip'];
                    $p2Jabatan = $wadek2['jabatan'];
                    $p2Unit = $wadek2['unit'];
                    $p2Selaku = 'Penanggung Jawab Barang Milik UNAND';
                    $label = "Pengembalian ke Fakultas: {$p->nomor_pengajuan} ({$tindakLanjutLabel})";
                    $ketDefault = "pengembalian aset dari {$unitPengusul} ke Fakultas berdasarkan Pengajuan {$p->nomor_pengajuan}, tindak lanjut {$tindakLanjutLabel}";
                }

                return [
                    'jenis' => $jenisBast,
                    'format_template' => $formatTemplate,
                    'judul_default' => $judulDefault,
                    'ref_tipe' => 'pengajuan',
                    'id_referensi' => 'peng-' . $p->id_pengajuan,
                    'id_penerimaan' => null,
                    'id_pengajuan' => $p->id_pengajuan,
                    'tanpa_vendor' => true,
                    'nomor_referensi' => $p->nomor_pengajuan,
                    'label' => $label,
                    'tanggal' => now()->toDateString(),
                    'pihak_pertama_default' => $p1Nama,
                    'pihak_pertama_nip_default' => $p1Nip,
                    'pihak_pertama_jabatan_default' => $p1Jabatan,
                    'pihak_pertama_unit_default' => $p1Unit,
                    'pihak_pertama_selaku_default' => $p1Selaku,
                    'pihak_kedua_default' => $p2Nama,
                    'pihak_kedua_nip_default' => $p2Nip,
                    'pihak_kedua_jabatan_default' => $p2Jabatan,
                    'pihak_kedua_unit_default' => $p2Unit,
                    'pihak_kedua_selaku_default' => $p2Selaku,
                    'dasar_hukum_default' => self::DASAR_HUKUM_DEFAULT,
                    'keterangan_default' => $ketDefault,
                    'items' => $p->itemPenghapusan->map(function ($it) use ($p) {
                        return [
                            'id_aset' => $it->id_aset,
                            'kode_aset' => $it->aset?->kode_aset ?? '',
                            'nama_barang' => $it->aset?->nama_barang ?? 'Aset',
                            'spesifikasi' => self::bersihkanSpesifikasi($it->aset?->spesifikasi, $it->aset?->merek_tipe) ?: '-',
                            'nomor_seri' => $it->aset?->nomor_seri ?? '',
                            'tahun_pembuatan' => (string) ($it->aset?->tahun_perolehan ?? ''),
                            'tahun_perolehan' => (string) ($it->aset?->tahun_perolehan ?? ''),
                            'nilai_perolehan' => $it->nilai_penjualan ?? $it->aset?->harga_perolehan ?? '',
                            'jumlah' => 1,
                            'satuan' => 'unit',
                            'kondisi' => $it->aset?->kondisi === 'baik' && str_contains(strtolower((string) $p->keterangan), 'rusak')
                                ? 'kurang_baik'
                                : ($it->aset?->kondisi ?? 'rusak_berat'),
                            'keterangan' => $it->jalur_penghapusan ? "Tindak lanjut: {$it->jalur_penghapusan}" : null,
                        ];
                    }),
                ];
            });

        $transaksiSiapBast = [
            'penerimaan' => $penerimaanPengadaanSiap,
            'hibah' => $hibahMasukSiap,
            'mutasi' => $mutasiSiap,
            'pengembalian' => $pengembalianDanPenghapusanSelesai->where('jenis', 'pengembalian')->values(),
            'transfer_keluar' => $pengembalianDanPenghapusanSelesai->where('jenis', 'transfer_keluar')->values(),
            'penjualan' => $pengembalianDanPenghapusanSelesai->where('jenis', 'penjualan')->values(),
            'manual' => [],
        ];

        $statistik = [
            'total_bast' => BeritaAcara::count(),
            'draf_menunggu' => BeritaAcara::where('status', 'draft')->count(),
            'arsip_selesai' => BeritaAcara::where('status', 'selesai')->count(),
            'penerimaan' => BeritaAcara::where('jenis_bast', 'penerimaan')->count(),
            'mutasi' => BeritaAcara::where('jenis_bast', 'mutasi')->count(),
            'hibah' => BeritaAcara::where('jenis_bast', 'hibah')->count(),
            'pengembalian' => BeritaAcara::whereIn('jenis_bast', ['pengembalian', 'penghapusan'])->count(),
            'transfer_keluar' => BeritaAcara::where('jenis_bast', 'transfer_keluar')->count(),
            'penjualan' => BeritaAcara::whereIn('jenis_bast', ['penjualan', 'lelang'])->count(),
        ];

        $daftarAset = Aset::query()
            ->select([
                'id_aset',
                'kode_aset',
                'nama_barang',
                'merek_tipe',
                'nomor_seri',
                'spesifikasi',
                'tahun_perolehan',
                'harga_perolehan',
                'kondisi',
                'status_aset',
            ])
            ->orderBy('nama_barang')
            ->orderBy('kode_aset')
            ->get()
            ->map(function (Aset $aset) {
                $spesifikasiCatatan = '';
                $tanggalPerolehanMeta = '';

                if ($aset->spesifikasi) {
                    $decoded = json_decode($aset->spesifikasi, true);
                    if (is_array($decoded)) {
                        $spesifikasiCatatan = trim((string) ($decoded['catatan'] ?? ''));
                        $tanggalPerolehanMeta = trim((string) ($decoded['tanggal_perolehan'] ?? ''));
                    } else {
                        $spesifikasiCatatan = trim((string) $aset->spesifikasi);
                    }
                }

                $merekTipe = trim((string) ($aset->merek_tipe ?? ''));
                if ($merekTipe !== '' && $spesifikasiCatatan !== '' && stripos($spesifikasiCatatan, $merekTipe) !== false) {
                    $spesifikasiGabungan = $spesifikasiCatatan;
                } else {
                    $spesifikasiGabungan = trim(implode(' - ', array_filter([$merekTipe, $spesifikasiCatatan])));
                }

                $tahunStr = $aset->tahun_perolehan ? (string) $aset->tahun_perolehan : '';
                $tahunPerolehanField = ($tanggalPerolehanMeta !== '' && mb_strlen($tanggalPerolehanMeta) <= 30)
                    ? $tanggalPerolehanMeta
                    : $tahunStr;

                $harga = $aset->harga_perolehan !== null ? (float) $aset->harga_perolehan : '';
                if (is_float($harga) && floor($harga) === $harga) {
                    $harga = (int) $harga;
                }

                return [
                    'id_aset' => $aset->id_aset,
                    'kode_aset' => (string) ($aset->kode_aset ?? ''),
                    'nama_barang' => (string) ($aset->nama_barang ?? ''),
                    'merek_tipe' => $merekTipe,
                    'spesifikasi' => $spesifikasiGabungan,
                    'nomor_seri' => trim((string) ($aset->nomor_seri ?? '')),
                    'tahun_pembuatan' => $tahunStr,
                    'tahun_perolehan' => $tahunPerolehanField,
                    'nilai_perolehan' => $harga,
                    'kondisi' => in_array($aset->kondisi, ['baik', 'kurang_baik', 'rusak_berat'], true)
                        ? $aset->kondisi
                        : 'baik',
                    'status_aset' => (string) ($aset->status_aset ?? 'aktif'),
                ];
            })
            ->values();

        return Inertia::render('Bast/Index', [
            'daftarBast' => $daftarBast,
            'transaksiSiapBast' => $transaksiSiapBast,
            'pejabatDefault' => $pejabatDefault,
            'daftarPejabat' => $daftarPejabat,
            'daftarAset' => $daftarAset,
            'statistik' => $statistik,
            'filters' => [
                'q' => $request->input('q', ''),
                'jenis' => $request->input('jenis', 'semua'),
                'tahun' => $request->input('tahun', 'semua'),
                'status' => $request->input('status', 'semua'),
            ],
        ]);
    }

    /**
     * Susun dan simpan Draf BAST baru (Langkah 1).
     */
    public function store(StoreBastRequest $request): RedirectResponse
    {
        $user = $request->user();

        $bast = DB::transaction(function () use ($request, $user) {
            $tahun = Carbon::parse($request->tanggal_bast)->format('Y');
            $nomorBast = $request->filled('nomor_bast')
                ? trim((string) $request->nomor_bast)
                : $this->generateNomorBast($tahun);

            $idPengajuan = $request->filled('id_pengajuan') ? (int) $request->id_pengajuan : null;
            $idPenerimaan = $request->filled('id_penerimaan') ? (int) $request->id_penerimaan : null;

            if (in_array($request->jenis_bast, ['penerimaan', 'hibah'], true) && $idPenerimaan) {
                if (BeritaAcara::query()->where('id_penerimaan', $idPenerimaan)->exists()) {
                    throw ValidationException::withMessages([
                        'id_penerimaan' => 'BAST untuk transaksi penerimaan ini sudah pernah dibuat.',
                    ]);
                }
                if (empty($idPengajuan)) {
                    $penerimaan = PenerimaanAset::find($idPenerimaan);
                    $idPengajuan = $penerimaan?->id_pengajuan;
                }
            } elseif (in_array($request->jenis_bast, ['mutasi', 'pengembalian', 'penghapusan'], true) && $idPengajuan) {
                $pengajuanSumber = Pengajuan::find($idPengajuan);
                if (! $pengajuanSumber || $pengajuanSumber->status !== 'selesai') {
                    throw ValidationException::withMessages([
                        'id_pengajuan' => 'BAST hanya dapat dibuat setelah pengajuan mutasi/penghapusan selesai dieksekusi oleh Operator.',
                    ]);
                }
                if (BeritaAcara::query()->where('id_pengajuan', $idPengajuan)->where('jenis_bast', $request->jenis_bast)->exists()) {
                    throw ValidationException::withMessages([
                        'id_pengajuan' => 'BAST untuk pengajuan ini sudah pernah dibuat.',
                    ]);
                }
            }

            $formatTemplate = $request->input('format_template')
                ?: ($request->jenis_bast === 'transfer_keluar' ? 'transfer_keluar' : 'serah_terima');

            $bast = new BeritaAcara();
            $bast->nomor_bast = $nomorBast;
            $bast->jenis_bast = $request->jenis_bast;
            $bast->judul_bast = $request->filled('judul_bast') ? trim((string) $request->judul_bast) : null;
            $bast->format_template = $formatTemplate;
            $bast->tanggal_bast = Carbon::parse($request->tanggal_bast);

            $bast->pihak_pertama = trim((string) $request->pihak_pertama);
            $bast->pihak_pertama_nip = $request->filled('pihak_pertama_nip') ? trim((string) $request->pihak_pertama_nip) : null;
            $bast->pihak_pertama_jabatan = $request->filled('pihak_pertama_jabatan') ? trim((string) $request->pihak_pertama_jabatan) : null;
            $bast->pihak_pertama_unit = $request->filled('pihak_pertama_unit') ? trim((string) $request->pihak_pertama_unit) : null;
            $bast->pihak_pertama_selaku = $request->filled('pihak_pertama_selaku') ? trim((string) $request->pihak_pertama_selaku) : null;

            $bast->pihak_kedua = trim((string) $request->pihak_kedua);
            $bast->pihak_kedua_nip = $request->filled('pihak_kedua_nip') ? trim((string) $request->pihak_kedua_nip) : null;
            $bast->pihak_kedua_jabatan = $request->filled('pihak_kedua_jabatan') ? trim((string) $request->pihak_kedua_jabatan) : null;
            $bast->pihak_kedua_unit = $request->filled('pihak_kedua_unit') ? trim((string) $request->pihak_kedua_unit) : null;
            $bast->pihak_kedua_selaku = $request->filled('pihak_kedua_selaku') ? trim((string) $request->pihak_kedua_selaku) : null;

            $bast->id_pengajuan = $idPengajuan;
            $bast->id_penerimaan = $idPenerimaan;
            $bast->id_dokumen = null;

            $bast->forceFill([
                'status' => 'draft',
                'keterangan' => $request->keterangan,
                'dasar_hukum' => $request->filled('dasar_hukum') ? trim((string) $request->dasar_hukum) : null,
                'ketentuan' => $request->filled('ketentuan') ? trim((string) $request->ketentuan) : null,
                'tampilkan_mengetahui' => (bool) $request->boolean('tampilkan_mengetahui', false),
                'mengetahui_nama' => $request->filled('mengetahui_nama') ? trim((string) $request->mengetahui_nama) : null,
                'mengetahui_nip' => $request->filled('mengetahui_nip') ? trim((string) $request->mengetahui_nip) : null,
                'mengetahui_jabatan' => $request->filled('mengetahui_jabatan') ? trim((string) $request->mengetahui_jabatan) : null,
                'id_pembuat' => $user->id_pengguna,
            ]);

            $bast->save();

            foreach ($request->items as $item) {
                BeritaAcaraItem::create([
                    'id_bast' => $bast->id_bast,
                    'id_aset' => $item['id_aset'] ?? null,
                    'kode_aset' => $item['kode_aset'] ?? null,
                    'nama_barang' => $item['nama_barang'],
                    'spesifikasi' => self::bersihkanSpesifikasi($item['spesifikasi'] ?? null) ?: null,
                    'nomor_seri' => $item['nomor_seri'] ?? null,
                    'tahun_pembuatan' => $item['tahun_pembuatan'] ?? null,
                    'tahun_perolehan' => $item['tahun_perolehan'] ?? null,
                    'nilai_perolehan' => isset($item['nilai_perolehan']) && $item['nilai_perolehan'] !== ''
                        ? (float) $item['nilai_perolehan']
                        : null,
                    'jumlah' => $item['jumlah'] ?? 1,
                    'satuan' => $item['satuan'] ?? 'unit',
                    'kondisi' => $item['kondisi'] ?? 'baik',
                    'keterangan' => $item['keterangan'] ?? null,
                ]);
            }

            // Tetapkan lokasi & penanggung jawab (pengusul asli) secara otomatis ke Master Aset saat BAST dibuat
            if (in_array($bast->jenis_bast, ['penerimaan', 'hibah'], true) && $bast->id_penerimaan) {
                $penerimaanBast = PenerimaanAset::with([
                    'itemPenerimaan.aset.penempatanAktif',
                    'pengajuan.riwayatStatus',
                ])->find($bast->id_penerimaan);

                if ($penerimaanBast) {
                    $idRuanganTujuan = $penerimaanBast->id_ruangan_tujuan;
                    if (empty($idRuanganTujuan) && $penerimaanBast->pengajuan) {
                        $keteranganPengajuan = (string) ($penerimaanBast->pengajuan->keterangan ?? '');
                        if (preg_match('/^Lokasi Penempatan:\s*(.+?)\s+-\s+/m', $keteranganPengajuan, $mRuang)) {
                            $idRuanganTujuan = Ruangan::where('nomor_ruangan', trim($mRuang[1]))->value('id_ruangan');
                        } elseif (preg_match('/^Lokasi Penempatan:\s*(\S+)/m', $keteranganPengajuan, $mRuang)) {
                            $idRuanganTujuan = Ruangan::where('nomor_ruangan', trim($mRuang[1]))->value('id_ruangan');
                        }
                    }

                    $idPjTujuan = $penerimaanBast->id_pengguna_pj_tujuan;
                    if (empty($idPjTujuan) && $penerimaanBast->pengajuan) {
                        $riwayatPertama = $penerimaanBast->pengajuan->riwayatStatus
                            ->sortBy('id_riwayat_status')
                            ->first();
                        $idPjTujuan = $riwayatPertama?->id_pengguna ?? $penerimaanBast->pengajuan->id_pemohon;
                    }
                    if (empty($idPjTujuan)) {
                        $idPjTujuan = $user->id_pengguna;
                    }

                    if (! empty($idRuanganTujuan) && ! empty($idPjTujuan)) {
                        foreach ($penerimaanBast->itemPenerimaan as $itemPenerimaan) {
                            foreach ($itemPenerimaan->aset as $aset) {
                                if ($aset->penempatanAktif === null) {
                                    PenempatanAset::create([
                                        'id_aset' => $aset->id_aset,
                                        'id_ruangan' => $idRuanganTujuan,
                                        'id_pengguna_pj' => $idPjTujuan,
                                        'id_item_mutasi' => null,
                                        'tanggal_mulai' => $bast->tanggal_bast ?? now(),
                                        'tanggal_selesai' => null,
                                        'keterangan' => "Penempatan otomatis setelah BAST {$bast->nomor_bast}",
                                    ]);
                                }
                            }
                        }
                    }
                }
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

        return redirect()
            ->route('bast.index')
            ->with('status', "Draf BAST {$bast->nomor_bast} berhasil disusun. Anda dapat mengunduh format PDF resmi untuk ditandatangani.");
    }

    /**
     * Perbarui Draf BAST (hanya diizinkan selama status masih draft).
     */
    public function update(StoreBastRequest $request, BeritaAcara $beritaAcara): RedirectResponse
    {
        if ($beritaAcara->status !== 'draft') {
            return redirect()
                ->route('bast.index')
                ->with('error', "BAST {$beritaAcara->nomor_bast} sudah diarsipkan final dan tidak dapat diubah.");
        }

        $user = $request->user();

        DB::transaction(function () use ($request, $user, $beritaAcara) {
            $nomorBast = $request->filled('nomor_bast')
                ? trim((string) $request->nomor_bast)
                : $beritaAcara->nomor_bast;

            $idPengajuan = $request->filled('id_pengajuan') ? $request->id_pengajuan : $beritaAcara->id_pengajuan;
            $idPenerimaan = $request->filled('id_penerimaan') ? $request->id_penerimaan : $beritaAcara->id_penerimaan;

            $formatTemplate = $request->input('format_template')
                ?: ($request->jenis_bast === 'transfer_keluar' ? 'transfer_keluar' : 'serah_terima');

            $beritaAcara->nomor_bast = $nomorBast;
            $beritaAcara->jenis_bast = $request->jenis_bast;
            $beritaAcara->judul_bast = $request->filled('judul_bast') ? trim((string) $request->judul_bast) : null;
            $beritaAcara->format_template = $formatTemplate;
            $beritaAcara->tanggal_bast = Carbon::parse($request->tanggal_bast);

            $beritaAcara->pihak_pertama = trim((string) $request->pihak_pertama);
            $beritaAcara->pihak_pertama_nip = $request->filled('pihak_pertama_nip') ? trim((string) $request->pihak_pertama_nip) : null;
            $beritaAcara->pihak_pertama_jabatan = $request->filled('pihak_pertama_jabatan') ? trim((string) $request->pihak_pertama_jabatan) : null;
            $beritaAcara->pihak_pertama_unit = $request->filled('pihak_pertama_unit') ? trim((string) $request->pihak_pertama_unit) : null;
            $beritaAcara->pihak_pertama_selaku = $request->filled('pihak_pertama_selaku') ? trim((string) $request->pihak_pertama_selaku) : null;

            $beritaAcara->pihak_kedua = trim((string) $request->pihak_kedua);
            $beritaAcara->pihak_kedua_nip = $request->filled('pihak_kedua_nip') ? trim((string) $request->pihak_kedua_nip) : null;
            $beritaAcara->pihak_kedua_jabatan = $request->filled('pihak_kedua_jabatan') ? trim((string) $request->pihak_kedua_jabatan) : null;
            $beritaAcara->pihak_kedua_unit = $request->filled('pihak_kedua_unit') ? trim((string) $request->pihak_kedua_unit) : null;
            $beritaAcara->pihak_kedua_selaku = $request->filled('pihak_kedua_selaku') ? trim((string) $request->pihak_kedua_selaku) : null;

            $beritaAcara->id_pengajuan = $idPengajuan;
            $beritaAcara->id_penerimaan = $idPenerimaan;

            $beritaAcara->forceFill([
                'keterangan' => $request->keterangan,
                'dasar_hukum' => $request->filled('dasar_hukum') ? trim((string) $request->dasar_hukum) : null,
                'ketentuan' => $request->filled('ketentuan') ? trim((string) $request->ketentuan) : null,
                'tampilkan_mengetahui' => (bool) $request->boolean('tampilkan_mengetahui', false),
                'mengetahui_nama' => $request->filled('mengetahui_nama') ? trim((string) $request->mengetahui_nama) : null,
                'mengetahui_nip' => $request->filled('mengetahui_nip') ? trim((string) $request->mengetahui_nip) : null,
                'mengetahui_jabatan' => $request->filled('mengetahui_jabatan') ? trim((string) $request->mengetahui_jabatan) : null,
            ]);

            $beritaAcara->save();

            $beritaAcara->items()->delete();
            foreach ($request->items as $item) {
                BeritaAcaraItem::create([
                    'id_bast' => $beritaAcara->id_bast,
                    'id_aset' => $item['id_aset'] ?? null,
                    'kode_aset' => $item['kode_aset'] ?? null,
                    'nama_barang' => $item['nama_barang'],
                    'spesifikasi' => self::bersihkanSpesifikasi($item['spesifikasi'] ?? null) ?: null,
                    'nomor_seri' => $item['nomor_seri'] ?? null,
                    'tahun_pembuatan' => $item['tahun_pembuatan'] ?? null,
                    'tahun_perolehan' => $item['tahun_perolehan'] ?? null,
                    'nilai_perolehan' => isset($item['nilai_perolehan']) && $item['nilai_perolehan'] !== ''
                        ? (float) $item['nilai_perolehan']
                        : null,
                    'jumlah' => $item['jumlah'] ?? 1,
                    'satuan' => $item['satuan'] ?? 'unit',
                    'kondisi' => $item['kondisi'] ?? 'baik',
                    'keterangan' => $item['keterangan'] ?? null,
                ]);
            }

            ActivityLogger::record(
                'ubah_draft_bast',
                'berita_acara',
                $beritaAcara->id_bast,
                "Memperbarui draf BAST {$beritaAcara->nomor_bast} ({$beritaAcara->jenis_bast})",
                $user->id_pengguna
            );
        });

        return redirect()
            ->route('bast.index')
            ->with('status', "Draf BAST {$beritaAcara->nomor_bast} berhasil diperbarui.");
    }

    /**
     * Hapus Draf BAST (hanya diizinkan selama status masih draft).
     */
    public function destroy(Request $request, BeritaAcara $beritaAcara): RedirectResponse
    {
        if ($beritaAcara->status !== 'draft') {
            return redirect()
                ->route('bast.index')
                ->with('error', "BAST {$beritaAcara->nomor_bast} sudah diarsipkan final dan tidak dapat dihapus.");
        }

        $user = $request->user();
        $nomorBast = $beritaAcara->nomor_bast;
        $idBast = $beritaAcara->id_bast;

        DB::transaction(function () use ($user, $beritaAcara, $nomorBast, $idBast) {
            // Rollback penempatan otomatis yang dibuat bersama draf BAST ini bila draf dibatalkan
            PenempatanAset::query()
                ->whereNull('tanggal_selesai')
                ->where('keterangan', "Penempatan otomatis setelah BAST {$nomorBast}")
                ->delete();

            $beritaAcara->items()->delete();
            $beritaAcara->delete();

            ActivityLogger::record(
                'hapus_draft_bast',
                'berita_acara',
                $idBast,
                "Menghapus draf BAST {$nomorBast}",
                $user->id_pengguna
            );
        });

        return redirect()
            ->route('bast.index')
            ->with('status', "Draf BAST {$nomorBast} berhasil dihapus.");
    }

    /**
     * Unduh atau cetak dokumen PDF BAST resmi (Langkah 2) mengikuti standar tata naskah dinas FTI UNAND.
     */
    public function cetakPdf(Request $request, BeritaAcara $beritaAcara): HttpResponse
    {
        $data = $this->bastDocumentService->siapkanDataDokumen(
            $beritaAcara,
            $this->ambilPejabatDefault()
        );

        $pdf = Pdf::loadView('pdf.bast', $data)->setPaper('a4', 'portrait');

        $namaFile = 'BAST_' . str_replace(['/', '\\', ' '], '_', $beritaAcara->nomor_bast) . '.pdf';

        if ($request->query('mode') === 'unduh') {
            return $pdf->download($namaFile);
        }

        return $pdf->stream($namaFile);
    }

    /**
     * Unggah pindaian BAST bertanda tangan dan finalisasi arsip (Langkah 3).
     */
    public function arsipkan(ArsipkanBastRequest $request, BeritaAcara $beritaAcara): RedirectResponse
    {
        if ($beritaAcara->status !== 'draft') {
            return redirect()
                ->route('bast.index')
                ->with('error', "BAST {$beritaAcara->nomor_bast} sudah diarsipkan permanen dan tidak dapat ditimpa ulang.");
        }

        $user = $request->user();

        DB::transaction(function () use ($request, $user, $beritaAcara) {
            $lockedBast = BeritaAcara::query()->with('items')->lockForUpdate()->findOrFail($beritaAcara->id_bast);
            if ($lockedBast->status !== 'draft') {
                abort(422, "BAST {$lockedBast->nomor_bast} sudah diarsipkan permanen.");
            }

            $file = $request->file('file_bast');
            $namaAsli = $file->getClientOriginalName();
            $namaSimpan = Str::uuid() . '.' . $file->getClientOriginalExtension();
            $path = $file->storeAs("dokumen/bast/{$lockedBast->id_bast}", $namaSimpan, 'public');

            $dokumen = Dokumen::create([
                'id_pengajuan' => $lockedBast->id_pengajuan,
                'id_aset' => $lockedBast->items->first()?->id_aset,
                'id_pengunggah' => $user->id_pengguna,
                'jenis_dokumen' => 'bast',
                'nama_file' => $namaAsli,
                'path_file' => $path,
                'tanggal_unggah' => now(),
            ]);

            $lockedBast->id_dokumen = $dokumen->id_dokumen;
            $keteranganLama = $lockedBast->keterangan;
            $catatanTambahan = $request->catatan_arsip ? " [Arsip: {$request->catatan_arsip}]" : '';

            $lockedBast->forceFill([
                'status' => 'selesai',
                'keterangan' => trim($keteranganLama . $catatanTambahan),
            ]);

            $lockedBast->save();

            ActivityLogger::record(
                'arsipkan_bast',
                'berita_acara',
                $lockedBast->id_bast,
                "Mengunggah berkas scan BAST bertanda tangan {$lockedBast->nomor_bast} dan memfinalisasi arsip",
                $user->id_pengguna
            );
        });

        return redirect()
            ->route('bast.index')
            ->with('status', "Berkas BAST {$beritaAcara->nomor_bast} bertanda tangan berhasil diarsipkan secara permanen.");
    }

    /**
     * Ambil profil resmi Wakil Dekan II & Dekan FTI UNAND dari tabel pengguna (dengan fallback resmi).
     *
     * @return array{wadek2: array<string, string>, dekan: array<string, string>}
     */
    private function ambilPejabatDefault(): array
    {
        $userWadek2 = User::query()
            ->where('is_aktif', true)
            ->where(function ($q) {
                $q->whereHas('peran', fn ($sq) => $sq->where('nama_peran', PeranNama::PIMPINAN_2))
                    ->orWhereHas('semuaPeran', fn ($sq) => $sq->where('nama_peran', PeranNama::PIMPINAN_2));
            })
            ->orderByDesc('id_pengguna')
            ->first();

        $userDekan = User::query()
            ->where('is_aktif', true)
            ->where(function ($q) {
                $q->whereHas('peran', fn ($sq) => $sq->where('nama_peran', PeranNama::PIMPINAN_1))
                    ->orWhereHas('semuaPeran', fn ($sq) => $sq->where('nama_peran', PeranNama::PIMPINAN_1));
            })
            ->orderByDesc('id_pengguna')
            ->first();

        return [
            'wadek2' => [
                'nama' => $userWadek2?->nama_lengkap ?? 'Husnil Kamil, M.T.',
                'nip' => $userWadek2?->nip ?? '198201182008121002',
                'jabatan' => 'Wakil Dekan II',
                'unit' => 'Fakultas Teknologi Informasi Universitas Andalas',
                'selaku' => 'Penanggung Jawab Barang Milik UNAND',
            ],
            'dekan' => [
                'nama' => $userDekan?->nama_lengkap ?? 'Prof. Dr. Lusi Susanti, S.T., M.Eng.',
                'nip' => $userDekan?->nip ?? '197608152006042040',
                'jabatan' => 'Dekan Fakultas Teknologi Informasi',
                'unit' => 'Fakultas Teknologi Informasi Universitas Andalas',
                'selaku' => 'Penanggung Jawab Barang Milik UNAND pada Unit Kerja Fakultas Teknologi Informasi',
            ],
        ];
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

    public static function bersihkanSpesifikasi(?string $spesifikasi, ?string $merekTipe = null): string
    {
        $catatan = '';
        $mentah = trim((string) ($spesifikasi ?? ''));

        if ($mentah !== '' && $mentah !== '-') {
            $decoded = json_decode($mentah, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                $catatan = trim((string) ($decoded['catatan'] ?? ''));
            } else {
                $catatan = $mentah;
            }
        }

        $merek = trim((string) ($merekTipe ?? ''));
        if ($merek !== '' && $catatan !== '' && stripos($catatan, $merek) !== false) {
            return $catatan;
        }

        return trim(implode(' - ', array_filter([$merek, $catatan])));
    }
}
