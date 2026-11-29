import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import Alert from '@/Components/ui/Alert';
import Badge from '@/Components/ui/Badge';
import Card, { IsiKartu } from '@/Components/ui/Card';
import ConfirmDialog from '@/Components/ui/ConfirmDialog';
import DataTable from '@/Components/ui/DataTable';
import EmptyState from '@/Components/ui/EmptyState';
import Field from '@/Components/ui/Field';
import InfoList from '@/Components/ui/InfoList';
import PageHeader from '@/Components/ui/PageHeader';
import SelectInput from '@/Components/ui/SelectInput';
import TautanAksi from '@/Components/ui/TautanAksi';
import TombolLink from '@/Components/ui/TombolLink';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, useForm } from '@inertiajs/react';
import { useRef, useState } from 'react';

function formatRupiah(angka) {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: 0,
        maximumFractionDigits: 0,
    }).format(angka || 0);
}

function formatUkuranBerkas(bytes) {
    if (!bytes || bytes === 0) return '0 B';
    const k = 1024;
    const sizes = ['B', 'KB', 'MB', 'GB'];
    const i = Math.floor(Math.log(bytes) / Math.log(k));
    return parseFloat((bytes / Math.pow(k, i)).toFixed(1)) + ' ' + sizes[i];
}

export default function Index({
    pegawai,
    kepalaUnit,
    kategoriAset = [],
    ruanganUnit = [],
    asetUnit = [],
    riwayatUsulan = [],
}) {
    const berkasInputRef = useRef(null);
    const [jenisForm, setJenisForm] = useState('pengadaan');
    const [konfirmasiKirim, setKonfirmasiKirim] = useState(null);

    // Form Usulan Pengadaan ke Kepala Unit (SAMA PERSIS dengan Form Pengajuan Pengadaan)
    const formPengadaan = useForm({
        perihal: '',
        sumber_dana: 'RKAT FTI 2026',
        id_ruangan: '',
        alasan: '',
        items: [
            {
                id_kategori: kategoriAset[0]?.id_kategori ? String(kategoriAset[0].id_kategori) : '',
                nama_barang: '',
                spesifikasi: '',
                jumlah: 1,
                harga_satuan: '',
            },
        ],
        lampiran: [],
    });

    // Form Usulan Perbaikan ke Kepala Unit
    const formPerbaikan = useForm({
        id_aset: '',
        tingkat_kerusakan: 'kurang_baik',
        deskripsi_kerusakan: '',
        lokasi_fisik: '',
    });

    const tambahBarang = () => {
        formPengadaan.setData('items', [
            ...formPengadaan.data.items,
            {
                id_kategori: kategoriAset[0]?.id_kategori ? String(kategoriAset[0].id_kategori) : '',
                nama_barang: '',
                spesifikasi: '',
                jumlah: 1,
                harga_satuan: '',
            },
        ]);
    };

    const hapusBarang = (indeks) => {
        if (formPengadaan.data.items.length <= 1) return;
        formPengadaan.setData(
            'items',
            formPengadaan.data.items.filter((_, i) => i !== indeks)
        );
    };

    const perbaruiBarang = (indeks, kolom, nilai) => {
        const itemBaru = [...formPengadaan.data.items];
        itemBaru[indeks] = {
            ...itemBaru[indeks],
            [kolom]: nilai,
        };
        formPengadaan.setData('items', itemBaru);
    };

    const handlePilihBerkas = (e) => {
        const berkasBaru = Array.from(e.target.files || []);
        if (berkasBaru.length > 0) {
            formPengadaan.setData('lampiran', [...formPengadaan.data.lampiran, ...berkasBaru]);
        }
        if (berkasInputRef.current) {
            berkasInputRef.current.value = '';
        }
    };

    const hapusBerkas = (indeks) => {
        formPengadaan.setData(
            'lampiran',
            formPengadaan.data.lampiran.filter((_, i) => i !== indeks)
        );
    };

    const kirimUsulanPengadaan = (e) => {
        e.preventDefault();
        setKonfirmasiKirim('pengadaan');
    };

    const eksekusiKirimPengadaan = () => {
        formPengadaan.post(route('pegawai.usulan.pengadaan.store'), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                setKonfirmasiKirim(null);
                formPengadaan.reset();
            },
            onError: () => setKonfirmasiKirim(null),
        });
    };

    const kirimUsulanPerbaikan = (e) => {
        e.preventDefault();
        setKonfirmasiKirim('perbaikan');
    };

    const eksekusiKirimPerbaikan = () => {
        formPerbaikan.post(route('pegawai.usulan.perbaikan.store'), {
            preserveScroll: true,
            onSuccess: () => {
                setKonfirmasiKirim(null);
                formPerbaikan.reset();
            },
            onError: () => setKonfirmasiKirim(null),
        });
    };

    // Perhitungan ringkasan real-time
    const totalUnit = formPengadaan.data.items.reduce(
        (total, item) => total + (parseInt(item.jumlah, 10) || 0),
        0
    );
    const totalEstimasi = formPengadaan.data.items.reduce((total, item) => {
        const jumlah = parseInt(item.jumlah, 10) || 0;
        const harga = parseFloat(item.harga_satuan) || 0;
        return total + jumlah * harga;
    }, 0);

    const ruanganTerpilih = ruanganUnit.find(
        (r) => String(r.id_ruangan) === String(formPengadaan.data.id_ruangan)
    );

    const langkah1Lengkap = Boolean(
        formPengadaan.data.perihal?.trim() &&
            formPengadaan.data.sumber_dana?.trim() &&
            formPengadaan.data.alasan?.trim() &&
            formPengadaan.data.items &&
            formPengadaan.data.items.length > 0 &&
            formPengadaan.data.items.some(
                (item) =>
                    item.id_kategori &&
                    item.nama_barang?.trim() &&
                    item.spesifikasi?.trim() &&
                    parseInt(item.jumlah, 10) >= 1 &&
                    parseFloat(item.harga_satuan) > 0
            )
    );

    const langkah2Lengkap = Boolean(formPengadaan.data.lampiran && formPengadaan.data.lampiran.length > 0);
    const langkah3Siap = langkah1Lengkap;

    const kolomRiwayat = [
        {
            judul: 'Nomor & Jenis',
            render: (b) => (
                <div>
                    <p className="font-mono text-sm font-semibold text-ink-900">{b.nomor_pengajuan}</p>
                    <Badge nada={b.jenis_pengajuan === 'pengadaan' ? 'info' : 'peringatan'} className="mt-0.5">
                        {b.jenis_label}
                    </Badge>
                </div>
            ),
        },
        { kunci: 'tanggal_pengajuan', judul: 'Tanggal Usulan', className: 'whitespace-nowrap text-xs text-ink-600' },
        { kunci: 'perihal', judul: 'Perihal Usulan', className: 'text-sm text-ink-800' },
        {
            judul: 'Estimasi',
            render: (b) => (
                <span className="text-sm font-medium text-ink-900">
                    {b.jenis_pengajuan === 'pengadaan' ? formatRupiah(b.total_estimasi) : '-'}
                </span>
            ),
        },
        {
            judul: 'Penampung / Pengaju Unit',
            render: (b) => <span className="text-xs font-medium text-ink-700">{b.penanggung_jawab_usulan}</span>,
        },
        {
            judul: 'Status Usulan',
            render: (b) => <Badge nada={b.status_nada}>{b.status_label}</Badge>,
        },
        {
            judul: 'Aksi',
            className: 'text-right whitespace-nowrap',
            render: (b) => (
                <TautanAksi href={route('pegawai.riwayat-pengajuan.show', b.id_pengajuan)}>
                    Detail &rarr;
                </TautanAksi>
            ),
        },
    ];

    return (
        <AuthenticatedLayout>
            <Head title="Usulan Aset ke Kepala Unit" />

            <PageHeader
                breadcrumb={['FTI', 'Usulan aset ke unit']}
                judul="Usulan pengadaan & perbaikan aset ke Kepala Unit"
                deskripsi="Pengusulan kebutuhan aset baru atau perbaikan aset kepada Kepala Unit / Departemen untuk ditampung dan diajukan ke tingkat Fakultas."
            >
                <div className="flex items-center gap-2">
                    <button
                        type="button"
                        onClick={() => setJenisForm('pengadaan')}
                        className={`rounded-lg px-3.5 py-2 text-xs font-semibold transition ${
                            jenisForm === 'pengadaan'
                                ? 'bg-brand-600 text-white shadow-sm'
                                : 'border border-line bg-white text-ink-700 hover:bg-surface'
                        }`}
                    >
                        Usulan Pengadaan
                    </button>
                    <button
                        type="button"
                        onClick={() => setJenisForm('perbaikan')}
                        className={`rounded-lg px-3.5 py-2 text-xs font-semibold transition ${
                            jenisForm === 'perbaikan'
                                ? 'bg-brand-600 text-white shadow-sm'
                                : 'border border-line bg-white text-ink-700 hover:bg-surface'
                        }`}
                    >
                        Usulan Perbaikan
                    </button>
                </div>
            </PageHeader>

            {/* Indikator Sub-Langkah Pengajuan (Sama persis dengan Pengajuan Pengadaan) */}
            {jenisForm === 'pengadaan' && (
                <div className="mb-6 rounded-kartu border border-line bg-white p-4">
                    <div className="flex flex-wrap items-center justify-between gap-3 text-sm">
                        <div className="flex items-center gap-2">
                            {langkah1Lengkap ? (
                                <span className="flex h-6 w-6 items-center justify-center rounded-full bg-brand-600 text-white">
                                    <svg
                                        className="h-3.5 w-3.5 stroke-[2.5]"
                                        viewBox="0 0 24 24"
                                        fill="none"
                                        stroke="currentColor"
                                    >
                                        <path strokeLinecap="round" strokeLinejoin="round" d="M4.5 12.75l6 6 9-13.5" />
                                    </svg>
                                </span>
                            ) : (
                                <span className="flex h-6 w-6 items-center justify-center rounded-full bg-brand-600 text-xs font-bold text-white">
                                    1
                                </span>
                            )}
                            <span className={`font-semibold ${langkah1Lengkap ? 'text-ink-900' : 'text-brand-700'}`}>
                                Isi kebutuhan
                            </span>
                        </div>

                        <span className={langkah1Lengkap ? 'text-brand-600' : 'text-ink-300'}>→</span>

                        <div className="flex items-center gap-2">
                            {langkah2Lengkap ? (
                                <span className="flex h-6 w-6 items-center justify-center rounded-full bg-brand-600 text-white">
                                    <svg
                                        className="h-3.5 w-3.5 stroke-[2.5]"
                                        viewBox="0 0 24 24"
                                        fill="none"
                                        stroke="currentColor"
                                    >
                                        <path strokeLinecap="round" strokeLinejoin="round" d="M4.5 12.75l6 6 9-13.5" />
                                    </svg>
                                </span>
                            ) : (
                                <span
                                    className={`flex h-6 w-6 items-center justify-center rounded-full text-xs font-bold ${
                                        langkah1Lengkap ? 'bg-brand-100 text-brand-800' : 'bg-surface text-ink-400'
                                    }`}
                                >
                                    2
                                </span>
                            )}
                            <span
                                className={`font-medium ${
                                    langkah2Lengkap
                                        ? 'font-semibold text-ink-900'
                                        : langkah1Lengkap
                                          ? 'text-ink-700'
                                          : 'text-ink-400'
                                }`}
                            >
                                Lampirkan dokumen
                            </span>
                        </div>

                        <span className={langkah3Siap ? 'text-brand-600' : 'text-ink-300'}>→</span>

                        <div className="flex items-center gap-2">
                            <span
                                className={`flex h-6 w-6 items-center justify-center rounded-full text-xs font-bold ${
                                    langkah3Siap ? 'bg-brand-600 text-white' : 'bg-surface text-ink-400'
                                }`}
                            >
                                3
                            </span>
                            <span
                                className={`font-medium ${
                                    langkah3Siap ? 'font-semibold text-ink-900' : 'text-ink-400'
                                }`}
                            >
                                Kirim ke Kepala Unit
                            </span>
                        </div>
                    </div>
                </div>
            )}

            <div className="grid grid-cols-1 items-start gap-6 lg:grid-cols-12">
                {/* Kolom Kiri: Formulir Utama (8 Kolom) */}
                <div className="space-y-6 lg:col-span-8">
                    {jenisForm === 'pengadaan' ? (
                        <form onSubmit={kirimUsulanPengadaan} className="space-y-6">
                            {/* 1. Kartu Informasi Kebutuhan (Sama persis dengan Pengajuan Pengadaan) */}
                            <Card
                                judul="Informasi kebutuhan"
                                deskripsi="Identitas pengusul, unit kerja, sumber pendanaan usulan, dan alasan pengadaan aset."
                            >
                                <IsiKartu className="space-y-4">
                                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                        <Field label="Nama pengusul" htmlFor="nama_pemohon">
                                            <TextInput
                                                id="nama_pemohon"
                                                value={
                                                    pegawai?.nama_lengkap +
                                                    (pegawai?.nip && pegawai?.nip !== '-'
                                                        ? ` (NIP: ${pegawai.nip})`
                                                        : '')
                                                }
                                                disabled
                                                className="w-full cursor-not-allowed bg-surface text-ink-600"
                                            />
                                        </Field>

                                        <Field label="Unit kerja pengusul" htmlFor="unit_pengusul">
                                            <TextInput
                                                id="unit_pengusul"
                                                value={pegawai?.unit_nama ?? ''}
                                                disabled
                                                className="w-full cursor-not-allowed bg-surface text-ink-600"
                                            />
                                        </Field>
                                    </div>

                                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                        <Field
                                            label="Perihal pengadaan"
                                            htmlFor="perihal"
                                            error={formPengadaan.errors.perihal}
                                            petunjuk="Ringkasan singkat usulan pengadaan"
                                        >
                                            <TextInput
                                                id="perihal"
                                                value={formPengadaan.data.perihal}
                                                onChange={(e) => formPengadaan.setData('perihal', e.target.value)}
                                                placeholder="Contoh: Pengadaan Komputer PC Laboratorium Jaringan"
                                                className="w-full"
                                                required
                                            />
                                        </Field>

                                        <Field
                                            label="Sumber dana usulan"
                                            htmlFor="sumber_dana"
                                            error={formPengadaan.errors.sumber_dana}
                                            petunjuk="Pagu anggaran yang direncanakan"
                                        >
                                            <TextInput
                                                id="sumber_dana"
                                                value={formPengadaan.data.sumber_dana}
                                                onChange={(e) => formPengadaan.setData('sumber_dana', e.target.value)}
                                                placeholder="Contoh: RKAT FTI 2026 / BOPTN"
                                                className="w-full"
                                            />
                                        </Field>
                                    </div>

                                    <Field
                                        label="Lokasi tujuan penempatan (opsional)"
                                        htmlFor="id_ruangan"
                                        error={formPengadaan.errors.id_ruangan}
                                        petunjuk="Pilih ruangan tempat aset akan ditempatkan setelah diadakan"
                                    >
                                        <SelectInput
                                            id="id_ruangan"
                                            value={formPengadaan.data.id_ruangan}
                                            onChange={(e) => formPengadaan.setData('id_ruangan', e.target.value)}
                                            className="w-full"
                                        >
                                            <option value="">-- Pilih ruangan tujuan (opsional) --</option>
                                            {ruanganUnit.map((r) => (
                                                <option key={r.id_ruangan} value={r.id_ruangan}>
                                                    {r.nomor_ruangan} - {r.nama_ruangan}
                                                </option>
                                            ))}
                                        </SelectInput>
                                    </Field>

                                    <Field
                                        label="Alasan dan manfaat pengadaan"
                                        htmlFor="alasan"
                                        error={formPengadaan.errors.alasan}
                                        petunjuk="Jelaskan urgensi kebutuhan, kondisi aset saat ini, dan manfaat langsung pengadaan"
                                    >
                                        <textarea
                                            id="alasan"
                                            value={formPengadaan.data.alasan}
                                            onChange={(e) => formPengadaan.setData('alasan', e.target.value)}
                                            rows={3}
                                            placeholder="Jelaskan latar belakang, urgensi pengadaan barang, serta dampak operasional bagi unit kerja..."
                                            className="w-full rounded-lg border-line text-sm text-ink-900 placeholder:text-ink-400 focus:border-brand-600 focus:ring-brand-600"
                                            required
                                        />
                                    </Field>
                                </IsiKartu>
                            </Card>

                            {/* 2. Kartu Rincian Barang yang Diusulkan (Sama persis dengan Pengajuan Pengadaan) */}
                            <Card
                                judul="Rincian barang yang diusulkan"
                                deskripsi="Daftar spesifikasi teknis barang, jumlah unit, dan estimasi harga satuan."
                            >
                                <IsiKartu className="space-y-5">
                                    {formPengadaan.errors.items && (
                                        <Alert nada="bahaya" className="mb-2">
                                            {formPengadaan.errors.items}
                                        </Alert>
                                    )}

                                    {formPengadaan.data.items.map((item, index) => (
                                        <div
                                            key={index}
                                            className="rounded-lg border border-line bg-surface/30 p-4 transition hover:border-brand-200"
                                        >
                                            <div className="mb-3 flex items-center justify-between border-b border-line pb-2">
                                                <div className="flex items-center gap-2">
                                                    <span className="flex h-5 w-5 items-center justify-center rounded-full bg-brand-600 text-xs font-semibold text-white">
                                                        {index + 1}
                                                    </span>
                                                    <span className="text-sm font-semibold text-ink-900">
                                                        Barang #{index + 1}
                                                    </span>
                                                </div>

                                                {formPengadaan.data.items.length > 1 && (
                                                    <button
                                                        type="button"
                                                        onClick={() => hapusBarang(index)}
                                                        className="text-xs font-medium text-bahaya-600 transition hover:underline"
                                                    >
                                                        Hapus barang
                                                    </button>
                                                )}
                                            </div>

                                            <div className="space-y-3">
                                                <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                                    <Field
                                                        label="Kategori aset"
                                                        error={formPengadaan.errors[`items.${index}.id_kategori`]}
                                                    >
                                                        <SelectInput
                                                            value={item.id_kategori}
                                                            onChange={(e) =>
                                                                perbaruiBarang(index, 'id_kategori', e.target.value)
                                                            }
                                                            className="w-full"
                                                        >
                                                            <option value="">-- Pilih kategori aset --</option>
                                                            {kategoriAset.map((k) => (
                                                                <option key={k.id_kategori} value={k.id_kategori}>
                                                                    {k.kode_kategori} - {k.nama_kategori}
                                                                </option>
                                                            ))}
                                                        </SelectInput>
                                                    </Field>

                                                    <Field
                                                        label="Nama barang"
                                                        error={formPengadaan.errors[`items.${index}.nama_barang`]}
                                                    >
                                                        <TextInput
                                                            value={item.nama_barang}
                                                            onChange={(e) =>
                                                                perbaruiBarang(index, 'nama_barang', e.target.value)
                                                            }
                                                            placeholder="Contoh: PC Desktop Core i7 16GB"
                                                            className="w-full"
                                                            required
                                                        />
                                                    </Field>
                                                </div>

                                                <Field
                                                    label="Spesifikasi teknis"
                                                    error={formPengadaan.errors[`items.${index}.spesifikasi`]}
                                                    petunjuk="Merek, tipe, prosesor, kapasitas, garansi resmi, dan kelengkapan teknis"
                                                >
                                                    <textarea
                                                        value={item.spesifikasi}
                                                        onChange={(e) =>
                                                            perbaruiBarang(index, 'spesifikasi', e.target.value)
                                                        }
                                                        rows={2}
                                                        placeholder="Contoh: Intel Core i7 Gen 13, RAM 16GB DDR5, SSD 512GB NVMe, Monitor 24 inci, Garansi 3 Tahun..."
                                                        className="w-full rounded-lg border-line text-sm text-ink-900 placeholder:text-ink-400 focus:border-brand-600 focus:ring-brand-600"
                                                        required
                                                    />
                                                </Field>

                                                <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                                                    <Field
                                                        label="Jumlah unit"
                                                        error={formPengadaan.errors[`items.${index}.jumlah`]}
                                                    >
                                                        <TextInput
                                                            type="number"
                                                            min="1"
                                                            value={item.jumlah}
                                                            onChange={(e) =>
                                                                perbaruiBarang(index, 'jumlah', e.target.value)
                                                            }
                                                            className="w-full"
                                                            required
                                                        />
                                                    </Field>

                                                    <Field
                                                        label="Harga satuan estimasi"
                                                        error={formPengadaan.errors[`items.${index}.harga_satuan`]}
                                                    >
                                                        <TextInput
                                                            type="number"
                                                            min="0"
                                                            step="1000"
                                                            value={item.harga_satuan}
                                                            onChange={(e) =>
                                                                perbaruiBarang(index, 'harga_satuan', e.target.value)
                                                            }
                                                            placeholder="0"
                                                            className="w-full"
                                                            required
                                                        />
                                                    </Field>

                                                    <Field label="Subtotal estimasi">
                                                        <div className="flex h-[42px] items-center rounded-lg border border-line bg-surface px-3 text-sm font-semibold text-brand-700">
                                                            {formatRupiah(
                                                                (parseInt(item.jumlah, 10) || 0) *
                                                                    (parseFloat(item.harga_satuan) || 0)
                                                            )}
                                                        </div>
                                                    </Field>
                                                </div>
                                            </div>
                                        </div>
                                    ))}

                                    <div className="flex flex-wrap items-center justify-between gap-3 border-t border-line pt-4">
                                        <SecondaryButton type="button" onClick={tambahBarang} className="text-xs">
                                            + Tambah barang lainnya
                                        </SecondaryButton>

                                        <div className="text-right">
                                            <p className="text-xs text-ink-500">
                                                Total {totalUnit} unit • {formPengadaan.data.items.length} jenis
                                            </p>
                                            <p className="text-lg font-bold text-ink-900">
                                                {formatRupiah(totalEstimasi)}
                                            </p>
                                        </div>
                                    </div>
                                </IsiKartu>
                            </Card>

                            {/* 3. Kartu Lampiran RAB dan Dokumen (Sama persis dengan Pengajuan Pengadaan) */}
                            <Card
                                judul="Lampiran RAB dan spesifikasi"
                                deskripsi="Unggah dokumen pendukung seperti Rencana Anggaran Biaya (RAB), brosur spesifikasi teknis, atau surat penawaran (opsional, dapat dilengkapi Kepala Unit)."
                            >
                                <IsiKartu className="space-y-4">
                                    <input
                                        type="file"
                                        ref={berkasInputRef}
                                        multiple
                                        accept=".pdf,.jpg,.jpeg,.png"
                                        onChange={handlePilihBerkas}
                                        className="hidden"
                                        id="unggah-lampiran"
                                    />

                                    <label
                                        htmlFor="unggah-lampiran"
                                        className="flex cursor-pointer flex-col items-center justify-center rounded-lg border-2 border-dashed border-line bg-surface/50 p-6 text-center transition hover:border-brand-400 hover:bg-surface"
                                    >
                                        <svg
                                            className="mb-2 h-8 w-8 text-ink-400"
                                            fill="none"
                                            viewBox="0 0 24 24"
                                            stroke="currentColor"
                                            strokeWidth="1.5"
                                            aria-hidden="true"
                                        >
                                            <path
                                                strokeLinecap="round"
                                                strokeLinejoin="round"
                                                d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"
                                            />
                                        </svg>
                                        <p className="text-sm font-medium text-ink-900">
                                            <span className="font-semibold text-brand-600 underline">Pilih berkas</span>{' '}
                                            atau seret berkas ke area ini
                                        </p>
                                        <p className="mt-1 text-xs text-ink-500">
                                            Format didukung: PDF, JPG, JPEG, PNG • Maksimal 10 MB per berkas
                                        </p>
                                    </label>

                                    {formPengadaan.data.lampiran.length > 0 && (
                                        <div className="space-y-2">
                                            <p className="text-xs font-semibold uppercase tracking-wider text-ink-600">
                                                Berkas yang dipilih ({formPengadaan.data.lampiran.length}):
                                            </p>
                                            <ul className="divide-y divide-line rounded-lg border border-line bg-white">
                                                {formPengadaan.data.lampiran.map((file, idx) => (
                                                    <li
                                                        key={idx}
                                                        className="flex items-center justify-between gap-3 px-4 py-2.5 text-sm"
                                                    >
                                                        <div className="flex min-w-0 items-center gap-2">
                                                            <Badge nada="info" className="uppercase">
                                                                {file.name.split('.').pop()}
                                                            </Badge>
                                                            <span className="truncate font-medium text-ink-900">
                                                                {file.name}
                                                            </span>
                                                            <span className="shrink-0 text-xs text-ink-500">
                                                                ({formatUkuranBerkas(file.size)})
                                                            </span>
                                                        </div>
                                                        <button
                                                            type="button"
                                                            onClick={() => hapusBerkas(idx)}
                                                            className="shrink-0 text-xs font-medium text-bahaya-600 hover:underline"
                                                        >
                                                            Hapus
                                                        </button>
                                                    </li>
                                                ))}
                                            </ul>
                                        </div>
                                    )}
                                </IsiKartu>
                            </Card>

                            {/* Tombol Aksi Bawah */}
                            <div className="flex flex-wrap items-center justify-between gap-4 rounded-kartu border border-line bg-white p-4">
                                <p className="text-xs text-ink-500">
                                    Usulan ini akan masuk ke daftar tampungan{' '}
                                    <strong>Kepala Unit ({kepalaUnit?.nama_lengkap ?? pegawai?.unit_nama})</strong>{' '}
                                    untuk ditindaklanjuti ke tingkat Fakultas.
                                </p>
                                <PrimaryButton disabled={formPengadaan.processing}>
                                    {formPengadaan.processing
                                        ? 'Mengirim ke Kepala Unit...'
                                        : 'Kirim Usulan ke Kepala Unit'}
                                </PrimaryButton>
                            </div>
                        </form>
                    ) : (
                        <Card
                            judul="Formulir usulan perbaikan aset ke Kepala Unit"
                            deskripsi={`Disampaikan kepada Kepala Unit: ${kepalaUnit?.nama_lengkap ?? pegawai.unit_nama}`}
                        >
                            <IsiKartu>
                                <form onSubmit={kirimUsulanPerbaikan} className="space-y-4">
                                    <Field
                                        label="Pilih aset yang mengalami kerusakan"
                                        required
                                        error={formPerbaikan.errors.id_aset}
                                    >
                                        <SelectInput
                                            value={formPerbaikan.data.id_aset}
                                            onChange={(e) => formPerbaikan.setData('id_aset', e.target.value)}
                                            className="w-full"
                                            required
                                        >
                                            <option value="">-- Pilih aset di unit Anda --</option>
                                            {asetUnit.map((a) => (
                                                <option key={a.id_aset} value={a.id_aset}>
                                                    [{a.kode_aset}] {a.nama_barang} — {a.lokasi}
                                                </option>
                                            ))}
                                        </SelectInput>
                                    </Field>

                                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                        <Field label="Tingkat kerusakan">
                                            <SelectInput
                                                value={formPerbaikan.data.tingkat_kerusakan}
                                                onChange={(e) =>
                                                    formPerbaikan.setData('tingkat_kerusakan', e.target.value)
                                                }
                                                className="w-full"
                                            >
                                                <option value="kurang_baik">Rusak Ringan</option>
                                                <option value="rusak_berat">Rusak Berat</option>
                                            </SelectInput>
                                        </Field>

                                        <Field label="Lokasi fisik aset saat ini (opsional)">
                                            <TextInput
                                                value={formPerbaikan.data.lokasi_fisik}
                                                onChange={(e) =>
                                                    formPerbaikan.setData('lokasi_fisik', e.target.value)
                                                }
                                                placeholder="Contoh: Ruang Dosen SI meja 3"
                                                className="w-full"
                                            />
                                        </Field>
                                    </div>

                                    <Field
                                        label="Deskripsi gejala / kerusakan"
                                        required
                                        error={formPerbaikan.errors.deskripsi_kerusakan}
                                    >
                                        <textarea
                                            rows={3}
                                            value={formPerbaikan.data.deskripsi_kerusakan}
                                            onChange={(e) =>
                                                formPerbaikan.setData('deskripsi_kerusakan', e.target.value)
                                            }
                                            placeholder="Jelaskan kendala atau kerusakan pada aset tersebut..."
                                            className="w-full rounded-lg border-line text-sm text-ink-900 focus:border-brand-600 focus:ring-brand-600"
                                            required
                                        />
                                    </Field>

                                    <div className="flex justify-end pt-2">
                                        <PrimaryButton disabled={formPerbaikan.processing}>
                                            {formPerbaikan.processing
                                                ? 'Mengirim ke Kepala Unit...'
                                                : 'Kirim Laporan ke Kepala Unit'}
                                        </PrimaryButton>
                                    </div>
                                </form>
                            </IsiKartu>
                        </Card>
                    )}
                </div>

                {/* Kolom Kanan: Panel Ringkasan & Alur (4 Kolom — Sama persis dengan Pengajuan Pengadaan) */}
                <div className="space-y-6 lg:col-span-4">
                    <Card
                        judul="Ringkasan pengadaan"
                        deskripsi="Rekapitulasi kuantitas dan estimasi anggaran"
                    >
                        <IsiKartu className="space-y-4">
                            <InfoList
                                item={[
                                    { label: 'Pengusul', nilai: pegawai?.nama_lengkap ?? '-' },
                                    { label: 'Kepala Unit Tujuan', nilai: kepalaUnit?.nama_lengkap ?? '-' },
                                    { label: 'Unit', nilai: pegawai?.unit_nama ?? '-' },
                                    { label: 'Jenis barang', nilai: `${formPengadaan.data.items.length} jenis` },
                                    { label: 'Total kuantitas', nilai: `${totalUnit} unit` },
                                    {
                                        label: 'Lokasi tujuan',
                                        nilai: ruanganTerpilih
                                            ? `${ruanganTerpilih.nomor_ruangan} - ${ruanganTerpilih.nama_ruangan}`
                                            : 'Belum ditentukan',
                                    },
                                ]}
                            />

                            <div className="rounded-lg border border-line bg-surface p-4">
                                <p className="text-xs font-semibold uppercase tracking-wider text-ink-500">
                                    Total Estimasi Anggaran
                                </p>
                                <p className="mt-1 text-2xl font-bold tracking-tight text-brand-700">
                                    {formatRupiah(totalEstimasi)}
                                </p>
                            </div>

                            <Alert nada="info" className="text-xs leading-relaxed">
                                Nilai yang tertera merupakan estimasi usulan anggaran yang akan ditinjau lebih dulu oleh
                                Kepala Unit sebelum diajukan ke Fakultas.
                            </Alert>
                        </IsiKartu>
                    </Card>

                    <Card judul="Dokumen terlampir" deskripsi="Kelengkapan berkas usulan">
                        <IsiKartu>
                            {formPengadaan.data.lampiran.length === 0 ? (
                                <div className="rounded-lg border border-dashed border-line p-4 text-center">
                                    <p className="text-xs text-ink-500">Belum ada berkas lampiran yang dipilih.</p>
                                    <p className="mt-1 text-[11px] text-ink-400">
                                        Lampirkan RAB atau spesifikasi teknis untuk memudahkan pemeriksaan Kepala Unit.
                                    </p>
                                </div>
                            ) : (
                                <ul className="space-y-2 text-xs">
                                    {formPengadaan.data.lampiran.map((file, idx) => (
                                        <li
                                            key={idx}
                                            className="flex items-center justify-between rounded-lg bg-surface px-3 py-2 text-ink-900"
                                        >
                                            <span className="truncate font-medium">{file.name}</span>
                                            <Badge nada="sukses" className="ml-2 shrink-0">
                                                Siap kirim
                                            </Badge>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </IsiKartu>
                    </Card>

                    <Card judul="Alur pengajuan aset unit">
                        <IsiKartu>
                            <ol className="relative space-y-4 border-l border-line pl-4 text-xs">
                                <li className="relative">
                                    <div className="absolute -left-[21px] top-0.5 h-2.5 w-2.5 rounded-full bg-brand-600" />
                                    <p className="font-semibold text-ink-900">1. Usulan Anggota Unit (Pegawai/Dosen)</p>
                                    <p className="mt-0.5 text-ink-500">
                                        Pegawai/Dosen mengisi kebutuhan barang dan estimasi anggaran.
                                    </p>
                                </li>
                                <li className="relative">
                                    <div className="absolute -left-[21px] top-0.5 h-2.5 w-2.5 rounded-full bg-brand-600" />
                                    <p className="font-semibold text-ink-900">2. Tindak Lanjut Kepala Unit</p>
                                    <p className="mt-0.5 text-ink-500">
                                        Kepala Unit ({kepalaUnit?.nama_lengkap ?? 'Kepala Departemen'}) menampung usulan
                                        di menu <strong>Daftar Pengajuan</strong>, melengkapi berkas, dan menekan{' '}
                                        <strong>Ajukan Resmi ke Fakultas</strong>.
                                    </p>
                                </li>
                                <li className="relative">
                                    <div className="absolute -left-[21px] top-0.5 h-2.5 w-2.5 rounded-full bg-line" />
                                    <p className="font-semibold text-ink-600">
                                        3. Verifikasi Fakultas (Operator & Kepala Kantor)
                                    </p>
                                    <p className="mt-0.5 text-ink-500">
                                        Pemeriksaan kelengkapan administrasi dan rekomendasi anggaran tingkat fakultas.
                                    </p>
                                </li>
                                <li className="relative">
                                    <div className="absolute -left-[21px] top-0.5 h-2.5 w-2.5 rounded-full bg-line" />
                                    <p className="font-semibold text-ink-600">4. Keputusan Pimpinan Fakultas</p>
                                    <p className="mt-0.5 text-ink-500">
                                        Persetujuan akhir oleh Dekan / Wakil Dekan untuk proses pemesanan.
                                    </p>
                                </li>
                            </ol>
                        </IsiKartu>
                    </Card>
                </div>
            </div>

            <Card
                judul="Riwayat usulan terbaru saya"
                tautan={{ label: 'Buka halaman riwayat lengkap →', href: route('pegawai.riwayat-pengajuan') }}
                deskripsi="Pantau status usulan yang telah Anda sampaikan kepada Kepala Unit / Departemen."
                className="mt-6"
            >
                <DataTable
                    kolom={kolomRiwayat}
                    baris={riwayatUsulan}
                    kunciBaris="id_pengajuan"
                    kosong={
                        <EmptyState
                            judul="Belum ada usulan yang disampaikan"
                            deskripsi="Gunakan formulir di atas untuk menyampaikan usulan kebutuhan atau perbaikan aset ke Kepala Unit Anda."
                        />
                    }
                />
            </Card>

            <ConfirmDialog
                show={konfirmasiKirim !== null}
                judul={
                    konfirmasiKirim === 'pengadaan'
                        ? 'Kirim usulan pengadaan ke Kepala Unit?'
                        : 'Kirim laporan perbaikan aset ke Kepala Unit?'
                }
                pesan={`Usulan Anda akan diteruskan ke akun Kepala Unit (${kepalaUnit?.nama_lengkap ?? pegawai?.unit_nama}) untuk ditinjau dan diajukan resmi ke tingkat Fakultas.`}
                rincian={
                    konfirmasiKirim === 'pengadaan' ? (
                        <div className="space-y-1">
                            <p>
                                <strong>Perihal:</strong> {formPengadaan.data.perihal || '-'}
                            </p>
                            <p>
                                <strong>Total Barang:</strong> {formPengadaan.data.items.length} jenis ({totalUnit} unit)
                            </p>
                            <p>
                                <strong>Estimasi Anggaran:</strong> {formatRupiah(totalEstimasi)}
                            </p>
                            <p>
                                <strong>Ruangan Penempatan:</strong>{' '}
                                {ruanganTerpilih
                                    ? `${ruanganTerpilih.nomor_ruangan} - ${ruanganTerpilih.nama_ruangan}`
                                    : 'Sesuai Unit Pengusul'}
                            </p>
                        </div>
                    ) : null
                }
                labelKonfirmasi="Ya, Kirim ke Kepala Unit"
                memproses={formPengadaan.processing || formPerbaikan.processing}
                onKonfirmasi={
                    konfirmasiKirim === 'pengadaan' ? eksekusiKirimPengadaan : eksekusiKirimPerbaikan
                }
                onTutup={() => setKonfirmasiKirim(null)}
            />
        </AuthenticatedLayout>
    );
}
