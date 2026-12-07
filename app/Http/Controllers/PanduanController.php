<?php

namespace App\Http\Controllers;

use App\Services\ActivityLogger;
use App\Support\PeranNama;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class PanduanController extends Controller
{
    private const FILE_PANDUAN = 'panduan_peran.json';

    /**
     * Tampilkan halaman Panduan Penggunaan sistem untuk seluruh 8 peran resmi.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $panduan = $this->muatSemuaPanduan();
        $namaPeran = $user->peran?->nama_peran;
        $peranDefault = is_string($namaPeran)
            ? (array_search($namaPeran, PeranNama::SLUG, true) ?: 'operator')
            : 'operator';

        if (! isset($panduan[$peranDefault])) {
            $peranDefault = array_key_first($panduan);
        }

        return Inertia::render('Panduan/Index', [
            'daftarPanduan' => array_values($panduan),
            'peranAktifDefault' => $peranDefault,
            'bolehEdit' => $user->hasRole('operator'),
        ]);
    }

    /**
     * Perbarui isi panduan untuk salah satu peran (khusus Operator Aset Fakultas).
     */
    public function update(Request $request, string $peran): RedirectResponse
    {
        $semua = $this->muatSemuaPanduan();

        if (! isset($semua[$peran])) {
            abort(404, 'Panduan peran tidak ditemukan.');
        }

        $validated = $request->validate([
            'judul' => ['required', 'string', 'max:150'],
            'ringkasan' => ['required', 'string', 'max:1000'],
            'langkah' => ['required', 'array', 'min:1'],
            'langkah.*' => ['required', 'string', 'max:600'],
            'catatan' => ['nullable', 'string', 'max:1000'],
        ], [
            'judul.required' => 'Judul panduan wajib diisi.',
            'ringkasan.required' => 'Ringkasan tugas peran wajib diisi.',
            'langkah.required' => 'Minimal harus ada satu langkah panduan.',
            'langkah.*.required' => 'Isi setiap langkah panduan tidak boleh kosong.',
        ]);

        $kustom = $this->muatKustom();
        $kustom[$peran] = [
            'judul' => trim($validated['judul']),
            'ringkasan' => trim($validated['ringkasan']),
            'langkah' => array_values(array_filter(array_map('trim', $validated['langkah']), fn ($l) => $l !== '')),
            'catatan' => trim((string) ($validated['catatan'] ?? '')),
            'diperbarui_oleh' => $request->user()->nama_lengkap,
            'diperbarui_pada' => now()->locale('id')->translatedFormat('d M Y, H:i'),
        ];

        Storage::disk('local')->put(
            self::FILE_PANDUAN,
            json_encode($kustom, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
        );

        ActivityLogger::record(
            'ubah_panduan',
            'panduan',
            null,
            "Memperbarui panduan penggunaan untuk peran {$semua[$peran]['label']}",
            $request->user()->id_pengguna
        );

        return redirect()
            ->route('panduan', ['peran' => $peran])
            ->with('status', "Panduan penggunaan untuk peran {$semua[$peran]['label']} berhasil diperbarui.");
    }

    /**
     * Kembalikan isi panduan suatu peran ke standar bawaan sistem (khusus Operator).
     */
    public function resetDefault(Request $request, string $peran): RedirectResponse
    {
        $bawaan = $this->panduanBawaan();

        if (! isset($bawaan[$peran])) {
            abort(404, 'Panduan peran tidak ditemukan.');
        }

        $kustom = $this->muatKustom();
        unset($kustom[$peran]);

        if (empty($kustom)) {
            Storage::disk('local')->delete(self::FILE_PANDUAN);
        } else {
            Storage::disk('local')->put(
                self::FILE_PANDUAN,
                json_encode($kustom, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
            );
        }

        ActivityLogger::record(
            'reset_panduan',
            'panduan',
            null,
            "Mengembalikan panduan peran {$bawaan[$peran]['label']} ke standar bawaan",
            $request->user()->id_pengguna
        );

        return redirect()
            ->route('panduan', ['peran' => $peran])
            ->with('status', "Panduan peran {$bawaan[$peran]['label']} berhasil dikembalikan ke isi standar.");
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function muatKustom(): array
    {
        if (! Storage::disk('local')->exists(self::FILE_PANDUAN)) {
            return [];
        }

        $raw = Storage::disk('local')->get(self::FILE_PANDUAN);
        $decoded = json_decode((string) $raw, true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Gabungkan panduan bawaan 8 peran dengan hasil suntingan Operator (jika ada).
     *
     * @return array<string, array<string, mixed>>
     */
    private function muatSemuaPanduan(): array
    {
        $bawaan = $this->panduanBawaan();
        $kustom = $this->muatKustom();

        foreach ($bawaan as $kode => $item) {
            if (isset($kustom[$kode]) && is_array($kustom[$kode])) {
                $bawaan[$kode] = array_merge($item, [
                    'judul' => $kustom[$kode]['judul'] ?? $item['judul'],
                    'ringkasan' => $kustom[$kode]['ringkasan'] ?? $item['ringkasan'],
                    'langkah' => $kustom[$kode]['langkah'] ?? $item['langkah'],
                    'catatan' => $kustom[$kode]['catatan'] ?? $item['catatan'],
                    'diperbarui_oleh' => $kustom[$kode]['diperbarui_oleh'] ?? null,
                    'diperbarui_pada' => $kustom[$kode]['diperbarui_pada'] ?? null,
                    'is_kustom' => true,
                ]);
            }
        }

        return $bawaan;
    }

    /**
     * Isi panduan resmi bawaan untuk seluruh 8 peran SIM Aset FTI Universitas Andalas.
     *
     * @return array<string, array<string, mixed>>
     */
    private function panduanBawaan(): array
    {
        return [
            'operator' => [
                'kode' => 'operator',
                'label' => 'Operator Aset Fakultas',
                'judul' => 'Panduan Operator Aset Fakultas',
                'ringkasan' => 'Bertanggung jawab atas pengelolaan Master Aset, Lokasi & Penanggung Jawab, Kartu Kendali / DIR resmi (Kode UPB 018), eksekusi transaksi yang telah didisposisi Kasi Aset, penyusunan BAST fleksibel, cetak label QR, laporan/rekonsiliasi, serta manajemen akun & hak akses.',
                'langkah' => [
                    'Kelola data inventaris pada menu Master Aset (tambah, ubah, impor/ekspor Excel .xlsx & CSV, serta cari/filter aset berdasarkan penanggung jawab dosen/pegawai). Gunakan lokasi khusus MOV-01 • Aset Bergerak (Perangkat Portabel) untuk laptop, proyektor portabel, atau perangkat bergerak lainnya.',
                    'Tetapkan ruangan dan penanggung jawab ruangan pada menu Lokasi & Penanggung Jawab. Saat PJ suatu ruangan diganti, penanggung jawab seluruh aset tetap di ruangan tersebut otomatis ikut berganti (kecuali aset bergerak).',
                    'Cetak Daftar Inventaris Ruangan (DIR) resmi berlogo FTI UNAND melalui menu Kartu Kendali Ruangan; perbarui Kode UPB (018) dan Unit Pemakai bila diperlukan.',
                    'Pantau menu Antrean Eksekusi untuk memproses pengajuan (Pengadaan, Mutasi, Perbaikan, Pengembalian) yang telah didisposisikan oleh Kasi Keuangan & Aset.',
                    'Catat barang masuk pada menu Penerimaan Aset — baik dari hasil pengadaan maupun Barang Hibah Langsung (tanpa pengajuan) — lengkap dengan metode perolehan dan unggah bukti nota.',
                    'Eksekusi Mutasi, Pengembalian & Tindak Lanjut (dapat memilih multi-tindakan per aset: Dihapus, Diperbaiki, Disimpan Gudang, atau Dilelang beserta harga lelang), serta tugaskan Perbaikan & Jadwal Pemeliharaan kepada Teknisi.',
                    'Susun Berita Acara pada menu Arsip BAST (pilih 7 preset skenario & 2 format PDF resmi). Untuk BAST Mutasi, Pihak Pertama otomatis diisi dari penanggung jawab asal aset yang menyerahkan. Draf BAST dapat diedit atau dihapus sebelum scan bertanda tangan diunggah.',
                    'Kelola akun pengguna (termasuk pintasan Lihat aset per dosen/pegawai dan fitur peran ganda bila ada rangkap jabatan), Unit/Sub-Unit, Referensi (Vendor, Kategori, Gedung), Matriks Hak Akses, dan pantau Log Aktivitas pada menu Pengguna & Hak Akses.',
                ],
                'catatan' => 'BAST yang sudah diarsipkan final (status Selesai) dan jadwal pemeliharaan yang sedang berjalan/selesai otomatis dikunci dari penghapusan demi menjaga integritas audit. Menu Aset Pribadi (Dashboard Pribadi & Aset Tanggung Jawab Pribadi) juga tersedia di sidebar untuk memantau inventaris atas nama Anda sendiri.',
                'diperbarui_oleh' => null,
                'diperbarui_pada' => null,
                'is_kustom' => false,
            ],
            'kasi-aset' => [
                'kode' => 'kasi-aset',
                'label' => 'Kasi Keuangan & Aset',
                'judul' => 'Panduan Kasi Keuangan & Aset (Kasi Aset)',
                'ringkasan' => 'Berperan sebagai pengendali teknis operasional aset fakultas: melakukan disposisi pengajuan terkonfirmasi Kepala Kantor kepada Operator Aset serta memverifikasi setiap penerimaan barang (pengadaan maupun hibah langsung).',
                'langkah' => [
                    'Buka Dashboard Kasi Aset untuk memantau jumlah pengajuan menunggu disposisi dan penerimaan barang yang menunggu verifikasi monitoring.',
                    'Buka menu Disposisi Pengajuan, tinjau rincian pengajuan yang telah dikonfirmasi Kepala Kantor, lalu berikan catatan instruksi teknis dan teruskan ke Operator Aset.',
                    'Buka menu Monitoring Penerimaan untuk memeriksa kesesuaian bukti nota, jumlah fisik, dan rincian aset yang baru dicatat oleh Operator (baik Pengadaan maupun Hibah Langsung).',
                    'Simpan status verifikasi monitoring (Sesuai / Perlu Catatan) beserta keterangan hasil pemeriksaan.',
                    'Gunakan menu Laporan & Rekonsiliasi serta Arsip BAST untuk memantau perkembangan inventaris dan kelengkapan dokumen resmi fakultas.',
                ],
                'catatan' => 'Kasi Keuangan & Aset juga tercantum sebagai penandatangan resmi pada dokumen Daftar Inventaris Ruangan (DIR) dan Laporan Inventaris FTI Universitas Andalas. Kelompok menu Aset Pribadi tersedia di sidebar untuk memantau aset tanggung jawab pribadi Anda.',
                'diperbarui_oleh' => null,
                'diperbarui_pada' => null,
                'is_kustom' => false,
            ],
            'pimpinan1' => [
                'kode' => 'pimpinan1',
                'label' => 'Dekan',
                'judul' => 'Panduan Dekan FTI',
                'ringkasan' => 'Pemegang otoritas persetujuan tingkat pertama di Fakultas untuk meninjau, menyetujui, atau menolak pengajuan aset yang dikirim langsung oleh Ketua Departemen / Kepala Unit.',
                'langkah' => [
                    'Buka Dashboard Dekan untuk melihat ringkasan total aset, kondisi inventaris fakultas, dan jumlah pengajuan yang menunggu keputusan Dekan.',
                    'Buka menu Persetujuan Dekan untuk melihat antrean usulan Pengadaan, Perbaikan, Mutasi, dan Pengembalian aset dari tiap departemen/unit.',
                    'Klik Detail pada pengajuan untuk meninjau daftar barang, estimasi anggaran, dan berkas lampiran pendukung (RAB/surat usulan).',
                    'Pilih keputusan Setujui atau Tolak beserta catatan arahan/disposisi. Hasil keputusan akan diteruskan secara berjenjang ke Wakil Dekan II.',
                    'Gunakan menu Laporan Aset untuk memantau rekap inventaris, nilai buku/penyusutan, rekonsiliasi aset, serta pratinjau/unduh dokumen PDF resmi fakultas.',
                ],
                'catatan' => 'Baik keputusan persetujuan maupun catatan penolakan Dekan tetap diteruskan melalui Wakil Dekan II dan Kepala Kantor agar tercatat tertib dalam alur administrasi fakultas. Kelompok menu Aset Pribadi di sidebar menampilkan aset yang ditetapkan atas nama pribadi Anda.',
                'diperbarui_oleh' => null,
                'diperbarui_pada' => null,
                'is_kustom' => false,
            ],
            'pimpinan2' => [
                'kode' => 'pimpinan2',
                'label' => 'Wakil Dekan II',
                'judul' => 'Panduan Wakil Dekan II',
                'ringkasan' => 'Bertugas memverifikasi kelayakan anggaran, sarana prasarana, dan kebijakan atas pengajuan yang telah ditinjau Dekan, meneruskan disposisi ke Kepala Kantor, serta menjadi penandatangan resmi BAST dan DIR.',
                'langkah' => [
                    'Buka Dashboard Wadek II untuk memantau ringkasan inventaris fakultas dan antrean pengajuan yang menunggu verifikasi Wakil Dekan II.',
                    'Buka menu Verifikasi Wadek II, klik Detail pada pengajuan yang masuk dari Dekan untuk memeriksa catatan Dekan, estimasi anggaran, dan kelengkapan dokumen.',
                    'Berikan keputusan verifikasi (Terima / Tolak) disertai catatan disposisi untuk diteruskan kepada Kepala Kantor.',
                    'Jika berkas merupakan penolakan dari Dekan, tinjau alasannya dan teruskan catatan tersebut ke Kepala Kantor agar disampaikan kembali kepada Ketua Departemen.',
                    'Pantau ringkasan nilai aset, penyusutan, status rekonsiliasi, dan pratinjau/unduh laporan PDF pada menu Laporan Aset.',
                ],
                'catatan' => 'Wakil Dekan II berperan sebagai Penanggung Jawab Barang Milik UNAND pada dokumen BAST serah terima dan DIR resmi FTI. Kelompok menu Aset Pribadi di sidebar menampilkan aset tanggung jawab pribadi Anda tanpa perlu peran tambahan Pegawai/Dosen.',
                'diperbarui_oleh' => null,
                'diperbarui_pada' => null,
                'is_kustom' => false,
            ],
            'kepala-kantor' => [
                'kode' => 'kepala-kantor',
                'label' => 'Kepala Kantor',
                'judul' => 'Panduan Kepala Kantor FTI',
                'ringkasan' => 'Melakukan konfirmasi administratif akhir terhadap hasil verifikasi Dekan dan Wakil Dekan II sebelum disposisi diteruskan ke Kasi Keuangan & Aset atau dikembalikan ke Pemohon.',
                'langkah' => [
                    'Buka Dashboard Kepala Kantor untuk memantau status pengajuan yang menunggu konfirmasi administrasi.',
                    'Buka menu Konfirmasi Pengajuan dan buka Detail pengajuan yang masuk dari Wakil Dekan II.',
                    'Periksa kesesuaian keputusan Dekan & Wakil Dekan II beserta kelengkapan berkas pendukung.',
                    'Untuk pengajuan yang disetujui pimpinan, klik Konfirmasi & Teruskan ke Kasi Aset agar segera didisposisikan ke Operator.',
                    'Untuk pengajuan yang ditolak atau perlu perbaikan, konfirmasikan pengembalian berkas beserta catatannya kepada Ketua Departemen / Pemohon.',
                ],
                'catatan' => 'Menu Laporan Aset (termasuk Pratinjau dokumen / unduh PDF) tersedia untuk membantu koordinasi administrasi tata usaha. Kelompok menu Aset Pribadi di sidebar juga tersedia untuk melihat inventaris tanggung jawab pribadi Anda.',
                'diperbarui_oleh' => null,
                'diperbarui_pada' => null,
                'is_kustom' => false,
            ],
            'pemohon' => [
                'kode' => 'pemohon',
                'label' => 'Kepala Unit / Pemohon (Ketua Departemen)',
                'judul' => 'Panduan Kepala Unit / Pemohon',
                'ringkasan' => 'Mengelola inventaris aset di tingkat departemen/unit, menampung usulan dari Pegawai/Dosen di unitnya, serta mengajukan usulan resmi Pengadaan, Perbaikan, Mutasi, dan Pengembalian aset langsung ke Dekan.',
                'langkah' => [
                    'Pantau daftar aset milik unit pada menu Daftar Aset Unit dan lacak mutasinya melalui Riwayat Perpindahan.',
                    'Buat pengajuan baru melalui menu Pengajuan Pengadaan, Pengajuan Perbaikan, Pengajuan Mutasi, atau Pengajuan Pengembalian, lalu unggah dokumen lampiran wajib (RAB/surat usulan/foto fisik).',
                    'Anda dapat menyimpan pengajuan sebagai Draf terlebih dahulu, mengedit draf, atau menghapus draf murni melalui menu Daftar Pengajuan sebelum dikirim.',
                    'Tinjau usulan tampungan dari Pegawai/Dosen unit pada Daftar Pengajuan (ditandai label Usulan dari Pegawai/Dosen), lengkapi berkas bila perlu, lalu klik Ajukan ke Fakultas.',
                    'Pantau progres persetujuan berjenjang (Dekan → Wadek II → Kepala Kantor → Kasi Aset → Operator) secara real-time melalui halaman Detail Pengajuan.',
                ],
                'catatan' => 'Kelompok menu Aset Pribadi (Dashboard Pribadi & Aset Tanggung Jawab Pribadi) otomatis tersedia di sidebar tanpa perlu menambahkan peran ganda Pegawai/Dosen. Pengajuan resmi unit tetap dilakukan langsung melalui menu Pengajuan.',
                'diperbarui_oleh' => null,
                'diperbarui_pada' => null,
                'is_kustom' => false,
            ],
            'pegawai' => [
                'kode' => 'pegawai',
                'label' => 'Pegawai / Dosen',
                'judul' => 'Panduan Pegawai / Dosen',
                'ringkasan' => 'Memantau daftar aset yang menjadi tanggung jawab pribadi serta menyampaikan usulan kebutuhan pengadaan, perbaikan, mutasi, atau pengembalian aset kepada Ketua Departemen / Kepala Unit.',
                'langkah' => [
                    'Buka Dashboard Pribadi untuk melihat ringkasan jumlah aset yang sedang berada dalam tanggung jawab Anda, aktivitas inventaris terbaru, dan status usulan.',
                    'Buka menu Aset Tanggung Jawab Pribadi untuk memeriksa kode aset, ruangan tanggung jawab, dokumen penetapan (BAST), spesifikasi, dan kondisi aset yang Anda pegang.',
                    'Buka menu Usulan Aset ke Unit untuk menyampaikan usulan Pengadaan (mendukung lokasi ruangan maupun Aset Bergerak / Perangkat Portabel), Perbaikan (sertakan foto kerusakan), Mutasi, atau Pengembalian aset.',
                    'Usulan yang dikirim akan masuk ke daftar tampungan Ketua Departemen / Kepala Unit untuk ditinjau dan diajukan resmi ke Fakultas.',
                    'Pantau status tindak lanjut setiap usulan Anda pada menu Riwayat Pengajuan Saya.',
                ],
                'catatan' => 'Gunakan pemindaian kode QR yang tertempel pada fisik barang jika ingin melihat cepat identitas dan riwayat perbaikan suatu aset.',
                'diperbarui_oleh' => null,
                'diperbarui_pada' => null,
                'is_kustom' => false,
            ],
            'teknisi' => [
                'kode' => 'teknisi',
                'label' => 'Teknisi Fakultas',
                'judul' => 'Panduan Teknisi Fakultas',
                'ringkasan' => 'Melaksanakan tugas perbaikan aset yang ditugaskan oleh Operator Aset serta menjalankan jadwal pemeliharaan berkala aset fakultas dan melaporkan hasil pengerjaannya.',
                'langkah' => [
                    'Buka Dashboard Teknisi untuk melihat jumlah tugas perbaikan aktif dan jadwal pemeliharaan berkala yang ditugaskan kepada Anda.',
                    'Buka menu Tugas Perbaikan, pilih aset yang rusak, lihat deskripsi serta foto kerusakan, lalu perbarui status pengerjaan (Sedang Diperbaiki / Perlu Vendor / Selesai).',
                    'Saat perbaikan selesai, catat hasil perbaikan, biaya aktual (jika ada), dan tentukan kondisi akhir aset (Baik / Kurang Baik / Rusak Berat).',
                    'Pada tab/bagian Jadwal Pemeliharaan, perbarui status pelaksanaan pemeliharaan rutin menjadi Sedang Berjalan atau Selesai beserta uraian tindakan.',
                    'Tinjau seluruh catatan pekerjaan yang telah diselesaikan pada menu Riwayat Pekerjaan.',
                ],
                'catatan' => 'Jika kerusakan memerlukan penanganan pihak ketiga, tandai Perlu Vendor beserta estimasi biaya agar dapat ditindaklanjuti oleh Operator Aset. Kelompok menu Aset Pribadi di sidebar juga tersedia untuk memantau inventaris tanggung jawab pribadi Anda.',
                'diperbarui_oleh' => null,
                'diperbarui_pada' => null,
                'is_kustom' => false,
            ],
        ];
    }
}
