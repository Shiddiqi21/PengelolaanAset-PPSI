import Modal from '@/Components/Modal';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import Badge from '@/Components/ui/Badge';
import Field from '@/Components/ui/Field';
import SelectInput from '@/Components/ui/SelectInput';

export function ModalEksekusiMutasi({
    show,
    onClose,
    pengajuanEksekusi,
    formEksekusi,
    daftarRuangan,
    daftarPengguna,
    onItemChange,
    onSubmit,
}) {
    return (
        <Modal show={show} onClose={onClose} maxWidth="3xl">
            {pengajuanEksekusi && (
                <form
                    onSubmit={onSubmit}
                    className="flex min-h-0 flex-1 flex-col overflow-hidden"
                >
                    {/* Header Modal */}
                    <div className="shrink-0 border-b border-slate-100 px-6 py-4">
                        <div className="flex items-start justify-between gap-3">
                            <div>
                                <Badge nada="sukses" className="mb-1">Siap Eksekusi</Badge>
                                <h3 className="text-lg font-bold text-ink-900">
                                    Eksekusi Mutasi — {pengajuanEksekusi.nomor_pengajuan}
                                </h3>
                                <p className="text-xs text-ink-500">
                                    Pemohon: {pengajuanEksekusi.pemohon?.nama_lengkap} • {pengajuanEksekusi.pemohon?.unit?.nama_unit}
                                </p>
                            </div>
                            <button
                                type="button"
                                onClick={onClose}
                                className="rounded-lg p-1 text-lg text-ink-400 hover:bg-surface hover:text-ink-700"
                            >
                                ✕
                            </button>
                        </div>
                    </div>

                    {/* Isi / Body Modal (Scrollable) */}
                    <div className="flex-1 min-h-0 overflow-y-auto px-6 py-4 space-y-4">
                        {/* Verifikasi Ruangan & PIC Tujuan Per Item */}
                        <div>
                            <label className="text-xs font-semibold uppercase tracking-wider text-ink-700">
                                Verifikasi Ruangan &amp; Penanggung Jawab Tujuan Aset:
                            </label>
                            <p className="mb-2 text-[11px] text-ink-500">
                                Operator dapat memastikan atau menyesuaikan ruangan dan penanggung jawab fisik akhir jika terdapat perubahan teknis.
                            </p>

                            <div className="space-y-3">
                                {(pengajuanEksekusi.item_mutasi || []).map((it) => {
                                    const formItem = formEksekusi.data.items.find(
                                        (fi) => fi.id_item_mutasi === it.id_item_mutasi
                                    );
                                    return (
                                        <div
                                            key={it.id_item_mutasi}
                                            className="space-y-3 rounded-lg border border-line bg-surface/50 p-3 text-xs"
                                        >
                                            <div className="flex flex-wrap items-center justify-between gap-2">
                                                <div>
                                                    <span className="font-bold text-ink-900">{it.aset?.nama_barang}</span>
                                                    <Badge nada="netral" className="ml-2">{it.aset?.kode_aset}</Badge>
                                                </div>
                                                <span className="text-[11px] text-ink-500">
                                                    Kondisi: <span className="capitalize">{it.aset?.kondisi || 'baik'}</span>
                                                </span>
                                            </div>

                                            <div className="grid grid-cols-1 gap-3 md:grid-cols-2">
                                                <div className="rounded border border-line bg-white p-2.5">
                                                    <p className="text-[10px] font-semibold uppercase text-ink-400">
                                                        Penempatan Asal Saat Ini
                                                    </p>
                                                    <p className="mt-1 font-semibold text-ink-800">
                                                        {it.ruanganAsal?.nama_ruangan || it.aset?.penempatan_aktif?.ruangan?.nama_ruangan || '-'}
                                                    </p>
                                                    <p className="text-[11px] text-ink-500">
                                                        PJ: {it.penanggungJawabAsal?.nama_lengkap || it.aset?.penempatan_aktif?.penanggung_jawab?.nama_lengkap || '-'}
                                                    </p>
                                                </div>

                                                <div className="space-y-2 rounded border border-brand-200 bg-brand-50/40 p-2.5">
                                                    <p className="text-[10px] font-semibold uppercase text-brand-800">
                                                        Tujuan Akhir Eksekusi *
                                                    </p>
                                                    <div>
                                                        <label className="text-[11px] font-medium text-ink-700">
                                                            Ruangan Tujuan:
                                                        </label>
                                                        <SelectInput
                                                            value={formItem?.id_ruangan_tujuan || ''}
                                                            onChange={(e) => onItemChange(it.id_item_mutasi, 'id_ruangan_tujuan', e.target.value)}
                                                            className="mt-1 w-full text-xs"
                                                        >
                                                            {daftarRuangan.map((r) => (
                                                                <option key={r.id_ruangan} value={r.id_ruangan}>
                                                                    {r.gedung ? `${r.gedung.nama_gedung} - ` : ''}{r.nomor_ruangan} ({r.nama_ruangan})
                                                                </option>
                                                            ))}
                                                        </SelectInput>
                                                    </div>

                                                    <div>
                                                        <label className="text-[11px] font-medium text-ink-700">
                                                            Penanggung Jawab Baru:
                                                        </label>
                                                        <SelectInput
                                                            value={formItem?.id_pengguna_pj_tujuan || ''}
                                                            onChange={(e) => onItemChange(it.id_item_mutasi, 'id_pengguna_pj_tujuan', e.target.value)}
                                                            className="mt-1 w-full text-xs"
                                                        >
                                                            <option value="">-- Tetap PJ lama / Mengikuti ruangan --</option>
                                                            {daftarPengguna.map((p) => (
                                                                <option key={p.id_pengguna} value={p.id_pengguna}>
                                                                    {p.nama_lengkap} {p.nip ? `(${p.nip})` : ''}
                                                                </option>
                                                            ))}
                                                        </SelectInput>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>
                        </div>

                        {/* Data Tanggal & Dokumen Eksekusi */}
                        <div className="grid grid-cols-1 gap-4 border-t border-line pt-4 md:grid-cols-2">
                            <Field
                                label="Tanggal efektif eksekusi"
                                wajib
                                error={formEksekusi.errors.tanggal_eksekusi}
                            >
                                <TextInput
                                    type="date"
                                    value={formEksekusi.data.tanggal_eksekusi}
                                    onChange={(e) => formEksekusi.setData('tanggal_eksekusi', e.target.value)}
                                    className="w-full text-sm"
                                />
                            </Field>

                            <Field
                                label="Nomor disposisi / memo mutasi (opsional)"
                                error={formEksekusi.errors.nomor_disposisi}
                            >
                                <TextInput
                                    value={formEksekusi.data.nomor_disposisi}
                                    onChange={(e) => formEksekusi.setData('nomor_disposisi', e.target.value)}
                                    placeholder="Contoh: DSP/FTI/XI/2026/042"
                                    className="w-full text-sm"
                                />
                            </Field>
                        </div>

                        <Field
                            label="Catatan / keterangan eksekusi mutasi"
                            error={formEksekusi.errors.catatan_mutasi}
                        >
                            <textarea
                                rows={3}
                                value={formEksekusi.data.catatan_mutasi}
                                onChange={(e) => formEksekusi.setData('catatan_mutasi', e.target.value)}
                                placeholder="Tuliskan catatan teknis pelaksanaan pemindahan aset..."
                                className="w-full rounded-md border-line bg-surface text-xs shadow-sm focus:border-brand-500 focus:ring-brand-500"
                            />
                        </Field>

                        {/* Peringatan Konfirmasi */}
                        <div className="rounded-lg border border-warn-200 bg-warn-50 p-3 text-xs leading-relaxed text-warn-800">
                            <strong>Peringatan Eksekusi:</strong> Tombol di bawah ini akan secara permanen menutup record penempatan aset lama dan menerbitkan baris penempatan baru di tabel <code>penempatan_aset</code> serta mengubah status pengajuan menjadi <strong>Selesai</strong>.
                        </div>
                    </div>

                    {/* Footer Modal */}
                    <div className="shrink-0 flex items-center justify-end gap-3 border-t border-slate-100 bg-slate-50/70 px-6 py-4">
                        <SecondaryButton
                            type="button"
                            disabled={formEksekusi.processing}
                            onClick={onClose}
                        >
                            Batal
                        </SecondaryButton>

                        <PrimaryButton
                            type="submit"
                            disabled={formEksekusi.processing}
                        >
                            {formEksekusi.processing ? 'Memproses eksekusi...' : 'Proses mutasi & perbarui penempatan'}
                        </PrimaryButton>
                    </div>
                </form>
            )}
        </Modal>
    );
}

export function ModalDetailMutasi({
    show,
    onClose,
    detailPengajuan,
    formatTanggal,
    ekstrakMutasiMeta,
}) {
    return (
        <Modal show={show} onClose={onClose} maxWidth="3xl">
            {detailPengajuan && (() => {
                const meta = detailPengajuan.mutasi_meta || ekstrakMutasiMeta(detailPengajuan.keterangan);
                const items = detailPengajuan.item_mutasi || detailPengajuan.itemMutasi || [];
                const bastList = detailPengajuan.berita_acara || detailPengajuan.beritaAcara || [];

                return (
                    <div className="flex min-h-0 flex-1 flex-col overflow-hidden">
                        {/* Header Modal */}
                        <div className="shrink-0 flex items-start justify-between gap-3 border-b border-slate-100 px-6 py-4">
                            <div>
                                <div className="mb-1 flex items-center gap-2">
                                    <Badge nada="sukses">Mutasi Selesai</Badge>
                                    <Badge nada={meta.jenis_mutasi?.toLowerCase().includes('antar') ? 'info' : 'netral'}>
                                        {meta.jenis_mutasi}
                                    </Badge>
                                </div>
                                <h3 className="text-lg font-bold text-ink-900">
                                    Detail Mutasi — {detailPengajuan.nomor_pengajuan}
                                </h3>
                                <p className="text-xs text-ink-500">
                                    Diajukan pada {formatTanggal(detailPengajuan.tanggal_pengajuan)} oleh{' '}
                                    <span className="font-semibold text-ink-700">
                                        {detailPengajuan.pemohon?.nama_lengkap ?? '-'}
                                    </span>
                                </p>
                            </div>
                            <button
                                type="button"
                                onClick={onClose}
                                className="rounded-lg p-1 text-lg text-ink-400 hover:bg-surface hover:text-ink-700"
                            >
                                ✕
                            </button>
                        </div>

                        {/* Body Modal */}
                        <div className="flex-1 min-h-0 overflow-y-auto px-6 py-4 space-y-4 text-xs">
                            {/* Ringkasan Informasi Usulan */}
                            <div className="space-y-3 rounded-lg border border-line bg-surface/40 p-3.5">
                                <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 md:grid-cols-4">
                                    <div>
                                        <span className="text-ink-500">Pemohon / PIC Usulan:</span>
                                        <p className="mt-0.5 font-semibold text-ink-800">
                                            {detailPengajuan.pemohon?.nama_lengkap ?? '-'}
                                        </p>
                                        <p className="text-[11px] text-ink-500">
                                            NIP: {detailPengajuan.pemohon?.nip ?? '-'}
                                        </p>
                                    </div>
                                    <div>
                                        <span className="text-ink-500">Unit Pengusul:</span>
                                        <p className="mt-0.5 font-semibold text-ink-800">
                                            {detailPengajuan.pemohon?.unit?.nama_unit ?? 'Fakultas Teknologi Informasi'}
                                        </p>
                                    </div>
                                    <div>
                                        <span className="text-ink-500">Jenis Mutasi:</span>
                                        <p className="mt-0.5 font-semibold text-brand-700">
                                            {meta.jenis_mutasi}
                                        </p>
                                    </div>
                                    <div>
                                        <span className="text-ink-500">Tanggal Usulan Pemindahan:</span>
                                        <p className="mt-0.5 font-semibold text-ink-800">
                                            {formatTanggal(meta.tanggal_mutasi)}
                                        </p>
                                    </div>
                                </div>

                                <div className="border-t border-line/60 pt-2.5">
                                    <span className="font-medium text-ink-500">Alasan &amp; Manfaat Pemindahan:</span>
                                    <p className="mt-1 whitespace-pre-line rounded border border-line bg-white p-2.5 text-[11px] leading-relaxed text-ink-700">
                                        {meta.alasan_mutasi || '-'}
                                    </p>
                                </div>

                                <div className="flex items-center justify-between border-t border-line/60 pt-2.5">
                                    <span className="text-ink-500">Berita Acara Serah Terima (BAST):</span>
                                    {bastList.length > 0 ? (
                                        <a
                                            href={route('bast.index', { q: bastList[0].nomor_bast })}
                                            className="inline-flex items-center gap-1.5 font-semibold text-brand-700 hover:underline"
                                        >
                                            <Badge nada="sukses">{bastList[0].nomor_bast}</Badge>
                                            <span>Lihat arsip BAST &rarr;</span>
                                        </a>
                                    ) : (
                                        <a
                                            href={route('bast.index')}
                                            className="text-xs font-medium text-ink-500 hover:text-brand-700"
                                        >
                                            + Susun BAST Mutasi
                                        </a>
                                    )}
                                </div>
                            </div>

                            {/* Rincian Aset Termutasi */}
                            <div>
                                <div className="mb-2 flex items-center justify-between">
                                    <p className="text-[11px] font-bold uppercase tracking-wider text-ink-900">
                                        Rincian Aset &amp; Pemindahan Lokasi ({items.length} unit aset):
                                    </p>
                                </div>

                                <div className="space-y-3">
                                    {items.map((it, idx) => {
                                        const ruanganAsal = it.ruanganAsal || it.ruangan_asal;
                                        const gedungAsal = ruanganAsal?.gedung?.nama_gedung;
                                        const namaRuanganAsal = ruanganAsal?.nama_ruangan || '-';
                                        const labelLokasiAsal = gedungAsal ? `${gedungAsal} — ${namaRuanganAsal}` : namaRuanganAsal;

                                        const ruanganTujuan = it.ruangan_tujuan || it.ruanganTujuan;
                                        const gedungTujuan = ruanganTujuan?.gedung?.nama_gedung;
                                        const namaRuanganTujuan = ruanganTujuan?.nama_ruangan || '-';
                                        const labelLokasiTujuan = gedungTujuan ? `${gedungTujuan} — ${namaRuanganTujuan}` : namaRuanganTujuan;

                                        const pjAsal = it.penanggungJawabAsal || it.penanggung_jawab_asal;
                                        const pjTujuan = it.penanggung_jawab_tujuan || it.penanggungJawabTujuan || it.penanggungJawabBaru;

                                        return (
                                            <div
                                                key={it.id_item_mutasi || idx}
                                                className="overflow-hidden rounded-lg border border-line bg-white shadow-xs"
                                            >
                                                <div className="flex flex-wrap items-center justify-between gap-2 border-b border-line bg-surface/70 px-4 py-2.5">
                                                    <div className="flex items-center gap-2">
                                                        <span className="flex h-5 w-5 items-center justify-center rounded-full bg-brand-100 text-[10px] font-bold text-brand-800">
                                                            {idx + 1}
                                                        </span>
                                                        <div>
                                                            <span className="text-sm font-bold text-ink-900">
                                                                {it.aset?.nama_barang ?? 'Aset'}
                                                            </span>
                                                            <span className="ml-2 font-mono text-ink-500">
                                                                ({it.aset?.kode_aset ?? '-'})
                                                            </span>
                                                        </div>
                                                    </div>
                                                    <div className="flex items-center gap-2">
                                                        <span className="text-[11px] text-ink-500">
                                                            {it.aset?.kategori?.nama_kategori ?? 'Kategori Umum'}
                                                        </span>
                                                        <Badge nada={it.aset?.kondisi === 'rusak_berat' ? 'bahaya' : 'sukses'}>
                                                            {it.aset?.kondisi ? `Kondisi: ${it.aset.kondisi.replace('_', ' ')}` : 'Aktif'}
                                                        </Badge>
                                                    </div>
                                                </div>

                                                <div className="grid grid-cols-1 gap-4 p-4 md:grid-cols-2">
                                                    <div className="space-y-2 rounded-md border border-line/80 bg-surface/30 p-3">
                                                        <div className="flex items-center gap-1.5 text-[10px] font-semibold uppercase tracking-wider text-ink-500">
                                                            <span>📍</span>
                                                            <span>Lokasi &amp; PJ Asal</span>
                                                        </div>
                                                        <div>
                                                            <span className="text-[11px] text-ink-500">Ruangan &amp; Gedung:</span>
                                                            <p className="mt-0.5 font-semibold text-ink-800">{labelLokasiAsal}</p>
                                                            {ruanganAsal?.nomor_ruangan && (
                                                                <p className="text-[11px] text-ink-500">No. Ruangan: {ruanganAsal.nomor_ruangan}</p>
                                                            )}
                                                        </div>
                                                        <div className="border-t border-line/60 pt-2">
                                                            <span className="text-[11px] text-ink-500">Penanggung Jawab Asal:</span>
                                                            <p className="mt-0.5 font-semibold text-ink-800">{pjAsal?.nama_lengkap ?? '-'}</p>
                                                            {pjAsal?.nip && (
                                                                <p className="text-[11px] text-ink-500">NIP: {pjAsal.nip}</p>
                                                            )}
                                                        </div>
                                                    </div>

                                                    <div className="space-y-2 rounded-md border border-brand-200 bg-brand-50/40 p-3">
                                                        <div className="flex items-center gap-1.5 text-[10px] font-semibold uppercase tracking-wider text-brand-700">
                                                            <span>➡️</span>
                                                            <span>Lokasi &amp; PJ Tujuan</span>
                                                        </div>
                                                        <div>
                                                            <span className="text-[11px] text-ink-500">Ruangan &amp; Gedung Tujuan:</span>
                                                            <p className="mt-0.5 font-bold text-brand-800">{labelLokasiTujuan}</p>
                                                            {ruanganTujuan?.nomor_ruangan && (
                                                                <p className="text-[11px] text-ink-500">No. Ruangan: {ruanganTujuan.nomor_ruangan}</p>
                                                            )}
                                                        </div>
                                                        <div className="border-t border-brand-200/60 pt-2">
                                                            <span className="text-[11px] text-ink-500">Penanggung Jawab Baru:</span>
                                                            <p className="mt-0.5 font-bold text-brand-800">
                                                                {pjTujuan?.nama_lengkap ?? 'Tetap / Mengikuti ruangan'}
                                                            </p>
                                                            {pjTujuan?.nip && (
                                                                <p className="text-[11px] text-brand-700">NIP: {pjTujuan.nip}</p>
                                                            )}
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        );
                                    })}
                                </div>
                            </div>

                            {detailPengajuan.dokumen && detailPengajuan.dokumen.length > 0 && (
                                <div className="border-t border-line pt-3">
                                    <p className="mb-2 text-[11px] font-semibold uppercase tracking-wider text-ink-500">
                                        Dokumen Pendukung Terlampir:
                                    </p>
                                    <ul className="divide-y divide-line rounded-lg border border-line bg-white">
                                        {detailPengajuan.dokumen.map((doc) => (
                                            <li key={doc.id_dokumen} className="flex items-center justify-between p-2.5">
                                                <div className="flex items-center gap-2">
                                                    <span className="text-ink-400">📎</span>
                                                    <span className="font-medium text-ink-800">{doc.nama_file}</span>
                                                </div>
                                                <a
                                                    href={route('dokumen.unduh', doc.id_dokumen)}
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    className="font-semibold text-brand-600 hover:text-brand-800 hover:underline"
                                                >
                                                    Unduh berkas
                                                </a>
                                            </li>
                                        ))}
                                    </ul>
                                </div>
                            )}
                        </div>

                        {/* Footer Modal */}
                        <div className="shrink-0 flex items-center justify-end gap-3 border-t border-slate-100 bg-slate-50/70 px-6 py-4">
                            <SecondaryButton type="button" onClick={onClose}>
                                Tutup
                            </SecondaryButton>
                        </div>
                    </div>
                );
            })()}
        </Modal>
    );
}
