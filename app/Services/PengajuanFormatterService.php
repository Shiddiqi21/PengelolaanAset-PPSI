<?php

namespace App\Services;

use App\Models\Pengajuan;
use Illuminate\Support\Collection;

/**
 * Menangani pemformatan data pengajuan, rincian item lintas jenis,
 * metadata mutasi/penghapusan, status meta, dan info penolakan.
 */
class PengajuanFormatterService
{
    /**
     * Format detail pengajuan lengkap beserta relasi lintas jenis dan info disposisi/penolakan.
     *
     * @return array<string, mixed>
     */
    public function formatDetail(Pengajuan $pengajuan): array
    {
        $pengajuan->load([
            'pemohon.unit',
            'pemohon.subUnit',
            'dokumen.pengunggah',
            'riwayatStatus.pengguna.peran',
            'itemPengadaan.kategori',
            'itemPerbaikan.aset.kategori',
            'itemPerbaikan.aset.penempatanAktif.ruangan.gedung',
            'itemPerbaikan.teknisi',
            'itemMutasi.aset.kategori',
            'itemMutasi.aset.penempatanAktif.ruangan.gedung',
            'itemMutasi.aset.penempatanAktif.penanggungJawab',
            'itemMutasi.ruanganTujuan.gedung',
            'itemMutasi.penanggungJawabTujuan',
            'itemPenghapusan.aset.kategori',
            'itemPenghapusan.aset.penempatanAktif.ruangan.gedung',
        ]);

        $isRevisi = $pengajuan->is_revisi;
        $meta = self::getStatusMeta($pengajuan->status, $isRevisi);

        $mutasiMeta = $pengajuan->jenis_pengajuan === 'mutasi' ? $this->ekstrakMutasiMeta($pengajuan) : null;
        $penghapusanMeta = $pengajuan->jenis_pengajuan === 'penghapusan' ? $this->ekstrakPenghapusanMeta($pengajuan) : null;
        $items = $this->formatItemsByJenis($pengajuan, $mutasiMeta);

        $totalEstimasi = in_array($pengajuan->jenis_pengajuan, ['penghapusan', 'mutasi', 'pengembalian'], true)
            ? 0.0
            : (float) $items->sum('subtotal');
        $totalNilaiPerolehan = $pengajuan->jenis_pengajuan === 'penghapusan'
            ? (float) $items->sum('harga_perolehan')
            : 0.0;

        $dokumen = $pengajuan->dokumen->map(fn ($d) => [
            'id_dokumen' => $d->id_dokumen,
            'nama_file' => $d->nama_file,
            'path_file' => $d->path_file,
            'url' => route('dokumen.unduh', $d->id_dokumen),
            'jenis_dokumen' => $d->jenis_dokumen,
            'tanggal_unggah' => $d->tanggal_unggah?->format('d M Y H:i') ?? '-',
            'pengunggah' => $d->pengunggah?->nama_lengkap ?? '-',
        ])->values();

        $riwayatSorted = $pengajuan->riwayatStatus->sortByDesc('id_riwayat_status')->values();
        $riwayat = $riwayatSorted->map(fn ($r) => [
            'id_riwayat_status' => $r->id_riwayat_status,
            'status_baru' => $r->status_baru,
            'catatan' => $r->catatan,
            'waktu' => $r->waktu?->format('d M Y, H:i') ?? '-',
            'pengguna_nama' => $r->pengguna?->nama_lengkap ?? 'Sistem',
            'pengguna_peran' => $r->pengguna?->peran?->nama_peran ?? '-',
        ]);

        $catatanDekan = $riwayatSorted->first(fn ($r) => $r->status_baru === 'disetujui_dekan' || str_contains($r->catatan ?? '', 'Dekan'))?->catatan;
        $catatanWd2 = $riwayatSorted->first(fn ($r) => $r->status_baru === 'disetujui_wd2' || str_contains($r->catatan ?? '', 'Wakil Dekan II') || str_contains($r->catatan ?? '', 'Pimpinan'))?->catatan;
        $catatanKakan = $riwayatSorted->first(fn ($r) => $r->status_baru === 'disetujui_kakan' || str_contains($r->catatan ?? '', 'Kepala Kantor'))?->catatan;
        $catatanKasiAset = $riwayatSorted->first(fn ($r) => $r->status_baru === 'disetujui_kasi_aset' || str_contains($r->catatan ?? '', 'Kasi Aset'))?->catatan;
        $catatanOperator = $riwayatSorted->first(fn ($r) => str_contains($r->catatan ?? '', 'Operator'))?->catatan;

        $catatanRevisiTerakhir = null;
        if ($isRevisi) {
            $catatanRevisiTerakhir = $riwayatSorted->first(function ($r) {
                $c = strtolower($r->catatan ?? '');

                return str_contains($c, 'dikembalikan') || str_contains($c, 'revisi') || str_contains($c, 'perbaikan');
            })?->catatan;
        }

        $infoPenolakan = $this->ekstrakInfoPenolakan($pengajuan, $riwayatSorted);

        return [
            'id_pengajuan' => $pengajuan->id_pengajuan,
            'nomor_pengajuan' => $pengajuan->nomor_pengajuan,
            'jenis_pengajuan' => $pengajuan->jenis_pengajuan,
            'jenis_label' => $pengajuan->jenis_pengajuan === 'penghapusan' ? 'Pengembalian & Penghapusan' : ucfirst($pengajuan->jenis_pengajuan),
            'tanggal_pengajuan' => $pengajuan->tanggal_pengajuan?->format('d M Y, H:i') ?? '-',
            'tanggal_singkat' => $pengajuan->tanggal_pengajuan?->format('d M Y') ?? '-',
            'status' => $pengajuan->status,
            'is_revisi' => $isRevisi,
            'catatan_revisi_terakhir' => $catatanRevisiTerakhir,
            'status_label' => $meta['label'],
            'status_nada' => $meta['nada'],
            'keterangan' => $pengajuan->keterangan ?? '-',
            'perihal' => $this->ambilPerihal($pengajuan->keterangan),
            'pemohon' => [
                'id_pengguna' => $pengajuan->pemohon?->id_pengguna,
                'nama_lengkap' => $pengajuan->pemohon?->nama_lengkap ?? '-',
                'nip' => $pengajuan->pemohon?->nip,
                'unit_nama' => $pengajuan->pemohon?->unit?->nama_unit ?? '-',
                'sub_unit_nama' => $pengajuan->pemohon?->subUnit?->nama_sub_unit,
            ],
            'items' => $items,
            'mutasi_meta' => $mutasiMeta,
            'penghapusan_meta' => $penghapusanMeta,
            'total_estimasi' => $totalEstimasi,
            'total_nilai_perolehan' => $totalNilaiPerolehan,
            'dokumen' => $dokumen,
            'riwayat' => $riwayat,
            'catatan_dekan' => $catatanDekan,
            'catatan_wd2' => $catatanWd2,
            'catatan_pimpinan' => $catatanWd2,
            'catatan_kepala_kantor' => $catatanKakan,
            'catatan_kasi_aset' => $catatanKasiAset,
            'catatan_operator' => $catatanOperator,
            'info_penolakan' => $infoPenolakan,
            'surat_penolakan_url' => $pengajuan->status === 'ditolak'
                ? route('pengajuan.surat-penolakan', $pengajuan->id_pengajuan)
                : null,
            'surat_pengembalian_url' => in_array($pengajuan->jenis_pengajuan, ['penghapusan', 'pengembalian'], true)
                ? route('pengajuan.surat-pengembalian', $pengajuan->id_pengajuan)
                : null,
        ];
    }

