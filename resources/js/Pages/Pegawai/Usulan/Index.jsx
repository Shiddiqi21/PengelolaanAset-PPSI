import {
    JENIS_MUTASI_ANTARRUANGAN,
    JENIS_MUTASI_ANTARUNIT,
    JENIS_MUTASI_PERUBAHAN_PJ,
    filterPjTujuan,
    filterRuanganTujuan,
} from '@/Components/Mutasi/mutasiRules';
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
import InfoList from '@/Components/ui/InfoList';
import PageHeader from '@/Components/ui/PageHeader';
import SearchInput from '@/Components/ui/SearchInput';
import SelectInput from '@/Components/ui/SelectInput';
import TautanAksi from '@/Components/ui/TautanAksi';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, useForm } from '@inertiajs/react';
import { useEffect, useMemo, useRef, useState } from 'react';

function formatRupiah(angka) {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: 0,
        maximumFractionDigits: 0,
    }).format(angka || 0);
}

function formatUkuranBerkas(bytes) {
    if (!bytes || bytes === 0) return '0 B';
    const k = 1024;
    const sizes = ['B', 'KB', 'MB', 'GB'];
    const i = Math.floor(Math.log(bytes) / Math.log(k));
    return parseFloat((bytes / Math.pow(k, i)).toFixed(1)) + ' ' + sizes[i];
}

const templatePerbaikanItem = {
    id_aset: '',
    tingkat_kerusakan: 'kurang_baik',
    deskripsi_kerusakan: '',
    lokasi_fisik: '',
    foto_kerusakan: null,
};

