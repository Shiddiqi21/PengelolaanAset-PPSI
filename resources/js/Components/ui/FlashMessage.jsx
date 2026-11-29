import Alert from '@/Components/ui/Alert';
import { usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';

/**
 * Menampilkan pesan berhasil (flash 'status') dan pesan gagal dari aksi tombol
 * (error 'status') baik sebagai banner halaman maupun pop-up notifikasi bertema FTI.
 */
export default function FlashMessage() {
    const { flash, errors } = usePage().props;
    const sukses = flash?.status;
    const gagal = errors?.status;

    const [tampilPopup, setTampilPopup] = useState(false);
    const [pesanAktif, setPesanAktif] = useState(null);

    useEffect(() => {
        if (sukses || gagal) {
            setPesanAktif({
                tipe: gagal ? 'bahaya' : 'sukses',
                judul: gagal ? 'Tindakan Tidak Dapat Dilanjutkan' : 'Tindakan Berhasil Diproses',
                isi: gagal || sukses,
            });
            setTampilPopup(true);

            const timer = setTimeout(() => {
                setTampilPopup(false);
            }, 5500);

            return () => clearTimeout(timer);
        }
    }, [sukses, gagal]);

    if (!sukses && !gagal) {
        return null;
    }

    const isBahaya = pesanAktif?.tipe === 'bahaya';

    return (
        <>
            <div className="mb-6 space-y-2">
                {sukses && <Alert nada="sukses">{sukses}</Alert>}
                {gagal && <Alert nada="bahaya">{gagal}</Alert>}
            </div>

            {tampilPopup && pesanAktif && (
                <div className="fixed right-5 bottom-5 z-50 w-full max-w-md animate-bounce-once">
                    <div
                        className={`overflow-hidden rounded-2xl border bg-surface shadow-2xl ring-1 transition-all ${
                            isBahaya
                                ? 'border-red-200 ring-red-100'
                                : 'border-brand-100 ring-brand-50'
                        }`}
                    >
                        <div
                            className={`h-1.5 w-full bg-gradient-to-r ${
                                isBahaya
                                    ? 'from-red-600 via-red-500 to-rose-500'
                                    : 'from-brand-700 via-brand-600 to-emerald-500'
                            }`}
                        />
                        <div className="flex items-start gap-3.5 p-4">
                            <div
                                className={`flex h-10 w-10 shrink-0 items-center justify-center rounded-xl ${
                                    isBahaya
                                        ? 'bg-bahaya-100 text-bahaya-700'
                                        : 'bg-brand-100 text-brand-700'
                                }`}
                            >
                                {isBahaya ? (
                                    <svg className="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth={2.2}>
                                        <path strokeLinecap="round" strokeLinejoin="round" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z" />
                                    </svg>
                                ) : (
                                    <svg className="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth={2.2}>
                                        <path strokeLinecap="round" strokeLinejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                    </svg>
                                )}
                            </div>

                            <div className="min-w-0 flex-1">
                                <p className="text-xs font-bold tracking-wide text-ink-400 uppercase">
                                    SIM Aset FTI • Notifikasi Sistem
                                </p>
                                <h4 className="mt-0.5 text-sm font-bold text-ink-900">
                                    {pesanAktif.judul}
                                </h4>
                                <p className="mt-1 text-xs leading-relaxed text-ink-600">
                                    {pesanAktif.isi}
                                </p>
                            </div>

                            <button
                                type="button"
                                onClick={() => setTampilPopup(false)}
                                className="rounded-lg p-1.5 text-ink-400 transition hover:bg-canvas hover:text-ink-900"
                                title="Tutup notifikasi"
                            >
                                <svg className="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth={2}>
                                    <path strokeLinecap="round" strokeLinejoin="round" d="M6 18L18 6M6 6l12 12" />
                                </svg>
                            </button>
                        </div>
                    </div>
                </div>
            )}
        </>
    );
}
