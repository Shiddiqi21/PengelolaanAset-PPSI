import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import Alert from '@/Components/ui/Alert';
import Card from '@/Components/ui/Card';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';

export default function KartuKendaliIndex({
    daftarRuangan = [],
    ruanganAktif = null,
    penandatangan = {},
    daftarAset = [],
    daftarAsetDir = [],
    tanggalPosisi = '1 Januari 2026',
    tahunDir = 2026,
    modeArsip = false,
    filter = {},
}) {
    const { flash } = usePage().props;
    const [bukaDropdown, setBukaDropdown] = useState(false);
    const [modeTabel, setModeTabel] = useState('dir'); // 'dir' (agregat resmi) | 'rinci' (per kode aset)
    const [editIdentitas, setEditIdentitas] = useState(false);
    const dropdownRef = useRef(null);

    const formIdentitas = useForm({
        kode_upb: ruanganAktif?.kode_upb || '018',
        unit_pemakai: ruanganAktif?.unit_pemakai || ruanganAktif?.unit || '',
        tanggal: filter?.tanggal || '',
    });

    useEffect(() => {
        formIdentitas.setData({
            kode_upb: ruanganAktif?.kode_upb || '018',
            unit_pemakai: ruanganAktif?.unit_pemakai || ruanganAktif?.unit || '',
            tanggal: filter?.tanggal || '',
        });
    }, [ruanganAktif?.id_ruangan, ruanganAktif?.kode_upb, ruanganAktif?.unit_pemakai]);

    useEffect(() => {
        const tanganiKlikLuar = (e) => {
            if (dropdownRef.current && !dropdownRef.current.contains(e.target)) {
                setBukaDropdown(false);
            }
        };
        document.addEventListener('mousedown', tanganiKlikLuar);
        return () => document.removeEventListener('mousedown', tanganiKlikLuar);
    }, []);

    const pilihRuangan = (idRuangan) => {
        setBukaDropdown(false);
        router.get(
            route('kartu-kendali.index'),
            {
                ruangan: idRuangan,
                tanggal: filter?.tanggal || undefined,
            },
            { preserveState: true, preserveScroll: true }
        );
    };

    const ubahTanggal = (tanggalBaru) => {
        router.get(
            route('kartu-kendali.index'),
            {
                ruangan: ruanganAktif?.id_ruangan || undefined,
                tanggal: tanggalBaru || undefined,
            },
            { preserveState: true, preserveScroll: true }
        );
    };

    const simpanIdentitas = (e) => {
        e.preventDefault();
        if (!ruanganAktif?.id_ruangan) return;
        formIdentitas.patch(route('kartu-kendali.identitas.update', ruanganAktif.id_ruangan), {
            preserveScroll: true,
            onSuccess: () => setEditIdentitas(false),
        });
    };

    const handleCetak = () => {
        window.print();
    };

    const urlPdf = (() => {
        const params = new URLSearchParams();
        if (ruanganAktif?.id_ruangan) params.set('ruangan', String(ruanganAktif.id_ruangan));
        if (filter?.tanggal) params.set('tanggal', filter.tanggal);
        params.set('mode_tabel', modeTabel);
        params.set('mode', 'unduh');
        return `${route('kartu-kendali.pdf')}?${params.toString()}`;
    })();

    const listRuangan = Array.isArray(daftarRuangan) ? daftarRuangan : [];
    const barisTabel = modeTabel === 'rinci' ? (daftarAset || []) : (daftarAsetDir || []);
    const jumlahKosong = Math.max(0, 19 - barisTabel.length);

    const uakpb = penandatangan.uakpb || {
        judul: 'Penanggung Jawab UAKPB,',
        jabatan: 'Wakil Dekan II',
        nama: 'Husnil Kamil, M.T.',
        nip: '198201182008121002',
    };

    const pjRuangan = penandatangan.pj_ruangan || {
        judul: 'Penanggung Jawab Ruangan',
        jabatan: 'Kepala Seksi Keuangan & Aset',
        nama: 'Widya Astuti, SE., M.Si',
        nip: '198404202010122004',
    };

    return (
        <AuthenticatedLayout>
            <Head title="Daftar Inventaris Ruangan (DIR)" />

            <style>{`
                @media print {
                    @page {
                        size: A4 portrait;
                        margin: 15mm 16mm;
                    }
                    body {
                        background: white !important;
                        -webkit-print-color-adjust: exact;
                        print-color-adjust: exact;
                    }
                    header, aside, nav, footer, .no-print {
                        display: none !important;
                    }
                    main {
                        padding: 0 !important;
                        margin: 0 !important;
                    }
                    #lembar-dir-wrapper {
                        box-shadow: none !important;
                        border: none !important;
                        padding: 0 !important;
                        margin: 0 !important;
                        max-width: 100% !important;
                    }
                }
            `}</style>

            <div className="space-y-6">
                {/* Header Halaman */}
                <div className="no-print flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <p className="text-xs font-medium text-ink-500">
                            FTI / Daftar Inventaris Ruangan (DIR)
                        </p>
                        <h1 className="mt-1 text-2xl font-bold tracking-tight text-ink-900">
                            Daftar Inventaris Ruangan (DIR)
                        </h1>
                        <p className="mt-1 text-sm text-ink-500">
                            Lembar resmi Daftar Inventaris Ruangan (Kartu Kendali Ruangan) FTI Universitas Andalas siap cetak dan tempel di ruangan.
                        </p>
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        <a
                            href={urlPdf}
                            target="_blank"
                            rel="noreferrer"
                            className="inline-flex items-center gap-2 rounded-lg border border-line bg-white px-4 py-2.5 text-sm font-semibold text-ink-800 shadow-xs transition hover:bg-surface"
                        >
                            <span>📄</span>
                            <span>Unduh PDF DIR</span>
                        </a>
                        <PrimaryButton
                            onClick={handleCetak}
                            className="flex items-center gap-2 bg-brand-700 px-4 py-2.5 text-sm shadow-sm hover:bg-brand-800"
                        >
                            <svg className="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth="2">
                                <path
                                    strokeLinecap="round"
                                    strokeLinejoin="round"
                                    d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"
                                />
                            </svg>
                            Cetak DIR
                        </PrimaryButton>
                    </div>
                </div>

                {flash?.status && (
                    <div className="no-print">
                        <Alert nada="sukses">{flash.status}</Alert>
                    </div>
                )}

                {/* Panel Kontrol Filter & Identitas UPB */}
                <Card className="no-print p-5 space-y-4">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <h2 className="text-sm font-bold text-ink-900">Pengaturan Lembar DIR</h2>

                        {/* Toggle Mode Tabel */}
                        <div className="inline-flex rounded-lg border border-line bg-surface p-0.5 text-xs">
                            <button
                                type="button"
                                onClick={() => setModeTabel('dir')}
                                className={`rounded-md px-3 py-1.5 font-semibold transition ${
                                    modeTabel === 'dir'
                                        ? 'bg-white text-brand-700 shadow-xs'
                                        : 'text-ink-600 hover:text-ink-900'
                                }`}
                            >
                                Format DIR Resmi (Agregat)
                            </button>
                            <button
                                type="button"
                                onClick={() => setModeTabel('rinci')}
                                className={`rounded-md px-3 py-1.5 font-semibold transition ${
                                    modeTabel === 'rinci'
                                        ? 'bg-white text-brand-700 shadow-xs'
                                        : 'text-ink-600 hover:text-ink-900'
                                }`}
                            >
                                Rincian per Kode Aset
                            </button>
                        </div>
                    </div>

                    <div className="grid grid-cols-1 gap-4 md:grid-cols-3">
                        {/* Pilih Ruangan */}
                        <div ref={dropdownRef} className="relative">
                            <div
                                onClick={() => setBukaDropdown(!bukaDropdown)}
                                className={`cursor-pointer rounded-xl border bg-white p-3 transition-all ${
                                    bukaDropdown
                                        ? 'border-brand-600 ring-2 ring-brand-500/20'
                                        : 'border-line hover:border-brand-500'
                                }`}
                            >
                                <p className="mb-0.5 text-[11px] font-medium text-ink-500">Ruangan</p>
                                <div className="flex items-center justify-between">
                                    <span className="truncate text-sm font-semibold text-ink-900">
                                        {ruanganAktif?.label || 'Pilih ruangan'}
                                    </span>
                                    <svg
                                        className={`ml-2 h-4 w-4 shrink-0 text-ink-500 transition-transform ${
                                            bukaDropdown ? 'rotate-180 text-brand-700' : ''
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

                            {bukaDropdown && (
                                <div className="absolute left-0 top-full z-50 mt-2 max-h-64 w-full overflow-y-auto rounded-xl border border-line bg-white py-1.5 shadow-xl">
                                    {listRuangan.map((r) => {
                                        const terpilih = String(r.id_ruangan) === String(ruanganAktif?.id_ruangan);
                                        return (
                                            <div
                                                key={r.id_ruangan}
                                                onClick={() => pilihRuangan(r.id_ruangan)}
                                                className={`flex cursor-pointer items-center justify-between px-4 py-2 text-xs transition ${
                                                    terpilih
                                                        ? 'bg-brand-50/80 font-bold text-brand-900'
                                                        : 'text-ink-800 hover:bg-surface'
                                                }`}
                                            >
                                                <div className="min-w-0 pr-2">
                                                    <div className="flex items-center gap-1.5">
                                                        <span className="font-mono font-bold text-ink-900">{r.kode_ruangan}</span>
                                                        <span className="text-ink-400">•</span>
                                                        <span className="truncate">{r.nama_ruangan}</span>
                                                    </div>
                                                    <p className="mt-0.5 text-[11px] text-ink-400">
                                                        UPB: {r.kode_upb || '018'} • {r.unit_pemakai || r.unit}
                                                    </p>
                                                </div>
                                                {terpilih && (
                                                    <svg className="h-4 w-4 shrink-0 text-brand-700" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth="2.5">
                                                        <path strokeLinecap="round" strokeLinejoin="round" d="M5 13l4 4L19 7" />
                                                    </svg>
                                                )}
                                            </div>
                                        );
                                    })}
                                </div>
                            )}
                        </div>

                        {/* Tanggal Pengesahan / Riwayat DIR */}
                        <div className="rounded-xl border border-line bg-white p-3">
                            <div className="mb-0.5 flex items-center justify-between gap-2">
                                <label htmlFor="tanggal_dir" className="block text-[11px] font-medium text-ink-500">
                                    Tanggal Posisi / Riwayat DIR
                                </label>
                                {filter?.tanggal && (
                                    <button
                                        type="button"
                                        onClick={() => ubahTanggal('')}
                                        className="text-[11px] font-semibold text-brand-700 hover:underline"
                                    >
                                        Posisi terkini
                                    </button>
                                )}
                            </div>
                            <input
                                id="tanggal_dir"
                                type="date"
                                value={filter?.tanggal || ''}
                                onChange={(e) => ubahTanggal(e.target.value)}
                                className="w-full border-0 p-0 text-sm font-semibold text-ink-900 focus:ring-0"
                            />
                        </div>

                        {/* Identitas UPB Ruangan */}
                        <div className="flex items-center justify-between rounded-xl border border-line bg-white p-3">
                            <div className="min-w-0">
                                <p className="text-[11px] font-medium text-ink-500">Kode UPB &amp; Unit Pemakai</p>
                                <p className="truncate text-sm font-semibold text-ink-900">
                                    {ruanganAktif?.kode_upb || '018'} • {ruanganAktif?.unit_pemakai || ruanganAktif?.unit || '-'}
                                </p>
                            </div>
                            {ruanganAktif && (
                                <button
                                    type="button"
                                    onClick={() => setEditIdentitas(!editIdentitas)}
                                    className="ml-2 shrink-0 rounded-md border border-line px-2.5 py-1 text-xs font-semibold text-brand-700 hover:bg-brand-50"
                                >
                                    {editIdentitas ? 'Tutup' : 'Ubah'}
                                </button>
                            )}
                        </div>
                    </div>

                    {/* Form Edit Cepat Kode UPB & Unit Pemakai Barang */}
                    {editIdentitas && ruanganAktif && (
                        <form
                            onSubmit={simpanIdentitas}
                            className="grid grid-cols-1 items-end gap-3 rounded-xl border border-brand-200 bg-brand-50/40 p-4 sm:grid-cols-3"
                        >
                            <div>
                                <label className="mb-1 block text-xs font-semibold text-ink-700">Kode UPB</label>
                                <TextInput
                                    value={formIdentitas.data.kode_upb}
                                    onChange={(e) => formIdentitas.setData('kode_upb', e.target.value)}
                                    placeholder="Contoh: 018"
                                    className="w-full text-xs"
                                />
                            </div>
                            <div>
                                <label className="mb-1 block text-xs font-semibold text-ink-700">
                                    Unit Pemakai Barang (UPB)
                                </label>
                                <TextInput
                                    value={formIdentitas.data.unit_pemakai}
                                    onChange={(e) => formIdentitas.setData('unit_pemakai', e.target.value)}
                                    placeholder="Contoh: Wakil Dekan 2 / Departemen SI"
                                    className="w-full text-xs"
                                />
                            </div>
                            <div className="flex gap-2">
                                <PrimaryButton type="submit" disabled={formIdentitas.processing} className="text-xs">
                                    {formIdentitas.processing ? 'Menyimpan...' : 'Simpan Identitas'}
                                </PrimaryButton>
                                <SecondaryButton type="button" onClick={() => setEditIdentitas(false)} className="text-xs">
                                    Batal
                                </SecondaryButton>
                            </div>
                        </form>
                    )}
                </Card>

                {modeArsip && (
                    <div className="no-print flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs text-amber-900">
                        <div>
                            <strong className="font-semibold">Mode Riwayat Arsip DIR:</strong>{' '}
                            Menampilkan posisi barang yang berada di ruangan ini per tanggal{' '}
                            <strong>{tanggalPosisi}</strong> (barang yang baru masuk setelah tanggal tersebut tidak ikut ditampilkan, sedangkan barang yang sudah dipindah keluar setelah tanggal tersebut tetap ditampilkan).
                        </div>
                        <button
                            type="button"
                            onClick={() => ubahTanggal('')}
                            className="shrink-0 rounded-lg border border-amber-300 bg-white px-3 py-1.5 text-xs font-semibold text-amber-900 hover:bg-amber-100 transition"
                        >
                            Kembali ke Posisi Terkini
                        </button>
                    </div>
                )}

                {/* Lembar Dokumen Resmi DIR (Persis Struktur Foto Resmi FTI UNAND) */}
                <div id="lembar-dir-wrapper" className="mx-auto max-w-4xl">
                    <div
                        className="rounded-2xl border border-line bg-white p-8 text-ink-900 shadow-xs lining-nums tabular-nums sm:p-12"
                        style={{ fontFamily: '"Times New Roman", Times, serif' }}
                    >
                        {/* Kop Instansi dengan Logo FTI di Sebelah Kiri */}
                        <div className="relative flex items-center justify-center border-b-2 border-ink-900 pb-3">
                            <img
                                src="/images/logo-fti-ikon.png"
                                alt="Logo FTI Universitas Andalas"
                                className="h-14 w-14 shrink-0 object-contain sm:absolute sm:left-0"
                            />
                            <div className="text-center text-sm font-bold uppercase leading-snug tracking-wide">
                                <p>KEMENTERIAN PENDIDIKAN TINGGI,</p>
                                <p>SAINS, DAN TEKNOLOGI</p>
                                <p>FAKULTAS TEKNOLOGI INFORMASI</p>
                                <p>UNIVERSITAS ANDALAS</p>
                            </div>
                        </div>

                        {/* Judul DIR */}
                        <h2 className="my-4 text-center text-sm font-bold uppercase tracking-wide">
                            DAFTAR INVENTARIS RUANGAN (DIR) TAHUN {tahunDir}
                        </h2>

                        {/* 4 Baris Identitas Ruangan */}
                        <div className="mb-3 space-y-0.5 text-xs">
                            <div className="grid grid-cols-12">
                                <span className="col-span-4 uppercase sm:col-span-3">NAMA RUANGAN</span>
                                <span className="col-span-8 sm:col-span-9">: {ruanganAktif?.nama_ruangan || '-'}</span>
                            </div>
                            <div className="grid grid-cols-12">
                                <span className="col-span-4 uppercase sm:col-span-3">KODE UPB</span>
                                <span className="col-span-8 sm:col-span-9">: {ruanganAktif?.kode_upb || '018'}</span>
                            </div>
                            <div className="grid grid-cols-12">
                                <span className="col-span-4 uppercase sm:col-span-3">NOMOR RUANGAN</span>
                                <span className="col-span-8 sm:col-span-9">: {ruanganAktif?.nomor_ruangan || '-'}</span>
                            </div>
                            <div className="grid grid-cols-12">
                                <span className="col-span-4 uppercase sm:col-span-3">UNIT PEMAKAI BARANG (UPB)</span>
                                <span className="col-span-8 sm:col-span-9">
                                    : {ruanganAktif?.unit_pemakai || ruanganAktif?.unit || '-'}
                                </span>
                            </div>
                        </div>

                        {/* Tabel DIR dengan Header 2 Tingkat */}
                        <div className="overflow-x-auto">
                            <table className="w-full border-collapse border border-ink-900 text-xs">
                                <thead>
                                    <tr>
                                        <th rowSpan={2} className="w-10 border border-ink-900 px-2 py-1.5 text-center font-normal">
                                            NO
                                        </th>
                                        <th rowSpan={2} className="border border-ink-900 px-2.5 py-1.5 text-center font-normal">
                                            Nama Barang
                                        </th>
                                        <th colSpan={2} className="border border-ink-900 px-2 py-1 text-center font-normal">
                                            Identitas Barang
                                        </th>
                                        <th rowSpan={2} className="w-24 border border-ink-900 px-2 py-1.5 text-center font-normal">
                                            Jumlah Barang
                                        </th>
                                        <th rowSpan={2} className="w-28 border border-ink-900 px-2 py-1.5 text-center font-normal">
                                            Keterangan
                                        </th>
                                    </tr>
                                    <tr>
                                        <th className="w-32 border border-ink-900 px-2 py-1 text-center font-normal">
                                            Merk/Type
                                        </th>
                                        <th className="w-24 border border-ink-900 px-2 py-1 text-center font-normal">
                                            Tahun Perolehan
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {barisTabel.map((item, idx) => (
                                        <tr key={item.id_penempatan || `${item.nama_barang}-${idx}`}>
                                            <td className="border border-ink-900 px-2 py-1 text-center">{idx + 1}</td>
                                            <td className="border border-ink-900 px-2.5 py-1">
                                                {item.nama_barang}
                                                {modeTabel === 'rinci' && item.kode_aset && (
                                                    <span className="ml-1.5 font-mono text-[10px] text-ink-500">
                                                        ({item.kode_aset})
                                                    </span>
                                                )}
                                            </td>
                                            <td className="border border-ink-900 px-2 py-1">{item.merek_tipe || ''}</td>
                                            <td className="border border-ink-900 px-2 py-1 text-center">
                                                {modeTabel === 'rinci' ? item.tahun || '' : item.tahun_perolehan || ''}
                                            </td>
                                            <td className="border border-ink-900 px-2 py-1 text-center">
                                                {modeTabel === 'rinci' ? 1 : item.jumlah}
                                            </td>
                                            <td className="border border-ink-900 px-2 py-1 text-center">
                                                {item.keterangan || 'Baik'}
                                            </td>
                                        </tr>
                                    ))}

                                    {Array.from({ length: jumlahKosong }).map((_, i) => (
                                        <tr key={`kosong-${i}`}>
                                            <td className="border border-ink-900 px-2 py-1 text-center">
                                                {barisTabel.length + i + 1}
                                            </td>
                                            <td className="border border-ink-900 px-2 py-1">&nbsp;</td>
                                            <td className="border border-ink-900 px-2 py-1">&nbsp;</td>
                                            <td className="border border-ink-900 px-2 py-1">&nbsp;</td>
                                            <td className="border border-ink-900 px-2 py-1">&nbsp;</td>
                                            <td className="border border-ink-900 px-2 py-1">&nbsp;</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>

                            {/* Kotak Peringatan Resmi UAKPB */}
                            <div className="border border-t-0 border-ink-900 px-3 py-2.5 text-xs leading-relaxed">
                                Tidak dibenarkan memindahkan barang-barang yang ada pada daftar ini tanpa sepengetahuan penanggung jawab Unit Akuntansi Kuasa Pengguna Barang (UAKPB) dan penanggung jawab ruangan ini
                            </div>
                        </div>

                        {/* Blok Pengesahan / Tanda Tangan Resmi */}
                        <div className="mt-8 grid grid-cols-2 gap-8 text-xs">
                            <div>
                                <p>Padang, {tanggalPosisi}</p>
                                <p>{uakpb.judul}</p>
                                <p>{uakpb.jabatan}</p>
                                <div className="h-16"></div>
                                <p className="font-bold">{uakpb.nama}</p>
                                <p>NIP. {uakpb.nip}</p>
                            </div>

                            <div className="pl-6 sm:pl-12">
                                <p>&nbsp;</p>
                                <p>{pjRuangan.judul}</p>
                                <p>{pjRuangan.jabatan}</p>
                                <div className="h-16"></div>
                                <p className="font-bold">{pjRuangan.nama}</p>
                                <p>NIP. {pjRuangan.nip}</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
