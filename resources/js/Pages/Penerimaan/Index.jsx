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
import InfoList from '@/Components/ui/InfoList';
import PageHeader from '@/Components/ui/PageHeader';
import Pagination from '@/Components/ui/Pagination';
import SearchInput from '@/Components/ui/SearchInput';
import SelectInput from '@/Components/ui/SelectInput';
import StatCard, { StatGrid } from '@/Components/ui/StatCard';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';

function formatTanggal(tanggalString) {
    if (!tanggalString) return '-';
    try {
        const d = new Date(tanggalString);
        return new Intl.DateTimeFormat('id-ID', {
            day: 'numeric',
            month: 'short',
            year: 'numeric',
        }).format(d);
    } catch {
        return tanggalString;
    }
}

export default function PenerimaanIndex({
    daftarPengajuan = [],
    riwayatPenerimaan,
    daftarVendor = [],
    daftarKategori = [],
    daftarRuangan = [],
    daftarPengguna = [],
    statistik = {},
    isKasiAset = false,
    filters = {},
}) {
    const { flash } = usePage().props;

    // Filter pencarian tabel
    const [q, setQ] = useState(filters.q || '');
    const [filterHasil, setFilterHasil] = useState(filters.hasil_verifikasi || '');
    const [filterJenis, setFilterJenis] = useState(filters.jenis_penerimaan || '');
    const isFirstRender = useRef(true);

    // Mode tanpa vendor / input pihak pemberi manual
    const [tanpaVendor, setTanpaVendor] = useState(false);

    // Modal detail riwayat
    const [modalDetailBuka, setModalDetailBuka] = useState(false);
    const [detailPenerimaan, setDetailPenerimaan] = useState(null);

    // Alert peringatan formulir
    const [formPeringatan, setFormPeringatan] = useState(null);
    const [konfirmasiSimpanBuka, setKonfirmasiSimpanBuka] = useState(false);

    // State CRUD Vendor Pemasok
    const [vendorEdit, setVendorEdit] = useState(null);
    const [targetHapusVendor, setTargetHapusVendor] = useState(null);
    const [memprosesHapusVendor, setMemprosesHapusVendor] = useState(false);
    const kartuVendorRef = useRef(null);
    const buktiNotaInputRef = useRef(null);

    const formVendor = useForm({
        nama_vendor: '',
        kontak: '',
        alamat: '',
    });

    const mulaiEditVendor = (v) => {
        setVendorEdit(v);
        formVendor.clearErrors();
        formVendor.setData({
            nama_vendor: v.nama_vendor || '',
            kontak: v.kontak || '',
            alamat: v.alamat || '',
        });
        kartuVendorRef.current?.scrollIntoView({ behavior: 'smooth', block: 'center' });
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

    const konfirmasiHapusVendor = () => {
        if (!targetHapusVendor) return;
        setMemprosesHapusVendor(true);
        router.delete(route('referensi.vendor.destroy', targetHapusVendor.id_vendor), {
            preserveScroll: true,
            onFinish: () => {
                setMemprosesHapusVendor(false);
                setTargetHapusVendor(null);
            },
        });
    };

    const buatBarisHibahKosong = () => ({
        id_kategori: daftarKategori[0]?.id_kategori ? String(daftarKategori[0].id_kategori) : '',
        nama_barang: '',
        merek_tipe: '',
        harga_satuan: '',
        jumlah_diterima: 1,
        spesifikasi_diterima: '',
        hasil_verifikasi: 'sesuai',
        catatan_kekurangan: '',
    });

    // Form Inertia
    const form = useForm({
        jenis_penerimaan: 'pengadaan',
        metode_perolehan: '',
        id_pengajuan: '',
        id_vendor: '',
        pemberi_barang: '',
        tanggal_terima: new Date().toISOString().slice(0, 10),
        nomor_nota: '',
        bukti_nota: null,
        catatan: '',
        registrasi_aset: true,
        sesuai_penempatan_pengajuan: true,
        id_ruangan: '',
        id_pengguna_pj: '',
        items: [],
    });

    const gantiJenisPenerimaan = (jenisBaru) => {
        setFormPeringatan(null);
        form.clearErrors();
        if (jenisBaru === 'hibah') {
            setTanpaVendor(true);
            if (buktiNotaInputRef.current) {
                buktiNotaInputRef.current.value = '';
            }
            form.setData({
                ...form.data,
                jenis_penerimaan: 'hibah',
                metode_perolehan: form.data.metode_perolehan || 'Hibah Langsung',
                id_pengajuan: '',
                id_vendor: '',
                bukti_nota: null,
                items: [buatBarisHibahKosong()],
            });
        } else {
            setTanpaVendor(false);
            form.setData({
                ...form.data,
                jenis_penerimaan: 'pengadaan',
                metode_perolehan: form.data.metode_perolehan === 'Hibah Langsung' ? '' : form.data.metode_perolehan,
                pemberi_barang: '',
                items: [],
            });
        }
    };

    const tambahBarisHibah = () => {
        form.setData('items', [...form.data.items, buatBarisHibahKosong()]);
    };

    const hapusBarisHibah = (idx) => {
        if (form.data.items.length <= 1) return;
        form.setData(
            'items',
            form.data.items.filter((_, i) => i !== idx)
        );
    };

    // Debounced search tabel riwayat
    const terapkanFilter = (keyword, hasil, jenisPen) => {
        router.get(
            route('penerimaan.index'),
            {
                q: keyword || undefined,
                hasil_verifikasi: hasil || undefined,
                jenis_penerimaan: jenisPen || undefined,
            },
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            }
        );
    };

    useEffect(() => {
        if (isFirstRender.current) {
            isFirstRender.current = false;
            return;
        }

        const timer = setTimeout(() => {
            terapkanFilter(q, filterHasil, filterJenis);
        }, 350);

        return () => clearTimeout(timer);
    }, [q, filterHasil, filterJenis]);

    // Handler memilih pengajuan pengadaan
    const handlePilihPengajuan = (e) => {
        const id = e.target.value;
        const selected = daftarPengajuan.find((p) => String(p.id_pengajuan) === String(id));

        const vendorUnik = [];
        if (selected?.item_pengadaan) {
            selected.item_pengadaan.forEach((it) => {
                if (it.id_vendor && !vendorUnik.some((v) => String(v.id_vendor) === String(it.id_vendor))) {
                    vendorUnik.push({
                        id_vendor: it.id_vendor,
                        nama_vendor: it.vendor?.nama_vendor || `Vendor #${it.id_vendor}`,
                    });
                }
            });
        }

        const itemPertamaDenganVendorSisa = selected?.item_pengadaan?.find(
            (it) => (it.sisa_jumlah ?? it.jumlah) > 0 && it.id_vendor
        );
        const vendorDefaultId = itemPertamaDenganVendorSisa?.id_vendor
            ? String(itemPertamaDenganVendorSisa.id_vendor)
            : vendorUnik[0]?.id_vendor
              ? String(vendorUnik[0].id_vendor)
              : '';

        const isMultiVendor = vendorUnik.length > 1;

        const itemBaru = selected
            ? selected.item_pengadaan.map((item) => {
                  const sisa = item.sisa_jumlah ?? item.jumlah;
                  const cocokVendor = !isMultiVendor || !vendorDefaultId || String(item.id_vendor || '') === vendorDefaultId;
                  const aktif = sisa > 0 && cocokVendor;
                  return {
                      id_item_pengadaan: item.id_item_pengadaan,
                      id_vendor: item.id_vendor ? String(item.id_vendor) : '',
                      nama_barang: item.nama_barang,
                      kategori_nama: item.kategori?.nama_kategori || '-',
                      vendor_nama: item.vendor?.nama_vendor || null,
                      spesifikasi_diminta: item.spesifikasi || '-',
                      jumlah_diminta: item.jumlah,
                      sisa_jumlah: sisa,
                      dipilih_vendor_ini: aktif,
                      jumlah_diterima: aktif ? sisa : 0,
                      spesifikasi_diterima: item.spesifikasi || '',
                      hasil_verifikasi: 'sesuai',
                      kesesuaian_jumlah: 'sesuai',
                      kesesuaian_spesifikasi: 'sesuai',
                      kondisi_fisik: 'baik',
                      status_fungsi: 'berfungsi',
                      catatan_kekurangan: '',
                      foto_barang: null,
                      foto_preview: item.foto_url || null,
                      punya_foto_tersimpan: Boolean(item.foto_url),
                  };
              })
            : [];

        form.setData({
            ...form.data,
            id_pengajuan: id,
            id_vendor: vendorDefaultId,
            metode_perolehan: form.data.metode_perolehan || 'Pengadaan',
            catatan: '',
            sesuai_penempatan_pengajuan: true,
            id_ruangan: selected?.id_ruangan_default ? String(selected.id_ruangan_default) : '',
            id_pengguna_pj: selected?.id_pengguna_pj_default ? String(selected.id_pengguna_pj_default) : '',
            items: itemBaru,
        });
        setFormPeringatan(null);
    };

    // Handler ganti vendor pada pengajuan multi-vendor -> otomatis centang item milik vendor tersebut
    const handleGantiVendorPengadaan = (idVendorBaru) => {
        const punyaMappingVendor = form.data.items.some((it) => Boolean(it.id_vendor));
        if (form.data.jenis_penerimaan === 'pengadaan' && punyaMappingVendor && idVendorBaru) {
            const nextItems = form.data.items.map((it) => {
                const cocok = String(it.id_vendor || '') === String(idVendorBaru);
                const aktif = it.sisa_jumlah > 0 && cocok;
                return {
                    ...it,
                    dipilih_vendor_ini: aktif,
                    jumlah_diterima: aktif ? it.sisa_jumlah : 0,
                    hasil_verifikasi: 'sesuai',
                    catatan_kekurangan: '',
                };
            });
            form.setData({
                ...form.data,
                id_vendor: idVendorBaru,
                items: nextItems,
            });
            return;
        }
        form.setData('id_vendor', idVendorBaru);
    };

    // Handler ubah field per item
    const updateItem = (index, field, value) => {
        const nextItems = [...form.data.items];
        nextItems[index] = {
            ...nextItems[index],
            [field]: value,
        };

        if (field === 'dipilih_vendor_ini') {
            if (!value) {
                nextItems[index].jumlah_diterima = 0;
                nextItems[index].hasil_verifikasi = 'sesuai';
                nextItems[index].catatan_kekurangan = '';
            } else {
                const sisa = nextItems[index].sisa_jumlah ?? nextItems[index].jumlah_diminta;
                nextItems[index].jumlah_diterima = sisa > 0 ? sisa : 1;
            }
        }

        if (field === 'jumlah_diterima' && form.data.jenis_penerimaan === 'pengadaan') {
            const jml = parseInt(value, 10) || 0;
            nextItems[index].dipilih_vendor_ini = jml > 0;
        }

        form.setData('items', nextItems);
    };

    const handlePilihFotoItem = (index, e) => {
        const file = e.target.files?.[0];
        if (!file) return;
        const nextItems = [...form.data.items];
        if (nextItems[index].foto_preview && nextItems[index].foto_preview.startsWith('blob:')) {
            URL.revokeObjectURL(nextItems[index].foto_preview);
        }
        nextItems[index] = {
            ...nextItems[index],
            foto_barang: file,
            foto_preview: URL.createObjectURL(file),
        };
        form.setData('items', nextItems);
    };

    const hapusFotoItem = (index) => {
        const nextItems = [...form.data.items];
        if (nextItems[index].foto_preview && nextItems[index].foto_preview.startsWith('blob:')) {
            URL.revokeObjectURL(nextItems[index].foto_preview);
        }
        nextItems[index] = {
            ...nextItems[index],
            foto_barang: null,
            foto_preview: null,
            punya_foto_tersimpan: false,
        };
        form.setData('items', nextItems);
    };

    // Handler submit form verifikasi akhir (Kirim ke Kasi Aset)
    const handleSubmit = (e) => {
        e.preventDefault();
        setFormPeringatan(null);

        const isHibah = form.data.jenis_penerimaan === 'hibah';

        if (!form.data.metode_perolehan.trim()) {
            setFormPeringatan('Metode perolehan barang wajib diisi.');
            return;
        }

        if (!isHibah && !form.data.id_pengajuan) {
            setFormPeringatan('Silakan pilih pengajuan pengadaan yang akan diverifikasi.');
            return;
        }

        if (isHibah) {
            if (!form.data.pemberi_barang.trim()) {
                setFormPeringatan('Nama pihak pemberi barang / pemberi hibah wajib diisi.');
                return;
            }
            if (!form.data.nomor_nota.trim()) {
                setFormPeringatan('Nomor surat hibah / tanda terima barang wajib diisi.');
                return;
            }
            if (form.data.bukti_nota && form.data.bukti_nota.size > 5 * 1024 * 1024) {
                setFormPeringatan('Ukuran berkas bukti surat hibah / dokumen serah terima maksimal 5 MB.');
                return;
            }
        }

        if (form.data.items.length === 0) {
            setFormPeringatan('Minimal satu item barang wajib dicatat.');
            return;
        }

        if (isHibah) {
            for (let i = 0; i < form.data.items.length; i++) {
                const itm = form.data.items[i];
                if (!itm.id_kategori) {
                    setFormPeringatan(`Pilih kategori aset untuk barang hibah baris ke-${i + 1}.`);
                    return;
                }
                if (!itm.nama_barang.trim()) {
                    setFormPeringatan(`Nama barang hibah pada baris ke-${i + 1} wajib diisi.`);
                    return;
                }
                if ((parseInt(itm.jumlah_diterima, 10) || 0) < 1) {
                    setFormPeringatan(`Jumlah barang hibah pada baris ke-${i + 1} minimal 1 unit.`);
                    return;
                }
            }
        } else {
            const itemAktif = form.data.items.filter(
                (itm) => itm.dipilih_vendor_ini || (parseInt(itm.jumlah_diterima, 10) || 0) > 0 || itm.hasil_verifikasi !== 'sesuai'
            );

            if (itemAktif.length === 0) {
                setFormPeringatan('Centang minimal satu barang yang diperiksa.');
                return;
            }

            // Cek validasi catatan kekurangan & bukti foto barang wajib pada submit akhir
            for (let i = 0; i < itemAktif.length; i++) {
                const itm = itemAktif[i];
                const isKurang = itm.hasil_verifikasi === 'kurang';
                const isTidakSesuai = itm.hasil_verifikasi === 'tidak_sesuai';

                if ((isKurang || isTidakSesuai) && !itm.catatan_kekurangan.trim()) {
                    setFormPeringatan(
                        `Catatan kekurangan wajib diisi untuk barang "${itm.nama_barang}" karena hasil verifikasi berstatus ${itm.hasil_verifikasi}.`
                    );
                    return;
                }

                if (!itm.foto_barang && !itm.punya_foto_tersimpan) {
                    setFormPeringatan(
                        `Bukti foto barang wajib diunggah untuk "${itm.nama_barang}" sebelum mengirim ke Kasi Aset.`
                    );
                    return;
                }
            }
        }

        setKonfirmasiSimpanBuka(true);
    };

    const eksekusiSimpanVerifikasi = () => {
        form.post(route('penerimaan.store'), {
            preserveScroll: true,
            forceFormData: true,
            onSuccess: () => {
                setKonfirmasiSimpanBuka(false);
                form.reset();
                form.setData('items', []);
                if (buktiNotaInputRef.current) {
                    buktiNotaInputRef.current.value = '';
                }
                setFormPeringatan(null);
            },
            onError: (errs) => {
                setKonfirmasiSimpanBuka(false);
                const pesan = Object.values(errs);
                if (pesan.length > 0) {
                    setFormPeringatan(pesan[0]);
                }
            },
        });
    };

    const pengajuanTerpilih = daftarPengajuan.find(
        (p) => String(p.id_pengajuan) === String(form.data.id_pengajuan)
    );

    // Kolom tabel riwayat verifikasi
    const kolomRiwayat = [
        {
            kunci: 'nomor_nota',
            judul: 'Nomor Nota / Surat Jalan',
            className: 'font-semibold text-ink-900 whitespace-nowrap',
            render: (r) => (
                <div>
                    <span className="font-semibold text-ink-900">{r.nomor_nota}</span>
                    <p className="text-xs text-ink-500">{formatTanggal(r.tanggal_terima)}</p>
                    {r.dokumen_bukti && (
                        <a
                            href={r.dokumen_bukti.url}
                            target="_blank"
                            rel="noreferrer"
                            title={r.dokumen_bukti.nama_file}
                            className="mt-1 inline-flex items-center gap-1 rounded border border-brand-200 bg-brand-50 px-2 py-0.5 text-[11px] font-semibold text-brand-700 hover:bg-brand-100"
                        >
                            <span>📄</span>
                            <span>Bukti Nota</span>
                        </a>
                    )}
                </div>
            ),
        },
        {
            judul: 'Asal & Metode Perolehan',
            render: (r) => (
                <div className="max-w-xs space-y-0.5">
                    {r.jenis_penerimaan === 'hibah' ? (
                        <Badge nada="info">Hibah Langsung (Tanpa Pengajuan)</Badge>
                    ) : (
                        <>
                            <p className="font-medium text-ink-900">{r.pengajuan?.nomor_pengajuan || '-'}</p>
                            <p className="line-clamp-1 text-xs text-ink-600">{r.pengajuan?.perihal || '-'}</p>
                        </>
                    )}
                    <p className="text-[11px] font-semibold text-brand-700">
                        Metode: {r.metode_perolehan || '-'}
                    </p>
                </div>
            ),
        },
        {
            judul: 'Vendor / Pemberi Barang',
            render: (r) => (
                <div>
                    <p className="font-medium text-ink-900">
                        {r.vendor?.nama_vendor || r.pemberi_barang || '-'}
                    </p>
                    {r.vendor?.kontak ? (
                        <p className="text-xs text-ink-500">{r.vendor.kontak}</p>
                    ) : r.pemberi_barang ? (
                        <p className="text-[11px] text-ink-400">Tanpa Vendor (Manual)</p>
                    ) : null}
                </div>
            ),
        },
        {
            judul: 'Hasil Verifikasi Item',
            render: (r) => {
                const items = r.item_penerimaan || [];
                if (items.length === 0) return <span className="text-xs text-ink-400">-</span>;

                return (
                    <div className="flex flex-wrap gap-1">
                        {items.map((item, idx) => {
                            let nada = 'sukses';
                            let label = 'Sesuai';
                            if (item.hasil_verifikasi === 'kurang') {
                                nada = 'peringatan';
                                label = 'Kurang';
                            } else if (item.hasil_verifikasi === 'tidak_sesuai') {
                                nada = 'bahaya';
                                label = 'Tidak sesuai';
                            }
                            return (
                                <Badge key={idx} nada={nada}>
                                    {item.nama_barang || item.item_pengadaan?.nama_barang || 'Barang'}: {item.jumlah_diterima} ({label})
                                </Badge>
                            );
                        })}
                    </div>
                );
            },
        },
        {
            judul: 'Monitoring Kasi Aset',
            className: 'whitespace-nowrap',
            render: (r) => {
                const st = r.status_monitoring_kasi || 'menunggu';
                const nada = st === 'terverifikasi' ? 'sukses' : st === 'perlu_pengecekan' ? 'bahaya' : 'peringatan';
                const label = st === 'terverifikasi' ? 'Terverifikasi' : st === 'perlu_pengecekan' ? 'Perlu Cek' : 'Menunggu';
                return (
                    <div>
                        <Badge nada={nada}>{label}</Badge>
                        <p className="mt-0.5 text-[10px] text-ink-400">
                            Input: {r.verifikator?.nama_lengkap || 'Operator'}
                        </p>
                    </div>
                );
            },
        },
        {
            judul: 'Status BAST',
            className: 'whitespace-nowrap',
            render: (r) => {
                const adaBast = r.berita_acara && r.berita_acara.length > 0;
                return (
                    <a
                        href={
                            adaBast
                                ? route('bast.index', { q: r.berita_acara[0].nomor_bast })
                                : route('bast.index', {
                                      buat: r.jenis_penerimaan === 'hibah' ? 'hibah' : 'penerimaan',
                                      id_penerimaan: r.id_penerimaan,
                                  })
                        }
                        className="inline-block hover:opacity-80"
                        title={adaBast ? 'Lihat BAST di Arsip BAST' : 'Susun BAST untuk penerimaan ini'}
                    >
                        <Badge nada={adaBast ? 'sukses' : 'netral'}>
                            {adaBast ? r.berita_acara[0].nomor_bast || 'Sudah BAST' : '+ Buat BAST'}
                        </Badge>
                    </a>
                );
            },
        },
        {
            judul: 'Aksi',
            className: 'text-right whitespace-nowrap',
            render: (r) => (
                <SecondaryButton
                    onClick={() => {
                        setDetailPenerimaan(r);
                        setModalDetailBuka(true);
                    }}
                    className="!py-1 !px-3 text-xs"
                >
                    Detail
                </SecondaryButton>
            ),
        },
    ];

    return (
        <AuthenticatedLayout>
            <Head title="Verifikasi Penerimaan Aset — Operator" />

            <PageHeader
                breadcrumb={['FTI', 'Penerimaan aset']}
                judul="Verifikasi penerimaan aset"
                deskripsi="Pencatatan kedatangan fisik barang dari vendor serta verifikasi kesesuaian jumlah dan spesifikasi sebelum didaftarkan ke master aset."
            >
                {isKasiAset && (
                    <SecondaryButton
                        type="button"
                        onClick={() =>
                            kartuVendorRef.current?.scrollIntoView({ behavior: 'smooth', block: 'start' })
                        }
                    >
                        Kelola vendor pemasok
                    </SecondaryButton>
                )}
            </PageHeader>

            <div className="space-y-6">
                {/* Notifikasi Flash Sukses */}
                {flash?.status && (
                    <Alert nada="sukses" className="border border-brand-200">
                        {flash.status}
                    </Alert>
                )}

                {/* Ringkasan Statistik KPI */}
                <StatGrid>
                    <StatCard
                        label="Menunggu penerimaan"
                        nilai={String(statistik.menunggu_penerimaan ?? 0)}
                        keterangan="Pengadaan disetujui Pimpinan"
                        nada="peringatan"
                    />
                    <StatCard
                        label="Dalam proses / kurang"
                        nilai={String(statistik.dalam_proses ?? 0)}
                        keterangan="Penerimaan bertahap / catatan kurang"
                        nada="netral"
                    />
                    <StatCard
                        label="Total berita penerimaan"
                        nilai={String(statistik.total_penerimaan ?? 0)}
                        keterangan="Surat jalan & nota tercatat"
                        nada="sukses"
                    />
                    <StatCard
                        label="Unit aset teregistrasi"
                        nilai={String(statistik.total_aset_teregistrasi ?? 0)}
                        keterangan="Unit aktif di Master Aset"
                        nada="sukses"
                    />
                </StatGrid>

                {/* Kartu Form: Pencatatan & Verifikasi Barang Datang */}
                <Card
                    judul="Pencatatan & verifikasi barang datang"
                >
                    <IsiKartu>
                        <form onSubmit={handleSubmit} className="space-y-6">
                            {formPeringatan && (
                                <Alert nada="bahaya" className="border border-bahaya-200">
                                    {formPeringatan}
                                </Alert>
                            )}

                            {/* Pilihan Jenis Penerimaan: Pengadaan vs Hibah Langsung */}
                            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <button
                                    type="button"
                                    onClick={() => gantiJenisPenerimaan('pengadaan')}
                                    className={`rounded-lg border px-4 py-3 text-left transition ${
                                        form.data.jenis_penerimaan === 'pengadaan'
                                            ? 'border-brand-600 bg-brand-50/60 ring-1 ring-brand-600'
                                            : 'border-line bg-white hover:bg-surface'
                                    }`}
                                >
                                    <p className="text-sm font-bold text-ink-900">
                                        1. Penerimaan Pengadaan (Melalui Pengajuan)
                                    </p>
                                </button>

                                <button
                                    type="button"
                                    onClick={() => gantiJenisPenerimaan('hibah')}
                                    className={`rounded-lg border px-4 py-3 text-left transition ${
                                        form.data.jenis_penerimaan === 'hibah'
                                            ? 'border-brand-600 bg-brand-50/60 ring-1 ring-brand-600'
                                            : 'border-line bg-white hover:bg-surface'
                                    }`}
                                >
                                    <p className="text-sm font-bold text-ink-900">
                                        2. Penerimaan Langsung Barang Hibah (Tanpa Pengajuan)
                                    </p>
                                </button>
                            </div>

                            {/* Input Wajib Metode Perolehan Barang */}
                            <Field
                                label="Metode perolehan barang *"
                                htmlFor="metode_perolehan"
                                error={form.errors.metode_perolehan}
                            >
                                <TextInput
                                    id="metode_perolehan"
                                    type="text"
                                    placeholder="Contoh: E-Purchasing Katalog Elektronik / Hibah Ikatan Alumni FTI Unand"
                                    value={form.data.metode_perolehan}
                                    onChange={(e) => form.setData('metode_perolehan', e.target.value)}
                                    className="w-full"
                                    required
                                />
                            </Field>

                            {/* Pilihan Pengajuan (Hanya untuk mode Pengadaan) */}
                            {form.data.jenis_penerimaan === 'pengadaan' && (
                                <Field
                                    label="Pengajuan pengadaan disetujui"
                                    htmlFor="id_pengajuan"
                                    error={form.errors.id_pengajuan}
                                >
                                    <SelectInput
                                        id="id_pengajuan"
                                        value={form.data.id_pengajuan}
                                        onChange={handlePilihPengajuan}
                                        className="w-full"
                                    >
                                        <option value="">-- Pilih pengajuan pengadaan --</option>
                                        {daftarPengajuan.map((p) => (
                                            <option key={p.id_pengajuan} value={p.id_pengajuan}>
                                                {p.nomor_pengajuan} • {p.perihal} ({p.pemohon?.nama_lengkap || '-'} • Sisa {p.total_sisa} unit)
                                            </option>
                                        ))}
                                    </SelectInput>
                                </Field>
                            )}

                            {/* Ringkasan Pengajuan Terpilih */}
                            {pengajuanTerpilih && (
                                <div className="rounded-lg border border-line bg-surface p-4 text-sm">
                                    <div className="grid grid-cols-1 gap-2 sm:grid-cols-3">
                                        <div>
                                            <p className="text-xs text-ink-500">Nomor & Perihal</p>
                                            <p className="font-semibold text-ink-900">{pengajuanTerpilih.nomor_pengajuan}</p>
                                            <p className="text-xs text-ink-700">{pengajuanTerpilih.perihal}</p>
                                        </div>
                                        <div>
                                            <p className="text-xs text-ink-500">Pemohon / Unit Kerja</p>
                                            <p className="font-medium text-ink-900">{pengajuanTerpilih.pemohon?.nama_lengkap || '-'}</p>
                                            <p className="text-xs text-ink-600">{pengajuanTerpilih.pemohon?.unit?.nama_unit || 'FTI'}</p>
                                        </div>
                                        <div>
                                            <p className="text-xs text-ink-500">Status Saat Ini</p>
                                            <Badge nada={pengajuanTerpilih.status === 'disetujui_pimpinan' ? 'peringatan' : 'info'}>
                                                {pengajuanTerpilih.status === 'disetujui_pimpinan'
                                                    ? 'Didisposisikan ke Operator'
                                                    : pengajuanTerpilih.status === 'diproses'
                                                      ? 'Sedang Diproses'
                                                      : pengajuanTerpilih.status === 'diteruskan_kasi'
                                                        ? 'Diteruskan Kasi Aset'
                                                        : pengajuanTerpilih.status}
                                            </Badge>
                                        </div>
                                    </div>
                                </div>
                            )}

                            {/* Tabel Pemeriksaan Item Barang Hibah (Tanpa Pengajuan) */}
                            {form.data.jenis_penerimaan === 'hibah' && (
                                <div className="space-y-3 rounded-lg border border-brand-200 bg-brand-50/20 p-4">
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <h3 className="text-sm font-semibold text-ink-900">
                                            Daftar rincian barang hibah diterima
                                        </h3>
                                        <SecondaryButton type="button" onClick={tambahBarisHibah} className="!py-1.5 !px-3 text-xs">
                                            + Tambah Barang Hibah
                                        </SecondaryButton>
                                    </div>

                                    <div className="space-y-3">
                                        {form.data.items.map((item, idx) => (
                                            <div key={idx} className="rounded-lg border border-line bg-white p-3.5 space-y-3">
                                                <div className="flex items-center justify-between border-b border-line/60 pb-2">
                                                    <span className="text-xs font-bold uppercase text-brand-700">
                                                        Barang Hibah #{idx + 1}
                                                    </span>
                                                    {form.data.items.length > 1 && (
                                                        <button
                                                            type="button"
                                                            onClick={() => hapusBarisHibah(idx)}
                                                            className="text-xs font-semibold text-bahaya-600 hover:underline"
                                                        >
                                                            Hapus baris
                                                        </button>
                                                    )}
                                                </div>

                                                <div className="grid grid-cols-1 gap-3 sm:grid-cols-12">
                                                    <div className="sm:col-span-3">
                                                        <label className="block text-xs font-medium text-ink-700 mb-1">Kategori Aset *</label>
                                                        <SelectInput
                                                            value={item.id_kategori}
                                                            onChange={(e) => updateItem(idx, 'id_kategori', e.target.value)}
                                                            className="w-full text-xs"
                                                        >
                                                            <option value="">-- Pilih kategori --</option>
                                                            {daftarKategori.map((k) => (
                                                                <option key={k.id_kategori} value={k.id_kategori}>
                                                                    {k.kode_kategori} — {k.nama_kategori}
                                                                </option>
                                                            ))}
                                                        </SelectInput>
                                                    </div>

                                                    <div className="sm:col-span-4">
                                                        <label className="block text-xs font-medium text-ink-700 mb-1">Nama Barang Hibah *</label>
                                                        <TextInput
                                                            type="text"
                                                            placeholder="Contoh: Router Mikrotik / PC All-in-One"
                                                            value={item.nama_barang}
                                                            onChange={(e) => updateItem(idx, 'nama_barang', e.target.value)}
                                                            className="w-full text-xs"
                                                        />
                                                    </div>

                                                    <div className="sm:col-span-2">
                                                        <label className="block text-xs font-medium text-ink-700 mb-1">Merek / Tipe</label>
                                                        <TextInput
                                                            type="text"
                                                            placeholder="Opsional"
                                                            value={item.merek_tipe || ''}
                                                            onChange={(e) => updateItem(idx, 'merek_tipe', e.target.value)}
                                                            className="w-full text-xs"
                                                        />
                                                    </div>

                                                    <div className="sm:col-span-1">
                                                        <label className="block text-xs font-medium text-ink-700 mb-1">Jumlah *</label>
                                                        <TextInput
                                                            type="number"
                                                            min="1"
                                                            value={item.jumlah_diterima}
                                                            onChange={(e) => updateItem(idx, 'jumlah_diterima', e.target.value)}
                                                            className="w-full text-center text-xs font-semibold"
                                                        />
                                                    </div>

                                                    <div className="sm:col-span-2">
                                                        <label className="block text-xs font-medium text-ink-700 mb-1">Nilai Satuan (Rp)</label>
                                                        <TextInput
                                                            type="text"
                                                            inputMode="numeric"
                                                            placeholder="Contoh: 5000000"
                                                            value={item.harga_satuan ?? ''}
                                                            onChange={(e) =>
                                                                updateItem(idx, 'harga_satuan', e.target.value.replace(/[^0-9]/g, ''))
                                                            }
                                                            className="w-full text-xs"
                                                        />
                                                    </div>
                                                </div>

                                                <div>
                                                    <label className="block text-xs font-medium text-ink-700 mb-1">Spesifikasi Fisik & Kondisi Barang Hibah</label>
                                                    <TextInput
                                                        type="text"
                                                        placeholder="Contoh: Core i7, RAM 16GB, SSD 512GB, kondisi baru dalam dus..."
                                                        value={item.spesifikasi_diterima}
                                                        onChange={(e) => updateItem(idx, 'spesifikasi_diterima', e.target.value)}
                                                        className="w-full text-xs"
                                                    />
                                                </div>
                                            </div>
                                        ))}
                                    </div>
                                </div>
                            )}

                            {/* Tabel Pemeriksaan Item Barang Pengadaan */}
                            {form.data.jenis_penerimaan === 'pengadaan' && form.data.items.length > 0 && (
                                <div className="space-y-3">
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <h3 className="text-sm font-semibold text-ink-900">
                                            Daftar barang & verifikasi fisik (mendukung Multi-Vendor)
                                        </h3>
                                        <span className="text-xs text-ink-500">
                                            {form.data.items.filter((i) => i.dipilih_vendor_ini).length} dari {form.data.items.length} item dicatat pada nota vendor ini
                                        </span>
                                    </div>

                                    <Alert nada="info">
                                        <strong>Penerimaan Multi-Vendor / Bertahap:</strong> Jika satu pengajuan ditangani oleh lebih dari 1 vendor, centang hanya barang (dan ubah jumlahnya bila sebagian) yang dikirim oleh vendor pada nota ini. Sisa barang yang belum diterima tetap terbuka untuk dicatat bersama vendor berikutnya.
                                    </Alert>

                                    <div className="overflow-x-auto rounded-lg border border-line">
                                        <table className="min-w-full text-sm">
                                            <thead className="bg-surface text-left text-xs font-semibold text-ink-600">
                                                <tr>
                                                    <th className="px-3 py-3 w-10 text-center">Pilih</th>
                                                    <th className="px-4 py-3">Barang & Kategori</th>
                                                    <th className="px-4 py-3 text-center">Disetujui</th>
                                                    <th className="px-4 py-3 text-center">Sisa</th>
                                                    <th className="px-4 py-3 w-32">Jml Diterima</th>
                                                    <th className="px-4 py-3 w-40">Hasil Verifikasi</th>
                                                    <th className="px-4 py-3">Spesifikasi Fisik & Catatan</th>
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y divide-line">
                                                {form.data.items.map((item, idx) => {
                                                    const aktif = Boolean(item.dipilih_vendor_ini);
                                                    const isKurang = item.hasil_verifikasi === 'kurang';
                                                    const isTidakSesuai = item.hasil_verifikasi === 'tidak_sesuai';
                                                    const butuhCatatan = aktif && (isKurang || isTidakSesuai);

                                                    return (
                                                        <tr
                                                            key={item.id_item_pengadaan}
                                                            className={`align-top transition ${
                                                                aktif ? 'hover:bg-surface/50' : 'bg-surface/60 opacity-60'
                                                            }`}
                                                        >
                                                            <td className="px-3 py-3 text-center">
                                                                <input
                                                                    type="checkbox"
                                                                    checked={aktif}
                                                                    disabled={item.sisa_jumlah <= 0}
                                                                    onChange={(e) => updateItem(idx, 'dipilih_vendor_ini', e.target.checked)}
                                                                    title={item.sisa_jumlah <= 0 ? 'Sudah diterima lengkap' : 'Centang jika barang ini dikirim oleh vendor pada nota ini'}
                                                                    className="mt-1 rounded border-line text-brand-600 focus:ring-brand-600 disabled:opacity-40"
                                                                />
                                                            </td>
                                                            <td className="px-4 py-3">
                                                                <p className="font-semibold text-ink-900">{item.nama_barang}</p>
                                                                <p className="text-xs text-ink-500">{item.kategori_nama}</p>
                                                                {item.vendor_nama && (
                                                                    <Badge nada="info" className="mt-1">
                                                                        Vendor: {item.vendor_nama}
                                                                    </Badge>
                                                                )}
                                                                <p className="mt-1 text-xs text-ink-600 italic">
                                                                    Minta: {item.spesifikasi_diminta}
                                                                </p>
                                                                {item.sisa_jumlah <= 0 && (
                                                                    <Badge nada="sukses" className="mt-1">
                                                                        Sudah terpenuhi
                                                                    </Badge>
                                                                )}
                                                            </td>
                                                            <td className="px-4 py-3 text-center font-medium text-ink-800">
                                                                {item.jumlah_diminta}
                                                            </td>
                                                            <td className="px-4 py-3 text-center font-medium text-brand-700">
                                                                {item.sisa_jumlah}
                                                            </td>
                                                            <td className="px-4 py-3">
                                                                <TextInput
                                                                    type="number"
                                                                    min="0"
                                                                    max={item.sisa_jumlah > 0 ? item.sisa_jumlah : undefined}
                                                                    disabled={item.sisa_jumlah <= 0}
                                                                    value={item.jumlah_diterima}
                                                                    onChange={(e) => updateItem(idx, 'jumlah_diterima', e.target.value)}
                                                                    className="w-full text-center text-sm font-semibold"
                                                                />
                                                            </td>
                                                            <td className="px-4 py-3">
                                                                <SelectInput
                                                                    disabled={!aktif}
                                                                    value={item.hasil_verifikasi}
                                                                    onChange={(e) => updateItem(idx, 'hasil_verifikasi', e.target.value)}
                                                                    className={`w-full text-xs font-medium ${
                                                                        item.hasil_verifikasi === 'sesuai'
                                                                            ? 'text-brand-700 border-brand-300'
                                                                            : item.hasil_verifikasi === 'kurang'
                                                                            ? 'text-warn-700 border-warn-300'
                                                                            : 'text-bahaya-600 border-bahaya-300'
                                                                    }`}
                                                                >
                                                                    <option value="sesuai">Sesuai</option>
                                                                    <option value="kurang">Kurang</option>
                                                                    <option value="tidak_sesuai">Tidak sesuai</option>
                                                                </SelectInput>
                                                            </td>
                                                            <td className="px-4 py-3 space-y-2">
                                                                {/* 4 Indikator Pemeriksaan Fisik */}
                                                                <div className="grid grid-cols-2 gap-1.5">
                                                                    <div>
                                                                        <label className="block text-[10px] font-medium text-ink-500">Kesesuaian Jumlah</label>
                                                                        <SelectInput
                                                                            disabled={!aktif}
                                                                            value={item.kesesuaian_jumlah || 'sesuai'}
                                                                            onChange={(e) => updateItem(idx, 'kesesuaian_jumlah', e.target.value)}
                                                                            className="w-full !py-1 text-[11px]"
                                                                        >
                                                                            <option value="sesuai">Sesuai</option>
                                                                            <option value="kurang">Kurang</option>
                                                                            <option value="lebih">Lebih</option>
                                                                            <option value="tidak_sesuai">Tidak sesuai</option>
                                                                        </SelectInput>
                                                                    </div>
                                                                    <div>
                                                                        <label className="block text-[10px] font-medium text-ink-500">Kesesuaian Spesifikasi</label>
                                                                        <SelectInput
                                                                            disabled={!aktif}
                                                                            value={item.kesesuaian_spesifikasi || 'sesuai'}
                                                                            onChange={(e) => updateItem(idx, 'kesesuaian_spesifikasi', e.target.value)}
                                                                            className="w-full !py-1 text-[11px]"
                                                                        >
                                                                            <option value="sesuai">Sesuai</option>
                                                                            <option value="tidak_sesuai">Tidak sesuai</option>
                                                                        </SelectInput>
                                                                    </div>
                                                                    <div>
                                                                        <label className="block text-[10px] font-medium text-ink-500">Kondisi Fisik</label>
                                                                        <SelectInput
                                                                            disabled={!aktif}
                                                                            value={item.kondisi_fisik || 'baik'}
                                                                            onChange={(e) => updateItem(idx, 'kondisi_fisik', e.target.value)}
                                                                            className="w-full !py-1 text-[11px]"
                                                                        >
                                                                            <option value="baik">Baik</option>
                                                                            <option value="kurang_baik">Kurang baik</option>
                                                                            <option value="rusak">Rusak</option>
                                                                        </SelectInput>
                                                                    </div>
                                                                    <div>
                                                                        <label className="block text-[10px] font-medium text-ink-500">Status Fungsi</label>
                                                                        <SelectInput
                                                                            disabled={!aktif}
                                                                            value={item.status_fungsi || 'berfungsi'}
                                                                            onChange={(e) => updateItem(idx, 'status_fungsi', e.target.value)}
                                                                            className="w-full !py-1 text-[11px]"
                                                                        >
                                                                            <option value="berfungsi">Berfungsi</option>
                                                                            <option value="tidak_berfungsi">Tidak berfungsi</option>
                                                                        </SelectInput>
                                                                    </div>
                                                                </div>

                                                                <TextInput
                                                                    type="text"
                                                                    disabled={!aktif}
                                                                    placeholder={aktif ? 'Spesifikasi fisik barang...' : 'Tidak dikirim pada nota ini'}
                                                                    value={item.spesifikasi_diterima}
                                                                    onChange={(e) => updateItem(idx, 'spesifikasi_diterima', e.target.value)}
                                                                    className="w-full text-xs"
                                                                />
                                                                <div className="relative">
                                                                    <TextInput
                                                                        type="text"
                                                                        disabled={!aktif}
                                                                        placeholder={
                                                                            butuhCatatan
                                                                                ? 'Catatan kekurangan/alasan wajib diisi...'
                                                                                : 'Catatan tambahan (opsional)...'
                                                                        }
                                                                        value={item.catatan_kekurangan}
                                                                        onChange={(e) => updateItem(idx, 'catatan_kekurangan', e.target.value)}
                                                                        className={`w-full text-xs ${
                                                                            butuhCatatan && !item.catatan_kekurangan.trim()
                                                                                ? 'border-bahaya-500 bg-bahaya-50/30'
                                                                                : ''
                                                                        }`}
                                                                    />
                                                                    {butuhCatatan && !item.catatan_kekurangan.trim() && (
                                                                        <span className="text-[11px] text-bahaya-600 font-medium">
                                                                            * Wajib diisi karena status {item.hasil_verifikasi}
                                                                        </span>
                                                                    )}
                                                                </div>

                                                                {/* Unggah Bukti Foto Barang per Item */}
                                                                <div className="rounded-md border border-line bg-white p-2">
                                                                    <p className="text-[10px] font-semibold uppercase tracking-wider text-ink-600 mb-1.5">
                                                                        Bukti Foto Barang *
                                                                    </p>
                                                                    <div className="flex items-center gap-2.5">
                                                                        {item.foto_preview && (
                                                                            <div className="relative inline-block shrink-0">
                                                                                <img
                                                                                    src={item.foto_preview}
                                                                                    alt={`Foto ${item.nama_barang}`}
                                                                                    className="h-14 w-14 rounded border border-line object-cover"
                                                                                />
                                                                                <button
                                                                                    type="button"
                                                                                    disabled={!aktif}
                                                                                    onClick={() => hapusFotoItem(idx)}
                                                                                    className="absolute -right-1.5 -top-1.5 flex h-4 w-4 items-center justify-center rounded-full bg-bahaya-600 text-[10px] font-bold text-white"
                                                                                    title="Hapus foto"
                                                                                >
                                                                                    ×
                                                                                </button>
                                                                            </div>
                                                                        )}
                                                                        <div className="min-w-0 flex-1">
                                                                            <input
                                                                                type="file"
                                                                                accept=".jpg,.jpeg,.png"
                                                                                disabled={!aktif}
                                                                                id={`operator-foto-item-${idx}`}
                                                                                onChange={(e) => handlePilihFotoItem(idx, e)}
                                                                                className="hidden"
                                                                            />
                                                                            <label
                                                                                htmlFor={`operator-foto-item-${idx}`}
                                                                                className={`inline-flex items-center rounded border border-line bg-surface px-2.5 py-1 text-[11px] font-semibold text-brand-700 ${
                                                                                    aktif ? 'cursor-pointer hover:bg-brand-50' : 'opacity-50 cursor-not-allowed'
                                                                                }`}
                                                                            >
                                                                                {item.foto_preview ? 'Ganti foto' : '+ Unggah foto barang'}
                                                                            </label>
                                                                            <p className="mt-0.5 truncate text-[10px] text-ink-500">
                                                                                {item.foto_barang
                                                                                    ? item.foto_barang.name
                                                                                    : item.punya_foto_tersimpan
                                                                                      ? 'Foto tersimpan.'
                                                                                      : 'Wajib JPG/PNG maks. 5 MB'}
                                                                            </p>
                                                                        </div>
                                                                    </div>
                                                                </div>
                                                            </td>
                                                        </tr>
                                                    );
                                                })}
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            )}

                            {/* Sumber Penyerah Barang & Dokumen Serah Terima (Khusus Tab 2: Penerimaan Langsung Barang Hibah) */}
                            {form.data.jenis_penerimaan === 'hibah' && (
                                <div className="space-y-3">
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <span className="text-xs font-semibold uppercase tracking-wider text-ink-500">
                                            Sumber Penyerah Barang &amp; Dokumen Serah Terima
                                        </span>
                                    </div>

                                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                                        <Field
                                            label="Pihak pemberi hibah"
                                            htmlFor="pemberi_barang"
                                            error={form.errors.pemberi_barang}
                                        >
                                            <TextInput
                                                id="pemberi_barang"
                                                type="text"
                                                placeholder="Contoh: Ikatan Alumni FTI Unand / Kementerian Komdigi"
                                                value={form.data.pemberi_barang}
                                                onChange={(e) => form.setData('pemberi_barang', e.target.value)}
                                                className="w-full"
                                            />
                                        </Field>

                                        <Field
                                            label="Nomor surat hibah / tanda terima"
                                            htmlFor="nomor_nota"
                                            error={form.errors.nomor_nota}
                                        >
                                            <TextInput
                                                id="nomor_nota"
                                                type="text"
                                                placeholder="Contoh: HBH-FTI-2026-001"
                                                value={form.data.nomor_nota}
                                                onChange={(e) => form.setData('nomor_nota', e.target.value)}
                                                className="w-full"
                                            />
                                        </Field>

                                        <Field
                                            label="Tanggal terima"
                                            htmlFor="tanggal_terima"
                                            error={form.errors.tanggal_terima}
                                        >
                                            <TextInput
                                                id="tanggal_terima"
                                                type="date"
                                                value={form.data.tanggal_terima}
                                                onChange={(e) => form.setData('tanggal_terima', e.target.value)}
                                                className="w-full"
                                            />
                                        </Field>
                                    </div>

                                    <Field
                                        label="Bukti Surat Hibah / Dokumen Serah Terima (opsional)"
                                        htmlFor="bukti_nota"
                                        petunjuk="PDF, JPG, atau PNG (maks. 5 MB)"
                                        error={form.errors.bukti_nota}
                                    >
                                        <div className="flex flex-col gap-2 sm:flex-row sm:items-center">
                                            <input
                                                ref={buktiNotaInputRef}
                                                id="bukti_nota"
                                                type="file"
                                                accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png"
                                                onChange={(e) => {
                                                    const berkas = e.target.files?.[0] || null;
                                                    form.setData('bukti_nota', berkas);
                                                }}
                                                className="block w-full text-xs text-ink-700 file:mr-3 file:rounded-md file:border file:border-line file:bg-surface file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-ink-800 hover:file:bg-surface-elevated"
                                            />
                                            {form.data.bukti_nota && (
                                                <button
                                                    type="button"
                                                    onClick={() => {
                                                        form.setData('bukti_nota', null);
                                                        if (buktiNotaInputRef.current) {
                                                            buktiNotaInputRef.current.value = '';
                                                        }
                                                    }}
                                                    className="shrink-0 text-xs font-semibold text-bahaya-600 hover:underline"
                                                >
                                                    Hapus berkas
                                                </button>
                                            )}
                                        </div>
                                        {form.data.bukti_nota && (
                                            <p className="mt-1 text-xs text-brand-700">
                                                Berkas terpilih: <span className="font-semibold">{form.data.bukti_nota.name}</span> (
                                                {(form.data.bukti_nota.size / 1024 / 1024).toFixed(2)} MB)
                                            </p>
                                        )}
                                    </Field>
                                </div>
                            )}

                            {/* Catatan Umum */}
                            <Field
                                label="Catatan umum penerimaan (opsional)"
                                htmlFor="catatan"
                                error={form.errors.catatan}
                            >
                                <textarea
                                    id="catatan"
                                    rows={2}
                                    placeholder="Keterangan tambahan proses serah terima atau kondisi pengemasan..."
                                    value={form.data.catatan}
                                    onChange={(e) => form.setData('catatan', e.target.value)}
                                    className="w-full rounded-lg border-line text-sm text-ink-900 focus:border-brand-600 focus:ring-brand-600"
                                />
                            </Field>

                            {/* Opsi Registrasi Master Aset & Penempatan Awal */}
                            <div className="rounded-lg border border-line bg-surface/60 p-4 space-y-4">
                                <label className="flex items-center gap-2 cursor-pointer">
                                    <input
                                        type="checkbox"
                                        checked={form.data.registrasi_aset}
                                        onChange={(e) => form.setData('registrasi_aset', e.target.checked)}
                                        className="rounded border-line text-brand-600 focus:ring-brand-600"
                                    />
                                    <span className="text-sm font-semibold text-ink-900">
                                        Daftarkan unit yang sesuai secara otomatis ke Master Aset (Kode: FTI-YYYY-XXXX)
                                    </span>
                                </label>

                                {form.data.registrasi_aset && (
                                    <div className="space-y-3 pt-2 border-t border-line/70">
                                        {form.data.jenis_penerimaan === 'pengadaan' && (
                                            <label className="flex items-center gap-2 cursor-pointer">
                                                <input
                                                    type="checkbox"
                                                    checked={form.data.sesuai_penempatan_pengajuan}
                                                    onChange={(e) => {
                                                        const aktif = e.target.checked;
                                                        if (aktif && pengajuanTerpilih) {
                                                            form.setData({
                                                                ...form.data,
                                                                sesuai_penempatan_pengajuan: true,
                                                                id_ruangan: pengajuanTerpilih.id_ruangan_default
                                                                    ? String(pengajuanTerpilih.id_ruangan_default)
                                                                    : '',
                                                                id_pengguna_pj: pengajuanTerpilih.id_pengguna_pj_default
                                                                    ? String(pengajuanTerpilih.id_pengguna_pj_default)
                                                                    : '',
                                                            });
                                                        } else {
                                                            form.setData('sesuai_penempatan_pengajuan', aktif);
                                                        }
                                                    }}
                                                    className="rounded border-line text-brand-600 focus:ring-brand-600"
                                                />
                                                <span className="text-xs font-medium text-ink-800">
                                                    Sesuaikan ruangan & penanggung jawab dengan data pengajuan
                                                </span>
                                            </label>
                                        )}
                                        {pengajuanTerpilih && form.data.sesuai_penempatan_pengajuan ? (
                                            <div className="rounded-lg border border-brand-200 bg-brand-50/70 px-3.5 py-2.5 text-xs text-brand-900">
                                                <strong>Rencana Penempatan (Aktif Setelah BAST):</strong> Mengikuti data pengajuan — Ruangan (
                                                <span className="font-semibold">
                                                    {pengajuanTerpilih.lokasi_default_label || 'Sesuai Unit Pengusul'}
                                                </span>
                                                ) dan Penanggung Jawab (
                                                <span className="font-semibold">
                                                    {pengajuanTerpilih.nama_pj_default || pengajuanTerpilih.pemohon?.nama_lengkap}
                                                </span>
                                                ). Akan otomatis ditetapkan ke Master Aset setelah BAST dibuat.
                                            </div>
                                        ) : (
                                            <div className="rounded-lg border border-amber-200 bg-amber-50/70 px-3.5 py-2.5 text-xs text-amber-900">
                                                <strong>Menunggu BAST:</strong> Rencana ruangan dan penanggung jawab yang Anda pilih akan disimpan terlebih dahulu dan otomatis diterapkan ke Master Aset setelah BAST dibuat.
                                            </div>
                                        )}
                                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                        <Field
                                            label="Ruangan penempatan awal (opsional)"
                                            htmlFor="id_ruangan"
                                            error={form.errors.id_ruangan}
                                        >
                                            <SelectInput
                                                id="id_ruangan"
                                                disabled={
                                                    form.data.jenis_penerimaan === 'pengadaan' &&
                                                    form.data.sesuai_penempatan_pengajuan
                                                }
                                                value={form.data.id_ruangan}
                                                onChange={(e) => form.setData('id_ruangan', e.target.value)}
                                                className="w-full"
                                            >
                                                <option value="">-- Tanpa penempatan awal (Gudang/Penyimpanan) --</option>
                                                {daftarRuangan.map((r) => (
                                                    <option key={r.id_ruangan} value={r.id_ruangan}>
                                                        {r.nomor_ruangan ? `${r.nomor_ruangan} - ` : ''}{r.nama_ruangan}
                                                    </option>
                                                ))}
                                            </SelectInput>
                                        </Field>

                                        <Field
                                            label="Penanggung jawab awal"
                                            htmlFor="id_pengguna_pj"
                                            error={form.errors.id_pengguna_pj}
                                        >
                                            <SelectInput
                                                id="id_pengguna_pj"
                                                disabled={
                                                    form.data.jenis_penerimaan === 'pengadaan' &&
                                                    form.data.sesuai_penempatan_pengajuan
                                                }
                                                value={form.data.id_pengguna_pj}
                                                onChange={(e) => form.setData('id_pengguna_pj', e.target.value)}
                                                className="w-full"
                                            >
                                                <option value="">-- Pilih penanggung jawab --</option>
                                                {daftarPengguna.map((u) => (
                                                    <option key={u.id_pengguna} value={u.id_pengguna}>
                                                        {u.nama_lengkap} {u.nip ? `(${u.nip})` : ''}
                                                    </option>
                                                ))}
                                            </SelectInput>
                                        </Field>
                                        </div>
                                    </div>
                                )}
                            </div>

                            {/* Tombol Aksi: Kirim ke Kasi Aset */}
                            <div className="flex justify-end pt-2">
                                <PrimaryButton type="submit" disabled={form.processing}>
                                    {form.processing ? 'Mengirim...' : 'Kirim ke Kasi Aset'}
                                </PrimaryButton>
                            </div>
                        </form>
                    </IsiKartu>
                </Card>

                {/* Kartu Tabel: Riwayat Verifikasi Penerimaan */}
                <Card
                    judul="Riwayat verifikasi penerimaan"
                >
                    <IsiKartu className="space-y-4">
                        {/* Filter Toolbar */}
                        <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <div className="w-full sm:max-w-xs">
                                <SearchInput
                                    value={q}
                                    onChange={(e) => setQ(e.target.value)}
                                    placeholder="Cari nota, pengajuan, vendor..."
                                />
                            </div>

                            <div className="flex items-center gap-2">
                                <span className="text-xs text-ink-600 whitespace-nowrap">Filter hasil:</span>
                                <SelectInput
                                    value={filterHasil}
                                    onChange={(e) => setFilterHasil(e.target.value)}
                                    className="!py-1.5 text-xs"
                                >
                                    <option value="">Semua hasil</option>
                                    <option value="sesuai">Sesuai</option>
                                    <option value="kurang">Kurang</option>
                                    <option value="tidak_sesuai">Tidak sesuai</option>
                                </SelectInput>
                            </div>
                        </div>

                        {/* Tabel Data Riwayat */}
                        <DataTable
                            kolom={kolomRiwayat}
                            baris={riwayatPenerimaan?.data || []}
                            kunciBaris="id_penerimaan"
                            kosong={
                                <EmptyState
                                    judul="Data tidak ditemukan"
                                    deskripsi="Belum ada riwayat verifikasi penerimaan atau tidak ada data yang cocok dengan kriteria pencarian."
                                />
                            }
                        />

                        {/* Pagination */}
                        {riwayatPenerimaan && (
                            <Pagination
                                links={riwayatPenerimaan.links}
                                from={riwayatPenerimaan.from}
                                to={riwayatPenerimaan.to}
                                total={riwayatPenerimaan.total}
                            />
                        )}
                    </IsiKartu>
                </Card>

                {/* Bagian CRUD Referensi Vendor Pemasok (Khusus Kasi Aset — Operator tidak memiliki akses CRUD vendor) */}
                {isKasiAset && (
                <div ref={kartuVendorRef}>
                    <Card
                        judul="Referensi vendor & pemasok pengadaan"
                    >
                        <IsiKartu className="border-b border-line">
                            <form onSubmit={simpanVendor} className="grid grid-cols-1 items-start gap-3 md:grid-cols-12">
                                <Field
                                    label={
                                        vendorEdit
                                            ? `Ubah vendor: ${vendorEdit.nama_vendor}`
                                            : 'Nama vendor / perusahaan'
                                    }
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
                                        required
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
                                        required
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
                            kolom={[
                                {
                                    judul: 'Nama vendor / pemasok',
                                    render: (v) => (
                                        <span className="font-semibold text-ink-900">{v.nama_vendor}</span>
                                    ),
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
                                        const jml = v.penerimaan_aset_count ?? 0;
                                        return (
                                            <Badge nada={jml > 0 ? 'info' : 'netral'}>
                                                {jml} penerimaan
                                            </Badge>
                                        );
                                    },
                                },
                                {
                                    judul: 'Aksi',
                                    className: 'text-right',
                                    render: (v) => {
                                        const dipakai =
                                            (v.penerimaan_aset_count ?? 0) +
                                                (v.perbaikan_count ?? 0) +
                                                (v.pemeliharaan_count ?? 0) >
                                            0;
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
                                                        onClick={() => setTargetHapusVendor(v)}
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
                            baris={daftarVendor}
                            kunciBaris="id_vendor"
                            kosong={
                                <EmptyState
                                    judul="Belum ada data vendor"
                                    deskripsi="Tambahkan vendor pemasok melalui formulir di atas."
                                />
                            }
                        />
                    </Card>
                </div>
                )}
            </div>

            {isKasiAset && (
            <ConfirmDialog
                show={targetHapusVendor !== null}
                judul="Hapus vendor pemasok ini?"
                pesan={`Vendor "${targetHapusVendor?.nama_vendor}" akan dihapus secara permanen dari daftar pemasok sistem.`}
                labelKonfirmasi="Ya, Hapus Vendor"
                nada="bahaya"
                memproses={memprosesHapusVendor}
                onKonfirmasi={konfirmasiHapusVendor}
                onTutup={() => setTargetHapusVendor(null)}
            />
            )}

            {/* Modal Detail Verifikasi Penerimaan */}
            <Modal
                show={modalDetailBuka}
                onClose={() => setModalDetailBuka(false)}
                maxWidth="2xl"
            >
                <div className="p-6 space-y-6">
                    <header className="border-b border-line pb-4">
                        <h3 className="text-lg font-bold text-ink-900">
                            Rincian verifikasi penerimaan aset
                        </h3>
                        <p className="mt-1 text-xs text-ink-600">
                            Nomor nota: <span className="font-semibold">{detailPenerimaan?.nomor_nota}</span> • Tanggal: {formatTanggal(detailPenerimaan?.tanggal_terima)}
                        </p>
                    </header>

                    {detailPenerimaan && (
                        <div className="space-y-6">
                            {/* Info Ringkas */}
                            <InfoList
                                item={[
                                    {
                                        label: 'Jenis & asal penerimaan',
                                        nilai:
                                            detailPenerimaan.jenis_penerimaan === 'hibah'
                                                ? 'Penerimaan Langsung Barang Hibah (Tanpa Pengajuan)'
                                                : `${detailPenerimaan.pengajuan?.nomor_pengajuan || '-'} — ${detailPenerimaan.pengajuan?.perihal || '-'}`,
                                    },
                                    {
                                        label: 'Metode perolehan',
                                        nilai: detailPenerimaan.metode_perolehan || '-',
                                    },
                                    {
                                        label: 'Vendor / Pemberi barang',
                                        nilai: detailPenerimaan.vendor
                                            ? `${detailPenerimaan.vendor.nama_vendor} ${detailPenerimaan.vendor.kontak ? `(${detailPenerimaan.vendor.kontak})` : ''}`
                                            : detailPenerimaan.pemberi_barang || '-',
                                    },
                                    {
                                        label: 'Diinput oleh',
                                        nilai: detailPenerimaan.verifikator?.nama_lengkap || 'Operator',
                                    },
                                    {
                                        label: 'Monitoring Kasi Aset',
                                        nilai: `${detailPenerimaan.status_monitoring_kasi || 'menunggu'}${detailPenerimaan.catatan_monitoring_kasi ? ` — ${detailPenerimaan.catatan_monitoring_kasi}` : ''}`,
                                    },
                                    {
                                        label: 'Catatan umum',
                                        nilai: detailPenerimaan.catatan || 'Tidak ada catatan umum.',
                                    },
                                ]}
                            />

                            {detailPenerimaan.dokumen_bukti && (
                                <div className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-brand-200 bg-brand-50/50 px-4 py-3 text-xs">
                                    <div>
                                        <p className="font-semibold text-ink-900">Bukti Nota / Surat Jalan</p>
                                        <p className="text-ink-600">{detailPenerimaan.dokumen_bukti.nama_file}</p>
                                    </div>
                                    <a
                                        href={detailPenerimaan.dokumen_bukti.url}
                                        target="_blank"
                                        rel="noreferrer"
                                        className="inline-flex items-center gap-1.5 rounded-md border border-brand-300 bg-white px-3 py-1.5 font-semibold text-brand-700 hover:bg-brand-50"
                                    >
                                        <span>📄</span>
                                        <span>Lihat / Unduh Bukti Nota</span>
                                    </a>
                                </div>
                            )}

                            {/* Daftar Item yang Diverifikasi */}
                            <div className="space-y-2">
                                <h4 className="text-xs font-semibold uppercase tracking-wider text-ink-500">
                                    Item barang diterima & hasil verifikasi
                                </h4>

                                <div className="space-y-3">
                                    {(detailPenerimaan.item_penerimaan || []).map((it, idx) => {
                                        let nada = 'sukses';
                                        let labelHasil = 'Sesuai';
                                        if (it.hasil_verifikasi === 'kurang') {
                                            nada = 'peringatan';
                                            labelHasil = 'Kurang';
                                        } else if (it.hasil_verifikasi === 'tidak_sesuai') {
                                            nada = 'bahaya';
                                            labelHasil = 'Tidak sesuai';
                                        }

                                        return (
                                            <div
                                                key={idx}
                                                className="rounded-lg border border-line bg-surface/50 p-3 text-sm space-y-2"
                                            >
                                                <div className="flex items-center justify-between">
                                                    <div>
                                                        <span className="font-semibold text-ink-900">
                                                            {it.nama_barang || it.item_pengadaan?.nama_barang || 'Barang'}
                                                        </span>
                                                        <span className="ml-2 text-xs text-ink-500">
                                                            ({it.kategori?.nama_kategori || it.item_pengadaan?.kategori?.nama_kategori || 'Kategori'})
                                                        </span>
                                                    </div>
                                                    <Badge nada={nada}>
                                                        {labelHasil} • {it.jumlah_diterima} unit
                                                    </Badge>
                                                </div>

                                                <div className="grid grid-cols-1 sm:grid-cols-2 gap-2 text-xs">
                                                    <div>
                                                        <span className="text-ink-500">Spesifikasi diterima: </span>
                                                        <span className="text-ink-800">
                                                            {it.spesifikasi_diterima || it.item_pengadaan?.spesifikasi || '-'}
                                                        </span>
                                                    </div>
                                                    {it.catatan_kekurangan && (
                                                        <div className="text-bahaya-700 bg-bahaya-50/60 p-1.5 rounded">
                                                            <span className="font-medium">Catatan kekurangan: </span>
                                                            {it.catatan_kekurangan}
                                                        </div>
                                                    )}
                                                </div>

                                                {/* Kode Aset Teregistrasi */}
                                                {it.aset && it.aset.length > 0 && (
                                                    <div className="pt-2 border-t border-line/60">
                                                        <span className="text-xs font-medium text-ink-600">
                                                            Unit aset teregistrasi ({it.aset.length}):
                                                        </span>
                                                        <div className="mt-1 flex flex-wrap gap-1">
                                                            {it.aset.map((a) => (
                                                                <span
                                                                    key={a.id_aset}
                                                                    className="rounded bg-brand-50 px-2 py-0.5 font-mono text-[11px] font-semibold text-brand-700"
                                                                >
                                                                    {a.kode_aset}
                                                                </span>
                                                            ))}
                                                        </div>
                                                    </div>
                                                )}
                                            </div>
                                        );
                                    })}
                                </div>
                            </div>
                        </div>
                    )}

                    <div className="flex justify-end pt-4 border-t border-line">
                        <SecondaryButton onClick={() => setModalDetailBuka(false)}>
                            Tutup
                        </SecondaryButton>
                    </div>
                </div>
            </Modal>

            <ConfirmDialog
                show={konfirmasiSimpanBuka}
                judul="Kirim hasil pengecekan penerimaan ke Kasi Aset?"
                pesan="Hasil pengecekan fisik, bukti foto barang, dan rencana penempatan akan dikirim ke halaman Monitoring Penerimaan Kasi Aset untuk diverifikasi. Lokasi ruangan & penanggung jawab akan aktif otomatis setelah BAST dibuat."
                rincian={
                    form.data.jenis_penerimaan === 'hibah' ? (
                        <div className="space-y-1">
                            <p>
                                <strong>Pihak Pemberi Hibah:</strong> {form.data.pemberi_barang || '-'}
                            </p>
                            <p>
                                <strong>Nomor Surat Hibah:</strong> {form.data.nomor_nota || '-'}
                            </p>
                            {form.data.bukti_nota && (
                                <p>
                                    <strong>Bukti Dokumen:</strong> {form.data.bukti_nota.name}
                                </p>
                            )}
                            <p>
                                <strong>Ruangan Penempatan:</strong>{' '}
                                {daftarRuangan.find((r) => String(r.id_ruangan) === String(form.data.id_ruangan))
                                    ?.nama_ruangan || 'Gudang / Penyimpanan'}
                            </p>
                        </div>
                    ) : pengajuanTerpilih ? (
                        <div className="space-y-1">
                            <p>
                                <strong>Pengajuan:</strong> {pengajuanTerpilih.nomor_pengajuan} — {pengajuanTerpilih.perihal}
                            </p>
                            <p>
                                <strong>Ruangan Penempatan:</strong>{' '}
                                {daftarRuangan.find((r) => String(r.id_ruangan) === String(form.data.id_ruangan))
                                    ?.nama_ruangan ||
                                    pengajuanTerpilih.lokasi_default_label ||
                                    'Gudang / Penyimpanan'}
                            </p>
                            <p>
                                <strong>Penanggung Jawab:</strong>{' '}
                                {daftarPengguna.find((u) => String(u.id_pengguna) === String(form.data.id_pengguna_pj))
                                    ?.nama_lengkap ||
                                    pengajuanTerpilih.nama_pj_default ||
                                    '-'}
                            </p>
                        </div>
                    ) : null
                }
                labelKonfirmasi="Ya, Kirim ke Kasi Aset"
                memproses={form.processing}
                onKonfirmasi={eksekusiSimpanVerifikasi}
                onTutup={() => setKonfirmasiSimpanBuka(false)}
            />
        </AuthenticatedLayout>
    );
}
