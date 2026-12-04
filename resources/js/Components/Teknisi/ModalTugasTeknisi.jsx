import Modal from '@/Components/Modal';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import Badge from '@/Components/ui/Badge';
import Field from '@/Components/ui/Field';

function KondisiBadge({ kondisi }) {
    const map = {
        baik: { label: 'Baik', nada: 'sukses' },
        kurang_baik: { label: 'Rusak Ringan', nada: 'peringatan' },
        rusak_ringan: { label: 'Rusak Ringan', nada: 'peringatan' },
        rusak_berat: { label: 'Rusak Berat', nada: 'bahaya' },
        dalam_perbaikan: { label: 'Dalam Perbaikan', nada: 'info' },
    };
    const meta = map[kondisi] ?? { label: kondisi ?? '-', nada: 'netral' };
    return <Badge nada={meta.nada}>{meta.label}</Badge>;
}

export function ModalPerbaikanTeknisi({
    show,
    onClose,
    targetPerbaikan,
    formPerbaikan,
    isPerbaikanSelesai,
    formatRupiah,
    onSubmit,
}) {
    return (
        <Modal show={show} onClose={onClose} maxWidth="2xl">
            {targetPerbaikan && (
                <div className="flex min-h-0 flex-1 flex-col overflow-hidden">
                    <div className="shrink-0 flex items-start justify-between border-b border-slate-100 px-6 py-4">
                        <div>
                            <span className="text-xs font-semibold uppercase tracking-wider text-ink-500">
                                Pembaruan Progres &amp; Hasil Perbaikan
                            </span>
                            <h3 className="text-xl font-bold text-ink-900">{targetPerbaikan.nomor_pengajuan}</h3>
                            <p className="text-xs text-ink-600">
                                Pengusul: {targetPerbaikan.pemohon_nama} &mdash; {targetPerbaikan.unit_nama}
                            </p>
                        </div>
                        <span className="inline-flex items-center gap-1.5 rounded-full bg-info-50 px-3 py-1 text-xs font-semibold text-info-700">
                            <span className="h-1.5 w-1.5 animate-pulse rounded-full bg-info-500" />
                            Sedang Dikerjakan
                        </span>
                    </div>

                    <div className="flex-1 min-h-0 overflow-y-auto px-6 py-4 space-y-4">
                        {/* Rincian Aset */}
                        <div className="space-y-3 rounded-lg border border-line bg-surface p-4 text-xs">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <div className="flex items-center gap-2">
                                    <Badge nada="info">{targetPerbaikan.kode_aset}</Badge>
                                    <span className="text-sm font-semibold text-ink-900">{targetPerbaikan.nama_barang}</span>
                                    {targetPerbaikan.merek_tipe && (
                                        <span className="text-ink-500">({targetPerbaikan.merek_tipe})</span>
                                    )}
                                </div>
                                <KondisiBadge kondisi={targetPerbaikan.kondisi_aset} />
                            </div>

                            <div className="border-t border-line/60 pt-2">
                                <span className="mb-1 block font-medium text-ink-500">Keluhan / Deskripsi Kerusakan dari Pemohon:</span>
                                <p className="whitespace-pre-wrap leading-relaxed text-ink-800">
                                    {targetPerbaikan.deskripsi_kerusakan}
                                </p>
                            </div>

                            {targetPerbaikan.foto_url && (
                                <div className="border-t border-line/60 pt-2">
                                    <span className="mb-1 block font-medium text-ink-500">Bukti Foto Kerusakan:</span>
                                    <a href={targetPerbaikan.foto_url} target="_blank" rel="noopener noreferrer" className="group inline-block">
                                        <img
                                            src={targetPerbaikan.foto_url}
                                            alt="Foto Kerusakan"
                                            className="h-28 w-28 rounded-lg border border-line object-cover shadow-sm group-hover:opacity-90"
                                        />
                                        <span className="mt-1 block text-[11px] font-medium text-brand-600 group-hover:underline">
                                            Lihat foto ukuran penuh ↗
                                        </span>
                                    </a>
                                </div>
                            )}

                            {targetPerbaikan.estimasi_biaya > 0 && (
                                <div className="flex items-center justify-between border-t border-line/60 pt-2">
                                    <span className="text-ink-500">Estimasi biaya perbaikan:</span>
                                    <span className="font-semibold text-ink-900">{formatRupiah(targetPerbaikan.estimasi_biaya)}</span>
                                </div>
                            )}

                            <div className="flex items-center justify-between border-t border-line/60 pt-2">
                                <span className="text-ink-500">Mulai ditugaskan:</span>
                                <span className="font-medium text-ink-900">{targetPerbaikan.tanggal_mulai}</span>
                            </div>

                            {targetPerbaikan.perlu_vendor && (
                                <div className="flex items-center justify-between border-t border-line/60 pt-2">
                                    <span className="text-ink-500">Vendor Eksternal Pelaksana:</span>
                                    <Badge nada="peringatan">{targetPerbaikan.nama_vendor || 'Vendor Eksternal'}</Badge>
                                </div>
                            )}
                        </div>

                        {/* Formulir Update Teknisi */}
                        <form id="form-update-perbaikan" onSubmit={onSubmit} className="space-y-4">
                            <Field label="Status Penanganan Perbaikan" htmlFor="status_perbaikan">
                                <div className="grid grid-cols-1 gap-2 sm:grid-cols-2">
                                    {[
                                        { value: 'selesai', label: 'Selesai', sub: 'Aset kembali berfungsi normal', nada: 'sukses' },
                                        { value: 'dalam_perbaikan', label: 'Masih Dikerjakan', sub: 'Simpan progres sementara', nada: 'info' },
                                    ].map((opt) => (
                                        <label
                                            key={opt.value}
                                            className={`flex cursor-pointer items-start gap-2.5 rounded-lg border p-3 transition ${
                                                formPerbaikan.data.status_perbaikan === opt.value
                                                    ? opt.nada === 'sukses'
                                                        ? 'border-brand-500 bg-brand-50/60'
                                                        : 'border-info-500 bg-info-50/60'
                                                    : 'border-line hover:bg-surface'
                                            }`}
                                        >
                                            <input
                                                type="radio"
                                                name="status_perbaikan"
                                                value={opt.value}
                                                checked={formPerbaikan.data.status_perbaikan === opt.value}
                                                onChange={(e) => formPerbaikan.setData('status_perbaikan', e.target.value)}
                                                className="mt-0.5 text-brand-600 focus:ring-brand-600"
                                            />
                                            <div>
                                                <p className="text-sm font-semibold text-ink-900">{opt.label}</p>
                                                <p className="text-[11px] text-ink-500">{opt.sub}</p>
                                            </div>
                                        </label>
                                    ))}
                                </div>
                            </Field>

                            <Field
                                label="Analisis / Hasil Pemeriksaan Fisik"
                                htmlFor="hasil_pemeriksaan"
                                error={formPerbaikan.errors.hasil_pemeriksaan}
                                petunjuk="Tuliskan temuan penyebab kerusakan dari hasil pengecekan teknis Anda."
                            >
                                <textarea
                                    id="hasil_pemeriksaan"
                                    rows={3}
                                    className="block w-full rounded-lg border-line text-sm text-ink-900 placeholder:text-ink-400 focus:border-brand-600 focus:ring-brand-600"
                                    value={formPerbaikan.data.hasil_pemeriksaan}
                                    onChange={(e) => formPerbaikan.setData('hasil_pemeriksaan', e.target.value)}
                                    placeholder="Contoh: Terjadi korsleting pada adaptor daya internal dan kabel fleksibel aus..."
                                />
                            </Field>

                            <Field
                                label={isPerbaikanSelesai ? 'Tindakan / Hasil Perbaikan (Wajib)' : 'Tindakan / Hasil Perbaikan (Opsional)'}
                                htmlFor="hasil_perbaikan"
                                error={formPerbaikan.errors.hasil_perbaikan}
                                petunjuk={isPerbaikanSelesai ? 'Wajib diisi — jelaskan tindakan yang dilakukan hingga aset kembali berfungsi.' : undefined}
                            >
                                <textarea
                                    id="hasil_perbaikan"
                                    rows={3}
                                    className="block w-full rounded-lg border-line text-sm text-ink-900 placeholder:text-ink-400 focus:border-brand-600 focus:ring-brand-600"
                                    value={formPerbaikan.data.hasil_perbaikan}
                                    onChange={(e) => formPerbaikan.setData('hasil_perbaikan', e.target.value)}
                                    placeholder="Contoh: Penggantian kapasitor power supply dan pembersihan kipas pendingin..."
                                />
                            </Field>

                            <Field
                                label="Biaya Aktual Komponen / Suku Cadang (Opsional)"
                                htmlFor="biaya_aktual"
                                error={formPerbaikan.errors.biaya_aktual}
                                petunjuk="Isikan total biaya pembelian suku cadang jika ada."
                            >
                                <TextInput
                                    id="biaya_aktual"
                                    type="number"
                                    min="0"
                                    className="block w-full"
                                    value={formPerbaikan.data.biaya_aktual}
                                    onChange={(e) => formPerbaikan.setData('biaya_aktual', e.target.value)}
                                    placeholder="Contoh: 150000"
                                />
                            </Field>

                            {isPerbaikanSelesai && (
                                <Field
                                    label="Kondisi Akhir Aset Pasca Penanganan"
                                    htmlFor="kondisi_akhir"
                                    error={formPerbaikan.errors.kondisi_akhir}
                                    petunjuk="Tentukan kondisi fisik aset setelah pemeriksaan/perbaikan selesai."
                                >
                                    <select
                                        id="kondisi_akhir"
                                        className="block w-full rounded-lg border-line text-sm text-ink-900 focus:border-brand-600 focus:ring-brand-600"
                                        value={formPerbaikan.data.kondisi_akhir}
                                        onChange={(e) => formPerbaikan.setData('kondisi_akhir', e.target.value)}
                                    >
                                        <option value="baik">Baik — Berfungsi normal</option>
                                        <option value="kurang_baik">Rusak Ringan — Berfungsi terbatas</option>
                                        <option value="rusak_berat">Rusak Berat — Tidak dapat diperbaiki / rekomendasi penghapusan</option>
                                    </select>
                                </Field>
                            )}
                        </form>
                    </div>

                    <div className="shrink-0 flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 bg-slate-50/70 px-6 py-4">
                        <p className="text-xs text-ink-500">
                            {isPerbaikanSelesai
                                ? formPerbaikan.data.kondisi_akhir === 'rusak_berat'
                                    ? 'Aset akan kembali aktif dengan kondisi "Rusak Berat" agar dapat diusulkan penghapusan.'
                                    : 'Status aset akan diperbarui sesuai kondisi akhir yang dipilih.'
                                : 'Progres sementara akan disimpan tanpa mengubah status pengajuan.'}
                        </p>
                        <div className="flex items-center gap-3">
                            <SecondaryButton type="button" onClick={onClose} disabled={formPerbaikan.processing}>
                                Batal
                            </SecondaryButton>
                            <PrimaryButton type="submit" form="form-update-perbaikan" disabled={formPerbaikan.processing}>
                                {formPerbaikan.processing
                                    ? 'Menyimpan...'
                                    : isPerbaikanSelesai
                                      ? 'Tandai Selesai'
                                      : 'Simpan Progres'}
                            </PrimaryButton>
                        </div>
                    </div>
                </div>
            )}
        </Modal>
    );
}

