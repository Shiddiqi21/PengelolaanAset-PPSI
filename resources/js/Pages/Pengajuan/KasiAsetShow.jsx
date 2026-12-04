import PanelDisposisiShow from '@/Components/Pengajuan/PanelDisposisiShow';

export default function KasiAsetShow({ pengajuan, dapatDiputuskan }) {
    return (
        <PanelDisposisiShow
            pengajuan={pengajuan}
            dapatDiputuskan={dapatDiputuskan}
            judulHalaman="Disposisi Kasi Aset & Keuangan"
            breadcrumb={['FTI', 'Disposisi Kasi Aset', pengajuan.nomor_pengajuan]}
            kembaliHref={route('kasi-aset.pengajuan')}
            prosesRoute={route('kasi-aset.pengajuan.proses', pengajuan.id_pengajuan)}
            pesanNonAktif="Pengajuan ini belum diteruskan oleh Kepala Kantor atau sudah didisposisikan ke Operator Aset."
            opsiKeputusan={[
                {
                    nilai: 'teruskan',
                    label: 'Disposisikan ke Operator Aset',
                    keterangan: 'Meneruskan pengajuan agar Operator Aset dapat mengeksekusi & menginput penerimaan/distribusi barang.',
                    wajibCatatan: false,
                },
                {
                    nilai: 'kembalikan',
                    label: 'Kembalikan untuk Revisi',
                    keterangan: 'Mengembalikan usulan ke pemohon untuk penyesuaian teknis sebelum eksekusi lapangan.',
                    wajibCatatan: true,
                },
                {
                    nilai: 'tolak',
                    label: 'Tolak Pengajuan',
                    keterangan: 'Menolak pengajuan secara resmi beserta surat penolakan PDF.',
                    wajibCatatan: true,
                },
            ]}
        />
    );
}
