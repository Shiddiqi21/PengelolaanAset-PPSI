import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import Alert from '@/Components/ui/Alert';
import Badge from '@/Components/ui/Badge';
import Card, { IsiKartu } from '@/Components/ui/Card';
import Field from '@/Components/ui/Field';
import SelectInput from '@/Components/ui/SelectInput';
import { useForm } from '@inertiajs/react';

export const OPSI_METODE_PEROLEHAN = [
    { id: 'kontrak', label: 'Kontrak (> Rp50 Juta)', desc: 'Pengadaan kontrak resmi' },
    { id: 'e_katalog', label: 'e-Katalog', desc: 'Pembelian lewat e-Katalog LKPP' },
    { id: 'kuitansi', label: 'Kuitansi / Beli Langsung (< Rp50 Juta)', desc: 'Pembelian langsung dengan kuitansi' },
    { id: 'hibah', label: 'Hibah', desc: 'Langsung tanpa pengajuan & vendor opsional' },
];

export function labelMetodePerolehan(metode) {
    return OPSI_METODE_PEROLEHAN.find((o) => o.id === metode)?.label || 'Kuitansi / Beli Langsung (< Rp50 Juta)';
}

function buatItemHibahKosong(idKategoriDefault = '') {
    return {
        id_item_pengadaan: '',
        id_kategori: idKategoriDefault,
        nama_barang: '',
        harga_satuan: '',
        jumlah_diterima: 1,
        spesifikasi_diterima: '',
        hasil_verifikasi: 'sesuai',
        catatan_kekurangan: '',
    };
}

