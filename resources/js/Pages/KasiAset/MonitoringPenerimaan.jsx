import Modal from '@/Components/Modal';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import Alert from '@/Components/ui/Alert';
import Badge from '@/Components/ui/Badge';
import Card, { IsiKartu } from '@/Components/ui/Card';
import DataTable from '@/Components/ui/DataTable';
import EmptyState from '@/Components/ui/EmptyState';
import Field from '@/Components/ui/Field';
import InfoList from '@/Components/ui/InfoList';
import PageHeader from '@/Components/ui/PageHeader';
import Pagination from '@/Components/ui/Pagination';
import SearchInput from '@/Components/ui/SearchInput';
import SelectInput from '@/Components/ui/SelectInput';
import StatCard, { StatGrid } from '@/Components/ui/StatCard';
import TombolLink from '@/Components/ui/TombolLink';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';

function formatTanggal(tgl) {
    if (!tgl) return '-';
    try {
        return new Intl.DateTimeFormat('id-ID', {
            day: 'numeric',
            month: 'short',
            year: 'numeric',
        }).format(new Date(tgl));
    } catch {
        return tgl;
    }
}

export default function MonitoringPenerimaan({ daftarPenerimaan, statistik = {}, filters = {} }) {
    const { flash } = usePage().props;
    const [q, setQ] = useState(filters.q || '');
    const [statusMonitoring, setStatusMonitoring] = useState(filters.status_monitoring || '');
    const [jenisPenerimaan, setJenisPenerimaan] = useState(filters.jenis_penerimaan || '');
    const [targetItem, setTargetItem] = useState(null);
    const isFirstRender = useRef(true);

    const formMonitoring = useForm({
        status_monitoring_kasi: 'terverifikasi',
        catatan_monitoring_kasi: '',
    });

    const terapkanFilter = (keyword, st, jenis) => {
        router.get(
            route('kasi-aset.monitoring-penerimaan'),
            {
                q: keyword || undefined,
                status_monitoring: st || undefined,
                jenis_penerimaan: jenis || undefined,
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
            terapkanFilter(q, statusMonitoring, jenisPenerimaan);
        }, 350);
        return () => clearTimeout(timer);
    }, [q, statusMonitoring, jenisPenerimaan]);

    const bukaModal = (row) => {
        setTargetItem(row);
        formMonitoring.clearErrors();
        formMonitoring.setData({
            status_monitoring_kasi:
                row.status_monitoring_kasi === 'perlu_pengecekan' ? 'perlu_pengecekan' : 'terverifikasi',
            catatan_monitoring_kasi: row.catatan_monitoring_kasi || '',
        });
    };

    const simpanMonitoring = (e) => {
        e.preventDefault();
        if (!targetItem) return;

        formMonitoring.post(route('kasi-aset.monitoring-penerimaan.verifikasi', targetItem.id_penerimaan), {
            preserveScroll: true,
            onSuccess: () => setTargetItem(null),
        });
    };

    const kolom = [
        {
            judul: 'Nota & Tanggal',
            render: (r) => (
                <div>
                    <p className="font-semibold text-ink-900 font-mono text-sm">{r.nomor_nota}</p>
                    <p className="text-xs text-ink-500">{formatTanggal(r.tanggal_terima)}</p>
                </div>
            ),
        },
        {
            judul: 'Jenis & Metode Perolehan',
            render: (r) => (
                <div className="space-y-1">
                    <Badge nada={r.jenis_penerimaan === 'hibah' ? 'info' : 'netral'}>
                        {r.jenis_penerimaan === 'hibah' ? 'Hibah Langsung' : `Pengadaan (${r.pengajuan?.nomor_pengajuan || '-'})`}
                    </Badge>
                    <p className="text-xs font-semibold text-brand-700">
                        Metode: {r.metode_perolehan || '-'}
                    </p>
                </div>
            ),
        },
        {
            judul: 'Vendor / Pemberi Barang',
            render: (r) => (
                <div>
                    <p className="font-medium text-ink-900">{r.vendor?.nama_vendor || r.pemberi_barang || '-'}</p>
                    <p className="text-[11px] text-ink-500">
                        Input oleh: {r.verifikator?.nama_lengkap || 'Operator'}
                    </p>
                </div>
            ),
        },
        {
            judul: 'Barang & Kode Aset',
            render: (r) => {
                const items = r.item_penerimaan || [];
                const totalAset = items.reduce((acc, it) => acc + (it.aset?.length || 0), 0);
                return (
                    <div className="space-y-1">
                        {items.slice(0, 2).map((it, idx) => (
                            <p key={idx} className="text-xs text-ink-800">
                                • {it.nama_barang || it.item_pengadaan?.nama_barang || 'Barang'} ({it.jumlah_diterima} unit)
                            </p>
                        ))}
                        <span className="inline-block rounded bg-surface px-2 py-0.5 text-[10px] font-semibold text-ink-600 border border-line">
                            {totalAset} kode aset terdaftar
                        </span>
                    </div>
                );
            },
        },
        {
            judul: 'BAST',
            render: (r) => {
                const adaBast = r.berita_acara && r.berita_acara.length > 0;
                return (
                    <Badge nada={adaBast ? 'sukses' : 'netral'}>
                        {adaBast ? r.berita_acara[0].nomor_bast : 'Belum BAST'}
                    </Badge>
                );
            },
        },
        {
            judul: 'Status Monitoring',
            render: (r) => {
                const st = r.status_monitoring_kasi || 'menunggu';
                const nada = st === 'terverifikasi' ? 'sukses' : st === 'perlu_pengecekan' ? 'bahaya' : 'peringatan';
                const label = st === 'terverifikasi' ? 'Terverifikasi' : st === 'perlu_pengecekan' ? 'Perlu Pengecekan' : 'Menunggu Monitoring';
                return <Badge nada={nada}>{label}</Badge>;
            },
        },
        {
            judul: 'Aksi',
            className: 'text-right whitespace-nowrap',
            render: (r) => (
                <button
                    type="button"
                    onClick={() => bukaModal(r)}
                    className="inline-flex items-center rounded-lg bg-brand-50 px-3 py-1.5 text-xs font-semibold text-brand-700 hover:bg-brand-100"
                >
                    {r.status_monitoring_kasi === 'menunggu' ? 'Periksa & Verifikasi' : 'Tinjau Hasil'}
                </button>
            ),
        },
    ];

    return (
        <AuthenticatedLayout>
            <Head title="Monitoring Penerimaan Barang — Kasi Aset" />

            <PageHeader
                breadcrumb={['FTI', 'Kasi Aset', 'Monitoring penerimaan']}
                judul="Monitoring hasil input penerimaan barang"
                deskripsi="Pantau dan verifikasi hasil input penerimaan barang (Pengadaan maupun Hibah) yang dicatat oleh Operator Aset Fakultas."
            >
                <TombolLink href={route('penerimaan.index')} varian="sekunder">
                    + Input Penerimaan Langsung
                </TombolLink>
            </PageHeader>

            <div className="space-y-6">
                {flash?.status && <Alert nada="sukses">{flash.status}</Alert>}

                <StatGrid>
                    <StatCard
                        label="Menunggu monitoring"
                        nilai={String(statistik.menunggu ?? 0)}
                        keterangan="Input baru dari Operator"
                        nada="peringatan"
                    />
                    <StatCard
                        label="Terverifikasi Kasi Aset"
                        nilai={String(statistik.terverifikasi ?? 0)}
                        keterangan="Data & metode perolehan sesuai"
                        nada="sukses"
                    />
                    <StatCard
                        label="Perlu pengecekan"
                        nilai={String(statistik.perlu_pengecekan ?? 0)}
                        keterangan="Terdapat catatan koreksi"
                        nada="bahaya"
                    />
                    <StatCard
                        label="Penerimaan barang hibah"
                        nilai={String(statistik.total_hibah ?? 0)}
                        keterangan="Hibah langsung tanpa pengajuan"
                        nada="info"
                    />
                </StatGrid>

                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div className="w-full sm:max-w-xs">
                        <SearchInput
                            value={q}
                            onChange={(e) => setQ(e.target.value)}
                            placeholder="Cari nota, metode perolehan, operator..."
                        />
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        <SelectInput
                            value={jenisPenerimaan}
                            onChange={(e) => setJenisPenerimaan(e.target.value)}
                            className="text-xs"
                        >
                            <option value="">Semua jenis penerimaan</option>
                            <option value="pengadaan">Penerimaan Pengadaan</option>
                            <option value="hibah">Penerimaan Hibah Langsung</option>
                        </SelectInput>

                        <SelectInput
                            value={statusMonitoring}
                            onChange={(e) => setStatusMonitoring(e.target.value)}
                            className="text-xs"
                        >
                            <option value="">Semua status monitoring</option>
                            <option value="menunggu">Menunggu Monitoring</option>
                            <option value="terverifikasi">Terverifikasi</option>
                            <option value="perlu_pengecekan">Perlu Pengecekan</option>
                        </SelectInput>
                    </div>
                </div>

                <Card>
                    <DataTable
                        kolom={kolom}
                        baris={daftarPenerimaan?.data || []}
                        kunciBaris="id_penerimaan"
                        kosong={
                            <EmptyState
                                judul="Belum ada data penerimaan barang"
                                deskripsi="Hasil input penerimaan barang oleh Operator akan tampil secara otomatis di halaman ini."
                            />
                        }
                    />
                    {daftarPenerimaan && (
                        <Pagination
                            links={daftarPenerimaan.links}
                            from={daftarPenerimaan.from}
                            to={daftarPenerimaan.to}
                            total={daftarPenerimaan.total}
                        />
                    )}
                </Card>
            </div>

            <Modal show={Boolean(targetItem)} onClose={() => setTargetItem(null)} maxWidth="2xl">
                {targetItem && (
                    <form onSubmit={simpanMonitoring} className="max-h-[85vh] overflow-y-auto p-6 space-y-5">
                        <div className="border-b border-line pb-4">
                            <h3 className="text-lg font-bold text-ink-900">
                                Monitoring Penerimaan: {targetItem.nomor_nota}
                            </h3>
                            <p className="text-xs text-ink-500">
                                Diinput oleh {targetItem.verifikator?.nama_lengkap || 'Operator'} pada {formatTanggal(targetItem.tanggal_terima)}
                            </p>
                        </div>

                        <InfoList
                            item={[
                                {
                                    label: 'Jenis penerimaan',
                                    nilai:
                                        targetItem.jenis_penerimaan === 'hibah'
                                            ? 'Barang Hibah Langsung (Tanpa Pengajuan)'
                                            : `Pengadaan (${targetItem.pengajuan?.nomor_pengajuan || '-'})`,
                                },
                                { label: 'Metode perolehan', nilai: targetItem.metode_perolehan || '-' },
                                {
                                    label: 'Vendor / Pemberi barang',
                                    nilai: targetItem.vendor?.nama_vendor || targetItem.pemberi_barang || '-',
                                },
                                { label: 'Catatan penerimaan', nilai: targetItem.catatan || '-' },
                            ]}
                        />

                        <div className="space-y-2">
                            <p className="text-xs font-bold uppercase tracking-wider text-ink-600">
                                Rincian Barang & Kode Inventaris Terdaftar
                            </p>
                            {(targetItem.item_penerimaan || []).map((it, idx) => (
                                <div key={idx} className="rounded-lg border border-line bg-surface/60 p-3 text-xs space-y-1.5">
                                    <div className="flex items-center justify-between">
                                        <span className="font-semibold text-ink-900">
                                            {it.nama_barang || it.item_pengadaan?.nama_barang || 'Barang'}
                                        </span>
                                        <Badge nada="info">{it.jumlah_diterima} unit ({it.hasil_verifikasi})</Badge>
                                    </div>
                                    <p className="text-ink-600">
                                        Spesifikasi: {it.spesifikasi_diterima || it.item_pengadaan?.spesifikasi || '-'}
                                    </p>
                                    {it.aset && it.aset.length > 0 && (
                                        <div className="flex flex-wrap gap-1 pt-1">
                                            {it.aset.map((a) => (
                                                <span
                                                    key={a.id_aset}
                                                    className="rounded bg-brand-50 px-2 py-0.5 font-mono text-[11px] font-semibold text-brand-700"
                                                >
                                                    {a.kode_aset}
                                                </span>
                                            ))}
                                        </div>
                                    )}
                                </div>
                            ))}
                        </div>

                        <Field label="Keputusan monitoring Kasi Aset">
                            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <label
                                    className={`flex cursor-pointer items-start gap-3 rounded-lg border p-3 transition ${
                                        formMonitoring.data.status_monitoring_kasi === 'terverifikasi'
                                            ? 'border-brand-600 bg-brand-50/50'
                                            : 'border-line hover:bg-surface'
                                    }`}
                                >
                                    <input
                                        type="radio"
                                        name="status_monitoring_kasi"
                                        value="terverifikasi"
                                        checked={formMonitoring.data.status_monitoring_kasi === 'terverifikasi'}
                                        onChange={(e) => formMonitoring.setData('status_monitoring_kasi', e.target.value)}
                                        className="mt-0.5 text-brand-600 focus:ring-brand-600"
                                    />
                                    <div>
                                        <p className="text-sm font-semibold text-ink-900">Terverifikasi Sesuai</p>
                                        <p className="text-xs text-ink-500">Data barang, metode perolehan, dan registrasi aset sudah tepat.</p>
                                    </div>
                                </label>

                                <label
                                    className={`flex cursor-pointer items-start gap-3 rounded-lg border p-3 transition ${
                                        formMonitoring.data.status_monitoring_kasi === 'perlu_pengecekan'
                                            ? 'border-bahaya-600 bg-bahaya-50/50'
                                            : 'border-line hover:bg-surface'
                                    }`}
                                >
                                    <input
                                        type="radio"
                                        name="status_monitoring_kasi"
                                        value="perlu_pengecekan"
                                        checked={formMonitoring.data.status_monitoring_kasi === 'perlu_pengecekan'}
                                        onChange={(e) => formMonitoring.setData('status_monitoring_kasi', e.target.value)}
                                        className="mt-0.5 text-bahaya-600 focus:ring-bahaya-600"
                                    />
                                    <div>
                                        <p className="text-sm font-semibold text-ink-900">Perlu Pengecekan Ulang</p>
                                        <p className="text-xs text-ink-500">Beri catatan koreksi untuk ditindaklanjuti Operator.</p>
                                    </div>
                                </label>
                            </div>
                        </Field>

                        <Field
                            label="Catatan monitoring Kasi Aset"
                            error={formMonitoring.errors.catatan_monitoring_kasi}
                        >
                            <textarea
                                rows={2}
                                value={formMonitoring.data.catatan_monitoring_kasi}
                                onChange={(e) => formMonitoring.setData('catatan_monitoring_kasi', e.target.value)}
                                placeholder="Tuliskan catatan hasil monitoring atau instruksi pengecekan..."
                                className="w-full rounded-lg border-line text-sm text-ink-900 focus:border-brand-600 focus:ring-brand-600"
                            />
                        </Field>

                        <div className="flex justify-end gap-2 border-t border-line pt-4">
                            <SecondaryButton type="button" onClick={() => setTargetItem(null)}>
                                Batal
                            </SecondaryButton>
                            <PrimaryButton type="submit" disabled={formMonitoring.processing}>
                                Simpan Hasil Monitoring
                            </PrimaryButton>
                        </div>
                    </form>
                )}
            </Modal>
        </AuthenticatedLayout>
    );
}
