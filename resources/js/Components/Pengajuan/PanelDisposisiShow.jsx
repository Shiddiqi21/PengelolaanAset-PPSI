import DangerButton from '@/Components/DangerButton';
import PrimaryButton from '@/Components/PrimaryButton';
import StatusStepperPengajuan from '@/Components/Pengajuan/StatusStepperPengajuan';
import TabelItemPengajuan from '@/Components/Pengajuan/TabelItemPengajuan';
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

function formatRupiah(angka) {
    if (!angka || angka === 0) return 'Rp 0';
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: 0,
        maximumFractionDigits: 0,
    }).format(angka);
}

export default function PanelDisposisiShow({
    pengajuan,
    dapatDiputuskan,
    judulHalaman,
    breadcrumb,
    kembaliHref,
    prosesRoute,
    opsiKeputusan,
    pesanNonAktif,
}) {
    const defaultKeputusan = opsiKeputusan[0]?.nilai ?? 'setujui';
    const { data, setData, post, processing, errors } = useForm({
        keputusan: defaultKeputusan,
        catatan: '',
    });

    const totalNilaiPerolehan =
        pengajuan.total_nilai_perolehan ||
        (pengajuan.items || []).reduce((acc, it) => acc + (Number(it.harga_perolehan) || 0), 0);

    const timelineItems = (pengajuan.riwayat || []).map((r) => ({
        ikon: ['disetujui_kasi_aset', 'disetujui_pimpinan', 'selesai'].includes(r.status_baru) ? 'selesai' : 'jadwal',
        judul: `${r.pengguna_nama} (${r.pengguna_peran})`,
        detail: r.catatan,
        waktu: r.waktu,
    }));

    const handleSubmit = (e) => {
        e.preventDefault();
        post(prosesRoute, { preserveScroll: true });
    };

    const opsiAktif = opsiKeputusan.find((o) => o.nilai === data.keputusan);

    return (
        <AuthenticatedLayout>
            <Head title={`${judulHalaman} — ${pengajuan.nomor_pengajuan}`} />

            <PageHeader
                breadcrumb={breadcrumb}
                judul={pengajuan.nomor_pengajuan}
                deskripsi={`Usulan ${pengajuan.jenis_label} • ${pengajuan.pemohon.nama_lengkap} (${pengajuan.pemohon.unit_nama})`}
            >
                <div className="flex flex-wrap items-center gap-2">
                    <Badge nada={pengajuan.status_nada}>{pengajuan.status_label}</Badge>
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
                    <TombolLink href={kembaliHref} varian="sekunder">
                        Kembali ke daftar
                    </TombolLink>
                </div>
            </PageHeader>

            <div className="mb-6">
                <Card judul="Alur disposisi pengajuan" deskripsi="Posisi pengajuan pada alur disposisi atas-ke-bawah FTI UNAND.">
                    <IsiKartu>
                        <StatusStepperPengajuan
                            status={pengajuan.status}
                            infoPenolakan={pengajuan.info_penolakan}
                            suratPenolakanUrl={pengajuan.surat_penolakan_url}
                        />
                    </IsiKartu>
                </Card>
            </div>

            <div className="grid grid-cols-1 gap-6 lg:grid-cols-12">
                <div className="space-y-6 lg:col-span-8">
                    <Card judul="Informasi pengajuan" deskripsi="Identitas usulan dan keterangan lengkap dari pemohon.">
                        <IsiKartu className="space-y-4">
                            <InfoList
                                item={[
                                    { label: 'Nomor pengajuan', nilai: pengajuan.nomor_pengajuan },
                                    { label: 'Jenis pengajuan', nilai: pengajuan.jenis_label },
                                    { label: 'Pemohon / Kepala Unit', nilai: pengajuan.pemohon.nama_lengkap },
                                    { label: 'Unit kerja', nilai: pengajuan.pemohon.unit_nama },
                                    { label: 'Tanggal pengajuan', nilai: pengajuan.tanggal_pengajuan },
                                ]}
                            />
                            <div className="rounded-lg border border-line bg-surface p-3.5 text-xs">
                                <p className="font-semibold uppercase tracking-wider text-ink-500">Keterangan & Perihal</p>
                                <pre className="mt-1.5 whitespace-pre-wrap font-sans text-sm leading-relaxed text-ink-900">
                                    {pengajuan.keterangan}
                                </pre>
                            </div>
                        </IsiKartu>
                    </Card>

                    <Card
                        judul="Rincian barang / aset"
                        deskripsi={`Total ${pengajuan.items.length} item yang diajukan.`}
                    >
                        <TabelItemPengajuan
                            pengajuan={pengajuan}
                            totalNilaiPerolehan={totalNilaiPerolehan}
                            dasarUsulan={pengajuan.penghapusan_meta?.dasar_usulan || '-'}
                        />
                    </Card>

                    <Card judul="Dokumen pendukung (opsional)" deskripsi="Lampiran tambahan bila disertakan oleh pemohon.">
                        <IsiKartu>
                            {pengajuan.dokumen.length === 0 ? (
                                <p className="text-xs text-ink-500">
                                    Tidak ada dokumen tambahan diunggah (pengajuan sah melalui sistem disposisi elektronik).
                                </p>
                            ) : (
                                <ul className="divide-y divide-line rounded-lg border border-line">
                                    {pengajuan.dokumen.map((doc) => (
                                        <li key={doc.id_dokumen} className="flex items-center justify-between px-3 py-2 text-xs">
                                            <span className="font-medium text-ink-900">{doc.nama_file}</span>
                                            <a href={doc.url} target="_blank" rel="noopener noreferrer" className="font-semibold text-brand-600 hover:underline">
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
                    {!['mutasi', 'penghapusan', 'perbaikan'].includes(pengajuan.jenis_pengajuan) && (
                        <Card judul="Ringkasan nilai">
                            <IsiKartu>
                                <div className="rounded-lg border border-line bg-surface p-4">
                                    <p className="text-xs font-semibold uppercase tracking-wider text-ink-500">Total Estimasi Usulan</p>
                                    <p className="mt-1 text-2xl font-bold text-brand-700">{formatRupiah(pengajuan.total_estimasi)}</p>
                                </div>
                            </IsiKartu>
                        </Card>
                    )}

                    <Card judul="Keputusan disposisi" deskripsi={judulHalaman}>
                        <IsiKartu>
                            {dapatDiputuskan ? (
                                <form onSubmit={handleSubmit} className="space-y-4">
                                    <Field label="Pilih Keputusan" error={errors.keputusan} required>
                                        <div className="space-y-2">
                                            {opsiKeputusan.map((opsi) => (
                                                <label
                                                    key={opsi.nilai}
                                                    className={`flex cursor-pointer items-start gap-2.5 rounded-lg border p-3 text-xs transition ${
                                                        data.keputusan === opsi.nilai
                                                            ? 'border-brand-600 bg-brand-50/50'
                                                            : 'border-line bg-white hover:bg-surface'
                                                    }`}
                                                >
                                                    <input
                                                        type="radio"
                                                        name="keputusan"
                                                        value={opsi.nilai}
                                                        checked={data.keputusan === opsi.nilai}
                                                        onChange={(e) => setData('keputusan', e.target.value)}
                                                        className="mt-0.5 text-brand-600 focus:ring-brand-600"
                                                    />
                                                    <div>
                                                        <p className="font-semibold text-ink-900">{opsi.label}</p>
                                                        <p className="text-[11px] text-ink-500">{opsi.keterangan}</p>
                                                    </div>
                                                </label>
                                            ))}
                                        </div>
                                    </Field>

                                    <Field
                                        label={opsiAktif?.wajibCatatan ? 'Catatan / Alasan (Wajib)' : 'Catatan Disposisi (Opsional)'}
                                        error={errors.catatan}
                                        required={opsiAktif?.wajibCatatan}
                                    >
                                        <textarea
                                            rows={4}
                                            value={data.catatan}
                                            onChange={(e) => setData('catatan', e.target.value)}
                                            placeholder="Tuliskan arahan disposisi, catatan revisi, atau alasan penolakan..."
                                            className="w-full rounded-lg border-line text-sm text-ink-900 focus:border-brand-600 focus:ring-brand-600"
                                        />
                                    </Field>

                                    <div className="flex justify-end">
                                        {data.keputusan === 'tolak' ? (
                                            <DangerButton type="submit" disabled={processing}>
                                                {processing ? 'Memproses...' : 'Tolak Pengajuan'}
                                            </DangerButton>
                                        ) : (
                                            <PrimaryButton type="submit" disabled={processing}>
                                                {processing ? 'Menyimpan...' : 'Simpan Keputusan'}
                                            </PrimaryButton>
                                        )}
                                    </div>
                                </form>
                            ) : (
                                <Alert nada="info">
                                    {pesanNonAktif || 'Pengajuan ini tidak sedang berada di tahap disposisi Anda atau sudah diproses.'}
                                </Alert>
                            )}
                        </IsiKartu>
                    </Card>

                    <Card judul="Riwayat disposisi">
                        <IsiKartu>
                            <Timeline item={timelineItems} />
                        </IsiKartu>
                    </Card>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
