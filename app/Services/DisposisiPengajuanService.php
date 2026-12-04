<?php

namespace App\Services;

use App\Models\ItemPengadaan;
use App\Models\Pengajuan;
use App\Models\RiwayatStatusPengajuan;
use App\Models\Ruangan;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Mengelola seluruh alur disposisi pengajuan atas-ke-bawah sesuai standar FTI UNAND:
 * Pemohon (via Kadep) -> Dekan -> Wakil Dekan II -> Kepala Kantor -> Kasi Aset & Keuangan -> Operator Aset.
 */
class DisposisiPengajuanService
{
    /** Status pengajuan yang masih aktif (untuk pencegahan bentrok mutasi/penghapusan). */
    public const STATUS_AKTIF = [
        'draft',
        'diajukan',
        'disetujui_dekan',
        'disetujui_wd2',
        'disetujui_kakan',
        'disetujui_kasi_aset',
        'disetujui_kadep',
        'disetujui_pimpinan',
        'diproses',
    ];

    /** Status pengajuan yang sudah turun ke Operator Aset untuk dieksekusi di lapangan. */
    public const STATUS_SIAP_EKSEKUSI = [
        'disetujui_kasi_aset',
        'disetujui_pimpinan',
    ];

    /** Urutan status disposisi dari awal hingga selesai. */
    public const URUTAN_STATUS = [
        'draft',
        'diajukan',
        'disetujui_dekan',
        'disetujui_wd2',
        'disetujui_kakan',
        'disetujui_kasi_aset',
        'diproses',
        'selesai',
    ];

    /**
     * Cek apakah pengajuan berada pada antrean Dekan.
     */
    public function menungguDekan(Pengajuan $pengajuan): bool
    {
        return $pengajuan->status === 'diajukan';
    }

    /**
     * Cek apakah pengajuan berada pada antrean Wakil Dekan II (role:pimpinan).
     */
    public function menungguWd2(Pengajuan $pengajuan): bool
    {
        return $pengajuan->status === 'disetujui_dekan';
    }

    /**
     * Cek apakah pengajuan berada pada antrean Kepala Kantor.
     */
    public function menungguKepalaKantor(Pengajuan $pengajuan): bool
    {
        return $pengajuan->status === 'disetujui_wd2';
    }

    /**
     * Cek apakah pengajuan berada pada antrean Kasi Aset & Keuangan.
     */
    public function menungguKasiAset(Pengajuan $pengajuan): bool
    {
        return $pengajuan->status === 'disetujui_kakan';
    }

    /**
     * Cek apakah pengajuan siap ditindaklanjuti oleh Operator Aset.
     */
    public function menungguOperator(Pengajuan $pengajuan): bool
    {
        return in_array($pengajuan->status, self::STATUS_SIAP_EKSEKUSI, true);
    }

    /**
     * Tahap 1: Keputusan Dekan (Mengetahui / Approval Umum -> WD II, Kembalikan Revisi, atau Tolak).
     */
    public function prosesDekan(
        Pengajuan $pengajuan,
        int $idPengguna,
        string $keputusan,
        string $catatan = ''
    ): void {
        DB::transaction(function () use ($pengajuan, $idPengguna, $keputusan, $catatan) {
            if ($keputusan === 'setujui') {
                $pengajuan->update(['status' => 'disetujui_dekan']);
                $teksCatatan = 'Disetujui Dekan (Mengetahui): '
                    . ($catatan ?: 'Mengetahui dan diteruskan ke Wakil Dekan II untuk verifikasi.');

                $this->simpanRiwayatDanLog($pengajuan, $idPengguna, 'disetujui_dekan', $teksCatatan, 'persetujuan_dekan');
            } elseif ($keputusan === 'tolak') {
                $this->catatPenolakan($pengajuan, $idPengguna, 'Dekan', $catatan);
            } else {
                $this->catatPengembalianRevisi($pengajuan, $idPengguna, 'Dekan', $catatan);
            }
        });
    }

