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
import InfoList from '@/Components/ui/InfoList';
import PageHeader from '@/Components/ui/PageHeader';
import Pagination from '@/Components/ui/Pagination';
import SearchInput from '@/Components/ui/SearchInput';
import SelectInput from '@/Components/ui/SelectInput';
import StatCard, { StatGrid } from '@/Components/ui/StatCard';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';

function formatRupiah(angka) {
    if (angka === null || angka === undefined || isNaN(angka)) return 'Rp 0';
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: 0,
    }).format(angka);
}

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

const OPSI_TINDAK_LANJUT = [
    {
        kode: 'dihapus',
        judul: 'Dihapuskan',
        singkat: 'Status menjadi Dihapus',
        ket: 'Aset rusak berat / usang dikeluarkan dari inventaris aktif Fakultas.',
    },
    {
        kode: 'diperbaiki',
        judul: 'Diperbaiki Fakultas',
        singkat: 'Masuk antrean Perbaikan Fakultas',
        ket: 'Status menjadi Dalam Perbaikan dan otomatis masuk antrean modul Perbaikan Fakultas.',
    },
    {
        kode: 'disimpan_gudang',
        judul: 'Disimpan di Gudang',
        singkat: 'Status menjadi Disimpan di Gudang',
        ket: 'Aset ditarik dari Departemen untuk disimpan sebagai cadangan di Gudang Fakultas.',
    },
    {
        kode: 'dilelang',
        judul: 'Dilelang',
        singkat: 'Status menjadi Dilelang + Harga Lelang',
        ket: 'Status barang ditetapkan Dilelang dengan pencatatan Harga Lelang khusus aset ini.',
    },
];

function getLabelJalur(jalur) {
    switch (jalur) {
        case 'dihapus':
        case 'pemusnahan':
            return 'Dihapuskan';
        case 'diperbaiki':
            return 'Diperbaiki Fakultas';
        case 'disimpan_gudang':
            return 'Disimpan di Gudang';
        case 'dilelang':
        case 'penjualan_lelang':
        case 'penjualan':
            return 'Dilelang';
        case 'sharing_internal':
            return 'Sharing Internal UNAND';
        case 'hibah_luar':
        case 'hibah':
            return 'Hibah Pihak Luar';
        default:
            return jalur || 'Belum dipilih';
    }
}

function getBadgeJalur(jalur, jumlah = null) {
    const label = getLabelJalur(jalur);
    const teks = jumlah !== null ? `${label} (${jumlah})` : label;

    switch (jalur) {
        case 'dihapus':
        case 'pemusnahan':
            return <Badge nada="bahaya">{teks}</Badge>;
        case 'diperbaiki':
            return <Badge nada="info">{teks}</Badge>;
        case 'disimpan_gudang':
            return <Badge nada="sukses">{teks}</Badge>;
        case 'dilelang':
        case 'penjualan_lelang':
        case 'penjualan':
            return <Badge nada="peringatan">{teks}</Badge>;
        case 'sharing_internal':
            return <Badge nada="info">{teks}</Badge>;
        case 'hibah_luar':
        case 'hibah':
            return <Badge nada="sukses">{teks}</Badge>;
        default:
            return <Badge nada="netral">{teks}</Badge>;
    }
}

function ringkasJalurItems(items = []) {
    const counts = new Map();
    items.forEach((it) => {
        const key = it?.jalur_penghapusan || 'belum_dipilih';
        counts.set(key, (counts.get(key) || 0) + 1);
    });
    return Array.from(counts.entries()).map(([jalur, jumlah]) => ({ jalur, jumlah }));
}

