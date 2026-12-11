import PrimaryButton from '@/Components/PrimaryButton';
import Alert from '@/Components/ui/Alert';
import Badge from '@/Components/ui/Badge';
import Card, { IsiKartu } from '@/Components/ui/Card';
import EmptyState from '@/Components/ui/EmptyState';
import Field from '@/Components/ui/Field';
import PageHeader from '@/Components/ui/PageHeader';
import SelectInput from '@/Components/ui/SelectInput';
import TombolLink from '@/Components/ui/TombolLink';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, useForm, usePage } from '@inertiajs/react';

function FormItemFeedback({ item }) {
    const form = useForm({
        rating_kesesuaian: '5',
        rating_kualitas: '5',
        rating_kecepatan: '5',
        barang_berfungsi_baik: true,
        komentar: '',
    });

    const kirim = (e) => {
        e.preventDefault();
        form.post(route('feedback-pengadaan.store', item.id_pengajuan), {
            preserveScroll: true,
        });
    };

    return (
        <form onSubmit={kirim} className="rounded-xl border border-amber-200 bg-amber-50/30 p-4 space-y-4">
            <div className="flex flex-wrap items-start justify-between gap-2 border-b border-line/70 pb-3">
                <div>
                    <div className="flex items-center gap-2">
                        <h4 className="text-sm font-bold text-ink-900">{item.nomor_pengajuan}</h4>
                        <Badge nada="peringatan">Wajib Diisi Feedback</Badge>
                    </div>
                    <p className="mt-0.5 text-xs font-medium text-ink-800">{item.perihal}</p>
                    <p className="text-[11px] text-ink-500">
                        Tanggal pengajuan: {item.tanggal_pengajuan} • {item.unit_nama}
                    </p>
                </div>
            </div>

            {item.items?.length > 0 && (
                <div className="rounded-lg border border-line/70 bg-white p-2.5 text-xs">
                    <p className="mb-1 text-[11px] font-semibold uppercase tracking-wider text-ink-500">
                        Barang yang Diterima:
                    </p>
                    <ul className="list-disc pl-4 space-y-0.5 text-ink-700">
                        {item.items.map((b) => (
                            <li key={b.id}>
                                <strong>{b.nama_barang}</strong> ({b.jumlah} unit) — {b.kategori}
                                {b.nama_vendor && b.nama_vendor !== '-' ? ` • Vendor: ${b.nama_vendor}` : ''}
                            </li>
                        ))}
                    </ul>
                </div>
            )}

            <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                <Field label="Kesesuaian Spesifikasi (1-5)" wajib error={form.errors.rating_kesesuaian}>
                    <SelectInput
                        value={form.data.rating_kesesuaian}
                        onChange={(e) => form.setData('rating_kesesuaian', e.target.value)}
                        className="w-full text-xs"
                    >
                        <option value="5">5 — Sangat Sesuai</option>
                        <option value="4">4 — Sesuai</option>
                        <option value="3">3 — Cukup Sesuai</option>
                        <option value="2">2 — Kurang Sesuai</option>
                        <option value="1">1 — Tidak Sesuai</option>
                    </SelectInput>
                </Field>

                <Field label="Kualitas & Kondisi Fisik (1-5)" wajib error={form.errors.rating_kualitas}>
                    <SelectInput
                        value={form.data.rating_kualitas}
                        onChange={(e) => form.setData('rating_kualitas', e.target.value)}
                        className="w-full text-xs"
                    >
                        <option value="5">5 — Sangat Baik</option>
                        <option value="4">4 — Baik</option>
                        <option value="3">3 — Cukup</option>
                        <option value="2">2 — Kurang</option>
                        <option value="1">1 — Buruk</option>
                    </SelectInput>
                </Field>

                <Field label="Kecepatan Proses & Distribusi (1-5)" wajib error={form.errors.rating_kecepatan}>
                    <SelectInput
                        value={form.data.rating_kecepatan}
                        onChange={(e) => form.setData('rating_kecepatan', e.target.value)}
                        className="w-full text-xs"
                    >
                        <option value="5">5 — Sangat Cepat</option>
                        <option value="4">4 — Cepat</option>
                        <option value="3">3 — Cukup</option>
                        <option value="2">2 — Lambat</option>
                        <option value="1">1 — Sangat Lambat</option>
                    </SelectInput>
                </Field>
            </div>

            <label className="flex items-center gap-2 text-xs font-medium text-ink-800">
                <input
                    type="checkbox"
                    checked={form.data.barang_berfungsi_baik}
                    onChange={(e) => form.setData('barang_berfungsi_baik', e.target.checked)}
                    className="rounded border-line text-brand-600 focus:ring-brand-600"
                />
                Barang diterima dalam kondisi baik dan berfungsi sebagaimana mestinya
            </label>

            <Field label="Ulasan / Masukan Penerima Barang" wajib error={form.errors.komentar}>
                <textarea
                    rows={3}
                    value={form.data.komentar}
                    onChange={(e) => form.setData('komentar', e.target.value)}
                    placeholder="Tuliskan pengalaman, kondisi barang setelah diterima, atau masukan untuk pengadaan berikutnya..."
                    className="w-full rounded-lg border-line text-sm text-ink-900 placeholder:text-ink-400 focus:border-brand-600 focus:ring-brand-600"
                    required
                />
            </Field>

            <div className="flex justify-end">
                <PrimaryButton type="submit" disabled={form.processing}>
                    {form.processing ? 'Mengirim Feedback...' : 'Kirim Feedback Pengadaan'}
                </PrimaryButton>
            </div>
        </form>
    );
}

