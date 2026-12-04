import { ModalPemeliharaanTeknisi, ModalPerbaikanTeknisi } from '@/Components/Teknisi/ModalTugasTeknisi';
import Badge from '@/Components/ui/Badge';
import Card from '@/Components/ui/Card';
import DataTable from '@/Components/ui/DataTable';
import EmptyState from '@/Components/ui/EmptyState';
import PageHeader from '@/Components/ui/PageHeader';
import Pagination from '@/Components/ui/Pagination';
import SearchInput from '@/Components/ui/SearchInput';
import TabNav from '@/Components/ui/TabNav';
import TautanAksi from '@/Components/ui/TautanAksi';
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

// Badge kondisi aset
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

export default function TugasIndex({
    daftarTugas,
    daftarPemeliharaan,
    tabAktif = 'perbaikan',
    filters = {},
}) {
    const [q, setQ] = useState(filters.q || '');
    const isFirstRender = useRef(true);

    // State & Form Modal Perbaikan
    const [modalPerbaikanBuka, setModalPerbaikanBuka] = useState(false);
    const [targetPerbaikan, setTargetPerbaikan] = useState(null);

    const formPerbaikan = useForm({
        status_perbaikan: 'selesai',
        hasil_pemeriksaan: '',
        hasil_perbaikan: '',
        biaya_aktual: '',
        kondisi_akhir: 'baik',
    });

    // State & Form Modal Pemeliharaan
    const [modalPemeliharaanBuka, setModalPemeliharaanBuka] = useState(false);
    const [targetPemeliharaan, setTargetPemeliharaan] = useState(null);

    const formPemeliharaan = useForm({
        status: 'selesai',
        tanggal_pelaksanaan: '',
        uraian: '',
        biaya: '',
    });

    const terapkanFilter = (keyword, tab) => {
        router.get(
            route('teknisi.tugas'),
            {
                q: keyword || undefined,
                tab: tab !== 'perbaikan' ? tab : undefined,
            },
            { preserveState: true, preserveScroll: true, replace: true }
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

    // Handler Modal Perbaikan
    const bukaModalPerbaikan = (item) => {
        setTargetPerbaikan(item);
        formPerbaikan.reset();
        formPerbaikan.clearErrors();
        formPerbaikan.setData({
            status_perbaikan: item.status_perbaikan === 'dalam_perbaikan' ? 'selesai' : item.status_perbaikan,
            hasil_pemeriksaan: item.hasil_pemeriksaan || '',
            hasil_perbaikan: item.hasil_perbaikan || '',
            biaya_aktual: item.biaya_aktual ? String(item.biaya_aktual) : '',
            kondisi_akhir: 'baik',
        });
        setModalPerbaikanBuka(true);
    };

    const tutupModalPerbaikan = () => {
        if (!formPerbaikan.processing) {
            setModalPerbaikanBuka(false);
            setTargetPerbaikan(null);
        }
    };

    const kirimUpdatePerbaikan = (e) => {
        e.preventDefault();
        if (!targetPerbaikan) return;

        formPerbaikan.post(route('teknisi.tugas.update', targetPerbaikan.id_item_perbaikan), {
            preserveScroll: true,
            onSuccess: () => {
                tutupModalPerbaikan();
            },
        });
    };

    // Handler Modal Pemeliharaan
    const bukaModalPemeliharaan = (item) => {
        setTargetPemeliharaan(item);
        formPemeliharaan.reset();
        formPemeliharaan.clearErrors();
        formPemeliharaan.setData({
            status: item.status === 'terjadwal' ? 'dalam_proses' : item.status,
            tanggal_pelaksanaan: item.tanggal_pelaksanaan_raw || new Date().toISOString().split('T')[0],
            uraian: item.uraian || '',
            biaya: item.biaya ? String(item.biaya) : '',
        });
        setModalPemeliharaanBuka(true);
    };

    const tutupModalPemeliharaan = () => {
        if (!formPemeliharaan.processing) {
            setModalPemeliharaanBuka(false);
            setTargetPemeliharaan(null);
        }
    };

    const kirimUpdatePemeliharaan = (e) => {
        e.preventDefault();
        if (!targetPemeliharaan) return;

        formPemeliharaan.put(route('teknisi.pemeliharaan.update', targetPemeliharaan.id_pemeliharaan), {
            preserveScroll: true,
            onSuccess: () => {
                tutupModalPemeliharaan();
            },
        });
    };

    const isPerbaikanSelesai = formPerbaikan.data.status_perbaikan === 'selesai';
    const isPemeliharaanSelesai = formPemeliharaan.data.status === 'selesai';

    // Kolom Tabel 1: Tugas Perbaikan Kerusakan
    const kolomPerbaikan = [
        {
            judul: 'Tiket & Aset',
            render: (b) => (
                <div>
                    <div className="flex flex-wrap items-center gap-1.5">
                        <p className="font-semibold text-brand-700 whitespace-nowrap font-mono text-sm">{b.nomor_pengajuan}</p>
                        {b.perlu_vendor && (
                            <Badge nada="peringatan">Vendor: {b.nama_vendor || 'Eksternal'}</Badge>
                        )}
                    </div>
                    <p className="mt-0.5 font-medium text-ink-900">{b.nama_barang}</p>
                    <p className="text-xs text-ink-500 font-mono">{b.kode_aset} · {b.merek_tipe}</p>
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
            judul: 'Kondisi Aset',
            render: (b) => <KondisiBadge kondisi={b.kondisi_aset} />,
        },
        {
            judul: 'Deskripsi Kerusakan',
            render: (b) => (
                <div className="max-w-xs text-xs text-ink-700 leading-relaxed line-clamp-2" title={b.deskripsi_kerusakan}>
                    {b.deskripsi_kerusakan}
                </div>
            ),
        },
        {
            judul: 'Tanggal Mulai',
            render: (b) => (
                <span className="text-xs text-ink-600 whitespace-nowrap">{b.tanggal_mulai}</span>
            ),
        },
        {
            judul: 'Status',
            render: () => (
                <span className="inline-flex items-center gap-1.5">
                    <span className="h-2 w-2 rounded-full bg-info-500 animate-pulse" />
                    <span className="text-sm font-medium text-info-700">Dikerjakan</span>
                </span>
            ),
        },
        {
            judul: 'Aksi',
            className: 'text-right whitespace-nowrap',
            render: (b) => (
                <button
                    type="button"
                    onClick={() => bukaModalPerbaikan(b)}
                    className="inline-flex items-center rounded-lg bg-brand-50 px-3 py-1.5 text-xs font-semibold text-brand-700 transition hover:bg-brand-100"
                >
                    Perbarui progres
                </button>
            ),
        },
    ];

    // Kolom Tabel 2: Jadwal Pemeliharaan Aset
    const kolomPemeliharaan = [
        {
            judul: 'Aset',
            render: (b) => (
                <div>
                    <p className="font-semibold text-ink-900">{b.nama_barang}</p>
                    <p className="text-xs text-ink-500 font-mono">{b.kode_aset} · {b.merek_tipe}</p>
                </div>
            ),
        },
        {
            judul: 'Kategori',
            render: (b) => <Badge nada="netral">{b.kategori}</Badge>,
        },
        {
            judul: 'Jenis Pemeliharaan',
            render: (b) => (
                <div className="max-w-xs text-xs font-medium text-ink-900">
                    {b.jenis_pemeliharaan}
                </div>
            ),
        },
        {
            judul: 'Tanggal Jadwal',
            render: (b) => (
                <span className="text-xs font-medium text-ink-700 whitespace-nowrap">
                    {b.tanggal_jadwal}
                </span>
            ),
        },
        {
            judul: 'Realisasi',
            render: (b) => (
                <span className={`text-xs whitespace-nowrap ${b.tanggal_pelaksanaan !== '-' ? 'text-ink-800' : 'text-ink-400 italic'}`}>
                    {b.tanggal_pelaksanaan !== '-' ? b.tanggal_pelaksanaan : 'Belum terlaksana'}
                </span>
            ),
        },
        {
            judul: 'Status',
            render: (b) => (
                <div className="space-y-1">
                    <Badge nada={b.status_nada}>{b.status_label}</Badge>
                    {b.bisa_dikerjakan === false && (
                        <p className="text-[11px] font-medium text-peringatan-700">
                            Menunggu jadwal ({b.tanggal_jadwal})
                        </p>
                    )}
                </div>
            ),
        },
        {
            judul: 'Aksi',
            className: 'text-right whitespace-nowrap',
            render: (b) => (
                <button
                    type="button"
                    onClick={() => bukaModalPemeliharaan(b)}
                    className={`inline-flex items-center rounded-lg px-3 py-1.5 text-xs font-semibold transition ${
                        b.bisa_dikerjakan === false
                            ? 'border border-line bg-surface text-ink-500 hover:bg-surface'
                            : 'bg-brand-50 text-brand-700 hover:bg-brand-100'
                    }`}
                >
                    {b.bisa_dikerjakan === false ? 'Lihat jadwal' : 'Update status'}
                </button>
            ),
        },
    ];

    const jumlahPerbaikan = daftarTugas?.total ?? 0;
    const jumlahPemeliharaan = daftarPemeliharaan?.total ?? 0;

    return (
        <AuthenticatedLayout>
            <Head title="Tugas Teknisi" />

            <PageHeader
                breadcrumb={['FTI', 'Tugas teknisi']}
                judul="Daftar tugas teknisi"
                deskripsi="Kelola pelaksanaan perbaikan kerusakan dan realisasi jadwal pemeliharaan aset fakultas yang ditugaskan kepada Anda."
            >
                <TautanAksi href={route('teknisi.riwayat')}>
                    Lihat riwayat perbaikan selesai →
                </TautanAksi>
            </PageHeader>

            {/* Tab Navigasi Dua Pekerjaan */}
            <TabNav
                tab={[
                    {
                        label: `Tugas Perbaikan Kerusakan (${jumlahPerbaikan})`,
                        href: route('teknisi.tugas', { tab: 'perbaikan', ...(q ? { q } : {}) }),
                        aktif: tabAktif === 'perbaikan',
                    },
                    {
                        label: `Jadwal Pemeliharaan Aset (${jumlahPemeliharaan})`,
                        href: route('teknisi.tugas', { tab: 'pemeliharaan', ...(q ? { q } : {}) }),
                        aktif: tabAktif === 'pemeliharaan',
                    },
                ]}
            />

            {/* Info Panel Berdasarkan Tab */}
            {tabAktif === 'perbaikan' ? (
                <div className="mb-4 rounded-lg border border-info-200 bg-info-50 px-4 py-3 text-xs text-info-800">
                    <strong>Panduan Perbaikan:</strong> Klik <strong>Perbarui progres</strong> untuk mencatat analisis pemeriksaan, tindakan perbaikan, biaya suku cadang, dan menetapkan status selesai. Jika kerusakan membutuhkan pihak ketiga, pilih opsi <em>Perlu Rekanan Vendor</em>.
                </div>
            ) : (
                <div className="mb-4 rounded-lg border border-brand-200 bg-brand-50/60 px-4 py-3 text-xs text-brand-900">
                    <strong>Panduan Pemeliharaan:</strong> Klik <strong>Perbarui realisasi</strong> pada jadwal yang telah Anda kerjakan untuk memperbarui status pengerjaan, mengisi tanggal pelaksanaan riil, uraian pekerjaan pemeliharaan, serta biaya bahan/pelumas jika ada.
                </div>
            )}

            <div className="space-y-4">
                <div className="w-full sm:max-w-xs">
                    <SearchInput
                        value={q}
                        onChange={(e) => setQ(e.target.value)}
                        placeholder={
                            tabAktif === 'perbaikan'
                                ? 'Cari tiket, aset, pemohon...'
                                : 'Cari aset, jenis pemeliharaan...'
                        }
                    />
                </div>

                {/* TAB 1: Tabel Tugas Perbaikan Kerusakan */}
                {tabAktif === 'perbaikan' && (
                    <Card>
                        <DataTable
                            kolom={kolomPerbaikan}
                            baris={daftarTugas.data}
                            kunciBaris="id_item_perbaikan"
                            kosong={
                                <EmptyState
                                    judul={q ? 'Tugas perbaikan tidak ditemukan' : 'Tidak ada tugas perbaikan aktif'}
                                    deskripsi={
                                        q
                                            ? 'Tidak ditemukan tugas perbaikan yang cocok dengan kata kunci pencarian.'
                                            : 'Saat ini belum ada tugas perbaikan baru yang ditugaskan kepada Anda. Tugas perbaikan akan muncul di sini setelah operator menugaskannya.'
                                    }
                                />
                            }
                        />
                        <Pagination
                            links={daftarTugas.links}
                            from={daftarTugas.from}
                            to={daftarTugas.to}
                            total={daftarTugas.total}
                        />
                    </Card>
                )}

                {/* TAB 2: Tabel Jadwal Pemeliharaan Aset */}
                {tabAktif === 'pemeliharaan' && (
                    <Card>
                        <DataTable
                            kolom={kolomPemeliharaan}
                            baris={daftarPemeliharaan.data}
                            kunciBaris="id_pemeliharaan"
                            kosong={
                                <EmptyState
                                    judul={q ? 'Jadwal pemeliharaan tidak ditemukan' : 'Tidak ada jadwal pemeliharaan'}
                                    deskripsi={
                                        q
                                            ? 'Tidak ditemukan jadwal pemeliharaan yang cocok dengan kata kunci pencarian.'
                                            : 'Saat ini belum ada agenda pemeliharaan preventif yang ditugaskan kepada Anda oleh Operator Aset.'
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
                )}
            </div>

            <ModalPerbaikanTeknisi
                show={modalPerbaikanBuka}
                onClose={tutupModalPerbaikan}
                targetPerbaikan={targetPerbaikan}
                formPerbaikan={formPerbaikan}
                isPerbaikanSelesai={isPerbaikanSelesai}
                formatRupiah={formatRupiah}
                onSubmit={kirimUpdatePerbaikan}
            />

            <ModalPemeliharaanTeknisi
                show={modalPemeliharaanBuka}
                onClose={tutupModalPemeliharaan}
                targetPemeliharaan={targetPemeliharaan}
                formPemeliharaan={formPemeliharaan}
                isPemeliharaanSelesai={isPemeliharaanSelesai}
                onSubmit={kirimUpdatePemeliharaan}
            />
        </AuthenticatedLayout>
    );
}
