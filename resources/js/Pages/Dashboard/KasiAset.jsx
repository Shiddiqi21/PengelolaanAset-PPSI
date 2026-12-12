import Badge from '@/Components/ui/Badge';
import Card, { IsiKartu } from '@/Components/ui/Card';
import DataTable from '@/Components/ui/DataTable';
import EmptyState from '@/Components/ui/EmptyState';
import PageHeader from '@/Components/ui/PageHeader';
import ProgressList from '@/Components/ui/ProgressList';
import StatCard, { StatGrid } from '@/Components/ui/StatCard';
import TautanAksi from '@/Components/ui/TautanAksi';
import TombolLink from '@/Components/ui/TombolLink';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head } from '@inertiajs/react';

export default function KasiAset({
    judul,
    deskripsi,
    kpi = [],
    penerimaanTerbaru = [],
    disposisiTerbaru = [],
    kondisi = [],
}) {
    const kolomMonitoring = [
        {
            judul: 'Nota & Tanggal',
            render: (r) => (
                <div>
                    <p className="font-mono text-xs font-bold text-ink-900">{r.nomor_nota}</p>
                    <p className="text-[11px] text-ink-500">{r.tanggal}</p>
                </div>
            ),
        },
        {
            judul: 'Jenis & Metode Perolehan',
            render: (r) => (
                <div>
                    <Badge nada={r.jenis === 'Hibah Langsung' ? 'info' : 'netral'}>{r.jenis}</Badge>
                    <p className="mt-0.5 text-[11px] font-semibold text-brand-700">{r.metode_perolehan}</p>
                </div>
            ),
        },
        {
            judul: 'Sumber / Operator',
            render: (r) => (
                <div>
                    <p className="text-xs font-medium text-ink-900">{r.sumber}</p>
                    <p className="text-[11px] text-ink-500">Input: {r.operator}</p>
                </div>
            ),
        },
        {
            judul: 'Status',
            render: (r) => (
                <Badge
                    nada={
                        r.status_monitoring === 'terverifikasi'
                            ? 'sukses'
                            : r.status_monitoring === 'perlu_pengecekan'
                              ? 'bahaya'
                              : 'peringatan'
                    }
                >
                    {r.status_monitoring === 'terverifikasi'
                        ? 'Terverifikasi'
                        : r.status_monitoring === 'perlu_pengecekan'
                          ? 'Perlu Cek'
                          : 'Menunggu'}
                </Badge>
            ),
        },
    ];

    const kolomDisposisi = [
        { kunci: 'nomor_pengajuan', judul: 'Nomor', className: 'font-mono text-xs font-bold text-ink-900' },
        {
            judul: 'Unit & Jenis',
            render: (d) => (
                <div>
                    <p className="text-xs font-semibold text-ink-900">{d.jenis}</p>
                    <p className="text-[11px] text-ink-500">{d.unit}</p>
                </div>
            ),
        },
        {
            judul: 'Aksi',
            className: 'text-right',
            render: () => <TautanAksi href={route('kasi-aset.disposisi')}>Disposisi</TautanAksi>,
        },
    ];

    return (
        <AuthenticatedLayout>
            <Head title="Dashboard Kasi Aset" />

            <PageHeader breadcrumb={['FTI', 'Dashboard Kasi Aset']} judul={judul} deskripsi={deskripsi}>
                <div className="flex flex-wrap items-center gap-2">
                    <TombolLink href={route('kasi-aset.disposisi')} varian="sekunder">
                        Disposisi Pengajuan
                    </TombolLink>
                    <TombolLink href={route('perbaikan.index', { tab: 'tindak_lanjut' })} varian="sekunder">
                        Tindak Lanjut Perbaikan
                    </TombolLink>
                    <TombolLink href={route('pemeliharaan.index', { tab: 'tindak_lanjut' })} varian="sekunder">
                        Tindak Lanjut Pemeliharaan
                    </TombolLink>
                    <TombolLink href={route('kasi-aset.monitoring-penerimaan')}>
                        Monitoring Penerimaan
                    </TombolLink>
                </div>
            </PageHeader>

            <StatGrid>
                {kpi.map((k) => (
                    <StatCard key={k.label} {...k} />
                ))}
            </StatGrid>

            <div className="mt-6 grid gap-6 lg:grid-cols-12">
                <Card
                    judul="Monitoring hasil input penerimaan barang terbaru"
                    tautan={{ label: 'Buka semua monitoring', href: route('kasi-aset.monitoring-penerimaan') }}
                    className="lg:col-span-7"
                >
                    <div className="pt-3">
                        <DataTable
                            kolom={kolomMonitoring}
                            baris={penerimaanTerbaru}
                            kunciBaris="id_penerimaan"
                            kosong={
                                <EmptyState
                                    judul="Belum ada input penerimaan barang"
                                    deskripsi="Input penerimaan pengadaan dan barang hibah dari Operator akan muncul di sini."
                                />
                            }
                        />
                    </div>
                </Card>

                <div className="space-y-6 lg:col-span-5">
                    <Card
                        judul="Pengajuan menunggu disposisi ke Operator"
                        tautan={{ label: 'Buka disposisi', href: route('kasi-aset.disposisi') }}
                    >
                        <div className="pt-3">
                            <DataTable
                                kolom={kolomDisposisi}
                                baris={disposisiTerbaru}
                                kunciBaris="id_pengajuan"
                                kosong={
                                    <EmptyState
                                        judul="Tidak ada antrean disposisi"
                                        deskripsi="Semua pengajuan dari Kepala Kantor sudah didisposisikan."
                                    />
                                }
                            />
                        </div>
                    </Card>

                    <Card judul="Kondisi inventaris fakultas">
                        <IsiKartu>
                            <ProgressList item={kondisi} />
                        </IsiKartu>
                    </Card>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
