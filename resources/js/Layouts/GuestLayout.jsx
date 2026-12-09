import ApplicationLogo from '@/Components/ApplicationLogo';
import { motion } from 'motion/react';

/**
 * Layout halaman sebelum login: panel hijau di kiri (dengan foto kampus bila tersedia) dan area form di kanan.
 *
 * Foto latar panel kiri: taruh file di public/images/login-kampus.jpg. Bila belum ada,
 * panel memakai warna hijau polos.
 */
export default function GuestLayout({ children }) {
    return (
        <div className="min-h-screen lg:grid lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
            <aside
                className="relative hidden flex-col justify-between overflow-hidden bg-cover bg-center p-12 text-white lg:flex"
                style={{
                    backgroundColor: '#0b3625',
                    backgroundImage:
                        "linear-gradient(165deg, rgba(11, 54, 37, 0.84) 0%, rgba(15, 76, 53, 0.64) 52%, rgba(7, 38, 26, 0.88) 100%), url('/images/login-kampus.jpg')",
                }}
            >
                <div className="flex items-center gap-3">
                    <span className="flex h-11 w-11 items-center justify-center rounded-xl bg-white p-1.5 shadow-sm">
                        <ApplicationLogo className="h-full w-full" />
                    </span>
                    <div>
                        <p className="text-sm font-semibold">Universitas Andalas</p>
                        <p className="text-sm text-white/75">Fakultas Teknologi Informasi</p>
                    </div>
                </div>

                <motion.div
                    className="max-w-md"
                    initial={{ opacity: 0, y: 20 }}
                    animate={{ opacity: 1, y: 0 }}
                    transition={{ duration: 0.6, ease: [0.22, 1, 0.36, 1], delay: 0.1 }}
                >
                    <p className="text-xs font-semibold uppercase tracking-[0.18em] text-white/70">
                        Portal administrasi aset tetap
                    </p>
                    <h1 className="mt-4 text-5xl font-bold leading-[1.1] tracking-tight">
                        Aset terkelola. Akademik berdaya.
                    </h1>
                    <p className="mt-5 text-base text-white/80">
                        Satu ruang kerja untuk inventaris, pengajuan, dan pemeliharaan aset fakultas yang tertib dan
                        transparan.
                    </p>
                    <ul className="mt-8 space-y-3 text-sm">
                        {['Inventaris terpadu', 'Proses terlacak', 'Akses sesuai peran'].map((butir, i) => (
                            <motion.li
                                key={butir}
                                className="flex items-center gap-3"
                                initial={{ opacity: 0, x: -14 }}
                                animate={{ opacity: 1, x: 0 }}
                                transition={{ duration: 0.45, ease: 'easeOut', delay: 0.45 + i * 0.12 }}
                            >
                                <span className="flex h-5 w-5 items-center justify-center rounded-full bg-white/20" aria-hidden="true">
                                    <svg className="h-3 w-3" viewBox="0 0 20 20" fill="none" stroke="currentColor" strokeWidth="2.5">
                                        <path d="m4.5 10.5 3.5 3.5 7.5-8" strokeLinecap="round" strokeLinejoin="round" />
                                    </svg>
                                </span>
                                {butir}
                            </motion.li>
                        ))}
                    </ul>
                </motion.div>

                <p className="text-xs text-white/65">Kampus Limau Manis, Padang, Sumatera Barat</p>
            </aside>

            <div className="flex min-h-screen flex-col bg-white px-6 py-10 sm:px-12 lg:min-h-0">
                <div className="flex flex-1 flex-col justify-center">
                    <motion.div
                        className="mx-auto w-full max-w-[400px]"
                        initial={{ opacity: 0, y: 24 }}
                        animate={{ opacity: 1, y: 0 }}
                        transition={{ duration: 0.55, ease: [0.22, 1, 0.36, 1] }}
                    >
                        {children}
                    </motion.div>
                </div>
                <p className="mt-10 text-center text-xs text-ink-500">© 2026 Fakultas Teknologi Informasi • Universitas Andalas</p>
            </div>
        </div>
    );
}