export default function FeedbackPengadaan({
    menungguFeedback = [],
    riwayatFeedback = [],
    ruteBuatPengadaan,
}) {
    const { flash } = usePage().props;

    return (
        <AuthenticatedLayout>
            <Head title="Feedback Pengadaan" />

            <PageHeader
                breadcrumb={['FTI', 'Pengadaan', 'Feedback Pengadaan']}
                judul="Feedback Penerima Barang Pengadaan"
                deskripsi="Lengkapi feedback untuk pengadaan yang telah selesai sebagai bahan evaluasi kualitas barang dan layanan sebelum mengajukan pengadaan berikutnya."
                aksi={
                    menungguFeedback.length === 0 && ruteBuatPengadaan ? (
                        <TombolLink href={ruteBuatPengadaan}>
                            + Ajukan Pengadaan Baru
                        </TombolLink>
                    ) : null
                }
            />

            <div className="space-y-6">
                {flash?.warning && <Alert nada="peringatan">{flash.warning}</Alert>}
                {flash?.status && <Alert nada="sukses">{flash.status}</Alert>}

                {/* Daftar Pengadaan Selesai yang Wajib Diisi Feedback */}
                <Card
                    judul={`Menunggu Feedback Anda (${menungguFeedback.length})`}
                    deskripsi="Pengusul wajib melengkapi seluruh feedback di bawah ini sebelum dapat mengirim pengajuan pengadaan berikutnya."
                >
                    <IsiKartu className="space-y-4">
                        {menungguFeedback.length === 0 ? (
                            <EmptyState
                                judul="Semua feedback sudah lengkap"
                                deskripsi="Tidak ada pengadaan selesai yang menunggu feedback Anda. Anda dapat langsung mengajukan pengadaan baru."
                            />
                        ) : (
                            menungguFeedback.map((item) => (
                                <FormItemFeedback key={item.id_pengajuan} item={item} />
                            ))
                        )}
                    </IsiKartu>
                </Card>

                {/* Riwayat Feedback */}
                <Card
                    judul={`Riwayat Feedback Terkirim (${riwayatFeedback.length})`}
                >
                    <IsiKartu>
                        {riwayatFeedback.length === 0 ? (
                            <p className="text-xs text-ink-500">Belum ada feedback yang pernah dikirim.</p>
                        ) : (
                            <div className="space-y-3">
                                {riwayatFeedback.map((fb) => (
                                    <div key={fb.id_feedback_pengadaan} className="rounded-xl border border-line bg-white p-3.5 text-xs">
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <div>
                                                <span className="font-bold text-ink-900">{fb.nomor_pengajuan}</span>
                                                <span className="mx-1.5 text-ink-400">•</span>
                                                <span className="text-ink-700">{fb.perihal}</span>
                                            </div>
                                            <div className="flex items-center gap-1.5">
                                                <Badge nada="sukses">Rata-rata {fb.rata_rating}/5</Badge>
                                                <Badge nada={fb.barang_berfungsi_baik ? 'info' : 'peringatan'}>
                                                    {fb.barang_berfungsi_baik ? 'Berfungsi Baik' : 'Ada Kendala'}
                                                </Badge>
                                            </div>
                                        </div>
                                        <div className="mt-1.5 flex flex-wrap gap-3 text-[11px] text-ink-600">
                                            <span>Kesesuaian: <strong>{fb.rating_kesesuaian}/5</strong></span>
                                            <span>Kualitas: <strong>{fb.rating_kualitas}/5</strong></span>
                                            <span>Kecepatan: <strong>{fb.rating_kecepatan}/5</strong></span>
                                            <span className="text-ink-400">Dikirim {fb.created_at}</span>
                                        </div>
                                        <p className="mt-2 rounded bg-surface/60 p-2 text-ink-800">{fb.komentar}</p>
                                    </div>
                                ))}
                            </div>
                        )}
                    </IsiKartu>
                </Card>
            </div>
        </AuthenticatedLayout>
    );
}
