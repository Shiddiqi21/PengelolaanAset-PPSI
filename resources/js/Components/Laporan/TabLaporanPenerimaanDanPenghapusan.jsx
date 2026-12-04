import Badge from '@/Components/ui/Badge';
import SelectInput from '@/Components/ui/SelectInput';
import { useState } from 'react';

const OPSI_METODE = [
    { id: 'semua', label: 'Semua Metode Perolehan' },
    { id: 'kontrak', label: 'Kontrak (> Rp50 Juta)' },
    { id: 'e_katalog', label: 'e-Katalog' },
    { id: 'kuitansi', label: 'Kuitansi / Beli Langsung (< Rp50 Juta)' },
    { id: 'hibah', label: 'Hibah' },
];

export function TabLaporanPenerimaan({ laporanPenerimaan = [], filterMetodeAwal = 'semua' }) {
    const [metodePilihan, setMetodePilihan] = useState(filterMetodeAwal);

    const barisTampil = metodePilihan === 'semua'
        ? laporanPenerimaan
        : laporanPenerimaan.filter((row) => row.metode_perolehan === metodePilihan);

    return (
        <div className="mt-4 space-y-4">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <p className="text-xs text-ink-600">
                    Menampilkan rincian penerimaan barang berdasarkan <strong>Metode Perolehan</strong> (termasuk penerimaan jalur <strong>Hibah</strong> dan bukti dokumen).
                </p>
                <SelectInput
                    value={metodePilihan}
                    onChange={(e) => setMetodePilihan(e.target.value)}
                    className="text-xs w-full sm:w-64"
                >
                    {OPSI_METODE.map((m) => (
                        <option key={m.id} value={m.id}>{m.label}</option>
                    ))}
                </SelectInput>
            </div>

            <div className="overflow-x-auto rounded-lg border border-line">
                <table className="w-full text-left text-xs border-collapse">
                    <thead>
                        <tr className="bg-surface/80 border-b border-line text-[11px] font-bold text-ink-700 uppercase tracking-wider">
                            <th className="py-3 px-4">NO. NOTA / SURAT</th>
                            <th className="py-3 px-4">TGL TERIMA</th>
                            <th className="py-3 px-4">METODE PEROLEHAN</th>
                            <th className="py-3 px-4">VENDOR / ASAL HIBAH</th>
                            <th className="py-3 px-4">REF. PENGAJUAN</th>
                            <th className="py-3 px-4 text-center">UNIT</th>
                            <th className="py-3 px-4 text-center">BUKTI AUDIT</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-line bg-white text-ink-900">
                        {barisTampil.length === 0 ? (
                            <tr>
                                <td colSpan="7" className="py-8 text-center text-ink-500 italic">
                                    Belum ada data penerimaan barang untuk metode perolehan yang dipilih.
                                </td>
                            </tr>
                        ) : (
                            barisTampil.map((item) => (
                                <tr key={item.id_penerimaan} className="hover:bg-surface/40 transition">
                                    <td className="py-3 px-4 font-mono font-bold text-ink-900 whitespace-nowrap">
                                        {item.nomor_nota}
                                    </td>
                                    <td className="py-3 px-4 whitespace-nowrap text-ink-600">
                                        {item.tanggal_terima}
                                    </td>
                                    <td className="py-3 px-4">
                                        <Badge nada={item.metode_perolehan === 'hibah' ? 'sukses' : 'info'}>
                                            {item.metode_label}
                                        </Badge>
                                    </td>
                                    <td className="py-3 px-4 font-medium text-ink-800">
                                        {item.sumber_pengadaan}
                                    </td>
                                    <td className="py-3 px-4 font-mono text-ink-600">
                                        {item.nomor_pengajuan}
                                    </td>
                                    <td className="py-3 px-4 text-center font-semibold">
                                        {item.total_unit}
                                    </td>
                                    <td className="py-3 px-4 text-center">
                                        {item.dokumen_bukti_url ? (
                                            <a
                                                href={item.dokumen_bukti_url}
                                                target="_blank"
                                                rel="noreferrer"
                                                className="font-semibold text-brand-700 hover:underline"
                                            >
                                                Unduh ↗
                                            </a>
                                        ) : (
                                            <span className="text-ink-400">-</span>
                                        )}
                                    </td>
                                </tr>
                            ))
                        )}
                    </tbody>
                </table>
            </div>
        </div>
    );
}

