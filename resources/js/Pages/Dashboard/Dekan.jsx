import Alert from '@/Components/ui/Alert';
import BarChart from '@/Components/ui/BarChart';
import Card, { IsiKartu } from '@/Components/ui/Card';
import DataTable from '@/Components/ui/DataTable';
import PageHeader from '@/Components/ui/PageHeader';
import ProgressList from '@/Components/ui/ProgressList';
import StatCard, { StatGrid } from '@/Components/ui/StatCard';
import StatusText from '@/Components/ui/StatusText';
import TautanAksi from '@/Components/ui/TautanAksi';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head } from '@inertiajs/react';

export default function Dekan({ judul, deskripsi, banner, kpi, grafik, kondisi, persetujuan = [] }) {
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
            <Head title="Dashboard Dekan" />

            <PageHeader breadcrumb={['FTI', 'Dashboard Dekan']} judul={judul} deskripsi={deskripsi} />

            {banner && <Alert nada={banner.nada} className="mb-6">{banner.teks}</Alert>}

            <StatGrid>
                {kpi.map((k) => (
                    <StatCard key={k.label} {...k} />
                ))}
            </StatGrid>

            <div className="mt-6 grid gap-6 lg:grid-cols-3">
                <Card judul="Perolehan dan penyusutan" deskripsi="Ringkasan aset fakultas" className="lg:col-span-2">
                    <IsiKartu>
                        <BarChart data={grafik.data} namaA={grafik.seriA} namaB={grafik.seriB} satuan={grafik.satuan} />
                    </IsiKartu>
                </Card>

                <Card judul="Kondisi aset" className="self-start">
                    <IsiKartu>
                        <ProgressList item={kondisi} />
                    </IsiKartu>
                </Card>
            </div>

            <Card
                judul="Antrean persetujuan umum Dekan"
                deskripsi="Usulan yang baru diajukan dan menunggu persetujuan awal sebelum diteruskan ke Wakil Dekan II"
                tautan={{ label: 'Buka semua persetujuan', href: route('dekan.persetujuan') }}
                className="mt-6"
            >
                <div className="pt-3">
                    <DataTable kolom={kolom} baris={persetujuan} kunciBaris="nomor" />
                </div>
            </Card>
        </AuthenticatedLayout>
    );
}
