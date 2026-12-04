import Badge from '@/Components/ui/Badge';

const LANGKAH_DISPOSISI = [
    { status: ['draft'], label: 'Pemohon / Kadep', keterangan: 'Pengajuan dibuat' },
    { status: ['diajukan'], label: 'Dekan', keterangan: 'Persetujuan umum' },
    { status: ['disetujui_dekan'], label: 'Wakil Dekan II', keterangan: 'Verifikasi & filter' },
    { status: ['disetujui_wd2'], label: 'Kepala Kantor', keterangan: 'Teruskan & konfirmasi' },
    { status: ['disetujui_kakan'], label: 'Kasi Aset', keterangan: 'Disposisi lapangan' },
    { status: ['disetujui_kasi_aset', 'disetujui_pimpinan', 'diproses'], label: 'Operator Aset', keterangan: 'Eksekusi & input data' },
    { status: ['selesai'], label: 'Selesai', keterangan: 'Pengajuan tuntas' },
];

const URUTAN_STATUS = [
    'draft',
    'diajukan',
    'disetujui_dekan',
    'disetujui_wd2',
    'disetujui_kakan',
    'disetujui_kasi_aset',
    'disetujui_pimpinan',
    'diproses',
    'selesai',
];

export default function StatusStepperPengajuan({ status, infoPenolakan = null, suratPenolakanUrl = null }) {
    if (status === 'ditolak') {
        return (
            <div className="rounded-lg border border-bahaya-200 bg-bahaya-50 p-4">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div className="flex items-start gap-3">
                        <div className="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-bahaya-600 text-xs font-bold text-white">
                            ✕
                        </div>
                        <div className="space-y-1">
                            <div className="flex flex-wrap items-center gap-2">
                                <p className="text-sm font-bold text-bahaya-900">Pengajuan Ditolak</p>
                                <Badge nada="bahaya">Ditolak</Badge>
                            </div>
                            {infoPenolakan && (
                                <p className="text-xs text-bahaya-700">
                                    Diputuskan oleh <strong>{infoPenolakan.penolak_nama}</strong> ({infoPenolakan.penolak_peran}) pada {infoPenolakan.waktu} WIB
                                </p>
                            )}
                        </div>
                    </div>

                    {suratPenolakanUrl && (
                        <a
                            href={suratPenolakanUrl}
                            target="_blank"
                            rel="noopener noreferrer"
                            className="inline-flex items-center gap-1.5 rounded-lg border border-bahaya-300 bg-white px-3 py-1.5 text-xs font-semibold text-bahaya-700 shadow-sm transition hover:bg-bahaya-100"
                        >
                            Cetak PDF Surat Penolakan ↗
                        </a>
                    )}
                </div>

                {infoPenolakan?.alasan && (
                    <div className="mt-3 rounded-md border border-bahaya-200 bg-white p-3 text-xs text-ink-900">
                        <p className="font-semibold text-bahaya-800">Alasan Penolakan:</p>
                        <p className="mt-1 whitespace-pre-wrap leading-relaxed text-ink-700">
                            {infoPenolakan.alasan}
                        </p>
                    </div>
                )}
            </div>
        );
    }

    // Normalisasi status lama disetujui_kadep ke tahap Kakan agar tetap rapi
    const statusNorm = status === 'disetujui_kadep' ? 'disetujui_kakan' : status;
    const urutan = URUTAN_STATUS.indexOf(statusNorm);

    return (
        <div className="overflow-x-auto">
            <div className="flex min-w-[600px] items-start gap-0">
                {LANGKAH_DISPOSISI.map((langkah, idx) => {
                    const indeksLangkah = URUTAN_STATUS.indexOf(langkah.status[0]);
                    const aktif = langkah.status.includes(statusNorm);
                    const selesai = urutan > indeksLangkah && !aktif;
                    const isLast = idx === LANGKAH_DISPOSISI.length - 1;

                    return (
                        <div key={idx} className="flex flex-1 flex-col items-center">
                            <div className="flex w-full items-center">
                                {idx > 0 && (
                                    <div className={`h-0.5 flex-1 ${selesai || aktif ? 'bg-brand-500' : 'bg-line'}`} />
                                )}
                                <div
                                    className={`flex h-7 w-7 shrink-0 items-center justify-center rounded-full border-2 text-xs font-bold transition-all ${
                                        aktif
                                            ? 'border-brand-600 bg-brand-600 text-white shadow-md'
                                            : selesai
                                              ? 'border-brand-400 bg-brand-100 text-brand-700'
                                              : 'border-line bg-white text-ink-400'
                                    }`}
                                >
                                    {selesai ? '✓' : idx + 1}
                                </div>
                                {!isLast && (
                                    <div className={`h-0.5 flex-1 ${selesai ? 'bg-brand-500' : 'bg-line'}`} />
                                )}
                            </div>
                            <div className="mt-1.5 px-1 text-center">
                                <p className={`text-[10px] font-semibold leading-tight ${aktif ? 'text-brand-700' : selesai ? 'text-brand-600' : 'text-ink-400'}`}>
                                    {langkah.label}
                                </p>
                                <p className="mt-0.5 text-[9px] text-ink-400 leading-tight">{langkah.keterangan}</p>
                            </div>
                        </div>
                    );
                })}
            </div>
        </div>
    );
}
