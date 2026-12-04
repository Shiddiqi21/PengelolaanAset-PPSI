import Alert from '@/Components/ui/Alert';
import Badge from '@/Components/ui/Badge';
import Card from '@/Components/ui/Card';
import DataTable from '@/Components/ui/DataTable';
import EmptyState from '@/Components/ui/EmptyState';
import PageHeader from '@/Components/ui/PageHeader';
import Pagination from '@/Components/ui/Pagination';
import SearchInput from '@/Components/ui/SearchInput';
import StatCard, { StatGrid } from '@/Components/ui/StatCard';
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

export default function MonitoringPenerimaan({ progresPengadaan, daftarPenerimaan, statistik, filters }) {
    const [q, setQ] = useState(filters.q || '');
    const isFirstRender = useRef(true);

    useEffect(() => {
        if (isFirstRender.current) {
            isFirstRender.current = false;
            return;
        }
        const timer = setTimeout(() => {
            router.get(
                route('kasi-aset.monitoring-penerimaan'),
                { q: q || undefined },
                { preserveState: true, preserveScroll: true, replace: true }
            );
        }, 350);
        return () => clearTimeout(timer);
    }, [q]);

    const kolomProgres = [
        { kunci: 'nomor_pengajuan', judul: 'Nomor Pengadaan', className: 'font-semibold font-mono text-xs whitespace-nowrap' },
        {
            judul: 'Perihal & Unit',
            render: (b) => (
                <div>
                    <p className="font-medium text-ink-900">{b.perihal}</p>
                    <p className="text-xs text-ink-500">{b.unit_nama} • {b.pemohon_nama}</p>
                </div>
            ),
        },
        {
            judul: 'Realisasi Penerimaan',
            render: (b) => (
                <div className="min-w-[140px]">
                    <div className="flex items-center justify-between text-xs font-medium">
                        <span>{b.total_diterima} / {b.total_diusulkan} unit</span>
                        <span className="text-brand-700">{b.persen_realisasi}%</span>
                    </div>
                    <div className="mt-1 h-1.5 w-full rounded-full bg-line">
                        <div className="h-1.5 rounded-full bg-brand-600" style={{ width: `${b.persen_realisasi}%` }} />
                    </div>
                </div>
            ),
        },
        {
            judul: 'Estimasi',
            render: (b) => <span className="text-xs font-medium text-ink-800">{formatRupiah(b.total_estimasi)}</span>,
        },
        { judul: 'Status', render: (b) => <Badge nada={b.status_nada}>{b.status_label}</Badge> },
    ];

    const kolomPenerimaan = [
        { kunci: 'nomor_nota', judul: 'Nomor Nota', className: 'font-semibold font-mono text-xs whitespace-nowrap' },
        { kunci: 'tanggal_terima', judul: 'Tgl Terima', className: 'whitespace-nowrap text-xs text-ink-600' },
        {
            judul: 'Pengajuan & Unit',
            render: (b) => (
                <div>
                    <p className="font-mono text-xs font-semibold text-ink-900">{b.nomor_pengajuan}</p>
                    <p className="text-xs text-ink-500">{b.unit_nama}</p>
                </div>
            ),
        },
        {
            judul: 'Metode & Sumber',
            render: (b) => (
                <div className="space-y-0.5 text-xs">
                    <Badge nada={b.metode_perolehan === 'hibah' ? 'sukses' : 'info'}>
                        {b.metode_label || b.metode_perolehan}
                    </Badge>
                    <p className="text-[11px] text-ink-600">{b.vendor_nama}</p>
                </div>
            ),
        },
        { kunci: 'operator_nama', judul: 'Diinput Operator', className: 'text-xs font-medium' },
        {
            judul: 'Hasil Inputan',
            render: (b) => (
                <div className="text-xs">
                    <p className="font-semibold text-ink-900">{b.total_unit_diterima} unit diterima</p>
                    <p className="text-[11px] text-ink-500">{b.total_aset_teregistrasi} aset teregistrasi NUP</p>
                </div>
            ),
        },
        {
            judul: 'Verifikasi, Bukti & BAST',
            render: (b) => (
                <div className="flex flex-col gap-1">
                    <Badge nada={b.ada_ketidaksesuaian ? 'peringatan' : 'sukses'}>
                        {b.ada_ketidaksesuaian ? 'Ada catatan selisih' : 'Sesuai spesifikasi'}
                    </Badge>
                    {b.dokumen_bukti_url && (
                        <a
                            href={b.dokumen_bukti_url}
                            target="_blank"
                            rel="noreferrer"
                            className="text-[11px] font-semibold text-brand-700 hover:underline"
                        >
                            Unduh Bukti Nota/Hibah ↗
                        </a>
                    )}
                    {b.punya_bast ? (
                        <span className="text-[11px] font-mono text-brand-700">{b.nomor_bast}</span>
                    ) : (
                        <span className="text-[11px] text-ink-400">Belum ada BAST</span>
                    )}
                </div>
            ),
        },
    ];

    return (
        <AuthenticatedLayout>
            <Head title="Monitoring Penerimaan & Pengadaan" />

            <PageHeader
                breadcrumb={['FTI', 'Kasi Aset & Keuangan', 'Monitoring Penerimaan']}
                judul="Monitoring penerimaan & pengadaan lapangan"
                deskripsi="Pantau hasil inputan penerimaan barang oleh Operator Aset serta progres realisasi pengadaan lapangan."
            />

            <Alert nada="info" className="mb-6">
                Halaman ini khusus untuk <strong>monitoring oleh Kasi Aset &amp; Keuangan</strong>. Input data penerimaan fisik barang dan distribusi dilakukan oleh <strong>Operator Aset Fakultas</strong>.
            </Alert>

            <StatGrid className="mb-6">
                <StatCard label="Menunggu Disposisi" nilai={String(statistik.menunggu_disposisi)} keterangan="Antrean dari Kepala Kantor" nada="peringatan" />
                <StatCard label="Pengadaan Berjalan" nilai={String(statistik.pengadaan_berjalan)} keterangan="Eksekusi pengadaan lapangan" nada="info" />
                <StatCard label="Total Nota Penerimaan" nilai={String(statistik.total_penerimaan)} keterangan="Hasil inputan Operator Aset" nada="sukses" />
                <StatCard label="Aset Teregistrasi" nilai={String(statistik.aset_teregistrasi)} keterangan="Unit sudah tercatat NUP" nada="sukses" />
            </StatGrid>

            <div className="space-y-6">
                <Card
                    judul="Progres realisasi pengadaan lapangan"
                    deskripsi="Perbandingan jumlah barang yang diusulkan dengan hasil penerimaan yang diinput Operator Aset."
                >
                    <DataTable
                        kolom={kolomProgres}
                        baris={progresPengadaan}
                        kunciBaris="id_pengajuan"
                        kosong={<EmptyState judul="Belum ada pengadaan berjalan" deskripsi="Pengadaan yang sudah didisposisikan ke Operator akan tampil di sini." />}
                    />
                </Card>

                <Card
                    judul="Riwayat hasil inputan penerimaan Operator Aset"
                    deskripsi="Detail nota penerimaan, vendor, operator penginput, dan status BAST."
                >
                    <div className="px-6 pb-3 pt-4">
                        <div className="w-full sm:max-w-xs">
                            <SearchInput value={q} onChange={(e) => setQ(e.target.value)} placeholder="Cari nomor nota, pengajuan, atau vendor..." />
                        </div>
                    </div>
                    <DataTable
                        kolom={kolomPenerimaan}
                        baris={daftarPenerimaan.data}
                        kunciBaris="id_penerimaan"
                        kosong={<EmptyState judul="Belum ada data penerimaan" deskripsi="Belum ada nota penerimaan barang yang diinput Operator." />}
                    />
                    <Pagination
                        links={daftarPenerimaan.links}
                        from={daftarPenerimaan.from}
                        to={daftarPenerimaan.to}
                        total={daftarPenerimaan.total}
                    />
                </Card>
            </div>
        </AuthenticatedLayout>
    );
}
