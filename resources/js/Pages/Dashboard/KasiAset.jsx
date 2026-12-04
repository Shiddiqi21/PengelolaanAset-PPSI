import Alert from '@/Components/ui/Alert';
import Card from '@/Components/ui/Card';
import DataTable from '@/Components/ui/DataTable';
import EmptyState from '@/Components/ui/EmptyState';
import PageHeader from '@/Components/ui/PageHeader';
import StatCard, { StatGrid } from '@/Components/ui/StatCard';
import StatusText from '@/Components/ui/StatusText';
import TautanAksi from '@/Components/ui/TautanAksi';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head } from '@inertiajs/react';

export default function KasiAset({ judul, deskripsi, banner, kpi, antrean, penerimaanTerbaru = [] }) {
    const kolomAntrean = [
        { kunci: 'nomor', judul: 'Nomor pengajuan', className: 'font-semibold' },
        { kunci: 'jenis', judul: 'Jenis / perihal' },
        { kunci: 'pemohon', judul: 'Pemohon' },
        { kunci: 'tanggal', judul: 'Tanggal' },
        { judul: 'Status', render: (b) => <StatusText nada={b.nada}>{b.status}</StatusText> },
        { judul: 'Aksi', render: (b) => <TautanAksi href={b.href}>{b.aksi}</TautanAksi> },
    ];

    const kolomPenerimaan = [
        { kunci: 'nomor_nota', judul: 'Nomor Nota', className: 'font-semibold font-mono text-xs' },
        { kunci: 'nomor_pengajuan', judul: 'Pengajuan', className: 'font-mono text-xs' },
        { kunci: 'vendor', judul: 'Vendor' },
        { kunci: 'operator', judul: 'Diinput Operator' },
        { kunci: 'tanggal', judul: 'Tanggal Terima' },
    ];

    return (
        <AuthenticatedLayout>
            <Head title="Dashboard Kasi Aset & Keuangan" />

            <PageHeader breadcrumb={['FTI', 'Dashboard Kasi Aset & Keuangan']} judul={judul} deskripsi={deskripsi} />

            {banner && <Alert nada={banner.nada} className="mb-6">{banner.teks}</Alert>}

            <StatGrid>
                {kpi.map((k) => (
                    <StatCard key={k.label} {...k} />
                ))}
            </StatGrid>

            <Card
                judul="Antrean disposisi dari Kepala Kantor"
                deskripsi="Usulan yang siap didisposisikan ke Operator Aset untuk eksekusi lapangan"
                tautan={{ label: 'Buka disposisi pengajuan', href: route('kasi-aset.pengajuan') }}
                className="mt-6"
            >
                <div className="pt-3">
                    <DataTable
                        kolom={kolomAntrean}
                        baris={antrean?.baris || []}
                        kunciBaris="nomor"
                        kosong={<EmptyState judul="Tidak ada antrean disposisi" deskripsi="Semua disposisi dari Kepala Kantor telah ditindaklanjuti." />}
                    />
                </div>
            </Card>

            <Card
                judul="Monitoring hasil inputan penerimaan Operator Aset"
                deskripsi="Catatan penerimaan barang dan registrasi aset terbaru oleh Operator"
                tautan={{ label: 'Lihat monitoring lengkap', href: route('kasi-aset.monitoring-penerimaan') }}
                className="mt-6"
            >
                <div className="pt-3">
                    <DataTable
                        kolom={kolomPenerimaan}
                        baris={penerimaanTerbaru}
                        kunciBaris="id_penerimaan"
                        kosong={<EmptyState judul="Belum ada data penerimaan" deskripsi="Hasil inputan penerimaan barang oleh Operator Aset akan tampil di sini." />}
                    />
                </div>
            </Card>
        </AuthenticatedLayout>
    );
}
