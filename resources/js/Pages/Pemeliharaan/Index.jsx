import PanelKebutuhanBarangPerbaikan from '@/Components/KasiAset/PanelKebutuhanBarangPerbaikan';
import PanelTindakLanjutKasi from '@/Components/KasiAset/PanelTindakLanjutKasi';
import Modal from '@/Components/Modal';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import Badge from '@/Components/ui/Badge';
import Card from '@/Components/ui/Card';
import ConfirmDialog from '@/Components/ui/ConfirmDialog';
import DataTable from '@/Components/ui/DataTable';
import EmptyState from '@/Components/ui/EmptyState';
import Field from '@/Components/ui/Field';
import PageHeader from '@/Components/ui/PageHeader';
import Pagination from '@/Components/ui/Pagination';
import SearchInput from '@/Components/ui/SearchInput';
import SelectInput from '@/Components/ui/SelectInput';
import StatusText from '@/Components/ui/StatusText';
import TabNav from '@/Components/ui/TabNav';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, router, useForm, usePage } from '@inertiajs/react';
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

function ambilTanggalHariIni() {
    const d = new Date();
    const tahun = d.getFullYear();
    const bulan = String(d.getMonth() + 1).padStart(2, '0');
    const hari = String(d.getDate()).padStart(2, '0');

    return `${tahun}-${bulan}-${hari}`;
}

