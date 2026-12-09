import { Children, forwardRef, isValidElement, useEffect, useMemo, useRef, useState } from 'react';

function ambilTeks(node) {
    if (node === null || node === undefined || typeof node === 'boolean') {
        return '';
    }
    if (typeof node === 'string' || typeof node === 'number') {
        return String(node);
    }
    if (Array.isArray(node)) {
        return node.map(ambilTeks).join('');
    }
    if (isValidElement(node)) {
        return ambilTeks(node.props?.children);
    }
    return '';
}

function ekstrakOpsi(children, hasil = []) {
    Children.forEach(children, (child) => {
        if (!isValidElement(child)) return;

        if (child.type === 'option') {
            const rawVal = child.props.value;
            const label = ambilTeks(child.props.children).trim();
            const value = rawVal !== undefined && rawVal !== null ? String(rawVal) : label;
            hasil.push({
                value,
                label: label || value,
                disabled: Boolean(child.props.disabled),
            });
        } else if (child.props?.children) {
            ekstrakOpsi(child.props.children, hasil);
        }
    });
    return hasil;
}

/**
 * Dropdown yang mendukung pencarian ketik langsung (Searchable Combobox).
 * Tetap kompatibel penuh dengan sintaks <SelectInput value={...} onChange={...}><option ... /></SelectInput>.
 */