    /**
     * Tahap 2: Keputusan Wakil Dekan II (Verifikasi & Filter -> Kepala Kantor, Revisi, atau Tolak).
     */
    public function prosesWd2(
        Pengajuan $pengajuan,
        int $idPengguna,
        string $keputusan,
        string $catatan = ''
    ): void {
        DB::transaction(function () use ($pengajuan, $idPengguna, $keputusan, $catatan) {
            if ($keputusan === 'setujui') {
                $pengajuan->update(['status' => 'disetujui_wd2']);
                $teksCatatan = 'Diverifikasi Wakil Dekan II: '
                    . ($catatan ?: 'Usulan lolos verifikasi dan diteruskan ke Kepala Kantor.');

                $this->simpanRiwayatDanLog($pengajuan, $idPengguna, 'disetujui_wd2', $teksCatatan, 'verifikasi_wd2');
            } elseif ($keputusan === 'tolak') {
                $this->catatPenolakan($pengajuan, $idPengguna, 'Wakil Dekan II', $catatan);
            } else {
                $this->catatPengembalianRevisi($pengajuan, $idPengguna, 'Wakil Dekan II', $catatan);
            }
        });
    }

    /**
     * Tahap 3: Keputusan Kepala Kantor (Meneruskan ke Kasi Aset & Keuangan, Konfirmasi Revisi, atau Tolak).
     */
    public function prosesKepalaKantor(
        Pengajuan $pengajuan,
        int $idPengguna,
        string $keputusan,
        string $catatan = ''
    ): void {
        DB::transaction(function () use ($pengajuan, $idPengguna, $keputusan, $catatan) {
            if (in_array($keputusan, ['teruskan', 'rekomendasikan', 'setujui'], true)) {
                $pengajuan->update(['status' => 'disetujui_kakan']);
                $teksCatatan = 'Diteruskan Kepala Kantor: '
                    . ($catatan ?: 'Disposisi diteruskan ke Kasi Aset & Keuangan untuk penyiapan eksekusi.');

                $this->simpanRiwayatDanLog($pengajuan, $idPengguna, 'disetujui_kakan', $teksCatatan, 'disposisi_kakan');
            } elseif ($keputusan === 'tolak') {
                $this->catatPenolakan($pengajuan, $idPengguna, 'Kepala Kantor', $catatan);
            } else {
                $this->catatPengembalianRevisi($pengajuan, $idPengguna, 'Kepala Kantor', $catatan);
            }
        });
    }

    /**
     * Tahap 4: Keputusan Kasi Aset & Keuangan (Disposisi ke Operator Aset, Revisi, atau Tolak).
     */
    public function prosesKasiAset(
        Pengajuan $pengajuan,
        int $idPengguna,
        string $keputusan,
        string $catatan = ''
    ): void {
        DB::transaction(function () use ($pengajuan, $idPengguna, $keputusan, $catatan) {
            if (in_array($keputusan, ['teruskan', 'setujui'], true)) {
                $pengajuan->update(['status' => 'disetujui_kasi_aset']);

                if ($pengajuan->jenis_pengajuan === 'perbaikan') {
                    $pengajuan->itemPerbaikan()->update(['status_perbaikan' => 'disetujui']);
                }

                $teksCatatan = 'Disposisi Kasi Aset & Keuangan: '
                    . ($catatan ?: 'Disposisi diteruskan ke Operator Aset untuk eksekusi dan input data.');

                $this->simpanRiwayatDanLog($pengajuan, $idPengguna, 'disetujui_kasi_aset', $teksCatatan, 'disposisi_kasi_aset');
            } elseif ($keputusan === 'tolak') {
                $this->catatPenolakan($pengajuan, $idPengguna, 'Kasi Aset & Keuangan', $catatan);
            } else {
                $this->catatPengembalianRevisi($pengajuan, $idPengguna, 'Kasi Aset & Keuangan', $catatan);
            }
        });
    }

    /**
     * Tahap 5: Tindak lanjut operasional oleh Operator Aset — langsung memulai eksekusi (status -> diproses).
     */
    public function prosesOperator(
        Pengajuan $pengajuan,
        int $idPengguna,
        string $keputusan = 'proses',
        string $catatan = ''
    ): void {
        DB::transaction(function () use ($pengajuan, $idPengguna, $catatan) {
            $pengajuan->update(['status' => 'diproses']);
            $teksCatatan = 'Mulai dieksekusi Operator Aset: '
                . ($catatan ?: 'Pengajuan mulai diproses pada modul operasional terkait.');

            $this->simpanRiwayatDanLog($pengajuan, $idPengguna, 'diproses', $teksCatatan, 'proses_operator');
        });
    }

