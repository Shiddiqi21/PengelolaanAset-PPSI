import Modal from '@/Components/Modal';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import Alert from '@/Components/ui/Alert';
import Badge from '@/Components/ui/Badge';
import Field from '@/Components/ui/Field';
import SelectInput from '@/Components/ui/SelectInput';
import { useForm } from '@inertiajs/react';
import { useEffect } from 'react';

const OPSI_TINDAK_LANJUT = [
    { id: 'dihapus', label: 'Dihapus', desc: 'Hapus dari inventaris (sharing, hibah, pemusnahan)' },
    { id: 'diperbaiki', label: 'Diperbaiki', desc: 'Aset dikembalikan & masuk status perbaikan' },
    { id: 'disimpan_gudang', label: 'Disimpan di Gudang', desc: 'Disimpan di gudang aset fakultas' },
    { id: 'dilelang', label: 'Dilelang', desc: 'Lelang aset rusak/tidak terpakai (catatan harga lelang)' },
];

export default function ModalEksekusiPenghapusan({ show, pengajuan, onClose }) {
    const form = useForm({
        tindak_lanjut_fakultas: 'dihapus',
        jalur_penghapusan: 'sharing_internal',
        tanggal_penghapusan: new Date().toISOString().slice(0, 10),
        pihak_penerima: '',
        harga_lelang: '',
        nomor_persetujuan_rektor: '',
        catatan_tindak_lanjut: '',
        dokumen_sk: null,
    });

    useEffect(() => {
        if (show) {
            form.setData({
                tindak_lanjut_fakultas: 'dihapus',
                jalur_penghapusan: 'sharing_internal',
                tanggal_penghapusan: new Date().toISOString().slice(0, 10),
                pihak_penerima: '',
                harga_lelang: '',
                nomor_persetujuan_rektor: '',
                catatan_tindak_lanjut: '',
                dokumen_sk: null,
            });
            form.clearErrors();
        }
    }, [show, pengajuan?.id_pengajuan]);

    const handlePilihTindakLanjut = (id) => {
        const jalurDefault = id === 'dihapus'
            ? 'sharing_internal'
            : id === 'dilelang'
              ? 'penjualan_lelang'
              : id;

        form.setData({
            ...form.data,
            tindak_lanjut_fakultas: id,
            jalur_penghapusan: jalurDefault,
        });
    };

    const handleSubmit = (e) => {
        e.preventDefault();
        if (!pengajuan) return;

        form.post(route('penghapusan.proses', pengajuan.id_pengajuan), {
            preserveScroll: true,
            forceFormData: true,
            onSuccess: () => onClose(),
        });
    };

    const tindak = form.data.tindak_lanjut_fakultas;
    const isSharingAtauHibah = tindak === 'dihapus' && ['sharing_internal', 'hibah_luar'].includes(form.data.jalur_penghapusan);

    return (
        <Modal show={show} onClose={onClose} maxWidth="3xl">
            {pengajuan && (
                <form onSubmit={handleSubmit} className="flex min-h-0 flex-1 flex-col overflow-hidden">
                    <div className="shrink-0 flex items-center justify-between border-b border-slate-100 px-6 py-4">
                        <div>
                            <Badge nada="info" className="mb-1">Keputusan Tindak Lanjut Fakultas</Badge>
                            <h3 className="text-lg font-bold text-ink-900">
                                Proses Pengembalian / Penghapusan — {pengajuan.nomor_pengajuan}
                            </h3>
                            <p className="text-xs text-ink-500">
                                Unit: {pengajuan.pemohon?.unit?.nama_unit ?? 'FTI'} • {(pengajuan.item_penghapusan || []).length} aset
                            </p>
                        </div>
                        <button type="button" onClick={onClose} className="rounded-lg p-1 text-lg text-ink-400 hover:bg-surface hover:text-ink-700">
                            ✕
                        </button>
                    </div>

                    <div className="flex-1 min-h-0 overflow-y-auto px-6 py-4 space-y-4 text-xs">
                        {/* 1. Pilihan Tindak Lanjut Fakultas */}
                        <div>
                            <label className="text-xs font-semibold uppercase tracking-wider text-ink-700 block mb-2">
                                1. Pilih Tindak Lanjut Fakultas *
                            </label>
                            <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-2">
                                {OPSI_TINDAK_LANJUT.map((opsi) => (
                                    <button
                                        key={opsi.id}
                                        type="button"
                                        onClick={() => handlePilihTindakLanjut(opsi.id)}
                                        className={`text-left rounded-lg border p-3 transition-all ${
                                            tindak === opsi.id
                                                ? 'border-brand-600 bg-brand-50/70 ring-1 ring-brand-500'
                                                : 'border-line bg-surface/40 hover:bg-surface'
                                        }`}
                                    >
                                        <p className="font-bold text-ink-900">{opsi.label}</p>
                                        <p className="text-[10px] text-ink-500 mt-1 leading-snug">{opsi.desc}</p>
                                    </button>
                                ))}
                            </div>
                        </div>

                        {/* 2. Detail sesuai pilihan Tindak Lanjut */}
                        <div className="rounded-lg border border-line bg-surface/30 p-4 space-y-3">
                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <Field label="Tanggal Pelaksanaan *" wajib error={form.errors.tanggal_penghapusan}>
                                    <TextInput
                                        type="date"
                                        value={form.data.tanggal_penghapusan}
                                        onChange={(e) => form.setData('tanggal_penghapusan', e.target.value)}
                                        className="w-full text-xs"
                                    />
                                </Field>

                                {tindak === 'dihapus' && (
                                    <Field label="Jalur Penghapusan *" wajib error={form.errors.jalur_penghapusan}>
                                        <SelectInput
                                            value={form.data.jalur_penghapusan}
                                            onChange={(e) => form.setData('jalur_penghapusan', e.target.value)}
                                            className="w-full text-xs"
                                        >
                                            <option value="sharing_internal">Sharing Internal UNAND</option>
                                            <option value="hibah_luar">Hibah Pihak Luar</option>
                                            <option value="pemusnahan">Pemusnahan / Penghapusan Fisik</option>
                                        </SelectInput>
                                    </Field>
                                )}

                                {tindak === 'dilelang' && (
                                    <Field label="Harga Lelang (Rp, opsional)" error={form.errors.harga_lelang}>
                                        <TextInput
                                            type="number"
                                            min="0"
                                            value={form.data.harga_lelang}
                                            onChange={(e) => form.setData('harga_lelang', e.target.value)}
                                            placeholder="Contoh: 1500000 (boleh dikosongkan)"
                                            className="w-full text-xs"
                                        />
                                    </Field>
                                )}
                            </div>

                            {tindak === 'dilelang' && (
                                <Alert nada="info">
                                    Untuk status <strong>Dilelang</strong>, tidak diperlukan alur penaksiran Rektorat. Cukup catat <strong>Harga Lelang</strong> bila sudah tersedia (opsional) lalu eksekusi.
                                </Alert>
                            )}

                            {isSharingAtauHibah && (
                                <Field label="Unit / Instansi Pihak Penerima *" wajib error={form.errors.pihak_penerima}>
                                    <TextInput
                                        value={form.data.pihak_penerima}
                                        onChange={(e) => form.setData('pihak_penerima', e.target.value)}
                                        placeholder="Contoh: FMIPA UNAND / SMKN 1 Padang"
                                        className="w-full text-xs"
                                    />
                                </Field>
                            )}

                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <Field label="Nomor SK / Surat Persetujuan (opsional)" error={form.errors.nomor_persetujuan_rektor}>
                                    <TextInput
                                        value={form.data.nomor_persetujuan_rektor}
                                        onChange={(e) => form.setData('nomor_persetujuan_rektor', e.target.value)}
                                        placeholder="Contoh: SK-12/UN16.15/2026"
                                        className="w-full text-xs"
                                    />
                                </Field>
                                <Field label="Catatan Tindak Lanjut Fakultas (opsional)" error={form.errors.catatan_tindak_lanjut}>
                                    <TextInput
                                        value={form.data.catatan_tindak_lanjut}
                                        onChange={(e) => form.setData('catatan_tindak_lanjut', e.target.value)}
                                        placeholder="Ringkasan keputusan / lokasi gudang / keterangan lelang"
                                        className="w-full text-xs"
                                    />
                                </Field>
                            </div>

                            <Field label="Unggah Dokumen SK / Bukti Pendukung (opsional, PDF/Gambar)" error={form.errors.dokumen_sk}>
                                <input
                                    type="file"
                                    accept=".pdf,.jpg,.jpeg,.png,.doc,.docx"
                                    onChange={(e) => form.setData('dokumen_sk', e.target.files[0] || null)}
                                    className="w-full text-xs text-ink-600 file:mr-3 file:rounded file:border-0 file:bg-brand-50 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-brand-700"
                                />
                            </Field>
                        </div>

                        {/* Daftar aset dalam pengajuan */}
                        <div className="rounded border border-line bg-white p-3">
                            <p className="font-bold text-ink-800 mb-2">Daftar Aset Terkait ({(pengajuan.item_penghapusan || []).length} unit):</p>
                            <ul className="space-y-1 text-[11px] text-ink-700">
                                {(pengajuan.item_penghapusan || []).map((it, idx) => (
                                    <li key={it.id_item_penghapusan || idx} className="flex justify-between border-b border-line/50 pb-1 last:border-none">
                                        <span>{idx + 1}. <strong>{it.aset?.nama_barang || '-'}</strong> ({it.aset?.kode_aset || '-'})</span>
                                        <span className="capitalize text-ink-500">{(it.aset?.kondisi || 'rusak_berat').replace('_', ' ')}</span>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    </div>

                    <div className="shrink-0 flex items-center justify-end gap-3 border-t border-slate-100 bg-slate-50/70 px-6 py-4">
                        <SecondaryButton type="button" onClick={onClose} disabled={form.processing}>
                            Batal
                        </SecondaryButton>
                        <PrimaryButton type="submit" disabled={form.processing}>
                            {form.processing ? 'Memproses...' : 'Simpan & Selesaikan Tindak Lanjut'}
                        </PrimaryButton>
                    </div>
                </form>
            )}
        </Modal>
    );
}
