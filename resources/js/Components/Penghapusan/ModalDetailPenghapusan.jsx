import Modal from '@/Components/Modal';
import SecondaryButton from '@/Components/SecondaryButton';
import Badge from '@/Components/ui/Badge';
import InfoList from '@/Components/ui/InfoList';

function formatRupiah(angka) {
    if (angka === null || angka === undefined || angka === '' || isNaN(angka)) return '-';
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: 0,
    }).format(angka);
}

function formatTanggal(tgl) {
    if (!tgl) return '-';
    try {
        return new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }).format(new Date(tgl));
    } catch {
        return tgl;
    }
}

export function badgeTindakLanjut(tindakLanjut, jalurFallback) {
    const nilai = tindakLanjut || (['penjualan_lelang', 'penjualan', 'dilelang'].includes(jalurFallback) ? 'dilelang' : 'dihapus');
    switch (nilai) {
        case 'dilelang':
            return <Badge nada="peringatan">Dilelang</Badge>;
        case 'diperbaiki':
            return <Badge nada="info">Diperbaiki</Badge>;
        case 'disimpan_gudang':
            return <Badge nada="netral">Disimpan di Gudang</Badge>;
        case 'dihapus':
        default:
            return <Badge nada="bahaya">Dihapus</Badge>;
    }
}

export default function ModalDetailPenghapusan({ show, pengajuan, onClose }) {
    if (!pengajuan) return null;

    const itemPertama = (pengajuan.item_penghapusan || [])[0];
    const tindak = itemPertama?.tindak_lanjut_fakultas;
    const hargaLelang = itemPertama?.harga_lelang ?? (tindak === 'dilelang' ? itemPertama?.nilai_penjualan : null);

    return (
        <Modal show={show} onClose={onClose} maxWidth="3xl">
            <div className="flex min-h-0 flex-1 flex-col overflow-hidden">
                <div className="shrink-0 flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 px-6 py-4">
                    <div>
                        <h3 className="text-lg font-bold text-ink-900">
                            Detail Pengembalian / Penghapusan — {pengajuan.nomor_pengajuan}
                        </h3>
                        <p className="text-xs text-ink-500">
                            Unit Pengusul: {pengajuan.pemohon?.unit?.nama_unit ?? 'FTI'} • Pemohon: {pengajuan.pemohon?.nama_lengkap ?? '-'}
                        </p>
                    </div>
                    <div className="flex items-center gap-2">
                        <a
                            href={route('pengajuan.surat-pengembalian', pengajuan.id_pengajuan) + '?mode=unduh'}
                            target="_blank"
                            rel="noreferrer"
                            className="rounded-md border border-brand-300 bg-brand-50 px-3 py-1.5 text-xs font-semibold text-brand-800 hover:bg-brand-100"
                        >
                            Cetak PDF Surat Pengembalian ↗
                        </a>
                        <button type="button" onClick={onClose} className="rounded-lg p-1 text-lg text-ink-400 hover:bg-surface hover:text-ink-700">
                            ✕
                        </button>
                    </div>
                </div>

                <div className="flex-1 min-h-0 overflow-y-auto px-6 py-4 space-y-4">
                <InfoList
                    item={[
                        { label: 'Nomor Pengajuan', nilai: pengajuan.nomor_pengajuan },
                        { label: 'Tanggal Pelaksanaan', nilai: formatTanggal(itemPertama?.tanggal_penghapusan || pengajuan.tanggal_pengajuan) },
                        { label: 'Tindak Lanjut Fakultas', nilai: badgeTindakLanjut(tindak, itemPertama?.jalur_penghapusan) },
                        { label: 'Jalur / Keterangan', nilai: (itemPertama?.jalur_penghapusan || '-').replace('_', ' ') },
                        ...(tindak === 'dilelang' || ['penjualan_lelang', 'penjualan'].includes(itemPertama?.jalur_penghapusan)
                            ? [{ label: 'Harga Lelang', nilai: hargaLelang !== null && hargaLelang !== undefined ? formatRupiah(hargaLelang) : 'Belum ditetapkan' }]
                            : []),
                        ...(itemPertama?.pihak_penerima ? [{ label: 'Pihak Penerima', nilai: itemPertama.pihak_penerima }] : []),
                    ]}
                />

                {itemPertama?.catatan_tim_penilai && (
                    <div className="rounded border border-line bg-surface/40 p-3 text-xs">
                        <p className="font-bold text-ink-700 mb-1">Catatan Tindak Lanjut / SK:</p>
                        <pre className="whitespace-pre-wrap font-sans text-ink-700">{itemPertama.catatan_tim_penilai}</pre>
                    </div>
                )}

                <div className="overflow-x-auto">
                    <table className="w-full border-collapse border border-line text-xs">
                        <thead>
                            <tr className="bg-surface text-ink-700">
                                <th className="border border-line px-2 py-1.5 text-center w-8">No</th>
                                <th className="border border-line px-2 py-1.5 text-left">Kode & Nama Aset</th>
                                <th className="border border-line px-2 py-1.5 text-right">Nilai Perolehan</th>
                                <th className="border border-line px-2 py-1.5 text-center">Status Aset</th>
                            </tr>
                        </thead>
                        <tbody>
                            {(pengajuan.item_penghapusan || []).map((it, idx) => (
                                <tr key={it.id_item_penghapusan || idx}>
                                    <td className="border border-line px-2 py-1.5 text-center">{idx + 1}</td>
                                    <td className="border border-line px-2 py-1.5">
                                        <p className="font-semibold text-ink-900">{it.aset?.nama_barang || '-'}</p>
                                        <p className="font-mono text-[11px] text-ink-500">{it.aset?.kode_aset || '-'}</p>
                                    </td>
                                    <td className="border border-line px-2 py-1.5 text-right">{formatRupiah(it.aset?.harga_perolehan)}</td>
                                    <td className="border border-line px-2 py-1.5 text-center capitalize">
                                        {(it.aset?.status_aset || '-').replace('_', ' ')}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>

                {(pengajuan.dokumen || []).length > 0 && (
                    <div className="space-y-1 text-xs">
                        <p className="font-bold text-ink-800">Dokumen Terlampir:</p>
                        <div className="flex flex-wrap gap-2">
                            {pengajuan.dokumen.map((d) => (
                                <a
                                    key={d.id_dokumen}
                                    href={route('dokumen.unduh', d.id_dokumen)}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="rounded border border-line bg-surface px-2.5 py-1 text-brand-700 hover:bg-brand-50 font-medium"
                                >
                                    {d.nama_file} ↗
                                </a>
                            ))}
                        </div>
                    </div>
                )}

                </div>

                <div className="shrink-0 flex items-center justify-end gap-3 border-t border-slate-100 bg-slate-50/70 px-6 py-4">
                    <SecondaryButton type="button" onClick={onClose}>
                        Tutup
                    </SecondaryButton>
                </div>
            </div>
        </Modal>
    );
}
