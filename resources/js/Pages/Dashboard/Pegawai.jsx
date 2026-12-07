import Alert from '@/Components/ui/Alert';
import Card, { IsiKartu } from '@/Components/ui/Card';
import DataTable from '@/Components/ui/DataTable';
import EmptyState from '@/Components/ui/EmptyState';
import InfoList from '@/Components/ui/InfoList';
import PageHeader from '@/Components/ui/PageHeader';
import Pagination from '@/Components/ui/Pagination';
import StatCard, { StatGrid } from '@/Components/ui/StatCard';
import StatusText from '@/Components/ui/StatusText';
import TautanAksi from '@/Components/ui/TautanAksi';
import Timeline from '@/Components/ui/Timeline';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, usePage } from '@inertiajs/react';

export default function Pegawai({ judul, deskripsi, banner, kpi, aset, aktivitas, layanan }) {
    const { auth } = usePage().props;
    const semuaPeran = auth?.user?.semua_peran ?? [];
    const isKepalaUnit = semuaPeran.includes('Kepala Unit');
    const bisaUsulanPegawai = semuaPeran.includes('Pegawai/Dosen') && !isKepalaUnit;
    const kolom = [
        { kunci: 'kode', judul: 'Kode aset', className: 'font-semibold' },
        { kunci: 'nama', judul: 'Nama aset' },
        { kunci: 'lokasi', judul: 'Lokasi' },
        { judul: 'Kondisi', render: (b) => <StatusText nada={b.nada}>{b.kondisi}</StatusText> },
        { judul: 'Aksi', render: (b) => <TautanAksi href={b.href}>{b.aksi}</TautanAksi> },
    ];

    return (
        <AuthenticatedLayout>
            <Head title="Dashboard Pribadi" />

            <PageHeader breadcrumb={['FTI', 'Dashboard Pribadi']} judul={judul} deskripsi={deskripsi}>
                {bisaUsulanPegawai && <TautanAksi href={route('pegawai.usulan')}>+ Usulkan aset ke Kepala Unit</TautanAksi>}
            </PageHeader>

            {banner && <Alert nada={banner.nada} className="mb-6">{banner.teks}</Alert>}

            <StatGrid>
                {kpi.map((k) => (
                    <StatCard key={k.label} {...k} />
                ))}
            </StatGrid>

            <Card
                judul="Aset pribadi saya"
                tautan={{ label: 'Lihat semua aset', href: route('pegawai.aset') }}
                className="mt-6"
            >
                <div className="pt-3">
                    <DataTable
                        kolom={kolom}
                        baris={aset.baris}
                        kunciBaris="kode"
                        kosong={
                            <EmptyState
                                judul="Belum ada aset atas nama Anda"
                                deskripsi="Aset yang ditetapkan sebagai tanggung jawab pribadi Anda oleh Operator akan tampil di sini."
                            />
                        }
                    />
                </div>
                {aset.baris.length > 0 && <Pagination from={1} to={aset.baris.length} total={aset.total} />}
            </Card>

            <div className="mt-6 grid gap-6 lg:grid-cols-2">
                <Card judul="Aktivitas inventaris">
                    <IsiKartu>
                        <Timeline item={aktivitas} kosong="Belum ada aktivitas inventaris tercatat." />
                    </IsiKartu>
                </Card>
                <Card judul="Informasi layanan aset" className="self-start">
                    <IsiKartu>
                        <InfoList item={layanan} />
                    </IsiKartu>
                </Card>
            </div>
        </AuthenticatedLayout>
    );
}
