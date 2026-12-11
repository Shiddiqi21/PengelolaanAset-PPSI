import DangerButton from '@/Components/DangerButton';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import Alert from '@/Components/ui/Alert';
import Badge from '@/Components/ui/Badge';
import Card, { IsiKartu } from '@/Components/ui/Card';
import Field from '@/Components/ui/Field';
import InfoList from '@/Components/ui/InfoList';
import PageHeader from '@/Components/ui/PageHeader';
import SelectInput from '@/Components/ui/SelectInput';
import Timeline from '@/Components/ui/Timeline';
import TombolLink from '@/Components/ui/TombolLink';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';

function formatRupiah(angka) {
    if (!angka || angka === 0) return 'Rp 0';
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: 0,
        maximumFractionDigits: 0,
    }).format(angka);
}

export default function KepalaKantorShow({ pengajuan, daftarVendor = [] }) {
    const { flash } = usePage().props;
    const diterimaWadek2 = pengajuan.status === 'disetujui_wadek2';
    const ditolakWadek2 = pengajuan.status === 'ditolak_wadek2';
    const bisaDiproses = diterimaWadek2 || ditolakWadek2;
    const isPengadaan = pengajuan.jenis_pengajuan === 'pengadaan';

    const semuaIdItemPengadaan = isPengadaan
        ? (pengajuan.items || []).map((it) => it.id).filter(Boolean)
        : [];

    const vendorAwalMap = isPengadaan
        ? Object.fromEntries(
              (pengajuan.items || []).map((it) => [it.id, it.id_vendor ? String(it.id_vendor) : ''])
          )
        : {};

    const [vendorMassal, setVendorMassal] = useState('');
    const [menyimpanVendor, setMenyimpanVendor] = useState(false);

    const formRekomendasi = useForm({
        keputusan: diterimaWadek2 ? 'teruskan_kasi' : 'kembalikan',
        catatan: '',
        item_disetujui: isPengadaan && diterimaWadek2 ? semuaIdItemPengadaan : undefined,
        item_vendor: isPengadaan && diterimaWadek2 ? vendorAwalMap : undefined,
    });

    const ubahVendorItem = (idItem, idVendor) => {
        formRekomendasi.setData('item_vendor', {
            ...(formRekomendasi.data.item_vendor || {}),
            [idItem]: idVendor,
        });
    };

    const terapkanVendorMassal = (idVendor) => {
        setVendorMassal(idVendor);
        if (!idVendor) return;
        const mapBaru = { ...(formRekomendasi.data.item_vendor || {}) };
        daftarIdDipilih.forEach((idItem) => {
            mapBaru[idItem] = idVendor;
        });
        formRekomendasi.setData('item_vendor', mapBaru);
    };

    const simpanVendorSementara = () => {
        if (!vendorMassal) return;
        setMenyimpanVendor(true);
        router.post(
            route('kepala-kantor.pengajuan.tetapkan-vendor'),
            {
                item_ids: daftarIdDipilih,
                id_vendor: Number(vendorMassal),
            },
            {
                preserveScroll: true,
                onFinish: () => setMenyimpanVendor(false),
            }
        );
    };

    const modePilihItem =
        isPengadaan &&
        diterimaWadek2 &&
        formRekomendasi.data.keputusan === 'teruskan_kasi';

    const daftarIdDipilih = Array.isArray(formRekomendasi.data.item_disetujui)
        ? formRekomendasi.data.item_disetujui
        : semuaIdItemPengadaan;

    const semuaItemDipilih =
        semuaIdItemPengadaan.length > 0 &&
        daftarIdDipilih.length === semuaIdItemPengadaan.length;

    const toggleItemDipilih = (id) => {
        const saatIni = Array.isArray(formRekomendasi.data.item_disetujui)
            ? formRekomendasi.data.item_disetujui
            : semuaIdItemPengadaan;

        if (saatIni.includes(id)) {
            formRekomendasi.setData(
                'item_disetujui',
                saatIni.filter((item) => item !== id)
            );
        } else {
            formRekomendasi.setData('item_disetujui', [...saatIni, id]);
        }
    };

    const togglePilihSemuaItem = () => {
        formRekomendasi.setData(
            'item_disetujui',
            semuaItemDipilih ? [] : [...semuaIdItemPengadaan]
        );
    };

    const totalEstimasiDipilih = isPengadaan
        ? (pengajuan.items || []).reduce((acc, it) => {
              const aktif = modePilihItem
                  ? daftarIdDipilih.includes(it.id)
                  : (it.status_persetujuan || 'disetujui') !== 'ditolak';
              return aktif ? acc + (Number(it.subtotal) || 0) : acc;
          }, 0)
        : pengajuan.total_estimasi;

    const jumlahItemDisetujui = isPengadaan
        ? (pengajuan.items || []).filter((it) =>
              modePilihItem
                  ? daftarIdDipilih.includes(it.id)
                  : (it.status_persetujuan || 'disetujui') !== 'ditolak'
          ).length
        : 0;

    const handleKirimRekomendasi = (e) => {
        e.preventDefault();
        formRekomendasi.post(route('kepala-kantor.pengajuan.proses', pengajuan.id_pengajuan), {
            preserveScroll: true,
        });
    };

    const timelineItems = pengajuan.riwayat.map((r) => {
        const isSelesai = ['disetujui_dekan', 'disetujui_wadek2', 'diteruskan_kasi', 'disetujui_pimpinan', 'selesai'].includes(r.status_baru);

        return {
            ikon: isSelesai ? 'selesai' : 'jadwal',
            judul: `${r.pengguna_nama} (${r.pengguna_peran})`,
            detail: r.catatan,
            waktu: r.waktu,
        };
    });

    const totalNilaiPerolehan =
        pengajuan.total_nilai_perolehan ||
        (pengajuan.items || []).reduce((acc, it) => acc + (Number(it.harga_perolehan) || 0), 0);

    const dasarUsulan =
        pengajuan.penghapusan_meta?.dasar_usulan ||
        (() => {
            if (typeof pengajuan.keterangan === 'string') {
                const match = pengajuan.keterangan.match(/Dasar Usulan:\s*(.*)/);
                if (match) return match[1].trim();
            }
            return 'Kerusakan berat / tidak ekonomis';
        })();

    const alasanPenghapusan =
        pengajuan.penghapusan_meta?.alasan_penghapusan ||
        (() => {
            if (typeof pengajuan.keterangan === 'string') {
                const match = pengajuan.keterangan.match(/Alasan & Penjelasan Kondisi:\s*([\s\S]*)/);
                if (match) return match[1].trim();
            }
            return pengajuan.keterangan || '-';
        })();

    return (
        <AuthenticatedLayout>
            <Head title={`Tinjauan ${pengajuan.nomor_pengajuan}`} />

            <PageHeader
                breadcrumb={['FTI', 'Daftar pengajuan', pengajuan.nomor_pengajuan]}
                judul={pengajuan.nomor_pengajuan}
                deskripsi={`Tinjauan usulan ${pengajuan.jenis_label} • Pengusul: ${pengajuan.pemohon.nama_lengkap}`}
            >
                <div className="flex items-center gap-2">
                    <Badge nada={pengajuan.status_nada}>{pengajuan.status_label}</Badge>
                    <TombolLink href={route('kepala-kantor.pengajuan')} varian="sekunder">
                        Kembali
                    </TombolLink>
                </div>
            </PageHeader>

            {flash?.status && (
                <div className="mb-4">
                    <Alert nada="sukses">{flash.status}</Alert>
                </div>
            )}

            <div className="grid grid-cols-1 items-start gap-6 lg:grid-cols-12">
                {/* Kolom Kiri: Detail & Form Rekomendasi (8 Kolom) */}
                <div className="space-y-6 lg:col-span-8">
                    {/* 1. Informasi Usulan */}
                    <Card
                        judul="Informasi usulan & pemohon"
                    >
                        <IsiKartu className="space-y-4">
                            <InfoList
                                item={[
                                    { label: 'Kepala Unit', nilai: pengajuan.pemohon.nama_lengkap },
                                    { label: 'NIP', nilai: pengajuan.pemohon.nip || '-' },
                                    {
                                        label: 'Unit pengusul',
                                        nilai:
                                            pengajuan.pemohon.unit_nama +
                                            (pengajuan.pemohon.sub_unit_nama
                                                ? ` • ${pengajuan.pemohon.sub_unit_nama}`
                                                : ''),
                                    },
                                    { label: 'Jenis pengajuan', nilai: pengajuan.jenis_label },
                                    { label: 'Waktu pengajuan', nilai: pengajuan.tanggal_pengajuan },
                                ]}
                            />

                            <div className="border-t border-line pt-4">
                                <p className="text-xs font-semibold uppercase tracking-wider text-ink-500">
                                    Keterangan & Alasan Pengajuan
                                </p>
                                <pre className="mt-2 whitespace-pre-wrap font-sans text-sm leading-relaxed text-ink-900">
                                    {pengajuan.keterangan}
                                </pre>
                            </div>
                        </IsiKartu>
                    </Card>

                    {/* 2. Rincian Kebutuhan & Spesifikasi */}
                    {pengajuan.jenis_pengajuan === 'mutasi' ? (
                        <Card
                            judul="Rincian aset & tujuan mutasi"
                            deskripsi={`Daftar unit aset yang diusulkan untuk dipindahkan (${pengajuan.items.length} unit).`}
                        >
                            <div className="overflow-x-auto px-4 pb-4">
                                <table className="min-w-full text-xs">
                                    <thead>
                                        <tr className="border-b border-line text-left font-semibold text-ink-500 uppercase tracking-wider text-[11px]">
                                            <th className="py-2.5 pr-2 w-8">No</th>
                                            <th className="py-2.5 px-3">Kode & Nama Aset</th>
                                            <th className="py-2.5 px-3">Lokasi & PJ Asal</th>
                                            <th className="py-2.5 px-3">Lokasi & PJ Tujuan</th>
                                            <th className="py-2.5 px-3">Jenis & Tgl Usulan</th>
                                            <th className="py-2.5 pl-3">Alasan Mutasi</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-line">
                                        {pengajuan.items.map((it, idx) => (
                                            <tr key={it.id ?? idx} className="align-top hover:bg-surface/40">
                                                <td className="py-3 pr-2 text-ink-400 font-mono">{idx + 1}</td>
                                                <td className="py-3 px-3">
                                                    <p className="font-bold text-ink-900">{it.nama_barang}</p>
                                                    <p className="font-mono text-ink-500 text-[11px]">{it.kode_aset || '-'}</p>
                                                    <Badge nada="netral" className="mt-1">{it.kategori}</Badge>
                                                </td>
                                                <td className="py-3 px-3">
                                                    <p className="font-semibold text-ink-800">{it.ruangan_asal || '-'}</p>
                                                    <p className="text-[11px] text-ink-500 mt-0.5">PJ: {it.pj_asal || '-'}</p>
                                                </td>
                                                <td className="py-3 px-3">
                                                    <p className="font-semibold text-brand-800">{it.ruangan_tujuan || '-'}</p>
                                                    <p className="text-[11px] text-ink-500 mt-0.5">PJ Baru: {it.pj_tujuan || '-'}</p>
                                                </td>
                                                <td className="py-3 px-3">
                                                    <Badge nada="info" className="text-[10px] whitespace-nowrap">
                                                        {it.jenis_mutasi || 'Antarruangan'}
                                                    </Badge>
                                                    <p className="text-[11px] text-ink-500 mt-1">{it.tanggal_mutasi || '-'}</p>
                                                </td>
                                                <td className="py-3 pl-3 text-ink-700 leading-relaxed max-w-xs">
                                                    {it.alasan_mutasi || '-'}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </Card>
                    ) : ['penghapusan', 'pengembalian'].includes(pengajuan.jenis_pengajuan) ? (
                        <Card
                            judul="Rincian aset yang dikembalikan ke Fakultas"
                            deskripsi={`Daftar unit aset yang dikembalikan ke Fakultas (${pengajuan.items.length} unit).`}
                        >
                            <div className="overflow-x-auto px-4 pb-4">
                                <table className="min-w-full text-xs">
                                    <thead>
                                        <tr className="border-b border-line text-left font-semibold text-ink-500 uppercase tracking-wider text-[11px]">
                                            <th className="py-2.5 pr-2 w-8">No</th>
                                            <th className="py-2.5 px-3">Kode & Nama Aset</th>
                                            <th className="py-2.5 px-3">Kondisi Fisik</th>
                                            <th className="py-2.5 px-3 text-right">Nilai Perolehan / Buku</th>
                                            <th className="py-2.5 pl-3">Jalur / Dasar Usulan</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-line">
                                        {pengajuan.items.map((it, idx) => (
                                            <tr key={it.id ?? idx} className="align-top hover:bg-surface/40">
                                                <td className="py-3 pr-2 text-ink-400 font-mono">{idx + 1}</td>
                                                <td className="py-3 px-3">
                                                    <p className="font-bold text-ink-900">{it.nama_barang}</p>
                                                    <p className="font-mono text-ink-500 text-[11px]">{it.kode_aset || '-'}</p>
                                                    <div className="mt-1 flex items-center gap-1.5">
                                                        <Badge nada="netral">{it.kategori}</Badge>
                                                        {it.tahun_perolehan && (
                                                            <span className="text-[10px] text-ink-400">
                                                                Tahun {it.tahun_perolehan}
                                                            </span>
                                                        )}
                                                    </div>
                                                </td>
                                                <td className="py-3 px-3">
                                                    <Badge nada="peringatan" className="capitalize">
                                                        {(it.kondisi || 'rusak_berat').replace('_', ' ')}
                                                    </Badge>
                                                </td>
                                                <td className="py-3 px-3 text-right font-medium text-ink-900">
                                                    {formatRupiah(it.harga_perolehan)}
                                                </td>
                                                <td className="py-3 pl-3 text-ink-700 leading-relaxed max-w-xs">
                                                    {it.jalur_penghapusan ? (
                                                        <span className="inline-block rounded bg-surface px-2 py-0.5 font-semibold text-ink-800 border border-line">
                                                            {it.jalur_penghapusan.replace('_', ' ')}
                                                        </span>
                                                    ) : (
                                                        <span>{it.spesifikasi || dasarUsulan || '-'}</span>
                                                    )}
                                                    {it.pihak_penerima && (
                                                        <p className="mt-1 text-[11px] text-ink-500">Penerima: {it.pihak_penerima}</p>
                                                    )}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                    <tfoot>
                                        <tr className="border-t-2 border-line font-bold text-ink-900">
                                            <td colSpan={3} className="py-3 text-right">
                                                Total Nilai Perolehan / Buku Aset:
                                            </td>
                                            <td className="py-3 px-3 text-right text-brand-700">
                                                {formatRupiah(totalNilaiPerolehan)}
                                            </td>
                                            <td className="py-3 pl-3 text-ink-500 font-normal text-[11px]">
                                                ({pengajuan.items.length} unit aset)
                                            </td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                        </Card>
                    ) : pengajuan.jenis_pengajuan === 'perbaikan' ? (
                        <Card
                            judul="Rincian aset yang memerlukan perbaikan"
                            deskripsi={`Daftar aset yang diajukan perbaikan (${pengajuan.items.length} item).`}
                        >
                            <div className="overflow-x-auto px-4 pb-4">
                                <table className="min-w-full text-sm">
                                    <thead>
                                        <tr className="border-b border-line text-left text-xs font-semibold text-ink-500 uppercase tracking-wider text-[11px]">
                                            <th className="py-2.5 pr-2 w-8">No</th>
                                            <th className="py-2.5 px-3">Identitas Aset</th>
                                            <th className="py-2.5 px-3">Deskripsi Kerusakan</th>
                                            <th className="py-2.5 px-3">Kondisi Aset</th>
                                            <th className="py-2.5 px-3">Foto Kerusakan</th>
                                            <th className="py-2.5 px-3 text-center">Status Perbaikan</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-line">
                                        {pengajuan.items.map((it, idx) => (
                                            <tr key={it.id ?? idx} className="align-top hover:bg-surface/30">
                                                <td className="py-3 pr-2 text-ink-400 font-mono text-xs">{idx + 1}</td>
                                                <td className="py-3 px-3">
                                                    <p className="font-semibold text-ink-900">{it.nama_barang}</p>
                                                    <p className="text-xs text-ink-500 font-mono">{it.kode_aset}</p>
                                                    {it.merek_tipe && it.merek_tipe !== '-' && (
                                                        <p className="text-xs text-ink-500">{it.merek_tipe}</p>
                                                    )}
                                                    {it.lokasi_ruangan && (
                                                        <p className="text-[11px] text-ink-500 mt-1">
                                                            Ruangan: <span className="font-medium text-ink-700">{it.lokasi_ruangan}</span>
                                                        </p>
                                                    )}
                                                </td>
                                                <td className="py-3 px-3 text-xs text-ink-700 max-w-xs leading-relaxed">
                                                    <p className="whitespace-pre-wrap">{it.deskripsi_kerusakan || it.spesifikasi || '-'}</p>
                                                </td>
                                                <td className="py-3 px-3">
                                                    <Badge
                                                        nada={
                                                            it.kondisi === 'baik'
                                                                ? 'sukses'
                                                                : it.kondisi === 'kurang_baik'
                                                                  ? 'peringatan'
                                                                  : 'bahaya'
                                                        }
                                                        className="text-[11px] uppercase"
                                                    >
                                                        {(it.kondisi || 'kurang_baik').replace('_', ' ')}
                                                    </Badge>
                                                </td>
                                                <td className="py-3 px-3">
                                                    {it.foto_url ? (
                                                        <a href={it.foto_url} target="_blank" rel="noopener noreferrer" className="inline-block group">
                                                            <img
                                                                src={it.foto_url}
                                                                alt={`Foto Kerusakan ${it.nama_barang}`}
                                                                className="h-16 w-16 rounded-lg object-cover border border-line group-hover:opacity-90 shadow-sm"
                                                            />
                                                            <span className="block text-[11px] text-brand-600 group-hover:underline mt-1 font-medium">
                                                                Buka foto ↗
                                                            </span>
                                                        </a>
                                                    ) : (
                                                        <span className="text-xs italic text-ink-400">Tidak ada foto</span>
                                                    )}
                                                </td>
                                                <td className="py-3 px-3 text-center">
                                                    <Badge
                                                        nada={
                                                            it.status_perbaikan === 'selesai'
                                                                ? 'sukses'
                                                                : it.status_perbaikan === 'dalam_perbaikan'
                                                                  ? 'info'
                                                                  : 'peringatan'
                                                        }
                                                    >
                                                        {it.status_perbaikan || 'Menunggu'}
                                                    </Badge>
                                                    {it.teknisi_nama && (
                                                        <p className="text-[11px] text-ink-500 mt-1">
                                                            Teknisi: <span className="font-medium text-ink-800">{it.teknisi_nama}</span>
                                                        </p>
                                                    )}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </Card>
                    ) : (
                        <Card
                            judul="Rincian kebutuhan & spesifikasi"
                            deskripsi={
                                modePilihItem
                                    ? `Centang barang dari usulan departemen yang disetujui Fakultas untuk ditindaklanjuti (${jumlahItemDisetujui} dari ${pengajuan.items.length} item dipilih).`
                                    : `Daftar barang yang diusulkan (${pengajuan.items.length} item).`
                            }
                        >
                            {modePilihItem && (
                                <div className="px-4 pt-3 space-y-3">
                                    <Alert nada="info">
                                        Kepala Kantor dapat memilih sebagian atau seluruh barang usulan Kepala Departemen yang akan ditindaklanjuti Fakultas serta menetapkan <strong>Vendor</strong> per barang (dapat juga dikelompokkan per vendor di halaman Daftar Pengajuan sebelum didisposisikan).
                                    </Alert>
                                    {daftarVendor.length > 0 && (
                                        <div className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-line bg-surface/50 px-3 py-2">
                                            <span className="text-xs font-medium text-ink-700">
                                                Terapkan 1 vendor ke semua item terpilih:
                                            </span>
                                            <div className="flex flex-wrap items-center gap-2">
                                                <SelectInput
                                                    value={vendorMassal}
                                                    onChange={(e) => terapkanVendorMassal(e.target.value)}
                                                    className="w-56 text-xs"
                                                >
                                                    <option value="">-- Pilih vendor cepat --</option>
                                                    {daftarVendor.map((v) => (
                                                        <option key={v.id_vendor} value={v.id_vendor}>
                                                            {v.nama_vendor}
                                                        </option>
                                                    ))}
                                                </SelectInput>
                                                {vendorMassal && daftarIdDipilih.length > 0 && (
                                                    <SecondaryButton
                                                        type="button"
                                                        onClick={simpanVendorSementara}
                                                        disabled={menyimpanVendor}
                                                        className="!py-1.5 text-xs"
                                                    >
                                                        {menyimpanVendor ? 'Menyimpan...' : 'Simpan Vendor (Kelompokkan Dulu)'}
                                                    </SecondaryButton>
                                                )}
                                            </div>
                                        </div>
                                    )}
                                    {formRekomendasi.errors.item_disetujui && (
                                        <p className="mt-2 text-xs font-medium text-bahaya-600">
                                            {formRekomendasi.errors.item_disetujui}
                                        </p>
                                    )}
                                </div>
                            )}
                            <div className="overflow-x-auto px-4 pb-4">
                                <table className="min-w-full text-sm">
                                    <thead>
                                        <tr className="border-b border-line text-left text-xs font-semibold text-ink-500">
                                            {modePilihItem && (
                                                <th className="py-2.5 pr-2 w-10">
                                                    <input
                                                        type="checkbox"
                                                        checked={semuaItemDipilih}
                                                        onChange={togglePilihSemuaItem}
                                                        title="Pilih semua barang"
                                                        className="rounded border-line text-brand-600 focus:ring-brand-600"
                                                    />
                                                </th>
                                            )}
                                            <th className="py-2.5 pr-3">No</th>
                                            <th className="py-2.5 px-3">Kategori</th>
                                            <th className="py-2.5 px-3">Nama Barang / Aset</th>
                                            <th className="py-2.5 px-3">Spesifikasi</th>
                                            {isPengadaan && <th className="py-2.5 px-3">Vendor</th>}
                                            <th className="py-2.5 px-3 text-center">Jumlah</th>
                                            <th className="py-2.5 pl-3 text-right">Estimasi Anggaran</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-line">
                                        {pengajuan.items.map((it, idx) => {
                                            const terpilih = modePilihItem
                                                ? daftarIdDipilih.includes(it.id)
                                                : (it.status_persetujuan || 'disetujui') !== 'ditolak';

                                            return (
                                                <tr
                                                    key={it.id ?? idx}
                                                    className={`align-top transition ${
                                                        !terpilih ? 'bg-surface/60 opacity-60' : ''
                                                    }`}
                                                >
                                                    {modePilihItem && (
                                                        <td className="py-3 pr-2">
                                                            <input
                                                                type="checkbox"
                                                                checked={terpilih}
                                                                onChange={() => toggleItemDipilih(it.id)}
                                                                className="mt-0.5 rounded border-line text-brand-600 focus:ring-brand-600"
                                                            />
                                                        </td>
                                                    )}
                                                    <td className="py-3 pr-3 text-ink-500">{idx + 1}</td>
                                                    <td className="py-3 px-3">
                                                        <Badge nada="netral">{it.kategori}</Badge>
                                                    </td>
                                                    <td className="py-3 px-3">
                                                        <p className={`font-semibold ${terpilih ? 'text-ink-900' : 'line-through text-ink-500'}`}>
                                                            {it.nama_barang}
                                                        </p>
                                                        {isPengadaan && !terpilih && (
                                                            <Badge nada="bahaya" className="mt-1">
                                                                Tidak dipilih Fakultas
                                                            </Badge>
                                                        )}
                                                        {isPengadaan && !modePilihItem && !bisaDiproses && terpilih && pengajuan.items.some((x) => x.status_persetujuan === 'ditolak') && (
                                                            <Badge nada="sukses" className="mt-1">
                                                                Disetujui Fakultas
                                                            </Badge>
                                                        )}
                                                    </td>
                                                    <td className="py-3 px-3 text-xs text-ink-600">
                                                        {it.spesifikasi}
                                                    </td>
                                                    {isPengadaan && (
                                                        <td className="py-3 px-3">
                                                            {modePilihItem ? (
                                                                <SelectInput
                                                                    disabled={!terpilih}
                                                                    value={formRekomendasi.data.item_vendor?.[it.id] || ''}
                                                                    onChange={(e) => ubahVendorItem(it.id, e.target.value)}
                                                                    className="w-44 text-xs"
                                                                >
                                                                    <option value="">Belum ditentukan</option>
                                                                    {daftarVendor.map((v) => (
                                                                        <option key={v.id_vendor} value={v.id_vendor}>
                                                                            {v.nama_vendor}
                                                                        </option>
                                                                    ))}
                                                                </SelectInput>
                                                            ) : it.nama_vendor ? (
                                                                <Badge nada="info">{it.nama_vendor}</Badge>
                                                            ) : (
                                                                <span className="text-xs text-ink-400">-</span>
                                                            )}
                                                        </td>
                                                    )}
                                                    <td className="py-3 px-3 text-center font-medium text-ink-900">
                                                        {it.jumlah}
                                                    </td>
                                                    <td className="py-3 pl-3 text-right font-medium text-ink-900">
                                                        {formatRupiah(it.subtotal)}
                                                    </td>
                                                </tr>
                                            );
                                        })}
                                    </tbody>
                                    <tfoot>
                                        <tr className="border-t-2 border-line font-bold text-ink-900">
                                            <td colSpan={(modePilihItem ? 6 : 5) + (isPengadaan ? 1 : 0)} className="py-3 text-right">
                                                {modePilihItem
                                                    ? `Total Estimasi Dipilih (${jumlahItemDisetujui}/${pengajuan.items.length} item):`
                                                    : 'Total Estimasi Disetujui:'}
                                            </td>
                                            <td className="py-3 pl-3 text-right text-brand-700">
                                                {formatRupiah(totalEstimasiDipilih)}
                                            </td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                        </Card>
                    )}

                    {/* 3. Dokumen Terlampir (Hanya tampil untuk jenis pengajuan yang membutuhkan dokumen pendukung) */}
                    {pengajuan.jenis_pengajuan !== 'perbaikan' && (
                        <Card
                            judul="Dokumen pendukung / RAB"
                        >
                            <IsiKartu>
                                {pengajuan.dokumen.length === 0 ? (
                                    <p className="text-xs text-ink-500">
                                        Tidak ada dokumen lampiran yang diunggah.
                                    </p>
                                ) : (
                                    <ul className="divide-y divide-line rounded-lg border border-line bg-white">
                                        {pengajuan.dokumen.map((doc) => (
                                            <li
                                                key={doc.id_dokumen}
                                                className="flex flex-wrap items-center justify-between gap-3 px-4 py-3 text-sm"
                                            >
                                                <div className="flex items-center gap-2">
                                                    <Badge nada="info" className="uppercase">
                                                        {doc.nama_file.split('.').pop()}
                                                    </Badge>
                                                    <span className="font-medium text-ink-900">
                                                        {doc.nama_file}
                                                    </span>
                                                </div>
                                                <div className="flex items-center gap-3">
                                                    <span className="text-xs text-ink-500">
                                                        {doc.tanggal_unggah}
                                                    </span>
                                                    <a
                                                        href={doc.url}
                                                        target="_blank"
                                                        rel="noopener noreferrer"
                                                        className="text-xs font-semibold text-brand-600 hover:underline"
                                                    >
                                                        Unduh / Buka berkas ↗
                                                    </a>
                                                </div>
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </IsiKartu>
                        </Card>
                    )}

                    {/* 4. Formulir Konfirmasi Kepala Kantor */}
                    {bisaDiproses ? (
                        <Card
                            judul="Formulir Konfirmasi Kepala Kantor"
                            deskripsi={
                                diterimaWadek2
                                    ? 'Pengajuan ini telah disetujui Dekan dan diverifikasi diterima oleh Wakil Dekan II. Konfirmasi untuk diteruskan ke Kasi Aset atau kembalikan ke Ketua Departemen jika perlu revisi administrasi.'
                                    : 'Pengajuan ini ditolak atau diminta revisi oleh Dekan / Wakil Dekan II. Kepala Kantor bertugas mengonfirmasi pengembalian revisi atau penolakan final kepada Ketua Departemen.'
                            }
                        >
                            <form onSubmit={handleKirimRekomendasi}>
                                <IsiKartu className="space-y-4">
                                    <Field label="Tindakan konfirmasi Kepala Kantor">
                                        {diterimaWadek2 ? (
                                            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                                <label
                                                    className={`flex cursor-pointer items-start gap-3 rounded-lg border p-3.5 transition ${
                                                        formRekomendasi.data.keputusan === 'teruskan_kasi'
                                                            ? 'border-brand-600 bg-brand-50/50'
                                                            : 'border-line hover:bg-surface'
                                                    }`}
                                                >
                                                    <input
                                                        type="radio"
                                                        name="keputusan"
                                                        value="teruskan_kasi"
                                                        checked={formRekomendasi.data.keputusan === 'teruskan_kasi'}
                                                        onChange={(e) => formRekomendasi.setData('keputusan', e.target.value)}
                                                        className="mt-0.5 text-brand-600 focus:ring-brand-600"
                                                    />
                                                    <p className="text-sm font-semibold text-ink-900">
                                                        Konfirmasi & Teruskan ke Kasi Aset
                                                    </p>
                                                </label>

                                                <label
                                                    className={`flex cursor-pointer items-start gap-3 rounded-lg border p-3.5 transition ${
                                                        formRekomendasi.data.keputusan === 'kembalikan'
                                                            ? 'border-warn-700 bg-warn-50/50'
                                                            : 'border-line hover:bg-surface'
                                                    }`}
                                                >
                                                    <input
                                                        type="radio"
                                                        name="keputusan"
                                                        value="kembalikan"
                                                        checked={formRekomendasi.data.keputusan === 'kembalikan'}
                                                        onChange={(e) => formRekomendasi.setData('keputusan', e.target.value)}
                                                        className="mt-0.5 text-warn-700 focus:ring-warn-700"
                                                    />
                                                    <p className="text-sm font-semibold text-ink-900">
                                                        Kembalikan Revisi ke Ketua Departemen
                                                    </p>
                                                </label>
                                            </div>
                                        ) : (
                                            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                                <label
                                                    className={`flex cursor-pointer items-start gap-3 rounded-lg border p-3.5 transition ${
                                                        formRekomendasi.data.keputusan === 'kembalikan'
                                                            ? 'border-warn-700 bg-warn-50/50'
                                                            : 'border-line hover:bg-surface'
                                                    }`}
                                                >
                                                    <input
                                                        type="radio"
                                                        name="keputusan"
                                                        value="kembalikan"
                                                        checked={formRekomendasi.data.keputusan === 'kembalikan'}
                                                        onChange={(e) => formRekomendasi.setData('keputusan', e.target.value)}
                                                        className="mt-0.5 text-warn-700 focus:ring-warn-700"
                                                    />
                                                    <p className="text-sm font-semibold text-ink-900">
                                                        Kembalikan ke Ketua Departemen (Revisi)
                                                    </p>
                                                </label>

                                                <label
                                                    className={`flex cursor-pointer items-start gap-3 rounded-lg border p-3.5 transition ${
                                                        formRekomendasi.data.keputusan === 'konfirmasi_tolak'
                                                            ? 'border-bahaya-600 bg-bahaya-50/50'
                                                            : 'border-line hover:bg-surface'
                                                    }`}
                                                >
                                                    <input
                                                        type="radio"
                                                        name="keputusan"
                                                        value="konfirmasi_tolak"
                                                        checked={formRekomendasi.data.keputusan === 'konfirmasi_tolak'}
                                                        onChange={(e) => formRekomendasi.setData('keputusan', e.target.value)}
                                                        className="mt-0.5 text-bahaya-600 focus:ring-bahaya-600"
                                                    />
                                                    <p className="text-sm font-semibold text-ink-900">
                                                        Konfirmasi Penolakan Final
                                                    </p>
                                                </label>
                                            </div>
                                        )}
                                    </Field>

                                    <Field
                                        label={
                                            formRekomendasi.data.keputusan === 'teruskan_kasi'
                                                ? 'Catatan Pengantar ke Kasi Aset (Opsional)'
                                                : 'Catatan Konfirmasi ke Ketua Departemen (Wajib)'
                                        }
                                        error={formRekomendasi.errors.catatan}
                                    >
                                        <textarea
                                            rows={3}
                                            value={formRekomendasi.data.catatan}
                                            onChange={(e) => formRekomendasi.setData('catatan', e.target.value)}
                                            placeholder={
                                                formRekomendasi.data.keputusan === 'teruskan_kasi'
                                                    ? 'Tuliskan catatan pengantar administrasi kepada Kasi Aset...'
                                                    : 'Sampaikan alasan penolakan atau poin revisi dari Pimpinan kepada Ketua Departemen...'
                                            }
                                            className="w-full rounded-lg border-line text-sm text-ink-900 placeholder:text-ink-400 focus:border-brand-600 focus:ring-brand-600"
                                        />
                                    </Field>

                                    <div className="flex flex-wrap items-center justify-between gap-3 pt-2">
                                        {modePilihItem ? (
                                            <p className="text-xs text-ink-600">
                                                Dipilih: <strong className="text-ink-900">{jumlahItemDisetujui} dari {pengajuan.items.length} barang</strong> ({formatRupiah(totalEstimasiDipilih)})
                                            </p>
                                        ) : (
                                            <span />
                                        )}
                                        {formRekomendasi.data.keputusan === 'konfirmasi_tolak' ? (
                                            <DangerButton type="submit" disabled={formRekomendasi.processing}>
                                                Konfirmasi Penolakan ke Ketua Departemen
                                            </DangerButton>
                                        ) : (
                                            <PrimaryButton
                                                type="submit"
                                                disabled={
                                                    formRekomendasi.processing ||
                                                    (modePilihItem && jumlahItemDisetujui === 0)
                                                }
                                            >
                                                {formRekomendasi.data.keputusan === 'teruskan_kasi'
                                                    ? 'Teruskan ke Kasi Aset'
                                                    : 'Kembalikan ke Ketua Departemen'}
                                            </PrimaryButton>
                                        )}
                                    </div>
                                </IsiKartu>
                            </form>
                        </Card>
                    ) : ['diajukan', 'disetujui_dekan', 'ditolak_dekan'].includes(pengajuan.status) ? (
                        <Alert nada="peringatan">
                            Pengajuan ini masih berada pada tahap persetujuan Dekan atau verifikasi Wakil Dekan II. Form konfirmasi Kepala Kantor akan aktif setelah Wakil Dekan II menyelesaikan verifikasi.
                        </Alert>
                    ) : (
                        <Alert nada="info">
                            Pengajuan ini saat ini berstatus <strong>{pengajuan.status_label}</strong> dan telah dikonfirmasi oleh Kepala Kantor.
                        </Alert>
                    )}
                </div>

                {/* Kolom Kanan: Catatan Operator & Timeline (4 Kolom) */}
                <div className="space-y-6 lg:col-span-4">
                    {/* Ringkasan Anggaran / Usulan */}
                    <Card
                        judul={
                            pengajuan.jenis_pengajuan === 'mutasi'
                                ? 'Ringkasan usulan mutasi'
                                : ['penghapusan', 'pengembalian'].includes(pengajuan.jenis_pengajuan)
                                ? 'Ringkasan pengembalian'
                                : 'Ringkasan anggaran'
                        }
                    >
                        <IsiKartu className="space-y-3">
                            {pengajuan.jenis_pengajuan === 'mutasi' ? (
                                <div className="rounded-lg border border-line bg-surface p-4 space-y-2.5">
                                    <div>
                                        <p className="text-[10px] font-semibold uppercase tracking-wider text-ink-500">
                                            Jumlah Unit Dimutasi
                                        </p>
                                        <p className="text-xl font-bold tracking-tight text-brand-700">
                                            {pengajuan.items.length} Unit Aset
                                        </p>
                                    </div>
                                    <div className="border-t border-line/60 pt-2 text-xs">
                                        <span className="text-ink-500">Jenis Mutasi:</span>
                                        <p className="font-semibold text-ink-800 mt-0.5">
                                            {pengajuan.mutasi_meta?.jenis_mutasi || 'Antarruangan dalam fakultas'}
                                        </p>
                                    </div>
                                    {pengajuan.mutasi_meta?.tanggal_mutasi && pengajuan.mutasi_meta.tanggal_mutasi !== '-' && (
                                        <div className="border-t border-line/60 pt-2 text-xs">
                                            <span className="text-ink-500">Usulan Pemindahan:</span>
                                            <p className="font-medium text-ink-800 mt-0.5">
                                                {pengajuan.mutasi_meta.tanggal_mutasi}
                                            </p>
                                        </div>
                                    )}
                                </div>
                            ) : ['penghapusan', 'pengembalian'].includes(pengajuan.jenis_pengajuan) ? (
                                <div className="rounded-lg border border-line bg-surface p-4 space-y-2.5">
                                    <div>
                                        <p className="text-[10px] font-semibold uppercase tracking-wider text-ink-500">
                                            Total Nilai Perolehan / Buku
                                        </p>
                                        <p className="text-xl font-bold tracking-tight text-brand-700">
                                            {formatRupiah(totalNilaiPerolehan)}
                                        </p>
                                        <p className="text-[11px] text-ink-500 mt-0.5">
                                            {pengajuan.items.length} Unit Aset Diusulkan
                                        </p>
                                    </div>
                                    <div className="border-t border-line/60 pt-2 text-xs">
                                        <span className="text-ink-500">Dasar Usulan Penghapusan:</span>
                                        <p className="font-semibold text-ink-800 mt-0.5">
                                            {dasarUsulan}
                                        </p>
                                    </div>
                                    {alasanPenghapusan && alasanPenghapusan !== '-' && (
                                        <div className="border-t border-line/60 pt-2 text-xs">
                                            <span className="text-ink-500">Alasan & Kondisi:</span>
                                            <p className="text-ink-700 mt-0.5 leading-relaxed">
                                                {alasanPenghapusan}
                                            </p>
                                        </div>
                                    )}
                                </div>
                            ) : (
                                <div className="rounded-lg border border-line bg-surface p-4">
                                    <p className="text-xs font-semibold uppercase tracking-wider text-ink-500">
                                        Total Estimasi Usulan
                                    </p>
                                    <p className="mt-1 text-2xl font-bold tracking-tight text-brand-700">
                                        {formatRupiah(pengajuan.total_estimasi)}
                                    </p>
                                </div>
                            )}
                        </IsiKartu>
                    </Card>

                    {/* Catatan Dekan & Wakil Dekan II */}
                    {pengajuan.catatan_dekan && (
                        <Card judul="Keputusan Dekan">
                            <IsiKartu>
                                <div className="rounded-lg border border-brand-200 bg-brand-50 p-4 text-xs leading-relaxed text-ink-900">
                                    <p className="font-semibold text-brand-800">Catatan Dekan:</p>
                                    <p className="mt-1">{pengajuan.catatan_dekan}</p>
                                </div>
                            </IsiKartu>
                        </Card>
                    )}

                    {pengajuan.catatan_wadek2 && (
                        <Card judul="Verifikasi Wakil Dekan II">
                            <IsiKartu>
                                <div className="rounded-lg border border-info-200 bg-info-50 p-4 text-xs leading-relaxed text-ink-900">
                                    <p className="font-semibold text-info-800">Catatan Wakil Dekan II:</p>
                                    <p className="mt-1">{pengajuan.catatan_wadek2}</p>
                                </div>
                            </IsiKartu>
                        </Card>
                    )}

                    {/* Riwayat Proses */}
                    <Card judul="Riwayat proses">
                        <IsiKartu>
                            <Timeline item={timelineItems} />
                        </IsiKartu>
                    </Card>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