export default function FormPenerimaanBarang({
    daftarPengajuan = [],
    daftarVendor = [],
    daftarKategori = [],
    daftarRuangan = [],
    daftarPengguna = [],
}) {
    const idKategoriAwal = daftarKategori[0]?.id_kategori ? String(daftarKategori[0].id_kategori) : '';

    const form = useForm({
        metode_perolehan: 'kuitansi',
        id_pengajuan: '',
        id_vendor: '',
        asal_hibah: '',
        tanggal_terima: new Date().toISOString().slice(0, 10),
        nomor_nota: '',
        catatan: '',
        dokumen_bukti: null,
        registrasi_aset: true,
        id_ruangan: '',
        id_pengguna_pj: '',
        items: [],
    });

    const isHibah = form.data.metode_perolehan === 'hibah';
    const modeItemManualHibah = isHibah && !form.data.id_pengajuan;

    const handleGantiMetode = (metodeBaru) => {
        if (metodeBaru === 'hibah') {
            form.setData({
                ...form.data,
                metode_perolehan: 'hibah',
                items: form.data.id_pengajuan ? form.data.items : [buatItemHibahKosong(idKategoriAwal)],
            });
            return;
        }

        form.setData({
            ...form.data,
            metode_perolehan: metodeBaru,
            asal_hibah: '',
            items: form.data.id_pengajuan ? form.data.items : [],
        });
    };

    const handlePilihPengajuan = (idPengajuan) => {
        const terpilih = daftarPengajuan.find((p) => String(p.id_pengajuan) === String(idPengajuan));
        if (!terpilih) {
            form.setData({
                ...form.data,
                id_pengajuan: '',
                items: isHibah ? [buatItemHibahKosong(idKategoriAwal)] : [],
            });
            return;
        }

        const itemBaru = (terpilih.item_pengadaan || [])
            .filter((it) => (it.sisa_jumlah ?? it.jumlah) > 0)
            .map((it) => ({
                id_item_pengadaan: it.id_item_pengadaan,
                id_kategori: it.id_kategori,
                nama_barang: it.nama_barang,
                sisa_jumlah: it.sisa_jumlah ?? it.jumlah,
                jumlah_diterima: it.sisa_jumlah ?? it.jumlah,
                spesifikasi_diterima: it.spesifikasi || '',
                hasil_verifikasi: 'sesuai',
                catatan_kekurangan: '',
            }));

        form.setData({
            ...form.data,
            id_pengajuan: String(terpilih.id_pengajuan),
            id_ruangan: terpilih.id_ruangan_default ? String(terpilih.id_ruangan_default) : form.data.id_ruangan,
            id_pengguna_pj: terpilih.id_pengguna_pj_default ? String(terpilih.id_pengguna_pj_default) : form.data.id_pengguna_pj,
            items: itemBaru,
        });
    };

    const handleUbahItem = (idx, kunci, nilai) => {
        const salinan = [...form.data.items];
        salinan[idx] = { ...salinan[idx], [kunci]: nilai };
        form.setData('items', salinan);
    };

    const handleTambahItemHibah = () => {
        form.setData('items', [...form.data.items, buatItemHibahKosong(idKategoriAwal)]);
    };

    const handleHapusItem = (idx) => {
        form.setData('items', form.data.items.filter((_, i) => i !== idx));
    };

    const handleSubmit = (e) => {
        e.preventDefault();
        form.post(route('penerimaan.store'), {
            preserveScroll: true,
            forceFormData: true,
            onSuccess: () => {
                form.setData({
                    metode_perolehan: 'kuitansi',
                    id_pengajuan: '',
                    id_vendor: '',
                    asal_hibah: '',
                    tanggal_terima: new Date().toISOString().slice(0, 10),
                    nomor_nota: '',
                    catatan: '',
                    dokumen_bukti: null,
                    registrasi_aset: true,
                    id_ruangan: '',
                    id_pengguna_pj: '',
                    items: [],
                });
            },
        });
    };

    return (
        <Card
            judul="Input penerimaan barang & registrasi aset"
            deskripsi="Pilih metode perolehan (pembelian maupun hibah langsung tanpa pengajuan), lengkapi identitas nota/surat, dan daftarkan unit aset baru."
        >
            <IsiKartu>
                <form onSubmit={handleSubmit} className="space-y-5 text-xs">
                    {/* 1. Metode Perolehan (Wajib) */}
                    <div>
                        <label className="text-xs font-semibold uppercase tracking-wider text-ink-700 block mb-2">
                            1. Metode Perolehan Barang *
                        </label>
                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-2">
                            {OPSI_METODE_PEROLEHAN.map((opsi) => (
                                <button
                                    key={opsi.id}
                                    type="button"
                                    onClick={() => handleGantiMetode(opsi.id)}
                                    className={`text-left rounded-lg border p-3 transition-all ${
                                        form.data.metode_perolehan === opsi.id
                                            ? 'border-brand-600 bg-brand-50/70 ring-1 ring-brand-500'
                                            : 'border-line bg-surface/40 hover:bg-surface'
                                    }`}
                                >
                                    <p className="font-bold text-ink-900">{opsi.label}</p>
                                    <p className="text-[10px] text-ink-500 mt-1 leading-snug">{opsi.desc}</p>
                                </button>
                            ))}
                        </div>
                        {form.errors.metode_perolehan && (
                            <p className="mt-1 text-xs text-rose-600">{form.errors.metode_perolehan}</p>
                        )}
                    </div>

                    {isHibah && (
                        <Alert nada="sukses">
                            <strong>Mode Jalur Hibah Aktif:</strong> Anda dapat memilih <strong>Pengajuan Pengadaan Siap Terima</strong> secara <strong>opsional</strong> (jika hibah memenuhi usulan yang ada agar statusnya otomatis selesai), atau membiarkannya kosong untuk menginput barang hibah secara manual. Kolom Vendor bersifat opsional; isi <strong>Asal / Pemberi Hibah</strong>.
                        </Alert>
                    )}

                    {/* 2. Referensi Pengajuan (Wajib untuk pembelian, Opsional untuk Hibah), Asal Hibah, & Vendor */}
                    <div className={`grid grid-cols-1 gap-4 ${isHibah ? 'md:grid-cols-3' : 'md:grid-cols-2'}`}>
                        <Field
                            label={isHibah ? 'Pengajuan Pengadaan Siap Terima (Opsional)' : 'Pengajuan Pengadaan Siap Terima *'}
                            wajib={!isHibah}
                            error={form.errors.id_pengajuan}
                        >
                            <SelectInput
                                value={form.data.id_pengajuan}
                                onChange={(e) => handlePilihPengajuan(e.target.value)}
                                className="w-full text-xs"
                            >
                                <option value="">
                                    {isHibah ? '-- Tanpa Pengajuan (Input Manual Barang Hibah) --' : '-- Pilih Pengajuan Pengadaan --'}
                                </option>
                                {daftarPengajuan.map((p) => (
                                    <option key={p.id_pengajuan} value={p.id_pengajuan}>
                                        {p.nomor_pengajuan} — {p.perihal} (sisa {p.total_sisa} unit)
                                    </option>
                                ))}
                            </SelectInput>
                        </Field>

                        {isHibah && (
                            <Field label="Asal / Pemberi Hibah *" wajib error={form.errors.asal_hibah}>
                                <TextInput
                                    value={form.data.asal_hibah}
                                    onChange={(e) => form.setData('asal_hibah', e.target.value)}
                                    placeholder="Contoh: Kementerian Kominfo / Alumni FTI UNAND"
                                    className="w-full text-xs"
                                />
                            </Field>
                        )}

                        <Field
                            label={isHibah ? 'Vendor / Mitra Pengirim (opsional)' : 'Vendor Pemasok *'}
                            wajib={!isHibah}
                            error={form.errors.id_vendor}
                        >
                            <SelectInput
                                value={form.data.id_vendor}
                                onChange={(e) => form.setData('id_vendor', e.target.value)}
                                className="w-full text-xs"
                            >
                                <option value="">{isHibah ? '-- Tidak perlu / Opsional --' : '-- Pilih Vendor Pemasok --'}</option>
                                {daftarVendor.map((v) => (
                                    <option key={v.id_vendor} value={v.id_vendor}>
                                        {v.nama_vendor}
                                    </option>
                                ))}
                            </SelectInput>
                        </Field>
                    </div>

                    {/* 3. Detail Nota, Tanggal, Bukti Dokumen */}
                    <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <Field
                            label={isHibah ? 'Nomor Surat / BAST Hibah *' : 'Nomor Nota / Faktur / Surat Jalan *'}
                            wajib
                            error={form.errors.nomor_nota}
                        >
                            <TextInput
                                value={form.data.nomor_nota}
                                onChange={(e) => form.setData('nomor_nota', e.target.value)}
                                placeholder={isHibah ? 'Contoh: HIBAH-2026-001' : 'Contoh: SJ-2026-001'}
                                className="w-full text-xs"
                            />
                        </Field>

                        <Field label="Tanggal Terima Barang *" wajib error={form.errors.tanggal_terima}>
                            <TextInput
                                type="date"
                                value={form.data.tanggal_terima}
                                onChange={(e) => form.setData('tanggal_terima', e.target.value)}
                                className="w-full text-xs"
                            />
                        </Field>

                        <Field
                            label={isHibah ? 'Unggah Surat Hibah (opsional, PDF/Gambar)' : 'Unggah Nota / Faktur (opsional, PDF/Gambar)'}
                            error={form.errors.dokumen_bukti}
                        >
                            <input
                                type="file"
                                accept=".pdf,.jpg,.jpeg,.png"
                                onChange={(e) => form.setData('dokumen_bukti', e.target.files[0] || null)}
                                className="w-full text-xs text-ink-600 file:mr-2 file:rounded file:border-0 file:bg-brand-50 file:px-2.5 file:py-1 file:text-xs file:font-semibold file:text-brand-700"
                            />
                        </Field>
                    </div>

                    {/* 4. Penempatan Awal & Catatan */}
                    <div className="grid grid-cols-1 md:grid-cols-3 gap-4 rounded-lg border border-line bg-surface/30 p-3">
                        <Field label="Ruangan Penempatan Awal (opsional)" error={form.errors.id_ruangan}>
                            <SelectInput
                                value={form.data.id_ruangan}
                                onChange={(e) => form.setData('id_ruangan', e.target.value)}
                                className="w-full text-xs"
                            >
                                <option value="">-- Pilih Ruangan --</option>
                                {daftarRuangan.map((r) => (
                                    <option key={r.id_ruangan} value={r.id_ruangan}>
                                        {r.gedung?.nama_gedung ? `${r.gedung.nama_gedung} - ` : ''}{r.nomor_ruangan} ({r.nama_ruangan})
                                    </option>
                                ))}
                            </SelectInput>
                        </Field>

                        <Field label="Penanggung Jawab Aset (opsional)" error={form.errors.id_pengguna_pj}>
                            <SelectInput
                                value={form.data.id_pengguna_pj}
                                onChange={(e) => form.setData('id_pengguna_pj', e.target.value)}
                                className="w-full text-xs"
                            >
                                <option value="">-- Pilih Penanggung Jawab --</option>
                                {daftarPengguna.map((u) => (
                                    <option key={u.id_pengguna} value={u.id_pengguna}>
                                        {u.nama_lengkap} {u.nip ? `(${u.nip})` : ''}
                                    </option>
                                ))}
                            </SelectInput>
                        </Field>

                        <Field label="Catatan Tambahan" error={form.errors.catatan}>
                            <TextInput
                                value={form.data.catatan}
                                onChange={(e) => form.setData('catatan', e.target.value)}
                                placeholder="Keterangan kondisi kedatangan / hibah..."
                                className="w-full text-xs"
                            />
                        </Field>
                    </div>

                    {/* 5. Rincian Barang */}
                    <div className="space-y-2.5">
                        <div className="flex items-center justify-between">
                            <p className="font-bold text-ink-800 uppercase tracking-wider text-[11px]">
                                2. Rincian Barang Diterima ({form.data.items.length} item) *
                            </p>
                            {modeItemManualHibah && (
                                <SecondaryButton type="button" onClick={handleTambahItemHibah}>
                                    + Tambah Barang Hibah
                                </SecondaryButton>
                            )}
                        </div>

                        {form.errors.items && <p className="text-xs text-rose-600">{form.errors.items}</p>}

                        {form.data.items.length === 0 ? (
                            <div className="rounded border border-dashed border-line p-4 text-center text-ink-500">
                                {modeItemManualHibah
                                    ? 'Klik "+ Tambah Barang Hibah" untuk mencatat unit barang hibah.'
                                    : 'Pilih pengajuan pengadaan di atas untuk memuat daftar barang yang akan diverifikasi.'}
                            </div>
                        ) : (
                            <div className="space-y-2">
                                {form.data.items.map((it, idx) => (
                                    <div key={idx} className="rounded border border-line bg-white p-3 space-y-2">
                                        <div className="flex items-center justify-between">
                                            <span className="font-bold text-ink-900">
                                                #{idx + 1}. {it.nama_barang || 'Barang Baru'}
                                            </span>
                                            {modeItemManualHibah ? (
                                                form.data.items.length > 1 && (
                                                    <button
                                                        type="button"
                                                        onClick={() => handleHapusItem(idx)}
                                                        className="text-[11px] font-semibold text-rose-600 hover:underline"
                                                    >
                                                        Hapus
                                                    </button>
                                                )
                                            ) : (
                                                <Badge nada="info">Sisa kebutuhan: {it.sisa_jumlah} unit</Badge>
                                            )}
                                        </div>

                                        {modeItemManualHibah ? (
                                            <div className="grid grid-cols-1 sm:grid-cols-4 gap-2">
                                                <SelectInput
                                                    value={it.id_kategori || ''}
                                                    onChange={(e) => handleUbahItem(idx, 'id_kategori', e.target.value)}
                                                    className="text-xs py-1"
                                                >
                                                    <option value="">-- Kategori Aset * --</option>
                                                    {daftarKategori.map((k) => (
                                                        <option key={k.id_kategori} value={k.id_kategori}>
                                                            {k.nama_kategori}
                                                        </option>
                                                    ))}
                                                </SelectInput>
                                                <TextInput
                                                    value={it.nama_barang || ''}
                                                    onChange={(e) => handleUbahItem(idx, 'nama_barang', e.target.value)}
                                                    placeholder="Nama Barang Hibah *"
                                                    className="sm:col-span-2 text-xs py-1"
                                                />
                                                <TextInput
                                                    type="number"
                                                    min="1"
                                                    value={it.jumlah_diterima}
                                                    onChange={(e) => handleUbahItem(idx, 'jumlah_diterima', Number(e.target.value) || 1)}
                                                    placeholder="Jumlah *"
                                                    className="text-xs py-1"
                                                />
                                                <TextInput
                                                    type="number"
                                                    min="0"
                                                    value={it.harga_satuan ?? ''}
                                                    onChange={(e) => handleUbahItem(idx, 'harga_satuan', e.target.value)}
                                                    placeholder="Nilai Taksiran/Satuan (Rp)"
                                                    className="text-xs py-1"
                                                />
                                                <TextInput
                                                    value={it.spesifikasi_diterima || ''}
                                                    onChange={(e) => handleUbahItem(idx, 'spesifikasi_diterima', e.target.value)}
                                                    placeholder="Spesifikasi / Merek / Kondisi"
                                                    className="sm:col-span-3 text-xs py-1"
                                                />
                                            </div>
                                        ) : (
                                            <div className="grid grid-cols-1 sm:grid-cols-4 gap-2">
                                                <TextInput
                                                    type="number"
                                                    min="0"
                                                    value={it.jumlah_diterima}
                                                    onChange={(e) => handleUbahItem(idx, 'jumlah_diterima', Number(e.target.value) || 0)}
                                                    placeholder="Jumlah Diterima"
                                                    className="text-xs py-1"
                                                />
                                                <SelectInput
                                                    value={it.hasil_verifikasi}
                                                    onChange={(e) => handleUbahItem(idx, 'hasil_verifikasi', e.target.value)}
                                                    className="text-xs py-1"
                                                >
                                                    <option value="sesuai">Sesuai Spesifikasi</option>
                                                    <option value="kurang">Jumlah Kurang</option>
                                                    <option value="tidak_sesuai">Tidak Sesuai</option>
                                                </SelectInput>
                                                <TextInput
                                                    value={it.spesifikasi_diterima || ''}
                                                    onChange={(e) => handleUbahItem(idx, 'spesifikasi_diterima', e.target.value)}
                                                    placeholder="Spesifikasi diterima"
                                                    className="text-xs py-1"
                                                />
                                                <TextInput
                                                    value={it.catatan_kekurangan || ''}
                                                    onChange={(e) => handleUbahItem(idx, 'catatan_kekurangan', e.target.value)}
                                                    placeholder="Catatan kekurangan (jika ada)"
                                                    className="text-xs py-1"
                                                />
                                            </div>
                                        )}
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>

                    <div className="flex flex-wrap items-center justify-between gap-3 border-t border-line pt-4">
                        <label className="inline-flex items-center gap-2 text-xs text-ink-700">
                            <input
                                type="checkbox"
                                checked={form.data.registrasi_aset}
                                onChange={(e) => form.setData('registrasi_aset', e.target.checked)}
                                className="rounded border-line text-brand-600"
                            />
                            Daftarkan otomatis sebagai unit aset baru di Master Aset (generate kode FTI)
                        </label>

                        <PrimaryButton type="submit" disabled={form.processing || form.data.items.length === 0}>
                            {form.processing ? 'Menyimpan...' : isHibah ? 'Simpan Penerimaan Hibah' : 'Simpan Verifikasi Penerimaan'}
                        </PrimaryButton>
                    </div>
                </form>
            </IsiKartu>
        </Card>
    );
}
