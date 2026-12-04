import Modal from '@/Components/Modal';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import Badge from '@/Components/ui/Badge';
import Card, { IsiKartu } from '@/Components/ui/Card';
import ConfirmDialog from '@/Components/ui/ConfirmDialog';
import Field from '@/Components/ui/Field';
import InfoList from '@/Components/ui/InfoList';
import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { labelMetodePerolehan } from './FormPenerimaanBarang';

function formatTanggal(tgl) {
    if (!tgl) return '-';
    try {
        return new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }).format(new Date(tgl));
    } catch {
        return tgl;
    }
}

export function PanelKelolaVendor({ daftarVendor = [] }) {
    const [vendorEdit, setVendorEdit] = useState(null);
    const [targetHapus, setTargetHapus] = useState(null);
    const [memprosesHapus, setMemprosesHapus] = useState(false);

    const form = useForm({
        nama_vendor: '',
        kontak: '',
        alamat: '',
    });

    const mulaiEdit = (v) => {
        setVendorEdit(v);
        form.clearErrors();
        form.setData({
            nama_vendor: v.nama_vendor || '',
            kontak: v.kontak || '',
            alamat: v.alamat || '',
        });
    };

    const batalEdit = () => {
        setVendorEdit(null);
        form.reset();
        form.clearErrors();
    };

    const simpan = (e) => {
        e.preventDefault();
        if (vendorEdit) {
            form.put(route('referensi.vendor.update', vendorEdit.id_vendor), {
                preserveScroll: true,
                onSuccess: () => batalEdit(),
            });
            return;
        }
        form.post(route('referensi.vendor.store'), {
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    };

    const konfirmasiHapus = () => {
        if (!targetHapus) return;
        setMemprosesHapus(true);
        router.delete(route('referensi.vendor.destroy', targetHapus.id_vendor), {
            preserveScroll: true,
            onFinish: () => {
                setMemprosesHapus(false);
                setTargetHapus(null);
            },
        });
    };

    return (
        <Card
            judul="Kelola data vendor pemasok"
            deskripsi="Vendor digunakan pada metode pembelian (Kontrak, e-Katalog, Kuitansi) dan bersifat opsional pada jalur Hibah."
        >
            <IsiKartu className="space-y-4">
                <form onSubmit={simpan} className="grid grid-cols-1 md:grid-cols-4 gap-3 items-end text-xs">
                    <Field label="Nama Vendor *" wajib error={form.errors.nama_vendor}>
                        <TextInput
                            value={form.data.nama_vendor}
                            onChange={(e) => form.setData('nama_vendor', e.target.value)}
                            placeholder="PT / CV Pemasok"
                            className="w-full text-xs"
                        />
                    </Field>
                    <Field label="Kontak" error={form.errors.kontak}>
                        <TextInput
                            value={form.data.kontak}
                            onChange={(e) => form.setData('kontak', e.target.value)}
                            placeholder="No. Telepon / Email"
                            className="w-full text-xs"
                        />
                    </Field>
                    <Field label="Alamat" error={form.errors.alamat}>
                        <TextInput
                            value={form.data.alamat}
                            onChange={(e) => form.setData('alamat', e.target.value)}
                            placeholder="Alamat vendor"
                            className="w-full text-xs"
                        />
                    </Field>
                    <div className="flex gap-2">
                        <PrimaryButton type="submit" disabled={form.processing} className="text-xs">
                            {vendorEdit ? 'Perbarui' : '+ Tambah'}
                        </PrimaryButton>
                        {vendorEdit && (
                            <SecondaryButton type="button" onClick={batalEdit} className="text-xs">
                                Batal
                            </SecondaryButton>
                        )}
                    </div>
                </form>

                {daftarVendor.length > 0 && (
                    <div className="overflow-x-auto">
                        <table className="w-full text-xs border-collapse">
                            <thead>
                                <tr className="border-b border-line text-left text-ink-500">
                                    <th className="py-2 pr-3">Nama Vendor</th>
                                    <th className="py-2 px-3">Kontak</th>
                                    <th className="py-2 px-3">Alamat</th>
                                    <th className="py-2 pl-3 text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-line">
                                {daftarVendor.map((v) => {
                                    const dipakai = (v.penerimaan_aset_count || 0) + (v.perbaikan_count || 0) + (v.pemeliharaan_count || 0);
                                    return (
                                        <tr key={v.id_vendor}>
                                            <td className="py-2 pr-3 font-semibold text-ink-900">{v.nama_vendor}</td>
                                            <td className="py-2 px-3 text-ink-600">{v.kontak || '-'}</td>
                                            <td className="py-2 px-3 text-ink-600">{v.alamat || '-'}</td>
                                            <td className="py-2 pl-3 text-right space-x-2">
                                                <button type="button" onClick={() => mulaiEdit(v)} className="font-semibold text-brand-700 hover:underline">
                                                    Edit
                                                </button>
                                                {dipakai === 0 && (
                                                    <button type="button" onClick={() => setTargetHapus(v)} className="font-semibold text-rose-600 hover:underline">
                                                        Hapus
                                                    </button>
                                                )}
                                            </td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>
                )}

                <ConfirmDialog
                    show={Boolean(targetHapus)}
                    onTutup={() => setTargetHapus(null)}
                    onKonfirmasi={konfirmasiHapus}
                    judul="Hapus data vendor?"
                    pesan={`Vendor "${targetHapus?.nama_vendor || ''}" akan dihapus dari daftar referensi.`}
                    labelKonfirmasi={memprosesHapus ? 'Menghapus...' : 'Ya, hapus'}
                    memproses={memprosesHapus}
                />
            </IsiKartu>
        </Card>
    );
}

export function ModalDetailPenerimaan({ show, penerimaan, onClose }) {
    if (!penerimaan) return null;

    const isHibah = penerimaan.metode_perolehan === 'hibah';

    return (
        <Modal show={show} onClose={onClose} maxWidth="3xl">
            <div className="flex min-h-0 flex-1 flex-col overflow-hidden">
                <div className="shrink-0 flex items-center justify-between border-b border-slate-100 px-6 py-4">
                    <div>
                        <h3 className="text-lg font-bold text-ink-900">
                            Detail Penerimaan — {penerimaan.nomor_nota}
                        </h3>
                        <p className="text-xs text-ink-500">
                            Diterima pada {formatTanggal(penerimaan.tanggal_terima)} • Operator: {penerimaan.verifikator?.nama_lengkap ?? '-'}
                        </p>
                    </div>
                    <button type="button" onClick={onClose} className="rounded-lg p-1 text-lg text-ink-400 hover:bg-surface hover:text-ink-700">
                        ✕
                    </button>
                </div>

                <div className="flex-1 min-h-0 overflow-y-auto px-6 py-4 space-y-4">
                <InfoList
                    item={[
                        { label: 'Metode Perolehan', nilai: <Badge nada={isHibah ? 'sukses' : 'info'}>{labelMetodePerolehan(penerimaan.metode_perolehan)}</Badge> },
                        { label: isHibah ? 'Asal / Pemberi Hibah' : 'Vendor Pemasok', nilai: isHibah ? (penerimaan.asal_hibah || '-') : (penerimaan.vendor?.nama_vendor || '-') },
                        { label: 'Referensi Pengajuan', nilai: penerimaan.pengajuan?.nomor_pengajuan ?? (isHibah ? 'Hibah Langsung (Tanpa Pengajuan)' : '-') },
                        { label: 'Catatan', nilai: penerimaan.catatan || '-' },
                    ]}
                />

                {penerimaan.dokumen_bukti && (
                    <div className="rounded border border-emerald-200 bg-emerald-50 p-3 flex items-center justify-between text-xs">
                        <div>
                            <p className="font-semibold text-emerald-900">Bukti Dokumen Terlampir (Nota / Faktur / Surat Hibah):</p>
                            <p className="text-emerald-700">{penerimaan.dokumen_bukti.nama_file}</p>
                        </div>
                        <a
                            href={route('dokumen.unduh', penerimaan.dokumen_bukti.id_dokumen)}
                            target="_blank"
                            rel="noreferrer"
                            className="rounded bg-emerald-600 px-3 py-1.5 font-semibold text-white hover:bg-emerald-700"
                        >
                            Unduh Bukti ↗
                        </a>
                    </div>
                )}

                <div className="overflow-x-auto">
                    <table className="w-full border-collapse border border-line text-xs">
                        <thead>
                            <tr className="bg-surface text-ink-700">
                                <th className="border border-line px-2 py-1.5 text-center w-8">No</th>
                                <th className="border border-line px-2 py-1.5 text-left">Nama Barang</th>
                                <th className="border border-line px-2 py-1.5 text-center">Jumlah</th>
                                <th className="border border-line px-2 py-1.5 text-center">Hasil</th>
                                <th className="border border-line px-2 py-1.5 text-center">Aset Teregistrasi</th>
                            </tr>
                        </thead>
                        <tbody>
                            {(penerimaan.item_penerimaan || []).map((it, idx) => (
                                <tr key={it.id_item_penerimaan || idx}>
                                    <td className="border border-line px-2 py-1.5 text-center">{idx + 1}</td>
                                    <td className="border border-line px-2 py-1.5">
                                        <p className="font-semibold text-ink-900">
                                            {it.item_pengadaan?.nama_barang || it.nama_barang || '-'}
                                        </p>
                                        <p className="text-[11px] text-ink-500">{it.spesifikasi_diterima || '-'}</p>
                                    </td>
                                    <td className="border border-line px-2 py-1.5 text-center">{it.jumlah_diterima} unit</td>
                                    <td className="border border-line px-2 py-1.5 text-center capitalize">
                                        {(it.hasil_verifikasi || 'sesuai').replace('_', ' ')}
                                    </td>
                                    <td className="border border-line px-2 py-1.5 text-center font-mono text-[11px]">
                                        {(it.aset || []).length} unit
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>

                </div>

                <div className="shrink-0 flex items-center justify-end gap-3 border-t border-slate-100 bg-slate-50/70 px-6 py-4">
                    <SecondaryButton type="button" onClick={onClose}>
                        Tutup
                    </SecondaryButton>
                </div>
            </div>
        </Modal>
    );
}
