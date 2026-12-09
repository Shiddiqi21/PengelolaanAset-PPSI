import ApplicationLogo from '@/Components/ApplicationLogo';
import Dropdown from '@/Components/Dropdown';
import FlashMessage from '@/Components/ui/FlashMessage';
import NotifikasiBell from '@/Components/ui/NotifikasiBell';
import { Dialog, DialogPanel, Transition, TransitionChild } from '@headlessui/react';
import { Link, usePage } from '@inertiajs/react';
import { AnimatePresence, motion } from 'motion/react';
import { useEffect, useState } from 'react';

/**
 * Layout utama setelah login: sidebar putih (menu per peran dari server) + bilah atas + area isi.
 *
 * Cara pakai di halaman:
 *   <AuthenticatedLayout>
 *       <Head title="Judul" />
 *       <PageHeader breadcrumb={['FTI', 'Judul']} judul="Judul" />
 *       ...isi halaman...
 *   </AuthenticatedLayout>
 *
 * Menu ditentukan di app/Support/MenuPeran.php, bukan di file ini.
 */
const formatLabelPeran = (nama) => {
    if (!nama) return '';
    if (nama === 'Pimpinan 1 (Dekan)') return 'Dekan';
    if (nama === 'Pimpinan 2 (Wakil Dekan II)') return 'Wakil Dekan II';
    return nama;
};