    /**
     * Buat pengajuan pengadaan langsung oleh Dekan atau Wakil Dekan II.
     * Otomatis auto-approve tingkat pimpinan sehingga status awal langsung 'disetujui_wd2'
     * dan masuk ke antrean Kepala Kantor (Kepala Kantor -> Kasi Aset -> Operator Aset).
     *
     * @param  array<string, mixed>  $data
     */
    public function buatPengajuanPengadaanPimpinan(User $pengusul, array $data): Pengajuan
    {
        return DB::transaction(function () use ($pengusul, $data) {
            $tahun = now()->format('Y');
            $nomor = $this->generateNomorPengadaan($tahun);

            $jabatan = $pengusul->hasRole('dekan') ? 'Dekan' : 'Wakil Dekan II';
            $sumberDana = trim((string) ($data['sumber_dana'] ?? "RKAT FTI {$tahun}"));

            $keteranganParts = [
                "Perihal: {$data['perihal']}",
                "Usulan Langsung Pimpinan: {$pengusul->nama_lengkap} ({$jabatan})",
                "Sumber Dana: {$sumberDana}",
            ];

            if (! empty($data['id_ruangan'])) {
                $ruangan = Ruangan::find($data['id_ruangan']);
                if ($ruangan) {
                    $keteranganParts[] = "Lokasi Penempatan: {$ruangan->nomor_ruangan} - {$ruangan->nama_ruangan}";
                }
            }

            $keteranganParts[] = "Alasan & Manfaat: {$data['alasan']}";

            $pengajuan = Pengajuan::query()->create([
                'id_pemohon' => $pengusul->id_pengguna,
                'nomor_pengajuan' => $nomor,
                'jenis_pengajuan' => 'pengadaan',
                'tanggal_pengajuan' => now(),
                'keterangan' => implode("\n", $keteranganParts),
                'status' => 'disetujui_wd2',
            ]);

            foreach ($data['items'] as $item) {
                $jumlah = (int) $item['jumlah'];
                $harga = (float) $item['harga_satuan'];

                ItemPengadaan::query()->create([
                    'id_pengajuan' => $pengajuan->id_pengajuan,
                    'id_kategori' => $item['id_kategori'],
                    'nama_barang' => $item['nama_barang'],
                    'spesifikasi' => $item['spesifikasi'],
                    'jumlah' => $jumlah,
                    'estimasi_anggaran' => $jumlah * $harga,
                ]);
            }

            RiwayatStatusPengajuan::query()->create([
                'id_pengajuan' => $pengajuan->id_pengajuan,
                'id_pengguna' => $pengusul->id_pengguna,
                'status_baru' => 'disetujui_dekan',
                'catatan' => "Pengajuan langsung oleh {$jabatan} ({$pengusul->nama_lengkap}) — auto-approve tingkat Dekan.",
                'waktu' => now(),
            ]);

            $this->simpanRiwayatDanLog(
                $pengajuan,
                $pengusul->id_pengguna,
                'disetujui_wd2',
                "Auto-approve tingkat pimpinan ({$jabatan}): pengajuan langsung diteruskan ke antrean Kepala Kantor.",
                'buat_pengadaan_pimpinan'
            );

            return $pengajuan;
        });
    }

