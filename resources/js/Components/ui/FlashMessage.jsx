import { Transition } from '@headlessui/react';
import { usePage } from '@inertiajs/react';
import { Fragment, useEffect, useRef, useState } from 'react';

/**
 * Tentukan judul kontekstual berdasarkan isi pesan aksi agar pengguna
 * langsung memahami apa yang baru saja dikerjakan oleh sistem.
 */
function tentukanJudul(tipe, isi = '') {
    const teks = String(isi).toLowerCase();

    if (tipe === 'bahaya') {
        return 'Aksi Tidak Dapat Diproses';
    }
    if (tipe === 'peringatan') {
        return 'Perhatian';
    }
    if (tipe === 'info') {
        return 'Informasi Sistem';
    }

    if (teks.includes('dihapus') || teks.includes('hapus')) {
        return 'Data Berhasil Dihapus';
    }
    if (teks.includes('diarsipkan') || teks.includes('diunggah')) {
        return 'Dokumen Berhasil Diarsipkan';
    }
    if (teks.includes('disetujui') || teks.includes('didisposisi') || teks.includes('diteruskan') || teks.includes('dikirim') || teks.includes('diajukan')) {
        return 'Proses Berhasil Diteruskan';
    }
    if (teks.includes('ditolak') || teks.includes('dikembalikan')) {
        return 'Keputusan Berhasil Dicatat';
    }
    if (teks.includes('diperbarui') || teks.includes('diubah') || teks.includes('ditetapkan') || teks.includes('direset')) {
        return 'Perubahan Berhasil Disimpan';
    }
    if (teks.includes('ditambahkan') || teks.includes('disusun') || teks.includes('dibuat') || teks.includes('dicatat') || teks.includes('disimpan')) {
        return 'Data Berhasil Disimpan';
    }

    return 'Aksi Berhasil Diproses';
}

const GAYA_TIPE = {
    sukses: {
        border: 'border-emerald-200/90',
        ring: 'ring-emerald-500/10',
        ikonBg: 'bg-emerald-50 text-emerald-600 ring-1 ring-emerald-200/80',
        bar: 'bg-emerald-500',
        badge: 'text-emerald-700',
        label: 'Berhasil',
    },
    bahaya: {
        border: 'border-rose-200/90',
        ring: 'ring-rose-500/10',
        ikonBg: 'bg-rose-50 text-rose-600 ring-1 ring-rose-200/80',
        bar: 'bg-rose-500',
        badge: 'text-rose-700',
        label: 'Gagal',
    },
    peringatan: {
        border: 'border-amber-200/90',
        ring: 'ring-amber-500/10',
        ikonBg: 'bg-amber-50 text-amber-600 ring-1 ring-amber-200/80',
        bar: 'bg-amber-500',
        badge: 'text-amber-700',
        label: 'Perhatian',
    },
    info: {
        border: 'border-sky-200/90',
        ring: 'ring-sky-500/10',
        ikonBg: 'bg-sky-50 text-sky-600 ring-1 ring-sky-200/80',
        bar: 'bg-sky-500',
        badge: 'text-sky-700',
        label: 'Info',
    },
};

function IkonTipe({ tipe }) {
    if (tipe === 'bahaya') {
        return (
            <svg className="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth={2.2}>
                <path strokeLinecap="round" strokeLinejoin="round" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z" />
            </svg>
        );
    }
    if (tipe === 'peringatan') {
        return (
            <svg className="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth={2.2}>
                <path strokeLinecap="round" strokeLinejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" />
            </svg>
        );
    }
    if (tipe === 'info') {
        return (
            <svg className="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth={2.2}>
                <path strokeLinecap="round" strokeLinejoin="round" d="M11.25 11.25l.041-.02a.75.75 0 011.063.852l-.708 2.836a.75.75 0 001.063.853l.041-.021M21 12a9 9 0 11-18 0 9 9 0 0118 0zm-9-3.75h.008v.008H12V8.25z" />
            </svg>
        );
    }
    return (
        <svg className="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth={2.2}>
            <path strokeLinecap="round" strokeLinejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
        </svg>
    );
}

/**
 * Pop-up notifikasi global (toast) untuk seluruh aksi di dalam sistem:
 * tambah, ubah, hapus, setujui, tolak, arsip, peringatan, dan error.
 */
