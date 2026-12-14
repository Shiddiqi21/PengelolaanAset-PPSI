import PrimaryButton from '@/Components/PrimaryButton';
import Alert from '@/Components/ui/Alert';
import Badge from '@/Components/ui/Badge';
import Card, { IsiKartu } from '@/Components/ui/Card';
import ConfirmDialog from '@/Components/ui/ConfirmDialog';
import InfoList from '@/Components/ui/InfoList';
import PageHeader from '@/Components/ui/PageHeader';
import Timeline from '@/Components/ui/Timeline';
import TombolLink from '@/Components/ui/TombolLink';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, router, usePage } from '@inertiajs/react';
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

// Langkah-langkah progres pengajuan sesuai alur terbaru:
// Kadep -> Dekan (Pimpinan 1) -> Wakil Dekan II (Pimpinan 2) -> Kepala Kantor -> Kasi Aset & Operator -> Selesai
const LANGKAH_STATUS = [
    { status: ['draft'], label: 'Draf Unit', keterangan: 'Ketua Departemen' },
    { status: ['diajukan'], label: 'Dekan', keterangan: 'Persetujuan Dekan' },
    { status: ['disetujui_dekan', 'ditolak_dekan'], label: 'Wakil Dekan II', keterangan: 'Verifikasi Wadek II' },
    { status: ['disetujui_wadek2', 'ditolak_wadek2', 'disetujui_kadep'], label: 'Kepala Kantor', keterangan: 'Konfirmasi Kakan' },
    { status: ['diteruskan_kasi', 'disetujui_pimpinan', 'diproses'], label: 'Kasi Aset & Operator', keterangan: 'Disposisi & Eksekusi' },
    { status: ['selesai'], label: 'Selesai', keterangan: 'Selesai diproses' },
];

const STATUS_INDEKS_MAP = {
    draft: 0,
    diajukan: 1,
    disetujui_dekan: 2,
    ditolak_dekan: 2,
    disetujui_wadek2: 3,
    ditolak_wadek2: 3,
    disetujui_kadep: 3,
    diteruskan_kasi: 4,
    disetujui_pimpinan: 4,
    diproses: 4,
    selesai: 5,
};

function StatusStepper({ status }) {
    const isDitolakFinal = status === 'ditolak';
    const isDitolakAntara = ['ditolak_dekan', 'ditolak_wadek2'].includes(status);

    if (isDitolakFinal) {
        return (
            <div className="flex items-center gap-3 rounded-lg border border-rose-200 bg-rose-50 px-4 py-3">
                <div className="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-rose-600 text-white text-xs font-bold">✕</div>
                <div>
                    <p className="text-sm font-semibold text-rose-900">Pengajuan Ditolak</p>
                    <p className="text-xs text-rose-700">Penolakan pengajuan telah dikonfirmasi oleh Kepala Kantor. Lihat catatan alasan pada bagian catatan persetujuan & riwayat status di bawah.</p>
                </div>
            </div>
        );
    }

    const indeksSaatIni = STATUS_INDEKS_MAP[status] ?? 0;

    return (
        <div className="overflow-x-auto pb-1">
            <div className="flex min-w-[540px] items-start gap-0">
                {LANGKAH_STATUS.map((langkah, idx) => {
                    const aktif = idx === indeksSaatIni;
                    const selesai = indeksSaatIni > idx;
                    const isLast = idx === LANGKAH_STATUS.length - 1;
                    const aktifDitolak = aktif && isDitolakAntara;

                    return (
                        <div key={idx} className="flex flex-1 flex-col items-center">
                            <div className="flex w-full items-center">
                                {/* Garis kiri */}
                                {idx > 0 && (
                                    <div
                                        className={`h-0.5 flex-1 ${
                                            aktifDitolak
                                                ? 'bg-rose-400'
                                                : selesai || aktif
                                                  ? 'bg-brand-500'
                                                  : 'bg-line'
                                        }`}
                                    />
                                )}
                                {/* Lingkaran */}
                                <div
                                    className={`flex h-7 w-7 shrink-0 items-center justify-center rounded-full border-2 text-xs font-bold transition-all ${
                                        aktifDitolak
                                            ? 'border-rose-600 bg-rose-600 text-white shadow-md'
                                            : aktif
                                              ? 'border-brand-600 bg-brand-600 text-white shadow-md'
                                              : selesai
                                                ? 'border-brand-400 bg-brand-100 text-brand-700'
                                                : 'border-line bg-white text-ink-400'
                                    }`}
                                >
                                    {aktifDitolak ? '!' : selesai ? '✓' : idx + 1}
                                </div>
                                {/* Garis kanan */}
                                {!isLast && (
                                    <div className={`h-0.5 flex-1 ${selesai ? 'bg-brand-500' : 'bg-line'}`} />
                                )}
                            </div>
                            <div className="mt-1.5 px-1 text-center">
                                <p
                                    className={`text-[11px] font-semibold leading-tight ${
                                        aktifDitolak
                                            ? 'text-rose-700'
                                            : aktif
                                              ? 'text-brand-700'
                                              : selesai
                                                ? 'text-brand-600'
                                                : 'text-ink-400'
                                    }`}
                                >
                                    {langkah.label}
                                </p>
                                <p className="mt-0.5 hidden text-[10px] text-ink-500 sm:block">
                                    {aktifDitolak ? 'Ditolak / Revisi' : langkah.keterangan}
                                </p>
                            </div>
                        </div>
                    );
                })}
            </div>
        </div>
    );
}

