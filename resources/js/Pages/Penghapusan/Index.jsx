import ModalDetailPenghapusan, { badgeTindakLanjut } from '@/Components/Penghapusan/ModalDetailPenghapusan';
import ModalEksekusiPenghapusan from '@/Components/Penghapusan/ModalEksekusiPenghapusan';
import PrimaryButton from '@/Components/PrimaryButton';
import Alert from '@/Components/ui/Alert';
import Badge from '@/Components/ui/Badge';
import Card, { IsiKartu } from '@/Components/ui/Card';
import DataTable from '@/Components/ui/DataTable';
import EmptyState from '@/Components/ui/EmptyState';
import PageHeader from '@/Components/ui/PageHeader';
import Pagination from '@/Components/ui/Pagination';
import SearchInput from '@/Components/ui/SearchInput';
import StatCard, { StatGrid } from '@/Components/ui/StatCard';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, router, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';

function formatRupiah(angka) {
    if (angka === null || angka === undefined || angka === '' || isNaN(angka)) return '-';
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: 0,
    }).format(angka);
}

function formatTanggal(tanggalString) {
    if (!tanggalString) return '-';
    try {
        return new Intl.DateTimeFormat('id-ID', {
            day: 'numeric',
            month: 'short',
            year: 'numeric',
        }).format(new Date(tanggalString));
    } catch {
        return tanggalString;
    }
}

