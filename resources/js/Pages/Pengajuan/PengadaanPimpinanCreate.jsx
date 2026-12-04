import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import Alert from '@/Components/ui/Alert';
import Card, { IsiKartu } from '@/Components/ui/Card';
import Field from '@/Components/ui/Field';
import PageHeader from '@/Components/ui/PageHeader';
import SelectInput from '@/Components/ui/SelectInput';
import TombolLink from '@/Components/ui/TombolLink';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, useForm } from '@inertiajs/react';

function formatRupiah(angka) {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: 0,
    }).format(angka || 0);
}

export default function PengadaanPimpinanCreate({ peranLabel = 'Wakil Dekan II', postRoute, kembaliRoute, referensi = {} }) {
    const form = useForm({
        perihal: '',
        sumber_dana: `RKAT FTI ${new Date().getFullYear()}`,
        id_ruangan: '',
        alasan: '',
        items: [{ id_kategori: '', nama_barang: '', spesifikasi: '', jumlah: 1, harga_satuan: 0 }],
    });

    const tambahBaris = () => {
        form.setData('items', [
            ...form.data.items,
            { id_kategori: '', nama_barang: '', spesifikasi: '', jumlah: 1, harga_satuan: 0 },
        ]);
    };

    const ubahItem = (idx, key, val) => {
        const baru = [...form.data.items];
        baru[idx] = { ...baru[idx], [key]: val };
        form.setData('items', baru);
    };

    const hapusBaris = (idx) => {
        if (form.data.items.length <= 1) return;
        form.setData('items', form.data.items.filter((_, i) => i !== idx));
    };

    const totalEstimasi = form.data.items.reduce(
        (acc, it) => acc + (Number(it.jumlah) || 0) * (Number(it.harga_satuan) || 0),
        0
    );

    const handleSubmit = (e) => {
        e.preventDefault();
        form.post(postRoute, { preserveScroll: true });
    };

    return (
        <AuthenticatedLayout>
            <Head title={`Buat Pengajuan Pengadaan — ${peranLabel}`} />

            <PageHeader
                breadcrumb={['FTI', peranLabel, 'Buat Pengajuan Pengadaan']}
                judul="Buat pengajuan pengadaan aset"
                deskripsi={`Usulan pengadaan langsung oleh ${peranLabel} akan otomatis disetujui tingkat pimpinan dan langsung masuk ke antrean Kepala Kantor.`}
            >
                <TombolLink href={kembaliRoute} varian="sekunder">
                    Kembali ke persetujuan
                </TombolLink>
            </PageHeader>

            <Alert nada="sukses" className="mb-6">
                <strong>Auto-Approve Tingkat Pimpinan:</strong> Karena diajukan langsung oleh <strong>{peranLabel}</strong>, status pengajuan otomatis menjadi <strong>Disetujui Wakil Dekan II</strong> dan langsung diteruskan ke alur <strong>Kepala Kantor → Kasi Aset &amp; Keuangan → Operator Aset</strong>.
            </Alert>

            <Card judul="Formulir pengadaan barang" deskripsi="Lengkapi informasi dasar dan daftar barang yang dibutuhkan.">
                <IsiKartu>
                    <form onSubmit={handleSubmit} className="space-y-5 text-xs">
                        <div className="grid gap-4 sm:grid-cols-3">
                            <Field label="Perihal Pengajuan *" wajib error={form.errors.perihal} className="sm:col-span-2">
                                <TextInput
                                    value={form.data.perihal}
                                    onChange={(e) => form.setData('perihal', e.target.value)}
                                    placeholder="Contoh: Pengadaan Perangkat Ruang Rapat Pimpinan FTI"
                                    className="w-full text-xs"
                                />
                            </Field>
                            <Field label="Sumber Dana" error={form.errors.sumber_dana}>
                                <TextInput
                                    value={form.data.sumber_dana}
                                    onChange={(e) => form.setData('sumber_dana', e.target.value)}
                                    className="w-full text-xs"
                                />
                            </Field>
                        </div>

                        <div className="grid gap-4 sm:grid-cols-2">
                            <Field label="Ruangan Penempatan (Opsional)" error={form.errors.id_ruangan}>
                                <SelectInput
                                    value={form.data.id_ruangan}
                                    onChange={(e) => form.setData('id_ruangan', e.target.value)}
                                    className="w-full text-xs"
                                >
                                    <option value="">-- Pilih Ruangan Penempatan --</option>
                                    {(referensi.daftarRuangan || []).map((r) => (
                                        <option key={r.id_ruangan} value={r.id_ruangan}>
                                            {r.nomor_ruangan} - {r.nama_ruangan}
                                        </option>
                                    ))}
                                </SelectInput>
                            </Field>
                            <Field label="Alasan & Manfaat Kebutuhan *" wajib error={form.errors.alasan}>
                                <TextInput
                                    value={form.data.alasan}
                                    onChange={(e) => form.setData('alasan', e.target.value)}
                                    placeholder="Jelaskan urgensi dan manfaat pengadaan barang..."
                                    className="w-full text-xs"
                                />
                            </Field>
                        </div>

                        <div className="space-y-3 border-t border-line pt-4">
                            <div className="flex items-center justify-between">
                                <span className="font-bold uppercase tracking-wider text-ink-700">
                                    Daftar Barang Diusulkan ({form.data.items.length} item)
                                </span>
                                <SecondaryButton type="button" onClick={tambahBaris}>
                                    + Tambah Barang
                                </SecondaryButton>
                            </div>

                            {form.errors.items && <p className="text-xs text-rose-600">{form.errors.items}</p>}

                            {form.data.items.map((item, idx) => (
                                <div key={idx} className="rounded-lg border border-line bg-surface/40 p-3 space-y-2.5">
                                    <div className="flex items-center justify-between">
                                        <span className="font-bold text-ink-800">Barang #{idx + 1}</span>
                                        {form.data.items.length > 1 && (
                                            <button
                                                type="button"
                                                onClick={() => hapusBaris(idx)}
                                                className="text-[11px] font-semibold text-rose-600 hover:underline"
                                            >
                                                Hapus
                                            </button>
                                        )}
                                    </div>
                                    <div className="grid gap-2.5 sm:grid-cols-2">
                                        <SelectInput
                                            value={item.id_kategori}
                                            onChange={(e) => ubahItem(idx, 'id_kategori', e.target.value)}
                                            className="w-full text-xs"
                                        >
                                            <option value="">-- Pilih Kategori Aset * --</option>
                                            {(referensi.kategoriAset || []).map((k) => (
                                                <option key={k.id_kategori} value={k.id_kategori}>
                                                    {k.nama_kategori}
                                                </option>
                                            ))}
                                        </SelectInput>
                                        <TextInput
                                            value={item.nama_barang}
                                            onChange={(e) => ubahItem(idx, 'nama_barang', e.target.value)}
                                            placeholder="Nama barang *"
                                            className="w-full text-xs"
                                        />
                                    </div>
                                    <div className="grid gap-2.5 sm:grid-cols-4">
                                        <TextInput
                                            value={item.spesifikasi}
                                            onChange={(e) => ubahItem(idx, 'spesifikasi', e.target.value)}
                                            placeholder="Spesifikasi teknis *"
                                            className="sm:col-span-2 text-xs"
                                        />
                                        <TextInput
                                            type="number"
                                            min="1"
                                            value={item.jumlah}
                                            onChange={(e) => ubahItem(idx, 'jumlah', Number(e.target.value) || 1)}
                                            placeholder="Jumlah *"
                                            className="text-xs"
                                        />
                                        <TextInput
                                            type="number"
                                            min="0"
                                            value={item.harga_satuan}
                                            onChange={(e) => ubahItem(idx, 'harga_satuan', Number(e.target.value) || 0)}
                                            placeholder="Estimasi harga satuan (Rp)"
                                            className="text-xs"
                                        />
                                    </div>
                                </div>
                            ))}
                        </div>

                        <div className="flex flex-wrap items-center justify-between gap-3 border-t border-line pt-4">
                            <div>
                                <span className="text-ink-500">Total Estimasi Anggaran: </span>
                                <strong className="text-sm text-brand-700">{formatRupiah(totalEstimasi)}</strong>
                            </div>
                            <div className="flex items-center gap-2">
                                <TombolLink href={kembaliRoute} varian="sekunder">
                                    Batal
                                </TombolLink>
                                <PrimaryButton type="submit" disabled={form.processing}>
                                    {form.processing ? 'Mengirim...' : 'Kirim Langsung ke Kepala Kantor'}
                                </PrimaryButton>
                            </div>
                        </div>
                    </form>
                </IsiKartu>
            </Card>
        </AuthenticatedLayout>
    );
}
