import DangerButton from '@/Components/DangerButton';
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
import TabNav from '@/Components/ui/TabNav';
import Timeline from '@/Components/ui/Timeline';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, router, useForm } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';

function formatRupiah(angka) {
    if (!angka || angka === 0) return '-';
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: 0,
        maximumFractionDigits: 0,
    }).format(angka);
}

export default function PemeriksaanIndex({
    daftarPemeriksaan,
    detailAktif,
    pengajuanDiperbarui = null,
    tabAktif,
    modeKasiDisposisi = false,
    daftarVendor = [],
    grupVendorPengadaan = [],
    filters,
}) {
    const namaRuteDaftar = modeKasiDisposisi ? 'kasi-aset.disposisi' : 'pemeriksaan.index';
    const [q, setQ] = useState(filters.q || '');
    const [jenis, setJenis] = useState(filters.jenis || '');
    const [vendorFilter, setVendorFilter] = useState(filters.vendor || '');
    const [modalBuka, setModalBuka] = useState(false);
    const [targetPengajuan, setTargetPengajuan] = useState(null);
    const [prosesItemId, setProsesItemId] = useState(null);
    const [modalTerimaItem, setModalTerimaItem] = useState(null);
    const isFirstRender = useRef(true);

    const formTerimaItem = useForm({
        tanggal_diterima_kasi: new Date().toISOString().split('T')[0],
        ketepatan_pengiriman: 'tepat_waktu',
        kesesuaian_spesifikasi: 'sesuai',
        kelengkapan_dokumen: 'lengkap',
        skor_vendor: '5',
        catatan_penerimaan_kasi: '',
        nota_pembelian: null,
    });

    useEffect(() => {
        if (!targetPengajuan) return;
        const terbaru = daftarPemeriksaan?.data?.find(
            (p) => p.id_pengajuan === targetPengajuan.id_pengajuan
        );
        if (terbaru) {
            setTargetPengajuan(terbaru);
        } else if (
            pengajuanDiperbarui &&
            pengajuanDiperbarui.id_pengajuan === targetPengajuan.id_pengajuan
        ) {
            setTargetPengajuan(pengajuanDiperbarui);
        }
    }, [daftarPemeriksaan, pengajuanDiperbarui]);

    useEffect(() => {
        if (detailAktif) {
            bukaModalPemeriksaan(detailAktif);
        }
    }, [detailAktif]);

    const timelineItems = (targetPengajuan?.riwayat || []).map((r) => {
        const isSelesai = ['disetujui_pimpinan', 'selesai', 'disetujui_kadep'].includes(r.status_baru);

        return {
            ikon: isSelesai ? 'selesai' : 'jadwal',
            judul: `${r.pengguna_nama} (${r.pengguna_peran})`,
            detail: r.catatan,
            waktu: r.waktu,
        };
    });

    const formPemeriksaan = useForm({
        keputusan: 'teruskan',
        catatan: '',
    });
    const [sedangEksekusiLangsungId, setSedangEksekusiLangsungId] = useState(null);

    const eksekusiLangsung = (pengajuan = targetPengajuan) => {
        if (!pengajuan || sedangEksekusiLangsungId !== null) return;
        setSedangEksekusiLangsungId(pengajuan.id_pengajuan);
        router.post(
            route('kasi-aset.disposisi.eksekusi-langsung', pengajuan.id_pengajuan),
            {},
            {
                onFinish: () => setSedangEksekusiLangsungId(null),
            }
        );
    };

    const terapkanFilter = (pencarian, filterJenis, tab, filterVendor = vendorFilter) => {
        router.get(
            route(namaRuteDaftar),
            {
                q: pencarian,
                jenis: filterJenis,
                ...(modeKasiDisposisi && filterVendor ? { vendor: filterVendor } : {}),
                tab: tab,
            },
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            }
        );
    };

    // Live search dengan debounce ~350ms
    useEffect(() => {
        if (isFirstRender.current) {
            isFirstRender.current = false;
            return;
        }

        const timer = setTimeout(() => {
            terapkanFilter(q, jenis, tabAktif, vendorFilter);
        }, 350);

        return () => clearTimeout(timer);
    }, [q, jenis, vendorFilter]);

    const handleSearch = (e) => {
        e.preventDefault();
        terapkanFilter(q, jenis, tabAktif);
    };

    const handleGantiJenis = (e) => {
        const val = e.target.value;
        setJenis(val);
    };

    const handleGantiTab = (tabBaru) => {
        terapkanFilter(q, jenis, tabBaru);
    };

    const bukaModalPemeriksaan = (item) => {
        setTargetPengajuan(item);
        formPemeriksaan.reset();
        formPemeriksaan.clearErrors();
        formPemeriksaan.setData({
            keputusan: 'teruskan',
            catatan: '',
        });
        setModalBuka(true);
    };

    const tutupModal = () => {
        if (!formPemeriksaan.processing && !formTerimaItem.processing) {
            setModalBuka(false);
            setModalTerimaItem(null);
            setTargetPengajuan(null);
        }
    };

    const simpanKeputusan = (e) => {
        e.preventDefault();
        if (!targetPengajuan) return;

        const endpoint = modeKasiDisposisi
            ? route('kasi-aset.disposisi.proses', targetPengajuan.id_pengajuan)
            : route('pemeriksaan.proses', targetPengajuan.id_pengajuan);

        formPemeriksaan.post(endpoint, {
            preserveScroll: true,
            onSuccess: () => {
                setModalBuka(false);
                setTargetPengajuan(null);
            },
        });
    };

    const bukaModalTerimaItem = (item) => {
        setModalTerimaItem(item);
        formTerimaItem.clearErrors();
        formTerimaItem.setData({
            tanggal_diterima_kasi: new Date().toISOString().split('T')[0],
            ketepatan_pengiriman: 'tepat_waktu',
            kesesuaian_spesifikasi: 'sesuai',
            kelengkapan_dokumen: 'lengkap',
            skor_vendor: '5',
            catatan_penerimaan_kasi: '',
            nota_pembelian: null,
        });
    };

    const simpanPenerimaanItem = (e) => {
        e.preventDefault();
        if (!modalTerimaItem) return;
        formTerimaItem.post(route('kasi-aset.disposisi.item.terima', modalTerimaItem.id), {
            forceFormData: true,
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                setModalTerimaItem(null);
            },
        });
    };

    const teruskanItemOperator = (idItem) => {
        setProsesItemId(`teruskan-${idItem}`);
        router.post(
            route('kasi-aset.disposisi.item.teruskan', idItem),
            {},
            {
                preserveScroll: true,
                preserveState: true,
                onFinish: () => setProsesItemId(null),
            }
        );
    };

    const kolom = [
        {
            kunci: 'nomor_pengajuan',
            judul: 'Nomor & Tanggal',
            render: (b) => (
                <div className="whitespace-nowrap">
                    <p className="font-semibold text-ink-900">{b.nomor_pengajuan}</p>
                    <p className="text-[11px] text-ink-500">{b.tanggal_pengajuan}</p>
                </div>
            ),
        },
        {
            kunci: 'pemohon_nama',
            judul: 'Kepala Unit',
            render: (b) => (
                <div>
                    <p className="font-medium text-ink-900">{b.pemohon_nama}</p>
                    <p className="text-xs text-ink-500">{b.unit_nama}</p>
                </div>
            ),
        },
        {
            judul: 'Jenis',
            render: (b) => <Badge nada="netral">{b.jenis_label}</Badge>,
        },
        {
            kunci: 'keterangan_singkat',
            judul: 'Perihal',
            render: (b) => (
                <div className="max-w-[13rem]">
                    <p className="truncate text-ink-900">{b.keterangan_singkat}</p>
                    {b.jenis_pengajuan === 'pengadaan' && (
                        <div className="mt-1 flex flex-wrap gap-1">
                            {b.vendor_labels && b.vendor_labels.length > 0 ? (
                                b.vendor_labels.map((namaVendor) => (
                                    <span
                                        key={namaVendor}
                                        className="inline-flex items-center rounded bg-brand-50 px-1.5 py-0.5 text-[10px] font-medium text-brand-700"
                                    >
                                        {namaVendor}
                                    </span>
                                ))
                            ) : (
                                <span className="inline-flex items-center rounded bg-amber-50 px-1.5 py-0.5 text-[10px] font-medium text-amber-700">
                                    Vendor belum ditentukan
                                </span>
                            )}
                        </div>
                    )}
                </div>
            ),
        },
        {
            judul: 'Estimasi',
            render: (b) => (
                ['mutasi', 'penghapusan', 'pengembalian', 'perbaikan'].includes(b.jenis_pengajuan) ? (
                    <span className="text-xs text-ink-400">-</span>
                ) : (
                    <span className="font-medium text-ink-900 whitespace-nowrap">{formatRupiah(b.total_estimasi)}</span>
                )
            ),
        },
        {
            judul: 'Status',
            render: (b) => {
                if (modeKasiDisposisi && b.bisa_diperiksa && b.jenis_pengajuan === 'pengadaan') {
                    if (!b.semua_item_bervendor) {
                        return <Badge nada="peringatan">Belum Lengkap Vendor</Badge>;
                    }
                    if (b.jumlah_item_diteruskan_operator > 0 && b.jumlah_item_diteruskan_operator < b.total_item_aktif) {
                        return (
                            <Badge nada="info">
                                Sebagian Diteruskan ({b.jumlah_item_diteruskan_operator}/{b.total_item_aktif})
                            </Badge>
                        );
                    }
                    return <Badge nada="sukses">Siap Catat Penerimaan</Badge>;
                }
                return <Badge nada={b.status_nada}>{b.status_label}</Badge>;
            },
        },
        {
            judul: 'Aksi',
            className: 'text-center whitespace-nowrap',
            render: (b) => (
                <div className="flex flex-wrap items-center justify-center gap-2">
                    {!modeKasiDisposisi && b.bisa_dieksekusi && b.url_eksekusi && (
                        <a
                            href={b.url_eksekusi}
                            className="inline-flex h-8 items-center justify-center rounded-lg bg-brand-600 px-3 text-xs font-semibold text-white transition hover:bg-brand-700"
                        >
                            Eksekusi →
                        </a>
                    )}
                    {modeKasiDisposisi && b.bisa_diperiksa && b.jenis_pengajuan === 'pengadaan' ? (
                        <>
                            {!b.semua_item_bervendor ? (
                                <a
                                    href={route('kasi-aset.evaluasi-vendor')}
                                    className="inline-flex h-8 items-center justify-center rounded-lg bg-brand-600 px-3 text-xs font-semibold text-white transition hover:bg-brand-700"
                                >
                                    Pilih Vendor
                                </a>
                            ) : (
                                <button
                                    type="button"
                                    onClick={() => bukaModalPemeriksaan(b)}
                                    title="Catat penerimaan barang dan teruskan ke Operator per item"
                                    className="inline-flex h-8 items-center justify-center rounded-lg bg-brand-600 px-3 text-xs font-semibold text-white transition hover:bg-brand-700"
                                >
                                    Catat Penerimaan
                                </button>
                            )}
                            <button
                                type="button"
                                onClick={() => bukaModalPemeriksaan(b)}
                                className="inline-flex h-8 items-center justify-center rounded-lg border border-line bg-white px-3 text-xs font-semibold text-ink-700 transition hover:bg-surface"
                            >
                                Detail
                            </button>
                        </>
                    ) : modeKasiDisposisi && b.bisa_diperiksa ? (
                        <>
                            {b.url_eksekusi && (
                                b.jenis_pengajuan === 'perbaikan' ? (
                                    <button
                                        type="button"
                                        onClick={() => eksekusiLangsung(b)}
                                        disabled={sedangEksekusiLangsungId !== null}
                                        className="inline-flex h-8 items-center justify-center rounded-lg border border-brand-600 bg-white px-3 text-xs font-semibold text-brand-700 transition hover:bg-brand-50 disabled:opacity-50"
                                    >
                                        {sedangEksekusiLangsungId === b.id_pengajuan ? 'Memproses...' : 'Eksekusi Langsung'}
                                    </button>
                                ) : (
                                    <a
                                        href={b.url_eksekusi}
                                        className="inline-flex h-8 items-center justify-center rounded-lg border border-brand-600 bg-white px-3 text-xs font-semibold text-brand-700 transition hover:bg-brand-50"
                                    >
                                        Eksekusi Langsung
                                    </a>
                                )
                            )}
                            <button
                                type="button"
                                onClick={() => bukaModalPemeriksaan(b)}
                                disabled={sedangEksekusiLangsungId !== null}
                                className="inline-flex h-8 items-center justify-center rounded-lg bg-brand-600 px-3 text-xs font-semibold text-white transition hover:bg-brand-700 disabled:opacity-50"
                            >
                                Disposisi ke Operator
                            </button>
                        </>
                    ) : (
                        <button
                            type="button"
                            onClick={() => bukaModalPemeriksaan(b)}
                            className="inline-flex h-8 items-center justify-center rounded-lg border border-line bg-white px-3 text-xs font-semibold text-ink-700 transition hover:bg-surface"
                        >
                            Lihat detail
                        </button>
                    )}
                </div>
            ),
        },
    ];

    return (
        <AuthenticatedLayout>
            <Head title={modeKasiDisposisi ? 'Disposisi pengajuan — Kasi Aset' : 'Antrean eksekusi pengajuan'} />

            <PageHeader
                breadcrumb={['FTI', modeKasiDisposisi ? 'Disposisi pengajuan' : 'Antrean eksekusi']}
                judul={modeKasiDisposisi ? 'Disposisi Pengajuan ke Operator' : 'Antrean Eksekusi Pengajuan'}
                deskripsi={
                    modeKasiDisposisi
                        ? 'Kelompokkan pengadaan yang telah disetujui ke vendor pemasok, konfirmasi saat barang tiba untuk diteruskan ke Operator, atau disposisikan pengajuan perbaikan/mutasi/pengembalian.'
                        : 'Daftar pengajuan yang telah didisposisikan oleh Kasi Aset (dan barang pengadaan yang telah diterima Kasi Aset) untuk segera dieksekusi Operator.'
                }
            />

            <div className="space-y-4">
                {/* Tab Status */}
                <TabNav
                    tab={[
                        {
                            label: modeKasiDisposisi ? 'Menunggu disposisi' : 'Siap dieksekusi',
                            href: route(namaRuteDaftar, {
                                tab: 'antrean',
                                ...(q ? { q } : {}),
                                ...(jenis ? { jenis } : {}),
                            }),
                            aktif: tabAktif === 'antrean',
                        },
                        {
                            label: 'Semua pengajuan',
                            href: route(namaRuteDaftar, {
                                tab: 'semua',
                                ...(q ? { q } : {}),
                                ...(jenis ? { jenis } : {}),
                            }),
                            aktif: tabAktif === 'semua',
                        },
                    ]}
                />

                {/* Filter dan Pencarian */}
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <form onSubmit={handleSearch} className="w-full sm:max-w-xs">
                        <SearchInput
                            value={q}
                            onChange={(e) => setQ(e.target.value)}
                            placeholder="Cari nomor, pemohon, perihal..."
                        />
                    </form>

                    <div className="flex flex-wrap items-center gap-2">
                        <SelectInput
                            value={jenis}
                            onChange={handleGantiJenis}
                            className="text-xs"
                        >
                            <option value="">Semua jenis pengajuan</option>
                            <option value="pengadaan">Pengadaan</option>
                            <option value="perbaikan">Perbaikan</option>
                            <option value="mutasi">Mutasi</option>
                            <option value="pengembalian">Pengembalian Aset</option>
                        </SelectInput>

                        {modeKasiDisposisi && (
                            <SelectInput
                                value={vendorFilter}
                                onChange={(e) => setVendorFilter(e.target.value)}
                                className="text-xs"
                            >
                                <option value="">Semua vendor pengadaan</option>
                                <option value="belum">Belum ditentukan vendor</option>
                                {daftarVendor.map((v) => (
                                    <option key={v.id_vendor} value={v.id_vendor}>
                                        {v.nama_vendor}
                                    </option>
                                ))}
                            </SelectInput>
                        )}

                        {(q || jenis || vendorFilter) && (
                            <button
                                type="button"
                                onClick={() => {
                                    setQ('');
                                    setJenis('');
                                    setVendorFilter('');
                                    terapkanFilter('', '', tabAktif, '');
                                }}
                                className="text-xs font-semibold text-brand-600 hover:underline"
                            >
                                Reset filter
                            </button>
                        )}
                    </div>
                </div>

                {/* Tabel Pemeriksaan */}
                <Card>
                    <DataTable
                        kolom={kolom}
                        baris={daftarPemeriksaan.data}
                        kunciBaris="id_pengajuan"
                        kosong={
                            <EmptyState
                                judul={
                                    (q || jenis)
                                        ? 'Data tidak ditemukan'
                                        : tabAktif === 'antrean'
                                        ? 'Tidak ada pengajuan untuk diperiksa'
                                        : 'Belum ada pengajuan'
                                }
                                deskripsi={
                                    (q || jenis)
                                        ? 'Tidak ada pengajuan yang cocok dengan kata kunci atau filter yang dipilih.'
                                        : 'Seluruh antrean pengajuan telah selesai diperiksa.'
                                }
                            />
                        }
                    />
                    <Pagination
                        links={daftarPemeriksaan.links}
                        from={daftarPemeriksaan.from}
                        to={daftarPemeriksaan.to}
                        total={daftarPemeriksaan.total}
                    />
                </Card>
            </div>

            {/* Modal Pemeriksaan Berkas (Tanpa Modal Bertumpuk) */}
            <Modal show={modalBuka} onClose={tutupModal} maxWidth="2xl">
                {targetPengajuan && modalTerimaItem ? (
                    <form onSubmit={simpanPenerimaanItem} className="max-h-[85vh] overflow-y-auto p-6 space-y-4">
                        <div className="flex items-start justify-between gap-3 border-b border-line pb-3">
                            <div>
                                <button
                                    type="button"
                                    disabled={formTerimaItem.processing}
                                    onClick={() => setModalTerimaItem(null)}
                                    className="mb-1.5 inline-flex items-center text-xs font-semibold text-brand-600 hover:underline disabled:opacity-50"
                                >
                                    ← Kembali ke Rincian Barang
                                </button>
                                <h3 className="text-base font-bold text-ink-900">
                                    Catat Penerimaan Barang & Evaluasi Vendor
                                </h3>
                                <p className="mt-0.5 text-xs text-ink-600">
                                    {targetPengajuan.nomor_pengajuan} • Barang: <strong>{modalTerimaItem.nama_barang}</strong> ({modalTerimaItem.jumlah} unit) • Vendor:{' '}
                                    <strong>{modalTerimaItem.nama_vendor || '-'}</strong>
                                </p>
                            </div>
                        </div>

                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <Field
                                label="Tanggal Diterima"
                                wajib
                                error={formTerimaItem.errors.tanggal_diterima_kasi}
                            >
                                <TextInput
                                    type="date"
                                    value={formTerimaItem.data.tanggal_diterima_kasi}
                                    onChange={(e) => formTerimaItem.setData('tanggal_diterima_kasi', e.target.value)}
                                    className="w-full text-sm"
                                    required
                                />
                            </Field>

                            <Field
                                label="Ketepatan Pengiriman"
                                wajib
                                error={formTerimaItem.errors.ketepatan_pengiriman}
                            >
                                <SelectInput
                                    value={formTerimaItem.data.ketepatan_pengiriman}
                                    onChange={(e) => formTerimaItem.setData('ketepatan_pengiriman', e.target.value)}
                                    className="w-full text-sm"
                                >
                                    <option value="tepat_waktu">Tepat Waktu</option>
                                    <option value="terlambat">Terlambat</option>
                                </SelectInput>
                            </Field>

                            <Field
                                label="Kesesuaian Spesifikasi"
                                wajib
                                error={formTerimaItem.errors.kesesuaian_spesifikasi}
                            >
                                <SelectInput
                                    value={formTerimaItem.data.kesesuaian_spesifikasi}
                                    onChange={(e) => formTerimaItem.setData('kesesuaian_spesifikasi', e.target.value)}
                                    className="w-full text-sm"
                                >
                                    <option value="sesuai">Sesuai Spesifikasi</option>
                                    <option value="kurang_sesuai">Kurang Sesuai</option>
                                    <option value="tidak_sesuai">Tidak Sesuai</option>
                                </SelectInput>
                            </Field>

                            <Field
                                label="Kelengkapan Dokumen / Faktur"
                                wajib
                                error={formTerimaItem.errors.kelengkapan_dokumen}
                            >
                                <SelectInput
                                    value={formTerimaItem.data.kelengkapan_dokumen}
                                    onChange={(e) => formTerimaItem.setData('kelengkapan_dokumen', e.target.value)}
                                    className="w-full text-sm"
                                >
                                    <option value="lengkap">Lengkap</option>
                                    <option value="tidak_lengkap">Tidak Lengkap</option>
                                </SelectInput>
                            </Field>
                        </div>

                        <Field
                            label="Skor Vendor (1 - 5)"
                            wajib
                            error={formTerimaItem.errors.skor_vendor}
                        >
                            <SelectInput
                                value={formTerimaItem.data.skor_vendor}
                                onChange={(e) => formTerimaItem.setData('skor_vendor', e.target.value)}
                                className="w-full text-sm"
                            >
                                <option value="5">5 — Sangat Baik</option>
                                <option value="4">4 — Baik</option>
                                <option value="3">3 — Cukup</option>
                                <option value="2">2 — Kurang</option>
                                <option value="1">1 — Buruk</option>
                            </SelectInput>
                        </Field>

                        <Field
                            label="Nota / Faktur / Bukti Pembelian (Opsional)"
                            petunjuk="Format PDF, JPG, JPEG, atau PNG (maks. 5 MB)"
                            error={formTerimaItem.errors.nota_pembelian}
                        >
                            <input
                                type="file"
                                accept=".pdf,.jpg,.jpeg,.png"
                                onChange={(e) => formTerimaItem.setData('nota_pembelian', e.target.files?.[0] || null)}
                                className="block w-full text-xs text-ink-700 file:mr-3 file:rounded-md file:border file:border-line file:bg-surface file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-ink-800 hover:file:bg-brand-50"
                            />
                            {formTerimaItem.data.nota_pembelian && (
                                <p className="mt-1 text-[11px] font-medium text-brand-700">
                                    Berkas terpilih: {formTerimaItem.data.nota_pembelian.name}
                                </p>
                            )}
                        </Field>

                        <Field
                            label="Catatan Penerimaan (Opsional)"
                            error={formTerimaItem.errors.catatan_penerimaan_kasi}
                        >
                            <textarea
                                rows={2}
                                value={formTerimaItem.data.catatan_penerimaan_kasi}
                                onChange={(e) => formTerimaItem.setData('catatan_penerimaan_kasi', e.target.value)}
                                placeholder="Catatan kondisi barang datang, nomor surat jalan, dll..."
                                className="w-full rounded-lg border-line text-sm text-ink-900 placeholder:text-ink-400 focus:border-brand-600 focus:ring-brand-600"
                            />
                        </Field>

                        <div className="flex items-center justify-end gap-2 border-t border-line pt-4">
                            <SecondaryButton
                                type="button"
                                disabled={formTerimaItem.processing}
                                onClick={() => setModalTerimaItem(null)}
                            >
                                ← Kembali ke Rincian Barang
                            </SecondaryButton>
                            <PrimaryButton type="submit" disabled={formTerimaItem.processing}>
                                {formTerimaItem.processing ? 'Menyimpan...' : 'Simpan Penerimaan'}
                            </PrimaryButton>
                        </div>
                    </form>
                ) : targetPengajuan && (
                    <div className="max-h-[85vh] overflow-y-auto p-6">
                        <div className="flex items-start justify-between border-b border-line pb-4">
                            <div>
                                <span className="text-xs font-semibold uppercase tracking-wider text-ink-500">
                                    {targetPengajuan.bisa_diperiksa ? 'Pemeriksaan Operator Aset' : 'Detail Pemeriksaan'}
                                </span>
                                <h3 className="text-xl font-bold text-ink-900">
                                    {targetPengajuan.nomor_pengajuan}
                                </h3>
                                <p className="text-sm text-ink-600">
                                    {targetPengajuan.pemohon_nama} • {targetPengajuan.unit_nama}
                                </p>
                            </div>
                            <Badge nada={targetPengajuan.status_nada}>
                                {targetPengajuan.status_label}
                            </Badge>
                        </div>

                        <div className="my-5 space-y-4">
                            <div className="rounded-lg border border-line bg-surface p-4 text-xs leading-relaxed text-ink-900">
                                <p className="font-semibold text-ink-600 uppercase tracking-wider">Perihal & Keterangan Usulan:</p>
                                <p className="mt-1 font-medium text-ink-900">{targetPengajuan.keterangan_singkat}</p>
                                {targetPengajuan.keterangan && targetPengajuan.keterangan !== targetPengajuan.keterangan_singkat && (
                                    <pre className="mt-2 border-t border-line/60 pt-2 font-sans whitespace-pre-wrap text-ink-700">
                                        {targetPengajuan.keterangan}
                                    </pre>
                                )}
                                {targetPengajuan.jenis_pengajuan === 'mutasi' ? (
                                    <p className="mt-2 text-xs font-semibold text-brand-700">
                                        Jenis: Pengajuan Mutasi Aset (Non-anggaran)
                                    </p>
                                ) : targetPengajuan.jenis_pengajuan === 'penghapusan' ? (
                                    <p className="mt-2 text-xs font-semibold text-brand-700">
                                        Jenis: Pengajuan Penghapusan Aset (Nilai Buku: {formatRupiah(targetPengajuan.total_nilai_perolehan || 0)})
                                    </p>
                                ) : (
                                    targetPengajuan.total_estimasi > 0 && (
                                        <p className="mt-2 font-semibold text-brand-700">
                                            Total Estimasi: {formatRupiah(targetPengajuan.total_estimasi)}
                                        </p>
                                    )
                                )}
                            </div>

                            {/* Rincian Objek Usulan */}
                            <div className="rounded-lg border border-line p-3.5 bg-white">
                                <div className="mb-3 flex items-center justify-between border-b border-line pb-2">
                                    <h4 className="text-xs font-bold uppercase tracking-wider text-ink-700">
                                        {targetPengajuan.jenis_pengajuan === 'mutasi'
                                            ? `Rincian Objek Usulan Mutasi (${targetPengajuan.items?.length || 0} Aset)`
                                            : targetPengajuan.jenis_pengajuan === 'pengadaan'
                                            ? `Rincian Barang yang Diusulkan (${targetPengajuan.items?.length || 0} Item)`
                                            : targetPengajuan.jenis_pengajuan === 'perbaikan'
                                            ? `Rincian Aset yang Memerlukan Perbaikan (${targetPengajuan.items?.length || 0} Aset)`
                                            : targetPengajuan.jenis_pengajuan === 'penghapusan'
                                            ? `Rincian Aset yang Diusulkan Dihapus (${targetPengajuan.items?.length || 0} Aset)`
                                            : `Rincian Objek Usulan (${targetPengajuan.items?.length || 0})`}
                                    </h4>
                                    {targetPengajuan.jenis_pengajuan === 'mutasi' && targetPengajuan.mutasi_meta?.jenis_mutasi && (
                                        <span className="rounded bg-brand-50 px-2 py-0.5 text-[11px] font-semibold text-brand-700">
                                            {targetPengajuan.mutasi_meta.jenis_mutasi}
                                        </span>
                                    )}
                                </div>

                                {(!targetPengajuan.items || targetPengajuan.items.length === 0) ? (
                                    <p className="py-2 text-xs text-ink-400">Tidak ada rincian objek/barang yang tercatat.</p>
                                ) : targetPengajuan.jenis_pengajuan === 'mutasi' ? (
                                    <div className="space-y-3">
                                        {targetPengajuan.items.map((item, idx) => (
                                            <div key={item.id || idx} className="rounded-lg border border-line bg-surface/60 p-3 text-xs">
                                                <div className="flex flex-wrap items-center justify-between gap-2 border-b border-line/60 pb-2">
                                                    <div className="flex items-center gap-2">
                                                        <span className="flex h-5 w-5 items-center justify-center rounded-full bg-brand-100 text-[10px] font-bold text-brand-700">
                                                            {idx + 1}
                                                        </span>
                                                        <span className="font-semibold text-ink-900">{item.nama_barang}</span>
                                                        {item.kode_aset && item.kode_aset !== '-' && (
                                                            <span className="rounded border border-line bg-white px-1.5 py-0.5 font-mono text-[11px] text-ink-600">
                                                                {item.kode_aset}
                                                            </span>
                                                        )}
                                                    </div>
                                                    <Badge nada="info">{item.kategori || 'Mutasi'}</Badge>
                                                </div>

                                                <div className="mt-2.5 grid grid-cols-1 gap-2 sm:grid-cols-2">
                                                    <div className="rounded border border-line/60 bg-white p-2">
                                                        <p className="text-[10px] font-semibold uppercase tracking-wider text-ink-400">Lokasi & PJ Asal</p>
                                                        <p className="mt-1 font-medium text-ink-900">{item.ruangan_asal || '-'}</p>
                                                        <p className="text-[11px] text-ink-600">PJ: {item.pj_asal || '-'}</p>
                                                    </div>
                                                    <div className="rounded border border-brand-200 bg-brand-50/40 p-2">
                                                        <p className="text-[10px] font-semibold uppercase tracking-wider text-brand-700">Lokasi & PJ Tujuan</p>
                                                        <p className="mt-1 font-medium text-brand-900">{item.ruangan_tujuan || '-'}</p>
                                                        <p className="text-[11px] text-brand-700">PJ: {item.pj_tujuan || '-'}</p>
                                                    </div>
                                                </div>

                                                {(item.tanggal_mutasi || item.alasan_mutasi) && (
                                                    <div className="mt-2 flex flex-col gap-1 border-t border-line/40 pt-2 text-[11px] text-ink-600">
                                                        {item.tanggal_mutasi && item.tanggal_mutasi !== '-' && (
                                                            <p><span className="font-semibold text-ink-700">Usulan Pemindahan:</span> {item.tanggal_mutasi}</p>
                                                        )}
                                                        {item.alasan_mutasi && item.alasan_mutasi !== '-' && (
                                                            <p><span className="font-semibold text-ink-700">Alasan:</span> {item.alasan_mutasi}</p>
                                                        )}
                                                    </div>
                                                )}
                                            </div>
                                        ))}
                                    </div>
                                ) : targetPengajuan.jenis_pengajuan === 'pengadaan' ? (
                                    <div className="overflow-x-auto">
                                        <table className="w-full text-left text-xs">
                                            <thead>
                                                <tr className="border-b border-line text-ink-500">
                                                    <th className="pb-1.5 font-semibold">No</th>
                                                    <th className="pb-1.5 font-semibold">Nama Barang & Spesifikasi</th>
                                                    <th className="pb-1.5 font-semibold">Vendor Pemasok</th>
                                                    <th className="pb-1.5 font-semibold text-center">Jumlah</th>
                                                    <th className="pb-1.5 font-semibold text-right">Subtotal</th>
                                                    {modeKasiDisposisi && (
                                                        <th className="pb-1.5 pl-2 font-semibold text-right">Penerimaan & Operator</th>
                                                    )}
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y divide-line/60">
                                                {targetPengajuan.items.map((item, idx) => {
                                                    const ditolakFakultas = item.status_persetujuan === 'ditolak';
                                                    return (
                                                        <tr key={item.id || idx} className={ditolakFakultas ? 'opacity-55 bg-surface/50' : ''}>
                                                            <td className="py-2 text-ink-500">{idx + 1}</td>
                                                            <td className="py-2 pr-2">
                                                                <p className={`font-medium ${ditolakFakultas ? 'line-through text-ink-500' : 'text-ink-900'}`}>
                                                                    {item.nama_barang}
                                                                </p>
                                                                {ditolakFakultas && (
                                                                    <Badge nada="bahaya" className="mt-0.5">Tidak dipilih Fakultas</Badge>
                                                                )}
                                                                <p className="text-[11px] text-ink-500">{item.spesifikasi || '-'}</p>
                                                                {item.kategori && (
                                                                    <span className="mt-0.5 inline-block text-[10px] text-ink-400">
                                                                        Kategori: {item.kategori}
                                                                    </span>
                                                                )}
                                                                {item.foto_url && (
                                                                    <div className="mt-1.5">
                                                                        <a href={item.foto_url} target="_blank" rel="noopener noreferrer" className="inline-block group">
                                                                            <img src={item.foto_url} alt={`Foto ${item.nama_barang}`} className="h-14 w-14 rounded object-cover border border-line group-hover:opacity-90" />
                                                                            <span className="block text-[10px] text-brand-600 group-hover:underline mt-0.5">Lihat foto ↗</span>
                                                                        </a>
                                                                    </div>
                                                                )}
                                                            </td>
                                                            <td className="py-2 pr-2">
                                                                {item.nama_vendor ? (
                                                                    <Badge nada="info" className="text-[10px]">
                                                                        {item.nama_vendor}
                                                                    </Badge>
                                                                ) : (
                                                                    <Badge nada="peringatan" className="text-[10px]">
                                                                        Belum ditentukan
                                                                    </Badge>
                                                                )}
                                                            </td>
                                                            <td className="py-2 text-center font-medium text-ink-900">{item.jumlah} unit</td>
                                                            <td className="py-2 text-right font-medium text-ink-900">{formatRupiah(item.subtotal)}</td>
                                                            {modeKasiDisposisi && (
                                                                <td className="py-2 pl-2 text-right whitespace-nowrap">
                                                                    {ditolakFakultas ? (
                                                                        <span className="text-[11px] text-ink-400">-</span>
                                                                    ) : item.sudah_diteruskan_operator || !targetPengajuan.bisa_diperiksa ? (
                                                                        <div className="inline-flex flex-col items-end gap-0.5">
                                                                            <Badge nada="sukses" className="text-[10px]">
                                                                                Diteruskan ke Operator
                                                                            </Badge>
                                                                            {item.diteruskan_operator_at && (
                                                                                <span className="text-[10px] text-ink-500">
                                                                                    {item.diteruskan_operator_at}
                                                                                </span>
                                                                            )}
                                                                            {item.nota_url && (
                                                                                <a
                                                                                    href={item.nota_url}
                                                                                    target="_blank"
                                                                                    rel="noopener noreferrer"
                                                                                    className="text-[10px] font-semibold text-brand-600 hover:underline"
                                                                                >
                                                                                    Lihat Nota ↗
                                                                                </a>
                                                                            )}
                                                                        </div>
                                                                    ) : !targetPengajuan.semua_item_bervendor ? (
                                                                        <span className="text-[11px] text-ink-400">Lengkapi vendor dulu</span>
                                                                    ) : !item.sudah_diterima_kasi ? (
                                                                        <button
                                                                            type="button"
                                                                            onClick={() => bukaModalTerimaItem(item)}
                                                                            className="inline-flex items-center rounded-md border border-brand-600 bg-white px-2.5 py-1 text-[11px] font-semibold text-brand-700 hover:bg-brand-50"
                                                                        >
                                                                            Catat Penerimaan
                                                                        </button>
                                                                    ) : (
                                                                        <div className="inline-flex flex-col items-end gap-1">
                                                                            <span className="text-[10px] text-ink-500">
                                                                                Diterima {item.tanggal_diterima_kasi}
                                                                            </span>
                                                                            {item.nota_url && (
                                                                                <a
                                                                                    href={item.nota_url}
                                                                                    target="_blank"
                                                                                    rel="noopener noreferrer"
                                                                                    className="text-[10px] font-semibold text-brand-600 hover:underline"
                                                                                >
                                                                                    Lihat Nota ↗
                                                                                </a>
                                                                            )}
                                                                            <button
                                                                                type="button"
                                                                                disabled={prosesItemId === `teruskan-${item.id}`}
                                                                                onClick={() => teruskanItemOperator(item.id)}
                                                                                className="inline-flex items-center rounded-md bg-brand-600 px-2.5 py-1 text-[11px] font-semibold text-white hover:bg-brand-700 disabled:opacity-50"
                                                                            >
                                                                                {prosesItemId === `teruskan-${item.id}` ? 'Meneruskan...' : 'Teruskan ke Operator'}
                                                                            </button>
                                                                        </div>
                                                                    )}
                                                                </td>
                                                            )}
                                                        </tr>
                                                    );
                                                })}
                                            </tbody>
                                        </table>
                                    </div>
                                ) : targetPengajuan.jenis_pengajuan === 'perbaikan' ? (
                                    <div className="space-y-2.5">
                                        {targetPengajuan.items.map((item, idx) => (
                                            <div key={item.id || idx} className="rounded-lg border border-line bg-surface/50 p-2.5 text-xs">
                                                <div className="flex items-center justify-between">
                                                    <div>
                                                        <span className="font-semibold text-ink-900">{item.nama_barang}</span>
                                                        {item.kode_aset && item.kode_aset !== '-' && (
                                                            <span className="ml-2 font-mono text-[11px] text-ink-500">({item.kode_aset})</span>
                                                        )}
                                                        {item.merek_tipe && item.merek_tipe !== '-' && (
                                                            <span className="ml-1 text-ink-500">({item.merek_tipe})</span>
                                                        )}
                                                    </div>
                                                    <span className="font-semibold text-brand-700">
                                                        {formatRupiah(item.estimasi_biaya || item.subtotal)}
                                                    </span>
                                                </div>
                                                <p className="mt-1 text-[11px] text-ink-600">
                                                    <span className="font-semibold text-ink-700">Gejala Kerusakan:</span> {item.spesifikasi || item.deskripsi_kerusakan || '-'}
                                                </p>
                                                {item.foto_url && (
                                                    <div className="mt-2 border-t border-line/60 pt-2">
                                                        <a href={item.foto_url} target="_blank" rel="noopener noreferrer" className="inline-block group">
                                                            <img src={item.foto_url} alt="Foto Kerusakan" className="h-20 w-20 rounded-lg object-cover border border-line group-hover:opacity-90 shadow-sm" />
                                                            <span className="block text-[11px] text-brand-600 group-hover:underline mt-1 font-medium">Lihat foto ↗</span>
                                                        </a>
                                                    </div>
                                                )}
                                            </div>
                                        ))}
                                    </div>
                                ) : targetPengajuan.jenis_pengajuan === 'penghapusan' ? (
                                    <div className="space-y-2.5">
                                        {targetPengajuan.items.map((item, idx) => (
                                            <div key={item.id || idx} className="rounded-lg border border-line bg-surface/50 p-2.5 text-xs">
                                                <div className="flex items-center justify-between">
                                                    <div>
                                                        <span className="font-semibold text-ink-900">{item.nama_barang}</span>
                                                        {item.kode_aset && item.kode_aset !== '-' && (
                                                            <span className="ml-2 font-mono text-[11px] text-ink-500">({item.kode_aset})</span>
                                                        )}
                                                    </div>
                                                    {item.jalur_penghapusan && (
                                                        <Badge nada="peringatan">
                                                            {item.jalur_penghapusan.replace('_', ' ')}
                                                        </Badge>
                                                    )}
                                                </div>
                                                <p className="mt-1 text-[11px] text-ink-600">
                                                    <span className="font-semibold text-ink-700">Keterangan:</span> {item.spesifikasi || '-'}
                                                </p>
                                                {item.pihak_penerima && (
                                                    <p className="text-[11px] text-ink-600">
                                                        <span className="font-semibold text-ink-700">Penerima/Mitra:</span> {item.pihak_penerima}
                                                    </p>
                                                )}
                                                {item.nilai_penjualan > 0 && (
                                                    <p className="text-[11px] font-semibold text-brand-700">
                                                        Nilai Penjualan: {formatRupiah(item.nilai_penjualan)}
                                                    </p>
                                                )}
                                            </div>
                                        ))}
                                    </div>
                                ) : (
                                    <div className="space-y-2">
                                        {targetPengajuan.items.map((item, idx) => (
                                            <div key={item.id || idx} className="flex items-center justify-between border-b border-line/50 py-1.5 text-xs">
                                                <div>
                                                    <p className="font-medium text-ink-900">{item.nama_barang}</p>
                                                    <p className="text-[11px] text-ink-500">{item.spesifikasi || '-'}</p>
                                                </div>
                                                <span className="font-semibold text-ink-900">{item.jumlah || 1} unit</span>
                                            </div>
                                        ))}
                                    </div>
                                )}
                            </div>

                            {/* Dokumen Terlampir (Hanya tampil untuk jenis pengajuan yang membutuhkan dokumen lampiran) */}
                            {targetPengajuan.jenis_pengajuan !== 'perbaikan' && (
                                <div className="rounded-lg border border-line p-3">
                                    <p className="mb-2 text-xs font-semibold text-ink-600">
                                        Dokumen Lampiran ({targetPengajuan.dokumen?.length || 0}):
                                    </p>
                                    {!targetPengajuan.dokumen || targetPengajuan.dokumen.length === 0 ? (
                                        <p className="text-xs text-ink-400">Tidak ada berkas dokumen lampiran yang diunggah.</p>
                                    ) : (
                                        <ul className="divide-y divide-line rounded border border-line bg-white text-xs">
                                            {targetPengajuan.dokumen.map((doc) => (
                                                <li key={doc.id_dokumen} className="flex items-center justify-between p-2.5">
                                                    <span className="font-medium text-ink-900 truncate max-w-xs">{doc.nama_file}</span>
                                                    <a
                                                        href={doc.url}
                                                        target="_blank"
                                                        rel="noopener noreferrer"
                                                        className="font-semibold text-brand-600 hover:underline"
                                                    >
                                                        Unduh / Buka berkas ↗
                                                    </a>
                                                </li>
                                            ))}
                                        </ul>
                                    )}
                                </div>
                            )}

                            {/* Riwayat Proses */}
                            <div className="rounded-lg border border-line p-3">
                                <p className="mb-2 text-xs font-semibold text-ink-600">
                                    Riwayat Proses Penanganan:
                                </p>
                                {timelineItems.length === 0 ? (
                                    <p className="text-xs text-ink-400">Belum ada riwayat proses tercatat.</p>
                                ) : (
                                    <div className="max-h-56 overflow-y-auto pr-1">
                                        <Timeline item={timelineItems} />
                                    </div>
                                )}
                            </div>

                            {/* Catatan Operator Sebelumnya (Jika Sudah Diperiksa) */}
                            {!targetPengajuan.bisa_diperiksa && targetPengajuan.catatan_operator && (
                                <div className="rounded-lg border border-brand-200 bg-brand-50 p-3.5 text-xs text-ink-900">
                                    <p className="font-semibold text-brand-800">Catatan Pemeriksaan Operator Sebelumnya:</p>
                                    <p className="mt-1 whitespace-pre-wrap leading-relaxed">{targetPengajuan.catatan_operator}</p>
                                </div>
                            )}

                            {/* Form Disposisi Kasi Aset (Khusus non-pengadaan; pengadaan diproses per item di tabel atas) */}
                            {targetPengajuan.bisa_diperiksa ? (
                                targetPengajuan.jenis_pengajuan === 'pengadaan' ? (
                                    !targetPengajuan.semua_item_bervendor && (
                                        <Alert nada="peringatan">
                                            <div className="flex flex-wrap items-center justify-between gap-2">
                                                <span>
                                                    <strong>Belum lengkap vendor:</strong> Seluruh item dalam pengajuan ini wajib ditetapkan vendornya terlebih dahulu sebelum mencatat penerimaan.
                                                </span>
                                                <a
                                                    href={route('kasi-aset.evaluasi-vendor')}
                                                    className="inline-flex shrink-0 items-center rounded-md bg-brand-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-brand-700"
                                                >
                                                    Pilih Vendor di Evaluasi Vendor →
                                                </a>
                                            </div>
                                        </Alert>
                                    )
                                ) : (
                                    <form id="form-keputusan-operator" onSubmit={simpanKeputusan} className="space-y-4">
                                        {formPemeriksaan.errors.disposisi && (
                                            <Alert nada="bahaya">{formPemeriksaan.errors.disposisi}</Alert>
                                        )}

                                        <Alert nada="info">
                                            Pengajuan ini telah disetujui Dekan, diverifikasi Wakil Dekan II, dan dikonfirmasi Kepala Kantor. Teruskan ke Operator Aset Fakultas untuk dieksekusi, atau klik <strong>Eksekusi Langsung</strong> bila ingin Anda eksekusi sendiri.
                                        </Alert>

                                        <Field
                                            label="Catatan disposisi Kasi Aset ke Operator (Opsional)"
                                            error={formPemeriksaan.errors.catatan}
                                        >
                                            <textarea
                                                rows={3}
                                                value={formPemeriksaan.data.catatan}
                                                onChange={(e) =>
                                                    formPemeriksaan.setData('catatan', e.target.value)
                                                }
                                                placeholder="Tuliskan instruksi teknis eksekusi bagi Operator Aset Fakultas..."
                                                className="w-full rounded-lg border-line text-sm text-ink-900 placeholder:text-ink-400 focus:border-brand-600 focus:ring-brand-600"
                                            />
                                        </Field>
                                    </form>
                                )
                            ) : (
                                <Alert nada="info">
                                    Status pengajuan saat ini: <strong>{targetPengajuan.status_label}</strong>.
                                </Alert>
                            )}
                        </div>

                        <div className="flex items-center justify-end gap-3 border-t border-line pt-4">
                            {targetPengajuan.bisa_diperiksa && targetPengajuan.jenis_pengajuan !== 'pengadaan' ? (
                                <>
                                    <SecondaryButton
                                        type="button"
                                        onClick={tutupModal}
                                        disabled={formPemeriksaan.processing || sedangEksekusiLangsungId !== null}
                                    >
                                        Batal
                                    </SecondaryButton>
                                    {targetPengajuan.url_eksekusi && (
                                        modeKasiDisposisi && targetPengajuan.jenis_pengajuan === 'perbaikan' ? (
                                            <button
                                                type="button"
                                                onClick={() => eksekusiLangsung(targetPengajuan)}
                                                disabled={formPemeriksaan.processing || sedangEksekusiLangsungId !== null}
                                                className="inline-flex items-center rounded-lg border border-brand-600 px-3.5 py-2 text-xs font-semibold text-brand-700 hover:bg-brand-50 disabled:opacity-50"
                                            >
                                                {sedangEksekusiLangsungId === targetPengajuan.id_pengajuan ? 'Memproses...' : 'Eksekusi Langsung ↗'}
                                            </button>
                                        ) : (
                                            <a
                                                href={targetPengajuan.url_eksekusi}
                                                className="inline-flex items-center rounded-lg border border-brand-600 px-3.5 py-2 text-xs font-semibold text-brand-700 hover:bg-brand-50"
                                            >
                                                Eksekusi Langsung ↗
                                            </a>
                                        )
                                    )}
                                    <PrimaryButton
                                        type="submit"
                                        form="form-keputusan-operator"
                                        disabled={formPemeriksaan.processing || sedangEksekusiLangsungId !== null}
                                    >
                                        Disposisikan ke Operator
                                    </PrimaryButton>
                                </>
                            ) : (
                                <>
                                    {!targetPengajuan.bisa_diperiksa && targetPengajuan.bisa_dieksekusi && targetPengajuan.url_eksekusi && (
                                        <a
                                            href={targetPengajuan.url_eksekusi}
                                            className="inline-flex items-center rounded-lg bg-brand-600 px-3.5 py-2 text-xs font-semibold text-white hover:bg-brand-700"
                                        >
                                            Buka Menu Eksekusi →
                                        </a>
                                    )}
                                    <SecondaryButton
                                        type="button"
                                        onClick={tutupModal}
                                    >
                                        Tutup
                                    </SecondaryButton>
                                </>
                            )}
                        </div>
                    </div>
                )}
            </Modal>
        </AuthenticatedLayout>
    );
}
