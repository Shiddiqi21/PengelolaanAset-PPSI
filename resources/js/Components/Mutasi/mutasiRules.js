export const JENIS_MUTASI_ANTARRUANGAN = 'Antarruangan dalam departemen/unit';
export const JENIS_MUTASI_ANTARRUANGAN_LAMA = 'Antarruangan dalam fakultas';
export const JENIS_MUTASI_PERUBAHAN_PJ = 'Perubahan penanggung jawab';
export const JENIS_MUTASI_ANTARUNIT = 'Antarunit kerja internal FTI';

export function isMutasiAntarruangan(jenisMutasi) {
    return (
        jenisMutasi === JENIS_MUTASI_ANTARRUANGAN
        || jenisMutasi === JENIS_MUTASI_ANTARRUANGAN_LAMA
    );
}

export function normalisasiJenisMutasiForm(jenisMutasi) {
    if (!jenisMutasi || jenisMutasi === JENIS_MUTASI_ANTARRUANGAN_LAMA) {
        return JENIS_MUTASI_ANTARRUANGAN;
    }
    return jenisMutasi;
}

/**
 * Filter dropdown lokasi ruangan tujuan sesuai jenis_mutasi dan aset terpilih.
 */
export function filterRuanganTujuan(daftarRuangan, asetTerpilihList, jenisMutasi) {
    if (!Array.isArray(daftarRuangan)) return [];
    if (!Array.isArray(asetTerpilihList) || asetTerpilihList.length === 0) {
        return daftarRuangan;
    }

    if (jenisMutasi === JENIS_MUTASI_PERUBAHAN_PJ) {
        return daftarRuangan;
    }

    const unitAsalIds = new Set(
        asetTerpilihList
            .map((a) => a.id_unit_asal)
            .filter((id) => id !== null && id !== undefined)
            .map((id) => String(id))
    );

    if (isMutasiAntarruangan(jenisMutasi)) {
        const ruanganAsalTunggal =
            asetTerpilihList.length === 1 && asetTerpilihList[0].id_ruangan_asal != null
                ? String(asetTerpilihList[0].id_ruangan_asal)
                : null;

        return daftarRuangan.filter((r) => {
            if (unitAsalIds.size > 0 && r.id_unit != null && !unitAsalIds.has(String(r.id_unit))) {
                return false;
            }
            if (ruanganAsalTunggal !== null && String(r.id_ruangan) === ruanganAsalTunggal) {
                return false;
            }
            return true;
        });
    }

    if (jenisMutasi === JENIS_MUTASI_ANTARUNIT) {
        return daftarRuangan.filter((r) => {
            if (unitAsalIds.size > 0 && r.id_unit != null && unitAsalIds.has(String(r.id_unit))) {
                return false;
            }
            return true;
        });
    }

    return daftarRuangan;
}

/**
 * Filter dropdown PJ baru sesuai jenis_mutasi dan aset terpilih.
 */
export function filterPjTujuan(daftarPengguna, asetTerpilihList, jenisMutasi) {
    if (!Array.isArray(daftarPengguna)) return [];
    if (
        jenisMutasi === JENIS_MUTASI_PERUBAHAN_PJ
        && Array.isArray(asetTerpilihList)
        && asetTerpilihList.length === 1
        && asetTerpilihList[0].id_pengguna_pj_asal != null
    ) {
        const pjAsal = String(asetTerpilihList[0].id_pengguna_pj_asal);
        return daftarPengguna.filter((p) => String(p.id_pengguna) !== pjAsal);
    }
    return daftarPengguna;
}

/**
 * Validasi sisi klien agar pesan error sesuai aturan backend.
 */
export function validasiAturanMutasi(
    jenisMutasi,
    asetTerpilihList,
    idRuanganTujuan,
    idPjTujuan,
    daftarRuangan
) {
    const errors = [];
    if (!Array.isArray(asetTerpilihList) || asetTerpilihList.length === 0) {
        return errors;
    }

    const ruanganDipilih = daftarRuangan.find(
        (r) => String(r.id_ruangan) === String(idRuanganTujuan)
    );

    asetTerpilihList.forEach((aset) => {
        const namaAset = `"${aset.nama_barang}" (${aset.kode_aset})`;

        if (jenisMutasi === JENIS_MUTASI_PERUBAHAN_PJ) {
            if (!idPjTujuan) {
                errors.push(
                    `Untuk jenis mutasi "Perubahan penanggung jawab", penanggung jawab baru wajib dipilih untuk aset ${namaAset}.`
                );
            } else if (
                aset.id_pengguna_pj_asal != null
                && String(idPjTujuan) === String(aset.id_pengguna_pj_asal)
            ) {
                errors.push(
                    `Untuk jenis mutasi "Perubahan penanggung jawab", penanggung jawab baru aset ${namaAset} wajib berbeda dari PJ asal (${aset.pj_asal_nama}).`
                );
            }
            return;
        }

        if (!idRuanganTujuan) {
            return;
        }

        const ruanganSama = String(aset.id_ruangan_asal) === String(idRuanganTujuan);
        const pjKosong = !idPjTujuan;
        const pjSama =
            (pjKosong && !aset.id_pengguna_pj_asal)
            || (!pjKosong
                && aset.id_pengguna_pj_asal != null
                && String(idPjTujuan) === String(aset.id_pengguna_pj_asal));

        if (ruanganSama && (pjKosong || pjSama)) {
            errors.push(
                `Mutasi aset ${namaAset} tidak memiliki perubahan: ruangan tujuan (${aset.ruangan_asal_nama}) dan penanggung jawab tujuan sama dengan posisi asal.`
            );
            return;
        }

        if (isMutasiAntarruangan(jenisMutasi)) {
            if (ruanganSama) {
                errors.push(
                    `Untuk jenis mutasi "Antarruangan dalam departemen/unit", ruangan tujuan aset ${namaAset} wajib berbeda dari ruangan asal (${aset.ruangan_asal_nama}).`
                );
            } else if (
                aset.id_unit_asal != null
                && ruanganDipilih?.id_unit != null
                && String(ruanganDipilih.id_unit) !== String(aset.id_unit_asal)
            ) {
                errors.push(
                    `Untuk jenis mutasi "Antarruangan dalam departemen/unit", ruangan tujuan aset ${namaAset} harus berada pada departemen/unit yang sama dengan asal (bukan ${ruanganDipilih.unit_nama}).`
                );
            }
        }

        if (jenisMutasi === JENIS_MUTASI_ANTARUNIT) {
            if (ruanganSama) {
                errors.push(
                    `Untuk jenis mutasi "Antarunit kerja internal FTI", ruangan tujuan aset ${namaAset} wajib berbeda dan berada pada unit kerja yang berbeda dari ruangan asal (${aset.ruangan_asal_nama}).`
                );
            } else if (
                aset.id_unit_asal != null
                && ruanganDipilih?.id_unit != null
                && String(ruanganDipilih.id_unit) === String(aset.id_unit_asal)
            ) {
                errors.push(
                    `Untuk jenis mutasi "Antarunit kerja internal FTI", ruangan tujuan aset ${namaAset} harus berada pada unit kerja yang berbeda dari unit asal (${ruanganDipilih.unit_nama}).`
                );
            }
        }
    });

    return errors;
}