export default function Index({
    pegawai,
    kepalaUnit,
    kategoriAset = [],
    ruanganUnit = [],
    asetUnit = [],
    daftarRuangan = [],
    daftarPengguna = [],
    riwayatUsulan = [],
    jumlahBelumFeedback = 0,
}) {
    const berkasInputRef = useRef(null);
    const berkasMutasiInputRef = useRef(null);
    const berkasPenghapusanInputRef = useRef(null);
    const fotoPerbaikanRefs = useRef({});
    const [previewsPerbaikan, setPreviewsPerbaikan] = useState({});
    const [jenisForm, setJenisForm] = useState('pengadaan');
    const [konfirmasiKirim, setKonfirmasiKirim] = useState(null);
    const [cariAsetMutasi, setCariAsetMutasi] = useState('');
    const [cariAsetPenghapusan, setCariAsetPenghapusan] = useState('');

    // 1. Form Usulan Pengadaan ke Kepala Unit
    const formPengadaan = useForm({
        perihal: '',
        sumber_dana: '',
        id_ruangan: '',
        alasan: '',
        items: [
            {
                id_kategori: kategoriAset[0]?.id_kategori ? String(kategoriAset[0].id_kategori) : '',
                nama_barang: '',
                spesifikasi: '',
                foto_barang: null,
                foto_preview: null,
                jumlah: 1,
                harga_satuan: '',
            },
        ],
        lampiran: [],
    });

    // 2. Form Usulan Perbaikan ke Kepala Unit (Multi-Aset & Foto Kerusakan)
    const formPerbaikan = useForm({
        items: [{ ...templatePerbaikanItem }],
        keterangan: '',
    });

    // 3. Form Usulan Mutasi ke Kepala Unit
    const hariIni = new Date().toISOString().split('T')[0];
    const formMutasi = useForm({
        perihal: '',
        jenis_mutasi: JENIS_MUTASI_ANTARRUANGAN,
        tanggal_mutasi: hariIni,
        alasan_mutasi: '',
        selected_assets: [],
        id_ruangan_tujuan: '',
        id_pengguna_pj_tujuan: '',
        items: [],
        lampiran: [],
    });

    // 4. Form Usulan Penghapusan ke Kepala Unit
    const formPenghapusan = useForm({
        perihal: '',
        dasar_usulan: 'Rusak berat / tidak ekonomis',
        alasan_penghapusan: '',
        selected_assets: [],
        items: [],
        lampiran: [],
    });

    // ─────────────────────────────────────────────────────────────
    // HANDLER PENGADAAN
    // ─────────────────────────────────────────────────────────────
    const tambahBarang = () => {
        formPengadaan.setData('items', [
            ...formPengadaan.data.items,
            {
                id_kategori: kategoriAset[0]?.id_kategori ? String(kategoriAset[0].id_kategori) : '',
                nama_barang: '',
                spesifikasi: '',
                foto_barang: null,
                foto_preview: null,
                jumlah: 1,
                harga_satuan: '',
            },
        ]);
    };

    const handlePilihFotoBarang = (indeks, e) => {
        const file = e.target.files?.[0];
        if (!file) return;
        const itemBaru = [...formPengadaan.data.items];
        if (itemBaru[indeks]?.foto_preview) {
            URL.revokeObjectURL(itemBaru[indeks].foto_preview);
        }
        itemBaru[indeks] = {
            ...itemBaru[indeks],
            foto_barang: file,
            foto_preview: URL.createObjectURL(file),
        };
        formPengadaan.setData('items', itemBaru);
    };

    const hapusFotoBarang = (indeks) => {
        const itemBaru = [...formPengadaan.data.items];
        if (itemBaru[indeks]?.foto_preview) {
            URL.revokeObjectURL(itemBaru[indeks].foto_preview);
        }
        itemBaru[indeks] = {
            ...itemBaru[indeks],
            foto_barang: null,
            foto_preview: null,
        };
        formPengadaan.setData('items', itemBaru);
    };

    const hapusBarang = (indeks) => {
        if (formPengadaan.data.items.length <= 1) return;
        formPengadaan.setData(
            'items',
            formPengadaan.data.items.filter((_, i) => i !== indeks)
        );
    };

    const perbaruiBarang = (indeks, kolom, nilai) => {
        const itemBaru = [...formPengadaan.data.items];
        itemBaru[indeks] = {
            ...itemBaru[indeks],
            [kolom]: nilai,
        };
        formPengadaan.setData('items', itemBaru);
    };

    const handlePilihBerkas = (e) => {
        const berkasBaru = Array.from(e.target.files || []);
        if (berkasBaru.length > 0) {
            formPengadaan.setData('lampiran', [...formPengadaan.data.lampiran, ...berkasBaru]);
        }
        if (berkasInputRef.current) {
            berkasInputRef.current.value = '';
        }
    };

    const hapusBerkas = (indeks) => {
        formPengadaan.setData(
            'lampiran',
            formPengadaan.data.lampiran.filter((_, i) => i !== indeks)
        );
    };

    const kirimUsulanPengadaan = (e) => {
        e.preventDefault();
        setKonfirmasiKirim('pengadaan');
    };

    const eksekusiKirimPengadaan = () => {
        formPengadaan.post(route('pegawai.usulan.pengadaan.store'), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                setKonfirmasiKirim(null);
                formPengadaan.reset();
            },
            onError: () => setKonfirmasiKirim(null),
        });
    };

    // ─────────────────────────────────────────────────────────────
    // HANDLER PERBAIKAN (MULTI-ASET & FOTO)
    // ─────────────────────────────────────────────────────────────
    const asetPerbaikanTerpilihIds = useMemo(() => {
        return formPerbaikan.data.items.map((it) => String(it.id_aset)).filter(Boolean);
    }, [formPerbaikan.data.items]);

    const getAsetById = (id) => {
        if (!id) return null;
        return asetUnit.find((a) => String(a.id_aset) === String(id)) ?? null;
    };

    const tambahItemPerbaikan = () => {
        formPerbaikan.setData('items', [...formPerbaikan.data.items, { ...templatePerbaikanItem }]);
    };

    const hapusItemPerbaikan = (index) => {
        if (formPerbaikan.data.items.length <= 1) return;

        if (previewsPerbaikan[index]?.url) {
            URL.revokeObjectURL(previewsPerbaikan[index].url);
        }

        setPreviewsPerbaikan((prev) => {
            const next = {};
            let newIdx = 0;
            formPerbaikan.data.items.forEach((_, i) => {
                if (i !== index) {
                    if (prev[i]) next[newIdx] = prev[i];
                    newIdx++;
                }
            });
            return next;
        });

        formPerbaikan.setData(
            'items',
            formPerbaikan.data.items.filter((_, i) => i !== index)
        );
    };

    const updateItemPerbaikan = (index, field, value) => {
        const newItems = [...formPerbaikan.data.items];
        newItems[index] = { ...newItems[index], [field]: value };
        formPerbaikan.setData('items', newItems);
    };

    const tanganiPilihFotoPerbaikan = (index, e) => {
        const file = e.target.files?.[0];
        if (!file) return;

        if (!['image/jpeg', 'image/png', 'image/jpg', 'image/webp'].includes(file.type)) {
            alert('Format berkas harus berupa gambar (JPG, PNG, atau WEBP).');
            return;
        }

        if (file.size > 2 * 1024 * 1024) {
            alert('Ukuran berkas melebihi batas maksimal 2 MB.');
            return;
        }

        updateItemPerbaikan(index, 'foto_kerusakan', file);
        setPreviewsPerbaikan((prev) => ({
            ...prev,
            [index]: {
                url: URL.createObjectURL(file),
                name: file.name,
                size: file.size,
            },
        }));
    };

    const hapusFotoPerbaikan = (index) => {
        updateItemPerbaikan(index, 'foto_kerusakan', null);
        setPreviewsPerbaikan((prev) => {
            const next = { ...prev };
            if (next[index]?.url) URL.revokeObjectURL(next[index].url);
            delete next[index];
            return next;
        });
        if (fotoPerbaikanRefs.current[index]) {
            fotoPerbaikanRefs.current[index].value = '';
        }
    };

    const getErrorPerbaikan = (index, field) => {
        return formPerbaikan.errors[`items.${index}.${field}`] || (index === 0 ? formPerbaikan.errors[field] : null);
    };

    const kirimUsulanPerbaikan = (e) => {
        e.preventDefault();
        setKonfirmasiKirim('perbaikan');
    };

    const eksekusiKirimPerbaikan = () => {
        formPerbaikan.post(route('pegawai.usulan.perbaikan.store'), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                setKonfirmasiKirim(null);
                formPerbaikan.reset();
                Object.values(previewsPerbaikan).forEach((p) => {
                    if (p?.url) URL.revokeObjectURL(p.url);
                });
                setPreviewsPerbaikan({});
            },
            onError: () => setKonfirmasiKirim(null),
        });
    };

    // ─────────────────────────────────────────────────────────────
    // HANDLER MUTASI
    // ─────────────────────────────────────────────────────────────
    const asetUnitTersaringMutasi = useMemo(() => {
        const kw = cariAsetMutasi.trim().toLowerCase();
        if (!kw) return asetUnit;
        return asetUnit.filter((a) => {
            const teks = `${a.kode_aset} ${a.nama_barang} ${a.merek_tipe ?? ''} ${a.kategori ?? ''} ${a.ruangan_asal_nama ?? a.lokasi ?? ''} ${a.pj_asal_nama ?? ''}`.toLowerCase();
            return teks.includes(kw);
        });
    }, [asetUnit, cariAsetMutasi]);

    const asetMutasiTerpilihList = useMemo(() => {
        return asetUnit.filter((a) => formMutasi.data.selected_assets.includes(a.id_aset));
    }, [asetUnit, formMutasi.data.selected_assets]);

    const isMutasiPerubahanPj = formMutasi.data.jenis_mutasi === JENIS_MUTASI_PERUBAHAN_PJ;

    const daftarRuanganMutasiTersaring = useMemo(
        () => filterRuanganTujuan(daftarRuangan, asetMutasiTerpilihList, formMutasi.data.jenis_mutasi),
        [daftarRuangan, asetMutasiTerpilihList, formMutasi.data.jenis_mutasi]
    );

    const daftarPenggunaMutasiTersaring = useMemo(
        () => filterPjTujuan(daftarPengguna, asetMutasiTerpilihList, formMutasi.data.jenis_mutasi),
        [daftarPengguna, asetMutasiTerpilihList, formMutasi.data.jenis_mutasi]
    );

    useEffect(() => {
        if (isMutasiPerubahanPj) {
            const ruanganAsal = asetMutasiTerpilihList[0]?.id_ruangan_asal;
            const target = ruanganAsal != null ? String(ruanganAsal) : '';
            if (String(formMutasi.data.id_ruangan_tujuan) !== target) {
                formMutasi.setData('id_ruangan_tujuan', target);
            }
            if (
                asetMutasiTerpilihList.length === 1
                && asetMutasiTerpilihList[0].id_pengguna_pj_asal != null
                && String(formMutasi.data.id_pengguna_pj_tujuan) === String(asetMutasiTerpilihList[0].id_pengguna_pj_asal)
            ) {
                formMutasi.setData('id_pengguna_pj_tujuan', '');
            }
            return;
        }

        if (
            formMutasi.data.id_ruangan_tujuan
            && !daftarRuanganMutasiTersaring.some(
                (r) => String(r.id_ruangan) === String(formMutasi.data.id_ruangan_tujuan)
            )
        ) {
            formMutasi.setData('id_ruangan_tujuan', '');
        }
    }, [
        isMutasiPerubahanPj,
        asetMutasiTerpilihList,
        daftarRuanganMutasiTersaring,
        formMutasi.data.id_ruangan_tujuan,
        formMutasi.data.id_pengguna_pj_tujuan,
    ]);

    const handleToggleAsetMutasi = (idAset) => {
        const sudahAda = formMutasi.data.selected_assets.includes(idAset);
        const baru = sudahAda
            ? formMutasi.data.selected_assets.filter((id) => id !== idAset)
            : [...formMutasi.data.selected_assets, idAset];
        formMutasi.setData('selected_assets', baru);
    };

    const handlePilihBerkasMutasi = (e) => {
        const berkasBaru = Array.from(e.target.files || []);
        if (berkasBaru.length > 0) {
            formMutasi.setData('lampiran', [...formMutasi.data.lampiran, ...berkasBaru]);
        }
        if (berkasMutasiInputRef.current) {
            berkasMutasiInputRef.current.value = '';
        }
    };

    const hapusBerkasMutasi = (indeks) => {
        formMutasi.setData(
            'lampiran',
            formMutasi.data.lampiran.filter((_, i) => i !== indeks)
        );
    };

    const kirimUsulanMutasi = (e) => {
        e.preventDefault();
        setKonfirmasiKirim('mutasi');
    };

    const eksekusiKirimMutasi = () => {
        const itemsPayload = formMutasi.data.selected_assets.map((idAset) => {
            const aset = asetUnit.find((a) => a.id_aset === idAset);
            const idRuangan = isMutasiPerubahanPj
                ? (aset?.id_ruangan_asal ? Number(aset.id_ruangan_asal) : null)
                : (formMutasi.data.id_ruangan_tujuan ? Number(formMutasi.data.id_ruangan_tujuan) : '');
            return {
                id_aset: idAset,
                id_ruangan_tujuan: idRuangan,
                id_pengguna_pj_tujuan: formMutasi.data.id_pengguna_pj_tujuan ? Number(formMutasi.data.id_pengguna_pj_tujuan) : null,
            };
        });

        formMutasi.transform((curr) => ({
            ...curr,
            items: itemsPayload,
        }));

        formMutasi.post(route('pegawai.usulan.mutasi.store'), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                setKonfirmasiKirim(null);
                formMutasi.reset();
            },
            onError: () => setKonfirmasiKirim(null),
        });
    };

    // ─────────────────────────────────────────────────────────────
    // HANDLER PENGHAPUSAN
    // ─────────────────────────────────────────────────────────────
    const asetUnitTersaringPenghapusan = useMemo(() => {
        const kw = cariAsetPenghapusan.trim().toLowerCase();
        if (!kw) return asetUnit;
        return asetUnit.filter((a) => {
            const teks = `${a.kode_aset} ${a.nama_barang} ${a.merek_tipe ?? ''} ${a.kategori ?? ''} ${a.kondisi ?? ''} ${a.ruangan_asal_nama ?? a.lokasi ?? ''}`.toLowerCase();
            return teks.includes(kw);
        });
    }, [asetUnit, cariAsetPenghapusan]);

    const handleToggleAsetPenghapusan = (idAset) => {
        const sudahAda = formPenghapusan.data.selected_assets.includes(idAset);
        const baru = sudahAda
            ? formPenghapusan.data.selected_assets.filter((id) => id !== idAset)
            : [...formPenghapusan.data.selected_assets, idAset];
        formPenghapusan.setData('selected_assets', baru);
    };

    const handlePilihBerkasPenghapusan = (e) => {
        const berkasBaru = Array.from(e.target.files || []);
        if (berkasBaru.length > 0) {
            formPenghapusan.setData('lampiran', [...formPenghapusan.data.lampiran, ...berkasBaru]);
        }
        if (berkasPenghapusanInputRef.current) {
            berkasPenghapusanInputRef.current.value = '';
        }
    };

    const hapusBerkasPenghapusan = (indeks) => {
        formPenghapusan.setData(
            'lampiran',
            formPenghapusan.data.lampiran.filter((_, i) => i !== indeks)
        );
    };

    const kirimUsulanPenghapusan = (e) => {
        e.preventDefault();
        setKonfirmasiKirim('penghapusan');
    };

    const eksekusiKirimPenghapusan = () => {
        const itemsPayload = formPenghapusan.data.selected_assets.map((idAset) => ({
            id_aset: idAset,
        }));

        formPenghapusan.transform((curr) => ({
            ...curr,
            items: itemsPayload,
        }));

        formPenghapusan.post(route('pegawai.usulan.penghapusan.store'), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                setKonfirmasiKirim(null);
                formPenghapusan.reset();
            },
            onError: () => setKonfirmasiKirim(null),
        });
    };

    // Perhitungan ringkasan real-time
    const totalUnit = formPengadaan.data.items.reduce(
        (total, item) => total + (parseInt(item.jumlah, 10) || 0),
        0
    );
    const totalEstimasi = formPengadaan.data.items.reduce((total, item) => {
        const jumlah = parseInt(item.jumlah, 10) || 0;
        const harga = parseFloat(item.harga_satuan) || 0;
        return total + jumlah * harga;
    }, 0);

    const ruanganTerpilih = ruanganUnit.find(
        (r) => String(r.id_ruangan) === String(formPengadaan.data.id_ruangan)
    );
    const ruanganTujuanMutasi = daftarRuangan.find(
        (r) => String(r.id_ruangan) === String(formMutasi.data.id_ruangan_tujuan)
    );

    const langkah1Lengkap = Boolean(
        formPengadaan.data.perihal?.trim() &&
            formPengadaan.data.alasan?.trim() &&
            formPengadaan.data.items &&
            formPengadaan.data.items.length > 0 &&
            formPengadaan.data.items.some(
                (item) =>
                    item.id_kategori &&
                    item.nama_barang?.trim() &&
                    item.spesifikasi?.trim() &&
                    parseInt(item.jumlah, 10) >= 1 &&
                    parseFloat(item.harga_satuan) > 0
            )
    );

    const langkah2Lengkap = Boolean(formPengadaan.data.lampiran && formPengadaan.data.lampiran.length > 0);
    const langkah3Siap = langkah1Lengkap;

    const kolomRiwayat = [
        {
            judul: 'Nomor & Jenis',
            render: (b) => (
                <div>
                    <p className="font-mono text-sm font-semibold text-ink-900">{b.nomor_pengajuan}</p>
                    <Badge
                        nada={
                            b.jenis_pengajuan === 'pengadaan'
                                ? 'info'
                                : b.jenis_pengajuan === 'mutasi'
                                  ? 'netral'
                                  : 'peringatan'
                        }
                        className="mt-0.5"
                    >
                        {b.jenis_label}
                    </Badge>
                </div>
            ),
        },
        { kunci: 'tanggal_pengajuan', judul: 'Tanggal Usulan', className: 'whitespace-nowrap text-xs text-ink-600' },
        { kunci: 'perihal', judul: 'Perihal Usulan', className: 'text-sm text-ink-800' },
        {
            judul: 'Estimasi',
            render: (b) => (
                <span className="text-sm font-medium text-ink-900">
                    {b.jenis_pengajuan === 'pengadaan' ? formatRupiah(b.total_estimasi) : '-'}
                </span>
            ),
        },
        {
            judul: 'Penampung / Pengaju Unit',
            render: (b) => <span className="text-xs font-medium text-ink-700">{b.penanggung_jawab_usulan}</span>,
        },
        {
            judul: 'Status Usulan',
            render: (b) => <Badge nada={b.status_nada}>{b.status_label}</Badge>,
        },
        {
            judul: 'Aksi',
            className: 'text-right whitespace-nowrap',
            render: (b) => (
                <TautanAksi href={route('pegawai.riwayat-pengajuan.show', b.id_pengajuan)}>
                    Detail &rarr;
                </TautanAksi>
            ),
        },
    ];

    return (
        <AuthenticatedLayout>
            <Head title="Usulan Aset ke Kepala Unit" />

            <PageHeader
                breadcrumb={['FTI', 'Usulan aset ke unit']}
                judul="Usulan pengadaan, perbaikan, mutasi & pengembalian aset ke Kepala Unit"
                deskripsi="Pengusulan kebutuhan aset baru, perbaikan aset, mutasi ruangan/PJ, atau pengembalian aset (rusak parah / tidak terpakai) kepada Kepala Unit / Departemen untuk ditampung dan diajukan ke tingkat Fakultas."
            >
                <div className="flex flex-wrap items-center gap-2">
                    <button
                        type="button"
                        onClick={() => setJenisForm('pengadaan')}
                        className={`rounded-lg px-3.5 py-2 text-xs font-semibold transition ${
                            jenisForm === 'pengadaan'
                                ? 'bg-brand-600 text-white shadow-sm'
                                : 'border border-line bg-white text-ink-700 hover:bg-surface'
                        }`}
                    >
                        Usulan Pengadaan
                    </button>
                    <button
                        type="button"
                        onClick={() => setJenisForm('perbaikan')}
                        className={`rounded-lg px-3.5 py-2 text-xs font-semibold transition ${
                            jenisForm === 'perbaikan'
                                ? 'bg-brand-600 text-white shadow-sm'
                                : 'border border-line bg-white text-ink-700 hover:bg-surface'
                        }`}
                    >
                        Usulan Perbaikan
                    </button>
                    <button
                        type="button"
                        onClick={() => setJenisForm('mutasi')}
                        className={`rounded-lg px-3.5 py-2 text-xs font-semibold transition ${
                            jenisForm === 'mutasi'
                                ? 'bg-brand-600 text-white shadow-sm'
                                : 'border border-line bg-white text-ink-700 hover:bg-surface'
                        }`}
                    >
                        Usulan Mutasi
                    </button>
                    <button
                        type="button"
                        onClick={() => setJenisForm('penghapusan')}
                        className={`rounded-lg px-3.5 py-2 text-xs font-semibold transition ${
                            jenisForm === 'penghapusan'
                                ? 'bg-brand-600 text-white shadow-sm'
                                : 'border border-line bg-white text-ink-700 hover:bg-surface'
                        }`}
                    >
                        Usulan Pengembalian Aset
                    </button>
                </div>
            </PageHeader>

            {jenisForm === 'pengadaan' && jumlahBelumFeedback > 0 && (
                <div className="mb-4">
                    <Alert nada="peringatan">
                        Anda memiliki <strong>{jumlahBelumFeedback} pengadaan selesai</strong> yang belum diisi feedback. Harap lengkapi feedback terlebih dahulu sebelum mengajukan usulan pengadaan baru.{' '}
                        <a href={route('feedback-pengadaan.index')} className="font-bold underline">
                            Isi Feedback Sekarang →
                        </a>
                    </Alert>
                </div>
            )}

            {/* Indikator Sub-Langkah Pengajuan */}
            {jenisForm === 'pengadaan' && (
                <div className="mb-6 rounded-kartu border border-line bg-white p-4">
                    <div className="flex flex-wrap items-center justify-between gap-3 text-sm">
                        <div className="flex items-center gap-2">
                            {langkah1Lengkap ? (
                                <span className="flex h-6 w-6 items-center justify-center rounded-full bg-brand-600 text-white">
                                    <svg
                                        className="h-3.5 w-3.5 stroke-[2.5]"
                                        viewBox="0 0 24 24"
                                        fill="none"
                                        stroke="currentColor"
                                    >
                                        <path strokeLinecap="round" strokeLinejoin="round" d="M4.5 12.75l6 6 9-13.5" />
                                    </svg>
                                </span>
                            ) : (
                                <span className="flex h-6 w-6 items-center justify-center rounded-full bg-brand-600 text-xs font-bold text-white">
                                    1
                                </span>
                            )}
                            <span className={`font-semibold ${langkah1Lengkap ? 'text-ink-900' : 'text-brand-700'}`}>
                                Isi kebutuhan
                            </span>
                        </div>

                        <span className={langkah1Lengkap ? 'text-brand-600' : 'text-ink-300'}>→</span>

                        <div className="flex items-center gap-2">
                            {langkah2Lengkap ? (
                                <span className="flex h-6 w-6 items-center justify-center rounded-full bg-brand-600 text-white">
                                    <svg
                                        className="h-3.5 w-3.5 stroke-[2.5]"
                                        viewBox="0 0 24 24"
                                        fill="none"
                                        stroke="currentColor"
                                    >
                                        <path strokeLinecap="round" strokeLinejoin="round" d="M4.5 12.75l6 6 9-13.5" />
                                    </svg>
                                </span>
                            ) : (
                                <span
                                    className={`flex h-6 w-6 items-center justify-center rounded-full text-xs font-bold ${
                                        langkah1Lengkap ? 'bg-brand-100 text-brand-800' : 'bg-surface text-ink-400'
                                    }`}
                                >
                                    2
                                </span>
                            )}
                            <span
                                className={`font-medium ${
                                    langkah2Lengkap
                                        ? 'font-semibold text-ink-900'
                                        : langkah1Lengkap
                                          ? 'text-ink-700'
                                          : 'text-ink-400'
                                }`}
                            >
                                Lampirkan dokumen
                            </span>
                        </div>

                        <span className={langkah3Siap ? 'text-brand-600' : 'text-ink-300'}>→</span>

                        <div className="flex items-center gap-2">
                            <span
                                className={`flex h-6 w-6 items-center justify-center rounded-full text-xs font-bold ${
                                    langkah3Siap ? 'bg-brand-600 text-white' : 'bg-surface text-ink-400'
                                }`}
                            >
                                3
                            </span>
                            <span
                                className={`font-medium ${
                                    langkah3Siap ? 'font-semibold text-ink-900' : 'text-ink-400'
                                }`}
                            >
                                Kirim ke Kepala Unit
                            </span>
                        </div>
                    </div>
                </div>
            )}

            <div className="grid grid-cols-1 items-start gap-6 lg:grid-cols-12">
                {/* Kolom Kiri: Formulir Utama (8 Kolom) */}
                <div className="space-y-6 lg:col-span-8">
                    {jenisForm === 'pengadaan' ? (
                        <form onSubmit={kirimUsulanPengadaan} className="space-y-6">
                            {/* 1. Kartu Informasi Kebutuhan */}
                            <Card
                                judul="Informasi kebutuhan"
                            >
                                <IsiKartu className="space-y-4">
                                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                        <Field label="Nama pengusul" htmlFor="nama_pemohon">
                                            <TextInput
                                                id="nama_pemohon"
                                                value={
                                                    pegawai?.nama_lengkap +
                                                    (pegawai?.nip && pegawai?.nip !== '-'
                                                        ? ` (NIP: ${pegawai.nip})`
                                                        : '')
                                                }
                                                disabled
                                                className="w-full cursor-not-allowed bg-surface text-ink-600"
                                            />
                                        </Field>

                                        <Field label="Unit kerja pengusul" htmlFor="unit_pengusul">
                                            <TextInput
                                                id="unit_pengusul"
                                                value={pegawai?.unit_nama ?? ''}
                                                disabled
                                                className="w-full cursor-not-allowed bg-surface text-ink-600"
                                            />
                                        </Field>
                                    </div>

                                    <Field
                                        label="Perihal pengadaan"
                                        htmlFor="perihal"
                                        error={formPengadaan.errors.perihal}
                                    >
                                        <TextInput
                                            id="perihal"
                                            value={formPengadaan.data.perihal}
                                            onChange={(e) => formPengadaan.setData('perihal', e.target.value)}
                                            placeholder="Contoh: Pengadaan Komputer PC Laboratorium Jaringan"
                                            className="w-full"
                                            required
                                        />
                                    </Field>

                                    <Field
                                        label="Lokasi tujuan penempatan (opsional)"
                                        htmlFor="id_ruangan"
                                        error={formPengadaan.errors.id_ruangan}
                                    >
                                        <SelectInput
                                            id="id_ruangan"
                                            value={formPengadaan.data.id_ruangan}
                                            onChange={(e) => formPengadaan.setData('id_ruangan', e.target.value)}
                                            className="w-full"
                                        >
                                            <option value="">-- Pilih ruangan tujuan (opsional) --</option>
                                            {ruanganUnit.map((r) => (
                                                <option key={r.id_ruangan} value={r.id_ruangan}>
                                                    {r.nomor_ruangan} - {r.nama_ruangan}
                                                </option>
                                            ))}
                                        </SelectInput>
                                    </Field>

                                    <Field
                                        label="Alasan dan manfaat pengadaan"
                                        htmlFor="alasan"
                                        error={formPengadaan.errors.alasan}
                                    >
                                        <textarea
                                            id="alasan"
                                            value={formPengadaan.data.alasan}
                                            onChange={(e) => formPengadaan.setData('alasan', e.target.value)}
                                            rows={3}
                                            placeholder="Jelaskan latar belakang, urgensi pengadaan barang, serta dampak operasional bagi unit kerja..."
                                            className="w-full rounded-lg border-line text-sm text-ink-900 placeholder:text-ink-400 focus:border-brand-600 focus:ring-brand-600"
                                            required
                                        />
                                    </Field>
                                </IsiKartu>
                            </Card>

                            {/* 2. Kartu Rincian Barang yang Diusulkan */}
                            <Card
                                judul="Rincian barang yang diusulkan"
                            >
                                <IsiKartu className="space-y-5">
                                    {formPengadaan.errors.items && (
                                        <Alert nada="bahaya" className="mb-2">
                                            {formPengadaan.errors.items}
                                        </Alert>
                                    )}

                                    {formPengadaan.data.items.map((item, index) => (
                                        <div
                                            key={index}
                                            className="rounded-lg border border-line bg-surface/30 p-4 transition hover:border-brand-200"
                                        >
                                            <div className="mb-3 flex items-center justify-between border-b border-line pb-2">
                                                <div className="flex items-center gap-2">
                                                    <span className="flex h-5 w-5 items-center justify-center rounded-full bg-brand-600 text-xs font-semibold text-white">
                                                        {index + 1}
                                                    </span>
                                                    <span className="text-sm font-semibold text-ink-900">
                                                        Barang #{index + 1}
                                                    </span>
                                                </div>

                                                {formPengadaan.data.items.length > 1 && (
                                                    <button
                                                        type="button"
                                                        onClick={() => hapusBarang(index)}
                                                        className="text-xs font-medium text-bahaya-600 transition hover:underline"
                                                    >
                                                        Hapus barang
                                                    </button>
                                                )}
                                            </div>

                                            <div className="space-y-3">
                                                <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                                    <Field
                                                        label="Kategori aset"
                                                        error={formPengadaan.errors[`items.${index}.id_kategori`]}
                                                    >
                                                        <SelectInput
                                                            value={item.id_kategori}
                                                            onChange={(e) =>
                                                                perbaruiBarang(index, 'id_kategori', e.target.value)
                                                            }
                                                            className="w-full"
                                                        >
                                                            <option value="">-- Pilih kategori aset --</option>
                                                            {kategoriAset.map((k) => (
                                                                <option key={k.id_kategori} value={k.id_kategori}>
                                                                    {k.kode_kategori} - {k.nama_kategori}
                                                                </option>
                                                            ))}
                                                        </SelectInput>
                                                    </Field>

                                                    <Field
                                                        label="Nama barang"
                                                        error={formPengadaan.errors[`items.${index}.nama_barang`]}
                                                    >
                                                        <TextInput
                                                            value={item.nama_barang}
                                                            onChange={(e) =>
                                                                perbaruiBarang(index, 'nama_barang', e.target.value)
                                                            }
                                                            placeholder="Contoh: PC Desktop Core i7 16GB"
                                                            className="w-full"
                                                            required
                                                        />
                                                    </Field>
                                                </div>

                                                <Field
                                                    label="Spesifikasi teknis"
                                                    error={formPengadaan.errors[`items.${index}.spesifikasi`]}
                                                >
                                                    <textarea
                                                        value={item.spesifikasi}
                                                        onChange={(e) =>
                                                            perbaruiBarang(index, 'spesifikasi', e.target.value)
                                                        }
                                                        rows={2}
                                                        placeholder="Contoh: Intel Core i7 Gen 13, RAM 16GB DDR5, SSD 512GB NVMe, Monitor 24 inci, Garansi 3 Tahun..."
                                                        className="w-full rounded-lg border-line text-sm text-ink-900 placeholder:text-ink-400 focus:border-brand-600 focus:ring-brand-600"
                                                        required
                                                    />
                                                </Field>

                                                <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                                                    <Field
                                                        label="Jumlah unit"
                                                        error={formPengadaan.errors[`items.${index}.jumlah`]}
                                                    >
                                                        <TextInput
                                                            type="number"
                                                            min="1"
                                                            value={item.jumlah}
                                                            onChange={(e) =>
                                                                perbaruiBarang(index, 'jumlah', e.target.value)
                                                            }
                                                            className="w-full"
                                                            required
                                                        />
                                                    </Field>

                                                    <Field
                                                        label="Harga satuan estimasi"
                                                        error={formPengadaan.errors[`items.${index}.harga_satuan`]}
                                                    >
                                                        <TextInput
                                                            type="number"
                                                            min="0"
                                                            step="1000"
                                                            value={item.harga_satuan}
                                                            onChange={(e) =>
                                                                perbaruiBarang(index, 'harga_satuan', e.target.value)
                                                            }
                                                            placeholder="0"
                                                            className="w-full"
                                                            required
                                                        />
                                                    </Field>

                                                    <Field label="Subtotal estimasi">
                                                        <div className="flex h-[42px] items-center rounded-lg border border-line bg-surface px-3 text-sm font-semibold text-brand-700">
                                                            {formatRupiah(
                                                                (parseInt(item.jumlah, 10) || 0) *
                                                                    (parseFloat(item.harga_satuan) || 0)
                                                            )}
                                                        </div>
                                                    </Field>
                                                </div>

                                                <Field
                                                    label="Foto barang (referensi / contoh produk)"
                                                    wajib
                                                    error={formPengadaan.errors[`items.${index}.foto_barang`]}
                                                >
                                                    <div className="flex flex-wrap items-center gap-3">
                                                        {item.foto_preview ? (
                                                            <div className="relative inline-block">
                                                                <img
                                                                    src={item.foto_preview}
                                                                    alt={`Foto ${item.nama_barang || 'barang'}`}
                                                                    className="h-20 w-20 rounded-lg border border-line object-cover"
                                                                />
                                                                <button
                                                                    type="button"
                                                                    onClick={() => hapusFotoBarang(index)}
                                                                    className="absolute -right-2 -top-2 flex h-5 w-5 items-center justify-center rounded-full bg-bahaya-600 text-[10px] font-bold text-white shadow hover:bg-bahaya-700"
                                                                    title="Hapus foto barang"
                                                                >
                                                                    ×
                                                                </button>
                                                            </div>
                                                        ) : null}
                                                        <div>
                                                            <input
                                                                type="file"
                                                                accept=".jpg,.jpeg,.png"
                                                                id={`pegawai-foto-barang-${index}`}
                                                                onChange={(e) => handlePilihFotoBarang(index, e)}
                                                                className="hidden"
                                                            />
                                                            <label
                                                                htmlFor={`pegawai-foto-barang-${index}`}
                                                                className="inline-flex cursor-pointer items-center rounded-lg border border-line bg-white px-3 py-1.5 text-xs font-semibold text-brand-700 shadow-sm transition hover:bg-surface"
                                                            >
                                                                {item.foto_barang ? 'Ganti foto barang' : '+ Unggah foto barang'}
                                                            </label>
                                                            <p className="mt-1 text-[11px] text-ink-500">
                                                                {item.foto_barang
                                                                    ? `${item.foto_barang.name} (${formatUkuranBerkas(item.foto_barang.size)})`
                                                                    : 'Wajib JPG/JPEG/PNG, maks. 5 MB.'}
                                                            </p>
                                                        </div>
                                                    </div>
                                                </Field>
                                            </div>
                                        </div>
                                    ))}

                                    <div className="flex flex-wrap items-center justify-between gap-3 border-t border-line pt-4">
                                        <SecondaryButton type="button" onClick={tambahBarang} className="text-xs">
                                            + Tambah barang lainnya
                                        </SecondaryButton>

                                        <div className="text-right">
                                            <p className="text-xs text-ink-500">
                                                Total {totalUnit} unit • {formPengadaan.data.items.length} jenis
                                            </p>
                                            <p className="text-lg font-bold text-ink-900">
                                                {formatRupiah(totalEstimasi)}
                                            </p>
                                        </div>
                                    </div>
                                </IsiKartu>
                            </Card>

                            {/* 3. Kartu Surat Pengajuan */}
                            <Card
                                judul="Surat Pengajuan *"
                                deskripsi="Wajib mengunggah berkas Surat Pengajuan resmi."
                            >
                                <IsiKartu className="space-y-4">
                                    <input
                                        type="file"
                                        ref={berkasInputRef}
                                        multiple
                                        accept=".pdf,.doc,.docx"
                                        onChange={handlePilihBerkas}
                                        className="hidden"
                                        id="unggah-lampiran"
                                    />

                                    <label
                                        htmlFor="unggah-lampiran"
                                        className="flex cursor-pointer flex-col items-center justify-center rounded-lg border-2 border-dashed border-line bg-surface/50 p-6 text-center transition hover:border-brand-400 hover:bg-surface"
                                    >
                                        <svg
                                            className="mb-2 h-8 w-8 text-ink-400"
                                            fill="none"
                                            viewBox="0 0 24 24"
                                            stroke="currentColor"
                                            strokeWidth="1.5"
                                            aria-hidden="true"
                                        >
                                            <path
                                                strokeLinecap="round"
                                                strokeLinejoin="round"
                                                d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"
                                            />
                                        </svg>
                                        <p className="text-sm font-medium text-ink-900">
                                            <span className="font-semibold text-brand-600 underline">Pilih berkas</span>{' '}
                                            atau seret berkas ke area ini
                                        </p>
                                        <p className="mt-1 text-xs text-ink-500">
                                            Format didukung: PDF, DOC, DOCX • Maksimal 10 MB per berkas
                                        </p>
                                    </label>

                                    {formPengadaan.errors.lampiran && (
                                        <Alert nada="bahaya">{formPengadaan.errors.lampiran}</Alert>
                                    )}

                                    {formPengadaan.data.lampiran.length > 0 && (
                                        <div className="space-y-2">
                                            <p className="text-xs font-semibold uppercase tracking-wider text-ink-600">
                                                Berkas yang dipilih ({formPengadaan.data.lampiran.length}):
                                            </p>
                                            <ul className="divide-y divide-line rounded-lg border border-line bg-white">
                                                {formPengadaan.data.lampiran.map((file, idx) => (
                                                    <li
                                                        key={idx}
                                                        className="flex items-center justify-between gap-3 px-4 py-2.5 text-sm"
                                                    >
                                                        <div className="flex min-w-0 items-center gap-2">
                                                            <Badge nada="info" className="uppercase">
                                                                {file.name.split('.').pop()}
                                                            </Badge>
                                                            <span className="truncate font-medium text-ink-900">
                                                                {file.name}
                                                            </span>
                                                            <span className="shrink-0 text-xs text-ink-500">
                                                                ({formatUkuranBerkas(file.size)})
                                                            </span>
                                                        </div>
                                                        <button
                                                            type="button"
                                                            onClick={() => hapusBerkas(idx)}
                                                            className="shrink-0 text-xs font-medium text-bahaya-600 hover:underline"
                                                        >
                                                            Hapus
                                                        </button>
                                                    </li>
                                                ))}
                                            </ul>
                                        </div>
                                    )}
                                </IsiKartu>
                            </Card>

                            {/* Tombol Aksi Bawah */}
                            <div className="flex flex-wrap items-center justify-between gap-4 rounded-kartu border border-line bg-white p-4">
                                <p className="text-xs text-ink-500">
                                    Usulan ini akan masuk ke daftar tampungan{' '}
                                    <strong>Kepala Unit ({kepalaUnit?.nama_lengkap ?? pegawai?.unit_nama})</strong>{' '}
                                    untuk ditindaklanjuti ke tingkat Fakultas.
                                </p>
                                <PrimaryButton disabled={formPengadaan.processing}>
                                    {formPengadaan.processing
                                        ? 'Mengirim ke Kepala Unit...'
                                        : 'Kirim Usulan ke Kepala Unit'}
                                </PrimaryButton>
                            </div>
                        </form>
                    ) : jenisForm === 'perbaikan' ? (
                        <form onSubmit={kirimUsulanPerbaikan} className="space-y-6">
                            <Card
                                judul={`Formulir usulan perbaikan aset (${formPerbaikan.data.items.length} Barang)`}
                                deskripsi={`Disampaikan kepada Kepala Unit: ${kepalaUnit?.nama_lengkap ?? pegawai?.unit_nama}. Anda dapat mengajukan satu atau beberapa aset sekaligus beserta foto kondisi kerusakan.`}
                            >
                                <IsiKartu className="space-y-5">
                                    <div className="flex flex-wrap items-center justify-between gap-2 border-b border-line pb-3">
                                        <p className="text-xs text-ink-600">
                                            Pilih aset di unit Anda yang mengalami kerusakan. Gunakan kotak pencarian pada pilihan aset untuk mencari kode atau nama barang.
                                        </p>
                                        <SecondaryButton
                                            type="button"
                                            onClick={tambahItemPerbaikan}
                                            className="text-xs border-brand-300 text-brand-700 hover:bg-brand-50"
                                        >
                                            + Tambah Barang
                                        </SecondaryButton>
                                    </div>

                                    {formPerbaikan.errors.items && (
                                        <Alert nada="bahaya">{formPerbaikan.errors.items}</Alert>
                                    )}

                                    {formPerbaikan.data.items.map((item, idx) => {
                                        const asetItem = getAsetById(item.id_aset);
                                        const previewItem = previewsPerbaikan[idx];

                                        return (
                                            <div
                                                key={idx}
                                                className="rounded-xl border border-line bg-surface/50 p-4 shadow-sm space-y-4"
                                            >
                                                <div className="flex items-center justify-between border-b border-line pb-2.5">
                                                    <div className="flex items-center gap-2">
                                                        <span className="flex h-6 w-6 items-center justify-center rounded-full bg-brand-100 text-xs font-bold text-brand-700">
                                                            {idx + 1}
                                                        </span>
                                                        <span className="text-sm font-semibold text-ink-900">
                                                            Barang #{idx + 1}
                                                        </span>
                                                        {asetItem && (
                                                            <Badge nada="info">{asetItem.nama_barang}</Badge>
                                                        )}
                                                    </div>

                                                    {formPerbaikan.data.items.length > 1 && (
                                                        <button
                                                            type="button"
                                                            onClick={() => hapusItemPerbaikan(idx)}
                                                            className="text-xs font-medium text-bahaya-600 hover:underline"
                                                        >
                                                            Hapus Barang Ini
                                                        </button>
                                                    )}
                                                </div>

                                                <Field
                                                    label={`Pilih Aset Tetap #${idx + 1}`}
                                                    required
                                                    error={getErrorPerbaikan(idx, 'id_aset')}
                                                >
                                                    <SelectInput
                                                        value={item.id_aset}
                                                        onChange={(e) => updateItemPerbaikan(idx, 'id_aset', e.target.value)}
                                                        className="w-full"
                                                        required
                                                    >
                                                        <option value="">-- Pilih aset di unit Anda --</option>
                                                        {asetUnit.map((a) => {
                                                            const sudahDipilih =
                                                                asetPerbaikanTerpilihIds.includes(String(a.id_aset)) &&
                                                                String(item.id_aset) !== String(a.id_aset);
                                                            return (
                                                                <option
                                                                    key={a.id_aset}
                                                                    value={a.id_aset}
                                                                    disabled={sudahDipilih}
                                                                >
                                                                    [{a.kode_aset}] {a.nama_barang} ({a.merek_tipe}) — {a.lokasi}
                                                                    {sudahDipilih ? ' (Sudah dipilih)' : ''}
                                                                </option>
                                                            );
                                                        })}
                                                    </SelectInput>
                                                </Field>

                                                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                                    <Field
                                                        label="Tingkat kerusakan"
                                                        error={getErrorPerbaikan(idx, 'tingkat_kerusakan')}
                                                    >
                                                        <SelectInput
                                                            value={item.tingkat_kerusakan}
                                                            onChange={(e) =>
                                                                updateItemPerbaikan(idx, 'tingkat_kerusakan', e.target.value)
                                                            }
                                                            className="w-full"
                                                        >
                                                            <option value="kurang_baik">Rusak Ringan</option>
                                                            <option value="rusak_berat">Rusak Berat</option>
                                                        </SelectInput>
                                                    </Field>

                                                    <Field
                                                        label="Lokasi fisik aset saat ini (opsional)"
                                                        error={getErrorPerbaikan(idx, 'lokasi_fisik')}
                                                    >
                                                        <TextInput
                                                            value={item.lokasi_fisik}
                                                            onChange={(e) =>
                                                                updateItemPerbaikan(idx, 'lokasi_fisik', e.target.value)
                                                            }
                                                            placeholder="Contoh: Ruang Dosen SI meja 3"
                                                            className="w-full"
                                                        />
                                                    </Field>
                                                </div>

                                                <Field
                                                    label="Deskripsi gejala / kerusakan"
                                                    required
                                                    error={getErrorPerbaikan(idx, 'deskripsi_kerusakan')}
                                                >
                                                    <textarea
                                                        rows={3}
                                                        value={item.deskripsi_kerusakan}
                                                        onChange={(e) =>
                                                            updateItemPerbaikan(idx, 'deskripsi_kerusakan', e.target.value)
                                                        }
                                                        placeholder="Jelaskan kendala atau kerusakan pada aset tersebut..."
                                                        className="w-full rounded-lg border-line text-sm text-ink-900 focus:border-brand-600 focus:ring-brand-600"
                                                        required
                                                    />
                                                </Field>

                                                {/* Unggah Foto Kondisi Kerusakan */}
                                                <div>
                                                    <label className="block text-xs font-semibold text-ink-800 mb-1">
                                                        Foto Kondisi Kerusakan Barang #{idx + 1} (Opsional)
                                                    </label>
                                                    <input
                                                        ref={(el) => (fotoPerbaikanRefs.current[idx] = el)}
                                                        type="file"
                                                        accept="image/jpeg,image/png,image/jpg,image/webp"
                                                        onChange={(e) => tanganiPilihFotoPerbaikan(idx, e)}
                                                        className="hidden"
                                                    />

                                                    {!previewItem ? (
                                                        <div
                                                            onClick={() => fotoPerbaikanRefs.current[idx]?.click()}
                                                            className="flex cursor-pointer flex-col items-center justify-center rounded-lg border-2 border-dashed border-line bg-white p-4 text-center transition hover:border-brand-500 hover:bg-brand-50/20"
                                                        >
                                                            <span className="text-xs font-semibold text-brand-700 hover:underline">
                                                                + Tambah foto kondisi yang harus diperbaiki
                                                            </span>
                                                            <p className="mt-0.5 text-[11px] text-ink-400">
                                                                Format: JPG, PNG, WEBP (Maks. 2 MB)
                                                            </p>
                                                        </div>
                                                    ) : (
                                                        <div className="flex flex-col gap-3 rounded-lg border border-line bg-white p-3 sm:flex-row sm:items-center sm:justify-between">
                                                            <div className="flex items-center gap-3">
                                                                <img
                                                                    src={previewItem.url}
                                                                    alt="Pratinjau Foto Kerusakan"
                                                                    className="h-14 w-14 rounded-md object-cover border border-line"
                                                                />
                                                                <div>
                                                                    <div className="text-xs font-medium text-ink-900 truncate max-w-xs">
                                                                        {previewItem.name}
                                                                    </div>
                                                                    <div className="text-[11px] text-ink-500">
                                                                        {formatUkuranBerkas(previewItem.size)}
                                                                    </div>
                                                                </div>
                                                            </div>
                                                            <SecondaryButton
                                                                type="button"
                                                                onClick={() => hapusFotoPerbaikan(idx)}
                                                                className="text-xs py-1 px-2.5"
                                                            >
                                                                Hapus Foto
                                                            </SecondaryButton>
                                                        </div>
                                                    )}
                                                    {getErrorPerbaikan(idx, 'foto_kerusakan') && (
                                                        <p className="mt-1 text-xs font-medium text-bahaya-600">
                                                            {getErrorPerbaikan(idx, 'foto_kerusakan')}
                                                        </p>
                                                    )}
                                                </div>
                                            </div>
                                        );
                                    })}

                                    <div className="flex flex-wrap items-center justify-between gap-3 border-t border-line pt-4">
                                        <SecondaryButton
                                            type="button"
                                            onClick={tambahItemPerbaikan}
                                            className="text-xs"
                                        >
                                            + Tambah Barang Lainnya
                                        </SecondaryButton>
                                        <PrimaryButton disabled={formPerbaikan.processing}>
                                            {formPerbaikan.processing
                                                ? 'Mengirim ke Kepala Unit...'
                                                : `Kirim Laporan Perbaikan (${formPerbaikan.data.items.length} Barang)`}
                                        </PrimaryButton>
                                    </div>
                                </IsiKartu>
                            </Card>
                        </form>
                    ) : jenisForm === 'mutasi' ? (
                        <form onSubmit={kirimUsulanMutasi} className="space-y-6">
                            {Object.keys(formMutasi.errors).length > 0 && (
                                <Alert nada="bahaya">
                                    <p className="font-semibold">Terdapat kesalahan pada usulan mutasi:</p>
                                    <ul className="mt-2 list-inside list-disc space-y-1 text-xs">
                                        {Object.entries(formMutasi.errors).map(([key, err]) => (
                                            <li key={key}>{err}</li>
                                        ))}
                                    </ul>
                                </Alert>
                            )}
                            {/* Form Usulan Mutasi ke Kepala Unit */}
                            <Card
                                judul="1. Identitas usulan & pemilihan aset mutasi"
                                deskripsi={`Sampaikan usulan perpindahan ruangan atau perubahan penanggung jawab aset kepada Kepala Unit (${kepalaUnit?.nama_lengkap ?? pegawai?.unit_nama}).`}
                            >
                                <IsiKartu className="space-y-4">
                                    <Field
                                        label="Perihal usulan mutasi"
                                        wajib
                                        error={formMutasi.errors.perihal}
                                    >
                                        <TextInput
                                            value={formMutasi.data.perihal}
                                            onChange={(e) => formMutasi.setData('perihal', e.target.value)}
                                            placeholder="Tuliskan perihal usulan mutasi aset..."
                                            className="w-full"
                                            required
                                        />
                                    </Field>

                                    <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                                        <Field
                                            label="Jenis mutasi"
                                            wajib
                                            error={formMutasi.errors.jenis_mutasi}
                                        >
                                            <SelectInput
                                                value={formMutasi.data.jenis_mutasi}
                                                onChange={(e) => formMutasi.setData('jenis_mutasi', e.target.value)}
                                                className="w-full"
                                            >
                                                <option value={JENIS_MUTASI_ANTARRUANGAN}>
                                                    {JENIS_MUTASI_ANTARRUANGAN}
                                                </option>
                                                <option value={JENIS_MUTASI_PERUBAHAN_PJ}>
                                                    {JENIS_MUTASI_PERUBAHAN_PJ}
                                                </option>
                                                <option value={JENIS_MUTASI_ANTARUNIT}>
                                                    {JENIS_MUTASI_ANTARUNIT}
                                                </option>
                                            </SelectInput>
                                        </Field>

                                        <Field
                                            label="Tanggal usulan pemindahan"
                                            wajib
                                            error={formMutasi.errors.tanggal_mutasi}
                                        >
                                            <TextInput
                                                type="date"
                                                value={formMutasi.data.tanggal_mutasi}
                                                onChange={(e) => formMutasi.setData('tanggal_mutasi', e.target.value)}
                                                className="w-full"
                                                required
                                            />
                                        </Field>
                                    </div>

                                    {/* Pemilihan Aset dengan Fitur Search */}
                                    <div className="border-t border-line pt-4 space-y-2.5">
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <label className="text-xs font-semibold uppercase tracking-wider text-ink-600">
                                                Pilih aset unit ({asetUnitTersaringMutasi.length} dari {asetUnit.length} aset) <span className="text-bahaya-600">*</span>
                                            </label>
                                            <span className="text-xs text-ink-500">
                                                Terpilih: <strong>{formMutasi.data.selected_assets.length}</strong> aset
                                            </span>
                                        </div>

                                        <SearchInput
                                            value={cariAsetMutasi}
                                            onChange={(e) => setCariAsetMutasi(e.target.value)}
                                            placeholder="Cari kode aset, nama barang, merek, atau ruangan..."
                                        />

                                        {formMutasi.errors.items && (
                                            <p className="text-xs font-medium text-bahaya-600">{formMutasi.errors.items}</p>
                                        )}

                                        {asetUnitTersaringMutasi.length === 0 ? (
                                            <div className="rounded-lg border border-dashed border-line p-6 text-center text-xs text-ink-500">
                                                Tidak ada aset yang cocok dengan kata kunci pencarian.
                                            </div>
                                        ) : (
                                            <div className="max-h-60 overflow-y-auto rounded-lg border border-line divide-y divide-line bg-surface/50">
                                                {asetUnitTersaringMutasi.map((aset) => {
                                                    const terpilih = formMutasi.data.selected_assets.includes(aset.id_aset);
                                                    return (
                                                        <div
                                                            key={aset.id_aset}
                                                            onClick={() => handleToggleAsetMutasi(aset.id_aset)}
                                                            className={`flex cursor-pointer items-center justify-between p-3 text-xs transition-colors hover:bg-brand-50/50 ${
                                                                terpilih ? 'bg-brand-50 font-medium' : ''
                                                            }`}
                                                        >
                                                            <div className="flex items-center gap-3">
                                                                <input
                                                                    type="checkbox"
                                                                    checked={terpilih}
                                                                    onChange={() => {}}
                                                                    className="rounded border-line text-brand-600 focus:ring-brand-500"
                                                                />
                                                                <div>
                                                                    <div className="flex flex-wrap items-center gap-2">
                                                                        <span className="font-semibold text-ink-900">{aset.nama_barang}</span>
                                                                        <Badge nada="netral">{aset.kode_aset}</Badge>
                                                                        <Badge nada="info">{aset.kategori}</Badge>
                                                                    </div>
                                                                    <p className="mt-0.5 text-ink-500">
                                                                        Lokasi: <strong>{aset.ruangan_asal_nama || aset.lokasi}</strong> • PJ: {aset.pj_asal_nama || '-'}
                                                                    </p>
                                                                </div>
                                                            </div>
                                                            <span className="text-xs text-brand-700">
                                                                {terpilih ? '✓ Dipilih' : '+ Pilih'}
                                                            </span>
                                                        </div>
                                                    );
                                                })}
                                            </div>
                                        )}
                                    </div>
                                </IsiKartu>
                            </Card>

                            <Card
                                judul="2. Tujuan & alasan pemindahan"
                            >
                                <IsiKartu className="space-y-4">
                                    <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                                        <Field
                                            label={
                                                isMutasiPerubahanPj
                                                    ? 'Lokasi ruangan tujuan (mengikuti ruangan asal)'
                                                    : 'Lokasi ruangan tujuan'
                                            }
                                            wajib={!isMutasiPerubahanPj}
                                            error={
                                                formMutasi.errors.id_ruangan_tujuan
                                                || Object.entries(formMutasi.errors).find(([k]) => k.endsWith('.id_ruangan_tujuan'))?.[1]
                                            }
                                        >
                                            <SelectInput
                                                value={formMutasi.data.id_ruangan_tujuan}
                                                onChange={(e) => formMutasi.setData('id_ruangan_tujuan', e.target.value)}
                                                disabled={isMutasiPerubahanPj}
                                                className={`w-full ${isMutasiPerubahanPj ? 'cursor-not-allowed bg-ink-100/70 opacity-80' : ''}`}
                                                required={!isMutasiPerubahanPj}
                                            >
                                                <option value="">
                                                    {isMutasiPerubahanPj
                                                        ? '-- Otomatis mengikuti ruangan asal aset --'
                                                        : '-- Pilih ruangan tujuan --'}
                                                </option>
                                                {daftarRuanganMutasiTersaring.map((r) => (
                                                    <option key={r.id_ruangan} value={r.id_ruangan}>
                                                        {r.label}
                                                    </option>
                                                ))}
                                            </SelectInput>
                                            {isMutasiPerubahanPj && asetMutasiTerpilihList.length > 1 && (
                                                <p className="mt-1 text-[11px] text-ink-500">
                                                    Saat disimpan, ruangan tujuan tiap aset otomatis mengikuti ruangan asalnya masing-masing.
                                                </p>
                                            )}
                                        </Field>

                                        <Field
                                            label={
                                                isMutasiPerubahanPj
                                                    ? 'Penanggung jawab baru'
                                                    : 'Penanggung jawab baru (opsional)'
                                            }
                                            wajib={isMutasiPerubahanPj}
                                            error={
                                                formMutasi.errors.id_pengguna_pj_tujuan
                                                || Object.entries(formMutasi.errors).find(([k]) => k.endsWith('.id_pengguna_pj_tujuan'))?.[1]
                                            }
                                        >
                                            <SelectInput
                                                value={formMutasi.data.id_pengguna_pj_tujuan}
                                                onChange={(e) => formMutasi.setData('id_pengguna_pj_tujuan', e.target.value)}
                                                className="w-full"
                                                required={isMutasiPerubahanPj}
                                            >
                                                <option value="">
                                                    {isMutasiPerubahanPj
                                                        ? '-- Pilih penanggung jawab baru --'
                                                        : '-- Tetap PJ lama / Ditentukan kemudian --'}
                                                </option>
                                                {daftarPenggunaMutasiTersaring.map((p) => (
                                                    <option key={p.id_pengguna} value={p.id_pengguna}>
                                                        {p.nama_lengkap} {p.nip ? `(NIP: ${p.nip})` : ''}
                                                    </option>
                                                ))}
                                            </SelectInput>
                                        </Field>
                                    </div>

                                    <Field
                                        label="Alasan & pertimbangan mutasi"
                                        wajib
                                        error={formMutasi.errors.alasan_mutasi}
                                    >
                                        <textarea
                                            rows={3}
                                            value={formMutasi.data.alasan_mutasi}
                                            onChange={(e) => formMutasi.setData('alasan_mutasi', e.target.value)}
                                            placeholder="Jelaskan kebutuhan operasional dan alasan pemindahan aset tersebut..."
                                            className="w-full rounded-lg border-line text-sm text-ink-900 focus:border-brand-600 focus:ring-brand-600"
                                            required
                                        />
                                    </Field>

                                    {/* Lampiran Pendukung Mutasi (Opsional) */}
                                    <div>
                                        <label className="block text-xs font-semibold text-ink-800 mb-1">
                                            Dokumen Pendukung Mutasi (Opsional)
                                        </label>
                                        <input
                                            type="file"
                                            ref={berkasMutasiInputRef}
                                            multiple
                                            accept=".pdf,.jpg,.jpeg,.png,.doc,.docx"
                                            onChange={handlePilihBerkasMutasi}
                                            className="hidden"
                                            id="unggah-lampiran-mutasi"
                                        />
                                        <label
                                            htmlFor="unggah-lampiran-mutasi"
                                            className="flex cursor-pointer flex-col items-center justify-center rounded-lg border-2 border-dashed border-line bg-surface/50 p-4 text-center transition hover:border-brand-400"
                                        >
                                            <span className="text-xs font-semibold text-brand-600 underline">
                                                + Pilih berkas pendukung (opsional)
                                            </span>
                                            <span className="mt-0.5 text-[11px] text-ink-500">
                                                PDF, JPG, PNG, DOCX (Maks. 10 MB)
                                            </span>
                                        </label>

                                        {formMutasi.data.lampiran.length > 0 && (
                                            <ul className="mt-2 divide-y divide-line rounded-lg border border-line bg-white">
                                                {formMutasi.data.lampiran.map((file, idx) => (
                                                    <li
                                                        key={idx}
                                                        className="flex items-center justify-between px-3 py-2 text-xs"
                                                    >
                                                        <span className="truncate font-medium text-ink-900">
                                                            {file.name}
                                                        </span>
                                                        <button
                                                            type="button"
                                                            onClick={() => hapusBerkasMutasi(idx)}
                                                            className="text-bahaya-600 hover:underline"
                                                        >
                                                            Hapus
                                                        </button>
                                                    </li>
                                                ))}
                                            </ul>
                                        )}
                                    </div>

                                    <div className="flex justify-end border-t border-line pt-4">
                                        <PrimaryButton
                                            disabled={
                                                formMutasi.processing ||
                                                formMutasi.data.selected_assets.length === 0 ||
                                                (isMutasiPerubahanPj
                                                    ? !formMutasi.data.id_pengguna_pj_tujuan
                                                    : !formMutasi.data.id_ruangan_tujuan)
                                            }
                                        >
                                            {formMutasi.processing
                                                ? 'Mengirim ke Kepala Unit...'
                                                : `Kirim Usulan Mutasi (${formMutasi.data.selected_assets.length} Aset)`}
                                        </PrimaryButton>
                                    </div>
                                </IsiKartu>
                            </Card>
                        </form>
                    ) : (
                        <form onSubmit={kirimUsulanPenghapusan} className="space-y-6">
                            {/* Form Usulan Penghapusan ke Kepala Unit */}
                            <Card
                                judul="1. Identitas usulan & pemilihan aset penghapusan"
                                deskripsi={`Sampaikan usulan penghapusan aset yang rusak berat atau sudah tidak layak pakai kepada Kepala Unit (${kepalaUnit?.nama_lengkap ?? pegawai?.unit_nama}).`}
                            >
                                <IsiKartu className="space-y-4">
                                    <Field
                                        label="Perihal usulan penghapusan"
                                        wajib
                                        error={formPenghapusan.errors.perihal}
                                    >
                                        <TextInput
                                            value={formPenghapusan.data.perihal}
                                            onChange={(e) => formPenghapusan.setData('perihal', e.target.value)}
                                            placeholder="Tuliskan perihal usulan penghapusan aset..."
                                            className="w-full"
                                            required
                                        />
                                    </Field>

                                    <Field
                                        label="Dasar usulan penghapusan"
                                        wajib
                                        error={formPenghapusan.errors.dasar_usulan}
                                    >
                                        <SelectInput
                                            value={formPenghapusan.data.dasar_usulan}
                                            onChange={(e) => formPenghapusan.setData('dasar_usulan', e.target.value)}
                                            className="w-full"
                                        >
                                            <option value="Rusak berat / tidak ekonomis">
                                                Rusak berat / biaya perbaikan tidak ekonomis
                                            </option>
                                            <option value="Usia ekonomis habis / usang">
                                                Usia ekonomis habis / teknologi usang
                                            </option>
                                            <option value="Tidak lagi digunakan unit">
                                                Tidak lagi digunakan oleh unit kerja (berlebih)
                                            </option>
                                            <option value="Hilang / force majeure">
                                                Hilang / terkena dampak bencana alam
                                            </option>
                                        </SelectInput>
                                    </Field>

                                    {/* Pemilihan Aset dengan Fitur Search */}
                                    <div className="border-t border-line pt-4 space-y-2.5">
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <label className="text-xs font-semibold uppercase tracking-wider text-ink-600">
                                                Pilih aset unit ({asetUnitTersaringPenghapusan.length} dari {asetUnit.length} aset) <span className="text-bahaya-600">*</span>
                                            </label>
                                            <span className="text-xs text-ink-500">
                                                Terpilih: <strong>{formPenghapusan.data.selected_assets.length}</strong> aset
                                            </span>
                                        </div>

                                        <SearchInput
                                            value={cariAsetPenghapusan}
                                            onChange={(e) => setCariAsetPenghapusan(e.target.value)}
                                            placeholder="Cari kode aset, nama barang, kondisi, atau ruangan..."
                                        />

                                        {formPenghapusan.errors.items && (
                                            <p className="text-xs font-medium text-bahaya-600">{formPenghapusan.errors.items}</p>
                                        )}

                                        {asetUnitTersaringPenghapusan.length === 0 ? (
                                            <div className="rounded-lg border border-dashed border-line p-6 text-center text-xs text-ink-500">
                                                Tidak ada aset yang cocok dengan kata kunci pencarian.
                                            </div>
                                        ) : (
                                            <div className="max-h-60 overflow-y-auto rounded-lg border border-line divide-y divide-line bg-surface/50">
                                                {asetUnitTersaringPenghapusan.map((aset) => {
                                                    const terpilih = formPenghapusan.data.selected_assets.includes(aset.id_aset);
                                                    return (
                                                        <div
                                                            key={aset.id_aset}
                                                            onClick={() => handleToggleAsetPenghapusan(aset.id_aset)}
                                                            className={`flex cursor-pointer items-center justify-between p-3 text-xs transition-colors hover:bg-brand-50/50 ${
                                                                terpilih ? 'bg-brand-50 font-medium' : ''
                                                            }`}
                                                        >
                                                            <div className="flex items-center gap-3">
                                                                <input
                                                                    type="checkbox"
                                                                    checked={terpilih}
                                                                    onChange={() => {}}
                                                                    className="rounded border-line text-brand-600 focus:ring-brand-500"
                                                                />
                                                                <div>
                                                                    <div className="flex flex-wrap items-center gap-2">
                                                                        <span className="font-semibold text-ink-900">{aset.nama_barang}</span>
                                                                        <Badge nada="netral">{aset.kode_aset}</Badge>
                                                                        <Badge nada={aset.kondisi === 'rusak_berat' ? 'bahaya' : 'peringatan'}>
                                                                            {aset.kondisi}
                                                                        </Badge>
                                                                    </div>
                                                                    <p className="mt-0.5 text-ink-500">
                                                                        Lokasi: <strong>{aset.ruangan_asal_nama || aset.lokasi}</strong> • Nilai: {formatRupiah(aset.harga_perolehan)}
                                                                    </p>
                                                                </div>
                                                            </div>
                                                            <span className="text-xs text-brand-700">
                                                                {terpilih ? '✓ Dipilih' : '+ Pilih'}
                                                            </span>
                                                        </div>
                                                    );
                                                })}
                                            </div>
                                        )}
                                    </div>

                                    <Field
                                        label="Alasan penghapusan & penjelasan kondisi fisik"
                                        wajib
                                        error={formPenghapusan.errors.alasan_penghapusan}
                                    >
                                        <textarea
                                            rows={3}
                                            value={formPenghapusan.data.alasan_penghapusan}
                                            onChange={(e) => formPenghapusan.setData('alasan_penghapusan', e.target.value)}
                                            placeholder="Jelaskan kronologi kerusakan atau alasan penghapusan aset..."
                                            className="w-full rounded-lg border-line text-sm text-ink-900 focus:border-brand-600 focus:ring-brand-600"
                                            required
                                        />
                                    </Field>

                                    {/* Lampiran Foto / Dokumen Penghapusan (Opsional) */}
                                    <div>
                                        <label className="block text-xs font-semibold text-ink-800 mb-1">
                                            Foto Fisik Aset / Dokumen Pendukung (Opsional)
                                        </label>
                                        <input
                                            type="file"
                                            ref={berkasPenghapusanInputRef}
                                            multiple
                                            accept=".pdf,.jpg,.jpeg,.png,.doc,.docx"
                                            onChange={handlePilihBerkasPenghapusan}
                                            className="hidden"
                                            id="unggah-lampiran-penghapusan"
                                        />
                                        <label
                                            htmlFor="unggah-lampiran-penghapusan"
                                            className="flex cursor-pointer flex-col items-center justify-center rounded-lg border-2 border-dashed border-line bg-surface/50 p-4 text-center transition hover:border-brand-400"
                                        >
                                            <span className="text-xs font-semibold text-brand-600 underline">
                                                + Pilih foto fisik atau dokumen pendukung (opsional)
                                            </span>
                                            <span className="mt-0.5 text-[11px] text-ink-500">
                                                PDF, JPG, PNG, DOCX (Maks. 10 MB)
                                            </span>
                                        </label>

                                        {formPenghapusan.data.lampiran.length > 0 && (
                                            <ul className="mt-2 divide-y divide-line rounded-lg border border-line bg-white">
                                                {formPenghapusan.data.lampiran.map((file, idx) => (
                                                    <li
                                                        key={idx}
                                                        className="flex items-center justify-between px-3 py-2 text-xs"
                                                    >
                                                        <span className="truncate font-medium text-ink-900">
                                                            {file.name}
                                                        </span>
                                                        <button
                                                            type="button"
                                                            onClick={() => hapusBerkasPenghapusan(idx)}
                                                            className="text-bahaya-600 hover:underline"
                                                        >
                                                            Hapus
                                                        </button>
                                                    </li>
                                                ))}
                                            </ul>
                                        )}
                                    </div>

                                    <div className="flex justify-end border-t border-line pt-4">
                                        <PrimaryButton
                                            disabled={
                                                formPenghapusan.processing ||
                                                formPenghapusan.data.selected_assets.length === 0
                                            }
                                        >
                                            {formPenghapusan.processing
                                                ? 'Mengirim ke Kepala Unit...'
                                                : `Kirim Usulan Penghapusan (${formPenghapusan.data.selected_assets.length} Aset)`}
                                        </PrimaryButton>
                                    </div>
                                </IsiKartu>
                            </Card>
                        </form>
                    )}
                </div>

                {/* Kolom Kanan: Panel Ringkasan & Alur (4 Kolom) */}
                <div className="space-y-6 lg:col-span-4">
                    <Card
                        judul={
                            jenisForm === 'pengadaan'
                                ? 'Ringkasan pengadaan'
                                : jenisForm === 'perbaikan'
                                  ? 'Ringkasan perbaikan'
                                  : jenisForm === 'mutasi'
                                    ? 'Ringkasan mutasi'
                                    : 'Ringkasan penghapusan'
                        }
                    >
                        <IsiKartu className="space-y-4">
                            {jenisForm === 'pengadaan' ? (
                                <>
                                    <InfoList
                                        item={[
                                            { label: 'Pengusul', nilai: pegawai?.nama_lengkap ?? '-' },
                                            { label: 'Kepala Unit Tujuan', nilai: kepalaUnit?.nama_lengkap ?? '-' },
                                            { label: 'Unit', nilai: pegawai?.unit_nama ?? '-' },
                                            { label: 'Jenis barang', nilai: `${formPengadaan.data.items.length} jenis` },
                                            { label: 'Total kuantitas', nilai: `${totalUnit} unit` },
                                            {
                                                label: 'Lokasi tujuan',
                                                nilai: ruanganTerpilih
                                                    ? `${ruanganTerpilih.nomor_ruangan} - ${ruanganTerpilih.nama_ruangan}`
                                                    : 'Belum ditentukan',
                                            },
                                        ]}
                                    />
                                    <div className="rounded-lg border border-line bg-surface p-4">
                                        <p className="text-xs font-semibold uppercase tracking-wider text-ink-500">
                                            Total Estimasi Anggaran
                                        </p>
                                        <p className="mt-1 text-2xl font-bold tracking-tight text-brand-700">
                                            {formatRupiah(totalEstimasi)}
                                        </p>
                                    </div>
                                </>
                            ) : jenisForm === 'perbaikan' ? (
                                <InfoList
                                    item={[
                                        { label: 'Pengusul', nilai: pegawai?.nama_lengkap ?? '-' },
                                        { label: 'Kepala Unit Tujuan', nilai: kepalaUnit?.nama_lengkap ?? '-' },
                                        { label: 'Unit', nilai: pegawai?.unit_nama ?? '-' },
                                        { label: 'Jumlah aset rusak', nilai: `${formPerbaikan.data.items.length} barang` },
                                        {
                                            label: 'Foto kondisi dilampirkan',
                                            nilai: `${Object.keys(previewsPerbaikan).length} foto`,
                                        },
                                    ]}
                                />
                            ) : jenisForm === 'mutasi' ? (
                                <InfoList
                                    item={[
                                        { label: 'Pengusul', nilai: pegawai?.nama_lengkap ?? '-' },
                                        { label: 'Kepala Unit Tujuan', nilai: kepalaUnit?.nama_lengkap ?? '-' },
                                        { label: 'Jenis Mutasi', nilai: formMutasi.data.jenis_mutasi },
                                        {
                                            label: 'Jumlah Aset',
                                            nilai: `${formMutasi.data.selected_assets.length} aset`,
                                        },
                                        {
                                            label: 'Ruangan Tujuan',
                                            nilai: ruanganTujuanMutasi?.label ?? 'Belum dipilih',
                                        },
                                    ]}
                                />
                            ) : (
                                <InfoList
                                    item={[
                                        { label: 'Pengusul', nilai: pegawai?.nama_lengkap ?? '-' },
                                        { label: 'Kepala Unit Tujuan', nilai: kepalaUnit?.nama_lengkap ?? '-' },
                                        { label: 'Dasar Usulan', nilai: formPenghapusan.data.dasar_usulan },
                                        {
                                            label: 'Jumlah Aset',
                                            nilai: `${formPenghapusan.data.selected_assets.length} aset`,
                                        },
                                    ]}
                                />
                            )}

                            <Alert nada="info" className="text-xs leading-relaxed">
                                Usulan yang Anda kirim akan ditampung terlebih dahulu oleh Kepala Unit sebelum diajukan resmi ke tingkat Fakultas.
                            </Alert>
                        </IsiKartu>
                    </Card>

                    <Card judul="Alur pengajuan aset unit">
                        <IsiKartu>
                            <ol className="relative space-y-4 border-l border-line pl-4 text-xs">
                                <li className="relative">
                                    <div className="absolute -left-[21px] top-0.5 h-2.5 w-2.5 rounded-full bg-brand-600" />
                                    <p className="font-semibold text-ink-900">1. Usulan Anggota Unit (Pegawai/Dosen)</p>
                                    <p className="mt-0.5 text-ink-500">
                                        Pegawai/Dosen menyampaikan usulan pengadaan, perbaikan, mutasi, atau pengembalian aset.
                                    </p>
                                </li>
                                <li className="relative">
                                    <div className="absolute -left-[21px] top-0.5 h-2.5 w-2.5 rounded-full bg-brand-600" />
                                    <p className="font-semibold text-ink-900">2. Tindak Lanjut Kepala Unit</p>
                                    <p className="mt-0.5 text-ink-500">
                                        Kepala Unit ({kepalaUnit?.nama_lengkap ?? 'Kepala Departemen'}) menampung usulan
                                        di menu <strong>Daftar Pengajuan</strong>, melengkapi berkas, dan menekan{' '}
                                        <strong>Ajukan Resmi ke Fakultas</strong>.
                                    </p>
                                </li>
                                <li className="relative">
                                    <div className="absolute -left-[21px] top-0.5 h-2.5 w-2.5 rounded-full bg-line" />
                                    <p className="font-semibold text-ink-600">
                                        3. Persetujuan Dekan &amp; Verifikasi Wakil Dekan II
                                    </p>
                                    <p className="mt-0.5 text-ink-500">
                                        Dekan meninjau dan memutuskan usulan, lalu Wakil Dekan II memverifikasi kelayakan sebelum diteruskan ke Kepala Kantor.
                                    </p>
                                </li>
                                <li className="relative">
                                    <div className="absolute -left-[21px] top-0.5 h-2.5 w-2.5 rounded-full bg-line" />
                                    <p className="font-semibold text-ink-600">
                                        4. Konfirmasi Kepala Kantor &amp; Disposisi Kasi Aset
                                    </p>
                                    <p className="mt-0.5 text-ink-500">
                                        Kepala Kantor mengonfirmasi hasil pimpinan dan meneruskan ke Kasi Keuangan &amp; Aset untuk didisposisikan.
                                    </p>
                                </li>
                                <li className="relative">
                                    <div className="absolute -left-[21px] top-0.5 h-2.5 w-2.5 rounded-full bg-line" />
                                    <p className="font-semibold text-ink-600">5. Eksekusi Operator Aset / Teknisi</p>
                                    <p className="mt-0.5 text-ink-500">
                                        Operator Aset mengeksekusi pengadaan, mutasi, pengembalian, atau menugaskan perbaikan kepada Teknisi/Vendor.
                                    </p>
                                </li>
                            </ol>
                        </IsiKartu>
                    </Card>
                </div>
            </div>

            <Card
                judul="Riwayat usulan terbaru saya"
                tautan={{ label: 'Buka halaman riwayat lengkap →', href: route('pegawai.riwayat-pengajuan') }}
                className="mt-6"
            >
                <DataTable
                    kolom={kolomRiwayat}
                    baris={riwayatUsulan}
                    kunciBaris="id_pengajuan"
                    kosong={
                        <EmptyState
                            judul="Belum ada usulan yang disampaikan"
                            deskripsi="Gunakan formulir di atas untuk menyampaikan usulan kebutuhan, perbaikan, atau mutasi aset ke Kepala Unit Anda."
                        />
                    }
                />
            </Card>

            <ConfirmDialog
                show={konfirmasiKirim !== null}
                judul={
                    konfirmasiKirim === 'pengadaan'
                        ? 'Kirim usulan pengadaan ke Kepala Unit?'
                        : konfirmasiKirim === 'perbaikan'
                          ? 'Kirim laporan perbaikan aset ke Kepala Unit?'
                          : konfirmasiKirim === 'mutasi'
                            ? 'Kirim usulan mutasi aset ke Kepala Unit?'
                            : 'Kirim usulan penghapusan aset ke Kepala Unit?'
                }
                pesan={`Usulan Anda akan diteruskan ke akun Kepala Unit (${kepalaUnit?.nama_lengkap ?? pegawai?.unit_nama}) untuk ditinjau dan diajukan resmi ke tingkat Fakultas.`}
                rincian={
                    konfirmasiKirim === 'pengadaan' ? (
                        <div className="space-y-1">
                            <p>
                                <strong>Perihal:</strong> {formPengadaan.data.perihal || '-'}
                            </p>
                            <p>
                                <strong>Total Barang:</strong> {formPengadaan.data.items.length} jenis ({totalUnit} unit)
                            </p>
                            <p>
                                <strong>Estimasi Anggaran:</strong> {formatRupiah(totalEstimasi)}
                            </p>
                        </div>
                    ) : konfirmasiKirim === 'perbaikan' ? (
                        <div className="space-y-1">
                            <p>
                                <strong>Jumlah Aset Rusak:</strong> {formPerbaikan.data.items.length} barang
                            </p>
                            <p>
                                <strong>Foto Kerusakan:</strong> {Object.keys(previewsPerbaikan).length} foto dilampirkan
                            </p>
                        </div>
                    ) : konfirmasiKirim === 'mutasi' ? (
                        <div className="space-y-1">
                            <p>
                                <strong>Perihal:</strong> {formMutasi.data.perihal || '-'}
                            </p>
                            <p>
                                <strong>Jumlah Aset Dimutasi:</strong> {formMutasi.data.selected_assets.length} aset
                            </p>
                            <p>
                                <strong>Ruangan Tujuan:</strong> {ruanganTujuanMutasi?.label ?? '-'}
                            </p>
                        </div>
                    ) : (
                        <div className="space-y-1">
                            <p>
                                <strong>Perihal:</strong> {formPenghapusan.data.perihal || '-'}
                            </p>
                            <p>
                                <strong>Dasar Usulan:</strong> {formPenghapusan.data.dasar_usulan}
                            </p>
                            <p>
                                <strong>Jumlah Aset Dihapuskan:</strong> {formPenghapusan.data.selected_assets.length} aset
                            </p>
                        </div>
                    )
                }
                labelKonfirmasi="Ya, Kirim ke Kepala Unit"
                memproses={
                    formPengadaan.processing ||
                    formPerbaikan.processing ||
                    formMutasi.processing ||
                    formPenghapusan.processing
                }
                onKonfirmasi={
                    konfirmasiKirim === 'pengadaan'
                        ? eksekusiKirimPengadaan
                        : konfirmasiKirim === 'perbaikan'
                          ? eksekusiKirimPerbaikan
                          : konfirmasiKirim === 'mutasi'
                            ? eksekusiKirimMutasi
                            : eksekusiKirimPenghapusan
                }
                onTutup={() => setKonfirmasiKirim(null)}
            />
        </AuthenticatedLayout>
    );
}
