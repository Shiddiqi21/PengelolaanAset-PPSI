import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import Badge from '@/Components/ui/Badge';
import Card, { IsiKartu } from '@/Components/ui/Card';
import ConfirmDialog from '@/Components/ui/ConfirmDialog';
import DataTable from '@/Components/ui/DataTable';
import EmptyState from '@/Components/ui/EmptyState';
import Field from '@/Components/ui/Field';
import PageHeader from '@/Components/ui/PageHeader';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import Tabs from '../Pengguna/Tabs';

export default function Index({ daftarKategori = [], daftarGedung = [] }) {
    const [kategoriEdit, setKategoriEdit] = useState(null);
    const [gedungEdit, setGedungEdit] = useState(null);
    const [targetHapus, setTargetHapus] = useState(null);
    const [memprosesHapus, setMemprosesHapus] = useState(false);

    const formKategori = useForm({
        nama_kategori: '',
        keterangan: '',
    });

    const formGedung = useForm({
        nama_gedung: '',
        keterangan: '',
    });

    // --- Kategori Aset Handlers ---
    const mulaiEditKategori = (k) => {
        setKategoriEdit(k);
        formKategori.clearErrors();
        formKategori.setData({
            nama_kategori: k.nama_kategori || '',
            keterangan: k.keterangan || '',
        });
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

    // --- Gedung Handlers ---
    const mulaiEditGedung = (g) => {
        setGedungEdit(g);
        formGedung.clearErrors();
        formGedung.setData({
            nama_gedung: g.nama_gedung || '',
            keterangan: g.keterangan || '',
        });
    };

    const batalEditGedung = () => {
        setGedungEdit(null);
        formGedung.reset();
        formGedung.clearErrors();
    };

    const simpanGedung = (e) => {
        e.preventDefault();
        if (gedungEdit) {
            formGedung.put(route('referensi.gedung.update', gedungEdit.id_gedung), {
                preserveScroll: true,
                onSuccess: () => batalEditGedung(),
            });
            return;
        }
        formGedung.post(route('referensi.gedung.store'), {
            preserveScroll: true,
            onSuccess: () => formGedung.reset(),
        });
    };

    // --- Hapus Handler ---
    const konfirmasiHapus = () => {
        if (!targetHapus) return;
        setMemprosesHapus(true);

        let url = '';
        if (targetHapus.tipe === 'kategori') {
            url = route('referensi.kategori.destroy', targetHapus.id);
        } else if (targetHapus.tipe === 'gedung') {
            url = route('referensi.gedung.destroy', targetHapus.id);
        }

        router.delete(url, {
            preserveScroll: true,
            onFinish: () => {
                setMemprosesHapus(false);
                setTargetHapus(null);
            },
        });
    };

    const kolomKategori = [
        {
            judul: 'Nama kategori aset',
            render: (k) => <span className="font-semibold text-ink-900">{k.nama_kategori}</span>,
        },
        {
            judul: 'Keterangan',
            render: (k) => <span className="text-ink-600">{k.keterangan || '—'}</span>,
        },
        {
            judul: 'Digunakan pada',
            render: (k) => (
                <span className="text-xs text-ink-600">
                    {k.aset_count} aset · {k.rincian_pengajuan_count} pengajuan
                </span>
            ),
        },
        {
            judul: 'Aksi',
            className: 'text-right',
            render: (k) => {
                const dipakai = k.aset_count > 0 || k.rincian_pengajuan_count > 0;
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
                                onClick={() =>
                                    setTargetHapus({
                                        tipe: 'kategori',
                                        labelTipe: 'kategori aset',
                                        id: k.id_kategori,
                                        nama: k.nama_kategori,
                                    })
                                }
                                className="text-bahaya-600 hover:underline"
                            >
                                Hapus
                            </button>
                        )}
                    </div>
                );
            },
        },
    ];

    const kolomGedung = [
        {
            judul: 'Nama gedung',
            render: (g) => <span className="font-semibold text-ink-900">{g.nama_gedung}</span>,
        },
        {
            judul: 'Keterangan / Lokasi',
            render: (g) => <span className="text-ink-600">{g.keterangan || '—'}</span>,
        },
        {
            judul: 'Jumlah ruangan',
            render: (g) => (
                <Badge nada={g.ruangan_count > 0 ? 'sukses' : 'netral'}>
                    {g.ruangan_count} ruangan
                </Badge>
            ),
        },
        {
            judul: 'Aksi',
            className: 'text-right',
            render: (g) => {
                const dipakai = g.ruangan_count > 0;
                return (
                    <div className="flex justify-end gap-4 text-xs font-semibold">
                        <button
                            type="button"
                            onClick={() => mulaiEditGedung(g)}
                            className="text-brand-600 hover:underline"
                        >
                            Ubah
                        </button>
                        {!dipakai && (
                            <button
                                type="button"
                                onClick={() =>
                                    setTargetHapus({
                                        tipe: 'gedung',
                                        labelTipe: 'gedung',
                                        id: g.id_gedung,
                                        nama: g.nama_gedung,
                                    })
                                }
                                className="text-bahaya-600 hover:underline"
                            >
                                Hapus
                            </button>
                        )}
                    </div>
                );
            },
        },
    ];

    return (
        <AuthenticatedLayout>
            <Head title="Data referensi (Kategori, Gedung)" />

            <PageHeader
                breadcrumb={['FTI', 'Pengguna & hak akses', 'Data referensi']}
                judul="Data referensi master"
                deskripsi="Kelola daftar kategori aset inventaris serta gedung FTI Universitas Andalas."
                aksi={
                    <div className="flex flex-wrap gap-2">
                        <Link href={route('lokasi.index')}>
                            <SecondaryButton type="button">Kelola Ruangan & Lokasi →</SecondaryButton>
                        </Link>
                        <Link href={route('unit.index')}>
                            <SecondaryButton type="button">Kelola Unit & Sub-unit →</SecondaryButton>
                        </Link>
                    </div>
                }
            />

            <Tabs aktif="referensi" />

            <div className="space-y-6">
                {/* 1. CRUD KATEGORI ASET */}
                <Card
                    judul="Daftar kategori aset"
                >
                    <IsiKartu className="border-b border-line">
                        <form onSubmit={simpanKategori} className="grid grid-cols-1 items-start gap-3 md:grid-cols-12">
                            <Field
                                label={kategoriEdit ? `Ubah kategori: ${kategoriEdit.nama_kategori}` : 'Nama kategori aset'}
                                htmlFor="nama_kategori"
                                error={formKategori.errors.nama_kategori}
                                className="md:col-span-4"
                            >
                                <TextInput
                                    id="nama_kategori"
                                    value={formKategori.data.nama_kategori}
                                    onChange={(e) => formKategori.setData('nama_kategori', e.target.value)}
                                    placeholder="Contoh: Peralatan Jaringan & Server"
                                    className="block w-full"
                                    required
                                />
                            </Field>

                            <Field
                                label="Keterangan klasifikasi"
                                htmlFor="keterangan_kategori"
                                error={formKategori.errors.keterangan}
                                className="md:col-span-6"
                            >
                                <TextInput
                                    id="keterangan_kategori"
                                    value={formKategori.data.keterangan}
                                    onChange={(e) => formKategori.setData('keterangan', e.target.value)}
                                    placeholder="Contoh: Perangkat router, switch, rack server, dan access point kampus"
                                    className="block w-full"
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
                        kolom={kolomKategori}
                        baris={daftarKategori}
                        kunciBaris="id_kategori"
                        kosong={<EmptyState judul="Belum ada kategori aset" deskripsi="Tambahkan kategori aset melalui formulir di atas." />}
                    />
                </Card>

                {/* 3. CRUD GEDUNG */}
                <Card
                    judul="Daftar gedung lingkungan FTI"
                >
                    <IsiKartu className="border-b border-line">
                        <form onSubmit={simpanGedung} className="grid grid-cols-1 items-start gap-3 md:grid-cols-12">
                            <Field
                                label={gedungEdit ? `Ubah gedung: ${gedungEdit.nama_gedung}` : 'Nama gedung'}
                                htmlFor="nama_gedung"
                                error={formGedung.errors.nama_gedung}
                                className="md:col-span-4"
                            >
                                <TextInput
                                    id="nama_gedung"
                                    value={formGedung.data.nama_gedung}
                                    onChange={(e) => formGedung.setData('nama_gedung', e.target.value)}
                                    placeholder="Contoh: Gedung Laboratorium Terpadu FTI"
                                    className="block w-full"
                                    required
                                />
                            </Field>

                            <Field
                                label="Keterangan lokasi gedung"
                                htmlFor="keterangan_gedung"
                                error={formGedung.errors.keterangan}
                                className="md:col-span-6"
                            >
                                <TextInput
                                    id="keterangan_gedung"
                                    value={formGedung.data.keterangan}
                                    onChange={(e) => formGedung.setData('keterangan', e.target.value)}
                                    placeholder="Contoh: Kompleks FTI Kampus Unand Limau Manis"
                                    className="block w-full"
                                />
                            </Field>

                            <div className="mt-6 flex items-center gap-2 md:col-span-2">
                                <PrimaryButton disabled={formGedung.processing}>
                                    {gedungEdit ? 'Simpan' : '+ Tambah'}
                                </PrimaryButton>
                                {gedungEdit && (
                                    <SecondaryButton type="button" onClick={batalEditGedung}>
                                        Batal
                                    </SecondaryButton>
                                )}
                            </div>
                        </form>
                    </IsiKartu>

                    <DataTable
                        kolom={kolomGedung}
                        baris={daftarGedung}
                        kunciBaris="id_gedung"
                        kosong={<EmptyState judul="Belum ada data gedung" deskripsi="Tambahkan gedung melalui formulir di atas." />}
                    />
                </Card>
            </div>

            <ConfirmDialog
                show={targetHapus !== null}
                judul={`Hapus ${targetHapus?.labelTipe || 'data'} ini?`}
                pesan={`"${targetHapus?.nama}" akan dihapus secara permanen dari basis data referensi sistem.`}
                labelKonfirmasi="Ya, Hapus Data"
                nada="bahaya"
                memproses={memprosesHapus}
                onKonfirmasi={konfirmasiHapus}
                onTutup={() => setTargetHapus(null)}
            />
        </AuthenticatedLayout>
    );
}