// Render tabel item sesuai jenis pengajuan
function TabelItem({ pengajuan }) {
    const jenis = pengajuan.jenis_pengajuan;

    if (jenis === 'perbaikan') {
        return (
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
                                            Ruangan: <span className="font-medium text-ink-900">{it.lokasi_ruangan}</span>
                                        </p>
                                    )}
                                </td>
                                <td className="py-3 px-3 text-xs text-ink-600 max-w-xs leading-relaxed">
                                    <p className="whitespace-pre-wrap text-ink-900">{it.deskripsi_kerusakan || it.spesifikasi || '-'}</p>
                                    {it.hasil_pemeriksaan && (
                                        <div className="mt-2 rounded border border-line bg-surface p-2 text-[11px] text-ink-600">
                                            <span className="font-semibold text-ink-900">Pemeriksaan teknisi: </span>
                                            {it.hasil_pemeriksaan}
                                        </div>
                                    )}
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
                                    <StatusPerbaikanBadge
                                        status={it.status_perbaikan}
                                        label={it.status_perbaikan_label}
                                        nada={it.status_perbaikan_nada}
                                    />
                                    {it.teknisi_nama && (
                                        <p className="text-[11px] text-ink-500 mt-1">
                                            Teknisi: <span className="font-medium text-ink-900">{it.teknisi_nama}</span>
                                        </p>
                                    )}
                                    {it.jenis_tindak_lanjut_label && (
                                        <p className="text-[11px] text-amber-800 mt-1 font-medium">
                                            {it.jenis_tindak_lanjut_label}
                                        </p>
                                    )}
                                    {(it.biaya_aktual > 0 || it.estimasi_biaya > 0) && (
                                        <p className="text-[11px] text-ink-600 mt-1">
                                            {it.biaya_aktual > 0 ? 'Biaya aktual: ' : 'Estimasi biaya: '}
                                            <span className="font-semibold text-ink-900">
                                                {formatRupiah(it.biaya_aktual > 0 ? it.biaya_aktual : it.estimasi_biaya)}
                                            </span>
                                        </p>
                                    )}
                                    {it.alasan_tindak_lanjut && (
                                        <div className="mt-1.5 text-[11px] text-amber-900 bg-amber-50 rounded p-2 max-w-xs text-left border border-amber-200">
                                            <span className="font-semibold block text-[10px] uppercase text-amber-700">Keterangan Teknisi:</span>
                                            {it.alasan_tindak_lanjut}
                                        </div>
                                    )}
                                    {it.catatan_kasi && (
                                        <div className="mt-1.5 text-[11px] text-ink-800 bg-surface rounded p-2 max-w-xs text-left border border-line">
                                            <span className="font-semibold block text-[10px] uppercase text-ink-600">Keputusan Kasi Aset:</span>
                                            {it.catatan_kasi}
                                        </div>
                                    )}
                                    {it.bukti_url && (
                                        <a
                                            href={it.bukti_url}
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            className="mt-1.5 inline-block text-[11px] font-semibold text-brand-700 hover:underline"
                                        >
                                            Lihat bukti pemeriksaan ↗
                                        </a>
                                    )}
                                    {it.hasil_perbaikan && (
                                        <div className="mt-1.5 text-[11px] text-emerald-900 bg-emerald-50 rounded p-2 max-w-xs text-left border border-emerald-200">
                                            <span className="font-semibold block text-[10px] uppercase text-emerald-700">Tindakan perbaikan:</span>
                                            {it.hasil_perbaikan}
                                        </div>
                                    )}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        );
    }

    // Default: pengadaan, mutasi, penghapusan
    const adaItemDitolakFakultas =
        jenis === 'pengadaan' &&
        (pengajuan.items || []).some((it) => it.status_persetujuan === 'ditolak');

    const totalEstimasiAktif = adaItemDitolakFakultas
        ? (pengajuan.items || []).reduce(
              (acc, it) =>
                  it.status_persetujuan === 'ditolak'
                      ? acc
                      : acc + (Number(it.subtotal) || 0),
              0
          )
        : pengajuan.total_estimasi;

    return (
        <div className="overflow-x-auto px-4 pb-4">
            <table className="min-w-full text-sm">
                <thead>
                    <tr className="border-b border-line text-left text-xs font-semibold text-ink-500">
                        <th className="py-2.5 pr-3">No</th>
                        <th className="py-2.5 px-3">Kategori</th>
                        <th className="py-2.5 px-3">Nama Barang / Aset</th>
                        <th className="py-2.5 px-3">Spesifikasi</th>
                        <th className="py-2.5 px-3 text-center">Jumlah</th>
                        <th className="py-2.5 pl-3 text-right">Estimasi Anggaran</th>
                    </tr>
                </thead>
                <tbody className="divide-y divide-line">
                    {pengajuan.items.map((it, idx) => {
                        const ditolakFakultas =
                            jenis === 'pengadaan' && it.status_persetujuan === 'ditolak';

                        return (
                            <tr
                                key={it.id ?? idx}
                                className={`align-top ${ditolakFakultas ? 'bg-surface/60 opacity-60' : ''}`}
                            >
                                <td className="py-3 pr-3 text-ink-500">{idx + 1}</td>
                                <td className="py-3 px-3">
                                    <Badge nada="netral">{it.kategori}</Badge>
                                </td>
                                <td className="py-3 px-3">
                                    <p className={`font-semibold ${ditolakFakultas ? 'line-through text-ink-500' : 'text-ink-900'}`}>
                                        {it.nama_barang}
                                    </p>
                                    {ditolakFakultas && (
                                        <Badge nada="bahaya" className="mt-1">
                                            Tidak dipilih Fakultas
                                        </Badge>
                                    )}
                                    {adaItemDitolakFakultas && !ditolakFakultas && (
                                        <Badge nada="sukses" className="mt-1">
                                            Disetujui Fakultas
                                        </Badge>
                                    )}
                                </td>
                                <td className="py-3 px-3 text-xs text-ink-600">
                                    <div>{it.spesifikasi}</div>
                                    {it.foto_url && (
                                        <div className="mt-2">
                                            <a href={it.foto_url} target="_blank" rel="noopener noreferrer" className="inline-block group">
                                                <img src={it.foto_url} alt={`Foto ${it.nama_barang}`} className="h-16 w-16 rounded object-cover border border-line group-hover:opacity-90" />
                                                <span className="block text-[10px] text-brand-600 group-hover:underline mt-0.5">Lihat foto ↗</span>
                                            </a>
                                        </div>
                                    )}
                                </td>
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
                        <td colSpan={5} className="py-3 text-right">
                            {adaItemDitolakFakultas ? 'Total Estimasi Disetujui Fakultas:' : 'Total Estimasi:'}
                        </td>
                        <td className="py-3 pl-3 text-right text-brand-700">
                            {formatRupiah(totalEstimasiAktif)}
                        </td>
                    </tr>
                </tfoot>
            </table>
        </div>
    );
}

function StatusPerbaikanBadge({ status, label, nada }) {
    const map = {
        menunggu: { label: 'Menunggu', nada: 'netral' },
        diperiksa: { label: 'Diperiksa', nada: 'peringatan' },
        disetujui: { label: 'Disetujui', nada: 'info' },
        ditugaskan: { label: 'Teknisi Ditugaskan', nada: 'info' },
        dalam_pemeriksaan: { label: 'Sedang Diperiksa', nada: 'info' },
        dalam_pengerjaan: { label: 'Dalam Perbaikan', nada: 'info' },
        dalam_perbaikan: { label: 'Dalam Perbaikan', nada: 'info' },
        menunggu_tindak_lanjut_kasi: { label: 'Sedang Ditindaklanjuti', nada: 'peringatan' },
        menunggu_keputusan_kasi: { label: 'Sedang Ditindaklanjuti', nada: 'peringatan' },
        selesai: { label: 'Selesai', nada: 'sukses' },
        tidak_dapat_diperbaiki: { label: 'Tidak Dapat Diperbaiki', nada: 'bahaya' },
        dibatalkan: { label: 'Dibatalkan', nada: 'bahaya' },
        ditolak: { label: 'Ditolak', nada: 'bahaya' },
    };
    const meta = map[status] ?? { label: status, nada: 'netral' };
    return <Badge nada={nada || meta.nada}>{label || meta.label}</Badge>;
}

export default function Show({ pengajuan, modePegawai = false }) {
    const { errors } = usePage().props;
    const [dialogKirim, setDialogKirim] = useState(false);
    const [memproses, setMemproses] = useState(false);

    const perluDokumen = ['pengadaan', 'mutasi', 'penghapusan', 'pengembalian'].includes(pengajuan.jenis_pengajuan);
    const belumAdaDokumen = perluDokumen && (!pengajuan.dokumen || pengajuan.dokumen.length === 0);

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

    const handleKirimDraft = () => {
        setMemproses(true);
        router.post(
            route('pemohon.pengajuan.kirim', pengajuan.id_pengajuan),
            {},
            {
                preserveScroll: true,
                onFinish: () => {
                    setMemproses(false);
                    setDialogKirim(false);
                },
            }
        );
    };

    const timelineItems = pengajuan.riwayat.map((r) => {
        const isSelesai = [
            'disetujui_dekan',
            'disetujui_wadek2',
            'diteruskan_kasi',
            'disetujui_kadep',
            'disetujui_pimpinan',
            'selesai',
        ].includes(r.status_baru);

        return {
            ikon: isSelesai ? 'selesai' : 'jadwal',
            judul: `${r.pengguna_nama} (${r.pengguna_peran})`,
            detail: r.catatan,
            waktu: r.waktu,
        };
    });

    const catatanTahap = [
        { tahap: 'Dekan', catatan: pengajuan.catatan_dekan, status: pengajuan.status === 'ditolak_dekan' ? 'bahaya' : 'info' },
        { tahap: 'Wakil Dekan II', catatan: pengajuan.catatan_wadek2, status: pengajuan.status === 'ditolak_wadek2' ? 'peringatan' : 'info' },
        { tahap: 'Kepala Kantor', catatan: pengajuan.catatan_kepala_kantor, status: pengajuan.status === 'ditolak' ? 'bahaya' : 'info' },
        { tahap: 'Kasi Aset', catatan: pengajuan.catatan_kasi_aset, status: 'sukses' },
    ].filter((c) => Boolean(c.catatan));

    const bannerStatusMap = {
        diajukan: {
            nada: 'peringatan',
            pesan: 'Pengajuan telah masuk ke Dekan dan sedang menunggu persetujuan tahap pertama.',
        },
        disetujui_dekan: {
            nada: 'info',
            pesan: 'Pengajuan telah disetujui oleh Dekan dan diteruskan kepada Wakil Dekan II untuk verifikasi tahap kedua.',
        },
        ditolak_dekan: {
            nada: 'bahaya',
            pesan: 'Pengajuan ditolak oleh Dekan dan diteruskan ke Wakil Dekan II untuk verifikasi sebelum konfirmasi Kepala Kantor.',
        },
        disetujui_wadek2: {
            nada: 'info',
            pesan: 'Pengajuan telah diterima oleh Wakil Dekan II dan sedang menunggu konfirmasi Kepala Kantor.',
        },
        ditolak_wadek2: {
            nada: 'peringatan',
            pesan: 'Pengajuan ditolak / diminta revisi oleh Wakil Dekan II dan sedang menunggu konfirmasi Kepala Kantor untuk dikembalikan atau ditolak.',
        },
        diteruskan_kasi: {
            nada: 'info',
            pesan: 'Pengajuan telah dikonfirmasi oleh Kepala Kantor dan sedang menunggu disposisi Kasi Aset ke Operator.',
        },
        disetujui_kadep: {
            nada: 'info',
            pesan: 'Pengajuan telah direkomendasikan oleh Kepala Kantor.',
        },
        disetujui_pimpinan: {
            nada: 'sukses',
            pesan: 'Pengajuan telah didisposisikan oleh Kasi Aset ke Operator Aset Fakultas untuk segera dieksekusi.',
        },
        diproses: {
            nada: 'info',
            pesan: 'Pengajuan telah disetujui dan saat ini sedang dalam tahap eksekusi oleh Operator Aset / penugasan Teknisi Fakultas.',
        },
        selesai: {
            nada: 'sukses',
            pesan: 'Pengajuan ini telah selesai diproses dan ditindaklanjuti sepenuhnya.',
        },
        ditolak: {
            nada: 'bahaya',
            pesan: 'Pengajuan ini ditolak dan telah dikonfirmasi oleh Kepala Kantor. Lihat catatan alasan penolakan pada ringkasan catatan atau riwayat status.',
        },
    };
    const bannerStatus = bannerStatusMap[pengajuan.status] ?? null;

    const judulItem = {
        pengadaan: 'Rincian kebutuhan aset',
        perbaikan: 'Detail aset yang diperbaiki',
        mutasi: 'Rincian aset yang dimutasi',
        penghapusan: 'Rincian aset yang dikembalikan ke Fakultas',
        pengembalian: 'Rincian aset yang dikembalikan ke Fakultas',
    }[pengajuan.jenis_pengajuan] ?? 'Rincian item';

    const deskripsiItem = {
        pengadaan: `Daftar barang yang diusulkan (${pengajuan.items.length} item).`,
        perbaikan: `Aset yang diajukan perbaikan (${pengajuan.items.length} item).`,
        mutasi: `Aset yang diajukan mutasi (${pengajuan.items.length} item).`,
        penghapusan: `Aset yang dikembalikan ke Fakultas (${pengajuan.items.length} item).`,
        pengembalian: `Aset yang dikembalikan ke Fakultas (${pengajuan.items.length} item).`,
    }[pengajuan.jenis_pengajuan] ?? `${pengajuan.items.length} item`;

    return (
        <AuthenticatedLayout>
            <Head title={`Pengajuan ${pengajuan.nomor_pengajuan}`} />

            <PageHeader
                breadcrumb={
                    modePegawai
                        ? ['FTI', 'Riwayat pengajuan saya', pengajuan.nomor_pengajuan]
                        : ['FTI', 'Daftar pengajuan', pengajuan.nomor_pengajuan]
                }
                judul={pengajuan.nomor_pengajuan}
                deskripsi={`Usulan ${pengajuan.jenis_label} • Diajukan pada ${pengajuan.tanggal_pengajuan}`}
            >
                <div className="flex items-center gap-2">
                    <Badge nada={pengajuan.status_nada}>{pengajuan.status_label}</Badge>
                    <TombolLink
                        href={modePegawai ? route('pegawai.riwayat-pengajuan') : route('pemohon.pengajuan')}
                        varian="sekunder"
                    >
                        Kembali ke daftar
                    </TombolLink>
                </div>
            </PageHeader>

            {errors?.status && (
                <div className="mb-6">
                    <Alert nada="bahaya">{errors.status}</Alert>
                </div>
            )}

            {/* Stepper Progres Status */}
            {pengajuan.status !== 'draft' && (
                <div className="mb-6">
                    <Card judul="Progres pengajuan">
                        <IsiKartu>
                            <StatusStepper status={pengajuan.status} />
                        </IsiKartu>
                    </Card>
                </div>
            )}

            {pengajuan.status === 'draft' && modePegawai && (
                <div className="mb-6 rounded-kartu border border-sky-200 bg-sky-50 p-4">
                    <p className="font-semibold text-sky-900">
                        Usulan Anda Sedang Ditampung oleh Kepala Unit / Departemen
                    </p>
                    <p className="mt-1 text-xs text-sky-800">
                        Usulan ini telah masuk ke meja Kepala Unit untuk ditinjau, dilengkapi berkas lampiran unit, dan diajukan secara resmi ke Dekan.
                    </p>
                </div>
            )}

            {pengajuan.status === 'draft' && !modePegawai && (
                <div className="mb-6 rounded-kartu border border-amber-200 bg-amber-50 p-4">
                    {pengajuan.is_revisi ? (
                        <div className="space-y-3">
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <div>
                                    <p className="text-base font-bold text-amber-900">
                                        Pengajuan Ini Perlu Revisi
                                    </p>
                                    <p className="text-xs text-ink-600">
                                        Kepala Kantor telah mengembalikan usulan ini untuk diperbaiki sebelum diajukan kembali ke Dekan.
                                    </p>
                                </div>
                                <div className="flex flex-wrap items-center gap-2">
                                    {pengajuan.jenis_pengajuan !== 'perbaikan' && (
                                        <TombolLink
                                            href={route('pemohon.pengajuan.edit', pengajuan.id_pengajuan)}
                                            varian="sekunder"
                                        >
                                            Edit pengajuan
                                        </TombolLink>
                                    )}
                                    <PrimaryButton
                                        type="button"
                                        disabled={belumAdaDokumen}
                                        onClick={() => setDialogKirim(true)}
                                        title={belumAdaDokumen ? 'Unggah berkas dokumen lampiran terlebih dahulu melalui Edit pengajuan' : undefined}
                                    >
                                        Kirim ulang ke Dekan
                                    </PrimaryButton>
                                </div>
                            </div>

                            {pengajuan.catatan_revisi_terakhir && (
                                <div className="rounded-lg border border-amber-200 bg-white p-3.5 text-xs text-ink-900 shadow-sm">
                                    <p className="font-semibold text-amber-900">
                                        Catatan perbaikan dari pemeriksa:
                                    </p>
                                    <p className="mt-1 whitespace-pre-wrap leading-relaxed text-ink-600">
                                        {pengajuan.catatan_revisi_terakhir}
                                    </p>
                                </div>
                            )}

                            {belumAdaDokumen && (
                                <div className="rounded-lg border border-rose-200 bg-rose-50 p-3 text-xs text-rose-800">
                                    <strong>Peringatan Dokumen Wajib:</strong>{' '}
                                    {['penghapusan', 'pengembalian'].includes(pengajuan.jenis_pengajuan)
                                        ? 'Dokumen foto fisik atau surat usulan pengembalian aset belum dilampirkan.'
                                        : pengajuan.jenis_pengajuan === 'mutasi'
                                          ? 'Dokumen persetujuan penerima atau pendukung mutasi belum dilampirkan.'
                                          : 'Dokumen permohonan atau RAB belum dilampirkan.'}{' '}
                                    Anda wajib melampirkan minimal satu berkas dokumen sebelum dapat mengirim ulang usulan ini. Silakan klik tombol <strong>Edit pengajuan</strong> untuk mengunggah berkas.
                                </div>
                            )}
                        </div>
                    ) : (
                        <div className="space-y-3">
                            <div className="flex flex-wrap items-center justify-between gap-4">
                                <div>
                                    <p className="font-semibold text-amber-900">
                                        Ditampung Kepala Unit (Draf Pengajuan Unit)
                                    </p>
                                    <p className="text-xs text-ink-600">
                                        Usulan ini sedang ditampung di tingkat Unit/Departemen. Sebagai Kepala Unit, Anda dapat mengedit rincian atau melengkapi dokumen sebelum mengajukannya ke Dekan.
                                    </p>
                                </div>
                                <div className="flex flex-wrap items-center gap-2">
                                    {pengajuan.jenis_pengajuan !== 'perbaikan' && (
                                        <TombolLink
                                            href={route('pemohon.pengajuan.edit', pengajuan.id_pengajuan)}
                                            varian="sekunder"
                                        >
                                            Edit pengajuan
                                        </TombolLink>
                                    )}
                                    <PrimaryButton
                                        type="button"
                                        disabled={belumAdaDokumen}
                                        onClick={() => setDialogKirim(true)}
                                        title={belumAdaDokumen ? 'Unggah berkas dokumen lampiran terlebih dahulu melalui Edit pengajuan' : undefined}
                                    >
                                        Ajukan resmi ke Fakultas
                                    </PrimaryButton>
                                </div>
                            </div>

                            {belumAdaDokumen && (
                                <div className="rounded-lg border border-rose-200 bg-rose-50 p-3 text-xs text-rose-800">
                                    <strong>Peringatan Dokumen Wajib:</strong>{' '}
                                    {['penghapusan', 'pengembalian'].includes(pengajuan.jenis_pengajuan)
                                        ? 'Dokumen foto fisik atau surat usulan pengembalian aset belum dilampirkan.'
                                        : pengajuan.jenis_pengajuan === 'mutasi'
                                          ? 'Dokumen persetujuan penerima atau pendukung mutasi belum dilampirkan.'
                                          : 'Dokumen permohonan atau RAB belum dilampirkan.'}{' '}
                                    Anda wajib melampirkan minimal satu berkas dokumen sebelum dapat mengirimkan usulan ini ke Dekan. Silakan klik tombol <strong>Edit pengajuan</strong> untuk mengunggah berkas.
                                </div>
                            )}
                        </div>
                    )}
                </div>
            )}

            {/* Alert Status Terkini */}
            {bannerStatus && (
                <div className="mb-6">
                    <Alert nada={bannerStatus.nada}>
                        {bannerStatus.pesan}
                    </Alert>
                </div>
            )}

            <div className="grid grid-cols-1 items-start gap-6 lg:grid-cols-12">
                {/* Kolom Kiri: Detail Isi Pengajuan (8 Kolom) */}
                <div className="space-y-6 lg:col-span-8">
                    {/* 1. Informasi Pengajuan */}
                    <Card judul="Informasi pengajuan">
                        <IsiKartu className="space-y-4">
                            <InfoList
                                item={[
                                    { label: 'Kepala Unit / Pengusul', nilai: pengajuan.pemohon.nama_lengkap },
                                    { label: 'NIP', nilai: pengajuan.pemohon.nip || '-' },
                                    {
                                        label: 'Unit kerja',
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

                    {/* 2. Rincian Item Barang / Aset */}
                    {/* 2. Rincian Item Barang / Aset */}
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
                            deskripsi={`Daftar unit aset yang dikembalikan ke Fakultas untuk tindak lanjut (${pengajuan.items.length} unit).`}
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
                                                        <div className="space-y-1">
                                                            <Badge
                                                                nada={
                                                                    it.jalur_penghapusan === 'dihapus' || it.jalur_penghapusan === 'pemusnahan'
                                                                        ? 'bahaya'
                                                                        : it.jalur_penghapusan === 'diperbaiki' || it.jalur_penghapusan === 'sharing_internal'
                                                                            ? 'info'
                                                                            : it.jalur_penghapusan === 'disimpan_gudang' || it.jalur_penghapusan === 'hibah_luar' || it.jalur_penghapusan === 'hibah'
                                                                                ? 'sukses'
                                                                                : it.jalur_penghapusan === 'dilelang' || it.jalur_penghapusan === 'penjualan_lelang' || it.jalur_penghapusan === 'penjualan'
                                                                                    ? 'peringatan'
                                                                                    : 'netral'
                                                                }
                                                            >
                                                                {{
                                                                    dihapus: 'Dihapuskan',
                                                                    pemusnahan: 'Dihapuskan',
                                                                    diperbaiki: 'Diperbaiki Fakultas',
                                                                    disimpan_gudang: 'Disimpan di Gudang',
                                                                    dilelang: 'Dilelang',
                                                                    penjualan_lelang: 'Dilelang',
                                                                    penjualan: 'Dilelang',
                                                                    sharing_internal: 'Sharing Internal UNAND',
                                                                    hibah_luar: 'Hibah Pihak Luar',
                                                                    hibah: 'Hibah Pihak Luar',
                                                                }[it.jalur_penghapusan] || it.jalur_penghapusan.replace('_', ' ')}
                                                            </Badge>
                                                            {(it.jalur_penghapusan === 'dilelang' || Number(it.nilai_penjualan) > 0) && (
                                                                <p className="text-[11px] font-semibold text-emerald-700">
                                                                    Harga Lelang: {formatRupiah(it.nilai_penjualan)}
                                                                </p>
                                                            )}
                                                        </div>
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
                    ) : (
                        <Card
                            judul={judulItem}
                            deskripsi={deskripsiItem}
                        >
                            <TabelItem pengajuan={pengajuan} />
                        </Card>
                    )}

                    {/* 3. Dokumen Terlampir (Hanya tampil untuk jenis pengajuan yang membutuhkan dokumen) */}
                    {pengajuan.jenis_pengajuan !== 'perbaikan' && (
                        <Card
                            judul="Dokumen terlampir"
                        >
                            <IsiKartu>
                                {pengajuan.dokumen.length === 0 ? (
                                    <p className="text-xs text-ink-500">
                                        Tidak ada dokumen lampiran yang diunggah pada pengajuan ini.
                                    </p>
                                ) : (
                                    <ul className="divide-y divide-line rounded-lg border border-line bg-white">
                                        {pengajuan.dokumen.map((doc) => {
                                            const ext = (doc.nama_file.split('.').pop() || '').toLowerCase();
                                            const isGambar = ['jpg', 'jpeg', 'png', 'webp', 'gif'].includes(ext);

                                            return (
                                                <li
                                                    key={doc.id_dokumen}
                                                    className="flex flex-wrap items-center justify-between gap-3 px-4 py-3 text-sm"
                                                >
                                                    <div className="flex items-center gap-3">
                                                        {isGambar ? (
                                                            <a
                                                                href={doc.url}
                                                                target="_blank"
                                                                rel="noopener noreferrer"
                                                                className="shrink-0 group"
                                                            >
                                                                <img
                                                                    src={doc.url}
                                                                    alt={doc.nama_file}
                                                                    className="h-12 w-12 rounded border border-line object-cover group-hover:opacity-90"
                                                                />
                                                            </a>
                                                        ) : (
                                                            <Badge nada="info" className="uppercase">
                                                                {ext}
                                                            </Badge>
                                                        )}
                                                        <div>
                                                            <span className="font-medium text-ink-900 block">
                                                                {doc.nama_file}
                                                            </span>
                                                            {isGambar && (
                                                                <span className="text-[11px] text-ink-500">
                                                                    Lampiran gambar ({ext.toUpperCase()})
                                                                </span>
                                                            )}
                                                        </div>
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
                                                            {isGambar ? 'Lihat foto ↗' : 'Unduh / Buka berkas ↗'}
                                                        </a>
                                                    </div>
                                                </li>
                                            );
                                        })}
                                    </ul>
                                )}
                            </IsiKartu>
                        </Card>
                    )}
                    {/* 4. Catatan Persetujuan & Verifikasi Berjenjang */}
                    {catatanTahap.length > 0 && (
                        <Card
                            judul="Catatan persetujuan & verifikasi"
                        >
                            <IsiKartu className="space-y-3">
                                {catatanTahap.map((item) => (
                                    <div
                                        key={item.tahap}
                                        className={`rounded-lg border p-3.5 text-xs leading-relaxed ${
                                            item.status === 'bahaya'
                                                ? 'border-rose-200 bg-rose-50 text-rose-900'
                                                : item.status === 'peringatan'
                                                  ? 'border-amber-200 bg-amber-50 text-amber-900'
                                                  : item.status === 'sukses'
                                                    ? 'border-brand-200 bg-brand-50 text-brand-900'
                                                    : 'border-line bg-surface text-ink-900'
                                        }`}
                                    >
                                        <p className="font-semibold">{item.tahap}</p>
                                        <p className="mt-1 whitespace-pre-wrap">{item.catatan}</p>
                                    </div>
                                ))}
                            </IsiKartu>
                        </Card>
                    )}
                </div>

                {/* Kolom Kanan: Status & Lini Masa (4 Kolom) */}
                <div className="space-y-6 lg:col-span-4">
                    {/* Ringkasan Anggaran / Usulan */}
                    <Card
                        judul={
                            pengajuan.jenis_pengajuan === 'mutasi'
                                ? 'Ringkasan mutasi'
                                : ['penghapusan', 'pengembalian'].includes(pengajuan.jenis_pengajuan)
                                  ? 'Ringkasan pengembalian aset'
                                  : 'Ringkasan usulan'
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
                                        <p className="font-semibold text-ink-900 mt-0.5">
                                            {pengajuan.mutasi_meta?.jenis_mutasi || 'Antarruangan dalam departemen/unit'}
                                        </p>
                                    </div>
                                    {pengajuan.mutasi_meta?.tanggal_mutasi && pengajuan.mutasi_meta.tanggal_mutasi !== '-' && (
                                        <div className="border-t border-line/60 pt-2 text-xs">
                                            <span className="text-ink-500">Usulan Pemindahan:</span>
                                            <p className="font-medium text-ink-900 mt-0.5">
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
                                        <span className="text-ink-500">Dasar Usulan Pengembalian:</span>
                                        <p className="font-semibold text-ink-900 mt-0.5">
                                            {dasarUsulan}
                                        </p>
                                    </div>
                                    {alasanPenghapusan && alasanPenghapusan !== '-' && (
                                        <div className="border-t border-line/60 pt-2 text-xs">
                                            <span className="text-ink-500">Alasan & Kondisi:</span>
                                            <p className="text-ink-600 mt-0.5 leading-relaxed">
                                                {alasanPenghapusan}
                                            </p>
                                        </div>
                                    )}
                                </div>
                            ) : pengajuan.jenis_pengajuan === 'perbaikan' ? (
                                <div className="rounded-lg border border-line bg-surface p-4">
                                    <p className="text-xs font-semibold uppercase tracking-wider text-ink-500">
                                        Jumlah Aset Diperbaiki
                                    </p>
                                    <p className="mt-1 text-2xl font-bold tracking-tight text-brand-700">
                                        {pengajuan.items.length} Aset
                                    </p>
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
                            <div className="flex items-center justify-between text-xs text-ink-600">
                                <span>Status Terakhir:</span>
                                <Badge nada={pengajuan.status_nada}>{pengajuan.status_label}</Badge>
                            </div>
                            <div className="flex items-center justify-between text-xs text-ink-600">
                                <span>Jenis Pengajuan:</span>
                                <Badge nada="netral">{pengajuan.jenis_label}</Badge>
                            </div>
                            <div className="flex items-center justify-between text-xs text-ink-600">
                                <span>Jumlah Item:</span>
                                <span className="font-semibold text-ink-900">{pengajuan.items.length} item</span>
                            </div>
                        </IsiKartu>
                    </Card>

                    {/* Lini Masa Pelacakan Status */}
                    <Card
                        judul="Lini masa status"
                    >
                        <IsiKartu>
                            <Timeline item={timelineItems} />
                        </IsiKartu>
                    </Card>
                </div>
            </div>

            {/* Dialog Konfirmasi Kirim Draf */}
            <ConfirmDialog
                show={dialogKirim}
                judul={
                    pengajuan.is_revisi
                        ? 'Kirim ulang usulan pengajuan?'
                        : 'Kirim pengajuan sekarang?'
                }
                pesan={
                    pengajuan.is_revisi
                        ? 'Pengajuan yang telah Anda perbaiki akan dikirimkan kembali langsung ke Dekan.'
                        : 'Setelah dikirimkan, usulan dari Ketua Departemen langsung masuk ke Dekan, lalu ke Wakil Dekan II, Kepala Kantor, Kasi Aset, dan Operator.'
                }
                labelKonfirmasi={pengajuan.is_revisi ? 'Ya, kirim ulang' : 'Ya, kirim pengajuan'}
                memproses={memproses}
                onKonfirmasi={handleKirimDraft}
                onTutup={() => setDialogKirim(false)}
            />
        </AuthenticatedLayout>
    );
}
