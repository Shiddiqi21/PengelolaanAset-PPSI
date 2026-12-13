<?php

namespace App\Support;

use App\Models\Aset;
use App\Models\ItemMutasi;
use App\Models\ItemPenghapusan;
use App\Models\ItemPerbaikan;
use App\Models\PemeliharaanAset;
use App\Models\User;

/**
 * Guard terpusat untuk memastikan integritas urutan proses bisnis dan pencegahan bentrok transaksi aset.
 */
final class AsetGuard
{
    /**
     * Seluruh status pengajuan yang masih aktif berjalan (bukan draft/revisi, bukan selesai/ditolak).
     *
     * @var list<string>
     */
    public const STATUS_PENGAJUAN_AKTIF = [
        'diajukan',
        'disetujui_kadep',
        'disetujui_dekan',
        'ditolak_dekan',
        'disetujui_wadek2',
        'ditolak_wadek2',
        'diteruskan_kasi',
        'disetujui_pimpinan',
        'diproses',
    ];

    /**
     * Daftar ID aset yang sedang memiliki tiket perbaikan aktif pada pengajuan yang sedang berjalan (non-draft/non-revisi).
     *
     * @return list<int>
     */
    public static function asetIdsPerbaikanAktif(?int $kecualiPengajuanId = null): array
    {
        return ItemPerbaikan::query()
            ->whereIn('status_perbaikan', StatusPekerjaanTeknisi::STATUS_PERBAIKAN_AKTIF)
            ->whereHas('pengajuan', function ($q) use ($kecualiPengajuanId) {
                $q->whereIn('status', self::STATUS_PENGAJUAN_AKTIF);
                if ($kecualiPengajuanId) {
                    $q->where('id_pengajuan', '!=', $kecualiPengajuanId);
                }
            })
            ->pluck('id_aset')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Daftar ID aset yang sedang berada dalam pengajuan mutasi aktif (non-draft).
     *
     * @return list<int>
     */
    public static function asetIdsMutasiAktif(?int $kecualiPengajuanId = null): array
    {
        return ItemMutasi::query()
            ->whereHas('pengajuan', function ($q) use ($kecualiPengajuanId) {
                $q->whereIn('status', self::STATUS_PENGAJUAN_AKTIF);
                if ($kecualiPengajuanId) {
                    $q->where('id_pengajuan', '!=', $kecualiPengajuanId);
                }
            })
            ->pluck('id_aset')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Daftar ID aset yang sedang berada dalam pengajuan penghapusan/pengembalian aktif (non-draft).
     *
     * @return list<int>
     */
    public static function asetIdsPenghapusanAktif(?int $kecualiPengajuanId = null): array
    {
        return ItemPenghapusan::query()
            ->whereHas('pengajuan', function ($q) use ($kecualiPengajuanId) {
                $q->whereIn('status', self::STATUS_PENGAJUAN_AKTIF);
                if ($kecualiPengajuanId) {
                    $q->where('id_pengajuan', '!=', $kecualiPengajuanId);
                }
            })
            ->pluck('id_aset')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Daftar ID aset yang sedang memiliki jadwal pemeliharaan berkala aktif.
     *
     * @return list<int>
     */
    public static function asetIdsPemeliharaanAktif(?int $kecualiPemeliharaanId = null): array
    {
        $query = PemeliharaanAset::query()
            ->whereIn('status', StatusPekerjaanTeknisi::STATUS_PEMELIHARAAN_AKTIF);

        if ($kecualiPemeliharaanId) {
            $query->where('id_pemeliharaan', '!=', $kecualiPemeliharaanId);
        }

        return $query->pluck('id_aset')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Cek apakah aset sedang memiliki transaksi aktif (perbaikan, mutasi, penghapusan, atau pemeliharaan).
     * Mengembalikan pesan alasan jika bentrok, atau null jika aman.
     */
    public static function alasanTransaksiAktif(int $idAset, ?int $kecualiPengajuanId = null, bool $ikutkanPemeliharaan = false): ?string
    {
        if (in_array($idAset, self::asetIdsPerbaikanAktif($kecualiPengajuanId), true)) {
            return 'sedang berada dalam pengajuan/tiket perbaikan aktif';
        }

        if (in_array($idAset, self::asetIdsMutasiAktif($kecualiPengajuanId), true)) {
            return 'sedang berada dalam pengajuan mutasi aktif';
        }

        if (in_array($idAset, self::asetIdsPenghapusanAktif($kecualiPengajuanId), true)) {
            return 'sedang berada dalam pengajuan penghapusan/pengembalian aktif';
        }

        if ($ikutkanPemeliharaan && in_array($idAset, self::asetIdsPemeliharaanAktif(), true)) {
            return 'sedang memiliki jadwal pemeliharaan berkala aktif';
        }

        return null;
    }

    /**
     * Validasi sekumpulan ID aset sebelum diajukan untuk perbaikan/mutasi/penghapusan.
     * Mengembalikan pesan error pertama yang ditemukan, atau null bila seluruh aset valid.
     *
     * @param  list<int>  $asetIds
     */
    public static function validasiAsetUntukUsulan(
        array $asetIds,
        User $user,
        bool $cekUnit = true,
        ?int $kecualiPengajuanId = null
    ): ?string {
        $asets = Aset::query()
            ->with(['penempatanAktif.ruangan'])
            ->whereIn('id_aset', $asetIds)
            ->get()
            ->keyBy('id_aset');

        foreach ($asetIds as $idAset) {
            $aset = $asets->get((int) $idAset);
            if (! $aset) {
                return 'Salah satu aset yang dipilih tidak ditemukan.';
            }

            if ($aset->status_aset !== 'aktif') {
                return "Aset {$aset->kode_aset} ({$aset->nama_barang}) tidak berstatus aktif (status saat ini: {$aset->status_aset}).";
            }

            if ($cekUnit && $user->id_unit && ! $user->isOperator() && ! $user->isKasiAset()) {
                $penempatan = $aset->penempatanAktif;
                $unitAset = $penempatan?->ruangan?->id_unit;
                $pjAset = $penempatan?->id_pengguna_pj;
                $milikUnit = $unitAset && (int) $unitAset === (int) $user->id_unit;
                $milikPj = $pjAset && (int) $pjAset === (int) $user->id_pengguna;

                if ($penempatan && ! $milikUnit && ! $milikPj) {
                    return "Aset {$aset->kode_aset} ({$aset->nama_barang}) bukan milik unit kerja Anda.";
                }
            }

            $alasanBentrok = self::alasanTransaksiAktif((int) $idAset, $kecualiPengajuanId);
            if ($alasanBentrok !== null) {
                return "Aset {$aset->kode_aset} ({$aset->nama_barang}) {$alasanBentrok} dan tidak dapat diajukan ganda.";
            }
        }

        return null;
    }
}
