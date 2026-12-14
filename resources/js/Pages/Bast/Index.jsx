import Modal from '@/Components/Modal';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import Alert from '@/Components/ui/Alert';
import Badge from '@/Components/ui/Badge';
import Card, { IsiKartu } from '@/Components/ui/Card';
import DataTable from '@/Components/ui/DataTable';
import EmptyState from '@/Components/ui/EmptyState';
import Field from '@/Components/ui/Field';
import PageHeader from '@/Components/ui/PageHeader';
import Pagination from '@/Components/ui/Pagination';
import SearchInput from '@/Components/ui/SearchInput';
import SelectInput from '@/Components/ui/SelectInput';
import StatCard, { StatGrid } from '@/Components/ui/StatCard';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { useEffect, useMemo, useRef, useState } from 'react';

const DASAR_HUKUM_DEFAULT =
    'Berdasarkan Peraturan Rektor Nomor 10 Tahun 2023 tentang Pengelolaan Kekayaan Berupa Barang Milik Universitas Andalas.';

function formatTanggal(tanggalString) {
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

function formatTanggalDokumen(tanggalString) {
    if (!tanggalString) return '-';
    try {
        const d = new Date(tanggalString);
        return new Intl.DateTimeFormat('id-ID', {
            weekday: 'long',
            day: 'numeric',
            month: 'long',
            year: 'numeric',
        }).format(d);
    } catch {
        return tanggalString;
    }
}

function formatRupiah(nominal) {
    if (nominal === null || nominal === undefined || nominal === '') return '-';
    const angka = Number(nominal);
    if (Number.isNaN(angka)) return '-';
    return new Intl.NumberFormat('id-ID').format(angka);
}

function getBadgeJenis(jenis) {
    switch (jenis) {
        case 'penerimaan':
            return <Badge nada="sukses">Serah Terima Pengadaan</Badge>;
        case 'hibah':
            return <Badge nada="info">Barang Hibah</Badge>;
        case 'mutasi':
            return <Badge nada="info">Mutasi Internal</Badge>;
        case 'pengembalian':
        case 'penghapusan':
            return <Badge nada="peringatan">Pengembalian ke Fakultas</Badge>;
        case 'transfer_keluar':
            return <Badge nada="info">Transfer FTI ↔ Luar FTI</Badge>;
        case 'penjualan':
        case 'lelang':
            return <Badge nada="bahaya">Lelang / Penjualan</Badge>;
        case 'manual':
            return <Badge nada="netral">BAST Kustom / Umum</Badge>;
        default:
            return <Badge nada="netral">{jenis || '-'}</Badge>;
    }
}

const MAX_HASIL_MASTER_ASET = 40;

function formatLabelKondisiAset(kondisi) {
    switch (kondisi) {
        case 'baik':
            return 'Baik';
        case 'kurang_baik':
            return 'Kurang Baik';
        case 'rusak_berat':
            return 'Rusak Berat';
        default:
            return kondisi || 'Baik';
    }
}

function formatLabelStatusAset(status) {
    switch (status) {
        case 'aktif':
            return 'Aktif';
        case 'dalam_perbaikan':
            return 'Perbaikan';
        case 'disimpan_gudang':
            return 'Gudang';
        case 'dilelang':
            return 'Dilelang';
        case 'dihapus':
            return 'Dihapus';
        default:
            return status || '';
    }
}

function MasterAsetCombobox({
    daftarAset = [],
    selectedId = null,
    rowIndex = 0,
    onSelect,
    onClear,
}) {
    const [kataKunci, setKataKunci] = useState('');
    const [terbuka, setTerbuka] = useState(false);
    const [sorotIdx, setSorotIdx] = useState(0);
    const containerRef = useRef(null);
    const inputRef = useRef(null);

    const asetTerpilih = useMemo(() => {
        if (!selectedId) return null;
        return daftarAset.find((a) => String(a.id_aset) === String(selectedId)) || null;
    }, [daftarAset, selectedId]);

    const { hasilTampil, totalCocok } = useMemo(() => {
        const query = kataKunci.trim().toLowerCase();
        if (!query) {
            return {
                hasilTampil: daftarAset.slice(0, MAX_HASIL_MASTER_ASET),
                totalCocok: daftarAset.length,
            };
        }

        const tokens = query.split(/\s+/).filter(Boolean);
        const cocok = daftarAset.filter((a) => {
            const haystack = `${a.nama_barang || ''} ${a.kode_aset || ''} ${a.merek_tipe || ''}`.toLowerCase();
            return tokens.every((t) => haystack.includes(t));
        });

        return {
            hasilTampil: cocok.slice(0, MAX_HASIL_MASTER_ASET),
            totalCocok: cocok.length,
        };
    }, [daftarAset, kataKunci]);

    useEffect(() => {
        setSorotIdx(0);
    }, [kataKunci, terbuka]);

    useEffect(() => {
        if (!terbuka) return undefined;
        const handleKlikLuar = (event) => {
            if (containerRef.current && !containerRef.current.contains(event.target)) {
                setTerbuka(false);
            }
        };
        document.addEventListener('mousedown', handleKlikLuar);
        return () => document.removeEventListener('mousedown', handleKlikLuar);
    }, [terbuka]);

    const pilihAset = (aset) => {
        onSelect(aset);
        setKataKunci('');
        setTerbuka(false);
    };

    const handleHapusPilihan = () => {
        onClear();
        setKataKunci('');
        setTerbuka(false);
        inputRef.current?.focus();
    };

    const handleKeyDown = (e) => {
        if (e.key === 'Escape') {
            if (terbuka) {
                e.preventDefault();
                e.stopPropagation();
                setTerbuka(false);
            }
            return;
        }

        if (e.key === 'ArrowDown') {
            e.preventDefault();
            if (!terbuka) {
                setTerbuka(true);
            } else if (hasilTampil.length > 0) {
                setSorotIdx((prev) => (prev + 1) % hasilTampil.length);
            }
            return;
        }

        if (e.key === 'ArrowUp') {
            e.preventDefault();
            if (terbuka && hasilTampil.length > 0) {
                setSorotIdx((prev) => (prev - 1 + hasilTampil.length) % hasilTampil.length);
            }
            return;
        }

        if (e.key === 'Enter' && terbuka) {
            e.preventDefault();
            if (hasilTampil[sorotIdx]) {
                pilihAset(hasilTampil[sorotIdx]);
            }
        }
    };

    const inputId = `bast-item-master-aset-${rowIndex}`;
    const listboxId = `bast-item-master-aset-list-${rowIndex}`;

    return (
        <div
            ref={containerRef}
            className="rounded-md border border-brand-200/80 bg-brand-50/30 p-2.5 space-y-1.5"
        >
            <div className="flex flex-wrap items-center justify-between gap-1.5">
                <label
                    htmlFor={inputId}
                    className="text-[11px] font-semibold text-ink-700"
                >
                    Ambil dari Master Aset (Opsional — kosongkan untuk ketik manual)
                </label>

                {selectedId && (
                    <button
                        type="button"
                        onClick={handleHapusPilihan}
                        className="cursor-pointer rounded border border-line bg-white px-2 py-0.5 text-[10px] font-semibold text-bahaya-600 hover:bg-bahaya-50 focus:outline-none focus:ring-2 focus:ring-brand-500"
                    >
                        Hapus pilihan (Ketik manual)
                    </button>
                )}
            </div>

            {asetTerpilih && (
                <div className="flex flex-wrap items-center justify-between gap-2 rounded border border-brand-200 bg-white px-2.5 py-1.5 text-[11px]">
                    <div className="flex flex-wrap items-center gap-1.5">
                        <Badge nada="sukses">Master Aset</Badge>
                        <span className="font-mono font-semibold text-ink-800">
                            {asetTerpilih.kode_aset}
                        </span>
                        <span className="text-ink-700 font-medium">
                            {asetTerpilih.nama_barang}
                        </span>
                        {asetTerpilih.merek_tipe && (
                            <span className="text-ink-500">({asetTerpilih.merek_tipe})</span>
                        )}
                    </div>
                    <span className="text-[10px] text-ink-500">
                        Kolom di bawah tetap dapat diedit manual
                    </span>
                </div>
            )}

            <div className="relative">
                <input
                    ref={inputRef}
                    id={inputId}
                    type="text"
                    role="combobox"
                    aria-expanded={terbuka}
                    aria-controls={listboxId}
                    aria-autocomplete="list"
                    autoComplete="off"
                    value={kataKunci}
                    onFocus={() => setTerbuka(true)}
                    onChange={(e) => {
                        setKataKunci(e.target.value);
                        setTerbuka(true);
                    }}
                    onKeyDown={handleKeyDown}
                    placeholder={
                        asetTerpilih
                            ? 'Ketik untuk ganti aset lain (Nama Barang, Kode FTI-..., atau Merk/Tipe)...'
                            : 'Cari Nama Barang, Kode Aset (FTI-...), atau Merk/Tipe...'
                    }
                    className="w-full rounded-md border border-line bg-white py-1.5 pl-3 pr-16 text-xs text-ink-900 shadow-xs placeholder:text-ink-400 focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500"
                />

                <div className="absolute inset-y-0 right-1.5 flex items-center gap-1">
                    {kataKunci && (
                        <button
                            type="button"
                            onClick={() => {
                                setKataKunci('');
                                inputRef.current?.focus();
                            }}
                            aria-label="Bersihkan kata kunci pencarian"
                            className="cursor-pointer rounded px-1.5 py-0.5 text-[10px] font-semibold text-ink-500 hover:bg-surface hover:text-ink-800"
                        >
                            ✕
                        </button>
                    )}
                    <button
                        type="button"
                        onClick={() => {
                            setTerbuka((prev) => !prev);
                            inputRef.current?.focus();
                        }}
                        aria-label={terbuka ? 'Tutup daftar Master Aset' : 'Buka daftar Master Aset'}
                        className="cursor-pointer rounded px-1.5 py-0.5 text-[10px] font-semibold text-ink-500 hover:bg-surface hover:text-ink-800"
                    >
                        {terbuka ? '▲' : '▼'}
                    </button>
                </div>

                {terbuka && (
                    <div
                        id={listboxId}
                        role="listbox"
                        className="absolute left-0 right-0 z-30 mt-1 max-h-56 overflow-y-auto rounded-md border border-line bg-white shadow-lg"
                    >
                        {daftarAset.length === 0 ? (
                            <div className="px-3 py-2.5 text-[11px] text-ink-500">
                                Belum ada data pada Master Aset. Silakan ketik rincian barang secara manual di bawah.
                            </div>
                        ) : hasilTampil.length === 0 ? (
                            <div className="px-3 py-2.5 text-[11px] text-ink-500">
                                Tidak ditemukan aset yang cocok dengan <span className="font-semibold text-ink-700">&quot;{kataKunci}&quot;</span>. Biarkan kosong untuk ketik manual.
                            </div>
                        ) : (
                            <>
                                {hasilTampil.map((aset, optIdx) => {
                                    const sedangTerpilih = String(selectedId) === String(aset.id_aset);
                                    const sedangDisorot = optIdx === sorotIdx;
                                    return (
                                        <button
                                            key={aset.id_aset}
                                            type="button"
                                            role="option"
                                            aria-selected={sedangTerpilih}
                                            onMouseEnter={() => setSorotIdx(optIdx)}
                                            onMouseDown={(e) => e.preventDefault()}
                                            onClick={() => pilihAset(aset)}
                                            className={`w-full cursor-pointer border-b border-line/60 px-3 py-2 text-left transition-colors last:border-b-0 ${
                                                sedangDisorot
                                                    ? 'bg-brand-50'
                                                    : sedangTerpilih
                                                        ? 'bg-surface/80'
                                                        : 'bg-white hover:bg-surface/60'
                                            }`}
                                        >
                                            <div className="flex flex-wrap items-center justify-between gap-1.5">
                                                <div className="flex flex-wrap items-center gap-1.5">
                                                    <span className="font-semibold text-ink-900 text-xs">
                                                        {aset.nama_barang}
                                                    </span>
                                                    <span className="rounded bg-surface px-1.5 py-0.5 font-mono text-[10px] font-medium text-ink-700 border border-line/80">
                                                        {aset.kode_aset}
                                                    </span>
                                                </div>
                                                <div className="flex items-center gap-1 text-[10px]">
                                                    <span className="rounded bg-surface px-1.5 py-0.5 text-ink-600">
                                                        {formatLabelKondisiAset(aset.kondisi)}
                                                    </span>
                                                    {aset.status_aset && aset.status_aset !== 'aktif' && (
                                                        <span className="rounded bg-warn-50 px-1.5 py-0.5 text-warn-700 font-medium">
                                                            {formatLabelStatusAset(aset.status_aset)}
                                                        </span>
                                                    )}
                                                </div>
                                            </div>
                                            <div className="mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-0.5 text-[11px] text-ink-500">
                                                {aset.merek_tipe && (
                                                    <span>Merk/Tipe: {aset.merek_tipe}</span>
                                                )}
                                                {aset.tahun_pembuatan && (
                                                    <span>Tahun: {aset.tahun_pembuatan}</span>
                                                )}
                                                {aset.nilai_perolehan !== '' && aset.nilai_perolehan !== null && (
                                                    <span className="font-mono text-ink-700">
                                                        Rp {formatRupiah(aset.nilai_perolehan)}
                                                    </span>
                                                )}
                                            </div>
                                        </button>
                                    );
                                })}

                                {totalCocok > MAX_HASIL_MASTER_ASET && (
                                    <div className="bg-surface/70 px-3 py-1.5 text-[10px] text-ink-500 border-t border-line">
                                        Menampilkan {MAX_HASIL_MASTER_ASET} dari {totalCocok} aset. Ketik lebih spesifik untuk mempersempit pencarian.
                                    </div>
                                )}
                            </>
                        )}
                    </div>
                )}
            </div>
        </div>
    );
}

export default function BastIndex({
    daftarBast,
    transaksiSiapBast = {},
    pejabatDefault = {},
    daftarPejabat = [],
    daftarAset = [],
    statistik = {},
    filters = {},
}) {
    const { flash } = usePage().props;

    const wadek2 = pejabatDefault.wadek2 || {
        nama: 'Husnil Kamil, M.T.',
        nip: '198201182008121002',
        jabatan: 'Wakil Dekan II',
        unit: 'Fakultas Teknologi Informasi Universitas Andalas',
        selaku: 'Penanggung Jawab Barang Milik UNAND',
    };

    const dekan = pejabatDefault.dekan || {
        nama: 'Prof. Dr. Lusi Susanti, S.T., M.Eng.',
        nip: '197608152006042040',
        jabatan: 'Dekan Fakultas Teknologi Informasi',
        unit: 'Fakultas Teknologi Informasi Universitas Andalas',
        selaku: 'Penanggung Jawab Barang Milik UNAND pada Unit Kerja Fakultas Teknologi Informasi',
    };

    // Filter state
    const [q, setQ] = useState(filters.q || '');
    const [filterJenis, setFilterJenis] = useState(filters.jenis || 'semua');
    const [filterTahun, setFilterTahun] = useState(filters.tahun || 'semua');
    const [filterStatus, setFilterStatus] = useState(filters.status || 'semua');
    const isFirstRender = useRef(true);

    // BAST Terpilih untuk Pratinjau Dokumen
    const [bastTerpilih, setBastTerpilih] = useState(
        daftarBast?.data && daftarBast.data.length > 0 ? daftarBast.data[0] : null
    );

    // Modal Buat / Edit BAST (Multi-Step Wizard: 1 = Jenis & Sumber, 2 = Dokumen & Para Pihak, 3 = Rincian Barang)
    const [modalBuatBuka, setModalBuatBuka] = useState(false);
    const [bastDiedit, setBastDiedit] = useState(null);
    const [jenisPilihan, setJenisPilihan] = useState('penerimaan');
    const [transaksiPilihanId, setTransaksiPilihanId] = useState('');
    const [langkahBast, setLangkahBast] = useState(1);
    const [validasiLangkahError, setValidasiLangkahError] = useState('');
    const sudahAutoBukaDariUrl = useRef(false);

    // Modal Konfirmasi Hapus Draf BAST
    const [bastUntukHapus, setBastUntukHapus] = useState(null);
    const [sedangMenghapus, setSedangMenghapus] = useState(false);

    const buatItemManualKosong = () => ({
        id_aset: null,
        kode_aset: '',
        nama_barang: '',
        spesifikasi: '',
        nomor_seri: '',
        tahun_pembuatan: String(new Date().getFullYear()),
        tahun_perolehan: String(new Date().getFullYear()),
        nilai_perolehan: '',
        jumlah: 1,
        satuan: 'unit',
        kondisi: 'baik',
        keterangan: '',
    });

    const presetBerdasarkanJenis = (jenis) => {
        switch (jenis) {
            case 'penerimaan':
                return {
                    format_template: 'serah_terima',
                    judul_bast: 'BERITA ACARA SERAH TERIMA (BAST)',
                    pihak_pertama: wadek2.nama,
                    pihak_pertama_nip: wadek2.nip,
                    pihak_pertama_jabatan: wadek2.jabatan,
                    pihak_pertama_unit: wadek2.unit,
                    pihak_pertama_selaku: 'Penanggung Jawab Barang Milik UNAND',
                    pihak_kedua: '',
                    pihak_kedua_nip: '',
                    pihak_kedua_jabatan: 'Ketua Departemen / Pemohon',
                    pihak_kedua_unit: 'Fakultas Teknologi Informasi Universitas Andalas',
                    pihak_kedua_selaku: 'Pemegang/Pengguna Barang Milik UNAND',
                    dasar_hukum: DASAR_HUKUM_DEFAULT,
                    ketentuan: '',
                    tampilkan_mengetahui: false,
                };
            case 'hibah':
                return {
                    format_template: 'serah_terima',
                    judul_bast: 'BERITA ACARA SERAH TERIMA BARANG HIBAH',
                    pihak_pertama: '',
                    pihak_pertama_nip: '',
                    pihak_pertama_jabatan: 'Pemberi Hibah',
                    pihak_pertama_unit: '',
                    pihak_pertama_selaku: 'Pihak Pemberi Barang Hibah',
                    pihak_kedua: wadek2.nama,
                    pihak_kedua_nip: wadek2.nip,
                    pihak_kedua_jabatan: wadek2.jabatan,
                    pihak_kedua_unit: wadek2.unit,
                    pihak_kedua_selaku: 'Penanggung Jawab Barang Milik UNAND (Penerima Hibah)',
                    dasar_hukum: DASAR_HUKUM_DEFAULT,
                    ketentuan: '',
                    tampilkan_mengetahui: false,
                };
            case 'pengembalian':
                return {
                    format_template: 'serah_terima',
                    judul_bast: 'BERITA ACARA PENGEMBALIAN BARANG MILIK UNAND',
                    pihak_pertama: '',
                    pihak_pertama_nip: '',
                    pihak_pertama_jabatan: 'Ketua Departemen / Pemohon',
                    pihak_pertama_unit: 'Fakultas Teknologi Informasi Universitas Andalas',
                    pihak_pertama_selaku: 'Pemegang/Pengguna Barang Milik UNAND',
                    pihak_kedua: wadek2.nama,
                    pihak_kedua_nip: wadek2.nip,
                    pihak_kedua_jabatan: wadek2.jabatan,
                    pihak_kedua_unit: wadek2.unit,
                    pihak_kedua_selaku: 'Penanggung Jawab Barang Milik UNAND',
                    dasar_hukum: DASAR_HUKUM_DEFAULT,
                    ketentuan: '',
                    tampilkan_mengetahui: false,
                };
            case 'transfer_keluar':
                return {
                    format_template: 'transfer_keluar',
                    judul_bast:
                        'BERITA ACARA TRANSFER KELUAR DAN TRANSFER MASUK BARANG MILIK UNAND DARI FAKULTAS TEKNOLOGI INFORMASI',
                    pihak_pertama: dekan.nama,
                    pihak_pertama_nip: dekan.nip,
                    pihak_pertama_jabatan: dekan.jabatan,
                    pihak_pertama_unit: dekan.unit,
                    pihak_pertama_selaku: dekan.selaku,
                    pihak_kedua: '',
                    pihak_kedua_nip: '',
                    pihak_kedua_jabatan: 'Kepala Unit / Pimpinan Penerima',
                    pihak_kedua_unit: '',
                    pihak_kedua_selaku: 'Pengelola Barang Milik UNAND',
                    dasar_hukum: DASAR_HUKUM_DEFAULT,
                    ketentuan: [
                        'Barang tersebut merupakan barang yang tercatat dalam administrasi Barang Milik Universitas Andalas (BM UNAND).',
                        'Transfer dilakukan dari Fakultas Teknologi Informasi kepada unit penerima sesuai rincian terlampir.',
                        'PIHAK PERTAMA bertanggung jawab memastikan kesesuaian identitas, jumlah, kondisi, dan dokumen pendukung barang yang diserahkan.',
                        'PIHAK KEDUA menerima barang sesuai dengan rincian yang tercantum dalam berita acara ini.',
                        'Berita acara ini menjadi dokumen pendukung untuk proses pemutakhiran data dan pencatatan mutasi barang pada unit asal dan unit tujuan sesuai ketentuan yang berlaku.',
                    ].join('\n'),
                    tampilkan_mengetahui: false,
                };
            case 'mutasi':
                return {
                    format_template: 'serah_terima',
                    judul_bast: 'BERITA ACARA SERAH TERIMA MUTASI ASET',
                    pihak_pertama: '',
                    pihak_pertama_nip: '',
                    pihak_pertama_jabatan: 'Penanggung Jawab Unit Asal',
                    pihak_pertama_unit: 'Fakultas Teknologi Informasi Universitas Andalas',
                    pihak_pertama_selaku: 'Pemegang/Pengguna Barang Asal',
                    pihak_kedua: '',
                    pihak_kedua_nip: '',
                    pihak_kedua_jabatan: 'Penanggung Jawab Unit Tujuan',
                    pihak_kedua_unit: 'Fakultas Teknologi Informasi Universitas Andalas',
                    pihak_kedua_selaku: 'Pemegang/Pengguna Barang Tujuan',
                    dasar_hukum: DASAR_HUKUM_DEFAULT,
                    ketentuan: '',
                    tampilkan_mengetahui: true,
                };
            case 'penjualan':
                return {
                    format_template: 'serah_terima',
                    judul_bast: 'BERITA ACARA SERAH TERIMA ASET LELANG',
                    pihak_pertama: wadek2.nama,
                    pihak_pertama_nip: wadek2.nip,
                    pihak_pertama_jabatan: wadek2.jabatan,
                    pihak_pertama_unit: wadek2.unit,
                    pihak_pertama_selaku: 'Penanggung Jawab Barang Milik UNAND',
                    pihak_kedua: '',
                    pihak_kedua_nip: '',
                    pihak_kedua_jabatan: 'Pemenang / Pelaksana Lelang',
                    pihak_kedua_unit: '',
                    pihak_kedua_selaku: 'Pihak Penerima Aset Lelang',
                    dasar_hukum: DASAR_HUKUM_DEFAULT,
                    ketentuan: '',
                    tampilkan_mengetahui: false,
                };
            default:
                return {
                    format_template: 'serah_terima',
                    judul_bast: 'BERITA ACARA SERAH TERIMA (BAST)',
                    pihak_pertama: '',
                    pihak_pertama_nip: '',
                    pihak_pertama_jabatan: '',
                    pihak_pertama_unit: '',
                    pihak_pertama_selaku: '',
                    pihak_kedua: '',
                    pihak_kedua_nip: '',
                    pihak_kedua_jabatan: '',
                    pihak_kedua_unit: '',
                    pihak_kedua_selaku: '',
                    dasar_hukum: DASAR_HUKUM_DEFAULT,
                    ketentuan: '',
                    tampilkan_mengetahui: false,
                };
        }
    };

    const formBuat = useForm({
        nomor_bast: '',
        jenis_bast: 'penerimaan',
        judul_bast: 'BERITA ACARA SERAH TERIMA (BAST)',
        format_template: 'serah_terima',
        id_penerimaan: '',
        id_pengajuan: '',
        tanggal_bast: new Date().toISOString().slice(0, 10),
        pihak_pertama: '',
        pihak_pertama_nip: '',
        pihak_pertama_jabatan: '',
        pihak_pertama_unit: '',
        pihak_pertama_selaku: '',
        pihak_kedua: '',
        pihak_kedua_nip: '',
        pihak_kedua_jabatan: '',
        pihak_kedua_unit: '',
        pihak_kedua_selaku: '',
        keterangan: '',
        dasar_hukum: DASAR_HUKUM_DEFAULT,
        ketentuan: '',
        tampilkan_mengetahui: false,
        mengetahui_nama: wadek2.nama,
        mengetahui_nip: wadek2.nip,
        mengetahui_jabatan: 'Wakil Dekan II Fakultas Teknologi Informasi Universitas Andalas',
        items: [],
    });

    // Modal Arsipkan / Unggah BAST Bertanda Tangan
    const [modalArsipBuka, setModalArsipBuka] = useState(false);
    const [bastUntukArsip, setBastUntukArsip] = useState(null);

    const formArsip = useForm({
        file_bast: null,
        catatan_arsip: '',
    });

    // Sync BAST terpilih jika data berubah
    useEffect(() => {
        if (daftarBast?.data && daftarBast.data.length > 0) {
            if (!bastTerpilih || !daftarBast.data.some((b) => b.id_bast === bastTerpilih.id_bast)) {
                setBastTerpilih(daftarBast.data[0]);
            } else {
                const refreshed = daftarBast.data.find((b) => b.id_bast === bastTerpilih.id_bast);
                if (refreshed) setBastTerpilih(refreshed);
            }
        } else {
            setBastTerpilih(null);
        }
    }, [daftarBast]);

    // Live search & filters debounced
    useEffect(() => {
        if (isFirstRender.current) {
            isFirstRender.current = false;
            return;
        }

        const timer = setTimeout(() => {
            router.get(
                route('bast.index'),
                {
                    q: q || undefined,
                    jenis: filterJenis !== 'semua' ? filterJenis : undefined,
                    tahun: filterTahun !== 'semua' ? filterTahun : undefined,
                    status: filterStatus !== 'semua' ? filterStatus : undefined,
                },
                {
                    preserveState: true,
                    preserveScroll: true,
                    replace: true,
                }
            );
        }, 350);

        return () => clearTimeout(timer);
    }, [q, filterJenis, filterTahun, filterStatus]);

    // Auto-buka wizard BAST jika baru dialihkan dari halaman Penerimaan Barang (?buat=penerimaan|hibah&id_penerimaan=X)
    useEffect(() => {
        if (sudahAutoBukaDariUrl.current) return;

        const params = new URLSearchParams(window.location.search);
        const jenisUrl = params.get('buat');
        const idPenerimaanUrl = params.get('id_penerimaan');

        if (!jenisUrl) return;
        sudahAutoBukaDariUrl.current = true;

        const jenisValid = ['penerimaan', 'hibah', 'pengembalian', 'transfer_keluar', 'mutasi', 'penjualan', 'manual'].includes(jenisUrl)
            ? jenisUrl
            : 'penerimaan';

        const preset = presetBerdasarkanJenis(jenisValid);
        const daftarKandidat = transaksiSiapBast[jenisValid] || [];
        const selected = idPenerimaanUrl
            ? daftarKandidat.find(
                  (t) =>
                      String(t.id_penerimaan) === String(idPenerimaanUrl) ||
                      String(t.id_referensi) === String(idPenerimaanUrl)
              )
            : null;

        setBastDiedit(null);
        setJenisPilihan(jenisValid);
        setValidasiLangkahError('');

        if (selected) {
            setTransaksiPilihanId(String(selected.id_referensi));
            formBuat.setData({
                nomor_bast: '',
                jenis_bast: jenisValid,
                ...preset,
                format_template: selected.format_template || preset.format_template,
                judul_bast: selected.judul_default || preset.judul_bast,
                id_penerimaan: selected.id_penerimaan || '',
                id_pengajuan: selected.id_pengajuan || '',
                tanggal_bast: selected.tanggal || new Date().toISOString().slice(0, 10),
                pihak_pertama: selected.pihak_pertama_default ?? preset.pihak_pertama,
                pihak_pertama_nip: selected.pihak_pertama_nip_default ?? preset.pihak_pertama_nip,
                pihak_pertama_jabatan: selected.pihak_pertama_jabatan_default ?? preset.pihak_pertama_jabatan,
                pihak_pertama_unit: selected.pihak_pertama_unit_default ?? preset.pihak_pertama_unit,
                pihak_pertama_selaku: selected.pihak_pertama_selaku_default ?? preset.pihak_pertama_selaku,
                pihak_kedua: selected.pihak_kedua_default ?? preset.pihak_kedua,
                pihak_kedua_nip: selected.pihak_kedua_nip_default ?? preset.pihak_kedua_nip,
                pihak_kedua_jabatan: selected.pihak_kedua_jabatan_default ?? preset.pihak_kedua_jabatan,
                pihak_kedua_unit: selected.pihak_kedua_unit_default ?? preset.pihak_kedua_unit,
                pihak_kedua_selaku: selected.pihak_kedua_selaku_default ?? preset.pihak_kedua_selaku,
                dasar_hukum: selected.dasar_hukum_default || preset.dasar_hukum,
                keterangan: selected.keterangan_default || '',
                mengetahui_nama: wadek2.nama,
                mengetahui_nip: wadek2.nip,
                mengetahui_jabatan: 'Wakil Dekan II Fakultas Teknologi Informasi Universitas Andalas',
                items: selected.items && selected.items.length > 0 ? selected.items : [buatItemManualKosong()],
            });
            setLangkahBast(2);
        } else {
            setTransaksiPilihanId('');
            formBuat.setData({
                nomor_bast: '',
                jenis_bast: jenisValid,
                id_penerimaan: '',
                id_pengajuan: '',
                tanggal_bast: new Date().toISOString().slice(0, 10),
                keterangan: '',
                mengetahui_nama: wadek2.nama,
                mengetahui_nip: wadek2.nip,
                mengetahui_jabatan: 'Wakil Dekan II Fakultas Teknologi Informasi Universitas Andalas',
                items: [buatItemManualKosong()],
                ...preset,
            });
            setLangkahBast(1);
        }

        formBuat.clearErrors();
        setModalBuatBuka(true);
    }, [transaksiSiapBast]);

    // Buka Modal Buat BAST
    const handleBukaModalBuat = (jenisAwal = 'penerimaan') => {
        const preset = presetBerdasarkanJenis(jenisAwal);
        setBastDiedit(null);
        setJenisPilihan(jenisAwal);
        setTransaksiPilihanId('');
        setLangkahBast(1);
        setValidasiLangkahError('');
        formBuat.setData({
            nomor_bast: '',
            jenis_bast: jenisAwal,
            id_penerimaan: '',
            id_pengajuan: '',
            tanggal_bast: new Date().toISOString().slice(0, 10),
            keterangan: '',
            mengetahui_nama: wadek2.nama,
            mengetahui_nip: wadek2.nip,
            mengetahui_jabatan: 'Wakil Dekan II Fakultas Teknologi Informasi Universitas Andalas',
            items: [buatItemManualKosong()],
            ...preset,
        });
        formBuat.clearErrors();
        setModalBuatBuka(true);
    };

    // Buka Modal Edit Draf BAST
    const handleBukaModalEdit = (bast) => {
        const jenis = bast.jenis_bast || 'manual';
        const tanggalIso = bast.tanggal_bast ? String(bast.tanggal_bast).slice(0, 10) : new Date().toISOString().slice(0, 10);
        const daftarItem = (bast.items || []).map((it) => ({
            id_aset: it.id_aset ?? null,
            kode_aset: it.kode_aset || '',
            nama_barang: it.nama_barang || '',
            spesifikasi: it.spesifikasi || '',
            nomor_seri: it.nomor_seri || '',
            tahun_pembuatan: it.tahun_pembuatan || '',
            tahun_perolehan: it.tahun_perolehan || '',
            nilai_perolehan: it.nilai_perolehan ?? '',
            jumlah: it.jumlah ?? 1,
            satuan: it.satuan || 'unit',
            kondisi: it.kondisi || 'baik',
            keterangan: it.keterangan || '',
        }));

        setBastDiedit(bast);
        setJenisPilihan(jenis);
        setTransaksiPilihanId('');
        setLangkahBast(2);
        setValidasiLangkahError('');
        formBuat.setData({
            nomor_bast: bast.nomor_bast || '',
            jenis_bast: jenis,
            judul_bast: bast.judul_bast || 'BERITA ACARA SERAH TERIMA (BAST)',
            format_template: bast.format_template || (jenis === 'transfer_keluar' ? 'transfer_keluar' : 'serah_terima'),
            id_penerimaan: bast.id_penerimaan || '',
            id_pengajuan: bast.id_pengajuan || '',
            tanggal_bast: tanggalIso,
            pihak_pertama: bast.pihak_pertama || '',
            pihak_pertama_nip: bast.pihak_pertama_nip || '',
            pihak_pertama_jabatan: bast.pihak_pertama_jabatan || '',
            pihak_pertama_unit: bast.pihak_pertama_unit || '',
            pihak_pertama_selaku: bast.pihak_pertama_selaku || '',
            pihak_kedua: bast.pihak_kedua || '',
            pihak_kedua_nip: bast.pihak_kedua_nip || '',
            pihak_kedua_jabatan: bast.pihak_kedua_jabatan || '',
            pihak_kedua_unit: bast.pihak_kedua_unit || '',
            pihak_kedua_selaku: bast.pihak_kedua_selaku || '',
            keterangan: bast.keterangan || '',
            dasar_hukum: bast.dasar_hukum || DASAR_HUKUM_DEFAULT,
            ketentuan: bast.ketentuan || '',
            tampilkan_mengetahui: Boolean(bast.tampilkan_mengetahui),
            mengetahui_nama: bast.mengetahui_nama || wadek2.nama,
            mengetahui_nip: bast.mengetahui_nip || wadek2.nip,
            mengetahui_jabatan: bast.mengetahui_jabatan || 'Wakil Dekan II Fakultas Teknologi Informasi Universitas Andalas',
            items: daftarItem.length > 0 ? daftarItem : [buatItemManualKosong()],
        });
        formBuat.clearErrors();
        setModalBuatBuka(true);
    };

    // Konfirmasi Hapus Draf BAST
    const handleKonfirmasiHapus = () => {
        if (!bastUntukHapus) return;
        router.delete(route('bast.destroy', bastUntukHapus.id_bast), {
            preserveScroll: true,
            onStart: () => setSedangMenghapus(true),
            onFinish: () => {
                setSedangMenghapus(false);
                setBastUntukHapus(null);
            },
        });
    };

    // Saat Jenis BAST berubah di modal buat
    const handleGantiJenisBuat = (jenis) => {
        const preset = presetBerdasarkanJenis(jenis);
        setJenisPilihan(jenis);
        setTransaksiPilihanId('');
        formBuat.setData({
            ...formBuat.data,
            jenis_bast: jenis,
            id_penerimaan: '',
            id_pengajuan: '',
            keterangan: '',
            items: formBuat.data.items.length > 0 ? formBuat.data.items : [buatItemManualKosong()],
            ...preset,
        });
    };

    // Saat Transaksi Referensi dipilih
    const handlePilihTransaksi = (idRef) => {
        setTransaksiPilihanId(idRef);
        const list = transaksiSiapBast[jenisPilihan] || [];
        const selected = list.find((t) => String(t.id_referensi) === String(idRef));

        if (selected) {
            formBuat.setData({
                ...formBuat.data,
                format_template: selected.format_template || formBuat.data.format_template,
                judul_bast: selected.judul_default || formBuat.data.judul_bast,
                id_penerimaan: selected.id_penerimaan || '',
                id_pengajuan: selected.id_pengajuan || '',
                tanggal_bast: selected.tanggal || formBuat.data.tanggal_bast,
                pihak_pertama: selected.pihak_pertama_default ?? formBuat.data.pihak_pertama,
                pihak_pertama_nip: selected.pihak_pertama_nip_default ?? '',
                pihak_pertama_jabatan: selected.pihak_pertama_jabatan_default ?? '',
                pihak_pertama_unit: selected.pihak_pertama_unit_default ?? '',
                pihak_pertama_selaku: selected.pihak_pertama_selaku_default ?? '',
                pihak_kedua: selected.pihak_kedua_default ?? formBuat.data.pihak_kedua,
                pihak_kedua_nip: selected.pihak_kedua_nip_default ?? '',
                pihak_kedua_jabatan: selected.pihak_kedua_jabatan_default ?? '',
                pihak_kedua_unit: selected.pihak_kedua_unit_default ?? '',
                pihak_kedua_selaku: selected.pihak_kedua_selaku_default ?? '',
                dasar_hukum: selected.dasar_hukum_default || formBuat.data.dasar_hukum,
                keterangan: selected.keterangan_default || '',
                items: selected.items && selected.items.length > 0 ? selected.items : [buatItemManualKosong()],
            });
        } else {
            formBuat.setData({
                ...formBuat.data,
                id_penerimaan: '',
                id_pengajuan: '',
                items: formBuat.data.items.length > 0 ? formBuat.data.items : [buatItemManualKosong()],
            });
        }
    };

    // Isi cepat Pihak 1 atau Pihak 2 dengan preset pejabat (Wadek II / Dekan / Pegawai / Kosong)
    const isiPihakDariObjek = (target, obj) => {
        if (target === 1) {
            formBuat.setData({
                ...formBuat.data,
                pihak_pertama: obj.nama || '',
                pihak_pertama_nip: obj.nip || '',
                pihak_pertama_jabatan: obj.jabatan || '',
                pihak_pertama_unit: obj.unit || '',
                pihak_pertama_selaku: obj.selaku ?? formBuat.data.pihak_pertama_selaku,
            });
        } else {
            formBuat.setData({
                ...formBuat.data,
                pihak_kedua: obj.nama || '',
                pihak_kedua_nip: obj.nip || '',
                pihak_kedua_jabatan: obj.jabatan || '',
                pihak_kedua_unit: obj.unit || '',
                pihak_kedua_selaku: obj.selaku ?? formBuat.data.pihak_kedua_selaku,
            });
        }
    };

    // Tukar Pihak Pertama ⇄ Pihak Kedua (1 klik membalik arah penyerah ↔ penerima!)
    const tukarParaPihak = () => {
        formBuat.setData({
            ...formBuat.data,
            pihak_pertama: formBuat.data.pihak_kedua,
            pihak_pertama_nip: formBuat.data.pihak_kedua_nip,
            pihak_pertama_jabatan: formBuat.data.pihak_kedua_jabatan,
            pihak_pertama_unit: formBuat.data.pihak_kedua_unit,
            pihak_pertama_selaku: formBuat.data.pihak_kedua_selaku,
            pihak_kedua: formBuat.data.pihak_pertama,
            pihak_kedua_nip: formBuat.data.pihak_pertama_nip,
            pihak_kedua_jabatan: formBuat.data.pihak_pertama_jabatan,
            pihak_kedua_unit: formBuat.data.pihak_pertama_unit,
            pihak_kedua_selaku: formBuat.data.pihak_pertama_selaku,
        });
    };

    const tambahBarisItemBast = () => {
        formBuat.setData('items', [...formBuat.data.items, buatItemManualKosong()]);
    };

    const hapusBarisItemBast = (idx) => {
        if (formBuat.data.items.length <= 1) return;
        formBuat.setData(
            'items',
            formBuat.data.items.filter((_, i) => i !== idx)
        );
    };

    const handlePilihMasterAset = (idx, aset) => {
        const baru = [...formBuat.data.items];
        baru[idx] = {
            ...baru[idx],
            id_aset: aset.id_aset,
            kode_aset: aset.kode_aset || '',
            nama_barang: aset.nama_barang || '',
            spesifikasi: aset.spesifikasi || aset.merek_tipe || '',
            nomor_seri: aset.nomor_seri || '',
            tahun_pembuatan: aset.tahun_pembuatan || '',
            tahun_perolehan: aset.tahun_perolehan || '',
            nilai_perolehan: aset.nilai_perolehan !== null && aset.nilai_perolehan !== undefined ? aset.nilai_perolehan : '',
            jumlah: 1,
            kondisi: aset.kondisi || 'baik',
        };
        formBuat.setData('items', baru);
    };

    const handleLepasMasterAset = (idx) => {
        const baru = [...formBuat.data.items];
        baru[idx] = buatItemManualKosong();
        formBuat.setData('items', baru);
    };

    // Submit pembuatan atau pembaruan Draf BAST
    const handleSubmitBuat = (e) => {
        e.preventDefault();
        if (langkahBast < 3) {
            handleLanjutLangkahBast();
            return;
        }
        const opsiSubmit = {
            preserveScroll: true,
            onSuccess: () => {
                setModalBuatBuka(false);
                setBastDiedit(null);
                setLangkahBast(1);
                setValidasiLangkahError('');
            },
            onError: (errs) => {
                if (
                    errs.tanggal_bast ||
                    errs.pihak_pertama ||
                    errs.pihak_kedua ||
                    errs.pihak_pertama_nip ||
                    errs.pihak_kedua_nip ||
                    errs.mengetahui_nama ||
                    errs.mengetahui_nip ||
                    errs.nomor_bast ||
                    errs.judul_bast ||
                    errs.format_template
                ) {
                    setLangkahBast(2);
                } else if (errs.items || Object.keys(errs).some((k) => k.startsWith('items.'))) {
                    setLangkahBast(3);
                }
            },
        };

        if (bastDiedit) {
            formBuat.put(route('bast.update', bastDiedit.id_bast), opsiSubmit);
            return;
        }
        formBuat.post(route('bast.store'), opsiSubmit);
    };

    const normalisasiNamaPihak = (nilai) =>
        String(nilai || '')
            .trim()
            .replace(/\s+/g, ' ')
            .toLowerCase();

    const normalisasiNipPihak = (nilai) => {
        const teks = String(nilai || '').trim();
        if (!teks || teks === '-') return '';
        return teks.replace(/[\s.\-/]+/g, '').toLowerCase();
    };

    const adalahPihakSama = (namaA, nipA, namaB, nipB) => {
        const nA = normalisasiNamaPihak(namaA);
        const nB = normalisasiNamaPihak(namaB);
        if (nA && nB && nA === nB) return true;

        const idA = normalisasiNipPihak(nipA);
        const idB = normalisasiNipPihak(nipB);
        if (idA && idB && idA === idB) return true;

        return false;
    };

    const handleLanjutLangkahBast = () => {
        setValidasiLangkahError('');
        if (langkahBast === 1) {
            setLangkahBast(2);
            return;
        }
        if (langkahBast === 2) {
            if (!formBuat.data.tanggal_bast) {
                setValidasiLangkahError('Tanggal BAST wajib diisi sebelum melanjutkan.');
                return;
            }
            if (!String(formBuat.data.pihak_pertama || '').trim()) {
                setValidasiLangkahError('Nama PIHAK PERTAMA wajib diisi sebelum melanjutkan.');
                return;
            }
            if (!String(formBuat.data.pihak_kedua || '').trim()) {
                setValidasiLangkahError('Nama PIHAK KEDUA wajib diisi sebelum melanjutkan.');
                return;
            }
            if (
                adalahPihakSama(
                    formBuat.data.pihak_pertama,
                    formBuat.data.pihak_pertama_nip,
                    formBuat.data.pihak_kedua,
                    formBuat.data.pihak_kedua_nip
                )
            ) {
                setValidasiLangkahError(
                    'PIHAK PERTAMA (yang menyerahkan) dan PIHAK KEDUA (yang menerima) tidak boleh orang atau instansi yang sama.'
                );
                return;
            }
            if (formBuat.data.tampilkan_mengetahui) {
                if (!String(formBuat.data.mengetahui_nama || '').trim()) {
                    setValidasiLangkahError(
                        'Nama Pejabat "Mengetahui" wajib diisi jika opsi Mengetahui dicentang.'
                    );
                    return;
                }
                if (
                    adalahPihakSama(
                        formBuat.data.mengetahui_nama,
                        formBuat.data.mengetahui_nip,
                        formBuat.data.pihak_pertama,
                        formBuat.data.pihak_pertama_nip
                    )
                ) {
                    setValidasiLangkahError(
                        'Pejabat "Mengetahui" tidak boleh orang yang sama dengan PIHAK PERTAMA.'
                    );
                    return;
                }
                if (
                    adalahPihakSama(
                        formBuat.data.mengetahui_nama,
                        formBuat.data.mengetahui_nip,
                        formBuat.data.pihak_kedua,
                        formBuat.data.pihak_kedua_nip
                    )
                ) {
                    setValidasiLangkahError(
                        'Pejabat "Mengetahui" tidak boleh orang yang sama dengan PIHAK KEDUA.'
                    );
                    return;
                }
            }
            setLangkahBast(3);
        }
    };

    // Buka Modal Unggah Arsip Bertanda Tangan
    const handleBukaModalArsip = (bast) => {
        setBastUntukArsip(bast);
        formArsip.setData({
            file_bast: null,
            catatan_arsip: '',
        });
        formArsip.clearErrors();
        setModalArsipBuka(true);
    };

    // Submit Arsip Bertanda Tangan
    const handleSubmitArsip = (e) => {
        e.preventDefault();
        if (!bastUntukArsip) return;

        formArsip.post(route('bast.arsipkan', bastUntukArsip.id_bast), {
            preserveScroll: true,
            forceFormData: true,
            onSuccess: () => {
                setModalArsipBuka(false);
                setBastUntukArsip(null);
            },
        });
    };

    // Kolom Tabel BAST
    const kolomTabel = [
        {
            judul: 'Nomor BAST',
            header: 'Nomor BAST',
            render: (row) => (
                <div className="cursor-pointer" onClick={() => setBastTerpilih(row)}>
                    <span className="font-bold text-ink-900 hover:text-brand-700">{row.nomor_bast}</span>
                    <p className="text-[11px] text-ink-500">{formatTanggal(row.tanggal_bast)}</p>
                </div>
            ),
        },
        {
            judul: 'Jenis & Para Pihak',
            header: 'Jenis & Para Pihak',
            render: (row) => (
                <div className="space-y-0.5">
                    <div>{getBadgeJenis(row.jenis_bast)}</div>
                    <p className="text-[11px] text-ink-700">
                        <span className="font-semibold">{row.pihak_pertama}</span> →{' '}
                        <span className="font-semibold">{row.pihak_kedua}</span>
                    </p>
                </div>
            ),
        },
        {
            judul: 'Referensi',
            header: 'Referensi',
            render: (row) => {
                if (row.penerimaan) {
                    return (
                        <div>
                            <span className="font-medium text-ink-800">Nota: {row.penerimaan.nomor_nota}</span>
                            <p className="text-[11px] text-ink-500">
                                {row.penerimaan.vendor?.nama_vendor || row.penerimaan.pemberi_barang || 'Tanpa Vendor'}
                            </p>
                        </div>
                    );
                }
                if (row.pengajuan) {
                    return (
                        <div>
                            <span className="font-medium text-ink-800">{row.pengajuan.nomor_pengajuan}</span>
                            <p className="text-[11px] text-ink-500">{row.pengajuan.pemohon?.unit?.nama_unit ?? 'FTI'}</p>
                        </div>
                    );
                }
                return <span className="text-[11px] text-ink-500">Tanpa Referensi (Manual)</span>;
            },
        },
        {
            judul: 'Status',
            header: 'Status',
            render: (row) =>
                row.status === 'selesai' ? (
                    <Badge nada="sukses">Selesai (Arsip)</Badge>
                ) : (
                    <Badge nada="peringatan">Draf</Badge>
                ),
        },
        {
            judul: 'Aksi',
            header: 'Aksi',
            render: (row) => (
                <div className="flex flex-wrap items-center gap-1.5">
                    <button
                        type="button"
                        onClick={() => setBastTerpilih(row)}
                        className={`rounded px-2 py-1 text-xs font-semibold transition-colors ${
                            bastTerpilih?.id_bast === row.id_bast
                                ? 'bg-brand-100 text-brand-800'
                                : 'bg-surface text-ink-600 hover:bg-surface-elevated'
                        }`}
                    >
                        Pratinjau
                    </button>
                    {row.status === 'draft' && (
                        <>
                            <button
                                type="button"
                                onClick={() => handleBukaModalEdit(row)}
                                className="rounded bg-surface px-2 py-1 text-xs font-semibold text-ink-700 hover:bg-surface-elevated border border-line"
                            >
                                Edit
                            </button>
                            <a
                                href={route('bast.pdf', row.id_bast) + '?mode=unduh'}
                                target="_blank"
                                rel="noreferrer"
                                className="rounded bg-surface px-2 py-1 text-xs font-semibold text-brand-700 hover:bg-brand-50 border border-line"
                            >
                                PDF
                            </a>
                            <button
                                type="button"
                                onClick={() => handleBukaModalArsip(row)}
                                className="rounded bg-amber-500 px-2 py-1 text-xs font-semibold text-white hover:bg-amber-600"
                            >
                                Unggah Arsip
                            </button>
                            <button
                                type="button"
                                onClick={() => setBastUntukHapus(row)}
                                className="rounded bg-rose-50 px-2 py-1 text-xs font-semibold text-rose-700 hover:bg-rose-100 border border-rose-200"
                            >
                                Hapus
                            </button>
                        </>
                    )}
                </div>
            ),
        },
    ];

    const renderBlokPihakForm = (nomorPihak) => {
        const isPertama = nomorPihak === 1;
        const prefix = isPertama ? 'pihak_pertama' : 'pihak_kedua';
        const lawanPrefix = isPertama ? 'pihak_kedua' : 'pihak_pertama';
        const labelLawan = isPertama ? 'Pihak Kedua' : 'Pihak Pertama';
        const namaLawan = formBuat.data[lawanPrefix];
        const nipLawan = formBuat.data[`${lawanPrefix}_nip`];
        const wadekSamaLawan = adalahPihakSama(wadek2?.nama, wadek2?.nip, namaLawan, nipLawan);
        const dekanSamaLawan = adalahPihakSama(dekan?.nama, dekan?.nip, namaLawan, nipLawan);
        const judul = isPertama
            ? 'PIHAK PERTAMA (Yang Menyerahkan)'
            : 'PIHAK KEDUA (Yang Menerima)';

        return (
            <div className="rounded-lg border border-line bg-white p-3.5 space-y-2.5">
                <div className="flex flex-wrap items-center justify-between gap-1.5 border-b border-line pb-2">
                    <span className="font-bold text-ink-900 text-[11px]">{judul}</span>
                    <div className="flex flex-wrap items-center gap-1">
                        <button
                            type="button"
                            disabled={wadekSamaLawan}
                            title={wadekSamaLawan ? `Sudah dipilih sebagai ${labelLawan}` : 'Isi dengan Wakil Dekan II'}
                            onClick={() => isiPihakDariObjek(nomorPihak, wadek2)}
                            className={`rounded px-2 py-0.5 text-[10px] font-semibold border ${
                                wadekSamaLawan
                                    ? 'cursor-not-allowed bg-ink-100 text-ink-400 border-line opacity-60'
                                    : 'bg-brand-50 text-brand-700 hover:bg-brand-100 border-brand-200'
                            }`}
                        >
                            Isi Wadek II
                        </button>
                        <button
                            type="button"
                            disabled={dekanSamaLawan}
                            title={dekanSamaLawan ? `Sudah dipilih sebagai ${labelLawan}` : 'Isi dengan Dekan'}
                            onClick={() => isiPihakDariObjek(nomorPihak, dekan)}
                            className={`rounded px-2 py-0.5 text-[10px] font-semibold border ${
                                dekanSamaLawan
                                    ? 'cursor-not-allowed bg-ink-100 text-ink-400 border-line opacity-60'
                                    : 'bg-surface text-ink-700 hover:bg-surface-elevated border-line'
                            }`}
                        >
                            Isi Dekan
                        </button>
                        <button
                            type="button"
                            onClick={() =>
                                isiPihakDariObjek(nomorPihak, {
                                    nama: '',
                                    nip: '',
                                    jabatan: '',
                                    unit: '',
                                    selaku: '',
                                })
                            }
                            className="rounded bg-surface px-2 py-0.5 text-[10px] font-semibold text-ink-500 hover:text-ink-800 border border-line"
                        >
                            Ketik Manual
                        </button>
                    </div>
                </div>

                {/* Pilih cepat dari akun pegawai/kadep sistem */}
                <div>
                    <label className="text-[10px] text-ink-500 block mb-0.5">
                        Ambil Cepat dari Akun Sistem (opsional — atau ketik manual di bawah)
                    </label>
                    <SelectInput
                        value=""
                        onChange={(e) => {
                            const found = daftarPejabat.find(
                                (u) => String(u.id_pengguna) === String(e.target.value)
                            );
                            if (found) {
                                isiPihakDariObjek(nomorPihak, {
                                    nama: found.nama,
                                    nip: found.nip,
                                    jabatan: found.jabatan,
                                    unit: found.unit,
                                });
                            }
                        }}
                        className="w-full text-[11px] py-1"
                    >
                        <option value="">-- Pilih Pejabat / Ketua Departemen / Pegawai FTI --</option>
                        {daftarPejabat.map((u) => {
                            const sudahDipakaiLawan = adalahPihakSama(u.nama, u.nip, namaLawan, nipLawan);
                            return (
                                <option key={u.id_pengguna} value={u.id_pengguna} disabled={sudahDipakaiLawan}>
                                    {u.nama} — {u.jabatan} {u.nip ? `(NIP: ${u.nip})` : ''}
                                    {sudahDipakaiLawan ? ` [Sudah jadi ${labelLawan}]` : ''}
                                </option>
                            );
                        })}
                    </SelectInput>
                </div>

                <div className="grid grid-cols-1 sm:grid-cols-2 gap-2">
                    <Field
                        label="Nama Lengkap / Instansi *"
                        wajib
                        error={formBuat.errors[prefix]}
                    >
                        <TextInput
                            value={formBuat.data[prefix]}
                            onChange={(e) => formBuat.setData(prefix, e.target.value)}
                            placeholder="Nama lengkap / nama pihak..."
                            className="w-full text-xs py-1"
                        />
                    </Field>

                    <Field label="NIP / Identitas (opsional)" error={formBuat.errors[`${prefix}_nip`]}>
                        <TextInput
                            value={formBuat.data[`${prefix}_nip`]}
                            onChange={(e) => formBuat.setData(`${prefix}_nip`, e.target.value)}
                            placeholder="Kosongkan jika pihak eksternal tanpa NIP"
                            className="w-full text-xs py-1 font-mono"
                        />
                    </Field>

                    <Field label="Jabatan" error={formBuat.errors[`${prefix}_jabatan`]}>
                        <TextInput
                            value={formBuat.data[`${prefix}_jabatan`]}
                            onChange={(e) => formBuat.setData(`${prefix}_jabatan`, e.target.value)}
                            placeholder="Contoh: Wakil Dekan II / Ketua Dept. / Pemberi Hibah"
                            className="w-full text-xs py-1"
                        />
                    </Field>

                    <Field label="Unit Kerja / Instansi" error={formBuat.errors[`${prefix}_unit`]}>
                        <TextInput
                            value={formBuat.data[`${prefix}_unit`]}
                            onChange={(e) => formBuat.setData(`${prefix}_unit`, e.target.value)}
                            placeholder="Contoh: Fakultas Teknologi Informasi Universitas Andalas"
                            className="w-full text-xs py-1"
                        />
                    </Field>
                </div>

                <Field
                    label="Bertindak Untuk dan Atas Nama / Selaku"
                    error={formBuat.errors[`${prefix}_selaku`]}
                >
                    <TextInput
                        value={formBuat.data[`${prefix}_selaku`]}
                        onChange={(e) => formBuat.setData(`${prefix}_selaku`, e.target.value)}
                        placeholder="Contoh: Penanggung Jawab Barang Milik UNAND / Pemegang Barang Milik UNAND"
                        className="w-full text-xs py-1"
                    />
                </Field>
            </div>
        );
    };

    return (
        <AuthenticatedLayout>
            <Head title="Pembuatan dan Arsip BAST" />

            <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-6">
                <PageHeader
                    breadcrumb={['FTI', 'Arsip BAST']}
                    judul="Pembuatan dan arsip BAST"
                    deskripsi="Susun Berita Acara Serah Terima (BAST) fleksibel sesuai format resmi FTI Universitas Andalas untuk seluruh jenis transaksi."
                />

                <PrimaryButton
                    type="button"
                    onClick={() => handleBukaModalBuat('penerimaan')}
                    className="self-start sm:self-auto shrink-0"
                >
                    + Buat BAST
                </PrimaryButton>
            </div>

            {flash?.status && (
                <div className="mb-6">
                    <Alert nada="sukses">{flash.status}</Alert>
                </div>
            )}

            {flash?.error && (
                <div className="mb-6">
                    <Alert nada="bahaya">{flash.error}</Alert>
                </div>
            )}

            {/* StatGrid KPI */}
            <div className="mb-6">
                <StatGrid kolom={4}>
                    <StatCard
                        label="Total BAST"
                        nilai={statistik.total_bast ?? 0}
                        keterangan="Seluruh transaksi"
                        nada="netral"
                    />
                    <StatCard
                        label="Draf menunggu tanda tangan"
                        nilai={statistik.draf_menunggu ?? 0}
                        keterangan="Perlu arsip scan"
                        nada="peringatan"
                    />
                    <StatCard
                        label="Arsip final selesai"
                        nilai={statistik.arsip_selesai ?? 0}
                        keterangan="Ditandatangani & sah"
                        nada="sukses"
                    />
                    <StatCard
                        label="Rincian jenis BAST"
                        nilai={`${statistik.penerimaan ?? 0}P • ${statistik.hibah ?? 0}H • ${statistik.mutasi ?? 0}M • ${(statistik.pengembalian ?? 0) + (statistik.transfer_keluar ?? 0) + (statistik.penjualan ?? 0)}K`}
                        keterangan="Pengadaan • Hibah • Mutasi • Kembali/Lelang"
                        nada="info"
                    />
                </StatGrid>
            </div>

            {/* KARTU ATAS — Daftar Arsip Berita Acara */}
            <div className="mb-8 space-y-4">
                <Card>
                    <IsiKartu>
                        <div className="mb-4 space-y-3">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <h3 className="font-bold text-ink-900 text-sm">
                                    Daftar Arsip Berita Acara Serah Terima
                                </h3>
                                {(q || filterJenis !== 'semua' || filterStatus !== 'semua' || filterTahun !== 'semua') && (
                                    <button
                                        type="button"
                                        onClick={() => {
                                            setQ('');
                                            setFilterJenis('semua');
                                            setFilterStatus('semua');
                                            setFilterTahun('semua');
                                        }}
                                        className="text-xs font-medium text-brand-700 hover:underline"
                                    >
                                        Atur ulang filter
                                    </button>
                                )}
                            </div>

                            <div className="flex flex-col gap-2.5 lg:flex-row lg:items-center lg:justify-between">
                                <div className="w-full lg:max-w-xs">
                                    <SearchInput
                                        value={q}
                                        onChange={(e) => setQ(e.target.value)}
                                        placeholder="Cari nomor BAST, pihak, barang..."
                                        className="w-full text-xs"
                                    />
                                </div>

                                <div className="flex flex-wrap items-center gap-2">
                                    <SelectInput
                                        value={filterJenis}
                                        onChange={(e) => setFilterJenis(e.target.value)}
                                        className="w-full sm:w-48 text-xs"
                                    >
                                        <option value="semua">Semua jenis</option>
                                        <option value="penerimaan">Serah Terima Pengadaan</option>
                                        <option value="hibah">Barang Hibah</option>
                                        <option value="pengembalian">Pengembalian ke Fakultas</option>
                                        <option value="transfer_keluar">Transfer FTI ↔ Luar FTI</option>
                                        <option value="mutasi">Mutasi Internal</option>
                                        <option value="penjualan">Lelang / Penjualan</option>
                                        <option value="manual">BAST Kustom / Manual</option>
                                    </SelectInput>

                                    <SelectInput
                                        value={filterStatus}
                                        onChange={(e) => setFilterStatus(e.target.value)}
                                        className="w-full sm:w-44 text-xs"
                                    >
                                        <option value="semua">Semua status</option>
                                        <option value="draft">Draf (Menunggu tanda tangan)</option>
                                        <option value="selesai">Selesai (Diarsipkan)</option>
                                    </SelectInput>

                                    <SelectInput
                                        value={filterTahun}
                                        onChange={(e) => setFilterTahun(e.target.value)}
                                        className="w-full sm:w-32 text-xs"
                                    >
                                        <option value="semua">Semua tahun</option>
                                        <option value="2026">2026</option>
                                        <option value="2025">2025</option>
                                        <option value="2024">2024</option>
                                    </SelectInput>
                                </div>
                            </div>
                        </div>

                        <DataTable
                            kolom={kolomTabel}
                            baris={daftarBast?.data || []}
                            kunciBaris="id_bast"
                            kosong={
                                <EmptyState
                                    judul="Data tidak ditemukan"
                                    deskripsi="Tidak ada arsip berita acara yang sesuai dengan kriteria pencarian atau filter yang dipilih."
                                />
                            }
                        />

                        {daftarBast?.links && (
                            <div className="mt-4 border-t border-line pt-4">
                                <Pagination links={daftarBast.links} />
                            </div>
                        )}
                    </IsiKartu>
                </Card>
            </div>

            {/* KARTU BAWAH — Pratinjau Dokumen Resmi BAST */}
            <div className="space-y-4">
                <div>
                    <h3 className="text-base font-bold text-ink-900">
                        Pratinjau Dokumen Berita Acara
                    </h3>
                    <p className="text-xs text-ink-500">
                        Format surat resmi sesuai standar BAST Fakultas Teknologi Informasi Universitas Andalas.
                    </p>
                </div>

                {!bastTerpilih ? (
                    <Card>
                        <IsiKartu>
                            <EmptyState
                                judul="Pilih atau susun BAST"
                                deskripsi="Pilih salah satu baris BAST pada tabel di atas atau klik '+ Buat BAST' untuk menampilkan format surat resmi BAST di panel ini."
                            />
                        </IsiKartu>
                    </Card>
                ) : (
                    <Card className="overflow-hidden border border-brand-200 shadow-md">
                        {bastTerpilih.status === 'draft' && (
                            <div className="border-b border-amber-200 bg-amber-50 px-6 py-3 text-xs text-amber-900 flex items-center gap-2">
                                <span className="font-bold text-amber-700 shrink-0">⚠️ Status Draf:</span>
                                <span>
                                    Dokumen belum diarsipkan final. Unduh PDF resmi melalui kolom aksi pada tabel di atas, bubuhkan tanda tangan para pihak, lalu unggah scan arsip final.
                                </span>
                            </div>
                        )}

                        {bastTerpilih.status === 'selesai' && (
                            <div className="border-b border-emerald-200 bg-emerald-50 px-6 py-3 text-xs text-emerald-900 flex items-center justify-between">
                                <div className="flex items-center gap-2">
                                    <span className="font-bold text-emerald-700">✓ Dokumen Selesai:</span>
                                    <span>Berita acara telah ditandatangani dan diarsipkan secara sah.</span>
                                </div>
                                {bastTerpilih.dokumen && (
                                    <span className="text-[11px] text-emerald-700">
                                        Berkas: {bastTerpilih.dokumen.nama_file}
                                    </span>
                                )}
                            </div>
                        )}

                        {bastTerpilih.status === 'selesai' && bastTerpilih.dokumen ? (
                            (() => {
                                const scanUrl = route('dokumen.unduh', bastTerpilih.dokumen.id_dokumen);
                                const namaBerkas = (
                                    bastTerpilih.dokumen.nama_file ||
                                    bastTerpilih.dokumen.path_file ||
                                    ''
                                ).toLowerCase();
                                const isPdf = namaBerkas.endsWith('.pdf');
                                const isGambar = /\.(jpe?g|png|webp|gif)$/.test(namaBerkas);

                                return (
                                    <div className="bg-surface/40 p-4 md:p-6">
                                        {isPdf ? (
                                            modalBuatBuka || modalArsipBuka ? (
                                                <div className="flex h-[240px] items-center justify-center rounded border border-line bg-white text-xs text-ink-500">
                                                    Pratinjau PDF dijeda sementara modal terbuka.
                                                </div>
                                            ) : (
                                                <iframe
                                                    src={scanUrl}
                                                    title={`Pratinjau Scan BAST ${bastTerpilih.nomor_bast}`}
                                                    className="w-full h-[780px] rounded border border-line bg-white shadow-xs"
                                                />
                                            )
                                        ) : isGambar ? (
                                            <div className="flex justify-center">
                                                <img
                                                    src={scanUrl}
                                                    alt={`Scan BAST ${bastTerpilih.nomor_bast}`}
                                                    className="max-w-full max-h-[780px] rounded border border-line bg-white object-contain shadow-xs"
                                                />
                                            </div>
                                        ) : (
                                            <div className="rounded-lg border border-line bg-white p-8 text-center space-y-3">
                                                <p className="text-sm font-semibold text-ink-900">
                                                    Berkas Arsip BAST: {bastTerpilih.dokumen.nama_file}
                                                </p>
                                                <p className="text-xs text-ink-500">
                                                    Format berkas tidak dapat ditampilkan langsung di pratinjau. Klik tombol di bawah untuk membuka atau mengunduh berkas.
                                                </p>
                                                <a
                                                    href={scanUrl}
                                                    target="_blank"
                                                    rel="noreferrer"
                                                    className="inline-flex items-center rounded-md bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-emerald-700"
                                                >
                                                    Buka Scan Arsip
                                                </a>
                                            </div>
                                        )}
                                    </div>
                                );
                            })()
                        ) : (
                            /* Lembar Surat Resmi (Mode Draf) */
                            <div
                                style={{ fontFamily: "'Times New Roman', Times, serif" }}
                                className="bg-white p-8 md:p-10 text-black leading-snug text-[14px] space-y-3.5 max-w-4xl mx-auto shadow-inner my-4 rounded border border-line"
                            >
                            {/* KOP SURAT RESMI UNIVERSITAS ANDALAS / FTI (Garis tebal 2.5pt di atas, garis tipis 0.75pt di bawah) */}
                            <div className="border-b border-black pb-0">
                                <div className="border-b-[3px] border-black pb-2 mb-[2px] flex items-center gap-4">
                                    <div className="w-[74px] shrink-0 flex items-center justify-start">
                                        <img
                                            src="/images/logo-unand.png"
                                            alt="Logo Universitas Andalas"
                                            className="w-[70px] h-auto object-contain"
                                        />
                                    </div>
                                    <div className="flex-1 text-center leading-tight text-black">
                                        <p className="text-[14.5px] font-normal uppercase">
                                            KEMENTERIAN PENDIDIKAN TINGGI, SAINS, DAN TEKNOLOGI
                                        </p>
                                        <p className="text-[17px] font-bold uppercase mt-0.5">
                                            UNIVERSITAS ANDALAS
                                        </p>
                                        <p className="text-[16px] font-bold uppercase mt-0.5">
                                            FAKULTAS TEKNOLOGI INFORMASI
                                        </p>
                                        <p className="text-[12px] font-normal mt-0.5">
                                            Kampus Universitas Andalas, Limau Manis, Padang - 25163
                                        </p>
                                        <p className="text-[12px] font-normal">
                                            website: http://fti.unand.ac.id &nbsp; email: sekretariat@it.unand.ac.id
                                        </p>
                                    </div>
                                    <div className="hidden sm:block w-[74px] shrink-0" aria-hidden="true" />
                                </div>
                            </div>

                            {/* JUDUL & NOMOR */}
                            <div className="text-center space-y-0.5 pt-1">
                                <h3 className="text-[15px] font-bold uppercase">
                                    {(bastTerpilih.judul_bast || 'BERITA ACARA SERAH TERIMA (BAST)').replace(/\s*[—–]\s*/g, ' DAN ')}
                                </h3>
                                <p className="text-[14px]">
                                    Nomor: {bastTerpilih.nomor_bast}
                                </p>
                            </div>

                            {/* NARASI TANGGAL */}
                            <p className="text-justify leading-normal">
                                Pada hari ini <strong>{formatTanggalDokumen(bastTerpilih.tanggal_bast)}</strong>, kami yang bertanda tangan di bawah ini:
                            </p>

                            {/* PIHAK PERTAMA */}
                            <div className="space-y-0.5">
                                <div className="grid grid-cols-12 gap-1">
                                    <span className="col-span-3">Nama</span>
                                    <span className="col-span-1 text-center">:</span>
                                    <span className="col-span-8 font-bold">{bastTerpilih.pihak_pertama}</span>
                                </div>
                                {bastTerpilih.pihak_pertama_nip && (
                                    <div className="grid grid-cols-12 gap-1">
                                        <span className="col-span-3">NIP</span>
                                        <span className="col-span-1 text-center">:</span>
                                        <span className="col-span-8">{bastTerpilih.pihak_pertama_nip}</span>
                                    </div>
                                )}
                                {bastTerpilih.pihak_pertama_jabatan && (
                                    <div className="grid grid-cols-12 gap-1">
                                        <span className="col-span-3">Jabatan</span>
                                        <span className="col-span-1 text-center">:</span>
                                        <span className="col-span-8">{bastTerpilih.pihak_pertama_jabatan}</span>
                                    </div>
                                )}
                                {bastTerpilih.pihak_pertama_unit && (
                                    <div className="grid grid-cols-12 gap-1">
                                        <span className="col-span-3">Unit Kerja</span>
                                        <span className="col-span-1 text-center">:</span>
                                        <span className="col-span-8">{bastTerpilih.pihak_pertama_unit.replace(/\s*[—–]\s*/g, ', ')}</span>
                                    </div>
                                )}
                                <p className="pt-1 text-justify">
                                    Dalam hal ini bertindak untuk dan atas nama{' '}
                                    {bastTerpilih.pihak_pertama_selaku || 'Pihak yang Menyerahkan Barang Milik UNAND'} yang selanjutnya disebut <strong>PIHAK PERTAMA</strong>.
                                </p>
                            </div>

                            {/* PIHAK KEDUA */}
                            <div className="space-y-0.5">
                                <div className="grid grid-cols-12 gap-1">
                                    <span className="col-span-3">Nama</span>
                                    <span className="col-span-1 text-center">:</span>
                                    <span className="col-span-8 font-bold">{bastTerpilih.pihak_kedua}</span>
                                </div>
                                {bastTerpilih.pihak_kedua_nip && (
                                    <div className="grid grid-cols-12 gap-1">
                                        <span className="col-span-3">NIP</span>
                                        <span className="col-span-1 text-center">:</span>
                                        <span className="col-span-8">{bastTerpilih.pihak_kedua_nip}</span>
                                    </div>
                                )}
                                {bastTerpilih.pihak_kedua_jabatan && (
                                    <div className="grid grid-cols-12 gap-1">
                                        <span className="col-span-3">Jabatan</span>
                                        <span className="col-span-1 text-center">:</span>
                                        <span className="col-span-8">{bastTerpilih.pihak_kedua_jabatan}</span>
                                    </div>
                                )}
                                {bastTerpilih.pihak_kedua_unit && (
                                    <div className="grid grid-cols-12 gap-1">
                                        <span className="col-span-3">Unit Kerja</span>
                                        <span className="col-span-1 text-center">:</span>
                                        <span className="col-span-8">{bastTerpilih.pihak_kedua_unit.replace(/\s*[—–]\s*/g, ', ')}</span>
                                    </div>
                                )}
                                <p className="pt-1 text-justify">
                                    Dalam hal ini bertindak untuk dan atas nama{' '}
                                    {bastTerpilih.pihak_kedua_selaku || 'Pemegang/Pengguna Barang Milik UNAND'} yang selanjutnya disebut <strong>PIHAK KEDUA</strong>.
                                </p>
                            </div>

                            {/* DASAR HUKUM & KESEPAKATAN */}
                            <p className="text-justify leading-normal">
                                {bastTerpilih.dasar_hukum || DASAR_HUKUM_DEFAULT}
                            </p>

                            <p className="text-justify leading-normal">
                                <strong>PIHAK PERTAMA</strong> dan <strong>PIHAK KEDUA</strong> sepakat melakukan serah terima Barang Milik UNAND
                                {bastTerpilih.keterangan_ringkas ? `, ${bastTerpilih.keterangan_ringkas},` : ''} dengan ketentuan sebagai berikut:
                            </p>

                            <p className="text-justify leading-normal">
                                1. <strong>PIHAK PERTAMA</strong> menyerahkan Barang Milik UNAND kepada <strong>PIHAK KEDUA</strong> berupa:
                            </p>

                            {/* TABEL RINCIAN BARANG */}
                            <div className="overflow-x-auto">
                                <table className="w-full table-fixed border-collapse border border-black text-[12.5px]">
                                    <thead>
                                        <tr className="bg-gray-100 text-black">
                                            <th className="border border-black px-1.5 py-1 text-center w-[5%]">No.</th>
                                            <th className="border border-black px-1.5 py-1 text-center w-[15%]">Kode Aset</th>
                                            <th className="border border-black px-2 py-1 text-left w-[31%]">Nama Barang &amp; Merk/Type</th>
                                            <th className="border border-black px-1.5 py-1 text-center w-[8%]">Jml</th>
                                            <th className="border border-black px-1.5 py-1 text-center w-[7%]">Thn Buat</th>
                                            <th className="border border-black px-1.5 py-1 text-center w-[9%]">Thn Perolehan</th>
                                            <th className="border border-black px-1.5 py-1 text-right w-[15%]">Nilai (Rp)</th>
                                            <th className="border border-black px-1.5 py-1 text-center w-[10%]">Kondisi</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {(bastTerpilih.items || []).map((it, idx) => (
                                            <tr key={it.id_item_bast || idx}>
                                                <td className="border border-black px-1.5 py-1 text-center">{idx + 1}</td>
                                                <td className="border border-black px-1.5 py-1 text-center break-words text-[11.5px]">
                                                    <div>{it.kode_aset || '-'}</div>
                                                    {it.nomor_seri && (
                                                        <div className="text-[11px] text-gray-700">S/N: {it.nomor_seri}</div>
                                                    )}
                                                </td>
                                                <td className="border border-black px-2 py-1 break-words">
                                                    <strong>{it.nama_barang}</strong>
                                                    {it.spesifikasi && (
                                                        <p className="text-[11.5px] text-gray-800">{it.spesifikasi}</p>
                                                    )}
                                                    {it.keterangan && (
                                                        <p className="text-[11px] italic text-gray-700">Ket: {it.keterangan}</p>
                                                    )}
                                                </td>
                                                <td className="border border-black px-1.5 py-1 text-center">
                                                    {it.jumlah} {it.satuan || 'unit'}
                                                </td>
                                                <td className="border border-black px-1.5 py-1 text-center">
                                                    {it.tahun_pembuatan || it.aset?.tahun_perolehan || '-'}
                                                </td>
                                                <td className="border border-black px-1.5 py-1 text-center">
                                                    {it.tahun_perolehan || it.aset?.tahun_perolehan || '-'}
                                                </td>
                                                <td className="border border-black px-1.5 py-1 text-right">
                                                    {formatRupiah(it.nilai_perolehan ?? it.aset?.harga_perolehan)}
                                                </td>
                                                <td className="border border-black px-1.5 py-1 text-center capitalize">
                                                    {(it.kondisi || 'baik').replace('_', ' ')}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>

                            <p className="text-justify leading-normal">
                                2. <strong>PIHAK KEDUA</strong> telah menerima Barang Milik UNAND yang diserahkan oleh <strong>PIHAK PERTAMA</strong> sesuai rincian di atas setelah dilakukan pengecekan fisik.
                            </p>

                            {bastTerpilih.ketentuan &&
                                bastTerpilih.ketentuan
                                    .split(/\r?\n/)
                                    .map((line) => line.trim())
                                    .filter(Boolean)
                                    .map((line, idxKet) => (
                                        <p key={idxKet} className="text-justify leading-normal">
                                            {idxKet + 3}. {line}
                                        </p>
                                    ))}

                            <p className="text-justify leading-normal pt-1">
                                Demikian Berita Acara Serah Terima Barang Milik UNAND ini dibuat dan ditandatangani untuk dipergunakan sebagaimana mestinya.
                            </p>

                            {/* BLOK TANDA TANGAN */}
                            <div className="grid grid-cols-2 gap-8 text-center pt-4">
                                <div>
                                    <p className="font-bold">PIHAK PERTAMA</p>
                                    <p>
                                        {bastTerpilih.format_template === 'transfer_keluar' && bastTerpilih.pihak_pertama_jabatan
                                            ? `${bastTerpilih.pihak_pertama_jabatan},`
                                            : 'Yang Menyerahkan,'}
                                    </p>
                                    <div className="h-14"></div>
                                    <p className="font-bold">{bastTerpilih.pihak_pertama}</p>
                                    {bastTerpilih.pihak_pertama_nip && (
                                        <p>NIP. {bastTerpilih.pihak_pertama_nip}</p>
                                    )}
                                </div>

                                <div>
                                    <p className="font-bold">PIHAK KEDUA</p>
                                    <p>
                                        {bastTerpilih.format_template === 'transfer_keluar' && bastTerpilih.pihak_kedua_jabatan
                                            ? `${bastTerpilih.pihak_kedua_jabatan},`
                                            : 'Yang Menerima,'}
                                    </p>
                                    <div className="h-14"></div>
                                    <p className="font-bold">{bastTerpilih.pihak_kedua}</p>
                                    {bastTerpilih.pihak_kedua_nip && (
                                        <p>NIP. {bastTerpilih.pihak_kedua_nip}</p>
                                    )}
                                </div>
                            </div>

                            {bastTerpilih.tampilkan_mengetahui && (
                                <div className="text-center pt-4">
                                    <p>Mengetahui,</p>
                                    <p className="font-bold">
                                        {bastTerpilih.mengetahui_jabatan || 'Wakil Dekan II Fakultas Teknologi Informasi Universitas Andalas'}
                                    </p>
                                    <div className="h-14"></div>
                                    <p className="font-bold underline">
                                        {bastTerpilih.mengetahui_nama || wadek2.nama}
                                    </p>
                                    {(bastTerpilih.mengetahui_nip || wadek2.nip) && (
                                        <p>
                                            NIP. {bastTerpilih.mengetahui_nip || wadek2.nip}
                                        </p>
                                    )}
                                </div>
                            )}
                            </div>
                        )}
                    </Card>
                )}
            </div>

            {/* MODAL 1: + BUAT / EDIT BAST FLEKSIBEL */}
            <Modal
                show={modalBuatBuka}
                onClose={() => {
                    setModalBuatBuka(false);
                    setBastDiedit(null);
                }}
                maxWidth="5xl"
            >
                <form onSubmit={handleSubmitBuat} className="p-6">
                    <div className="border-b border-line pb-4 flex items-center justify-between">
                        <h3 className="text-lg font-bold text-ink-900">
                            {bastDiedit
                                ? `Edit Draf BAST — ${bastDiedit.nomor_bast}`
                                : 'Susun Berita Acara Serah Terima (BAST) Baru'}
                        </h3>
                        <button
                            type="button"
                            onClick={() => {
                                setModalBuatBuka(false);
                                setBastDiedit(null);
                                setValidasiLangkahError('');
                            }}
                            className="text-ink-400 hover:text-ink-700 text-lg"
                        >
                            ✕
                        </button>
                    </div>

                    {/* Stepper 3 Tahap */}
                    <div className="mt-4 grid grid-cols-3 gap-2 rounded-lg border border-line bg-surface/50 p-2">
                        {[
                            { nomor: 1, judul: 'Jenis & Sumber', sub: 'Pilih skenario & transaksi' },
                            { nomor: 2, judul: 'Dokumen & Para Pihak', sub: 'Nomor, tanggal, pihak 1 & 2' },
                            { nomor: 3, judul: 'Rincian Barang', sub: `${formBuat.data.items.length} baris aset` },
                        ].map((st) => {
                            const aktif = langkahBast === st.nomor;
                            const selesai = langkahBast > st.nomor;
                            return (
                                <button
                                    key={st.nomor}
                                    type="button"
                                    onClick={() => {
                                        setValidasiLangkahError('');
                                        setLangkahBast(st.nomor);
                                    }}
                                    className={`flex items-center gap-2.5 rounded-md px-3 py-2 text-left transition ${
                                        aktif
                                            ? 'bg-white shadow-xs ring-1 ring-brand-500'
                                            : 'hover:bg-white/70'
                                    }`}
                                >
                                    <span
                                        className={`flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-xs font-bold ${
                                            aktif
                                                ? 'bg-brand-600 text-white'
                                                : selesai
                                                    ? 'bg-emerald-100 text-emerald-700'
                                                    : 'bg-line/70 text-ink-600'
                                        }`}
                                    >
                                        {selesai ? '✓' : st.nomor}
                                    </span>
                                    <p className={`text-xs font-semibold truncate ${aktif ? 'text-brand-700' : 'text-ink-800'}`}>
                                        {st.judul}
                                    </p>
                                </button>
                            );
                        })}
                    </div>

                    {validasiLangkahError && (
                        <div className="mt-3">
                            <Alert nada="bahaya">{validasiLangkahError}</Alert>
                        </div>
                    )}

                    <div className="mt-4 space-y-5 max-h-[62vh] overflow-y-auto pr-1 text-xs">
                        {/* TAHAP 1: PILIH JENIS & SUMBER TRANSAKSI BAST */}
                        {langkahBast === 1 && (
                            <div className="space-y-5">
                                <div>
                                    <label className="text-xs font-semibold uppercase tracking-wider text-ink-700 block mb-2.5">
                                        Pilih Jenis / Skenario BAST (Preset Otomatis &amp; Dapat Diubah Bebas) *:
                                    </label>
                                    <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2.5">
                                        {[
                                            {
                                                id: 'penerimaan',
                                                label: 'Serah Terima Pengadaan',
                                                desc: 'Wadek II → Pemohon / Kadep',
                                                jumlah: (transaksiSiapBast.penerimaan || []).length,
                                            },
                                            {
                                                id: 'hibah',
                                                label: 'Barang Hibah Masuk',
                                                desc: 'Pemberi Hibah → Wadek II',
                                                jumlah: (transaksiSiapBast.hibah || []).length,
                                            },
                                            {
                                                id: 'pengembalian',
                                                label: 'Pengembalian ke Fakultas',
                                                desc: 'Kadep / Pemohon → Wadek II',
                                                jumlah: (transaksiSiapBast.pengembalian || []).length,
                                            },
                                            {
                                                id: 'transfer_keluar',
                                                label: 'Transfer FTI ↔ Luar FTI',
                                                desc: 'Dekan/Wadek II ↔ Unit Luar FTI',
                                                jumlah: (transaksiSiapBast.transfer_keluar || []).length,
                                            },
                                            {
                                                id: 'mutasi',
                                                label: 'Mutasi Internal',
                                                desc: 'Unit/Ruang Asal → Tujuan',
                                                jumlah: (transaksiSiapBast.mutasi || []).length,
                                            },
                                            {
                                                id: 'penjualan',
                                                label: 'Lelang Aset',
                                                desc: 'Wadek II → Pelaksana/Pemenang',
                                                jumlah: (transaksiSiapBast.penjualan || []).length,
                                            },
                                            {
                                                id: 'manual',
                                                label: 'BAST Kustom / Umum',
                                                desc: 'Semua kolom bebas ketik manual',
                                                jumlah: 0,
                                            },
                                        ].map((j) => (
                                            <div
                                                key={j.id}
                                                onClick={() => handleGantiJenisBuat(j.id)}
                                                className={`cursor-pointer rounded-lg border p-3 transition-all ${
                                                    jenisPilihan === j.id
                                                        ? 'border-brand-600 bg-brand-50/70 ring-1 ring-brand-500'
                                                        : 'border-line bg-white hover:bg-surface/60'
                                                }`}
                                            >
                                                <div className="flex items-start justify-between gap-2">
                                                    <p className="text-xs font-semibold text-ink-900">{j.label}</p>
                                                    {j.jumlah > 0 && (
                                                        <Badge nada="info">{j.jumlah} siap</Badge>
                                                    )}
                                                </div>
                                                <p className="text-[11px] text-ink-500 mt-1">{j.desc}</p>
                                            </div>
                                        ))}
                                    </div>
                                </div>

                                {!bastDiedit && jenisPilihan !== 'manual' && (
                                    <div className="rounded-lg border border-line bg-surface/30 p-4">
                                        <Field
                                            label="Ambil Data Otomatis dari Transaksi Referensi (Opsional — kosongkan jika ingin isi manual)"
                                            error={formBuat.errors.id_penerimaan || formBuat.errors.id_pengajuan}
                                        >
                                            <SelectInput
                                                value={transaksiPilihanId}
                                                onChange={(e) => handlePilihTransaksi(e.target.value)}
                                                className="w-full text-xs"
                                            >
                                                <option value="">-- Pilih Transaksi Siap BAST (atau kosongkan untuk isi manual) --</option>
                                                {(transaksiSiapBast[jenisPilihan] || []).map((t) => (
                                                    <option key={t.id_referensi} value={t.id_referensi}>
                                                        {t.label}
                                                    </option>
                                                ))}
                                            </SelectInput>
                                        </Field>
                                        {(transaksiSiapBast[jenisPilihan] || []).length === 0 && (
                                            <p className="mt-2 text-[11px] text-ink-500">
                                                Belum ada transaksi baru pada kategori ini yang belum ber-BAST. Anda tetap dapat melanjutkan untuk menyusun BAST secara manual.
                                            </p>
                                        )}
                                    </div>
                                )}
                            </div>
                        )}

                        {/* TAHAP 2: IDENTITAS DOKUMEN, PARA PIHAK, & DASAR HUKUM */}
                        {langkahBast === 2 && (
                            <div className="space-y-4">
                                {transaksiPilihanId && (
                                    <Alert nada="sukses">
                                        Data identitas para pihak dan rincian barang telah diisi otomatis dari transaksi referensi. Silakan periksa atau sesuaikan sebelum lanjut ke Tahap 3.
                                    </Alert>
                                )}

                                {/* Format Template, Nomor, Judul, Tanggal */}
                                <div className="rounded-lg border border-line bg-surface/30 p-4 space-y-3">
                                    <h4 className="font-bold text-ink-800 uppercase tracking-wide text-[11px]">
                                        Format Dokumen, Nomor Surat, &amp; Tanggal
                                    </h4>
                                    <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-3">
                                        <Field label="Format Template PDF" error={formBuat.errors.format_template}>
                                            <SelectInput
                                                value={formBuat.data.format_template}
                                                onChange={(e) => formBuat.setData('format_template', e.target.value)}
                                                className="w-full text-xs"
                                            >
                                                <option value="serah_terima">Format 1: BAST Serah Terima (Wadek II ↔ Pemohon)</option>
                                                <option value="transfer_keluar">Format 2: Transfer Keluar–Masuk (FTI ↔ Luar FTI)</option>
                                            </SelectInput>
                                        </Field>

                                        <Field
                                            label="Nomor Surat BAST (opsional)"
                                            error={formBuat.errors.nomor_bast}
                                        >
                                            <TextInput
                                                value={formBuat.data.nomor_bast}
                                                onChange={(e) => formBuat.setData('nomor_bast', e.target.value)}
                                                placeholder="Kosongkan = Otomatis"
                                                className="w-full text-xs font-mono"
                                            />
                                        </Field>

                                        <Field
                                            label="Tanggal BAST *"
                                            wajib
                                            error={formBuat.errors.tanggal_bast}
                                        >
                                            <TextInput
                                                type="date"
                                                value={formBuat.data.tanggal_bast}
                                                onChange={(e) => formBuat.setData('tanggal_bast', e.target.value)}
                                                className="w-full text-xs"
                                            />
                                        </Field>

                                        <Field label="Judul Dokumen BAST" error={formBuat.errors.judul_bast}>
                                            <TextInput
                                                value={formBuat.data.judul_bast}
                                                onChange={(e) => formBuat.setData('judul_bast', e.target.value)}
                                                placeholder="BERITA ACARA SERAH TERIMA (BAST)"
                                                className="w-full text-xs"
                                            />
                                        </Field>
                                    </div>
                                </div>

                                {/* Para Pihak Fleksibel + Tombol Tukar Pihak ⇄ */}
                                <div className="rounded-lg border border-line bg-surface/30 p-4 space-y-3">
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <h4 className="font-bold text-ink-800 uppercase tracking-wide text-[11px]">
                                            Identitas Para Pihak (Bisa Pilih Pejabat, Ketik Manual, atau Tukar Arah)
                                        </h4>
                                        <SecondaryButton
                                            type="button"
                                            onClick={tukarParaPihak}
                                            className="!py-1 !px-2.5 text-[11px]"
                                        >
                                            ⇄ Tukar Pihak Pertama &amp; Pihak Kedua
                                        </SecondaryButton>
                                    </div>

                                    <div className="grid grid-cols-1 lg:grid-cols-2 gap-3">
                                        {renderBlokPihakForm(1)}
                                        {renderBlokPihakForm(2)}
                                    </div>

                                    {/* Opsi Mengetahui Opsional */}
                                    <div className="pt-2 border-t border-line space-y-2">
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <label className="inline-flex items-center gap-2 cursor-pointer text-xs text-ink-700">
                                                <input
                                                    type="checkbox"
                                                    checked={Boolean(formBuat.data.tampilkan_mengetahui)}
                                                    onChange={(e) => {
                                                        const aktif = e.target.checked;
                                                        if (!aktif) {
                                                            formBuat.setData('tampilkan_mengetahui', false);
                                                            return;
                                                        }
                                                        const bentrokSaatIni =
                                                            adalahPihakSama(
                                                                formBuat.data.mengetahui_nama,
                                                                formBuat.data.mengetahui_nip,
                                                                formBuat.data.pihak_pertama,
                                                                formBuat.data.pihak_pertama_nip
                                                            ) ||
                                                            adalahPihakSama(
                                                                formBuat.data.mengetahui_nama,
                                                                formBuat.data.mengetahui_nip,
                                                                formBuat.data.pihak_kedua,
                                                                formBuat.data.pihak_kedua_nip
                                                            );
                                                        if (bentrokSaatIni) {
                                                            const dekanAman =
                                                                dekan?.nama &&
                                                                !adalahPihakSama(
                                                                    dekan.nama,
                                                                    dekan.nip,
                                                                    formBuat.data.pihak_pertama,
                                                                    formBuat.data.pihak_pertama_nip
                                                                ) &&
                                                                !adalahPihakSama(
                                                                    dekan.nama,
                                                                    dekan.nip,
                                                                    formBuat.data.pihak_kedua,
                                                                    formBuat.data.pihak_kedua_nip
                                                                );
                                                            formBuat.setData({
                                                                ...formBuat.data,
                                                                tampilkan_mengetahui: true,
                                                                mengetahui_nama: dekanAman ? dekan.nama : '',
                                                                mengetahui_nip: dekanAman ? (dekan.nip || '') : '',
                                                                mengetahui_jabatan: dekanAman
                                                                    ? (dekan.jabatan || 'Dekan Fakultas Teknologi Informasi Universitas Andalas')
                                                                    : '',
                                                            });
                                                            return;
                                                        }
                                                        formBuat.setData('tampilkan_mengetahui', true);
                                                    }}
                                                    className="rounded border-line text-brand-600"
                                                />
                                                <span>
                                                    Tambahkan blok tanda tangan <strong>"Mengetahui"</strong> di bawah (opsional — wajib berbeda dari Pihak 1 &amp; 2)
                                                </span>
                                            </label>

                                            {formBuat.data.tampilkan_mengetahui && (() => {
                                                const wadekBentrok =
                                                    adalahPihakSama(wadek2?.nama, wadek2?.nip, formBuat.data.pihak_pertama, formBuat.data.pihak_pertama_nip) ||
                                                    adalahPihakSama(wadek2?.nama, wadek2?.nip, formBuat.data.pihak_kedua, formBuat.data.pihak_kedua_nip);
                                                const dekanBentrok =
                                                    adalahPihakSama(dekan?.nama, dekan?.nip, formBuat.data.pihak_pertama, formBuat.data.pihak_pertama_nip) ||
                                                    adalahPihakSama(dekan?.nama, dekan?.nip, formBuat.data.pihak_kedua, formBuat.data.pihak_kedua_nip);
                                                return (
                                                    <div className="flex flex-wrap items-center gap-1">
                                                        <button
                                                            type="button"
                                                            disabled={wadekBentrok}
                                                            title={wadekBentrok ? 'Sudah menjadi Pihak Pertama/Kedua' : 'Isi Mengetahui dengan Wadek II'}
                                                            onClick={() =>
                                                                formBuat.setData({
                                                                    ...formBuat.data,
                                                                    mengetahui_nama: wadek2?.nama || '',
                                                                    mengetahui_nip: wadek2?.nip || '',
                                                                    mengetahui_jabatan:
                                                                        'Wakil Dekan II Fakultas Teknologi Informasi Universitas Andalas',
                                                                })
                                                            }
                                                            className={`rounded px-2 py-0.5 text-[10px] font-semibold border ${
                                                                wadekBentrok
                                                                    ? 'cursor-not-allowed bg-ink-100 text-ink-400 border-line opacity-60'
                                                                    : 'bg-brand-50 text-brand-700 hover:bg-brand-100 border-brand-200'
                                                            }`}
                                                        >
                                                            Isi Wadek II
                                                        </button>
                                                        <button
                                                            type="button"
                                                            disabled={dekanBentrok}
                                                            title={dekanBentrok ? 'Sudah menjadi Pihak Pertama/Kedua' : 'Isi Mengetahui dengan Dekan'}
                                                            onClick={() =>
                                                                formBuat.setData({
                                                                    ...formBuat.data,
                                                                    mengetahui_nama: dekan?.nama || '',
                                                                    mengetahui_nip: dekan?.nip || '',
                                                                    mengetahui_jabatan:
                                                                        dekan?.jabatan || 'Dekan Fakultas Teknologi Informasi Universitas Andalas',
                                                                })
                                                            }
                                                            className={`rounded px-2 py-0.5 text-[10px] font-semibold border ${
                                                                dekanBentrok
                                                                    ? 'cursor-not-allowed bg-ink-100 text-ink-400 border-line opacity-60'
                                                                    : 'bg-surface text-ink-700 hover:bg-surface-elevated border-line'
                                                            }`}
                                                        >
                                                            Isi Dekan
                                                        </button>
                                                    </div>
                                                );
                                            })()}
                                        </div>

                                        {formBuat.data.tampilkan_mengetahui && (
                                            <div className="grid grid-cols-1 sm:grid-cols-3 gap-2 pl-5">
                                                <Field
                                                    label="Nama Pejabat Mengetahui *"
                                                    wajib
                                                    error={formBuat.errors.mengetahui_nama}
                                                >
                                                    <TextInput
                                                        value={formBuat.data.mengetahui_nama}
                                                        onChange={(e) => formBuat.setData('mengetahui_nama', e.target.value)}
                                                        className="w-full text-xs py-1"
                                                    />
                                                </Field>
                                                <Field
                                                    label="NIP Mengetahui"
                                                    error={formBuat.errors.mengetahui_nip}
                                                >
                                                    <TextInput
                                                        value={formBuat.data.mengetahui_nip}
                                                        onChange={(e) => formBuat.setData('mengetahui_nip', e.target.value)}
                                                        className="w-full text-xs py-1 font-mono"
                                                    />
                                                </Field>
                                                <Field
                                                    label="Jabatan Mengetahui"
                                                    error={formBuat.errors.mengetahui_jabatan}
                                                >
                                                    <TextInput
                                                        value={formBuat.data.mengetahui_jabatan}
                                                        onChange={(e) => formBuat.setData('mengetahui_jabatan', e.target.value)}
                                                        className="w-full text-xs py-1"
                                                    />
                                                </Field>
                                            </div>
                                        )}
                                    </div>
                                </div>

                                {/* Dasar Hukum, Keterangan, & Ketentuan (Collapsible agar ringkas) */}
                                <details className="rounded-lg border border-line bg-surface/30 p-4">
                                    <summary className="cursor-pointer font-bold text-ink-800 uppercase tracking-wide text-[11px] select-none">
                                        Dasar Hukum, Keterangan, &amp; Ketentuan Tambahan (Opsional — klik untuk ubah)
                                    </summary>
                                    <div className="mt-3 space-y-3">
                                        <div className="grid grid-cols-1 md:grid-cols-2 gap-3">
                                            <Field label="Dasar Hukum" error={formBuat.errors.dasar_hukum}>
                                                <TextInput
                                                    value={formBuat.data.dasar_hukum}
                                                    onChange={(e) => formBuat.setData('dasar_hukum', e.target.value)}
                                                    className="w-full text-xs"
                                                />
                                            </Field>
                                            <Field label="Keterangan / Metode Perolehan / Catatan Singkat" error={formBuat.errors.keterangan}>
                                                <TextInput
                                                    value={formBuat.data.keterangan}
                                                    onChange={(e) => formBuat.setData('keterangan', e.target.value)}
                                                    placeholder="Opsional..."
                                                    className="w-full text-xs"
                                                />
                                            </Field>
                                        </div>
                                        <Field
                                            label="Poin Ketentuan Khusus (opsional — tulis 1 poin per baris)"
                                            error={formBuat.errors.ketentuan}
                                        >
                                            <textarea
                                                rows={3}
                                                value={formBuat.data.ketentuan}
                                                onChange={(e) => formBuat.setData('ketentuan', e.target.value)}
                                                placeholder="Kosongkan untuk ketentuan standar, atau ketik poin-poin ketentuan khusus (1 baris = 1 poin)..."
                                                className="w-full rounded-md border-line text-xs shadow-xs focus:border-brand-500 focus:ring-brand-500"
                                            />
                                        </Field>
                                    </div>
                                </details>
                            </div>
                        )}

                        {/* TAHAP 3: RINCIAN BARANG / BM UNAND & SIMPAN */}
                        {langkahBast === 3 && (
                            <div className="space-y-4">
                                <div className="rounded-lg border border-line bg-surface/40 px-4 py-3 flex flex-wrap items-center justify-between gap-2">
                                    <div className="space-y-0.5">
                                        <p className="text-xs font-semibold text-ink-900">
                                            {formBuat.data.judul_bast || 'BERITA ACARA SERAH TERIMA (BAST)'}
                                        </p>
                                        <p className="text-[11px] text-ink-600">
                                            {formBuat.data.pihak_pertama || '-'} → {formBuat.data.pihak_kedua || '-'} • Tanggal {formBuat.data.tanggal_bast || '-'}
                                        </p>
                                    </div>
                                    <Badge nada="info">{formBuat.data.items.length} baris barang</Badge>
                                </div>

                                <div>
                                    <div className="flex items-center justify-between mb-2">
                                        <label className="text-xs font-semibold uppercase tracking-wider text-ink-700">
                                            Rincian Barang / Aset ({formBuat.data.items.length} baris) *:
                                        </label>
                                        <SecondaryButton type="button" onClick={tambahBarisItemBast} className="!py-1 !px-2.5 text-xs">
                                            + Tambah Baris Barang
                                        </SecondaryButton>
                                    </div>

                                    {formBuat.errors.items && (
                                        <p className="text-xs text-rose-600 mb-2">{formBuat.errors.items}</p>
                                    )}

                                    <div className="space-y-3 pb-2">
                                {formBuat.data.items.map((it, idx) => (
                                    <div key={idx} className="rounded border border-line bg-white p-3 space-y-2.5 shadow-xs">
                                        <div className="flex items-center justify-between">
                                            <span className="font-bold text-ink-900">Baris #{idx + 1}</span>
                                            <div className="flex items-center gap-2">
                                                {it.kode_aset && <Badge nada="netral">{it.kode_aset}</Badge>}
                                                {formBuat.data.items.length > 1 && (
                                                    <button
                                                        type="button"
                                                        onClick={() => hapusBarisItemBast(idx)}
                                                        className="text-xs font-semibold text-bahaya-600 hover:underline"
                                                    >
                                                        Hapus
                                                    </button>
                                                )}
                                            </div>
                                        </div>

                                        <MasterAsetCombobox
                                            daftarAset={daftarAset.filter((a) =>
                                                !formBuat.data.items.some(
                                                    (other, otherIdx) =>
                                                        otherIdx !== idx &&
                                                        other.id_aset &&
                                                        String(other.id_aset) === String(a.id_aset)
                                                )
                                            )}
                                            selectedId={it.id_aset}
                                            rowIndex={idx}
                                            onSelect={(aset) => handlePilihMasterAset(idx, aset)}
                                            onClear={() => handleLepasMasterAset(idx)}
                                        />
                                        {(formBuat.errors[`items.${idx}.id_aset`] ||
                                            formBuat.errors[`items.${idx}.nama_barang`]) && (
                                            <p className="text-[11px] font-medium text-rose-600">
                                                {formBuat.errors[`items.${idx}.id_aset`] ||
                                                    formBuat.errors[`items.${idx}.nama_barang`]}
                                            </p>
                                        )}

                                        <div className="grid grid-cols-1 sm:grid-cols-12 gap-2">
                                            <div className="sm:col-span-4">
                                                <label className="text-[10px] text-ink-500 block">Jenis BM / Nama Barang *</label>
                                                <TextInput
                                                    value={it.nama_barang || ''}
                                                    onChange={(e) => {
                                                        const baru = [...formBuat.data.items];
                                                        baru[idx] = { ...baru[idx], nama_barang: e.target.value };
                                                        formBuat.setData('items', baru);
                                                    }}
                                                    placeholder="Contoh: Laptop / Meja Komputer..."
                                                    className="w-full text-xs py-1"
                                                />
                                            </div>
                                            <div className="sm:col-span-4">
                                                <label className="text-[10px] text-ink-500 block">Merk / Type / Spesifikasi</label>
                                                <TextInput
                                                    value={it.spesifikasi || ''}
                                                    onChange={(e) => {
                                                        const baru = [...formBuat.data.items];
                                                        baru[idx] = { ...baru[idx], spesifikasi: e.target.value };
                                                        formBuat.setData('items', baru);
                                                    }}
                                                    placeholder="Contoh: Macbook Air M5 13 16GB/512GB"
                                                    className="w-full text-xs py-1"
                                                />
                                            </div>
                                            <div className="sm:col-span-2">
                                                <label className="text-[10px] text-ink-500 block">Jumlah *</label>
                                                <TextInput
                                                    type="number"
                                                    min="1"
                                                    value={it.jumlah ?? 1}
                                                    onChange={(e) => {
                                                        const baru = [...formBuat.data.items];
                                                        baru[idx] = { ...baru[idx], jumlah: parseInt(e.target.value, 10) || 1 };
                                                        formBuat.setData('items', baru);
                                                    }}
                                                    className="w-full text-xs py-1 text-center"
                                                />
                                            </div>
                                            <div className="sm:col-span-2">
                                                <label className="text-[10px] text-ink-500 block">Kondisi *</label>
                                                <SelectInput
                                                    value={it.kondisi || 'baik'}
                                                    onChange={(e) => {
                                                        const baru = [...formBuat.data.items];
                                                        baru[idx] = { ...baru[idx], kondisi: e.target.value };
                                                        formBuat.setData('items', baru);
                                                    }}
                                                    className="w-full text-xs py-1"
                                                >
                                                    <option value="baik">Baik</option>
                                                    <option value="Baik dan Lengkap">Baik dan Lengkap</option>
                                                    <option value="kurang_baik">Kurang Baik</option>
                                                    <option value="rusak_berat">Rusak Berat</option>
                                                </SelectInput>
                                            </div>
                                        </div>

                                        <div className="grid grid-cols-2 sm:grid-cols-5 gap-2">
                                            <div>
                                                <label className="text-[10px] text-ink-500 block">Kode Barang / Aset</label>
                                                <TextInput
                                                    value={it.kode_aset || ''}
                                                    onChange={(e) => {
                                                        const baru = [...formBuat.data.items];
                                                        baru[idx] = { ...baru[idx], kode_aset: e.target.value };
                                                        formBuat.setData('items', baru);
                                                    }}
                                                    placeholder="FTI-2026-0001"
                                                    className="w-full text-xs py-1 font-mono"
                                                />
                                            </div>
                                            <div>
                                                <label className="text-[10px] text-ink-500 block">NUP / No. Seri</label>
                                                <TextInput
                                                    value={it.nomor_seri || ''}
                                                    onChange={(e) => {
                                                        const baru = [...formBuat.data.items];
                                                        baru[idx] = { ...baru[idx], nomor_seri: e.target.value };
                                                        formBuat.setData('items', baru);
                                                    }}
                                                    placeholder="NUP / S/N..."
                                                    className="w-full text-xs py-1"
                                                />
                                            </div>
                                            <div>
                                                <label className="text-[10px] text-ink-500 block">Tahun Pembuatan</label>
                                                <TextInput
                                                    value={it.tahun_pembuatan || ''}
                                                    onChange={(e) => {
                                                        const baru = [...formBuat.data.items];
                                                        baru[idx] = { ...baru[idx], tahun_pembuatan: e.target.value };
                                                        formBuat.setData('items', baru);
                                                    }}
                                                    placeholder="2026"
                                                    className="w-full text-xs py-1 text-center"
                                                />
                                            </div>
                                            <div>
                                                <label className="text-[10px] text-ink-500 block">Tahun / Tgl Perolehan</label>
                                                <TextInput
                                                    value={it.tahun_perolehan || ''}
                                                    onChange={(e) => {
                                                        const baru = [...formBuat.data.items];
                                                        baru[idx] = { ...baru[idx], tahun_perolehan: e.target.value };
                                                        formBuat.setData('items', baru);
                                                    }}
                                                    placeholder="2026 / 17-05-2022"
                                                    className="w-full text-xs py-1 text-center"
                                                />
                                            </div>
                                            <div>
                                                <label className="text-[10px] text-ink-500 block">Nilai Perolehan (Rp)</label>
                                                <TextInput
                                                    type="number"
                                                    min="0"
                                                    value={it.nilai_perolehan ?? ''}
                                                    onChange={(e) => {
                                                        const baru = [...formBuat.data.items];
                                                        baru[idx] = { ...baru[idx], nilai_perolehan: e.target.value };
                                                        formBuat.setData('items', baru);
                                                    }}
                                                    placeholder="Opsional"
                                                    className="w-full text-xs py-1 text-right font-mono"
                                                />
                                            </div>
                                        </div>
                                    </div>
                                ))}
                                    </div>
                                </div>
                            </div>
                        )}
                    </div>

                    <div className="mt-6 flex flex-wrap items-center justify-between gap-3 border-t border-line pt-4">
                        <div className="flex items-center gap-2">
                            <SecondaryButton
                                type="button"
                                onClick={() => {
                                    setModalBuatBuka(false);
                                    setBastDiedit(null);
                                    setValidasiLangkahError('');
                                }}
                                disabled={formBuat.processing}
                            >
                                Batal
                            </SecondaryButton>
                            {langkahBast > 1 && (
                                <SecondaryButton
                                    type="button"
                                    onClick={() => {
                                        setValidasiLangkahError('');
                                        setLangkahBast((prev) => Math.max(1, prev - 1));
                                    }}
                                    disabled={formBuat.processing}
                                >
                                    ← Sebelumnya
                                </SecondaryButton>
                            )}
                        </div>

                        <div className="flex items-center gap-2">
                            {langkahBast < 3 ? (
                                <PrimaryButton
                                    key="btn-lanjut-bast"
                                    type="button"
                                    onClick={(e) => {
                                        e.preventDefault();
                                        handleLanjutLangkahBast();
                                    }}
                                >
                                    {langkahBast === 1
                                        ? 'Lanjut: Dokumen & Para Pihak →'
                                        : 'Lanjut: Rincian Barang →'}
                                </PrimaryButton>
                            ) : (
                                <PrimaryButton
                                    key="btn-simpan-bast"
                                    type="submit"
                                    disabled={formBuat.processing || formBuat.data.items.length === 0}
                                >
                                    {formBuat.processing
                                        ? 'Menyimpan...'
                                        : bastDiedit
                                            ? 'Simpan Perubahan'
                                            : 'Simpan Draf BAST'}
                                </PrimaryButton>
                            )}
                        </div>
                    </div>
                </form>
            </Modal>

            {/* MODAL 2: UNGGAH ARSIP SCAN BAST BERTANDA TANGAN */}
            <Modal show={modalArsipBuka} onClose={() => setModalArsipBuka(false)} maxWidth="lg">
                {bastUntukArsip && (
                    <form onSubmit={handleSubmitArsip} className="p-6">
                        <div className="border-b border-line pb-4 flex items-center justify-between">
                            <div>
                                <Badge nada="sukses" className="mb-1">Pengarsipan Final</Badge>
                                <h3 className="text-base font-bold text-ink-900">
                                    Unggah Berkas Scan BAST Bertanda Tangan
                                </h3>
                                <p className="text-xs text-ink-500 font-mono mt-0.5">{bastUntukArsip.nomor_bast}</p>
                            </div>
                            <button
                                type="button"
                                onClick={() => setModalArsipBuka(false)}
                                className="text-ink-400 hover:text-ink-700 text-lg"
                            >
                                ✕
                            </button>
                        </div>

                        <div className="mt-4 space-y-4 text-xs">
                            <Alert nada="info">
                                Unggah berkas scan fisik BAST yang telah ditandatangani oleh PIHAK PERTAMA dan PIHAK KEDUA untuk diarsipkan secara permanen.
                            </Alert>

                            <Field
                                label="Pilih Berkas Scan BAST (PDF, JPG, PNG maks 10MB) *"
                                wajib
                                error={formArsip.errors.file_bast}
                            >
                                <input
                                    type="file"
                                    accept=".pdf,.jpg,.jpeg,.png"
                                    onChange={(e) => formArsip.setData('file_bast', e.target.files[0] || null)}
                                    className="w-full text-xs text-ink-600 file:mr-3 file:rounded file:border-0 file:bg-brand-50 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-brand-700 hover:file:bg-brand-100"
                                />
                            </Field>

                            <Field label="Catatan Arsip Tambahan (opsional)" error={formArsip.errors.catatan_arsip}>
                                <TextInput
                                    value={formArsip.data.catatan_arsip}
                                    onChange={(e) => formArsip.setData('catatan_arsip', e.target.value)}
                                    placeholder="Misal: Asli disimpan di Map Arsip BAST FTI 2026"
                                    className="w-full text-xs"
                                />
                            </Field>
                        </div>

                        <div className="mt-6 flex justify-end gap-3 border-t border-line pt-4">
                            <SecondaryButton
                                type="button"
                                onClick={() => setModalArsipBuka(false)}
                                disabled={formArsip.processing}
                            >
                                Batal
                            </SecondaryButton>
                            <PrimaryButton type="submit" disabled={formArsip.processing}>
                                {formArsip.processing ? 'Mengunggah...' : 'Simpan Arsip Final'}
                            </PrimaryButton>
                        </div>
                    </form>
                )}
            </Modal>
            {/* MODAL 3: KONFIRMASI HAPUS DRAF BAST */}
            <Modal
                show={Boolean(bastUntukHapus)}
                onClose={() => !sedangMenghapus && setBastUntukHapus(null)}
                maxWidth="md"
            >
                {bastUntukHapus && (
                    <div className="p-6">
                        <div className="border-b border-line pb-3 flex items-center justify-between">
                            <h3 className="text-base font-bold text-ink-900">
                                Hapus Draf BAST
                            </h3>
                            <button
                                type="button"
                                onClick={() => setBastUntukHapus(null)}
                                disabled={sedangMenghapus}
                                className="text-ink-400 hover:text-ink-700 text-lg"
                            >
                                ✕
                            </button>
                        </div>

                        <div className="mt-4 space-y-2 text-xs text-ink-700">
                            <p>
                                Apakah Anda yakin ingin menghapus draf BAST{' '}
                                <span className="font-mono font-bold text-ink-900">
                                    {bastUntukHapus.nomor_bast}
                                </span>
                                ?
                            </p>
                            <p className="text-ink-500">
                                Seluruh rincian barang pada draf ini akan dihapus permanen. Transaksi penerimaan/pengajuan terkait dapat dibuatkan draf BAST kembali kapan saja.
                            </p>
                        </div>

                        <div className="mt-6 flex justify-end gap-3 border-t border-line pt-4">
                            <SecondaryButton
                                type="button"
                                onClick={() => setBastUntukHapus(null)}
                                disabled={sedangMenghapus}
                            >
                                Batal
                            </SecondaryButton>
                            <button
                                type="button"
                                onClick={handleKonfirmasiHapus}
                                disabled={sedangMenghapus}
                                className="inline-flex items-center rounded-md bg-rose-600 px-4 py-2 text-xs font-semibold text-white shadow-xs hover:bg-rose-700 disabled:opacity-50"
                            >
                                {sedangMenghapus ? 'Menghapus...' : 'Ya, Hapus Draf'}
                            </button>
                        </div>
                    </div>
                )}
            </Modal>
        </AuthenticatedLayout>
    );
}
