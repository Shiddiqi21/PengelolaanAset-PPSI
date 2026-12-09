import { Link } from '@inertiajs/react';
import { motion } from 'motion/react';

const VARIAN_KARTU = {
    hidden: { opacity: 0, y: 16 },
    show: { opacity: 1, y: 0, transition: { duration: 0.4, ease: [0.22, 1, 0.36, 1] } },
};

const VARIAN_GRID = {
    hidden: {},
    show: { transition: { staggerChildren: 0.07, delayChildren: 0.05 } },
};

const NADA = {
    netral: 'text-ink-500',
    info: 'text-sky-700',
    sukses: 'text-brand-600',
    peringatan: 'text-warn-700',
    bahaya: 'text-bahaya-600',
};

/**
 * Kartu indikator: label, angka besar, dan keterangan berwarna.
 * Jika diberi prop `href` (atau `onClick`), kartu menjadi tautan interaktif
 * yang langsung mengarahkan pengguna ke halaman / filter terkait.
 */
export default function StatCard({ label, nilai, keterangan, nada = 'netral', href, onClick }) {
    const interaktif = Boolean(href || onClick);

    const isi = (
        <>
            <div className="flex items-start justify-between gap-2">
                <p className="text-sm text-ink-600 transition-colors group-hover:text-ink-900">{label}</p>
                {interaktif && (
                    <svg
                        className="mt-0.5 h-4 w-4 shrink-0 text-ink-300 transition-all duration-150 group-hover:translate-x-0.5 group-hover:text-brand-600"
                        viewBox="0 0 20 20"
                        fill="currentColor"
                        aria-hidden="true"
                    >
                        <path
                            fillRule="evenodd"
                            d="M7.21 14.77a.75.75 0 01.02-1.06L11.168 10 7.23 6.29a.75.75 0 111.04-1.08l4.5 4.25a.75.75 0 010 1.08l-4.5 4.25a.75.75 0 01-1.06-.02z"
                            clipRule="evenodd"
                        />
                    </svg>
                )}
            </div>
            <p className="mt-3 text-4xl font-bold tracking-tight text-ink-900">{nilai}</p>
            {keterangan && <p className={`mt-1 text-sm ${NADA[nada] ?? NADA.netral}`}>{keterangan}</p>}
        </>
    );

    const kelasDasar = 'h-full rounded-kartu border border-line bg-white p-5';
    const kelasInteraktif =
        'group block w-full cursor-pointer text-left transition-all duration-150 hover:-translate-y-0.5 hover:border-brand-300 hover:shadow-md focus:outline-none focus:ring-2 focus:ring-brand-500/30';

    let kartu;

    if (href) {
        kartu = (
            <Link href={href} className={`${kelasDasar} ${kelasInteraktif}`}>
                {isi}
            </Link>
        );
    } else if (onClick) {
        kartu = (
            <button type="button" onClick={onClick} className={`${kelasDasar} ${kelasInteraktif}`}>
                {isi}
            </button>
        );
    } else {
        kartu = <div className={kelasDasar}>{isi}</div>;
    }

    // Muncul bertahap (stagger) saja bila berada di dalam <StatGrid>; tanpa grid tampil biasa.
    return (
        <motion.div variants={VARIAN_KARTU} className="h-full">
            {kartu}
        </motion.div>
    );
}

/**
 * Baris empat kartu indikator. Contoh: <StatGrid>{kpi.map((k) => <StatCard key={k.label} {...k} />)}</StatGrid>
 */
export function StatGrid({ children }) {
    return (
        <motion.div
            variants={VARIAN_GRID}
            initial="hidden"
            animate="show"
            className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4"
        >
            {children}
        </motion.div>
    );
}
