<?php

namespace App\Http\Controllers;

use App\Models\Gedung;
use App\Models\KategoriAset;
use App\Models\User;
use App\Models\Vendor;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ReferensiController extends Controller
{
    public function index(): Response
    {
        $this->authorize('viewAny', User::class);

        $daftarVendor = Vendor::query()
            ->withCount(['penerimaanAset', 'perbaikan', 'pemeliharaan'])
            ->orderBy('nama_vendor')
            ->get()
            ->map(fn (Vendor $v) => [
                'id_vendor' => $v->id_vendor,
                'nama_vendor' => $v->nama_vendor,
                'alamat' => $v->alamat,
                'kontak' => $v->kontak,
                'dipakai_count' => (int) $v->penerimaan_aset_count + (int) $v->perbaikan_count + (int) $v->pemeliharaan_count,
            ]);

        $daftarKategori = KategoriAset::query()
            ->withCount(['aset', 'itemPengadaan'])
            ->orderBy('kode_kategori')
            ->get()
            ->map(fn (KategoriAset $k) => [
                'id_kategori' => $k->id_kategori,
                'kode_kategori' => $k->kode_kategori,
                'nama_kategori' => $k->nama_kategori,
                'masa_manfaat_tahun' => (int) $k->masa_manfaat_tahun,
                'dipakai_count' => (int) $k->aset_count + (int) $k->item_pengadaan_count,
            ]);

        $daftarGedung = Gedung::query()
            ->withCount('ruangan')
            ->orderBy('kode_gedung')
            ->get()
            ->map(fn (Gedung $g) => [
                'id_gedung' => $g->id_gedung,
                'kode_gedung' => $g->kode_gedung,
                'nama_gedung' => $g->nama_gedung,
                'ruangan_count' => (int) $g->ruangan_count,
            ]);

        return Inertia::render('Referensi/Index', [
            'daftarVendor' => $daftarVendor,
            'daftarKategori' => $daftarKategori,
            'daftarGedung' => $daftarGedung,
        ]);
    }

    // ─────────────────────────────────────────────────────────────
    // 1. CRUD VENDOR
    // ─────────────────────────────────────────────────────────────

    public function storeVendor(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'nama_vendor' => ['required', 'string', 'max:150'],
            'kontak' => ['required', 'string', 'max:50'],
            'alamat' => ['required', 'string', 'max:500'],
        ], [
            'nama_vendor.required' => 'Nama vendor wajib diisi.',
            'kontak.required' => 'Nomor telepon / kontak vendor wajib diisi.',
            'alamat.required' => 'Alamat vendor wajib diisi.',
        ]);

        $namaNormalized = mb_strtolower(trim((string) $data['nama_vendor']));
        $duplikat = Vendor::query()
            ->whereRaw('LOWER(TRIM(nama_vendor)) = ?', [$namaNormalized])
            ->exists();

        if ($duplikat) {
            throw ValidationException::withMessages([
                'nama_vendor' => 'Vendor dengan nama tersebut sudah terdaftar di master vendor. Silakan pilih dari daftar vendor.',
            ]);
        }

        $vendor = Vendor::query()->create([
            'nama_vendor' => trim((string) $data['nama_vendor']),
            'kontak' => trim((string) $data['kontak']),
            'alamat' => trim((string) $data['alamat']),
        ]);

        ActivityLogger::record('tambah_vendor', 'vendor', $vendor->id_vendor, "Menambahkan vendor {$vendor->nama_vendor}");

        return back()
            ->with('status', "Vendor {$vendor->nama_vendor} berhasil ditambahkan.");
    }

    /**
     * Tambah vendor baru secara cepat (AJAX/JSON) dari formulir pengajuan pengadaan
     * oleh Pemohon / Kepala Departemen, Pegawai/Dosen, Kepala Kantor, atau Operator.
     */
    public function storeVendorCepat(Request $request): JsonResponse
    {
        $data = $request->validate([
            'nama_vendor' => ['required', 'string', 'max:150'],
            'kontak' => ['required', 'string', 'max:50'],
            'alamat' => ['required', 'string', 'max:500'],
        ], [
            'nama_vendor.required' => 'Nama vendor wajib diisi.',
            'kontak.required' => 'Nomor telepon / kontak vendor wajib diisi.',
            'alamat.required' => 'Alamat vendor wajib diisi.',
        ]);

        $namaNormalized = mb_strtolower(trim((string) $data['nama_vendor']));
        $duplikat = Vendor::query()
            ->whereRaw('LOWER(TRIM(nama_vendor)) = ?', [$namaNormalized])
            ->exists();

        if ($duplikat) {
            throw ValidationException::withMessages([
                'nama_vendor' => 'Vendor dengan nama tersebut sudah terdaftar di master vendor. Silakan pilih dari daftar vendor.',
            ]);
        }

        $vendor = Vendor::query()->create([
            'nama_vendor' => trim((string) $data['nama_vendor']),
            'kontak' => trim((string) $data['kontak']),
            'alamat' => trim((string) $data['alamat']),
        ]);

        ActivityLogger::record(
            'tambah_vendor',
            'vendor',
            $vendor->id_vendor,
            "Menambahkan vendor baru {$vendor->nama_vendor} dari formulir pengajuan",
            $request->user()?->id_pengguna
        );

        return response()->json([
            'message' => "Vendor {$vendor->nama_vendor} berhasil ditambahkan.",
            'vendor' => [
                'id_vendor' => $vendor->id_vendor,
                'nama_vendor' => $vendor->nama_vendor,
                'kontak' => $vendor->kontak,
                'alamat' => $vendor->alamat,
            ],
        ], 201);
    }

    public function updateVendor(Request $request, Vendor $vendor): RedirectResponse
    {
        $data = $request->validate([
            'nama_vendor' => ['required', 'string', 'max:150'],
            'kontak' => ['required', 'string', 'max:50'],
            'alamat' => ['required', 'string', 'max:500'],
        ]);

        $vendor->update($data);

        ActivityLogger::record('ubah_vendor', 'vendor', $vendor->id_vendor, "Memperbarui vendor {$vendor->nama_vendor}");

        return back()
            ->with('status', "Data vendor {$vendor->nama_vendor} berhasil diperbarui.");
    }

    public function destroyVendor(Vendor $vendor): RedirectResponse
    {
        if ($vendor->penerimaanAset()->exists() || $vendor->perbaikan()->exists() || $vendor->pemeliharaan()->exists()) {
            return back()->withErrors([
                'status' => "Vendor {$vendor->nama_vendor} tidak dapat dihapus karena sudah tercatat pada transaksi penerimaan, perbaikan, atau pemeliharaan aset.",
            ]);
        }

        $nama = $vendor->nama_vendor;
        $id = $vendor->id_vendor;
        $vendor->delete();

        ActivityLogger::record('hapus_vendor', 'vendor', $id, "Menghapus vendor {$nama}");

        return back()
            ->with('status', "Vendor {$nama} berhasil dihapus.");
    }

    // ─────────────────────────────────────────────────────────────
    // 2. CRUD KATEGORI ASET
    // ─────────────────────────────────────────────────────────────

    public function storeKategori(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'kode_kategori' => ['required', 'string', 'max:20', 'unique:kategori_aset,kode_kategori'],
            'nama_kategori' => ['required', 'string', 'max:100'],
            'masa_manfaat_tahun' => ['required', 'integer', 'min:1', 'max:50'],
        ], [
            'kode_kategori.required' => 'Kode kategori wajib diisi.',
            'kode_kategori.unique' => 'Kode kategori sudah terdaftar.',
            'nama_kategori.required' => 'Nama kategori aset wajib diisi.',
            'masa_manfaat_tahun.required' => 'Masa manfaat (tahun) wajib diisi.',
        ]);

        $data['kode_kategori'] = strtoupper(trim($data['kode_kategori']));
        $kategori = KategoriAset::query()->create($data);

        ActivityLogger::record('tambah_kategori', 'kategori_aset', $kategori->id_kategori, "Menambahkan kategori aset {$kategori->kode_kategori} - {$kategori->nama_kategori}");

        return back()
            ->with('status', "Kategori aset {$kategori->nama_kategori} ({$kategori->kode_kategori}) berhasil ditambahkan.");
    }

    public function updateKategori(Request $request, KategoriAset $kategori): RedirectResponse
    {
        $data = $request->validate([
            'kode_kategori' => [
                'required',
                'string',
                'max:20',
                Rule::unique('kategori_aset', 'kode_kategori')->ignore($kategori->id_kategori, 'id_kategori'),
            ],
            'nama_kategori' => ['required', 'string', 'max:100'],
            'masa_manfaat_tahun' => ['required', 'integer', 'min:1', 'max:50'],
        ]);

        $data['kode_kategori'] = strtoupper(trim($data['kode_kategori']));
        $kategori->update($data);

        ActivityLogger::record('ubah_kategori', 'kategori_aset', $kategori->id_kategori, "Memperbarui kategori aset {$kategori->kode_kategori}");

        return back()
            ->with('status', "Kategori aset {$kategori->nama_kategori} berhasil diperbarui.");
    }

    public function destroyKategori(KategoriAset $kategori): RedirectResponse
    {
        if ($kategori->aset()->exists() || $kategori->itemPengadaan()->exists()) {
            return back()->withErrors([
                'status' => "Kategori {$kategori->nama_kategori} tidak dapat dihapus karena masih digunakan oleh data master aset atau item pengadaan.",
            ]);
        }

        $nama = $kategori->nama_kategori;
        $id = $kategori->id_kategori;
        $kategori->delete();

        ActivityLogger::record('hapus_kategori', 'kategori_aset', $id, "Menghapus kategori aset {$nama}");

        return back()
            ->with('status', "Kategori aset {$nama} berhasil dihapus.");
    }

    // ─────────────────────────────────────────────────────────────
    // 3. CRUD GEDUNG
    // ─────────────────────────────────────────────────────────────

    public function storeGedung(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'kode_gedung' => ['required', 'string', 'max:20', 'unique:gedung,kode_gedung'],
            'nama_gedung' => ['required', 'string', 'max:100'],
        ], [
            'kode_gedung.required' => 'Kode gedung wajib diisi.',
            'kode_gedung.unique' => 'Kode gedung sudah terdaftar.',
            'nama_gedung.required' => 'Nama gedung wajib diisi.',
        ]);

        $data['kode_gedung'] = strtoupper(trim($data['kode_gedung']));
        $gedung = Gedung::query()->create($data);

        ActivityLogger::record('tambah_gedung', 'gedung', $gedung->id_gedung, "Menambahkan gedung {$gedung->kode_gedung} - {$gedung->nama_gedung}");

        return back()
            ->with('status', "Gedung {$gedung->nama_gedung} ({$gedung->kode_gedung}) berhasil ditambahkan.");
    }

    public function updateGedung(Request $request, Gedung $gedung): RedirectResponse
    {
        $data = $request->validate([
            'kode_gedung' => [
                'required',
                'string',
                'max:20',
                Rule::unique('gedung', 'kode_gedung')->ignore($gedung->id_gedung, 'id_gedung'),
            ],
            'nama_gedung' => ['required', 'string', 'max:100'],
        ]);

        $data['kode_gedung'] = strtoupper(trim($data['kode_gedung']));
        $gedung->update($data);

        ActivityLogger::record('ubah_gedung', 'gedung', $gedung->id_gedung, "Memperbarui gedung {$gedung->kode_gedung}");

        return back()
            ->with('status', "Data gedung {$gedung->nama_gedung} berhasil diperbarui.");
    }

    public function destroyGedung(Gedung $gedung): RedirectResponse
    {
        if ($gedung->ruangan()->exists()) {
            return back()->withErrors([
                'status' => "Gedung {$gedung->nama_gedung} tidak dapat dihapus karena masih memiliki ruangan terdaftar.",
            ]);
        }

        $nama = $gedung->nama_gedung;
        $id = $gedung->id_gedung;
        $gedung->delete();

        ActivityLogger::record('hapus_gedung', 'gedung', $id, "Menghapus gedung {$nama}");

        return back()
            ->with('status', "Gedung {$nama} berhasil dihapus.");
    }
}
