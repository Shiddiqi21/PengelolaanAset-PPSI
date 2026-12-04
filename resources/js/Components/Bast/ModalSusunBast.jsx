import Modal from '@/Components/Modal';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import Badge from '@/Components/ui/Badge';
import Field from '@/Components/ui/Field';
import SelectInput from '@/Components/ui/SelectInput';
import { useForm } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { JENIS_BAST_RESMI } from './bastKonstanta';

function buatItemKosong(jenisBast) {
    const tahun = String(new Date().getFullYear());
    return {
        id_aset: '',
        kode_aset: '',
        nup: '1',
        nama_barang: '',
        merek_tipe: '',
        tahun_pembuatan: tahun,
        tahun_perolehan: tahun,
        tanggal_perolehan: new Date().toISOString().slice(0, 10),
        nilai_perolehan: '',
        spesifikasi: '',
        nomor_seri: '',
        jumlah: 1,
        satuan: 'unit',
        kondisi: jenisBast === 'pengembalian_pusat' ? 'rusak_berat' : 'baik',
        keterangan: '',
        foto_kondisi_path: '',
        foto_kondisi: null,
    };
}

export default function ModalSusunBast({
    show,
    onClose,
    transaksiSiapBast = {},
    daftarAsetPilihan = [],
}) {
    const [transaksiPilihanId, setTransaksiPilihanId] = useState('');
    const [asetManualId, setAsetManualId] = useState('');

    const defaultJenis = JENIS_BAST_RESMI[0];
    const form = useForm({
        jenis_bast: defaultJenis.id,
        id_penerimaan: '',
        id_pengajuan: '',
        tanggal_bast: new Date().toISOString().slice(0, 10),
        pihak_pertama: defaultJenis.p1Default.nama,
        pihak_pertama_jabatan: defaultJenis.p1Default.jabatan,
        pihak_pertama_nip: defaultJenis.p1Default.nip,
        pihak_kedua: defaultJenis.p2Default.nama,
        pihak_kedua_jabatan: defaultJenis.p2Default.jabatan,
        pihak_kedua_nip: defaultJenis.p2Default.nip,
        keterangan: '',
        items: [],
    });

    useEffect(() => {
        if (show) {
            const awal = JENIS_BAST_RESMI[0];
            setTransaksiPilihanId('');
            setAsetManualId('');
            form.setData({
                jenis_bast: awal.id,
                id_penerimaan: '',
                id_pengajuan: '',
                tanggal_bast: new Date().toISOString().slice(0, 10),
                pihak_pertama: awal.p1Default.nama,
                pihak_pertama_jabatan: awal.p1Default.jabatan,
                pihak_pertama_nip: awal.p1Default.nip,
                pihak_kedua: awal.p2Default.nama,
                pihak_kedua_jabatan: awal.p2Default.jabatan,
                pihak_kedua_nip: awal.p2Default.nip,
                keterangan: '',
                items: [],
            });
            form.clearErrors();
        }
    }, [show]);

    const handleGantiJenis = (jenisId) => {
        const meta = JENIS_BAST_RESMI.find((j) => j.id === jenisId) || JENIS_BAST_RESMI[0];
        setTransaksiPilihanId('');
        form.setData({
            ...form.data,
            jenis_bast: jenisId,
            id_penerimaan: '',
            id_pengajuan: '',
            pihak_pertama: meta.p1Default.nama,
            pihak_pertama_jabatan: meta.p1Default.jabatan,
            pihak_pertama_nip: meta.p1Default.nip,
            pihak_kedua: meta.p2Default.nama,
            pihak_kedua_jabatan: meta.p2Default.jabatan,
            pihak_kedua_nip: meta.p2Default.nip,
            keterangan: '',
            items: [],
        });
    };

    const handlePilihTransaksi = (idRef) => {
        setTransaksiPilihanId(idRef);
        const daftar = transaksiSiapBast[form.data.jenis_bast] || [];
        const terpilih = daftar.find((t) => `${t.sumber}-${t.id_referensi}` === idRef);
        if (!terpilih) return;

        form.setData({
            ...form.data,
            id_penerimaan: terpilih.id_penerimaan || '',
            id_pengajuan: terpilih.id_pengajuan || '',
            tanggal_bast: terpilih.tanggal || form.data.tanggal_bast,
            pihak_pertama: terpilih.pihak_pertama_default || form.data.pihak_pertama,
            pihak_pertama_jabatan: terpilih.pihak_pertama_jabatan_default || form.data.pihak_pertama_jabatan,
            pihak_pertama_nip: terpilih.pihak_pertama_nip_default || form.data.pihak_pertama_nip,
            pihak_kedua: terpilih.pihak_kedua_default || form.data.pihak_kedua,
            pihak_kedua_jabatan: terpilih.pihak_kedua_jabatan_default || form.data.pihak_kedua_jabatan,
            pihak_kedua_nip: terpilih.pihak_kedua_nip_default || form.data.pihak_kedua_nip,
            keterangan: terpilih.keterangan_default || '',
            items: (terpilih.items || []).map((it) => ({ ...it, foto_kondisi: null })),
        });
    };

    const handleTambahDariAset = () => {
        if (!asetManualId) return;
        const aset = daftarAsetPilihan.find((a) => String(a.id_aset) === String(asetManualId));
        if (!aset) return;
        form.setData('items', [...form.data.items, { ...aset, foto_kondisi: null }]);
        setAsetManualId('');
    };

    const handleTambahItemManual = () => {
        form.setData('items', [...form.data.items, buatItemKosong(form.data.jenis_bast)]);
    };

    const handleUbahItem = (idx, kunci, nilai) => {
        const salinan = [...form.data.items];
        salinan[idx] = { ...salinan[idx], [kunci]: nilai };
        form.setData('items', salinan);
    };

    const handleHapusItem = (idx) => {
        form.setData('items', form.data.items.filter((_, i) => i !== idx));
    };

    const handleSubmit = (e) => {
        e.preventDefault();
        form.post(route('bast.store'), {
            preserveScroll: true,
            forceFormData: true,
            onSuccess: () => onClose(),
        });
    };

    const daftarRef = transaksiSiapBast[form.data.jenis_bast] || [];

    return (
        <Modal show={show} onClose={onClose} maxWidth="4xl">
            <form onSubmit={handleSubmit} className="flex max-h-[90vh] min-h-0 flex-col overflow-hidden">
                <div className="shrink-0 border-b border-line px-5 py-3.5 flex items-center justify-between gap-3">
                    <div className="min-w-0">
                        <Badge nada="info" className="mb-1">Langkah 1: Penyusunan Dokumen Resmi</Badge>
                        <h3 className="text-base font-bold text-ink-900">
                            Susun Berita Acara Serah Terima (BAST) FTI Unand
                        </h3>
                        <p className="text-[11px] text-ink-500">
                            Pilih 1 dari 4 format resmi FTI Universitas Andalas, lengkapi identitas para pihak (Nama, Jabatan, NIP) serta rincian barang.
                        </p>
                    </div>
                    <button type="button" onClick={onClose} className="shrink-0 rounded-md p-1.5 text-ink-400 hover:bg-surface hover:text-ink-700 text-base">
                        ✕
                    </button>
                </div>

                <div className="flex-1 min-h-0 overflow-y-auto px-5 py-4 space-y-5 text-xs">
                    {/* 1. Pilih 4 Template Resmi BAST */}
                    <div>
                        <label className="text-xs font-semibold uppercase tracking-wider text-ink-700 block mb-2">
                            1. Pilih Format Dokumen Resmi BAST *
                        </label>
                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-2">
                            {JENIS_BAST_RESMI.map((j) => (
                                <button
                                    key={j.id}
                                    type="button"
                                    onClick={() => handleGantiJenis(j.id)}
                                    className={`text-left rounded-lg border p-3 transition-all ${
                                        form.data.jenis_bast === j.id
                                            ? 'border-brand-600 bg-brand-50/70 ring-1 ring-brand-500'
                                            : 'border-line bg-surface/40 hover:bg-surface'
                                    }`}
                                >
                                    <p className="text-xs font-bold text-ink-900">{j.label}</p>
                                    <p className="text-[10px] font-semibold text-brand-700 mt-0.5">{j.kop}</p>
                                    <p className="text-[10px] text-ink-500 mt-1 leading-snug">{j.deskripsi}</p>
                                </button>
                            ))}
                        </div>
                    </div>

                    {/* 2. Referensi Transaksi (Opsional jika ingin isi dari aset/manual) */}
                    <div>
                        <Field
                            label="2. Ambil Otomatis dari Transaksi Siap BAST (opsional)"
                            error={form.errors.id_penerimaan || form.errors.id_pengajuan}
                        >
                            <SelectInput
                                value={transaksiPilihanId}
                                onChange={(e) => handlePilihTransaksi(e.target.value)}
                                className="w-full text-xs"
                            >
                                <option value="">-- Pilih Transaksi Referensi atau Tambahkan Barang di Bawah --</option>
                                {daftarRef.map((t) => (
                                    <option key={`${t.sumber}-${t.id_referensi}`} value={`${t.sumber}-${t.id_referensi}`}>
                                        {t.label}
                                    </option>
                                ))}
                            </SelectInput>
                        </Field>
                    </div>

                    {/* 3. Tanggal & Identitas Para Pihak (Nama, Jabatan, NIP) */}
                    <div className="rounded-lg border border-line bg-surface/30 p-4 space-y-4">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <h4 className="font-bold text-ink-800 uppercase tracking-wide text-[11px]">
                                3. Identitas Para Pihak (Blok Tanda Tangan Basah)
                            </h4>
                            <div className="w-48">
                                <TextInput
                                    type="date"
                                    value={form.data.tanggal_bast}
                                    onChange={(e) => form.setData('tanggal_bast', e.target.value)}
                                    className="w-full text-xs"
                                />
                            </div>
                        </div>

                        <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div className="space-y-2 rounded border border-line bg-white p-3">
                                <p className="font-bold text-[11px] text-ink-700 uppercase">Pihak Pertama (Menyerahkan)</p>
                                <Field label="Nama Lengkap *" wajib error={form.errors.pihak_pertama}>
                                    <TextInput
                                        value={form.data.pihak_pertama}
                                        onChange={(e) => form.setData('pihak_pertama', e.target.value)}
                                        placeholder="Nama Pihak Pertama"
                                        className="w-full text-xs"
                                    />
                                </Field>
                                <Field label="Jabatan" error={form.errors.pihak_pertama_jabatan}>
                                    <TextInput
                                        value={form.data.pihak_pertama_jabatan}
                                        onChange={(e) => form.setData('pihak_pertama_jabatan', e.target.value)}
                                        placeholder="Contoh: Wakil Dekan II FTI UNAND"
                                        className="w-full text-xs"
                                    />
                                </Field>
                                <Field label="NIP" error={form.errors.pihak_pertama_nip}>
                                    <TextInput
                                        value={form.data.pihak_pertama_nip}
                                        onChange={(e) => form.setData('pihak_pertama_nip', e.target.value)}
                                        placeholder="NIP Pihak Pertama"
                                        className="w-full text-xs"
                                    />
                                </Field>
                            </div>

                            <div className="space-y-2 rounded border border-line bg-white p-3">
                                <p className="font-bold text-[11px] text-ink-700 uppercase">Pihak Kedua (Menerima)</p>
                                <Field label="Nama Lengkap *" wajib error={form.errors.pihak_kedua}>
                                    <TextInput
                                        value={form.data.pihak_kedua}
                                        onChange={(e) => form.setData('pihak_kedua', e.target.value)}
                                        placeholder="Nama Pihak Kedua / Pemegang Barang"
                                        className="w-full text-xs"
                                    />
                                </Field>
                                <Field label="Jabatan" error={form.errors.pihak_kedua_jabatan}>
                                    <TextInput
                                        value={form.data.pihak_kedua_jabatan}
                                        onChange={(e) => form.setData('pihak_kedua_jabatan', e.target.value)}
                                        placeholder="Contoh: Ketua Departemen Sistem Informasi"
                                        className="w-full text-xs"
                                    />
                                </Field>
                                <Field label="NIP" error={form.errors.pihak_kedua_nip}>
                                    <TextInput
                                        value={form.data.pihak_kedua_nip}
                                        onChange={(e) => form.setData('pihak_kedua_nip', e.target.value)}
                                        placeholder="NIP Pihak Kedua"
                                        className="w-full text-xs"
                                    />
                                </Field>
                            </div>
                        </div>

                        <Field label="Keterangan / Dasar Berita Acara" error={form.errors.keterangan}>
                            <TextInput
                                value={form.data.keterangan}
                                onChange={(e) => form.setData('keterangan', e.target.value)}
                                placeholder="Catatan singkat dasar penyerahan/mutasi/pengembalian..."
                                className="w-full text-xs"
                            />
                        </Field>
                    </div>

                    {/* 4. Rincian Barang */}
                    <div className="space-y-3">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <label className="text-xs font-semibold uppercase tracking-wider text-ink-700">
                                4. Rincian Barang ({form.data.items.length} item) *
                            </label>
                            <div className="flex flex-wrap items-center gap-2">
                                <SelectInput
                                    value={asetManualId}
                                    onChange={(e) => setAsetManualId(e.target.value)}
                                    className="text-xs w-56"
                                >
                                    <option value="">+ Pilih dari Master Aset...</option>
                                    {daftarAsetPilihan.map((a) => (
                                        <option key={a.id_aset} value={a.id_aset}>
                                            {a.kode_aset} — {a.nama_barang}
                                        </option>
                                    ))}
                                </SelectInput>
                                <SecondaryButton type="button" onClick={handleTambahDariAset} disabled={!asetManualId}>
                                    Tambah Aset
                                </SecondaryButton>
                                <SecondaryButton type="button" onClick={handleTambahItemManual}>
                                    + Baris Manual
                                </SecondaryButton>
                            </div>
                        </div>

                        {form.errors.items && <p className="text-xs text-rose-600">{form.errors.items}</p>}

                        {form.data.items.length === 0 ? (
                            <div className="rounded border border-dashed border-line p-4 text-center text-ink-500">
                                Pilih transaksi referensi di atas atau tambahkan barang dari Master Aset / Baris Manual.
                            </div>
                        ) : (
                            <div className="space-y-2.5">
                                {form.data.items.map((it, idx) => (
                                    <div key={idx} className="rounded border border-line bg-white p-3 space-y-2 shadow-xs">
                                        <div className="flex items-center justify-between">
                                            <span className="font-bold text-ink-900">Barang #{idx + 1}</span>
                                            <button
                                                type="button"
                                                onClick={() => handleHapusItem(idx)}
                                                className="text-[11px] font-semibold text-rose-600 hover:underline"
                                            >
                                                Hapus
                                            </button>
                                        </div>

                                        <div className="grid grid-cols-1 sm:grid-cols-4 gap-2">
                                            <TextInput
                                                value={it.nama_barang || ''}
                                                onChange={(e) => handleUbahItem(idx, 'nama_barang', e.target.value)}
                                                placeholder="Nama / Jenis BM UNAND *"
                                                className="sm:col-span-2 text-xs py-1"
                                            />
                                            <TextInput
                                                value={it.kode_aset || ''}
                                                onChange={(e) => handleUbahItem(idx, 'kode_aset', e.target.value)}
                                                placeholder="Kode Barang"
                                                className="text-xs py-1"
                                            />
                                            <TextInput
                                                value={it.nup || ''}
                                                onChange={(e) => handleUbahItem(idx, 'nup', e.target.value)}
                                                placeholder="NUP"
                                                className="text-xs py-1"
                                            />
                                            <TextInput
                                                value={it.merek_tipe || ''}
                                                onChange={(e) => handleUbahItem(idx, 'merek_tipe', e.target.value)}
                                                placeholder="Merek / Type"
                                                className="text-xs py-1"
                                            />
                                            <TextInput
                                                value={it.tahun_pembuatan || ''}
                                                onChange={(e) => handleUbahItem(idx, 'tahun_pembuatan', e.target.value)}
                                                placeholder="Thn Pembuatan"
                                                className="text-xs py-1"
                                            />
                                            <TextInput
                                                value={it.tahun_perolehan || ''}
                                                onChange={(e) => handleUbahItem(idx, 'tahun_perolehan', e.target.value)}
                                                placeholder="Thn Perolehan"
                                                className="text-xs py-1"
                                            />
                                            <TextInput
                                                type="number"
                                                min="0"
                                                value={it.nilai_perolehan ?? ''}
                                                onChange={(e) => handleUbahItem(idx, 'nilai_perolehan', e.target.value)}
                                                placeholder="Nilai Perolehan (Rp)"
                                                className="text-xs py-1"
                                            />
                                            <TextInput
                                                type="date"
                                                value={it.tanggal_perolehan || ''}
                                                onChange={(e) => handleUbahItem(idx, 'tanggal_perolehan', e.target.value)}
                                                className="text-xs py-1"
                                            />
                                            <TextInput
                                                type="number"
                                                min="1"
                                                value={it.jumlah || 1}
                                                onChange={(e) => handleUbahItem(idx, 'jumlah', Number(e.target.value) || 1)}
                                                placeholder="Jumlah"
                                                className="text-xs py-1"
                                            />
                                            <SelectInput
                                                value={it.kondisi || 'baik'}
                                                onChange={(e) => handleUbahItem(idx, 'kondisi', e.target.value)}
                                                className="text-xs py-1"
                                            >
                                                <option value="baik">Baik</option>
                                                <option value="rusak_ringan">Rusak Ringan</option>
                                                <option value="rusak_berat">Rusak Berat</option>
                                            </SelectInput>
                                            <TextInput
                                                value={it.nomor_seri || ''}
                                                onChange={(e) => handleUbahItem(idx, 'nomor_seri', e.target.value)}
                                                placeholder="Nomor Seri (opsional)"
                                                className="text-xs py-1"
                                            />
                                        </div>

                                        {form.data.jenis_bast === 'pengembalian_pusat' && (
                                            <div className="pt-1 border-t border-line/60">
                                                <label className="text-[11px] font-medium text-ink-700 block mb-1">
                                                    Foto Kondisi Fisik Barang (Lampiran I PDF — JPG/PNG maks 5MB):
                                                </label>
                                                <input
                                                    type="file"
                                                    accept=".jpg,.jpeg,.png,.webp"
                                                    onChange={(e) => handleUbahItem(idx, 'foto_kondisi', e.target.files[0] || null)}
                                                    className="w-full text-[11px] text-ink-600 file:mr-2 file:rounded file:border-0 file:bg-brand-50 file:px-2.5 file:py-1 file:text-[11px] file:font-semibold file:text-brand-700"
                                                />
                                            </div>
                                        )}
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>
                </div>

                <div className="shrink-0 flex justify-end gap-3 border-t border-line bg-surface/40 px-5 py-3">
                    <SecondaryButton type="button" onClick={onClose} disabled={form.processing}>
                        Batal
                    </SecondaryButton>
                    <PrimaryButton type="submit" disabled={form.processing || form.data.items.length === 0}>
                        {form.processing ? 'Menyimpan...' : 'Simpan Draf BAST'}
                    </PrimaryButton>
                </div>
            </form>
        </Modal>
    );
}
