import DangerButton from '@/Components/DangerButton';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import Badge from '@/Components/ui/Badge';
import Field from '@/Components/ui/Field';
import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';

function formatRupiah(angka) {
    if (angka === null || angka === undefined || angka === '') return '—';
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: 0,
        maximumFractionDigits: 0,
    }).format(angka);
}

function KartuKebutuhanKasi({ kb, isKasiAset = false, onSelesaiAksi }) {
    const [modeAksi, setModeAksi] = useState(null); // 'setujui' | 'minta_revisi' | 'tolak' | null
    const [bukaRiwayat, setBukaRiwayat] = useState(false);

    const form = useForm({
        keputusan: 'setujui',
        biaya_disetujui: kb.perkiraan_harga !== null ? String(kb.perkiraan_harga) : '',
        catatan_kasi: '',
        alasan_penolakan: '',
    });

    const kirimKeputusan = (e) => {
        e.preventDefault();
        form.post(route('kasi-aset.kebutuhan-barang.proses', kb.id_kebutuhan_barang), {
            preserveScroll: true,
            onSuccess: () => {
                setModeAksi(null);
                if (onSelesaiAksi) onSelesaiAksi();
            },
        });
    };

    const tandaiTersedia = () => {
        router.post(
            route('kasi-aset.kebutuhan-barang.proses', kb.id_kebutuhan_barang),
            { keputusan: 'tersedia', catatan_kasi: 'Barang sudah tersedia dan siap digunakan teknisi.' },
            {
                preserveScroll: true,
                onSuccess: () => {
                    if (onSelesaiAksi) onSelesaiAksi();
                },
            }
        );
    };

    const bukaMode = (aksi) => {
        setModeAksi(aksi);
        form.setData({
            keputusan: aksi,
            biaya_disetujui: kb.perkiraan_harga !== null ? String(kb.perkiraan_harga) : '',
            catatan_kasi: '',
            alasan_penolakan: '',
        });
        form.clearErrors();
    };

    return (
        <div className="rounded-lg border border-line bg-surface/50 p-3.5 text-xs space-y-2.5">
            <div className="flex flex-wrap items-start justify-between gap-2">
                <div>
                    <div className="flex flex-wrap items-center gap-1.5">
                        <span className="text-sm font-bold text-ink-900">{kb.nama_barang}</span>
                        <Badge nada="netral">{kb.jumlah} unit</Badge>
                        <Badge nada={kb.penyedia_barang === 'vendor' ? 'info' : 'peringatan'}>
                            {kb.penyedia_label}
                            {kb.nama_vendor ? `: ${kb.nama_vendor}` : ''}
                        </Badge>
                    </div>
                    <p className="text-[11px] text-ink-500 mt-0.5">
                        Diajukan {kb.diajukan_pada || '-'} oleh {kb.teknisi_nama || 'Teknisi'}
                    </p>
                </div>
                <Badge nada={kb.status_nada}>{kb.status_label}</Badge>
            </div>

            {kb.spesifikasi && (
                <div>
                    <span className="font-semibold text-ink-600">Spesifikasi: </span>
                    <span className="text-ink-800 whitespace-pre-wrap">{kb.spesifikasi}</span>
                </div>
            )}

            <div>
                <span className="font-semibold text-ink-600">Alasan / Fungsi: </span>
                <span className="text-ink-800 whitespace-pre-wrap">{kb.alasan_kebutuhan}</span>
            </div>

            <div className="flex flex-wrap items-center gap-4 pt-1">
                <span>
                    <span className="text-ink-500">Perkiraan Harga: </span>
                    <strong className="text-ink-900">{formatRupiah(kb.perkiraan_harga)}</strong>
                </span>
                {kb.biaya_disetujui !== null && (
                    <span>
                        <span className="text-ink-500">Biaya Disetujui: </span>
                        <strong className="text-brand-700">{formatRupiah(kb.biaya_disetujui)}</strong>
                    </span>
                )}
                {kb.dokumen_url && (
                    <a
                        href={kb.dokumen_url}
                        target="_blank"
                        rel="noopener noreferrer"
                        className="inline-flex items-center gap-1 font-semibold text-brand-700 hover:underline"
                    >
                        Lihat dokumen pendukung ↗
                    </a>
                )}
            </div>

            {kb.catatan_kasi && (
                <div className="rounded border border-brand-200 bg-brand-50/60 px-2.5 py-1.5 text-brand-900">
                    <span className="font-semibold">Catatan Kasi Aset: </span>
                    {kb.catatan_kasi}
                </div>
            )}

            {kb.alasan_penolakan && (
                <div className="rounded border border-rose-200 bg-rose-50 px-2.5 py-1.5 text-rose-800">
                    <span className="font-semibold">Alasan Penolakan: </span>
                    {kb.alasan_penolakan}
                </div>
            )}

            {isKasiAset && kb.status_pengadaan === 'menunggu_persetujuan' && !modeAksi && (
                <div className="flex flex-wrap items-center gap-2 border-t border-line pt-2.5">
                    <PrimaryButton type="button" onClick={() => bukaMode('setujui')}>
                        Setujui Pengadaan
                    </PrimaryButton>
                    <SecondaryButton type="button" onClick={() => bukaMode('minta_revisi')}>
                        Minta Lengkapi / Revisi
                    </SecondaryButton>
                    <DangerButton type="button" onClick={() => bukaMode('tolak')}>
                        Tolak
                    </DangerButton>
                </div>
            )}

            {isKasiAset && ['disetujui', 'sedang_diadakan'].includes(kb.status_pengadaan) && (
                <div className="flex items-center justify-between gap-2 border-t border-line pt-2.5">
                    <span className="text-[11px] text-ink-500">
                        {kb.penyedia_barang === 'fakultas'
                            ? 'Pengadaan oleh pihak fakultas sedang diproses.'
                            : 'Pengadaan via vendor disetujui. Tandai tersedia saat barang siap dipasang.'}
                    </span>
                    <PrimaryButton type="button" onClick={tandaiTersedia}>
                        Tandai Barang Tersedia
                    </PrimaryButton>
                </div>
            )}

            {isKasiAset && modeAksi && (
                <form onSubmit={kirimKeputusan} className="rounded-lg border border-brand-200 bg-white p-3 space-y-3">
                    <p className="font-bold text-ink-900 uppercase tracking-wider text-[11px]">
                        {modeAksi === 'setujui'
                            ? 'Konfirmasi Persetujuan Pengadaan Barang'
                            : modeAksi === 'minta_revisi'
                              ? 'Minta Teknisi Memperbaiki / Melengkapi Pengajuan'
                              : 'Konfirmasi Penolakan Pengajuan Barang'}
                    </p>

                    {modeAksi === 'setujui' && kb.penyedia_barang === 'vendor' && (
                        <Field
                            label="Biaya Tambahan Vendor yang Disetujui (Rp, Wajib)"
                            htmlFor={`biaya_disetujui_${kb.id_kebutuhan_barang}`}
                            error={form.errors.biaya_disetujui}
                        >
                            <TextInput
                                id={`biaya_disetujui_${kb.id_kebutuhan_barang}`}
                                type="number"
                                min="0"
                                required
                                className="block w-full"
                                value={form.data.biaya_disetujui}
                                onChange={(e) => form.setData('biaya_disetujui', e.target.value)}
                            />
                        </Field>
                    )}

                    {modeAksi === 'tolak' ? (
                        <Field
                            label="Alasan Penolakan (Wajib)"
                            htmlFor={`alasan_tolak_${kb.id_kebutuhan_barang}`}
                            error={form.errors.alasan_penolakan}
                        >
                            <textarea
                                id={`alasan_tolak_${kb.id_kebutuhan_barang}`}
                                rows={2}
                                required
                                className="block w-full rounded-lg border-line text-xs text-ink-900"
                                value={form.data.alasan_penolakan}
                                onChange={(e) => form.setData('alasan_penolakan', e.target.value)}
                                placeholder="Jelaskan alasan penolakan kebutuhan barang..."
                            />
                        </Field>
                    ) : (
                        <Field
                            label={modeAksi === 'minta_revisi' ? 'Catatan Perbaikan untuk Teknisi (Wajib)' : 'Catatan Kasi Aset (Opsional)'}
                            htmlFor={`catatan_kasi_kb_${kb.id_kebutuhan_barang}`}
                            error={form.errors.catatan_kasi}
                        >
                            <textarea
                                id={`catatan_kasi_kb_${kb.id_kebutuhan_barang}`}
                                rows={2}
                                required={modeAksi === 'minta_revisi'}
                                className="block w-full rounded-lg border-line text-xs text-ink-900"
                                value={form.data.catatan_kasi}
                                onChange={(e) => form.setData('catatan_kasi', e.target.value)}
                                placeholder={
                                    modeAksi === 'minta_revisi'
                                        ? 'Sebutkan rincian atau dokumen yang perlu dilengkapi teknisi...'
                                        : 'Arahan tambahan untuk proses pengadaan...'
                                }
                            />
                        </Field>
                    )}

                    <div className="flex justify-end gap-2">
                        <SecondaryButton type="button" onClick={() => setModeAksi(null)} disabled={form.processing}>
                            Batal
                        </SecondaryButton>
                        {modeAksi === 'tolak' ? (
                            <DangerButton type="submit" disabled={form.processing}>
                                {form.processing ? 'Menyimpan...' : 'Simpan Penolakan'}
                            </DangerButton>
                        ) : (
                            <PrimaryButton type="submit" disabled={form.processing}>
                                {form.processing ? 'Menyimpan...' : 'Simpan Keputusan'}
                            </PrimaryButton>
                        )}
                    </div>
                </form>
            )}

            {kb.riwayat?.length > 0 && (
                <div className="pt-1">
                    <button
                        type="button"
                        onClick={() => setBukaRiwayat((v) => !v)}
                        className="text-[11px] font-semibold text-ink-600 hover:text-brand-700"
                    >
                        {bukaRiwayat ? '▾ Sembunyikan riwayat keputusan' : `▸ Lihat riwayat (${kb.riwayat.length})`}
                    </button>
                    {bukaRiwayat && (
                        <div className="mt-2 space-y-1.5 border-l-2 border-line pl-3">
                            {kb.riwayat.map((rw) => (
                                <div key={rw.id_riwayat_kebutuhan} className="text-[11px]">
                                    <div className="flex flex-wrap items-center justify-between gap-1">
                                        <span className="font-semibold text-ink-800">
                                            {rw.status_sesudah_label} · {rw.pengguna_nama} ({rw.peran_pengguna})
                                        </span>
                                        <span className="text-ink-400">{rw.waktu}</span>
                                    </div>
                                    {rw.catatan && <p className="text-ink-600">{rw.catatan}</p>}
                                    {rw.nilai_biaya !== null && (
                                        <p className="text-brand-700 font-medium">Biaya: {formatRupiah(rw.nilai_biaya)}</p>
                                    )}
                                </div>
                            ))}
                        </div>
                    )}
                </div>
            )}
        </div>
    );
}

export default function PanelKebutuhanBarangPerbaikan({
    kebutuhanList = [],
    isKasiAset = false,
    onSelesaiAksi,
}) {
    if (!kebutuhanList || kebutuhanList.length === 0) return null;

    return (
        <div className="rounded-lg border border-line bg-white p-4 space-y-3">
            <div className="flex items-center justify-between border-b border-line pb-2">
                <div>
                    <h4 className="text-xs font-bold uppercase tracking-wider text-ink-900">
                        Pengajuan Kebutuhan Barang Tambahan ({kebutuhanList.length})
                    </h4>
                    <p className="text-[11px] text-ink-500 mt-0.5">
                        Daftar komponen/barang tambahan yang diajukan teknisi selama perbaikan berlangsung.
                    </p>
                </div>
            </div>

            <div className="space-y-3">
                {kebutuhanList.map((kb) => (
                    <KartuKebutuhanKasi
                        key={kb.id_kebutuhan_barang}
                        kb={kb}
                        isKasiAset={isKasiAset}
                        onSelesaiAksi={onSelesaiAksi}
                    />
                ))}
            </div>
        </div>
    );
}
