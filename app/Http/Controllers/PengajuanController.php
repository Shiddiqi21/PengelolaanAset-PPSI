<?php

namespace App\Http\Controllers;

use App\Models\Dokumen;
use App\Models\Pengajuan;
use App\Models\User;
use App\Services\PengajuanFormatterService;
use App\Services\PengajuanStatusService;
use App\Support\PeranNama;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Controller pengajuan sisi Pemohon (Kepala Unit) dan unduh dokumen pengajuan.
 * Alur disposisi berjenjang dipindahkan ke DisposisiPengajuanController dan
 * usulan pegawai dipindahkan ke UsulanPegawaiController agar modular (< 800 baris).
 */
class PengajuanController extends Controller
{
    public function __construct(
        protected PengajuanStatusService $statusService,
        protected PengajuanFormatterService $formatter
    ) {}

    /**
     * Cek apakah Kepala Unit (role:pemohon) berhak mengakses/menampung pengajuan ini.
     */
    protected function berhakAksesKepalaUnit(User $user, Pengajuan $pengajuan): bool
    {
        if ((int) $pengajuan->id_pemohon === (int) $user->id_pengguna) {
            return true;
        }

        if (! $user->id_unit) {
            return false;
        }

        $pengajuan->loadMissing('pemohon.peran', 'pemohon.semuaPeran');
        $pembuat = $pengajuan->pemohon;

        if (! $pembuat || (int) $pembuat->id_unit !== (int) $user->id_unit) {
            return false;
        }

        return ! $pembuat->hasRole('pemohon');
    }

    /**
     * Tampilkan daftar seluruh pengajuan milik Kepala Unit beserta usulan tampungan dari Pegawai unitnya.
     */
    public function indexPemohon(Request $request): Response
    {
        $user = $request->user();

        $query = Pengajuan::query()
            ->where(function ($q) use ($user) {
                $q->where('id_pemohon', $user->id_pengguna);

                if ($user->id_unit) {
                    $q->orWhereHas('pemohon', function ($qp) use ($user) {
                        $qp->where('id_unit', $user->id_unit)
                            ->whereDoesntHave('semuaPeran', fn ($qr) => $qr->where('nama_peran', PeranNama::PEMOHON));
                    });
                }
            })
            ->with(['pemohon', 'itemPengadaan', 'itemPerbaikan', 'itemMutasi', 'itemPenghapusan', 'riwayatStatus'])
            ->orderByDesc('tanggal_pengajuan')
            ->orderByDesc('id_pengajuan');

        if ($request->filled('jenis')) {
            $query->where('jenis_pengajuan', $request->jenis);
        }
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('q')) {
            $keyword = '%' . $request->q . '%';
            $query->where(function ($q) use ($keyword) {
                $q->where('nomor_pengajuan', 'like', $keyword)
                    ->orWhere('keterangan', 'like', $keyword)
                    ->orWhereHas('pemohon', fn ($qp) => $qp->where('nama_lengkap', 'like', $keyword));
            });
        }

        $daftarPengajuan = $query->paginate(10)->withQueryString()->through(function (Pengajuan $p) use ($user) {
            $isRevisi = $p->is_revisi;
            $meta = PengajuanFormatterService::getStatusMeta($p->status, $isRevisi);
            $isTampunganPegawai = (int) $p->id_pemohon !== (int) $user->id_pengguna
                || str_contains($p->keterangan ?? '', 'Pengusul Awal (Pegawai/Dosen):');

            return [
                'id_pengajuan' => $p->id_pengajuan,
                'nomor_pengajuan' => $p->nomor_pengajuan,
                'jenis_pengajuan' => $p->jenis_pengajuan,
                'jenis_label' => $p->jenis_pengajuan === 'penghapusan' ? 'Pengembalian Aset' : ucfirst($p->jenis_pengajuan),
                'tanggal_pengajuan' => $p->tanggal_pengajuan?->format('d M Y') ?? '-',
                'keterangan_singkat' => $this->formatter->ambilPerihal($p->keterangan),
                'keterangan' => $p->keterangan,
                'pengusul_nama' => $p->pemohon?->nama_lengkap ?? '-',
                'is_tampungan_pegawai' => $isTampunganPegawai,
                'jumlah_dokumen' => $p->dokumen()->count(),
                'items' => $this->formatter->formatItems($p),
                'total_estimasi' => $this->formatter->hitungTotalEstimasi($p),
                'status' => $p->status,
                'is_revisi' => $isRevisi,
                'status_label' => $isTampunganPegawai && $p->status === 'draft' && ! $isRevisi
                    ? 'Tampungan Usulan Unit'
                    : $meta['label'],
                'status_nada' => $meta['nada'],
            ];
        });

