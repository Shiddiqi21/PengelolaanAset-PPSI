import Modal from '@/Components/Modal';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import Alert from '@/Components/ui/Alert';
import Badge from '@/Components/ui/Badge';
import Field from '@/Components/ui/Field';
import { useForm } from '@inertiajs/react';
import { useEffect } from 'react';

export function ModalUnggahScanBast({ show, bast, onClose }) {
    const form = useForm({
        file_bast: null,
        catatan_arsip: '',
    });

    useEffect(() => {
        if (show) {
            form.setData({ file_bast: null, catatan_arsip: '' });
            form.clearErrors();
        }
    }, [show, bast?.id_bast]);

    const handleSubmit = (e) => {
        e.preventDefault();
        if (!bast) return;

        form.post(route('bast.arsipkan', bast.id_bast), {
            preserveScroll: true,
            forceFormData: true,
            onSuccess: () => onClose(),
        });
    };

    return (
        <Modal show={show} onClose={onClose} maxWidth="lg">
            {bast && (
                <form onSubmit={handleSubmit} className="flex min-h-0 flex-1 flex-col overflow-hidden">
                    <div className="shrink-0 flex items-center justify-between gap-3 border-b border-slate-100 px-6 py-4">
                        <div className="min-w-0">
                            <Badge nada="sukses" className="mb-1">Unggah Bukti Arsip BAST</Badge>
                            <h3 className="text-base font-bold text-ink-900">
                                Unggah Scan BAST Bertanda Tangan Basah
                            </h3>
                            <p className="mt-0.5 font-mono text-xs text-ink-500">{bast.nomor_bast}</p>
                        </div>
                        <button
                            type="button"
                            onClick={onClose}
                            className="shrink-0 rounded-lg p-1.5 text-base text-ink-400 hover:bg-surface hover:text-ink-700"
                        >
                            ✕
                        </button>
                    </div>

                    <div className="flex-1 min-h-0 overflow-y-auto px-6 py-4 space-y-4 text-xs">
                        <Alert nada="info">
                            Unggah hasil pindaian (PDF/JPG/PNG) BAST yang sudah ditandatangani basah oleh Pihak Pertama dan Pihak Kedua (serta bermeterai Rp10.000 untuk serah terima antar unit). Setelah diunggah, BAST otomatis tercatat <strong>Terarsip (Sah)</strong> dan status pengajuan terkait menjadi <strong>Selesai</strong>.
                        </Alert>

                        <Field
                            label="Berkas Scan BAST (PDF, JPG, PNG maks 10MB) *"
                            wajib
                            error={form.errors.file_bast}
                        >
                            <input
                                type="file"
                                accept=".pdf,.jpg,.jpeg,.png"
                                onChange={(e) => form.setData('file_bast', e.target.files[0] || null)}
                                className="w-full text-xs text-ink-600 file:mr-3 file:rounded file:border-0 file:bg-brand-50 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-brand-700 hover:file:bg-brand-100"
                            />
                        </Field>

                        <Field label="Catatan Arsip (opsional)" error={form.errors.catatan_arsip}>
                            <TextInput
                                value={form.data.catatan_arsip}
                                onChange={(e) => form.setData('catatan_arsip', e.target.value)}
                                placeholder="Contoh: Ditandatangani lengkap pada tanggal 3 Desember 2026 bermeterai Rp10.000"
                                className="w-full text-xs"
                            />
                        </Field>
                    </div>

                    <div className="shrink-0 flex items-center justify-end gap-3 border-t border-slate-100 bg-slate-50/70 px-6 py-4">
                        <SecondaryButton type="button" onClick={onClose} disabled={form.processing}>
                            Batal
                        </SecondaryButton>
                        <PrimaryButton type="submit" disabled={form.processing || !form.data.file_bast}>
                            {form.processing ? 'Mengunggah...' : 'Unggah & Arsipkan BAST'}
                        </PrimaryButton>
                    </div>
                </form>
            )}
        </Modal>
    );
}