    /**
     * Buat pengajuan pengadaan titipan dari Dekan/Pimpinan melalui Kepala Kantor atau Kasi Aset.
     * Tetap menggunakan alur disposisi yang sama (status awal: diajukan -> Dekan -> WD II -> Kakan -> Kasi Aset -> Operator).
     *
     * @param  array<string, mixed>  $data
     */
    public function buatPengajuanTitipanPimpinan(User $penitip, array $data): Pengajuan
    {
        return DB::transaction(function () use ($penitip, $data) {
            $tahun = now()->format('Y');
            $nomor = $this->generateNomorPengadaan($tahun);

            $atasNama = trim((string) ($data['atas_nama'] ?? 'Dekan / Pimpinan Fakultas'));
            $peranPenitip = $penitip->peran?->nama_peran ?? 'Pengelola Fakultas';
            $sumberDana = trim((string) ($data['sumber_dana'] ?? "RKAT FTI {$tahun}"));

            $keteranganParts = [
                "Perihal: {$data['perihal']}",
                "Usulan Pimpinan (Atas Nama): {$atasNama}",
                "Dititipkan Melalui: {$penitip->nama_lengkap} ({$peranPenitip})",
                "Sumber Dana: {$sumberDana}",
            ];

            if (! empty($data['id_ruangan'])) {
                $ruangan = Ruangan::find($data['id_ruangan']);
                if ($ruangan) {
                    $keteranganParts[] = "Lokasi Penempatan: {$ruangan->nomor_ruangan} - {$ruangan->nama_ruangan}";
                }
            }

            $keteranganParts[] = "Alasan & Manfaat: {$data['alasan']}";

            $pengajuan = Pengajuan::query()->create([
                'id_pemohon' => $penitip->id_pengguna,
                'nomor_pengajuan' => $nomor,
                'jenis_pengajuan' => 'pengadaan',
                'tanggal_pengajuan' => now(),
                'keterangan' => implode("\n", $keteranganParts),
                'status' => 'diajukan',
            ]);

            foreach ($data['items'] as $item) {
                $jumlah = (int) $item['jumlah'];
                $harga = (float) $item['harga_satuan'];

                ItemPengadaan::query()->create([
                    'id_pengajuan' => $pengajuan->id_pengajuan,
                    'id_kategori' => $item['id_kategori'],
                    'nama_barang' => $item['nama_barang'],
                    'spesifikasi' => $item['spesifikasi'],
                    'jumlah' => $jumlah,
                    'estimasi_anggaran' => $jumlah * $harga,
                ]);
            }

            $this->simpanRiwayatDanLog(
                $pengajuan,
                $penitip->id_pengguna,
                'diajukan',
                "Pengajuan atas nama {$atasNama} dititipkan melalui {$penitip->nama_lengkap} ({$peranPenitip}) dan masuk alur disposisi resmi.",
                'titip_pengajuan_pimpinan'
            );

            return $pengajuan;
        });
    }

    private function generateNomorPengadaan(string $tahun): string
    {
        $prefix = 'PGD-' . $tahun . '-';
        $terakhir = Pengajuan::query()
            ->where('nomor_pengajuan', 'like', "{$prefix}%")
            ->lockForUpdate()
            ->orderByDesc('nomor_pengajuan')
            ->value('nomor_pengajuan');

        $urut = 1;
        if ($terakhir && preg_match('/^PGD-\d{4}-(\d{4})$/', $terakhir, $m)) {
            $urut = ((int) $m[1]) + 1;
        }
        $nomor = $prefix . str_pad((string) $urut, 4, '0', STR_PAD_LEFT);
        while (Pengajuan::query()->where('nomor_pengajuan', $nomor)->exists()) {
            $urut++;
            $nomor = $prefix . str_pad((string) $urut, 4, '0', STR_PAD_LEFT);
        }

        return $nomor;
    }

    private function catatPenolakan(Pengajuan $pengajuan, int $idPengguna, string $namaJabatan, string $alasan): void
    {
        $pengajuan->update(['status' => 'ditolak']);

        if ($pengajuan->jenis_pengajuan === 'perbaikan') {
            $pengajuan->itemPerbaikan()->update(['status_perbaikan' => 'ditolak']);
        }

        $teksCatatan = "Ditolak oleh {$namaJabatan}: {$alasan}";
        $this->simpanRiwayatDanLog($pengajuan, $idPengguna, 'ditolak', $teksCatatan, 'penolakan');
    }

    private function catatPengembalianRevisi(Pengajuan $pengajuan, int $idPengguna, string $namaJabatan, string $alasan): void
    {
        $pengajuan->update(['status' => 'draft']);

        $teksCatatan = "Dikembalikan untuk revisi oleh {$namaJabatan}: {$alasan}";
        $this->simpanRiwayatDanLog($pengajuan, $idPengguna, 'draft', $teksCatatan, 'kembalikan');
    }

    private function simpanRiwayatDanLog(
        Pengajuan $pengajuan,
        int $idPengguna,
        string $statusBaru,
        string $catatan,
        string $aksiLog
    ): void {
        RiwayatStatusPengajuan::query()->create([
            'id_pengajuan' => $pengajuan->id_pengajuan,
            'id_pengguna' => $idPengguna,
            'status_baru' => $statusBaru,
            'catatan' => $catatan,
            'waktu' => now(),
        ]);

        ActivityLogger::record(
            $aksiLog,
            'pengajuan',
            $pengajuan->id_pengajuan,
            $catatan,
            $idPengguna
        );
    }
}
