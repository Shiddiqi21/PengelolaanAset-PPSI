import Modal from '@/Components/Modal';
import SecondaryButton from '@/Components/SecondaryButton';
import { Link } from '@inertiajs/react';

export function LembarCetakLaporanResmi({
    periodePilihan,
    sumberPilihan,
    rekapPerKategori = [],
    dataSelisih = [],
    penandatangan = {},
    kpi = {},
    formatRupiah,
}) {
    return (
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
                        Periode: {periodePilihan} • Sumber Pembanding: {sumberPilihan}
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
                        <p className="font-semibold">Mengetahui, Wakil Dekan II FTI</p>
                        <div className="my-3 h-20 rounded border border-dashed border-ink-300" />
                        <p className="font-bold border-b border-ink-800 pb-0.5">
                            {penandatangan?.pimpinan || 'Dr. Eng. Budi Raharjo, M.T.'}
                        </p>
                    </div>
                    <div className="w-1/2 max-w-[240px]">
                        <p className="font-semibold">Padang, {kpi.tanggalPosisi || '-'}</p>
                        <p className="font-semibold">Operator Aset Fakultas,</p>
                        <div className="my-3 h-20 rounded border border-dashed border-ink-300" />
                        <p className="font-bold border-b border-ink-800 pb-0.5">
                            {penandatangan?.operator || 'Nadia Putri'}
                        </p>
                    </div>
                </div>
            </div>
        </div>
    );
}

export function ModalRekonsiliasiLaporan({
    itemSelisihTerpilih,
    onTutupSelisih,
    peranKonteks,
    onSetujuiPenyesuaian,
    tampilModalRiwayat,
    onTutupRiwayat,
}) {
    return (
        <>
            <Modal show={!!itemSelisihTerpilih} onClose={onTutupSelisih} maxWidth="lg">
                {itemSelisihTerpilih && (
                    <div className="flex min-h-0 flex-1 flex-col overflow-hidden">
                        <div className="shrink-0 flex items-center justify-between border-b border-slate-100 px-6 py-4">
                            <div>
                                <h3 className="text-base font-bold text-ink-900">Tindak Lanjut Selisih Data</h3>
                                <p className="text-xs text-ink-500 font-mono mt-0.5">
                                    {itemSelisihTerpilih.kode_aset} {itemSelisihTerpilih.nama_barang ? `• ${itemSelisihTerpilih.nama_barang}` : ''}
                                </p>
                            </div>
                            <span className="rounded-md bg-amber-50 px-2.5 py-1 text-xs font-semibold text-amber-700 border border-amber-200">
                                {itemSelisihTerpilih.status}
                            </span>
                        </div>

                        <div className="flex-1 min-h-0 overflow-y-auto px-6 py-4 space-y-4 text-xs">
                            <div className="rounded-lg bg-surface/50 p-3 space-y-1.5 border border-line">
                                <p className="text-ink-500 font-medium">Elemen Data: <strong className="text-ink-900">{itemSelisihTerpilih.elemen_data}</strong></p>
                                <p className="text-ink-500">Nilai di Master Aset: <strong className="text-ink-900">{itemSelisihTerpilih.master_aset}</strong></p>
                                <p className="text-ink-500">Temuan Data Pembanding: <strong className="text-brand-800">{itemSelisihTerpilih.data_pembanding}</strong></p>
                            </div>

                            <p className="text-ink-600 leading-relaxed">{itemSelisihTerpilih.keterangan_detail}</p>
                        </div>

                        <div className="shrink-0 flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 bg-slate-50/70 px-6 py-4">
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
                                <SecondaryButton onClick={onTutupSelisih}>Tutup</SecondaryButton>
                                <SecondaryButton
                                    onClick={() => onSetujuiPenyesuaian(itemSelisihTerpilih)}
                                    className="text-xs px-3 py-2"
                                >
                                    Tandai Selesai Sementara
                                </SecondaryButton>
                            </div>
                        </div>
                    </div>
                )}
            </Modal>

            <Modal show={tampilModalRiwayat} onClose={onTutupRiwayat} maxWidth="lg">
                <div className="flex min-h-0 flex-1 flex-col overflow-hidden">
                    <div className="shrink-0 flex items-center justify-between border-b border-slate-100 px-6 py-4">
                        <h3 className="text-base font-bold text-ink-900">Riwayat Rekonsiliasi Periode Sebelumnya</h3>
                        <button
                            type="button"
                            onClick={onTutupRiwayat}
                            className="rounded-lg p-1 text-ink-400 hover:bg-surface hover:text-ink-600 transition"
                        >
                            ✕
                        </button>
                    </div>

                    <div className="flex-1 min-h-0 overflow-y-auto px-6 py-4 space-y-4">
                    <div className="overflow-hidden rounded-xl border border-line">
                        <table className="w-full text-left text-xs">
                            <thead className="bg-surface/80 text-[11px] font-bold text-ink-700 uppercase">
                                <tr className="border-b border-line">
                                    <th className="py-2.5 px-3">Periode</th>
                                    <th className="py-2.5 px-3">Tanggal Tutup</th>
                                    <th className="py-2.5 px-3">Operator</th>
                                    <th className="py-2.5 px-3 text-right">Status</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-line bg-white">
                                {[
                                    { periode: 'September 2026', tanggal: '30 September 2026', status: 'Ditutup', operator: 'Nadia Putri' },
                                    { periode: 'Agustus 2026', tanggal: '31 Agustus 2026', status: 'Ditutup', operator: 'Nadia Putri' },
                                    { periode: 'Juli 2026', tanggal: '31 Juli 2026', status: 'Ditutup', operator: 'Nadia Putri' },
                                    { periode: 'Semester Genap 2025/2026', tanggal: '30 Juni 2026', status: 'Ditutup', operator: 'Nadia Putri' },
                                ].map((r, i) => (
                                    <tr key={i} className="hover:bg-surface/50 transition">
                                        <td className="py-3 px-3 font-semibold text-ink-900">{r.periode}</td>
                                        <td className="py-3 px-3 text-ink-600">{r.tanggal}</td>
                                        <td className="py-3 px-3 text-ink-700">{r.operator}</td>
                                        <td className="py-3 px-3 text-right">
                                            <span className="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/20">
                                                {r.status}
                                            </span>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                    </div>

                    <div className="shrink-0 flex items-center justify-end gap-3 border-t border-slate-100 bg-slate-50/70 px-6 py-4">
                        <SecondaryButton onClick={onTutupRiwayat} className="text-xs px-4 py-2">
                            Tutup
                        </SecondaryButton>
                    </div>
                </div>
            </Modal>
        </>
    );
}
