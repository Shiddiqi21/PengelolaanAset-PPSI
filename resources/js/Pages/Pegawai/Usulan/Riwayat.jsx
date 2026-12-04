import Badge from '@/Components/ui/Badge';
import Card from '@/Components/ui/Card';
import DataTable from '@/Components/ui/DataTable';
import EmptyState from '@/Components/ui/EmptyState';
import PageHeader from '@/Components/ui/PageHeader';
import Pagination from '@/Components/ui/Pagination';
import SearchInput from '@/Components/ui/SearchInput';
import SelectInput from '@/Components/ui/SelectInput';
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

const JENIS_META = {
    pengadaan: { label: 'Pengadaan', nada: 'info' },
    perbaikan: { label: 'Perbaikan', nada: 'peringatan' },
    mutasi: { label: 'Mutasi', nada: 'netral' },
    penghapusan: { label: 'Pengembalian Aset', nada: 'bahaya' },
};

export default function Riwayat({ daftarPengajuan, filters }) {
    const [q, setQ] = useState(filters.q || '');
    const [jenis, setJenis] = useState(filters.jenis || '');
    const [status, setStatus] = useState(filters.status || '');
    const isFirstRender = useRef(true);

    const terapkanFilter = (pencarian, filterJenis, filterStatus) => {
        router.get(
            route('pegawai.riwayat-pengajuan'),
            {
                q: pencarian || undefined,
                jenis: filterJenis || undefined,
                status: filterStatus || undefined,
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
            terapkanFilter(q, jenis, status);
        }, 350);

        return () => clearTimeout(timer);
    }, [q, jenis, status]);

    const handleSearch = (e) => {
        e.preventDefault();
        terapkanFilter(q, jenis, status);
    };

    const kolom = [
        {
            judul: 'Nomor & Jenis',
            render: (b) => {
                const meta = JENIS_META[b.jenis_pengajuan] ?? { label: b.jenis_label, nada: 'netral' };
                return (
                    <div>
                        <p className="font-mono text-sm font-semibold text-ink-900 whitespace-nowrap">
                            {b.nomor_pengajuan}
                        </p>
                        <div className="mt-0.5">
                            <Badge nada={meta.nada}>{meta.label}</Badge>
                        </div>
                    </div>
                );
            },
        },
        {
            kunci: 'tanggal_pengajuan',
            judul: 'Tanggal Usulan',
            className: 'whitespace-nowrap text-ink-600 text-xs',
        },
        {
            kunci: 'keterangan_singkat',
            judul: 'Perihal Usulan',
            className: 'max-w-xs truncate text-sm font-medium text-ink-800',
        },
        {
            judul: 'Penampung / Pengaju Unit',
            render: (b) => <span className="text-xs font-medium text-ink-700">{b.penanggung_jawab_usulan}</span>,
        },
        {
            judul: 'Estimasi Nilai',
            render: (b) => (
                <span className="text-sm font-medium text-ink-900">
                    {b.jenis_pengajuan === 'pengadaan' ? formatRupiah(b.total_estimasi) : '-'}
                </span>
            ),
        },
        {
            judul: 'Status Progres',
            render: (b) => <Badge nada={b.status_nada}>{b.status_label}</Badge>,
        },
        {
            judul: 'Aksi',
            className: 'text-right whitespace-nowrap',
            render: (b) => (
                <div className="flex items-center justify-end">
                    <TautanAksi href={route('pegawai.riwayat-pengajuan.show', b.id_pengajuan)}>
                        Lihat detail &rarr;
                    </TautanAksi>
                </div>
            ),
        },
    ];

    return (
        <AuthenticatedLayout>
            <Head title="Riwayat Pengajuan Saya" />

            <PageHeader
                breadcrumb={['FTI', 'Pegawai / Dosen', 'Riwayat pengajuan saya']}
                judul="Riwayat & pelacakan pengajuan saya"
                deskripsi="Lacak perkembangan dan detail setiap usulan pengadaan atau perbaikan aset yang pernah Anda sampaikan ke Kepala Unit."
            >
                <TombolLink href={route('pegawai.usulan')}>+ Buat usulan baru</TombolLink>
            </PageHeader>

            <div className="space-y-4">
                <div className="flex flex-wrap gap-2 rounded-lg border border-line bg-surface/50 px-4 py-3">
                    <span className="mr-1 text-xs font-semibold text-ink-500">Keterangan status:</span>
                    {[
                        { label: 'Ditampung Kepala Unit', nada: 'info' },
                        { label: 'Diajukan ke Fakultas', nada: 'peringatan' },
                        { label: 'Direkomendasikan Kepala Kantor', nada: 'info' },
                        { label: 'Disetujui Pimpinan', nada: 'sukses' },
                        { label: 'Sedang Diproses', nada: 'info' },
                        { label: 'Selesai', nada: 'sukses' },
                        { label: 'Ditolak', nada: 'bahaya' },
                    ].map((s) => (
                        <Badge key={s.label} nada={s.nada}>
                            {s.label}
                        </Badge>
                    ))}
                </div>

                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <form onSubmit={handleSearch} className="w-full sm:max-w-xs">
                        <SearchInput
                            value={q}
                            onChange={(e) => setQ(e.target.value)}
                            placeholder="Cari nomor atau perihal usulan..."
                        />
                    </form>

                    <div className="flex flex-wrap items-center gap-2">
                        <SelectInput value={jenis} onChange={(e) => setJenis(e.target.value)} className="text-xs">
                            <option value="">Semua jenis usulan</option>
                            <option value="pengadaan">Pengadaan</option>
                            <option value="perbaikan">Perbaikan</option>
                            <option value="mutasi">Mutasi Aset</option>
                            <option value="penghapusan">Pengembalian Aset</option>
                        </SelectInput>

                        <SelectInput value={status} onChange={(e) => setStatus(e.target.value)} className="text-xs">
                            <option value="">Semua status</option>
                            <option value="draft">Ditampung Kepala Unit</option>
                            <option value="diajukan">Diajukan ke Fakultas</option>
                            <option value="disetujui_kadep">Direkomendasikan Kepala Kantor</option>
                            <option value="disetujui_pimpinan">Disetujui Pimpinan</option>
                            <option value="diproses">Sedang Diproses</option>
                            <option value="selesai">Selesai</option>
                            <option value="ditolak">Ditolak</option>
                        </SelectInput>

                        {(q || jenis || status) && (
                            <button
                                type="button"
                                onClick={() => {
                                    setQ('');
                                    setJenis('');
                                    setStatus('');
                                    terapkanFilter('', '', '');
                                }}
                                className="text-xs font-semibold text-brand-600 hover:underline"
                            >
                                Reset filter
                            </button>
                        )}
                    </div>
                </div>

                <Card>
                    <DataTable
                        kolom={kolom}
                        baris={daftarPengajuan.data}
                        kunciBaris="id_pengajuan"
                        kosong={
                            <EmptyState
                                judul={(q || jenis || status) ? 'Data tidak ditemukan' : 'Belum ada riwayat usulan'}
                                deskripsi={
                                    (q || jenis || status)
                                        ? 'Tidak ada usulan yang cocok dengan kata kunci atau filter yang dipilih.'
                                        : 'Anda belum pernah mengirimkan usulan kebutuhan atau perbaikan aset. Klik tombol Buat usulan baru di atas untuk memulai.'
                                }
                            />
                        }
                    />
                    <Pagination
                        links={daftarPengajuan.links}
                        from={daftarPengajuan.from}
                        to={daftarPengajuan.to}
                        total={daftarPengajuan.total}
                    />
                </Card>
            </div>
        </AuthenticatedLayout>
    );
}