    /**
     * Ekstrak informasi penolakan (pejabat penolak, peran, waktu, alasan bersih).
     *
     * @return array{alasan: string, catatan_lengkap: string, penolak_nama: string, penolak_nip: ?string, penolak_peran: string, waktu: string}|null
     */
    public function ekstrakInfoPenolakan(Pengajuan $pengajuan, ?Collection $riwayatSorted = null): ?array
    {
        if ($pengajuan->status !== 'ditolak') {
            return null;
        }

        $riwayat = $riwayatSorted ?? $pengajuan->riwayatStatus()->with('pengguna.peran')->orderByDesc('id_riwayat_status')->get();
        $entriTolak = $riwayat->firstWhere('status_baru', 'ditolak') ?? $riwayat->first();

        $catatanLengkap = (string) ($entriTolak?->catatan ?? 'Pengajuan ditolak oleh pejabat berwenang.');
        $alasanBersih = preg_replace('/^Ditolak oleh [^:]+:\s*/i', '', $catatanLengkap) ?: $catatanLengkap;

        return [
            'alasan' => trim($alasanBersih),
            'catatan_lengkap' => $catatanLengkap,
            'penolak_nama' => $entriTolak?->pengguna?->nama_lengkap ?? 'Pejabat Fakultas',
            'penolak_nip' => $entriTolak?->pengguna?->nip,
            'penolak_peran' => $entriTolak?->pengguna?->peran?->nama_peran ?? 'Wakil Dekan II',
            'waktu' => $entriTolak?->waktu?->locale('id')->translatedFormat('d F Y, H:i') ?? now()->locale('id')->translatedFormat('d F Y'),
        ];
    }

