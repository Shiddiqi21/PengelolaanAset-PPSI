import Modal from '@/Components/Modal';
import ModalVendorBaru from '@/Components/ModalVendorBaru';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import Alert from '@/Components/ui/Alert';
import Badge from '@/Components/ui/Badge';
import Card, { IsiKartu } from '@/Components/ui/Card';
import EmptyState from '@/Components/ui/EmptyState';
import Field from '@/Components/ui/Field';
import PageHeader from '@/Components/ui/PageHeader';
import SelectInput from '@/Components/ui/SelectInput';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';

function formatRupiah(angka) {
    if (!angka || angka === 0) return 'Rp 0';
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: 0,
        maximumFractionDigits: 0,
    }).format(angka);
}

const templateKandidat = {
    id_vendor: '',
    harga_penawaran: '',
    lama_garansi: '',
    metode_pembayaran: 'LS',
    estimasi_hari_pengiriman: '7',
};

export default function EvaluasiVendor({
    daftarEvaluasi = [],
    performaVendor = [],
    daftarVendor = [],
    pengadaanMenunggu = [],
    filters = {},
}) {
    const { flash } = usePage().props;
    const [opsiVendor, setOpsiVendor] = useState(daftarVendor);
    const [modalVendorBuka, setModalVendorBuka] = useState(false);
    const [modalEditPemilihan, setModalEditPemilihan] = useState(null);
    const [selectedKandidatIndex, setSelectedKandidatIndex] = useState(null);
    const [selectedEditKandidatIndex, setSelectedEditKandidatIndex] = useState(null);
    const [vendorFilter, setVendorFilter] = useState(filters.vendor || '');
    const [statusFilter, setStatusFilter] = useState(filters.status || '');

    useEffect(() => {
        setOpsiVendor(daftarVendor);
    }, [daftarVendor]);

    // Form Tahap 1: Perbandingan & Pemilihan Vendor
    const formPemilihan = useForm({
        item_ids: [],
        id_vendor_terpilih: '',
        alasan_pemilihan: '',
        kandidat: [
            { ...templateKandidat },
            { ...templateKandidat, metode_pembayaran: 'GU' },
        ],
    });

    // Form Edit Tahap 1: Ubah Vendor pada Riwayat Tahap 1
    const formEditPemilihan = useForm({
        id_vendor_terpilih: '',
        alasan_pemilihan: '',
        kandidat: [],
    });

    const toggleItemPengadaan = (idItem, sudahAdaVendor = false) => {
        if (sudahAdaVendor) return;
        const saatIni = formPemilihan.data.item_ids;
        const ada = saatIni.includes(idItem);
        formPemilihan.setData(
            'item_ids',
            ada ? saatIni.filter((x) => x !== idItem) : [...saatIni, idItem]
        );
    };

    const bukaModalEditPemilihan = (ev) => {
        setModalEditPemilihan(ev);
        formEditPemilihan.clearErrors();
        const kandidatAwal =
            ev.kandidat_vendor && ev.kandidat_vendor.length > 0
                ? ev.kandidat_vendor.map((k) => ({
                      id_vendor: k.id_vendor ? String(k.id_vendor) : '',
                      harga_penawaran: k.harga_penawaran ?? '',
                      lama_garansi: k.lama_garansi || '',
                      metode_pembayaran: k.metode_pembayaran || 'LS',
                      estimasi_hari_pengiriman: String(k.estimasi_hari_pengiriman ?? '7'),
                  }))
                : [
                      {
                          id_vendor: ev.id_vendor_terpilih ? String(ev.id_vendor_terpilih) : '',
                          harga_penawaran: ev.harga_penawaran_terpilih ?? '',
                          lama_garansi: ev.lama_garansi || '',
                          metode_pembayaran: ev.metode_pembayaran || 'LS',
                          estimasi_hari_pengiriman: String(ev.estimasi_hari_pengiriman ?? '7'),
                      },
                  ];

        const idxTerpilih = kandidatAwal.findIndex(
            (k) => String(k.id_vendor) === String(ev.id_vendor_terpilih)
        );
        setSelectedEditKandidatIndex(idxTerpilih >= 0 ? idxTerpilih : 0);

        formEditPemilihan.setData({
            id_vendor_terpilih: ev.id_vendor_terpilih ? String(ev.id_vendor_terpilih) : '',
            alasan_pemilihan: ev.alasan_pemilihan || '',
            kandidat: kandidatAwal,
        });
    };

    const tambahKandidatEdit = () => {
        formEditPemilihan.setData('kandidat', [
            ...formEditPemilihan.data.kandidat,
            { ...templateKandidat },
        ]);
    };

    const hapusKandidatEdit = (idx) => {
        if (formEditPemilihan.data.kandidat.length <= 1) return;
        const sisa = formEditPemilihan.data.kandidat.filter((_, i) => i !== idx);
        let nextIdx = selectedEditKandidatIndex;
        if (selectedEditKandidatIndex === idx) {
            nextIdx = null;
        } else if (selectedEditKandidatIndex !== null && idx < selectedEditKandidatIndex) {
            nextIdx = selectedEditKandidatIndex - 1;
        }
        setSelectedEditKandidatIndex(nextIdx);
        formEditPemilihan.setData({
            ...formEditPemilihan.data,
            kandidat: sisa,
            id_vendor_terpilih: nextIdx !== null ? String(sisa[nextIdx]?.id_vendor || '') : '',
        });
    };

    const ubahKandidatEdit = (idx, field, val) => {
        const salinan = [...formEditPemilihan.data.kandidat];
        salinan[idx] = { ...salinan[idx], [field]: val };
        if (field === 'id_vendor' && selectedEditKandidatIndex === idx) {
            formEditPemilihan.setData({
                ...formEditPemilihan.data,
                kandidat: salinan,
                id_vendor_terpilih: String(val || ''),
            });
            return;
        }
        formEditPemilihan.setData('kandidat', salinan);
    };

    const simpanEditPemilihan = (e) => {
        e.preventDefault();
        if (!modalEditPemilihan) return;
        formEditPemilihan.put(
            route('kasi-aset.evaluasi-vendor.pemilihan.update', modalEditPemilihan.id_evaluasi_vendor),
            {
                preserveScroll: true,
                onSuccess: () => {
                    setModalEditPemilihan(null);
                    setSelectedEditKandidatIndex(null);
                },
            }
        );
    };

    const tambahKandidat = () => {
        formPemilihan.setData('kandidat', [...formPemilihan.data.kandidat, { ...templateKandidat }]);
    };

    const hapusKandidat = (idx) => {
        if (formPemilihan.data.kandidat.length <= 1) return;
        const sisa = formPemilihan.data.kandidat.filter((_, i) => i !== idx);
        let nextIdx = selectedKandidatIndex;
        if (selectedKandidatIndex === idx) {
            nextIdx = null;
        } else if (selectedKandidatIndex !== null && idx < selectedKandidatIndex) {
            nextIdx = selectedKandidatIndex - 1;
        }
        setSelectedKandidatIndex(nextIdx);
        formPemilihan.setData({
            ...formPemilihan.data,
            kandidat: sisa,
            id_vendor_terpilih: nextIdx !== null ? String(sisa[nextIdx]?.id_vendor || '') : '',
        });
    };

    const ubahKandidat = (idx, field, val) => {
        const salinan = [...formPemilihan.data.kandidat];
        salinan[idx] = { ...salinan[idx], [field]: val };
        if (field === 'id_vendor' && selectedKandidatIndex === idx) {
            formPemilihan.setData({
                ...formPemilihan.data,
                kandidat: salinan,
                id_vendor_terpilih: String(val || ''),
            });
            return;
        }
        formPemilihan.setData('kandidat', salinan);
    };

    const simpanPemilihan = (e) => {
        e.preventDefault();
        formPemilihan.post(route('kasi-aset.evaluasi-vendor.pemilihan'), {
            preserveScroll: true,
            onSuccess: () => {
                setSelectedKandidatIndex(null);
                formPemilihan.reset();
                formPemilihan.setData({
                    item_ids: [],
                    id_vendor_terpilih: '',
                    alasan_pemilihan: '',
                    kandidat: [
                        { ...templateKandidat },
                        { ...templateKandidat, metode_pembayaran: 'GU' },
                    ],
                });
            },
        });
    };

    const terapkanFilter = (v, s) => {
        router.get(
            route('kasi-aset.evaluasi-vendor'),
            {
                ...(v ? { vendor: v } : {}),
                ...(s ? { status: s } : {}),
            },
            { preserveState: true, preserveScroll: true, replace: true }
        );
    };

    const handleVendorBaruDibuat = (vendorBaru) => {
        setOpsiVendor((prev) => {
            const ada = prev.some((v) => String(v.id_vendor) === String(vendorBaru.id_vendor));
            return ada ? prev : [...prev, vendorBaru].sort((a, b) => a.nama_vendor.localeCompare(b.nama_vendor));
        });
    };

    return (
        <AuthenticatedLayout>
            <Head title="Evaluasi & Perbandingan Vendor — Kasi Aset" />

            <PageHeader
                breadcrumb={['FTI', 'Kasi Aset', 'Evaluasi Vendor']}
                judul="Evaluasi & Perbandingan Vendor"
                deskripsi="Satu rangkaian evaluasi vendor (Tahap 1: perbandingan & alasan pemilihan vendor sebelum pemesanan; Tahap 2: evaluasi kinerja vendor saat barang diterima) beserta riwayat performa vendor."
            />

            <div className="space-y-6">
                {flash?.status && <Alert nada="sukses">{flash.status}</Alert>}

                {/* 1. Ringkasan Performa Historis Vendor (Referensi Pemesanan Berikutnya) */}
                <Card
                    judul="Referensi Performa Historis Vendor"
                    deskripsi="Ringkasan rekam jejak vendor dari evaluasi sebelumnya untuk membantu perbandingan sebelum pemesanan berikutnya."
                >
                    <IsiKartu>
                        {performaVendor.length === 0 ? (
                            <p className="text-xs text-ink-500">
                                Belum ada riwayat evaluasi vendor. Mulai isi Tahap 1 pada form di bawah saat memilih vendor.
                            </p>
                        ) : (
                            <div className="grid grid-cols-1 gap-3 md:grid-cols-2 lg:grid-cols-3">
                                {performaVendor.map((pv) => (
                                    <div key={pv.id_vendor} className="rounded-xl border border-line bg-surface/50 p-3.5 text-xs">
                                        <div className="flex items-start justify-between gap-2">
                                            <p className="font-bold text-ink-900">{pv.nama_vendor}</p>
                                            {pv.rata_skor !== null ? (
                                                <Badge nada={pv.rata_skor >= 4 ? 'sukses' : pv.rata_skor >= 3 ? 'peringatan' : 'bahaya'}>
                                                    Skor {pv.rata_skor}/5
                                                </Badge>
                                            ) : (
                                                <Badge nada="info">Dalam Proses</Badge>
                                            )}
                                        </div>
                                        <dl className="mt-2.5 grid grid-cols-2 gap-x-2 gap-y-1 text-[11px] text-ink-600">
                                            <div>Dipilih: <strong className="text-ink-900">{pv.total_dipilih}x</strong></div>
                                            <div>Tepat waktu: <strong className="text-ink-900">{pv.persen_tepat_waktu !== null ? `${pv.persen_tepat_waktu}%` : '-'}</strong></div>
                                            <div>Pembayaran: <strong className="text-ink-900">{pv.metode_terakhir}</strong></div>
                                            <div>Garansi: <strong className="text-ink-900">{pv.garansi_terakhir}</strong></div>
                                            <div className="col-span-2">
                                                Estimasi kirim terakhir: <strong className="text-ink-900">{pv.estimasi_hari_terakhir} hari</strong> • Penawaran: <strong className="text-brand-700">{formatRupiah(pv.harga_terakhir)}</strong>
                                            </div>
                                        </dl>
                                    </div>
                                ))}
                            </div>
                        )}
                    </IsiKartu>
                </Card>

                {/* 2. Form Tahap 1: Perbandingan & Pemilihan Vendor */}
                <Card
                    judul="Tahap 1 — Form Perbandingan & Pemilihan Vendor (Sebelum Pemesanan)"
                    deskripsi="Pilih item pengadaan lintas unit yang akan dibeli, bandingkan beberapa kandidat vendor (harga, garansi, metode pembayaran LS/GU, estimasi pengiriman), lalu tentukan vendor pemenang beserta alasannya."
                >
                    <IsiKartu>
                        {pengadaanMenunggu.length === 0 ? (
                            <EmptyState
                                judul="Tidak ada pengadaan menunggu pemilihan vendor"
                                deskripsi="Seluruh pengajuan pengadaan yang masuk ke Kasi Aset telah diproses."
                            />
                        ) : (
                            <form onSubmit={simpanPemilihan} className="space-y-5">
                                {/* Pilih Item Pengadaan */}
                                <div>
                                    <p className="mb-2 text-xs font-bold uppercase tracking-wider text-ink-700">
                                        1. Pilih Item Pengadaan yang Dicakup (Bisa Lintas Departemen) *
                                    </p>
                                    {formPemilihan.errors.item_ids && (
                                        <Alert nada="bahaya" className="mb-2">{formPemilihan.errors.item_ids}</Alert>
                                    )}
                                    <div className="space-y-2 max-h-52 overflow-y-auto rounded-lg border border-line bg-surface/40 p-3">
                                        {pengadaanMenunggu.map((p) => (
                                            <div key={p.id_pengajuan} className="space-y-1.5">
                                                <p className="text-[11px] font-semibold text-ink-600">
                                                    {p.nomor_pengajuan} • {p.unit_nama} ({p.pemohon_nama})
                                                </p>
                                                <div className="grid grid-cols-1 gap-1.5 sm:grid-cols-2">
                                                    {p.items.map((it) => {
                                                        const sudahAdaVendor = Boolean(it.id_vendor);
                                                        const dipilih = !sudahAdaVendor && formPemilihan.data.item_ids.includes(it.id_item_pengadaan);
                                                        return (
                                                            <label
                                                                key={it.id_item_pengadaan}
                                                                className={`flex items-start gap-2 rounded-lg border p-2 text-xs transition ${
                                                                    sudahAdaVendor
                                                                        ? 'cursor-not-allowed border-line bg-surface/80 opacity-65'
                                                                        : dipilih
                                                                          ? 'cursor-pointer border-brand-500 bg-brand-50/50'
                                                                          : 'cursor-pointer border-line bg-white hover:bg-surface'
                                                                }`}
                                                            >
                                                                <input
                                                                    type="checkbox"
                                                                    checked={dipilih}
                                                                    disabled={sudahAdaVendor}
                                                                    onChange={() => toggleItemPengadaan(it.id_item_pengadaan, sudahAdaVendor)}
                                                                    className="mt-0.5 rounded border-line text-brand-600 focus:ring-brand-600 disabled:cursor-not-allowed disabled:opacity-50"
                                                                />
                                                                <div className="min-w-0 flex-1">
                                                                    <div className="flex flex-wrap items-center gap-1.5">
                                                                        <p className={`font-semibold ${sudahAdaVendor ? 'text-ink-500' : 'text-ink-900'}`}>
                                                                            {it.nama_barang} ({it.jumlah} unit)
                                                                        </p>
                                                                        {sudahAdaVendor && (
                                                                            <Badge nada="info" className="text-[10px]">
                                                                                Sudah ada vendor
                                                                            </Badge>
                                                                        )}
                                                                    </div>
                                                                    <p className="text-[11px] text-ink-500">
                                                                        Est: {formatRupiah(it.estimasi_anggaran)}
                                                                        {it.nama_vendor ? ` • Vendor: ${it.nama_vendor}` : ''}
                                                                    </p>
                                                                </div>
                                                            </label>
                                                        );
                                                    })}
                                                </div>
                                            </div>
                                        ))}
                                    </div>
                                </div>

                                {/* Perbandingan Kandidat Vendor */}
                                <div>
                                    <div className="mb-2 flex flex-wrap items-center justify-between gap-2">
                                        <p className="text-xs font-bold uppercase tracking-wider text-ink-700">
                                            2. Tabel Perbandingan Kandidat Vendor *
                                        </p>
                                        <div className="flex flex-wrap items-center gap-2">
                                            <SecondaryButton
                                                type="button"
                                                onClick={() => setModalVendorBuka(true)}
                                                className="!px-2.5 !py-1 text-xs"
                                            >
                                                + Tambah Vendor Baru
                                            </SecondaryButton>
                                            <SecondaryButton
                                                type="button"
                                                onClick={tambahKandidat}
                                                className="!px-2.5 !py-1 text-xs"
                                            >
                                                + Tambah Kandidat Vendor
                                            </SecondaryButton>
                                        </div>
                                    </div>

                                    <div className="space-y-3">
                                        {formPemilihan.data.kandidat.map((k, idx) => {
                                            const terpilihBaris = selectedKandidatIndex === idx;
                                            const vendorTerpakaiLain = formPemilihan.data.kandidat
                                                .filter((_, i) => i !== idx)
                                                .map((row) => String(row.id_vendor || ''))
                                                .filter(Boolean);

                                            return (
                                            <div
                                                key={idx}
                                                className={`rounded-lg border p-3.5 ${
                                                    terpilihBaris
                                                        ? 'border-brand-500 bg-brand-50/30'
                                                        : 'border-line bg-white'
                                                }`}
                                            >
                                                <div className="mb-2.5 flex items-center justify-between">
                                                    <label className="inline-flex cursor-pointer items-center gap-2 text-xs font-semibold text-ink-900">
                                                        <input
                                                            type="radio"
                                                            name="id_vendor_terpilih"
                                                            checked={terpilihBaris}
                                                            disabled={!k.id_vendor}
                                                            onChange={() => {
                                                                setSelectedKandidatIndex(idx);
                                                                formPemilihan.setData('id_vendor_terpilih', String(k.id_vendor));
                                                            }}
                                                            className="text-brand-600 focus:ring-brand-600"
                                                        />
                                                        Kandidat #{idx + 1}{' '}
                                                        {terpilihBaris && (
                                                            <Badge nada="sukses">Vendor Terpilih</Badge>
                                                        )}
                                                    </label>
                                                    {formPemilihan.data.kandidat.length > 1 && (
                                                        <button
                                                            type="button"
                                                            onClick={() => hapusKandidat(idx)}
                                                            className="text-xs font-medium text-bahaya-600 hover:underline"
                                                        >
                                                            Hapus
                                                        </button>
                                                    )}
                                                </div>

                                                <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-5">
                                                    <Field
                                                        label="Vendor"
                                                        wajib
                                                        error={formPemilihan.errors[`kandidat.${idx}.id_vendor`]}
                                                    >
                                                        <SelectInput
                                                            value={k.id_vendor}
                                                            onChange={(e) => ubahKandidat(idx, 'id_vendor', e.target.value)}
                                                            className="w-full text-xs"
                                                            required
                                                        >
                                                            <option value="">-- Pilih vendor --</option>
                                                            {opsiVendor.map((v) => {
                                                                const sudahDipakai = vendorTerpakaiLain.includes(String(v.id_vendor));
                                                                return (
                                                                    <option
                                                                        key={v.id_vendor}
                                                                        value={v.id_vendor}
                                                                        disabled={sudahDipakai}
                                                                    >
                                                                        {v.nama_vendor}{sudahDipakai ? ' (Sudah dipilih)' : ''}
                                                                    </option>
                                                                );
                                                            })}
                                                        </SelectInput>
                                                    </Field>

                                                    <Field
                                                        label="Harga Penawaran (Rp)"
                                                        wajib
                                                        error={formPemilihan.errors[`kandidat.${idx}.harga_penawaran`]}
                                                    >
                                                        <TextInput
                                                            type="number"
                                                            min="0"
                                                            value={k.harga_penawaran}
                                                            onChange={(e) => ubahKandidat(idx, 'harga_penawaran', e.target.value)}
                                                            placeholder="Contoh: 15000000"
                                                            className="w-full text-xs"
                                                            required
                                                        />
                                                    </Field>

                                                    <Field
                                                        label="Lama Garansi"
                                                        wajib
                                                        error={formPemilihan.errors[`kandidat.${idx}.lama_garansi`]}
                                                    >
                                                        <TextInput
                                                            value={k.lama_garansi}
                                                            onChange={(e) => ubahKandidat(idx, 'lama_garansi', e.target.value)}
                                                            placeholder="Contoh: 2 Tahun Resmi"
                                                            className="w-full text-xs"
                                                            required
                                                        />
                                                    </Field>

                                                    <Field
                                                        label="Metode Pembayaran"
                                                        wajib
                                                        error={formPemilihan.errors[`kandidat.${idx}.metode_pembayaran`]}
                                                    >
                                                        <SelectInput
                                                            value={k.metode_pembayaran}
                                                            onChange={(e) => ubahKandidat(idx, 'metode_pembayaran', e.target.value)}
                                                            className="w-full text-xs"
                                                            required
                                                        >
                                                            <option value="LS">LS (Langsung)</option>
                                                            <option value="GU">GU (Hutang)</option>
                                                        </SelectInput>
                                                    </Field>

                                                    <Field
                                                        label="Estimasi Kirim (Hari)"
                                                        wajib
                                                        error={formPemilihan.errors[`kandidat.${idx}.estimasi_hari_pengiriman`]}
                                                    >
                                                        <TextInput
                                                            type="number"
                                                            min="1"
                                                            max="365"
                                                            value={k.estimasi_hari_pengiriman}
                                                            onChange={(e) => ubahKandidat(idx, 'estimasi_hari_pengiriman', e.target.value)}
                                                            className="w-full text-xs"
                                                            required
                                                        />
                                                    </Field>
                                                </div>
                                            </div>
                                            );
                                        })}
                                    </div>
                                    {formPemilihan.errors.id_vendor_terpilih && (
                                        <Alert nada="bahaya" className="mt-2">{formPemilihan.errors.id_vendor_terpilih}</Alert>
                                    )}
                                </div>

                                {/* Alasan Pemilihan Vendor */}
                                <Field
                                    label="3. Alasan Pemilihan Vendor (Wajib untuk pertanggungjawaban)"
                                    wajib
                                    error={formPemilihan.errors.alasan_pemilihan}
                                >
                                    <textarea
                                        rows={3}
                                        value={formPemilihan.data.alasan_pemilihan}
                                        onChange={(e) => formPemilihan.setData('alasan_pemilihan', e.target.value)}
                                        placeholder="Jelaskan pertimbangan harga penawaran, lama garansi, metode pembayaran (LS/GU), dan estimasi waktu pengiriman yang membuat vendor ini dipilih..."
                                        className="w-full rounded-lg border-line text-sm text-ink-900 placeholder:text-ink-400 focus:border-brand-600 focus:ring-brand-600"
                                        required
                                    />
                                </Field>

                                <div className="flex justify-end">
                                    <PrimaryButton type="submit" disabled={formPemilihan.processing}>
                                        {formPemilihan.processing
                                            ? 'Menyimpan Evaluasi...'
                                            : 'Simpan Evaluasi & Tetapkan Vendor Terpilih'}
                                    </PrimaryButton>
                                </div>
                            </form>
                        )}
                    </IsiKartu>
                </Card>

                {/* 3. Riwayat Rangkaian Evaluasi Vendor (Read-only + Ubah Vendor Tahap 1) */}
                <Card
                    judul="Riwayat Rangkaian Evaluasi Vendor"
                    deskripsi="Rekapitulasi perbandingan vendor, alasan pemilihan, serta hasil evaluasi penerimaan & nota yang tercatat dari menu Disposisi Pengajuan."
                >
                    <IsiKartu className="space-y-4">
                        <div className="flex flex-wrap items-center gap-2">
                            <SelectInput
                                value={vendorFilter}
                                onChange={(e) => {
                                    setVendorFilter(e.target.value);
                                    terapkanFilter(e.target.value, statusFilter);
                                }}
                                className="text-xs"
                            >
                                <option value="">Semua vendor</option>
                                {opsiVendor.map((v) => (
                                    <option key={v.id_vendor} value={v.id_vendor}>
                                        {v.nama_vendor}
                                    </option>
                                ))}
                            </SelectInput>
                            <SelectInput
                                value={statusFilter}
                                onChange={(e) => {
                                    setStatusFilter(e.target.value);
                                    terapkanFilter(vendorFilter, e.target.value);
                                }}
                                className="text-xs"
                            >
                                <option value="">Semua tahap</option>
                                <option value="pemilihan">Tahap 1 (Menunggu Barang Diterima)</option>
                                <option value="selesai">Selesai (Tahap 1 & 2 Lengkap)</option>
                            </SelectInput>
                        </div>

                        {daftarEvaluasi.length === 0 ? (
                            <EmptyState
                                judul="Belum ada riwayat evaluasi vendor"
                                deskripsi="Riwayat perbandingan, alasan pemilihan, dan evaluasi penerimaan akan tampil di sini."
                            />
                        ) : (
                            <div className="space-y-4">
                                {daftarEvaluasi.map((ev) => (
                                    <div key={ev.id_evaluasi_vendor} className="rounded-xl border border-line bg-white p-4 space-y-3">
                                        <div className="flex flex-wrap items-start justify-between gap-2 border-b border-line/70 pb-3">
                                            <div>
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <h4 className="text-sm font-bold text-ink-900">
                                                        Vendor Terpilih: {ev.nama_vendor_terpilih}
                                                    </h4>
                                                    <Badge nada={ev.status_evaluasi === 'selesai' ? 'sukses' : 'peringatan'}>
                                                        {ev.status_evaluasi === 'selesai'
                                                            ? `Selesai • Skor ${ev.skor_vendor}/5`
                                                            : 'Tahap 1 Selesai • Menunggu Barang Diterima'}
                                                    </Badge>
                                                    <Badge nada="info">{ev.metode_pembayaran_label}</Badge>
                                                </div>
                                                <p className="mt-1 text-xs text-ink-600">
                                                    Pengajuan: <strong>{ev.nomor_pengajuan_list.join(', ')}</strong> • Dipilih oleh {ev.kasi_nama} pada {ev.tanggal_pemilihan}
                                                </p>
                                            </div>
                                            {ev.status_evaluasi !== 'selesai' && ev.bisa_ubah_vendor && (
                                                <SecondaryButton
                                                    type="button"
                                                    onClick={() => bukaModalEditPemilihan(ev)}
                                                    className="!py-1.5 text-xs"
                                                >
                                                    Ubah Vendor
                                                </SecondaryButton>
                                            )}
                                        </div>

                                        {/* Tabel Perbandingan Kandidat (Tahap 1) */}
                                        <div className="overflow-x-auto">
                                            <table className="w-full text-left text-xs">
                                                <thead>
                                                    <tr className="border-b border-line text-ink-500">
                                                        <th className="py-1.5 pr-2 font-semibold">Kandidat Vendor</th>
                                                        <th className="py-1.5 px-2 font-semibold text-right">Harga Penawaran</th>
                                                        <th className="py-1.5 px-2 font-semibold">Lama Garansi</th>
                                                        <th className="py-1.5 px-2 font-semibold">Pembayaran</th>
                                                        <th className="py-1.5 px-2 font-semibold text-center">Estimasi Kirim</th>
                                                        <th className="py-1.5 pl-2 font-semibold text-right">Status</th>
                                                    </tr>
                                                </thead>
                                                <tbody className="divide-y divide-line/60">
                                                    {ev.kandidat_vendor.map((k, i) => (
                                                        <tr key={i} className={k.terpilih ? 'bg-brand-50/40 font-medium' : ''}>
                                                            <td className="py-1.5 pr-2 text-ink-900">{k.nama_vendor}</td>
                                                            <td className="py-1.5 px-2 text-right">{formatRupiah(k.harga_penawaran)}</td>
                                                            <td className="py-1.5 px-2">{k.lama_garansi}</td>
                                                            <td className="py-1.5 px-2">{k.metode_pembayaran === 'LS' ? 'LS (Langsung)' : 'GU (Hutang)'}</td>
                                                            <td className="py-1.5 px-2 text-center">{k.estimasi_hari_pengiriman} hari</td>
                                                            <td className="py-1.5 pl-2 text-right">
                                                                {k.terpilih ? (
                                                                    <Badge nada="sukses">Terpilih</Badge>
                                                                ) : (
                                                                    <span className="text-ink-400">Pembanding</span>
                                                                )}
                                                            </td>
                                                        </tr>
                                                    ))}
                                                </tbody>
                                            </table>
                                        </div>

                                        <div className="rounded-lg bg-surface/70 p-2.5 text-xs text-ink-700">
                                            <span className="font-semibold text-ink-900">Alasan Pemilihan:</span> {ev.alasan_pemilihan}
                                        </div>

                                        {/* Hasil Tahap 2 (Evaluasi Penerimaan) */}
                                        {ev.status_evaluasi === 'selesai' && (
                                            <div className="rounded-lg border border-brand-200 bg-brand-50/30 p-3 text-xs">
                                                <div className="flex flex-wrap items-center justify-between gap-2">
                                                    <p className="font-bold text-brand-800">
                                                        Tahap 2 — Hasil Evaluasi Saat Barang Diterima ({ev.tanggal_diterima})
                                                    </p>
                                                    {ev.nota_url && (
                                                        <a
                                                            href={ev.nota_url}
                                                            target="_blank"
                                                            rel="noopener noreferrer"
                                                            className="inline-flex items-center rounded-md border border-brand-300 bg-white px-2.5 py-1 text-[11px] font-semibold text-brand-700 hover:bg-brand-50"
                                                        >
                                                            Lihat Nota ↗
                                                        </a>
                                                    )}
                                                </div>
                                                <div className="mt-1.5 flex flex-wrap gap-3 text-ink-700">
                                                    <span>Pengiriman: <strong className="text-ink-900">{ev.ketepatan_pengiriman === 'tepat_waktu' ? 'Tepat Waktu' : 'Terlambat'}</strong></span>
                                                    <span>Spesifikasi: <strong className="text-ink-900">{ev.kesesuaian_spesifikasi?.replace('_', ' ')}</strong></span>
                                                    <span>Dokumen/Faktur: <strong className="text-ink-900">{ev.kelengkapan_dokumen === 'lengkap' ? 'Lengkap' : 'Tidak Lengkap'}</strong></span>
                                                    <span>Skor Vendor: <strong className="text-brand-700">{ev.skor_vendor}/5</strong></span>
                                                </div>
                                                {ev.catatan_penerimaan && (
                                                    <p className="mt-1 text-ink-600">Catatan: {ev.catatan_penerimaan}</p>
                                                )}
                                            </div>
                                        )}
                                    </div>
                                ))}
                            </div>
                        )}
                    </IsiKartu>
                </Card>
            </div>

            {/* Modal Ubah Vendor (Khusus Riwayat Tahap 1 sebelum barang diterima) */}
            <Modal
                show={!!modalEditPemilihan}
                onClose={() => !formEditPemilihan.processing && setModalEditPemilihan(null)}
                maxWidth="4xl"
            >
                {modalEditPemilihan && (
                    <form onSubmit={simpanEditPemilihan} className="max-h-[85vh] overflow-y-auto p-6 space-y-5">
                        <div className="flex flex-wrap items-start justify-between gap-2 border-b border-line pb-3">
                            <div>
                                <h3 className="text-base font-bold text-ink-900">
                                    Ubah Vendor & Perbandingan Kandidat (Tahap 1)
                                </h3>
                                <p className="mt-0.5 text-xs text-ink-600">
                                    Pengajuan: <strong>{modalEditPemilihan.nomor_pengajuan_list.join(', ')}</strong> • Perubahan akan memperbarui riwayat ini serta vendor pada item terkait tanpa membuat duplikat.
                                </p>
                            </div>
                            <div className="flex items-center gap-2">
                                <SecondaryButton
                                    type="button"
                                    onClick={tambahKandidatEdit}
                                    className="!px-2.5 !py-1 text-xs"
                                >
                                    + Tambah Kandidat
                                </SecondaryButton>
                            </div>
                        </div>

                        {formEditPemilihan.errors.evaluasi && (
                            <Alert nada="bahaya">{formEditPemilihan.errors.evaluasi}</Alert>
                        )}

                        <div className="space-y-3">
                            {formEditPemilihan.data.kandidat.map((k, idx) => {
                                const terpilihEdit = selectedEditKandidatIndex === idx;
                                const vendorTerpakaiLainEdit = formEditPemilihan.data.kandidat
                                    .filter((_, i) => i !== idx)
                                    .map((row) => String(row.id_vendor || ''))
                                    .filter(Boolean);

                                return (
                                <div
                                    key={idx}
                                    className={`rounded-lg border p-3.5 ${
                                        terpilihEdit
                                            ? 'border-brand-500 bg-brand-50/30'
                                            : 'border-line bg-white'
                                    }`}
                                >
                                    <div className="mb-2.5 flex items-center justify-between">
                                        <label className="inline-flex cursor-pointer items-center gap-2 text-xs font-semibold text-ink-900">
                                            <input
                                                type="radio"
                                                name="edit_id_vendor_terpilih"
                                                checked={terpilihEdit}
                                                disabled={!k.id_vendor}
                                                onChange={() => {
                                                    setSelectedEditKandidatIndex(idx);
                                                    formEditPemilihan.setData('id_vendor_terpilih', String(k.id_vendor));
                                                }}
                                                className="text-brand-600 focus:ring-brand-600"
                                            />
                                            Kandidat #{idx + 1}{' '}
                                            {terpilihEdit && (
                                                <Badge nada="sukses">Vendor Terpilih</Badge>
                                            )}
                                        </label>
                                        {formEditPemilihan.data.kandidat.length > 1 && (
                                            <button
                                                type="button"
                                                onClick={() => hapusKandidatEdit(idx)}
                                                className="text-xs font-medium text-bahaya-600 hover:underline"
                                            >
                                                Hapus
                                            </button>
                                        )}
                                    </div>

                                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-5">
                                        <Field
                                            label="Vendor"
                                            wajib
                                            error={formEditPemilihan.errors[`kandidat.${idx}.id_vendor`]}
                                        >
                                            <SelectInput
                                                value={k.id_vendor}
                                                onChange={(e) => ubahKandidatEdit(idx, 'id_vendor', e.target.value)}
                                                className="w-full text-xs"
                                                required
                                            >
                                                <option value="">-- Pilih vendor --</option>
                                                {opsiVendor.map((v) => {
                                                    const sudahDipakai = vendorTerpakaiLainEdit.includes(String(v.id_vendor));
                                                    return (
                                                        <option
                                                            key={v.id_vendor}
                                                            value={v.id_vendor}
                                                            disabled={sudahDipakai}
                                                        >
                                                            {v.nama_vendor}{sudahDipakai ? ' (Sudah dipilih)' : ''}
                                                        </option>
                                                    );
                                                })}
                                            </SelectInput>
                                        </Field>

                                        <Field
                                            label="Harga Penawaran (Rp)"
                                            wajib
                                            error={formEditPemilihan.errors[`kandidat.${idx}.harga_penawaran`]}
                                        >
                                            <TextInput
                                                type="number"
                                                min="0"
                                                value={k.harga_penawaran}
                                                onChange={(e) => ubahKandidatEdit(idx, 'harga_penawaran', e.target.value)}
                                                className="w-full text-xs"
                                                required
                                            />
                                        </Field>

                                        <Field
                                            label="Lama Garansi"
                                            wajib
                                            error={formEditPemilihan.errors[`kandidat.${idx}.lama_garansi`]}
                                        >
                                            <TextInput
                                                value={k.lama_garansi}
                                                onChange={(e) => ubahKandidatEdit(idx, 'lama_garansi', e.target.value)}
                                                className="w-full text-xs"
                                                required
                                            />
                                        </Field>

                                        <Field
                                            label="Metode Pembayaran"
                                            wajib
                                            error={formEditPemilihan.errors[`kandidat.${idx}.metode_pembayaran`]}
                                        >
                                            <SelectInput
                                                value={k.metode_pembayaran}
                                                onChange={(e) => ubahKandidatEdit(idx, 'metode_pembayaran', e.target.value)}
                                                className="w-full text-xs"
                                                required
                                            >
                                                <option value="LS">LS (Langsung)</option>
                                                <option value="GU">GU (Hutang)</option>
                                            </SelectInput>
                                        </Field>

                                        <Field
                                            label="Estimasi Kirim (Hari)"
                                            wajib
                                            error={formEditPemilihan.errors[`kandidat.${idx}.estimasi_hari_pengiriman`]}
                                        >
                                            <TextInput
                                                type="number"
                                                min="1"
                                                max="365"
                                                value={k.estimasi_hari_pengiriman}
                                                onChange={(e) => ubahKandidatEdit(idx, 'estimasi_hari_pengiriman', e.target.value)}
                                                className="w-full text-xs"
                                                required
                                            />
                                        </Field>
                                    </div>
                                </div>
                                );
                            })}
                        </div>

                        {formEditPemilihan.errors.id_vendor_terpilih && (
                            <Alert nada="bahaya">{formEditPemilihan.errors.id_vendor_terpilih}</Alert>
                        )}

                        <Field
                            label="Alasan Pemilihan Vendor"
                            wajib
                            error={formEditPemilihan.errors.alasan_pemilihan}
                        >
                            <textarea
                                rows={3}
                                value={formEditPemilihan.data.alasan_pemilihan}
                                onChange={(e) => formEditPemilihan.setData('alasan_pemilihan', e.target.value)}
                                className="w-full rounded-lg border-line text-sm text-ink-900 focus:border-brand-600 focus:ring-brand-600"
                                required
                            />
                        </Field>

                        <div className="flex items-center justify-end gap-2 border-t border-line pt-4">
                            <SecondaryButton
                                type="button"
                                disabled={formEditPemilihan.processing}
                                onClick={() => setModalEditPemilihan(null)}
                            >
                                Batal
                            </SecondaryButton>
                            <PrimaryButton type="submit" disabled={formEditPemilihan.processing}>
                                {formEditPemilihan.processing ? 'Menyimpan...' : 'Simpan Perubahan Vendor'}
                            </PrimaryButton>
                        </div>
                    </form>
                )}
            </Modal>

            <ModalVendorBaru
                show={modalVendorBuka}
                onClose={() => setModalVendorBuka(false)}
                onCreated={handleVendorBaruDibuat}
            />
        </AuthenticatedLayout>
    );
}
