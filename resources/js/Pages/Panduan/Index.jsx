import Modal from '@/Components/Modal';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import Alert from '@/Components/ui/Alert';
import Badge from '@/Components/ui/Badge';
import Card, { IsiKartu } from '@/Components/ui/Card';
import ConfirmDialog from '@/Components/ui/ConfirmDialog';
import Field from '@/Components/ui/Field';
import PageHeader from '@/Components/ui/PageHeader';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, router, useForm } from '@inertiajs/react';
import { useEffect, useState } from 'react';

export default function Index({ daftarPanduan = [], peranAktifDefault = 'operator', bolehEdit = false }) {
    const cariDariUrl = () => {
        if (typeof window === 'undefined') return peranAktifDefault;
        const param = new URLSearchParams(window.location.search).get('peran');
        if (param && daftarPanduan.some((p) => p.kode === param)) {
            return param;
        }
        return peranAktifDefault;
    };

    const [peranTerpilih, setPeranTerpilih] = useState(cariDariUrl);
    const [modalEditBuka, setModalEditBuka] = useState(false);
    const [konfirmasiResetBuka, setKonfirmasiResetBuka] = useState(false);
    const [sedangReset, setSedangReset] = useState(false);

    const panduanAktif =
        daftarPanduan.find((p) => p.kode === peranTerpilih) || daftarPanduan[0] || null;

    const formEdit = useForm({
        judul: '',
        ringkasan: '',
        langkah: [''],
        catatan: '',
    });

    useEffect(() => {
        if (!daftarPanduan.some((p) => p.kode === peranTerpilih) && daftarPanduan[0]) {
            setPeranTerpilih(daftarPanduan[0].kode);
        }
    }, [daftarPanduan]);

    const bukaModalEdit = () => {
        if (!panduanAktif) return;
        formEdit.clearErrors();
        formEdit.setData({
            judul: panduanAktif.judul || '',
            ringkasan: panduanAktif.ringkasan || '',
            langkah:
                Array.isArray(panduanAktif.langkah) && panduanAktif.langkah.length > 0
                    ? [...panduanAktif.langkah]
                    : [''],
            catatan: panduanAktif.catatan || '',
        });
        setModalEditBuka(true);
    };

    const tambahLangkah = () => {
        formEdit.setData('langkah', [...formEdit.data.langkah, '']);
    };

    const ubahLangkah = (idx, val) => {
        const baru = [...formEdit.data.langkah];
        baru[idx] = val;
        formEdit.setData('langkah', baru);
    };

    const hapusLangkah = (idx) => {
        if (formEdit.data.langkah.length <= 1) return;
        formEdit.setData(
            'langkah',
            formEdit.data.langkah.filter((_, i) => i !== idx)
        );
    };

    const simpanPerubahan = (e) => {
        e.preventDefault();
        if (!panduanAktif) return;

        formEdit.put(route('panduan.update', panduanAktif.kode), {
            preserveScroll: true,
            onSuccess: () => {
                setModalEditBuka(false);
            },
        });
    };

    const eksekusiReset = () => {
        if (!panduanAktif) return;
        router.post(
            route('panduan.reset', panduanAktif.kode),
            {},
            {
                preserveScroll: true,
                onStart: () => setSedangReset(true),
                onFinish: () => {
                    setSedangReset(false);
                    setKonfirmasiResetBuka(false);
                },
            }
        );
    };

    return (
        <AuthenticatedLayout>
            <Head title="Panduan Penggunaan" />

            <PageHeader
                breadcrumb={['FTI', 'Panduan penggunaan']}
                judul="Panduan penggunaan sistem"
                deskripsi="Acuan alur kerja dan langkah penggunaan SIM Aset Tetap FTI Universitas Andalas untuk seluruh 8 peran resmi."
            >
                {bolehEdit && panduanAktif && (
                    <div className="flex flex-wrap items-center gap-2">
                        {panduanAktif.is_kustom && (
                            <SecondaryButton
                                type="button"
                                onClick={() => setKonfirmasiResetBuka(true)}
                            >
                                Kembalikan standar
                            </SecondaryButton>
                        )}
                        <PrimaryButton type="button" onClick={bukaModalEdit}>
                            Edit panduan peran ini
                        </PrimaryButton>
                    </div>
                )}
            </PageHeader>

            {/* Ringkasan Alur Persetujuan Berjenjang */}
            <div className="mb-6">
                <Alert nada="info">
                    <strong>Alur Persetujuan &amp; Disposisi Resmi FTI UNAND:</strong>{' '}
                    Pegawai/Dosen (opsional tampungan) → Ketua Departemen (Pemohon) → Dekan (Pimpinan 1) → Wakil Dekan II (Pimpinan 2) → Kepala Kantor → Kasi Keuangan &amp; Aset (Disposisi) → Operator Aset Fakultas (Eksekusi &amp; BAST).
                </Alert>
            </div>

            <div className="grid gap-6 lg:grid-cols-12">
                {/* Daftar 8 Peran */}
                <div className="lg:col-span-4">
                    <Card judul="Pilih panduan peran" deskripsi="Klik peran untuk membaca langkah kerjanya.">
                        <div className="divide-y divide-line px-3 pb-3 pt-2">
                            {daftarPanduan.map((item) => {
                                const aktif = item.kode === panduanAktif?.kode;
                                return (
                                    <button
                                        key={item.kode}
                                        type="button"
                                        onClick={() => setPeranTerpilih(item.kode)}
                                        className={`flex w-full items-center justify-between gap-2 rounded-lg px-3 py-3 text-left text-sm transition ${
                                            aktif
                                                ? 'bg-brand-50 font-semibold text-brand-800'
                                                : 'text-ink-700 hover:bg-surface'
                                        }`}
                                    >
                                        <span className="truncate">{item.label}</span>
                                        <div className="flex shrink-0 items-center gap-1.5">
                                            {item.kode === peranAktifDefault && (
                                                <Badge nada="sukses">Peran Anda</Badge>
                                            )}
                                            {item.is_kustom && (
                                                <Badge nada="info">Diedit</Badge>
                                            )}
                                        </div>
                                    </button>
                                );
                            })}
                        </div>
                    </Card>
                </div>

                {/* Isi Panduan Peran Terpilih */}
                <div className="lg:col-span-8">
                    {panduanAktif && (
                        <Card>
                            <IsiKartu className="space-y-6">
                                <div className="flex flex-wrap items-start justify-between gap-3 border-b border-line pb-4">
                                    <div>
                                        <div className="flex flex-wrap items-center gap-2">
                                            <Badge nada="netral">{panduanAktif.label}</Badge>
                                            {panduanAktif.is_kustom && (
                                                <Badge nada="info">Panduan Kustom Operator</Badge>
                                            )}
                                        </div>
                                        <h2 className="mt-2 text-xl font-bold text-ink-900">
                                            {panduanAktif.judul}
                                        </h2>
                                        {panduanAktif.diperbarui_pada && (
                                            <p className="mt-1 text-xs text-ink-500">
                                                Terakhir diperbarui oleh {panduanAktif.diperbarui_oleh} pada {panduanAktif.diperbarui_pada}
                                            </p>
                                        )}
                                    </div>
                                </div>

                                <div>
                                    <h3 className="text-xs font-semibold uppercase tracking-wider text-ink-500">
                                        Ringkasan Tugas &amp; Wewenang
                                    </h3>
                                    <p className="mt-1.5 text-sm leading-relaxed text-ink-700">
                                        {panduanAktif.ringkasan}
                                    </p>
                                </div>

                                <div>
                                    <h3 className="text-xs font-semibold uppercase tracking-wider text-ink-500 mb-3">
                                        Langkah Penggunaan Sistem
                                    </h3>
                                    <ol className="space-y-3">
                                        {(panduanAktif.langkah || []).map((teks, idx) => (
                                            <li
                                                key={idx}
                                                className="flex items-start gap-3 rounded-lg border border-line bg-surface/50 p-3.5"
                                            >
                                                <span className="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-brand-700 text-xs font-bold text-white">
                                                    {idx + 1}
                                                </span>
                                                <p className="text-sm leading-relaxed text-ink-800">
                                                    {teks}
                                                </p>
                                            </li>
                                        ))}
                                    </ol>
                                </div>

                                {panduanAktif.catatan && (
                                    <div className="rounded-lg border border-amber-200 bg-amber-50/70 p-4">
                                        <h4 className="text-xs font-bold uppercase tracking-wider text-amber-900">
                                            Catatan Penting
                                        </h4>
                                        <p className="mt-1 text-sm leading-relaxed text-amber-950">
                                            {panduanAktif.catatan}
                                        </p>
                                    </div>
                                )}
                            </IsiKartu>
                        </Card>
                    )}
                </div>
            </div>

            {/* Modal Edit Panduan (Khusus Operator) */}
            <Modal show={modalEditBuka} onClose={() => setModalEditBuka(false)} maxWidth="3xl">
                {panduanAktif && (
                    <form onSubmit={simpanPerubahan} className="p-6">
                        <div className="flex items-center justify-between border-b border-line pb-4">
                            <div>
                                <h3 className="text-lg font-bold text-ink-900">
                                    Edit Panduan — {panduanAktif.label}
                                </h3>
                                <p className="mt-0.5 text-xs text-ink-500">
                                    Perubahan akan langsung terlihat oleh seluruh pengguna yang membuka halaman panduan.
                                </p>
                            </div>
                            <button
                                type="button"
                                onClick={() => setModalEditBuka(false)}
                                className="text-lg text-ink-400 hover:text-ink-700"
                            >
                                ✕
                            </button>
                        </div>

                        <div className="mt-4 max-h-[68vh] space-y-4 overflow-y-auto pr-1 text-sm">
                            <Field label="Judul Panduan *" wajib error={formEdit.errors.judul}>
                                <TextInput
                                    value={formEdit.data.judul}
                                    onChange={(e) => formEdit.setData('judul', e.target.value)}
                                    className="w-full text-sm"
                                />
                            </Field>

                            <Field label="Ringkasan Tugas & Wewenang *" wajib error={formEdit.errors.ringkasan}>
                                <textarea
                                    rows={3}
                                    value={formEdit.data.ringkasan}
                                    onChange={(e) => formEdit.setData('ringkasan', e.target.value)}
                                    className="w-full rounded-lg border-line text-sm text-ink-900 focus:border-brand-600 focus:ring-brand-600"
                                />
                            </Field>

                            <div>
                                <div className="mb-2 flex items-center justify-between">
                                    <label className="text-xs font-semibold uppercase tracking-wider text-ink-700">
                                        Langkah Penggunaan ({formEdit.data.langkah.length} langkah) *
                                    </label>
                                    <SecondaryButton
                                        type="button"
                                        onClick={tambahLangkah}
                                        className="!px-2.5 !py-1 text-xs"
                                    >
                                        + Tambah Langkah
                                    </SecondaryButton>
                                </div>

                                <div className="space-y-2.5">
                                    {formEdit.data.langkah.map((item, idx) => (
                                        <div key={idx} className="flex items-start gap-2">
                                            <span className="mt-2 flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-surface text-xs font-bold text-ink-700 border border-line">
                                                {idx + 1}
                                            </span>
                                            <div className="flex-1">
                                                <textarea
                                                    rows={2}
                                                    value={item}
                                                    onChange={(e) => ubahLangkah(idx, e.target.value)}
                                                    placeholder={`Tuliskan langkah ke-${idx + 1}...`}
                                                    className="w-full rounded-lg border-line text-sm text-ink-900 focus:border-brand-600 focus:ring-brand-600"
                                                />
                                                {formEdit.errors[`langkah.${idx}`] && (
                                                    <p className="mt-1 text-xs text-rose-600">
                                                        {formEdit.errors[`langkah.${idx}`]}
                                                    </p>
                                                )}
                                            </div>
                                            {formEdit.data.langkah.length > 1 && (
                                                <button
                                                    type="button"
                                                    onClick={() => hapusLangkah(idx)}
                                                    className="mt-2 rounded px-2 py-1 text-xs font-semibold text-rose-600 hover:bg-rose-50"
                                                >
                                                    Hapus
                                                </button>
                                            )}
                                        </div>
                                    ))}
                                </div>
                            </div>

                            <Field label="Catatan Penting (Opsional)" error={formEdit.errors.catatan}>
                                <textarea
                                    rows={2}
                                    value={formEdit.data.catatan}
                                    onChange={(e) => formEdit.setData('catatan', e.target.value)}
                                    placeholder="Catatan tambahan atau aturan khusus untuk peran ini..."
                                    className="w-full rounded-lg border-line text-sm text-ink-900 focus:border-brand-600 focus:ring-brand-600"
                                />
                            </Field>
                        </div>

                        <div className="mt-6 flex justify-end gap-3 border-t border-line pt-4">
                            <SecondaryButton
                                type="button"
                                onClick={() => setModalEditBuka(false)}
                                disabled={formEdit.processing}
                            >
                                Batal
                            </SecondaryButton>
                            <PrimaryButton type="submit" disabled={formEdit.processing}>
                                {formEdit.processing ? 'Menyimpan...' : 'Simpan Perubahan'}
                            </PrimaryButton>
                        </div>
                    </form>
                )}
            </Modal>

            <ConfirmDialog
                show={konfirmasiResetBuka}
                judul="Kembalikan panduan ke isi standar?"
                pesan={
                    panduanAktif
                        ? `Seluruh suntingan kustom pada panduan "${panduanAktif.label}" akan dihapus dan dikembalikan ke teks panduan standar sistem.`
                        : ''
                }
                labelKonfirmasi="Ya, Kembalikan Standar"
                memproses={sedangReset}
                onKonfirmasi={eksekusiReset}
                onTutup={() => setKonfirmasiResetBuka(false)}
            />
        </AuthenticatedLayout>
    );
}
