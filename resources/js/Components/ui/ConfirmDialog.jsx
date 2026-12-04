import DangerButton from '@/Components/DangerButton';
import Modal from '@/Components/Modal';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';

/**
 * Dialog pop-up konfirmasi sebelum aksi penting (nonaktifkan, hapus, setujui, kirim pengajuan, verifikasi).
 * nada: 'normal' | 'sukses' | 'peringatan' | 'bahaya'
 */
export default function ConfirmDialog({
    show,
    buka,
    judul,
    pesan,
    rincian = null,
    children = null,
    labelKonfirmasi = 'Ya, Lanjutkan',
    labelBatal = 'Batal',
    nada = 'normal',
    memproses = false,
    onKonfirmasi,
    onTutup,
}) {
    const tampil = Boolean(show ?? buka);
    const isBahaya = nada === 'bahaya';
    const isPeringatan = nada === 'peringatan';
    const Tombol = isBahaya ? DangerButton : PrimaryButton;

    const tema = isBahaya
        ? {
              strip: 'from-red-600 via-red-500 to-rose-500',
              badgeBg: 'bg-bahaya-100 text-bahaya-700 ring-8 ring-red-50',
              badgeLabel: 'Tindakan Kritis / Permanen',
              badgePill: 'bg-red-50 text-bahaya-700 border-red-200',
              boxBg: 'bg-red-50/60 border-red-100 text-ink-900',
          }
        : isPeringatan
          ? {
                strip: 'from-amber-500 via-amber-400 to-yellow-500',
                badgeBg: 'bg-peringatan-100 text-peringatan-700 ring-8 ring-amber-50',
                badgeLabel: 'Perlu Perhatian',
                badgePill: 'bg-amber-50 text-peringatan-700 border-amber-200',
                boxBg: 'bg-amber-50/60 border-amber-100 text-ink-900',
            }
          : {
                strip: 'from-brand-700 via-brand-600 to-emerald-500',
                badgeBg: 'bg-brand-100 text-brand-700 ring-8 ring-brand-50',
                badgeLabel: 'Konfirmasi Tindakan Sistem',
                badgePill: 'bg-brand-50 text-brand-700 border-brand-100',
                boxBg: 'bg-brand-50/50 border-brand-100 text-ink-900',
            };

    return (
        <Modal show={tampil} onClose={memproses ? () => {} : onTutup} maxWidth="md">
            <div className="relative overflow-hidden rounded-xl bg-surface">
                {/* Garis aksen tema FTI di bagian atas pop-up */}
                <div className={`h-1.5 w-full bg-gradient-to-r ${tema.strip}`} />

                <div className="p-6">
                    <div className="flex items-start gap-4">
                        <div
                            className={`flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl transition-transform ${tema.badgeBg}`}
                        >
                            {isBahaya ? (
                                <svg className="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth={2}>
                                    <path
                                        strokeLinecap="round"
                                        strokeLinejoin="round"
                                        d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z"
                                    />
                                </svg>
                            ) : isPeringatan ? (
                                <svg className="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth={2}>
                                    <path
                                        strokeLinecap="round"
                                        strokeLinejoin="round"
                                        d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"
                                    />
                                </svg>
                            ) : (
                                <svg className="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth={2}>
                                    <path
                                        strokeLinecap="round"
                                        strokeLinejoin="round"
                                        d="M9 12.75L11.25 15 15 9.75m-3-7.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285z"
                                    />
                                </svg>
                            )}
                        </div>

                        <div className="min-w-0 flex-1">
                            <span
                                className={`inline-flex items-center rounded-full border px-2.5 py-0.5 text-[11px] font-semibold tracking-wide uppercase ${tema.badgePill}`}
                            >
                                {tema.badgeLabel}
                            </span>
                            <h2 className="mt-1.5 text-lg font-bold text-ink-900">{judul}</h2>
                            {pesan && <p className="mt-1.5 text-sm leading-relaxed text-ink-600">{pesan}</p>}
                        </div>
                    </div>

                    {rincian && (
                        <div className={`mt-4 rounded-xl border p-3.5 text-xs ${tema.boxBg}`}>
                            {rincian}
                        </div>
                    )}

                    {children && <div className="mt-4">{children}</div>}

                    <div className="mt-6 flex items-center justify-end gap-3 border-t border-line pt-4">
                        <SecondaryButton type="button" onClick={onTutup} disabled={memproses}>
                            {labelBatal}
                        </SecondaryButton>
                        <Tombol type="button" onClick={onKonfirmasi} disabled={memproses}>
                            {memproses ? 'Memproses...' : labelKonfirmasi}
                        </Tombol>
                    </div>
                </div>
            </div>
        </Modal>
    );
}