export default function FlashMessage() {
    const { flash, errors } = usePage().props;

    const pesanError = flash?.error || errors?.status;
    const pesanPeringatan = flash?.warning;
    const pesanInfo = flash?.info;
    const pesanSukses = flash?.status;
    const flashId = flash?.id || (pesanError ? `err_${pesanError}` : null);

    const [tampil, setTampil] = useState(false);
    const [pesanAktif, setPesanAktif] = useState(null);
    const [sedangHover, setSedangHover] = useState(false);
    const timerRef = useRef(null);

    useEffect(() => {
        let tipe = null;
        let isi = null;

        if (pesanError) {
            tipe = 'bahaya';
            isi = pesanError;
        } else if (pesanPeringatan) {
            tipe = 'peringatan';
            isi = pesanPeringatan;
        } else if (pesanInfo) {
            tipe = 'info';
            isi = pesanInfo;
        } else if (pesanSukses) {
            tipe = 'sukses';
            isi = pesanSukses;
        }

        if (!isi) {
            return;
        }

        setPesanAktif({
            kunci: flashId || `${tipe}_${Date.now()}`,
            tipe,
            judul: tentukanJudul(tipe, isi),
            isi,
        });
        setSedangHover(false);
        setTampil(true);
    }, [flashId, pesanError, pesanPeringatan, pesanInfo, pesanSukses]);

    useEffect(() => {
        const tanganiToastKustom = (event) => {
            const detail = event?.detail;
            if (!detail?.isi) return;

            const tipe = detail.tipe || 'bahaya';
            setPesanAktif({
                kunci: `kustom_${Date.now()}`,
                tipe,
                judul: detail.judul || tentukanJudul(tipe, detail.isi),
                isi: detail.isi,
            });
            setSedangHover(false);
            setTampil(true);
        };

        window.addEventListener('sim-aset:toast', tanganiToastKustom);
        return () => window.removeEventListener('sim-aset:toast', tanganiToastKustom);
    }, []);

    useEffect(() => {
        if (!tampil || sedangHover) {
            if (timerRef.current) clearTimeout(timerRef.current);
            return;
        }

        timerRef.current = setTimeout(() => {
            setTampil(false);
        }, 5200);

        return () => {
            if (timerRef.current) clearTimeout(timerRef.current);
        };
    }, [tampil, sedangHover, pesanAktif?.kunci]);

    if (!pesanAktif) {
        return null;
    }

    const gaya = GAYA_TIPE[pesanAktif.tipe] || GAYA_TIPE.sukses;

    return (
        <div
            aria-live="polite"
            className="pointer-events-none fixed top-20 right-4 left-4 z-[60] flex justify-end sm:left-auto sm:right-6"
        >
            <Transition
                as={Fragment}
                show={tampil}
                enter="transform transition duration-300 ease-out"
                enterFrom="translate-y-2 opacity-0 sm:translate-y-0 sm:translate-x-4 scale-95"
                enterTo="translate-y-0 opacity-100 sm:translate-x-0 scale-100"
                leave="transform transition duration-200 ease-in"
                leaveFrom="translate-y-0 opacity-100 sm:translate-x-0 scale-100"
                leaveTo="-translate-y-2 opacity-0 sm:translate-y-0 sm:translate-x-4 scale-95"
            >
                <div
                    role="status"
                    onMouseEnter={() => setSedangHover(true)}
                    onMouseLeave={() => setSedangHover(false)}
                    className={`group pointer-events-auto relative w-full max-w-md overflow-hidden rounded-2xl border bg-white/95 backdrop-blur-md shadow-[0_18px_40px_-15px_rgba(15,23,42,0.28)] ring-4 ${gaya.border} ${gaya.ring}`}
                >
                    <div className="flex items-start gap-3.5 p-4">
                        <div className={`flex h-10 w-10 shrink-0 items-center justify-center rounded-xl ${gaya.ikonBg}`}>
                            <IkonTipe tipe={pesanAktif.tipe} />
                        </div>

                        <div className="min-w-0 flex-1 pt-0.5">
                            <div className="flex items-center gap-2">
                                <span className={`text-[11px] font-bold tracking-wider uppercase ${gaya.badge}`}>
                                    {gaya.label}
                                </span>
                                <span className="text-[11px] text-ink-300">•</span>
                                <span className="text-[11px] font-medium text-ink-400">
                                    SIM Aset FTI
                                </span>
                            </div>
                            <h4 className="mt-0.5 text-sm font-bold text-ink-900">
                                {pesanAktif.judul}
                            </h4>
                            <p className="mt-1 text-xs leading-relaxed text-ink-600">
                                {pesanAktif.isi}
                            </p>
                        </div>

                        <button
                            type="button"
                            onClick={() => setTampil(false)}
                            className="-mr-1 -mt-1 rounded-lg p-1.5 text-ink-400 transition hover:bg-surface hover:text-ink-800"
                            title="Tutup notifikasi"
                            aria-label="Tutup notifikasi"
                        >
                            <svg className="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth={2}>
                                <path strokeLinecap="round" strokeLinejoin="round" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>

                    {/* Progress bar hitung mundur (berhenti saat kursor diarahkan ke pop-up) */}
                    <div className="h-1 w-full bg-surface">
                        <div
                            key={pesanAktif.kunci}
                            onAnimationEnd={() => {
                                setSedangHover(false);
                                setTampil(false);
                            }}
                            className={`h-full w-full animate-toast-countdown ${gaya.bar}`}
                        />
                    </div>
                </div>
            </Transition>
        </div>
    );
}