        $jumlahTampunganMenunggu = Pengajuan::query()
            ->where('status', 'draft')
            ->where(function ($q) use ($user) {
                if ($user->id_unit) {
                    $q->whereHas('pemohon', function ($qp) use ($user) {
                        $qp->where('id_unit', $user->id_unit)
                            ->whereDoesntHave('semuaPeran', fn ($qr) => $qr->where('nama_peran', PeranNama::PEMOHON));
                    });
                } else {
                    $q->whereRaw('1 = 0');
                }
            })
            ->count();

        return Inertia::render('Pengajuan/Index', [
            'daftarPengajuan' => $daftarPengajuan,
            'jumlahTampunganMenunggu' => $jumlahTampunganMenunggu,
            'filters' => [
                'q' => $request->q ?? '',
                'jenis' => $request->jenis ?? '',
                'status' => $request->status ?? '',
            ],
        ]);
    }

    /**
     * Tampilkan detail pengajuan dan pelacakan status milik Kepala Unit / tampungan unit.
     */
    public function showPemohon(Request $request, Pengajuan $pengajuan): Response
    {
        if (! $this->berhakAksesKepalaUnit($request->user(), $pengajuan)) {
            abort(403, 'Anda tidak memiliki hak akses untuk melihat pengajuan ini.');
        }

        return Inertia::render('Pengajuan/Show', [
            'pengajuan' => $this->formatter->formatDetail($pengajuan),
        ]);
    }

    /**
     * Kirim draf pengajuan oleh Kepala Unit ke Fakultas (draft -> diajukan, langsung masuk antrean Dekan).
     * Karena sistem sudah dianggap sah, pengajuan tidak mewajibkan upload surat permohonan terpisah.
     */
    public function kirimDraft(Request $request, Pengajuan $pengajuan): RedirectResponse
    {
        $user = $request->user();

        if (! $this->berhakAksesKepalaUnit($user, $pengajuan)) {
            abort(403, 'Anda tidak memiliki akses ke pengajuan ini.');
        }

        if ($pengajuan->status !== 'draft') {
            abort(422, 'Hanya pengajuan draf yang dapat dikirim.');
        }

        $catatanKirim = null;
        if ((int) $pengajuan->id_pemohon !== (int) $user->id_pengguna) {
            $namaPengusulAwal = $pengajuan->pemohon?->nama_lengkap ?? 'Pegawai Unit';
            $pengajuan->update(['id_pemohon' => $user->id_pengguna]);
            $catatanKirim = "Usulan dari {$namaPengusulAwal} telah ditampung, disetujui Kepala Unit ({$user->nama_lengkap}), dan diajukan resmi ke Dekan.";
        }

        $this->statusService->kirimDraft($pengajuan, $user->id_pengguna, $catatanKirim);

        return redirect()->route('pemohon.pengajuan.show', $pengajuan->id_pengajuan)
            ->with('status', 'Pengajuan berhasil dikirim ke Dekan.');
    }

    /**
     * Unduh atau pratinjau berkas dokumen lampiran pengajuan.
     */
    public function unduhDokumen(Request $request, Dokumen $dokumen): BinaryFileResponse|StreamedResponse
    {
        $user = $request->user();
        $pengajuan = $dokumen->pengajuan;

        $isPengunggah = (int) $dokumen->id_pengunggah === (int) $user->id_pengguna;
        $isPemohon = $pengajuan && (int) $pengajuan->id_pemohon === (int) $user->id_pengguna;
        $hasRole = $user->hasAnyRole(
            'operator',
            'dekan',
            'pimpinan',
            'kepala-kantor',
            'kasi-aset',
            'teknisi'
        );

        if (! $isPengunggah && ! $isPemohon && ! $hasRole) {
            abort(403, 'Anda tidak memiliki hak akses untuk membuka dokumen ini.');
        }

        $disk = Storage::disk('public');
        if (! $disk->exists($dokumen->path_file)) {
            abort(404, 'Berkas dokumen tidak ditemukan di penyimpanan server.');
        }

        $fullPath = $disk->path($dokumen->path_file);
        $mimeType = $disk->mimeType($dokumen->path_file) ?: 'application/octet-stream';
        $namaFile = $dokumen->nama_file ?: basename($dokumen->path_file);

        if (str_starts_with($mimeType, 'application/pdf') || str_starts_with($mimeType, 'image/')) {
            return response()->file($fullPath, [
                'Content-Type' => $mimeType,
                'Content-Disposition' => 'inline; filename="' . addslashes($namaFile) . '"',
            ]);
        }

        return response()->download($fullPath, $namaFile);
    }

    /**
     * Wrapper statis untuk kompatibilitas backward dengan caller lama.
     *
     * @return array{label: string, nada: string}
     */
    public static function getStatusMeta(string $status, bool $isRevisi = false): array
    {
        return PengajuanFormatterService::getStatusMeta($status, $isRevisi);
    }
}