export default function PenghapusanIndex({
    antreanPenghapusan = [],
    riwayatPenghapusan,
    daftarRuangan = [],
    statistik = {},
    filters = {},
}) {
    const { flash } = usePage().props;

    const [tabAktif, setTabAktif] = useState('antrean'); // 'antrean' | 'riwayat'
    const [q, setQ] = useState(filters.q || '');
    const isFirstRender = useRef(true);

    // Modal Eksekusi Tindak Lanjut Per Aset
    const [modalEksekusiBuka, setModalEksekusiBuka] = useState(false);
    const [pengajuanEksekusi, setPengajuanEksekusi] = useState(null);
    const [clientErrors, setClientErrors] = useState({});

    // Modal Detail Riwayat
    const [modalDetailBuka, setModalDetailBuka] = useState(false);
    const [detailPengajuan, setDetailPengajuan] = useState(null);

    // Form Eksekusi Inertia (Tindak Lanjut Per Aset + Field Umum PKB)
    const formEksekusi = useForm({
        items: [],
        tanggal_penghapusan: new Date().toISOString().slice(0, 10),
        catatan_tindak_lanjut: '',
        nomor_persetujuan_rektor: '',
        dokumen_sk: null,
    });

    // Debounced search tabel riwayat
    useEffect(() => {
        if (isFirstRender.current) {
            isFirstRender.current = false;
            return;
        }

        const timer = setTimeout(() => {
            router.get(
                route('penghapusan.index'),
                { q: q || undefined },
                {
                    preserveState: true,
                    preserveScroll: true,
                    replace: true,
                }
            );
        }, 350);

        return () => clearTimeout(timer);
    }, [q]);

    // Buka Modal Eksekusi
    const handleBukaModalEksekusi = (pengajuan) => {
        const itemsPengajuan = pengajuan.item_penghapusan || pengajuan.itemPenghapusan || [];
        setPengajuanEksekusi(pengajuan);
        setClientErrors({});
        formEksekusi.setData({
            items: itemsPengajuan.map((it) => ({
                id_item_penghapusan: it.id_item_penghapusan,
                jalur_penghapusan: 'dihapus',
                harga_lelang: '',
                id_ruangan_gudang: '',
            })),
            tanggal_penghapusan: new Date().toISOString().slice(0, 10),
            catatan_tindak_lanjut: '',
            nomor_persetujuan_rektor: '',
            dokumen_sk: null,
        });
        formEksekusi.clearErrors();
        setModalEksekusiBuka(true);
    };

    const handleUbahItemEksekusi = (index, field, value) => {
        const nextItems = formEksekusi.data.items.map((item, idx) => {
            if (idx !== index) return item;
            const updated = { ...item, [field]: value };
            if (field === 'jalur_penghapusan') {
                if (value !== 'dilelang') {
                    updated.harga_lelang = '';
                }
                if (value !== 'disimpan_gudang') {
                    updated.id_ruangan_gudang = '';
                }
            }
            return updated;
        });

        formEksekusi.setData('items', nextItems);

        const errorKey = `items.${index}.${field}`;
        if (clientErrors[errorKey] || (field === 'jalur_penghapusan' && clientErrors[`items.${index}.harga_lelang`])) {
            setClientErrors((prev) => {
                const next = { ...prev };
                delete next[errorKey];
                if (field === 'jalur_penghapusan') {
                    delete next[`items.${index}.harga_lelang`];
                    delete next[`items.${index}.id_ruangan_gudang`];
                }
                return next;
            });
        }
    };

    const handleTerapkanSemuaJalur = (jalurBaru) => {
        const nextItems = formEksekusi.data.items.map((item) => ({
            ...item,
            jalur_penghapusan: jalurBaru,
            harga_lelang: jalurBaru === 'dilelang' ? item.harga_lelang : '',
            id_ruangan_gudang: jalurBaru === 'disimpan_gudang' ? item.id_ruangan_gudang : '',
        }));
        formEksekusi.setData('items', nextItems);
        setClientErrors({});
    };

    const getFieldError = (key) => clientErrors[key] || formEksekusi.errors[key];

    // Submit eksekusi penghapusan dengan validasi frontend & backend
    const handleSubmitEksekusi = (e) => {
        e.preventDefault();
        if (!pengajuanEksekusi) return;

        const nextClientErrors = {};
        if (!formEksekusi.data.tanggal_penghapusan) {
            nextClientErrors.tanggal_penghapusan = 'Tanggal efektif tindak lanjut wajib diisi.';
        }

        formEksekusi.data.items.forEach((item, idx) => {
            if (!item.jalur_penghapusan) {
                nextClientErrors[`items.${idx}.jalur_penghapusan`] = 'Tindak lanjut untuk aset ini wajib dipilih.';
            }
            if (item.jalur_penghapusan === 'dilelang') {
                const rawHarga = String(item.harga_lelang ?? '').trim();
                if (rawHarga === '') {
                    nextClientErrors[`items.${idx}.harga_lelang`] = 'Harga lelang wajib diisi untuk aset yang dilelang.';
                } else if (Number.isNaN(Number(rawHarga)) || Number(rawHarga) < 0) {
                    nextClientErrors[`items.${idx}.harga_lelang`] = 'Harga lelang harus berupa angka nominal minimal Rp 0.';
                }
            }
        });

        if (Object.keys(nextClientErrors).length > 0) {
            setClientErrors(nextClientErrors);
            return;
        }

        setClientErrors({});
        formEksekusi.post(route('penghapusan.proses', pengajuanEksekusi.id_pengajuan), {
            preserveScroll: true,
            forceFormData: true,
            onSuccess: () => {
                setModalEksekusiBuka(false);
                setPengajuanEksekusi(null);
            },
        });
    };

    // Buka modal detail riwayat
    const handleBukaDetail = (pengajuan) => {
        setDetailPengajuan(pengajuan);
        setModalDetailBuka(true);
    };

    // Kolom tabel riwayat
    const kolomRiwayat = [
        {
            judul: 'Pengajuan',
            header: 'Pengajuan',
            render: (row) => (
                <div>
                    <span className="font-semibold text-ink-900">{row.nomor_pengajuan}</span>
                    <p className="text-xs text-ink-500">{formatTanggal(row.tanggal_pengajuan)}</p>
                </div>
            ),
        },
        {
            judul: 'Pemohon / Unit',
            header: 'Pemohon / Unit',
            render: (row) => (
                <div>
                    <p className="font-medium text-ink-800">{row.pemohon?.nama_lengkap ?? '-'}</p>
                    <p className="text-xs text-ink-500">{row.pemohon?.unit?.nama_unit ?? 'FTI'}</p>
                </div>
            ),
        },
        {
            judul: 'Aset Ditindaklanjuti',
            header: 'Aset Ditindaklanjuti',
            render: (row) => {
                const items = row.item_penghapusan || row.itemPenghapusan || [];
                return (
                    <div className="space-y-1">
                        <span className="font-semibold text-ink-900">
                            {items.length} unit aset
                        </span>
                        <div className="text-xs text-ink-600 line-clamp-1">
                            {items.map((it) => it.aset?.nama_barang).filter(Boolean).join(', ')}
                        </div>
                    </div>
                );
            },
        },
        {
            judul: 'Tindak Lanjut',
            header: 'Tindak Lanjut',
            render: (row) => {
                const items = row.item_penghapusan || row.itemPenghapusan || [];
                const ringkasan = ringkasJalurItems(items);
                if (ringkasan.length === 0) {
                    return getBadgeJalur(null);
                }
                if (ringkasan.length === 1) {
                    return getBadgeJalur(ringkasan[0].jalur);
                }
                return (
                    <div className="flex flex-wrap gap-1">
                        {ringkasan.map((entry) => (
                            <span key={entry.jalur}>
                                {getBadgeJalur(entry.jalur, entry.jumlah)}
                            </span>
                        ))}
                    </div>
                );
            },
        },
        {
            judul: 'Penerima / Nilai Lelang',
            header: 'Penerima / Nilai Lelang',
            render: (row) => {
                const items = row.item_penghapusan || row.itemPenghapusan || [];
                if (items.length === 0) return '-';

                const itemLelang = items.filter(
                    (it) => it.nilai_penjualan !== null && it.nilai_penjualan !== undefined
                );
                const totalLelang = itemLelang.reduce(
                    (acc, it) => acc + Number(it.nilai_penjualan || 0),
                    0
                );
                const daftarPenerima = Array.from(
                    new Set(items.map((it) => it.pihak_penerima).filter(Boolean))
                );

                if (itemLelang.length === 0 && daftarPenerima.length === 0) {
                    return '-';
                }

                return (
                    <div className="space-y-0.5">
                        {itemLelang.length > 0 && (
                            <div>
                                <span className="text-sm font-semibold text-emerald-700">
                                    {formatRupiah(totalLelang)}
                                </span>
                                {items.length > 1 && (
                                    <p className="text-[11px] text-ink-500">
                                        {itemLelang.length} aset dilelang
                                    </p>
                                )}
                            </div>
                        )}
                        {daftarPenerima.length > 0 && (
                            <p className="text-xs font-medium text-ink-800">
                                {daftarPenerima.join(', ')}
                            </p>
                        )}
                    </div>
                );
            },
        },
        {
            judul: 'Status BAST',
            header: 'Status BAST',
            render: (row) => {
                const bastList = row.berita_acara || row.beritaAcara || [];
                const adaBast = bastList.length > 0;
                return (
                    <div>
                        {adaBast ? (
                            <a
                                href={route('bast.index', { q: bastList[0].nomor_bast })}
                                className="inline-block hover:opacity-80"
                            >
                                <Badge nada="sukses">{bastList[0].nomor_bast}</Badge>
                            </a>
                        ) : (
                            <a
                                href={route('bast.index')}
                                className="text-xs text-ink-500 hover:text-brand-700 font-medium"
                            >
                                + Buat BAST
                            </a>
                        )}
                    </div>
                );
            },
        },
        {
            judul: 'Aksi',
            header: 'Aksi',
            className: 'text-right',
            render: (row) => (
                <div className="flex justify-end">
                    <SecondaryButton
                        type="button"
                        onClick={() => handleBukaDetail(row)}
                        className="text-xs"
                    >
                        Lihat detail
                    </SecondaryButton>
                </div>
            ),
        },
    ];

    return (
        <AuthenticatedLayout>
            <Head title="Pengembalian & Tindak Lanjut Aset Fakultas" />

            <PageHeader
                breadcrumb={['FTI', 'Pengembalian & tindak lanjut']}
                judul="Pengembalian aset & tindak lanjut Fakultas"
                deskripsi="Barang rusak parah atau tidak terpakai yang dikembalikan Departemen ke Fakultas ditentukan tindak lanjutnya: Dihapus, Diperbaiki, Disimpan di Gudang, atau Dilelang."
            />

            {/* Flash Status */}
            {flash?.status && (
                <div className="mb-6">
                    <Alert nada="sukses">{flash.status}</Alert>
                </div>
            )}

            {/* StatGrid KPI */}
            <div className="mb-6">
                <StatGrid kolom={4}>
                    <StatCard
                        label="Siap diproses"
                        nilai={statistik.siap_diproses ?? 0}
                        keterangan="Disetujui Pimpinan"
                        nada="peringatan"
                    />
                    <StatCard
                        label="Menunggu persetujuan"
                        nilai={statistik.menunggu_persetujuan ?? 0}
                        keterangan="Pemeriksaan / Kepala Kantor"
                        nada="info"
                    />
                    <StatCard
                        label="Penghapusan selesai"
                        nilai={statistik.penghapusan_selesai ?? 0}
                        keterangan="Tereksekusi tuntas"
                        nada="sukses"
                    />
                    <StatCard
                        label="Total aset dihapus"
                        nilai={statistik.total_aset_dihapus ?? 0}
                        keterangan="Unit aset fisik"
                        nada="netral"
                    />
                </StatGrid>
            </div>

            {/* Tab Navigasi Meja Kerja */}
            <div className="mb-6 flex border-b border-line">
                <button
                    type="button"
                    onClick={() => setTabAktif('antrean')}
                    className={`flex items-center gap-2 border-b-2 px-5 py-3 text-sm font-semibold transition-colors ${
                        tabAktif === 'antrean'
                            ? 'border-brand-600 text-brand-700'
                            : 'border-transparent text-ink-500 hover:text-ink-800'
                    }`}
                >
                    <span>Antrean siap eksekusi</span>
                    <Badge nada={antreanPenghapusan.length > 0 ? 'peringatan' : 'netral'}>
                        {antreanPenghapusan.length}
                    </Badge>
                </button>

                <button
                    type="button"
                    onClick={() => setTabAktif('riwayat')}
                    className={`flex items-center gap-2 border-b-2 px-5 py-3 text-sm font-semibold transition-colors ${
                        tabAktif === 'riwayat'
                            ? 'border-brand-600 text-brand-700'
                            : 'border-transparent text-ink-500 hover:text-ink-800'
                    }`}
                >
                    <span>Riwayat penghapusan selesai</span>
                    <Badge nada="netral">{riwayatPenghapusan?.total ?? 0}</Badge>
                </button>
            </div>

            {/* Konten Tab 1: Antrean Penghapusan Siap Diproses */}
            {tabAktif === 'antrean' && (
                <div className="space-y-6">
                    {antreanPenghapusan.length === 0 ? (
                        <Card>
                            <IsiKartu>
                                <EmptyState
                                    judul="Tidak ada penghapusan yang siap diproses"
                                    deskripsi="Saat ini belum ada pengajuan penghapusan aset dengan status 'Disetujui Pimpinan' yang menunggu eksekusi jalur penghapusan."
                                />
                            </IsiKartu>
                        </Card>
                    ) : (
                        <div className="space-y-4">
                            {antreanPenghapusan.map((pengajuan) => {
                                const items = pengajuan.item_penghapusan || pengajuan.itemPenghapusan || [];
                                return (
                                    <Card
                                        key={pengajuan.id_pengajuan}
                                        className="overflow-hidden border-brand-200 shadow-sm"
                                    >
                                        <div className="border-b border-line bg-surface/60 px-5 py-3">
                                            <div className="flex flex-wrap items-center justify-between gap-3">
                                                <div className="flex items-center gap-3">
                                                    <Badge nada="sukses">Disetujui Pimpinan</Badge>
                                                    <span className="font-bold text-ink-900">
                                                        {pengajuan.nomor_pengajuan}
                                                    </span>
                                                    <span className="text-xs text-ink-500">
                                                        Diajukan: {formatTanggal(pengajuan.tanggal_pengajuan)}
                                                    </span>
                                                </div>
                                                <PrimaryButton
                                                    type="button"
                                                    onClick={() => handleBukaModalEksekusi(pengajuan)}
                                                    className="text-xs"
                                                >
                                                    Tentukan tindak lanjut Fakultas →
                                                </PrimaryButton>
                                            </div>
                                        </div>

                                        <IsiKartu className="space-y-4">
                                            {/* Info Ringkas Pemohon & Alasan */}
                                            <div className="grid grid-cols-1 md:grid-cols-3 gap-4 text-xs">
                                                <div>
                                                    <span className="text-ink-500">Pemohon:</span>
                                                    <p className="font-semibold text-ink-800">
                                                        {pengajuan.pemohon?.nama_lengkap ?? '-'}
                                                    </p>
                                                    <p className="text-ink-500">
                                                        {pengajuan.pemohon?.unit?.nama_unit ?? 'Fakultas Teknologi Informasi'}
                                                    </p>
                                                </div>
                                                <div className="md:col-span-2">
                                                    <span className="text-ink-500">Keterangan / Alasan Usulan:</span>
                                                    <p className="text-ink-800 line-clamp-2">
                                                        {pengajuan.keterangan || '-'}
                                                    </p>
                                                </div>
                                            </div>

                                            {/* Rincian Aset yang Diusulkan */}
                                            <div className="rounded-lg border border-line bg-surface/30 p-3">
                                                <p className="text-xs font-semibold text-ink-700 mb-2">
                                                    Daftar Aset ({items.length} unit):
                                                </p>
                                                <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-2">
                                                    {items.map((it) => (
                                                        <div
                                                            key={it.id_item_penghapusan}
                                                            className="rounded border border-line bg-white p-2.5 text-xs shadow-xs"
                                                        >
                                                            <div className="flex items-start justify-between">
                                                                <div>
                                                                    <p className="font-bold text-ink-900">
                                                                        {it.aset?.nama_barang}
                                                                    </p>
                                                                    <p className="text-[11px] font-mono text-ink-500">
                                                                        {it.aset?.kode_aset}
                                                                    </p>
                                                                </div>
                                                                <Badge nada="peringatan" className="capitalize">
                                                                    {it.aset?.kondisi || 'rusak'}
                                                                </Badge>
                                                            </div>
                                                            <div className="mt-2 text-[11px] text-ink-600">
                                                                <p>Kategori: {it.aset?.kategori?.nama_kategori ?? '-'}</p>
                                                                <p>Perolehan: {formatRupiah(it.aset?.harga_perolehan)} ({it.aset?.tahun_perolehan ?? '-'})</p>
                                                            </div>
                                                        </div>
                                                    ))}
                                                </div>
                                            </div>

                                            {/* Lampiran Dokumen Pemohon */}
                                            {pengajuan.dokumen && pengajuan.dokumen.length > 0 && (
                                                <div className="flex flex-wrap items-center gap-2 pt-2 border-t border-line text-xs">
                                                    <span className="text-ink-500 font-medium">Dokumen Usulan:</span>
                                                    {pengajuan.dokumen.map((doc) => (
                                                        <a
                                                            key={doc.id_dokumen}
                                                            href={route('dokumen.unduh', doc.id_dokumen)}
                                                            className="inline-flex items-center gap-1 rounded bg-surface px-2.5 py-1 font-medium text-brand-700 hover:text-brand-900 hover:bg-brand-50 border border-line"
                                                            target="_blank"
                                                            rel="noreferrer"
                                                        >
                                                            <span className="text-ink-500">📎</span>
                                                            <span>{doc.nama_file}</span>
                                                        </a>
                                                    ))}
                                                </div>
                                            )}
                                        </IsiKartu>
                                    </Card>
                                );
                            })}
                        </div>
                    )}
                </div>
            )}

            {/* Konten Tab 2: Riwayat Penghapusan Selesai */}
            {tabAktif === 'riwayat' && (
                <div className="space-y-4">
                    <Card>
                        <IsiKartu>
                            <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-4">
                                <SearchInput
                                    value={q}
                                    onChange={(e) => setQ(e.target.value)}
                                    placeholder="Cari nomor pengajuan, nama barang, penerima..."
                                    className="w-full sm:w-80 text-sm"
                                />
                                <span className="text-xs text-ink-500">
                                    Total data: {riwayatPenghapusan?.total ?? 0}
                                </span>
                            </div>

                            <DataTable
                                kolom={kolomRiwayat}
                                baris={riwayatPenghapusan?.data || []}
                                kunciBaris="id_pengajuan"
                                kosong={
                                    <EmptyState
                                        judul="Belum ada riwayat penghapusan"
                                        deskripsi="Belum ada pengajuan penghapusan aset yang telah diselesaikan eksekusinya."
                                    />
                                }
                            />

                            {riwayatPenghapusan && riwayatPenghapusan.links && (
                                <div className="mt-4 border-t border-line pt-4">
                                    <Pagination links={riwayatPenghapusan.links} />
                                </div>
                            )}
                        </IsiKartu>
                    </Card>
                </div>
            )}

            {/* Modal Form Eksekusi Tindak Lanjut Per Aset */}
            <Modal
                show={modalEksekusiBuka}
                onClose={() => setModalEksekusiBuka(false)}
                maxWidth="2xl"
            >
                {pengajuanEksekusi && (() => {
                    const itemsAsli = pengajuanEksekusi.item_penghapusan || pengajuanEksekusi.itemPenghapusan || [];
                    const adaAsetDilelang = formEksekusi.data.items.some((it) => it.jalur_penghapusan === 'dilelang');
                    const ringkasanPilihan = ringkasJalurItems(formEksekusi.data.items);
                    const totalHargaLelangInput = formEksekusi.data.items.reduce(
                        (acc, it) => acc + (it.jalur_penghapusan === 'dilelang' && it.harga_lelang !== '' ? Number(it.harga_lelang || 0) : 0),
                        0
                    );

                    return (
                        <form onSubmit={handleSubmitEksekusi} className="p-6" noValidate>
                            <div className="border-b border-line pb-4">
                                <div className="flex items-start justify-between gap-3">
                                    <div>
                                        <Badge nada="sukses" className="mb-1">Eksekusi Tindak Lanjut</Badge>
                                        <h3 className="text-lg font-bold text-ink-900">
                                            Pemrosesan Penghapusan ({pengajuanEksekusi.nomor_pengajuan})
                                        </h3>
                                        <p className="text-xs text-ink-500">
                                            Pemohon: {pengajuanEksekusi.pemohon?.nama_lengkap} · {pengajuanEksekusi.pemohon?.unit?.nama_unit ?? 'FTI'} · {itemsAsli.length} unit aset
                                        </p>
                                    </div>
                                    <button
                                        type="button"
                                        onClick={() => setModalEksekusiBuka(false)}
                                        aria-label="Tutup modal pemrosesan penghapusan"
                                        className="rounded p-1 text-ink-500 hover:bg-surface hover:text-ink-800 focus:outline-none focus:ring-2 focus:ring-brand-500"
                                    >
                                        ✕
                                    </button>
                                </div>
                            </div>

                            <div className="mt-4 space-y-5 max-h-[72vh] overflow-y-auto pr-1">
                                {/* Bagian 1: Pilihan Tindak Lanjut Per Masing-Masing Aset */}
                                <div className="space-y-3">
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <div>
                                            <h4 className="text-xs font-bold uppercase tracking-wider text-ink-800">
                                                Tindak Lanjut Per Aset ({itemsAsli.length} unit) *
                                            </h4>
                                            <p className="text-[11px] text-ink-500">
                                                Pilih tindak lanjut untuk masing-masing aset di dalam pengajuan ini.
                                            </p>
                                        </div>

                                        {itemsAsli.length > 1 && (
                                            <div className="flex flex-wrap items-center gap-1.5 text-[11px]">
                                                <span className="text-ink-500 font-medium">Set semua:</span>
                                                {OPSI_TINDAK_LANJUT.map((opsi) => (
                                                    <button
                                                        key={opsi.kode}
                                                        type="button"
                                                        onClick={() => handleTerapkanSemuaJalur(opsi.kode)}
                                                        className="rounded border border-line bg-surface px-2 py-1 font-medium text-ink-700 hover:border-brand-400 hover:bg-brand-50 hover:text-brand-800 focus:outline-none focus:ring-2 focus:ring-brand-500"
                                                    >
                                                        {opsi.judul}
                                                    </button>
                                                ))}
                                            </div>
                                        )}
                                    </div>

                                    {getFieldError('items') && (
                                        <Alert nada="bahaya">{getFieldError('items')}</Alert>
                                    )}

                                    <div className="space-y-3">
                                        {itemsAsli.map((itemAsli, idx) => {
                                            const itemForm = formEksekusi.data.items[idx] || {
                                                id_item_penghapusan: itemAsli.id_item_penghapusan,
                                                jalur_penghapusan: 'dihapus',
                                                harga_lelang: '',
                                                id_ruangan_gudang: '',
                                            };
                                            const penempatanAsal = itemAsli.aset?.penempatan_aktif || itemAsli.aset?.penempatanAktif;
                                            const ruanganAsal = penempatanAsal?.ruangan;
                                            const namaRuanganAsal = ruanganAsal
                                                ? (ruanganAsal.gedung ? `${ruanganAsal.gedung.nama_gedung} - ${ruanganAsal.nama_ruangan}` : ruanganAsal.nama_ruangan)
                                                : null;

                                            return (
                                                <div
                                                    key={itemAsli.id_item_penghapusan}
                                                    className="rounded-lg border border-line bg-white p-3.5 shadow-xs space-y-3"
                                                >
                                                    {/* Header Identitas Aset */}
                                                    <div className="flex flex-wrap items-start justify-between gap-2 border-b border-line/70 pb-2.5">
                                                        <div>
                                                            <div className="flex flex-wrap items-center gap-2">
                                                                <span className="inline-flex h-5 w-5 items-center justify-center rounded-full bg-surface text-[11px] font-bold text-ink-700">
                                                                    {idx + 1}
                                                                </span>
                                                                <p className="text-sm font-bold text-ink-900">
                                                                    {itemAsli.aset?.nama_barang ?? `Aset #${itemAsli.id_aset}`}
                                                                </p>
                                                                <span className="font-mono text-[11px] text-ink-500">
                                                                    {itemAsli.aset?.kode_aset}
                                                                </span>
                                                            </div>
                                                            <p className="mt-1 text-[11px] text-ink-500">
                                                                {itemAsli.aset?.kategori?.nama_kategori ?? '-'} · Perolehan: {formatRupiah(itemAsli.aset?.harga_perolehan)} ({itemAsli.aset?.tahun_perolehan ?? '-'})
                                                                {namaRuanganAsal ? ` · Lokasi asal: ${namaRuanganAsal}` : ''}
                                                            </p>
                                                        </div>
                                                        <div className="flex items-center gap-1.5">
                                                            <Badge nada="peringatan" className="capitalize">
                                                                {(itemAsli.aset?.kondisi || 'rusak_berat').replace('_', ' ')}
                                                            </Badge>
                                                            {getBadgeJalur(itemForm.jalur_penghapusan)}
                                                        </div>
                                                    </div>

                                                    {/* Radio Opsi Tindak Lanjut Aset Ini */}
                                                    <fieldset>
                                                        <legend className="sr-only">
                                                            Pilih tindak lanjut untuk {itemAsli.aset?.nama_barang}
                                                        </legend>
                                                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                                            {OPSI_TINDAK_LANJUT.map((opsi) => {
                                                                const aktif = itemForm.jalur_penghapusan === opsi.kode;
                                                                const radioId = `item-${itemAsli.id_item_penghapusan}-jalur-${opsi.kode}`;
                                                                return (
                                                                    <label
                                                                        key={opsi.kode}
                                                                        htmlFor={radioId}
                                                                        className={`cursor-pointer rounded-md border px-3 py-2 text-xs transition-colors flex items-start gap-2.5 ${
                                                                            aktif
                                                                                ? 'border-brand-600 bg-brand-50/60 ring-1 ring-brand-500'
                                                                                : 'border-line bg-surface/30 hover:bg-surface'
                                                                        }`}
                                                                    >
                                                                        <input
                                                                            id={radioId}
                                                                            type="radio"
                                                                            name={`jalur_item_${itemAsli.id_item_penghapusan}`}
                                                                            value={opsi.kode}
                                                                            checked={aktif}
                                                                            onChange={() =>
                                                                                handleUbahItemEksekusi(idx, 'jalur_penghapusan', opsi.kode)
                                                                            }
                                                                            className="mt-0.5 text-brand-600 focus:ring-brand-500"
                                                                        />
                                                                        <span className="block">
                                                                            <span className="font-bold text-ink-900 block">
                                                                                {opsi.judul}
                                                                            </span>
                                                                            <span className="text-[11px] text-ink-600 block">
                                                                                {opsi.singkat}
                                                                            </span>
                                                                        </span>
                                                                    </label>
                                                                );
                                                            })}
                                                        </div>
                                                        {getFieldError(`items.${idx}.jalur_penghapusan`) && (
                                                            <p className="mt-1 text-xs text-bahaya-600">
                                                                {getFieldError(`items.${idx}.jalur_penghapusan`)}
                                                            </p>
                                                        )}
                                                    </fieldset>

                                                    {/* Input Khusus: Ruangan Gudang jika Disimpan di Gudang */}
                                                    {itemForm.jalur_penghapusan === 'disimpan_gudang' && (
                                                        <div className="rounded-md border border-brand-200 bg-brand-50/30 p-3">
                                                            <Field
                                                                label="Ruangan Gudang Fakultas (opsional)"
                                                                htmlFor={`item-${itemAsli.id_item_penghapusan}-gudang`}
                                                                error={getFieldError(`items.${idx}.id_ruangan_gudang`)}
                                                            >
                                                                <SelectInput
                                                                    id={`item-${itemAsli.id_item_penghapusan}-gudang`}
                                                                    value={itemForm.id_ruangan_gudang}
                                                                    onChange={(e) =>
                                                                        handleUbahItemEksekusi(idx, 'id_ruangan_gudang', e.target.value)
                                                                    }
                                                                    className="w-full text-xs"
                                                                >
                                                                    <option value="">-- Gudang Umum Fakultas --</option>
                                                                    {daftarRuangan.map((r) => (
                                                                        <option key={r.id_ruangan} value={r.id_ruangan}>
                                                                            {r.nomor_ruangan ? `${r.nomor_ruangan} - ` : ''}{r.nama_ruangan}
                                                                        </option>
                                                                    ))}
                                                                </SelectInput>
                                                            </Field>
                                                        </div>
                                                    )}

                                                    {/* Input Khusus: Harga Lelang WAJIB jika Dilelang */}
                                                    {itemForm.jalur_penghapusan === 'dilelang' && (
                                                        <div className="rounded-md border border-warn-300 bg-warn-50/40 p-3">
                                                            <Field
                                                                label={`Harga Lelang untuk ${itemAsli.aset?.nama_barang ?? 'aset ini'} (Rp) *`}
                                                                htmlFor={`item-${itemAsli.id_item_penghapusan}-harga-lelang`}
                                                                error={getFieldError(`items.${idx}.harga_lelang`)}
                                                            >
                                                                <TextInput
                                                                    id={`item-${itemAsli.id_item_penghapusan}-harga-lelang`}
                                                                    type="number"
                                                                    min="0"
                                                                    step="1000"
                                                                    required
                                                                    value={itemForm.harga_lelang}
                                                                    onChange={(e) =>
                                                                        handleUbahItemEksekusi(idx, 'harga_lelang', e.target.value)
                                                                    }
                                                                    placeholder="Contoh: 2500000"
                                                                    className="w-full text-sm font-mono"
                                                                />
                                                            </Field>
                                                        </div>
                                                    )}
                                                </div>
                                            );
                                        })}
                                    </div>
                                </div>

                                {adaAsetDilelang && (
                                    <Alert nada="info">
                                        Proses permohonan penaksiran dan pelaksanaan lelang dilakukan oleh Tim Rektorat (di luar sistem). Di dalam sistem, status aset yang dilelang ditetapkan menjadi <strong>Dilelang</strong> beserta nominal <strong>Harga Lelang</strong> masing-masing aset.
                                    </Alert>
                                )}

                                {/* Bagian 2: Field Umum Dokumen PKB (diisi satu kali) */}
                                <div className="rounded-lg border border-brand-200 bg-brand-50/30 p-4 space-y-4">
                                    <h4 className="text-xs font-bold text-brand-900 uppercase tracking-wide">
                                        Informasi Umum Dokumen {pengajuanEksekusi.nomor_pengajuan}
                                    </h4>

                                    <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                                        <Field
                                            label="Tanggal Efektif Tindak Lanjut *"
                                            htmlFor="tanggal_penghapusan"
                                            error={getFieldError('tanggal_penghapusan')}
                                        >
                                            <TextInput
                                                id="tanggal_penghapusan"
                                                type="date"
                                                required
                                                value={formEksekusi.data.tanggal_penghapusan}
                                                onChange={(e) => {
                                                    formEksekusi.setData('tanggal_penghapusan', e.target.value);
                                                    if (clientErrors.tanggal_penghapusan) {
                                                        setClientErrors((prev) => {
                                                            const next = { ...prev };
                                                            delete next.tanggal_penghapusan;
                                                            return next;
                                                        });
                                                    }
                                                }}
                                                className="w-full text-sm"
                                            />
                                        </Field>

                                        <Field
                                            label="Nomor Referensi Surat / SK (opsional)"
                                            htmlFor="nomor_persetujuan_rektor"
                                            error={getFieldError('nomor_persetujuan_rektor')}
                                        >
                                            <TextInput
                                                id="nomor_persetujuan_rektor"
                                                value={formEksekusi.data.nomor_persetujuan_rektor}
                                                onChange={(e) => formEksekusi.setData('nomor_persetujuan_rektor', e.target.value)}
                                                placeholder="Contoh: 142/UN16.15/TU/2026"
                                                className="w-full text-sm"
                                            />
                                        </Field>
                                    </div>

                                    <Field
                                        label="Catatan Tindak Lanjut / Kerusakan (opsional)"
                                        htmlFor="catatan_tindak_lanjut"
                                        error={getFieldError('catatan_tindak_lanjut')}
                                    >
                                        <textarea
                                            id="catatan_tindak_lanjut"
                                            rows={2}
                                            value={formEksekusi.data.catatan_tindak_lanjut}
                                            onChange={(e) => formEksekusi.setData('catatan_tindak_lanjut', e.target.value)}
                                            placeholder="Tuliskan keterangan tindak lanjut Fakultas untuk dokumen ini..."
                                            className="w-full rounded-md border-line text-xs shadow-xs focus:border-brand-500 focus:ring-brand-500"
                                        />
                                    </Field>

                                    <Field
                                        label="Unggah Dokumen Pendukung / Berita Acara (opsional)"
                                        htmlFor="dokumen_sk"
                                        error={getFieldError('dokumen_sk')}
                                    >
                                        <input
                                            id="dokumen_sk"
                                            type="file"
                                            accept=".pdf,.jpg,.jpeg,.png,.doc,.docx"
                                            onChange={(e) => formEksekusi.setData('dokumen_sk', e.target.files[0] || null)}
                                            className="w-full text-xs text-ink-600 file:mr-3 file:rounded file:border-0 file:bg-surface file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-brand-700 hover:file:bg-brand-50"
                                        />
                                    </Field>
                                </div>

                                {/* Bagian 3: Ringkasan Perubahan Status Aset */}
                                <Alert nada="info">
                                    <div className="text-xs space-y-1.5">
                                        <p className="font-bold">Ringkasan Perubahan Status Aset:</p>
                                        <p>
                                            Penempatan aktif di Departemen asal untuk seluruh <strong>{itemsAsli.length} aset</strong> akan ditutup otomatis karena barang dikembalikan ke Fakultas.
                                        </p>
                                        <div className="flex flex-wrap items-center gap-1.5 pt-0.5">
                                            {ringkasanPilihan.map((entry) => (
                                                <span key={entry.jalur}>
                                                    {getBadgeJalur(entry.jalur, entry.jumlah)}
                                                </span>
                                            ))}
                                            {adaAsetDilelang && totalHargaLelangInput > 0 && (
                                                <span className="text-[11px] font-semibold text-emerald-700">
                                                    Total Harga Lelang: {formatRupiah(totalHargaLelangInput)}
                                                </span>
                                            )}
                                        </div>
                                    </div>
                                </Alert>
                            </div>

                            <div className="mt-6 flex justify-end gap-3 border-t border-line pt-4">
                                <SecondaryButton
                                    type="button"
                                    onClick={() => setModalEksekusiBuka(false)}
                                    disabled={formEksekusi.processing}
                                >
                                    Batal
                                </SecondaryButton>
                                <PrimaryButton
                                    type="submit"
                                    disabled={formEksekusi.processing}
                                >
                                    {formEksekusi.processing ? 'Menyimpan...' : 'Konfirmasi & Eksekusi Tindak Lanjut'}
                                </PrimaryButton>
                            </div>
                        </form>
                    );
                })()}
            </Modal>

            {/* Modal Detail Riwayat Penghapusan */}
            <Modal
                show={modalDetailBuka}
                onClose={() => setModalDetailBuka(false)}
                maxWidth="2xl"
            >
                {detailPengajuan && (() => {
                    const itemsDetail = detailPengajuan.item_penghapusan || detailPengajuan.itemPenghapusan || [];
                    const ringkasanDetail = ringkasJalurItems(itemsDetail);
                    const itemDenganTanggal = itemsDetail.find((it) => it.tanggal_penghapusan);
                    const itemDenganCatatan = itemsDetail.find((it) => it.catatan_tim_penilai);
                    const itemsLelang = itemsDetail.filter(
                        (it) => it.nilai_penjualan !== null && it.nilai_penjualan !== undefined
                    );
                    const totalNilaiLelang = itemsLelang.reduce(
                        (acc, it) => acc + Number(it.nilai_penjualan || 0),
                        0
                    );

                    return (
                        <div className="p-6 space-y-5">
                            <div className="border-b border-line pb-4 flex items-center justify-between gap-3">
                                <div>
                                    <Badge nada="sukses" className="mb-1">Tindak Lanjut Selesai</Badge>
                                    <h3 className="text-lg font-bold text-ink-900">
                                        Detail Penghapusan ({detailPengajuan.nomor_pengajuan})
                                    </h3>
                                    <p className="text-xs text-ink-500">
                                        Diajukan: {formatTanggal(detailPengajuan.tanggal_pengajuan)}
                                    </p>
                                </div>
                                <button
                                    type="button"
                                    onClick={() => setModalDetailBuka(false)}
                                    aria-label="Tutup modal detail penghapusan"
                                    className="rounded p-1 text-ink-500 hover:bg-surface hover:text-ink-800 focus:outline-none focus:ring-2 focus:ring-brand-500"
                                >
                                    ✕
                                </button>
                            </div>

                            <div className="space-y-4 max-h-[70vh] overflow-y-auto pr-1 text-xs">
                                {/* Data Pemohon & Keterangan */}
                                <InfoList
                                    data={[
                                        {
                                            label: 'Pemohon',
                                            value: `${detailPengajuan.pemohon?.nama_lengkap ?? '-'} (${detailPengajuan.pemohon?.nip ?? '-'})`,
                                        },
                                        {
                                            label: 'Unit Pemohon',
                                            value: detailPengajuan.pemohon?.unit?.nama_unit ?? 'Fakultas Teknologi Informasi',
                                        },
                                        {
                                            label: 'Perihal & Alasan Usulan',
                                            value: detailPengajuan.keterangan || '-',
                                        },
                                    ]}
                                />

                                {/* Ringkasan Hasil Eksekusi */}
                                <div className="rounded-lg border border-line bg-surface/40 p-3.5 space-y-2.5">
                                    <p className="font-bold text-ink-900 uppercase tracking-wider text-[11px]">
                                        Hasil Eksekusi Tindak Lanjut:
                                    </p>
                                    <div className="grid grid-cols-1 md:grid-cols-2 gap-3">
                                        <div>
                                            <span className="text-ink-500">Ringkasan Tindak Lanjut:</span>
                                            <div className="mt-1 flex flex-wrap gap-1">
                                                {ringkasanDetail.length === 1
                                                    ? getBadgeJalur(ringkasanDetail[0].jalur)
                                                    : ringkasanDetail.map((entry) => (
                                                          <span key={entry.jalur}>
                                                              {getBadgeJalur(entry.jalur, entry.jumlah)}
                                                          </span>
                                                      ))}
                                            </div>
                                        </div>
                                        <div>
                                            <span className="text-ink-500">Tanggal Eksekusi:</span>
                                            <p className="font-semibold text-ink-800 mt-1">
                                                {formatTanggal(itemDenganTanggal?.tanggal_penghapusan)}
                                            </p>
                                        </div>
                                        {itemsLelang.length > 0 && (
                                            <div>
                                                <span className="text-ink-500">Total Harga Lelang ({itemsLelang.length} aset):</span>
                                                <p className="font-bold text-emerald-700 text-sm mt-1">
                                                    {formatRupiah(totalNilaiLelang)}
                                                </p>
                                            </div>
                                        )}
                                        {itemDenganCatatan?.catatan_tim_penilai && (
                                            <div className="md:col-span-2">
                                                <span className="text-ink-500">Catatan & Referensi Surat / SK:</span>
                                                <p className="whitespace-pre-line text-ink-700 mt-1 font-mono text-[11px] bg-white p-2 rounded border border-line">
                                                    {itemDenganCatatan.catatan_tim_penilai}
                                                </p>
                                            </div>
                                        )}
                                    </div>
                                </div>

                                {/* Daftar Aset & Tindak Lanjut Masing-Masing */}
                                <div>
                                    <p className="font-bold text-ink-900 mb-2">
                                        Rincian Tindak Lanjut Per Aset ({itemsDetail.length} unit):
                                    </p>
                                    <div className="space-y-2">
                                        {itemsDetail.map((it) => {
                                            const penempatanSekarang = it.aset?.penempatan_aktif || it.aset?.penempatanAktif;
                                            const ruanganSekarang = penempatanSekarang?.ruangan;
                                            const lokasiGudang = ruanganSekarang
                                                ? (ruanganSekarang.gedung
                                                    ? `${ruanganSekarang.gedung.nama_gedung} - ${ruanganSekarang.nama_ruangan}`
                                                    : ruanganSekarang.nama_ruangan)
                                                : null;

                                            return (
                                                <div
                                                    key={it.id_item_penghapusan}
                                                    className="rounded border border-line bg-white p-3 flex flex-col sm:flex-row sm:items-start sm:justify-between gap-2"
                                                >
                                                    <div className="space-y-0.5">
                                                        <div>
                                                            <span className="font-semibold text-ink-900">{it.aset?.nama_barang}</span>
                                                            <span className="font-mono text-ink-500 ml-2">({it.aset?.kode_aset})</span>
                                                        </div>
                                                        <p className="text-[11px] text-ink-500">
                                                            Kategori: {it.aset?.kategori?.nama_kategori ?? '-'} · Nilai Buku Awal: {formatRupiah(it.aset?.harga_perolehan)}
                                                        </p>
                                                        {it.jalur_penghapusan === 'diperbaiki' && (
                                                            <p className="text-[11px] text-info-600 font-medium">
                                                                Otomatis masuk antrean modul Perbaikan Fakultas
                                                            </p>
                                                        )}
                                                        {it.jalur_penghapusan === 'disimpan_gudang' && (
                                                            <p className="text-[11px] text-brand-700 font-medium">
                                                                Lokasi penyimpanan: {lokasiGudang || it.pihak_penerima || 'Gudang Aset Fakultas Teknologi Informasi'}
                                                            </p>
                                                        )}
                                                        {it.pihak_penerima && it.jalur_penghapusan !== 'disimpan_gudang' && (
                                                            <p className="text-[11px] text-ink-600">
                                                                Pihak Penerima: <span className="font-medium text-ink-800">{it.pihak_penerima}</span>
                                                            </p>
                                                        )}
                                                    </div>

                                                    <div className="flex flex-col sm:items-end gap-1 shrink-0">
                                                        {getBadgeJalur(it.jalur_penghapusan)}
                                                        {it.nilai_penjualan !== null && it.nilai_penjualan !== undefined && (
                                                            <span className="text-xs font-bold text-emerald-700">
                                                                Harga Lelang: {formatRupiah(it.nilai_penjualan)}
                                                            </span>
                                                        )}
                                                    </div>
                                                </div>
                                            );
                                        })}
                                    </div>
                                </div>

                                {/* Dokumen Lampiran */}
                                {detailPengajuan.dokumen && detailPengajuan.dokumen.length > 0 && (
                                    <div>
                                        <p className="font-bold text-ink-900 mb-2">Dokumen Berkas:</p>
                                        <div className="flex flex-wrap gap-2">
                                            {detailPengajuan.dokumen.map((doc) => (
                                                <a
                                                    key={doc.id_dokumen}
                                                    href={route('dokumen.unduh', doc.id_dokumen)}
                                                    className="inline-flex items-center gap-1.5 rounded border border-line bg-surface px-3 py-1.5 font-medium text-brand-700 hover:text-brand-900 hover:bg-brand-50"
                                                    target="_blank"
                                                    rel="noreferrer"
                                                >
                                                    <span>📎</span>
                                                    <span>{doc.nama_file}</span>
                                                </a>
                                            ))}
                                        </div>
                                    </div>
                                )}
                            </div>

                            <div className="flex justify-end border-t border-line pt-4">
                                <SecondaryButton
                                    type="button"
                                    onClick={() => setModalDetailBuka(false)}
                                >
                                    Tutup
                                </SecondaryButton>
                            </div>
                        </div>
                    );
                })()}
            </Modal>
        </AuthenticatedLayout>
    );
}
