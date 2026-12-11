import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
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
import TautanAksi from '@/Components/ui/TautanAksi';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, router, usePage } from '@inertiajs/react';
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

export default function KepalaKantorIndex({
    daftarPengajuan,
    daftarVendor = [],
    grupVendorPengadaan = [],
    statistik,
    filters,
}) {
    const { flash } = usePage().props;

    const [modeTampilan, setModeTampilan] = useState('daftar'); // 'daftar' | 'grup_vendor'
    const [q, setQ] = useState(filters.q || '');
    const [jenis, setJenis] = useState(filters.jenis || '');
    const [status, setStatus] = useState(filters.status || '');
    const [vendor, setVendor] = useState(filters.vendor || '');
    const [filterGrupVendor, setFilterGrupVendor] = useState('semua');
    const [catatanGrup, setCatatanGrup] = useState({});
    const [memprosesGrup, setMemprosesGrup] = useState(null);
    const [memperbaruiItem, setMemperbaruiItem] = useState(null);
    const isFirstRender = useRef(true);

    const terapkanFilter = (pencarian, filterJenis, filterStatus, filterVendor) => {
        router.get(
            route('kepala-kantor.pengajuan'),
            {
                q: pencarian || undefined,
                jenis: filterJenis || undefined,
                status: filterStatus || undefined,
                vendor: filterVendor || undefined,
            },
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            }
        );
    };

    // Live search dengan debounce ~350ms
    useEffect(() => {
        if (isFirstRender.current) {
            isFirstRender.current = false;
            return;
        }

        const timer = setTimeout(() => {
            terapkanFilter(q, jenis, status, vendor);
        }, 350);

        return () => clearTimeout(timer);
    }, [q, jenis, status, vendor]);

    const handleSearch = (e) => {
        e.preventDefault();
        terapkanFilter(q, jenis, status, vendor);
    };

    const handleUbahVendorItemInline = (idItem, idVendorBaru) => {
        setMemperbaruiItem(idItem);
        router.post(
            route('kepala-kantor.pengajuan.tetapkan-vendor'),
            {
                item_ids: [idItem],
                id_vendor: idVendorBaru ? Number(idVendorBaru) : null,
            },
            {
                preserveScroll: true,
                onFinish: () => setMemperbaruiItem(null),
            }
        );
    };

    const handleDisposisiGrup = (grup) => {
        if (!grup.id_vendor || grup.pengajuan_ids.length === 0) return;
        setMemprosesGrup(grup.vendor_key);
        router.post(
            route('kepala-kantor.pengajuan.disposisi-vendor'),
            {
                id_vendor: grup.id_vendor,
                pengajuan_ids: grup.pengajuan_ids,
                catatan: catatanGrup[grup.vendor_key] || '',
            },
            {
                preserveScroll: true,
                onFinish: () => setMemprosesGrup(null),
            }
        );
    };

    const totalItemSiapGrup = grupVendorPengadaan.reduce((acc, g) => acc + g.items.length, 0);
    const grupDitampilkan =
        filterGrupVendor === 'semua'
            ? grupVendorPengadaan
            : grupVendorPengadaan.filter((g) => g.vendor_key === filterGrupVendor);

    const kolom = [
        {
            kunci: 'nomor_pengajuan',
            judul: 'Nomor Pengajuan',
            className: 'font-semibold text-ink-900 whitespace-nowrap',
        },
        {
            kunci: 'pemohon_nama',
            judul: 'Kepala Unit & Unit',
            render: (b) => (
                <div>
                    <p className="font-medium text-ink-900">{b.pemohon_nama}</p>
                    <p className="text-xs text-ink-500">{b.unit_nama}</p>
                </div>
            ),
        },
        {
            judul: 'Jenis & Vendor',
            render: (b) => (
                <div className="space-y-1">
                    <Badge nada="netral">{b.jenis_label}</Badge>
                    {b.jenis_pengajuan === 'pengadaan' && b.vendor_labels?.length > 0 && (
                        <div className="flex flex-wrap gap-1">
                            {b.vendor_labels.map((namaV) => (
                                <Badge key={namaV} nada="info">
                                    {namaV}
                                </Badge>
                            ))}
                        </div>
                    )}
                </div>
            ),
        },
        {
            kunci: 'tanggal_pengajuan',
            judul: 'Tanggal',
            className: 'whitespace-nowrap text-ink-600',
        },
        {
            judul: 'Estimasi Nilai',
            render: (b) =>
                ['mutasi', 'penghapusan', 'pengembalian'].includes(b.jenis_pengajuan) ? (
                    <span className="text-xs text-ink-400">-</span>
                ) : (
                    <span className="font-medium text-ink-900">{formatRupiah(b.total_estimasi)}</span>
                ),
        },
        {
            judul: 'Tindak Lanjut Kakan',
            render: (b) => (
                <Badge nada={b.siap_konfirmasi ? 'peringatan' : 'netral'}>
                    {b.siap_konfirmasi ? 'Perlu Konfirmasi' : 'Terpantau'}
                </Badge>
            ),
        },
        {
            judul: 'Status',
            render: (b) => <Badge nada={b.status_nada}>{b.status_label}</Badge>,
        },
        {
            judul: 'Aksi',
            className: 'text-right whitespace-nowrap',
            render: (b) => (
                <TautanAksi href={route('kepala-kantor.pengajuan.show', b.id_pengajuan)}>
                    {b.siap_konfirmasi ? 'Konfirmasi' : 'Lihat'}
                </TautanAksi>
            ),
        },
    ];

    return (
        <AuthenticatedLayout>
            <Head title="Konfirmasi pengajuan — Kepala Kantor" />

            <PageHeader
                breadcrumb={['FTI', 'Konfirmasi pengajuan']}
                judul="Konfirmasi pengajuan"
                deskripsi="Konfirmasi hasil verifikasi Dekan dan Wakil Dekan II, kelompokkan pengadaan berdasarkan vendor yang sama, lalu disposisikan ke Kasi Aset."
            />

            <div className="space-y-6">
                {flash?.status && <Alert nada="sukses">{flash.status}</Alert>}

                {/* Kartu Indikator KPI Kepala Kantor */}
                <StatGrid>
                    <StatCard
                        label="Menunggu konfirmasi"
                        nilai={String(statistik.menunggu || 0)}
                        keterangan="Hasil verifikasi Wadek II"
                        nada="peringatan"
                    />
                    <StatCard
                        label="Diteruskan ke Kasi Aset"
                        nilai={String(statistik.direkomendasikan || 0)}
                        keterangan="Diproses Kasi Aset & Operator"
                        nada="sukses"
                    />
                    <StatCard
                        label="Perlu dikembalikan"
                        nilai={String(statistik.perlu_revisi ?? 0)}
                        keterangan="Ditolak / revisi dari Pimpinan"
                        nada="bahaya"
                    />
                    <StatCard
                        label="Total pengajuan masuk"
                        nilai={String(statistik.total || 0)}
                        keterangan="Seluruh usulan non-draf"
                        nada="netral"
                    />
                </StatGrid>

                {/* Tab Mode: Semua Pengajuan vs Kelompokkan Pengadaan per Vendor */}
                <div className="flex flex-wrap items-center gap-2 border-b border-line pb-2">
                    <button
                        type="button"
                        onClick={() => setModeTampilan('daftar')}
                        className={`rounded-lg px-3.5 py-2 text-xs font-semibold transition ${
                            modeTampilan === 'daftar'
                                ? 'bg-brand-600 text-white shadow-xs'
                                : 'bg-white text-ink-700 border border-line hover:bg-surface'
                        }`}
                    >
                        Semua Pengajuan
                    </button>
                    <button
                        type="button"
                        onClick={() => setModeTampilan('grup_vendor')}
                        className={`inline-flex items-center gap-2 rounded-lg px-3.5 py-2 text-xs font-semibold transition ${
                            modeTampilan === 'grup_vendor'
                                ? 'bg-brand-600 text-white shadow-xs'
                                : 'bg-white text-ink-700 border border-line hover:bg-surface'
                        }`}
                    >
                        <span>Kelompok Pengadaan per Vendor</span>
                        {totalItemSiapGrup > 0 && (
                            <span
                                className={`rounded-full px-1.5 py-0.5 text-[10px] font-bold ${
                                    modeTampilan === 'grup_vendor'
                                        ? 'bg-white/20 text-white'
                                        : 'bg-brand-100 text-brand-700'
                                }`}
                            >
                                {totalItemSiapGrup} item
                            </span>
                        )}
                    </button>
                </div>

                {modeTampilan === 'daftar' ? (
                    <>
                        {/* Filter dan Pencarian */}
                        <div className="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                            <form onSubmit={handleSearch} className="w-full lg:max-w-xs">
                                <SearchInput
                                    value={q}
                                    onChange={(e) => setQ(e.target.value)}
                                    placeholder="Cari nomor, pemohon, perihal..."
                                />
                            </form>

                            <div className="flex flex-wrap items-center gap-2">
                                <SelectInput
                                    value={jenis}
                                    onChange={(e) => setJenis(e.target.value)}
                                    className="text-xs"
                                >
                                    <option value="">Semua jenis pengajuan</option>
                                    <option value="pengadaan">Pengadaan</option>
                                    <option value="perbaikan">Perbaikan</option>
                                    <option value="mutasi">Mutasi</option>
                                    <option value="pengembalian">Pengembalian Aset</option>
                                </SelectInput>

                                <SelectInput
                                    value={vendor}
                                    onChange={(e) => setVendor(e.target.value)}
                                    className="text-xs"
                                >
                                    <option value="">Semua vendor (pengadaan)</option>
                                    <option value="belum">Belum ditentukan vendor</option>
                                    {daftarVendor.map((v) => (
                                        <option key={v.id_vendor} value={v.id_vendor}>
                                            {v.nama_vendor}
                                        </option>
                                    ))}
                                </SelectInput>

                                <SelectInput
                                    value={status}
                                    onChange={(e) => setStatus(e.target.value)}
                                    className="text-xs"
                                >
                                    <option value="">Semua status</option>
                                    <option value="disetujui_wadek2">Diterima Wadek II (Siap Diteruskan)</option>
                                    <option value="ditolak_wadek2">Ditolak / Revisi (Perlu Konfirmasi)</option>
                                    <option value="diajukan">Menunggu Dekan</option>
                                    <option value="disetujui_dekan">Menunggu Wadek II</option>
                                    <option value="diteruskan_kasi">Menunggu Disposisi Kasi Aset</option>
                                    <option value="disetujui_pimpinan">Didisposisikan ke Operator</option>
                                    <option value="selesai">Selesai</option>
                                    <option value="ditolak">Ditolak Final</option>
                                </SelectInput>

                                {(q || jenis || status || vendor) && (
                                    <button
                                        type="button"
                                        onClick={() => {
                                            setQ('');
                                            setJenis('');
                                            setStatus('');
                                            setVendor('');
                                            terapkanFilter('', '', '', '');
                                        }}
                                        className="text-xs font-semibold text-brand-600 hover:underline"
                                    >
                                        Reset filter
                                    </button>
                                )}
                            </div>
                        </div>

                        {/* Tabel Data Pengajuan */}
                        <Card>
                            <DataTable
                                kolom={kolom}
                                baris={daftarPengajuan.data}
                                kunciBaris="id_pengajuan"
                                kosong={
                                    <EmptyState
                                        judul={q || jenis || status || vendor ? 'Data tidak ditemukan' : 'Belum ada pengajuan'}
                                        deskripsi={
                                            q || jenis || status || vendor
                                                ? 'Tidak ada pengajuan yang cocok dengan kata kunci atau filter yang dipilih.'
                                                : 'Belum ada data usulan pengajuan yang masuk.'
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
                    </>
                ) : (
                    <div className="space-y-4">
                        <Alert nada="info">
                            <strong>Pengelompokan Pengadaan per Vendor:</strong> Menampilkan seluruh usulan pengadaan berstatus <strong>Diterima Wadek II (Siap Diteruskan)</strong>. Tetapkan vendor yang sama pada barang dari berbagai departemen, lalu disposisikan seluruh pengajuan dalam satu grup vendor ke <strong>Kasi Aset</strong> sekaligus.
                        </Alert>

                        {grupVendorPengadaan.length > 0 && (
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <p className="text-xs text-ink-600">
                                    Menampilkan <strong>{grupDitampilkan.length}</strong> kelompok vendor ({totalItemSiapGrup} item siap disposisi).
                                </p>
                                <SelectInput
                                    value={filterGrupVendor}
                                    onChange={(e) => setFilterGrupVendor(e.target.value)}
                                    className="text-xs"
                                >
                                    <option value="semua">Semua kelompok vendor</option>
                                    {grupVendorPengadaan.map((g) => (
                                        <option key={g.vendor_key} value={g.vendor_key}>
                                            {g.nama_vendor} ({g.items.length} item)
                                        </option>
                                    ))}
                                </SelectInput>
                            </div>
                        )}

                        {grupDitampilkan.length === 0 ? (
                            <Card>
                                <EmptyState
                                    judul="Belum ada pengadaan siap dikelompokkan"
                                    deskripsi="Pengajuan pengadaan yang telah disetujui Dekan dan diverifikasi Wakil Dekan II akan muncul di sini untuk dikelompokkan per vendor sebelum didisposisikan ke Kasi Aset."
                                />
                            </Card>
                        ) : (
                            <div className="space-y-4">
                                {grupDitampilkan.map((grup) => {
                                    const belumAdaVendor = grup.vendor_key === 'belum';
                                    return (
                                        <Card
                                            key={grup.vendor_key}
                                            judul={grup.nama_vendor}
                                            deskripsi={`${grup.pengajuan_ids.length} pengajuan • ${grup.items.length} item (${grup.total_unit} unit) • Total estimasi ${formatRupiah(grup.total_estimasi)}`}
                                            aksi={
                                                belumAdaVendor ? (
                                                    <Badge nada="peringatan">Tetapkan vendor terlebih dahulu</Badge>
                                                ) : (
                                                    <Badge nada="sukses">Siap disposisi ke Kasi Aset</Badge>
                                                )
                                            }
                                        >
                                            <IsiKartu className="space-y-4">
                                                <div className="overflow-x-auto rounded-lg border border-line">
                                                    <table className="min-w-full text-xs">
                                                        <thead className="bg-surface text-left font-semibold text-ink-600">
                                                            <tr>
                                                                <th className="px-3 py-2.5">Pengajuan & Unit</th>
                                                                <th className="px-3 py-2.5">Barang & Spesifikasi</th>
                                                                <th className="px-3 py-2.5 text-center">Jumlah</th>
                                                                <th className="px-3 py-2.5 text-right">Estimasi</th>
                                                                <th className="px-3 py-2.5">Vendor Pengadaan</th>
                                                                <th className="px-3 py-2.5 text-right">Detail</th>
                                                            </tr>
                                                        </thead>
                                                        <tbody className="divide-y divide-line">
                                                            {grup.items.map((it) => (
                                                                <tr key={it.id_item_pengadaan} className="align-top hover:bg-surface/40">
                                                                    <td className="px-3 py-2.5">
                                                                        <p className="font-semibold text-ink-900">{it.nomor_pengajuan}</p>
                                                                        <p className="text-[11px] text-ink-500">{it.unit_nama}</p>
                                                                    </td>
                                                                    <td className="px-3 py-2.5">
                                                                        <p className="font-semibold text-ink-900">{it.nama_barang}</p>
                                                                        <p className="text-[11px] text-ink-500">{it.spesifikasi || '-'}</p>
                                                                    </td>
                                                                    <td className="px-3 py-2.5 text-center font-semibold text-ink-900">
                                                                        {it.jumlah}
                                                                    </td>
                                                                    <td className="px-3 py-2.5 text-right font-medium text-ink-900">
                                                                        {formatRupiah(it.estimasi_anggaran)}
                                                                    </td>
                                                                    <td className="px-3 py-2.5">
                                                                        <SelectInput
                                                                            disabled={memperbaruiItem === it.id_item_pengadaan}
                                                                            value={it.id_vendor ? String(it.id_vendor) : ''}
                                                                            onChange={(e) =>
                                                                                handleUbahVendorItemInline(
                                                                                    it.id_item_pengadaan,
                                                                                    e.target.value
                                                                                )
                                                                            }
                                                                            className="w-44 text-xs"
                                                                        >
                                                                            <option value="">Belum ditentukan</option>
                                                                            {daftarVendor.map((v) => (
                                                                                <option key={v.id_vendor} value={v.id_vendor}>
                                                                                    {v.nama_vendor}
                                                                                </option>
                                                                            ))}
                                                                        </SelectInput>
                                                                    </td>
                                                                    <td className="px-3 py-2.5 text-right whitespace-nowrap">
                                                                        <TautanAksi
                                                                            href={route('kepala-kantor.pengajuan.show', it.id_pengajuan)}
                                                                        >
                                                                            Tinjau
                                                                        </TautanAksi>
                                                                    </td>
                                                                </tr>
                                                            ))}
                                                        </tbody>
                                                    </table>
                                                </div>

                                                {!belumAdaVendor && (
                                                    <div className="flex flex-col gap-3 rounded-lg border border-line bg-surface/40 p-3 sm:flex-row sm:items-center sm:justify-between">
                                                        <input
                                                            type="text"
                                                            value={catatanGrup[grup.vendor_key] || ''}
                                                            onChange={(e) =>
                                                                setCatatanGrup((prev) => ({
                                                                    ...prev,
                                                                    [grup.vendor_key]: e.target.value,
                                                                }))
                                                            }
                                                            placeholder={`Catatan pengantar ke Kasi Aset untuk grup ${grup.nama_vendor} (opsional)...`}
                                                            className="w-full flex-1 rounded-lg border-line text-xs text-ink-900 placeholder:text-ink-400 focus:border-brand-600 focus:ring-brand-600"
                                                        />
                                                        <PrimaryButton
                                                            type="button"
                                                            disabled={memprosesGrup === grup.vendor_key}
                                                            onClick={() => handleDisposisiGrup(grup)}
                                                            className="shrink-0"
                                                        >
                                                            {memprosesGrup === grup.vendor_key
                                                                ? 'Mendisposisikan...'
                                                                : `Disposisikan ke Kasi Aset (${grup.pengajuan_ids.length} pengajuan)`}
                                                        </PrimaryButton>
                                                    </div>
                                                )}
                                            </IsiKartu>
                                        </Card>
                                    );
                                })}
                            </div>
                        )}
                    </div>
                )}
            </div>
        </AuthenticatedLayout>
    );
}
