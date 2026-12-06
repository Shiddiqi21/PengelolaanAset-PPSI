import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import Alert from '@/Components/ui/Alert';
import Badge from '@/Components/ui/Badge';
import Card from '@/Components/ui/Card';
import DataTable from '@/Components/ui/DataTable';
import EmptyState from '@/Components/ui/EmptyState';
import Field from '@/Components/ui/Field';
import PageHeader from '@/Components/ui/PageHeader';
import SelectInput from '@/Components/ui/SelectInput';
import TautanAksi from '@/Components/ui/TautanAksi';
import TombolLink from '@/Components/ui/TombolLink';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, useForm } from '@inertiajs/react';
import { useMemo, useRef, useState } from 'react';

/**
 * Format ukuran berkas menjadi teks yang mudah dibaca.
 */
function formatUkuranBerkas(bytes) {
    if (!bytes || bytes === 0) return '0 B';
    const k = 1024;
    const sizes = ['B', 'KB', 'MB', 'GB'];
    const i = Math.floor(Math.log(bytes) / Math.log(k));
    return parseFloat((bytes / Math.pow(k, i)).toFixed(1)) + ' ' + sizes[i];
}

const itemTemplate = {
    id_aset: '',
    tingkat_kerusakan: 'kurang_baik',
    deskripsi_kerusakan: '',
    lokasi_fisik: '',
    foto_kerusakan: null,
};

/**
 * Normalisasi label dan nada badge status dari controller pengajuanPemohon.
 */
function formatStatusPengajuanPerbaikan(rawStatus = '', fallbackNada = 'peringatan') {
    const key = String(rawStatus).trim().toLowerCase().replace(/\s+/g, '_');

    const map = {
        draft: { label: 'Draf / Perlu Revisi', nada: 'netral' },
        diajukan: { label: 'Menunggu Persetujuan Dekan', nada: 'peringatan' },
        disetujui_dekan: { label: 'Disetujui Dekan (Verifikasi Wadek II)', nada: 'info' },
        ditolak_dekan: { label: 'Ditolak Dekan (Verifikasi Wadek II)', nada: 'bahaya' },
        disetujui_wadek2: { label: 'Diterima Wadek II (Konfirmasi Kakan)', nada: 'info' },
        ditolak_wadek2: { label: 'Ditolak / Revisi (Konfirmasi Kakan)', nada: 'peringatan' },
        diteruskan_kasi: { label: 'Menunggu Disposisi Kasi Aset', nada: 'info' },
        disetujui_kadep: { label: 'Direkomendasikan Kepala Kantor', nada: 'info' },
        disetujui_pimpinan: { label: 'Didisposisikan ke Operator', nada: 'sukses' },
        diproses: { label: 'Dalam Perbaikan', nada: 'info' },
        selesai: { label: 'Selesai', nada: 'sukses' },
        ditolak: { label: 'Ditolak', nada: 'bahaya' },
    };

    return map[key] ?? { label: rawStatus || '-', nada: fallbackNada || 'peringatan' };
}

