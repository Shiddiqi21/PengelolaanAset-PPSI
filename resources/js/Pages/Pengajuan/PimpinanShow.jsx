import DangerButton from '@/Components/DangerButton';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import Alert from '@/Components/ui/Alert';
import Badge from '@/Components/ui/Badge';
import Card, { IsiKartu } from '@/Components/ui/Card';
import Field from '@/Components/ui/Field';
import InfoList from '@/Components/ui/InfoList';
import PageHeader from '@/Components/ui/PageHeader';
import Timeline from '@/Components/ui/Timeline';
import TombolLink from '@/Components/ui/TombolLink';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, useForm } from '@inertiajs/react';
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

export default function PimpinanShow({ pengajuan, dapatDiputuskan = false, peranPimpinan = 'dekan' }) {
    const isWadek2 = peranPimpinan === 'wadek2';
    const isPengadaan = pengajuan.jenis_pengajuan === 'pengadaan';
    const ditolakOlehDekan = pengajuan.status === 'ditolak_dekan';
    const bolehMemutuskan = Boolean(dapatDiputuskan);
    const modePilihItemWadek = isWadek2 && bolehMemutuskan && !ditolakOlehDekan && isPengadaan;

    const semuaIdItemPengadaan = isPengadaan
        ? (pengajuan.items || [])
              .filter((it) => it.status_persetujuan !== 'ditolak')
              .map((it) => it.id)
        : [];

    const initialJumlahMap = isPengadaan
        ? Object.fromEntries(
              (pengajuan.items || []).map((it) => [it.id, Number(it.jumlah) || 1])
          )
        : {};

    const [errorKlien, setErrorKlien] = useState('');

    const formKeputusan = useForm({
        keputusan: ditolakOlehDekan ? 'tolak' : 'setujui',
        catatan: '',
        item_disetujui: semuaIdItemPengadaan,
        item_jumlah_disetujui: initialJumlahMap,
    });

    const ubahKeputusan = (nilai) => {
        setErrorKlien('');
        if (modePilihItemWadek && nilai === 'setujui') {
            const semuaId = (pengajuan.items || []).map((it) => it.id);
            const jumlahPenuh = Object.fromEntries(
                (pengajuan.items || []).map((it) => [it.id, Number(it.jumlah) || 1])
            );
            formKeputusan.setData((prev) => ({
                ...prev,
                keputusan: nilai,
                item_disetujui: semuaId,
                item_jumlah_disetujui: jumlahPenuh,
            }));
            return;
        }
        formKeputusan.setData('keputusan', nilai);
    };

    const toggleItemDipilih = (idItem) => {
        setErrorKlien('');
        const saatIni = formKeputusan.data.item_disetujui || [];
        const ada = saatIni.includes(idItem);
        const baru = ada ? saatIni.filter((x) => x !== idItem) : [...saatIni, idItem];
        const targetItem = (pengajuan.items || []).find((it) => it.id === idItem);
        const mapBaru = { ...(formKeputusan.data.item_jumlah_disetujui || {}) };
        mapBaru[idItem] = ada ? 0 : Math.max(1, Number(targetItem?.jumlah) || 1);
        formKeputusan.setData((prev) => ({
            ...prev,
            item_disetujui: baru,
            item_jumlah_disetujui: mapBaru,
        }));
    };

    const ubahJumlahItemDipilih = (idItem, nilaiBaru, maksJumlah) => {
        setErrorKlien('');
        const parsed = Math.max(0, Math.min(maksJumlah, parseInt(nilaiBaru, 10) || 0));
        const mapBaru = {
            ...(formKeputusan.data.item_jumlah_disetujui || {}),
            [idItem]: parsed,
        };
        const saatIni = formKeputusan.data.item_disetujui || [];
        const itemBaru =
            parsed > 0
                ? saatIni.includes(idItem)
                    ? saatIni
                    : [...saatIni, idItem]
                : saatIni.filter((x) => x !== idItem);
        formKeputusan.setData((prev) => ({
            ...prev,
            item_disetujui: itemBaru,
            item_jumlah_disetujui: mapBaru,
        }));
    };

    const toggleSemuaItem = () => {
        setErrorKlien('');
        const semuaId = (pengajuan.items || []).map((it) => it.id);
        const saatIni = formKeputusan.data.item_disetujui || [];
        const pilihSemua = saatIni.length !== semuaId.length;
        const mapBaru = Object.fromEntries(
            (pengajuan.items || []).map((it) => [it.id, pilihSemua ? Number(it.jumlah) || 1 : 0])
        );
        formKeputusan.setData((prev) => ({
            ...prev,
            item_disetujui: pilihSemua ? semuaId : [],
            item_jumlah_disetujui: mapBaru,
        }));
    };

    const modeSebagian = modePilihItemWadek && formKeputusan.data.keputusan === 'sebagian_disetujui';

    const totalEstimasiDipilih = modePilihItemWadek
        ? (pengajuan.items || []).reduce((acc, it) => {
              if (formKeputusan.data.keputusan === 'tolak') return acc;
              if (formKeputusan.data.keputusan === 'setujui') {
                  return acc + (Number(it.subtotal) || 0);
              }
              const qty = Number(formKeputusan.data.item_jumlah_disetujui?.[it.id] ?? 0);
              const harga = Number(it.harga_satuan) || (Number(it.jumlah) > 0 ? Number(it.subtotal) / Number(it.jumlah) : 0);
              return acc + qty * harga;
          }, 0)
        : pengajuan.total_estimasi;

    const handleKirimKeputusan = (e) => {
        e.preventDefault();
        setErrorKlien('');

        if (modePilihItemWadek) {
            const kep = formKeputusan.data.keputusan;
            if (kep === 'sebagian_disetujui') {
                const items = pengajuan.items || [];
                const jumlahDipilih = items.reduce(
                    (sum, it) => sum + (Number(formKeputusan.data.item_jumlah_disetujui?.[it.id]) || 0),
                    0
                );
                const totalUsulan = items.reduce((sum, it) => sum + (Number(it.jumlah) || 0), 0);

                if (jumlahDipilih <= 0) {
                    setErrorKlien('Untuk Setujui Sebagian, pilih minimal satu barang/unit yang disetujui.');
                    return;
                }
                if (jumlahDipilih >= totalUsulan) {
                    setErrorKlien('Untuk Setujui Sebagian, kurangi jumlah unit atau batal pilih minimal satu barang yang ditolak.');
                    return;
                }
            } else if (kep === 'tolak' && !ditolakOlehDekan && !formKeputusan.data.catatan?.trim()) {
                setErrorKlien('Alasan penolakan wajib diisi.');
                return;
            }
        } else if (formKeputusan.data.keputusan === 'tolak' && !ditolakOlehDekan && !formKeputusan.data.catatan?.trim()) {
            setErrorKlien('Alasan penolakan wajib diisi.');
            return;
        }

        formKeputusan.post(route('pimpinan.persetujuan.proses', pengajuan.id_pengajuan), {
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

    let alertStatus = {
        nada: 'info',
        pesan: `Pengajuan ini saat ini berstatus "${pengajuan.status_label}".`,
    };

    if (pengajuan.status === 'diajukan' && isWadek2) {
        alertStatus = {
            nada: 'peringatan',
            pesan: 'Pengajuan ini masih menunggu keputusan Dekan. Form verifikasi Wakil Dekan II akan aktif setelah Dekan memberikan keputusan.',
        };
    } else if (['disetujui_dekan', 'ditolak_dekan'].includes(pengajuan.status) && !isWadek2) {
        alertStatus = {
            nada: 'info',
            pesan: 'Keputusan Dekan telah disimpan dan saat ini sedang menunggu verifikasi Wakil Dekan II.',
        };
    } else if (['disetujui_wadek2', 'ditolak_wadek2'].includes(pengajuan.status)) {
        alertStatus = {
            nada: 'info',
            pesan: 'Verifikasi Wakil Dekan II telah selesai dan diteruskan ke Kepala Kantor untuk konfirmasi tindak lanjut.',
        };
    } else if (['diteruskan_kasi', 'disetujui_pimpinan', 'diproses', 'selesai'].includes(pengajuan.status)) {
        alertStatus = {
            nada: 'sukses',
            pesan: `Pengajuan telah diverifikasi pimpinan (${pengajuan.status_label}) dan sedang/telah dieksekusi oleh Kasi Aset & Operator.`,
        };
    } else if (pengajuan.status === 'ditolak') {
        alertStatus = {
            nada: 'bahaya',
            pesan: 'Penolakan pengajuan telah dikonfirmasi oleh Kepala Kantor kepada Ketua Departemen.',
        };
    }

    return (
        <AuthenticatedLayout>
            <Head title={`Keputusan ${pengajuan.nomor_pengajuan}`} />

            <PageHeader
                breadcrumb={['FTI', isWadek2 ? 'Verifikasi Wakil Dekan II' : 'Persetujuan Dekan', pengajuan.nomor_pengajuan]}
                judul={pengajuan.nomor_pengajuan}
                deskripsi={`${isWadek2 ? 'Verifikasi Wakil Dekan II' : 'Persetujuan Dekan'} atas usulan ${pengajuan.jenis_label} • Pengusul: ${pengajuan.pemohon.nama_lengkap}`}
            >
                <div className="flex items-center gap-2">
                    <Badge nada={pengajuan.status_nada}>{pengajuan.status_label}</Badge>
                    <TombolLink href={route('pimpinan.persetujuan')} varian="sekunder">
                        Kembali
                    </TombolLink>
                </div>
            </PageHeader>

            <div className="grid grid-cols-1 items-start gap-6 lg:grid-cols-12">
                {/* Kolom Kiri: Detail & Form Keputusan Pimpinan (8 Kolom) */}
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

                    {/* 2. Rincian Kebutuhan & Anggaran */}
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
                            judul="Rincian barang & usulan anggaran"
                            deskripsi={
                                modePilihItemWadek
                                    ? `Centang barang yang disetujui Wakil Dekan II (${(formKeputusan.data.item_disetujui || []).length} dari ${pengajuan.items.length} item dipilih). Barang yang tidak dicentang tidak akan diteruskan untuk dibeli.`
                                    : `Daftar barang yang dimohonkan persetujuan (${pengajuan.items.length} item).`
                            }
                        >
                            {formKeputusan.errors.item_disetujui && (
                                <div className="px-4 pt-3">
                                    <Alert nada="bahaya">{formKeputusan.errors.item_disetujui}</Alert>
                                </div>
                            )}
                            <div className="overflow-x-auto px-4 pb-4">
                                <table className="min-w-full text-sm">
                                    <thead>
                                        <tr className="border-b border-line text-left text-xs font-semibold text-ink-500">
                                            {modeSebagian && (
                                                <th className="py-2.5 pr-2 text-center">
                                                    <input
                                                        type="checkbox"
                                                        checked={
                                                            pengajuan.items.length > 0 &&
                                                            (formKeputusan.data.item_disetujui || []).length === pengajuan.items.length
                                                        }
                                                        onChange={toggleSemuaItem}
                                                        className="rounded border-line text-brand-600 focus:ring-brand-600"
                                                        title="Pilih / Batal pilih semua barang"
                                                    />
                                                </th>
                                            )}
                                            <th className="py-2.5 pr-3">No</th>
                                            <th className="py-2.5 px-3">Kategori</th>
                                            <th className="py-2.5 px-3">Nama Barang / Aset</th>
                                            <th className="py-2.5 px-3">Spesifikasi</th>
                                            <th className="py-2.5 px-3 text-center">
                                                {modeSebagian ? 'Jumlah Disetujui' : 'Jumlah'}
                                            </th>
                                            <th className="py-2.5 pl-3 text-right">Estimasi Anggaran</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-line">
                                        {pengajuan.items.map((it, idx) => {
                                            const qtyDisetujui = modeSebagian
                                                ? Number(formKeputusan.data.item_jumlah_disetujui?.[it.id] ?? 0)
                                                : Number(it.jumlah) || 0;
                                            const terpilih = modePilihItemWadek
                                                ? formKeputusan.data.keputusan === 'tolak'
                                                    ? false
                                                    : formKeputusan.data.keputusan === 'setujui'
                                                      ? true
                                                      : qtyDisetujui > 0
                                                : it.status_persetujuan !== 'ditolak';
                                            const hargaSatuan =
                                                Number(it.harga_satuan) ||
                                                (Number(it.jumlah) > 0 ? Number(it.subtotal) / Number(it.jumlah) : 0);
                                            const subtotalTampil = modeSebagian
                                                ? qtyDisetujui * hargaSatuan
                                                : it.subtotal;
                                            return (
                                                <tr
                                                    key={it.id ?? idx}
                                                    className={`align-top ${!terpilih ? 'bg-surface/60 opacity-60' : ''}`}
                                                >
                                                    {modeSebagian && (
                                                        <td className="py-3 pr-2 text-center">
                                                            <input
                                                                type="checkbox"
                                                                checked={terpilih}
                                                                onChange={() => toggleItemDipilih(it.id)}
                                                                className="rounded border-line text-brand-600 focus:ring-brand-600"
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
                                                                Tidak dipilih Wadek II
                                                            </Badge>
                                                        )}
                                                        {isPengadaan && !modePilihItemWadek && terpilih && pengajuan.items.some((x) => x.status_persetujuan === 'ditolak') && (
                                                            <Badge nada="sukses" className="mt-1">
                                                                Disetujui Wadek II
                                                            </Badge>
                                                        )}
                                                    </td>
                                                    <td className="py-3 px-3 text-xs text-ink-600">
                                                        <div>{it.spesifikasi}</div>
                                                        {it.foto_url && (
                                                            <div className="mt-2">
                                                                <a href={it.foto_url} target="_blank" rel="noopener noreferrer" className="inline-block group">
                                                                    <img src={it.foto_url} alt={`Foto ${it.nama_barang}`} className="h-16 w-16 rounded object-cover border border-line group-hover:opacity-90" />
                                                                    <span className="block text-[10px] text-brand-600 group-hover:underline mt-0.5">Lihat foto barang ↗</span>
                                                                </a>
                                                            </div>
                                                        )}
                                                    </td>
                                                    <td className="py-3 px-3 text-center font-medium text-ink-900">
                                                        {modeSebagian ? (
                                                            <div className="inline-flex flex-col items-center gap-1">
                                                                <input
                                                                    type="number"
                                                                    min={0}
                                                                    max={Number(it.jumlah) || 1}
                                                                    value={qtyDisetujui}
                                                                    onChange={(e) =>
                                                                        ubahJumlahItemDipilih(
                                                                            it.id,
                                                                            e.target.value,
                                                                            Number(it.jumlah) || 1
                                                                        )
                                                                    }
                                                                    className="w-16 rounded-md border-line px-2 py-1 text-center text-xs font-semibold text-ink-900 focus:border-brand-600 focus:ring-brand-600"
                                                                />
                                                                <span className="text-[10px] text-ink-500">
                                                                    dari {it.jumlah} unit
                                                                </span>
                                                            </div>
                                                        ) : (
                                                            it.jumlah
                                                        )}
                                                    </td>
                                                    <td className="py-3 pl-3 text-right font-medium text-ink-900">
                                                        {formatRupiah(subtotalTampil)}
                                                    </td>
                                                </tr>
                                            );
                                        })}
                                    </tbody>
                                    <tfoot>
                                        <tr className="border-t-2 border-line font-bold text-ink-900">
                                            <td colSpan={modeSebagian ? 6 : 5} className="py-3 text-right">
                                                {modePilihItemWadek ? 'Total Estimasi Barang Dipilih:' : 'Total Komitmen Anggaran:'}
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

                    {/* 3. Dokumen Pendukung (Hanya tampil jika bukan perbaikan) */}
                    {pengajuan.jenis_pengajuan !== 'perbaikan' && (
                        <Card
                            judul="Dokumen pendukung & spesifikasi teknis"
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

                    {/* 4. Keputusan Dekan / Verifikasi Wakil Dekan II */}
                    {bolehMemutuskan ? (
                        <Card
                            judul={isWadek2 ? 'Formulir Verifikasi Wakil Dekan II' : 'Formulir Persetujuan Dekan'}
                            deskripsi={
                                isWadek2
                                    ? 'Verifikasi apakah usulan diterima atau ditolak. Baik diterima maupun ditolak akan diteruskan ke Kepala Kantor untuk konfirmasi tindak lanjut.'
                                    : 'Tentukan persetujuan Dekan. Pengajuan akan langsung diarahkan ke Wakil Dekan II untuk diverifikasi.'
                            }
                        >
                            <form onSubmit={handleKirimKeputusan}>
                                <IsiKartu className="space-y-4">
                                    {ditolakOlehDekan && isWadek2 && (
                                        <Alert nada="bahaya">
                                            <strong>Dekan Menolak Pengajuan Ini:</strong> Silakan tambahkan catatan verifikasi Wakil Dekan II (bila ada) dan teruskan hasil penolakan ke Kepala Kantor agar dikonfirmasi dan dikembalikan ke Ketua Departemen.
                                        </Alert>
                                    )}

                                    {errorKlien && <Alert nada="bahaya">{errorKlien}</Alert>}

                                    {!ditolakOlehDekan && (
                                        <Field label={isWadek2 ? 'Hasil verifikasi Wakil Dekan II' : 'Pilihan keputusan Dekan'}>
                                            <div className={`grid grid-cols-1 gap-3 ${modePilihItemWadek ? 'sm:grid-cols-3' : 'sm:grid-cols-2'}`}>
                                                <label
                                                    className={`flex cursor-pointer items-start gap-3 rounded-lg border p-3.5 transition ${
                                                        formKeputusan.data.keputusan === 'setujui'
                                                            ? 'border-brand-600 bg-brand-50/50'
                                                            : 'border-line hover:bg-surface'
                                                    }`}
                                                >
                                                    <input
                                                        type="radio"
                                                        name="keputusan"
                                                        value="setujui"
                                                        checked={formKeputusan.data.keputusan === 'setujui'}
                                                        onChange={(e) => ubahKeputusan(e.target.value)}
                                                        className="mt-0.5 text-brand-600 focus:ring-brand-600"
                                                    />
                                                    <div>
                                                        <p className="text-sm font-semibold text-ink-900">
                                                            {modePilihItemWadek
                                                                ? 'Setujui Semua'
                                                                : isWadek2
                                                                  ? 'Setujui & Disposisikan ke Kepala Kantor'
                                                                  : 'Disposisikan ke Wakil Dekan II'}
                                                        </p>
                                                        {modePilihItemWadek && (
                                                            <p className="mt-0.5 text-[11px] text-ink-500">
                                                                Semua barang disetujui penuh.
                                                            </p>
                                                        )}
                                                    </div>
                                                </label>

                                                {modePilihItemWadek && (
                                                    <label
                                                        className={`flex cursor-pointer items-start gap-3 rounded-lg border p-3.5 transition ${
                                                            formKeputusan.data.keputusan === 'sebagian_disetujui'
                                                                ? 'border-amber-600 bg-amber-50/60'
                                                                : 'border-line hover:bg-surface'
                                                        }`}
                                                    >
                                                        <input
                                                            type="radio"
                                                            name="keputusan"
                                                            value="sebagian_disetujui"
                                                            checked={formKeputusan.data.keputusan === 'sebagian_disetujui'}
                                                            onChange={(e) => ubahKeputusan(e.target.value)}
                                                            className="mt-0.5 text-amber-600 focus:ring-amber-600"
                                                        />
                                                        <div>
                                                            <p className="text-sm font-semibold text-ink-900">
                                                                Setujui Sebagian
                                                            </p>
                                                            <p className="mt-0.5 text-[11px] text-ink-500">
                                                                Pilih barang / sesuaikan jumlah unit di tabel atas.
                                                            </p>
                                                        </div>
                                                    </label>
                                                )}

                                                <label
                                                    className={`flex cursor-pointer items-start gap-3 rounded-lg border p-3.5 transition ${
                                                        formKeputusan.data.keputusan === 'tolak'
                                                            ? 'border-bahaya-600 bg-bahaya-50/50'
                                                            : 'border-line hover:bg-surface'
                                                    }`}
                                                >
                                                    <input
                                                        type="radio"
                                                        name="keputusan"
                                                        value="tolak"
                                                        checked={formKeputusan.data.keputusan === 'tolak'}
                                                        onChange={(e) => ubahKeputusan(e.target.value)}
                                                        className="mt-0.5 text-bahaya-600 focus:ring-bahaya-600"
                                                    />
                                                    <div>
                                                        <p className="text-sm font-semibold text-ink-900">
                                                            {isWadek2 ? 'Tolak Semua / Minta Revisi' : 'Tolak Pengajuan'}
                                                        </p>
                                                        {modePilihItemWadek && (
                                                            <p className="mt-0.5 text-[11px] text-ink-500">
                                                                Wajib isi alasan penolakan.
                                                            </p>
                                                        )}
                                                    </div>
                                                </label>
                                            </div>
                                        </Field>
                                    )}

                                    <Field
                                        label={
                                            ditolakOlehDekan
                                                ? 'Catatan Tambahan Wakil Dekan II (Opsional)'
                                                : formKeputusan.data.keputusan !== 'tolak'
                                                  ? `Catatan / Arahan ${isWadek2 ? 'Wakil Dekan II' : 'Dekan'} (Opsional)`
                                                  : 'Alasan Penolakan / Revisi (Wajib)'
                                        }
                                        error={formKeputusan.errors.catatan}
                                    >
                                        <textarea
                                            rows={3}
                                            value={formKeputusan.data.catatan}
                                            onChange={(e) => formKeputusan.setData('catatan', e.target.value)}
                                            placeholder={
                                                formKeputusan.data.keputusan !== 'tolak'
                                                    ? 'Tuliskan arahan pelaksanaan atau verifikasi anggaran...'
                                                    : 'Jelaskan alasan penolakan atau poin revisi yang diperlukan...'
                                            }
                                            className="w-full rounded-lg border-line text-sm text-ink-900 placeholder:text-ink-400 focus:border-brand-600 focus:ring-brand-600"
                                        />
                                    </Field>

                                    <div className="flex justify-end gap-3 pt-2">
                                        {formKeputusan.data.keputusan !== 'tolak' && !ditolakOlehDekan ? (
                                            <PrimaryButton type="submit" disabled={formKeputusan.processing}>
                                                {isWadek2
                                                    ? modeSebagian
                                                        ? `Setujui Sebagian (${(formKeputusan.data.item_disetujui || []).length} Barang) & Teruskan`
                                                        : modePilihItemWadek
                                                          ? 'Setujui Semua & Disposisikan ke Kepala Kantor'
                                                          : 'Setujui & Disposisikan ke Kepala Kantor'
                                                    : 'Disposisikan ke Wakil Dekan II'}
                                            </PrimaryButton>
                                        ) : (
                                            <DangerButton type="submit" disabled={formKeputusan.processing}>
                                                {isWadek2
                                                    ? 'Teruskan Penolakan ke Kepala Kantor'
                                                    : 'Tolak & Lanjutkan ke Wadek II'}
                                            </DangerButton>
                                        )}
                                    </div>
                                </IsiKartu>
                            </form>
                        </Card>
                    ) : (
                        <Alert nada={alertStatus.nada}>
                            {alertStatus.pesan}
                        </Alert>
                    )}
                </div>

                {/* Kolom Kanan: Rekomendasi Kepala Kantor & Timeline (4 Kolom) */}
                <div className="space-y-6 lg:col-span-4">
                    {/* Ringkasan Anggaran / Usulan */}
                    <Card
                        judul={
                            pengajuan.jenis_pengajuan === 'mutasi'
                                ? 'Ringkasan usulan mutasi'
                                : ['penghapusan', 'pengembalian'].includes(pengajuan.jenis_pengajuan)
                                ? 'Ringkasan pengembalian'
                                : 'Komitmen anggaran'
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
                                            {pengajuan.mutasi_meta?.jenis_mutasi || 'Antarruangan dalam departemen/unit'}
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
                                        Total Anggaran Diusulkan
                                    </p>
                                    <p className="mt-1 text-2xl font-bold tracking-tight text-brand-700">
                                        {formatRupiah(pengajuan.total_estimasi)}
                                    </p>
                                </div>
                            )}
                        </IsiKartu>
                    </Card>

                    {/* Catatan Dekan */}
                    {pengajuan.catatan_dekan && (
                        <Card judul="Keputusan Dekan">
                            <IsiKartu>
                                <div className="rounded-lg border border-info-200 bg-info-50 p-4 text-xs leading-relaxed text-ink-900">
                                    <p className="font-semibold text-info-800">
                                        Catatan Dekan:
                                    </p>
                                    <p className="mt-1">{pengajuan.catatan_dekan}</p>
                                </div>
                            </IsiKartu>
                        </Card>
                    )}

                    {/* Catatan Wakil Dekan II */}
                    {pengajuan.catatan_wadek2 && (
                        <Card judul="Verifikasi Wakil Dekan II">
                            <IsiKartu>
                                <div className="rounded-lg border border-line bg-surface p-4 text-xs leading-relaxed text-ink-900">
                                    <p className="font-semibold text-ink-800">
                                        Catatan Verifikasi Wadek II:
                                    </p>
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
