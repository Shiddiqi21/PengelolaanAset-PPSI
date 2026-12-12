<?php

namespace App\Http\Controllers;

use App\Models\PenempatanAset;
use App\Models\Ruangan;
use App\Models\User;
use App\Support\PeranNama;
use App\Support\StatusPekerjaanTeknisi;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

class KartuKendaliController extends Controller
{
    /**
     * Tampilkan lembar Daftar Inventaris Ruangan (DIR) / Kartu Kendali Ruangan resmi FTI UNAND.
     */
    public function index(Request $request): Response
    {
        $data = $this->siapkanDataDir($request);

        return Inertia::render('KartuKendali/Index', $data);
    }

    /**
     * Unduh / cetak PDF resmi Daftar Inventaris Ruangan (DIR) siap tempel di ruangan.
     */
    public function cetakPdf(Request $request): HttpResponse
    {
        $data = $this->siapkanDataDir($request);
        $mode = $request->query('mode_tabel', 'dir');

        $pdf = Pdf::loadView('pdf.dir', [
            ...$data,
            'modeTabel' => $mode === 'rinci' ? 'rinci' : 'dir',
        ])->setPaper('a4', 'portrait');

        $kode = $data['ruanganAktif']['kode_ruangan'] ?? 'FTI';
        $tahun = $data['tahunDir'];
        $namaFile = 'DIR_' . str_replace(['/', '\\', ' '], '_', $kode) . "_{$tahun}.pdf";

        if ($request->query('mode') === 'unduh') {
            return $pdf->download($namaFile);
        }

        return $pdf->stream($namaFile);
    }

    /**
     * Perbarui Kode UPB dan Unit Pemakai Barang (UPB) ruangan langsung dari halaman DIR.
     */
    public function updateIdentitas(Request $request, Ruangan $ruangan): RedirectResponse
    {
        if (
            strtoupper((string) $ruangan->nomor_ruangan) === 'MOV-01'
            || str_contains(strtolower((string) $ruangan->nama_ruangan), 'aset bergerak')
        ) {
            abort(422, 'Aset bergerak bukan ruangan fisik dan tidak memiliki Daftar Inventaris Ruangan (DIR).');
        }

        $validated = $request->validate([
            'kode_upb' => ['nullable', 'string', 'max:30'],
            'unit_pemakai' => ['nullable', 'string', 'max:150'],
        ]);

        $ruangan->update([
            'kode_upb' => filled($validated['kode_upb'] ?? null) ? trim((string) $validated['kode_upb']) : '018',
            'unit_pemakai' => filled($validated['unit_pemakai'] ?? null) ? trim((string) $validated['unit_pemakai']) : null,
        ]);

        return redirect()
            ->route('kartu-kendali.index', [
                'ruangan' => $ruangan->id_ruangan,
                'tanggal' => $request->input('tanggal') ?: null,
            ])
            ->with('status', "Identitas DIR untuk ruangan {$ruangan->nama_ruangan} berhasil diperbarui.");
    }

