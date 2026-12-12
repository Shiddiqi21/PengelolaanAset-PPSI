import Modal from '@/Components/Modal';
import PanelKebutuhanBarangTeknisi from '@/Components/Teknisi/PanelKebutuhanBarangTeknisi';
import PilihanTindakanTeknisiBertahap from '@/Components/Teknisi/PilihanTindakanTeknisiBertahap';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import Badge from '@/Components/ui/Badge';
import Card from '@/Components/ui/Card';
import DataTable from '@/Components/ui/DataTable';
import EmptyState from '@/Components/ui/EmptyState';
import Field from '@/Components/ui/Field';
import PageHeader from '@/Components/ui/PageHeader';
import Pagination from '@/Components/ui/Pagination';
import SearchInput from '@/Components/ui/SearchInput';
import TabNav from '@/Components/ui/TabNav';
import TautanAksi from '@/Components/ui/TautanAksi';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, router, useForm } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';

function formatRupiah(angka) {
    if (!angka || angka === 0) return 'Rp 0';
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: 0,
        maximumFractionDigits: 0,
    }).format(angka);
}

const OPSI_TINDAK_TEKNISI = [
    {
        value: 'mulai_pemeriksaan',
        label: 'Mulai Pemeriksaan',
        sub: 'Sedang memeriksa kondisi aset',
        nada: 'info',
    },
    {
        value: 'kerjakan_sendiri',
        label: 'Kerjakan Sendiri',
        sub: 'Dikerjakan langsung oleh teknisi',
        nada: 'info',
    },
    {
        value: 'butuh_vendor',
        label: 'Butuh Bantuan Vendor',
        sub: 'Wajib isi alasan & unggah bukti bon',
        nada: 'peringatan',
    },
    {
        value: 'butuh_pengadaan',
        label: 'Butuh Pengadaan Barang',
        sub: 'Wajib isi kebutuhan & unggah bukti',
        nada: 'peringatan',
    },
    {
        value: 'tidak_dapat_diperbaiki',
        label: 'Tidak Dapat Diperbaiki',
        sub: 'Teruskan ke Kasi Aset dengan alasan',
        nada: 'bahaya',
    },
    {
        value: 'selesai',
        label: 'Selesai Dikerjakan',
        sub: 'Pekerjaan selesai tanpa menunggu persetujuan Kasi',
        nada: 'sukses',
    },
    {
        value: 'dibatalkan',
        label: 'Batalkan Pekerjaan',
        sub: 'Batalkan tugas dengan alasan tercatat',
        nada: 'bahaya',
    },
];

// Badge kondisi aset
function KondisiBadge({ kondisi }) {
    const map = {
        baik: { label: 'Baik', nada: 'sukses' },
        kurang_baik: { label: 'Rusak Ringan', nada: 'peringatan' },
        rusak_ringan: { label: 'Rusak Ringan', nada: 'peringatan' },
        rusak_berat: { label: 'Rusak Berat', nada: 'bahaya' },
        dalam_perbaikan: { label: 'Dalam Perbaikan', nada: 'info' },
    };
    const meta = map[kondisi] ?? { label: kondisi ?? '-', nada: 'netral' };
    return <Badge nada={meta.nada}>{meta.label}</Badge>;
}

