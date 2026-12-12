<?php

namespace App\Http\Controllers;

use App\Models\FeedbackPengadaan;
use App\Models\Pengajuan;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FeedbackPengadaanController extends Controller
{
    /**
     * Ambil daftar pengadaan berstatus 'selesai' milik pengusul (Kepala Unit atau Pegawai pengusul awal)
     * yang belum diisi feedback oleh pengguna tersebut.
     *
     * @return Collection<int, Pengajuan>
     */
    public static function pengadaanBelumFeedbackUntuk(User $user): Collection
    {
        return Pengajuan::query()
            ->with(['itemPengadaan.kategori', 'itemPengadaan.vendor', 'pemohon.unit'])
            ->where('jenis_pengajuan', 'pengadaan')
            ->where('status', 'selesai')
            ->where(function ($q) use ($user) {
                $q->where('id_pemohon', $user->id_pengguna)
                    ->orWhereHas('riwayatStatus', function ($r) use ($user) {
                        $r->where('id_pengguna', $user->id_pengguna)
                            ->where('status_baru', 'draft');
                    });
            })
            ->whereDoesntHave('feedbackPengadaan', function ($f) use ($user) {
                $f->where('id_pengguna', $user->id_pengguna);
            })
            ->orderByDesc('tanggal_pengajuan')
            ->orderByDesc('id_pengajuan')
            ->get();
    }

    /**
     * Halaman Feedback Pengadaan (menampilkan pengadaan selesai yang wajib diisi feedback + riwayat feedback).
     */
    public function index(Request $request): Response
    {
        $user = $request->user();

        $menunggu = self::pengadaanBelumFeedbackUntuk($user)->map(function (Pengajuan $p) {
            $perihal = $p->keterangan ?? '-';
            if (preg_match('/^Perihal:\s*(.*)$/m', $p->keterangan ?? '', $m)) {
                $perihal = trim($m[1]);
            }

            return [
                'id_pengajuan' => $p->id_pengajuan,
                'nomor_pengajuan' => $p->nomor_pengajuan,
                'perihal' => $perihal,
                'tanggal_pengajuan' => $p->tanggal_pengajuan?->format('d M Y') ?? '-',
                'unit_nama' => $p->pemohon?->unit?->nama_unit ?? '-',
                'items' => $p->itemPengadaan
                    ->filter(fn ($it) => ($it->status_persetujuan ?? 'disetujui') !== 'ditolak')
                    ->map(fn ($it) => [
                        'id' => $it->id_item_pengadaan,
                        'nama_barang' => $it->nama_barang,
                        'jumlah' => (int) $it->jumlah,
                        'kategori' => $it->kategori?->nama_kategori ?? '-',
                        'nama_vendor' => $it->vendor?->nama_vendor ?? '-',
                    ])
                    ->values(),
            ];
        })->values();

        $riwayat = FeedbackPengadaan::query()
            ->with(['pengajuan.itemPengadaan'])
            ->where('id_pengguna', $user->id_pengguna)
            ->orderByDesc('created_at')
            ->get()
            ->map(function (FeedbackPengadaan $fb) {
                $p = $fb->pengajuan;
                $perihal = '-';
                if ($p && preg_match('/^Perihal:\s*(.*)$/m', $p->keterangan ?? '', $m)) {
                    $perihal = trim($m[1]);
                }

                return [
                    'id_feedback_pengadaan' => $fb->id_feedback_pengadaan,
                    'id_pengajuan' => $fb->id_pengajuan,
                    'nomor_pengajuan' => $p?->nomor_pengajuan ?? '-',
                    'perihal' => $perihal,
                    'rating_kesesuaian' => $fb->rating_kesesuaian,
                    'rating_kualitas' => $fb->rating_kualitas,
                    'rating_kecepatan' => $fb->rating_kecepatan,
                    'rata_rating' => round(($fb->rating_kesesuaian + $fb->rating_kualitas + $fb->rating_kecepatan) / 3, 1),
                    'barang_berfungsi_baik' => $fb->barang_berfungsi_baik,
                    'komentar' => $fb->komentar,
                    'created_at' => $fb->created_at?->format('d M Y, H:i') ?? '-',
                ];
            })
            ->values();

        return Inertia::render('Pengajuan/FeedbackPengadaan', [
            'menungguFeedback' => $menunggu,
            'riwayatFeedback' => $riwayat,
            'ruteBuatPengadaan' => $user->hasRole('pemohon')
                ? route('pemohon.pengadaan')
                : route('pegawai.usulan'),
        ]);
    }

    /**
     * Simpan feedback dari pengusul untuk pengadaan yang sudah selesai.
     */
    public function store(Request $request, Pengajuan $pengajuan): RedirectResponse
    {
        $user = $request->user();

        if ($pengajuan->jenis_pengajuan !== 'pengadaan' || $pengajuan->status !== 'selesai') {
            abort(422, 'Feedback hanya dapat diisi untuk pengajuan pengadaan yang sudah selesai.');
        }

        $berhak = (int) $pengajuan->id_pemohon === (int) $user->id_pengguna
            || $pengajuan->riwayatStatus()
                ->where('id_pengguna', $user->id_pengguna)
                ->where('status_baru', 'draft')
                ->exists();

        if (! $berhak) {
            abort(403, 'Anda bukan pengusul pada pengajuan pengadaan ini.');
        }

        $sudahAda = FeedbackPengadaan::query()
            ->where('id_pengajuan', $pengajuan->id_pengajuan)
            ->where('id_pengguna', $user->id_pengguna)
            ->exists();

        if ($sudahAda) {
            return back()->withErrors([
                'komentar' => 'Feedback untuk pengajuan ini sudah pernah Anda kirim.',
            ]);
        }

        $validated = $request->validate([
            'rating_kesesuaian' => ['required', 'integer', 'min:1', 'max:5'],
            'rating_kualitas' => ['required', 'integer', 'min:1', 'max:5'],
            'rating_kecepatan' => ['required', 'integer', 'min:1', 'max:5'],
            'barang_berfungsi_baik' => ['required', 'boolean'],
            'komentar' => ['required', 'string', 'min:5', 'max:2000'],
        ], [
            'rating_kesesuaian.required' => 'Berikan penilaian kesesuaian barang (1-5).',
            'rating_kualitas.required' => 'Berikan penilaian kualitas barang (1-5).',
            'rating_kecepatan.required' => 'Berikan penilaian kecepatan proses (1-5).',
            'komentar.required' => 'Ulasan / feedback penerimaan barang wajib diisi.',
            'komentar.min' => 'Ulasan / feedback minimal 5 karakter.',
        ]);

        $fb = FeedbackPengadaan::query()->create([
            'id_pengajuan' => $pengajuan->id_pengajuan,
            'id_pengguna' => $user->id_pengguna,
            'rating_kesesuaian' => (int) $validated['rating_kesesuaian'],
            'rating_kualitas' => (int) $validated['rating_kualitas'],
            'rating_kecepatan' => (int) $validated['rating_kecepatan'],
            'barang_berfungsi_baik' => (bool) $validated['barang_berfungsi_baik'],
            'komentar' => trim($validated['komentar']),
        ]);

        ActivityLogger::record(
            'feedback_pengadaan',
            'feedback_pengadaan',
            $fb->id_feedback_pengadaan,
            "Feedback pengadaan {$pengajuan->nomor_pengajuan} dikirim (Kesesuaian: {$fb->rating_kesesuaian}/5, Kualitas: {$fb->rating_kualitas}/5, Kecepatan: {$fb->rating_kecepatan}/5).",
            $user->id_pengguna
        );

        $sisa = self::pengadaanBelumFeedbackUntuk($user)->count();
        $pesan = $sisa === 0
            ? "Terima kasih! Feedback untuk {$pengajuan->nomor_pengajuan} berhasil disimpan. Anda kini dapat mengajukan pengadaan baru."
            : "Feedback untuk {$pengajuan->nomor_pengajuan} berhasil disimpan. Masih ada {$sisa} pengadaan selesai lainnya yang perlu diisi feedback.";

        return redirect()->route('feedback-pengadaan.index')->with('status', $pesan);
    }
}
