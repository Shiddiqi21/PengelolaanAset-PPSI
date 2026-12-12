import Modal from '@/Components/Modal';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import Alert from '@/Components/ui/Alert';
import Badge from '@/Components/ui/Badge';
import Card, { IsiKartu } from '@/Components/ui/Card';
import ConfirmDialog from '@/Components/ui/ConfirmDialog';
import DataTable from '@/Components/ui/DataTable';
import EmptyState from '@/Components/ui/EmptyState';
import Field from '@/Components/ui/Field';
import PageHeader from '@/Components/ui/PageHeader';
import Pagination from '@/Components/ui/Pagination';
import SearchInput from '@/Components/ui/SearchInput';
import SelectInput from '@/Components/ui/SelectInput';
import StatCard, { StatGrid } from '@/Components/ui/StatCard';
import StatusText from '@/Components/ui/StatusText';
import TautanAksi from '@/Components/ui/TautanAksi';
import TombolLink from '@/Components/ui/TombolLink';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, router, useForm } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';

const TAB_STATUS = [
    { nilai: '', label: 'Semua aset' },
    { nilai: 'aktif', label: 'Aktif' },
    { nilai: 'dalam_perbaikan', label: 'Dalam perbaikan' },
    { nilai: 'disimpan_gudang', label: 'Gudang Fakultas' },
    { nilai: 'dilelang', label: 'Dilelang' },
    { nilai: 'dihapus', label: 'Dihapus' },
];

