import DangerButton from '@/Components/DangerButton';
import Modal from '@/Components/Modal';
import SecondaryButton from '@/Components/SecondaryButton';
import Badge from '@/Components/ui/Badge';
import Card from '@/Components/ui/Card';
import ConfirmDialog from '@/Components/ui/ConfirmDialog';
import DataTable from '@/Components/ui/DataTable';
import EmptyState from '@/Components/ui/EmptyState';
import Field from '@/Components/ui/Field';
import PageHeader from '@/Components/ui/PageHeader';
import Pagination from '@/Components/ui/Pagination';
import SearchInput from '@/Components/ui/SearchInput';
import SelectInput from '@/Components/ui/SelectInput';
import TombolLink from '@/Components/ui/TombolLink';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import Tabs from './Tabs';

export default function Index({ pengguna, filter, opsiPeran, calonPengganti = [] }) {
    const { auth } = usePage().props;
    const [q, setQ] = useState(filter.q);
    const [peran, setPeran] = useState(filter.peran);
    const [status, setStatus] = useState(filter.status);
    const [target, setTarget] = useState(null);
    const [targetHapus, setTargetHapus] = useState(null);
    const [idPengganti, setIdPengganti] = useState('');
    const [errorPengganti, setErrorPengganti] = useState('');
    const [memproses, setMemproses] = useState(false);
    const pertamaKali = useRef(true);

    const wajibPilihPengganti = Boolean(
        target?.is_aktif && (target?.jabatan_kritis_terakhir?.length ?? 0) > 0
    );

    const daftarCalon = target
        ? calonPengganti.filter((u) => u.id_pengguna !== target.id_pengguna)
        : [];

    const bukaTarget = (akun) => {
        setTarget(akun);
        setIdPengganti('');
        setErrorPengganti('');
    };

    const tutupModal = () => {
        if (memproses) return;
        setTarget(null);
        setIdPengganti('');
        setErrorPengganti('');
    };

    const adaFilter = q !== '' || peran !== '' || status !== '';

    const terapkan = (nilai) => {
        const params = Object.fromEntries(Object.entries(nilai).filter(([, v]) => v !== ''));

        router.get(route('pengguna.index'), params, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    useEffect(() => {
        if (pertamaKali.current) {
            pertamaKali.current = false;
            return;
        }

        const timer = setTimeout(() => {
            terapkan({ q, peran, status });
        }, 250);

        return () => clearTimeout(timer);
    }, [q]);

    const cari = (e) => {
        e.preventDefault();
        terapkan({ q, peran, status });
    };

    const aturUlang = () => {
        setQ('');
        setPeran('');
        setStatus('');
        terapkan({});
    };

    const hapusAkun = () => {
        if (!targetHapus) return;

        setMemproses(true);
        router.delete(route('pengguna.destroy', targetHapus.id_pengguna), {
            preserveScroll: true,
            onSuccess: () => {
                setTargetHapus(null);
            },
            onFinish: () => {
                setMemproses(false);
            },
        });
    };

    const ubahStatus = () => {
        if (!target) return;

        if (wajibPilihPengganti && !idPengganti) {
            setErrorPengganti('Pilih pejabat pengganti terlebih dahulu sebelum menonaktifkan akun ini.');
            return;
        }

        setMemproses(true);
        setErrorPengganti('');

        router.patch(
            route('pengguna.status', target.id_pengguna),
            wajibPilihPengganti ? { id_pengganti: idPengganti } : {},
            {
                preserveScroll: true,
                onSuccess: () => {
                    setTarget(null);
                    setIdPengganti('');
                },
                onError: (errors) => {
                    setErrorPengganti(errors.id_pengganti || errors.status || 'Gagal memproses perubahan status akun.');
                },
                onFinish: () => {
                    setMemproses(false);
                },
            }
        );
    };

    const kolom = [
        {
            judul: 'Nama',
            render: (b) => (
                <div>
                    <p className="font-semibold">{b.nama_lengkap}</p>
                    <p className="text-ink-600">{b.username}</p>
                </div>
            ),
        },
        {
            judul: 'Peran',
            render: (b) => (
                <div className="flex flex-wrap gap-1.5">
                    {b.peran.map((nama, i) => (
                        <Badge key={nama} nada={i === 0 ? 'sukses' : 'netral'}>
                            {nama}
                        </Badge>
                    ))}
                </div>
            ),
        },
        {
            judul: 'Unit / Departemen',
            render: (b) => <span className="text-ink-900">{b.unit || '—'}</span>,
        },
        {
            judul: 'Status',
            render: (b) => <Badge nada={b.is_aktif ? 'sukses' : 'netral'}>{b.is_aktif ? 'Aktif' : 'Nonaktif'}</Badge>,
        },
        {
            judul: 'Aksi',
            className: 'text-right',
            render: (b) => (
                <div className="flex justify-end gap-4 text-xs font-semibold">
                    <Link
                        href={route('aset.index', { pj: b.id_pengguna })}
                        className="text-ink-600 hover:text-brand-700 hover:underline"
                    >
                        Lihat aset
                    </Link>
                    <Link href={route('pengguna.edit', b.id_pengguna)} className="text-brand-600 hover:underline">
                        Ubah →
                    </Link>
                    {b.id_pengguna !== auth.user.id_pengguna && (
                        <button
                            type="button"
                            onClick={() => bukaTarget(b)}
                            className={b.is_aktif ? 'text-bahaya-600 hover:underline' : 'text-brand-600 hover:underline'}
                        >
                            {b.is_aktif ? 'Nonaktifkan' : 'Aktifkan'}
                        </button>
                    )}
                    {b.bisa_dihapus && (
                        <button
                            type="button"
                            onClick={() => setTargetHapus(b)}
                            className="text-bahaya-600 hover:underline"
                        >
                            Hapus
                        </button>
                    )}
                </div>
            ),
        },
    ];

    return (
        <AuthenticatedLayout>
            <Head title="Pengguna & hak akses" />

            <PageHeader
                breadcrumb={['FTI', 'Pengguna & hak akses']}
                judul="Pengguna & hak akses"
                deskripsi="Kelola akun, peran, dan status akses pengguna sistem."
            >
                <TombolLink href={route('pengguna.create')}>+ Tambah akun</TombolLink>
            </PageHeader>

            <Tabs aktif="akun" />

            <Card>
                <form onSubmit={cari} className="flex flex-wrap items-end gap-3 px-6 pb-4 pt-6">
                    <div className="min-w-[14rem] flex-1">
                        <label htmlFor="q" className="mb-1 block text-sm font-medium text-ink-900">
                            Cari
                        </label>
                        <SearchInput
                            id="q"
                            value={q}
                            onChange={(e) => setQ(e.target.value)}
                            placeholder="Nama, username, email, atau NIP"
                        />
                    </div>
                    <div>
                        <label htmlFor="peran" className="mb-1 block text-sm font-medium text-ink-900">
                            Peran
                        </label>
                        <SelectInput
                            id="peran"
                            value={peran}
                            onChange={(e) => {
                                setPeran(e.target.value);
                                terapkan({ q, peran: e.target.value, status });
                            }}
                            className="block"
                        >
                            <option value="">Semua peran</option>
                            {opsiPeran.map((p) => (
                                <option key={p.id_peran} value={p.id_peran}>
                                    {p.nama_peran}
                                </option>
                            ))}
                        </SelectInput>
                    </div>
                    <div>
                        <label htmlFor="status" className="mb-1 block text-sm font-medium text-ink-900">
                            Status
                        </label>
                        <SelectInput
                            id="status"
                            value={status}
                            onChange={(e) => {
                                setStatus(e.target.value);
                                terapkan({ q, peran, status: e.target.value });
                            }}
                            className="block"
                        >
                            <option value="">Semua status</option>
                            <option value="aktif">Aktif</option>
                            <option value="nonaktif">Nonaktif</option>
                        </SelectInput>
                    </div>
                    {adaFilter && <SecondaryButton type="button" onClick={aturUlang}>Atur ulang</SecondaryButton>}
                </form>

                <DataTable
                    kolom={kolom}
                    baris={pengguna.data}
                    kunciBaris="id_pengguna"
                    kosong={
                        <EmptyState
                            judul="Tidak ada akun yang cocok"
                            deskripsi={
                                adaFilter
                                    ? 'Ubah kata kunci atau filter, lalu coba lagi.'
                                    : 'Tambahkan akun pertama dengan tombol Tambah akun.'
                            }
                        />
                    }
                />

                <Pagination links={pengguna.links} from={pengguna.from} to={pengguna.to} total={pengguna.total} />
            </Card>

            <ConfirmDialog
                show={targetHapus !== null}
                judul="Hapus akun ini secara permanen?"
                pesan={`Akun ${targetHapus?.nama_lengkap} (${targetHapus?.username}) belum memiliki riwayat transaksi dan akan dihapus permanen dari sistem.`}
                labelKonfirmasi="Hapus permanen"
                nada="bahaya"
                memproses={memproses}
                onKonfirmasi={hapusAkun}
                onTutup={() => {
                    if (!memproses) setTargetHapus(null);
                }}
            />

            <ConfirmDialog
                show={target !== null && !wajibPilihPengganti}
                judul={target?.is_aktif ? 'Nonaktifkan akun ini?' : 'Aktifkan akun ini?'}
                pesan={
                    target?.is_aktif
                        ? `${target?.nama_lengkap} tidak akan bisa masuk ke sistem sampai akunnya diaktifkan kembali.`
                        : `${target?.nama_lengkap} akan bisa masuk ke sistem lagi.`
                }
                labelKonfirmasi={target?.is_aktif ? 'Nonaktifkan' : 'Aktifkan'}
                nada={target?.is_aktif ? 'bahaya' : 'normal'}
                memproses={memproses}
                onKonfirmasi={ubahStatus}
                onTutup={tutupModal}
            />

            <Modal show={target !== null && wajibPilihPengganti} maxWidth="lg" onClose={tutupModal}>
                <div className="p-6 space-y-5">
                    <div className="space-y-1.5">
                        <h3 className="text-lg font-bold text-ink-900">
                            Pilih Pejabat Pengganti Wajib
                        </h3>
                        <p className="text-sm text-ink-600">
                            Akun <span className="font-semibold text-ink-900">{target?.nama_lengkap}</span> adalah satu-satunya pemegang aktif jabatan{' '}
                            <span className="font-semibold text-bahaya-700">
                                {(target?.jabatan_kritis_terakhir || []).join(', ')}
                            </span>
                            . Pilih akun aktif sebagai pengganti agar alur persetujuan dan penandatangan dokumen resmi (BAST, DIR, Laporan) tetap berjalan.
                        </p>
                    </div>

                    <div className="rounded-lg border border-amber-200 bg-amber-50/70 px-3.5 py-2.5 text-xs text-amber-900">
                        Setelah dikonfirmasi, jabatan tersebut otomatis dialihkan ke pejabat pengganti, akun{' '}
                        <span className="font-semibold">{target?.nama_lengkap}</span> dinonaktifkan, dan seluruh dokumen baru langsung menggunakan nama &amp; NIP pejabat baru.
                    </div>

                    <Field
                        label="Pejabat Pengganti"
                        htmlFor="id_pengganti"
                        wajib
                        error={errorPengganti}
                    >
                        <SelectInput
                            id="id_pengganti"
                            value={idPengganti}
                            onChange={(e) => {
                                setIdPengganti(e.target.value);
                                setErrorPengganti('');
                            }}
                            className="w-full"
                        >
                            <option value="">-- Pilih pengguna aktif sebagai pengganti --</option>
                            {daftarCalon.map((u) => (
                                <option key={u.id_pengguna} value={u.id_pengguna}>
                                    {u.nama_lengkap} ({u.username}){u.unit ? ` — ${u.unit}` : ''}
                                </option>
                            ))}
                        </SelectInput>
                    </Field>

                    <div className="flex flex-wrap items-center justify-between gap-3 border-t border-line pt-4">
                        <Link
                            href={route('pengguna.create')}
                            className="text-xs font-semibold text-brand-600 hover:underline"
                        >
                            + Buat akun pejabat baru terlebih dahulu
                        </Link>
                        <div className="flex items-center gap-2">
                            <SecondaryButton type="button" onClick={tutupModal} disabled={memproses}>
                                Batal
                            </SecondaryButton>
                            <DangerButton
                                type="button"
                                onClick={ubahStatus}
                                disabled={!idPengganti || memproses}
                            >
                                {memproses ? 'Memproses...' : 'Alihkan Jabatan & Nonaktifkan'}
                            </DangerButton>
                        </div>
                    </div>
                </div>
            </Modal>
        </AuthenticatedLayout>
    );
}
