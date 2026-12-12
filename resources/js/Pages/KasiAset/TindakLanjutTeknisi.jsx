import EvaluasiVendorPanel from '@/Components/KasiAset/EvaluasiVendorPanel';
import Modal from '@/Components/Modal';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import Badge from '@/Components/ui/Badge';
import Card from '@/Components/ui/Card';
import DataTable from '@/Components/ui/DataTable';
import EmptyState from '@/Components/ui/EmptyState';
import Field from '@/Components/ui/Field';
import PageHeader from '@/Components/ui/PageHeader';
import SearchInput from '@/Components/ui/SearchInput';
import SelectInput from '@/Components/ui/SelectInput';
import StatusText from '@/Components/ui/StatusText';
import TabNav from '@/Components/ui/TabNav';
import TombolLink from '@/Components/ui/TombolLink';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, router, useForm } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';

function formatRupiah(angka) {
    if (!angka || angka === 0) return 'Rp 0';
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: 0,
        maximumFractionDigits: 0,
    }).format(angka);
}

const OPSI_KEPUTUSAN_KASI = [
    {
        value: 'lanjutkan_teknisi',
        label: 'Teruskan Kembali ke Teknisi',
        sub: 'Tindak lanjut pengadaan/arahan selesai, teknisi dapat melanjutkan pekerjaan.',
        nada: 'info',
    },
    {
        value: 'selesai',
        label: 'Tandai Pekerjaan Selesai',
        sub: 'Tutup pekerjaan langsung setelah tindak lanjut Kasi rampung.',
        nada: 'sukses',
    },
    {
        value: 'tidak_dapat_diperbaiki',
        label: 'Tetapkan Tidak Dapat Diperbaiki',
        sub: 'Khusus perbaikan: aset dicatat rusak berat & direkomendasikan penghapusan (tidak dianggap selesai).',
        nada: 'bahaya',
        hanyaPerbaikan: true,
    },
    {
        value: 'batalkan',
        label: 'Batalkan Pekerjaan',
        sub: 'Hentikan perbaikan/pemeliharaan dengan alasan tercatat.',
        nada: 'bahaya',
    },
];