    /**
     * Format rincian item ringkas untuk tampilan tabel daftar.
     */
    public function formatItems(Pengajuan $pengajuan): Collection
    {
        return $this->formatItemsByJenis($pengajuan);
    }

    /**
     * Format rincian item lengkap berdasarkan jenis pengajuan.
     */
    public function formatItemsByJenis(Pengajuan $pengajuan, ?array $mutasiMeta = null): Collection
    {
        if ($pengajuan->jenis_pengajuan === 'mutasi' && $mutasiMeta === null) {
            $mutasiMeta = $this->ekstrakMutasiMeta($pengajuan);
        }

        return match ($pengajuan->jenis_pengajuan) {
            'pengadaan' => $pengajuan->itemPengadaan->map(fn ($item) => [
                'id' => $item->id_item_pengadaan,
                'kategori' => $item->kategori?->nama_kategori ?? '-',
                'nama_barang' => $item->nama_barang,
                'spesifikasi' => $item->spesifikasi,
                'jumlah' => $item->jumlah,
                'harga_satuan' => $item->jumlah > 0 ? (float) $item->estimasi_anggaran / $item->jumlah : (float) $item->estimasi_anggaran,
                'subtotal' => (float) $item->estimasi_anggaran,
            ])->values(),
            'perbaikan' => $pengajuan->itemPerbaikan->map(function ($item) {
                $aset = $item->aset;
                $penempatan = $aset?->penempatanAktif;
                $ruangan = $penempatan?->ruangan;
                $lokasiRuangan = $ruangan
                    ? ($ruangan->gedung ? "{$ruangan->gedung->nama_gedung} - {$ruangan->nama_ruangan}" : $ruangan->nama_ruangan)
                    : null;

                return [
                    'id' => $item->id_item_perbaikan,
                    'id_item_perbaikan' => $item->id_item_perbaikan,
                    'id_aset' => $item->id_aset,
                    'kode_aset' => $aset?->kode_aset ?? '-',
                    'nama_barang' => $aset?->nama_barang ?? "Aset #{$item->id_aset}",
                    'merek_tipe' => $aset?->merek_tipe ?? '-',
                    'kategori' => $aset?->kategori?->nama_kategori ?? 'Perbaikan Aset',
                    'kondisi' => $aset?->kondisi ?? '-',
                    'lokasi_ruangan' => $lokasiRuangan,
                    'spesifikasi' => $item->deskripsi_kerusakan,
                    'deskripsi_kerusakan' => $item->deskripsi_kerusakan,
                    'foto_url' => $item->foto_kerusakan_path ? asset('storage/' . $item->foto_kerusakan_path) : null,
                    'foto_kerusakan_path' => $item->foto_kerusakan_path,
                    'status_perbaikan' => $item->status_perbaikan ?? 'menunggu',
                    'teknisi_nama' => $item->teknisi?->nama_lengkap,
                    'hasil_pemeriksaan' => $item->hasil_pemeriksaan,
                    'hasil_perbaikan' => $item->hasil_perbaikan,
                    'biaya_aktual' => (float) ($item->biaya_aktual ?? 0),
                    'estimasi_biaya' => (float) ($item->estimasi_biaya ?? 0),
                    'harga_satuan' => (float) ($item->estimasi_biaya ?? 0),
                    'subtotal' => (float) ($item->estimasi_biaya ?? 0),
                    'jumlah' => 1,
                ];
            })->values(),
            'mutasi' => $pengajuan->itemMutasi->map(function ($item) use ($mutasiMeta) {
                $penempatanAktif = $item->aset?->penempatanAktif;
                $ruanganAsalObj = $penempatanAktif?->ruangan;
                $gedungAsal = $ruanganAsalObj?->gedung?->nama_gedung;
                $ruanganAsal = $ruanganAsalObj ? ($gedungAsal ? "{$gedungAsal} - {$ruanganAsalObj->nama_ruangan}" : $ruanganAsalObj->nama_ruangan) : '-';

                $ruanganTujuanObj = $item->ruanganTujuan;
                $gedungTujuan = $ruanganTujuanObj?->gedung?->nama_gedung;
                $ruanganTujuan = $ruanganTujuanObj ? ($gedungTujuan ? "{$gedungTujuan} - {$ruanganTujuanObj->nama_ruangan}" : $ruanganTujuanObj->nama_ruangan) : '-';

                return [
                    'id' => $item->id_item_mutasi,
                    'id_aset' => $item->id_aset,
                    'kode_aset' => $item->aset?->kode_aset ?? '-',
                    'nama_barang' => $item->aset?->nama_barang ?? "Aset #{$item->id_aset}",
                    'kategori' => $item->aset?->kategori?->nama_kategori ?? 'Mutasi Aset',
                    'kondisi' => $item->aset?->kondisi ?? 'baik',
                    'spesifikasi' => $item->aset?->spesifikasi ?? '-',
                    'jumlah' => 1,
                    'harga_satuan' => 0,
                    'subtotal' => 0,
                    'ruangan_asal' => $ruanganAsal,
                    'ruangan_tujuan' => $ruanganTujuan,
                    'pj_asal' => $penempatanAktif?->penanggungJawab?->nama_lengkap ?? '-',
                    'pj_tujuan' => $item->penanggungJawabTujuan?->nama_lengkap ?? '-',
                    'jenis_mutasi' => $mutasiMeta['jenis_mutasi'] ?? 'Antarruangan dalam fakultas',
                    'tanggal_mutasi' => $mutasiMeta['tanggal_mutasi'] ?? '-',
                    'alasan_mutasi' => $mutasiMeta['alasan_mutasi'] ?? '-',
                ];
            })->values(),
            'penghapusan' => $pengajuan->itemPenghapusan->map(function ($item) {
                $aset = $item->aset;
                $spesifikasi = $item->jalur_penghapusan
                    ? 'Jalur: ' . ucfirst(str_replace('_', ' ', $item->jalur_penghapusan))
                        . ($item->pihak_penerima ? " (Penerima: {$item->pihak_penerima})" : '')
                        . ($item->catatan_tim_penilai ? " — {$item->catatan_tim_penilai}" : '')
                    : ('Kondisi: ' . ucfirst($aset?->kondisi ?? 'rusak_berat')
                        . ($aset?->tahun_perolehan ? " • Tahun: {$aset->tahun_perolehan}" : ''));

                return [
                    'id' => $item->id_item_penghapusan,
                    'id_aset' => $item->id_aset,
                    'kategori' => $aset?->kategori?->nama_kategori ?? 'Penghapusan Aset',
                    'nama_barang' => $aset ? "{$aset->nama_barang} ({$aset->kode_aset})" : "Aset #{$item->id_aset}",
                    'spesifikasi' => $spesifikasi,
                    'jumlah' => 1,
                    'harga_satuan' => (float) ($item->nilai_penjualan ?? $aset?->harga_perolehan ?? 0),
                    'subtotal' => (float) ($item->nilai_penjualan ?? 0),
                    'kode_aset' => $aset?->kode_aset,
                    'kondisi' => $aset?->kondisi,
                    'tahun_perolehan' => $aset?->tahun_perolehan,
                    'harga_perolehan' => (float) ($aset?->harga_perolehan ?? 0),
                    'jalur_penghapusan' => $item->jalur_penghapusan,
                    'tindak_lanjut_fakultas' => $item->tindak_lanjut_fakultas,
                    'tindak_lanjut_label' => $item->tindak_lanjut_fakultas
                        ? (\App\Models\ItemPenghapusan::DAFTAR_TINDAK_LANJUT[$item->tindak_lanjut_fakultas] ?? ucfirst($item->tindak_lanjut_fakultas))
                        : null,
                    'pihak_penerima' => $item->pihak_penerima,
                    'nilai_penjualan' => (float) ($item->nilai_penjualan ?? 0),
                    'harga_lelang' => $item->harga_lelang !== null ? (float) $item->harga_lelang : null,
                    'catatan_tim_penilai' => $item->catatan_tim_penilai,
                ];
            })->values(),
            default => collect(),
        };
    }

