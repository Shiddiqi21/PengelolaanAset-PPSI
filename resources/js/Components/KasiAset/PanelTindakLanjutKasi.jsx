import EvaluasiVendorPanel from '@/Components/KasiAset/EvaluasiVendorPanel';
import PanelKebutuhanBarangPerbaikan from '@/Components/KasiAset/PanelKebutuhanBarangPerbaikan';
import PrimaryButton from '@/Components/PrimaryButton';
import TextInput from '@/Components/TextInput';
import Field from '@/Components/ui/Field';
import SelectInput from '@/Components/ui/SelectInput';
import { useForm } from '@inertiajs/react';
import { useEffect } from 'react';

const OPSI_KEPUTUSAN_KASI = [
    {
        value: 'lanjutkan_teknisi',
        label: 'Teruskan Kembali ke Teknisi',
        sub: 'Tindak lanjut pengadaan/arahan selesai, teknisi dapat melanjutkan pekerjaan.',
    },
    {
        value: 'selesai',
        label: 'Tandai Pekerjaan Selesai',
        sub: 'Tutup pekerjaan langsung setelah tindak lanjut Kasi rampung.',
    },
    {
        value: 'tidak_dapat_diperbaiki',
        label: 'Tetapkan Tidak Dapat Diperbaiki',
        sub: 'Khusus perbaikan: aset dicatat rusak berat & direkomendasikan penghapusan (tidak dianggap selesai).',
        hanyaPerbaikan: true,
    },
    {
        value: 'batalkan',
        label: 'Batalkan Pekerjaan',
        sub: 'Hentikan perbaikan/pemeliharaan dengan alasan tercatat.',
    },
];

