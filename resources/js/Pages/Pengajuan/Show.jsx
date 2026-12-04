import PrimaryButton from '@/Components/PrimaryButton';
import StatusStepperPengajuan from '@/Components/Pengajuan/StatusStepperPengajuan';
import TabelItemPengajuan from '@/Components/Pengajuan/TabelItemPengajuan';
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

export default function Show({ pengajuan, modePegawai = false }) {
    const { errors, flash } = usePage().props;
    const [dialogKirim, setDialogKirim] = useState(false);
    const [memproses, setMemproses] = useState(false);

    const totalNilaiPerolehan =
        pengajuan.total_nilai_perolehan ||
        (pengajuan.items || []).reduce((acc, it) => acc + (Number(it.harga_perolehan) || 0), 0);

    const dasarUsulan = pengajuan.penghapusan_meta?.dasar_usulan || 'Kerusakan berat / tidak ekonomis';
    const alasanPenghapusan = pengajuan.penghapusan_meta?.alasan_penghapusan || '-';

    const editRoute =
        pengajuan.jenis_pengajuan === 'mutasi'
            ? route('pemohon.mutasi.edit', pengajuan.id_pengajuan)
            : pengajuan.jenis_pengajuan === 'penghapusan'
              ? route('pemohon.penghapusan.edit', pengajuan.id_pengajuan)
              : route('pemohon.pengajuan.edit', pengajuan.id_pengajuan);

    const handleKirimPengajuan = () => {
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

    const timelineItems = (pengajuan.riwayat || []).map((r) => ({
        ikon: ['disetujui_kasi_aset', 'disetujui_pimpinan', 'selesai'].includes(r.status_baru) ? 'selesai' : 'jadwal',
        judul: `${r.pengguna_nama} (${r.pengguna_peran})`,
        detail: r.catatan,
        waktu: r.waktu,
    }));

    const judulItem = {
        pengadaan: 'Rincian kebutuhan aset',
        perbaikan: 'Detail aset yang diperbaiki',
        mutasi: 'Rincian aset & tujuan mutasi',
        penghapusan: 'Rincian aset yang dikembalikan ke Fakultas',
        pengembalian: 'Rincian aset yang dikembalikan',
    }[pengajuan.jenis_pengajuan] ?? 'Rincian item';

    const labelJenisPemohon = pengajuan.jenis_pengajuan === 'penghapusan'
        ? 'Pengembalian Aset'
        : pengajuan.jenis_label;

    const deskripsiItem = `Daftar objek pengajuan (${pengajuan.items.length} item).`;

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
                deskripsi={`Usulan ${labelJenisPemohon} • Diajukan pada ${pengajuan.tanggal_pengajuan}`}
            >
                <div className="flex flex-wrap items-center gap-2">
                    <Badge nada={pengajuan.status_nada}>{pengajuan.status_label}</Badge>
                    {pengajuan.surat_pengembalian_url && (
                        <a
                            href={pengajuan.surat_pengembalian_url}
                            target="_blank"
                            rel="noopener noreferrer"
                            className="inline-flex items-center rounded-lg border border-brand-300 bg-brand-50 px-3 py-1.5 text-xs font-semibold text-brand-800 hover:bg-brand-100"
                        >
                            Cetak PDF Surat Pengembalian ↗
                        </a>
                    )}
                    {pengajuan.surat_penolakan_url && (
                        <a
                            href={pengajuan.surat_penolakan_url}
                            target="_blank"
                            rel="noopener noreferrer"
                            className="inline-flex items-center rounded-lg border border-bahaya-300 bg-bahaya-50 px-3 py-1.5 text-xs font-semibold text-bahaya-700 hover:bg-bahaya-100"
                        >
                            Cetak PDF Surat Penolakan ↗
                        </a>
                    )}
                    <TombolLink
                        href={modePegawai ? route('pegawai.riwayat-pengajuan') : route('pemohon.pengajuan')}
                        varian="sekunder"
                    >
                        Kembali ke daftar
                    </TombolLink>
                </div>
            </PageHeader>

            {flash?.status && (
                <div className="mb-6">
                    <Alert nada="sukses">{flash.status}</Alert>
                </div>
            )}

            {errors?.status && (
                <div className="mb-6">
                    <Alert nada="bahaya">{errors.status}</Alert>
                </div>
            )}

            {/* Stepper Progres Disposisi / Kartu Penolakan */}
            {pengajuan.status !== 'draft' && (
                <div className="mb-6">
                    <Card
                        judul={pengajuan.status === 'ditolak' ? 'Status Penolakan Pengajuan' : 'Progres disposisi pengajuan'}
                        deskripsi={
                            pengajuan.status === 'ditolak'
                                ? 'Rincian keputusan penolakan resmi beserta dokumen surat penolakan PDF.'
                                : 'Alur disposisi resmi: Pemohon (Kadep) → Dekan → WD II → Kepala Kantor → Kasi Aset → Operator Aset.'
                        }
                    >
                        <IsiKartu>
                            <StatusStepperPengajuan
                                status={pengajuan.status}
                                infoPenolakan={pengajuan.info_penolakan}
                                suratPenolakanUrl={pengajuan.surat_penolakan_url}
                            />
                        </IsiKartu>
                    </Card>
                </div>
            )}

            {pengajuan.status === 'draft' && modePegawai && (
                <div className="mb-6 rounded-kartu border border-info-200 bg-info-50 p-4">
                    <p className="font-semibold text-info-900">
                        Usulan Anda Sedang Ditampung oleh Kepala Unit / Departemen
                    </p>
                    <p className="mt-1 text-xs text-info-800">
                        Usulan ini telah masuk ke meja Kepala Unit untuk ditinjau dan diajukan resmi ke Dekan.
                    </p>
                </div>
            )}

            {pengajuan.status === 'draft' && !modePegawai && (
                <div className="mb-6 rounded-kartu border border-warn-700/20 bg-warn-50 p-4">
                    {pengajuan.is_revisi ? (
                        <div className="space-y-3">
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <div>
                                    <p className="text-base font-bold text-warn-800">Pengajuan Ini Perlu Revisi</p>
                                    <p className="text-xs text-ink-600">
                                        Pejabat pemeriksa telah mengembalikan usulan ini untuk diperbaiki sebelum dikirim ulang ke Dekan.
                                    </p>
                                </div>
                                <div className="flex items-center gap-2">
                                    {pengajuan.jenis_pengajuan !== 'perbaikan' && (
                                        <TombolLink href={editRoute} varian="sekunder">
                                            Edit pengajuan
                                        </TombolLink>
                                    )}
                                    <PrimaryButton type="button" onClick={() => setDialogKirim(true)}>
                                        Kirim ulang pengajuan
                                    </PrimaryButton>
                                </div>
                            </div>

                            {pengajuan.catatan_revisi_terakhir && (
                                <div className="rounded-lg border border-warn-200 bg-white p-3.5 text-xs text-ink-900 shadow-sm">
                                    <p className="font-semibold text-warn-800">Catatan perbaikan:</p>
                                    <p className="mt-1 whitespace-pre-wrap leading-relaxed text-ink-700">
                                        {pengajuan.catatan_revisi_terakhir}
                                    </p>
                                </div>
                            )}
                        </div>
                    ) : (
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <p className="text-sm font-bold text-ink-900">Pengajuan Masih Berstatus Draf</p>
                                <p className="text-xs text-ink-600">
                                    Kirim pengajuan agar langsung masuk ke alur disposisi Dekan. Pengajuan sah tanpa kewajiban unggah surat permohonan terpisah.
                                </p>
                            </div>
                            <div className="flex items-center gap-2">
                                {pengajuan.jenis_pengajuan !== 'perbaikan' && (
                                    <TombolLink href={editRoute} varian="sekunder">
                                        Edit draf
                                    </TombolLink>
                                )}
                                <PrimaryButton type="button" onClick={() => setDialogKirim(true)}>
                                    Kirim pengajuan
                                </PrimaryButton>
                            </div>
                        </div>
                    )}
                </div>
            )}

            <div className="grid grid-cols-1 gap-6 lg:grid-cols-12">
                <div className="space-y-6 lg:col-span-8">
                    <Card judul="Informasi pengajuan" deskripsi="Detail pemohon, unit kerja, dan alasan pengajuan.">
                        <IsiKartu className="space-y-4">
                            <InfoList
                                item={[
                                    { label: 'Nomor pengajuan', nilai: pengajuan.nomor_pengajuan },
                                    { label: 'Jenis pengajuan', nilai: labelJenisPemohon },
                                    { label: 'Pemohon', nilai: pengajuan.pemohon.nama_lengkap },
                                    { label: 'Unit kerja', nilai: pengajuan.pemohon.unit_nama },
                                    { label: 'Tanggal pengajuan', nilai: pengajuan.tanggal_pengajuan },
                                ]}
                            />
                            <div className="rounded-lg border border-line bg-surface p-3.5">
                                <p className="text-xs font-semibold uppercase tracking-wider text-ink-500">
                                    Keterangan & Dasar Kebutuhan
                                </p>
                                <pre className="mt-2 whitespace-pre-wrap font-sans text-sm leading-relaxed text-ink-900">
                                    {pengajuan.keterangan}
                                </pre>
                            </div>
                        </IsiKartu>
                    </Card>

                    <Card judul={judulItem} deskripsi={deskripsiItem}>
                        <TabelItemPengajuan
                            pengajuan={pengajuan}
                            totalNilaiPerolehan={totalNilaiPerolehan}
                            dasarUsulan={dasarUsulan}
                        />
                    </Card>

                    <Card judul="Dokumen pendukung (opsional)" deskripsi="Lampiran tambahan seperti RAB atau foto kondisi (tidak diwajibkan).">
                        <IsiKartu>
                            {pengajuan.dokumen.length === 0 ? (
                                <p className="text-xs text-ink-500">
                                    Tidak ada dokumen lampiran tambahan pada pengajuan ini.
                                </p>
                            ) : (
                                <ul className="divide-y divide-line rounded-lg border border-line">
                                    {pengajuan.dokumen.map((doc) => (
                                        <li key={doc.id_dokumen} className="flex items-center justify-between px-3.5 py-2.5 text-xs">
                                            <div>
                                                <p className="font-semibold text-ink-900">{doc.nama_file}</p>
                                                <p className="text-[11px] text-ink-500">
                                                    Diunggah oleh {doc.pengunggah} • {doc.tanggal_unggah}
                                                </p>
                                            </div>
                                            <a
                                                href={doc.url}
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                className="font-semibold text-brand-600 hover:underline"
                                            >
                                                Buka / Unduh ↗
                                            </a>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </IsiKartu>
                    </Card>
                </div>

                <div className="space-y-6 lg:col-span-4">
                    <Card
                        judul={
                            pengajuan.jenis_pengajuan === 'mutasi'
                                ? 'Ringkasan mutasi'
                                : pengajuan.jenis_pengajuan === 'penghapusan'
                                  ? 'Ringkasan pengembalian aset'
                                  : 'Ringkasan usulan'
                        }
                    >
                        <IsiKartu className="space-y-3">
                            {pengajuan.jenis_pengajuan === 'mutasi' ? (
                                <div className="rounded-lg border border-line bg-surface p-4 space-y-2">
                                    <p className="text-[10px] font-semibold uppercase tracking-wider text-ink-500">Jumlah Unit Dimutasi</p>
                                    <p className="text-xl font-bold text-brand-700">{pengajuan.items.length} Unit Aset</p>
                                    <p className="text-xs text-ink-700">{pengajuan.mutasi_meta?.jenis_mutasi || 'Antarruangan dalam fakultas'}</p>
                                </div>
                            ) : pengajuan.jenis_pengajuan === 'penghapusan' ? (
                                <div className="rounded-lg border border-line bg-surface p-4 space-y-2">
                                    <p className="text-[10px] font-semibold uppercase tracking-wider text-ink-500">Total Nilai Perolehan / Buku</p>
                                    <p className="text-xl font-bold text-brand-700">{formatRupiah(totalNilaiPerolehan)}</p>
                                    <p className="text-xs text-ink-600">Dasar: {dasarUsulan}</p>
                                    {alasanPenghapusan && alasanPenghapusan !== '-' && (
                                        <p className="text-xs text-ink-500">{alasanPenghapusan}</p>
                                    )}
                                </div>
                            ) : pengajuan.jenis_pengajuan === 'perbaikan' ? (
                                <div className="rounded-lg border border-line bg-surface p-4">
                                    <p className="text-xs font-semibold uppercase tracking-wider text-ink-500">Jumlah Aset Diperbaiki</p>
                                    <p className="mt-1 text-2xl font-bold text-brand-700">{pengajuan.items.length} Aset</p>
                                </div>
                            ) : (
                                <div className="rounded-lg border border-line bg-surface p-4">
                                    <p className="text-xs font-semibold uppercase tracking-wider text-ink-500">Total Estimasi Usulan</p>
                                    <p className="mt-1 text-2xl font-bold text-brand-700">{formatRupiah(pengajuan.total_estimasi)}</p>
                                </div>
                            )}

                            <div className="flex items-center justify-between text-xs text-ink-600">
                                <span>Status Terakhir:</span>
                                <Badge nada={pengajuan.status_nada}>{pengajuan.status_label}</Badge>
                            </div>
                            <div className="flex items-center justify-between text-xs text-ink-600">
                                <span>Jenis Pengajuan:</span>
                                <Badge nada="netral">{labelJenisPemohon}</Badge>
                            </div>
                        </IsiKartu>
                    </Card>

                    <Card judul="Lini masa disposisi" deskripsi="Jejak persetujuan & catatan pejabat.">
                        <IsiKartu>
                            <Timeline item={timelineItems} />
                        </IsiKartu>
                    </Card>
                </div>
            </div>

            <ConfirmDialog
                show={dialogKirim}
                onTutup={() => setDialogKirim(false)}
                onKonfirmasi={handleKirimPengajuan}
                judul="Kirim pengajuan ke Dekan?"
                pesan="Setelah dikirim, usulan akan masuk ke antrean persetujuan umum Dekan dan mengikuti alur disposisi resmi fakultas."
                labelKonfirmasi={memproses ? 'Mengirim...' : 'Ya, kirim pengajuan'}
                memproses={memproses}
            />
        </AuthenticatedLayout>
    );
}
