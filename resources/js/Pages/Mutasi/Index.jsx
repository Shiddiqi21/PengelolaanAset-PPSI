import { ModalDetailMutasi, ModalEksekusiMutasi } from '@/Components/Mutasi/ModalMutasi';
import PrimaryButton from '@/Components/PrimaryButton';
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
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';

function formatTanggal(tanggalString) {
    if (!tanggalString) return '-';
    try {
        const d = new Date(tanggalString);
        return new Intl.DateTimeFormat('id-ID', {
            day: 'numeric',
            month: 'short',
            year: 'numeric',
        }).format(d);
    } catch {
        return tanggalString;
    }
}

function ekstrakMutasiMeta(keterangan) {
    if (!keterangan) {
        return {
            perihal: '-',
            jenis_mutasi: 'Antarruangan dalam fakultas',
            tanggal_mutasi: '-',
            alasan_mutasi: '-',
        };
    }
    const perihalMatch = keterangan.match(/^Perihal:\s*(.*)$/m);
    const jenisMatch = keterangan.match(/^Jenis Mutasi:\s*(.*)$/m);
    const tglMatch = keterangan.match(/^Tanggal Usulan Pemindahan:\s*(.*)$/m);
    const alasanMatch = keterangan.match(/^Alasan & Manfaat:\s*([\s\S]*)$/m);

    return {
        perihal: perihalMatch ? perihalMatch[1].trim() : '-',
        jenis_mutasi: jenisMatch ? jenisMatch[1].trim() : 'Antarruangan dalam fakultas',
        tanggal_mutasi: tglMatch ? tglMatch[1].trim() : '-',
        alasan_mutasi: alasanMatch ? alasanMatch[1].trim() : keterangan,
    };
}