function PilihanDanBuktiPemeriksaan({
    item,
    form,
    isPemeliharaan = false,
    prefixId = 'perbaikan',
    butuhKeterangan,
    butuhBukti,
}) {
    const terkunciTotal = item.bisa_diproses === false;
    const belumJadwal = isPemeliharaan && item.bisa_dikerjakan === false;
    const perluAlasan = butuhKeterangan(form.data.aksi);
    const perluFile = butuhBukti(form.data.aksi);

    const nadaClass = (nada) => {
        if (nada === 'sukses') return 'border-brand-500 bg-brand-50/60';
        if (nada === 'peringatan') return 'border-amber-500 bg-amber-50/60';
        if (nada === 'bahaya') return 'border-rose-500 bg-rose-50/60';
        return 'border-info-500 bg-info-50/60';
    };

    const labelAlasan = {
        butuh_vendor: 'Keterangan Kebutuhan Vendor (Wajib)',
        butuh_pengadaan: 'Alasan Kebutuhan Pembelian Barang / Suku Cadang',
        tidak_dapat_diperbaiki: 'Alasan Aset Tidak Dapat Diperbaiki (Wajib)',
        dibatalkan: 'Alasan Pembatalan Pekerjaan (Wajib)',
    }[form.data.aksi] ?? 'Keterangan Tambahan';

    return (
        <div className="space-y-4">
            {item.nama_vendor && (
                <div className="rounded-lg border border-emerald-200 bg-emerald-50/70 p-3 text-xs text-emerald-900">
                    <p className="font-semibold">Vendor Ditetapkan oleh Kasi Aset: {item.nama_vendor}</p>
                    <p className="mt-0.5">
                        Anda tetap menjadi penanggung jawab internal. Pantau pekerjaan vendor lalu lengkapi hasil dan tandai selesai setelah rampung.
                    </p>
                </div>
            )}

            {item.catatan_kasi && (
                <div className="rounded-lg border border-brand-200 bg-brand-50/70 p-3 text-xs text-brand-900">
                    <p className="font-semibold">Arahan / Keputusan Kasi Aset:</p>
                    <p className="mt-1 whitespace-pre-wrap">{item.catatan_kasi}</p>
                </div>
            )}

            {terkunciTotal && (
                <div className="rounded-lg border border-amber-200 bg-amber-50 p-3 text-xs text-amber-900">
                    <p className="font-semibold">Menunggu Tindak Lanjut Kasi Aset</p>
                    <p className="mt-0.5">
                        Hasil pemeriksaan sudah dikirim ke Kasi Aset. Anda dapat melanjutkan pekerjaan setelah Kasi Aset memberikan keputusan atau arahan.
                    </p>
                </div>
            )}

            {!terkunciTotal && belumJadwal && (
                <div className="rounded-lg border border-peringatan-200 bg-peringatan-50 p-3 text-xs text-peringatan-800 space-y-1">
                    <p className="font-semibold">Jadwal pelaksanaan: {item.tanggal_jadwal}</p>
                    <p>
                        Anda sudah dapat melakukan pemeriksaan awal atau melaporkan kebutuhan vendor/pengadaan, namun pengerjaan mandiri dan penyelesaian baru dapat dilakukan pada atau setelah tanggal jadwal.
                    </p>
                </div>
            )}

            {(form.errors.status || form.errors._aksi_resolved) && (
                <div className="rounded-lg border border-bahaya-200 bg-bahaya-50 p-3 text-xs font-medium text-bahaya-700">
                    {form.errors.status || form.errors._aksi_resolved}
                </div>
            )}

            <Field label="Tindakan / Status Pemeriksaan & Pengerjaan" htmlFor={`aksi_${prefixId}`}>
                <div className="grid grid-cols-1 gap-2 sm:grid-cols-2">
                    {OPSI_TINDAK_TEKNISI.filter(
                        (opt) => !(isPemeliharaan && opt.value === 'tidak_dapat_diperbaiki')
                    ).map((opt) => {
                        const opsiTerkunci =
                            terkunciTotal || (belumJadwal && ['kerjakan_sendiri', 'selesai'].includes(opt.value));

                        return (
                            <label
                                key={opt.value}
                                className={`flex items-start gap-2.5 rounded-lg border p-3 transition ${
                                    opsiTerkunci
                                        ? 'cursor-not-allowed opacity-55 border-line bg-surface'
                                        : form.data.aksi === opt.value
                                          ? `cursor-pointer ${nadaClass(opt.nada)}`
                                          : 'cursor-pointer border-line hover:bg-surface'
                                }`}
                            >
                                <input
                                    type="radio"
                                    name={`aksi_${prefixId}`}
                                    value={opt.value}
                                    disabled={opsiTerkunci}
                                    checked={form.data.aksi === opt.value}
                                    onChange={(e) => form.setData('aksi', e.target.value)}
                                    className="mt-0.5 text-brand-600 focus:ring-brand-600"
                                />
                                <div>
                                    <p className="text-sm font-semibold text-ink-900">{opt.label}</p>
                                    <p className="text-[11px] text-ink-500">{opt.sub}</p>
                                </div>
                            </label>
                        );
                    })}
                </div>
            </Field>

            <Field
                label="Hasil Pemeriksaan Fisik Aset"
                htmlFor={`hasil_pemeriksaan_${prefixId}`}
                error={form.errors.hasil_pemeriksaan}
            >
                <textarea
                    id={`hasil_pemeriksaan_${prefixId}`}
                    rows={3}
                    disabled={terkunciTotal}
                    className="block w-full rounded-lg border-line text-sm text-ink-900 placeholder:text-ink-400 focus:border-brand-600 focus:ring-brand-600 disabled:bg-surface disabled:cursor-not-allowed"
                    value={form.data.hasil_pemeriksaan}
                    onChange={(e) => form.setData('hasil_pemeriksaan', e.target.value)}
                    placeholder="Catat hasil pengecekan awal kondisi komponen dan temuan kerusakan..."
                />
            </Field>

            {perluAlasan && (
                <Field
                    label={labelAlasan}
                    htmlFor={`alasan_tindak_lanjut_${prefixId}`}
                    error={form.errors.alasan_tindak_lanjut}
                >
                    <textarea
                        id={`alasan_tindak_lanjut_${prefixId}`}
                        rows={3}
                        required={!terkunciTotal}
                        disabled={terkunciTotal}
                        className="block w-full rounded-lg border-line text-sm text-ink-900 placeholder:text-ink-400 focus:border-brand-600 focus:ring-brand-600 disabled:bg-surface disabled:cursor-not-allowed"
                        value={form.data.alasan_tindak_lanjut}
                        onChange={(e) => form.setData('alasan_tindak_lanjut', e.target.value)}
                        placeholder="Jelaskan secara rinci kebutuhan vendor, daftar suku cadang, atau alasan teknis..."
                    />
                </Field>
            )}

            {(perluFile || item.bukti_url) && (
                <Field
                    label={
                        perluFile && !item.bukti_url
                            ? 'Foto Bon / Bukti Kebutuhan (Wajib JPG, PNG, WEBP, atau PDF maks. 5 MB)'
                            : 'Lampiran Foto Bon / Bukti Pemeriksaan (Opsional ganti)'
                    }
                    htmlFor={`bukti_pemeriksaan_${prefixId}`}
                    error={form.errors.bukti_pemeriksaan}
                >
                    <div className="space-y-2">
                        {item.bukti_url && (
                            <a
                                href={item.bukti_url}
                                target="_blank"
                                rel="noopener noreferrer"
                                className="inline-flex items-center gap-1.5 rounded-md border border-brand-200 bg-brand-50 px-3 py-1.5 text-xs font-semibold text-brand-700 hover:bg-brand-100"
                            >
                                Lihat bukti pemeriksaan tersimpan ↗
                            </a>
                        )}
                        {!terkunciTotal && (
                            <input
                                id={`bukti_pemeriksaan_${prefixId}`}
                                type="file"
                                accept=".jpg,.jpeg,.png,.webp,.pdf"
                                required={perluFile && !item.bukti_url}
                                onChange={(e) => form.setData('bukti_pemeriksaan', e.target.files?.[0] ?? null)}
                                className="block w-full text-xs text-ink-700 file:mr-3 file:rounded-lg file:border-0 file:bg-brand-50 file:px-3 file:py-2 file:text-xs file:font-semibold file:text-brand-700 hover:file:bg-brand-100"
                            />
                        )}
                    </div>
                </Field>
            )}
        </div>
    );
}