export default function Index({ kpi, aset, filter, opsiKategori, opsiLokasi, opsiPj = [], opsiTahun = [] }) {
    const [q, setQ] = useState(filter.q ?? '');
    const [status, setStatus] = useState(filter.status ?? '');
    const [kategori, setKategori] = useState(filter.kategori ?? '');
    const [kondisi, setKondisi] = useState(filter.kondisi ?? '');
    const [lokasi, setLokasi] = useState(filter.lokasi ?? '');
    const [pj, setPj] = useState(filter.pj ?? '');
    const [tahun, setTahun] = useState(filter.tahun ?? '');
    const [modalImpor, setModalImpor] = useState(false);
    const [kategoriEdit, setKategoriEdit] = useState(null);
    const [targetHapusKategori, setTargetHapusKategori] = useState(null);
    const [memprosesHapusKategori, setMemprosesHapusKategori] = useState(false);
    const timerCari = useRef(null);
    const kartuKategoriRef = useRef(null);

    const imporForm = useForm({
        berkas: null,
        mode_duplikat: 'lewati',
    });

    const formKategori = useForm({
        kode_kategori: '',
        nama_kategori: '',
        masa_manfaat_tahun: 5,
    });

    const mulaiEditKategori = (k) => {
        setKategoriEdit(k);
        formKategori.clearErrors();
        formKategori.setData({
            kode_kategori: k.kode_kategori || '',
            nama_kategori: k.nama_kategori || '',
            masa_manfaat_tahun: k.masa_manfaat_tahun ?? 5,
        });
        kartuKategoriRef.current?.scrollIntoView({ behavior: 'smooth', block: 'center' });
    };

    const batalEditKategori = () => {
        setKategoriEdit(null);
        formKategori.reset();
        formKategori.clearErrors();
    };

    const simpanKategori = (e) => {
        e.preventDefault();
        if (kategoriEdit) {
            formKategori.put(route('referensi.kategori.update', kategoriEdit.id_kategori), {
                preserveScroll: true,
                onSuccess: () => batalEditKategori(),
            });
            return;
        }
        formKategori.post(route('referensi.kategori.store'), {
            preserveScroll: true,
            onSuccess: () => formKategori.reset(),
        });
    };

    const konfirmasiHapusKategori = () => {
        if (!targetHapusKategori) return;
        setMemprosesHapusKategori(true);
        router.delete(route('referensi.kategori.destroy', targetHapusKategori.id_kategori), {
            preserveScroll: true,
            onFinish: () => {
                setMemprosesHapusKategori(false);
                setTargetHapusKategori(null);
            },
        });
    };

    const adaFilter = q !== '' || status !== '' || kategori !== '' || kondisi !== '' || lokasi !== '' || pj !== '' || tahun !== '';

    const terapkan = (nilaiBaru) => {
        const params = Object.fromEntries(
            Object.entries(nilaiBaru).filter(([, v]) => v !== '' && v !== null && v !== undefined)
        );

        router.get(route('aset.index'), params, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    useEffect(() => {
        return () => {
            if (timerCari.current) {
                clearTimeout(timerCari.current);
            }
        };
    }, []);

    const ubahKataKunci = (nilai) => {
        setQ(nilai);

        if (timerCari.current) {
            clearTimeout(timerCari.current);
        }

        timerCari.current = setTimeout(() => {
            terapkan({ q: nilai, status, kategori, kondisi, lokasi, pj, tahun });
        }, 300);
    };

    const cari = (e) => {
        e.preventDefault();
        if (timerCari.current) {
            clearTimeout(timerCari.current);
        }
        terapkan({ q, status, kategori, kondisi, lokasi, pj, tahun });
    };

    const pilihTabStatus = (nilaiStatus) => {
        setStatus(nilaiStatus);
        terapkan({ q, status: nilaiStatus, kategori, kondisi, lokasi, pj, tahun });
    };

    const aturUlang = () => {
        setQ('');
        setStatus('');
        setKategori('');
        setKondisi('');
        setLokasi('');
        setPj('');
        setTahun('');
        terapkan({});
    };

    const kirimImpor = (e) => {
        e.preventDefault();
        imporForm.post(route('aset.import'), {
            forceFormData: true,
            onSuccess: () => {
                setModalImpor(false);
                imporForm.reset();
            },
        });
    };

    const paramEkspor = Object.fromEntries(
        Object.entries({ q, status, kategori, kondisi, lokasi, pj, tahun }).filter(([, v]) => v !== '')
    );

    const kolom = [
        {
            kunci: 'kode_aset',
            judul: 'Kode aset',
            className: 'font-semibold whitespace-nowrap',
        },
        {
            kunci: 'nama_barang',
            judul: 'Nama aset',
        },
        {
            kunci: 'tahun_perolehan',
            judul: 'Tahun perolehan',
            className: 'whitespace-nowrap text-center',
            render: (b) => b.tahun_perolehan || '-',
        },
        {
            kunci: 'lokasi',
            judul: 'Lokasi',
        },
        {
            judul: 'Penanggung jawab',
            render: (b) =>
                b.penanggung_jawab ? (
                    <span className="text-ink-900">{b.penanggung_jawab}</span>
                ) : (
                    <span className="text-xs font-medium text-amber-700">Belum ada PJ</span>
                ),
        },
        {
            judul: 'Kondisi',
            render: (b) => <StatusText nada={b.kondisi_nada}>{b.kondisi_label}</StatusText>,
        },
        {
            kunci: 'harga_perolehan_label',
            judul: 'Nilai perolehan',
            className: 'whitespace-nowrap',
        },
        {
            judul: 'Aksi',
            render: (b) => <TautanAksi href={route('aset.show', b.id_aset)}>Lihat</TautanAksi>,
        },
    ];

    return (
        <AuthenticatedLayout>
            <Head title="Master aset" />

            <PageHeader
                breadcrumb={['FTI', 'Master aset']}
                judul="Master aset"
                deskripsi="Sumber data inventaris tetap dan referensi kategori aset Fakultas Teknologi Informasi."
            >
                <div className="flex flex-wrap items-center gap-2">
                    <SecondaryButton
                        type="button"
                        onClick={() =>
                            kartuKategoriRef.current?.scrollIntoView({ behavior: 'smooth', block: 'start' })
                        }
                    >
                        Kelola kategori aset
                    </SecondaryButton>
                    <TombolLink href={route('aset.create')}>+ Tambah aset</TombolLink>
                </div>
            </PageHeader>

            <StatGrid>
                {kpi.map((item) => (
                    <StatCard key={item.label} {...item} />
                ))}
            </StatGrid>

            <section className="mt-6 rounded-kartu border border-line bg-white">
                <header className="px-6 pt-6">
                    <div className="flex flex-wrap items-baseline gap-x-4 gap-y-1">
                        <h2 className="text-lg font-semibold text-ink-900">Daftar inventaris</h2>
                        <div className="flex items-center gap-1.5 text-xs font-medium text-brand-600">
                            <button
                                type="button"
                                onClick={() => setModalImpor(true)}
                                className="hover:underline focus:outline-none"
                            >
                                Impor data
                            </button>
                            <span aria-hidden="true">·</span>
                            <a href={route('aset.export', paramEkspor)} className="hover:underline">
                                Ekspor Excel
                            </a>
                        </div>
                    </div>

                    <nav aria-label="Filter status aset" className="mt-4 flex flex-wrap gap-6 border-b border-line">
                        {TAB_STATUS.map((t) => {
                            const aktif = status === t.nilai;

                            return (
                                <button
                                    key={t.label}
                                    type="button"
                                    onClick={() => pilihTabStatus(t.nilai)}
                                    aria-current={aktif ? 'page' : undefined}
                                    className={`-mb-px border-b-2 pb-2.5 text-sm transition ${
                                        aktif
                                            ? 'border-brand-600 font-semibold text-brand-700'
                                            : 'border-transparent text-ink-600 hover:border-line hover:text-ink-900'
                                    }`}
                                >
                                    {t.label}
                                </button>
                            );
                        })}
                    </nav>
                </header>

                <form onSubmit={cari} className="space-y-3 px-6 py-4">
                    <div className="flex flex-wrap items-center gap-3">
                        <div className="min-w-[16rem] flex-1">
                            <SearchInput
                                id="cari-aset"
                                value={q}
                                onChange={(e) => ubahKataKunci(e.target.value)}
                                placeholder="Cari kode, nama aset, atau nama dosen/pegawai..."
                                aria-label="Cari kode, nama aset, atau nama dosen/pegawai"
                            />
                        </div>
                        {adaFilter && (
                            <SecondaryButton type="button" onClick={aturUlang}>
                                Atur ulang
                            </SecondaryButton>
                        )}
                    </div>

                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-5">
                        <SelectInput
                            id="filter-kategori"
                            value={kategori}
                            onChange={(e) => {
                                const val = e.target.value;
                                setKategori(val);
                                terapkan({ q, status, kategori: val, kondisi, lokasi, pj, tahun });
                            }}
                            aria-label="Filter kategori"
                            className="w-full py-2.5 text-sm"
                        >
                            <option value="">Semua kategori</option>
                            {opsiKategori.map((k) => (
                                <option key={k.id_kategori} value={k.id_kategori}>
                                    {k.nama_kategori}
                                </option>
                            ))}
                        </SelectInput>

                        <SelectInput
                            id="filter-tahun"
                            value={tahun}
                            onChange={(e) => {
                                const val = e.target.value;
                                setTahun(val);
                                terapkan({ q, status, kategori, kondisi, lokasi, pj, tahun: val });
                            }}
                            aria-label="Filter tahun perolehan"
                            className="w-full py-2.5 text-sm"
                        >
                            <option value="">Semua tahun perolehan</option>
                            {opsiTahun.map((t) => (
                                <option key={t} value={t}>
                                    Tahun {t}
                                </option>
                            ))}
                        </SelectInput>

                        <SelectInput
                            id="filter-kondisi"
                            value={kondisi}
                            onChange={(e) => {
                                const val = e.target.value;
                                setKondisi(val);
                                terapkan({ q, status, kategori, kondisi: val, lokasi, pj, tahun });
                            }}
                            aria-label="Filter kondisi"
                            className="w-full py-2.5 text-sm"
                        >
                            <option value="">Semua kondisi</option>
                            <option value="baik">Baik</option>
                            <option value="kurang_baik">Rusak ringan</option>
                            <option value="rusak_berat">Rusak berat</option>
                        </SelectInput>

                        <SelectInput
                            id="filter-lokasi"
                            value={lokasi}
                            onChange={(e) => {
                                const val = e.target.value;
                                setLokasi(val);
                                terapkan({ q, status, kategori, kondisi, lokasi: val, pj, tahun });
                            }}
                            aria-label="Filter lokasi"
                            className="w-full py-2.5 text-sm"
                        >
                            <option value="">Semua lokasi</option>
                            <option value="belum_ditempatkan">Belum ditempatkan (Gudang / Menunggu BAST)</option>
                            {opsiLokasi.map((r) => (
                                <option key={r.id_ruangan} value={r.id_ruangan}>
                                    {r.nama_ruangan ?? r.nomor_ruangan}
                                </option>
                            ))}
                        </SelectInput>

                        <SelectInput
                            id="filter-pj"
                            value={pj}
                            onChange={(e) => {
                                const val = e.target.value;
                                setPj(val);
                                terapkan({ q, status, kategori, kondisi, lokasi, pj: val, tahun });
                            }}
                            aria-label="Filter penanggung jawab"
                            className="w-full py-2.5 text-sm"
                        >
                            <option value="">Semua penanggung jawab</option>
                            <option value="sudah_ada">Sudah ada penanggung jawab</option>
                            <option value="belum_ada">Belum ada penanggung jawab</option>
                            {opsiPj.map((u) => (
                                <option key={u.id_pengguna} value={u.id_pengguna}>
                                    {u.nama_lengkap}
                                </option>
                            ))}
                        </SelectInput>
                    </div>
                </form>

                <DataTable
                    kolom={kolom}
                    baris={aset.data}
                    kunciBaris="id_aset"
                    kosong={
                        <EmptyState
                            judul="Tidak ada data aset yang cocok"
                            deskripsi={
                                adaFilter
                                    ? 'Ubah kata kunci pencarian atau pilihan filter untuk menampilkan inventaris.'
                                    : 'Tambahkan aset pertama menggunakan tombol + Tambah aset di kanan atas.'
                            }
                        >
                            {!adaFilter && <TombolLink href={route('aset.create')}>+ Tambah aset</TombolLink>}
                        </EmptyState>
                    }
                />

                <Pagination links={aset.links} from={aset.from} to={aset.to} total={aset.total} />
            </section>

            <Alert nada="info" className="mt-6">
                Gunakan kode inventaris unik. Riwayat perubahan, lokasi, dan penanggung jawab tetap tersimpan ketika data aset diperbarui.
            </Alert>

            {/* Bagian CRUD Referensi Kategori Aset */}
            <div ref={kartuKategoriRef} className="mt-6">
                <Card
                    judul="Referensi kategori aset"
                >
                    <IsiKartu className="border-b border-line">
                        <form onSubmit={simpanKategori} className="grid grid-cols-1 items-start gap-3 md:grid-cols-12">
                            <Field
                                label="Kode kategori"
                                htmlFor="kode_kategori"
                                error={formKategori.errors.kode_kategori}
                                className="md:col-span-3"
                            >
                                <TextInput
                                    id="kode_kategori"
                                    value={formKategori.data.kode_kategori}
                                    onChange={(e) => formKategori.setData('kode_kategori', e.target.value)}
                                    placeholder="Contoh: KOM"
                                    className="block w-full font-mono uppercase"
                                    required
                                />
                            </Field>

                            <Field
                                label={
                                    kategoriEdit
                                        ? `Ubah kategori: ${kategoriEdit.nama_kategori}`
                                        : 'Nama kategori aset'
                                }
                                htmlFor="nama_kategori"
                                error={formKategori.errors.nama_kategori}
                                className="md:col-span-5"
                            >
                                <TextInput
                                    id="nama_kategori"
                                    value={formKategori.data.nama_kategori}
                                    onChange={(e) => formKategori.setData('nama_kategori', e.target.value)}
                                    placeholder="Contoh: Komputer & Perangkat Jaringan"
                                    className="block w-full"
                                    required
                                />
                            </Field>

                            <Field
                                label="Masa manfaat (tahun)"
                                htmlFor="masa_manfaat_tahun"
                                error={formKategori.errors.masa_manfaat_tahun}
                                className="md:col-span-2"
                            >
                                <TextInput
                                    id="masa_manfaat_tahun"
                                    type="number"
                                    min="1"
                                    max="50"
                                    value={formKategori.data.masa_manfaat_tahun}
                                    onChange={(e) => formKategori.setData('masa_manfaat_tahun', e.target.value)}
                                    className="block w-full"
                                    required
                                />
                            </Field>

                            <div className="mt-6 flex items-center gap-2 md:col-span-2">
                                <PrimaryButton disabled={formKategori.processing}>
                                    {kategoriEdit ? 'Simpan' : '+ Tambah'}
                                </PrimaryButton>
                                {kategoriEdit && (
                                    <SecondaryButton type="button" onClick={batalEditKategori}>
                                        Batal
                                    </SecondaryButton>
                                )}
                            </div>
                        </form>
                    </IsiKartu>

                    <DataTable
                        kolom={[
                            {
                                judul: 'Kode',
                                render: (k) => (
                                    <span className="font-mono text-xs font-bold text-brand-700">
                                        {k.kode_kategori}
                                    </span>
                                ),
                            },
                            {
                                judul: 'Nama kategori aset',
                                render: (k) => <span className="font-semibold text-ink-900">{k.nama_kategori}</span>,
                            },
                            {
                                judul: 'Masa manfaat',
                                render: (k) => (
                                    <span className="text-ink-600">{k.masa_manfaat_tahun ?? 5} tahun</span>
                                ),
                            },
                            {
                                judul: 'Digunakan pada',
                                render: (k) => (
                                    <Badge
                                        nada={
                                            (k.aset_count ?? 0) + (k.item_pengadaan_count ?? 0) > 0
                                                ? 'info'
                                                : 'netral'
                                        }
                                    >
                                        {k.aset_count ?? 0} aset · {k.item_pengadaan_count ?? 0} pengadaan
                                    </Badge>
                                ),
                            },
                            {
                                judul: 'Aksi',
                                className: 'text-right',
                                render: (k) => {
                                    const dipakai = (k.aset_count ?? 0) + (k.item_pengadaan_count ?? 0) > 0;
                                    return (
                                        <div className="flex justify-end gap-4 text-xs font-semibold">
                                            <button
                                                type="button"
                                                onClick={() => mulaiEditKategori(k)}
                                                className="text-brand-600 hover:underline"
                                            >
                                                Ubah
                                            </button>
                                            {!dipakai && (
                                                <button
                                                    type="button"
                                                    onClick={() => setTargetHapusKategori(k)}
                                                    className="text-bahaya-600 hover:underline"
                                                >
                                                    Hapus
                                                </button>
                                            )}
                                        </div>
                                    );
                                },
                            },
                        ]}
                        baris={opsiKategori}
                        kunciBaris="id_kategori"
                        kosong={
                            <EmptyState
                                judul="Belum ada kategori aset"
                                deskripsi="Tambahkan kategori aset menggunakan formulir di atas."
                            />
                        }
                    />
                </Card>
            </div>

            <ConfirmDialog
                show={targetHapusKategori !== null}
                judul="Hapus kategori aset ini?"
                pesan={`Kategori "${targetHapusKategori?.nama_kategori}" (${targetHapusKategori?.kode_kategori}) akan dihapus secara permanen dari sistem.`}
                labelKonfirmasi="Ya, Hapus Kategori"
                nada="bahaya"
                memproses={memprosesHapusKategori}
                onKonfirmasi={konfirmasiHapusKategori}
                onTutup={() => setTargetHapusKategori(null)}
            />

            <Modal show={modalImpor} maxWidth="md" onClose={() => setModalImpor(false)}>
                <form onSubmit={kirimImpor} className="p-6">
                    <h2 className="text-lg font-semibold text-ink-900">Impor data inventaris aset</h2>
                    <p className="mt-1.5 text-sm text-ink-600">
                        Mendukung berkas <strong>Excel (.xlsx)</strong> (termasuk hasil Ekspor Excel langsung) maupun{' '}
                        <strong>CSV (.csv)</strong> pemisah koma/titik koma dengan minimal kolom{' '}
                        <code className="rounded bg-surface px-1.5 py-0.5 text-xs text-ink-900">Kode Aset</code> dan{' '}
                        <code className="rounded bg-surface px-1.5 py-0.5 text-xs text-ink-900">Nama Aset</code>.
                    </p>

                    <div className="mt-4 space-y-4">
                        <Field label="Berkas Excel (.xlsx) atau CSV (.csv)" htmlFor="berkas-impor" error={imporForm.errors.berkas}>
                            <input
                                id="berkas-impor"
                                type="file"
                                accept=".xlsx,.csv,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
                                onChange={(e) => imporForm.setData('berkas', e.target.files?.[0] ?? null)}
                                className="block w-full rounded-lg border border-line bg-white px-3 py-2 text-sm text-ink-900 file:mr-3 file:rounded-md file:border-0 file:bg-brand-50 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-brand-700 hover:file:bg-brand-100"
                                required
                            />
                        </Field>

                        <Field label="Jika ditemukan Kode Aset yang sudah terdaftar" htmlFor="mode-duplikat">
                            <SelectInput
                                id="mode-duplikat"
                                value={imporForm.data.mode_duplikat}
                                onChange={(e) => imporForm.setData('mode_duplikat', e.target.value)}
                                className="w-full"
                            >
                                <option value="lewati">Lewati data duplikat (aman — data lama tidak berubah)</option>
                                <option value="perbarui">Perbarui / timpa data lama dengan isi berkas</option>
                            </SelectInput>
                        </Field>
                    </div>

                    <div className="mt-6 flex justify-end gap-2.5">
                        <SecondaryButton type="button" onClick={() => setModalImpor(false)}>
                            Batal
                        </SecondaryButton>
                        <PrimaryButton disabled={imporForm.processing}>Impor sekarang</PrimaryButton>
                    </div>
                </form>
            </Modal>
        </AuthenticatedLayout>
    );
}
