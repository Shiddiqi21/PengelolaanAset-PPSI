import { Link, usePage } from '@inertiajs/react';
import { useEffect, useMemo, useRef, useState } from 'react';

const WARNA_DOT = {
    bahaya: 'bg-rose-500',
    peringatan: 'bg-amber-500',
    info: 'bg-sky-500',
    sukses: 'bg-brand-600',
};

const WARNA_KATEGORI = {
    bahaya: 'bg-rose-50 text-rose-700',
    peringatan: 'bg-amber-50 text-amber-800',
    info: 'bg-sky-50 text-sky-700',
    sukses: 'bg-brand-50 text-brand-700',
};

export default function NotifikasiBell() {
    const { auth, notifikasi } = usePage().props;
    const userId = auth?.user?.id_pengguna ?? 'guest';
    const storageKey = `sim_aset_notif_read_${userId}`;
    const items = notifikasi?.items ?? [];

    const [terbuka, setTerbuka] = useState(false);
    const [sudahDibaca, setSudahDibaca] = useState(() => {
        if (typeof window === 'undefined') return [];
        try {
            const raw = window.localStorage.getItem(storageKey);
            const parsed = raw ? JSON.parse(raw) : [];
            return Array.isArray(parsed) ? parsed : [];
        } catch {
            return [];
        }
    });

    const containerRef = useRef(null);

    // Sinkronkan state terbaca saat berganti akun
    useEffect(() => {
        if (typeof window === 'undefined') return;
        try {
            const raw = window.localStorage.getItem(storageKey);
            const parsed = raw ? JSON.parse(raw) : [];
            setSudahDibaca(Array.isArray(parsed) ? parsed : []);
        } catch {
            setSudahDibaca([]);
        }
    }, [storageKey]);

    // Tutup popover saat klik di luar atau tekan Escape
    useEffect(() => {
        if (!terbuka) return;

        const handleOutside = (e) => {
            if (containerRef.current && !containerRef.current.contains(e.target)) {
                setTerbuka(false);
            }
        };
        const handleEsc = (e) => {
            if (e.key === 'Escape') setTerbuka(false);
        };

        document.addEventListener('mousedown', handleOutside);
        document.addEventListener('keydown', handleEsc);
        return () => {
            document.removeEventListener('mousedown', handleOutside);
            document.removeEventListener('keydown', handleEsc);
        };
    }, [terbuka]);

    const simpanTerbaca = (daftarBaru) => {
        // Batasi agar localStorage tetap ringkas (maksimal 100 ID terakhir)
        const ringkas = Array.from(new Set(daftarBaru)).slice(-100);
        setSudahDibaca(ringkas);
        if (typeof window !== 'undefined') {
            try {
                window.localStorage.setItem(storageKey, JSON.stringify(ringkas));
            } catch {
                // Abaikan jika storage penuh
            }
        }
    };

    const tandaiDibaca = (id) => {
        if (!sudahDibaca.includes(id)) {
            simpanTerbaca([...sudahDibaca, id]);
        }
        setTerbuka(false);
    };

    const tandaiSemuaDibaca = () => {
        simpanTerbaca([...sudahDibaca, ...items.map((i) => i.id)]);
    };

    const jumlahBelumDibaca = useMemo(
        () => items.filter((item) => !sudahDibaca.includes(item.id)).length,
        [items, sudahDibaca]
    );

    return (
        <div ref={containerRef} className="relative">
            <button
                type="button"
                onClick={() => setTerbuka((v) => !v)}
                aria-label="Notifikasi"
                aria-expanded={terbuka}
                title="Notifikasi"
                className="relative inline-flex h-10 w-10 items-center justify-center rounded-lg text-ink-600 transition hover:bg-surface hover:text-ink-900 focus:outline-none focus:ring-2 focus:ring-brand-500/30"
            >
                <svg
                    className="h-5 w-5"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    strokeWidth="1.9"
                    aria-hidden="true"
                >
                    <path
                        strokeLinecap="round"
                        strokeLinejoin="round"
                        d="M14.857 17.082a23.848 23.848 0 0 0 5.454-1.31A8.967 8.967 0 0 1 18 9.75V9A6 6 0 0 0 6 9v.75a8.967 8.967 0 0 1-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 0 1-5.714 0m5.714 0a3 3 0 1 1-5.714 0"
                    />
                </svg>

                {jumlahBelumDibaca > 0 && (
                    <span className="absolute right-1.5 top-1.5 flex h-4 min-w-[1rem] items-center justify-center rounded-full bg-rose-600 px-1 text-[10px] font-bold leading-none text-white ring-2 ring-white">
                        {jumlahBelumDibaca > 9 ? '9+' : jumlahBelumDibaca}
                    </span>
                )}
            </button>

            {terbuka && (
                <div className="absolute right-0 z-50 mt-2 w-[340px] max-w-[90vw] overflow-hidden rounded-xl border border-line bg-white shadow-xl">
                    <div className="flex items-center justify-between border-b border-line px-4 py-3">
                        <div className="flex items-center gap-2">
                            <p className="text-sm font-semibold text-ink-900">Notifikasi</p>
                            {jumlahBelumDibaca > 0 && (
                                <span className="rounded-full bg-rose-50 px-2 py-0.5 text-[11px] font-semibold text-rose-700">
                                    {jumlahBelumDibaca} baru
                                </span>
                            )}
                        </div>
                        {jumlahBelumDibaca > 0 && (
                            <button
                                type="button"
                                onClick={tandaiSemuaDibaca}
                                className="text-xs font-semibold text-brand-600 hover:underline"
                            >
                                Tandai semua dibaca
                            </button>
                        )}
                    </div>

                    {items.length === 0 ? (
                        <div className="px-5 py-8 text-center">
                            <p className="text-sm font-medium text-ink-900">Belum ada notifikasi</p>
                            <p className="mt-1 text-xs text-ink-500">
                                Semua tugas dan pembaruan yang sesuai peran Anda sudah tertangani.
                            </p>
                        </div>
                    ) : (
                        <ul data-lenis-prevent className="max-h-[380px] divide-y divide-line overflow-y-auto">
                            {items.map((item) => {
                                const belumDibaca = !sudahDibaca.includes(item.id);
                                const warnaDot = WARNA_DOT[item.nada] ?? WARNA_DOT.info;
                                const warnaKat = WARNA_KATEGORI[item.nada] ?? WARNA_KATEGORI.info;

                                return (
                                    <li key={item.id}>
                                        <Link
                                            href={item.href}
                                            onClick={() => tandaiDibaca(item.id)}
                                            className={`block px-4 py-3 transition hover:bg-surface ${
                                                belumDibaca ? 'bg-brand-50/35' : 'bg-white'
                                            }`}
                                        >
                                            <div className="flex items-start gap-2.5">
                                                <span
                                                    className={`mt-1.5 h-2 w-2 shrink-0 rounded-full ${
                                                        belumDibaca ? warnaDot : 'bg-line'
                                                    }`}
                                                    aria-hidden="true"
                                                />
                                                <div className="min-w-0 flex-1">
                                                    <div className="flex items-center justify-between gap-2">
                                                        <span
                                                            className={`inline-block rounded px-1.5 py-0.5 text-[10px] font-semibold ${warnaKat}`}
                                                        >
                                                            {item.kategori}
                                                        </span>
                                                        <span className="shrink-0 text-[11px] text-ink-500">
                                                            {item.waktu}
                                                        </span>
                                                    </div>
                                                    <p className="mt-1 break-words text-xs font-semibold text-ink-900">
                                                        {item.judul}
                                                    </p>
                                                    {item.detail && (
                                                        <p className="mt-0.5 break-words text-xs text-ink-600">
                                                            {item.detail}
                                                        </p>
                                                    )}
                                                </div>
                                            </div>
                                        </Link>
                                    </li>
                                );
                            })}
                        </ul>
                    )}
                </div>
            )}
        </div>
    );
}
