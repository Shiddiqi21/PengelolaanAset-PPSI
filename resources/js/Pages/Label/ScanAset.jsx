import ApplicationLogo from '@/Components/ApplicationLogo';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import Badge from '@/Components/ui/Badge';
import Card from '@/Components/ui/Card';
import QrCode from '@/Components/ui/QrCode';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, usePage } from '@inertiajs/react';
import { useState } from 'react';

export default function ScanAset({
    waktuPindai,
    aset,
    perbaikanAktif = null,
    perbaikanTerakhir = null,
    riwayatPerbaikan = [],
    riwayatPemeliharaan = [],
    riwayatPenempatan = [],
    riwayatPenghapusan = [],
    tautanAksi = {},
}) {
    const { auth } = usePage().props;
    const sudahLogin = Boolean(auth?.user);
    const [tabAktif, setTabAktif] = useState('semua');

    const daftarTab = [
        { id: 'semua', label: 'Semua Riwayat' },
        { id: 'perbaikan', label: `Status & Riwayat Perbaikan (${riwayatPerbaikan.length})` },
        { id: 'pemeliharaan', label: `Pemeliharaan Berkala (${riwayatPemeliharaan.length})` },
        { id: 'penempatan', label: `Perpindahan & Lokasi (${riwayatPenempatan.length})` },
    ];

    const isiHalaman = (
        <>
            <style>{`
                @page {
                    size: A4 portrait;
                    margin: 10mm;
                }
                @media print {
                    body * {
                        visibility: hidden !important;
                    }
                    #area-cetak-kartu-riwayat,
                    #area-cetak-kartu-riwayat * {
                        visibility: visible !important;
                    }
                    #area-cetak-kartu-riwayat {
                        position: absolute !important;
                        left: 0 !important;
                        top: 0 !important;
                        width: 100% !important;
                        max-width: 100% !important;
                        margin: 0 !important;
                        padding: 0 !important;
                        background: #ffffff !important;
                    }
                    #area-cetak-kartu-riwayat .print\\:hidden {
                        display: none !important;
                    }
                    #area-cetak-kartu-riwayat .kartu-cetak-utuh {
                        break-inside: avoid !important;
                        page-break-inside: avoid !important;
                        margin-bottom: 12px !important;
                        box-shadow: none !important;
                    }
                    #area-cetak-kartu-riwayat .pembungkus-tabel-cetak {
                        overflow: visible !important;
                    }
                    #area-cetak-kartu-riwayat table {
                        width: 100% !important;
                        table-layout: auto !important;
                        border-collapse: collapse !important;
                    }
                    #area-cetak-kartu-riwayat th,
                    #area-cetak-kartu-riwayat td {
                        white-space: normal !important;
                        word-break: break-word !important;
                        padding: 6px 8px !important;
                        font-size: 10.5px !important;
                    }
                    #area-cetak-kartu-riwayat tr {
                        break-inside: avoid !important;
                        page-break-inside: avoid !important;
                    }
                }
            `}</style>

            <div id="area-cetak-kartu-riwayat" className="space-y-6">
                {/* Kop Cetak Resmi (Hanya muncul saat Dicetak / PDF) */}
                <div className="hidden print:block border-b-2 border-ink-900 pb-3 mb-4">
                    <div className="flex items-center justify-between">
                        <div>
                            <p className="text-xs font-bold uppercase tracking-wider text-brand-700">
                                Universitas Andalas • Fakultas Teknologi Informasi
                            </p>
                            <h1 className="text-lg font-extrabold text-ink-900">
                                KARTU RIWAYAT &amp; IDENTITAS ASET TETAP
                            </h1>
                        </div>
                        <div className="text-right text-xs text-ink-600">
                            <p className="font-mono font-bold text-sm text-ink-900">{aset.kode_aset}</p>
                            <p>Dicetak: {waktuPindai}</p>
                        </div>
                    </div>
                </div>

                {/* Header Kartu Hasil Pindai QR */}
            <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center print:hidden">
                <div>
                    <div className="flex flex-wrap items-center gap-2">
                        <span className="inline-flex items-center gap-1.5 rounded-full bg-brand-50 px-2.5 py-1 text-xs font-semibold text-brand-700 border border-brand-200">
                            <span className="h-2 w-2 rounded-full bg-brand-600" />
                            Hasil Pindai QR Inventaris FTI
                        </span>
                        <span className="text-xs text-ink-500">Dipindai: {waktuPindai}</span>
                    </div>
                    <h1 className="mt-2 text-2xl font-bold tracking-tight text-ink-900">
                        {aset.nama_barang}
                    </h1>
                    <p className="mt-0.5 text-sm text-ink-600">
                        Kode Aset: <span className="font-mono font-bold text-ink-900">{aset.kode_aset}</span> • Kategori: {aset.kategori}
                    </p>
                </div>

                <div className="flex flex-wrap items-center gap-2.5">
                    {tautanAksi.bisa_master_aset && tautanAksi.url_master_aset && (
                        <Link
                            href={tautanAksi.url_master_aset}
                            className="inline-flex items-center gap-1.5 rounded-lg border border-line bg-white px-3.5 py-2 text-xs font-semibold text-ink-800 shadow-2xs transition hover:border-brand-500 hover:text-brand-700"
                        >
                            Buka di Master Aset
                        </Link>
                    )}
                    {tautanAksi.bisa_ajukan_perbaikan && tautanAksi.url_ajukan_perbaikan && (
                        <Link
                            href={tautanAksi.url_ajukan_perbaikan}
                            className="inline-flex items-center gap-1.5 rounded-lg bg-brand-600 px-3.5 py-2 text-xs font-semibold text-white shadow-2xs transition hover:bg-brand-700"
                        >
                            Ajukan Perbaikan
                        </Link>
                    )}
                    {tautanAksi.bisa_tugas_teknisi && tautanAksi.url_tugas_teknisi && (
                        <Link
                            href={tautanAksi.url_tugas_teknisi}
                            className="inline-flex items-center gap-1.5 rounded-lg border border-brand-200 bg-brand-50 px-3.5 py-2 text-xs font-semibold text-brand-700 transition hover:bg-brand-100"
                        >
                            Lihat Tugas Perbaikan
                        </Link>
                    )}
                    {tautanAksi.bisa_master_aset && (
                        <Link
                            href={route('label.index')}
                            className="inline-flex items-center gap-1.5 rounded-lg border border-line bg-white px-3.5 py-2 text-xs font-semibold text-ink-600 transition hover:bg-surface hover:text-ink-900"
                        >
                            ← Kembali ke Cetak Label
                        </Link>
                    )}
                    <SecondaryButton onClick={() => window.print()} className="px-3.5 py-2 text-xs">
                        Cetak Kartu Riwayat
                    </SecondaryButton>
                </div>
            </div>

            {/* Banner Highlight Status Perbaikan & Kondisi Saat Ini */}
            {perbaikanAktif ? (
                <div className="rounded-xl border border-warn-600/30 bg-warn-50 p-4 sm:p-5">
                    <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
                        <div className="space-y-1">
                            <div className="flex flex-wrap items-center gap-2">
                                <span className="rounded-full bg-warn-600 px-2.5 py-0.5 text-[11px] font-bold uppercase tracking-wider text-white">
                                    Perbaikan Aktif
                                </span>
                                <span className="font-mono text-xs font-bold text-warn-700">
                                    Tiket #{perbaikanAktif.nomor_pengajuan}
                                </span>
                                <Badge nada={perbaikanAktif.status_nada}>{perbaikanAktif.status_label}</Badge>
                            </div>
                            <p className="text-sm font-semibold text-ink-900">
                                Keluhan / Kerusakan: {perbaikanAktif.deskripsi_kerusakan}
                            </p>
                            <p className="text-xs text-ink-600">
                                Pelaksana: <strong>{perbaikanAktif.pelaksana}</strong> ({perbaikanAktif.jenis_pelaksana}) • Diajukan: {perbaikanAktif.tanggal_pengajuan}
                                {perbaikanAktif.tanggal_mulai !== '-' && ` • Mulai dikerjakan: ${perbaikanAktif.tanggal_mulai}`}
                            </p>
                        </div>
                    </div>
                </div>
            ) : aset.status_aset === 'dihapus' ? (
                <div className="rounded-xl border border-bahaya-600/30 bg-bahaya-50 p-4 sm:p-5">
                    <div className="flex flex-wrap items-center gap-2">
                        <Badge nada="bahaya">Aset Telah Dihapuskan</Badge>
                        <span className="text-xs font-semibold text-bahaya-600">
                            Aset ini sudah tidak aktif dalam inventaris operasional FTI.
                        </span>
                    </div>
                </div>
            ) : (
                <div className="rounded-xl border border-brand-200 bg-brand-50/70 p-4 sm:p-5">
                    <div className="flex flex-col justify-between gap-2 sm:flex-row sm:items-center">
                        <div>
                            <div className="flex flex-wrap items-center gap-2">
                                <Badge nada="sukses">✓ Tidak Ada Perbaikan Aktif</Badge>
                                <Badge nada={aset.kondisi_nada}>Kondisi: {aset.kondisi_label}</Badge>
                                <Badge nada={aset.status_nada}>Status: {aset.status_label}</Badge>
                            </div>
                            <p className="mt-1.5 text-xs text-ink-600">
                                {perbaikanTerakhir
                                    ? `Riwayat perbaikan terakhir: Tiket ${perbaikanTerakhir.nomor_pengajuan} (${perbaikanTerakhir.status_label}) pada ${perbaikanTerakhir.tanggal_selesai !== '-' ? perbaikanTerakhir.tanggal_selesai : perbaikanTerakhir.tanggal_pengajuan}.`
                                    : 'Aset ini belum pernah mengalami kerusakan atau pengajuan perbaikan.'}
                            </p>
                        </div>
                        <div className="text-left sm:text-right">
                            <p className="text-[11px] font-semibold uppercase tracking-wider text-brand-700">Lokasi Terkini</p>
                            <p className="text-sm font-bold text-ink-900">{aset.lokasi_aktif}</p>
                        </div>
                    </div>
                </div>
            )}

            {/* Kartu Identitas Lengkap & Lokasi Penempatan */}
            <div className="grid grid-cols-1 gap-6 lg:grid-cols-3 print:grid-cols-3">
                {/* Kolom Kiri (2/3): 1. Identitas & Kondisi Aset */}
                <Card className="kartu-cetak-utuh p-6 lg:col-span-2 print:col-span-2">
                    <div className="flex flex-col justify-between gap-4 border-b border-line pb-4 sm:flex-row sm:items-center">
                        <div>
                            <h2 className="text-base font-bold text-ink-900">1. Identitas &amp; Kondisi Aset</h2>
                            <p className="text-xs text-ink-500">Kode aset, merek/tipe, nomor seri, kategori, tahun perolehan, kondisi, dan status aktif</p>
                        </div>
                        <div className="flex items-center gap-2">
                            <Badge nada={aset.kondisi_nada}>{aset.kondisi_label}</Badge>
                            <Badge nada={aset.status_nada}>{aset.status_label}</Badge>
                        </div>
                    </div>

                    <dl className="mt-4 grid grid-cols-1 gap-x-6 gap-y-3.5 text-sm sm:grid-cols-2">
                        <div>
                            <dt className="text-xs font-medium text-ink-500">Kode Aset</dt>
                            <dd className="mt-0.5 font-mono font-bold text-ink-900">{aset.kode_aset}</dd>
                        </div>
                        <div>
                            <dt className="text-xs font-medium text-ink-500">Nama Aset</dt>
                            <dd className="mt-0.5 font-semibold text-ink-900">{aset.nama_barang}</dd>
                        </div>
                        <div>
                            <dt className="text-xs font-medium text-ink-500">Merek / Tipe</dt>
                            <dd className="mt-0.5 text-ink-900">{aset.merek_tipe}</dd>
                        </div>
                        <div>
                            <dt className="text-xs font-medium text-ink-500">Nomor Seri</dt>
                            <dd className="mt-0.5 font-mono text-ink-900">{aset.nomor_seri}</dd>
                        </div>
                        <div>
                            <dt className="text-xs font-medium text-ink-500">Kategori</dt>
                            <dd className="mt-0.5 text-ink-900">{aset.kategori}</dd>
                        </div>
                        <div>
                            <dt className="text-xs font-medium text-ink-500">Tahun Perolehan</dt>
                            <dd className="mt-0.5 text-ink-900">{aset.tahun_perolehan}</dd>
                        </div>
                        <div>
                            <dt className="text-xs font-medium text-ink-500">Kondisi</dt>
                            <dd className="mt-0.5">
                                <Badge nada={aset.kondisi_nada}>{aset.kondisi_label}</Badge>
                            </dd>
                        </div>
                        <div>
                            <dt className="text-xs font-medium text-ink-500">Status Aktif</dt>
                            <dd className="mt-0.5">
                                <Badge nada={aset.status_nada}>{aset.status_label}</Badge>
                            </dd>
                        </div>
                    </dl>
                </Card>

                {/* Kolom Kanan (1/3): 2. Lokasi & Penanggung Jawab Saat Ini */}
                <Card className="kartu-cetak-utuh flex flex-col justify-between p-6">
                    <div>
                        <h2 className="border-b border-line pb-3 text-base font-bold text-ink-900">
                            2. Lokasi &amp; Penanggung Jawab Saat Ini
                        </h2>
                        <dl className="mt-4 space-y-3 text-sm">
                            <div>
                                <dt className="text-xs font-medium text-ink-500">Ruangan</dt>
                                <dd className="mt-0.5 font-bold text-brand-700">{aset.lokasi_aktif}</dd>
                            </div>
                            <div>
                                <dt className="text-xs font-medium text-ink-500">Gedung &amp; Lantai</dt>
                                <dd className="mt-0.5 text-ink-900">{aset.gedung_aktif}</dd>
                            </div>
                            <div>
                                <dt className="text-xs font-medium text-ink-500">Unit / Departemen</dt>
                                <dd className="mt-0.5 text-ink-900">{aset.unit_aktif}</dd>
                            </div>
                            <div>
                                <dt className="text-xs font-medium text-ink-500">Dosen / Pegawai Penanggung Jawab</dt>
                                <dd className="mt-0.5 font-semibold text-ink-900">
                                    {aset.penanggung_jawab}
                                    {aset.nip_pj !== '-' && (
                                        <span className="block text-xs font-normal text-ink-500">NIP: {aset.nip_pj}</span>
                                    )}
                                </dd>
                            </div>
                        </dl>
                    </div>
                </Card>
            </div>

            {/* Navigasi Filter Tab Riwayat */}
            <div className="flex flex-wrap gap-2 border-b border-line pb-3 print:hidden">
                {daftarTab.map((t) => {
                    const aktif = tabAktif === t.id;
                    return (
                        <button
                            key={t.id}
                            type="button"
                            onClick={() => setTabAktif(t.id)}
                            className={`rounded-lg px-3.5 py-2 text-xs font-semibold transition ${
                                aktif
                                    ? 'bg-brand-600 text-white shadow-2xs'
                                    : 'bg-white text-ink-600 border border-line hover:bg-surface hover:text-ink-900'
                            }`}
                        >
                            {t.label}
                        </button>
                    );
                })}
            </div>

            {/* 3. TABEL RIWAYAT PERBAIKAN & PEMELIHARAAN ASET */}
            {(tabAktif === 'semua' || tabAktif === 'perbaikan') && (
                <Card className="kartu-cetak-utuh p-6">
                    <div className="flex items-center justify-between border-b border-line pb-3.5">
                        <div>
                            <h2 className="text-base font-bold text-ink-900">
                                3. Riwayat Perbaikan &amp; Pemeliharaan
                            </h2>
                            <p className="text-xs text-ink-500">
                                Catatan kerusakan, teknisi yang menangani, tanggal, dan status pengerjaan
                            </p>
                        </div>
                        <Badge nada={riwayatPerbaikan.length > 0 ? 'info' : 'netral'}>
                            {riwayatPerbaikan.length} catatan perbaikan
                        </Badge>
                    </div>

                    {riwayatPerbaikan.length === 0 ? (
                        <div className="py-8 text-center text-sm text-ink-500">
                            Belum ada riwayat kerusakan atau perbaikan pada aset ini.
                        </div>
                    ) : (
                        <div className="pembungkus-tabel-cetak mt-4 overflow-x-auto rounded-lg border border-line">
                            <table className="min-w-full divide-y divide-line text-left text-xs">
                                <thead className="bg-surface font-semibold uppercase tracking-wider text-ink-500">
                                    <tr>
                                        <th className="px-4 py-3">No. Tiket &amp; Tanggal</th>
                                        <th className="px-4 py-3">Deskripsi Kerusakan</th>
                                        <th className="px-4 py-3">Status Perbaikan</th>
                                        <th className="px-4 py-3">Pelaksana (Teknisi / Vendor)</th>
                                        <th className="px-4 py-3">Catatan Tindakan &amp; Biaya</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-line bg-white text-ink-800">
                                    {riwayatPerbaikan.map((prb) => (
                                        <tr key={prb.id_item_perbaikan} className="hover:bg-surface/40">
                                            <td className="px-4 py-3 align-top whitespace-nowrap">
                                                <p className="font-mono font-bold text-ink-900">{prb.nomor_pengajuan}</p>
                                                <p className="mt-0.5 text-ink-500">Diajukan: {prb.tanggal_pengajuan}</p>
                                                <p className="text-[11px] text-ink-500">Pemohon: {prb.pemohon}</p>
                                            </td>
                                            <td className="px-4 py-3 align-top max-w-xs">
                                                <p className="font-medium text-ink-900 leading-relaxed">{prb.deskripsi_kerusakan}</p>
                                            </td>
                                            <td className="px-4 py-3 align-top whitespace-nowrap">
                                                <Badge nada={prb.status_nada}>{prb.status_label}</Badge>
                                                <p className="mt-1 text-[11px] text-ink-500">
                                                    Mulai: {prb.tanggal_mulai}
                                                </p>
                                                <p className="text-[11px] text-ink-500">
                                                    Selesai: {prb.tanggal_selesai}
                                                </p>
                                            </td>
                                            <td className="px-4 py-3 align-top whitespace-nowrap">
                                                <p className="font-semibold text-ink-900">{prb.pelaksana}</p>
                                                <p className="text-[11px] text-ink-500">{prb.jenis_pelaksana}</p>
                                            </td>
                                            <td className="px-4 py-3 align-top max-w-xs">
                                                <p className="text-ink-800 leading-relaxed">{prb.catatan_teknisi}</p>
                                                {prb.biaya_label !== '-' && (
                                                    <p className="mt-1 font-semibold text-brand-700">
                                                        Biaya: {prb.biaya_label}
                                                    </p>
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </Card>
            )}

            {/* 2. TABEL RIWAYAT PEMELIHARAAN BERKALA */}
            {(tabAktif === 'semua' || tabAktif === 'pemeliharaan') && (
                <Card className="kartu-cetak-utuh p-6">
                    <div className="flex items-center justify-between border-b border-line pb-3.5">
                        <div>
                            <h2 className="text-base font-bold text-ink-900">
                                Riwayat &amp; Jadwal Pemeliharaan Berkala
                            </h2>
                            <p className="text-xs text-ink-500">
                                Jadwal perawatan preventif, teknisi pelaksana, dan realisasi pemeliharaan rutin
                            </p>
                        </div>
                        <Badge nada={riwayatPemeliharaan.length > 0 ? 'sukses' : 'netral'}>
                            {riwayatPemeliharaan.length} jadwal pemeliharaan
                        </Badge>
                    </div>

                    {riwayatPemeliharaan.length === 0 ? (
                        <div className="py-8 text-center text-sm text-ink-500">
                            Belum ada catatan pemeliharaan berkala untuk aset ini.
                        </div>
                    ) : (
                        <div className="pembungkus-tabel-cetak mt-4 overflow-x-auto rounded-lg border border-line">
                            <table className="min-w-full divide-y divide-line text-left text-xs">
                                <thead className="bg-surface font-semibold uppercase tracking-wider text-ink-500">
                                    <tr>
                                        <th className="px-4 py-3">Jenis Pemeliharaan</th>
                                        <th className="px-4 py-3">Tanggal Jadwal</th>
                                        <th className="px-4 py-3">Tanggal Realisasi</th>
                                        <th className="px-4 py-3">Teknisi</th>
                                        <th className="px-4 py-3">Status</th>
                                        <th className="px-4 py-3">Catatan &amp; Biaya</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-line bg-white text-ink-800">
                                    {riwayatPemeliharaan.map((pml) => (
                                        <tr key={pml.id_pemeliharaan} className="hover:bg-surface/40">
                                            <td className="px-4 py-3 font-semibold text-ink-900">{pml.jenis_pemeliharaan}</td>
                                            <td className="px-4 py-3 whitespace-nowrap">{pml.tanggal_jadwal}</td>
                                            <td className="px-4 py-3 whitespace-nowrap">{pml.tanggal_realisasi}</td>
                                            <td className="px-4 py-3 whitespace-nowrap font-medium text-ink-900">{pml.teknisi}</td>
                                            <td className="px-4 py-3 whitespace-nowrap">
                                                <Badge nada={pml.status_nada}>{pml.status_label}</Badge>
                                            </td>
                                            <td className="px-4 py-3 max-w-xs">
                                                <p className="text-ink-800">{pml.catatan}</p>
                                                {pml.biaya_label !== '-' && (
                                                    <p className="mt-0.5 font-semibold text-brand-700">Biaya: {pml.biaya_label}</p>
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </Card>
            )}

            {/* 4. TABEL RIWAYAT PENEMPATAN & MUTASI RUANGAN */}
            {(tabAktif === 'semua' || tabAktif === 'penempatan') && (
                <Card className="kartu-cetak-utuh p-6">
                    <div className="flex items-center justify-between border-b border-line pb-3.5">
                        <div>
                            <h2 className="text-base font-bold text-ink-900">
                                4. Riwayat Penempatan &amp; Mutasi Ruangan
                            </h2>
                            <p className="text-xs text-ink-500">
                                Jejak perpindahan ruangan dan pergantian penanggung jawab
                            </p>
                        </div>
                        <Badge nada="info">{riwayatPenempatan.length} riwayat lokasi</Badge>
                    </div>

                    {riwayatPenempatan.length === 0 ? (
                        <div className="py-8 text-center text-sm text-ink-500">
                            Belum ada riwayat penempatan ruangan yang tercatat.
                        </div>
                    ) : (
                        <div className="pembungkus-tabel-cetak mt-4 overflow-x-auto rounded-lg border border-line">
                            <table className="min-w-full divide-y divide-line text-left text-xs">
                                <thead className="bg-surface font-semibold uppercase tracking-wider text-ink-500">
                                    <tr>
                                        <th className="px-4 py-3">Ruangan &amp; Gedung</th>
                                        <th className="px-4 py-3">Penanggung Jawab</th>
                                        <th className="px-4 py-3">Periode Penempatan</th>
                                        <th className="px-4 py-3">Status Lokasi</th>
                                        <th className="px-4 py-3">Referensi &amp; Keterangan</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-line bg-white text-ink-800">
                                    {riwayatPenempatan.map((p) => (
                                        <tr key={p.id_penempatan} className="hover:bg-surface/40">
                                            <td className="px-4 py-3">
                                                <p className="font-semibold text-ink-900">{p.lokasi}</p>
                                                <p className="text-[11px] text-ink-500">{p.gedung}</p>
                                            </td>
                                            <td className="px-4 py-3 font-medium text-ink-900">{p.penanggung_jawab}</td>
                                            <td className="px-4 py-3 whitespace-nowrap">
                                                {p.tanggal_mulai} — <span className="font-semibold">{p.tanggal_selesai}</span>
                                            </td>
                                            <td className="px-4 py-3 whitespace-nowrap">
                                                <Badge nada={p.aktif ? 'sukses' : 'netral'}>
                                                    {p.aktif ? 'Lokasi Aktif Saat Ini' : 'Riwayat Sebelumnya'}
                                                </Badge>
                                            </td>
                                            <td className="px-4 py-3 max-w-xs">
                                                {p.nomor_mutasi && (
                                                    <span className="mr-1.5 inline-block rounded bg-brand-50 px-1.5 py-0.5 font-mono text-[11px] font-bold text-brand-700">
                                                        {p.nomor_mutasi}
                                                    </span>
                                                )}
                                                <span className="text-ink-700">{p.keterangan}</span>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </Card>
            )}

            {/* 4. RIWAYAT USULAN / EKSEKUSI PENGHAPUSAN (BILA ADA) */}
            {riwayatPenghapusan.length > 0 && (
                <Card className="p-6">
                    <div className="flex items-center justify-between border-b border-line pb-3.5">
                        <div>
                            <h2 className="text-base font-bold text-ink-900">Catatan Usulan / Eksekusi Penghapusan</h2>
                            <p className="text-xs text-ink-500">Informasi pelepasan atau penghapusan aset tetap</p>
                        </div>
                        <Badge nada="peringatan">{riwayatPenghapusan.length} catatan</Badge>
                    </div>
                    <div className="pembungkus-tabel-cetak mt-4 overflow-x-auto rounded-lg border border-line">
                        <table className="min-w-full divide-y divide-line text-left text-xs">
                            <thead className="bg-surface font-semibold uppercase tracking-wider text-ink-500">
                                <tr>
                                    <th className="px-4 py-3">No. Pengajuan</th>
                                    <th className="px-4 py-3">Jalur Penghapusan</th>
                                    <th className="px-4 py-3">Tanggal Eksekusi</th>
                                    <th className="px-4 py-3">Pihak Penerima</th>
                                    <th className="px-4 py-3">Alasan</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-line bg-white text-ink-800">
                                {riwayatPenghapusan.map((hps) => (
                                    <tr key={hps.id_item_penghapusan}>
                                        <td className="px-4 py-3 font-mono font-bold text-ink-900">{hps.nomor_pengajuan}</td>
                                        <td className="px-4 py-3 font-semibold">{hps.jalur_label}</td>
                                        <td className="px-4 py-3">{hps.tanggal_penghapusan}</td>
                                        <td className="px-4 py-3">{hps.pihak_penerima}</td>
                                        <td className="px-4 py-3">{hps.alasan}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </Card>
            )}
            </div>
        </>
    );

    if (sudahLogin) {
        return (
            <AuthenticatedLayout>
                <Head title={`Riwayat QR ${aset.kode_aset}`} />
                {isiHalaman}
            </AuthenticatedLayout>
        );
    }

    return (
        <div className="min-h-screen bg-surface">
            <Head title={`Identitas & Riwayat Aset ${aset.kode_aset}`} />

            <header className="border-b border-line bg-white px-4 py-4 sm:px-8 print:hidden">
                <div className="mx-auto flex max-w-5xl items-center justify-between gap-4">
                    <div className="flex items-center gap-3">
                        <ApplicationLogo className="h-9 w-9 shrink-0" />
                        <div>
                            <p className="text-base font-bold leading-none text-brand-600">SIM ASET FTI</p>
                            <p className="mt-1 text-[11px] text-ink-500">
                                Portal Verifikasi &amp; Riwayat QR Aset • Universitas Andalas
                            </p>
                        </div>
                    </div>
                    <Link
                        href={route('login')}
                        className="rounded-lg bg-brand-600 px-3.5 py-2 text-xs font-semibold text-white transition hover:bg-brand-700"
                    >
                        Masuk ke Sistem
                    </Link>
                </div>
            </header>

            <main className="mx-auto max-w-5xl px-4 py-8 sm:px-8">
                {isiHalaman}
                <footer className="mt-10 border-t border-line pt-4 text-center text-xs text-ink-500">
                    © 2026 • Sistem Informasi Pengelolaan Aset Tetap FTI Universitas Andalas
                </footer>
            </main>
        </div>
    );
}
