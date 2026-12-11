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
                'ringkasan' => 'Bertanggung jawab atas pengelolaan Master Aset, Lokasi & Penanggung Jawab, Kartu Kendali / DIR resmi (Kode UPB 018), eksekusi transaksi yang telah didisposisi Kasi Aset, penerimaan barang (pengadaan & hibah), penyusunan BAST 3 tahap, cetak label QR, laporan/rekonsiliasi, serta manajemen akun & hak akses.',
                'langkah' => [
                    'Gunakan menu sidebar model dropdown (klik judul grup untuk membuka/menutup daftar menu; grup yang terbuka ditandai warna hijau) agar navigasi seluruh modul tetap ringkas.',
                    'Kelola data inventaris pada menu Master Aset (tambah, ubah, impor/ekspor Excel .xlsx & CSV). Manfaatkan filter Penanggung Jawab (Sudah ada PJ / Belum ada PJ / per nama), filter Lokasi (termasuk Belum ditempatkan — Gudang / Menunggu BAST), serta tab Gudang Fakultas untuk memantau aset yang disimpan di gudang.',
                    'Gunakan lokasi khusus MOV-01 • Aset Bergerak (Perangkat Portabel) untuk laptop, proyektor portabel, kamera, atau perangkat pinjam pakai pribadi. Ruangan MOV-01 otomatis dikecualikan dari daftar ruangan DIR.',
                    'Tetapkan ruangan dan penanggung jawab ruangan pada menu Lokasi & Penanggung Jawab. Saat PJ suatu ruangan diganti, penanggung jawab seluruh aset tetap di ruangan tersebut otomatis ikut berganti (kecuali aset bergerak).',
                    'Cetak Daftar Inventaris Ruangan (DIR) resmi berlogo FTI UNAND melalui menu Kartu Kendali Ruangan (Format DIR Resmi Agregat maupun Rincian per Kode Aset) serta perbarui Kode UPB (018) dan Unit Pemakai bila diperlukan.',
                    'Pantau menu Antrean Eksekusi untuk memproses pengajuan (Pengadaan, Mutasi, Perbaikan, Pengembalian) yang telah didisposisikan oleh Kasi Keuangan & Aset.',
                    'Catat barang masuk pada menu Penerimaan Aset — baik dari hasil Pengadaan (mendukung penerimaan bertahap / multi-vendor per nota) maupun Barang Hibah Langsung (tanpa pengajuan). Pada pengadaan, gunakan checkbox "Sesuaikan ruangan & penanggung jawab dengan data pengajuan" (bila tidak dicentang, dropdown ruangan & PJ terbuka bebas untuk diubah atau dikosongkan).',
                    'Setelah simpan penerimaan, halaman kembali ke /penerimaan dan unit aset langsung teregistrasi di Master Aset dengan status Belum ditempatkan / Belum ada PJ (menunggu BAST). Klik tombol "+ Buat BAST" pada baris Riwayat Verifikasi Penerimaan untuk menyusun BAST 3 tahap (1. Jenis & Transaksi → 2. Para Pihak → 3. Rincian Barang).',
                    'Saat Draf BAST Penerimaan atau BAST Hibah disimpan, sistem otomatis menetapkan ruangan tujuan dan Penanggung Jawab pengusul asli (Pegawai/Dosen atau Kepala Unit) ke Master Aset — meskipun Pihak Kedua di dokumen BAST adalah Kepala Unit. Unduh PDF resmi untuk ditandatangani, lalu unggah scan finalnya untuk mengarsipkan BAST.',
                    'Eksekusi Mutasi, Pengembalian & Tindak Lanjut (multi-tindakan per aset: Dihapus, Diperbaiki, Disimpan di Gudang Fakultas, atau Dilelang beserta harga lelang), tugaskan Perbaikan & Jadwal Pemeliharaan Berkala kepada Teknisi, cetak Label QR, serta kelola Akun/Hak Akses, Referensi (Vendor, Kategori, Gedung), dan Log Aktivitas.',
                ],
                'catatan' => 'BAST yang sudah diarsipkan final (status Selesai) dan jadwal pemeliharaan yang sedang berjalan/selesai otomatis dikunci dari penghapusan demi integritas audit. Menu Aset Pribadi (dropdown di bagian bawah sidebar) juga tersedia untuk memantau inventaris atas nama Anda sendiri.',
                'diperbarui_oleh' => null,
                'diperbarui_pada' => null,
                'is_kustom' => false,
            ],
            'kasi-aset' => [
                'kode' => 'kasi-aset',
                'label' => 'Kasi Keuangan & Aset',
                'judul' => 'Panduan Kasi Keuangan & Aset (Kasi Aset)',
                'ringkasan' => 'Berperan sebagai pengendali teknis operasional aset fakultas: melakukan disposisi pengajuan terkonfirmasi Kepala Kantor kepada Operator Aset, memonitor setiap penerimaan barang (pengadaan maupun hibah langsung), serta memiliki akses eksekusi dan pelaporan inventaris.',
                'langkah' => [
                    'Buka Dashboard Kasi Aset untuk memantau jumlah pengajuan menunggu disposisi dan penerimaan barang yang menunggu verifikasi monitoring.',
                    'Buka menu Disposisi Pengajuan, tinjau rincian pengajuan (termasuk hasil seleksi item dan pengelompokan vendor dari Kepala Kantor), lalu berikan catatan instruksi teknis dan teruskan ke Operator Aset.',
                    'Buka menu Monitoring Penerimaan untuk memeriksa kesesuaian bukti nota, jumlah fisik, rincian aset yang baru dicatat oleh Operator (baik Pengadaan maupun Hibah Langsung), serta kelengkapan BAST-nya.',
                    'Simpan status verifikasi monitoring (Terverifikasi / Perlu Catatan) beserta keterangan hasil pemeriksaan.',
                    'Jika diperlukan, Kasi Aset juga dapat mengakses langsung menu Eksekusi & Siklus Aset (Penerimaan, Mutasi, Pengembalian, Perbaikan, Pemeliharaan), Master Aset (dengan filter PJ & Gudang Fakultas), Arsip BAST, serta Laporan & Rekonsiliasi.',
                ],
                'catatan' => 'Kasi Keuangan & Aset tercantum sebagai penandatangan resmi pada dokumen Daftar Inventaris Ruangan (DIR) dan Laporan Inventaris FTI Universitas Andalas. Dropdown Aset Pribadi di sidebar tersedia untuk memantau inventaris tanggung jawab pribadi Anda.',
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
                    'Klik Detail pada pengajuan untuk meninjau daftar barang, vendor rekomendasi, estimasi anggaran, lokasi penempatan, serta berkas lampiran pendukung (RAB/surat usulan/foto fisik).',
                    'Pilih keputusan Setujui & Arahkan ke Wadek II atau Tolak beserta catatan arahan/disposisi. Hasil keputusan akan diteruskan secara berjenjang ke Wakil Dekan II.',
                    'Gunakan menu Laporan Aset untuk memantau rekap inventaris, nilai buku/penyusutan, rekonsiliasi aset, serta pratinjau/unduh dokumen PDF resmi fakultas.',
                ],
                'catatan' => 'Baik keputusan persetujuan maupun catatan penolakan Dekan tetap diteruskan melalui Wakil Dekan II dan Kepala Kantor agar tercatat tertib dalam alur administrasi fakultas. Dropdown Aset Pribadi di sidebar menampilkan aset atas nama pribadi Anda.',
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
                    'Buka menu Verifikasi Wadek II, klik Detail pada pengajuan yang masuk dari Dekan untuk memeriksa catatan Dekan, daftar item & estimasi anggaran, serta kelengkapan dokumen lampiran.',
                    'Berikan keputusan verifikasi (Terima & Teruskan ke Kepala Kantor / Tolak) disertai catatan disposisi untuk diteruskan kepada Kepala Kantor.',
                    'Jika berkas merupakan penolakan dari Dekan, tinjau alasannya dan teruskan catatan tersebut ke Kepala Kantor agar disampaikan kembali kepada Ketua Departemen.',
                    'Pantau ringkasan nilai aset, penyusutan, status rekonsiliasi, dan pratinjau/unduh laporan PDF pada menu Laporan Aset.',
                ],
                'catatan' => 'Wakil Dekan II berperan sebagai Penanggung Jawab Barang Milik UNAND pada dokumen BAST serah terima dan DIR resmi FTI. Dropdown Aset Pribadi di sidebar menampilkan aset tanggung jawab pribadi Anda tanpa perlu peran tambahan Pegawai/Dosen.',
                'diperbarui_oleh' => null,
                'diperbarui_pada' => null,
                'is_kustom' => false,
            ],
            'kepala-kantor' => [
                'kode' => 'kepala-kantor',
                'label' => 'Kepala Kantor',
                'judul' => 'Panduan Kepala Kantor FTI',
                'ringkasan' => 'Melakukan konfirmasi administratif akhir, seleksi item pengadaan yang disetujui, serta pengelompokan dan disposisi massal berdasarkan vendor yang sama (termasuk lintas departemen) sebelum diteruskan ke Kasi Keuangan & Aset.',
                'langkah' => [
                    'Buka Dashboard Kepala Kantor untuk memantau status pengajuan yang menunggu konfirmasi administrasi.',
                    'Buka menu Konfirmasi Pengajuan dan buka Detail pengajuan yang masuk dari Wakil Dekan II untuk memeriksa keputusan pimpinan beserta kelengkapan berkas pendukung.',
                    'Khusus Pengajuan Pengadaan: Anda dapat mencentang item mana saja yang disetujui (item yang tidak dicentang otomatis ditandai ditolak dan tidak masuk ke proses penerimaan) serta menetapkan atau mengubah Vendor per item barang.',
                    'Untuk pengadaan dari beberapa departemen berbeda yang dibeli dari satu vendor yang sama, gunakan filter Vendor pada halaman Konfirmasi Pengajuan, centang seluruh pengajuan pada vendor tersebut, lalu klik Disposisi Massal per Vendor agar Kasi Aset & Operator memprosesnya sekali jalan.',
                    'Untuk pengajuan satuan yang disetujui, klik Teruskan ke Kasi Aset; sedangkan untuk pengajuan yang ditolak pimpinan, konfirmasikan pengembalian berkas beserta catatannya kepada Ketua Departemen / Pemohon.',
                ],
                'catatan' => 'Menu Laporan Aset (termasuk Pratinjau dokumen / unduh PDF) tersedia untuk mendukung koordinasi administrasi tata usaha. Dropdown Aset Pribadi di sidebar juga tersedia untuk melihat inventaris tanggung jawab pribadi Anda.',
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
                    'Pantau daftar aset milik unit pada menu Daftar Aset Unit dan lacak perpindahannya melalui Riwayat Perpindahan.',
                    'Buat pengajuan baru melalui menu Pengajuan Pengadaan (dapat memilih ruangan unit maupun MOV-01 • Aset Bergerak, memilih vendor per item, atau menambah vendor langsung lewat tombol "+ Vendor Baru"), Pengajuan Perbaikan, Pengajuan Mutasi (ruangan tujuan harus berbeda), atau Pengajuan Pengembalian.',
                    'Unggah dokumen lampiran wajib (RAB/surat usulan/foto fisik). Anda dapat menyimpan pengajuan sebagai Draf terlebih dahulu, mengedit draf, atau menghapus draf murni melalui menu Daftar Pengajuan sebelum dikirim.',
                    'Tinjau usulan tampungan dari Pegawai/Dosen unit pada Daftar Pengajuan (ditandai label Usulan dari Pegawai/Dosen), lengkapi berkas lampiran RAB melalui tombol Edit bila belum ada, lalu klik Ajukan Resmi ke Fakultas.',
                    'Pantau progres persetujuan berjenjang (Dekan → Wadek II → Kepala Kantor → Kasi Aset → Operator) secara real-time melalui halaman Detail Pengajuan.',
                ],
                'catatan' => 'Pada pengadaan yang berasal dari usulan Pegawai/Dosen, meskipun nama Kepala Unit tercantum sebagai Pihak Kedua di BAST, setelah BAST diterbitkan penanggung jawab aset di Master Aset akan otomatis tercatat atas nama Pegawai/Dosen pengusul asli. Dropdown Aset Pribadi tersedia otomatis di sidebar.',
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
                    'Buka menu Aset Tanggung Jawab Pribadi untuk memeriksa kode aset, ruangan penempatan, dokumen penetapan (BAST), spesifikasi, dan kondisi aset yang Anda pegang.',
                    'Buka menu Usulan Aset ke Unit untuk menyampaikan usulan Pengadaan (dapat memilih lokasi ruangan departemen maupun MOV-01 • Aset Bergerak, serta memilih vendor atau menambah via "+ Vendor Baru"), Perbaikan (sertakan foto kerusakan), Mutasi, atau Pengembalian aset.',
                    'Usulan yang dikirim akan masuk ke daftar tampungan Ketua Departemen / Kepala Unit untuk dilengkapi berkas RAB dan diajukan resmi ke Fakultas.',
                    'Pantau status tindak lanjut setiap usulan Anda pada menu Riwayat Pengajuan Saya. Setelah barang pengadaan diterima dan BAST selesai disusun oleh Operator, aset tersebut akan otomatis masuk ke daftar Aset Tanggung Jawab Pribadi Anda.',
                ],
                'catatan' => 'Gunakan pemindaian kode QR yang tertempel pada fisik barang jika ingin melihat cepat identitas, status perbaikan, riwayat pemeliharaan, dan riwayat penempatan suatu aset.',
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
                    'Buka menu Tugas Perbaikan, pilih aset yang rusak, tinjau deskripsi serta foto kerusakan, lalu perbarui status pengerjaan (Sedang Diperbaiki / Perlu Vendor / Selesai).',
                    'Saat perbaikan selesai, catat analisis kerusakan, tindakan perbaikan, biaya aktual (jika ada), dan tentukan kondisi akhir aset (Baik / Kurang Baik / Rusak Berat) agar status aset di Master Aset otomatis kembali Aktif.',
                    'Pada tab Jadwal Pemeliharaan Aset, perbarui status pelaksanaan pemeliharaan rutin menjadi Sedang Berjalan atau Selesai beserta uraian tindakan. Tombol "Update status" otomatis aktif pada hari-H jadwal pelaksanaan (sebelum hari-H berstatus Menunggu jadwal).',
                    'Tinjau seluruh catatan perbaikan dan pemeliharaan yang telah diselesaikan pada menu Riwayat Pekerjaan.',
                ],
                'catatan' => 'Jika kerusakan memerlukan penanganan pihak ketiga, tandai Perlu Vendor beserta estimasi biaya agar dapat ditindaklanjuti oleh Operator Aset. Dropdown Aset Pribadi di sidebar juga tersedia untuk memantau inventaris tanggung jawab pribadi Anda.',
                'diperbarui_oleh' => null,
                'diperbarui_pada' => null,
                'is_kustom' => false,
            ],
        ];
    }
}
