import Badge from '@/Components/ui/Badge';
import Field from '@/Components/ui/Field';
import { useState } from 'react';

export default function PilihanTindakanTeknisiBertahap({
    item,
    form,
    isPemeliharaan = false,
    prefixId = 'perbaikan',
    butuhKeterangan,
    butuhBukti,
    ciutkanAksi = false,
    onFokusKebutuhanBarang,
}) {
    const [bukaPenutupan, setBukaPenutupan] = useState(
        ['tidak_dapat_diperbaiki', 'dibatalkan'].includes(form.data.aksi)
    );

    const terkunciTotal = item.bisa_diproses === false;
    const belumJadwal = isPemeliharaan && item.bisa_dikerjakan === false;
    const jalur = item.jalur_pengerjaan ?? null; // null | 'internal' | 'vendor'
    const punyaVendor = Boolean(item.id_vendor || item.nama_vendor);
    const adaBarangMenghalangi = (item.kebutuhan_barang ?? []).some((kb) => kb.menghalangi_selesai);
    const perluAlasan = butuhKeterangan(form.data.aksi);
    const perluFile = butuhBukti(form.data.aksi);

    const nadaClass = (nada) => {
        if (nada === 'sukses') return 'border-brand-500 bg-brand-50/60';
        if (nada === 'peringatan') return 'border-amber-500 bg-amber-50/60';
        if (nada === 'bahaya') return 'border-rose-500 bg-rose-50/60';
        return 'border-info-500 bg-info-50/60';
    };

    const opsiTahapUtama = [];
    if (jalur === null) {
        const bolehMulaiPeriksa = isPemeliharaan
            ? item.status === 'ditugaskan' || item.status === 'terjadwal'
            : item.status_perbaikan === 'ditugaskan';

        if (bolehMulaiPeriksa) {
            opsiTahapUtama.push({
                value: 'mulai_pemeriksaan',
                label: 'Mulai Pemeriksaan',
                sub: 'Catat pemeriksaan awal kondisi aset sebelum memilih jalur pengerjaan.',
                nada: 'info',
            });
        }
        opsiTahapUtama.push(
            {
                value: 'kerjakan_sendiri',
                label: 'Kerjakan Sendiri (Jalur Internal)',
                sub: isPemeliharaan
                    ? 'Pemeliharaan dilaksanakan langsung oleh teknisi internal.'
                    : 'Perbaikan dilaksanakan langsung oleh teknisi internal.',
                nada: 'info',
                disabled: belumJadwal,
            },
            {
                value: 'butuh_vendor',
                label: 'Butuh Bantuan Vendor',
                sub: 'Wajib isi alasan & unggah bukti; diteruskan ke Kasi Aset untuk pemilihan vendor.',
                nada: 'peringatan',
            }
        );
    } else if (jalur === 'internal') {
        opsiTahapUtama.push(
            {
                value: 'kerjakan_sendiri',
                label: isPemeliharaan ? 'Lanjutkan Pemeliharaan' : 'Kerjakan Perbaikan',
                sub: 'Simpan progres pengerjaan pada jalur internal.',
                nada: 'info',
                disabled: belumJadwal,
            },
            {
                value: 'butuh_pengadaan',
                label: 'Butuh Pengadaan Barang',
                sub: 'Khusus jalur internal: ajukan pengadaan barang/suku cadang ke Kasi Aset.',
                nada: 'peringatan',
            },
            {
                value: 'selesai',
                label: 'Selesai Dikerjakan',
                sub: adaBarangMenghalangi
                    ? 'Terkunci sampai seluruh kebutuhan barang tersedia atau ditolak.'
                    : belumJadwal
                      ? 'Menunggu tanggal jadwal pelaksanaan tiba.'
                      : 'Tandai pekerjaan selesai beserta hasil realisasi.',
                nada: 'sukses',
                disabled: adaBarangMenghalangi || belumJadwal,
            }
        );
    } else if (jalur === 'vendor' && punyaVendor) {
        opsiTahapUtama.push(
            {
                value: 'lanjutkan_vendor',
                label: isPemeliharaan ? 'Lanjutkan Pemeliharaan Bersama Vendor' : 'Lanjutkan Perbaikan Bersama Vendor',
                sub: `Perbarui progres pendampingan pekerjaan bersama ${item.nama_vendor}.`,
                nada: 'info',
                disabled: belumJadwal,
            },
            {
                value: 'selesai',
                label: 'Selesai Dikerjakan',
                sub: adaBarangMenghalangi
                    ? 'Terkunci sampai seluruh kebutuhan barang tambahan tersedia atau ditolak.'
                    : belumJadwal
                      ? 'Menunggu tanggal jadwal pelaksanaan tiba.'
                      : 'Tandai pekerjaan bersama vendor telah tuntas.',
                nada: 'sukses',
                disabled: adaBarangMenghalangi || belumJadwal,
            }
        );
    }

    const opsiPenutupan = [
        ...(!isPemeliharaan
            ? [
                  {
                      value: 'tidak_dapat_diperbaiki',
                      label: 'Tidak Dapat Diperbaiki',
                      sub: 'Teruskan ke Kasi Aset dengan alasan teknis.',
                      nada: 'bahaya',
                  },
              ]
            : []),
        {
            value: 'dibatalkan',
            label: 'Batalkan Pekerjaan',
            sub: 'Hentikan tugas dengan alasan tercatat.',
            nada: 'bahaya',
        },
    ];

    const labelAlasan = {
        butuh_vendor: 'Alasan Kebutuhan Bantuan Vendor (Wajib)',
        butuh_pengadaan: 'Keterangan Kebutuhan Pengadaan Barang (Wajib)',
        tidak_dapat_diperbaiki: 'Alasan Aset Tidak Dapat Diperbaiki (Wajib)',
        dibatalkan: 'Alasan Pembatalan Pekerjaan (Wajib)',
    }[form.data.aksi] ?? 'Keterangan Tambahan';

    const tanggalPengajuanMenunggu = isPemeliharaan ? item.tanggal_jadwal : item.tanggal_mulai;

    return (
        <div className="space-y-4">
            {/* 1. Ringkasan Jalur Pengerjaan Saat Ini */}
            <div className="rounded-lg border border-line bg-surface/60 p-3 text-xs space-y-1">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <span className="font-bold text-ink-900">
                        {jalur === null && 'Tahap 1 — Pemeriksaan & Pemilihan Jalur Pengerjaan'}
                        {jalur === 'internal' && 'Tahap 2 — Dikerjakan oleh Teknisi Internal'}
                        {jalur === 'vendor' && !punyaVendor && 'Tahap 3 — Membutuhkan Bantuan Vendor (Menunggu Kasi)'}
                        {jalur === 'vendor' && punyaVendor && `Tahap 3 — Bersama Vendor: ${item.nama_vendor}`}
                    </span>
                    <Badge nada={jalur === 'vendor' ? 'info' : jalur === 'internal' ? 'sukses' : 'netral'}>
                        {jalur === 'vendor' ? 'Jalur Vendor (PIC Internal)' : jalur === 'internal' ? 'Jalur Internal' : 'Belum Pilih Jalur'}
                    </Badge>
                </div>
                <p className="text-[11px] text-ink-600">
                    {jalur === null && 'Pilih apakah pekerjaan dapat ditangani sendiri oleh teknisi internal atau membutuhkan bantuan vendor.'}
                    {jalur === 'internal' && 'Jalur pengerjaan internal aktif. Pilihan bantuan vendor disembunyikan.'}
                    {jalur === 'vendor' && !punyaVendor && 'Permintaan bantuan vendor sedang diproses Kasi Aset untuk pemilihan vendor.'}
                    {jalur === 'vendor' && punyaVendor && 'Anda tetap menjadi PIC internal. Kebutuhan komponen tambahan diajukan melalui panel Ajukan Barang Tambahan di bawah.'}
                </p>
            </div>

            {item.catatan_kasi && (
                <div className="rounded-lg border border-brand-200 bg-brand-50/70 p-3 text-xs text-brand-900">
                    <p className="font-semibold">Arahan / Keputusan Kasi Aset:</p>
                    <p className="mt-1 whitespace-pre-wrap">{item.catatan_kasi}</p>
                </div>
            )}

            {/* 2. Kartu Menunggu Keputusan Kasi Aset (menyembunyikan tombol berulang) */}
            {terkunciTotal && (
                <div className="rounded-lg border border-amber-200 bg-amber-50 p-3.5 text-xs text-amber-900 space-y-1.5">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <p className="font-bold">Menunggu Tindak Lanjut / Keputusan Kasi Aset</p>
                        {tanggalPengajuanMenunggu && (
                            <span className="text-[11px] font-medium text-amber-800">
                                Diajukan / Jadwal: {tanggalPengajuanMenunggu}
                            </span>
                        )}
                    </div>
                    {item.jenis_tindak_lanjut_label && (
                        <p>
                            Permintaan: <strong className="font-semibold">{item.jenis_tindak_lanjut_label}</strong>
                        </p>
                    )}
                    {item.alasan_tindak_lanjut && (
                        <p className="whitespace-pre-wrap text-amber-800">Ringkasan: {item.alasan_tindak_lanjut}</p>
                    )}
                    {item.bukti_url && (
                        <a
                            href={item.bukti_url}
                            target="_blank"
                            rel="noopener noreferrer"
                            className="inline-flex items-center gap-1 font-semibold text-brand-700 hover:underline pt-0.5"
                        >
                            Lihat bukti yang telah dikirim ↗
                        </a>
                    )}
                    <p className="text-[11px] text-amber-800 pt-1">
                        Tindakan lanjutan akan tampil otomatis setelah Kasi Aset memberikan keputusan.
                    </p>
                </div>
            )}

            {!terkunciTotal && belumJadwal && (
                <div className="rounded-lg border border-peringatan-200 bg-peringatan-50 p-3 text-xs text-peringatan-800 space-y-1">
                    <p className="font-semibold">Jadwal pelaksanaan: {item.tanggal_jadwal}</p>
                    <p>
                        Anda dapat memulai pemeriksaan awal atau mengajukan bantuan vendor, namun pengerjaan mandiri dan penyelesaian baru terbuka pada tanggal jadwal.
                    </p>
                </div>
            )}

            {(form.errors.status || form.errors.aksi || form.errors._aksi_resolved) && (
                <div className="rounded-lg border border-bahaya-200 bg-bahaya-50 p-3 text-xs font-medium text-bahaya-700">
                    {form.errors.status || form.errors.aksi || form.errors._aksi_resolved}
                </div>
            )}

            {/* 3. Progressive Disclosure: ciutkan aksi utama saat form kebutuhan barang dibuka */}
            {!terkunciTotal && ciutkanAksi ? (
                <div className="rounded-lg border border-dashed border-brand-300 bg-brand-50/40 px-3.5 py-2.5 text-xs text-brand-900">
                    Formulir kebutuhan barang tambahan sedang dibuka di bawah. Tutup atau kirim formulir untuk kembali memilih tindakan pekerjaan.
                </div>
            ) : (
                !terkunciTotal && (
                    <>
                        {opsiTahapUtama.length > 0 && (
                            <Field label="Tindakan Sesuai Tahap Saat Ini" htmlFor={`aksi_${prefixId}`}>
                                <div className="grid grid-cols-1 gap-2 sm:grid-cols-2">
                                    {opsiTahapUtama.map((opt) => {
                                        const disabled = Boolean(opt.disabled);
                                        return (
                                            <label
                                                key={opt.value}
                                                className={`flex items-start gap-2.5 rounded-lg border p-3 transition ${
                                                    disabled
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
                                                    disabled={disabled}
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

                                    {jalur === 'vendor' && punyaVendor && onFokusKebutuhanBarang && (
                                        <button
                                            type="button"
                                            onClick={onFokusKebutuhanBarang}
                                            className="flex items-start gap-2.5 rounded-lg border border-dashed border-amber-400 bg-amber-50/40 p-3 text-left transition hover:bg-amber-50"
                                        >
                                            <div>
                                                <p className="text-sm font-semibold text-amber-900">+ Ajukan Kebutuhan Barang Tambahan</p>
                                                <p className="text-[11px] text-amber-800">
                                                    Pilih penyedia Vendor atau Pengadaan Fakultas melalui panel di bawah.
                                                </p>
                                            </div>
                                        </button>
                                    )}
                                </div>
                            </Field>
                        )}

                        {/* Bagian kendala / pembatalan diciutkan secara default */}
                        <div className="rounded-lg border border-line bg-surface/30 px-3 py-2">
                            <button
                                type="button"
                                onClick={() => setBukaPenutupan((v) => !v)}
                                className="flex w-full items-center justify-between text-xs font-semibold text-ink-700 hover:text-brand-700"
                            >
                                <span>Opsi Kendala / Pembatalan Pekerjaan</span>
                                <span>{bukaPenutupan ? '▾' : '▸'}</span>
                            </button>

                            {bukaPenutupan && (
                                <div className="mt-2.5 grid grid-cols-1 gap-2 sm:grid-cols-2">
                                    {opsiPenutupan.map((opt) => (
                                        <label
                                            key={opt.value}
                                            className={`flex cursor-pointer items-start gap-2.5 rounded-lg border bg-white p-2.5 transition ${
                                                form.data.aksi === opt.value ? nadaClass(opt.nada) : 'border-line hover:bg-surface'
                                            }`}
                                        >
                                            <input
                                                type="radio"
                                                name={`aksi_${prefixId}`}
                                                value={opt.value}
                                                checked={form.data.aksi === opt.value}
                                                onChange={(e) => form.setData('aksi', e.target.value)}
                                                className="mt-0.5 text-brand-600 focus:ring-brand-600"
                                            />
                                            <div>
                                                <p className="text-xs font-semibold text-ink-900">{opt.label}</p>
                                                <p className="text-[11px] text-ink-500">{opt.sub}</p>
                                            </div>
                                        </label>
                                    ))}
                                </div>
                            )}
                        </div>

                        <Field
                            label="Hasil Pemeriksaan Fisik Aset"
                            htmlFor={`hasil_pemeriksaan_${prefixId}`}
                            error={form.errors.hasil_pemeriksaan}
                        >
                            <textarea
                                id={`hasil_pemeriksaan_${prefixId}`}
                                rows={3}
                                className="block w-full rounded-lg border-line text-sm text-ink-900 placeholder:text-ink-400 focus:border-brand-600 focus:ring-brand-600"
                                value={form.data.hasil_pemeriksaan}
                                onChange={(e) => form.setData('hasil_pemeriksaan', e.target.value)}
                                placeholder="Catat hasil pemeriksaan fisik komponen dan temuan..."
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
                                    required
                                    className="block w-full rounded-lg border-line text-sm text-ink-900 placeholder:text-ink-400 focus:border-brand-600 focus:ring-brand-600"
                                    value={form.data.alasan_tindak_lanjut}
                                    onChange={(e) => form.setData('alasan_tindak_lanjut', e.target.value)}
                                    placeholder="Jelaskan secara rinci kebutuhan atau alasan teknis..."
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
                                    <input
                                        id={`bukti_pemeriksaan_${prefixId}`}
                                        type="file"
                                        accept=".jpg,.jpeg,.png,.webp,.pdf"
                                        required={perluFile && !item.bukti_url}
                                        onChange={(e) => form.setData('bukti_pemeriksaan', e.target.files?.[0] ?? null)}
                                        className="block w-full text-xs text-ink-700 file:mr-3 file:rounded-lg file:border-0 file:bg-brand-50 file:px-3 file:py-2 file:text-xs file:font-semibold file:text-brand-700 hover:file:bg-brand-100"
                                    />
                                </div>
                            </Field>
                        )}
                    </>
                )
            )}
        </div>
    );
}
