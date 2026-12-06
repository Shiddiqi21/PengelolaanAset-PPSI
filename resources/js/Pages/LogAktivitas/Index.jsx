import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import Badge from '@/Components/ui/Badge';
import Card from '@/Components/ui/Card';
import DataTable from '@/Components/ui/DataTable';
import EmptyState from '@/Components/ui/EmptyState';
import PageHeader from '@/Components/ui/PageHeader';
import Pagination from '@/Components/ui/Pagination';
import SearchInput from '@/Components/ui/SearchInput';
import SelectInput from '@/Components/ui/SelectInput';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, router } from '@inertiajs/react';
import Tabs from '../Pengguna/Tabs';
import { useEffect, useRef, useState } from 'react';

const AKSI = {
    login: ['Masuk', 'netral'],
    logout: ['Keluar', 'netral'],
    login_gagal: ['Gagal masuk', 'bahaya'],
    tambah: ['Tambah', 'sukses'],
    ubah: ['Ubah', 'info'],
    hapus: ['Hapus', 'bahaya'],
    reset_password: ['Reset sandi', 'peringatan'],
    ubah_password: ['Ubah sandi', 'peringatan'],
    ubah_peran: ['Ubah peran', 'info'],
    kirim: ['Kirim pengajuan', 'info'],
    verifikasi: ['Verifikasi', 'info'],
    rekomendasi: ['Rekomendasi', 'info'],
    persetujuan: ['Persetujuan', 'sukses'],
    penolakan: ['Penolakan', 'bahaya'],
    kembalikan: ['Kembalikan revisi', 'peringatan'],
    ubah_status: ['Ubah status', 'info'],
    perolehan_aset: ['Perolehan aset', 'sukses'],
    perbarui_inventaris: ['Perbarui aset', 'info'],
    ekspor_aset: ['Ekspor aset', 'netral'],
    impor_aset: ['Impor aset', 'sukses'],
    penetapan_pj_ruangan: ['Penetapan PJ ruangan', 'info'],
    ekspor_lokasi: ['Ekspor lokasi', 'netral'],
    buat_draft_bast: ['Buat draf BAST', 'info'],
    arsipkan_bast: ['Arsipkan BAST', 'sukses'],
    simpan_draft_mutasi: ['Draf mutasi', 'netral'],
    kirim_pengajuan_mutasi: ['Ajukan mutasi', 'info'],
    kirim_ulang_mutasi: ['Kirim ulang mutasi', 'info'],
    update_draft_mutasi: ['Ubah draf mutasi', 'info'],
    eksekusi_mutasi: ['Eksekusi mutasi', 'sukses'],
    tambah_jadwal_pemeliharaan: ['Jadwal pemeliharaan', 'sukses'],
    update_pemeliharaan: ['Ubah pemeliharaan', 'info'],
    verifikasi_penerimaan: ['Verifikasi penerimaan', 'sukses'],
    simpan_draft_penghapusan: ['Draf penghapusan', 'netral'],
    kirim_pengajuan_penghapusan: ['Ajukan penghapusan', 'info'],
    kirim_ulang_penghapusan: ['Kirim ulang penghapusan', 'info'],
    update_draft_penghapusan: ['Ubah draf penghapusan', 'info'],
    eksekusi_penghapusan: ['Eksekusi penghapusan', 'bahaya'],
    buat_pengajuan_perbaikan: ['Ajukan perbaikan', 'info'],
    tugaskan_perbaikan: ['Tugaskan perbaikan', 'info'],
    selesaikan_perbaikan_vendor: ['Selesai perbaikan vendor', 'sukses'],
    update_tugas_teknisi: ['Progres teknisi', 'info'],
    update_pemeliharaan_teknisi: ['Realisasi pemeliharaan', 'sukses'],
};

const labelAksi = (aksi) => AKSI[aksi]?.[0] ?? aksi;

const formatWaktu = (waktu) => {
    if (!waktu) {
        return '-';
    }

    const tanggal = new Date(waktu.replace(' ', 'T'));

    return Number.isNaN(tanggal.getTime())
        ? waktu
        : tanggal.toLocaleString('id-ID', {
              day: 'numeric',
              month: 'short',
              year: 'numeric',
              hour: '2-digit',
              minute: '2-digit',
          });
};

function Rincian({ detail }) {
    if (!detail) {
        return <span className="text-ink-400">-</span>;
    }

    let objek = null;

    try {
        const hasil = JSON.parse(detail);
        objek = hasil && typeof hasil === 'object' && !Array.isArray(hasil) ? hasil : null;
    } catch {
        objek = null;
    }

    if (!objek) {
        return <span className="break-words text-ink-900">{detail}</span>;
    }

    return (
        <dl className="space-y-0.5">
            {Object.entries(objek).map(([kunci, nilai]) => {
                const teks = typeof nilai === 'object' && nilai !== null ? JSON.stringify(nilai) : String(nilai ?? '-');

                return (
                    <div key={kunci} className="flex gap-2">
                        <dt className="shrink-0 text-ink-600">{kunci}:</dt>
                        <dd className="break-words text-ink-900">{teks.length > 120 ? `${teks.slice(0, 120)}...` : teks}</dd>
                    </div>
                );
            })}
        </dl>
    );
}

