import FormPenerimaanBarang, {
    labelMetodePerolehan,
    OPSI_METODE_PEROLEHAN,
} from '@/Components/Penerimaan/FormPenerimaanBarang';
import {
    ModalDetailPenerimaan,
    PanelKelolaVendor,
} from '@/Components/Penerimaan/PanelVendorDanDetailPenerimaan';
import Alert from '@/Components/ui/Alert';
import Badge from '@/Components/ui/Badge';
import Card, { IsiKartu } from '@/Components/ui/Card';
import DataTable from '@/Components/ui/DataTable';
import EmptyState from '@/Components/ui/EmptyState';
import PageHeader from '@/Components/ui/PageHeader';
import Pagination from '@/Components/ui/Pagination';
import SearchInput from '@/Components/ui/SearchInput';
import SelectInput from '@/Components/ui/SelectInput';
import StatCard, { StatGrid } from '@/Components/ui/StatCard';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, router, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';

function formatTanggal(tgl) {
    if (!tgl) return '-';
    try {
        return new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }).format(new Date(tgl));
    } catch {
        return tgl;
    }
}

export default function PenerimaanIndex({
    daftarPengajuan = [],
    riwayatPenerimaan,
    daftarVendor = [],
    daftarKategori = [],
    daftarRuangan = [],
    daftarPengguna = [],
    statistik = {},
    filters = {},
}) {
    const { flash } = usePage().props;

    const [q, setQ] = useState(filters.q || '');
    const [filterHasil, setFilterHasil] = useState(filters.hasil_verifikasi || '');
    const [filterMetode, setFilterMetode] = useState(filters.metode_perolehan || '');
    const isFirstRender = useRef(true);
    const [detailPenerimaan, setDetailPenerimaan] = useState(null);

    useEffect(() => {
        if (isFirstRender.current) {
            isFirstRender.current = false;
            return;
        }
        const timer = setTimeout(() => {
            router.get(
                route('penerimaan.index'),
                {
                    q: q || undefined,
                    hasil_verifikasi: filterHasil || undefined,
                    metode_perolehan: filterMetode || undefined,
                },
                { preserveState: true, preserveScroll: true, replace: true }
            );
        }, 350);
        return () => clearTimeout(timer);
    }, [q, filterHasil, filterMetode]);

    const kolomRiwayat = [
        {
            judul: 'Nomor Nota & Tgl',
            render: (row) => (
                <div>
                    <p className="font-mono text-xs font-bold text-ink-900">{row.nomor_nota}</p>
                    <p className="text-[11px] text-ink-500">{formatTanggal(row.tanggal_terima)}</p>
                </div>
            ),
        },
        {
            judul: 'Metode Perolehan',
            render: (row) => (
                <div className="space-y-1">
                    <Badge nada={row.metode_perolehan === 'hibah' ? 'sukses' : 'info'}>
                        {labelMetodePerolehan(row.metode_perolehan)}
                    </Badge>
                    <p className="text-[11px] text-ink-500">
                        {row.metode_perolehan === 'hibah'
                            ? `Dari: ${row.asal_hibah || '-'}`
                            : (row.vendor?.nama_vendor || '-')}
                    </p>
                </div>
            ),
        },
        {
            judul: 'Sumber / Pengajuan',
            render: (row) => (
                <div className="text-xs">
                    <p className="font-mono font-medium text-ink-800">
                        {row.pengajuan?.nomor_pengajuan || (row.metode_perolehan === 'hibah' ? 'Hibah Langsung' : '-')}
                    </p>
                    <p className="text-[11px] text-ink-500">
                        {row.pengajuan?.pemohon?.unit?.nama_unit || 'FTI Universitas Andalas'}
                    </p>
                </div>
            ),
        },
        {
            judul: 'Unit & Bukti',
            render: (row) => {
                const totalUnit = (row.item_penerimaan || []).reduce((acc, it) => acc + Number(it.jumlah_diterima || 0), 0);
                return (
                    <div className="text-xs space-y-1">
                        <p className="font-semibold text-ink-900">{totalUnit} unit diterima</p>
                        {row.dokumen_bukti ? (
                            <a
                                href={route('dokumen.unduh', row.dokumen_bukti.id_dokumen)}
                                target="_blank"
                                rel="noreferrer"
                                className="inline-block text-[11px] font-semibold text-emerald-700 hover:underline"
                            >
                                Bukti Nota/Hibah ↗
                            </a>
                        ) : (
                            <span className="text-[11px] text-ink-400">Tanpa lampiran bukti</span>
                        )}
                    </div>
                );
            },
        },
        {
            judul: 'Aksi',
            render: (row) => (
                <button
                    type="button"
                    onClick={() => setDetailPenerimaan(row)}
                    className="rounded border border-line bg-surface px-2.5 py-1 text-xs font-semibold text-ink-700 hover:bg-surface-elevated"
                >
                    Detail
                </button>
            ),
        },
    ];

    return (
        <AuthenticatedLayout>
            <Head title="Penerimaan Barang & Jalur Hibah" />

            <PageHeader
                breadcrumb={['FTI', 'Penerimaan Aset']}
                judul="Penerimaan barang & jalur hibah"
                deskripsi="Verifikasi penerimaan barang pengadaan (Kontrak, e-Katalog, Kuitansi) atau catat penerimaan langsung jalur Hibah lengkap dengan bukti audit."
            />

            {flash?.status && (
                <div className="mb-6">
                    <Alert nada="sukses">{flash.status}</Alert>
                </div>
            )}

            <div className="mb-6">
                <StatGrid kolom={4}>
                    <StatCard label="Menunggu Penerimaan" nilai={statistik.menunggu_penerimaan ?? 0} keterangan="Pengadaan siap diterima" nada="peringatan" />
                    <StatCard label="Total Penerimaan" nilai={statistik.total_penerimaan ?? 0} keterangan="Pembelian & hibah" nada="info" />
                    <StatCard label="Penerimaan Hibah" nilai={statistik.total_hibah ?? 0} keterangan="Input langsung jalur hibah" nada="sukses" />
                    <StatCard label="Aset Teregistrasi" nilai={statistik.total_aset_teregistrasi ?? 0} keterangan="Sudah tercatat di Master Aset" nada="netral" />
                </StatGrid>
            </div>

            <div className="space-y-6">
                <FormPenerimaanBarang
                    daftarPengajuan={daftarPengajuan}
                    daftarVendor={daftarVendor}
                    daftarKategori={daftarKategori}
                    daftarRuangan={daftarRuangan}
                    daftarPengguna={daftarPengguna}
                />

                <Card>
                    <IsiKartu>
                        <div className="flex flex-wrap items-center justify-between gap-3 mb-4">
                            <h3 className="text-sm font-bold text-ink-900">Riwayat Penerimaan Barang</h3>

                            <div className="flex flex-wrap items-center gap-2">
                                <SearchInput
                                    value={q}
                                    onChange={(e) => setQ(e.target.value)}
                                    placeholder="Cari nota, vendor, asal hibah..."
                                    className="w-full sm:w-56 text-xs"
                                />

                                <SelectInput
                                    value={filterMetode}
                                    onChange={(e) => setFilterMetode(e.target.value)}
                                    className="text-xs"
                                >
                                    <option value="">Semua metode perolehan</option>
                                    {OPSI_METODE_PEROLEHAN.map((m) => (
                                        <option key={m.id} value={m.id}>{m.label}</option>
                                    ))}
                                </SelectInput>

                                <SelectInput
                                    value={filterHasil}
                                    onChange={(e) => setFilterHasil(e.target.value)}
                                    className="text-xs"
                                >
                                    <option value="">Semua hasil</option>
                                    <option value="sesuai">Sesuai</option>
                                    <option value="kurang">Kurang</option>
                                    <option value="tidak_sesuai">Tidak Sesuai</option>
                                </SelectInput>
                            </div>
                        </div>

                        <DataTable
                            kolom={kolomRiwayat}
                            baris={riwayatPenerimaan?.data || []}
                            kunciBaris="id_penerimaan"
                            kosong={
                                <EmptyState
                                    judul="Belum ada riwayat penerimaan"
                                    deskripsi="Catat penerimaan barang pembelian atau jalur hibah menggunakan formulir di atas."
                                />
                            }
                        />

                        {riwayatPenerimaan?.links && (
                            <div className="mt-4 border-t border-line pt-4">
                                <Pagination links={riwayatPenerimaan.links} />
                            </div>
                        )}
                    </IsiKartu>
                </Card>

                <PanelKelolaVendor daftarVendor={daftarVendor} />
            </div>

            <ModalDetailPenerimaan
                show={Boolean(detailPenerimaan)}
                penerimaan={detailPenerimaan}
                onClose={() => setDetailPenerimaan(null)}
            />
        </AuthenticatedLayout>
    );
}
