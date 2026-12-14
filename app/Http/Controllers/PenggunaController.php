<?php

namespace App\Http\Controllers;

use App\Http\Requests\ResetPasswordPenggunaRequest;
use App\Http\Requests\StorePenggunaRequest;
use App\Http\Requests\UpdatePenggunaRequest;
use App\Models\Peran;
use App\Models\SubUnit;
use App\Models\Unit;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Support\PeranNama;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class PenggunaController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', User::class);

        $filter = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'peran' => ['nullable', 'integer'],
            'status' => ['nullable', 'in:aktif,nonaktif'],
        ]);

        $pengguna = User::query()
            ->with(['peran:id_peran,nama_peran', 'semuaPeran:id_peran,nama_peran', 'unit:id_unit,nama_unit', 'subUnit:id_sub_unit,nama_sub_unit'])
            ->when($filter['q'] ?? null, function ($query, string $kata) {
                $query->where(function ($where) use ($kata) {
                    $where->where('nama_lengkap', 'like', "%{$kata}%")
                        ->orWhere('username', 'like', "%{$kata}%")
                        ->orWhere('email', 'like', "%{$kata}%")
                        ->orWhere('nip', 'like', "%{$kata}%");
                });
            })
            ->when($filter['peran'] ?? null, fn ($query, $peran) => $query->whereHas('semuaPeran', fn ($q) => $q->where('peran.id_peran', $peran)))
            ->when($filter['status'] ?? null, fn ($query, string $status) => $query->where('is_aktif', $status === 'aktif'))
            ->orderBy('nama_lengkap')
            ->paginate(15)
            ->withQueryString()
            ->through(function (User $user) use ($request) {
                $jabatanKritis = $user->jabatanKritisTerakhir();

                return [
                    'id_pengguna' => $user->id_pengguna,
                    'nama_lengkap' => $user->nama_lengkap,
                    'username' => $user->username,
                    'email' => $user->email,
                    'nip' => $user->nip,
                    'peran' => $user->namaSemuaPeran(),
                    'jabatan_kritis_terakhir' => array_map(
                        fn (Peran $p) => $p->nama_peran,
                        $jabatanKritis
                    ),
                    'unit' => $user->unit?->nama_unit,
                    'sub_unit' => $user->subUnit?->nama_sub_unit,
                    'is_aktif' => $user->is_aktif,
                    'bisa_dihapus' => ! $user->is($request->user())
                        && $jabatanKritis === []
                        && $this->alasanTidakBisaDihapus($user) === null,
                ];
            });

        return Inertia::render('Pengguna/Index', [
            'pengguna' => $pengguna,
            'filter' => [
                'q' => $filter['q'] ?? '',
                'peran' => $filter['peran'] ?? '',
                'status' => $filter['status'] ?? '',
            ],
            'opsiPeran' => Peran::query()->orderBy('nama_peran')->get(['id_peran', 'nama_peran']),
            'calonPengganti' => User::query()
                ->with('unit:id_unit,nama_unit')
                ->where('is_aktif', true)
                ->orderBy('nama_lengkap')
                ->get(['id_pengguna', 'nama_lengkap', 'username', 'nip', 'id_unit'])
                ->map(fn (User $u) => [
                    'id_pengguna' => $u->id_pengguna,
                    'nama_lengkap' => $u->nama_lengkap,
                    'username' => $u->username,
                    'nip' => $u->nip,
                    'unit' => $u->unit?->nama_unit,
                ]),
        ]);
    }

    public function create(): Response
    {
        $this->authorize('create', User::class);

        return Inertia::render('Pengguna/Form', [
            'mode' => 'create',
            ...$this->formOptions(),
        ]);
    }

    public function store(StorePenggunaRequest $request): RedirectResponse
    {
        $data = $request->safe()->except(['password', 'peran']);

        $user = User::query()->create([
            ...$data,
            'password_hash' => $request->string('password')->toString(),
            'is_aktif' => true,
        ]);

        $this->simpanPeran($user, $request->input('peran', []));

        return redirect()->route('pengguna.index')->with('status', 'Akun berhasil dibuat.');
    }

    public function edit(User $user): Response
    {
        $this->authorize('update', $user);

        return Inertia::render('Pengguna/Form', [
            'mode' => 'edit',
            'akun' => [
                'id_pengguna' => $user->id_pengguna,
                'id_peran' => $user->id_peran,
                'peran' => $user->semuaPeran()->pluck('peran.id_peran')->map(fn ($id) => (int) $id)->values(),
                'id_unit' => $user->id_unit,
                'id_sub_unit' => $user->id_sub_unit,
                'nip' => $user->nip,
                'nama_lengkap' => $user->nama_lengkap,
                'email' => $user->email,
                'username' => $user->username,
                'is_aktif' => $user->is_aktif,
            ],
            ...$this->formOptions(),
        ]);
    }

    public function update(UpdatePenggunaRequest $request, User $user): RedirectResponse
    {
        $peranBaru = collect($request->input('peran', []))->map(fn ($id) => (int) $id)->sort()->values();
        $peranLama = $user->semuaPeran()->pluck('peran.id_peran')->map(fn ($id) => (int) $id)->sort()->values();
        $peranBerubah = $peranBaru->all() !== $peranLama->all()
            || (int) $request->input('id_peran') !== (int) $user->id_peran;

        if ($peranBerubah && $user->is($request->user())) {
            return back()->withErrors([
                'peran' => 'Anda tidak dapat mengubah peran akun yang sedang dipakai.',
            ]);
        }

        foreach ($user->jabatanKritisTerakhir() as $peranKritis) {
            if (! $peranBaru->contains((int) $peranKritis->id_peran)) {
                return back()->withErrors([
                    'peran' => "Akun ini pemegang aktif terakhir jabatan {$peranKritis->nama_peran}. Tetapkan akun lain ke jabatan tersebut sebelum mencabut perannya.",
                ]);
            }
        }

        $user->update($request->safe()->except('peran'));

        if ($peranBerubah) {
            $this->simpanPeran($user, $peranBaru->all());
        }

        return redirect()->route('pengguna.index')->with('status', 'Akun berhasil diperbarui.');
    }

    public function status(Request $request, User $user): RedirectResponse
    {
        $this->authorize('update', $user);

        if ($user->is($request->user())) {
            return back()->withErrors([
                'status' => 'Anda tidak dapat menonaktifkan akun yang sedang dipakai.',
            ]);
        }

        // Bila sedang aktif dan merupakan satu-satunya pemegang aktif jabatan kritis, wajib pilih pejabat pengganti
        if ($user->is_aktif) {
            $jabatanKritis = $user->jabatanKritisTerakhir();

            if ($jabatanKritis !== []) {
                $daftarNamaJabatan = implode(', ', array_map(fn (Peran $p) => $p->nama_peran, $jabatanKritis));
                $idPengganti = $request->input('id_pengganti');

                if (empty($idPengganti)) {
                    return back()->withErrors([
                        'status' => "Akun ini pemegang aktif terakhir jabatan {$daftarNamaJabatan}. Pilih pejabat pengganti terlebih dahulu sebelum menonaktifkan akun.",
                    ]);
                }

                $pengganti = User::query()
                    ->where('id_pengguna', (int) $idPengganti)
                    ->where('id_pengguna', '!=', $user->id_pengguna)
                    ->where('is_aktif', true)
                    ->first();

                if (! $pengganti) {
                    return back()->withErrors([
                        'id_pengganti' => 'Pejabat pengganti tidak valid atau sedang tidak aktif.',
                    ]);
                }

                DB::transaction(function () use ($user, $pengganti, $jabatanKritis, $daftarNamaJabatan) {
                    $idPeranPengganti = $pengganti->semuaPeran()->pluck('peran.id_peran')->map(fn ($id) => (int) $id)->all();
                    if ($pengganti->id_peran && ! in_array((int) $pengganti->id_peran, $idPeranPengganti, true)) {
                        $idPeranPengganti[] = (int) $pengganti->id_peran;
                    }

                    foreach ($jabatanKritis as $peranKritis) {
                        $idPeranPengganti[] = (int) $peranKritis->id_peran;
                    }

                    // Bila pengganti sebelumnya hanya Pegawai/Dosen biasa, jadikan jabatan kritis pertama sebagai peran utamanya
                    if ($pengganti->peran?->nama_peran === PeranNama::PEGAWAI) {
                        $pengganti->update(['id_peran' => $jabatanKritis[0]->id_peran]);
                    }

                    $this->simpanPeran($pengganti, array_values(array_unique($idPeranPengganti)));

                    $user->update(['is_aktif' => false]);

                    if (config('session.driver') === 'database') {
                        DB::table(config('session.table', 'sessions'))
                            ->where('user_id', $user->getAuthIdentifier())
                            ->delete();
                    }

                    ActivityLogger::record(
                        'serah_terima_jabatan',
                        'pengguna',
                        $user->id_pengguna,
                        "Jabatan {$daftarNamaJabatan} dialihkan dari {$user->nama_lengkap} ke {$pengganti->nama_lengkap}, lalu akun {$user->nama_lengkap} dinonaktifkan."
                    );
                });

                return back()->with(
                    'status',
                    "Jabatan {$daftarNamaJabatan} berhasil dialihkan ke {$pengganti->nama_lengkap} dan akun {$user->nama_lengkap} dinonaktifkan. Seluruh dokumen baru otomatis menyesuaikan pejabat baru."
                );
            }
        }

        $user->update(['is_aktif' => ! $user->is_aktif]);

        if (! $user->is_aktif && config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))
                ->where('user_id', $user->getAuthIdentifier())
                ->delete();
        }

        return back()->with('status', $user->is_aktif ? 'Akun diaktifkan.' : 'Akun dinonaktifkan.');
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        $this->authorize('update', $user);

        if ($user->is($request->user())) {
            return back()->withErrors([
                'hapus' => 'Anda tidak dapat menghapus akun yang sedang dipakai.',
            ]);
        }

        $jabatanKritis = $user->jabatanKritisTerakhir();
        if ($jabatanKritis !== []) {
            $daftarNamaJabatan = implode(', ', array_map(fn (Peran $p) => $p->nama_peran, $jabatanKritis));

            return back()->withErrors([
                'hapus' => "Akun ini pemegang aktif terakhir jabatan {$daftarNamaJabatan}. Gunakan fitur Nonaktifkan & pilih pejabat pengganti.",
            ]);
        }

        $alasan = $this->alasanTidakBisaDihapus($user);
        if ($alasan !== null) {
            return back()->withErrors([
                'hapus' => "Akun {$user->nama_lengkap} tidak dapat dihapus permanen karena sudah terkait dengan {$alasan}. Gunakan tombol Nonaktifkan agar jejak audit tetap terjaga.",
            ]);
        }

        $idPengguna = $user->id_pengguna;
        $nama = $user->nama_lengkap;
        $username = $user->username;

        DB::transaction(function () use ($user, $idPengguna, $nama, $username) {
            if (config('session.driver') === 'database') {
                DB::table(config('session.table', 'sessions'))
                    ->where('user_id', $user->getAuthIdentifier())
                    ->delete();
            }

            $user->semuaPeran()->detach();
            $user->delete();

            ActivityLogger::record(
                'hapus_pengguna',
                'pengguna',
                $idPengguna,
                "Akun {$nama} ({$username}) dihapus permanen oleh operator karena belum memiliki riwayat transaksi."
            );
        });

        return back()->with('status', "Akun {$nama} berhasil dihapus.");
    }

    private function alasanTidakBisaDihapus(User $user): ?string
    {
        $id = (int) $user->id_pengguna;

        $daftarCek = [
            ['pengajuan', 'id_pemohon', 'data pengajuan'],
            ['riwayat_status_pengajuan', 'id_pengguna', 'riwayat persetujuan pengajuan'],
            ['penempatan_aset', 'id_pengguna_pj', 'riwayat penanggung jawab aset'],
            ['item_mutasi', 'id_pengguna_pj', 'riwayat mutasi aset'],
            ['penerimaan_aset', 'id_verifikator', 'riwayat penerimaan aset'],
            ['penerimaan_aset', 'id_kasi_pemeriksa', 'riwayat monitoring penerimaan'],
            ['evaluasi_vendor', 'id_kasi_aset', 'riwayat evaluasi vendor'],
            ['feedback_pengadaan', 'id_pengguna', 'feedback pengadaan'],
            ['item_perbaikan', 'id_teknisi', 'riwayat penugasan perbaikan'],
            ['kebutuhan_barang_perbaikan', 'id_kasi_penyetuju', 'persetujuan kebutuhan barang perbaikan'],
            ['riwayat_kebutuhan_barang_perbaikan', 'id_pengguna', 'riwayat kebutuhan barang perbaikan'],
            ['pemeliharaan_aset', 'id_pelaksana', 'riwayat pemeliharaan aset'],
            ['berita_acara', 'id_pembuat', 'arsip BAST'],
            ['dokumen', 'id_pengunggah', 'dokumen unggahan'],
            ['log_aktivitas', 'id_pengguna', 'log aktivitas sistem'],
        ];

        foreach ($daftarCek as [$tabel, $kolom, $label]) {
            if (Schema::hasTable($tabel) && Schema::hasColumn($tabel, $kolom)) {
                if (DB::table($tabel)->where($kolom, $id)->exists()) {
                    return $label;
                }
            }
        }

        return null;
    }

    public function resetPassword(ResetPasswordPenggunaRequest $request, User $user): RedirectResponse
    {
        $user->update([
            'password_hash' => $request->string('password')->toString(),
        ]);

        // Perubahan kolom sandi tidak ikut tercatat oleh observer, jadi dicatat di sini.
        ActivityLogger::record('reset_password', 'pengguna', $user->id_pengguna, 'Kata sandi direset oleh operator');

        // Sesi lama milik akun tersebut tidak boleh tetap berlaku setelah sandinya direset.
        if (! $user->is($request->user()) && config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))
                ->where('user_id', $user->getAuthIdentifier())
                ->delete();
        }

        return back()->with('status', 'Kata sandi berhasil direset.');
    }

    /**
     * Menyimpan seluruh peran akun dan mencatatnya di log (perubahan pivot tidak ditangkap observer).
     *
     * @param  array<int, int|string>  $idPeran
     */
    private function simpanPeran(User $user, array $idPeran): void
    {
        $user->semuaPeran()->sync(array_map('intval', $idPeran));
        $user->unsetRelation('semuaPeran');

        ActivityLogger::record(
            'ubah_peran',
            'pengguna',
            $user->id_pengguna,
            'Peran: '.implode(', ', $user->namaSemuaPeran())
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(): array
    {
        return [
            'peran' => Peran::query()->orderBy('nama_peran')->get(['id_peran', 'nama_peran']),
            'unit' => Unit::query()->orderBy('nama_unit')->get(['id_unit', 'nama_unit']),
            'subUnit' => SubUnit::query()->orderBy('nama_sub_unit')->get(['id_sub_unit', 'id_unit', 'nama_sub_unit']),
        ];
    }
}
