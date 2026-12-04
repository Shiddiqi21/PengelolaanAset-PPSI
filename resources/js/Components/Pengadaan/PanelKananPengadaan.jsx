import Modal from '@/Components/Modal';
import PrimaryButton from '@/Components/PrimaryButton';
import Alert from '@/Components/ui/Alert';
import Badge from '@/Components/ui/Badge';
import Card, { IsiKartu } from '@/Components/ui/Card';

function formatUkuranBerkas(bytes) {
    if (!bytes) return '0 B';
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
    return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
}

export function KartuLampiranPengadaan({
    berkasInputRef,
    lampiranBaru = [],
    dokumenTersimpan = [],
    onPilihBerkas,
    onHapusBerkasBaru,
    onHapusDokumenLama = null,
    errors = {},
}) {
    return (
        <Card
            judul="Dokumen pendukung (opsional)"
            deskripsi="Lampiran RAB/spesifikasi bersifat opsional; pengajuan sah melalui sistem disposisi elektronik."
        >
            <IsiKartu className="space-y-4">
                {dokumenTersimpan.length > 0 && (
                    <div>
                        <p className="mb-2 text-xs font-semibold uppercase tracking-wider text-ink-600">
                            Dokumen Tersimpan Saat Ini ({dokumenTersimpan.length})
                        </p>
                        <ul className="divide-y divide-line rounded-lg border border-line bg-white text-xs">
                            {dokumenTersimpan.map((doc) => (
                                <li key={doc.id_dokumen} className="flex flex-wrap items-center justify-between gap-2 p-3">
                                    <div className="flex items-center gap-2">
                                        <Badge nada="info" className="uppercase">{doc.nama_file.split('.').pop()}</Badge>
                                        <span className="font-medium text-ink-900">{doc.nama_file}</span>
                                    </div>
                                    <div className="flex items-center gap-3">
                                        <a href={doc.url} target="_blank" rel="noopener noreferrer" className="font-semibold text-brand-600 hover:underline">
                                            Lihat berkas ↗
                                        </a>
                                        {onHapusDokumenLama && (
                                            <button type="button" onClick={() => onHapusDokumenLama(doc.id_dokumen)} className="font-semibold text-bahaya-600 hover:underline">
                                                Hapus berkas
                                            </button>
                                        )}
                                    </div>
                                </li>
                            ))}
                        </ul>
                    </div>
                )}

                <input
                    type="file"
                    ref={berkasInputRef}
                    multiple
                    accept=".pdf,.jpg,.jpeg,.png"
                    onChange={onPilihBerkas}
                    className="hidden"
                    id="unggah-lampiran-pengadaan"
                />

                <label
                    htmlFor="unggah-lampiran-pengadaan"
                    className="flex cursor-pointer flex-col items-center justify-center rounded-lg border-2 border-dashed border-line bg-surface/50 p-5 text-center transition hover:border-brand-400 hover:bg-surface"
                >
                    <p className="text-sm font-medium text-ink-900">
                        <span className="font-semibold text-brand-600 underline">+ Pilih berkas pendukung (opsional)</span>
                    </p>
                    <p className="mt-1 text-xs text-ink-500">
                        Format: PDF, JPG, JPEG, PNG • Maksimal 10 MB per berkas
                    </p>
                </label>

                {errors.lampiran && <Alert nada="bahaya">{errors.lampiran}</Alert>}
                {Object.keys(errors).filter((k) => k.startsWith('lampiran.')).map((k) => (
                    <Alert key={k} nada="bahaya">{errors[k]}</Alert>
                ))}

                {lampiranBaru.length > 0 && (
                    <ul className="divide-y divide-line rounded-lg border border-line bg-white">
                        {lampiranBaru.map((file, idx) => (
                            <li key={idx} className="flex items-center justify-between gap-3 px-4 py-2.5 text-xs">
                                <div className="flex min-w-0 items-center gap-2">
                                    <Badge nada="info" className="uppercase">{file.name.split('.').pop()}</Badge>
                                    <span className="truncate font-medium text-ink-900">{file.name}</span>
                                    <span className="shrink-0 text-ink-500">({formatUkuranBerkas(file.size)})</span>
                                </div>
                                <button type="button" onClick={() => onHapusBerkasBaru(idx)} className="shrink-0 font-medium text-bahaya-600 hover:underline">
                                    Hapus
                                </button>
                            </li>
                        ))}
                    </ul>
                )}
            </IsiKartu>
        </Card>
    );
}

export function KartuAlurDisposisiPengadaan() {
    const langkah = [
        ['1. Pemohon (via Kadep / Kepala Unit)', 'Menyusun kebutuhan barang dan mengirimkan usulan secara sah di sistem.'],
        ['2. Dekan (Persetujuan Umum)', 'Mengetahui dan memberi persetujuan umum tingkat fakultas.'],
        ['3. Wakil Dekan II (Verifikasi & Filter)', 'Memverifikasi kelayakan, prioritas, dan kesesuaian pagu anggaran.'],
        ['4. Kepala Kantor (Disposisi & Revisi)', 'Meneruskan hasil disposisi WD II ke Kasi Aset & Keuangan atau konfirmasi revisi.'],
        ['5. Kasi Aset & Keuangan', 'Mendisposisikan eksekusi ke Operator Aset dan memantau pengadaan lapangan.'],
        ['6. Operator Aset', 'Mencatat input penerimaan barang, registrasi NUP, dan distribusi aset.'],
    ];

    return (
        <Card judul="Alur disposisi pengadaan">
            <IsiKartu>
                <ol className="relative space-y-3 border-l border-line pl-4 text-xs">
                    {langkah.map(([judul, ket], idx) => (
                        <li key={idx} className="relative">
                            <div className={`absolute -left-[21px] top-0.5 h-2.5 w-2.5 rounded-full ${idx === 0 ? 'bg-brand-600' : 'bg-line'}`} />
                            <p className={`font-semibold ${idx === 0 ? 'text-ink-900' : 'text-ink-700'}`}>{judul}</p>
                            <p className="mt-0.5 text-ink-500">{ket}</p>
                        </li>
                    ))}
                </ol>
            </IsiKartu>
        </Card>
    );
}

export function ModalValidasiPengadaan({ show, onClose, daftarError }) {
    return (
        <Modal show={show} onClose={onClose} maxWidth="md">
            <div className="p-6">
                <div className="flex items-start gap-3">
                    <div className="flex h-10 w-10 flex-shrink-0 items-center justify-center rounded-full bg-bahaya-100 text-bahaya-600 font-bold">
                        !
                    </div>
                    <div className="flex-1">
                        <h3 className="text-lg font-bold text-ink-900">Data pengajuan belum lengkap</h3>
                        <p className="mt-1 text-xs text-ink-600">
                            Mohon lengkapi seluruh isian wajib berikut sebelum mengirimkan pengajuan:
                        </p>
                        <ul className="mt-3 max-h-48 list-disc space-y-1 overflow-y-auto pl-4 text-xs font-medium text-bahaya-700">
                            {daftarError.map((err, idx) => (
                                <li key={idx}>{err}</li>
                            ))}
                        </ul>
                    </div>
                </div>
                <div className="mt-6 flex justify-end">
                    <PrimaryButton type="button" onClick={onClose}>
                        Perbaiki isian
                    </PrimaryButton>
                </div>
            </div>
        </Modal>
    );
}
