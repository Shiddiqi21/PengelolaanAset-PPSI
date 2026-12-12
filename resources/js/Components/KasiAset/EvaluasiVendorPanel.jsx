import VendorCombobox from '@/Components/KasiAset/VendorCombobox';
import ModalVendorBaru from '@/Components/ModalVendorBaru';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import Badge from '@/Components/ui/Badge';
import Field from '@/Components/ui/Field';
import SelectInput from '@/Components/ui/SelectInput';
import { router, useForm } from '@inertiajs/react';
import { useEffect, useState } from 'react';

function formatRupiah(angka) {
    if (angka === null || angka === undefined || angka === '') return 'Rp 0';
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: 0,
        maximumFractionDigits: 0,
    }).format(angka);
}

export default function EvaluasiVendorPanel({
    item,
    daftarVendor = [],
    riwayatVendor = [],
    onSelesaiAksi,
}) {
    const ev = item.evaluasi_vendor;
    const isPemeliharaan = item.tipe === 'pemeliharaan';
    const penawaranList = ev?.penawaran ?? [];

    const [vendors, setVendors] = useState(daftarVendor);
    useEffect(() => {
        setVendors(daftarVendor);
    }, [daftarVendor]);

    const [bukaRiwayat, setBukaRiwayat] = useState(false);
    const [tampilFormPenawaran, setTampilFormPenawaran] = useState(false);
    const [modalVendorBaruBuka, setModalVendorBaruBuka] = useState(false);
    const [draftNamaVendorBaru, setDraftNamaVendorBaru] = useState('');
    const [filterVendorRiwayat, setFilterVendorRiwayat] = useState('');

    const formPenawaran = useForm({
        id_vendor: vendors[0]?.id_vendor ? String(vendors[0].id_vendor) : '',
        harga_penawaran: '',
        rincian_pekerjaan: '',
        garansi_pekerjaan: '',
        garansi_suku_cadang: '',
        metode_pembayaran: 'langsung',
        estimasi_waktu_pengerjaan: '',
        estimasi_waktu_pengiriman: '',
        ketersediaan_suku_cadang: '',
        masa_berlaku_penawaran: '',
        dokumen_penawaran: null,
        catatan_penawaran: '',
    });

    const formTetapkan = useForm({
        id_penawaran_vendor: penawaranList[0]?.id_penawaran_vendor ? String(penawaranList[0].id_penawaran_vendor) : '',
        alasan_pemilihan: '',
        catatan_kasi: '',
    });

    useEffect(() => {
        if (penawaranList.length > 0 && !penawaranList.some((p) => String(p.id_penawaran_vendor) === formTetapkan.data.id_penawaran_vendor)) {
            formTetapkan.setData('id_penawaran_vendor', String(penawaranList[0].id_penawaran_vendor));
        }
    }, [penawaranList.length]);

    const formHasil = useForm({
        kesesuaian_kebutuhan: 'sesuai',
        kualitas_pekerjaan: 'baik',
        ketepatan_waktu: 'tepat_waktu',
        biaya_aktual: item.biaya_aktual > 0 ? String(item.biaya_aktual) : '',
        kesesuaian_biaya: 'sesuai_penawaran',
        kesesuaian_material: '',
        garansi_realisasi: '',
        kelebihan_vendor: '',
        kekurangan_vendor: '',
        catatan_evaluasi: '',
        bukti_hasil: null,
    });

    const semuaPenetapanTerisi = Boolean(
        formTetapkan.data.id_penawaran_vendor &&
            formTetapkan.data.alasan_pemilihan.trim() &&
            formTetapkan.data.catatan_kasi.trim()
    );

    const semuaEvaluasiHasilTerisi = Boolean(
        formHasil.data.kesesuaian_kebutuhan &&
            formHasil.data.kualitas_pekerjaan &&
            formHasil.data.ketepatan_waktu &&
            formHasil.data.kesesuaian_biaya &&
            String(formHasil.data.biaya_aktual).trim() !== '' &&
            formHasil.data.kesesuaian_material.trim() &&
            formHasil.data.garansi_realisasi.trim() &&
            formHasil.data.kelebihan_vendor.trim() &&
            formHasil.data.kekurangan_vendor.trim() &&
            formHasil.data.catatan_evaluasi.trim() &&
            formHasil.data.bukti_hasil
    );

    const riwayatTersaring = riwayatVendor.filter((r) => {
        if (!filterVendorRiwayat) return true;
        return String(r.id_vendor) === String(filterVendorRiwayat);
    });

    const penawaranTerpilihPreview = penawaranList.find(
        (p) => String(p.id_penawaran_vendor) === String(formTetapkan.data.id_penawaran_vendor)
    );

    const kirimPenawaran = (e) => {
        e.preventDefault();
        if (!formPenawaran.data.id_vendor) {
            formPenawaran.setError('id_vendor', 'Pilih vendor terlebih dahulu.');
            return;
        }
        formPenawaran.post(
            route('kasi-aset.evaluasi-vendor.penawaran.store', { tipe: item.tipe, id: item.id_entitas }),
            {
                forceFormData: true,
                preserveScroll: true,
                onSuccess: () => {
                    formPenawaran.reset(
                        'harga_penawaran',
                        'rincian_pekerjaan',
                        'garansi_pekerjaan',
                        'garansi_suku_cadang',
                        'estimasi_waktu_pengerjaan',
                        'estimasi_waktu_pengiriman',
                        'ketersediaan_suku_cadang',
                        'masa_berlaku_penawaran',
                        'dokumen_penawaran',
                        'catatan_penawaran'
                    );
                    setTampilFormPenawaran(false);
                },
            }
        );
    };

    const hapusPenawaranDraft = (idPenawaran) => {
        router.delete(route('kasi-aset.evaluasi-vendor.penawaran.destroy', idPenawaran), {
            preserveScroll: true,
        });
    };

    const kirimPenetapan = (e) => {
        e.preventDefault();
        formTetapkan.post(
            route('kasi-aset.evaluasi-vendor.tetapkan', { tipe: item.tipe, id: item.id_entitas }),
            {
                preserveScroll: true,
                onSuccess: () => {
                    if (onSelesaiAksi) onSelesaiAksi();
                },
            }
        );
    };

    const kirimEvaluasiHasil = (e) => {
        e.preventDefault();
        if (!ev?.id_evaluasi_vendor) return;
        formHasil.post(route('kasi-aset.evaluasi-vendor.hasil', ev.id_evaluasi_vendor), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                if (onSelesaiAksi) onSelesaiAksi();
            },
        });
    };

    const handleVendorBaruTerbuat = (vendorBaru) => {
        setVendors((prev) => {
            const tanpaDuplikat = prev.filter((v) => String(v.id_vendor) !== String(vendorBaru.id_vendor));
            return [...tanpaDuplikat, vendorBaru].sort((a, b) => a.nama_vendor.localeCompare(b.nama_vendor));
        });
        formPenawaran.setData('id_vendor', String(vendorBaru.id_vendor));
        formPenawaran.clearErrors('id_vendor');
        setDraftNamaVendorBaru('');
    };

    const bolehKelolaPenawaran = item.bisa_ditindaklanjuti && (!ev || ev.bisa_kelola_penawaran);

    return (
        <div className="space-y-5">
            {/* 1. Referensi Riwayat Evaluasi Vendor Sebelumnya (Accordion, default tertutup) */}
            {(bolehKelolaPenawaran || riwayatVendor.length > 0) && (
                <div className="rounded-xl border border-line bg-white overflow-hidden">
                    <button
                        type="button"
                        onClick={() => setBukaRiwayat((v) => !v)}
                        className="flex w-full items-center justify-between gap-3 px-4 py-3 text-left transition hover:bg-surface/60"
                    >
                        <div className="flex flex-wrap items-center gap-2">
                            <h4 className="text-xs font-bold uppercase tracking-wider text-ink-800">
                                Referensi Riwayat Evaluasi Vendor Sebelumnya
                            </h4>
                            <Badge nada="netral">{riwayatVendor.length} riwayat</Badge>
                        </div>
                        <span className="text-xs font-semibold text-brand-700 shrink-0">
                            {bukaRiwayat ? '▾ Tutup' : '▸ Lihat Referensi'}
                        </span>
                    </button>

                    {bukaRiwayat && (
                        <div className="border-t border-line bg-surface/30 p-4 space-y-3">
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <p className="text-[11px] text-ink-500">
                                    Referensi historis transaksi sebelumnya sebagai pertimbangan mandiri (tidak menyalin penawaran lama).
                                </p>
                                <div className="w-full sm:w-60">
                                    <SelectInput
                                        value={filterVendorRiwayat}
                                        onChange={(e) => setFilterVendorRiwayat(e.target.value)}
                                        className="block w-full text-xs"
                                    >
                                        <option value="">Semua vendor ({riwayatVendor.length})</option>
                                        {vendors.map((v) => (
                                            <option key={v.id_vendor} value={v.id_vendor}>
                                                {v.nama_vendor}
                                            </option>
                                        ))}
                                    </SelectInput>
                                </div>
                            </div>

                            {riwayatTersaring.length === 0 ? (
                                <p className="text-xs italic text-ink-500">
                                    Belum ada riwayat evaluasi transaksi vendor yang cocok.
                                </p>
                            ) : (
                                <div className="space-y-2.5">
                                    {riwayatTersaring.map((r) => (
                                        <div
                                            key={r.id_evaluasi_vendor}
                                            className="rounded-lg border border-line bg-white p-3 text-xs space-y-1.5"
                                        >
                                            <div className="flex flex-wrap items-center justify-between gap-2">
                                                <span className="font-bold text-ink-900">
                                                    {r.nama_vendor} · <span className="font-normal text-ink-600">{r.jenis_pekerjaan}</span>
                                                </span>
                                                <span className="text-[11px] text-ink-500">
                                                    {r.tanggal_transaksi} ({r.referensi})
                                                </span>
                                            </div>
                                            <p className="text-ink-700">
                                                Aset: <strong>{r.nama_aset}</strong> ({r.kode_aset}) · {r.detail_pekerjaan}
                                            </p>
                                            <div className="grid grid-cols-2 gap-x-4 gap-y-1 text-[11px] text-ink-600 sm:grid-cols-4">
                                                <span>Penawaran: <strong className="text-ink-900">{formatRupiah(r.harga_penawaran)}</strong></span>
                                                <span>Biaya aktual: <strong className="text-ink-900">{r.biaya_aktual !== null ? formatRupiah(r.biaya_aktual) : '-'}</strong></span>
                                                <span>Ketepatan: <strong className="text-ink-900">{r.ketepatan_waktu}</strong></span>
                                                <span>Kualitas: <strong className="text-ink-900">{r.kualitas_pekerjaan}</strong></span>
                                            </div>
                                            <p className="text-[11px] text-ink-600">
                                                Garansi: {r.garansi} · Catatan Kasi: {r.catatan_evaluasi || '-'}
                                            </p>
                                        </div>
                                    ))}
                                </div>
                            )}
                        </div>
                    )}
                </div>
            )}

            {/* 2. Fokus Utama: Penawaran Vendor Transaksi Ini */}
            <div className="rounded-xl border border-line bg-white p-5 space-y-4">
                <div className="flex flex-wrap items-center justify-between gap-3 border-b border-line pb-3">
                    <div>
                        <div className="flex items-center gap-2">
                            <h4 className="text-sm font-bold text-ink-900">
                                Penawaran Vendor Transaksi Ini
                            </h4>
                            <Badge nada="info">{penawaranList.length} penawaran</Badge>
                        </div>
                        <p className="text-xs text-ink-500 mt-0.5">
                            {bolehKelolaPenawaran
                                ? 'Masukkan satu atau beberapa penawaran calon vendor sebelum menetapkan vendor terpilih.'
                                : 'Daftar penawaran yang tercatat pada transaksi ini.'}
                        </p>
                    </div>
                    {bolehKelolaPenawaran && (
                        <SecondaryButton type="button" onClick={() => setTampilFormPenawaran((v) => !v)}>
                            {tampilFormPenawaran ? 'Tutup Form Penawaran' : '+ Tambah Penawaran Vendor'}
                        </SecondaryButton>
                    )}
                </div>

                {penawaranList.length === 0 ? (
                    <div className="rounded-lg border border-dashed border-line bg-surface/50 px-4 py-5 text-center">
                        <p className="text-xs font-medium text-ink-600">
                            Belum ada penawaran vendor yang diinput untuk transaksi ini.
                        </p>
                        {bolehKelolaPenawaran && !tampilFormPenawaran && (
                            <p className="text-[11px] text-ink-500 mt-1">
                                Klik tombol <strong>+ Tambah Penawaran Vendor</strong> di atas untuk mencatat penawaran pertama.
                            </p>
                        )}
                    </div>
                ) : (
                    <div className="space-y-2.5">
                        {penawaranList.map((p) => {
                            const terpilih = String(formTetapkan.data.id_penawaran_vendor) === String(p.id_penawaran_vendor);
                            return (
                                <label
                                    key={p.id_penawaran_vendor}
                                    className={`block rounded-xl border p-4 text-xs transition ${
                                        p.is_terpilih
                                            ? 'border-emerald-500 bg-emerald-50/60'
                                            : bolehKelolaPenawaran && terpilih
                                              ? 'cursor-pointer border-brand-500 bg-brand-50/40 ring-1 ring-brand-500/30'
                                              : bolehKelolaPenawaran
                                                ? 'cursor-pointer border-line hover:bg-surface/60'
                                                : 'border-line bg-surface/40'
                                    }`}
                                >
                                    <div className="flex flex-wrap items-start justify-between gap-3">
                                        <div className="flex items-start gap-2.5 min-w-0">
                                            {bolehKelolaPenawaran && (
                                                <input
                                                    type="radio"
                                                    name={`pilih_penawaran_${item.kunci}`}
                                                    checked={terpilih}
                                                    onChange={() => formTetapkan.setData('id_penawaran_vendor', String(p.id_penawaran_vendor))}
                                                    className="mt-1 text-brand-600 focus:ring-brand-600 shrink-0"
                                                />
                                            )}
                                            <div className="min-w-0">
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <span className="text-sm font-bold text-ink-900 break-words">
                                                        {p.nama_vendor}
                                                    </span>
                                                    <span className="text-ink-500">({p.kontak_vendor})</span>
                                                    {p.is_terpilih && <Badge nada="sukses">Vendor Terpilih</Badge>}
                                                </div>
                                                <div className="mt-1 flex flex-wrap items-center gap-2 text-[11px] text-ink-600">
                                                    <Badge nada="netral">{p.metode_pembayaran_label}</Badge>
                                                    {p.estimasi_waktu_pengerjaan && <span>Durasi: {p.estimasi_waktu_pengerjaan}</span>}
                                                    {p.garansi_pekerjaan && <span>· Garansi: {p.garansi_pekerjaan}</span>}
                                                </div>
                                            </div>
                                        </div>

                                        <div className="flex items-center gap-3 shrink-0">
                                            <span className="text-base font-bold text-brand-700">
                                                {formatRupiah(p.harga_penawaran)}
                                            </span>
                                            {bolehKelolaPenawaran && (
                                                <button
                                                    type="button"
                                                    onClick={(e) => {
                                                        e.preventDefault();
                                                        hapusPenawaranDraft(p.id_penawaran_vendor);
                                                    }}
                                                    className="text-[11px] font-semibold text-rose-600 hover:underline"
                                                >
                                                    Hapus
                                                </button>
                                            )}
                                        </div>
                                    </div>

                                    <p className="mt-2.5 text-ink-800 whitespace-pre-wrap leading-relaxed">
                                        {p.rincian_pekerjaan}
                                    </p>

                                    <div className="mt-2.5 grid grid-cols-1 gap-1.5 border-t border-line/60 pt-2 text-[11px] text-ink-600 sm:grid-cols-3">
                                        <span>Garansi suku cadang: {p.garansi_suku_cadang || '-'}</span>
                                        <span>Ketersediaan bahan: {p.ketersediaan_suku_cadang || '-'}</span>
                                        <span>
                                            Pengiriman: {p.estimasi_waktu_pengiriman || '-'}
                                            {p.masa_berlaku_penawaran ? ` · Berlaku s.d. ${p.masa_berlaku_penawaran}` : ''}
                                        </span>
                                    </div>

                                    {(p.dokumen_url || p.catatan_penawaran) && (
                                        <div className="mt-2 flex flex-wrap items-center justify-between gap-2 border-t border-line/60 pt-2">
                                            <span className="text-ink-600">{p.catatan_penawaran || ''}</span>
                                            {p.dokumen_url && (
                                                <a
                                                    href={p.dokumen_url}
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    className="font-semibold text-brand-700 hover:underline"
                                                >
                                                    Lihat Dokumen Penawaran ↗
                                                </a>
                                            )}
                                        </div>
                                    )}
                                </label>
                            );
                        })}
                    </div>
                )}

                {/* Form Input Penawaran Calon Vendor — 4 Kelompok Terstruktur */}
                {bolehKelolaPenawaran && tampilFormPenawaran && (
                    <form onSubmit={kirimPenawaran} className="mt-4 rounded-xl border border-brand-200 bg-surface/60 p-5 space-y-5">
                        <div className="flex flex-wrap items-center justify-between gap-2 border-b border-line pb-3">
                            <div>
                                <h5 className="text-sm font-bold text-ink-900">Form Input Penawaran Calon Vendor</h5>
                                <p className="text-[11px] text-ink-500">
                                    Lengkapi rincian penawaran calon vendor untuk dibandingkan pada transaksi ini.
                                </p>
                            </div>
                            <button
                                type="button"
                                onClick={() => setTampilFormPenawaran(false)}
                                className="text-xs font-semibold text-ink-500 hover:text-ink-900"
                            >
                                Tutup Form
                            </button>
                        </div>

                        {/* Kelompok A: Identitas dan Harga Penawaran */}
                        <div className="rounded-lg border border-line bg-white p-4 space-y-3">
                            <h6 className="text-[11px] font-bold uppercase tracking-wider text-ink-700">
                                A. Identitas dan Harga Penawaran
                            </h6>

                            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 items-start">
                                <Field label="Vendor" htmlFor="penawaran_id_vendor" wajib error={formPenawaran.errors.id_vendor}>
                                    <VendorCombobox
                                        id="penawaran_id_vendor"
                                        vendors={vendors}
                                        value={formPenawaran.data.id_vendor}
                                        onChange={(val) => {
                                            formPenawaran.setData('id_vendor', val);
                                            formPenawaran.clearErrors('id_vendor');
                                        }}
                                        onTambahVendorBaru={(draftNama) => {
                                            setDraftNamaVendorBaru(draftNama || '');
                                            setModalVendorBaruBuka(true);
                                        }}
                                    />
                                </Field>

                                <Field label="Harga Penawaran (Rp)" htmlFor="harga_penawaran" wajib error={formPenawaran.errors.harga_penawaran}>
                                    <TextInput
                                        id="harga_penawaran"
                                        type="number"
                                        min="0"
                                        className="block w-full h-10"
                                        value={formPenawaran.data.harga_penawaran}
                                        onChange={(e) => formPenawaran.setData('harga_penawaran', e.target.value)}
                                        placeholder="Contoh: 1500000"
                                        required
                                    />
                                </Field>
                            </div>
                        </div>

                        {/* Kelompok B: Ruang Lingkup Pekerjaan */}
                        <div className="rounded-lg border border-line bg-white p-4 space-y-3">
                            <h6 className="text-[11px] font-bold uppercase tracking-wider text-ink-700">
                                B. Ruang Lingkup Pekerjaan
                            </h6>
                            <Field
                                label={
                                    isPemeliharaan
                                        ? 'Ruang Lingkup Servis, Layanan & Bahan yang Ditawarkan'
                                        : 'Rincian Perbaikan, Tindakan & Suku Cadang yang Ditawarkan'
                                }
                                htmlFor="rincian_pekerjaan"
                                wajib
                                error={formPenawaran.errors.rincian_pekerjaan}
                            >
                                <textarea
                                    id="rincian_pekerjaan"
                                    rows={3}
                                    required
                                    className="block w-full rounded-lg border-line text-sm text-ink-900 placeholder:text-ink-400 focus:border-brand-600 focus:ring-brand-600"
                                    value={formPenawaran.data.rincian_pekerjaan}
                                    onChange={(e) => formPenawaran.setData('rincian_pekerjaan', e.target.value)}
                                    placeholder={
                                        isPemeliharaan
                                            ? 'Jelaskan ruang lingkup servis, layanan, serta bahan/komponen yang termasuk...'
                                            : 'Jelaskan tindakan perbaikan, suku cadang, dan cakupan pekerjaan...'
                                    }
                                />
                            </Field>
                        </div>

                        {/* Kelompok C: Ketentuan Layanan dan Garansi */}
                        <div className="rounded-lg border border-line bg-white p-4 space-y-3">
                            <h6 className="text-[11px] font-bold uppercase tracking-wider text-ink-700">
                                C. Ketentuan Layanan dan Garansi
                            </h6>
                            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 items-start">
                                <Field label="Metode Pembayaran" htmlFor="metode_pembayaran" wajib error={formPenawaran.errors.metode_pembayaran}>
                                    <SelectInput
                                        id="metode_pembayaran"
                                        className="block w-full h-10"
                                        value={formPenawaran.data.metode_pembayaran}
                                        onChange={(e) => formPenawaran.setData('metode_pembayaran', e.target.value)}
                                        required
                                    >
                                        <option value="langsung">Pembayaran Langsung</option>
                                        <option value="gu">GU (Ganti Uang)</option>
                                        <option value="utang">Utang / Termin</option>
                                    </SelectInput>
                                </Field>

                                <Field
                                    label={isPemeliharaan ? 'Durasi Pelaksanaan (Opsional)' : 'Estimasi Waktu Pengerjaan (Opsional)'}
                                    htmlFor="estimasi_waktu_pengerjaan"
                                    error={formPenawaran.errors.estimasi_waktu_pengerjaan}
                                >
                                    <TextInput
                                        id="estimasi_waktu_pengerjaan"
                                        className="block w-full h-10"
                                        value={formPenawaran.data.estimasi_waktu_pengerjaan}
                                        onChange={(e) => formPenawaran.setData('estimasi_waktu_pengerjaan', e.target.value)}
                                        placeholder="Contoh: 3 hari kerja"
                                    />
                                </Field>

                                <Field
                                    label={isPemeliharaan ? 'Garansi Layanan (Opsional)' : 'Garansi Pekerjaan (Opsional)'}
                                    htmlFor="garansi_pekerjaan"
                                    error={formPenawaran.errors.garansi_pekerjaan}
                                >
                                    <TextInput
                                        id="garansi_pekerjaan"
                                        className="block w-full h-10"
                                        value={formPenawaran.data.garansi_pekerjaan}
                                        onChange={(e) => formPenawaran.setData('garansi_pekerjaan', e.target.value)}
                                        placeholder="Contoh: 3 bulan jasa"
                                    />
                                </Field>

                                <Field
                                    label="Garansi Suku Cadang (Opsional)"
                                    htmlFor="garansi_suku_cadang"
                                    error={formPenawaran.errors.garansi_suku_cadang}
                                >
                                    <TextInput
                                        id="garansi_suku_cadang"
                                        className="block w-full h-10"
                                        value={formPenawaran.data.garansi_suku_cadang}
                                        onChange={(e) => formPenawaran.setData('garansi_suku_cadang', e.target.value)}
                                        placeholder="Contoh: 1 tahun resmi"
                                    />
                                </Field>
                            </div>
                        </div>

                        {/* Kelompok D: Ketersediaan, Masa Berlaku, dan Dokumen */}
                        <div className="rounded-lg border border-line bg-white p-4 space-y-3">
                            <h6 className="text-[11px] font-bold uppercase tracking-wider text-ink-700">
                                D. Ketersediaan dan Masa Berlaku
                            </h6>
                            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 items-start">
                                <Field
                                    label="Ketersediaan Suku Cadang / Bahan (Opsional)"
                                    htmlFor="ketersediaan_suku_cadang"
                                    error={formPenawaran.errors.ketersediaan_suku_cadang}
                                >
                                    <TextInput
                                        id="ketersediaan_suku_cadang"
                                        className="block w-full h-10"
                                        value={formPenawaran.data.ketersediaan_suku_cadang}
                                        onChange={(e) => formPenawaran.setData('ketersediaan_suku_cadang', e.target.value)}
                                        placeholder="Contoh: Ready stock / Inden 5 hari"
                                    />
                                </Field>

                                <Field
                                    label="Estimasi Pengiriman (Opsional, kosongkan jika jasa)"
                                    htmlFor="estimasi_waktu_pengiriman"
                                    error={formPenawaran.errors.estimasi_waktu_pengiriman}
                                >
                                    <TextInput
                                        id="estimasi_waktu_pengiriman"
                                        className="block w-full h-10"
                                        value={formPenawaran.data.estimasi_waktu_pengiriman}
                                        onChange={(e) => formPenawaran.setData('estimasi_waktu_pengiriman', e.target.value)}
                                        placeholder="Kosongkan jika hanya jasa"
                                    />
                                </Field>

                                <Field
                                    label="Masa Berlaku Penawaran (Opsional)"
                                    htmlFor="masa_berlaku_penawaran"
                                    error={formPenawaran.errors.masa_berlaku_penawaran}
                                >
                                    <TextInput
                                        id="masa_berlaku_penawaran"
                                        type="date"
                                        className="block w-full h-10"
                                        value={formPenawaran.data.masa_berlaku_penawaran}
                                        onChange={(e) => formPenawaran.setData('masa_berlaku_penawaran', e.target.value)}
                                    />
                                </Field>

                                <Field
                                    label="Dokumen Penawaran / Quotation (Opsional, maks. 5 MB)"
                                    htmlFor="dokumen_penawaran"
                                    error={formPenawaran.errors.dokumen_penawaran}
                                >
                                    <input
                                        id="dokumen_penawaran"
                                        type="file"
                                        accept=".jpg,.jpeg,.png,.webp,.pdf"
                                        onChange={(e) => formPenawaran.setData('dokumen_penawaran', e.target.files?.[0] ?? null)}
                                        className="block w-full text-xs text-ink-700 file:mr-3 file:rounded-lg file:border-0 file:bg-brand-50 file:px-3 file:py-2 file:text-xs file:font-semibold file:text-brand-700 hover:file:bg-brand-100"
                                    />
                                </Field>
                            </div>
                        </div>

                        <div className="flex items-center justify-end gap-2.5 border-t border-line pt-3">
                            <SecondaryButton type="button" onClick={() => setTampilFormPenawaran(false)} disabled={formPenawaran.processing}>
                                Batal
                            </SecondaryButton>
                            <PrimaryButton type="submit" disabled={formPenawaran.processing}>
                                {formPenawaran.processing ? 'Menyimpan...' : 'Simpan Penawaran'}
                            </PrimaryButton>
                        </div>
                    </form>
                )}
            </div>

            {/* 3. Pemilihan Vendor dan Keputusan Kasi Aset */}
            {bolehKelolaPenawaran && penawaranList.length > 0 && (
                <form onSubmit={kirimPenetapan} className="rounded-xl border border-brand-300 bg-brand-50/40 p-5 space-y-4">
                    <div className="flex flex-wrap items-center justify-between gap-2 border-b border-brand-200/70 pb-3">
                        <div>
                            <h4 className="text-sm font-bold text-brand-900">
                                Pemilihan Vendor & Keputusan Kasi Aset
                            </h4>
                            <p className="text-xs text-ink-600 mt-0.5">
                                Pilih salah satu penawaran pada daftar di atas lalu lengkapi dasar keputusan dan arahan untuk teknisi.
                            </p>
                        </div>
                        {penawaranTerpilihPreview && (
                            <div className="rounded-lg border border-brand-300 bg-white px-3 py-1.5 text-xs">
                                <span className="text-ink-500">Dipilih: </span>
                                <strong className="text-brand-800">{penawaranTerpilihPreview.nama_vendor}</strong>
                                <span className="text-ink-500"> · {formatRupiah(penawaranTerpilihPreview.harga_penawaran)}</span>
                            </div>
                        )}
                    </div>

                    {formTetapkan.errors.id_penawaran_vendor && (
                        <p className="text-xs font-semibold text-rose-600">{formTetapkan.errors.id_penawaran_vendor}</p>
                    )}

                    <div className="grid grid-cols-1 gap-4">
                        <Field label="Alasan Pemilihan Vendor" htmlFor="alasan_pemilihan" wajib error={formTetapkan.errors.alasan_pemilihan}>
                            <textarea
                                id="alasan_pemilihan"
                                rows={2}
                                required
                                className="block w-full rounded-lg border-line text-sm text-ink-900 placeholder:text-ink-400 focus:border-brand-600 focus:ring-brand-600"
                                value={formTetapkan.data.alasan_pemilihan}
                                onChange={(e) => formTetapkan.setData('alasan_pemilihan', e.target.value)}
                                placeholder="Jelaskan dasar pertimbangan pemilihan vendor (garansi, pengalaman riwayat, kesesuaian spesifikasi, harga, termin)..."
                            />
                        </Field>

                        <Field label="Catatan / Arahan Pekerjaan untuk Teknisi" htmlFor="catatan_kasi_vendor" wajib error={formTetapkan.errors.catatan_kasi}>
                            <textarea
                                id="catatan_kasi_vendor"
                                rows={2}
                                required
                                className="block w-full rounded-lg border-line text-sm text-ink-900 placeholder:text-ink-400 focus:border-brand-600 focus:ring-brand-600"
                                value={formTetapkan.data.catatan_kasi}
                                onChange={(e) => formTetapkan.setData('catatan_kasi', e.target.value)}
                                placeholder="Instruksi koordinasi teknisi internal dengan vendor terpilih..."
                            />
                        </Field>
                    </div>

                    <div className="flex flex-wrap items-center justify-between gap-2 pt-1">
                        {!semuaPenetapanTerisi ? (
                            <span className="text-[11px] font-medium text-amber-800">
                                Pilih penawaran dan isi alasan pemilihan serta arahan teknisi untuk melanjutkan.
                            </span>
                        ) : (
                            <span />
                        )}
                        <PrimaryButton type="submit" disabled={formTetapkan.processing || !semuaPenetapanTerisi}>
                            {formTetapkan.processing ? 'Menetapkan...' : 'Tetapkan Vendor & Lanjutkan Pekerjaan'}
                        </PrimaryButton>
                    </div>
                </form>
            )}

            {/* Ringkasan Penetapan Jika Sudah Ditetapkan */}
            {ev && ev.status_evaluasi !== 'draft_penawaran' && (
                <div className="rounded-xl border border-emerald-200 bg-emerald-50/50 p-4 text-xs space-y-2">
                    <div className="flex flex-wrap items-center justify-between gap-2 border-b border-emerald-200/70 pb-2">
                        <span className="text-sm font-bold text-emerald-900">Vendor Terpilih: {ev.nama_vendor_terpilih}</span>
                        <span className="text-emerald-700">Ditetapkan: {ev.ditetapkan_pada}</span>
                    </div>
                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 pt-1">
                        <div>
                            <span className="font-semibold text-ink-700 block">Alasan Pemilihan Kasi:</span>
                            <p className="mt-0.5 text-ink-900 whitespace-pre-wrap">{ev.alasan_pemilihan}</p>
                        </div>
                        <div>
                            <span className="font-semibold text-ink-700 block">Arahan ke Teknisi:</span>
                            <p className="mt-0.5 text-ink-900 whitespace-pre-wrap">{ev.catatan_kasi}</p>
                        </div>
                    </div>
                </div>
            )}

            {/* 4. Form Evaluasi Hasil Pekerjaan Vendor (Hanya Setelah Pekerjaan Selesai) */}
            {ev?.bisa_evaluasi_hasil && (
                <form onSubmit={kirimEvaluasiHasil} className="rounded-xl border border-brand-300 bg-white p-5 space-y-4">
                    <div className="border-b border-line pb-3">
                        <h4 className="text-sm font-bold text-brand-800">
                            Evaluasi Hasil Pekerjaan Vendor ({ev.nama_vendor_terpilih})
                        </h4>
                        <p className="text-xs text-ink-500 mt-0.5">
                            Pekerjaan telah diselesaikan oleh teknisi. Lengkapi seluruh evaluasi kinerja vendor sebagai riwayat referensi transaksi berikutnya.
                        </p>
                    </div>

                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <Field label="Kesesuaian dengan Kebutuhan Awal" htmlFor="kesesuaian_kebutuhan" wajib error={formHasil.errors.kesesuaian_kebutuhan}>
                            <SelectInput
                                id="kesesuaian_kebutuhan"
                                className="block w-full h-10"
                                value={formHasil.data.kesesuaian_kebutuhan}
                                onChange={(e) => formHasil.setData('kesesuaian_kebutuhan', e.target.value)}
                            >
                                <option value="sesuai">Sesuai Kebutuhan</option>
                                <option value="sebagian_sesuai">Sebagian Sesuai</option>
                                <option value="tidak_sesuai">Tidak Sesuai</option>
                            </SelectInput>
                        </Field>

                        <Field label="Kualitas Hasil Pekerjaan" htmlFor="kualitas_pekerjaan" wajib error={formHasil.errors.kualitas_pekerjaan}>
                            <SelectInput
                                id="kualitas_pekerjaan"
                                className="block w-full h-10"
                                value={formHasil.data.kualitas_pekerjaan}
                                onChange={(e) => formHasil.setData('kualitas_pekerjaan', e.target.value)}
                            >
                                <option value="sangat_baik">Sangat Baik</option>
                                <option value="baik">Baik</option>
                                <option value="cukup">Cukup</option>
                                <option value="kurang">Kurang</option>
                            </SelectInput>
                        </Field>

                        <Field label="Ketepatan Waktu" htmlFor="ketepatan_waktu" wajib error={formHasil.errors.ketepatan_waktu}>
                            <SelectInput
                                id="ketepatan_waktu"
                                className="block w-full h-10"
                                value={formHasil.data.ketepatan_waktu}
                                onChange={(e) => formHasil.setData('ketepatan_waktu', e.target.value)}
                            >
                                <option value="lebih_cepat">Lebih Cepat dari Jadwal</option>
                                <option value="tepat_waktu">Tepat Waktu</option>
                                <option value="terlambat">Terlambat</option>
                            </SelectInput>
                        </Field>

                        <Field label="Kesesuaian Biaya dengan Penawaran" htmlFor="kesesuaian_biaya" wajib error={formHasil.errors.kesesuaian_biaya}>
                            <SelectInput
                                id="kesesuaian_biaya"
                                className="block w-full h-10"
                                value={formHasil.data.kesesuaian_biaya}
                                onChange={(e) => formHasil.setData('kesesuaian_biaya', e.target.value)}
                            >
                                <option value="sesuai_penawaran">Sesuai Penawaran</option>
                                <option value="lebih_hemat">Lebih Hemat</option>
                                <option value="melebihi_penawaran">Melebihi Penawaran</option>
                            </SelectInput>
                        </Field>
                    </div>

                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                        <Field label="Biaya Aktual (Rp)" htmlFor="hasil_biaya_aktual" wajib error={formHasil.errors.biaya_aktual}>
                            <TextInput
                                id="hasil_biaya_aktual"
                                type="number"
                                min="0"
                                required
                                className="block w-full h-10"
                                value={formHasil.data.biaya_aktual}
                                onChange={(e) => formHasil.setData('biaya_aktual', e.target.value)}
                            />
                        </Field>
                        <Field label="Kesesuaian Suku Cadang / Material" htmlFor="kesesuaian_material" wajib error={formHasil.errors.kesesuaian_material}>
                            <TextInput
                                id="kesesuaian_material"
                                required
                                className="block w-full h-10"
                                value={formHasil.data.kesesuaian_material}
                                onChange={(e) => formHasil.setData('kesesuaian_material', e.target.value)}
                                placeholder="Contoh: Suku cadang asli sesuai spek"
                            />
                        </Field>
                        <Field label="Garansi yang Direalisasikan" htmlFor="garansi_realisasi" wajib error={formHasil.errors.garansi_realisasi}>
                            <TextInput
                                id="garansi_realisasi"
                                required
                                className="block w-full h-10"
                                value={formHasil.data.garansi_realisasi}
                                onChange={(e) => formHasil.setData('garansi_realisasi', e.target.value)}
                                placeholder="Contoh: Kartu garansi 3 bulan"
                            />
                        </Field>
                    </div>

                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <Field label="Kelebihan Vendor" htmlFor="kelebihan_vendor" wajib error={formHasil.errors.kelebihan_vendor}>
                            <textarea
                                id="kelebihan_vendor"
                                rows={2}
                                required
                                className="block w-full rounded-lg border-line text-sm text-ink-900"
                                value={formHasil.data.kelebihan_vendor}
                                onChange={(e) => formHasil.setData('kelebihan_vendor', e.target.value)}
                                placeholder="Catat poin keunggulan vendor..."
                            />
                        </Field>
                        <Field label="Kekurangan Vendor" htmlFor="kekurangan_vendor" wajib error={formHasil.errors.kekurangan_vendor}>
                            <textarea
                                id="kekurangan_vendor"
                                rows={2}
                                required
                                className="block w-full rounded-lg border-line text-sm text-ink-900"
                                value={formHasil.data.kekurangan_vendor}
                                onChange={(e) => formHasil.setData('kekurangan_vendor', e.target.value)}
                                placeholder="Catat poin kekurangan (atau isi 'Tidak ada')..."
                            />
                        </Field>
                    </div>

                    <Field label="Catatan Evaluasi Kasi" htmlFor="catatan_evaluasi" wajib error={formHasil.errors.catatan_evaluasi}>
                        <textarea
                            id="catatan_evaluasi"
                            rows={2}
                            required
                            className="block w-full rounded-lg border-line text-sm text-ink-900"
                            value={formHasil.data.catatan_evaluasi}
                            onChange={(e) => formHasil.setData('catatan_evaluasi', e.target.value)}
                            placeholder="Ringkasan penilaian kinerja vendor..."
                        />
                    </Field>

                    <Field label="Bukti Hasil Pekerjaan (JPG, PNG, WEBP, PDF maks. 5 MB)" htmlFor="bukti_hasil" wajib error={formHasil.errors.bukti_hasil}>
                        <input
                            id="bukti_hasil"
                            type="file"
                            required
                            accept=".jpg,.jpeg,.png,.webp,.pdf"
                            onChange={(e) => formHasil.setData('bukti_hasil', e.target.files?.[0] ?? null)}
                            className="block w-full text-xs text-ink-700 file:mr-3 file:rounded-lg file:border-0 file:bg-brand-50 file:px-3 file:py-2 file:text-xs file:font-semibold file:text-brand-700 hover:file:bg-brand-100"
                        />
                    </Field>

                    <div className="flex flex-wrap items-center justify-between gap-2 pt-1">
                        {!semuaEvaluasiHasilTerisi ? (
                            <span className="text-[11px] text-amber-700 font-medium">
                                Lengkapi seluruh kolom evaluasi dan unggah bukti hasil pekerjaan agar tombol simpan aktif.
                            </span>
                        ) : (
                            <span />
                        )}
                        <PrimaryButton type="submit" disabled={formHasil.processing || !semuaEvaluasiHasilTerisi}>
                            {formHasil.processing ? 'Menyimpan...' : 'Simpan Evaluasi Hasil Vendor'}
                        </PrimaryButton>
                    </div>
                </form>
            )}

            {/* 5. Tampilan Read-Only Evaluasi Hasil Jika Sudah Selesai Dievaluasi */}
            {ev?.evaluasi_hasil && (
                <div className="rounded-xl border border-line bg-surface p-4 text-xs space-y-2">
                    <div className="flex flex-wrap items-center justify-between gap-2 border-b border-line pb-2">
                        <span className="font-bold text-ink-900">Arsip Evaluasi Hasil Vendor</span>
                        <span className="text-ink-500">Oleh {ev.evaluasi_hasil.evaluator_nama} · {ev.evaluasi_hasil.dievaluasi_pada}</span>
                    </div>
                    <div className="grid grid-cols-1 gap-2 sm:grid-cols-2">
                        <span>Kesesuaian kebutuhan: <strong>{ev.evaluasi_hasil.kesesuaian_kebutuhan_label}</strong></span>
                        <span>Kualitas pekerjaan: <strong>{ev.evaluasi_hasil.kualitas_pekerjaan_label}</strong></span>
                        <span>Ketepatan waktu: <strong>{ev.evaluasi_hasil.ketepatan_waktu_label}</strong></span>
                        <span>Kesesuaian biaya: <strong>{ev.evaluasi_hasil.kesesuaian_biaya_label} ({formatRupiah(ev.evaluasi_hasil.biaya_aktual)})</strong></span>
                        <span>Material/suku cadang: <strong>{ev.evaluasi_hasil.kesesuaian_material || '-'}</strong></span>
                        <span>Garansi realisasi: <strong>{ev.evaluasi_hasil.garansi_realisasi || '-'}</strong></span>
                    </div>
                    {ev.evaluasi_hasil.kelebihan_vendor && (
                        <p><strong>Kelebihan:</strong> {ev.evaluasi_hasil.kelebihan_vendor}</p>
                    )}
                    {ev.evaluasi_hasil.kekurangan_vendor && (
                        <p><strong>Kekurangan:</strong> {ev.evaluasi_hasil.kekurangan_vendor}</p>
                    )}
                    {ev.evaluasi_hasil.catatan_evaluasi && (
                        <p><strong>Catatan Evaluasi:</strong> {ev.evaluasi_hasil.catatan_evaluasi}</p>
                    )}
                    {ev.evaluasi_hasil.bukti_url && (
                        <a
                            href={ev.evaluasi_hasil.bukti_url}
                            target="_blank"
                            rel="noopener noreferrer"
                            className="inline-block font-semibold text-brand-700 hover:underline"
                        >
                            Lihat Bukti Hasil Pekerjaan ↗
                        </a>
                    )}
                </div>
            )}

            <ModalVendorBaru
                show={modalVendorBaruBuka}
                onClose={() => {
                    setModalVendorBaruBuka(false);
                    setDraftNamaVendorBaru('');
                }}
                onCreated={handleVendorBaruTerbuat}
                existingVendors={vendors}
                initialName={draftNamaVendorBaru}
            />
        </div>
    );
}