    /**
     * Siapkan seluruh data DIR (baik mode agregat DIR resmi maupun rincian per kode aset).
     *
     * @return array<string, mixed>
     */
    private function siapkanDataDir(Request $request): array
    {
        $daftarRuangan = Ruangan::query()
            ->with(['gedung', 'unit', 'subUnit'])
            ->where(function ($q) {
                $q->whereNull('nomor_ruangan')
                    ->orWhereRaw('UPPER(nomor_ruangan) != ?', ['MOV-01']);
            })
            ->where(function ($q) {
                $q->whereNull('nama_ruangan')
                    ->orWhereRaw('LOWER(nama_ruangan) NOT LIKE ?', ['%aset bergerak%']);
            })
            ->orderBy('nomor_ruangan')
            ->get()
            ->map(function (Ruangan $r) {
                $kode = $r->kodeRuangan();
                $label = "{$kode} • " . ($r->nama_ruangan ?: "Ruangan {$r->nomor_ruangan}");

                return [
                    'id_ruangan' => $r->id_ruangan,
                    'nomor_ruangan' => $r->nomor_ruangan,
                    'kode_ruangan' => $kode,
                    'kode_upb' => $r->kode_upb ?: '018',
                    'unit_pemakai' => $r->unit_pemakai ?: ($r->unit?->nama_unit ?? 'Fakultas Teknologi Informasi'),
                    'nama_ruangan' => $r->nama_ruangan,
                    'label' => $label,
                    'gedung' => $r->gedung?->nama_gedung ?? 'Gedung FTI',
                    'unit' => $r->unit?->nama_unit ?? 'Fakultas Teknologi Informasi',
                    'sub_unit' => $r->subUnit?->nama_sub_unit ?? '',
                ];
            });

        $idTerpilih = $request->query('ruangan') ?? $request->query('id_ruangan');

        $ruanganAktif = null;
        if ($idTerpilih) {
            $ruanganAktif = $daftarRuangan->firstWhere('id_ruangan', (int) $idTerpilih);
        }

        if (! $ruanganAktif && $daftarRuangan->isNotEmpty()) {
            $labSi = $daftarRuangan->firstWhere('kode_ruangan', 'FTI-201');
            $ruanganDenganAset = PenempatanAset::query()
                ->whereNull('tanggal_selesai')
                ->value('id_ruangan');

            $ruanganAktif = $labSi
                ?? $daftarRuangan->firstWhere('id_ruangan', $ruanganDenganAset)
                ?? $daftarRuangan->first();
        }

        // Tanggal posisi DIR (default hari ini). Dipakai juga sebagai titik waktu "snapshot" riwayat.
        $tanggalCarbon = $request->filled('tanggal')
            ? Carbon::parse($request->query('tanggal'))
            : Carbon::now();

        // Mode arsip aktif bila tanggal yang dipilih sudah lewat (sebelum hari ini).
        $modeArsip = $tanggalCarbon->copy()->startOfDay()->lt(Carbon::today());
        $batasWaktu = $modeArsip ? $tanggalCarbon->copy()->endOfDay() : Carbon::now();

        // Snapshot riwayat penempatan: aset yang SUDAH masuk ruangan pada tanggal tsb
        // dan BELUM keluar (tanggal_selesai kosong atau setelah tanggal tsb).
        $penempatan = $ruanganAktif
            ? PenempatanAset::query()
                ->where('id_ruangan', $ruanganAktif['id_ruangan'])
                ->where(function ($q) use ($batasWaktu) {
                    $q->whereNull('tanggal_mulai')
                        ->orWhere('tanggal_mulai', '<=', $batasWaktu);
                })
                ->where(function ($q) use ($batasWaktu) {
                    $q->whereNull('tanggal_selesai')
                        ->orWhere('tanggal_selesai', '>', $batasWaktu);
                })
                ->with(['aset.kategori', 'aset.perbaikan', 'penanggungJawab'])
                ->get()
            : collect();

        $pjUser = $penempatan->first()?->penanggungJawab
            ?? User::query()
                ->where('is_aktif', true)
                ->whereHas('semuaPeran', fn ($q) => $q->where('nama_peran', PeranNama::PEMOHON))
                ->first();
        $namaPj = $pjUser?->nama_lengkap ?? '-';

        // Pejabat penandatangan resmi DIR FTI UNAND (hanya ambil pejabat yang sedang aktif):
        // Kiri: Penanggung Jawab UAKPB (Wakil Dekan II)
        // Kanan: Penanggung Jawab Ruangan (Kepala Seksi Keuangan & Aset)
        $wadek2 = User::query()
            ->where('is_aktif', true)
            ->where(function ($q) {
                $q->whereHas('peran', fn ($sq) => $sq->where('nama_peran', PeranNama::PIMPINAN_2))
                    ->orWhereHas('semuaPeran', fn ($sq) => $sq->where('nama_peran', PeranNama::PIMPINAN_2));
            })
            ->orderByDesc('id_pengguna')
            ->first();
        $kasiAset = User::query()
            ->where('is_aktif', true)
            ->where(function ($q) {
                $q->whereHas('peran', fn ($sq) => $sq->where('nama_peran', PeranNama::KASI_ASET))
                    ->orWhereHas('semuaPeran', fn ($sq) => $sq->where('nama_peran', PeranNama::KASI_ASET));
            })
            ->orderByDesc('id_pengguna')
            ->first();

        $penandatangan = [
            'uakpb' => [
                'judul' => 'Penanggung Jawab UAKPB,',
                'jabatan' => 'Wakil Dekan II',
                'nama' => $wadek2?->nama_lengkap ?? 'Husnil Kamil, M.T.',
                'nip' => $wadek2?->nip ?? '198201182008121002',
            ],
            'pj_ruangan' => [
                'judul' => 'Penanggung Jawab Ruangan',
                'jabatan' => 'Kepala Seksi Keuangan & Aset',
                'nama' => $kasiAset?->nama_lengkap ?? 'Widya Astuti, SE., M.Si',
                'nip' => $kasiAset?->nip ?? '198404202010122004',
            ],
        ];

        $namaBulanIndo = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];
        $tanggalPosisi = $tanggalCarbon->day . ' ' . ($namaBulanIndo[$tanggalCarbon->month] ?? $tanggalCarbon->format('F')) . ' ' . $tanggalCarbon->year;