export default function Index({ log, filter, opsiAksi, opsiTabel }) {
    const [nilai, setNilai] = useState(filter);
    const pertamaKali = useRef(true);
    const adaFilter = Object.values(nilai).some((v) => v !== '');

    const terapkan = (params) => {
        const bersih = Object.fromEntries(Object.entries(params).filter(([, v]) => v !== ''));

        router.get(route('log-aktivitas.index'), bersih, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const ubahLangsung = (kunci, isi) => {
        const baru = { ...nilai, [kunci]: isi };
        setNilai(baru);
        terapkan(baru);
    };

    useEffect(() => {
        if (pertamaKali.current) {
            pertamaKali.current = false;
            return;
        }

        const timer = setTimeout(() => {
            terapkan(nilai);
        }, 250);

        return () => clearTimeout(timer);
    }, [nilai.pengguna]);

    const cari = (e) => {
        e.preventDefault();
        terapkan(nilai);
    };

    const aturUlang = () => {
        const kosong = { pengguna: '', aksi: '', tabel: '', dari: '', sampai: '' };
        setNilai(kosong);
        terapkan(kosong);
    };

    const kolom = [
        { judul: 'Waktu', className: 'whitespace-nowrap', render: (b) => formatWaktu(b.waktu) },
        { judul: 'Pengguna', render: (b) => b.pengguna },
        { judul: 'Aksi', render: (b) => <Badge nada={AKSI[b.aksi]?.[1] ?? 'netral'}>{labelAksi(b.aksi)}</Badge> },
        {
            judul: 'Data',
            render: (b) => (
                <span className="text-ink-900">
                    {b.nama_tabel}
                    {b.id_data ? ` #${b.id_data}` : ''}
                </span>
            ),
        },
        { judul: 'Rincian', className: 'max-w-md', render: (b) => <Rincian detail={b.detail} /> },
    ];

    return (
        <AuthenticatedLayout>
            <Head title="Log aktivitas" />

            <PageHeader
                breadcrumb={['FTI', 'Pengguna & hak akses']}
                judul="Pengguna & hak akses"
                deskripsi="Riwayat masuk, keluar, dan perubahan data oleh pengguna sistem."
            />

            <Tabs aktif="log" />

            <Card>
                <form onSubmit={cari} className="flex flex-wrap items-end gap-3 px-6 pb-4 pt-6">
                    <div className="min-w-[12rem] flex-1">
                        <label htmlFor="pengguna" className="mb-1 block text-sm font-medium text-ink-900">
                            Pengguna
                        </label>
                        <SearchInput
                            id="pengguna"
                            value={nilai.pengguna}
                            onChange={(e) => setNilai((sebelumnya) => ({ ...sebelumnya, pengguna: e.target.value }))}
                            placeholder="Nama atau username"
                        />
                    </div>
                    <div>
                        <label htmlFor="aksi" className="mb-1 block text-sm font-medium text-ink-900">
                            Aksi
                        </label>
                        <SelectInput id="aksi" value={nilai.aksi} onChange={(e) => ubahLangsung('aksi', e.target.value)} className="block">
                            <option value="">Semua aksi</option>
                            {opsiAksi.map((a) => (
                                <option key={a} value={a}>
                                    {labelAksi(a)}
                                </option>
                            ))}
                        </SelectInput>
                    </div>
                    <div>
                        <label htmlFor="tabel" className="mb-1 block text-sm font-medium text-ink-900">
                            Data
                        </label>
                        <SelectInput id="tabel" value={nilai.tabel} onChange={(e) => ubahLangsung('tabel', e.target.value)} className="block">
                            <option value="">Semua data</option>
                            {opsiTabel.map((t) => (
                                <option key={t} value={t}>
                                    {t}
                                </option>
                            ))}
                        </SelectInput>
                    </div>
                    <div>
                        <label htmlFor="dari" className="mb-1 block text-sm font-medium text-ink-900">
                            Dari tanggal
                        </label>
                        <TextInput id="dari" type="date" value={nilai.dari} onChange={(e) => ubahLangsung('dari', e.target.value)} className="block" />
                    </div>
                    <div>
                        <label htmlFor="sampai" className="mb-1 block text-sm font-medium text-ink-900">
                            Sampai tanggal
                        </label>
                        <TextInput id="sampai" type="date" value={nilai.sampai} onChange={(e) => ubahLangsung('sampai', e.target.value)} className="block" />
                    </div>
                    {adaFilter && <SecondaryButton type="button" onClick={aturUlang}>Atur ulang</SecondaryButton>}
                </form>

                <DataTable
                    kolom={kolom}
                    baris={log.data}
                    kunciBaris="id_log"
                    kosong={
                        <EmptyState
                            judul="Tidak ada aktivitas yang cocok"
                            deskripsi={adaFilter ? 'Ubah filter, lalu coba lagi.' : 'Aktivitas akan tercatat otomatis saat pengguna masuk atau mengubah data.'}
                        />
                    }
                />

                <Pagination links={log.links} from={log.from} to={log.to} total={log.total} />
            </Card>
        </AuthenticatedLayout>
    );
}