export default forwardRef(function SelectInput(
    {
        className = '',
        children,
        value,
        defaultValue,
        onChange,
        disabled = false,
        required = false,
        id,
        name,
        varian = 'standar',
        placeholderCari = 'Ketik untuk mencari...',
        ...props
    },
    ref
) {
    const daftarOpsi = useMemo(() => ekstrakOpsi(children), [children]);

    const nilaiAktif = value !== undefined && value !== null ? String(value) : String(defaultValue ?? '');
    const opsiTerpilih =
        daftarOpsi.find((o) => o.value === nilaiAktif) ??
        daftarOpsi.find((o) => o.value === '') ??
        daftarOpsi[0] ??
        null;

    const [terbuka, setTerbuka] = useState(false);
    const [kataCari, setKataCari] = useState('');
    const [indeksSorot, setIndeksSorot] = useState(0);

    const kontainerRef = useRef(null);
    const inputCariRef = useRef(null);
    const daftarRef = useRef(null);

    const opsiTersaring = useMemo(() => {
        const q = kataCari.trim().toLowerCase();
        if (!q) return daftarOpsi;
        return daftarOpsi.filter((o) => o.label.toLowerCase().includes(q));
    }, [daftarOpsi, kataCari]);

    useEffect(() => {
        if (!terbuka) {
            setKataCari('');
            return;
        }

        const idxTerpilih = opsiTersaring.findIndex((o) => o.value === nilaiAktif);
        setIndeksSorot(idxTerpilih >= 0 ? idxTerpilih : 0);

        const timer = setTimeout(() => {
            inputCariRef.current?.focus();
        }, 15);

        return () => clearTimeout(timer);
    }, [terbuka]);

    useEffect(() => {
        setIndeksSorot(0);
    }, [kataCari]);

    useEffect(() => {
        if (!terbuka) return;

        const handleKlikLuar = (e) => {
            if (kontainerRef.current && !kontainerRef.current.contains(e.target)) {
                setTerbuka(false);
            }
        };

        document.addEventListener('mousedown', handleKlikLuar);
        return () => document.removeEventListener('mousedown', handleKlikLuar);
    }, [terbuka]);

    const pilihOpsi = (opsi) => {
        if (opsi.disabled) return;
        if (onChange) {
            onChange({
                target: {
                    value: opsi.value,
                    name: name ?? id,
                    id,
                },
                currentTarget: {
                    value: opsi.value,
                    name: name ?? id,
                    id,
                },
            });
        }
        setTerbuka(false);
    };

    const handleKeyDown = (e) => {
        if (disabled) return;

        if (!terbuka) {
            if (e.key === 'Enter' || e.key === ' ' || e.key === 'ArrowDown') {
                e.preventDefault();
                setTerbuka(true);
            }
            return;
        }

        if (e.key === 'Escape') {
            e.preventDefault();
            setTerbuka(false);
        } else if (e.key === 'ArrowDown') {
            e.preventDefault();
            setIndeksSorot((prev) => (opsiTersaring.length > 0 ? (prev + 1) % opsiTersaring.length : 0));
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            setIndeksSorot((prev) =>
                opsiTersaring.length > 0 ? (prev - 1 + opsiTersaring.length) % opsiTersaring.length : 0
            );
        } else if (e.key === 'Enter') {
            e.preventDefault();
            const target = opsiTersaring[indeksSorot];
            if (target && !target.disabled) {
                pilihOpsi(target);
            }
        }
    };

    const isPlaceholder = opsiTerpilih && opsiTerpilih.value === '' && daftarOpsi.length > 1;
    const isMinimal = varian === 'minimal';
    const hasResponsiveWidth = /\b(sm|md|lg|xl):w-/.test(className);
    const isFullWidth = isMinimal || (/\bw-full\b/.test(className) && !hasResponsiveWidth);
    const hasCustomWidth = /\bw-/.test(className);

    return (
        <div
            ref={kontainerRef}
            className={`relative ${
                isFullWidth ? 'block w-full' : hasResponsiveWidth ? 'w-full sm:w-auto' : 'inline-block'
            }`}
        >
            {/* Input tersembunyi untuk validasi HTML5 required & atribut id/name */}
            <input
                ref={ref}
                type="text"
                tabIndex={-1}
                id={id}
                name={name}
                value={nilaiAktif}
                required={required}
                disabled={disabled}
                onChange={() => {}}
                aria-hidden="true"
                className="pointer-events-none absolute inset-0 h-full w-full opacity-0"
            />

            <button
                type="button"
                disabled={disabled}
                onClick={() => !disabled && setTerbuka((b) => !b)}
                onKeyDown={handleKeyDown}
                aria-haspopup="listbox"
                aria-expanded={terbuka}
                aria-label={props['aria-label']}
                className={
                    isMinimal
                        ? `mt-0.5 flex w-full items-center justify-between gap-2 border-0 bg-transparent p-0 text-left text-sm font-medium text-ink-900 focus:outline-none ${
                              disabled ? 'cursor-not-allowed opacity-60' : 'cursor-pointer'
                          } ${className}`
                        : `flex items-center justify-between gap-2 rounded-lg border border-line bg-white px-3 py-2 text-left text-sm text-ink-900 shadow-2xs transition focus:border-brand-600 focus:ring-1 focus:ring-brand-600 focus:outline-none ${
                              terbuka ? 'border-brand-600 ring-1 ring-brand-600' : ''
                          } ${disabled ? 'cursor-not-allowed bg-surface text-ink-500 opacity-70' : 'cursor-pointer hover:border-ink-300'} ${
                              isFullWidth ? 'w-full' : hasCustomWidth ? '' : 'w-auto min-w-[10.5rem]'
                          } ${className}`
                }
            >
                <span className={`truncate ${isPlaceholder ? 'text-ink-500' : 'text-ink-900'}`}>
                    {opsiTerpilih ? opsiTerpilih.label : 'Pilih...'}
                </span>
                <svg
                    className={`h-4 w-4 shrink-0 text-ink-400 transition-transform duration-150 ${
                        terbuka ? 'rotate-180 text-brand-600' : ''
                    }`}
                    fill="none"
                    viewBox="0 0 24 24"
                    stroke="currentColor"
                    strokeWidth={2}
                >
                    <path strokeLinecap="round" strokeLinejoin="round" d="M19 9l-7 7-7-7" />
                </svg>
            </button>

            {terbuka && (
                <div className="absolute left-0 z-50 mt-1.5 w-full min-w-[15rem] overflow-hidden rounded-xl border border-line bg-white shadow-xl ring-1 ring-black/5">
                    {/* Kotak Pencarian Ketik Langsung */}
                    <div className="border-b border-line bg-surface/60 p-2">
                        <div className="relative flex items-center">
                            <svg
                                className="pointer-events-none absolute left-2.5 h-3.5 w-3.5 text-ink-400"
                                fill="none"
                                viewBox="0 0 24 24"
                                stroke="currentColor"
                                strokeWidth={2}
                            >
                                <path
                                    strokeLinecap="round"
                                    strokeLinejoin="round"
                                    d="M21 21l-4.35-4.35m0 0A7.5 7.5 0 103.5 10.5a7.5 7.5 0 0013.15 6.15z"
                                />
                            </svg>
                            <input
                                ref={inputCariRef}
                                type="text"
                                value={kataCari}
                                onChange={(e) => setKataCari(e.target.value)}
                                onKeyDown={handleKeyDown}
                                placeholder={placeholderCari}
                                className="w-full rounded-lg border border-line bg-white py-1.5 pr-7 pl-8 text-xs text-ink-900 placeholder:text-ink-400 focus:border-brand-600 focus:ring-1 focus:ring-brand-600 focus:outline-none"
                            />
                            {kataCari && (
                                <button
                                    type="button"
                                    onClick={() => {
                                        setKataCari('');
                                        inputCariRef.current?.focus();
                                    }}
                                    className="absolute right-2 rounded p-0.5 text-ink-400 hover:text-ink-700"
                                    title="Bersihkan pencarian"
                                >
                                    <svg className="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth={2}>
                                        <path strokeLinecap="round" strokeLinejoin="round" d="M6 18L18 6M6 6l12 12" />
                                    </svg>
                                </button>
                            )}
                        </div>
                    </div>

                    {/* Daftar Pilihan */}
                    <ul
                        ref={daftarRef}
                        role="listbox"
                        data-lenis-prevent
                        className="max-h-60 overflow-y-auto py-1 text-sm"
                    >
                        {opsiTersaring.length === 0 ? (
                            <li className="px-3 py-3 text-center text-xs text-ink-400">
                                Tidak ada pilihan yang cocok dengan &ldquo;{kataCari}&rdquo;
                            </li>
                        ) : (
                            opsiTersaring.map((opsi, idx) => {
                                const terpilih = opsi.value === nilaiAktif;
                                const disorot = idx === indeksSorot;

                                return (
                                    <li
                                        key={`${opsi.value}-${idx}`}
                                        role="option"
                                        aria-selected={terpilih}
                                        onMouseEnter={() => setIndeksSorot(idx)}
                                        onMouseDown={(e) => {
                                            e.preventDefault();
                                            pilihOpsi(opsi);
                                        }}
                                        className={`flex cursor-pointer items-center justify-between gap-2 px-3 py-2 text-xs transition ${
                                            opsi.disabled
                                                ? 'cursor-not-allowed text-ink-300'
                                                : terpilih
                                                  ? 'bg-brand-50 font-semibold text-brand-700'
                                                  : disorot
                                                    ? 'bg-surface text-ink-900'
                                                    : 'text-ink-700 hover:bg-surface'
                                        }`}
                                    >
                                        <span className="truncate">{opsi.label}</span>
                                        {terpilih && (
                                            <svg
                                                className="h-4 w-4 shrink-0 text-brand-600"
                                                fill="none"
                                                viewBox="0 0 24 24"
                                                stroke="currentColor"
                                                strokeWidth={2.5}
                                            >
                                                <path strokeLinecap="round" strokeLinejoin="round" d="M5 13l4 4L19 7" />
                                            </svg>
                                        )}
                                    </li>
                                );
                            })
                        )}
                    </ul>
                </div>
            )}
        </div>
    );
});
