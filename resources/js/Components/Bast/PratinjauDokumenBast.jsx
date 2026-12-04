import Card, { IsiKartu } from '@/Components/ui/Card';
import EmptyState from '@/Components/ui/EmptyState';
import {
    formatRupiah,
    formatTanggal,
    formatTanggalLengkap,
    normalisasiJenisBast,
} from './bastKonstanta';

export default function PratinjauDokumenBast({ bastTerpilih }) {
    if (!bastTerpilih) {
        return (
            <Card>
                <IsiKartu>
                    <EmptyState
                        judul="Pilih atau susun BAST"
                        deskripsi="Pilih salah satu baris BAST pada tabel di atas atau klik '+ Buat BAST' untuk menampilkan pratinjau format resmi FTI Universitas Andalas."
                    />
                </IsiKartu>
            </Card>
        );
    }

    const tipe = normalisasiJenisBast(bastTerpilih.jenis_bast);
    const sudahTerarsip = Boolean(bastTerpilih.dokumen || bastTerpilih.id_dokumen || bastTerpilih.status_tanda_tangan === 'terverifikasi');
    const isKopUnand = tipe === 'transfer_keluar_masuk';

    const judulDokumen = {
        distribusi_internal: 'Berita Acara Serah Terima Barang Milik Universitas Andalas',
        serah_terima_antar_unit: 'Berita Acara Serah Terima Barang Antar Unit',
        transfer_keluar_masuk: 'Berita Acara Transfer Keluar – Transfer Masuk BM UNAND',
        pengembalian_pusat: 'Berita Acara Pengembalian Barang Milik Universitas Andalas',
    }[tipe];

    const p1Jabatan = bastTerpilih.pihak_pertama_jabatan || (
        tipe === 'serah_terima_antar_unit' || tipe === 'transfer_keluar_masuk'
            ? 'Dekan Fakultas Teknologi Informasi Universitas Andalas'
            : 'Wakil Dekan II Bidang Umum dan Keuangan FTI Universitas Andalas'
    );
    const p1Nip = bastTerpilih.pihak_pertama_nip || '-';
    const p2Jabatan = bastTerpilih.pihak_kedua_jabatan || 'Pihak Penerima / Pemegang Barang';
    const p2Nip = bastTerpilih.pihak_kedua_nip || '-';
    const tanggalLengkap = formatTanggalLengkap(bastTerpilih.tanggal_bast);
    const items = bastTerpilih.items || [];
    const totalNilai = items.reduce((acc, it) => acc + Number(it.nilai_perolehan || 0), 0);

    return (
        <div className="space-y-4">
            <div>
                <h3 className="text-base font-bold text-ink-900">
                    Pratinjau Dokumen Resmi BAST
                </h3>
                <p className="text-xs text-ink-500">
                    Tampilan pratinjau sesuai 4 format standar BAST Fakultas Teknologi Informasi Universitas Andalas.
                </p>
            </div>

            <Card className="overflow-hidden border border-brand-200 shadow-md">
                {/* Banner Status Arsip BAST */}
                {!sudahTerarsip ? (
                    <div className="border-b border-amber-200 bg-amber-50 px-6 py-3 text-xs text-amber-900">
                        <strong className="text-amber-800">Menunggu Tanda Tangan Basah:</strong>{' '}
                        Unduh PDF/Word pada daftar arsip di atas, bubuhkan tanda tangan para pihak{tipe === 'serah_terima_antar_unit' ? ' & Meterai Rp10.000' : ''}, lalu unggah bukti scan melalui tombol <strong>Unggah Scan</strong>.
                    </div>
                ) : (
                    <div className="border-b border-emerald-200 bg-emerald-50 px-6 py-3 text-xs text-emerald-900 flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <strong className="text-emerald-800">Terarsip (Sah):</strong>{' '}
                            Bukti scan BAST bertanda tangan basah telah diunggah dan pemegang barang tercatat sah secara administratif.
                            {bastTerpilih.waktu_verifikasi_ttd && (
                                <span className="ml-1 text-emerald-700">
                                    (Diarsipkan pada {formatTanggal(bastTerpilih.waktu_verifikasi_ttd)})
                                </span>
                            )}
                        </div>
                        {bastTerpilih.dokumen && (
                            <span className="text-[11px] text-emerald-700">Berkas: {bastTerpilih.dokumen.nama_file}</span>
                        )}
                    </div>
                )}

                {/* Lembar Pratinjau A4 Standar Tata Naskah Dinas */}
                <div className="bg-surface/60 p-4 sm:p-6 overflow-x-auto">
                    <div
                        className="mx-auto w-full max-w-[210mm] bg-white px-8 py-9 sm:px-14 sm:py-12 text-black shadow-md border border-neutral-300 space-y-4"
                        style={{
                            fontFamily: '"Times New Roman", Times, serif',
                            fontSize: '11.5pt',
                            lineHeight: 1.45,
                            color: '#000000',
                        }}
                    >
                        {/* KOP SURAT RESMI */}
                        <div>
                            <div className="flex items-center gap-4 pb-2">
                                <img
                                    src="/images/logo-unand.png"
                                    alt="Logo Universitas Andalas"
                                    className="h-[84px] w-[80px] shrink-0 object-contain"
                                />
                                <div className="flex-1 text-center text-black">
                                    <p className="text-[12pt] uppercase leading-tight">
                                        Kementerian Pendidikan Tinggi, Sains, dan Teknologi
                                    </p>
                                    <p className={`uppercase font-bold leading-tight mt-0.5 ${isKopUnand ? 'text-[13.5pt]' : 'text-[13pt]'}`}>
                                        Universitas Andalas
                                    </p>
                                    {!isKopUnand && (
                                        <p className="text-[14pt] font-bold uppercase leading-tight mt-0.5">
                                            Fakultas Teknologi Informasi
                                        </p>
                                    )}
                                    <p className="text-[9.5pt] leading-snug mt-1">
                                        {isKopUnand ? (
                                            <>
                                                Kampus Universitas Andalas, Limau Manis, Padang - 25163
                                                <br />
                                                Telepon: (0751) 71181 • website: https://www.unand.ac.id • email: rektorat@unand.ac.id
                                            </>
                                        ) : (
                                            <>
                                                Kampus Universitas Andalas, Limau Manis, Padang - 25163
                                                <br />
                                                website: http://fti.unand.ac.id email: sekretariat@it.unand.ac.id
                                            </>
                                        )}
                                    </p>
                                </div>
                            </div>
                            <div className="border-t-[2.5px] border-b border-black h-[4px]" />
                        </div>

                        {/* JUDUL DOKUMEN */}
                        <div className="text-center pt-1 pb-1">
                            <h3 className="text-[12pt] font-bold uppercase underline leading-snug">
                                {judulDokumen}
                            </h3>
                            <p className="text-[11pt] font-bold mt-0.5">
                                Nomor: {bastTerpilih.nomor_bast}
                            </p>
                        </div>

                        {/* PARAGRAF PEMBUKA */}
                        <p className="text-justify">
                            Pada tanggal <strong>{tanggalLengkap}</strong>, bertempat di lingkungan{' '}
                            {isKopUnand
                                ? 'Universitas Andalas'
                                : 'Fakultas Teknologi Informasi Universitas Andalas'}
                            , kami yang bertanda tangan di bawah ini:
                        </p>

                        {/* IDENTITAS PARA PIHAK (4 KOLOM TEGAS: NO, LABEL, TITIK DUA, ISI) */}
                        <div className="space-y-3">
                            <div>
                                <table className="w-full border-collapse text-[11pt] text-black">
                                    <tbody>
                                        <tr>
                                            <td className="w-[22px] align-top py-0.5">1.</td>
                                            <td className="w-[85px] align-top py-0.5">Nama</td>
                                            <td className="w-[12px] align-top py-0.5 text-center">:</td>
                                            <td className="align-top py-0.5 font-bold">{bastTerpilih.pihak_pertama}</td>
                                        </tr>
                                        <tr>
                                            <td className="w-[22px] align-top py-0.5" />
                                            <td className="w-[85px] align-top py-0.5">NIP</td>
                                            <td className="w-[12px] align-top py-0.5 text-center">:</td>
                                            <td className="align-top py-0.5">{p1Nip}</td>
                                        </tr>
                                        <tr>
                                            <td className="w-[22px] align-top py-0.5" />
                                            <td className="w-[85px] align-top py-0.5">Jabatan</td>
                                            <td className="w-[12px] align-top py-0.5 text-center">:</td>
                                            <td className="align-top py-0.5">{p1Jabatan}</td>
                                        </tr>
                                    </tbody>
                                </table>
                                <p className="mt-1 text-[11pt]">
                                    Selanjutnya disebut sebagai <strong>PIHAK PERTAMA</strong> (Yang Menyerahkan).
                                </p>
                            </div>

                            <div>
                                <table className="w-full border-collapse text-[11pt] text-black">
                                    <tbody>
                                        <tr>
                                            <td className="w-[22px] align-top py-0.5">2.</td>
                                            <td className="w-[85px] align-top py-0.5">Nama</td>
                                            <td className="w-[12px] align-top py-0.5 text-center">:</td>
                                            <td className="align-top py-0.5 font-bold">{bastTerpilih.pihak_kedua}</td>
                                        </tr>
                                        <tr>
                                            <td className="w-[22px] align-top py-0.5" />
                                            <td className="w-[85px] align-top py-0.5">NIP</td>
                                            <td className="w-[12px] align-top py-0.5 text-center">:</td>
                                            <td className="align-top py-0.5">{p2Nip}</td>
                                        </tr>
                                        <tr>
                                            <td className="w-[22px] align-top py-0.5" />
                                            <td className="w-[85px] align-top py-0.5">Jabatan</td>
                                            <td className="w-[12px] align-top py-0.5 text-center">:</td>
                                            <td className="align-top py-0.5">{p2Jabatan}</td>
                                        </tr>
                                    </tbody>
                                </table>
                                <p className="mt-1 text-[11pt]">
                                    Selanjutnya disebut sebagai <strong>PIHAK KEDUA</strong> (Yang Menerima).
                                </p>
                            </div>
                        </div>

                        {/* KHUSUS SERAH TERIMA ANTAR UNIT: PASAL 1 & PASAL 2 */}
                        {tipe === 'serah_terima_antar_unit' && (
                            <div className="space-y-2 pt-1">
                                <p className="font-bold text-center uppercase">Pasal 1</p>
                                <p className="text-justify">
                                    <strong>PIHAK PERTAMA</strong> menyerahkan secara fisik kepada <strong>PIHAK KEDUA</strong>, dan <strong>PIHAK KEDUA</strong> menerima dengan baik dari <strong>PIHAK PERTAMA</strong> Barang Milik Universitas Andalas (BM UNAND) sesuai rincian sebagaimana tercantum pada tabel di bawah ini.
                                </p>
                                <p className="font-bold text-center uppercase pt-1">Pasal 2</p>
                                <p className="text-justify">
                                    Terhitung sejak ditandatanganinya Berita Acara Serah Terima ini, seluruh tanggung jawab penguasaan fisik, penggunaan, pemeliharaan, pengamanan, serta pencatatan administrasi inventaris atas barang tersebut beralih sepenuhnya dari <strong>PIHAK PERTAMA</strong> kepada <strong>PIHAK KEDUA</strong>.
                                </p>
                            </div>
                        )}

                        {/* KHUSUS TRANSFER KELUAR - MASUK: 5 POIN KETENTUAN MUTASI DATA */}
                        {tipe === 'transfer_keluar_masuk' && (
                            <div className="space-y-2 pt-1">
                                <p className="text-justify">
                                    Dengan ini menyatakan telah melaksanakan mutasi pencatatan administrasi Transfer Keluar – Transfer Masuk Barang Milik Universitas Andalas (BM UNAND) dengan 5 (lima) ketentuan mutasi data sebagai berikut:
                                </p>
                                <ol className="list-decimal pl-6 space-y-1.5 text-justify">
                                    <li><strong>PIHAK PERTAMA</strong> melakukan transaksi <em>Transfer Keluar</em> untuk menghapus pencatatan BM UNAND dari daftar inventaris dan neraca Unit Asal (Fakultas Teknologi Informasi Universitas Andalas).</li>
                                    <li><strong>PIHAK KEDUA</strong> melakukan transaksi <em>Transfer Masuk</em> untuk mencatat dan membukukan BM UNAND tersebut ke dalam daftar inventaris, Kartu Inventaris Ruangan (KIR), dan laporan BM UNAND pada Unit Tujuan.</li>
                                    <li>Nilai perolehan, tahun perolehan, kode barang, NUP, serta akumulasi penyusutan yang dimutasikan mengacu pada data tercatat terakhir pada sistem penatausahaan aset Universitas Andalas.</li>
                                    <li>Pelaksanaan mutasi pencatatan administrasi ini wajib dilaporkan kepada Bagian Aset / Penatausahaan BM UNAND untuk keperluan rekonsiliasi data aset tingkat Universitas Andalas.</li>
                                    <li>Segala akibat hukum, pengawasan, pemeliharaan, dan pelaporan administratif atas BM UNAND yang ditransfer beralih sepenuhnya kepada <strong>PIHAK KEDUA</strong> terhitung sejak tanggal penandatanganan Berita Acara ini.</li>
                                </ol>
                            </div>
                        )}

                        {/* TABEL RINCIAN BARANG SESUAI FORMAT */}
                        <div className="overflow-x-auto pt-1">
                            {tipe === 'distribusi_internal' ? (
                                <table className="w-full border-collapse border border-black text-[9.5pt] text-black">
                                    <thead>
                                        <tr className="bg-neutral-100">
                                            <th className="border border-black px-2 py-1.5 text-center font-bold">No</th>
                                            <th className="border border-black px-2 py-1.5 text-center font-bold">Jenis BM UNAND</th>
                                            <th className="border border-black px-2 py-1.5 text-center font-bold">Merk/Type</th>
                                            <th className="border border-black px-2 py-1.5 text-center font-bold">Tahun Pembuatan</th>
                                            <th className="border border-black px-2 py-1.5 text-center font-bold">Tahun Perolehan</th>
                                            <th className="border border-black px-2 py-1.5 text-center font-bold">Nilai (Rp)</th>
                                            <th className="border border-black px-2 py-1.5 text-center font-bold">Kondisi</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {items.map((it, idx) => (
                                            <tr key={it.id_item_bast || idx}>
                                                <td className="border border-black px-2 py-1 text-center">{idx + 1}</td>
                                                <td className="border border-black px-2 py-1 font-bold">{it.nama_barang}</td>
                                                <td className="border border-black px-2 py-1">{it.merek_tipe || it.spesifikasi || '-'}</td>
                                                <td className="border border-black px-2 py-1 text-center">{it.tahun_pembuatan || it.tahun_perolehan || '-'}</td>
                                                <td className="border border-black px-2 py-1 text-center">{it.tahun_perolehan || '-'}</td>
                                                <td className="border border-black px-2 py-1 text-right">{formatRupiah(it.nilai_perolehan)}</td>
                                                <td className="border border-black px-2 py-1 text-center capitalize">{(it.kondisi || 'baik').replace('_', ' ')}</td>
                                            </tr>
                                        ))}
                                        {items.length > 0 && (
                                            <tr>
                                                <td colSpan={5} className="border border-black px-2 py-1 text-right font-bold">
                                                    Total Nilai Perolehan
                                                </td>
                                                <td className="border border-black px-2 py-1 text-right font-bold">
                                                    {formatRupiah(totalNilai)}
                                                </td>
                                                <td className="border border-black px-2 py-1" />
                                            </tr>
                                        )}
                                    </tbody>
                                </table>
                            ) : (
                                <table className="w-full border-collapse border border-black text-[9.5pt] text-black">
                                    <thead>
                                        <tr className="bg-neutral-100">
                                            <th className="border border-black px-2 py-1.5 text-center font-bold">No</th>
                                            <th className="border border-black px-2 py-1.5 text-center font-bold">Kode Barang</th>
                                            <th className="border border-black px-2 py-1.5 text-center font-bold">NUP</th>
                                            <th className="border border-black px-2 py-1.5 text-center font-bold">Nama Barang</th>
                                            <th className="border border-black px-2 py-1.5 text-center font-bold">Merek/Type</th>
                                            <th className="border border-black px-2 py-1.5 text-center font-bold">Tgl/Thn Perolehan</th>
                                            <th className="border border-black px-2 py-1.5 text-center font-bold">Nilai Perolehan</th>
                                            <th className="border border-black px-2 py-1.5 text-center font-bold">Kondisi</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {items.map((it, idx) => (
                                            <tr key={it.id_item_bast || idx}>
                                                <td className="border border-black px-2 py-1 text-center">{idx + 1}</td>
                                                <td className="border border-black px-2 py-1 text-center">{it.kode_aset || '-'}</td>
                                                <td className="border border-black px-2 py-1 text-center">{it.nup || it.id_aset || idx + 1}</td>
                                                <td className="border border-black px-2 py-1 font-bold">{it.nama_barang}</td>
                                                <td className="border border-black px-2 py-1">{it.merek_tipe || it.spesifikasi || '-'}</td>
                                                <td className="border border-black px-2 py-1 text-center">
                                                    {it.tanggal_perolehan ? formatTanggalLengkap(it.tanggal_perolehan) : (it.tahun_perolehan || '-')}
                                                </td>
                                                <td className="border border-black px-2 py-1 text-right">{formatRupiah(it.nilai_perolehan)}</td>
                                                <td className="border border-black px-2 py-1 text-center capitalize">{(it.kondisi || 'baik').replace('_', ' ')}</td>
                                            </tr>
                                        ))}
                                        {items.length > 0 && (
                                            <tr>
                                                <td colSpan={6} className="border border-black px-2 py-1 text-right font-bold">
                                                    Total Nilai Perolehan
                                                </td>
                                                <td className="border border-black px-2 py-1 text-right font-bold">
                                                    {formatRupiah(totalNilai)}
                                                </td>
                                                <td className="border border-black px-2 py-1" />
                                            </tr>
                                        )}
                                    </tbody>
                                </table>
                            )}
                        </div>

                        {/* KHUSUS PENGEMBALIAN PUSAT: LAMPIRAN I FOTO KONDISI FISIK */}
                        {tipe === 'pengembalian_pusat' && (
                            <div className="border border-black p-3 space-y-2">
                                <p className="font-bold uppercase text-[10.5pt]">
                                    Lampiran I: Dokumentasi Foto Kondisi Fisik Barang
                                </p>
                                <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                    {items.map((it, idx) => (
                                        <div key={it.id_item_bast || idx} className="border border-black bg-white p-2 text-center">
                                            {it.foto_kondisi_path ? (
                                                <img
                                                    src={`/storage/${it.foto_kondisi_path}`}
                                                    alt={`Foto ${it.nama_barang}`}
                                                    className="h-32 w-full object-contain border border-neutral-300"
                                                />
                                            ) : (
                                                <div className="h-24 flex items-center justify-center border border-dashed border-black text-[9.5pt] italic">
                                                    Foto kondisi fisik belum dilampirkan
                                                </div>
                                            )}
                                            <p className="font-bold mt-1.5 text-[10pt]">{it.nama_barang}</p>
                                            <p className="text-[9.5pt] capitalize">
                                                Kondisi: {(it.kondisi || 'rusak_berat').replace('_', ' ')}
                                            </p>
                                        </div>
                                    ))}
                                </div>
                            </div>
                        )}

                        <p className="text-justify pt-1">
                            Demikian Berita Acara ini dibuat dengan sebenarnya dalam rangkap 2 (dua) untuk dipergunakan sebagaimana mestinya.
                        </p>

                        {/* BLOK TANDA TANGAN BASAH (PIHAK KEDUA KIRI, PIHAK PERTAMA KANAN) */}
                        <div className="grid grid-cols-2 gap-8 text-center pt-5">
                            <div>
                                <p>&nbsp;</p>
                                <p className="font-bold">PIHAK KEDUA</p>
                                <p className="text-[10.5pt]">{p2Jabatan}</p>
                                <div className="h-24" />
                                <p className="font-bold underline">{bastTerpilih.pihak_kedua}</p>
                                <p className="text-[10.5pt]">NIP. {p2Nip}</p>
                            </div>
                            <div>
                                <p>Padang, {tanggalLengkap}</p>
                                <p className="font-bold">PIHAK PERTAMA</p>
                                <p className="text-[10.5pt]">{p1Jabatan}</p>
                                <div className="h-24 flex items-center justify-center">
                                    {tipe === 'serah_terima_antar_unit' && (
                                        <span className="text-[9pt] border border-dashed border-black px-3 py-2 leading-tight">
                                            Meterai
                                            <br />
                                            Rp10.000
                                        </span>
                                    )}
                                </div>
                                <p className="font-bold underline">{bastTerpilih.pihak_pertama}</p>
                                <p className="text-[10.5pt]">NIP. {p1Nip}</p>
                            </div>
                        </div>
                    </div>
                </div>
            </Card>
        </div>
    );
}
