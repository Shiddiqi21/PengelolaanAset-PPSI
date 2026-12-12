import PanelKebutuhanBarangPerbaikan from '@/Components/KasiAset/PanelKebutuhanBarangPerbaikan';
import PanelTindakLanjutKasi from '@/Components/KasiAset/PanelTindakLanjutKasi';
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

export default function Index({
    daftarPerbaikan,
    daftarTeknisi = [],
    daftarVendor = [],
    riwayatVendor = [],
    jumlahMenungguKasi = 0,
    tabAktif,
    filters,
}) {
    const { auth } = usePage().props;
    const isKasiAset =
        auth?.user?.peran === 'Kasi Aset' ||
        (Array.isArray(auth?.user?.semua_peran) && auth.user.semua_peran.includes('Kasi Aset'));
    const [q, setQ] = useState(filters.q || '');
    const [modalBuka, setModalBuka] = useState(false);
    const [targetItem, setTargetItem] = useState(null);
    const isFirstRender = useRef(true);

    const activeTarget = targetItem
        ? daftarPerbaikan.data.find((d) => d.id_item_perbaikan === targetItem.id_item_perbaikan) ?? targetItem
        : null;

    const formTugaskan = useForm({
        id_teknisi: daftarTeknisi[0]?.id_pengguna ? String(daftarTeknisi[0].id_pengguna) : '',
        estimasi_biaya: '',
        catatan: '',
    });

    const terapkanFilter = (keyword, tab) => {
        router.get(
            route('perbaikan.index'),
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

    const bukaModal = (item) => {
        setTargetItem(item);
        formTugaskan.reset();
        formTugaskan.clearErrors();
        formTugaskan.setData({
            id_teknisi: daftarTeknisi[0]?.id_pengguna ? String(daftarTeknisi[0].id_pengguna) : '',
            estimasi_biaya: item.estimasi_biaya ? String(item.estimasi_biaya) : '',
            catatan: '',
        });
        setModalBuka(true);
    };

    const tutupModal = () => {
        if (!formTugaskan.processing) {
            setModalBuka(false);
            setTargetItem(null);
        }
    };

    const kirimPenugasan = (e) => {
        e.preventDefault();
        if (!targetItem) return;

        formTugaskan.post(route('perbaikan.tugaskan', targetItem.id_item_perbaikan), {
            preserveScroll: true,
            onSuccess: () => {
                tutupModal();
            },
        });
    };

    const kolom = [
        {
            kunci: 'nomor_pengajuan',
            judul: 'nomor_pengajuan',
            className: 'font-semibold text-brand-700 whitespace-nowrap',
        },
        {
            judul: 'Aset',
            render: (b) => (
                <div>
                    <div className="font-semibold text-ink-900">{b.nama_barang}</div>
                    <div className="text-xs text-ink-500 font-mono">{b.kode_aset} • {b.merek_tipe}</div>
                </div>
            ),
        },
        {
            judul: 'Pemohon / Unit',
            render: (b) => (
                <div>
                    <div className="font-medium text-ink-900">{b.pemohon_nama}</div>
                    <div className="text-xs text-ink-500">{b.unit_nama}</div>
                </div>
            ),
        },
        {
            judul: 'Pelaksana & Tindak Lanjut',
            render: (b) => (
                <div className="space-y-1">
                    <span className={`block text-xs ${b.pelaksana === '-' ? 'italic text-ink-400' : 'font-medium text-ink-900'}`}>
                        {b.pelaksana}
                    </span>
                    {b.jenis_tindak_lanjut_label && (
                        <Badge nada={b.jenis_tindak_lanjut === 'tidak_dapat_diperbaiki' ? 'bahaya' : 'peringatan'}>
                            {b.jenis_tindak_lanjut_label}
                        </Badge>
                    )}
                </div>
            ),
        },
        {
            judul: 'Tanggal',
            render: (b) => (
                <span className="text-xs text-ink-600 whitespace-nowrap">{b.tanggal_pemeriksaan}</span>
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
                    <button
                        type="button"
                        onClick={() => bukaModal(b)}
                        className={`inline-flex items-center rounded-lg px-3 py-1.5 text-xs font-semibold transition ${
                            b.bisa_ditugaskan
                                ? 'bg-brand-50 text-brand-700 hover:bg-brand-100'
                                : perluAksiKasi
                                  ? 'bg-brand-700 text-white hover:bg-brand-800'
                                  : 'border border-line bg-white text-ink-700 hover:bg-surface'
                        }`}
                    >
                        {b.bisa_ditugaskan
                            ? 'Tugaskan teknisi'
                            : isKasiAset && b.bisa_tindak_lanjut_kasi
                              ? b.jenis_tindak_lanjut === 'butuh_vendor'
                                  ? 'Evaluasi & pilih vendor'
                                  : 'Proses tindak lanjut'
                              : isKasiAset && b.evaluasi_vendor?.bisa_evaluasi_hasil
                                ? 'Isi evaluasi vendor'
                                : 'Lihat detail'}
                    </button>
                );
            },
        },
    ];

    return (
        <AuthenticatedLayout>
            <Head title="Pemrosesan Perbaikan Aset" />

            <PageHeader
                breadcrumb={['FTI', 'Perbaikan aset']}
                judul="Pemrosesan perbaikan aset"
                deskripsi="Tugaskan teknisi internal fakultas untuk memeriksa dan menangani usulan perbaikan aset yang telah disetujui."
            />

            <div className="space-y-4">
                {/* Tab Navigasi */}
                <TabNav
                    tab={[
                        {
                            label: 'Menunggu penugasan',
                            href: route('perbaikan.index', { tab: 'antrean', ...(q ? { q } : {}) }),
                            aktif: tabAktif === 'antrean',
                        },
                        {
                            label: 'Dalam proses teknisi',
                            href: route('perbaikan.index', { tab: 'proses', ...(q ? { q } : {}) }),
                            aktif: tabAktif === 'proses',
                        },
                        {
                            label: jumlahMenungguKasi > 0 ? `Perlu tindak lanjut (${jumlahMenungguKasi})` : 'Perlu tindak lanjut',
                            href: route('perbaikan.index', { tab: 'tindak_lanjut', ...(q ? { q } : {}) }),
                            aktif: tabAktif === 'tindak_lanjut',
                        },
                        {
                            label: 'Selesai / ditutup',
                            href: route('perbaikan.index', { tab: 'selesai', ...(q ? { q } : {}) }),
                            aktif: tabAktif === 'selesai',
                        },
                        {
                            label: 'Semua perbaikan',
                            href: route('perbaikan.index', { tab: 'semua', ...(q ? { q } : {}) }),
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
                            placeholder="Cari nomor, aset, pelaksana..."
                        />
                    </div>
                </div>

                {/* Tabel Perbaikan */}
                <Card>
                    <DataTable
                        kolom={kolom}
                        baris={daftarPerbaikan.data}
                        kunciBaris="id_item_perbaikan"
                        kosong={
                            <EmptyState
                                judul={
                                    q
                                        ? 'Data perbaikan tidak ditemukan'
                                        : tabAktif === 'antrean'
                                          ? 'Tidak ada perbaikan yang menunggu penugasan'
                                          : tabAktif === 'tindak_lanjut'
                                            ? 'Tidak ada perbaikan yang menunggu tindak lanjut'
                                            : 'Belum ada data perbaikan'
                                }
                                deskripsi={
                                    q
                                        ? 'Tidak ditemukan usulan perbaikan yang cocok dengan kata kunci pencarian.'
                                        : tabAktif === 'tindak_lanjut'
                                          ? 'Permintaan vendor, pengadaan, aset tidak dapat diperbaiki, atau evaluasi hasil vendor akan muncul di sini.'
                                          : 'Aset yang telah disetujui pimpinan akan muncul di antrean ini.'
                                }
                            />
                        }
                    />
                    <Pagination
                        links={daftarPerbaikan.links}
                        from={daftarPerbaikan.from}
                        to={daftarPerbaikan.to}
                        total={daftarPerbaikan.total}
                    />
                </Card>
            </div>

            {/* Modal Penugasan / Tindak Lanjut / Rincian Perbaikan */}
            <Modal
                show={modalBuka}
                onClose={tutupModal}
                maxWidth={!activeTarget?.bisa_ditugaskan && isKasiAset && (activeTarget?.bisa_tindak_lanjut_kasi || activeTarget?.evaluasi_vendor || activeTarget?.kebutuhan_barang?.length > 0) ? '4xl' : '2xl'}
            >
                {activeTarget && (
                    <div className="flex max-h-[90vh] flex-col overflow-hidden">
                        <div className="flex shrink-0 items-start justify-between border-b border-line bg-white px-6 py-4">
                            <div>
                                <span className="text-xs font-semibold uppercase tracking-wider text-ink-500">
                                    {activeTarget.bisa_ditugaskan
                                        ? 'Penugasan Teknisi Perbaikan'
                                        : isKasiAset && activeTarget.bisa_tindak_lanjut_kasi
                                          ? 'Tindak Lanjut & Evaluasi Vendor'
                                          : 'Rincian Perbaikan Aset'}
                                </span>
                                <h3 className="text-xl font-bold text-ink-900">{activeTarget.nomor_pengajuan}</h3>
                                <p className="text-xs text-ink-600">
                                    Pengusul: {activeTarget.pemohon_nama} • {activeTarget.unit_nama}
                                </p>
                            </div>
                            <Badge nada={activeTarget.status_nada}>{activeTarget.status_label}</Badge>
                        </div>

                        <div className="flex-1 overflow-y-auto px-6 py-5 space-y-5">
                            {/* Rincian Aset & Kerusakan (Ringkas) */}
                            <div className="rounded-xl border border-line bg-surface/60 p-4 text-xs space-y-2.5">
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <Badge nada="brand">{activeTarget.kode_aset}</Badge>
                                        <span className="font-semibold text-ink-900 text-sm">{activeTarget.nama_barang}</span>
                                    </div>
                                    <span className="text-ink-500 font-medium">Model: {activeTarget.merek_tipe}</span>
                                </div>
                                <div className="border-t border-line/60 pt-2">
                                    <span className="font-medium text-ink-500 block">Deskripsi Kerusakan:</span>
                                    <p className="mt-0.5 text-ink-800 whitespace-pre-wrap leading-relaxed">
                                        {activeTarget.deskripsi_kerusakan}
                                    </p>
                                </div>
                                {activeTarget.foto_url && (
                                    <div className="border-t border-line/60 pt-2">
                                        <span className="font-medium text-ink-500 block mb-1">Bukti Foto Fisik Kerusakan:</span>
                                        <a href={activeTarget.foto_url} target="_blank" rel="noopener noreferrer" className="inline-block group">
                                            <img
                                                src={activeTarget.foto_url}
                                                alt="Bukti Kerusakan"
                                                className="h-28 w-28 rounded-lg object-cover border border-line group-hover:opacity-90 shadow-sm"
                                            />
                                            <span className="block text-[11px] text-brand-600 group-hover:underline mt-1 font-medium">
                                                Buka foto ukuran penuh ↗
                                            </span>
                                        </a>
                                    </div>
                                )}
                            </div>

                            {/* Informasi Pelaksanaan Jika Sudah Ditugaskan / Selesai */}
                            {!activeTarget.bisa_ditugaskan && (
                                <div className="rounded-lg border border-line p-4 text-xs space-y-3">
                                    <div className="flex justify-between items-center border-b border-line pb-2">
                                        <span className="font-semibold text-ink-900">Pelaksana & Teknisi Penanggung Jawab:</span>
                                        <span className="font-medium text-brand-700">{activeTarget.pelaksana}</span>
                                    </div>
                                    {activeTarget.jenis_tindak_lanjut_label && (
                                        <div className="flex justify-between items-center">
                                            <span className="font-medium text-ink-500">Keputusan Pemeriksaan Teknisi:</span>
                                            <Badge nada={activeTarget.jenis_tindak_lanjut === 'tidak_dapat_diperbaiki' ? 'bahaya' : 'peringatan'}>
                                                {activeTarget.jenis_tindak_lanjut_label}
                                            </Badge>
                                        </div>
                                    )}
                                    {activeTarget.hasil_pemeriksaan && (
                                        <div>
                                            <span className="font-medium text-ink-500 block">Hasil Pemeriksaan Teknisi:</span>
                                            <p className="mt-1 text-ink-800 whitespace-pre-wrap">{activeTarget.hasil_pemeriksaan}</p>
                                        </div>
                                    )}
                                    {activeTarget.alasan_tindak_lanjut && (
                                        <div className="rounded-md bg-amber-50 border border-amber-200 p-2.5">
                                            <span className="font-semibold text-amber-900 block">Keterangan Kebutuhan / Alasan Teknisi:</span>
                                            <p className="mt-1 text-amber-800 whitespace-pre-wrap">{activeTarget.alasan_tindak_lanjut}</p>
                                        </div>
                                    )}
                                    {activeTarget.bukti_url && (
                                        <div>
                                            <span className="font-medium text-ink-500 block mb-1">Bukti / Dokumen Pemeriksaan Teknisi:</span>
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
                                        <div className="rounded-md bg-surface border border-line p-2.5">
                                            <span className="font-semibold text-ink-900 block">Arahan / Keputusan Kasi Aset:</span>
                                            <p className="mt-1 text-ink-700 whitespace-pre-wrap">{activeTarget.catatan_kasi}</p>
                                        </div>
                                    )}
                                    {activeTarget.hasil_perbaikan && (
                                        <div>
                                            <span className="font-medium text-ink-500 block">Tindakan Hasil Perbaikan:</span>
                                            <p className="mt-1 text-ink-800 whitespace-pre-wrap">{activeTarget.hasil_perbaikan}</p>
                                        </div>
                                    )}
                                    {activeTarget.biaya_aktual > 0 && (
                                        <div className="border-t border-line pt-2 flex justify-between items-center">
                                            <span className="font-semibold text-ink-900">Biaya Aktual Realisasi:</span>
                                            <span className="font-bold text-brand-700 text-sm">{formatRupiah(activeTarget.biaya_aktual)}</span>
                                        </div>
                                    )}
                                </div>
                            )}

                            {/* Panel Terintegrasi Tindak Lanjut & Evaluasi Vendor Kasi Aset */}
                            {!activeTarget.bisa_ditugaskan && isKasiAset && (activeTarget.bisa_tindak_lanjut_kasi || activeTarget.evaluasi_vendor || activeTarget.kebutuhan_barang?.length > 0) && (
                                <PanelTindakLanjutKasi
                                    item={activeTarget}
                                    daftarVendor={daftarVendor}
                                    riwayatVendor={riwayatVendor}
                                    onSelesaiAksi={tutupModal}
                                />
                            )}

                            {/* Daftar Kebutuhan Barang Tambahan (Read-only untuk Operator Aset) */}
                            {!activeTarget.bisa_ditugaskan && !isKasiAset && activeTarget.kebutuhan_barang?.length > 0 && (
                                <PanelKebutuhanBarangPerbaikan
                                    kebutuhanList={activeTarget.kebutuhan_barang}
                                    isKasiAset={false}
                                />
                            )}

                            {/* Form Penugasan (Hanya teknisi internal fakultas) */}
                            {activeTarget.bisa_ditugaskan && (
                                <form id="form-penugasan" onSubmit={kirimPenugasan} className="space-y-4">
                                    <div className="rounded-lg border border-brand-200 bg-brand-50/50 px-3.5 py-2.5 text-xs text-brand-800">
                                        Penugasan awal hanya memilih <strong>Teknisi Internal Fakultas</strong>. Kebutuhan vendor atau pengadaan suku cadang ditentukan setelah teknisi melakukan pemeriksaan aset.
                                    </div>

                                    <Field
                                        label="Teknisi Fakultas yang Ditugaskan"
                                        htmlFor="id_teknisi"
                                        error={formTugaskan.errors.id_teknisi}
                                    >
                                        <SelectInput
                                            id="id_teknisi"
                                            className="block w-full"
                                            value={formTugaskan.data.id_teknisi}
                                            onChange={(e) => formTugaskan.setData('id_teknisi', e.target.value)}
                                            required
                                        >
                                            <option value="">-- Pilih teknisi fakultas --</option>
                                            {daftarTeknisi.map((t) => (
                                                <option key={t.id_pengguna} value={t.id_pengguna}>
                                                    {t.nama_lengkap} (NIP: {t.nip || '-'})
                                                </option>
                                            ))}
                                        </SelectInput>
                                    </Field>

                                    <Field
                                        label="Estimasi Biaya"
                                        htmlFor="estimasi_biaya"
                                        error={formTugaskan.errors.estimasi_biaya}
                                    >
                                        <TextInput
                                            id="estimasi_biaya"
                                            type="number"
                                            className="block w-full"
                                            value={formTugaskan.data.estimasi_biaya}
                                            onChange={(e) => formTugaskan.setData('estimasi_biaya', e.target.value)}
                                            placeholder="Contoh: 750000"
                                        />
                                    </Field>

                                    <Field
                                        label="Instruksi Kerja / Catatan Penugasan (Opsional)"
                                        htmlFor="catatan"
                                        error={formTugaskan.errors.catatan}
                                    >
                                        <textarea
                                            id="catatan"
                                            rows={3}
                                            className="block w-full rounded-lg border-line text-sm text-ink-900 placeholder:text-ink-400 focus:border-brand-600 focus:ring-brand-600"
                                            value={formTugaskan.data.catatan}
                                            onChange={(e) => formTugaskan.setData('catatan', e.target.value)}
                                            placeholder="Tuliskan arahan khusus atau batas waktu penyelesaian..."
                                        />
                                    </Field>
                                </form>
                            )}
                        </div>

                        <div className="flex shrink-0 items-center justify-end gap-3 border-t border-line bg-surface/60 px-6 py-3.5">
                            {activeTarget.bisa_ditugaskan ? (
                                <>
                                    <SecondaryButton onClick={tutupModal} disabled={formTugaskan.processing}>
                                        Batal
                                    </SecondaryButton>
                                    <PrimaryButton type="submit" form="form-penugasan" disabled={formTugaskan.processing}>
                                        {formTugaskan.processing ? 'Menyimpan...' : 'Simpan penugasan'}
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