    /**
     * Hitung total estimasi anggaran pengajuan secara dinamis.
     */
    public function hitungTotalEstimasi(Pengajuan $p): float
    {
        return match ($p->jenis_pengajuan) {
            'pengadaan' => (float) $p->itemPengadaan->sum('estimasi_anggaran'),
            'perbaikan' => (float) $p->itemPerbaikan->sum('estimasi_biaya'),
            default => 0.0,
        };
    }

    /**
     * Ambil baris perihal dari teks keterangan terstruktur.
     */
    public function ambilPerihal(?string $keterangan): string
    {
        if (! $keterangan) {
            return '-';
        }

        foreach (explode("\n", $keterangan) as $line) {
            if (str_starts_with($line, 'Perihal:')) {
                return trim(substr($line, strlen('Perihal:')));
            }
        }

        return explode("\n", $keterangan)[0] ?: '-';
    }

    /**
     * Ekstraksi metadata mutasi dari teks keterangan terstruktur.
     *
     * @return array{perihal: string, jenis_mutasi: string, tanggal_mutasi: string, alasan_mutasi: string}|null
     */
    public function ekstrakMutasiMeta(Pengajuan $pengajuan): ?array
    {
        if ($pengajuan->jenis_pengajuan !== 'mutasi') {
            return null;
        }

        $jenisMutasi = 'Antarruangan dalam fakultas';
        if (preg_match('/^Jenis Mutasi:\s*(.*)$/m', $pengajuan->keterangan ?? '', $m)) {
            $jenisMutasi = trim($m[1]);
        }

        $tanggalMutasi = '-';
        if (preg_match('/^Tanggal Usulan Pemindahan:\s*(.*)$/m', $pengajuan->keterangan ?? '', $m)) {
            $tanggalMutasi = trim($m[1]);
        }

        $alasanMutasi = preg_match('/^Alasan & Manfaat:\s*(.*)$/ms', $pengajuan->keterangan ?? '', $m)
            ? trim($m[1])
            : ($pengajuan->keterangan ?? '-');

        return [
            'perihal' => $this->ambilPerihal($pengajuan->keterangan),
            'jenis_mutasi' => $jenisMutasi,
            'tanggal_mutasi' => $tanggalMutasi,
            'alasan_mutasi' => $alasanMutasi,
        ];
    }

