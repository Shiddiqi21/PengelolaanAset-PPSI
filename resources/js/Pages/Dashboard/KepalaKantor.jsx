import Alert from '@/Components/ui/Alert';
import Card, { IsiKartu } from '@/Components/ui/Card';
import DataTable from '@/Components/ui/DataTable';
import EmptyState from '@/Components/ui/EmptyState';
import PageHeader from '@/Components/ui/PageHeader';
import Pagination from '@/Components/ui/Pagination';
import StatCard, { StatGrid } from '@/Components/ui/StatCard';
import StatusText from '@/Components/ui/StatusText';
import TautanAksi from '@/Components/ui/TautanAksi';
import Timeline from '@/Components/ui/Timeline';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head } from '@inertiajs/react';

export default function KepalaKantor({ judul, deskripsi, kpi, banner, pemeriksaan, aktivitas, agenda }) {
    const kolom = [
        { kunci: 'nomor', judul: 'Nomor pengajuan', className: 'font-semibold' },
        { kunci: 'jenis', judul: 'Jenis / perihal' },
        { kunci: 'pemohon', judul: 'Kepala Unit' },
        { kunci: 'tanggal', judul: 'Tanggal' },
        { judul: 'Status', render: (b) => <StatusText nada={b.nada}>{b.status}</StatusText> },
        { judul: 'Aksi', render: (b) => <TautanAksi href={b.href}>{b.aksi}</TautanAksi> },
    ];

    return (
        <AuthenticatedLayout>
            <Head title="Dashboard kepala kantor" />

            <PageHeader breadcrumb={['FTI', 'Dashboard']} judul={judul} deskripsi={deskripsi} />

            <StatGrid>
                {kpi.map((k) => (
                    <StatCard key={k.label} {...k} />
                ))}
            </StatGrid>

            {banner && <Alert nada={banner.nada} className="mt-6">{banner.teks}</Alert>}

            <Card
                judul="Prioritas konfirmasi"
                deskripsi="Pengajuan hasil verifikasi Wakil Dekan II"
                tautan={{ label: 'Buka daftar pengajuan', href: route('kepala-kantor.pengajuan') }}
                className="mt-6"
            >
                <div className="pt-3">
                    <DataTable
                        kolom={kolom}
                        baris={pemeriksaan.baris}
                        kunciBaris="nomor"
                        kosong={
                            <EmptyState
                                judul="Belum ada pengajuan masuk"
                                deskripsi="Pengajuan yang telah diverifikasi Wakil Dekan II akan muncul di sini."
                            />
                        }
                    />
                </div>
                {pemeriksaan.baris.length > 0 && (
                    <Pagination from={1} to={pemeriksaan.baris.length} total={pemeriksaan.total} />
                )}
            </Card>

            <div className="mt-6 grid gap-6 lg:grid-cols-2">
                <Card judul="Aktivitas konfirmasi">
                    <IsiKartu>
                        <Timeline item={aktivitas} kosong="Belum ada aktivitas konfirmasi tercatat." />
                    </IsiKartu>
                </Card>
                <Card judul="Agenda pemeliharaan aset">
                    <IsiKartu>
                        <Timeline item={agenda} kosong="Belum ada jadwal pemeliharaan terdekat." />
                    </IsiKartu>
                </Card>
            </div>
        </AuthenticatedLayout>
    );
}
