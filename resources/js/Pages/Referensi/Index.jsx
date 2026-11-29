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

export default function Index({ daftarVendor = [], daftarKategori = [], daftarGedung = [] }) {
    const [vendorEdit, setVendorEdit] = useState(null);
    const [kategoriEdit, setKategoriEdit] = useState(null);
    const [gedungEdit, setGedungEdit] = useState(null);
    const [targetHapus, setTargetHapus] = useState(null);
    const [memprosesHapus, setMemprosesHapus] = useState(false);

    const formVendor = useForm({
        nama_vendor: '',
        kontak: '',
        alamat: '',
    });

    const formKategori = useForm({
        nama_kategori: '',
        keterangan: '',
    });

    const formGedung = useForm({
        nama_gedung: '',
        keterangan: '',
    });

    // --- Vendor Handlers ---
    const mulaiEditVendor = (v) => {
        setVendorEdit(v);
        formVendor.clearErrors();
        formVendor.setData({
            nama_vendor: v.nama_vendor || '',
            kontak: v.kontak || '',
            alamat: v.alamat || '',
        });
    };

    const batalEditVendor = () => {
        setVendorEdit(null);
        formVendor.reset();
        formVendor.clearErrors();
    };

    const simpanVendor = (e) => {
        e.preventDefault();
        if (vendorEdit) {
            formVendor.put(route('referensi.vendor.update', vendorEdit.id_vendor), {
                preserveScroll: true,
                onSuccess: () => batalEditVendor(),
            });
            return;
        }
        formVendor.post(route('referensi.vendor.store'), {
            preserveScroll: true,
            onSuccess: () => formVendor.reset(),
        });
    };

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
        if (targetHapus.tipe === 'vendor') {
            url = route('referensi.vendor.destroy', targetHapus.id);
        } else if (targetHapus.tipe === 'kategori') {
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

    const kolomVendor = [
        {
            judul: 'Nama vendor / pemasok',
            render: (v) => <span className="font-semibold text-ink-900">{v.nama_vendor}</span>,
        },
        {
            judul: 'Kontak',
            render: (v) => <span className="text-ink-600">{v.kontak || '—'}</span>,
        },
        {
            judul: 'Alamat',
            render: (v) => <span className="text-ink-600">{v.alamat || '—'}</span>,
        },
        {
            judul: 'Penerimaan terkait',
            render: (v) => {
                const jml = v.dipakai_count ?? v.penerimaan_aset_count ?? 0;
                return (
                    <Badge nada={jml > 0 ? 'info' : 'netral'}>
                        {jml} transaksi
                    </Badge>
                );
            },
        },
        {
            judul: 'Aksi',
            className: 'text-right',
            render: (v) => {
                const dipakai = (v.dipakai_count ?? v.penerimaan_aset_count ?? 0) > 0;
                return (
                    <div className="flex justify-end gap-4 text-xs font-semibold">
                        <button
                            type="button"
                            onClick={() => mulaiEditVendor(v)}
                            className="text-brand-600 hover:underline"
                        >
                            Ubah
                        </button>
                        {!dipakai && (
                            <button
                                type="button"
                                onClick={() =>
                                    setTargetHapus({
                                        tipe: 'vendor',
                                        labelTipe: 'vendor pemasok',
                                        id: v.id_vendor,
                                        nama: v.nama_vendor,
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
            <Head title="Data referensi (Vendor, Kategori, Gedung)" />

            <PageHeader
                breadcrumb={['FTI', 'Pengguna & hak akses', 'Data referensi']}
                judul="Data referensi master"
                deskripsi="Kelola daftar vendor pemasok pengadaan, kategori aset inventaris, serta gedung FTI Universitas Andalas."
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
                {/* 1. CRUD VENDOR PEMASOK */}
                <Card
                    judul="Daftar vendor & pemasok pengadaan"
                    deskripsi="Mitra rekanan penyedia barang yang dipilih saat verifikasi penerimaan aset baru."
                >
                    <IsiKartu className="border-b border-line">
                        <form onSubmit={simpanVendor} className="grid grid-cols-1 items-start gap-3 md:grid-cols-12">
                            <Field
                                label={vendorEdit ? `Ubah vendor: ${vendorEdit.nama_vendor}` : 'Nama vendor / perusahaan'}
                                htmlFor="nama_vendor"
                                error={formVendor.errors.nama_vendor}
                                className="md:col-span-4"
                            >
                                <TextInput
                                    id="nama_vendor"
                                    value={formVendor.data.nama_vendor}
                                    onChange={(e) => formVendor.setData('nama_vendor', e.target.value)}
                                    placeholder="Contoh: PT Solusi Teknologi Andalas"
                                    className="block w-full"
                                    required
                                />
                            </Field>

                            <Field
                                label="Kontak / Telepon"
                                htmlFor="kontak_vendor"
                                error={formVendor.errors.kontak}
                                className="md:col-span-3"
                            >
                                <TextInput
                                    id="kontak_vendor"
                                    value={formVendor.data.kontak}
                                    onChange={(e) => formVendor.setData('kontak', e.target.value)}
                                    placeholder="Contoh: 0751-72499 / 0812..."
                                    className="block w-full"
                                />
                            </Field>

                            <Field
                                label="Alamat vendor"
                                htmlFor="alamat_vendor"
                                error={formVendor.errors.alamat}
                                className="md:col-span-3"
                            >
                                <TextInput
                                    id="alamat_vendor"
                                    value={formVendor.data.alamat}
                                    onChange={(e) => formVendor.setData('alamat', e.target.value)}
                                    placeholder="Contoh: Jl. Khatib Sulaiman No. 45 Padang"
                                    className="block w-full"
                                />
                            </Field>

                            <div className="mt-6 flex items-center gap-2 md:col-span-2">
                                <PrimaryButton disabled={formVendor.processing}>
                                    {vendorEdit ? 'Simpan' : '+ Tambah'}
                                </PrimaryButton>
                                {vendorEdit && (
                                    <SecondaryButton type="button" onClick={batalEditVendor}>
                                        Batal
                                    </SecondaryButton>
                                )}
                            </div>
                        </form>
                    </IsiKartu>

                    <DataTable
                        kolom={kolomVendor}
                        baris={daftarVendor}
                        kunciBaris="id_vendor"
                        kosong={<EmptyState judul="Belum ada data vendor" deskripsi="Tambahkan vendor pemasok melalui formulir di atas." />}
                    />
                </Card>

                {/* 2. CRUD KATEGORI ASET */}
                <Card
                    judul="Daftar kategori aset"
                    deskripsi="Klasifikasi jenis aset tetap yang digunakan pada formulir usulan pengadaan dan master inventaris."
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
                    deskripsi="Gedung fisik tempat ruangan laboratorium, kelas, dan administrasi berada. Untuk menambah ruangan di dalam gedung, buka menu Lokasi & penanggung jawab."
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
