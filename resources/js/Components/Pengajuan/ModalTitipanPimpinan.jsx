import Modal from '@/Components/Modal';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import Field from '@/Components/ui/Field';
import SelectInput from '@/Components/ui/SelectInput';
import { useForm } from '@inertiajs/react';

export default function ModalTitipanPimpinan({ show, onClose, postRoute, referensi }) {
    const { data, setData, post, processing, errors, reset } = useForm({
        atas_nama: 'Dekan FTI Universitas Andalas',
        perihal: '',
        sumber_dana: 'RKAT FTI ' + new Date().getFullYear(),
        id_ruangan: '',
        alasan: '',
        items: [{ id_kategori: '', nama_barang: '', spesifikasi: '', jumlah: 1, harga_satuan: 0 }],
    });

    const tambahBaris = () => {
        setData('items', [...data.items, { id_kategori: '', nama_barang: '', spesifikasi: '', jumlah: 1, harga_satuan: 0 }]);
    };

    const ubahItem = (idx, key, val) => {
        const baru = [...data.items];
        baru[idx] = { ...baru[idx], [key]: val };
        setData('items', baru);
    };

    const hapusBaris = (idx) => {
        if (data.items.length <= 1) return;
        setData('items', data.items.filter((_, i) => i !== idx));
    };

    const handleSubmit = (e) => {
        e.preventDefault();
        post(postRoute, {
            preserveScroll: true,
            onSuccess: () => {
                reset();
                onClose();
            },
        });
    };

    return (
        <Modal show={show} onClose={onClose} maxWidth="2xl">
            <form onSubmit={handleSubmit} className="flex min-h-0 flex-1 flex-col overflow-hidden">
                <div className="shrink-0 border-b border-slate-100 px-6 py-4">
                    <h3 className="text-lg font-bold text-ink-900">Input Pengajuan Titipan Pimpinan</h3>
                    <p className="text-xs text-ink-500 mt-0.5">
                        Pengajuan atas nama Dekan/Pimpinan tetap masuk alur disposisi resmi (Dekan → WD II → Kakan → Kasi Aset → Operator).
                    </p>
                </div>

                <div className="flex-1 min-h-0 overflow-y-auto px-6 py-4 space-y-4">
                <div className="grid gap-3 sm:grid-cols-2">
                    <Field label="Atas Nama Pimpinan" error={errors.atas_nama} required>
                        <TextInput value={data.atas_nama} onChange={(e) => setData('atas_nama', e.target.value)} className="w-full" />
                    </Field>
                    <Field label="Sumber Dana" error={errors.sumber_dana}>
                        <TextInput value={data.sumber_dana} onChange={(e) => setData('sumber_dana', e.target.value)} className="w-full" />
                    </Field>
                </div>

                <div className="grid gap-3 sm:grid-cols-2">
                    <Field label="Perihal Pengajuan" error={errors.perihal} required>
                        <TextInput value={data.perihal} onChange={(e) => setData('perihal', e.target.value)} placeholder="Contoh: Pengadaan Perangkat Ruang Sidang" className="w-full" />
                    </Field>
                    <Field label="Ruangan Penempatan (Opsional)" error={errors.id_ruangan}>
                        <SelectInput value={data.id_ruangan} onChange={(e) => setData('id_ruangan', e.target.value)} className="w-full">
                            <option value="">-- Pilih Ruangan --</option>
                            {(referensi?.daftarRuangan || []).map((r) => (
                                <option key={r.id_ruangan} value={r.id_ruangan}>
                                    {r.nomor_ruangan} - {r.nama_ruangan}
                                </option>
                            ))}
                        </SelectInput>
                    </Field>
                </div>

                <Field label="Alasan & Manfaat" error={errors.alasan} required>
                    <textarea
                        rows={2}
                        value={data.alasan}
                        onChange={(e) => setData('alasan', e.target.value)}
                        className="w-full rounded-lg border-line text-sm text-ink-900 focus:border-brand-600 focus:ring-brand-600"
                    />
                </Field>

                <div className="space-y-2 border-t border-line pt-3">
                    <div className="flex items-center justify-between">
                        <span className="text-xs font-bold uppercase tracking-wider text-ink-700">Daftar Barang</span>
                        <button type="button" onClick={tambahBaris} className="text-xs font-semibold text-brand-600 hover:underline">
                            + Tambah barang
                        </button>
                    </div>
                    {data.items.map((item, idx) => (
                        <div key={idx} className="rounded-lg border border-line bg-surface/50 p-3 space-y-2">
                            <div className="grid gap-2 sm:grid-cols-2">
                                <SelectInput value={item.id_kategori} onChange={(e) => ubahItem(idx, 'id_kategori', e.target.value)} className="w-full text-xs">
                                    <option value="">-- Kategori Aset --</option>
                                    {(referensi?.kategoriAset || []).map((k) => (
                                        <option key={k.id_kategori} value={k.id_kategori}>{k.nama_kategori}</option>
                                    ))}
                                </SelectInput>
                                <TextInput value={item.nama_barang} onChange={(e) => ubahItem(idx, 'nama_barang', e.target.value)} placeholder="Nama barang" className="w-full text-xs" />
                            </div>
                            <div className="grid gap-2 sm:grid-cols-3">
                                <TextInput value={item.spesifikasi} onChange={(e) => ubahItem(idx, 'spesifikasi', e.target.value)} placeholder="Spesifikasi" className="w-full text-xs" />
                                <TextInput type="number" min="1" value={item.jumlah} onChange={(e) => ubahItem(idx, 'jumlah', e.target.value)} placeholder="Jumlah" className="w-full text-xs" />
                                <TextInput type="number" min="0" value={item.harga_satuan} onChange={(e) => ubahItem(idx, 'harga_satuan', e.target.value)} placeholder="Estimasi harga satuan" className="w-full text-xs" />
                            </div>
                            {data.items.length > 1 && (
                                <button type="button" onClick={() => hapusBaris(idx)} className="text-[11px] text-bahaya-600 hover:underline">
                                    Hapus baris
                                </button>
                            )}
                        </div>
                    ))}
                </div>

                </div>

                <div className="shrink-0 flex items-center justify-end gap-3 border-t border-slate-100 bg-slate-50/70 px-6 py-4">
                    <SecondaryButton type="button" onClick={onClose} disabled={processing}>Batal</SecondaryButton>
                    <PrimaryButton type="submit" disabled={processing}>
                        {processing ? 'Menyimpan...' : 'Kirim ke Alur Disposisi'}
                    </PrimaryButton>
                </div>
            </form>
        </Modal>
    );
}
