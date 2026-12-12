import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import Badge from '@/Components/ui/Badge';
import Field from '@/Components/ui/Field';
import { useForm } from '@inertiajs/react';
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

export default function PanelKebutuhanBarangTeknisi({
    item,
    isPemeliharaan = false,
    bukaEksternal = false,
    onToggleForm,
    onSelesaiAksi,
}) {
    const [bukaForm, setBukaForm] = useState(false);
    const [idRevisi, setIdRevisi] = useState(null);

    const setFormTerbuka = (nilai) => {
        setBukaForm(nilai);
        if (onToggleForm) onToggleForm(nilai);
    };

    const punyaVendorAktif = item.jalur_pengerjaan === 'vendor' && Boolean(item.id_vendor || item.nama_vendor);
    const kebutuhanList = item.kebutuhan_barang ?? [];
    const adaMenghalangiSelesai = kebutuhanList.some((kb) => kb.menghalangi_selesai);

    const form = useForm({
        penyedia_barang: punyaVendorAktif ? 'vendor' : 'fakultas',
        nama_barang: '',
        spesifikasi: '',
        jumlah: '1',
        alasan_kebutuhan: '',
        perkiraan_harga: '',
        dokumen_pendukung: null,
    });

    const bukaFormBaru = () => {
        setIdRevisi(null);
        form.setData({
            penyedia_barang: punyaVendorAktif ? 'vendor' : 'fakultas',
            nama_barang: '',
            spesifikasi: '',
            jumlah: '1',
            alasan_kebutuhan: '',
            perkiraan_harga: '',
            dokumen_pendukung: null,
        });
        form.clearErrors();
        setFormTerbuka(true);
    };

    const bukaFormRevisi = (kb) => {
        setIdRevisi(kb.id_kebutuhan_barang);
        form.setData({
            penyedia_barang: kb.penyedia_barang,
            nama_barang: kb.nama_barang,
            spesifikasi: kb.spesifikasi || '',
            jumlah: String(kb.jumlah || 1),
            alasan_kebutuhan: kb.alasan_kebutuhan || '',
            perkiraan_harga: kb.perkiraan_harga !== null ? String(kb.perkiraan_harga) : '',
            dokumen_pendukung: null,
        });
        form.clearErrors();
        setFormTerbuka(true);
    };

    const kirimPengajuan = (e) => {
        e.preventDefault();
        const url = idRevisi
            ? route('teknisi.kebutuhan-barang.perbaiki', idRevisi)
            : isPemeliharaan
              ? route('teknisi.pemeliharaan.kebutuhan-barang.store', item.id_pemeliharaan)
              : route('teknisi.perbaikan.kebutuhan-barang.store', item.id_item_perbaikan);

        form.post(url, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                setFormTerbuka(false);
                setIdRevisi(null);
                if (onSelesaiAksi) onSelesaiAksi();
            },
        });
    };

    return (
        <div className="rounded-lg border border-line bg-white p-4 space-y-3">
            <div className="flex flex-wrap items-center justify-between gap-2 border-b border-line pb-2.5">
                <div>
                    <h4 className="text-xs font-bold uppercase tracking-wider text-ink-900">
                        Kebutuhan Barang Tambahan ({kebutuhanList.length})
                    </h4>
                    <p className="text-[11px] text-ink-500">
                        Ajukan komponen tambahan melalui vendor yang sedang menangani perbaikan atau pengadaan pihak fakultas.
                    </p>
                </div>
                {!bukaForm && (
                    <SecondaryButton type="button" onClick={bukaFormBaru}>
                        + Ajukan Barang Tambahan
                    </SecondaryButton>
                )}
            </div>

            {adaMenghalangiSelesai && (
                <div className="rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-[11px] text-amber-900">
                    Perbaikan belum dapat ditandai <strong>Selesai</strong> selama masih ada kebutuhan barang yang menunggu persetujuan atau belum tersedia.
                </div>
            )}

            {kebutuhanList.length === 0 && !bukaForm ? (
                <p className="text-xs italic text-ink-500">
                    Belum ada pengajuan kebutuhan barang tambahan pada pekerjaan ini.
                </p>
            ) : (
                <div className="space-y-2.5">
                    {kebutuhanList.map((kb) => (
                        <div key={kb.id_kebutuhan_barang} className="rounded-lg border border-line bg-surface/50 p-3 text-xs space-y-1.5">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <div className="flex flex-wrap items-center gap-1.5">
                                    <span className="font-bold text-ink-900">{kb.nama_barang}</span>
                                    <Badge nada="netral">{kb.jumlah} unit</Badge>
                                    <Badge nada={kb.penyedia_barang === 'vendor' ? 'info' : 'peringatan'}>
                                        {kb.penyedia_label}
                                        {kb.nama_vendor ? `: ${kb.nama_vendor}` : ''}
                                    </Badge>
                                </div>
                                <Badge nada={kb.status_nada}>{kb.status_label}</Badge>
                            </div>
                            {kb.spesifikasi && <p className="text-ink-700">Spesifikasi: {kb.spesifikasi}</p>}
                            <p className="text-ink-700">Alasan: {kb.alasan_kebutuhan}</p>
                            <div className="flex flex-wrap items-center gap-3 text-[11px] text-ink-600">
                                <span>Perkiraan: <strong>{formatRupiah(kb.perkiraan_harga)}</strong></span>
                                {kb.biaya_disetujui !== null && (
                                    <span>Biaya Disetujui: <strong className="text-brand-700">{formatRupiah(kb.biaya_disetujui)}</strong></span>
                                )}
                                {kb.dokumen_url && (
                                    <a href={kb.dokumen_url} target="_blank" rel="noopener noreferrer" className="font-semibold text-brand-700 hover:underline">
                                        Dokumen pendukung ↗
                                    </a>
                                )}
                            </div>
                            {kb.catatan_kasi && (
                                <p className="rounded bg-brand-50 px-2 py-1 text-[11px] text-brand-900">
                                    Catatan Kasi: {kb.catatan_kasi}
                                </p>
                            )}
                            {kb.alasan_penolakan && (
                                <p className="rounded bg-rose-50 px-2 py-1 text-[11px] text-rose-800">
                                    Ditolak: {kb.alasan_penolakan}
                                </p>
                            )}
                            {kb.status_pengadaan === 'perlu_perbaikan_pengajuan' && (
                                <div className="pt-1">
                                    <SecondaryButton type="button" onClick={() => bukaFormRevisi(kb)}>
                                        Perbaiki Pengajuan
                                    </SecondaryButton>
                                </div>
                            )}
                        </div>
                    ))}
                </div>
            )}

            {bukaForm && (
                <form onSubmit={kirimPengajuan} className="rounded-lg border border-brand-200 bg-surface/40 p-3.5 space-y-3">
                    <div className="flex items-center justify-between border-b border-line pb-2">
                        <span className="text-xs font-bold text-brand-800 uppercase tracking-wider">
                            {idRevisi ? 'Perbaiki Pengajuan Kebutuhan Barang' : 'Form Kebutuhan Barang Tambahan'}
                        </span>
                        <button
                            type="button"
                            onClick={() => setFormTerbuka(false)}
                            className="text-xs font-semibold text-ink-500 hover:text-ink-900"
                        >
                            Tutup
                        </button>
                    </div>

                    <Field label="Pihak Penyedia Barang" htmlFor="penyedia_barang_kb" error={form.errors.penyedia_barang}>
                        <div className="grid grid-cols-1 gap-2 sm:grid-cols-2">
                            <label
                                className={`flex items-start gap-2 rounded-lg border p-2.5 text-xs ${
                                    !punyaVendorAktif
                                        ? 'cursor-not-allowed opacity-55 border-line bg-surface'
                                        : form.data.penyedia_barang === 'vendor'
                                          ? 'cursor-pointer border-brand-600 bg-brand-50/60'
                                          : 'cursor-pointer border-line bg-white'
                                }`}
                            >
                                <input
                                    type="radio"
                                    name="penyedia_barang_kb"
                                    value="vendor"
                                    disabled={!punyaVendorAktif}
                                    checked={form.data.penyedia_barang === 'vendor'}
                                    onChange={(e) => form.setData('penyedia_barang', e.target.value)}
                                    className="mt-0.5 text-brand-600 focus:ring-brand-600"
                                />
                                <div>
                                    <p className="font-semibold text-ink-900">Vendor Penanggung Jawab</p>
                                    <p className="text-[11px] text-ink-500">
                                        {punyaVendorAktif
                                            ? `Disediakan oleh ${item.nama_vendor}`
                                            : 'Hanya tersedia setelah vendor ditetapkan Kasi Aset.'}
                                    </p>
                                </div>
                            </label>

                            <label
                                className={`flex cursor-pointer items-start gap-2 rounded-lg border p-2.5 text-xs ${
                                    form.data.penyedia_barang === 'fakultas'
                                        ? 'border-brand-600 bg-brand-50/60'
                                        : 'border-line bg-white'
                                }`}
                            >
                                <input
                                    type="radio"
                                    name="penyedia_barang_kb"
                                    value="fakultas"
                                    checked={form.data.penyedia_barang === 'fakultas'}
                                    onChange={(e) => form.setData('penyedia_barang', e.target.value)}
                                    className="mt-0.5 text-brand-600 focus:ring-brand-600"
                                />
                                <div>
                                    <p className="font-semibold text-ink-900">Pengadaan Pihak Fakultas</p>
                                    <p className="text-[11px] text-ink-500">
                                        Barang dibeli sendiri oleh fakultas (vendor tetap dipertahankan).
                                    </p>
                                </div>
                            </label>
                        </div>
                    </Field>

                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                        <div className="sm:col-span-2">
                            <Field label="Nama Barang / Komponen (Wajib)" htmlFor="nama_barang_kb" error={form.errors.nama_barang}>
                                <TextInput
                                    id="nama_barang_kb"
                                    className="block w-full"
                                    required
                                    value={form.data.nama_barang}
                                    onChange={(e) => form.setData('nama_barang', e.target.value)}
                                    placeholder="Contoh: Lampu Proyektor ELPLP97"
                                />
                            </Field>
                        </div>
                        <Field label="Jumlah (Wajib)" htmlFor="jumlah_kb" error={form.errors.jumlah}>
                            <TextInput
                                id="jumlah_kb"
                                type="number"
                                min="1"
                                required
                                className="block w-full"
                                value={form.data.jumlah}
                                onChange={(e) => form.setData('jumlah', e.target.value)}
                            />
                        </Field>
                    </div>

                    <Field label="Spesifikasi / Detail Barang" htmlFor="spesifikasi_kb" error={form.errors.spesifikasi}>
                        <textarea
                            id="spesifikasi_kb"
                            rows={2}
                            className="block w-full rounded-lg border-line text-xs text-ink-900"
                            value={form.data.spesifikasi}
                            onChange={(e) => form.setData('spesifikasi', e.target.value)}
                            placeholder="Tipe, kapasitas, nomor seri komponen, dll..."
                        />
                    </Field>

                    <Field label="Alasan / Fungsi dalam Perbaikan (Wajib)" htmlFor="alasan_kb" error={form.errors.alasan_kebutuhan}>
                        <textarea
                            id="alasan_kb"
                            rows={2}
                            required
                            className="block w-full rounded-lg border-line text-xs text-ink-900"
                            value={form.data.alasan_kebutuhan}
                            onChange={(e) => form.setData('alasan_kebutuhan', e.target.value)}
                            placeholder="Jelaskan mengapa komponen ini diperlukan..."
                        />
                    </Field>

                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <Field
                            label={
                                form.data.penyedia_barang === 'vendor'
                                    ? 'Penawaran / Perkiraan Harga Vendor (Rp)'
                                    : 'Perkiraan Harga (Opsional)'
                            }
                            htmlFor="harga_kb"
                            error={form.errors.perkiraan_harga}
                        >
                            <TextInput
                                id="harga_kb"
                                type="number"
                                min="0"
                                className="block w-full"
                                value={form.data.perkiraan_harga}
                                onChange={(e) => form.setData('perkiraan_harga', e.target.value)}
                                placeholder="Contoh: 450000"
                            />
                        </Field>
                        <Field label="Foto / Dokumen Pendukung (Opsional)" htmlFor="dokumen_kb" error={form.errors.dokumen_pendukung}>
                            <input
                                id="dokumen_kb"
                                type="file"
                                accept=".jpg,.jpeg,.png,.webp,.pdf"
                                onChange={(e) => form.setData('dokumen_pendukung', e.target.files[0] ?? null)}
                                className="block w-full text-xs text-ink-600 file:mr-2 file:rounded-md file:border file:border-line file:bg-white file:px-2.5 file:py-1 file:text-xs file:font-semibold"
                            />
                        </Field>
                    </div>

                    <div className="flex justify-end gap-2 pt-1">
                        <SecondaryButton type="button" onClick={() => setFormTerbuka(false)} disabled={form.processing}>
                            Batal
                        </SecondaryButton>
                        <PrimaryButton type="submit" disabled={form.processing}>
                            {form.processing ? 'Mengirim...' : idRevisi ? 'Kirim Ulang Pengajuan' : 'Kirim Pengajuan Barang'}
                        </PrimaryButton>
                    </div>
                </form>
            )}
        </div>
    );
}
