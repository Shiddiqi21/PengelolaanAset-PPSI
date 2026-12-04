import PanelDisposisiShow from '@/Components/Pengajuan/PanelDisposisiShow';

export default function DekanShow({ pengajuan, dapatDiputuskan }) {
    return (
        <PanelDisposisiShow
            pengajuan={pengajuan}
            dapatDiputuskan={dapatDiputuskan}
            judulHalaman="Persetujuan Umum Dekan"
            breadcrumb={['FTI', 'Persetujuan Dekan', pengajuan.nomor_pengajuan]}
            kembaliHref={route('dekan.persetujuan')}
            prosesRoute={route('dekan.persetujuan.proses', pengajuan.id_pengajuan)}
            pesanNonAktif="Pengajuan ini sudah melewati tahap Dekan atau bukan berada pada antrean persetujuan Dekan."
            opsiKeputusan={[
                {
                    nilai: 'setujui',
                    label: 'Mengetahui & Teruskan ke Wakil Dekan II',
                    keterangan: 'Memberikan persetujuan umum Dekan untuk diverifikasi & difilter oleh WD II.',
                    wajibCatatan: false,
                },
                {
                    nilai: 'kembalikan',
                    label: 'Kembalikan untuk Revisi',
                    keterangan: 'Mengembalikan usulan ke pemohon agar diperbaiki sesuai catatan.',
                    wajibCatatan: true,
                },
                {
                    nilai: 'tolak',
                    label: 'Tolak Pengajuan',
                    keterangan: 'Menolak usulan secara resmi; pemohon dapat mencetak PDF Surat Penolakan.',
                    wajibCatatan: true,
                },
            ]}
        />
    );
}
