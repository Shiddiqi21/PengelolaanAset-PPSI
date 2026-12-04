import Badge from '@/Components/ui/Badge';

function formatRupiah(angka) {
    if (!angka || angka === 0) return 'Rp 0';
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: 0,
        maximumFractionDigits: 0,
    }).format(angka);
}

function StatusPerbaikanBadge({ status }) {
    const map = {
        menunggu: { label: 'Menunggu', nada: 'netral' },
        diperiksa: { label: 'Diperiksa', nada: 'peringatan' },
        disetujui: { label: 'Disetujui', nada: 'info' },
        dalam_perbaikan: { label: 'Dikerjakan', nada: 'info' },
        selesai: { label: 'Selesai', nada: 'sukses' },
        ditolak: { label: 'Ditolak', nada: 'bahaya' },
    };
    const meta = map[status] ?? { label: status, nada: 'netral' };
    return <Badge nada={meta.nada}>{meta.label}</Badge>;
}

export default function TabelItemPengajuan({ pengajuan, totalNilaiPerolehan = 0, dasarUsulan = '-' }) {
    const jenis = pengajuan.jenis_pengajuan;

    if (jenis === 'mutasi') {
        return (
            <div className="overflow-x-auto px-4 pb-4">
                <table className="min-w-full text-xs">
                    <thead>
                        <tr className="border-b border-line text-left font-semibold text-ink-500 uppercase tracking-wider text-[11px]">
                            <th className="py-2.5 pr-2 w-8">No</th>
                            <th className="py-2.5 px-3">Kode & Nama Aset</th>
                            <th className="py-2.5 px-3">Lokasi & PJ Asal</th>
                            <th className="py-2.5 px-3">Lokasi & PJ Tujuan</th>
                            <th className="py-2.5 px-3">Jenis & Tgl Usulan</th>
                            <th className="py-2.5 pl-3">Alasan Mutasi</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-line">
                        {pengajuan.items.map((it, idx) => (
                            <tr key={it.id ?? idx} className="align-top hover:bg-surface/40">
                                <td className="py-3 pr-2 text-ink-400 font-mono">{idx + 1}</td>
                                <td className="py-3 px-3">
                                    <p className="font-bold text-ink-900">{it.nama_barang}</p>
                                    <p className="font-mono text-ink-500 text-[11px]">{it.kode_aset || '-'}</p>
                                    <Badge nada="netral" className="mt-1">{it.kategori}</Badge>
                                </td>
                                <td className="py-3 px-3">
                                    <p className="font-semibold text-ink-800">{it.ruangan_asal || '-'}</p>
                                    <p className="text-[11px] text-ink-500 mt-0.5">PJ: {it.pj_asal || '-'}</p>
                                </td>
                                <td className="py-3 px-3">
                                    <p className="font-semibold text-brand-800">{it.ruangan_tujuan || '-'}</p>
                                    <p className="text-[11px] text-ink-500 mt-0.5">PJ Baru: {it.pj_tujuan || '-'}</p>
                                </td>
                                <td className="py-3 px-3">
                                    <Badge nada="info" className="text-[10px] whitespace-nowrap">
                                        {it.jenis_mutasi || 'Antarruangan'}
                                    </Badge>
                                    <p className="text-[11px] text-ink-500 mt-1">{it.tanggal_mutasi || '-'}</p>
                                </td>
                                <td className="py-3 pl-3 text-ink-700 leading-relaxed max-w-xs">
                                    {it.alasan_mutasi || '-'}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        );
    }

    if (jenis === 'penghapusan') {
        return (
            <div className="overflow-x-auto px-4 pb-4">
                <table className="min-w-full text-xs">
                    <thead>
                        <tr className="border-b border-line text-left font-semibold text-ink-500 uppercase tracking-wider text-[11px]">
                            <th className="py-2.5 pr-2 w-8">No</th>
                            <th className="py-2.5 px-3">Kode & Nama Aset</th>
                            <th className="py-2.5 px-3">Kondisi Fisik</th>
                            <th className="py-2.5 px-3 text-right">Nilai Perolehan / Buku</th>
                            <th className="py-2.5 pl-3">Jalur / Dasar Usulan</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-line">
                        {pengajuan.items.map((it, idx) => (
                            <tr key={it.id ?? idx} className="align-top hover:bg-surface/40">
                                <td className="py-3 pr-2 text-ink-400 font-mono">{idx + 1}</td>
                                <td className="py-3 px-3">
                                    <p className="font-bold text-ink-900">{it.nama_barang}</p>
                                    <p className="font-mono text-ink-500 text-[11px]">{it.kode_aset || '-'}</p>
                                    <div className="mt-1 flex items-center gap-1.5">
                                        <Badge nada="netral">{it.kategori}</Badge>
                                        {it.tahun_perolehan && (
                                            <span className="text-[10px] text-ink-400">Tahun {it.tahun_perolehan}</span>
                                        )}
                                    </div>
                                </td>
                                <td className="py-3 px-3">
                                    <Badge nada="peringatan" className="capitalize">
                                        {(it.kondisi || 'rusak_berat').replace('_', ' ')}
                                    </Badge>
                                </td>
                                <td className="py-3 px-3 text-right font-medium text-ink-900">
                                    {formatRupiah(it.harga_perolehan)}
                                </td>
                                <td className="py-3 pl-3 text-ink-700 leading-relaxed max-w-xs space-y-1">
                                    {it.tindak_lanjut_label && (
                                        <div>
                                            <Badge nada={it.tindak_lanjut_fakultas === 'dilelang' ? 'peringatan' : it.tindak_lanjut_fakultas === 'diperbaiki' ? 'info' : 'sukses'}>
                                                Tindak Lanjut: {it.tindak_lanjut_label}
                                            </Badge>
                                        </div>
                                    )}
                                    {it.tindak_lanjut_fakultas === 'dilelang' && (
                                        <p className="text-[11px] font-semibold text-amber-800">
                                            Harga Lelang: {it.harga_lelang !== null && it.harga_lelang !== undefined ? formatRupiah(it.harga_lelang) : 'Belum ditetapkan'}
                                        </p>
                                    )}
                                    {it.jalur_penghapusan ? (
                                        <span className="inline-block rounded bg-surface px-2 py-0.5 font-semibold text-ink-800 border border-line">
                                            {it.jalur_penghapusan.replace('_', ' ')}
                                        </span>
                                    ) : (
                                        <span>{it.spesifikasi || dasarUsulan || '-'}</span>
                                    )}
                                    {it.pihak_penerima && (
                                        <p className="mt-1 text-[11px] text-ink-500">Penerima: {it.pihak_penerima}</p>
                                    )}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                    <tfoot>
                        <tr className="border-t-2 border-line font-bold text-ink-900">
                            <td colSpan={3} className="py-3 text-right">Total Nilai Perolehan / Buku Aset:</td>
                            <td className="py-3 px-3 text-right text-brand-700">{formatRupiah(totalNilaiPerolehan)}</td>
                            <td className="py-3 pl-3 text-ink-500 font-normal text-[11px]">({pengajuan.items.length} unit aset)</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        );
    }

    if (jenis === 'perbaikan') {
        return (
            <div className="overflow-x-auto px-4 pb-4">
                <table className="min-w-full text-sm">
                    <thead>
                        <tr className="border-b border-line text-left text-xs font-semibold text-ink-500 uppercase tracking-wider text-[11px]">
                            <th className="py-2.5 pr-2 w-8">No</th>
                            <th className="py-2.5 px-3">Identitas Aset</th>
                            <th className="py-2.5 px-3">Deskripsi Kerusakan</th>
                            <th className="py-2.5 px-3">Kondisi Aset</th>
                            <th className="py-2.5 px-3">Foto Kerusakan</th>
                            <th className="py-2.5 px-3 text-center">Status Perbaikan</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-line">
                        {pengajuan.items.map((it, idx) => (
                            <tr key={it.id ?? idx} className="align-top hover:bg-surface/30">
                                <td className="py-3 pr-2 text-ink-400 font-mono text-xs">{idx + 1}</td>
                                <td className="py-3 px-3">
                                    <p className="font-semibold text-ink-900">{it.nama_barang}</p>
                                    <p className="text-xs text-ink-500 font-mono">{it.kode_aset}</p>
                                    {it.merek_tipe && it.merek_tipe !== '-' && (
                                        <p className="text-[11px] text-ink-400">{it.merek_tipe}</p>
                                    )}
                                </td>
                                <td className="py-3 px-3 text-xs text-ink-700 max-w-xs whitespace-pre-wrap">
                                    {it.spesifikasi || '-'}
                                </td>
                                <td className="py-3 px-3">
                                    <Badge nada={it.kondisi === 'rusak_berat' ? 'bahaya' : 'peringatan'} className="capitalize">
                                        {(it.kondisi || 'kurang_baik').replace('_', ' ')}
                                    </Badge>
                                </td>
                                <td className="py-3 px-3">
                                    {it.foto_url ? (
                                        <a href={it.foto_url} target="_blank" rel="noopener noreferrer" className="inline-block group">
                                            <img src={it.foto_url} alt="Foto Kerusakan" className="h-14 w-14 rounded object-cover border border-line group-hover:opacity-90" />
                                            <span className="block text-[10px] text-brand-600 group-hover:underline mt-0.5">Lihat foto ↗</span>
                                        </a>
                                    ) : (
                                        <span className="text-xs italic text-ink-400">Tidak ada foto</span>
                                    )}
                                </td>
                                <td className="py-3 px-3 text-center">
                                    <StatusPerbaikanBadge status={it.status_perbaikan} />
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        );
    }

    return (
        <div className="overflow-x-auto px-4 pb-4">
            <table className="min-w-full text-sm">
                <thead>
                    <tr className="border-b border-line text-left text-xs font-semibold text-ink-500">
                        <th className="py-2.5 pr-3">No</th>
                        <th className="py-2.5 px-3">Kategori</th>
                        <th className="py-2.5 px-3">Nama Barang / Aset</th>
                        <th className="py-2.5 px-3">Spesifikasi</th>
                        <th className="py-2.5 px-3 text-center">Jumlah</th>
                        <th className="py-2.5 pl-3 text-right">Estimasi Anggaran</th>
                    </tr>
                </thead>
                <tbody className="divide-y divide-line">
                    {pengajuan.items.map((it, idx) => (
                        <tr key={it.id ?? idx} className="align-top">
                            <td className="py-3 pr-3 text-ink-500">{idx + 1}</td>
                            <td className="py-3 px-3"><Badge nada="netral">{it.kategori}</Badge></td>
                            <td className="py-3 px-3 font-semibold text-ink-900">{it.nama_barang}</td>
                            <td className="py-3 px-3 text-xs text-ink-600">{it.spesifikasi}</td>
                            <td className="py-3 px-3 text-center font-medium text-ink-900">{it.jumlah}</td>
                            <td className="py-3 pl-3 text-right font-medium text-ink-900">{formatRupiah(it.subtotal)}</td>
                        </tr>
                    ))}
                </tbody>
                <tfoot>
                    <tr className="border-t-2 border-line font-bold text-ink-900">
                        <td colSpan={5} className="py-3 text-right">Total Estimasi:</td>
                        <td className="py-3 pl-3 text-right text-brand-700">{formatRupiah(pengajuan.total_estimasi)}</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    );
}
