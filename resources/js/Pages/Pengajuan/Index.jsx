import Badge from '@/Components/ui/Badge';
import Card from '@/Components/ui/Card';
import ConfirmDialog from '@/Components/ui/ConfirmDialog';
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

// Peta ikon dan warna untuk jenis pengajuan
const JENIS_META = {
    pengadaan:    { label: 'Pengadaan',         nada: 'info' },
    perbaikan:    { label: 'Perbaikan',         nada: 'peringatan' },
    mutasi:       { label: 'Mutasi',            nada: 'netral' },
    pengembalian: { label: 'Pengembalian Aset', nada: 'bahaya' },
    penghapusan:  { label: 'Pengembalian Aset', nada: 'bahaya' },
};

export default function Index({ daftarPengajuan, jumlahTampunganMenunggu = 0, filters }) {
    const [q, setQ] = useState(filters.q || '');
    const [jenis, setJenis] = useState(filters.jenis || '');
    const [status, setStatus] = useState(filters.status || '');
    const [memprosesId, setMemprosesId] = useState(null);
    const [targetAjukan, setTargetAjukan] = useState(null);
    const [targetHapus, setTargetHapus] = useState(null);
    const [sedangMenghapus, setSedangMenghapus] = useState(false);
    const isFirstRender = useRef(true);

    const handleAjukanKeFakultas = (baris) => {
        setTargetAjukan(baris);
    };

    const eksekusiAjukanKeFakultas = () => {
        if (!targetAjukan) return;
        setMemprosesId(targetAjukan.id_pengajuan);
        router.post(
            route('pemohon.pengajuan.kirim', targetAjukan.id_pengajuan),
            {},
            {
                preserveScroll: true,
                onFinish: () => {
                    setMemprosesId(null);
                    setTargetAjukan(null);
                },
            }
        );
    };

    const terapkanFilter = (pencarian, filterJenis, filterStatus) => {
        router.get(
            route('pemohon.pengajuan'),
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

    // Live search dengan debounce ~350ms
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

    const handleGantiJenis = (e) => {
        const val = e.target.value;
        setJenis(val);
    };

    const handleGantiStatus = (e) => {
        const val = e.target.value;
        setStatus(val);
    };

    const eksekusiHapusDraft = () => {
        if (!targetHapus) return;
        router.delete(route('pemohon.pengajuan.destroy', targetHapus.id_pengajuan), {
            preserveScroll: true,
            onStart: () => setSedangMenghapus(true),
            onFinish: () => {
                setSedangMenghapus(false);
                setTargetHapus(null);
            },
        });
    };

    const kolom = [
        {
            judul: 'Nomor & Jenis',
            render: (b) => {
                const meta = JENIS_META[b.jenis_pengajuan] ?? { label: b.jenis_label, nada: 'netral' };
                return (
                    <div>
                        <p className="font-semibold text-ink-900 whitespace-nowrap font-mono text-sm">{b.nomor_pengajuan}</p>
                        <div className="mt-0.5">
                            <Badge nada={meta.nada}>{meta.label}</Badge>
                        </div>
                    </div>
                );
            },
        },
        {
            kunci: 'tanggal_pengajuan',
            judul: 'Tanggal',
            className: 'whitespace-nowrap text-ink-600 text-xs',
        },
        {
            kunci: 'keterangan_singkat',
            judul: 'Perihal & Pengusul',
            render: (b) => {
                const jumlahItem = Array.isArray(b.items) ? b.items.length : 0;
                return (
                    <div className="max-w-xs space-y-0.5">
                        <p className="truncate text-sm font-medium text-ink-900" title={b.keterangan_singkat}>
                            {b.keterangan_singkat}
                        </p>
                        {jumlahItem > 0 && (
                            <p className="text-[11px] text-ink-500">
                                {jumlahItem} item aset/barang
                            </p>
                        )}
                        {b.is_tampungan_pegawai && (
                            <p className="text-[11px] font-semibold text-brand-700">
                                Usulan dari: {b.pengusul_nama} (Pegawai/Dosen)
                            </p>
                        )}
                    </div>
                );
            },
        },
        {
            judul: 'Estimasi Nilai',
            render: (b) => (
                <span className="font-medium text-ink-900 text-sm whitespace-nowrap">
                    {['mutasi', 'penghapusan', 'pengembalian'].includes(b.jenis_pengajuan) ? (
                        <span className="text-xs italic text-ink-400">-</span>
                    ) : b.jenis_pengajuan === 'perbaikan' && (!b.total_estimasi || b.total_estimasi === 0) ? (
                        <span className="text-xs italic text-ink-400">-</span>
                    ) : (
                        formatRupiah(b.total_estimasi)
                    )}
                </span>
            ),
        },
        {
            judul: 'Status',
            render: (b) => {
                const isRevisi = b.is_revisi && b.status === 'draft';
                return (
                    <div className="space-y-1">
                        <Badge nada={b.status_nada}>{b.status_label}</Badge>
                        {isRevisi && (
                            <p className="text-[10px] text-warn-700 font-semibold">Perlu direvisi</p>
                        )}
                    </div>
                );
            },
        },
        {
            judul: 'Aksi Tindak Lanjut',
            className: 'text-right whitespace-nowrap',
            render: (b) => {
                const isDraft = b.status === 'draft';
                const perluDokumen = ['pengadaan', 'mutasi', 'penghapusan', 'pengembalian'].includes(b.jenis_pengajuan);
                const punyaDokumen = (b.jumlah_dokumen ?? 0) > 0;

                return (
                    <div className="flex flex-wrap items-center justify-end gap-2">
                        {isDraft && b.jenis_pengajuan !== 'perbaikan' && (
                            <TombolLink
                                href={route('pemohon.pengajuan.edit', b.id_pengajuan)}
                                varian="sekunder"
                            >
                                {b.is_tampungan_pegawai ? 'Tindak Lanjuti / Edit' : 'Edit Draf'}
                            </TombolLink>
                        )}
                        {isDraft && (!perluDokumen || punyaDokumen) && (
                            <button
                                type="button"
                                disabled={memprosesId === b.id_pengajuan}
                                onClick={() => handleAjukanKeFakultas(b)}
                                className="inline-flex items-center rounded-lg bg-brand-600 px-3 py-1.5 text-xs font-semibold text-white shadow-sm transition hover:bg-brand-700 disabled:opacity-50"
                            >
                                {memprosesId === b.id_pengajuan ? 'Mengirim...' : 'Ajukan ke Fakultas'}
                            </button>
                        )}
                        {isDraft && !b.is_revisi && (
                            <button
                                type="button"
                                onClick={() => setTargetHapus(b)}
                                className="inline-flex items-center rounded-lg border border-rose-200 bg-rose-50 px-2.5 py-1.5 text-xs font-semibold text-rose-700 transition hover:bg-rose-100"
                            >
                                Hapus
                            </button>
                        )}
                        <TautanAksi href={route('pemohon.pengajuan.show', b.id_pengajuan)}>
                            {isDraft && b.is_tampungan_pegawai && perluDokumen && !punyaDokumen
                                ? 'Buka & Ajukan \u2192'
                                : 'Detail \u2192'}
                        </TautanAksi>
                    </div>
                );
            },
        },
    ];

    return (
        <AuthenticatedLayout>
            <Head title="Daftar & Status Pengajuan" />

            <PageHeader
                breadcrumb={['FTI', 'Daftar pengajuan']}
                judul="Daftar & status pengajuan"
                deskripsi="Lacak progres dan status usulan pengadaan, perbaikan, mutasi, dan pengembalian aset unit kerja ke Fakultas."
            >
                <div className="flex flex-wrap items-center gap-2">
                    <TombolLink href={route('pemohon.penghapusan')} varian="sekunder">
                        + Pengembalian
                    </TombolLink>
                    <TombolLink href={route('pemohon.mutasi')} varian="sekunder">
                        + Mutasi
                    </TombolLink>
                    <TombolLink href={route('pemohon.perbaikan')} varian="sekunder">
                        + Perbaikan
                    </TombolLink>
                    <TombolLink href={route('pemohon.pengadaan')} varian="sekunder">
                        + Pengadaan
                    </TombolLink>
                </div>
            </PageHeader>

            <div className="space-y-4">
                {/* Banner Usulan Anggota Unit yang Menunggu Tindak Lanjut Kepala Unit */}
                {jumlahTampunganMenunggu > 0 && (
                    <div className="flex flex-wrap items-center justify-between gap-3 rounded-kartu border border-brand-300 bg-brand-50 px-4 py-3.5">
                        <div className="max-w-3xl">
                            <p className="text-sm font-bold text-brand-900">
                                Terdapat {jumlahTampunganMenunggu} Usulan Anggota Unit (Pegawai/Dosen) yang Menunggu Tindak Lanjut Anda
                            </p>
                            <p className="mt-0.5 text-xs leading-relaxed text-brand-800">
                                Sebagai Kepala Unit, silakan klik tombol <strong>Tindak Lanjuti / Edit</strong> (untuk memeriksa spesifikasi & melampirkan berkas unit) atau klik <strong>Ajukan ke Fakultas</strong> untuk meneruskan usulan langsung ke Dekan.
                            </p>
                        </div>
                        <button
                            type="button"
                            onClick={() => setStatus('draft')}
                            className="rounded-lg bg-brand-600 px-3.5 py-2 text-xs font-semibold text-white shadow-sm transition hover:bg-brand-700"
                        >
                            Tampilkan Usulan Tampungan ({jumlahTampunganMenunggu})
                        </button>
                    </div>
                )}

                {/* Legenda Status Alur Terbaru */}
                <div className="flex flex-wrap items-center gap-2 rounded-lg border border-line bg-white px-4 py-3">
                    <span className="mr-1 text-xs font-semibold text-ink-500">Alur status:</span>
                    {[
                        { label: 'Draf / Tampungan', nada: 'netral' },
                        { label: 'Menunggu Dekan', nada: 'peringatan' },
                        { label: 'Verifikasi Wadek II', nada: 'info' },
                        { label: 'Konfirmasi Kepala Kantor', nada: 'info' },
                        { label: 'Disposisi Kasi Aset', nada: 'info' },
                        { label: 'Didisposisikan ke Operator', nada: 'sukses' },
                        { label: 'Sedang Dieksekusi', nada: 'info' },
                        { label: 'Selesai', nada: 'sukses' },
                        { label: 'Ditolak', nada: 'bahaya' },
                    ].map((s) => (
                        <Badge key={s.label} nada={s.nada}>{s.label}</Badge>
                    ))}
                </div>

                {/* Filter dan Pencarian */}
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <form onSubmit={handleSearch} className="w-full sm:max-w-xs">
                        <SearchInput
                            value={q}
                            onChange={(e) => setQ(e.target.value)}
                            placeholder="Cari nomor atau perihal..."
                        />
                    </form>

                    <div className="flex flex-wrap items-center gap-2">
                        <SelectInput
                            value={jenis}
                            onChange={handleGantiJenis}
                            className="text-xs"
                        >
                            <option value="">Semua jenis pengajuan</option>
                            <option value="pengadaan">Pengadaan</option>
                            <option value="perbaikan">Perbaikan</option>
                            <option value="mutasi">Mutasi</option>
                            <option value="pengembalian">Pengembalian Aset</option>
                        </SelectInput>

                        <SelectInput
                            value={status}
                            onChange={handleGantiStatus}
                            className="text-xs"
                        >
                            <option value="">Semua status</option>
                            <option value="draft">Draf / Perlu Revisi</option>
                            <option value="diajukan">Menunggu Persetujuan Dekan</option>
                            <option value="disetujui_dekan">Disetujui Dekan (Verifikasi Wadek II)</option>
                            <option value="ditolak_dekan">Ditolak Dekan (Verifikasi Wadek II)</option>
                            <option value="disetujui_wadek2">Diterima Wadek II (Konfirmasi Kakan)</option>
                            <option value="ditolak_wadek2">Ditolak / Revisi (Konfirmasi Kakan)</option>
                            <option value="diteruskan_kasi">Menunggu Disposisi Kasi Aset</option>
                            <option value="disetujui_pimpinan">Didisposisikan ke Operator</option>
                            <option value="diproses">Diproses Operator / Dalam Perbaikan</option>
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

                {/* Tabel Data Pengajuan */}
                <Card>
                    <DataTable
                        kolom={kolom}
                        baris={daftarPengajuan.data}
                        kunciBaris="id_pengajuan"
                        kosong={
                            <EmptyState
                                judul={(q || jenis || status) ? 'Data tidak ditemukan' : 'Belum ada pengajuan'}
                                deskripsi={
                                    (q || jenis || status)
                                        ? 'Tidak ada pengajuan yang cocok dengan kata kunci atau filter yang dipilih.'
                                        : 'Anda belum memiliki riwayat pengajuan. Gunakan tombol di atas untuk membuat pengajuan baru.'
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

            <ConfirmDialog
                show={targetAjukan !== null}
                judul="Ajukan resmi usulan ini ke Dekan?"
                pesan="Setelah diajukan, usulan dari Ketua Departemen langsung masuk ke Dekan, lalu diverifikasi Wakil Dekan II, dikonfirmasi Kepala Kantor, didisposisikan Kasi Aset, dan dieksekusi Operator."
                rincian={
                    targetAjukan ? (
                        <div className="space-y-1">
                            <p>
                                <strong>Nomor & Jenis:</strong> {targetAjukan.nomor_pengajuan} ({targetAjukan.jenis_label})
                            </p>
                            <p>
                                <strong>Perihal:</strong> {targetAjukan.keterangan_singkat}
                            </p>
                            {targetAjukan.is_tampungan_pegawai && (
                                <p>
                                    <strong>Pengusul Awal:</strong> {targetAjukan.pengusul_nama} (Pegawai/Dosen)
                                </p>
                            )}
                        </div>
                    ) : null
                }
                labelKonfirmasi="Ya, Ajukan ke Fakultas"
                memproses={memprosesId !== null}
                onKonfirmasi={eksekusiAjukanKeFakultas}
                onTutup={() => setTargetAjukan(null)}
            />

            <ConfirmDialog
                show={targetHapus !== null}
                judul="Hapus draf pengajuan ini?"
                pesan="Draf pengajuan beserta seluruh daftar item dan berkas lampirannya akan dihapus permanen. Aksi ini tidak dapat dibatalkan."
                rincian={
                    targetHapus ? (
                        <div className="space-y-1">
                            <p>
                                <strong>Nomor & Jenis:</strong> {targetHapus.nomor_pengajuan} ({targetHapus.jenis_label})
                            </p>
                            <p>
                                <strong>Perihal:</strong> {targetHapus.keterangan_singkat}
                            </p>
                        </div>
                    ) : null
                }
                varian="bahaya"
                labelKonfirmasi="Ya, Hapus Draf"
                memproses={sedangMenghapus}
                onKonfirmasi={eksekusiHapusDraft}
                onTutup={() => setTargetHapus(null)}
            />
        </AuthenticatedLayout>
    );
}
