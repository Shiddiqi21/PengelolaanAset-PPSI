<?php

namespace App\Support;

use App\Models\Aset;
use App\Models\ItemMutasi;
use App\Models\ItemPenghapusan;
use App\Models\ItemPerbaikan;
use App\Models\PemeliharaanAset;
use App\Models\Ruangan;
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

    public const JENIS_MUTASI_ANTARRUANGAN = 'Antarruangan dalam departemen/unit';
    public const JENIS_MUTASI_ANTARRUANGAN_LAMA = 'Antarruangan dalam fakultas';
    public const JENIS_MUTASI_PERUBAHAN_PJ = 'Perubahan penanggung jawab';
    public const JENIS_MUTASI_ANTARUNIT = 'Antarunit kerja internal FTI';

    public static function isMutasiAntarruangan(string $jenisMutasi): bool
    {
        return in_array($jenisMutasi, [
            self::JENIS_MUTASI_ANTARRUANGAN,
            self::JENIS_MUTASI_ANTARRUANGAN_LAMA,
        ], true);
    }

    /**
     * Validasi kesesuaian ruangan tujuan dan PJ tujuan terhadap posisi penempatan aktif
     * berdasarkan jenis_mutasi yang dipilih.
     *
     * Mengembalikan daftar pasangan [field => pesan] dalam Bahasa Indonesia jika ada pelanggaran.
     *
     * @return array<string, string>
     */
    public static function validasiItemMutasi(
        Aset $aset,
        string $jenisMutasi,
        ?int $idRuanganTujuan,
        ?int $idPjTujuan,
        int $idx,
        ?Ruangan $ruanganTujuan = null
    ): array {
        $errors = [];
        $penempatanAktif = $aset->penempatanAktif;
        if (! $penempatanAktif) {
            return $errors;
        }

        $idRuanganAsal = (int) $penempatanAktif->id_ruangan;
        $idPjAsal = $penempatanAktif->id_pengguna_pj ? (int) $penempatanAktif->id_pengguna_pj : null;
        $idUnitAsal = $penempatanAktif->ruangan?->id_unit;
        $namaAset = "\"{$aset->nama_barang}\" ({$aset->kode_aset})";
        $namaRuanganAsal = $penempatanAktif->ruangan?->nama_ruangan ?? 'ruangan asal';

        // Untuk perubahan PJ, ruangan tujuan otomatis mengikuti ruangan asal.
        if ($jenisMutasi === self::JENIS_MUTASI_PERUBAHAN_PJ) {
            if ($idPjTujuan === null) {
                $errors["items.{$idx}.id_pengguna_pj_tujuan"] =
                    "Untuk jenis mutasi \"Perubahan penanggung jawab\", penanggung jawab baru wajib dipilih untuk aset {$namaAset}.";
            } elseif ($idPjAsal !== null && $idPjTujuan === $idPjAsal) {
                $namaPjAsal = $penempatanAktif->penanggungJawab?->nama_lengkap ?? 'PJ asal';
                $errors["items.{$idx}.id_pengguna_pj_tujuan"] =
                    "Untuk jenis mutasi \"Perubahan penanggung jawab\", penanggung jawab baru aset {$namaAset} wajib berbeda dari PJ asal ({$namaPjAsal}).";
            }

            return $errors;
        }

        if (! $idRuanganTujuan) {
            $errors["items.{$idx}.id_ruangan_tujuan"] =
                "Lokasi ruangan tujuan wajib dipilih untuk aset {$namaAset}.";

            return $errors;
        }

        $ruanganSama = $idRuanganTujuan === $idRuanganAsal;
        $pjSama = ($idPjTujuan === null && $idPjAsal === null)
            || ($idPjTujuan !== null && $idPjAsal !== null && $idPjTujuan === $idPjAsal);

        if ($ruanganSama && ($idPjTujuan === null || $pjSama)) {
            $errors["items.{$idx}.id_ruangan_tujuan"] =
                "Mutasi aset {$namaAset} tidak memiliki perubahan: ruangan tujuan ({$namaRuanganAsal}) dan penanggung jawab tujuan sama dengan posisi asal.";

            return $errors;
        }

        if (self::isMutasiAntarruangan($jenisMutasi)) {
            if ($ruanganSama) {
                $errors["items.{$idx}.id_ruangan_tujuan"] =
                    "Untuk jenis mutasi \"Antarruangan dalam departemen/unit\", ruangan tujuan aset {$namaAset} wajib berbeda dari ruangan asal ({$namaRuanganAsal}).";
            } else {
                $ruanganTujuan ??= Ruangan::with('unit')->find($idRuanganTujuan);
                $idUnitTujuan = $ruanganTujuan?->id_unit;

                if ($idUnitAsal !== null && $idUnitTujuan !== null && (int) $idUnitTujuan !== (int) $idUnitAsal) {
                    $namaUnitTujuan = $ruanganTujuan?->unit?->nama_unit ?? 'unit lain';
                    $errors["items.{$idx}.id_ruangan_tujuan"] =
                        "Untuk jenis mutasi \"Antarruangan dalam departemen/unit\", ruangan tujuan aset {$namaAset} harus berada pada departemen/unit yang sama dengan asal (bukan {$namaUnitTujuan}).";
                }
            }
        }

        if ($jenisMutasi === self::JENIS_MUTASI_ANTARUNIT) {
            if ($ruanganSama) {
                $errors["items.{$idx}.id_ruangan_tujuan"] =
                    "Untuk jenis mutasi \"Antarunit kerja internal FTI\", ruangan tujuan aset {$namaAset} wajib berbeda dan berada pada unit kerja yang berbeda dari ruangan asal ({$namaRuanganAsal}).";
            } else {
                $ruanganTujuan ??= Ruangan::with('unit')->find($idRuanganTujuan);
                $idUnitTujuan = $ruanganTujuan?->id_unit;

                if ($idUnitAsal !== null && $idUnitTujuan !== null && (int) $idUnitTujuan === (int) $idUnitAsal) {
                    $namaUnit = $ruanganTujuan?->unit?->nama_unit ?? 'unit asal';
                    $errors["items.{$idx}.id_ruangan_tujuan"] =
                        "Untuk jenis mutasi \"Antarunit kerja internal FTI\", ruangan tujuan aset {$namaAset} harus berada pada unit kerja yang berbeda dari unit asal ({$namaUnit}).";
                }
            }
        }

        return $errors;
    }
}