export default function MutasiIndex({
    antreanMutasi = [],
    riwayatMutasi,
    daftarRuangan = [],
    daftarPengguna = [],
    statistik = {},
    filters = {},
}) {
    const { flash } = usePage().props;

    const [tabAktif, setTabAktif] = useState('antrean'); // 'antrean' | 'riwayat'
    const [q, setQ] = useState(filters.q || '');
    const isFirstRender = useRef(true);

    // Modal Eksekusi
    const [modalEksekusiBuka, setModalEksekusiBuka] = useState(false);
    const [pengajuanEksekusi, setPengajuanEksekusi] = useState(null);

    // Modal Detail Riwayat
    const [modalDetailBuka, setModalDetailBuka] = useState(false);
    const [detailPengajuan, setDetailPengajuan] = useState(null);

    // Form Eksekusi Inertia
    const formEksekusi = useForm({
        tanggal_eksekusi: new Date().toISOString().slice(0, 10),
        nomor_disposisi: '',
        catatan_mutasi: '',
        items: [],
    });

    // Debounced search tabel riwayat
    useEffect(() => {
        if (isFirstRender.current) {
            isFirstRender.current = false;
            return;
        }

        const timer = setTimeout(() => {
            router.get(
                route('mutasi.index'),
                { q: q || undefined },
                {
                    preserveState: true,
                    preserveScroll: true,
                    replace: true,
                }
            );
        }, 350);

        return () => clearTimeout(timer);
    }, [q]);

    // Buka Modal Eksekusi
    const handleBukaModalEksekusi = (pengajuan) => {
        setPengajuanEksekusi(pengajuan);
        formEksekusi.setData({
            tanggal_eksekusi: new Date().toISOString().slice(0, 10),
            nomor_disposisi: '',
            catatan_mutasi: '',
            items: (pengajuan.item_mutasi || []).map((it) => ({
                id_item_mutasi: it.id_item_mutasi,
                id_ruangan_tujuan: it.id_ruangan_tujuan ? String(it.id_ruangan_tujuan) : '',
                id_pengguna_pj_tujuan: it.id_pengguna_pj ? String(it.id_pengguna_pj) : '',
            })),
        });
        setModalEksekusiBuka(true);
    };

    // Update item override di formulir eksekusi
    const handleItemChange = (idItemMutasi, field, val) => {
        const baru = formEksekusi.data.items.map((it) => {
            if (it.id_item_mutasi === idItemMutasi) {
                return { ...it, [field]: val };
            }
            return it;
        });
        formEksekusi.setData('items', baru);
    };

    // Submit eksekusi mutasi
    const handleSubmitEksekusi = (e) => {
        e.preventDefault();
        if (!pengajuanEksekusi) return;

        formEksekusi.post(route('mutasi.proses', pengajuanEksekusi.id_pengajuan), {
            preserveScroll: true,
            onSuccess: () => {
                setModalEksekusiBuka(false);
                setPengajuanEksekusi(null);
            },
        });
    };

    // Buka modal detail riwayat
    const handleBukaDetail = (pengajuan) => {
        setDetailPengajuan(pengajuan);
        setModalDetailBuka(true);
    };

    return (
        <AuthenticatedLayout>
            <Head title="Pemrosesan Mutasi Aset" />

            <PageHeader
                breadcrumb={['FTI', 'Mutasi aset']}
                judul="Pemrosesan mutasi aset"
                deskripsi="Verifikasi ruangan & penanggung jawab tujuan serta eksekusi pemindahan aset yang telah disetujui Pimpinan."
            />

            {/* Flash Status */}
            {flash?.status && (
                <div className="mb-6">
                    <Alert nada="sukses">{flash.status}</Alert>
                </div>
            )}

            {/* StatGrid KPI */}
            <div className="mb-6">
                <StatGrid kolom={4}>
                    <StatCard
                        label="Siap diproses"
                        nilai={statistik.siap_diproses ?? 0}
                        keterangan="Disetujui Pimpinan"
                        nada="peringatan"
                    />
                    <StatCard
                        label="Menunggu persetujuan"
                        nilai={statistik.menunggu_persetujuan ?? 0}
                        keterangan="Diperiksa / Kadep"
                        nada="info"
                    />
                    <StatCard
                        label="Mutasi selesai"
                        nilai={statistik.mutasi_selesai ?? 0}
                        keterangan="Penempatan aktif baru"
                        nada="sukses"
                    />
                    <StatCard
                        label="Total aset dimutasi"
                        nilai={statistik.total_aset_dimutasi ?? 0}
                        keterangan="Unit aset fisik"
                        nada="netral"
                    />
                </StatGrid>
            </div>

            {/* Tab Navigasi Meja Kerja */}
            <div className="mb-6 flex border-b border-line">
                <button
                    type="button"
                    onClick={() => setTabAktif('antrean')}
                    className={`flex items-center gap-2 border-b-2 px-5 py-3 text-sm font-semibold transition-colors ${
                        tabAktif === 'antrean'
                            ? 'border-brand-600 text-brand-700'
                            : 'border-transparent text-ink-500 hover:text-ink-800'
                    }`}
                >
                    <span>Antrean mutasi siap diproses</span>
                    <Badge nada={antreanMutasi.length > 0 ? 'peringatan' : 'netral'}>
                        {antreanMutasi.length}
                    </Badge>
                </button>

                <button
                    type="button"
                    onClick={() => setTabAktif('riwayat')}
                    className={`flex items-center gap-2 border-b-2 px-5 py-3 text-sm font-semibold transition-colors ${
                        tabAktif === 'riwayat'
                            ? 'border-brand-600 text-brand-700'
                            : 'border-transparent text-ink-500 hover:text-ink-800'
                    }`}
                >
                    <span>Riwayat mutasi selesai</span>
                    <Badge nada="netral">{riwayatMutasi?.total ?? 0}</Badge>
                </button>
            </div>

            {/* Konten Tab 1: Antrean Mutasi Siap Diproses */}
            {tabAktif === 'antrean' && (
                <div className="space-y-6">
                    {antreanMutasi.length === 0 ? (
                        <Card>
                            <IsiKartu>
                                <EmptyState
                                    judul="Tidak ada mutasi yang siap diproses"
                                    deskripsi="Saat ini belum ada pengajuan mutasi aset dengan status 'Disetujui Pimpinan' yang menunggu eksekusi perpindahan fisik."
                                />
                            </IsiKartu>
                        </Card>
                    ) : (
                        <div className="space-y-4">
                            {antreanMutasi.map((pengajuan) => (
                                <Card
                                    key={pengajuan.id_pengajuan}
                                    className="overflow-hidden border-brand-200 shadow-sm"
                                >
                                    <div className="border-b border-line bg-surface/60 px-5 py-3">
                                        <div className="flex flex-wrap items-center justify-between gap-3">
                                            <div className="flex items-center gap-3">
                                                <Badge nada="sukses">Disetujui Pimpinan</Badge>
                                                <span className="font-bold text-ink-900">
                                                    {pengajuan.nomor_pengajuan}
                                                </span>
                                                <span className="text-xs text-ink-500">
                                                    Diajukan: {formatTanggal(pengajuan.tanggal_pengajuan)}
                                                </span>
                                            </div>
                                            <PrimaryButton
                                                type="button"
                                                onClick={() => handleBukaModalEksekusi(pengajuan)}
                                                className="text-xs"
                                            >
                                                Eksekusi perpindahan aset →
                                            </PrimaryButton>
                                        </div>
                                    </div>

                                    <IsiKartu className="space-y-4">
                                        <div className="grid grid-cols-1 gap-4 text-xs md:grid-cols-3">
                                            <div>
                                                <span className="text-ink-500">Pemohon / Pengusul:</span>
                                                <p className="font-semibold text-ink-900">
                                                    {pengajuan.pemohon?.nama_lengkap || '-'}
                                                </p>
                                                <p className="text-[11px] text-ink-500">
                                                    {pengajuan.pemohon?.unit?.nama_unit || 'Fakultas Teknologi Informasi'}
                                                </p>
                                            </div>
                                            <div className="md:col-span-2">
                                                <span className="text-ink-500">Perihal & Alasan Usulan:</span>
                                                <p className="font-medium whitespace-pre-wrap text-ink-900">
                                                    {pengajuan.keterangan || '-'}
                                                </p>
                                            </div>
                                        </div>

                                        {/* Tabel Rincian Aset */}
                                        <div className="overflow-x-auto rounded-lg border border-line">
                                            <table className="min-w-full text-xs">
                                                <thead>
                                                    <tr className="border-b border-line bg-surface/70 text-left font-semibold text-ink-600">
                                                        <th className="py-2.5 px-3">Kode & Nama Aset</th>
                                                        <th className="py-2.5 px-3">Kategori</th>
                                                        <th className="py-2.5 px-3">Ruangan & PJ Asal</th>
                                                        <th className="py-2.5 px-3">Ruangan & PJ Tujuan</th>
                                                    </tr>
                                                </thead>
                                                <tbody className="divide-y divide-line bg-white">
                                                    {(pengajuan.item_mutasi || []).map((it) => (
                                                        <tr key={it.id_item_mutasi} className="align-top">
                                                            <td className="py-2.5 px-3">
                                                                <p className="font-semibold text-ink-900">
                                                                    {it.aset?.nama_barang}
                                                                </p>
                                                                <p className="text-[11px] text-ink-500">
                                                                    {it.aset?.kode_aset}
                                                                </p>
                                                            </td>
                                                            <td className="py-2.5 px-3 text-ink-700">
                                                                {it.aset?.kategori?.nama_kategori || '-'}
                                                            </td>
                                                            <td className="py-2.5 px-3 text-ink-700">
                                                                <p className="font-medium text-ink-900">
                                                                    {it.ruanganAsal?.nama_ruangan ||
                                                                        it.aset?.penempatan_aktif?.ruangan?.nama_ruangan ||
                                                                        '-'}
                                                                </p>
                                                                <p className="text-[11px] text-ink-500">
                                                                    PJ: {it.penanggungJawabAsal?.nama_lengkap ||
                                                                        it.aset?.penempatan_aktif?.penanggung_jawab?.nama_lengkap ||
                                                                        '-'}
                                                                </p>
                                                            </td>
                                                            <td className="py-2.5 px-3">
                                                                <p className="font-semibold text-brand-700">
                                                                    {it.ruangan_tujuan?.nama_ruangan || '-'}
                                                                </p>
                                                                <p className="text-[11px] text-ink-500">
                                                                    PJ: {it.penanggung_jawab_tujuan?.nama_lengkap ||
                                                                        it.penanggungJawabBaru?.nama_lengkap ||
                                                                        'Tetap / Mengikuti ruangan'}
                                                                </p>
                                                            </td>
                                                        </tr>
                                                    ))}
                                                </tbody>
                                            </table>
                                        </div>

                                        {/* Dokumen Terlampir */}
                                        {pengajuan.dokumen && pengajuan.dokumen.length > 0 && (
                                            <div className="flex flex-wrap items-center gap-2 pt-1 text-xs">
                                                <span className="text-ink-500">Dokumen pendukung:</span>
                                                {pengajuan.dokumen.map((doc) => (
                                                    <a
                                                        key={doc.id_dokumen}
                                                        href={route('dokumen.unduh', doc.id_dokumen)}
                                                        target="_blank"
                                                        rel="noopener noreferrer"
                                                        className="inline-flex items-center gap-1.5 rounded-full border border-line bg-surface px-2.5 py-1 text-brand-600 hover:bg-brand-50 hover:underline"
                                                    >
                                                        <span>📎 {doc.nama_file}</span>
                                                    </a>
                                                ))}
                                            </div>
                                        )}
                                    </IsiKartu>
                                </Card>
                            ))}
                        </div>
                    )}
                </div>
            )}

            {/* Konten Tab 2: Riwayat Mutasi Selesai */}
            {tabAktif === 'riwayat' && (
                <div className="space-y-4">
                    <Card>
                        <div className="border-b border-line p-4">
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <div className="w-full max-w-sm">
                                    <SearchInput
                                        value={q}
                                        onChange={(e) => setQ(e.target.value)}
                                        placeholder="Cari nomor pengajuan, nama aset, pemohon..."
                                    />
                                </div>
                                <span className="text-xs text-ink-500">
                                    Total <strong>{riwayatMutasi?.total ?? 0}</strong> riwayat mutasi
                                </span>
                            </div>
                        </div>

                        <DataTable
                            kolom={[
                                { judul: 'Nomor & Tanggal', header: 'Nomor & Tanggal', kunci: 'nomor' },
                                { judul: 'Pemohon / Unit', header: 'Pemohon / Unit', kunci: 'pemohon' },
                                { judul: 'Aset & Pemindahan', header: 'Aset & Pemindahan', kunci: 'aset' },
                                { judul: 'Status', header: 'Status', kunci: 'status' },
                                { judul: 'Aksi', header: 'Aksi', kunci: 'aksi', className: 'text-right' },
                            ]}
                            baris={(riwayatMutasi?.data || []).map((p) => ({
                                id: p.id_pengajuan,
                                nomor: (
                                    <div>
                                        <p className="font-bold text-ink-900">{p.nomor_pengajuan}</p>
                                        <p className="text-[11px] text-ink-500">
                                            {formatTanggal(p.tanggal_pengajuan)}
                                        </p>
                                    </div>
                                ),
                                pemohon: (
                                    <div>
                                        <p className="font-medium text-ink-900">{p.pemohon?.nama_lengkap || '-'}</p>
                                        <p className="text-[11px] text-ink-500">
                                            {p.pemohon?.unit?.nama_unit || 'FTI'}
                                        </p>
                                    </div>
                                ),
                                aset: (
                                    <div className="space-y-1">
                                        {(p.item_mutasi || p.itemMutasi || []).map((it) => (
                                            <div key={it.id_item_mutasi} className="text-xs">
                                                <span className="font-semibold text-ink-900">{it.aset?.nama_barang}</span>
                                                <span className="text-ink-500"> ({it.aset?.kode_aset})</span>
                                                <div className="text-[11px] text-ink-600">
                                                    {it.ruanganAsal?.nama_ruangan || it.ruangan_asal?.nama_ruangan || 'Asal'} → <strong className="text-brand-700">{it.ruangan_tujuan?.nama_ruangan || it.ruanganTujuan?.nama_ruangan || 'Tujuan'}</strong>
                                                </div>
                                            </div>
                                        ))}
                                    </div>
                                ),
                                status: (
                                    <div>
                                        <Badge nada="sukses">Selesai</Badge>
                                        {p.berita_acara && p.berita_acara.length > 0 ? (
                                            <a
                                                href={route('bast.index', { q: p.berita_acara[0].nomor_bast })}
                                                className="block mt-1 text-[11px] font-semibold text-brand-700 hover:underline"
                                            >
                                                BAST: {p.berita_acara[0].nomor_bast}
                                            </a>
                                        ) : (
                                            <a
                                                href={route('bast.index')}
                                                className="block mt-1 text-[11px] text-ink-500 hover:text-brand-600"
                                            >
                                                + Buat BAST
                                            </a>
                                        )}
                                    </div>
                                ),
                                aksi: (
                                    <button
                                        type="button"
                                        onClick={() => handleBukaDetail(p)}
                                        className="text-xs font-semibold text-brand-600 hover:text-brand-800 hover:underline"
                                    >
                                        Lihat detail
                                    </button>
                                ),
                            }))}
                            kunciBaris="id"
                            kosong={
                                <EmptyState
                                    judul="Data mutasi tidak ditemukan"
                                    deskripsi="Tidak ada riwayat mutasi aset yang sesuai dengan kriteria pencarian Anda."
                                />
                            }
                        />

                        {riwayatMutasi && riwayatMutasi.links && (
                            <div className="p-4 border-t border-line">
                                <Pagination links={riwayatMutasi.links} />
                            </div>
                        )}
                    </Card>
                </div>
            )}

            <ModalEksekusiMutasi
                show={modalEksekusiBuka}
                onClose={() => setModalEksekusiBuka(false)}
                pengajuanEksekusi={pengajuanEksekusi}
                formEksekusi={formEksekusi}
                daftarRuangan={daftarRuangan}
                daftarPengguna={daftarPengguna}
                onItemChange={handleItemChange}
                onSubmit={handleSubmitEksekusi}
            />

            <ModalDetailMutasi
                show={modalDetailBuka}
                onClose={() => setModalDetailBuka(false)}
                detailPengajuan={detailPengajuan}
                formatTanggal={formatTanggal}
                ekstrakMutasiMeta={ekstrakMutasiMeta}
            />
        </AuthenticatedLayout>
    );
}