export default function AuthenticatedLayout({ children }) {
    const [menuTerbuka, setMenuTerbuka] = useState(false);
    const [sidebarTerbuka, setSidebarTerbuka] = useState(() => {
        if (typeof window === 'undefined') return true;
        return window.localStorage.getItem('sim_aset_sidebar_open') !== 'false';
    });
    const { url, props } = usePage();
    const { auth, tanggal, peranAktif } = props;
    const jalurHalaman = url.split('?')[0];

    const toggleSidebarDesktop = () => {
        setSidebarTerbuka((sebelumnya) => {
            const baru = !sebelumnya;
            if (typeof window !== 'undefined') {
                window.localStorage.setItem('sim_aset_sidebar_open', String(baru));
            }
            return baru;
        });
    };

    return (
        <div className="min-h-screen overflow-x-clip bg-surface">
            {/* Sidebar untuk layar lebar (dapat dibuka/ditutup) */}
            <div
                className={`hidden lg:fixed lg:inset-y-0 lg:left-0 lg:z-40 lg:flex lg:w-[246px] lg:transition-transform lg:duration-200 lg:ease-in-out ${
                    sidebarTerbuka ? 'lg:translate-x-0' : 'lg:-translate-x-full'
                }`}
            >
                <Sidebar onTutup={toggleSidebarDesktop} />
            </div>

            {/* Laci menu untuk layar kecil */}
            <Transition show={menuTerbuka}>
                <Dialog className="relative z-50 lg:hidden" onClose={setMenuTerbuka} data-lenis-prevent>
                    <TransitionChild
                        enter="transition-opacity duration-200"
                        enterFrom="opacity-0"
                        enterTo="opacity-100"
                        leave="transition-opacity duration-150"
                        leaveFrom="opacity-100"
                        leaveTo="opacity-0"
                    >
                        <div className="fixed inset-0 bg-ink-900/50" aria-hidden="true" />
                    </TransitionChild>
                    <TransitionChild
                        enter="transition duration-200"
                        enterFrom="-translate-x-full"
                        enterTo="translate-x-0"
                        leave="transition duration-150"
                        leaveFrom="translate-x-0"
                        leaveTo="-translate-x-full"
                    >
                        <DialogPanel className="fixed inset-y-0 left-0 flex w-[270px] max-w-[85vw]">
                            <Sidebar onPilih={() => setMenuTerbuka(false)} onTutup={() => setMenuTerbuka(false)} />
                        </DialogPanel>
                    </TransitionChild>
                </Dialog>
            </Transition>

            <div className={`transition-[padding] duration-200 ease-in-out ${sidebarTerbuka ? 'lg:pl-[246px]' : 'lg:pl-0'}`}>
                <header className="sticky top-0 z-30 flex h-16 items-center justify-between gap-4 border-b border-line bg-white px-4 sm:px-8">
                    <div className="flex items-center gap-3">
                        {/* Tombol buka menu untuk layar kecil */}
                        <button
                            type="button"
                            onClick={() => setMenuTerbuka(true)}
                            className="-ml-2 rounded-lg p-2 text-ink-600 hover:bg-surface lg:hidden"
                            title="Buka menu"
                        >
                            <span className="sr-only">Buka menu</span>
                            <svg className="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth="2" aria-hidden="true">
                                <path strokeLinecap="round" strokeLinejoin="round" d="M4 6h16M4 12h16M4 18h16" />
                            </svg>
                        </button>

                        {/* Tombol buka/tutup sidebar untuk layar lebar */}
                        <button
                            type="button"
                            onClick={toggleSidebarDesktop}
                            className="hidden -ml-2 rounded-lg p-2 text-ink-600 transition hover:bg-surface hover:text-ink-900 lg:inline-flex"
                            title={sidebarTerbuka ? 'Tutup sidebar' : 'Buka sidebar'}
                            aria-label={sidebarTerbuka ? 'Tutup sidebar' : 'Buka sidebar'}
                        >
                            <svg className="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth="1.9" aria-hidden="true">
                                <rect x="3" y="4" width="18" height="16" rx="2" />
                                <path strokeLinecap="round" strokeLinejoin="round" d="M9 4v16" />
                                {sidebarTerbuka ? (
                                    <path strokeLinecap="round" strokeLinejoin="round" d="m15 10-2 2 2 2" />
                                ) : (
                                    <path strokeLinecap="round" strokeLinejoin="round" d="m13 10 2 2-2 2" />
                                )}
                            </svg>
                        </button>

                        <p className="text-sm text-ink-600">
                            <span>Portal aset</span>
                            {peranAktif && (
                                <>
                                    <span className="mx-2 text-ink-400">/</span>
                                    <span>{formatLabelPeran(peranAktif)}</span>
                                </>
                            )}
                        </p>
                    </div>

                    <div className="flex items-center gap-2">
                        <NotifikasiBell />

                        <Dropdown>
                            <Dropdown.Trigger>
                                <button type="button" className="flex items-center gap-2 rounded-lg px-2 py-1 text-right hover:bg-surface">
                                    <span className="block">
                                        <span className="block text-sm font-semibold text-ink-900">{auth.user.nama_lengkap}</span>
                                        <span className="block text-xs text-ink-500">
                                            {formatLabelPeran(auth.user.peran || auth.user.peran_label)} • {tanggal}
                                        </span>
                                    </span>
                                    <svg className="h-4 w-4 text-ink-500" viewBox="0 0 20 20" fill="none" stroke="currentColor" strokeWidth="1.8" aria-hidden="true">
                                        <path d="m5.5 8 4.5 4.5L14.5 8" strokeLinecap="round" strokeLinejoin="round" />
                                    </svg>
                                </button>
                            </Dropdown.Trigger>
                            <Dropdown.Content>
                                <Dropdown.Link href={route('profile.edit')}>Profil saya</Dropdown.Link>
                                <Dropdown.Link href={route('logout')} method="post" as="button">
                                    Keluar dari akun
                                </Dropdown.Link>
                            </Dropdown.Content>
                        </Dropdown>
                    </div>
                </header>

                <main className="px-4 py-8 sm:px-8">
                    <div className="mx-auto max-w-[1194px]">
                        <FlashMessage />
                        <motion.div
                            key={jalurHalaman}
                            initial={{ opacity: 0, y: 10 }}
                            animate={{ opacity: 1, y: 0 }}
                            transition={{ duration: 0.3, ease: [0.22, 1, 0.36, 1] }}
                        >
                            {children}
                        </motion.div>
                        <footer className="mt-10 text-xs text-ink-500">© 2026 • FTI Universitas Andalas</footer>
                    </div>
                </main>
            </div>
        </div>
    );
}

