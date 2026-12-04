import Badge from '@/Components/ui/Badge';
import Card from '@/Components/ui/Card';
import DataTable from '@/Components/ui/DataTable';
import EmptyState from '@/Components/ui/EmptyState';
import PageHeader from '@/Components/ui/PageHeader';
import Pagination from '@/Components/ui/Pagination';
import SearchInput from '@/Components/ui/SearchInput';
import SelectInput from '@/Components/ui/SelectInput';
import StatCard, { StatGrid } from '@/Components/ui/StatCard';
import TabNav from '@/Components/ui/TabNav';
import TautanAksi from '@/Components/ui/TautanAksi';
import TombolLink from '@/Components/ui/TombolLink';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';

function formatRupiah(angka) {
    if (!angka || angka === 0) return '-';
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: 0,
        maximumFractionDigits: 0,
    }).format(angka);
}

export default function DekanIndex({ daftarPersetujuan, statistik, tabAktif, filters }) {
    const [q, setQ] = useState(filters.q || '');
    const [jenis, setJenis] = useState(filters.jenis || '');
    const isFirstRender = useRef(true);

    const terapkanFilter = (tabBaru, pencarian, filterJenis) => {
        router.get(
            route('dekan.persetujuan'),
            {
                tab: tabBaru || undefined,
                q: pencarian || undefined,
                jenis: filterJenis || undefined,
            },
            { preserveState: true, preserveScroll: true, replace: true }
        );
    };

    useEffect(() => {
        if (isFirstRender.current) {
            isFirstRender.current = false;
            return;
        }
        const timer = setTimeout(() => terapkanFilter(tabAktif, q, jenis), 350);
        return () => clearTimeout(timer);
    }, [q, jenis]);

    const kolom = [
        { kunci: 'nomor_pengajuan', judul: 'Nomor Pengajuan', className: 'font-semibold font-mono text-ink-900 whitespace-nowrap' },
        { judul: 'Jenis', render: (b) => <Badge nada="netral">{b.jenis_label}</Badge> },
        {
            judul: 'Pemohon & Unit',
            render: (b) => (
                <div>
                    <p className="font-medium text-ink-900">{b.pemohon_nama}</p>
                    <p className="text-xs text-ink-500">{b.unit_nama}</p>
                </div>
            ),
        },
        { kunci: 'keterangan_singkat', judul: 'Perihal', className: 'max-w-xs truncate text-xs text-ink-700' },
        {
            judul: 'Estimasi Nilai',
            render: (b) =>
                ['mutasi', 'penghapusan', 'perbaikan'].includes(b.jenis_pengajuan) ? (
                    <span className="text-xs text-ink-400">-</span>
                ) : (
                    <span className="font-medium text-ink-900">{formatRupiah(b.total_estimasi)}</span>
                ),
        },
        { judul: 'Status', render: (b) => <Badge nada={b.status_nada}>{b.status_label}</Badge> },
        {
            judul: 'Aksi',
            className: 'text-right whitespace-nowrap',
            render: (b) => (
                <TautanAksi href={route('dekan.persetujuan.show', b.id_pengajuan)}>
                    {b.status === 'diajukan' ? 'Tinjau & Setujui →' : 'Detail →'}
                </TautanAksi>
            ),
        },
    ];

    return (
        <AuthenticatedLayout>
            <Head title="Persetujuan Dekan" />

            <PageHeader
                breadcrumb={['FTI', 'Persetujuan Dekan']}
                judul="Persetujuan umum Dekan"
                deskripsi="Usulan pengajuan aset masuk ke Dekan terlebih dahulu sebelum diteruskan ke Wakil Dekan II."
            >
                <TombolLink href={route('dekan.pengadaan')}>
                    + Buat Pengajuan Pengadaan
                </TombolLink>
            </PageHeader>

            <StatGrid className="mb-6">
                <StatCard label="Menunggu Dekan" nilai={String(statistik.menunggu)} keterangan="Usulan baru masuk" nada="peringatan" />
                <StatCard label="Disetujui Dekan" nilai={String(statistik.disetujui)} keterangan="Diteruskan ke WD II" nada="sukses" />
                <StatCard label="Ditolak" nilai={String(statistik.ditolak)} keterangan="Tidak disetujui" nada="bahaya" />
                <StatCard label="Total Usulan" nilai={String(statistik.total)} keterangan="Seluruh usulan aktif" nada="info" />
            </StatGrid>

            <div className="space-y-4">
                <TabNav
                    tab={[
                        {
                            label: 'Menunggu persetujuan Dekan',
                            href: route('dekan.persetujuan', { tab: 'menunggu', ...(q ? { q } : {}), ...(jenis ? { jenis } : {}) }),
                            aktif: tabAktif === 'menunggu',
                        },
                        {
                            label: 'Riwayat keputusan',
                            href: route('dekan.persetujuan', { tab: 'riwayat', ...(q ? { q } : {}), ...(jenis ? { jenis } : {}) }),
                            aktif: tabAktif === 'riwayat',
                        },
                        {
                            label: 'Semua usulan',
                            href: route('dekan.persetujuan', { tab: 'semua', ...(q ? { q } : {}), ...(jenis ? { jenis } : {}) }),
                            aktif: tabAktif === 'semua',
                        },
                    ]}
                />

                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div className="w-full sm:max-w-xs">
                        <SearchInput value={q} onChange={(e) => setQ(e.target.value)} placeholder="Cari nomor, perihal, atau pemohon..." />
                    </div>
                    <SelectInput value={jenis} onChange={(e) => setJenis(e.target.value)} className="text-xs">
                        <option value="">Semua jenis pengajuan</option>
                        <option value="pengadaan">Pengadaan</option>
                        <option value="perbaikan">Perbaikan</option>
                        <option value="mutasi">Mutasi</option>
                        <option value="penghapusan">Pengembalian &amp; Penghapusan</option>
                        <option value="pengembalian">Pengembalian</option>
                    </SelectInput>
                </div>

                <Card>
                    <DataTable
                        kolom={kolom}
                        baris={daftarPersetujuan.data}
                        kunciBaris="id_pengajuan"
                        kosong={<EmptyState judul="Belum ada pengajuan" deskripsi="Tidak ada pengajuan pada tab ini." />}
                    />
                    <Pagination
                        links={daftarPersetujuan.links}
                        from={daftarPersetujuan.from}
                        to={daftarPersetujuan.to}
                        total={daftarPersetujuan.total}
                    />
                </Card>
            </div>
        </AuthenticatedLayout>
    );
}