        $romawiBulan = [
            1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V', 6 => 'VI',
            7 => 'VII', 8 => 'VIII', 9 => 'IX', 10 => 'X', 11 => 'XI', 12 => 'XII',
        ];
        $bulanRomawi = $romawiBulan[$tanggalCarbon->month] ?? 'X';
        $nomorKodeRuang = $ruanganAktif ? ($ruanganAktif['kode_ruangan'] ?? 'FTI-201') : 'FTI-201';
        $nomorDokumen = "DIR/{$nomorKodeRuang}/{$bulanRomawi}/{$tanggalCarbon->year}";

        // 1. Format rincian per kode aset
        $daftarAset = $penempatan->map(function ($p) use ($modeArsip, $batasWaktu) {
            $aset = $p->aset;
            $nama = $aset?->nama_barang ?? '-';

            // Status perbaikan/mutasi saat ini tidak relevan untuk arsip masa lalu.
            $sedangDiperbaiki = ! $modeArsip && (
                $aset?->status_aset === 'dalam_perbaikan'
                || ($aset && $aset->perbaikan->whereIn('status_perbaikan', StatusPekerjaanTeknisi::STATUS_PERBAIKAN_AKTIF)->isNotEmpty())
            );

            // Pada mode arsip, tandai aset yang kemudian dipindahkan keluar setelah tanggal tsb.
            $keluarSetelahnya = $modeArsip && $p->tanggal_selesai && $p->tanggal_selesai->gt($batasWaktu);

            $kondisiLabel = match ($aset?->kondisi) {
                'baik' => 'Baik',
                'kurang_baik', 'rusak_ringan' => 'Kurang Baik',
                'rusak_berat' => 'Rusak Berat',
                default => ucfirst($aset?->kondisi ?? 'Baik'),
            };

            $keterangan = match (true) {
                $sedangDiperbaiki => 'Dalam perbaikan',
                ! $modeArsip && $aset?->status_aset === 'dimutasi' => 'Mutasi belum dilaksanakan',
                $keluarSetelahnya => $kondisiLabel,
                $p->keterangan && $p->keterangan !== 'Penempatan awal inventaris FTI' => $p->keterangan,
                default => $kondisiLabel,
            };

            return [
                'id_penempatan' => $p->id_penempatan,
                'id_aset' => $aset?->id_aset,
                'kode_aset' => $aset?->kode_aset ?? '-',
                'nama_barang' => $nama,
                'merek_tipe' => $aset?->merek_tipe ?? '',
                'tahun' => $aset?->tahun_perolehan ? (string) $aset->tahun_perolehan : '',
                'jumlah' => '1 unit',
                'kondisi' => $aset?->kondisi ?? 'baik',
                'kondisi_label' => $kondisiLabel,
                'keterangan' => $keterangan,
                'tanggal_mulai' => $p->tanggal_mulai?->toDateString(),
                'tanggal_selesai' => $p->tanggal_selesai?->toDateString(),
            ];
        })->values();

        // 2. Format DIR resmi (agregat per Nama Barang + Merk/Type + Tahun Perolehan + Kondisi)
        $daftarAsetDir = $daftarAset
            ->groupBy(function ($item) {
                return mb_strtolower(trim($item['nama_barang']))
                    . '|' . mb_strtolower(trim((string) $item['merek_tipe']))
                    . '|' . trim((string) $item['tahun'])
                    . '|' . mb_strtolower(trim((string) $item['kondisi_label']));
            })
            ->map(function ($grup) {
                $pertama = $grup->first();

                return [
                    'nama_barang' => $pertama['nama_barang'],
                    'merek_tipe' => $pertama['merek_tipe'] ?: '',
                    'tahun_perolehan' => $pertama['tahun'] ?: '',
                    'jumlah' => $grup->count(),
                    'keterangan' => $pertama['kondisi_label'],
                ];
            })
            ->values();

        $operatorNama = auth()->user()?->nama_lengkap ?? 'Riki Basra, A.Md';

        return [
            'daftarRuangan' => $daftarRuangan,
            'ruanganAktif' => $ruanganAktif,
            'penanggungJawab' => $namaPj,
            'penandatangan' => $penandatangan,
            'daftarAset' => $daftarAset,
            'daftarAsetDir' => $daftarAsetDir,
            'tanggalPosisi' => $tanggalPosisi,
            'tahunDir' => $tanggalCarbon->year,
            'modeArsip' => $modeArsip,
            'nomorDokumen' => $nomorDokumen,
            'operatorNama' => $operatorNama,
            'filter' => [
                'ruangan' => $ruanganAktif ? (string) $ruanganAktif['id_ruangan'] : '',
                'tanggal' => $request->query('tanggal', ''),
            ],
        ];
    }
}