export default function Index({
    daftarPemeliharaan,
    daftarAset = [],
    daftarTeknisi = [],
    daftarVendor = [],
    riwayatVendor = [],
    jumlahMenungguKasi = 0,
    tabAktif,
    tanggalHariIni = '',
    filters,
}) {
    const { auth } = usePage().props;
    const isKasiAset =
        auth?.user?.peran === 'Kasi Aset' ||
        (Array.isArray(auth?.user?.semua_peran) && auth.user.semua_peran.includes('Kasi Aset'));
    const batasTanggalMin = tanggalHariIni || ambilTanggalHariIni();
    const [q, setQ] = useState(filters.q || '');
    const [modalTambahBuka, setModalTambahBuka] = useState(false);
    const [modalUpdateBuka, setModalUpdateBuka] = useState(false);
    const [targetItem, setTargetItem] = useState(null);
    const [targetHapus, setTargetHapus] = useState(null);
    const [sedangMenghapus, setSedangMenghapus] = useState(false);
    const isFirstRender = useRef(true);

    const activeTarget = targetItem
        ? daftarPemeliharaan.data.find((d) => d.id_pemeliharaan === targetItem.id_pemeliharaan) ?? targetItem
        : null;

    // Form tambah jadwal
    const formTambah = useForm({
        id_aset: daftarAset[0]?.id_aset ? String(daftarAset[0].id_aset) : '',
        jenis_pemeliharaan: '',
        tanggal_jadwal: '',
        id_pelaksana: daftarTeknisi[0]?.id_pengguna ? String(daftarTeknisi[0].id_pengguna) : '',
        uraian: '',
        biaya: '',
    });

    // Form edit jadwal pemeliharaan
    const formUpdate = useForm({
        id_aset: '',
        jenis_pemeliharaan: '',
        tanggal_jadwal: '',
        id_pelaksana: '',
        uraian: '',
        biaya: '',
    });

    const terapkanFilter = (keyword, tab) => {
        router.get(
            route('pemeliharaan.index'),
            {
                q: keyword || undefined,
                tab: tab,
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

    const bukaModalUpdate = (item) => {
        setTargetItem(item);
        formUpdate.reset();
        formUpdate.clearErrors();
        formUpdate.setData({
            id_aset: item.id_aset ? String(item.id_aset) : '',
            jenis_pemeliharaan: item.jenis_pemeliharaan || '',
            tanggal_jadwal: item.tanggal_jadwal_raw || '',
            id_pelaksana: item.id_pelaksana ? String(item.id_pelaksana) : (daftarTeknisi[0]?.id_pengguna ? String(daftarTeknisi[0].id_pengguna) : ''),
            uraian: item.uraian && item.uraian !== '-' ? item.uraian : '',
            biaya: item.biaya ? String(item.biaya) : '',
        });
        setModalUpdateBuka(true);
    };

    const kirimTambah = (e) => {
        e.preventDefault();
        formTambah.post(route('pemeliharaan.store'), {
            preserveScroll: true,
            onSuccess: () => {
                setModalTambahBuka(false);
                formTambah.reset();
            },
        });
    };

    const kirimUpdate = (e) => {
        e.preventDefault();
        if (!targetItem) return;

        formUpdate.put(route('pemeliharaan.update', targetItem.id_pemeliharaan), {
            preserveScroll: true,
            onSuccess: () => {
                setModalUpdateBuka(false);
                setTargetItem(null);
            },
        });
    };

    const eksekusiHapus = () => {
        if (!targetHapus) return;
        router.delete(route('pemeliharaan.destroy', targetHapus.id_pemeliharaan), {
            preserveScroll: true,
            onStart: () => setSedangMenghapus(true),
            onFinish: () => {
                setSedangMenghapus(false);
                setTargetHapus(null);
            },
        });
    };

    const kolom = [
        {
            kunci: 'tanggal_jadwal',
            judul: 'Tanggal Jadwal',
            className: 'font-semibold text-ink-900 whitespace-nowrap',
        },
        {
            judul: 'Aset',
            render: (b) => (
                <div>
                    <div className="font-semibold text-ink-900">{b.nama_barang}</div>
                    <div className="text-xs text-ink-500 font-mono">
                        {b.kode_aset}{b.merek_tipe && b.merek_tipe !== '-' ? ` • ${b.merek_tipe}` : ''}
                    </div>
                </div>
            ),
        },
        {
            judul: 'Jenis Pemeliharaan',
            render: (b) => (
                <div className="space-y-1">
                    <div className="font-medium text-ink-800">{b.jenis_pemeliharaan}</div>
                    {b.jenis_tindak_lanjut_label && (
                        <Badge nada="peringatan">{b.jenis_tindak_lanjut_label}</Badge>
                    )}
                </div>
            ),
        },
        {
            judul: 'Pelaksana',
            render: (b) => (
                <span className={`text-xs ${b.pelaksana === '-' ? 'italic text-ink-400' : 'font-medium text-ink-900'}`}>
                    {b.pelaksana}
                </span>
            ),
        },
        {
            judul: 'Status',
            render: (b) => <StatusText nada={b.status_nada}>{b.status_label}</StatusText>,
        },
        {
            judul: 'Aksi',
            className: 'text-right whitespace-nowrap',
            render: (b) => {
                const perluAksiKasi = isKasiAset && (b.bisa_tindak_lanjut_kasi || b.evaluasi_vendor?.bisa_evaluasi_hasil);

                return (
                    <div className="inline-flex items-center justify-end gap-1.5">
                        <button
                            type="button"
                            onClick={() => bukaModalUpdate(b)}
                            className={`inline-flex items-center rounded-lg px-3 py-1.5 text-xs font-semibold transition ${
                                perluAksiKasi
                                    ? 'bg-brand-700 text-white hover:bg-brand-800'
                                    : 'border border-line bg-white text-ink-700 hover:bg-surface'
                            }`}
                        >
                            {isKasiAset && b.bisa_tindak_lanjut_kasi
                                ? b.jenis_tindak_lanjut === 'butuh_vendor'
                                    ? 'Evaluasi & pilih vendor'
                                    : 'Proses tindak lanjut'
                                : isKasiAset && b.evaluasi_vendor?.bisa_evaluasi_hasil
                                  ? 'Isi evaluasi vendor'
                                  : ['selesai', 'dibatalkan', 'menunggu_tindak_lanjut_kasi', 'menunggu_keputusan_kasi'].includes(b.status)
                                    ? 'Lihat Detail'
                                    : 'Edit'}
                        </button>
                        {['ditugaskan', 'terjadwal', 'dibatalkan'].includes(b.status) && (
                            <button
                                type="button"
                                onClick={() => setTargetHapus(b)}
                                className="inline-flex items-center rounded-lg border border-rose-200 bg-rose-50 px-3 py-1.5 text-xs font-semibold text-rose-700 transition hover:bg-rose-100"
                            >
                                Hapus
                            </button>
                        )}
                    </div>
                );
            },
        },
    ];

    return (
        <AuthenticatedLayout>
            <Head title="Jadwal & Riwayat Pemeliharaan" />

            <PageHeader
                breadcrumb={['FTI', 'Pemeliharaan']}
                judul="Jadwal & riwayat pemeliharaan"
                deskripsi="Jadwalkan pemeliharaan berkala untuk menjaga keandalan aset fakultas dan catat riwayat pelaksanaannya."
            >
                <PrimaryButton onClick={() => setModalTambahBuka(true)}>
                    + Tambah jadwal pemeliharaan
                </PrimaryButton>
            </PageHeader>

            <div className="space-y-4">
                {/* Tab Navigasi */}
                <TabNav
                    tab={[
                        {
                            label: 'Ditugaskan',
                            href: route('pemeliharaan.index', { tab: 'terjadwal', ...(q ? { q } : {}) }),
                            aktif: tabAktif === 'terjadwal',
                        },
                        {
                            label: 'Dalam proses',
                            href: route('pemeliharaan.index', { tab: 'dalam_proses', ...(q ? { q } : {}) }),
                            aktif: tabAktif === 'dalam_proses',
                        },
                        {
                            label: jumlahMenungguKasi > 0 ? `Perlu tindak lanjut (${jumlahMenungguKasi})` : 'Perlu tindak lanjut',
                            href: route('pemeliharaan.index', { tab: 'tindak_lanjut', ...(q ? { q } : {}) }),
                            aktif: tabAktif === 'tindak_lanjut',
                        },
                        {
                            label: 'Selesai / ditutup',
                            href: route('pemeliharaan.index', { tab: 'selesai', ...(q ? { q } : {}) }),
                            aktif: tabAktif === 'selesai',
                        },
                        {
                            label: 'Semua jadwal',
                            href: route('pemeliharaan.index', { tab: 'semua', ...(q ? { q } : {}) }),
                            aktif: tabAktif === 'semua',
                        },
                    ]}
                />

                {/* Pencarian */}
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div className="w-full sm:max-w-xs">
                        <SearchInput
                            value={q}
                            onChange={(e) => setQ(e.target.value)}
                            placeholder="Cari aset, jenis, pelaksana..."
                        />
                    </div>
                </div>

                {/* Tabel Pemeliharaan */}
                <Card>
                    <DataTable
                        kolom={kolom}
                        baris={daftarPemeliharaan.data}
                        kunciBaris="id_pemeliharaan"
                        kosong={
                            <EmptyState
                                judul={q ? 'Data tidak ditemukan' : 'Belum ada agenda pemeliharaan'}
                                deskripsi={
                                    q
                                        ? 'Tidak ditemukan jadwal pemeliharaan yang cocok dengan pencarian Anda.'
                                        : 'Klik tombol di atas untuk membuat jadwal pemeliharaan berkala aset.'
                                }
                            />
                        }
                    />
                    <Pagination
                        links={daftarPemeliharaan.links}
                        from={daftarPemeliharaan.from}
                        to={daftarPemeliharaan.to}
                        total={daftarPemeliharaan.total}
                    />
                </Card>
            </div>

            {/* Modal Tambah Jadwal Pemeliharaan */}
            <Modal show={modalTambahBuka} onClose={() => setModalTambahBuka(false)} maxWidth="2xl">
                <div className="p-6">
                    <div className="border-b border-line pb-4">
                        <h3 className="text-xl font-bold text-ink-900">Tambah Jadwal Pemeliharaan</h3>
                        <p className="text-xs text-ink-500">Agendakan pemeliharaan preventif atau servis rutin untuk aset tetap.</p>
                    </div>

                    <form onSubmit={kirimTambah} className="my-5 space-y-4">
                        <Field label="Pilih Aset yang Akan Dipelihara" htmlFor="id_aset" error={formTambah.errors.id_aset}>
                            <SelectInput
                                id="id_aset"
                                className="block w-full"
                                value={formTambah.data.id_aset}
                                onChange={(e) => formTambah.setData('id_aset', e.target.value)}
                                required
                            >
                                <option value="">-- Pilih aset tetap --</option>
                                {daftarAset.map((a) => (
                                    <option key={a.id_aset} value={a.id_aset}>
                                        [{a.kode_aset}] {a.nama_barang}{a.merek_tipe ? ` (${a.merek_tipe})` : ''}
                                    </option>
                                ))}
                            </SelectInput>
                        </Field>

                        <Field
                            label="Jenis Pemeliharaan"
                            htmlFor="jenis_pemeliharaan"
                            error={formTambah.errors.jenis_pemeliharaan}
                        >
                            <TextInput
                                id="jenis_pemeliharaan"
                                className="block w-full"
                                value={formTambah.data.jenis_pemeliharaan}
                                onChange={(e) => formTambah.setData('jenis_pemeliharaan', e.target.value)}
                                placeholder="Tuliskan nama kegiatan pemeliharaan..."
                                required
                            />
                        </Field>

                        <Field
                            label="Tanggal Jadwal Pelaksanaan"
                            htmlFor="tanggal_jadwal"
                            error={formTambah.errors.tanggal_jadwal}
                        >
                            <TextInput
                                id="tanggal_jadwal"
                                type="date"
                                min={batasTanggalMin}
                                className="block w-full"
                                value={formTambah.data.tanggal_jadwal}
                                onChange={(e) => formTambah.setData('tanggal_jadwal', e.target.value)}
                                required
                            />
                        </Field>

                        <Field label="Teknisi Pelaksana" htmlFor="id_pelaksana" error={formTambah.errors.id_pelaksana}>
                            <SelectInput
                                id="id_pelaksana"
                                className="block w-full"
                                value={formTambah.data.id_pelaksana}
                                onChange={(e) => formTambah.setData('id_pelaksana', e.target.value)}
                                required
                            >
                                <option value="">-- Pilih teknisi --</option>
                                {daftarTeknisi.map((t) => (
                                    <option key={t.id_pengguna} value={t.id_pengguna}>
                                        {t.nama_lengkap} (NIP: {t.nip || '-'})
                                    </option>
                                ))}
                            </SelectInput>
                        </Field>

                        <Field label="Estimasi Anggaran (Opsional)" htmlFor="biaya" error={formTambah.errors.biaya}>
                            <TextInput
                                id="biaya"
                                type="number"
                                className="block w-full"
                                value={formTambah.data.biaya}
                                onChange={(e) => formTambah.setData('biaya', e.target.value)}
                                placeholder="Contoh: 350000"
                            />
                        </Field>

                        <Field label="Uraian Rencana Kerja (Opsional)" htmlFor="uraian" error={formTambah.errors.uraian}>
                            <textarea
                                id="uraian"
                                rows={3}
                                className="block w-full rounded-lg border-line text-sm text-ink-900 placeholder:text-ink-400 focus:border-brand-600 focus:ring-brand-600"
                                value={formTambah.data.uraian}
                                onChange={(e) => formTambah.setData('uraian', e.target.value)}
                                placeholder="Rincian prosedur atau komponen yang akan dibersihkan/diperiksa..."
                            />
                        </Field>

                        <div className="flex items-center justify-end gap-3 border-t border-line pt-4">
                            <SecondaryButton onClick={() => setModalTambahBuka(false)} disabled={formTambah.processing}>
                                Batal
                            </SecondaryButton>
                            <PrimaryButton disabled={formTambah.processing}>
                                {formTambah.processing ? 'Menyimpan...' : 'Simpan Jadwal'}
                            </PrimaryButton>
                        </div>
                    </form>
                </div>
            </Modal>

            {/* Modal Edit / Detail / Tindak Lanjut Jadwal Pemeliharaan */}
            <Modal
                show={modalUpdateBuka}
                onClose={() => setModalUpdateBuka(false)}
                maxWidth={isKasiAset && (activeTarget?.bisa_tindak_lanjut_kasi || activeTarget?.evaluasi_vendor || activeTarget?.kebutuhan_barang?.length > 0) ? '4xl' : '2xl'}
            >
                {activeTarget && (
                    <div className="flex max-h-[90vh] flex-col overflow-hidden">
                        <div className="flex shrink-0 items-start justify-between border-b border-line bg-white px-6 py-4">
                            <div>
                                <span className="text-xs font-semibold uppercase tracking-wider text-ink-500">
                                    {isKasiAset && activeTarget.bisa_tindak_lanjut_kasi
                                        ? 'Tindak Lanjut & Evaluasi Vendor'
                                        : ['selesai', 'dibatalkan', 'menunggu_tindak_lanjut_kasi', 'menunggu_keputusan_kasi'].includes(activeTarget.status)
                                          ? 'Detail Pemeliharaan Aset'
                                          : 'Edit Jadwal & Penugasan Pemeliharaan'}
                                </span>
                                <h3 className="text-xl font-bold text-ink-900">{activeTarget.jenis_pemeliharaan}</h3>
                                <p className="text-xs text-ink-600">
                                    Aset: {activeTarget.nama_barang} ({activeTarget.kode_aset})
                                </p>
                            </div>
                            <StatusText nada={activeTarget.status_nada}>{activeTarget.status_label}</StatusText>
                        </div>

                        <div className="flex-1 overflow-y-auto px-6 py-5 space-y-5">
                        {['selesai', 'dibatalkan', 'menunggu_tindak_lanjut_kasi', 'menunggu_keputusan_kasi'].includes(activeTarget.status) ? (
                            <div className="space-y-5 text-xs">
                                <div className="rounded-lg border border-line bg-surface p-4 space-y-2.5">
                                    <div className="flex justify-between">
                                        <span className="text-ink-500">Tanggal Jadwal:</span>
                                        <span className="font-medium text-ink-900">{activeTarget.tanggal_jadwal}</span>
                                    </div>
                                    <div className="flex justify-between">
                                        <span className="text-ink-500">Tanggal Pelaksanaan Teknisi:</span>
                                        <span className="font-medium text-ink-900">{activeTarget.tanggal_pelaksanaan}</span>
                                    </div>
                                    <div className="flex justify-between">
                                        <span className="text-ink-500">Teknisi Pelaksana:</span>
                                        <span className="font-medium text-ink-900">{activeTarget.pelaksana}</span>
                                    </div>
                                    {activeTarget.jenis_tindak_lanjut_label && (
                                        <div className="flex justify-between items-center">
                                            <span className="text-ink-500">Hasil Pemeriksaan / Tindak Lanjut:</span>
                                            <Badge nada="peringatan">{activeTarget.jenis_tindak_lanjut_label}</Badge>
                                        </div>
                                    )}
                                    <div className="flex justify-between">
                                        <span className="text-ink-500">Biaya Realisasi:</span>
                                        <span className="font-semibold text-brand-700">{formatRupiah(activeTarget.biaya)}</span>
                                    </div>
                                    {activeTarget.hasil_pemeriksaan && (
                                        <div className="border-t border-line pt-2">
                                            <span className="text-ink-500 block">Hasil Pemeriksaan Teknisi:</span>
                                            <p className="mt-1 text-ink-900 whitespace-pre-wrap">{activeTarget.hasil_pemeriksaan}</p>
                                        </div>
                                    )}
                                    {activeTarget.alasan_tindak_lanjut && (
                                        <div className="rounded-md bg-amber-50 border border-amber-200 p-2.5">
                                            <span className="font-semibold text-amber-900 block">Keterangan / Alasan Teknisi:</span>
                                            <p className="mt-1 text-amber-800 whitespace-pre-wrap">{activeTarget.alasan_tindak_lanjut}</p>
                                        </div>
                                    )}
                                    {activeTarget.bukti_url && (
                                        <div>
                                            <span className="text-ink-500 block mb-1">Bukti / Dokumen Pemeriksaan:</span>
                                            <a
                                                href={activeTarget.bukti_url}
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                className="inline-flex items-center gap-1.5 rounded-md border border-brand-200 bg-brand-50 px-3 py-1.5 font-semibold text-brand-700 hover:bg-brand-100"
                                            >
                                                Lihat bukti pemeriksaan ↗
                                            </a>
                                        </div>
                                    )}
                                    {activeTarget.catatan_kasi && (
                                        <div className="rounded-md bg-white border border-line p-2.5">
                                            <span className="font-semibold text-ink-900 block">Arahan / Keputusan Kasi Aset:</span>
                                            <p className="mt-1 text-ink-700 whitespace-pre-wrap">{activeTarget.catatan_kasi}</p>
                                        </div>
                                    )}
                                    <div className="border-t border-line pt-2">
                                        <span className="text-ink-500 block">Uraian Hasil / Rencana Pemeliharaan:</span>
                                        <p className="mt-1 text-ink-900 whitespace-pre-wrap">{activeTarget.uraian}</p>
                                    </div>
                                </div>

                                {isKasiAset && (activeTarget.bisa_tindak_lanjut_kasi || activeTarget.evaluasi_vendor || activeTarget.kebutuhan_barang?.length > 0) && (
                                    <PanelTindakLanjutKasi
                                        item={activeTarget}
                                        daftarVendor={daftarVendor}
                                        riwayatVendor={riwayatVendor}
                                        onSelesaiAksi={() => setModalUpdateBuka(false)}
                                    />
                                )}

                                {!isKasiAset && activeTarget.kebutuhan_barang?.length > 0 && (
                                    <PanelKebutuhanBarangPerbaikan
                                        kebutuhanList={activeTarget.kebutuhan_barang}
                                        isKasiAset={false}
                                    />
                                )}

                            </div>
                        ) : (
                            <form id="form-update-pemeliharaan" onSubmit={kirimUpdate} className="space-y-4">
                                <Field label="Pilih Aset yang Akan Dipelihara" htmlFor="id_aset_edit" error={formUpdate.errors.id_aset}>
                                    <SelectInput
                                        id="id_aset_edit"
                                        className="block w-full"
                                        value={formUpdate.data.id_aset}
                                        onChange={(e) => formUpdate.setData('id_aset', e.target.value)}
                                        required
                                    >
                                        <option value="">-- Pilih aset tetap --</option>
                                        {daftarAset.map((a) => (
                                            <option key={a.id_aset} value={a.id_aset}>
                                                [{a.kode_aset}] {a.nama_barang}{a.merek_tipe ? ` (${a.merek_tipe})` : ''}
                                            </option>
                                        ))}
                                    </SelectInput>
                                </Field>

                                <Field
                                    label="Jenis Pemeliharaan"
                                    htmlFor="jenis_pemeliharaan_edit"
                                    error={formUpdate.errors.jenis_pemeliharaan}
                                >
                                    <TextInput
                                        id="jenis_pemeliharaan_edit"
                                        className="block w-full"
                                        value={formUpdate.data.jenis_pemeliharaan}
                                        onChange={(e) => formUpdate.setData('jenis_pemeliharaan', e.target.value)}
                                        required
                                    />
                                </Field>

                                <Field
                                    label="Tanggal Jadwal Pelaksanaan"
                                    htmlFor="tanggal_jadwal_edit"
                                    error={formUpdate.errors.tanggal_jadwal}
                                >
                                    <TextInput
                                        id="tanggal_jadwal_edit"
                                        type="date"
                                        min={
                                            targetItem.tanggal_jadwal_raw &&
                                            targetItem.tanggal_jadwal_raw < batasTanggalMin &&
                                            formUpdate.data.tanggal_jadwal === targetItem.tanggal_jadwal_raw
                                                ? undefined
                                                : batasTanggalMin
                                        }
                                        className="block w-full"
                                        value={formUpdate.data.tanggal_jadwal}
                                        onChange={(e) => formUpdate.setData('tanggal_jadwal', e.target.value)}
                                        required
                                    />
                                </Field>

                                <Field
                                    label="Teknisi Pelaksana"
                                    htmlFor="id_pelaksana_edit"
                                    error={formUpdate.errors.id_pelaksana}
                                >
                                    <SelectInput
                                        id="id_pelaksana_edit"
                                        className="block w-full"
                                        value={formUpdate.data.id_pelaksana}
                                        onChange={(e) => formUpdate.setData('id_pelaksana', e.target.value)}
                                        required
                                    >
                                        <option value="">-- Pilih teknisi --</option>
                                        {daftarTeknisi.map((t) => (
                                            <option key={t.id_pengguna} value={t.id_pengguna}>
                                                {t.nama_lengkap} (NIP: {t.nip || '-'})
                                            </option>
                                        ))}
                                    </SelectInput>
                                </Field>

                                <Field label="Estimasi Anggaran (Opsional)" htmlFor="biaya_update" error={formUpdate.errors.biaya}>
                                    <TextInput
                                        id="biaya_update"
                                        type="number"
                                        className="block w-full"
                                        value={formUpdate.data.biaya}
                                        onChange={(e) => formUpdate.setData('biaya', e.target.value)}
                                        placeholder="Contoh: 300000"
                                    />
                                </Field>

                                <Field label="Uraian Rencana Kerja (Opsional)" htmlFor="uraian_update" error={formUpdate.errors.uraian}>
                                    <textarea
                                        id="uraian_update"
                                        rows={3}
                                        className="block w-full rounded-lg border-line text-sm text-ink-900 placeholder:text-ink-400 focus:border-brand-600 focus:ring-brand-600"
                                        value={formUpdate.data.uraian}
                                        onChange={(e) => formUpdate.setData('uraian', e.target.value)}
                                        placeholder="Rincian prosedur atau komponen yang akan diperiksa..."
                                    />
                                </Field>

                            </form>
                        )}
                        </div>

                        <div className="flex shrink-0 items-center justify-end gap-3 border-t border-line bg-surface/60 px-6 py-3.5">
                            {['selesai', 'dibatalkan', 'menunggu_tindak_lanjut_kasi', 'menunggu_keputusan_kasi'].includes(activeTarget.status) ? (
                                <SecondaryButton onClick={() => setModalUpdateBuka(false)}>Tutup</SecondaryButton>
                            ) : (
                                <>
                                    <SecondaryButton onClick={() => setModalUpdateBuka(false)} disabled={formUpdate.processing}>
                                        Batal
                                    </SecondaryButton>
                                    <PrimaryButton type="submit" form="form-update-pemeliharaan" disabled={formUpdate.processing}>
                                        {formUpdate.processing ? 'Memperbarui...' : 'Update'}
                                    </PrimaryButton>
                                </>
                            )}
                        </div>
                    </div>
                )}
            </Modal>

            <ConfirmDialog
                show={targetHapus !== null}
                judul="Hapus jadwal pemeliharaan ini?"
                pesan="Jadwal pemeliharaan yang belum dikerjakan teknisi akan dihapus secara permanen dari daftar agenda."
                rincian={
                    targetHapus ? (
                        <div className="space-y-1">
                            <p>
                                <strong>Aset:</strong> {targetHapus.nama_barang} ({targetHapus.kode_aset})
                            </p>
                            <p>
                                <strong>Kegiatan:</strong> {targetHapus.jenis_pemeliharaan}
                            </p>
                            <p>
                                <strong>Tanggal Jadwal:</strong> {targetHapus.tanggal_jadwal}
                            </p>
                        </div>
                    ) : null
                }
                varian="bahaya"
                labelKonfirmasi="Ya, Hapus Jadwal"
                memproses={sedangMenghapus}
                onKonfirmasi={eksekusiHapus}
                onTutup={() => setTargetHapus(null)}
            />
        </AuthenticatedLayout>
    );
}
