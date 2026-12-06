import Modal from '@/Components/Modal';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import Card from '@/Components/ui/Card';
import StatCard, { StatGrid } from '@/Components/ui/StatCard';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { useEffect, useMemo, useRef, useState } from 'react';

export default function Index({
    peranKonteks = 'operator',
    kpi = {},
    periode = 'Desember 2026',
    periodeAktif = 'Desember 2026',
    modeArsipPeriode = false,
    infoArsipPeriode = null,
    riwayatPeriode = [],
    bisaTutupPeriode = false,
    sumberPembanding = 'Semua Data (Fisik & Dokumen BAST)',
    daftarSelisih = [],
    daftarSesuai = [],
    rekapPerKategori = [],
    totalRekap = {},
    penandatangan = {},
}) {
    const { flash = {}, errors = {} } = usePage().props;
    // Tab Aktif: 'selisih' | 'sesuai' | 'rekap' (Pimpinan & Kepala Kantor langsung melihat Rekap laporan)
    const [tabAktif, setTabAktif] = useState(peranKonteks === 'operator' ? 'selisih' : 'rekap');

    // Sinkronkan state daftar selisih setiap kali props dari server berubah
    const [dataSelisih, setDataSelisih] = useState(() =>
        Array.isArray(daftarSelisih) ? daftarSelisih : []
    );

    useEffect(() => {
        setDataSelisih(Array.isArray(daftarSelisih) ? daftarSelisih : []);
        setHalamanSelisih(1);
    }, [daftarSelisih]);

    // Pagination untuk Tab Selisih (4 baris per halaman)
    const [halamanSelisih, setHalamanSelisih] = useState(1);
    const perHalaman = 4;
    const totalHalamanSelisih = Math.max(1, Math.ceil(dataSelisih.length / perHalaman));

    const barisSelisihTampil = useMemo(() => {
        const mulai = (halamanSelisih - 1) * perHalaman;
        return dataSelisih.slice(mulai, mulai + perHalaman);
    }, [dataSelisih, halamanSelisih]);

    // Sumber Pembanding Filter
    const [sumberPilihan, setSumberPilihan] = useState(sumberPembanding);

    useEffect(() => {
        setSumberPilihan(sumberPembanding);
    }, [sumberPembanding]);

    // State Custom Dropdown Sumber Pembanding
    const [bukaDropdownSumber, setBukaDropdownSumber] = useState(false);
    const dropdownSumberRef = useRef(null);

    // Modal Riwayat Periode, Konfirmasi Tutup Periode, & Detail Selisih
    const [tampilModalRiwayat, setTampilModalRiwayat] = useState(false);
    const [tampilModalTutup, setTampilModalTutup] = useState(false);
    const [sedangMenutup, setSedangMenutup] = useState(false);
    const [itemSelisihTerpilih, setItemSelisihTerpilih] = useState(null);

    // Notifikasi Pencocokan Sukses
    const [pesanSukses, setPesanSukses] = useState('');

    useEffect(() => {
        function handleClickOutside(event) {
            if (dropdownSumberRef.current && !dropdownSumberRef.current.contains(event.target)) {
                setBukaDropdownSumber(false);
            }
        }
        document.addEventListener('mousedown', handleClickOutside);
        return () => document.removeEventListener('mousedown', handleClickOutside);
    }, []);

    const handleJalankanPencocokan = () => {
        router.get(
            window.location.pathname,
            { sumber: sumberPilihan },
            {
                preserveState: true,
                preserveScroll: true,
                onSuccess: () => {
                    setPesanSukses(
                        `Pencocokan otomatis terhadap database untuk periode ${periodeAktif} (${sumberPilihan}) selesai dijalankan.`
                    );
                    setTimeout(() => setPesanSukses(''), 4000);
                },
            }
        );
    };

    const handleTutupPeriode = () => {
        setSedangMenutup(true);
        router.post(
            route('laporan.tutup-periode'),
            { sumber: sumberPilihan },
            {
                preserveScroll: true,
                onFinish: () => {
                    setSedangMenutup(false);
                    setTampilModalTutup(false);
                },
            }
        );
    };

    const handleBukaArsipPeriode = (namaPeriode) => {
        setTampilModalRiwayat(false);
        router.get(
            window.location.pathname,
            { periode: namaPeriode },
            { preserveScroll: true }
        );
    };

    const handleKembaliKePeriodeAktif = () => {
        router.get(window.location.pathname, {}, { preserveScroll: true });
    };

    const handleUnduh = () => {
        window.print();
    };

    const handleSetujuiPenyesuaian = (item) => {
        setDataSelisih((prev) =>
            prev.map((row) =>
                row.id === item.id
                    ? { ...row, status: 'Diselesaikan', status_tipe: 'sukses' }
                    : row
            )
        );
        setItemSelisihTerpilih(null);
        setPesanSukses(`Catatan selisih untuk aset ${item.kode_aset} (${item.elemen_data}) ditandai selesai.`);
        setTimeout(() => setPesanSukses(''), 4000);
    };

    const formatRupiah = (angka) => {
        return 'Rp' + Number(angka || 0).toLocaleString('id-ID');
    };

    const opsiDaftarSumber = [
        'Semua Data (Fisik & Dokumen BAST)',
        'Data Fisik, Kondisi & Lokasi Aset',
        'Kelengkapan Dokumen BAST & Mutasi',
    ];

    const indeksMulai = dataSelisih.length === 0 ? 0 : (halamanSelisih - 1) * perHalaman + 1;
    const indeksAkhir = Math.min(halamanSelisih * perHalaman, dataSelisih.length);
    const jumlahBelumSelesai = dataSelisih.filter((d) => d.status !== 'Diselesaikan').length;

    const judulHalaman = peranKonteks === 'operator' ? 'Laporan dan rekonsiliasi' : 'Laporan aset';
    const breadcrumbHalaman = peranKonteks === 'operator' ? 'FTI / Laporan & rekonsiliasi' : 'FTI / Laporan aset';

    return (
        <AuthenticatedLayout>
            <Head title={judulHalaman} />

            {/* CSS Print Khusus Lembar Laporan Resmi A4 */}
            <style>{`
                @page {
                    size: A4 portrait;
                    margin: 12mm 15mm;
                }
                @media print {
                    body * {
                        visibility: hidden !important;
                    }
                    #lembar-laporan-resmi,
                    #lembar-laporan-resmi * {
                        visibility: visible !important;
                    }
                    #lembar-laporan-resmi {
                        display: block !important;
                        position: absolute !important;
                        left: 0 !important;
                        top: 0 !important;
                        width: 100% !important;
                        margin: 0 !important;
                        padding: 0 !important;
                        background: #ffffff !important;
                    }
                }
            `}</style>

            <div className="space-y-6">
                {/* Header Sesuai Desain Figma */}
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div>
                        <p className="text-xs font-medium text-ink-500">{breadcrumbHalaman}</p>
                        <h1 className="mt-1 text-2xl font-bold tracking-tight text-ink-900">
                            {judulHalaman}
                        </h1>
                        <p className="mt-1 text-sm text-ink-600">
                            {peranKonteks === 'operator'
                                ? 'Cocokkan inventaris fakultas dengan dokumen sumber dan hasil pemeriksaan fisik.'
                                : 'Ringkasan nilai aset, akumulasi penyusutan, dan status hasil rekonsiliasi inventaris Fakultas Teknologi Informasi.'}
                        </p>
                    </div>

                    <div className="flex flex-wrap items-center gap-2.5">
                        {(peranKonteks === 'pimpinan' || peranKonteks === 'kepala-kantor') && (
                            <Link
                                href={
                                    peranKonteks === 'kepala-kantor'
                                        ? route('kepala-kantor.laporan.pratinjau')
                                        : route('pimpinan.laporan.pratinjau')
                                }
                                className="inline-flex items-center gap-1.5 rounded-lg border border-line bg-white px-3.5 py-2.5 text-xs font-semibold text-ink-800 shadow-xs hover:bg-surface transition"
                            >
                                Pratinjau dokumen
                            </Link>
                        )}
                        <PrimaryButton
                            onClick={handleUnduh}
                            className="flex items-center gap-2 bg-brand-700 hover:bg-brand-800 shadow-sm px-4 py-2.5 text-sm whitespace-nowrap"
                        >
                            <svg className="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth="2">
                                <path strokeLinecap="round" strokeLinejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                            </svg>
                            {peranKonteks === 'operator' ? 'Unduh hasil rekonsiliasi' : 'Unduh laporan PDF'}
                        </PrimaryButton>
                    </div>
                </div>

                {/* Notifikasi Flash Sukses & Error */}
                {(pesanSukses || flash?.status) && (
                    <div className="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-xs font-semibold text-emerald-800 transition">
                        ✓ {pesanSukses || flash?.status}
                    </div>
                )}
                {errors?.periode && (
                    <div className="rounded-xl border border-amber-200 bg-amber-50 p-4 text-xs font-semibold text-amber-900 transition">
                        ! {errors.periode}
                    </div>
                )}
                {modeArsipPeriode && infoArsipPeriode && (
                    <div className="flex flex-col gap-3 rounded-xl border border-sky-200 bg-sky-50/80 p-4 text-xs text-sky-900 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <p className="font-bold">
                                Mode Arsip Periode Ditutup — {infoArsipPeriode.periode}
                            </p>
                            <p className="mt-0.5 text-sky-800">
                                Ditutup pada <strong>{infoArsipPeriode.tanggal_tutup}</strong> oleh{' '}
                                <strong>{infoArsipPeriode.operator}</strong>. Data bersifat arsip baca saja (tetap dapat diunduh sebagai PDF).
                            </p>
                        </div>
                        <button
                            type="button"
                            onClick={handleKembaliKePeriodeAktif}
                            className="inline-flex h-8 items-center justify-center rounded-lg border border-sky-300 bg-white px-3 text-xs font-semibold text-sky-800 shadow-2xs hover:bg-sky-100 transition whitespace-nowrap"
                        >
                            ← Kembali ke {periodeAktif}
                        </button>
                    </div>
                )}

                {/* 4 Stat Cards Ringkasan Rekonsiliasi (100% Otomatis dari Database) */}
                <StatGrid>
                    <StatCard
                        label="Aset pada master"
                        nilai={kpi.totalAset ?? '0'}
                        keterangan={`Per ${kpi.tanggalPosisi || '-'}`}
                        nada="netral"
                    />
                    <StatCard
                        label="Sudah dicocokkan"
                        nilai={kpi.sudahDicocokkan ?? '0'}
                        keterangan={`${kpi.persentaseCocok ?? '100%'} dari master inventaris`}
                        nada="sukses"
                    />
                    <StatCard
                        label="Selisih data"
                        nilai={String(jumlahBelumSelesai)}
                        keterangan={jumlahBelumSelesai > 0 ? 'Perlu tindak lanjut operator' : 'Seluruh data telah sesuai'}
                        nada={jumlahBelumSelesai > 0 ? 'peringatan' : 'sukses'}
                    />
                    <StatCard
                        label="Nilai perolehan"
                        nilai={kpi.nilaiPerolehan ?? 'Rp0'}
                        keterangan={`Nilai buku ${kpi.nilaiBuku ?? 'Rp0'}`}
                        nada="netral"
                    />
                </StatGrid>

                {/* Card 1: Periode Rekonsiliasi */}
                <Card className="p-6">
                    <h2 className="text-base font-bold text-ink-900">Periode rekonsiliasi</h2>

                    {/* Dua Kotak Filter Berdampingan */}
                    <div className="mt-4 grid grid-cols-1 gap-4 md:grid-cols-2">
                        {/* Box 1: Periode Aktif Otomatis (Tidak Bisa Lompat Bulan) */}
                        <div className="rounded-xl border border-line bg-surface/40 p-3.5">
                            <div className="flex items-center justify-between gap-2 mb-1">
                                <p className="text-xs font-medium text-ink-500">Periode berjalan</p>
                                <span
                                    className={`inline-flex items-center rounded-full px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide ${
                                        modeArsipPeriode
                                            ? 'bg-sky-100 text-sky-800'
                                            : 'bg-emerald-100 text-emerald-800'
                                    }`}
                                >
                                    {modeArsipPeriode ? 'Arsip ditutup' : 'Periode aktif'}
                                </span>
                            </div>
                            <div className="flex items-center justify-between">
                                <span className="text-sm font-bold text-ink-900 truncate">
                                    {periode}
                                </span>
                                <span className="text-[11px] text-ink-500 whitespace-nowrap ml-2">
                                    {modeArsipPeriode ? 'Mode baca' : 'Otomatis per bulan'}
                                </span>
                            </div>
                        </div>

                        {/* Box 2: Dropdown Sumber Pembanding Kustom */}
                        <div ref={dropdownSumberRef} className="relative">
                            <div
                                onClick={() => {
                                    if (!modeArsipPeriode) {
                                        setBukaDropdownSumber(!bukaDropdownSumber);
                                    }
                                }}
                                className={`rounded-xl border bg-white p-3.5 transition-all ${
                                    modeArsipPeriode
                                        ? 'cursor-not-allowed border-line bg-surface/40 opacity-80'
                                        : bukaDropdownSumber
                                            ? 'cursor-pointer border-brand-600 ring-2 ring-brand-500/20 shadow-xs'
                                            : 'cursor-pointer border-line hover:border-brand-500'
                                }`}
                            >
                                <p className="text-xs font-medium text-ink-500 mb-1">Sumber pembanding</p>
                                <div className="flex items-center justify-between">
                                    <span className="text-sm font-semibold text-ink-900 truncate">
                                        {sumberPilihan}
                                    </span>
                                    <svg
                                        className={`ml-2 h-4 w-4 text-ink-500 transition-transform duration-200 flex-shrink-0 ${
                                            bukaDropdownSumber ? 'rotate-180 text-brand-700' : ''
                                        }`}
                                        fill="none"
                                        viewBox="0 0 24 24"
                                        stroke="currentColor"
                                        strokeWidth="2"
                                    >
                                        <path strokeLinecap="round" strokeLinejoin="round" d="M19 9l-7 7-7-7" />
                                    </svg>
                                </div>
                            </div>

                            {bukaDropdownSumber && !modeArsipPeriode && (
                                <div className="absolute left-0 top-full z-40 mt-2 w-full overflow-hidden rounded-xl border border-line bg-white py-1.5 shadow-xl transition-all">
                                    {opsiDaftarSumber.map((s) => {
                                        const aktif = s === sumberPilihan;
                                        return (
                                            <div
                                                key={s}
                                                onClick={() => {
                                                    setSumberPilihan(s);
                                                    setBukaDropdownSumber(false);
                                                }}
                                                className={`flex cursor-pointer items-center justify-between px-4 py-2.5 text-xs transition ${
                                                    aktif
                                                        ? 'bg-brand-50/80 font-bold text-brand-900'
                                                        : 'text-ink-800 hover:bg-surface'
                                                }`}
                                            >
                                                <span className="truncate pr-2">{s}</span>
                                                {aktif && (
                                                    <svg className="h-4 w-4 text-brand-700 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth="2.5">
                                                        <path strokeLinecap="round" strokeLinejoin="round" d="M5 13l4 4L19 7" />
                                                    </svg>
                                                )}
                                            </div>
                                        );
                                    })}
                                </div>
                            )}
                        </div>
                    </div>

                    {/* Tombol Aksi di Bawah Filter */}
                    <div className="mt-5 flex flex-wrap items-center justify-end gap-3 border-t border-line/60 pt-4">
                        <button
                            type="button"
                            onClick={() => setTampilModalRiwayat(true)}
                            className="inline-flex h-9 items-center justify-center gap-1.5 rounded-lg border border-line bg-white px-4 text-xs font-semibold text-ink-700 shadow-xs hover:bg-surface hover:text-ink-900 transition whitespace-nowrap"
                        >
                            <span>Riwayat periode</span>
                            {riwayatPeriode.length > 0 && (
                                <span className="rounded-full bg-surface px-1.5 py-0.5 text-[10px] font-bold text-ink-700 border border-line">
                                    {riwayatPeriode.length}
                                </span>
                            )}
                        </button>
                        {!modeArsipPeriode && (
                            <button
                                type="button"
                                onClick={handleJalankanPencocokan}
                                className="inline-flex h-9 items-center justify-center gap-1.5 rounded-lg bg-brand-700 px-4 text-xs font-semibold text-white shadow-xs hover:bg-brand-800 transition whitespace-nowrap"
                            >
                                <svg className="h-3.5 w-3.5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth="2.5">
                                    <path strokeLinecap="round" strokeLinejoin="round" d="M5 13l4 4L19 7" />
                                </svg>
                                <span>{peranKonteks === 'operator' ? 'Jalankan pencocokan' : 'Terapkan filter'}</span>
                            </button>
                        )}
                        {peranKonteks === 'operator' && !modeArsipPeriode && (
                            <button
                                type="button"
                                disabled={!bisaTutupPeriode}
                                onClick={() => setTampilModalTutup(true)}
                                title={
                                    bisaTutupPeriode
                                        ? `Tutup periode ${periodeAktif} dan pindah ke bulan berikutnya`
                                        : 'Selesaikan seluruh selisih data terlebih dahulu sebelum menutup periode'
                                }
                                className={`inline-flex h-9 items-center justify-center gap-1.5 rounded-lg px-4 text-xs font-semibold transition whitespace-nowrap ${
                                    bisaTutupPeriode
                                        ? 'bg-emerald-700 text-white shadow-xs hover:bg-emerald-800 cursor-pointer'
                                        : 'border border-line bg-surface text-ink-400 cursor-not-allowed'
                                }`}
                            >
                                <svg className="h-3.5 w-3.5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth="2.2">
                                    <path strokeLinecap="round" strokeLinejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                                </svg>
                                <span>Tutup periode</span>
                            </button>
                        )}
                    </div>
                </Card>

                {/* Card 2: Hasil Pencocokan Data */}
                <Card className="p-6">
                    <h2 className="text-base font-bold text-ink-900">Hasil pencocokan data</h2>

                    {/* Navigasi Tab */}
                    <div className="mt-4 flex border-b border-line text-sm font-semibold">
                        <button
                            type="button"
                            onClick={() => setTabAktif('selisih')}
                            className={`pb-3 pr-6 text-sm transition-all border-b-2 ${
                                tabAktif === 'selisih'
                                    ? 'border-brand-700 text-brand-700'
                                    : 'border-transparent text-ink-500 hover:text-ink-800'
                            }`}
                        >
                            Selisih ({jumlahBelumSelesai})
                        </button>
                        <button
                            type="button"
                            onClick={() => setTabAktif('sesuai')}
                            className={`pb-3 px-6 text-sm transition-all border-b-2 ${
                                tabAktif === 'sesuai'
                                    ? 'border-brand-700 text-brand-700'
                                    : 'border-transparent text-ink-500 hover:text-ink-800'
                            }`}
                        >
                            Sesuai ({daftarSesuai.length})
                        </button>
                        <button
                            type="button"
                            onClick={() => setTabAktif('rekap')}
                            className={`pb-3 px-6 text-sm transition-all border-b-2 ${
                                tabAktif === 'rekap'
                                    ? 'border-brand-700 text-brand-700'
                                    : 'border-transparent text-ink-500 hover:text-ink-800'
                            }`}
                        >
                            Rekap laporan
                        </button>
                    </div>

                    {/* KONTEN TAB 1: Selisih */}
                    {tabAktif === 'selisih' && (
                        <div className="mt-4 space-y-4">
                            <div className="overflow-x-auto rounded-lg border border-line">
                                <table className="w-full text-left text-xs border-collapse">
                                    <thead>
                                        <tr className="bg-surface/80 border-b border-line text-[11px] font-bold text-ink-700 uppercase tracking-wider">
                                            <th className="py-3 px-4">KODE ASET</th>
                                            <th className="py-3 px-4">ELEMEN DATA</th>
                                            <th className="py-3 px-4">MASTER ASET</th>
                                            <th className="py-3 px-4">DATA PEMBANDING</th>
                                            <th className="py-3 px-4">STATUS</th>
                                            <th className="py-3 px-4 text-right">AKSI</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-line bg-white text-ink-900">
                                        {barisSelisihTampil.length === 0 ? (
                                            <tr>
                                                <td colSpan="6" className="py-8 text-center text-ink-500 italic">
                                                    Tidak ada selisih data ditemukan. Seluruh inventaris telah sinkron!
                                                </td>
                                            </tr>
                                        ) : (
                                            barisSelisihTampil.map((item) => {
                                                const selesai = item.status === 'Diselesaikan';
                                                return (
                                                    <tr key={item.id} className="hover:bg-surface/40 transition">
                                                        <td className="py-3.5 px-4 font-mono font-bold text-ink-900 whitespace-nowrap">
                                                            {item.kode_aset}
                                                        </td>
                                                        <td className="py-3.5 px-4 font-medium text-ink-900 whitespace-nowrap">
                                                            {item.elemen_data}
                                                        </td>
                                                        <td className="py-3.5 px-4 text-ink-700">
                                                            {item.master_aset}
                                                        </td>
                                                        <td className="py-3.5 px-4 font-medium text-ink-800">
                                                            {item.data_pembanding}
                                                        </td>
                                                        <td className="py-3.5 px-4 whitespace-nowrap">
                                                            <span
                                                                className={`font-semibold px-2 py-0.5 rounded border ${
                                                                    selesai
                                                                        ? 'text-emerald-700 bg-emerald-50 border-emerald-200'
                                                                        : 'text-amber-700 bg-amber-50 border-amber-200'
                                                                }`}
                                                            >
                                                                {item.status}
                                                            </span>
                                                        </td>
                                                        <td className="py-3.5 px-4 text-right whitespace-nowrap">
                                                            <button
                                                                type="button"
                                                                onClick={() => setItemSelisihTerpilih(item)}
                                                                className="font-semibold text-brand-700 hover:text-brand-900 hover:underline"
                                                            >
                                                                {peranKonteks === 'operator' ? `${item.aksi} →` : 'Lihat rincian →'}
                                                            </button>
                                                        </td>
                                                    </tr>
                                                );
                                            })
                                        )}
                                    </tbody>
                                </table>
                            </div>

                            {/* Navigasi Pagination Interaktif */}
                            <div className="flex items-center justify-between text-xs text-ink-500 pt-1">
                                <span>
                                    Menampilkan {indeksMulai}–{indeksAkhir} dari {dataSelisih.length} data
                                </span>
                                <div className="flex items-center gap-1 font-medium">
                                    <button
                                        type="button"
                                        disabled={halamanSelisih <= 1}
                                        onClick={() => setHalamanSelisih((p) => Math.max(1, p - 1))}
                                        className="rounded px-2 py-0.5 text-ink-500 hover:bg-surface disabled:opacity-40"
                                    >
                                        ‹
                                    </button>
                                    {Array.from({ length: totalHalamanSelisih }, (_, i) => i + 1).map((hal) => (
                                        <button
                                            key={hal}
                                            type="button"
                                            onClick={() => setHalamanSelisih(hal)}
                                            className={`rounded px-2.5 py-0.5 transition ${
                                                hal === halamanSelisih
                                                    ? 'bg-brand-50 text-brand-700 font-bold'
                                                    : 'hover:bg-surface text-ink-700'
                                            }`}
                                        >
                                            {hal}
                                        </button>
                                    ))}
                                    <button
                                        type="button"
                                        disabled={halamanSelisih >= totalHalamanSelisih}
                                        onClick={() => setHalamanSelisih((p) => Math.min(totalHalamanSelisih, p + 1))}
                                        className="rounded px-2 py-0.5 text-ink-500 hover:bg-surface disabled:opacity-40"
                                    >
                                        ›
                                    </button>
                                </div>
                            </div>

                            {/* Banner Peringatan Sesuai Desain Figma */}
                            {jumlahBelumSelesai > 0 && (
                                <div className="rounded-xl border border-amber-200 bg-amber-50/70 p-4 text-xs font-medium text-amber-900 leading-relaxed">
                                    Periode belum dapat ditutup selama selisih belum diselesaikan. Setiap penyesuaian harus memiliki bukti pendukung.
                                </div>
                            )}
                        </div>
                    )}

                    {/* KONTEN TAB 2: Sesuai */}
                    {tabAktif === 'sesuai' && (
                        <div className="mt-4 space-y-4">
                            <div className="overflow-x-auto rounded-lg border border-line">
                                <table className="w-full text-left text-xs border-collapse">
                                    <thead>
                                        <tr className="bg-surface/80 border-b border-line text-[11px] font-bold text-ink-700 uppercase tracking-wider">
                                            <th className="py-3 px-4">KODE ASET</th>
                                            <th className="py-3 px-4">NAMA BARANG</th>
                                            <th className="py-3 px-4">KATEGORI</th>
                                            <th className="py-3 px-4">LOKASI</th>
                                            <th className="py-3 px-4">KONDISI</th>
                                            <th className="py-3 px-4 text-center">HASIL COCOK</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-line bg-white text-ink-900">
                                        {daftarSesuai.length === 0 ? (
                                            <tr>
                                                <td colSpan="6" className="py-8 text-center text-ink-500 italic">
                                                    Belum ada aset yang 100% sesuai tanpa catatan selisih.
                                                </td>
                                            </tr>
                                        ) : (
                                            daftarSesuai.map((item) => (
                                                <tr key={item.id_aset} className="hover:bg-surface/40 transition">
                                                    <td className="py-3 px-4 font-mono font-bold text-ink-900 whitespace-nowrap">
                                                        {item.kode_aset}
                                                    </td>
                                                    <td className="py-3 px-4 font-medium text-ink-900">
                                                        {item.nama_barang}
                                                    </td>
                                                    <td className="py-3 px-4 text-ink-600">
                                                        {item.kategori}
                                                    </td>
                                                    <td className="py-3 px-4 text-ink-700">
                                                        {item.lokasi}
                                                    </td>
                                                    <td className="py-3 px-4">
                                                        <span className="font-semibold text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded border border-emerald-200">
                                                            {item.kondisi}
                                                        </span>
                                                    </td>
                                                    <td className="py-3 px-4 text-center">
                                                        <span className="inline-flex items-center gap-1 font-bold text-brand-700 text-xs">
                                                            ✓ Sesuai
                                                        </span>
                                                    </td>
                                                </tr>
                                            ))
                                        )}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    )}

                    {/* KONTEN TAB 3: Rekap Laporan Penyusutan & Nilai Buku */}
                    {tabAktif === 'rekap' && (
                        <div className="mt-4 space-y-4">
                            <div className="overflow-x-auto rounded-lg border border-line">
                                <table className="w-full text-left text-xs border-collapse">
                                    <thead>
                                        <tr className="bg-surface/80 border-b border-line text-[11px] font-bold text-ink-700 uppercase tracking-wider">
                                            <th className="py-3 px-4">KODE</th>
                                            <th className="py-3 px-4">KATEGORI ASET</th>
                                            <th className="py-3 px-4 text-center">MASA MANFAAT</th>
                                            <th className="py-3 px-4 text-center">UNIT</th>
                                            <th className="py-3 px-4 text-right">HARGA PEROLEHAN</th>
                                            <th className="py-3 px-4 text-right">AKUMULASI PENYUSUTAN</th>
                                            <th className="py-3 px-4 text-right">NILAI BUKU</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-line bg-white text-ink-900">
                                        {rekapPerKategori.map((k) => (
                                            <tr key={k.kode} className="hover:bg-surface/40 transition">
                                                <td className="py-3 px-4 font-mono font-bold text-ink-900">
                                                    {k.kode}
                                                </td>
                                                <td className="py-3 px-4 font-medium text-ink-900">
                                                    {k.nama}
                                                </td>
                                                <td className="py-3 px-4 text-center text-ink-600">
                                                    {k.masa_manfaat} tahun
                                                </td>
                                                <td className="py-3 px-4 text-center text-ink-700 font-semibold">
                                                    {k.jumlah_aset}
                                                </td>
                                                <td className="py-3 px-4 text-right font-medium text-ink-900">
                                                    {formatRupiah(k.harga_perolehan)}
                                                </td>
                                                <td className="py-3 px-4 text-right text-rose-700">
                                                    {formatRupiah(k.penyusutan)}
                                                </td>
                                                <td className="py-3 px-4 text-right font-bold text-brand-700">
                                                    {formatRupiah(k.nilai_buku)}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                    <tfoot>
                                        <tr className="border-t-2 border-line bg-surface font-bold text-ink-900 text-xs">
                                            <td colSpan="4" className="py-3.5 px-4 uppercase tracking-wider">
                                                TOTAL KESELURUHAN
                                            </td>
                                            <td className="py-3.5 px-4 text-right">
                                                {formatRupiah(totalRekap.harga_perolehan)}
                                            </td>
                                            <td className="py-3.5 px-4 text-right text-rose-700">
                                                {formatRupiah(totalRekap.penyusutan)}
                                            </td>
                                            <td className="py-3.5 px-4 text-right text-brand-800 text-sm">
                                                {formatRupiah(totalRekap.nilai_buku)}
                                            </td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                        </div>
                    )}
                </Card>

                {/* Lembar Dokumen Resmi Laporan Rekonsiliasi & Penyusutan (Khusus Saat Cetak / Unduh PDF) */}
                <div id="lembar-laporan-resmi" className="hidden">
                    <div className="bg-white p-4 text-xs text-ink-900">
                        <div className="flex items-start gap-4 border-b-2 border-ink-900 pb-3">
                            <div className="flex-shrink-0 pt-1">
                                <img
                                    src="/images/logo-fti-ikon.png"
                                    alt="Logo FTI Universitas Andalas"
                                    className="h-12 w-12 object-contain"
                                />
                            </div>
                            <div>
                                <p className="text-sm font-bold uppercase">UNIVERSITAS ANDALAS</p>
                                <p className="text-lg font-extrabold uppercase">FAKULTAS TEKNOLOGI INFORMASI</p>
                                <p className="text-[11px] text-ink-500">Kampus Limau Manis, Padang 25163 • fti.unand.ac.id</p>
                            </div>
                        </div>

                        <div className="my-5 text-center">
                            <h2 className="text-base font-extrabold uppercase tracking-wider">
                                BERITA ACARA & LAPORAN REKONSILIASI INVENTARIS ASET
                            </h2>
                            <p className="mt-1 text-xs text-ink-600">
                                Periode: {periode} • Sumber Pembanding: {sumberPilihan}
                            </p>
                        </div>

                        <h3 className="mt-4 mb-2 font-bold uppercase text-ink-800">I. Rekapitulasi Nilai Perolehan & Penyusutan</h3>
                        <table className="w-full border-collapse border border-line text-left text-[11px]">
                            <thead>
                                <tr className="border-b border-line bg-surface font-bold">
                                    <th className="border-r border-line p-2">Kode</th>
                                    <th className="border-r border-line p-2">Kategori Aset</th>
                                    <th className="border-r border-line p-2 text-center">Unit</th>
                                    <th className="border-r border-line p-2 text-right">Harga Perolehan</th>
                                    <th className="border-r border-line p-2 text-right">Akumulasi Penyusutan</th>
                                    <th className="p-2 text-right">Nilai Buku</th>
                                </tr>
                            </thead>
                            <tbody>
                                {rekapPerKategori.map((k) => (
                                    <tr key={k.kode} className="border-b border-line">
                                        <td className="border-r border-line p-2 font-mono font-bold">{k.kode}</td>
                                        <td className="border-r border-line p-2">{k.nama}</td>
                                        <td className="border-r border-line p-2 text-center">{k.jumlah_aset}</td>
                                        <td className="border-r border-line p-2 text-right">{formatRupiah(k.harga_perolehan)}</td>
                                        <td className="border-r border-line p-2 text-right">{formatRupiah(k.penyusutan)}</td>
                                        <td className="p-2 text-right font-bold">{formatRupiah(k.nilai_buku)}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>

                        <h3 className="mt-6 mb-2 font-bold uppercase text-ink-800">II. Daftar Temuan Selisih Rekonsiliasi</h3>
                        <table className="w-full border-collapse border border-line text-left text-[11px]">
                            <thead>
                                <tr className="border-b border-line bg-surface font-bold">
                                    <th className="border-r border-line p-2">Kode Aset</th>
                                    <th className="border-r border-line p-2">Elemen Data</th>
                                    <th className="border-r border-line p-2">Master Aset</th>
                                    <th className="border-r border-line p-2">Data Pembanding</th>
                                    <th className="p-2">Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                {dataSelisih.map((item) => (
                                    <tr key={item.id} className="border-b border-line">
                                        <td className="border-r border-line p-2 font-mono font-bold">{item.kode_aset}</td>
                                        <td className="border-r border-line p-2">{item.elemen_data}</td>
                                        <td className="border-r border-line p-2">{item.master_aset}</td>
                                        <td className="border-r border-line p-2">{item.data_pembanding}</td>
                                        <td className="p-2">{item.status}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>

                        <div className="mt-10 flex flex-row items-start justify-between gap-8">
                            <div className="w-1/2 max-w-[240px]">
                                <p className="font-semibold">Mengetahui, Dekan FTI,</p>
                                <div className="my-3 h-20" aria-hidden="true" />
                                <p className="font-bold border-b border-ink-800 pb-0.5">
                                    {penandatangan?.pimpinan || 'Prof. Dr. Lusi Susanti, S.T., M.Eng.'}
                                </p>
                            </div>
                            <div className="w-1/2 max-w-[240px]">
                                <p className="font-semibold">Padang, {kpi.tanggalPosisi || '-'}</p>
                                <p className="font-semibold">Kasi Keuangan dan Aset,</p>
                                <div className="my-3 h-20" aria-hidden="true" />
                                <p className="font-bold border-b border-ink-800 pb-0.5">
                                    {penandatangan?.kasi_aset || penandatangan?.operator || 'Widya Astuti, SE., M.Si'}
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {/* Modal Detail Tindak Lanjut Selisih */}
            <Modal show={!!itemSelisihTerpilih} onClose={() => setItemSelisihTerpilih(null)} maxWidth="lg">
                {itemSelisihTerpilih && (
                    <div className="p-6">
                        <div className="flex items-center justify-between border-b border-line pb-3">
                            <div>
                                <h3 className="text-base font-bold text-ink-900">
                                    Tindak Lanjut Selisih Data
                                </h3>
                                <p className="text-xs text-ink-500 font-mono mt-0.5">
                                    {itemSelisihTerpilih.kode_aset} {itemSelisihTerpilih.nama_barang ? `• ${itemSelisihTerpilih.nama_barang}` : ''}
                                </p>
                            </div>
                            <span className="rounded-md bg-amber-50 px-2.5 py-1 text-xs font-semibold text-amber-700 border border-amber-200">
                                {itemSelisihTerpilih.status}
                            </span>
                        </div>

                        <div className="mt-4 space-y-3 text-xs">
                            <div className="rounded-lg bg-surface/50 p-3 space-y-1.5 border border-line">
                                <p className="text-ink-500 font-medium">Elemen Data: <strong className="text-ink-900">{itemSelisihTerpilih.elemen_data}</strong></p>
                                <p className="text-ink-500">Nilai di Master Aset: <strong className="text-ink-900">{itemSelisihTerpilih.master_aset}</strong></p>
                                <p className="text-ink-500">Temuan Data Pembanding: <strong className="text-brand-800">{itemSelisihTerpilih.data_pembanding}</strong></p>
                            </div>

                            <p className="text-ink-600 leading-relaxed">
                                {itemSelisihTerpilih.keterangan_detail}
                            </p>
                        </div>

                        <div className="mt-6 flex flex-wrap items-center justify-between gap-3 border-t border-line pt-4">
                            {peranKonteks === 'operator' && itemSelisihTerpilih.href ? (
                                <div className="flex flex-wrap items-center gap-3">
                                    <Link
                                        href={itemSelisihTerpilih.href}
                                        className="inline-flex items-center gap-1.5 rounded-lg bg-brand-600 px-3.5 py-2 text-xs font-semibold text-white shadow-2xs transition hover:bg-brand-700"
                                    >
                                        {itemSelisihTerpilih.label_tautan || 'Atasi Masalah Sekarang →'}
                                    </Link>
                                    {itemSelisihTerpilih.href_alternatif && (
                                        <Link
                                            href={itemSelisihTerpilih.href_alternatif}
                                            className="inline-flex items-center gap-1 text-xs font-semibold text-brand-700 hover:text-brand-900 hover:underline"
                                        >
                                            {itemSelisihTerpilih.label_alternatif || 'Buka Modul Terkait →'}
                                        </Link>
                                    )}
                                </div>
                            ) : (
                                <span />
                            )}

                            <div className="flex items-center gap-2.5">
                                <SecondaryButton onClick={() => setItemSelisihTerpilih(null)}>
                                    Tutup
                                </SecondaryButton>
                                {peranKonteks === 'operator' && (
                                    <SecondaryButton
                                        onClick={() => handleSetujuiPenyesuaian(itemSelisihTerpilih)}
                                        className="text-xs px-3 py-2"
                                    >
                                        Tandai Selesai Sementara
                                    </SecondaryButton>
                                )}
                            </div>
                        </div>
                    </div>
                )}
            </Modal>

            {/* Modal Riwayat Periode (Data Asli dari Database) */}
            <Modal show={tampilModalRiwayat} onClose={() => setTampilModalRiwayat(false)} maxWidth="2xl">
                <div className="p-6">
                    <div className="flex items-center justify-between border-b border-line pb-3">
                        <div>
                            <h3 className="text-base font-bold text-ink-900">
                                Riwayat Rekonsiliasi Periode Sebelumnya
                            </h3>
                            <p className="mt-0.5 text-xs text-ink-500">
                                Periode aktif saat ini: <strong className="text-ink-800">{periodeAktif}</strong>
                            </p>
                        </div>
                        <button
                            type="button"
                            onClick={() => setTampilModalRiwayat(false)}
                            className="rounded-lg p-1 text-ink-400 hover:bg-surface hover:text-ink-600 transition"
                        >
                            <svg className="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth="2">
                                <path strokeLinecap="round" strokeLinejoin="round" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>

                    <div className="mt-4 overflow-x-auto rounded-xl border border-line">
                        {riwayatPeriode.length === 0 ? (
                            <div className="bg-surface/40 px-5 py-8 text-center text-xs text-ink-600 leading-relaxed">
                                <p className="font-semibold text-ink-800">Belum ada periode rekonsiliasi yang ditutup.</p>
                                <p className="mt-1">
                                    Setelah seluruh selisih data pada periode <strong>{periodeAktif}</strong> diselesaikan (0 selisih), tombol <strong>Tutup periode</strong> akan aktif untuk mengarsipkan periode tersebut ke sini.
                                </p>
                            </div>
                        ) : (
                            <table className="w-full text-left text-xs">
                                <thead className="bg-surface/80 text-[11px] font-bold text-ink-700 uppercase">
                                    <tr className="border-b border-line">
                                        <th className="py-2.5 px-3">Periode</th>
                                        <th className="py-2.5 px-3">Tanggal Tutup</th>
                                        <th className="py-2.5 px-3">Operator</th>
                                        <th className="py-2.5 px-3 text-center">Aset Cocok</th>
                                        <th className="py-2.5 px-3 text-center">Status</th>
                                        <th className="py-2.5 px-3 text-right">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-line bg-white">
                                    {riwayatPeriode.map((r) => (
                                        <tr key={r.id} className="hover:bg-surface/50 transition">
                                            <td className="py-3 px-3 font-semibold text-ink-900 whitespace-nowrap">{r.periode}</td>
                                            <td className="py-3 px-3 text-ink-600 whitespace-nowrap">{r.tanggal_tutup}</td>
                                            <td className="py-3 px-3 text-ink-700">{r.operator}</td>
                                            <td className="py-3 px-3 text-center font-mono text-ink-700">
                                                {r.total_sesuai}/{r.total_aset}
                                            </td>
                                            <td className="py-3 px-3 text-center">
                                                <span className="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/20">
                                                    {r.status}
                                                </span>
                                            </td>
                                            <td className="py-3 px-3 text-right whitespace-nowrap">
                                                <button
                                                    type="button"
                                                    onClick={() => handleBukaArsipPeriode(r.periode)}
                                                    className="font-semibold text-brand-700 hover:text-brand-900 hover:underline"
                                                >
                                                    Lihat arsip
                                                </button>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        )}
                    </div>

                    <div className="mt-5 flex justify-end gap-2">
                        {modeArsipPeriode && (
                            <SecondaryButton onClick={handleKembaliKePeriodeAktif} className="text-xs px-4 py-2">
                                Kembali ke {periodeAktif}
                            </SecondaryButton>
                        )}
                        <SecondaryButton onClick={() => setTampilModalRiwayat(false)} className="text-xs px-4 py-2">
                            Tutup
                        </SecondaryButton>
                    </div>
                </div>
            </Modal>

            {/* Modal Konfirmasi Tutup Periode */}
            <Modal show={tampilModalTutup} onClose={() => !sedangMenutup && setTampilModalTutup(false)} maxWidth="md">
                <div className="p-6">
                    <h3 className="text-base font-bold text-ink-900">
                        Tutup Periode {periodeAktif}?
                    </h3>
                    <p className="mt-2 text-xs text-ink-600 leading-relaxed">
                        Seluruh selisih data pada periode <strong>{periodeAktif}</strong> telah selesai (0 selisih). Setelah ditutup, periode ini akan tersimpan permanen di <strong>Riwayat Periode</strong> sebagai arsip dan periode aktif otomatis berpindah ke bulan berikutnya.
                    </p>
                    <div className="mt-5 flex items-center justify-end gap-2.5 border-t border-line pt-4">
                        <SecondaryButton
                            type="button"
                            disabled={sedangMenutup}
                            onClick={() => setTampilModalTutup(false)}
                            className="text-xs px-4 py-2"
                        >
                            Batal
                        </SecondaryButton>
                        <button
                            type="button"
                            disabled={sedangMenutup}
                            onClick={handleTutupPeriode}
                            className="inline-flex h-9 items-center justify-center rounded-lg bg-emerald-700 px-4 text-xs font-semibold text-white shadow-xs hover:bg-emerald-800 disabled:opacity-60 transition"
                        >
                            {sedangMenutup ? 'Menyimpan...' : 'Ya, Tutup Periode'}
                        </button>
                    </div>
                </div>
            </Modal>
        </AuthenticatedLayout>
    );
}