    /**
     * Ekstraksi metadata penghapusan dari teks keterangan terstruktur.
     *
     * @return array{perihal: string, dasar_usulan: string, alasan_penghapusan: string}|null
     */
    public function ekstrakPenghapusanMeta(Pengajuan $pengajuan): ?array
    {
        if ($pengajuan->jenis_pengajuan !== 'penghapusan') {
            return null;
        }

        $dasarUsulan = 'Kerusakan berat / tidak ekonomis';
        if (preg_match('/^Dasar Usulan:\s*(.*)$/m', $pengajuan->keterangan ?? '', $m)) {
            $dasarUsulan = trim($m[1]);
        }

        $alasanPenghapusan = preg_match('/^Alasan & Penjelasan Kondisi:\s*(.*)$/ms', $pengajuan->keterangan ?? '', $m)
            ? trim($m[1])
            : ($pengajuan->keterangan ?? '-');

        return [
            'perihal' => $this->ambilPerihal($pengajuan->keterangan),
            'dasar_usulan' => $dasarUsulan,
            'alasan_penghapusan' => $alasanPenghapusan,
        ];
    }

    /**
     * Ambil label dan nada badge untuk seluruh status pengajuan alur disposisi atas-ke-bawah.
     *
     * @return array{label: string, nada: string}
     */
    public static function getStatusMeta(string $status, bool $isRevisi = false): array
    {
        if ($status === 'draft' && $isRevisi) {
            return ['label' => 'Perlu Revisi', 'nada' => 'peringatan'];
        }

        return match ($status) {
            'draft' => ['label' => 'Draf', 'nada' => 'netral'],
            'diajukan' => ['label' => 'Menunggu Persetujuan Dekan', 'nada' => 'peringatan'],
            'disetujui_dekan' => ['label' => 'Disetujui Dekan (Menunggu WD II)', 'nada' => 'info'],
            'disetujui_wd2' => ['label' => 'Diverifikasi WD II (Menunggu Kakan)', 'nada' => 'info'],
            'disetujui_kakan' => ['label' => 'Diteruskan Kakan (Menunggu Kasi Aset)', 'nada' => 'info'],
            'disetujui_kasi_aset' => ['label' => 'Disposisi ke Operator Aset', 'nada' => 'sukses'],
            'disetujui_kadep' => ['label' => 'Direkomendasikan Kepala Kantor', 'nada' => 'info'],
            'disetujui_pimpinan' => ['label' => 'Disetujui Wakil Dekan II', 'nada' => 'sukses'],
            'diproses' => ['label' => 'Sedang Diproses Operator', 'nada' => 'info'],
            'selesai' => ['label' => 'Selesai', 'nada' => 'sukses'],
            'ditolak' => ['label' => 'Ditolak', 'nada' => 'bahaya'],
            default => ['label' => ucfirst(str_replace('_', ' ', $status)), 'nada' => 'netral'],
        };
    }
}