export default function TugasIndex({
    daftarTugas,
    daftarPemeliharaan,
    tabAktif = 'perbaikan',
    filters = {},
}) {
    const [q, setQ] = useState(filters.q || '');
    const isFirstRender = useRef(true);

    // State & Form Modal Perbaikan
    const [modalPerbaikanBuka, setModalPerbaikanBuka] = useState(false);
    const [targetPerbaikan, setTargetPerbaikan] = useState(null);
    const [formKebutuhanPerbaikanTerbuka, setFormKebutuhanPerbaikanTerbuka] = useState(false);

    const formPerbaikan = useForm({
        aksi: 'mulai_pemeriksaan',
        hasil_pemeriksaan: '',
        alasan_tindak_lanjut: '',
        bukti_pemeriksaan: null,
        hasil_perbaikan: '',
        biaya_aktual: '',
        kondisi_akhir: 'baik',
    });

    // State & Form Modal Pemeliharaan
    const [modalPemeliharaanBuka, setModalPemeliharaanBuka] = useState(false);
    const [targetPemeliharaan, setTargetPemeliharaan] = useState(null);
    const [formKebutuhanPemeliharaanTerbuka, setFormKebutuhanPemeliharaanTerbuka] = useState(false);

    useEffect(() => {
        if (targetPerbaikan) {
            const terbaru = (daftarTugas?.data ?? []).find(
                (it) => it.id_item_perbaikan === targetPerbaikan.id_item_perbaikan
            );
            if (terbaru) setTargetPerbaikan(terbaru);
        }
        if (targetPemeliharaan) {
            const terbaruPmh = (daftarPemeliharaan?.data ?? []).find(
                (p) => p.id_pemeliharaan === targetPemeliharaan.id_pemeliharaan
            );
            if (terbaruPmh) setTargetPemeliharaan(terbaruPmh);
        }
    }, [daftarTugas, daftarPemeliharaan]);

    const formPemeliharaan = useForm({
        aksi: 'mulai_pemeriksaan',
        hasil_pemeriksaan: '',
        alasan_tindak_lanjut: '',
        bukti_pemeriksaan: null,
        tanggal_pelaksanaan: '',
        uraian: '',
        biaya: '',
    });

    const terapkanFilter = (keyword, tab) => {
        router.get(
            route('teknisi.tugas'),
            {
                q: keyword || undefined,
                tab: tab !== 'perbaikan' ? tab : undefined,
            },
            { preserveState: true, preserveScroll: true, replace: true }
        );
    };

    useEffect(() => {
        if (isFirstRender.current) {
            isFirstRender.current = false;
            return;
        }

        const timer = setTimeout(() => {
            terapkanFilter(q, tabAktif);
        }, 350);

        return () => clearTimeout(timer);
    }, [q]);

    // Handler Modal Perbaikan
    const bukaModalPerbaikan = (item) => {
        setTargetPerbaikan(item);
        formPerbaikan.reset();
        formPerbaikan.clearErrors();
        const adaBarangMenghalangi = (item.kebutuhan_barang ?? []).some((kb) => kb.menghalangi_selesai);
        const aksiDefault =
            item.jalur_pengerjaan === 'vendor'
                ? 'lanjutkan_vendor'
                : item.jalur_pengerjaan === 'internal'
                  ? 'kerjakan_sendiri'
                  : item.status_perbaikan === 'ditugaskan'
                    ? 'mulai_pemeriksaan'
                    : 'kerjakan_sendiri';

        formPerbaikan.setData({
            aksi: aksiDefault,
            hasil_pemeriksaan: item.hasil_pemeriksaan || '',
            alasan_tindak_lanjut: item.alasan_tindak_lanjut || '',
            bukti_pemeriksaan: null,
            hasil_perbaikan: item.hasil_perbaikan || '',
            biaya_aktual: item.biaya_aktual ? String(item.biaya_aktual) : '',
            kondisi_akhir: 'baik',
        });
        setModalPerbaikanBuka(true);
    };

    const tutupModalPerbaikan = () => {
        if (!formPerbaikan.processing) {
            setModalPerbaikanBuka(false);
            setTargetPerbaikan(null);
        }
    };

    const kirimUpdatePerbaikan = (e) => {
        e.preventDefault();
        if (!targetPerbaikan || targetPerbaikan.bisa_diproses === false) return;

        formPerbaikan.post(route('teknisi.tugas.update', targetPerbaikan.id_item_perbaikan), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                tutupModalPerbaikan();
            },
        });
    };

    // Handler Modal Pemeliharaan
    const bukaModalPemeliharaan = (item) => {
        setTargetPemeliharaan(item);
        formPemeliharaan.reset();
        formPemeliharaan.clearErrors();
        const aksiDefault =
            item.jalur_pengerjaan === 'vendor'
                ? 'lanjutkan_vendor'
                : item.jalur_pengerjaan === 'internal'
                  ? 'kerjakan_sendiri'
                  : item.status === 'ditugaskan' || item.status === 'terjadwal'
                    ? 'mulai_pemeriksaan'
                    : item.bisa_dikerjakan === false
                      ? 'butuh_vendor'
                      : 'kerjakan_sendiri';
        setFormKebutuhanPemeliharaanTerbuka(false);

        formPemeliharaan.setData({
            aksi: aksiDefault,
            hasil_pemeriksaan: item.hasil_pemeriksaan || '',
            alasan_tindak_lanjut: item.alasan_tindak_lanjut || '',
            bukti_pemeriksaan: null,
            tanggal_pelaksanaan: item.tanggal_pelaksanaan_raw || new Date().toISOString().split('T')[0],
            uraian: item.uraian || '',
            biaya: item.biaya ? String(item.biaya) : '',
        });
        setModalPemeliharaanBuka(true);
    };

    const tutupModalPemeliharaan = () => {
        if (!formPemeliharaan.processing) {
            setModalPemeliharaanBuka(false);
            setTargetPemeliharaan(null);
        }
    };

    const kirimUpdatePemeliharaan = (e) => {
        e.preventDefault();
        if (!targetPemeliharaan || targetPemeliharaan.bisa_diproses === false) return;

        formPemeliharaan.post(route('teknisi.pemeliharaan.update', targetPemeliharaan.id_pemeliharaan), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                tutupModalPemeliharaan();
            },
        });
    };

    const butuhKeterangan = (aksi) =>
        ['butuh_vendor', 'butuh_pengadaan', 'tidak_dapat_diperbaiki', 'dibatalkan'].includes(aksi);
    const butuhBukti = (aksi) => ['butuh_vendor', 'butuh_pengadaan'].includes(aksi);

    const isPerbaikanSelesai = formPerbaikan.data.aksi === 'selesai';
    const isPemeliharaanSelesai = formPemeliharaan.data.aksi === 'selesai';

    // Kolom Tabel 1: Tugas Perbaikan Kerusakan
    const kolomPerbaikan = [
        {
            judul: 'Tiket & Aset',
            render: (b) => (
                <div>
                    <div className="flex flex-wrap items-center gap-1.5">
                        <p className="font-semibold text-brand-700 whitespace-nowrap font-mono text-sm">{b.nomor_pengajuan}</p>
                        {b.nama_vendor && (
                            <Badge nada="peringatan">Vendor: {b.nama_vendor}</Badge>
                        )}
                        {b.jenis_tindak_lanjut_label && (
                            <Badge nada="netral">{b.jenis_tindak_lanjut_label}</Badge>
                        )}
                    </div>
                    <p className="mt-0.5 font-medium text-ink-900">{b.nama_barang}</p>
                    <p className="text-xs text-ink-500 font-mono">
                        {b.kode_aset}{b.merek_tipe && b.merek_tipe !== '-' ? ` · ${b.merek_tipe}` : ''}
                    </p>
                </div>
            ),
        },
        {
            judul: 'Pemohon / Unit',
            render: (b) => (
                <div>
                    <div className="font-medium text-ink-900">{b.pemohon_nama}</div>
                    <div className="text-xs text-ink-500">{b.unit_nama}</div>
                </div>
            ),
        },
        {
            judul: 'Kondisi Aset',
            render: (b) => <KondisiBadge kondisi={b.kondisi_aset} />,
        },
        {
            judul: 'Deskripsi Kerusakan',
            render: (b) => (
                <div className="max-w-xs text-xs text-ink-700 leading-relaxed line-clamp-2" title={b.deskripsi_kerusakan}>
                    {b.deskripsi_kerusakan}
                </div>
            ),
        },
        {
            judul: 'Tanggal Mulai',
            render: (b) => (
                <span className="text-xs text-ink-600 whitespace-nowrap">{b.tanggal_mulai}</span>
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
                <button
                    type="button"
                    onClick={() => bukaModalPerbaikan(b)}
                    className={`inline-flex items-center rounded-lg px-3 py-1.5 text-xs font-semibold transition ${
                        b.bisa_diproses === false
                            ? 'border border-line bg-surface text-ink-600 hover:bg-surface'
                            : 'bg-brand-50 text-brand-700 hover:bg-brand-100'
                    }`}
                >
                    {b.bisa_diproses === false ? 'Lihat detail' : 'Perbarui progres'}
                </button>
            ),
        },
    ];

    // Kolom Tabel 2: Jadwal Pemeliharaan Aset
    const kolomPemeliharaan = [
        {
            judul: 'Aset',
            render: (b) => (
                <div>
                    <p className="font-semibold text-ink-900">{b.nama_barang}</p>
                    <p className="text-xs text-ink-500 font-mono">
                        {b.kode_aset}{b.merek_tipe && b.merek_tipe !== '-' ? ` · ${b.merek_tipe}` : ''}
                    </p>
                </div>
            ),
        },
        {
            judul: 'Kategori',
            render: (b) => <Badge nada="netral">{b.kategori}</Badge>,
        },
        {
            judul: 'Jenis Pemeliharaan',
            render: (b) => (
                <div className="max-w-xs space-y-1">
                    <p className="text-xs font-medium text-ink-900">{b.jenis_pemeliharaan}</p>
                    {b.nama_vendor && (
                        <Badge nada="peringatan">Vendor: {b.nama_vendor}</Badge>
                    )}
                </div>
            ),
        },
        {
            judul: 'Tanggal Jadwal',
            render: (b) => (
                <span className="text-xs font-medium text-ink-700 whitespace-nowrap">
                    {b.tanggal_jadwal}
                </span>
            ),
        },
        {
            judul: 'Realisasi',
            render: (b) => (
                <span className={`text-xs whitespace-nowrap ${b.tanggal_pelaksanaan !== '-' ? 'text-ink-800' : 'text-ink-400 italic'}`}>
                    {b.tanggal_pelaksanaan !== '-' ? b.tanggal_pelaksanaan : 'Belum terlaksana'}
                </span>
            ),
        },
        {
            judul: 'Status',
            render: (b) => (
                <div className="space-y-1">
                    <Badge nada={b.status_nada}>{b.status_label}</Badge>
                    {b.bisa_dikerjakan === false && (
                        <p className="text-[11px] font-medium text-peringatan-700">
                            Menunggu jadwal ({b.tanggal_jadwal})
                        </p>
                    )}
                </div>
            ),
        },
        {
            judul: 'Aksi',
            className: 'text-right whitespace-nowrap',
            render: (b) => (
                <button
                    type="button"
                    onClick={() => bukaModalPemeliharaan(b)}
                    className={`inline-flex items-center rounded-lg px-3 py-1.5 text-xs font-semibold transition ${
                        b.bisa_diproses === false
                            ? 'border border-line bg-surface text-ink-600 hover:bg-surface'
                            : 'bg-brand-50 text-brand-700 hover:bg-brand-100'
                    }`}
                >
                    {b.bisa_diproses === false ? 'Lihat detail' : 'Update status'}
                </button>
            ),
        },
    ];

    const jumlahPerbaikan = daftarTugas?.total ?? 0;
    const jumlahPemeliharaan = daftarPemeliharaan?.total ?? 0;

    return (
        <AuthenticatedLayout>
            <Head title="Tugas Teknisi" />

            <PageHeader
                breadcrumb={['FTI', 'Tugas teknisi']}
                judul="Daftar tugas teknisi"
                deskripsi="Kelola pelaksanaan perbaikan kerusakan dan realisasi jadwal pemeliharaan aset fakultas yang ditugaskan kepada Anda."
            >
                <TautanAksi href={route('teknisi.riwayat')}>
                    Lihat riwayat perbaikan selesai
                </TautanAksi>
            </PageHeader>

            {/* Tab Navigasi Dua Pekerjaan */}
            <TabNav
                tab={[
                    {
                        label: `Tugas Perbaikan Kerusakan (${jumlahPerbaikan})`,
                        href: route('teknisi.tugas', { tab: 'perbaikan', ...(q ? { q } : {}) }),
                        aktif: tabAktif === 'perbaikan',
                    },
                    {
                        label: `Jadwal Pemeliharaan Aset (${jumlahPemeliharaan})`,
                        href: route('teknisi.tugas', { tab: 'pemeliharaan', ...(q ? { q } : {}) }),
                        aktif: tabAktif === 'pemeliharaan',
                    },
                ]}
            />

            {/* Info Panel Berdasarkan Tab */}
            {tabAktif === 'perbaikan' ? (
                <div className="mb-4 rounded-lg border border-info-200 bg-info-50 px-4 py-3 text-xs text-info-800">
                    <strong>Panduan Pemeriksaan & Perbaikan:</strong> Mulai pemeriksaan aset terlebih dahulu, lalu tentukan apakah dikerjakan sendiri, membutuhkan vendor/pengadaan barang (wajib isi keterangan & unggah bukti), tidak dapat diperbaiki, atau langsung tandai selesai.
                </div>
            ) : (
                <div className="mb-4 rounded-lg border border-brand-200 bg-brand-50/60 px-4 py-3 text-xs text-brand-900">
                    <strong>Panduan Pemeliharaan Berkala:</strong> Lakukan pemeriksaan atau laporkan kebutuhan vendor/pengadaan kapan saja. Pengerjaan mandiri dan penyelesaian dilaksanakan pada atau setelah tanggal jadwal.
                </div>
            )}

            <div className="space-y-4">
                <div className="w-full sm:max-w-xs">
                    <SearchInput
                        value={q}
                        onChange={(e) => setQ(e.target.value)}
                        placeholder={
                            tabAktif === 'perbaikan'
                                ? 'Cari tiket, aset, pemohon...'
                                : 'Cari aset, jenis pemeliharaan...'
                        }
                    />
                </div>

                {/* TAB 1: Tabel Tugas Perbaikan Kerusakan */}
                {tabAktif === 'perbaikan' && (
                    <Card>
                        <DataTable
                            kolom={kolomPerbaikan}
                            baris={daftarTugas.data}
                            kunciBaris="id_item_perbaikan"
                            kosong={
                                <EmptyState
                                    judul={q ? 'Tugas perbaikan tidak ditemukan' : 'Tidak ada tugas perbaikan aktif'}
                                    deskripsi={
                                        q
                                            ? 'Tidak ditemukan tugas perbaikan yang cocok dengan kata kunci pencarian.'
                                            : 'Saat ini belum ada tugas perbaikan baru yang ditugaskan kepada Anda. Tugas perbaikan akan muncul di sini setelah operator menugaskannya.'
                                    }
                                />
                            }
                        />
                        <Pagination
                            links={daftarTugas.links}
                            from={daftarTugas.from}
                            to={daftarTugas.to}
                            total={daftarTugas.total}
                        />
                    </Card>
                )}

                {/* TAB 2: Tabel Jadwal Pemeliharaan Aset */}
                {tabAktif === 'pemeliharaan' && (
                    <Card>
                        <DataTable
                            kolom={kolomPemeliharaan}
                            baris={daftarPemeliharaan.data}
                            kunciBaris="id_pemeliharaan"
                            kosong={
                                <EmptyState
                                    judul={q ? 'Jadwal pemeliharaan tidak ditemukan' : 'Tidak ada jadwal pemeliharaan'}
                                    deskripsi={
                                        q
                                            ? 'Tidak ditemukan jadwal pemeliharaan yang cocok dengan kata kunci pencarian.'
                                            : 'Saat ini belum ada agenda pemeliharaan preventif yang ditugaskan kepada Anda oleh Operator Aset.'
                                    }
                                />
                            }
                        />
                        <Pagination
                            links={daftarPemeliharaan.links}
                            from={daftarPemeliharaan.from}
                            to={daftarPemeliharaan.to}
                            total={daftarPemeliharaan.total}
                        />
                    </Card>
                )}
            </div>

            {/* Modal 1: Perbarui Progres Tugas Perbaikan */}
            <Modal show={modalPerbaikanBuka} onClose={tutupModalPerbaikan} maxWidth="2xl">
                {targetPerbaikan && (
                    <div className="p-6 max-h-[90vh] overflow-y-auto">
                        <div className="flex items-start justify-between border-b border-line pb-4">
                            <div>
                                <span className="text-xs font-semibold uppercase tracking-wider text-ink-500">
                                    Pemeriksaan & Penanganan Perbaikan Aset
                                </span>
                                <h3 className="text-xl font-bold text-ink-900">{targetPerbaikan.nomor_pengajuan}</h3>
                                <p className="text-xs text-ink-600">
                                    Pengusul: {targetPerbaikan.pemohon_nama} &mdash; {targetPerbaikan.unit_nama}
                                </p>
                            </div>
                            <Badge nada={targetPerbaikan.status_nada}>{targetPerbaikan.status_label}</Badge>
                        </div>

                        <div className="my-5 space-y-4">
                            {/* Rincian Aset */}
                            <div className="rounded-lg border border-line bg-surface p-4 text-xs space-y-3">
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <div className="flex items-center gap-2">
                                        <Badge nada="info">{targetPerbaikan.kode_aset}</Badge>
                                        <span className="font-semibold text-ink-900 text-sm">{targetPerbaikan.nama_barang}</span>
                                        {targetPerbaikan.merek_tipe && (
                                            <span className="text-ink-500">({targetPerbaikan.merek_tipe})</span>
                                        )}
                                    </div>
                                    <KondisiBadge kondisi={targetPerbaikan.kondisi_aset} />
                                </div>

                                <div className="border-t border-line/60 pt-2">
                                    <span className="font-medium text-ink-500 block mb-1">Keluhan / Deskripsi Kerusakan dari Pemohon:</span>
                                    <p className="text-ink-800 whitespace-pre-wrap leading-relaxed">
                                        {targetPerbaikan.deskripsi_kerusakan}
                                    </p>
                                </div>

                                {targetPerbaikan.foto_url && (
                                    <div className="border-t border-line/60 pt-2">
                                        <span className="font-medium text-ink-500 block mb-1">Bukti Foto Kerusakan:</span>
                                        <a href={targetPerbaikan.foto_url} target="_blank" rel="noopener noreferrer" className="inline-block group">
                                            <img
                                                src={targetPerbaikan.foto_url}
                                                alt="Foto Kerusakan"
                                                className="h-28 w-28 rounded-lg object-cover border border-line group-hover:opacity-90 shadow-sm"
                                            />
                                            <span className="block text-[11px] text-brand-600 group-hover:underline mt-1 font-medium">
                                                Lihat foto ukuran penuh ↗
                                            </span>
                                        </a>
                                    </div>
                                )}

                                {targetPerbaikan.estimasi_biaya > 0 && (
                                    <div className="border-t border-line/60 pt-2 flex items-center justify-between">
                                        <span className="text-ink-500">Estimasi biaya perbaikan:</span>
                                        <span className="font-semibold text-ink-900">{formatRupiah(targetPerbaikan.estimasi_biaya)}</span>
                                    </div>
                                )}

                                <div className="border-t border-line/60 pt-2 flex items-center justify-between">
                                    <span className="text-ink-500">Mulai ditugaskan:</span>
                                    <span className="font-medium text-ink-900">{targetPerbaikan.tanggal_mulai}</span>
                                </div>
                            </div>

                            {/* Formulir Update Teknisi */}
                            <form id="form-update-perbaikan" onSubmit={kirimUpdatePerbaikan} className="space-y-4">
                                <PilihanTindakanTeknisiBertahap
                                    item={targetPerbaikan}
                                    form={formPerbaikan}
                                    isPemeliharaan={false}
                                    prefixId="perbaikan"
                                    butuhKeterangan={butuhKeterangan}
                                    butuhBukti={butuhBukti}
                                    ciutkanAksi={formKebutuhanPerbaikanTerbuka}
                                    onFokusKebutuhanBarang={() => {
                                        document.getElementById('panel-kebutuhan-barang-teknisi')?.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                                    }}
                                />

                                {!formKebutuhanPerbaikanTerbuka &&
                                    (formPerbaikan.data.aksi === 'kerjakan_sendiri' || formPerbaikan.data.aksi === 'lanjutkan_vendor' || isPerbaikanSelesai) && (
                                    <>
                                        <Field
                                            label={isPerbaikanSelesai ? 'Tindakan / Hasil Perbaikan (Wajib)' : 'Tindakan / Progres Perbaikan (Opsional)'}
                                            htmlFor="hasil_perbaikan"
                                            error={formPerbaikan.errors.hasil_perbaikan}
                                        >
                                            <textarea
                                                id="hasil_perbaikan"
                                                rows={3}
                                                required={isPerbaikanSelesai && targetPerbaikan.bisa_diproses !== false}
                                                disabled={targetPerbaikan.bisa_diproses === false}
                                                className="block w-full rounded-lg border-line text-sm text-ink-900 placeholder:text-ink-400 focus:border-brand-600 focus:ring-brand-600 disabled:bg-surface disabled:cursor-not-allowed"
                                                value={formPerbaikan.data.hasil_perbaikan}
                                                onChange={(e) => formPerbaikan.setData('hasil_perbaikan', e.target.value)}
                                                placeholder="Contoh: Penggantian kapasitor power supply dan pembersihan kipas pendingin..."
                                            />
                                        </Field>

                                        <Field
                                            label="Biaya Aktual Komponen / Suku Cadang (Opsional)"
                                            htmlFor="biaya_aktual"
                                            error={formPerbaikan.errors.biaya_aktual}
                                        >
                                            <TextInput
                                                id="biaya_aktual"
                                                type="number"
                                                min="0"
                                                disabled={targetPerbaikan.bisa_diproses === false}
                                                className="block w-full"
                                                value={formPerbaikan.data.biaya_aktual}
                                                onChange={(e) => formPerbaikan.setData('biaya_aktual', e.target.value)}
                                                placeholder="Contoh: 150000"
                                            />
                                        </Field>
                                    </>
                                )}

                                {isPerbaikanSelesai && (
                                    <Field
                                        label="Kondisi Akhir Aset Pasca Penanganan"
                                        htmlFor="kondisi_akhir"
                                        error={formPerbaikan.errors.kondisi_akhir}
                                    >
                                        <select
                                            id="kondisi_akhir"
                                            disabled={targetPerbaikan.bisa_diproses === false}
                                            className="block w-full rounded-lg border-line text-sm text-ink-900 focus:border-brand-600 focus:ring-brand-600 disabled:bg-surface disabled:cursor-not-allowed"
                                            value={formPerbaikan.data.kondisi_akhir}
                                            onChange={(e) => formPerbaikan.setData('kondisi_akhir', e.target.value)}
                                        >
                                            <option value="baik">Baik — Berfungsi normal</option>
                                            <option value="kurang_baik">Rusak Ringan — Berfungsi terbatas</option>
                                            <option value="rusak_berat">Rusak Berat — Kondisi menurun</option>
                                        </select>
                                    </Field>
                                )}
                            </form>

                            {(targetPerbaikan.jalur_pengerjaan === 'internal' ||
                                (targetPerbaikan.jalur_pengerjaan === 'vendor' && Boolean(targetPerbaikan.id_vendor || targetPerbaikan.nama_vendor)) ||
                                targetPerbaikan.kebutuhan_barang?.length > 0) && (
                                <div id="panel-kebutuhan-barang-teknisi">
                                    <PanelKebutuhanBarangTeknisi
                                        item={targetPerbaikan}
                                        isPemeliharaan={false}
                                        onToggleForm={setFormKebutuhanPerbaikanTerbuka}
                                    />
                                </div>
                            )}
                        </div>

                        <div className="flex items-center justify-between gap-3 border-t border-line pt-4">
                            <p className="text-xs text-ink-500">
                                {targetPerbaikan.bisa_diproses === false
                                    ? 'Sedang menunggu tindak lanjut / keputusan Kasi Aset.'
                                    : isPerbaikanSelesai
                                      ? 'Status aset dan pengajuan akan diperbarui langsung setelah disimpan.'
                                      : 'Perubahan status dan hasil pemeriksaan akan tercatat di riwayat.'}
                            </p>
                            <div className="flex items-center gap-3">
                                <SecondaryButton onClick={tutupModalPerbaikan} disabled={formPerbaikan.processing}>
                                    {targetPerbaikan.bisa_diproses === false ? 'Tutup' : 'Batal'}
                                </SecondaryButton>
                                {targetPerbaikan.bisa_diproses !== false && (
                                    <PrimaryButton
                                        type="submit"
                                        form="form-update-perbaikan"
                                        disabled={formPerbaikan.processing}
                                    >
                                        {formPerbaikan.processing ? 'Menyimpan...' : 'Simpan Perubahan'}
                                    </PrimaryButton>
                                )}
                            </div>
                        </div>
                    </div>
                )}
            </Modal>

            {/* Modal 2: Perbarui Realisasi Jadwal Pemeliharaan */}
            <Modal show={modalPemeliharaanBuka} onClose={tutupModalPemeliharaan} maxWidth="2xl">
                {targetPemeliharaan && (
                    <div className="p-6 max-h-[90vh] overflow-y-auto">
                        <div className="flex items-start justify-between border-b border-line pb-4">
                            <div>
                                <span className="text-xs font-semibold uppercase tracking-wider text-ink-500">
                                    Pemeriksaan & Realisasi Pemeliharaan
                                </span>
                                <h3 className="text-xl font-bold text-ink-900">{targetPemeliharaan.jenis_pemeliharaan}</h3>
                                <p className="text-xs text-ink-600 mt-0.5">
                                    Target Tanggal Jadwal: <span className="font-medium text-ink-900">{targetPemeliharaan.tanggal_jadwal}</span>
                                </p>
                            </div>
                            <Badge nada={targetPemeliharaan.status_nada}>{targetPemeliharaan.status_label}</Badge>
                        </div>

                        <div className="my-5 space-y-4">
                            {/* Rincian Aset Terkait Pemeliharaan */}
                            <div className="rounded-lg border border-line bg-surface p-4 text-xs space-y-2">
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <div className="flex items-center gap-2">
                                        <Badge nada="info">{targetPemeliharaan.kode_aset}</Badge>
                                        <span className="font-semibold text-ink-900 text-sm">{targetPemeliharaan.nama_barang}</span>
                                        {targetPemeliharaan.merek_tipe && (
                                            <span className="text-ink-500">({targetPemeliharaan.merek_tipe})</span>
                                        )}
                                    </div>
                                    <Badge nada="netral">{targetPemeliharaan.kategori}</Badge>
                                </div>
                                <div className="border-t border-line/60 pt-2 flex items-center justify-between">
                                    <span className="text-ink-500">Kondisi Fisik Saat Ini:</span>
                                    <KondisiBadge kondisi={targetPemeliharaan.kondisi} />
                                </div>
                            </div>

                            <form id="form-update-pemeliharaan" onSubmit={kirimUpdatePemeliharaan} className="space-y-4">
                                <PilihanTindakanTeknisiBertahap
                                    item={targetPemeliharaan}
                                    form={formPemeliharaan}
                                    isPemeliharaan={true}
                                    prefixId="pemeliharaan"
                                    butuhKeterangan={butuhKeterangan}
                                    butuhBukti={butuhBukti}
                                    ciutkanAksi={formKebutuhanPemeliharaanTerbuka}
                                    onFokusKebutuhanBarang={() => {
                                        document.getElementById('panel-kebutuhan-barang-pemeliharaan')?.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                                    }}
                                />

                                {!formKebutuhanPemeliharaanTerbuka &&
                                    (formPemeliharaan.data.aksi === 'kerjakan_sendiri' || formPemeliharaan.data.aksi === 'lanjutkan_vendor' || isPemeliharaanSelesai) && (
                                    <>
                                        <Field
                                            label={isPemeliharaanSelesai ? 'Tanggal Pelaksanaan (Wajib)' : 'Tanggal Pelaksanaan'}
                                            htmlFor="tanggal_pelaksanaan"
                                            error={formPemeliharaan.errors.tanggal_pelaksanaan}
                                        >
                                            <TextInput
                                                id="tanggal_pelaksanaan"
                                                type="date"
                                                className="block w-full"
                                                disabled={targetPemeliharaan.bisa_diproses === false}
                                                value={formPemeliharaan.data.tanggal_pelaksanaan}
                                                onChange={(e) => formPemeliharaan.setData('tanggal_pelaksanaan', e.target.value)}
                                                required={isPemeliharaanSelesai && targetPemeliharaan.bisa_diproses !== false}
                                            />
                                        </Field>

                                        <Field
                                            label={isPemeliharaanSelesai ? 'Uraian Pekerjaan Pemeliharaan (Wajib)' : 'Uraian Pekerjaan / Progres'}
                                            htmlFor="uraian_pemeliharaan"
                                            error={formPemeliharaan.errors.uraian}
                                        >
                                            <textarea
                                                id="uraian_pemeliharaan"
                                                rows={3}
                                                disabled={targetPemeliharaan.bisa_diproses === false}
                                                className="block w-full rounded-lg border-line text-sm text-ink-900 placeholder:text-ink-400 focus:border-brand-600 focus:ring-brand-600 disabled:bg-surface disabled:cursor-not-allowed"
                                                value={formPemeliharaan.data.uraian}
                                                onChange={(e) => formPemeliharaan.setData('uraian', e.target.value)}
                                                placeholder="Contoh: Pembersihan debu kipas pendingin, pengecekan koneksi kabel power..."
                                                required={isPemeliharaanSelesai && targetPemeliharaan.bisa_diproses !== false}
                                            />
                                        </Field>

                                        <Field
                                            label="Biaya Pemeliharaan / Penggantian Bahan (Opsional)"
                                            htmlFor="biaya_pemeliharaan"
                                            error={formPemeliharaan.errors.biaya}
                                        >
                                            <TextInput
                                                id="biaya_pemeliharaan"
                                                type="number"
                                                min="0"
                                                className="block w-full"
                                                disabled={targetPemeliharaan.bisa_diproses === false}
                                                value={formPemeliharaan.data.biaya}
                                                onChange={(e) => formPemeliharaan.setData('biaya', e.target.value)}
                                                placeholder="Contoh: 75000"
                                            />
                                        </Field>
                                    </>
                                )}
                            </form>

                            {(targetPemeliharaan.jalur_pengerjaan === 'internal' ||
                                (targetPemeliharaan.jalur_pengerjaan === 'vendor' && Boolean(targetPemeliharaan.id_vendor || targetPemeliharaan.nama_vendor)) ||
                                targetPemeliharaan.kebutuhan_barang?.length > 0) && (
                                <div id="panel-kebutuhan-barang-pemeliharaan">
                                    <PanelKebutuhanBarangTeknisi
                                        item={targetPemeliharaan}
                                        isPemeliharaan={true}
                                        onToggleForm={setFormKebutuhanPemeliharaanTerbuka}
                                    />
                                </div>
                            )}
                        </div>

                        <div className="flex items-center justify-between gap-3 border-t border-line pt-4">
                            <p className="text-xs text-ink-500">
                                {targetPemeliharaan.bisa_diproses === false
                                    ? 'Menunggu tindak lanjut / keputusan Kasi Aset.'
                                    : isPemeliharaanSelesai
                                      ? 'Pemeliharaan akan langsung selesai dan tercatat di riwayat aset.'
                                      : 'Progres pemeriksaan atau pengerjaan akan disimpan.'}
                            </p>
                            <div className="flex items-center gap-3">
                                <SecondaryButton onClick={tutupModalPemeliharaan} disabled={formPemeliharaan.processing}>
                                    {targetPemeliharaan.bisa_diproses === false ? 'Tutup' : 'Batal'}
                                </SecondaryButton>
                                {targetPemeliharaan.bisa_diproses !== false && (
                                    <PrimaryButton
                                        type="submit"
                                        form="form-update-pemeliharaan"
                                        disabled={formPemeliharaan.processing}
                                    >
                                        {formPemeliharaan.processing ? 'Menyimpan...' : 'Simpan Perubahan'}
                                    </PrimaryButton>
                                )}
                            </div>
                        </div>
                    </div>
                )}
            </Modal>
        </AuthenticatedLayout>
    );
}
