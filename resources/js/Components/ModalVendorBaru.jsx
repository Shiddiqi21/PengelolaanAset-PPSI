import Modal from '@/Components/Modal';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import Field from '@/Components/ui/Field';
import { useEffect, useState } from 'react';

export default function ModalVendorBaru({ show, onClose, onCreated, existingVendors = [], initialName = '' }) {
    const [namaVendor, setNamaVendor] = useState('');
    const [kontak, setKontak] = useState('');
    const [alamat, setAlamat] = useState('');
    const [errors, setErrors] = useState({});
    const [saving, setSaving] = useState(false);

    useEffect(() => {
        if (show) {
            setNamaVendor(initialName || '');
            setErrors({});
        }
    }, [show, initialName]);

    const resetForm = () => {
        setNamaVendor('');
        setKontak('');
        setAlamat('');
        setErrors({});
    };

    const handleTutup = () => {
        if (saving) return;
        resetForm();
        onClose();
    };

    const handleSubmit = async (e) => {
        e.preventDefault();
        e.stopPropagation();
        setErrors({});

        const namaTrimmed = namaVendor.trim();
        const namaNormalized = namaTrimmed.toLowerCase();
        const duplikatLokal = existingVendors.some(
            (v) => String(v.nama_vendor || '').trim().toLowerCase() === namaNormalized
        );
        if (duplikatLokal) {
            setErrors({
                nama_vendor: 'Vendor dengan nama tersebut sudah terdaftar di master vendor. Silakan pilih dari daftar vendor.',
            });
            return;
        }

        setSaving(true);

        try {
            const res = await window.axios.post(route('referensi.vendor.cepat'), {
                nama_vendor: namaTrimmed,
                kontak: kontak.trim(),
                alamat: alamat.trim(),
            });

            const vendorBaru = res.data?.vendor;
            if (vendorBaru && onCreated) {
                onCreated(vendorBaru);
            }
            resetForm();
            onClose();
        } catch (err) {
            if (err.response?.status === 422 && err.response?.data?.errors) {
                const flat = {};
                Object.entries(err.response.data.errors).forEach(([k, v]) => {
                    flat[k] = Array.isArray(v) ? v[0] : v;
                });
                setErrors(flat);
            } else {
                setErrors({
                    nama_vendor: err.response?.data?.message || 'Gagal menyimpan vendor baru. Silakan coba lagi.',
                });
            }
        } finally {
            setSaving(false);
        }
    };

    return (
        <Modal show={show} onClose={handleTutup} maxWidth="md">
            <form onSubmit={handleSubmit} className="p-6 space-y-4">
                <div className="flex items-center justify-between border-b border-line pb-3">
                    <div>
                        <h3 className="text-base font-bold text-ink-900">Tambah Vendor Baru</h3>
                        <p className="text-xs text-ink-500 mt-0.5">
                            Data vendor langsung tersimpan ke database dan otomatis dipilih pada pengajuan.
                        </p>
                    </div>
                    <button
                        type="button"
                        onClick={handleTutup}
                        className="text-ink-400 hover:text-ink-700 text-lg"
                    >
                        ✕
                    </button>
                </div>

                <Field label="Nama Vendor / Perusahaan" htmlFor="modal_nama_vendor" wajib error={errors.nama_vendor}>
                    <TextInput
                        id="modal_nama_vendor"
                        value={namaVendor}
                        onChange={(e) => setNamaVendor(e.target.value)}
                        placeholder="Contoh: CV Mitra Teknologi Padang"
                        className="w-full"
                        required
                    />
                </Field>

                <Field label="Nomor Telepon / Kontak" htmlFor="modal_kontak_vendor" wajib error={errors.kontak}>
                    <TextInput
                        id="modal_kontak_vendor"
                        value={kontak}
                        onChange={(e) => setKontak(e.target.value)}
                        placeholder="Contoh: 0812-3456-7890 / (0751) 123456"
                        className="w-full"
                        required
                    />
                </Field>

                <Field label="Alamat Vendor" htmlFor="modal_alamat_vendor" wajib error={errors.alamat}>
                    <textarea
                        id="modal_alamat_vendor"
                        rows={3}
                        value={alamat}
                        onChange={(e) => setAlamat(e.target.value)}
                        placeholder="Contoh: Jl. Sudirman No. 45, Padang"
                        className="w-full rounded-lg border-line text-sm text-ink-900 focus:border-brand-600 focus:ring-brand-600"
                        required
                    />
                </Field>

                <div className="flex justify-end gap-2 border-t border-line pt-4">
                    <SecondaryButton type="button" onClick={handleTutup} disabled={saving}>
                        Batal
                    </SecondaryButton>
                    <PrimaryButton type="submit" disabled={saving}>
                        {saving ? 'Menyimpan...' : 'Simpan Vendor'}
                    </PrimaryButton>
                </div>
            </form>
        </Modal>
    );
}
