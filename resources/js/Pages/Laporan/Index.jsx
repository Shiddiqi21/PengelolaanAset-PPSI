import { LembarCetakLaporanResmi, ModalRekonsiliasiLaporan } from '@/Components/Laporan/ModalRekonsiliasiLaporan';
import { TabLaporanPenerimaan, TabLaporanPenghapusan } from '@/Components/Laporan/TabLaporanPenerimaanDanPenghapusan';
import Card from '@/Components/ui/Card';
import StatCard, { StatGrid } from '@/Components/ui/StatCard';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, router } from '@inertiajs/react';
import { useEffect, useMemo, useRef, useState } from 'react';

export default function Index({
    peranKonteks = 'operator',
    kpi = {},
    periode = 'Oktober 2026',
    sumberPembanding = 'Inventaris fisik & dokumen perolehan',
    filterMetode = 'semua',
    daftarSelisih = [],
    daftarSesuai = [],
    laporanPenerimaan = [],
    laporanPenghapusan = [],
    rekapPerKategori = [],
    totalRekap = {},
    penandatangan = {},
}) {
    // Tab Aktif: 'selisih' | 'sesuai' | 'rekap'
    const [tabAktif, setTabAktif] = useState('selisih');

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

    // Periode & Sumber Pembanding Filter
    const [periodePilihan, setPeriodePilihan] = useState(periode);
    const [sumberPilihan, setSumberPilihan] = useState(sumberPembanding);

    // State Custom Dropdowns
    const [bukaDropdownPeriode, setBukaDropdownPeriode] = useState(false);
    const [bukaDropdownSumber, setBukaDropdownSumber] = useState(false);
    const dropdownPeriodeRef = useRef(null);
    const dropdownSumberRef = useRef(null);

    // Modal Riwayat Periode & Detail Selisih
    const [tampilModalRiwayat, setTampilModalRiwayat] = useState(false);
    const [itemSelisihTerpilih, setItemSelisihTerpilih] = useState(null);

    // Notifikasi Pencocokan Sukses
    const [pesanSukses, setPesanSukses] = useState('');

    useEffect(() => {
        function handleClickOutside(event) {
            if (dropdownPeriodeRef.current && !dropdownPeriodeRef.current.contains(event.target)) {
                setBukaDropdownPeriode(false);
            }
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
            { periode: periodePilihan, sumber: sumberPilihan },
            {
                preserveState: true,
                preserveScroll: true,
                onSuccess: () => {
                    setPesanSukses(
                        `Pencocokan otomatis terhadap database untuk periode ${periodePilihan} (${sumberPilihan}) selesai dijalankan.`
                    );
                    setTimeout(() => setPesanSukses(''), 4000);
                },
            }
        );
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

    const opsiDaftarPeriode = [
        'Oktober 2026',
        'September 2026',
        'Agustus 2026',
        'Semester Ganjil 2026/2027',
    ];

    const opsiDaftarSumber = [
        'Inventaris fisik & dokumen perolehan',
        'Hasil sensus barang milik negara',
        'Catatan BAST mutasi & penerimaan',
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
                            Cocokkan inventaris fakultas dengan dokumen sumber dan hasil pemeriksaan fisik.
                        </p>
                    </div>

                    <div className="flex flex-wrap items-center gap-2.5">
                        {peranKonteks === 'pimpinan' && (
                            <Link
                                href={route('pimpinan.laporan.pratinjau')}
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
                            Unduh hasil rekonsiliasi
                        </PrimaryButton>
                    </div>
                </div>

                {/* Notifikasi Flash Sukses */}
                {pesanSukses && (
                    <div className="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-xs font-semibold text-emerald-800 transition">
                        ✓ {pesanSukses}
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

                    {/* Dua Kotak Filter Berdampingan (Custom Dropdown Elegan) */}
                    <div className="mt-4 grid grid-cols-1 gap-4 md:grid-cols-2">
                        {/* Box 1: Dropdown Periode Kustom */}
                        <div ref={dropdownPeriodeRef} className="relative">
                            <div
                                onClick={() => {
                                    setBukaDropdownPeriode(!bukaDropdownPeriode);
                                    setBukaDropdownSumber(false);
                                }}
                                className={`cursor-pointer rounded-xl border bg-white p-3.5 transition-all ${
                                    bukaDropdownPeriode
                                        ? 'border-brand-600 ring-2 ring-brand-500/20 shadow-xs'
                                        : 'border-line hover:border-brand-500'
                                }`}
                            >
                                <p className="text-xs font-medium text-ink-500 mb-1">Periode</p>
                                <div className="flex items-center justify-between">
                                    <span className="text-sm font-semibold text-ink-900 truncate">
                                        {periodePilihan}
                                    </span>
                                    <svg
                                        className={`ml-2 h-4 w-4 text-ink-500 transition-transform duration-200 flex-shrink-0 ${
                                            bukaDropdownPeriode ? 'rotate-180 text-brand-700' : ''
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

                            {bukaDropdownPeriode && (
                                <div className="absolute left-0 top-full z-40 mt-2 w-full overflow-hidden rounded-xl border border-line bg-white py-1.5 shadow-xl transition-all">
                                    {opsiDaftarPeriode.map((p) => {
                                        const aktif = p === periodePilihan;
                                        return (
                                            <div
                                                key={p}
                                                onClick={() => {
                                                    setPeriodePilihan(p);
                                                    setBukaDropdownPeriode(false);
                                                }}
                                                className={`flex cursor-pointer items-center justify-between px-4 py-2.5 text-xs transition ${
                                                    aktif
                                                        ? 'bg-brand-50/80 font-bold text-brand-900'
                                                        : 'text-ink-800 hover:bg-surface'
                                                }`}
                                            >
                                                <span>{p}</span>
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

                        {/* Box 2: Dropdown Sumber Pembanding Kustom */}
                        <div ref={dropdownSumberRef} className="relative">
                            <div
                                onClick={() => {
                                    setBukaDropdownSumber(!bukaDropdownSumber);
                                    setBukaDropdownPeriode(false);
                                }}
                                className={`cursor-pointer rounded-xl border bg-white p-3.5 transition-all ${
                                    bukaDropdownSumber
                                        ? 'border-brand-600 ring-2 ring-brand-500/20 shadow-xs'
                                        : 'border-line hover:border-brand-500'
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

                            {bukaDropdownSumber && (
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
                    <div className="mt-5 flex items-center justify-end gap-3 border-t border-line/60 pt-4">
                        <button
                            type="button"
                            onClick={() => setTampilModalRiwayat(true)}
                            className="inline-flex h-9 items-center justify-center rounded-lg border border-line bg-white px-4 text-xs font-semibold text-ink-700 shadow-xs hover:bg-surface hover:text-ink-900 transition whitespace-nowrap"
                        >
                            Riwayat periode
                        </button>
                        <button
                            type="button"
                            onClick={handleJalankanPencocokan}
                            className="inline-flex h-9 items-center justify-center gap-1.5 rounded-lg bg-brand-700 px-4 text-xs font-semibold text-white shadow-xs hover:bg-brand-800 transition whitespace-nowrap"
                        >
                            <svg className="h-3.5 w-3.5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth="2.5">
                                <path strokeLinecap="round" strokeLinejoin="round" d="M5 13l4 4L19 7" />
                            </svg>
                            <span>Jalankan pencocokan</span>
                        </button>
                    </div>
                </Card>

                {/* Card 2: Hasil Pencocokan Data */}
                <Card className="p-6">
                    <h2 className="text-base font-bold text-ink-900">Hasil pencocokan data</h2>

                    {/* Navigasi Tab */}
                    <div className="mt-4 flex flex-wrap border-b border-line text-sm font-semibold">
                        <button
                            type="button"
                            onClick={() => setTabAktif('selisih')}
                            className={`pb-3 pr-5 text-sm transition-all border-b-2 ${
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
                            className={`pb-3 px-5 text-sm transition-all border-b-2 ${
                                tabAktif === 'sesuai'
                                    ? 'border-brand-700 text-brand-700'
                                    : 'border-transparent text-ink-500 hover:text-ink-800'
                            }`}
                        >
                            Sesuai ({daftarSesuai.length})
                        </button>
                        <button
                            type="button"
                            onClick={() => setTabAktif('penerimaan')}
                            className={`pb-3 px-5 text-sm transition-all border-b-2 ${
                                tabAktif === 'penerimaan'
                                    ? 'border-brand-700 text-brand-700'
                                    : 'border-transparent text-ink-500 hover:text-ink-800'
                            }`}
                        >
                            Penerimaan & Metode ({laporanPenerimaan.length})
                        </button>
                        <button
                            type="button"
                            onClick={() => setTabAktif('penghapusan')}
                            className={`pb-3 px-5 text-sm transition-all border-b-2 ${
                                tabAktif === 'penghapusan'
                                    ? 'border-brand-700 text-brand-700'
                                    : 'border-transparent text-ink-500 hover:text-ink-800'
                            }`}
                        >
                            Penghapusan & Lelang ({laporanPenghapusan.length})
                        </button>
                        <button
                            type="button"
                            onClick={() => setTabAktif('rekap')}
                            className={`pb-3 px-5 text-sm transition-all border-b-2 ${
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
                                                                {item.aksi} →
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
                                            <th className="py-3 px-4">METODE PEROLEHAN</th>
                                            <th className="py-3 px-4">LOKASI</th>
                                            <th className="py-3 px-4">KONDISI</th>
                                            <th className="py-3 px-4 text-center">HASIL COCOK</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-line bg-white text-ink-900">
                                        {daftarSesuai.length === 0 ? (
                                            <tr>
                                                <td colSpan="7" className="py-8 text-center text-ink-500 italic">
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
                                                        <span className="font-medium">{item.metode_label || '-'}</span>
                                                        {item.asal_hibah && (
                                                            <p className="text-[11px] text-emerald-700">Hibah: {item.asal_hibah}</p>
                                                        )}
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

                    {/* KONTEN TAB 3: Penerimaan & Metode Perolehan */}
                    {tabAktif === 'penerimaan' && (
                        <TabLaporanPenerimaan
                            laporanPenerimaan={laporanPenerimaan}
                            filterMetodeAwal={filterMetode}
                        />
                    )}

                    {/* KONTEN TAB 4: Penghapusan & Harga Lelang */}
                    {tabAktif === 'penghapusan' && (
                        <TabLaporanPenghapusan
                            laporanPenghapusan={laporanPenghapusan}
                            formatRupiah={formatRupiah}
                        />
                    )}

                    {/* KONTEN TAB 5: Rekap Laporan Penyusutan & Nilai Buku */}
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
                <LembarCetakLaporanResmi
                    periodePilihan={periodePilihan}
                    sumberPilihan={sumberPilihan}
                    rekapPerKategori={rekapPerKategori}
                    dataSelisih={dataSelisih}
                    penandatangan={penandatangan}
                    kpi={kpi}
                    formatRupiah={formatRupiah}
                />
            </div>

            <ModalRekonsiliasiLaporan
                itemSelisihTerpilih={itemSelisihTerpilih}
                onTutupSelisih={() => setItemSelisihTerpilih(null)}
                peranKonteks={peranKonteks}
                onSetujuiPenyesuaian={handleSetujuiPenyesuaian}
                tampilModalRiwayat={tampilModalRiwayat}
                onTutupRiwayat={() => setTampilModalRiwayat(false)}
            />
        </AuthenticatedLayout>
    );
}