function Sidebar({ onPilih, onTutup }) {
    const { menu = [] } = usePage().props;
    const asetPribadiAktif = route().current('pegawai.dashboard') || route().current('pegawai.aset*');

    const hitungGrupAktif = () => {
        const aktif = {};
        menu.forEach((kelompok) => {
            kelompokkanItem(kelompok.item).forEach((bagian) => {
                if (bagian.grup && bagian.item.some((it) => it.aktif)) {
                    aktif[`${kelompok.peran}::${bagian.grup}`] = true;
                }
            });
        });
        if (asetPribadiAktif) {
            aktif['__aset_pribadi__'] = true;
        }
        return aktif;
    };

    const [grupTerbuka, setGrupTerbuka] = useState(() => {
        let tersimpan = {};
        if (typeof window !== 'undefined') {
            try {
                const raw = window.sessionStorage.getItem('sim_aset_sidebar_groups');
                if (raw) {
                    tersimpan = JSON.parse(raw) || {};
                }
            } catch {
                tersimpan = {};
            }
        }
        return { ...tersimpan, ...hitungGrupAktif() };
    });

    useEffect(() => {
        const aktif = hitungGrupAktif();
        if (Object.keys(aktif).length === 0) return;

        setGrupTerbuka((sebelumnya) => {
            const adaPerubahan = Object.keys(aktif).some((k) => !sebelumnya[k]);
            if (!adaPerubahan) return sebelumnya;
            const berikutnya = { ...sebelumnya, ...aktif };
            if (typeof window !== 'undefined') {
                try {
                    window.sessionStorage.setItem('sim_aset_sidebar_groups', JSON.stringify(berikutnya));
                } catch {
                    // abaikan bila sessionStorage tidak tersedia
                }
            }
            return berikutnya;
        });
    }, [menu, asetPribadiAktif]);

    const toggleGrup = (kunci) => {
        setGrupTerbuka((sebelumnya) => {
            const berikutnya = { ...sebelumnya, [kunci]: !sebelumnya[kunci] };
            if (typeof window !== 'undefined') {
                try {
                    window.sessionStorage.setItem('sim_aset_sidebar_groups', JSON.stringify(berikutnya));
                } catch {
                    // abaikan bila sessionStorage tidak tersedia
                }
            }
            return berikutnya;
        });
    };

    return (
        <div className="flex w-full flex-col border-r border-line bg-white">
            <div className="flex items-start justify-between gap-2 px-[22px] pb-1 pt-7">
                <div className="flex items-center gap-2.5">
                    <ApplicationLogo className="h-9 w-9 shrink-0" />
                    <div>
                        <p className="text-xl font-bold leading-none tracking-tight text-brand-600">SIM ASET FTI</p>
                        <p className="mt-1 text-[10px] uppercase tracking-wide text-ink-500">Universitas Andalas</p>
                    </div>
                </div>
                {onTutup && (
                    <button
                        type="button"
                        onClick={onTutup}
                        className="-mr-1.5 -mt-1 rounded-lg p-1.5 text-ink-400 transition hover:bg-surface hover:text-ink-700"
                        title="Tutup sidebar"
                        aria-label="Tutup sidebar"
                    >
                        <svg className="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth="2" aria-hidden="true">
                            <path strokeLinecap="round" strokeLinejoin="round" d="M15 19l-7-7 7-7" />
                        </svg>
                    </button>
                )}
            </div>

            <div className="px-[22px] pt-6">
                <p className="text-[11px] uppercase tracking-wide text-ink-500">Unit kerja</p>
                <p className="mt-1 text-sm font-semibold text-ink-900">Fakultas Teknologi Informasi</p>
                <p className="mt-0.5 text-xs text-ink-500">Kampus Limau Manis, Padang</p>
            </div>

            <nav aria-label="Menu utama" data-lenis-prevent className="flex-1 space-y-4 overflow-y-auto px-3 py-5">
                {menu.map((kelompok, index) => (
                    <div key={kelompok.peran} className={index > 0 ? 'border-t border-line pt-4' : ''}>
                        <div className="flex items-center justify-between gap-2 px-[10px] pb-2">
                            <p className="text-[11px] font-bold uppercase tracking-wider text-ink-900">
                                {formatLabelPeran(kelompok.peran).replace('/', ' / ')}
                            </p>
                            {menu.length > 1 && kelompok.aktif && (
                                <span className="rounded-full bg-brand-50 px-2 py-0.5 text-[10px] font-semibold text-brand-600">
                                    Aktif
                                </span>
                            )}
                        </div>
                        <div className="space-y-1.5">
                            {kelompokkanItem(kelompok.item).map((bagian, subIndex) => {
                                if (!bagian.grup) {
                                    return (
                                        <ul key={`utama-${subIndex}`} className="space-y-0.5">
                                            {bagian.item.map((item) => (
                                                <li key={item.href}>
                                                    <Link
                                                        href={item.href}
                                                        onClick={onPilih}
                                                        aria-current={item.aktif ? 'page' : undefined}
                                                        className={`block rounded-lg px-[10px] py-1.5 text-sm transition ${
                                                            item.aktif
                                                                ? 'bg-brand-50 font-semibold text-brand-600'
                                                                : 'text-ink-600 hover:bg-surface hover:text-ink-900'
                                                        }`}
                                                    >
                                                        {item.label}
                                                    </Link>
                                                </li>
                                            ))}
                                        </ul>
                                    );
                                }

                                const kunciGrup = `${kelompok.peran}::${bagian.grup}`;
                                const terbuka = Boolean(grupTerbuka[kunciGrup]);

                                return (
                                    <div key={kunciGrup}>
                                        <button
                                            type="button"
                                            onClick={() => toggleGrup(kunciGrup)}
                                            aria-expanded={terbuka}
                                            className={`flex w-full items-center justify-between gap-2 rounded-lg px-[10px] py-2 text-left text-xs font-semibold transition ${
                                                terbuka
                                                    ? 'bg-brand-600 text-white shadow-xs'
                                                    : 'text-ink-700 hover:bg-surface hover:text-ink-900'
                                            }`}
                                        >
                                            <span className="truncate">{bagian.grup}</span>
                                            <svg
                                                className={`h-4 w-4 shrink-0 transition-transform duration-200 ${
                                                    terbuka ? 'rotate-180 text-white' : 'text-ink-400'
                                                }`}
                                                viewBox="0 0 20 20"
                                                fill="none"
                                                stroke="currentColor"
                                                strokeWidth="1.9"
                                                aria-hidden="true"
                                            >
                                                <path d="m5.5 7.5 4.5 4.5 4.5-4.5" strokeLinecap="round" strokeLinejoin="round" />
                                            </svg>
                                        </button>

                                        <AnimatePresence initial={false}>
                                            {terbuka && (
                                                <motion.ul
                                                    key="isi"
                                                    initial={{ height: 0, opacity: 0 }}
                                                    animate={{ height: 'auto', opacity: 1 }}
                                                    exit={{ height: 0, opacity: 0 }}
                                                    transition={{ duration: 0.22, ease: 'easeInOut' }}
                                                    className="ml-2.5 mt-1 space-y-0.5 overflow-hidden border-l-2 border-brand-200 pl-2.5"
                                                >
                                                    {bagian.item.map((item) => (
                                                        <li key={item.href}>
                                                            <Link
                                                                href={item.href}
                                                                onClick={onPilih}
                                                                aria-current={item.aktif ? 'page' : undefined}
                                                                className={`block rounded-lg px-2.5 py-1.5 text-sm transition ${
                                                                    item.aktif
                                                                        ? 'bg-brand-50 font-semibold text-brand-700'
                                                                        : 'text-ink-600 hover:bg-surface hover:text-ink-900'
                                                                }`}
                                                            >
                                                                {item.label}
                                                            </Link>
                                                        </li>
                                                    ))}
                                                </motion.ul>
                                            )}
                                        </AnimatePresence>
                                    </div>
                                );
                            })}
                        </div>
                    </div>
                ))}

                {!menu.some((k) => k.peran === 'Pegawai/Dosen') && (
                    <div className="border-t border-line pt-4">
                        <button
                            type="button"
                            onClick={() => toggleGrup('__aset_pribadi__')}
                            aria-expanded={Boolean(grupTerbuka['__aset_pribadi__'])}
                            className={`flex w-full items-center justify-between gap-2 rounded-lg px-[10px] py-2 text-left text-xs font-semibold transition ${
                                grupTerbuka['__aset_pribadi__']
                                    ? 'bg-brand-600 text-white shadow-xs'
                                    : 'text-ink-700 hover:bg-surface hover:text-ink-900'
                            }`}
                        >
                            <span className="truncate">Aset Pribadi</span>
                            <svg
                                className={`h-4 w-4 shrink-0 transition-transform duration-200 ${
                                    grupTerbuka['__aset_pribadi__'] ? 'rotate-180 text-white' : 'text-ink-400'
                                }`}
                                viewBox="0 0 20 20"
                                fill="none"
                                stroke="currentColor"
                                strokeWidth="1.9"
                                aria-hidden="true"
                            >
                                <path d="m5.5 7.5 4.5 4.5 4.5-4.5" strokeLinecap="round" strokeLinejoin="round" />
                            </svg>
                        </button>
                        <AnimatePresence initial={false}>
                            {grupTerbuka['__aset_pribadi__'] && (
                                <motion.ul
                                    key="isi-aset-pribadi"
                                    initial={{ height: 0, opacity: 0 }}
                                    animate={{ height: 'auto', opacity: 1 }}
                                    exit={{ height: 0, opacity: 0 }}
                                    transition={{ duration: 0.22, ease: 'easeInOut' }}
                                    className="ml-2.5 mt-1 space-y-0.5 overflow-hidden border-l-2 border-brand-200 pl-2.5"
                                >
                                    <li>
                                        <Link
                                            href={route('pegawai.dashboard')}
                                            onClick={onPilih}
                                            className={`block rounded-lg px-2.5 py-1.5 text-sm transition ${
                                                route().current('pegawai.dashboard')
                                                    ? 'bg-brand-50 font-semibold text-brand-700'
                                                    : 'text-ink-600 hover:bg-surface hover:text-ink-900'
                                            }`}
                                        >
                                            Dashboard pribadi
                                        </Link>
                                    </li>
                                    <li>
                                        <Link
                                            href={route('pegawai.aset')}
                                            onClick={onPilih}
                                            className={`block rounded-lg px-2.5 py-1.5 text-sm transition ${
                                                route().current('pegawai.aset*')
                                                    ? 'bg-brand-50 font-semibold text-brand-700'
                                                    : 'text-ink-600 hover:bg-surface hover:text-ink-900'
                                            }`}
                                        >
                                            Aset tanggung jawab pribadi
                                        </Link>
                                    </li>
                                </motion.ul>
                            )}
                        </AnimatePresence>
                    </div>
                )}
            </nav>

            <div className="space-y-2 border-t border-line px-[22px] py-5 text-sm">
                <Link href={route('panduan')} onClick={onPilih} className="block text-ink-600 hover:text-ink-900">
                    Panduan penggunaan
                </Link>
                <Link href={route('logout')} method="post" as="button" className="block text-ink-600 hover:text-ink-900">
                    Keluar dari akun
                </Link>
                <p className="pt-1 text-[11px] text-ink-500">SIM Aset FTI • Versi 1.0</p>
            </div>
        </div>
    );
}

function kelompokkanItem(items) {
    const hasil = [];

    for (const item of items) {
        const grup = item.grup ?? null;
        const terakhir = hasil[hasil.length - 1];

        if (terakhir && terakhir.grup === grup) {
            terakhir.item.push(item);
        } else {
            hasil.push({ grup, item: [item] });
        }
    }

    return hasil;
}
