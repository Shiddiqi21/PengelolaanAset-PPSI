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
import SelectInput from '@/Components/ui/SelectInput';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import Tabs from '../Pengguna/Tabs';

const JENIS_UNIT_OPSI = [
    { value: 'fakultas', label: 'Fakultas' },
    { value: 'departemen', label: 'Departemen / Jurusan' },
    { value: 'unit_kerja', label: 'Unit Kerja' },
    { value: 'lainnya', label: 'Lainnya' },
];

export default function Index({ daftarUnit }) {
    const [unitEdit, setUnitEdit] = useState(null);
    const [targetHapus, setTargetHapus] = useState(null);
    const [memprosesHapus, setMemprosesHapus] = useState(false);

    const formUnit = useForm({
        nama_unit: '',
        jenis_unit: 'departemen',
    });

    const mulaiEditUnit = (u) => {
        setUnitEdit(u);
        formUnit.clearErrors();
        formUnit.setData({
            nama_unit: u.nama_unit,
            jenis_unit: u.jenis_unit,
        });
    };

    const batalEditUnit = () => {
        setUnitEdit(null);
        formUnit.reset();
        formUnit.clearErrors();
    };

    const simpanUnit = (e) => {
        e.preventDefault();

        if (unitEdit) {
            formUnit.put(route('unit.update', unitEdit.id_unit), {
                preserveScroll: true,
                onSuccess: () => batalEditUnit(),
            });
            return;
        }

        formUnit.post(route('unit.store'), {
            preserveScroll: true,
            onSuccess: () => formUnit.reset('nama_unit'),
        });
    };

    const konfirmasiHapus = () => {
        if (!targetHapus) return;
        setMemprosesHapus(true);

        router.delete(route('unit.destroy', targetHapus.id), {
            preserveScroll: true,
            onFinish: () => {
                setMemprosesHapus(false);
                setTargetHapus(null);
            },
        });
    };

    const kolomUnit = [
        {
            judul: 'Nama unit / departemen',
            render: (u) => <span className="font-semibold text-ink-900">{u.nama_unit}</span>,
        },
        {
            judul: 'Tingkat / Jenis',
            render: (u) => <Badge nada="info">{u.jenis_unit}</Badge>,
        },
        {
            judul: 'Pengguna & Ruangan Terdaftar',
            render: (u) => (
                <span className="text-ink-600">
                    {u.pengguna_count} akun · {u.ruangan_count} ruangan
                </span>
            ),
        },
        {
            judul: 'Aksi',
            className: 'text-right',
            render: (u) => {
                const dipakai = u.pengguna_count > 0 || u.ruangan_count > 0;

                return (
                    <div className="flex justify-end gap-4 text-xs font-semibold">
                        <button
                            type="button"
                            onClick={() => mulaiEditUnit(u)}
                            className="text-brand-600 hover:underline"
                        >
                            Ubah
                        </button>
                        {!dipakai && (
                            <button
                                type="button"
                                onClick={() =>
                                    setTargetHapus({
                                        id: u.id_unit,
                                        nama: u.nama_unit,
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
            <Head title="Unit / Departemen" />

            <PageHeader
                breadcrumb={['FTI', 'Pengguna & hak akses', 'Unit / Departemen']}
                judul="Pengguna & hak akses"
                deskripsi="Kelola daftar unit organisasi tingkat fakultas dan departemen/jurusan di FTI Universitas Andalas untuk penempatan akun pengguna dan ruangan."
            />

            <Tabs aktif="unit" />

            <div className="space-y-6">
                <Card
                    judul="Daftar unit & departemen"
                    deskripsi="Unit organisasi tingkat fakultas atau departemen/jurusan di lingkungan FTI Universitas Andalas."
                >
                    <IsiKartu className="border-b border-line">
                        <form onSubmit={simpanUnit} className="flex flex-wrap items-start gap-3">
                            <Field
                                label={unitEdit ? `Ubah unit: ${unitEdit.nama_unit}` : 'Nama unit / departemen baru'}
                                htmlFor="nama_unit"
                                error={formUnit.errors.nama_unit}
                                className="min-w-[16rem] flex-1"
                            >
                                <TextInput
                                    id="nama_unit"
                                    value={formUnit.data.nama_unit}
                                    onChange={(e) => formUnit.setData('nama_unit', e.target.value)}
                                    placeholder="Contoh: Departemen Sistem Informasi"
                                    className="block w-full"
                                    required
                                />
                            </Field>

                            <Field
                                label="Jenis unit"
                                htmlFor="jenis_unit"
                                error={formUnit.errors.jenis_unit}
                                className="w-56"
                            >
                                <SelectInput
                                    id="jenis_unit"
                                    value={formUnit.data.jenis_unit}
                                    onChange={(e) => formUnit.setData('jenis_unit', e.target.value)}
                                    className="block w-full"
                                >
                                    {JENIS_UNIT_OPSI.map((o) => (
                                        <option key={o.value} value={o.value}>
                                            {o.label}
                                        </option>
                                    ))}
                                </SelectInput>
                            </Field>

                            <div className="mt-6 flex items-center gap-2">
                                <PrimaryButton disabled={formUnit.processing}>
                                    {unitEdit ? 'Simpan perubahan' : '+ Tambah unit'}
                                </PrimaryButton>
                                {unitEdit && (
                                    <SecondaryButton type="button" onClick={batalEditUnit}>
                                        Batal
                                    </SecondaryButton>
                                )}
                            </div>
                        </form>
                    </IsiKartu>

                    <DataTable
                        kolom={kolomUnit}
                        baris={daftarUnit}
                        kunciBaris="id_unit"
                        kosong={
                            <EmptyState
                                judul="Belum ada unit"
                                deskripsi="Tambahkan unit atau departemen pertama melalui formulir di atas."
                            />
                        }
                    />
                </Card>
            </div>

            <ConfirmDialog
                show={targetHapus !== null}
                judul="Hapus unit / departemen ini?"
                pesan={`"${targetHapus?.nama}" akan dihapus secara permanen dari daftar unit organisasi.`}
                labelKonfirmasi="Ya, Hapus Unit"
                nada="bahaya"
                memproses={memprosesHapus}
                onKonfirmasi={konfirmasiHapus}
                onTutup={() => setTargetHapus(null)}
            />
        </AuthenticatedLayout>
    );
}
