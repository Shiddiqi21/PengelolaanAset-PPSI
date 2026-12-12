import { useEffect, useMemo, useRef, useState } from 'react';

export default function VendorCombobox({
    id = 'penawaran_id_vendor',
    vendors = [],
    value = '',
    onChange,
    onTambahVendorBaru,
    placeholder = '-- Pilih atau cari vendor --',
    disabled = false,
}) {
    const [terbuka, setTerbuka] = useState(false);
    const [kataKunci, setKataKunci] = useState('');
    const containerRef = useRef(null);
    const searchInputRef = useRef(null);

    const vendorTerpilih = useMemo(
        () => vendors.find((v) => String(v.id_vendor) === String(value)) || null,
        [vendors, value]
    );

    const vendorTersaring = useMemo(() => {
        const q = kataKunci.trim().toLowerCase();
        if (!q) return vendors;
        return vendors.filter((v) => {
            const nama = String(v.nama_vendor || '').toLowerCase();
            const kontak = String(v.kontak || '').toLowerCase();
            return nama.includes(q) || kontak.includes(q);
        });
    }, [vendors, kataKunci]);

    const adaKecocokanPersis = useMemo(() => {
        const q = kataKunci.trim().toLowerCase();
        if (!q) return false;
        return vendors.some((v) => String(v.nama_vendor || '').trim().toLowerCase() === q);
    }, [vendors, kataKunci]);

    useEffect(() => {
        if (!terbuka) return;
        const timer = setTimeout(() => {
            searchInputRef.current?.focus();
        }, 10);

        const handleClickOutside = (event) => {
            if (containerRef.current && !containerRef.current.contains(event.target)) {
                setTerbuka(false);
            }
        };

        const handleKeyDown = (event) => {
            if (event.key === 'Escape') {
                setTerbuka(false);
            }
        };

        document.addEventListener('mousedown', handleClickOutside);
        document.addEventListener('keydown', handleKeyDown);
        return () => {
            clearTimeout(timer);
            document.removeEventListener('mousedown', handleClickOutside);
            document.removeEventListener('keydown', handleKeyDown);
        };
    }, [terbuka]);

    const pilihVendor = (vendor) => {
        if (onChange) {
            onChange(String(vendor.id_vendor));
        }
        setKataKunci('');
        setTerbuka(false);
    };

    const bukaModalVendorBaru = () => {
        const draftNama = adaKecocokanPersis ? '' : kataKunci.trim();
        setTerbuka(false);
        if (onTambahVendorBaru) {
            onTambahVendorBaru(draftNama);
        }
    };

    return (
        <div ref={containerRef} className="relative">
            <button
                id={id}
                type="button"
                disabled={disabled}
                aria-expanded={terbuka}
                aria-haspopup="listbox"
                onClick={() => setTerbuka((prev) => !prev)}
                className={`flex h-10 w-full items-center justify-between gap-2 rounded-lg border bg-white px-3 text-left text-sm transition ${
                    terbuka
                        ? 'border-brand-600 ring-1 ring-brand-600'
                        : 'border-line hover:border-ink-400'
                } ${disabled ? 'cursor-not-allowed bg-surface text-ink-400' : 'text-ink-900'}`}
            >
                <span className="truncate">
                    {vendorTerpilih ? (
                        <>
                            <span className="font-medium text-ink-900">{vendorTerpilih.nama_vendor}</span>
                            {vendorTerpilih.kontak ? (
                                <span className="text-ink-500"> ({vendorTerpilih.kontak})</span>
                            ) : null}
                        </>
                    ) : (
                        <span className="text-ink-400">{placeholder}</span>
                    )}
                </span>
                <svg
                    className={`h-4 w-4 shrink-0 text-ink-500 transition-transform ${terbuka ? 'rotate-180' : ''}`}
                    viewBox="0 0 20 20"
                    fill="currentColor"
                    aria-hidden="true"
                >
                    <path
                        fillRule="evenodd"
                        d="M5.23 7.21a.75.75 0 011.06.02L10 11.168l3.71-3.938a.75.75 0 111.08 1.04l-4.25 4.5a.75.75 0 01-1.08 0l-4.25-4.5a.75.75 0 01.02-1.06z"
                        clipRule="evenodd"
                    />
                </svg>
            </button>

            {terbuka && (
                <div className="absolute left-0 right-0 z-40 mt-1.5 overflow-hidden rounded-xl border border-line bg-white shadow-lg">
                    {/* Input Pencarian */}
                    <div className="border-b border-line bg-surface/60 p-2">
                        <div className="relative">
                            <svg
                                className="pointer-events-none absolute left-2.5 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-400"
                                viewBox="0 0 20 20"
                                fill="currentColor"
                                aria-hidden="true"
                            >
                                <path
                                    fillRule="evenodd"
                                    d="M9 3.5a5.5 5.5 0 100 11 5.5 5.5 0 000-11zM2 9a7 7 0 1112.452 4.391l3.328 3.329a.75.75 0 11-1.06 1.06l-3.329-3.328A7 7 0 012 9z"
                                    clipRule="evenodd"
                                />
                            </svg>
                            <input
                                ref={searchInputRef}
                                type="text"
                                value={kataKunci}
                                onChange={(e) => setKataKunci(e.target.value)}
                                placeholder="Cari nama atau kontak vendor..."
                                className="h-9 w-full rounded-lg border border-line bg-white pl-8 pr-8 text-xs text-ink-900 placeholder:text-ink-400 focus:border-brand-600 focus:ring-brand-600"
                            />
                            {kataKunci && (
                                <button
                                    type="button"
                                    onClick={() => setKataKunci('')}
                                    aria-label="Hapus pencarian"
                                    className="absolute right-2 top-1/2 -translate-y-1/2 rounded px-1 text-xs text-ink-400 hover:text-ink-700"
                                >
                                    ✕
                                </button>
                            )}
                        </div>
                    </div>

                    {/* Daftar Vendor */}
                    <ul
                        role="listbox"
                        aria-labelledby={id}
                        className="max-h-52 overflow-y-auto divide-y divide-line/60 py-1"
                    >
                        {vendorTersaring.length > 0 ? (
                            vendorTersaring.map((v) => {
                                const aktif = String(v.id_vendor) === String(value);
                                return (
                                    <li key={v.id_vendor} role="option" aria-selected={aktif}>
                                        <button
                                            type="button"
                                            onClick={() => pilihVendor(v)}
                                            className={`flex w-full items-start justify-between gap-2 px-3 py-2 text-left text-xs transition ${
                                                aktif
                                                    ? 'bg-brand-50 text-brand-900'
                                                    : 'text-ink-900 hover:bg-surface'
                                            }`}
                                        >
                                            <div className="min-w-0">
                                                <p className={`truncate ${aktif ? 'font-bold text-brand-800' : 'font-semibold'}`}>
                                                    {v.nama_vendor}
                                                </p>
                                                <p className="truncate text-[11px] text-ink-500">
                                                    {v.kontak || '-'}
                                                    {v.alamat ? ` • ${v.alamat}` : ''}
                                                </p>
                                            </div>
                                            {aktif && (
                                                <span className="shrink-0 text-xs font-bold text-brand-700">✓</span>
                                            )}
                                        </button>
                                    </li>
                                );
                            })
                        ) : (
                            <li className="px-3 py-4 text-center text-xs text-ink-500">
                                Vendor &ldquo;{kataKunci}&rdquo; tidak ditemukan di master vendor.
                            </li>
                        )}
                    </ul>

                    {/* Opsi Tambah Vendor Baru di bagian bawah dropdown */}
                    <div className="border-t border-line bg-surface/80 p-1.5">
                        <button
                            type="button"
                            onClick={bukaModalVendorBaru}
                            className="flex w-full items-center gap-1.5 rounded-lg px-2.5 py-2 text-left text-xs font-semibold text-brand-700 transition hover:bg-brand-50 hover:text-brand-800"
                        >
                            <span>+</span>
                            <span>
                                {kataKunci.trim() && !adaKecocokanPersis
                                    ? `Tambah Vendor Baru "${kataKunci.trim()}"`
                                    : 'Tambah Vendor Baru'}
                            </span>
                        </button>
                    </div>
                </div>
            )}
        </div>
    );
}
