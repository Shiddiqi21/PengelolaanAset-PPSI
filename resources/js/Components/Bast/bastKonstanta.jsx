import Badge from '@/Components/ui/Badge';

export const JENIS_BAST_RESMI = [
    {
        id: 'distribusi_internal',
        label: 'Distribusi Internal FTI',
        singkat: 'Distribusi Internal',
        kop: 'Kop FTI',
        deskripsi: 'Penyerahan internal dari WD II FTI ke Ketua Departemen / Pemegang Barang.',
        p1Default: {
            nama: 'Husnil Kamil, M.T.',
            jabatan: 'Wakil Dekan II Bidang Umum dan Keuangan FTI Universitas Andalas',
            nip: '198201182008121002',
        },
        p2Default: {
            nama: '',
            jabatan: 'Ketua Departemen / Pemegang Barang FTI Universitas Andalas',
            nip: '',
        },
    },
    {
        id: 'serah_terima_antar_unit',
        label: 'Serah Terima Antar Unit',
        singkat: 'Antar Unit',
        kop: 'Kop FTI • Meterai Rp10.000',
        deskripsi: 'Serah terima fisik dari Dekan FTI ke Unit lain di UNAND (Pasal 1 & 2).',
        p1Default: {
            nama: 'Dr. Ahmad Syafruddin Indrapriyatna, M.T.',
            jabatan: 'Dekan Fakultas Teknologi Informasi Universitas Andalas',
            nip: '196608121993031002',
        },
        p2Default: {
            nama: '',
            jabatan: 'Pimpinan / Penanggung Jawab Unit Penerima UNAND',
            nip: '',
        },
    },
    {
        id: 'transfer_keluar_masuk',
        label: 'Transfer Keluar – Masuk',
        singkat: 'Transfer BM UNAND',
        kop: 'Kop Universitas Andalas',
        deskripsi: 'Mutasi pencatatan administrasi BM UNAND dari Dekan FTI ke Unit tujuan (5 poin ketentuan).',
        p1Default: {
            nama: 'Dr. Ahmad Syafruddin Indrapriyatna, M.T.',
            jabatan: 'Dekan Fakultas Teknologi Informasi Universitas Andalas',
            nip: '196608121993031002',
        },
        p2Default: {
            nama: '',
            jabatan: 'Kepala Unit / Kuasa Pengguna Barang Unit Tujuan',
            nip: '',
        },
    },
    {
        id: 'pengembalian_pusat',
        label: 'Pengembalian ke Pusat',
        singkat: 'Pengembalian Pusat',
        kop: 'Kop FTI • Lampiran I & Foto',
        deskripsi: 'Pengembalian barang lama/rusak dari WD II FTI ke Kasi Aset UNAND.',
        p1Default: {
            nama: 'Husnil Kamil, M.T.',
            jabatan: 'Wakil Dekan II Bidang Umum dan Keuangan FTI Universitas Andalas',
            nip: '198201182008121002',
        },
        p2Default: {
            nama: 'Kepala Seksi Penatausahaan, Pendayagunaan & Pengendalian Aset',
            jabatan: 'Kepala Seksi Penatausahaan, Pendayagunaan & Pengendalian Aset Universitas Andalas',
            nip: '-',
        },
    },
];

export function normalisasiJenisBast(jenis) {
    switch (jenis) {
        case 'distribusi_internal':
        case 'penerimaan':
            return 'distribusi_internal';
        case 'serah_terima_antar_unit':
        case 'hibah':
        case 'penjualan':
            return 'serah_terima_antar_unit';
        case 'transfer_keluar_masuk':
        case 'mutasi':
            return 'transfer_keluar_masuk';
        case 'pengembalian_pusat':
            return 'pengembalian_pusat';
        default:
            return 'distribusi_internal';
    }
}

export function formatTanggal(tanggalString) {
    if (!tanggalString) return '-';
    try {
        const d = new Date(tanggalString);
        return new Intl.DateTimeFormat('id-ID', {
            day: 'numeric',
            month: 'short',
            year: 'numeric',
        }).format(d);
    } catch {
        return tanggalString;
    }
}

export function formatTanggalLengkap(tanggalString) {
    if (!tanggalString) return '-';
    try {
        const d = new Date(tanggalString);
        return new Intl.DateTimeFormat('id-ID', {
            day: 'numeric',
            month: 'long',
            year: 'numeric',
        }).format(d);
    } catch {
        return tanggalString;
    }
}

export function formatRupiah(nilai) {
    const angka = Number(nilai || 0);
    if (!angka) return '-';
    return 'Rp ' + new Intl.NumberFormat('id-ID').format(angka);
}

export function getBadgeJenis(jenis) {
    const tipe = normalisasiJenisBast(jenis);
    switch (tipe) {
        case 'distribusi_internal':
            return <Badge nada="sukses">Distribusi Internal</Badge>;
        case 'serah_terima_antar_unit':
            return <Badge nada="peringatan">Antar Unit</Badge>;
        case 'transfer_keluar_masuk':
            return <Badge nada="info">Transfer BM UNAND</Badge>;
        case 'pengembalian_pusat':
            return <Badge nada="bahaya">Pengembalian Pusat</Badge>;
        default:
            return <Badge nada="netral">{jenis || '-'}</Badge>;
    }
}

export function getBadgeStatusTtd(statusTtd) {
    switch (statusTtd) {
        case 'terverifikasi':
        case 'menunggu_verifikasi':
            return <Badge nada="sukses">Terarsip (Sah)</Badge>;
        case 'perlu_unggah_ulang':
            return <Badge nada="bahaya">Perlu Unggah Ulang</Badge>;
        case 'belum_diunggah':
        default:
            return <Badge nada="peringatan">Belum Unggah Scan</Badge>;
    }
}
