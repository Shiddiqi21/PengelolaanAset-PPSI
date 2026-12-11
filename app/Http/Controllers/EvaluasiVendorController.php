<?php

namespace App\Http\Controllers;

use App\Models\EvaluasiVendor;
use App\Models\ItemPengadaan;
use App\Models\Pengajuan;
use App\Models\Vendor;
use App\Services\ActivityLogger;
use App\Services\PengajuanStatusService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class EvaluasiVendorController extends Controller
{
    public function __construct(
        protected ?PengajuanStatusService $statusService = null
    ) {
        $this->statusService = $statusService ?? app(PengajuanStatusService::class);
    }

    /**
     * Halaman Evaluasi & Perbandingan Vendor Kasi Aset (1 rangkaian 2 tahap + riwayat performa vendor).
     */
    public function index(Request $request): Response
    {
        $daftarVendor = Vendor::query()
            ->orderBy('nama_vendor')
            ->get(['id_vendor', 'nama_vendor', 'kontak', 'alamat']);

        $evaluasiQuery = EvaluasiVendor::query()
            ->with(['vendorTerpilih', 'kasiAset', 'pengajuan'])
            ->orderByDesc('created_at')
            ->orderByDesc('id_evaluasi_vendor');

        if ($request->filled('vendor') && is_numeric($request->vendor)) {
            $evaluasiQuery->where('id_vendor_terpilih', (int) $request->vendor);
        }

        if ($request->filled('status') && in_array($request->status, ['pemilihan', 'selesai'], true)) {
            $evaluasiQuery->where('status_evaluasi', $request->status);
        }

        $semuaPengajuanMap = Pengajuan::query()
            ->where('jenis_pengajuan', 'pengadaan')
            ->pluck('nomor_pengajuan', 'id_pengajuan');

        $daftarEvaluasi = $evaluasiQuery->get()->map(function (EvaluasiVendor $ev) use ($semuaPengajuanMap) {
            $ids = collect($ev->pengajuan_ids ?: ($ev->id_pengajuan ? [$ev->id_pengajuan] : []))->map(fn ($id) => (int) $id)->values();
            $nomorList = $ids->map(fn ($id) => $semuaPengajuanMap[$id] ?? "#{$id}")->values()->all();

            return [
                'id_evaluasi_vendor' => $ev->id_evaluasi_vendor,
                'id_pengajuan' => $ev->id_pengajuan,
                'pengajuan_ids' => $ids->all(),
                'nomor_pengajuan_list' => $nomorList,
                'id_vendor_terpilih' => $ev->id_vendor_terpilih,
                'nama_vendor_terpilih' => $ev->vendorTerpilih?->nama_vendor ?? '-',
                'kasi_nama' => $ev->kasiAset?->nama_lengkap ?? '-',
                'kandidat_vendor' => $ev->kandidat_vendor ?? [],
                'harga_penawaran_terpilih' => (float) $ev->harga_penawaran_terpilih,
                'lama_garansi' => $ev->lama_garansi,
                'metode_pembayaran' => $ev->metode_pembayaran,
                'metode_pembayaran_label' => $ev->metode_pembayaran === 'LS' ? 'LS (Langsung)' : 'GU (Hutang)',
                'estimasi_hari_pengiriman' => (int) $ev->estimasi_hari_pengiriman,
                'alasan_pemilihan' => $ev->alasan_pemilihan,
                'tanggal_pemilihan' => $ev->tanggal_pemilihan?->format('d M Y, H:i') ?? '-',
                'status_evaluasi' => $ev->status_evaluasi,
                'tanggal_diterima' => $ev->tanggal_diterima?->format('d M Y') ?? null,
                'ketepatan_pengiriman' => $ev->ketepatan_pengiriman,
                'kesesuaian_spesifikasi' => $ev->kesesuaian_spesifikasi,
                'kelengkapan_dokumen' => $ev->kelengkapan_dokumen,
                'skor_vendor' => $ev->skor_vendor,
                'catatan_penerimaan' => $ev->catatan_penerimaan,
                'waktu_evaluasi_penerimaan' => $ev->waktu_evaluasi_penerimaan?->format('d M Y, H:i') ?? null,
            ];
        })->values();

        // Ringkasan performa historis per vendor untuk bahan perbandingan pemesanan berikutnya
        $semuaEvaluasi = EvaluasiVendor::query()->with('vendorTerpilih')->get();
        $performaVendor = $semuaEvaluasi
            ->groupBy('id_vendor_terpilih')
            ->map(function ($group) {
                $terakhir = $group->sortByDesc('created_at')->first();
                $selesai = $group->where('status_evaluasi', 'selesai');
                $tepatWaktu = $selesai->where('ketepatan_pengiriman', 'tepat_waktu')->count();
                $totalSelesai = $selesai->count();

                return [
                    'id_vendor' => $terakhir->id_vendor_terpilih,
                    'nama_vendor' => $terakhir->vendorTerpilih?->nama_vendor ?? '-',
                    'total_dipilih' => $group->count(),
                    'total_selesai' => $totalSelesai,
                    'rata_skor' => $totalSelesai > 0 ? round((float) $selesai->avg('skor_vendor'), 1) : null,
                    'persen_tepat_waktu' => $totalSelesai > 0 ? (int) round(($tepatWaktu / $totalSelesai) * 100) : null,
                    'metode_terakhir' => $terakhir->metode_pembayaran === 'LS' ? 'LS (Langsung)' : 'GU (Hutang)',
                    'garansi_terakhir' => $terakhir->lama_garansi,
                    'estimasi_hari_terakhir' => (int) $terakhir->estimasi_hari_pengiriman,
                    'harga_terakhir' => (float) $terakhir->harga_penawaran_terpilih,
                ];
            })
            ->sortByDesc('rata_skor')
            ->values();

        // Item pengadaan menunggu Kasi Aset (status diteruskan_kasi) agar bisa langsung dibuatkan evaluasi pemilihan
        $pengadaanMenunggu = Pengajuan::query()
            ->with(['pemohon.unit', 'itemPengadaan.vendor', 'itemPengadaan.kategori'])
            ->where('jenis_pengajuan', 'pengadaan')
            ->where('status', 'diteruskan_kasi')
            ->orderByDesc('tanggal_pengajuan')
            ->get()
            ->map(function (Pengajuan $p) {
                $itemsAktif = $p->itemPengadaan
                    ->filter(fn ($it) => ($it->status_persetujuan ?? 'disetujui') !== 'ditolak')
                    ->values();

                return [
                    'id_pengajuan' => $p->id_pengajuan,
                    'nomor_pengajuan' => $p->nomor_pengajuan,
                    'unit_nama' => $p->pemohon?->unit?->nama_unit ?? '-',
                    'pemohon_nama' => $p->pemohon?->nama_lengkap ?? '-',
                    'items' => $itemsAktif->map(fn ($it) => [
                        'id_item_pengadaan' => $it->id_item_pengadaan,
                        'nama_barang' => $it->nama_barang,
                        'jumlah' => (int) $it->jumlah,
                        'estimasi_anggaran' => (float) $it->estimasi_anggaran,
                        'id_vendor' => $it->id_vendor,
                        'nama_vendor' => $it->vendor?->nama_vendor,
                    ])->values(),
                ];
            })
            ->filter(fn ($p) => $p['items']->isNotEmpty())
            ->values();

        return Inertia::render('KasiAset/EvaluasiVendor', [
            'daftarEvaluasi' => $daftarEvaluasi,
            'performaVendor' => $performaVendor,
            'daftarVendor' => $daftarVendor,
            'pengadaanMenunggu' => $pengadaanMenunggu,
            'filters' => [
                'vendor' => $request->vendor ?? '',
                'status' => $request->status ?? '',
            ],
        ]);
    }

    /**
     * Tahap 1 Rangkaian Evaluasi: Simpan perbandingan kandidat vendor + alasan pemilihan,
     * sekaligus menetapkan vendor terpilih ke item-item pengadaan yang dicakup.
     */
    public function storePemilihan(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'item_ids' => ['required', 'array', 'min:1'],
            'item_ids.*' => ['integer', 'exists:item_pengadaan,id_item_pengadaan'],
            'id_vendor_terpilih' => ['required', 'integer', 'exists:vendor,id_vendor'],
            'alasan_pemilihan' => ['required', 'string', 'min:5', 'max:2000'],
            'kandidat' => ['required', 'array', 'min:1'],
            'kandidat.*.id_vendor' => ['required', 'integer', 'exists:vendor,id_vendor'],
            'kandidat.*.harga_penawaran' => ['required', 'numeric', 'min:0'],
            'kandidat.*.lama_garansi' => ['required', 'string', 'max:100'],
            'kandidat.*.metode_pembayaran' => ['required', 'string', 'in:LS,GU'],
            'kandidat.*.estimasi_hari_pengiriman' => ['required', 'integer', 'min:1', 'max:365'],
        ], [
            'item_ids.required' => 'Pilih minimal satu item pengadaan yang akan dievaluasi vendornya.',
            'id_vendor_terpilih.required' => 'Pilih satu vendor pemenang dari daftar kandidat.',
            'alasan_pemilihan.required' => 'Alasan pemilihan vendor wajib diisi untuk pertanggungjawaban.',
            'alasan_pemilihan.min' => 'Alasan pemilihan vendor minimal 5 karakter.',
            'kandidat.required' => 'Minimal satu kandidat vendor wajib dimasukkan untuk perbandingan.',
            'kandidat.*.metode_pembayaran.in' => 'Metode pembayaran harus LS (Langsung) atau GU (Hutang).',
        ]);

        $items = ItemPengadaan::query()
            ->with('pengajuan')
            ->whereIn('id_item_pengadaan', $validated['item_ids'])
            ->get()
            ->filter(fn ($it) => $it->pengajuan
                && $it->pengajuan->jenis_pengajuan === 'pengadaan'
                && $it->pengajuan->status === 'diteruskan_kasi'
                && ($it->status_persetujuan ?? 'disetujui') !== 'ditolak');

        if ($items->isEmpty()) {
            return back()->withErrors([
                'item_ids' => 'Tidak ada item pengadaan aktif yang sedang menunggu di Kasi Aset.',
            ]);
        }

        $vendorMap = Vendor::query()
            ->whereIn('id_vendor', collect($validated['kandidat'])->pluck('id_vendor')->push($validated['id_vendor_terpilih'])->unique())
            ->pluck('nama_vendor', 'id_vendor');

        $kandidatTerpilih = collect($validated['kandidat'])
            ->first(fn ($k) => (int) $k['id_vendor'] === (int) $validated['id_vendor_terpilih']);

        if (! $kandidatTerpilih) {
            return back()->withErrors([
                'id_vendor_terpilih' => 'Vendor terpilih harus termasuk dalam daftar kandidat vendor yang dibandingkan.',
            ]);
        }

        $kandidatFormatted = collect($validated['kandidat'])->map(fn ($k) => [
            'id_vendor' => (int) $k['id_vendor'],
            'nama_vendor' => $vendorMap[(int) $k['id_vendor']] ?? 'Vendor',
            'harga_penawaran' => (float) $k['harga_penawaran'],
            'lama_garansi' => trim($k['lama_garansi']),
            'metode_pembayaran' => $k['metode_pembayaran'],
            'estimasi_hari_pengiriman' => (int) $k['estimasi_hari_pengiriman'],
            'terpilih' => (int) $k['id_vendor'] === (int) $validated['id_vendor_terpilih'],
        ])->values()->all();

        $pengajuanIds = $items->pluck('id_pengajuan')->unique()->values()->all();

        DB::transaction(function () use ($request, $items, $validated, $kandidatTerpilih, $kandidatFormatted, $pengajuanIds, $vendorMap) {
            foreach ($items as $item) {
                $item->update(['id_vendor' => (int) $validated['id_vendor_terpilih']]);
            }

            $evaluasi = EvaluasiVendor::query()->create([
                'id_pengajuan' => $pengajuanIds[0] ?? null,
                'pengajuan_ids' => $pengajuanIds,
                'id_vendor_terpilih' => (int) $validated['id_vendor_terpilih'],
                'id_kasi_aset' => $request->user()->id_pengguna,
                'kandidat_vendor' => $kandidatFormatted,
                'harga_penawaran_terpilih' => (float) $kandidatTerpilih['harga_penawaran'],
                'lama_garansi' => trim($kandidatTerpilih['lama_garansi']),
                'metode_pembayaran' => $kandidatTerpilih['metode_pembayaran'],
                'estimasi_hari_pengiriman' => (int) $kandidatTerpilih['estimasi_hari_pengiriman'],
                'alasan_pemilihan' => trim($validated['alasan_pemilihan']),
                'tanggal_pemilihan' => now(),
                'status_evaluasi' => 'pemilihan',
            ]);

            $namaVendor = $vendorMap[(int) $validated['id_vendor_terpilih']] ?? 'Vendor';
            ActivityLogger::record(
                'evaluasi_pemilihan_vendor',
                'evaluasi_vendor',
                $evaluasi->id_evaluasi_vendor,
                "Evaluasi pemilihan vendor {$namaVendor} ({$kandidatTerpilih['metode_pembayaran']}, garansi {$kandidatTerpilih['lama_garansi']}, estimasi {$kandidatTerpilih['estimasi_hari_pengiriman']} hari). Alasan: {$validated['alasan_pemilihan']}",
                $request->user()->id_pengguna
            );
        });

        $namaVendor = $vendorMap[(int) $validated['id_vendor_terpilih']] ?? 'Vendor';

        return back()->with(
            'status',
            "Evaluasi pemilihan vendor ({$namaVendor}) tersimpan dan ditetapkan pada {$items->count()} item pengadaan. Lengkapi tahap penerimaan saat barang tiba."
        );
    }

    /**
     * Tahap 2 Rangkaian Evaluasi: Evaluasi kinerja vendor saat barang diterima oleh Kasi Aset,
     * sekaligus meneruskan pengajuan terkait ke Operator untuk pengecekan fisik & distribusi.
     */
    public function storePenerimaan(Request $request, EvaluasiVendor $evaluasiVendor): RedirectResponse
    {
        if ($evaluasiVendor->status_evaluasi === 'selesai') {
            return back()->withErrors([
                'evaluasi' => 'Evaluasi penerimaan untuk rangkaian ini sudah selesai diisi.',
            ]);
        }

        $validated = $request->validate([
            'tanggal_diterima' => ['required', 'date'],
            'ketepatan_pengiriman' => ['required', 'string', 'in:tepat_waktu,terlambat'],
            'kesesuaian_spesifikasi' => ['required', 'string', 'in:sesuai,kurang_sesuai,tidak_sesuai'],
            'kelengkapan_dokumen' => ['required', 'string', 'in:lengkap,tidak_lengkap'],
            'skor_vendor' => ['required', 'integer', 'min:1', 'max:5'],
            'catatan_penerimaan' => ['nullable', 'string', 'max:2000'],
            'teruskan_ke_operator' => ['nullable', 'boolean'],
        ], [
            'tanggal_diterima.required' => 'Tanggal aktual barang diterima wajib diisi.',
            'ketepatan_pengiriman.required' => 'Pilih penilaian ketepatan waktu pengiriman.',
            'kesesuaian_spesifikasi.required' => 'Pilih penilaian kesesuaian spesifikasi barang.',
            'kelengkapan_dokumen.required' => 'Pilih penilaian kelengkapan dokumen/faktur.',
            'skor_vendor.required' => 'Berikan skor penilaian vendor (1 sampai 5).',
        ]);

        $teruskan = $request->boolean('teruskan_ke_operator', true);
        $diteruskanCount = 0;

        DB::transaction(function () use ($request, $evaluasiVendor, $validated, $teruskan, &$diteruskanCount) {
            $evaluasiVendor->update([
                'status_evaluasi' => 'selesai',
                'tanggal_diterima' => $validated['tanggal_diterima'],
                'ketepatan_pengiriman' => $validated['ketepatan_pengiriman'],
                'kesesuaian_spesifikasi' => $validated['kesesuaian_spesifikasi'],
                'kelengkapan_dokumen' => $validated['kelengkapan_dokumen'],
                'skor_vendor' => (int) $validated['skor_vendor'],
                'catatan_penerimaan' => trim((string) ($validated['catatan_penerimaan'] ?? '')) ?: null,
                'waktu_evaluasi_penerimaan' => now(),
            ]);

            if ($teruskan) {
                $ids = collect($evaluasiVendor->pengajuan_ids ?: ($evaluasiVendor->id_pengajuan ? [$evaluasiVendor->id_pengajuan] : []))
                    ->map(fn ($id) => (int) $id)
                    ->unique()
                    ->values()
                    ->all();

                $daftarPengajuan = Pengajuan::query()
                    ->whereIn('id_pengajuan', $ids)
                    ->where('jenis_pengajuan', 'pengadaan')
                    ->where('status', 'diteruskan_kasi')
                    ->get();

                $namaVendor = $evaluasiVendor->vendorTerpilih?->nama_vendor ?? 'Vendor';
                $catatanBase = trim((string) ($validated['catatan_penerimaan'] ?? ''));
                $catatanLengkap = ($catatanBase !== '' ? "{$catatanBase} " : '')
                    . "[Barang Diterima Kasi & Evaluasi Vendor: {$namaVendor}, Skor {$validated['skor_vendor']}/5, Pengiriman: {$validated['ketepatan_pengiriman']}]";

                foreach ($daftarPengajuan as $pengajuan) {
                    $this->statusService->catatDisposisiKasiAset(
                        $pengajuan,
                        $request->user()->id_pengguna,
                        $catatanLengkap
                    );
                    $diteruskanCount++;
                }
            }

            ActivityLogger::record(
                'evaluasi_penerimaan_vendor',
                'evaluasi_vendor',
                $evaluasiVendor->id_evaluasi_vendor,
                "Evaluasi penerimaan barang selesai (Skor {$validated['skor_vendor']}/5, {$validated['ketepatan_pengiriman']}, {$validated['kesesuaian_spesifikasi']}).",
                $request->user()->id_pengguna
            );
        });

        $pesan = $diteruskanCount > 0
            ? "Evaluasi penerimaan vendor selesai disimpan dan {$diteruskanCount} pengajuan pengadaan otomatis diteruskan ke Operator untuk pengecekan & distribusi."
            : 'Evaluasi penerimaan vendor berhasil disimpan.';

        return back()->with('status', $pesan);
    }
}