export function TabLaporanPenghapusan({ laporanPenghapusan = [], formatRupiah }) {
    const totalHargaLelang = laporanPenghapusan.reduce(
        (acc, row) => acc + (row.tindak_lanjut_fakultas === 'dilelang' && row.harga_lelang ? Number(row.harga_lelang) : 0),
        0
    );

    return (
        <div className="mt-4 space-y-4">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <p className="text-xs text-ink-600">
                    Rekapitulasi aset yang dikembalikan/dihapuskan beserta keputusan <strong>Tindak Lanjut Fakultas</strong> dan <strong>Harga Lelang</strong>.
                </p>
                <span className="rounded-lg border border-amber-200 bg-amber-50 px-3 py-1.5 text-xs font-bold text-amber-900">
                    Total Harga Lelang Tercatat: {formatRupiah(totalHargaLelang)}
                </span>
            </div>

            <div className="overflow-x-auto rounded-lg border border-line">
                <table className="w-full text-left text-xs border-collapse">
                    <thead>
                        <tr className="bg-surface/80 border-b border-line text-[11px] font-bold text-ink-700 uppercase tracking-wider">
                            <th className="py-3 px-4">NO. PENGAJUAN</th>
                            <th className="py-3 px-4">KODE & NAMA ASET</th>
                            <th className="py-3 px-4">TGL EKSEKUSI</th>
                            <th className="py-3 px-4">TINDAK LANJUT FAKULTAS</th>
                            <th className="py-3 px-4 text-right">NILAI PEROLEHAN</th>
                            <th className="py-3 px-4 text-right">HARGA LELANG</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-line bg-white text-ink-900">
                        {laporanPenghapusan.length === 0 ? (
                            <tr>
                                <td colSpan="6" className="py-8 text-center text-ink-500 italic">
                                    Belum ada data penghapusan atau pengembalian aset yang selesai ditindaklanjuti.
                                </td>
                            </tr>
                        ) : (
                            laporanPenghapusan.map((item) => (
                                <tr key={item.id_item_penghapusan} className="hover:bg-surface/40 transition">
                                    <td className="py-3 px-4 font-mono font-bold text-ink-900 whitespace-nowrap">
                                        {item.nomor_pengajuan}
                                        <p className="font-sans text-[11px] font-normal text-ink-500">{item.unit_nama}</p>
                                    </td>
                                    <td className="py-3 px-4">
                                        <p className="font-semibold text-ink-900">{item.nama_barang}</p>
                                        <p className="font-mono text-[11px] text-ink-500">{item.kode_aset}</p>
                                    </td>
                                    <td className="py-3 px-4 whitespace-nowrap text-ink-600">
                                        {item.tanggal_penghapusan}
                                    </td>
                                    <td className="py-3 px-4">
                                        <Badge
                                            nada={
                                                item.tindak_lanjut_fakultas === 'dilelang'
                                                    ? 'peringatan'
                                                    : item.tindak_lanjut_fakultas === 'diperbaiki'
                                                      ? 'info'
                                                      : item.tindak_lanjut_fakultas === 'disimpan_gudang'
                                                        ? 'netral'
                                                        : 'bahaya'
                                            }
                                        >
                                            {item.tindak_lanjut_label}
                                        </Badge>
                                        {item.pihak_penerima && (
                                            <p className="mt-0.5 text-[11px] text-ink-500">Penerima: {item.pihak_penerima}</p>
                                        )}
                                    </td>
                                    <td className="py-3 px-4 text-right font-medium text-ink-800">
                                        {formatRupiah(item.nilai_perolehan)}
                                    </td>
                                    <td className="py-3 px-4 text-right font-bold text-amber-800">
                                        {item.tindak_lanjut_fakultas === 'dilelang'
                                            ? (item.harga_lelang !== null && item.harga_lelang !== undefined ? formatRupiah(item.harga_lelang) : 'Belum diisi')
                                            : '-'}
                                    </td>
                                </tr>
                            ))
                        )}
                    </tbody>
                </table>
            </div>
        </div>
    );
}
