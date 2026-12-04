import PanelDisposisiShow from '@/Components/Pengajuan/PanelDisposisiShow';

export default function KepalaKantorShow({ pengajuan, dapatDiputuskan }) {
    return (
        <PanelDisposisiShow
            pengajuan={pengajuan}
            dapatDiputuskan={dapatDiputuskan}
            judulHalaman="Disposisi & Konfirmasi Kepala Kantor"
            breadcrumb={['FTI', 'Daftar pengajuan', pengajuan.nomor_pengajuan]}
            kembaliHref={route('kepala-kantor.pengajuan')}
            prosesRoute={route('kepala-kantor.pengajuan.proses', pengajuan.id_pengajuan)}
            pesanNonAktif="Pengajuan ini belum diverifikasi oleh Wakil Dekan II atau sudah diteruskan ke Kasi Aset & Keuangan."
            opsiKeputusan={[
                {
                    nilai: 'teruskan',
                    label: 'Teruskan ke Kasi Aset & Keuangan',
                    keterangan: 'Meneruskan hasil disposisi WD II ke Kasi Aset & Keuangan untuk penyiapan eksekusi.',
                    wajibCatatan: true,
                },
                {
                    nilai: 'kembalikan',
                    label: 'Konfirmasi Revisi (Kembalikan ke Pemohon)',
                    keterangan: 'Mengonfirmasi catatan revisi dan mengembalikan berkas ke pemohon.',
                    wajibCatatan: true,
                },
                {
                    nilai: 'tolak',
                    label: 'Tolak Pengajuan',
                    keterangan: 'Menolak pengajuan beserta catatan alasan resmi untuk Surat Penolakan PDF.',
                    wajibCatatan: true,
                },
            ]}
        />
    );
}
