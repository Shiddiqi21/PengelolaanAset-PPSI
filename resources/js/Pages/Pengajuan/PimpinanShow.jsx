import PanelDisposisiShow from '@/Components/Pengajuan/PanelDisposisiShow';

export default function PimpinanShow({ pengajuan, dapatDiputuskan }) {
    return (
        <PanelDisposisiShow
            pengajuan={pengajuan}
            dapatDiputuskan={dapatDiputuskan}
            judulHalaman="Verifikasi & Filter Wakil Dekan II"
            breadcrumb={['FTI', 'Persetujuan WD II', pengajuan.nomor_pengajuan]}
            kembaliHref={route('pimpinan.persetujuan')}
            prosesRoute={route('pimpinan.persetujuan.proses', pengajuan.id_pengajuan)}
            pesanNonAktif="Pengajuan ini belum disetujui Dekan atau sudah diverifikasi oleh Wakil Dekan II sebelumnya."
            opsiKeputusan={[
                {
                    nilai: 'setujui',
                    label: 'Verifikasi & Teruskan ke Kepala Kantor',
                    keterangan: 'Meloloskan pengajuan setelah verifikasi & filter anggaran WD II untuk diteruskan Kepala Kantor.',
                    wajibCatatan: false,
                },
                {
                    nilai: 'kembalikan',
                    label: 'Kembalikan untuk Revisi',
                    keterangan: 'Mengembalikan usulan agar direvisi dan dikonfirmasi sebelum diproses lebih lanjut.',
                    wajibCatatan: true,
                },
                {
                    nilai: 'tolak',
                    label: 'Tolak Pengajuan',
                    keterangan: 'Menolak pengajuan secara resmi; pemohon dapat mencetak PDF Surat Penolakan.',
                    wajibCatatan: true,
                },
            ]}
        />
    );
}