export default function PanelTindakLanjutKasi({
    item,
    daftarVendor = [],
    riwayatVendor = [],
    onSelesaiAksi,
}) {
    const isPerbaikan = item.tipe === 'perbaikan';
    const formKasi = useForm({
        keputusan: item.jenis_tindak_lanjut === 'tidak_dapat_diperbaiki' ? 'tidak_dapat_diperbaiki' : 'lanjutkan_teknisi',
        catatan_kasi: '',
        hasil_perbaikan: item.hasil_akhir || '',
        biaya_aktual: item.biaya_aktual ? String(item.biaya_aktual) : '',
        kondisi_akhir: item.jenis_tindak_lanjut === 'tidak_dapat_diperbaiki' ? 'rusak_berat' : 'baik',
        uraian: item.hasil_akhir || '',
        biaya: item.biaya_aktual ? String(item.biaya_aktual) : '',
    });

    useEffect(() => {
        formKasi.reset();
        formKasi.clearErrors();
        formKasi.setData({
            keputusan: item.jenis_tindak_lanjut === 'tidak_dapat_diperbaiki' ? 'tidak_dapat_diperbaiki' : 'lanjutkan_teknisi',
            catatan_kasi: '',
            hasil_perbaikan: item.hasil_akhir || '',
            biaya_aktual: item.biaya_aktual ? String(item.biaya_aktual) : '',
            kondisi_akhir: item.jenis_tindak_lanjut === 'tidak_dapat_diperbaiki' ? 'rusak_berat' : 'baik',
            uraian: item.hasil_akhir || '',
            biaya: item.biaya_aktual ? String(item.biaya_aktual) : '',
        });
    }, [item.kunci]);

    const kirimKeputusan = (e) => {
        e.preventDefault();
        if (!item.bisa_ditindaklanjuti) return;

        const endpoint = isPerbaikan
            ? route('kasi-aset.tindak-lanjut.perbaikan', item.id_entitas)
            : route('kasi-aset.tindak-lanjut.pemeliharaan', item.id_entitas);

        formKasi.post(endpoint, {
            preserveScroll: true,
            onSuccess: () => {
                if (onSelesaiAksi) onSelesaiAksi();
            },
        });
    };

    const kebutuhanList = item.kebutuhan_barang ?? [];
    const panelKebutuhan = kebutuhanList.length > 0 ? (
        <PanelKebutuhanBarangPerbaikan
            kebutuhanList={kebutuhanList}
            isKasiAset={true}
            onSelesaiAksi={onSelesaiAksi}
        />
    ) : null;

    if (item.bisa_ditindaklanjuti && item.jenis_tindak_lanjut === 'butuh_vendor') {
        return (
            <div className="space-y-4">
                <EvaluasiVendorPanel
                    item={item}
                    daftarVendor={daftarVendor}
                    riwayatVendor={riwayatVendor}
                    onSelesaiAksi={onSelesaiAksi}
                />
                {panelKebutuhan}
            </div>
        );
    }

    if (item.bisa_ditindaklanjuti) {
        return (
            <div className="space-y-4">
                {panelKebutuhan}
                <form onSubmit={kirimKeputusan} className="rounded-lg border border-brand-200 bg-white p-4 space-y-4">
                <div className="border-b border-line pb-2">
                    <h4 className="text-xs font-bold uppercase tracking-wider text-brand-800">
                        Keputusan Tindak Lanjut Kasi Aset
                    </h4>
                    <p className="text-[11px] text-ink-500 mt-0.5">
                        {item.jenis_tindak_lanjut === 'butuh_pengadaan'
                            ? 'Tinjau kebutuhan pengadaan barang/suku cadang dan tentukan tindak lanjut berikutnya.'
                            : 'Tentukan keputusan akhir atas laporan pemeriksaan teknisi.'}
                    </p>
                </div>

                <Field label="Pilih Keputusan" htmlFor={`keputusan_${item.kunci}`} error={formKasi.errors.keputusan}>
                    <div className="space-y-2">
                        {OPSI_KEPUTUSAN_KASI.filter(
                            (opt) => !(opt.hanyaPerbaikan && !isPerbaikan)
                        ).map((opt) => (
                            <label
                                key={opt.value}
                                className={`flex cursor-pointer items-start gap-2.5 rounded-lg border p-3 transition ${
                                    formKasi.data.keputusan === opt.value
                                        ? 'border-brand-600 bg-brand-50/60'
                                        : 'border-line hover:bg-surface'
                                }`}
                            >
                                <input
                                    type="radio"
                                    name={`keputusan_${item.kunci}`}
                                    value={opt.value}
                                    checked={formKasi.data.keputusan === opt.value}
                                    onChange={(e) => formKasi.setData('keputusan', e.target.value)}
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

                <Field label="Catatan / Arahan Keputusan Kasi Aset (Wajib)" htmlFor={`catatan_kasi_${item.kunci}`} error={formKasi.errors.catatan_kasi}>
                    <textarea
                        id={`catatan_kasi_${item.kunci}`}
                        rows={3}
                        required
                        className="block w-full rounded-lg border-line text-sm text-ink-900 placeholder:text-ink-400 focus:border-brand-600 focus:ring-brand-600"
                        value={formKasi.data.catatan_kasi}
                        onChange={(e) => formKasi.setData('catatan_kasi', e.target.value)}
                        placeholder="Tuliskan arahan tindak lanjut pengadaan, keputusan penghapusan, atau instruksi ke teknisi..."
                    />
                </Field>

                {formKasi.data.keputusan === 'selesai' && isPerbaikan && (
                    <div className="space-y-3 rounded-lg border border-line bg-surface p-3.5">
                        <Field label="Ringkasan Hasil Perbaikan (Opsional)" htmlFor={`hasil_prb_${item.kunci}`} error={formKasi.errors.hasil_perbaikan}>
                            <textarea
                                id={`hasil_prb_${item.kunci}`}
                                rows={2}
                                className="block w-full rounded-lg border-line text-sm text-ink-900"
                                value={formKasi.data.hasil_perbaikan}
                                onChange={(e) => formKasi.setData('hasil_perbaikan', e.target.value)}
                            />
                        </Field>
                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <Field label="Biaya Aktual (Opsional)" htmlFor={`biaya_prb_${item.kunci}`} error={formKasi.errors.biaya_aktual}>
                                <TextInput
                                    id={`biaya_prb_${item.kunci}`}
                                    type="number"
                                    min="0"
                                    className="block w-full"
                                    value={formKasi.data.biaya_aktual}
                                    onChange={(e) => formKasi.setData('biaya_aktual', e.target.value)}
                                />
                            </Field>
                            <Field label="Kondisi Akhir Aset" htmlFor={`kondisi_prb_${item.kunci}`} error={formKasi.errors.kondisi_akhir}>
                                <SelectInput
                                    id={`kondisi_prb_${item.kunci}`}
                                    className="block w-full"
                                    value={formKasi.data.kondisi_akhir}
                                    onChange={(e) => formKasi.setData('kondisi_akhir', e.target.value)}
                                >
                                    <option value="baik">Baik</option>
                                    <option value="kurang_baik">Rusak Ringan</option>
                                    <option value="rusak_berat">Rusak Berat</option>
                                </SelectInput>
                            </Field>
                        </div>
                    </div>
                )}

                {formKasi.data.keputusan === 'selesai' && !isPerbaikan && (
                    <div className="space-y-3 rounded-lg border border-line bg-surface p-3.5">
                        <Field label="Uraian Hasil Pemeliharaan (Opsional)" htmlFor={`uraian_pmh_${item.kunci}`} error={formKasi.errors.uraian}>
                            <textarea
                                id={`uraian_pmh_${item.kunci}`}
                                rows={2}
                                className="block w-full rounded-lg border-line text-sm text-ink-900"
                                value={formKasi.data.uraian}
                                onChange={(e) => formKasi.setData('uraian', e.target.value)}
                            />
                        </Field>
                        <Field label="Biaya Aktual (Opsional)" htmlFor={`biaya_pmh_${item.kunci}`} error={formKasi.errors.biaya}>
                            <TextInput
                                id={`biaya_pmh_${item.kunci}`}
                                type="number"
                                min="0"
                                className="block w-full"
                                value={formKasi.data.biaya}
                                onChange={(e) => formKasi.setData('biaya', e.target.value)}
                            />
                        </Field>
                    </div>
                )}

                <div className="flex justify-end border-t border-line pt-3">
                    <PrimaryButton type="submit" disabled={formKasi.processing}>
                        {formKasi.processing ? 'Menyimpan...' : 'Simpan Keputusan'}
                    </PrimaryButton>
                </div>
            </form>
            </div>
        );
    }

    if (item.evaluasi_vendor || panelKebutuhan) {
        return (
            <div className="space-y-4">
                {panelKebutuhan}
                {item.evaluasi_vendor && (
                    <EvaluasiVendorPanel
                        item={item}
                        daftarVendor={daftarVendor}
                        riwayatVendor={riwayatVendor}
                        onSelesaiAksi={onSelesaiAksi}
                    />
                )}
            </div>
        );
    }

    return null;
}
