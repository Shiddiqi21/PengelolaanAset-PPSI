import { ModalUnggahScanBast } from '@/Components/Bast/ModalArsipVerifikasiBast';
import ModalSusunBast from '@/Components/Bast/ModalSusunBast';
import PratinjauDokumenBast from '@/Components/Bast/PratinjauDokumenBast';
import {
    formatTanggal,
    getBadgeJenis,
    getBadgeStatusTtd,
    JENIS_BAST_RESMI,
} from '@/Components/Bast/bastKonstanta';
import PrimaryButton from '@/Components/PrimaryButton';
import Alert from '@/Components/ui/Alert';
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

export default function BastIndex({
    daftarBast,
    transaksiSiapBast = {},
    daftarAsetPilihan = [],
    statistik = {},
    hakAkses = {},
    filters = {},
}) {
    const { flash } = usePage().props;

    const [q, setQ] = useState(filters.q || '');
    const [filterJenis, setFilterJenis] = useState(filters.jenis || 'semua');
    const [filterTahun, setFilterTahun] = useState(filters.tahun || 'semua');
    const [filterStatusTtd, setFilterStatusTtd] = useState(filters.status_ttd || 'semua');
    const isFirstRender = useRef(true);

    const [bastTerpilih, setBastTerpilih] = useState(
        daftarBast?.data && daftarBast.data.length > 0 ? daftarBast.data[0] : null
    );

    const [modalBuatBuka, setModalBuatBuka] = useState(false);
    const [bastUntukArsip, setBastUntukArsip] = useState(null);

    useEffect(() => {
        if (daftarBast?.data && daftarBast.data.length > 0) {
            const refreshed = bastTerpilih
                ? daftarBast.data.find((b) => b.id_bast === bastTerpilih.id_bast)
                : null;
            setBastTerpilih(refreshed || daftarBast.data[0]);
        } else {
            setBastTerpilih(null);
        }
    }, [daftarBast]);

    useEffect(() => {
        if (isFirstRender.current) {
            isFirstRender.current = false;
            return;
        }

        const timer = setTimeout(() => {
            router.get(
                route('bast.index'),
                {
                    q: q || undefined,
                    jenis: filterJenis !== 'semua' ? filterJenis : undefined,
                    tahun: filterTahun !== 'semua' ? filterTahun : undefined,
                    status_ttd: filterStatusTtd !== 'semua' ? filterStatusTtd : undefined,
                },
                {
                    preserveState: true,
                    preserveScroll: true,
                    replace: true,
                }
            );
        }, 350);

        return () => clearTimeout(timer);
    }, [q, filterJenis, filterTahun, filterStatusTtd]);

    const kolomTabel = [
        {
            judul: 'Nomor BAST',
            render: (row) => (
                <button
                    type="button"
                    className="text-left"
                    onClick={() => setBastTerpilih(row)}
                >
                    <span className="font-bold text-ink-900 hover:text-brand-700">{row.nomor_bast}</span>
                    <p className="text-[11px] text-ink-500">{formatTanggal(row.tanggal_bast)}</p>
                </button>
            ),
        },
        {
            judul: 'Format BAST',
            render: (row) => getBadgeJenis(row.jenis_bast),
        },
        {
            judul: 'Para Pihak',
            render: (row) => (
                <div className="text-xs max-w-xs">
                    <p className="font-medium text-ink-800 truncate">{row.pihak_pertama}</p>
                    <p className="text-[11px] text-ink-500 truncate">→ {row.pihak_kedua}</p>
                </div>
            ),
        },
        {
            judul: 'Status Arsip',
            render: (row) => getBadgeStatusTtd(row.id_dokumen ? 'terverifikasi' : (row.status_tanda_tangan || 'belum_diunggah')),
        },
        {
            judul: 'Aksi',
            render: (row) => {
                const sudahDiunggah = Boolean(row.dokumen || row.id_dokumen);

                return (
                    <div className="flex flex-wrap items-center gap-1.5">
                        <button
                            type="button"
                            onClick={() => setBastTerpilih(row)}
                            className={`rounded px-2 py-1 text-xs font-semibold transition-colors ${
                                bastTerpilih?.id_bast === row.id_bast
                                    ? 'bg-brand-100 text-brand-800'
                                    : 'bg-surface text-ink-600 hover:bg-surface-elevated'
                            }`}
                        >
                            Pratinjau
                        </button>
                        <a
                            href={route('bast.pdf', row.id_bast) + '?mode=unduh'}
                            target="_blank"
                            rel="noreferrer"
                            className="rounded border border-line bg-surface px-2 py-1 text-xs font-semibold text-brand-700 hover:bg-brand-50"
                        >
                            PDF
                        </a>
                        <a
                            href={route('arsip-bast.word', row.id_bast)}
                            className="rounded border border-sky-200 bg-sky-50 px-2 py-1 text-xs font-semibold text-sky-800 hover:bg-sky-100"
                        >
                            Word
                        </a>
                        {hakAkses.bisaUnggahScan && !sudahDiunggah && (
                            <button
                                type="button"
                                onClick={() => setBastUntukArsip(row)}
                                className="rounded bg-amber-500 px-2 py-1 text-xs font-semibold text-white hover:bg-amber-600"
                            >
                                Unggah Scan
                            </button>
                        )}
                        {row.dokumen && (
                            <a
                                href={route('dokumen.unduh', row.dokumen.id_dokumen)}
                                target="_blank"
                                rel="noreferrer"
                                className="rounded border border-emerald-200 bg-emerald-50 px-2 py-1 text-xs font-semibold text-emerald-700 hover:bg-emerald-100"
                            >
                                Scan
                            </a>
                        )}
                    </div>
                );
            },
        },
    ];

    return (
        <AuthenticatedLayout>
            <Head title="Pembuatan & Arsip BAST Resmi" />

            <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-6">
                <PageHeader
                    breadcrumb={['FTI', 'Arsip BAST']}
                    judul="Pembuatan dan arsip BAST resmi"
                    deskripsi="Susun 4 format resmi BAST FTI Universitas Andalas, unduh PDF/Word untuk tanda tangan basah, lalu unggah bukti scan agar tercatat Terarsip (Sah)."
                />

                {hakAkses.bisaSusun && (
                    <PrimaryButton
                        type="button"
                        onClick={() => setModalBuatBuka(true)}
                        className="self-start sm:self-auto shrink-0"
                    >
                        + Buat BAST
                    </PrimaryButton>
                )}
            </div>

            {flash?.status && (
                <div className="mb-6">
                    <Alert nada="sukses">{flash.status}</Alert>
                </div>
            )}

            <div className="mb-6">
                <StatGrid kolom={3}>
                    <StatCard
                        label="Total BAST"
                        nilai={statistik.total_bast ?? 0}
                        keterangan="Seluruh 4 format resmi"
                        nada="netral"
                    />
                    <StatCard
                        label="Belum Unggah Scan"
                        nilai={statistik.draf_menunggu ?? 0}
                        keterangan="Menunggu tanda tangan basah"
                        nada="peringatan"
                    />
                    <StatCard
                        label="Terarsip (Sah)"
                        nilai={statistik.ttd_terverifikasi ?? 0}
                        keterangan="Scan BAST bertanda tangan sah"
                        nada="sukses"
                    />
                </StatGrid>
            </div>

            <div className="mb-8 space-y-4">
                <Card>
                    <IsiKartu>
                        <div className="flex flex-wrap items-center justify-between gap-3 mb-4">
                            <h3 className="font-bold text-ink-900 text-sm">
                                Daftar Arsip Berita Acara Serah Terima
                            </h3>

                            <div className="flex flex-wrap items-center gap-2">
                                <SearchInput
                                    value={q}
                                    onChange={(e) => setQ(e.target.value)}
                                    placeholder="Cari nomor BAST, pihak, barang..."
                                    className="w-full sm:w-60 text-xs"
                                />

                                <SelectInput
                                    value={filterJenis}
                                    onChange={(e) => setFilterJenis(e.target.value)}
                                    className="text-xs"
                                >
                                    <option value="semua">Semua format BAST</option>
                                    {JENIS_BAST_RESMI.map((j) => (
                                        <option key={j.id} value={j.id}>{j.label}</option>
                                    ))}
                                </SelectInput>

                                <SelectInput
                                    value={filterStatusTtd}
                                    onChange={(e) => setFilterStatusTtd(e.target.value)}
                                    className="text-xs"
                                >
                                    <option value="semua">Semua status arsip</option>
                                    <option value="belum_diunggah">Belum Unggah Scan</option>
                                    <option value="terverifikasi">Terarsip (Sah)</option>
                                </SelectInput>

                                <SelectInput
                                    value={filterTahun}
                                    onChange={(e) => setFilterTahun(e.target.value)}
                                    className="text-xs"
                                >
                                    <option value="semua">Semua tahun</option>
                                    <option value="2026">2026</option>
                                    <option value="2025">2025</option>
                                    <option value="2024">2024</option>
                                </SelectInput>
                            </div>
                        </div>

                        <DataTable
                            kolom={kolomTabel}
                            baris={daftarBast?.data || []}
                            kunciBaris="id_bast"
                            kosong={
                                <EmptyState
                                    judul="Data BAST tidak ditemukan"
                                    deskripsi="Belum ada dokumen berita acara yang sesuai dengan pencarian atau filter yang dipilih."
                                />
                            }
                        />

                        {daftarBast?.links && (
                            <div className="mt-4 border-t border-line pt-4">
                                <Pagination links={daftarBast.links} />
                            </div>
                        )}
                    </IsiKartu>
                </Card>
            </div>

            <PratinjauDokumenBast bastTerpilih={bastTerpilih} />

            <ModalSusunBast
                show={modalBuatBuka}
                onClose={() => setModalBuatBuka(false)}
                transaksiSiapBast={transaksiSiapBast}
                daftarAsetPilihan={daftarAsetPilihan}
            />

            <ModalUnggahScanBast
                show={Boolean(bastUntukArsip)}
                bast={bastUntukArsip}
                onClose={() => setBastUntukArsip(null)}
            />
        </AuthenticatedLayout>
    );
}
