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
import { useState } from 'react';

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
    const [modalPenerimaan, setModalPenerimaan] = useState(null);
    const [vendorFilter, setVendorFilter] = useState(filters.vendor || '');
    const [statusFilter, setStatusFilter] = useState(filters.status || '');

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

    // Form Tahap 2: Evaluasi Saat Barang Diterima (dalam rangkaian form yang sama)
    const formPenerimaan = useForm({
        tanggal_diterima: new Date().toISOString().split('T')[0],
        ketepatan_pengiriman: 'tepat_waktu',
        kesesuaian_spesifikasi: 'sesuai',
        kelengkapan_dokumen: 'lengkap',
        skor_vendor: '5',
        catatan_penerimaan: '',
        teruskan_ke_operator: true,
    });

    const toggleItemPengadaan = (idItem) => {
        const saatIni = formPemilihan.data.item_ids;
        const ada = saatIni.includes(idItem);
        formPemilihan.setData(
            'item_ids',
            ada ? saatIni.filter((x) => x !== idItem) : [...saatIni, idItem]
        );
    };

    const tambahKandidat = () => {
        formPemilihan.setData('kandidat', [...formPemilihan.data.kandidat, { ...templateKandidat }]);
    };

    const hapusKandidat = (idx) => {
        if (formPemilihan.data.kandidat.length <= 1) return;
        formPemilihan.setData(
            'kandidat',
            formPemilihan.data.kandidat.filter((_, i) => i !== idx)
        );
    };

    const ubahKandidat = (idx, field, val) => {
        const salinan = [...formPemilihan.data.kandidat];
        salinan[idx] = { ...salinan[idx], [field]: val };
        formPemilihan.setData('kandidat', salinan);
    };

    const simpanPemilihan = (e) => {
        e.preventDefault();
        formPemilihan.post(route('kasi-aset.evaluasi-vendor.pemilihan'), {
            preserveScroll: true,
            onSuccess: () => {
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

    const bukaModalTahap2 = (ev) => {
        setModalPenerimaan(ev);
        formPenerimaan.reset();
        formPenerimaan.clearErrors();
        formPenerimaan.setData({
            tanggal_diterima: new Date().toISOString().split('T')[0],
            ketepatan_pengiriman: 'tepat_waktu',
            kesesuaian_spesifikasi: 'sesuai',
            kelengkapan_dokumen: 'lengkap',
            skor_vendor: '5',
            catatan_penerimaan: '',
            teruskan_ke_operator: true,
        });
    };

    const simpanPenerimaan = (e) => {
        e.preventDefault();
        if (!modalPenerimaan) return;
        formPenerimaan.post(
            route('kasi-aset.evaluasi-vendor.penerimaan', modalPenerimaan.id_evaluasi_vendor),
            {
                preserveScroll: true,
                onSuccess: () => setModalPenerimaan(null),
            }
        );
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
                aksi={
                    <SecondaryButton
                        type="button"
                        onClick={() => setModalVendorBuka(true)}
                        className="text-xs"
                    >
                        + Vendor Baru
                    </SecondaryButton>
                }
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
                                                        const dipilih = formPemilihan.data.item_ids.includes(it.id_item_pengadaan);
                                                        return (
                                                            <label
                                                                key={it.id_item_pengadaan}
                                                                className={`flex cursor-pointer items-start gap-2 rounded-lg border p-2 text-xs transition ${
                                                                    dipilih
                                                                        ? 'border-brand-500 bg-brand-50/50'
                                                                        : 'border-line bg-white hover:bg-surface'
                                                                }`}
                                                            >
                                                                <input
                                                                    type="checkbox"
                                                                    checked={dipilih}
                                                                    onChange={() => toggleItemPengadaan(it.id_item_pengadaan)}
                                                                    className="mt-0.5 rounded border-line text-brand-600 focus:ring-brand-600"
                                                                />
                                                                <div className="min-w-0 flex-1">
                                                                    <p className="font-semibold text-ink-900">
                                                                        {it.nama_barang} ({it.jumlah} unit)
                                                                    </p>
                                                                    <p className="text-[11px] text-ink-500">
                                                                        Est: {formatRupiah(it.estimasi_anggaran)}
                                                                        {it.nama_vendor ? ` • Vendor saat ini: ${it.nama_vendor}` : ''}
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
                                    <div className="mb-2 flex items-center justify-between">
                                        <p className="text-xs font-bold uppercase tracking-wider text-ink-700">
                                            2. Tabel Perbandingan Kandidat Vendor *
                                        </p>
                                        <SecondaryButton
                                            type="button"
                                            onClick={tambahKandidat}
                                            className="!px-2.5 !py-1 text-xs"
                                        >
                                            + Tambah Kandidat Vendor
                                        </SecondaryButton>
                                    </div>

                                    <div className="space-y-3">
                                        {formPemilihan.data.kandidat.map((k, idx) => (
                                            <div
                                                key={idx}
                                                className={`rounded-lg border p-3.5 ${
                                                    k.id_vendor && String(formPemilihan.data.id_vendor_terpilih) === String(k.id_vendor)
                                                        ? 'border-brand-500 bg-brand-50/30'
                                                        : 'border-line bg-white'
                                                }`}
                                            >
                                                <div className="mb-2.5 flex items-center justify-between">
                                                    <label className="inline-flex cursor-pointer items-center gap-2 text-xs font-semibold text-ink-900">
                                                        <input
                                                            type="radio"
                                                            name="id_vendor_terpilih"
                                                            checked={
                                                                Boolean(k.id_vendor) &&
                                                                String(formPemilihan.data.id_vendor_terpilih) === String(k.id_vendor)
                                                            }
                                                            disabled={!k.id_vendor}
                                                            onChange={() => formPemilihan.setData('id_vendor_terpilih', String(k.id_vendor))}
                                                            className="text-brand-600 focus:ring-brand-600"
                                                        />
                                                        Kandidat #{idx + 1}{' '}
                                                        {k.id_vendor && String(formPemilihan.data.id_vendor_terpilih) === String(k.id_vendor) && (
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
                                                            {opsiVendor.map((v) => (
                                                                <option key={v.id_vendor} value={v.id_vendor}>
                                                                    {v.nama_vendor}
                                                                </option>
                                                            ))}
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
                                        ))}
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

                {/* 3. Riwayat Rangkaian Evaluasi Vendor (Tahap 1 & Tahap 2) */}
                <Card
                    judul="Riwayat Rangkaian Evaluasi Vendor"
                    deskripsi="Klik 'Lengkapi Evaluasi Barang Diterima (Tahap 2)' pada rangkaian yang masih menunggu barang datang untuk mencatat kinerja vendor sekaligus meneruskan ke Operator."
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
                                            {ev.status_evaluasi !== 'selesai' && (
                                                <PrimaryButton
                                                    type="button"
                                                    onClick={() => bukaModalTahap2(ev)}
                                                    className="!py-1.5 text-xs"
                                                >
                                                    Lengkapi Evaluasi Barang Diterima (Tahap 2) →
                                                </PrimaryButton>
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
                                                <p className="font-bold text-brand-800">
                                                    Tahap 2 — Hasil Evaluasi Saat Barang Diterima ({ev.tanggal_diterima})
                                                </p>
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

            {/* Modal Tahap 2: Evaluasi Saat Barang Diterima & Teruskan ke Operator */}
            <Modal
                show={!!modalPenerimaan}
                onClose={() => !formPenerimaan.processing && setModalPenerimaan(null)}
                maxWidth="xl"
            >
                {modalPenerimaan && (
                    <form onSubmit={simpanPenerimaan} className="p-6 space-y-4">
                        <div className="border-b border-line pb-3">
                            <p className="text-xs font-semibold uppercase tracking-wider text-brand-700">
                                Tahap 2 Rangkaian Evaluasi Vendor
                            </p>
                            <h3 className="text-lg font-bold text-ink-900">
                                Evaluasi Saat Barang Diterima — {modalPenerimaan.nama_vendor_terpilih}
                            </h3>
                            <p className="text-xs text-ink-600">
                                Pengajuan: {modalPenerimaan.nomor_pengajuan_list.join(', ')} • Penawaran: {formatRupiah(modalPenerimaan.harga_penawaran_terpilih)} • {modalPenerimaan.metode_pembayaran_label} • Estimasi: {modalPenerimaan.estimasi_hari_pengiriman} hari
                            </p>
                        </div>

                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <Field label="Tanggal Aktual Barang Diterima" wajib error={formPenerimaan.errors.tanggal_diterima}>
                                <TextInput
                                    type="date"
                                    value={formPenerimaan.data.tanggal_diterima}
                                    onChange={(e) => formPenerimaan.setData('tanggal_diterima', e.target.value)}
                                    className="w-full text-sm"
                                    required
                                />
                            </Field>

                            <Field label="Ketepatan Waktu Pengiriman" wajib error={formPenerimaan.errors.ketepatan_pengiriman}>
                                <SelectInput
                                    value={formPenerimaan.data.ketepatan_pengiriman}
                                    onChange={(e) => formPenerimaan.setData('ketepatan_pengiriman', e.target.value)}
                                    className="w-full text-sm"
                                >
                                    <option value="tepat_waktu">Tepat Waktu (sesuai estimasi)</option>
                                    <option value="terlambat">Terlambat dari estimasi</option>
                                </SelectInput>
                            </Field>

                            <Field label="Kesesuaian Spesifikasi & Kondisi" wajib error={formPenerimaan.errors.kesesuaian_spesifikasi}>
                                <SelectInput
                                    value={formPenerimaan.data.kesesuaian_spesifikasi}
                                    onChange={(e) => formPenerimaan.setData('kesesuaian_spesifikasi', e.target.value)}
                                    className="w-full text-sm"
                                >
                                    <option value="sesuai">Sesuai Spesifikasi</option>
                                    <option value="kurang_sesuai">Kurang Sesuai</option>
                                    <option value="tidak_sesuai">Tidak Sesuai</option>
                                </SelectInput>
                            </Field>

                            <Field label="Kelengkapan Dokumen / Faktur / Garansi" wajib error={formPenerimaan.errors.kelengkapan_dokumen}>
                                <SelectInput
                                    value={formPenerimaan.data.kelengkapan_dokumen}
                                    onChange={(e) => formPenerimaan.setData('kelengkapan_dokumen', e.target.value)}
                                    className="w-full text-sm"
                                >
                                    <option value="lengkap">Lengkap</option>
                                    <option value="tidak_lengkap">Tidak Lengkap</option>
                                </SelectInput>
                            </Field>
                        </div>

                        <Field label="Skor Penilaian Vendor (1 - 5)" wajib error={formPenerimaan.errors.skor_vendor}>
                            <SelectInput
                                value={formPenerimaan.data.skor_vendor}
                                onChange={(e) => formPenerimaan.setData('skor_vendor', e.target.value)}
                                className="w-full text-sm"
                            >
                                <option value="5">5 — Sangat Baik (Direkomendasikan)</option>
                                <option value="4">4 — Baik</option>
                                <option value="3">3 — Cukup</option>
                                <option value="2">2 — Kurang</option>
                                <option value="1">1 — Buruk (Tidak Direkomendasikan)</option>
                            </SelectInput>
                        </Field>

                        <Field label="Catatan Evaluasi Penerimaan (Opsional)" error={formPenerimaan.errors.catatan_penerimaan}>
                            <textarea
                                rows={3}
                                value={formPenerimaan.data.catatan_penerimaan}
                                onChange={(e) => formPenerimaan.setData('catatan_penerimaan', e.target.value)}
                                placeholder="Tuliskan catatan kondisi barang saat tiba di Kasi Aset untuk referensi pemesanan berikutnya & instruksi ke Operator..."
                                className="w-full rounded-lg border-line text-sm text-ink-900 placeholder:text-ink-400 focus:border-brand-600 focus:ring-brand-600"
                            />
                        </Field>

                        <label className="flex items-center gap-2 rounded-lg border border-brand-200 bg-brand-50/40 p-3 text-xs font-medium text-ink-800">
                            <input
                                type="checkbox"
                                checked={formPenerimaan.data.teruskan_ke_operator}
                                onChange={(e) => formPenerimaan.setData('teruskan_ke_operator', e.target.checked)}
                                className="rounded border-line text-brand-600 focus:ring-brand-600"
                            />
                            Sekaligus konfirmasi <strong>Barang Diterima & Teruskan ke Operator</strong> untuk pengecekan fisik dan distribusi
                        </label>

                        <div className="flex items-center justify-end gap-2 border-t border-line pt-4">
                            <SecondaryButton
                                type="button"
                                disabled={formPenerimaan.processing}
                                onClick={() => setModalPenerimaan(null)}
                            >
                                Batal
                            </SecondaryButton>
                            <PrimaryButton type="submit" disabled={formPenerimaan.processing}>
                                {formPenerimaan.processing
                                    ? 'Menyimpan...'
                                    : 'Simpan Evaluasi & Teruskan ke Operator'}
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