export default function PenghapusanIndex({
    antreanPenghapusan = [],
    riwayatPenghapusan,
    statistik = {},
    filters = {},
}) {
    const { flash } = usePage().props;

    const [tabAktif, setTabAktif] = useState('antrean');
    const [q, setQ] = useState(filters.q || '');
    const isFirstRender = useRef(true);

    const [pengajuanEksekusi, setPengajuanEksekusi] = useState(null);
    const [detailPengajuan, setDetailPengajuan] = useState(null);

    useEffect(() => {
        if (isFirstRender.current) {
            isFirstRender.current = false;
            return;
        }
        const timer = setTimeout(() => {
            router.get(
                route('penghapusan.index'),
                { q: q || undefined },
                { preserveState: true, preserveScroll: true, replace: true }
            );
        }, 350);
        return () => clearTimeout(timer);
    }, [q]);

    const kolomAntrean = [
        {
            judul: 'Nomor & Tanggal',
            render: (row) => (
                <div>
                    <p className="font-mono text-xs font-bold text-ink-900">{row.nomor_pengajuan}</p>
                    <p className="text-[11px] text-ink-500">{formatTanggal(row.tanggal_pengajuan)}</p>
                </div>
            ),
        },
        {
            judul: 'Unit Pengembali',
            render: (row) => (
                <div className="text-xs">
                    <p className="font-semibold text-ink-800">{row.pemohon?.unit?.nama_unit ?? 'FTI'}</p>
                    <p className="text-[11px] text-ink-500">{row.pemohon?.nama_lengkap ?? '-'}</p>
                </div>
            ),
        },
        {
            judul: 'Daftar Aset',
            render: (row) => (
                <div className="text-xs">
                    <p className="font-medium text-ink-900">
                        {(row.item_penghapusan || [])[0]?.aset?.nama_barang ?? '-'}
                        {(row.item_penghapusan || []).length > 1 ? ` (+${row.item_penghapusan.length - 1} lainnya)` : ''}
                    </p>
                    <p className="text-[11px] text-ink-500">{(row.item_penghapusan || []).length} unit aset</p>
                </div>
            ),
        },
        {
            judul: 'Status',
            render: () => <Badge nada="info">Siap Tindak Lanjut</Badge>,
        },
        {
            judul: 'Aksi',
            render: (row) => (
                <div className="flex flex-wrap items-center gap-1.5">
                    <PrimaryButton
                        type="button"
                        onClick={() => setPengajuanEksekusi(row)}
                        className="text-xs py-1 px-2.5"
                    >
                        Tetapkan Tindak Lanjut
                    </PrimaryButton>
                    <a
                        href={route('pengajuan.surat-pengembalian', row.id_pengajuan) + '?mode=unduh'}
                        target="_blank"
                        rel="noreferrer"
                        className="rounded border border-line bg-surface px-2 py-1 text-xs font-semibold text-brand-700 hover:bg-brand-50"
                    >
                        Surat PDF
                    </a>
                </div>
            ),
        },
    ];

    const kolomRiwayat = [
        {
            judul: 'Nomor & Tgl Eksekusi',
            render: (row) => {
                const it = (row.item_penghapusan || [])[0];
                return (
                    <div>
                        <p className="font-mono text-xs font-bold text-ink-900">{row.nomor_pengajuan}</p>
                        <p className="text-[11px] text-ink-500">{formatTanggal(it?.tanggal_penghapusan || row.tanggal_pengajuan)}</p>
                    </div>
                );
            },
        },
        {
            judul: 'Unit & Aset',
            render: (row) => (
                <div className="text-xs">
                    <p className="font-semibold text-ink-900">{(row.item_penghapusan || [])[0]?.aset?.nama_barang ?? '-'}</p>
                    <p className="text-[11px] text-ink-500">
                        {row.pemohon?.unit?.nama_unit ?? 'FTI'} • {(row.item_penghapusan || []).length} unit
                    </p>
                </div>
            ),
        },
        {
            judul: 'Tindak Lanjut Fakultas',
            render: (row) => {
                const it = (row.item_penghapusan || [])[0];
                return (
                    <div className="space-y-1">
                        {badgeTindakLanjut(it?.tindak_lanjut_fakultas, it?.jalur_penghapusan)}
                        {it?.pihak_penerima && (
                            <p className="text-[11px] text-ink-500">Penerima: {it.pihak_penerima}</p>
                        )}
                    </div>
                );
            },
        },
        {
            judul: 'Harga Lelang',
            render: (row) => {
                const it = (row.item_penghapusan || [])[0];
                const isLelang = it?.tindak_lanjut_fakultas === 'dilelang' || ['penjualan_lelang', 'penjualan'].includes(it?.jalur_penghapusan);
                if (!isLelang) return <span className="text-xs text-ink-400">-</span>;
                const nominal = it?.harga_lelang ?? it?.nilai_penjualan;
                return (
                    <span className="text-xs font-semibold text-amber-800">
                        {nominal !== null && nominal !== undefined ? formatRupiah(nominal) : 'Belum diisi'}
                    </span>
                );
            },
        },
        {
            judul: 'Aksi',
            render: (row) => (
                <div className="flex flex-wrap items-center gap-1.5">
                    <button
                        type="button"
                        onClick={() => setDetailPengajuan(row)}
                        className="rounded border border-line bg-surface px-2.5 py-1 text-xs font-semibold text-ink-700 hover:bg-surface-elevated"
                    >
                        Detail
                    </button>
                    <a
                        href={route('pengajuan.surat-pengembalian', row.id_pengajuan) + '?mode=unduh'}
                        target="_blank"
                        rel="noreferrer"
                        className="rounded border border-brand-200 bg-brand-50 px-2.5 py-1 text-xs font-semibold text-brand-800 hover:bg-brand-100"
                    >
                        Surat PDF
                    </a>
                </div>
            ),
        },
    ];

    return (
        <AuthenticatedLayout>
            <Head title="Pengembalian & Penghapusan" />

            <PageHeader
                breadcrumb={['FTI', 'Pengembalian & Penghapusan']}
                judul="Pengembalian & Penghapusan"
                deskripsi="Tetapkan tindak lanjut fakultas (Dihapus, Diperbaiki, Disimpan di Gudang, atau Dilelang), catat harga lelang, dan cetak Surat Pengembalian Barang."
            />

            {flash?.status && (
                <div className="mb-6">
                    <Alert nada="sukses">{flash.status}</Alert>
                </div>
            )}

            <div className="mb-6">
                <StatGrid kolom={4}>
                    <StatCard label="Siap Tindak Lanjut" nilai={statistik.siap_diproses ?? 0} keterangan="Sudah didisposisikan" nada="info" />
                    <StatCard label="Menunggu Disposisi" nilai={statistik.menunggu_persetujuan ?? 0} keterangan="Dalam alur Dekan–Kasi Aset" nada="peringatan" />
                    <StatCard label="Selesai Ditindaklanjuti" nilai={statistik.penghapusan_selesai ?? 0} keterangan="Keputusan fakultas tercatat" nada="sukses" />
                    <StatCard label="Total Unit Aset" nilai={statistik.total_aset_dihapus ?? 0} keterangan="Seluruh unit selesai diproses" nada="netral" />
                </StatGrid>
            </div>

            {/* Tab Navigasi */}
            <div className="mb-4 flex flex-wrap items-center gap-2 border-b border-line pb-2">
                <button
                    type="button"
                    onClick={() => setTabAktif('antrean')}
                    className={`rounded-lg px-3.5 py-2 text-xs font-semibold transition-colors ${
                        tabAktif === 'antrean' ? 'bg-brand-700 text-white' : 'bg-surface text-ink-700 hover:bg-surface-elevated'
                    }`}
                >
                    Antrean Siap Diproses ({antreanPenghapusan.length})
                </button>
                <button
                    type="button"
                    onClick={() => setTabAktif('riwayat')}
                    className={`rounded-lg px-3.5 py-2 text-xs font-semibold transition-colors ${
                        tabAktif === 'riwayat' ? 'bg-brand-700 text-white' : 'bg-surface text-ink-700 hover:bg-surface-elevated'
                    }`}
                >
                    Riwayat Pengembalian &amp; Penghapusan Selesai ({riwayatPenghapusan?.total ?? 0})
                </button>
            </div>

            {tabAktif === 'antrean' ? (
                <Card>
                    <IsiKartu>
                        <DataTable
                            kolom={kolomAntrean}
                            baris={antreanPenghapusan}
                            kunciBaris="id_pengajuan"
                            kosong={
                                <EmptyState
                                    judul="Tidak ada antrean siap diproses"
                                    deskripsi="Pengajuan pengembalian/penghapusan yang telah didisposisikan oleh Kasi Aset akan tampil di sini."
                                />
                            }
                        />
                    </IsiKartu>
                </Card>
            ) : (
                <Card>
                    <IsiKartu>
                        <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                            <h3 className="text-sm font-bold text-ink-900">Riwayat Tindak Lanjut Selesai</h3>
                            <SearchInput
                                value={q}
                                onChange={(e) => setQ(e.target.value)}
                                placeholder="Cari nomor, aset, penerima..."
                                className="w-full sm:w-64 text-xs"
                            />
                        </div>

                        <DataTable
                            kolom={kolomRiwayat}
                            baris={riwayatPenghapusan?.data || []}
                            kunciBaris="id_pengajuan"
                            kosong={
                                <EmptyState
                                    judul="Belum ada riwayat selesai"
                                    deskripsi="Pengajuan yang telah ditetapkan tindak lanjutnya akan muncul di tabel ini."
                                />
                            }
                        />

                        {riwayatPenghapusan?.links && (
                            <div className="mt-4 border-t border-line pt-4">
                                <Pagination links={riwayatPenghapusan.links} />
                            </div>
                        )}
                    </IsiKartu>
                </Card>
            )}

            <ModalEksekusiPenghapusan
                show={Boolean(pengajuanEksekusi)}
                pengajuan={pengajuanEksekusi}
                onClose={() => setPengajuanEksekusi(null)}
            />

            <ModalDetailPenghapusan
                show={Boolean(detailPengajuan)}
                pengajuan={detailPengajuan}
                onClose={() => setDetailPengajuan(null)}
            />
        </AuthenticatedLayout>
    );
}