export default function Pengajuan({ pemohon, daftarAset = [], riwayatPengajuan = [] }) {
    const [previews, setPreviews] = useState({});
    const fileInputRefs = useRef({});

    const { data, setData, post, processing, errors, reset } = useForm({
        items: [{ ...itemTemplate }],
        keterangan: '',
    });

    // Kumpulan ID aset yang sudah dipilih agar tidak dipilih ganda
    const asetTerpilihIds = useMemo(() => {
        return data.items.map((it) => String(it.id_aset)).filter(Boolean);
    }, [data.items]);

    const getAsetById = (id) => {
        if (!id) return null;
        return daftarAset.find((a) => String(a.id_aset) === String(id)) ?? null;
    };

    const tambahItem = () => {
        setData('items', [...data.items, { ...itemTemplate }]);
    };

    const hapusItem = (index) => {
        if (data.items.length <= 1) return;

        // Bersihkan preview URL
        if (previews[index]?.url) {
            URL.revokeObjectURL(previews[index].url);
        }

        // Susun ulang state previews berdasarkan indeks baru
        setPreviews((prev) => {
            const next = {};
            let newIdx = 0;
            data.items.forEach((_, i) => {
                if (i !== index) {
                    if (prev[i]) {
                        next[newIdx] = prev[i];
                    }
                    newIdx++;
                }
            });
            return next;
        });

        const newItems = data.items.filter((_, i) => i !== index);
        setData('items', newItems);
    };

    const updateItem = (index, field, value) => {
        const newItems = [...data.items];
        newItems[index] = { ...newItems[index], [field]: value };
        setData('items', newItems);
    };

    const tanganiPilihFotoItem = (index, e) => {
        const file = e.target.files?.[0];
        if (!file) return;

        if (!['image/jpeg', 'image/png', 'image/jpg', 'image/webp'].includes(file.type)) {
            alert('Format berkas harus berupa gambar (JPG, PNG, atau WEBP).');
            return;
        }

        if (file.size > 2 * 1024 * 1024) {
            alert('Ukuran berkas melebihi batas maksimal 2 MB.');
            return;
        }

        updateItem(index, 'foto_kerusakan', file);
        setPreviews((prev) => ({
            ...prev,
            [index]: {
                url: URL.createObjectURL(file),
                name: file.name,
                size: file.size,
            },
        }));
    };

    const hapusFotoItem = (index) => {
        updateItem(index, 'foto_kerusakan', null);
        setPreviews((prev) => {
            const next = { ...prev };
            if (next[index]?.url) {
                URL.revokeObjectURL(next[index].url);
            }
            delete next[index];
            return next;
        });
        if (fileInputRefs.current[index]) {
            fileInputRefs.current[index].value = '';
        }
    };

    const getError = (index, field) => {
        return errors[`items.${index}.${field}`] || (index === 0 ? errors[field] : null);
    };

    // Kirim formulir pengajuan perbaikan ke backend
    const kirimPengajuan = (e) => {
        e.preventDefault();

        post(route('pemohon.perbaikan.store'), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                reset();
                Object.values(previews).forEach((p) => {
                    if (p?.url) URL.revokeObjectURL(p.url);
                });
                setPreviews({});
            },
        });
    };

    // Kolom tabel riwayat pengajuan
    const kolomRiwayat = [
        {
            kunci: 'nomor_pengajuan',
            judul: 'Nomor pengajuan',
            className: 'font-semibold text-brand-700',
        },
        { kunci: 'tanggal', judul: 'Tanggal' },
        {
            judul: 'Aset',
            render: (b) => (
                <div>
                    <div className="font-medium text-ink-900">{b.nama_barang}</div>
                    <div className="mt-0.5 flex flex-wrap items-center gap-1.5 text-xs text-ink-500">
                        <span className="font-mono">{b.kode_aset}</span>
                        {(b.jumlah_barang ?? 1) > 1 && (
                            <Badge nada="info">{b.jumlah_barang} barang</Badge>
                        )}
                    </div>
                </div>
            ),
        },
        {
            judul: 'Deskripsi kerusakan',
            render: (b) => (
                <div className="max-w-xs truncate text-sm text-ink-600" title={b.deskripsi_kerusakan}>
                    {b.deskripsi_kerusakan}
                </div>
            ),
        },
        {
            judul: 'Status',
            render: (b) => {
                const statusMeta = formatStatusPengajuanPerbaikan(b.status, b.nada);
                return <Badge nada={statusMeta.nada}>{statusMeta.label}</Badge>;
            },
        },
        {
            judul: 'Aksi',
            render: (b) => (
                <TautanAksi href={b.href ?? '#'}>
                    Lihat detail
                </TautanAksi>
            ),
        },
    ];

    const tanggalHariIni = new Intl.DateTimeFormat('id-ID', {
        dateStyle: 'long',
    }).format(new Date());

    const adaError = Object.keys(errors).length > 0;

    return (
        <AuthenticatedLayout>
            <Head title="Pengajuan Perbaikan Aset" />

            <PageHeader
                breadcrumb={['FTI', 'Pengajuan', 'Perbaikan aset']}
                judul="Pengajuan perbaikan aset"
                deskripsi="Formulir pengajuan perbaikan untuk aset tetap unit yang mengalami kendala teknis atau kerusakan fisik."
            >
                <div className="flex flex-wrap items-center gap-2">
                    <TombolLink href={route('pemohon.pengajuan')} varian="sekunder">
                        Daftar semua pengajuan
                    </TombolLink>
                    <TombolLink href={route('pemohon.dashboard')} varian="sekunder">
                        Kembali ke dashboard
                    </TombolLink>
                </div>
            </PageHeader>

            <div className="space-y-6">
                {/* Banner Alur Pengajuan */}
                <Alert nada="info">
                    <span className="font-semibold">Alur Pengajuan Perbaikan:</span> Pengajuan dari Ketua Departemen diteruskan kepada{' '}
                    <strong>Dekan (Pimpinan 1)</strong>, diverifikasi oleh <strong>Wakil Dekan II (Pimpinan 2)</strong>, dikonfirmasi oleh{' '}
                    <strong>Kepala Kantor</strong>, didisposisikan oleh <strong>Kasi Aset</strong>, dan ditindaklanjuti oleh{' '}
                    <strong>Operator Aset & Teknisi Fakultas</strong>. Anda dapat mengajukan satu atau beberapa barang sekaligus dalam satu tiket.
                </Alert>

                {adaError && (
                    <Alert nada="bahaya">
                        <p className="font-semibold">Terdapat kesalahan pada isian formulir:</p>
                        <ul className="mt-1.5 list-disc space-y-1 pl-4 text-xs">
                            {Object.values(errors).map((err, i) => (
                                <li key={i}>{err}</li>
                            ))}
                        </ul>
                    </Alert>
                )}

                {/* Form Utama */}
                <Card>
                    <form onSubmit={kirimPengajuan} className="space-y-8 p-6">
                        {/* 1. Ringkasan Pengusul & Tanggal */}
                        <div>
                            <h3 className="text-base font-semibold text-ink-900">1. Data Kepala Unit & Pengajuan</h3>
                            <p className="mt-0.5 text-xs text-ink-500">
                                Informasi pengusul diambil otomatis dari identitas akun Anda.
                            </p>

                            <div className="mt-4 grid grid-cols-1 gap-4 rounded-lg border border-line bg-surface p-4 sm:grid-cols-2 lg:grid-cols-4">
                                <div>
                                    <div className="text-xs text-ink-500">Nama Pengusul</div>
                                    <div className="font-medium text-ink-900">{pemohon?.nama_lengkap ?? '-'}</div>
                                    <div className="text-xs text-ink-500">NIP: {pemohon?.nip ?? '-'}</div>
                                </div>
                                <div>
                                    <div className="text-xs text-ink-500">Unit / Departemen</div>
                                    <div className="font-medium text-ink-900">{pemohon?.unit ?? '-'}</div>
                                    <div className="text-xs text-ink-500">{pemohon?.sub_unit ?? '-'}</div>
                                </div>
                                <div>
                                    <div className="text-xs text-ink-500">Tanggal Pengajuan</div>
                                    <div className="font-medium text-ink-900">{tanggalHariIni}</div>
                                    <div className="text-xs text-ink-500">Waktu Indonesia Barat (WIB)</div>
                                </div>
                                <div>
                                    <div className="text-xs text-ink-500">Nomor Pengajuan</div>
                                    <div className="mt-1">
                                        <Badge nada="info">Otomatis (PRB-YYYY-XXXX)</Badge>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <hr className="border-line" />

                        {/* 2. Daftar Barang / Aset yang Diajukan */}
                        <div className="space-y-4">
                            <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                                <div>
                                    <h3 className="text-base font-semibold text-ink-900">
                                        2. Daftar Barang / Aset yang Diajukan ({data.items.length} Barang)
                                    </h3>
                                    <p className="mt-0.5 text-xs text-ink-500">
                                        Pilih barang inventaris yang rusak. Anda dapat menambahkan beberapa barang sekaligus menggunakan tombol di bawah.
                                    </p>
                                </div>
                                <SecondaryButton
                                    type="button"
                                    onClick={tambahItem}
                                    className="self-start sm:self-auto border-brand-300 text-brand-700 hover:bg-brand-50"
                                >
                                    <svg className="h-4 w-4 mr-1.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 4v16m8-8H4" />
                                    </svg>
                                    + Tambah Barang
                                </SecondaryButton>
                            </div>

                            {errors.items && (
                                <div className="text-xs font-medium text-bahaya-600">{errors.items}</div>
                            )}

                            {/* Daftar Kartu Per Barang */}
                            <div className="space-y-6">
                                {data.items.map((item, idx) => {
                                    const asetItem = getAsetById(item.id_aset);
                                    const previewItem = previews[idx];

                                    return (
                                        <div
                                            key={idx}
                                            className="rounded-xl border border-line bg-surface/50 p-5 shadow-sm space-y-5 transition-all"
                                        >
                                            {/* Baris Judul Barang & Tombol Hapus */}
                                            <div className="flex items-center justify-between border-b border-line pb-3">
                                                <div className="flex items-center gap-2">
                                                    <span className="flex h-6 w-6 items-center justify-center rounded-full bg-brand-100 text-xs font-bold text-brand-700">
                                                        {idx + 1}
                                                    </span>
                                                    <span className="font-semibold text-ink-900">
                                                        Barang #{idx + 1}
                                                    </span>
                                                    {asetItem && (
                                                        <Badge nada="info" className="hidden sm:inline-flex">
                                                            {asetItem.nama_barang}
                                                        </Badge>
                                                    )}
                                                </div>

                                                {data.items.length > 1 && (
                                                    <button
                                                        type="button"
                                                        onClick={() => hapusItem(idx)}
                                                        className="inline-flex items-center gap-1 rounded-md px-2.5 py-1 text-xs font-medium text-rose-600 hover:bg-rose-50 hover:text-rose-700 transition"
                                                    >
                                                        <svg className="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                                        </svg>
                                                        Hapus Barang Ini
                                                    </button>
                                                )}
                                            </div>

                                            {/* Pemilihan Aset */}
                                            <div className="space-y-3">
                                                <Field
                                                    label={`Pilih Aset Tetap #${idx + 1}`}
                                                    htmlFor={`id_aset_${idx}`}
                                                    error={getError(idx, 'id_aset')}
                                                    petunjuk="Pilih aset aktif di unit Anda yang membutuhkan penanganan."
                                                >
                                                    <SelectInput
                                                        id={`id_aset_${idx}`}
                                                        className="block w-full"
                                                        value={item.id_aset}
                                                        onChange={(e) => updateItem(idx, 'id_aset', e.target.value)}
                                                        required
                                                    >
                                                        <option value="">-- Pilih aset tetap --</option>
                                                        {daftarAset.map((aset) => {
                                                            const sudahDipilih =
                                                                asetTerpilihIds.includes(String(aset.id_aset)) &&
                                                                String(item.id_aset) !== String(aset.id_aset);

                                                            return (
                                                                <option
                                                                    key={aset.id_aset}
                                                                    value={aset.id_aset}
                                                                    disabled={sudahDipilih}
                                                                >
                                                                    [{aset.kode_aset}] {aset.nama_barang} ({aset.merek_tipe}) — {aset.lokasi}
                                                                    {sudahDipilih ? ' (Sudah dipilih)' : ''}
                                                                </option>
                                                            );
                                                        })}
                                                    </SelectInput>
                                                </Field>

                                                {/* Pratinjau Detail Aset Terpilih */}
                                                {asetItem && (
                                                    <div className="rounded-lg border border-brand-500/30 bg-brand-50/40 p-4 transition-all">
                                                        <div className="flex flex-wrap items-center justify-between gap-2 border-b border-line pb-3">
                                                            <div className="flex items-center gap-2">
                                                                <Badge nada="sukses">{asetItem.kode_aset}</Badge>
                                                                <span className="font-semibold text-ink-900">
                                                                    {asetItem.nama_barang}
                                                                </span>
                                                            </div>
                                                            <div className="flex items-center gap-2 text-xs">
                                                                <span className="text-ink-500">Kondisi saat ini:</span>
                                                                <Badge
                                                                    nada={
                                                                        asetItem.kondisi === 'baik'
                                                                            ? 'sukses'
                                                                            : asetItem.kondisi === 'kurang_baik'
                                                                                ? 'peringatan'
                                                                                : 'bahaya'
                                                                    }
                                                                >
                                                                    {asetItem.kondisi?.replace('_', ' ').toUpperCase()}
                                                                </Badge>
                                                            </div>
                                                        </div>

                                                        <div className="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-3 text-xs">
                                                            <div>
                                                                <span className="text-ink-500">Merek / Tipe:</span>
                                                                <p className="font-medium text-ink-900">{asetItem.merek_tipe}</p>
                                                            </div>
                                                            <div>
                                                                <span className="text-ink-500">Kategori:</span>
                                                                <p className="font-medium text-ink-900">{asetItem.kategori}</p>
                                                            </div>
                                                            <div>
                                                                <span className="text-ink-500">Ruangan Tercatat:</span>
                                                                <p className="font-medium text-ink-900">{asetItem.lokasi}</p>
                                                            </div>
                                                        </div>
                                                    </div>
                                                )}
                                            </div>

                                            {/* Rincian Kerusakan */}
                                            <div className="grid grid-cols-1 gap-5 sm:grid-cols-2">
                                                <Field
                                                    label="Perkiraan Tingkat Kerusakan"
                                                    htmlFor={`tingkat_kerusakan_${idx}`}
                                                    error={getError(idx, 'tingkat_kerusakan')}
                                                    className="sm:col-span-2"
                                                >
                                                    <SelectInput
                                                        id={`tingkat_kerusakan_${idx}`}
                                                        className="block w-full max-w-md"
                                                        value={item.tingkat_kerusakan}
                                                        onChange={(e) => updateItem(idx, 'tingkat_kerusakan', e.target.value)}
                                                    >
                                                        <option value="kurang_baik">Rusak Ringan (Masih dapat berfungsi sebagian)</option>
                                                        <option value="rusak_berat">Rusak Berat (Mati total / tidak dapat difungsikan sama sekali)</option>
                                                    </SelectInput>
                                                </Field>

                                                <Field
                                                    label="Deskripsi Gejala / Kerusakan"
                                                    htmlFor={`deskripsi_kerusakan_${idx}`}
                                                    error={getError(idx, 'deskripsi_kerusakan')}
                                                    petunjuk="Maksimal 1500 karakter. Contoh: Lampu indikator berkedip merah dan mati setelah 5 menit dinyalakan."
                                                    className="sm:col-span-2"
                                                >
                                                    <textarea
                                                        id={`deskripsi_kerusakan_${idx}`}
                                                        rows={3}
                                                        maxLength={1500}
                                                        value={item.deskripsi_kerusakan}
                                                        onChange={(e) => updateItem(idx, 'deskripsi_kerusakan', e.target.value)}
                                                        placeholder="Tuliskan secara lengkap gejala kerusakan, komponen yang rusak, dll..."
                                                        className="block w-full rounded-lg border-line text-sm text-ink-900 placeholder:text-ink-400 focus:border-brand-600 focus:ring-brand-600"
                                                        required
                                                    />
                                                </Field>

                                                <Field
                                                    label="Lokasi Fisik Aset Saat Ini (Opsional)"
                                                    htmlFor={`lokasi_fisik_${idx}`}
                                                    error={getError(idx, 'lokasi_fisik')}
                                                    petunjuk="Isi jika barang telah dipindahkan dari lokasi ruangan aslinya (maks. 255 karakter)."
                                                    className="sm:col-span-2"
                                                >
                                                    <TextInput
                                                        id={`lokasi_fisik_${idx}`}
                                                        maxLength={255}
                                                        className="block w-full"
                                                        value={item.lokasi_fisik}
                                                        onChange={(e) => updateItem(idx, 'lokasi_fisik', e.target.value)}
                                                        placeholder="Contoh: Meja dosen Lab Jaringan Lantai 1, dekat jendela barat"
                                                    />
                                                </Field>
                                            </div>

                                            {/* Bukti Foto Kerusakan */}
                                            <div>
                                                <label className="block text-sm font-medium text-ink-900 mb-1">
                                                    Bukti Foto Kerusakan Barang #{idx + 1} (Opsional)
                                                </label>
                                                <input
                                                    ref={(el) => (fileInputRefs.current[idx] = el)}
                                                    type="file"
                                                    accept="image/jpeg,image/png,image/jpg,image/webp"
                                                    onChange={(e) => tanganiPilihFotoItem(idx, e)}
                                                    className="hidden"
                                                    id={`input-foto-${idx}`}
                                                />

                                                {!previewItem ? (
                                                    <div
                                                        onClick={() => fileInputRefs.current[idx]?.click()}
                                                        className="flex cursor-pointer flex-col items-center justify-center rounded-lg border-2 border-dashed border-line bg-white p-5 text-center transition hover:border-brand-500 hover:bg-brand-50/20"
                                                    >
                                                        <svg
                                                            className="h-8 w-8 text-ink-400"
                                                            stroke="currentColor"
                                                            fill="none"
                                                            viewBox="0 0 48 48"
                                                            aria-hidden="true"
                                                        >
                                                            <path
                                                                d="M28 8H12a4 4 0 00-4 4v20m32-12v8m0 0v8a4 4 0 01-4 4H12a4 4 0 01-4-4v-4m32-4l-3.172-3.172a4 4 0 00-5.656 0L28 28M8 32l9.172-9.172a4 4 0 015.656 0L28 28m0 0l4 4m4-24h8m-4-4v8m-12 4h.02"
                                                                strokeWidth={2}
                                                                strokeLinecap="round"
                                                                strokeLinejoin="round"
                                                            />
                                                        </svg>
                                                        <div className="mt-1.5 text-xs text-ink-600">
                                                            <span className="font-semibold text-brand-700 hover:underline">
                                                                Klik untuk memilih foto kerusakan
                                                            </span>
                                                        </div>
                                                        <p className="mt-0.5 text-[11px] text-ink-400">
                                                            PNG, JPG, JPEG, WEBP (Maksimal 2 MB)
                                                        </p>
                                                    </div>
                                                ) : (
                                                    <div className="flex flex-col gap-3 rounded-lg border border-line bg-white p-3 sm:flex-row sm:items-center sm:justify-between">
                                                        <div className="flex items-center gap-3">
                                                            <img
                                                                src={previewItem.url}
                                                                alt="Pratinjau Bukti Kerusakan"
                                                                className="h-16 w-16 rounded-md object-cover border border-line"
                                                            />
                                                            <div>
                                                                <div className="text-sm font-medium text-ink-900 truncate max-w-xs">
                                                                    {previewItem.name}
                                                                </div>
                                                                <div className="text-xs text-ink-500">
                                                                    {formatUkuranBerkas(previewItem.size)}
                                                                </div>
                                                                <Badge nada="sukses" className="mt-1 text-[11px]">
                                                                    Siap diunggah
                                                                </Badge>
                                                            </div>
                                                        </div>
                                                        <SecondaryButton onClick={() => hapusFotoItem(idx)} type="button" className="text-xs py-1.5 px-3">
                                                            Hapus Foto
                                                        </SecondaryButton>
                                                    </div>
                                                )}
                                                {getError(idx, 'foto_kerusakan') && (
                                                    <div className="mt-1 text-xs font-medium text-bahaya-600">
                                                        {getError(idx, 'foto_kerusakan')}
                                                    </div>
                                                )}
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>

                            {/* Tombol Tambah Barang Bawah */}
                            <div className="flex flex-col sm:flex-row items-center justify-between gap-3 rounded-lg border border-dashed border-brand-300 bg-brand-50/30 p-4">
                                <div className="text-xs text-ink-600">
                                    Memiliki barang lain di unit Anda yang juga membutuhkan perbaikan? Tambahkan ke dalam tiket ini.
                                </div>
                                <SecondaryButton
                                    type="button"
                                    onClick={tambahItem}
                                    className="w-full sm:w-auto border-brand-400 text-brand-700 hover:bg-brand-50"
                                >
                                    <svg className="h-4 w-4 mr-1.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 4v16m8-8H4" />
                                    </svg>
                                    + Tambah Barang Lain
                                </SecondaryButton>
                            </div>
                        </div>

                        <hr className="border-line" />

                        {/* 3. Catatan Tambahan (Opsional) */}
                        <div>
                            <h3 className="text-base font-semibold text-ink-900 mb-1">3. Catatan Tambahan & Kontak Narahubung</h3>
                            <Field
                                label="Catatan Tambahan Pengajuan (Opsional)"
                                htmlFor="keterangan"
                                error={errors.keterangan}
                                petunjuk="Cantumkan informasi tambahan seperti nomor telepon penanggung jawab ruangan atau kebutuhan mendesak (maks. 500 karakter)."
                            >
                                <TextInput
                                    id="keterangan"
                                    maxLength={500}
                                    className="block w-full"
                                    value={data.keterangan}
                                    onChange={(e) => setData('keterangan', e.target.value)}
                                    placeholder="Contoh: Mohon penanganan sebelum jadwal praktikum hari Kamis, hubungi PIC Lab: 0812-3456-7890"
                                />
                            </Field>
                        </div>

                        {/* Tombol Simpan & Batal */}
                        <div className="flex items-center justify-end gap-3 pt-4 border-t border-line">
                            <TombolLink href={route('pemohon.dashboard')} varian="sekunder">
                                Batal
                            </TombolLink>
                            <PrimaryButton disabled={processing}>
                                {processing
                                    ? 'Mengirim pengajuan...'
                                    : `Kirim Pengajuan Perbaikan (${data.items.length} Barang)`}
                            </PrimaryButton>
                        </div>
                    </form>
                </Card>

                {/* Tabel Riwayat Pengajuan Perbaikan Terakhir */}
                <Card
                    judul="Riwayat Pengajuan Perbaikan Terakhir"
                    deskripsi="Daftar pengajuan perbaikan aset yang pernah diajukan oleh unit kerja Anda."
                >
                    <div className="pt-3">
                        <DataTable
                            kolom={kolomRiwayat}
                            baris={riwayatPengajuan}
                            kunciBaris="id_pengajuan"
                            kosong={
                                <EmptyState
                                    judul="Belum ada riwayat perbaikan"
                                    deskripsi="Pengajuan perbaikan yang telah dikirimkan akan muncul pada daftar ini."
                                />
                            }
                        />
                    </div>
                </Card>
            </div>
        </AuthenticatedLayout>
    );
}