export function ModalPemeliharaanTeknisi({
    show,
    onClose,
    targetPemeliharaan,
    formPemeliharaan,
    isPemeliharaanSelesai,
    onSubmit,
}) {
    return (
        <Modal show={show} onClose={onClose} maxWidth="2xl">
            {targetPemeliharaan && (
                <div className="flex min-h-0 flex-1 flex-col overflow-hidden">
                    <div className="shrink-0 flex items-start justify-between border-b border-slate-100 px-6 py-4">
                        <div>
                            <span className="text-xs font-semibold uppercase tracking-wider text-ink-500">
                                Pembaruan Realisasi Pemeliharaan
                            </span>
                            <h3 className="text-xl font-bold text-ink-900">{targetPemeliharaan.jenis_pemeliharaan}</h3>
                            <p className="mt-0.5 text-xs text-ink-600">
                                Target Tanggal Jadwal: <span className="font-medium text-ink-900">{targetPemeliharaan.tanggal_jadwal}</span>
                            </p>
                        </div>
                        <Badge nada={targetPemeliharaan.status_nada}>{targetPemeliharaan.status_label}</Badge>
                    </div>

                    <div className="flex-1 min-h-0 overflow-y-auto px-6 py-4 space-y-4">
                        <div className="space-y-2 rounded-lg border border-line bg-surface p-4 text-xs">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <div className="flex items-center gap-2">
                                    <Badge nada="info">{targetPemeliharaan.kode_aset}</Badge>
                                    <span className="text-sm font-semibold text-ink-900">{targetPemeliharaan.nama_barang}</span>
                                    {targetPemeliharaan.merek_tipe && (
                                        <span className="text-ink-500">({targetPemeliharaan.merek_tipe})</span>
                                    )}
                                </div>
                                <Badge nada="netral">{targetPemeliharaan.kategori}</Badge>
                            </div>
                            <div className="flex items-center justify-between border-t border-line/60 pt-2">
                                <span className="text-ink-500">Kondisi Fisik Saat Ini:</span>
                                <KondisiBadge kondisi={targetPemeliharaan.kondisi} />
                            </div>
                        </div>

                        {targetPemeliharaan.bisa_dikerjakan === false && (
                            <div className="space-y-1 rounded-lg border border-peringatan-200 bg-peringatan-50 p-4 text-xs text-peringatan-800">
                                <p className="font-semibold">Status pemeliharaan belum dapat diubah sebelum jadwal pelaksanaan</p>
                                <p>
                                    Pemeliharaan ini dijadwalkan pada tanggal <strong>{targetPemeliharaan.tanggal_jadwal}</strong>. Anda baru dapat memperbarui status menjadi <em>Sedang Dikerjakan</em> atau <em>Selesai</em> pada atau setelah tanggal jadwal tersebut.
                                </p>
                            </div>
                        )}

                        {formPemeliharaan.errors.status && (
                            <div className="rounded-lg border border-bahaya-200 bg-bahaya-50 p-3 text-xs font-medium text-bahaya-700">
                                {formPemeliharaan.errors.status}
                            </div>
                        )}

                        <form id="form-update-pemeliharaan" onSubmit={onSubmit} className="space-y-4">
                            <Field label="Status Pekerjaan Pemeliharaan" htmlFor="status_pemeliharaan">
                                <div className="grid grid-cols-1 gap-2 sm:grid-cols-2">
                                    {[
                                        { value: 'dalam_proses', label: 'Sedang Dikerjakan', sub: 'Pekerjaan masih berlangsung / catat progres', nada: 'info' },
                                        { value: 'selesai', label: 'Selesai Dilaksanakan', sub: 'Seluruh kegiatan pemeliharaan telah rampung', nada: 'sukses' },
                                    ].map((opt) => (
                                        <label
                                            key={opt.value}
                                            className={`flex items-start gap-2.5 rounded-lg border p-3 transition ${
                                                targetPemeliharaan.bisa_dikerjakan === false
                                                    ? 'cursor-not-allowed border-line bg-surface opacity-60'
                                                    : formPemeliharaan.data.status === opt.value
                                                      ? opt.nada === 'sukses'
                                                          ? 'cursor-pointer border-brand-500 bg-brand-50/60'
                                                          : 'cursor-pointer border-info-500 bg-info-50/60'
                                                      : 'cursor-pointer border-line hover:bg-surface'
                                            }`}
                                        >
                                            <input
                                                type="radio"
                                                name="status_pemeliharaan"
                                                value={opt.value}
                                                disabled={targetPemeliharaan.bisa_dikerjakan === false}
                                                checked={formPemeliharaan.data.status === opt.value}
                                                onChange={(e) => formPemeliharaan.setData('status', e.target.value)}
                                                className="mt-0.5 text-brand-600 focus:ring-brand-600"
                                            />
                                            <div>
                                                <p className="text-sm font-semibold text-ink-900">{opt.label}</p>
                                                <p className="text-[11px] text-ink-500">{opt.sub}</p>
                                            </div>
                                        </label>
                                    ))}
                                </div>
                            </Field>

                            <Field
                                label={isPemeliharaanSelesai ? 'Tanggal Pelaksanaan (Wajib)' : 'Tanggal Pelaksanaan'}
                                htmlFor="tanggal_pelaksanaan"
                                error={formPemeliharaan.errors.tanggal_pelaksanaan}
                                petunjuk="Tanggal riil kegiatan pemeliharaan aset dilaksanakan."
                            >
                                <TextInput
                                    id="tanggal_pelaksanaan"
                                    type="date"
                                    className="block w-full"
                                    disabled={targetPemeliharaan.bisa_dikerjakan === false}
                                    value={formPemeliharaan.data.tanggal_pelaksanaan}
                                    onChange={(e) => formPemeliharaan.setData('tanggal_pelaksanaan', e.target.value)}
                                    required={isPemeliharaanSelesai}
                                />
                            </Field>

                            <Field
                                label={isPemeliharaanSelesai ? 'Uraian Pekerjaan Pemeliharaan (Wajib)' : 'Uraian Pekerjaan / Progres'}
                                htmlFor="uraian_pemeliharaan"
                                error={formPemeliharaan.errors.uraian}
                                petunjuk={
                                    isPemeliharaanSelesai
                                        ? 'Wajib diisi — jelaskan tindakan pemeliharaan berkala yang telah diselesaikan (mis. pembersihan filter, pelumasan mesin, update firmware).'
                                        : 'Tuliskan catatan progres atau temuan awal pemeriksaan berkala.'
                                }
                            >
                                <textarea
                                    id="uraian_pemeliharaan"
                                    rows={3}
                                    disabled={targetPemeliharaan.bisa_dikerjakan === false}
                                    className="block w-full rounded-lg border-line text-sm text-ink-900 placeholder:text-ink-400 focus:border-brand-600 focus:ring-brand-600 disabled:cursor-not-allowed disabled:bg-surface"
                                    value={formPemeliharaan.data.uraian}
                                    onChange={(e) => formPemeliharaan.setData('uraian', e.target.value)}
                                    placeholder="Contoh: Pembersihan debu kipas pendingin, pengecekan koneksi kabel power, dan pengujian stabilitas sistem normal..."
                                    required={isPemeliharaanSelesai}
                                />
                            </Field>

                            <Field
                                label="Biaya Pemeliharaan / Penggantian Bahan (Opsional)"
                                htmlFor="biaya_pemeliharaan"
                                error={formPemeliharaan.errors.biaya}
                                petunjuk="Isikan total biaya suku cadang/bahan habis pakai (jika ada pembelian). Biaya tidak boleh bernilai negatif."
                            >
                                <TextInput
                                    id="biaya_pemeliharaan"
                                    type="number"
                                    min="0"
                                    className="block w-full"
                                    disabled={targetPemeliharaan.bisa_dikerjakan === false}
                                    value={formPemeliharaan.data.biaya}
                                    onChange={(e) => formPemeliharaan.setData('biaya', e.target.value)}
                                    placeholder="Contoh: 75000"
                                />
                            </Field>
                        </form>
                    </div>

                    <div className="shrink-0 flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 bg-slate-50/70 px-6 py-4">
                        <p className="text-xs text-ink-500">
                            {targetPemeliharaan.bisa_dikerjakan === false
                                ? `Menunggu tanggal jadwal pelaksanaan (${targetPemeliharaan.tanggal_jadwal}).`
                                : isPemeliharaanSelesai
                                  ? '✓ Data pemeliharaan akan ditandai selesai dan tercatat di riwayat aset.'
                                  : 'Progres pemeliharaan akan disimpan dalam status "Sedang Dikerjakan".'}
                        </p>
                        <div className="flex items-center gap-3">
                            <SecondaryButton type="button" onClick={onClose} disabled={formPemeliharaan.processing}>
                                {targetPemeliharaan.bisa_dikerjakan === false ? 'Tutup' : 'Batal'}
                            </SecondaryButton>
                            {targetPemeliharaan.bisa_dikerjakan !== false && (
                                <PrimaryButton type="submit" form="form-update-pemeliharaan" disabled={formPemeliharaan.processing}>
                                    {formPemeliharaan.processing
                                        ? 'Menyimpan...'
                                        : isPemeliharaanSelesai
                                          ? 'Selesaikan Pemeliharaan'
                                          : 'Simpan Progres'}
                                </PrimaryButton>
                            )}
                        </div>
                    </div>
                </div>
            )}
        </Modal>
    );
}