export default function TindakLanjutTeknisi({
    daftarPekerjaan = [],
    daftarVendor = [],
    riwayatVendor = [],
    statistik = { tindak_lanjut: 0, tidak_dapat_diperbaiki: 0, evaluasi_hasil: 0 },
    tabAktif = 'tindak_lanjut',
    filters = {},
}) {
    const [q, setQ] = useState(filters.q || '');
    const [modalBuka, setModalBuka] = useState(false);
    const [targetItem, setTargetItem] = useState(null);
    const isFirstRender = useRef(true);

    const activeTarget = targetItem
        ? daftarPekerjaan.find((d) => d.kunci === targetItem.kunci) ?? targetItem
        : null;

    const formKasi = useForm({
        keputusan: 'lanjutkan_teknisi',
        catatan_kasi: '',
        hasil_perbaikan: '',
        biaya_aktual: '',
        kondisi_akhir: 'baik',
        uraian: '',
        biaya: '',
    });

    const terapkanFilter = (keyword, tab) => {
        router.get(
            route('kasi-aset.tindak-lanjut'),
            {
                q: keyword || undefined,
                tab,
            },
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            }
        );
    };

    useEffect(() => {
        if (isFirstRender.current) {
            isFirstRender.current = false;
            return;
        }

        const timer = setTimeout(() => {
            terapkanFilter(q, tabAktif);
        }, 350);

        return () => clearTimeout(timer);
    }, [q]);

    const bukaModal = (item) => {
        setTargetItem(item);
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
        setModalBuka(true);
    };

    const tutupModal = () => {
        if (!formKasi.processing) {
            setModalBuka(false);
            setTargetItem(null);
        }
    };

    const kirimKeputusan = (e) => {
        e.preventDefault();
        if (!activeTarget || !activeTarget.bisa_ditindaklanjuti) return;

        const endpoint =
            activeTarget.tipe === 'perbaikan'
                ? route('kasi-aset.tindak-lanjut.perbaikan', activeTarget.id_entitas)
                : route('kasi-aset.tindak-lanjut.pemeliharaan', activeTarget.id_entitas);

        formKasi.post(endpoint, {
            preserveScroll: true,
            onSuccess: () => {
                tutupModal();
            },
        });
    };

    const kolom = [
        {
            judul: 'Modul & Referensi',
            render: (b) => (
                <div>
                    <div className="flex items-center gap-1.5">
                        <Badge nada={b.tipe === 'perbaikan' ? 'brand' : 'info'}>
                            {b.tipe === 'perbaikan' ? 'Perbaikan' : 'Pemeliharaan'}
                        </Badge>
                        <span className="font-mono text-xs font-semibold text-ink-800">{b.referensi}</span>
                    </div>
                    <p className="mt-1 text-xs text-ink-600 line-clamp-1">{b.kegiatan}</p>
                </div>
            ),
        },
        {
            judul: 'Aset & Unit',
            render: (b) => (
                <div>
                    <div className="font-semibold text-ink-900">{b.nama_barang}</div>
                    <div className="text-xs text-ink-500 font-mono">
                        {b.kode_aset} · {b.unit_nama}
                    </div>
                </div>
            ),
        },
        {
            judul: 'Teknisi & Temuan',
            render: (b) => (
                <div className="space-y-1">
                    <p className="text-xs font-medium text-ink-900">{b.teknisi_nama}</p>
                    {b.jenis_tindak_lanjut_label && (
                        <Badge nada={b.jenis_tindak_lanjut === 'tidak_dapat_diperbaiki' ? 'bahaya' : 'peringatan'}>
                            {b.jenis_tindak_lanjut_label}
                        </Badge>
                    )}
                </div>
            ),
        },
        {
            judul: 'Alasan / Kebutuhan',
            render: (b) => (
                <div className="max-w-xs space-y-1">
                    <p className="text-xs text-ink-700 line-clamp-2">{b.alasan_tindak_lanjut || b.hasil_pemeriksaan || '-'}</p>
                    {b.bukti_url && (
                        <span className="inline-block text-[11px] font-medium text-brand-700">
                            Ada lampiran bukti
                        </span>
                    )}
                </div>
            ),
        },
        {
            judul: 'Status',
            render: (b) => <StatusText nada={b.status_nada}>{b.status_label}</StatusText>,
        },
        {
            judul: 'Aksi',
            className: 'text-right whitespace-nowrap',
            render: (b) => (
                <button
                    type="button"
                    onClick={() => bukaModal(b)}
                    className={`inline-flex items-center rounded-lg px-3 py-1.5 text-xs font-semibold transition ${
                        b.bisa_ditindaklanjuti || b.evaluasi_vendor?.bisa_evaluasi_hasil
                            ? 'bg-brand-700 text-white hover:bg-brand-800'
                            : 'border border-line bg-white text-ink-700 hover:bg-surface'
                    }`}
                >
                    {b.bisa_ditindaklanjuti
                        ? b.jenis_tindak_lanjut === 'butuh_vendor'
                            ? 'Evaluasi & Pilih Vendor'
                            : 'Tinjau & Putuskan'
                        : b.evaluasi_vendor?.bisa_evaluasi_hasil
                          ? 'Isi Evaluasi Vendor'
                          : 'Lihat Rincian'}
                </button>
            ),
        },
    ];

    return (
        <AuthenticatedLayout>
            <Head title="Tindak Lanjut Hasil Pemeriksaan Teknisi" />

            <PageHeader
                breadcrumb={['FTI', 'Kasi Aset', 'Tindak lanjut teknisi']}
                judul="Tindak lanjut pemeriksaan teknisi"
                deskripsi="Tinjau laporan kebutuhan vendor, pengadaan suku cadang, atau aset tidak dapat diperbaiki yang dikirim oleh Teknisi Internal."
            >
                <TombolLink href={route('kasi-aset.disposisi')} varian="sekunder">
                    Disposisi Pengajuan
                </TombolLink>
            </PageHeader>

            <div className="space-y-4">
                <TabNav
                    tab={[
                        {
                            label: `Butuh Vendor / Pengadaan (${statistik.tindak_lanjut ?? 0})`,
                            href: route('kasi-aset.tindak-lanjut', { tab: 'tindak_lanjut', ...(q ? { q } : {}) }),
                            aktif: tabAktif === 'tindak_lanjut',
                        },
                        {
                            label: `Tidak Dapat Diperbaiki (${statistik.tidak_dapat_diperbaiki ?? 0})`,
                            href: route('kasi-aset.tindak-lanjut', { tab: 'tidak_dapat_diperbaiki', ...(q ? { q } : {}) }),
                            aktif: tabAktif === 'tidak_dapat_diperbaiki',
                        },
                        {
                            label: `Evaluasi Hasil Vendor (${statistik.evaluasi_hasil ?? 0})`,
                            href: route('kasi-aset.tindak-lanjut', { tab: 'evaluasi_hasil', ...(q ? { q } : {}) }),
                            aktif: tabAktif === 'evaluasi_hasil',
                        },
                        {
                            label: 'Riwayat Tindak Lanjut',
                            href: route('kasi-aset.tindak-lanjut', { tab: 'riwayat', ...(q ? { q } : {}) }),
                            aktif: tabAktif === 'riwayat',
                        },
                    ]}
                />

                <div className="w-full sm:max-w-xs">
                    <SearchInput
                        value={q}
                        onChange={(e) => setQ(e.target.value)}
                        placeholder="Cari referensi, aset, teknisi..."
                    />
                </div>

                <Card>
                    <DataTable
                        kolom={kolom}
                        baris={daftarPekerjaan}
                        kunciBaris="kunci"
                        kosong={
                            <EmptyState
                                judul={q ? 'Data tidak ditemukan' : 'Belum ada item yang perlu ditindaklanjuti'}
                                deskripsi={
                                    q
                                        ? 'Tidak ditemukan laporan pemeriksaan teknisi yang cocok dengan kata kunci pencarian.'
                                        : 'Laporan kebutuhan vendor, pengadaan barang, atau aset rusak berat dari teknisi akan tampil di sini.'
                                }
                            />
                        }
                    />
                </Card>
            </div>

            <Modal show={modalBuka} onClose={tutupModal} maxWidth="3xl">
                {activeTarget && (
                    <div className="p-6 max-h-[90vh] overflow-y-auto">
                        <div className="flex items-start justify-between border-b border-line pb-4">
                            <div>
                                <span className="text-xs font-semibold uppercase tracking-wider text-ink-500">
                                    {activeTarget.tipe === 'perbaikan' ? 'Tindak Lanjut Perbaikan Aset' : 'Tindak Lanjut Pemeliharaan Berkala'}
                                </span>
                                <h3 className="text-xl font-bold text-ink-900">{activeTarget.referensi}</h3>
                                <p className="text-xs text-ink-600">
                                    Teknisi Penanggung Jawab: <strong>{activeTarget.teknisi_nama}</strong> · Unit: {activeTarget.unit_nama}
                                </p>
                            </div>
                            <Badge nada={activeTarget.status_nada}>{activeTarget.status_label}</Badge>
                        </div>

                        <div className="my-5 space-y-4 text-xs">
                            <div className="rounded-lg border border-line bg-surface p-4 space-y-2.5">
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <div className="flex items-center gap-2">
                                        <Badge nada="info">{activeTarget.kode_aset}</Badge>
                                        <span className="text-sm font-semibold text-ink-900">{activeTarget.nama_barang}</span>
                                    </div>
                                    <span className="text-ink-500">{activeTarget.merek_tipe}</span>
                                </div>

                                <div className="border-t border-line/60 pt-2">
                                    <span className="font-medium text-ink-500 block">Uraian Awal / Keluhan:</span>
                                    <p className="mt-1 text-ink-800 whitespace-pre-wrap">{activeTarget.kegiatan}</p>
                                </div>

                                {activeTarget.jenis_tindak_lanjut_label && (
                                    <div className="border-t border-line/60 pt-2 flex items-center justify-between">
                                        <span className="font-medium text-ink-500">Kategori Kebutuhan Teknisi:</span>
                                        <Badge nada={activeTarget.jenis_tindak_lanjut === 'tidak_dapat_diperbaiki' ? 'bahaya' : 'peringatan'}>
                                            {activeTarget.jenis_tindak_lanjut_label}
                                        </Badge>
                                    </div>
                                )}

                                {activeTarget.hasil_pemeriksaan && (
                                    <div className="border-t border-line/60 pt-2">
                                        <span className="font-medium text-ink-500 block">Hasil Pemeriksaan Teknisi:</span>
                                        <p className="mt-1 text-ink-900 whitespace-pre-wrap">{activeTarget.hasil_pemeriksaan}</p>
                                    </div>
                                )}

                                {activeTarget.alasan_tindak_lanjut && (
                                    <div className="rounded-md border border-amber-200 bg-amber-50 p-3">
                                        <span className="font-semibold text-amber-900 block">Keterangan Kebutuhan / Alasan Teknisi:</span>
                                        <p className="mt-1 text-amber-800 whitespace-pre-wrap">{activeTarget.alasan_tindak_lanjut}</p>
                                    </div>
                                )}

                                <div className="flex flex-wrap gap-3 pt-1">
                                    {activeTarget.bukti_url && (
                                        <a
                                            href={activeTarget.bukti_url}
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            className="inline-flex items-center gap-1.5 rounded-md border border-brand-200 bg-brand-50 px-3 py-1.5 font-semibold text-brand-700 hover:bg-brand-100"
                                        >
                                            Buka Bukti / Foto Bon Teknisi ↗
                                        </a>
                                    )}
                                    {activeTarget.foto_kerusakan_url && (
                                        <a
                                            href={activeTarget.foto_kerusakan_url}
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            className="inline-flex items-center gap-1.5 rounded-md border border-line bg-white px-3 py-1.5 font-semibold text-ink-700 hover:bg-surface"
                                        >
                                            Foto Kerusakan Awal ↗
                                        </a>
                                    )}
                                </div>
                            </div>

                            {activeTarget.bisa_ditindaklanjuti && activeTarget.jenis_tindak_lanjut === 'butuh_vendor' ? (
                                <EvaluasiVendorPanel
                                    item={activeTarget}
                                    daftarVendor={daftarVendor}
                                    riwayatVendor={riwayatVendor}
                                    onSelesaiAksi={tutupModal}
                                />
                            ) : activeTarget.bisa_ditindaklanjuti ? (
                                <form id="form-kasi-tindak-lanjut" onSubmit={kirimKeputusan} className="space-y-4">
                                    <Field label="Keputusan Tindak Lanjut Kasi Aset" htmlFor="keputusan_kasi" error={formKasi.errors.keputusan}>
                                        <div className="space-y-2">
                                            {OPSI_KEPUTUSAN_KASI.filter(
                                                (opt) => !(opt.hanyaPerbaikan && activeTarget.tipe !== 'perbaikan')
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
                                                        name="keputusan"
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

                                    <Field label="Catatan / Arahan Keputusan Kasi Aset (Wajib)" htmlFor="catatan_kasi" error={formKasi.errors.catatan_kasi}>
                                        <textarea
                                            id="catatan_kasi"
                                            rows={3}
                                            required
                                            className="block w-full rounded-lg border-line text-sm text-ink-900 placeholder:text-ink-400 focus:border-brand-600 focus:ring-brand-600"
                                            value={formKasi.data.catatan_kasi}
                                            onChange={(e) => formKasi.setData('catatan_kasi', e.target.value)}
                                            placeholder="Tuliskan arahan tindak lanjut pengadaan, keputusan penghapusan, atau instruksi ke teknisi..."
                                        />
                                    </Field>

                                    {formKasi.data.keputusan === 'selesai' && activeTarget.tipe === 'perbaikan' && (
                                        <div className="space-y-3 rounded-lg border border-line bg-surface p-3.5">
                                            <Field label="Ringkasan Hasil Perbaikan (Opsional)" htmlFor="hasil_perbaikan_kasi" error={formKasi.errors.hasil_perbaikan}>
                                                <textarea
                                                    id="hasil_perbaikan_kasi"
                                                    rows={2}
                                                    className="block w-full rounded-lg border-line text-sm text-ink-900"
                                                    value={formKasi.data.hasil_perbaikan}
                                                    onChange={(e) => formKasi.setData('hasil_perbaikan', e.target.value)}
                                                />
                                            </Field>
                                            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                                <Field label="Biaya Aktual (Opsional)" htmlFor="biaya_aktual_kasi" error={formKasi.errors.biaya_aktual}>
                                                    <TextInput
                                                        id="biaya_aktual_kasi"
                                                        type="number"
                                                        min="0"
                                                        className="block w-full"
                                                        value={formKasi.data.biaya_aktual}
                                                        onChange={(e) => formKasi.setData('biaya_aktual', e.target.value)}
                                                    />
                                                </Field>
                                                <Field label="Kondisi Akhir Aset" htmlFor="kondisi_akhir_kasi" error={formKasi.errors.kondisi_akhir}>
                                                    <SelectInput
                                                        id="kondisi_akhir_kasi"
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

                                    {formKasi.data.keputusan === 'selesai' && activeTarget.tipe === 'pemeliharaan' && (
                                        <div className="space-y-3 rounded-lg border border-line bg-surface p-3.5">
                                            <Field label="Uraian Hasil Pemeliharaan (Opsional)" htmlFor="uraian_kasi" error={formKasi.errors.uraian}>
                                                <textarea
                                                    id="uraian_kasi"
                                                    rows={2}
                                                    className="block w-full rounded-lg border-line text-sm text-ink-900"
                                                    value={formKasi.data.uraian}
                                                    onChange={(e) => formKasi.setData('uraian', e.target.value)}
                                                />
                                            </Field>
                                            <Field label="Biaya Aktual (Opsional)" htmlFor="biaya_kasi" error={formKasi.errors.biaya}>
                                                <TextInput
                                                    id="biaya_kasi"
                                                    type="number"
                                                    min="0"
                                                    className="block w-full"
                                                    value={formKasi.data.biaya}
                                                    onChange={(e) => formKasi.setData('biaya', e.target.value)}
                                                />
                                            </Field>
                                        </div>
                                    )}
                                </form>
                            ) : (
                                <div className="space-y-4">
                                    {(activeTarget.catatan_kasi || activeTarget.hasil_akhir || activeTarget.biaya_aktual > 0) && (
                                        <div className="rounded-lg border border-line p-4 space-y-2">
                                            {activeTarget.catatan_kasi && (
                                                <div>
                                                    <span className="font-semibold text-ink-900 block">Keputusan / Catatan Kasi Aset:</span>
                                                    <p className="mt-1 text-ink-800 whitespace-pre-wrap">{activeTarget.catatan_kasi}</p>
                                                </div>
                                            )}
                                            {activeTarget.hasil_akhir && (
                                                <div>
                                                    <span className="font-semibold text-ink-900 block">Hasil Akhir Pekerjaan:</span>
                                                    <p className="mt-1 text-ink-800 whitespace-pre-wrap">{activeTarget.hasil_akhir}</p>
                                                </div>
                                            )}
                                            {activeTarget.biaya_aktual > 0 && (
                                                <div className="flex justify-between pt-2 border-t border-line">
                                                    <span className="font-semibold text-ink-900">Biaya Aktual:</span>
                                                    <span className="font-bold text-brand-700">{formatRupiah(activeTarget.biaya_aktual)}</span>
                                                </div>
                                            )}
                                        </div>
                                    )}

                                    {activeTarget.evaluasi_vendor && (
                                        <EvaluasiVendorPanel
                                            item={activeTarget}
                                            daftarVendor={daftarVendor}
                                            riwayatVendor={riwayatVendor}
                                            onSelesaiAksi={tutupModal}
                                        />
                                    )}
                                </div>
                            )}
                        </div>

                        <div className="flex items-center justify-end gap-3 border-t border-line pt-4">
                            {activeTarget.bisa_ditindaklanjuti && activeTarget.jenis_tindak_lanjut !== 'butuh_vendor' ? (
                                <>
                                    <SecondaryButton onClick={tutupModal} disabled={formKasi.processing}>
                                        Batal
                                    </SecondaryButton>
                                    <PrimaryButton type="submit" form="form-kasi-tindak-lanjut" disabled={formKasi.processing}>
                                        {formKasi.processing ? 'Menyimpan...' : 'Simpan Keputusan'}
                                    </PrimaryButton>
                                </>
                            ) : (
                                <SecondaryButton onClick={tutupModal}>Tutup</SecondaryButton>
                            )}
                        </div>
                    </div>
                )}
            </Modal>
        </AuthenticatedLayout>
    );
}
