<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Transfer Keluar - Transfer Masuk BM UNAND - {{ $bast->nomor_bast }}</title>
    <style>
        @page { size: A4 portrait; margin: 1.5cm 2cm 1.5cm 2.2cm; }
        body {
            font-family: "Times New Roman", Times, serif;
            font-size: 11pt;
            line-height: 1.35;
            color: #000000;
        }
        .kop-logo { width: 85px; vertical-align: middle; text-align: left; }
        .kop-img { width: 72px; height: auto; display: block; }
        .kop-teks { vertical-align: middle; text-align: center; padding-right: 12px; }
        .kop-teks p { text-align: center; }
        .kop-kementerian { font-size: 11.5pt; font-weight: normal; text-transform: uppercase; margin: 0; line-height: 1.2; }
        .kop-univ { font-size: 13.5pt; font-weight: bold; text-transform: uppercase; margin: 2px 0; line-height: 1.2; }
        .kop-alamat { font-size: 9pt; font-weight: normal; color: #000000; margin: 2px 0 0 0; line-height: 1.25; }
        .kop-garis { border-top: 2.5px solid #000000; border-bottom: 1px solid #000000; height: 2px; margin: 5px 0 9px 0; }
        .judul { text-align: center; margin-bottom: 8px; }
        .judul h1 { font-size: 11.5pt; font-weight: bold; text-transform: uppercase; text-decoration: underline; margin: 0; }
        .judul p { font-size: 10.5pt; font-weight: bold; margin: 2px 0 0 0; text-align: center; }
        p { margin: 0 0 5px 0; text-align: justify; }
        .tabel-pihak { width: 100%; border-collapse: collapse; margin: 1px 0 2px 0; }
        .tabel-pihak td { vertical-align: top; padding: 0.5px 0; font-size: 10.5pt; color: #000000; line-height: 1.25; }
        .tabel-pihak .col-no { width: 22px; text-align: left; }
        .tabel-pihak .col-lbl { width: 85px; text-align: left; }
        .tabel-pihak .col-sep { width: 12px; text-align: center; }
        .tabel-pihak .col-isi { width: auto; text-align: left; }
        ol.ketentuan { margin: 3px 0 6px 18px; padding: 0; font-size: 10.5pt; }
        ol.ketentuan li { margin-bottom: 2.5px; text-align: justify; }
        .page-break { page-break-before: always; }
        .lampiran-header { font-size: 10.5pt; margin-bottom: 8px; }
        .tabel-barang { width: 100%; border-collapse: collapse; margin: 6px 0 10px 0; font-size: 9pt; color: #000000; }
        .tabel-barang th, .tabel-barang td { border: 1px solid #000000; padding: 4px 5px; vertical-align: top; }
        .tabel-barang th { background-color: #f2f2f2; text-align: center; font-weight: bold; }
        .tc { text-align: center; }
        .tr { text-align: right; }
        .nowrap { white-space: nowrap; }
        .ttd { width: 100%; border-collapse: collapse; margin-top: 10px; page-break-inside: avoid; }
        .ttd td { width: 50%; vertical-align: top; text-align: center; padding: 0 10px; font-size: 10.5pt; color: #000000; }
        .ttd p { text-align: center; margin: 0 0 1px 0; }
        .ttd-ruang { height: 65px; }
        .ttd-nama { font-weight: bold; text-decoration: underline; }
        .ttd-nip { font-size: 10pt; }
    </style>
</head>
<body>
    @php
        $p1Nama = $bast->pihak_pertama ?: 'Dr. Ahmad Syafruddin Indrapriyatna, M.T.';
        $p1Jabatan = $bast->pihak_pertama_jabatan ?: 'Dekan Fakultas Teknologi Informasi Universitas Andalas';
        $p1Nip = $bast->pihak_pertama_nip ?: '196608121993031002';

        $p2Nama = $bast->pihak_kedua ?: 'Pimpinan Unit Tujuan Universitas Andalas';
        $p2Jabatan = $bast->pihak_kedua_jabatan ?: 'Kepala Unit / Kuasa Pengguna Barang Unit Tujuan';
        $p2Nip = $bast->pihak_kedua_nip ?: '-';

        $totalNilai = 0;

        $ketBersih = trim((string) ($bast->keterangan ?? ''));
        $nomorNota = trim((string) ($bast->penerimaan?->nomor_nota ?? ''));
        $nomorPengajuan = trim((string) ($bast->pengajuan?->nomor_pengajuan ?? ''));
        $mengulangReferensi = $ketBersih !== '' && (
            ($referensiTeks && stripos($ketBersih, $referensiTeks) !== false)
            || ($nomorNota !== '' && stripos($ketBersih, $nomorNota) !== false)
            || ($nomorPengajuan !== '' && stripos($ketBersih, $nomorPengajuan) !== false)
            || (bool) preg_match('/^(bast\s+)?(penerimaan\s+)?(barang\s+)?(dari\s+)?nota(\s+penerimaan)?\b/i', $ketBersih)
        );
        $keteranganTambahan = ($ketBersih !== '' && ! $mengulangReferensi) ? $ketBersih : null;
    @endphp

    <!-- KOP RESMI UNIVERSITAS ANDALAS -->
    <table width="100%" cellspacing="0" cellpadding="0" style="width: 100%; border-collapse: collapse;">
        <tr>
            @if(!empty($logoBase64))
                <td class="kop-logo" width="85" style="width: 85px; vertical-align: middle; text-align: left;">
                    <img src="{{ $logoBase64 }}" alt="Logo Universitas Andalas" class="kop-img" width="72">
                </td>
            @endif
            <td class="kop-teks" style="vertical-align: middle; text-align: center;">
                <p class="kop-kementerian">Kementerian Pendidikan Tinggi, Sains, dan Teknologi</p>
                <p class="kop-univ">Universitas Andalas</p>
                <p class="kop-alamat">
                    Kampus Universitas Andalas, Limau Manis, Padang - 25163<br>
                    Telepon: (0751) 71181 • website: https://www.unand.ac.id • email: rektorat@unand.ac.id
                </p>
            </td>
        </tr>
    </table>
    <div class="kop-garis"></div>

    <!-- JUDUL DOKUMEN -->
    <div class="judul">
        <h1>Berita Acara Transfer Keluar – Transfer Masuk<br>Barang Milik Universitas Andalas (BM UNAND)</h1>
        <p>Nomor: {{ $bast->nomor_bast }}</p>
    </div>

    <p>
        Pada hari ini, <strong>{{ $namaHari }}</strong> tanggal <strong>{{ $tanggalHari }}</strong> bulan <strong>{{ $namaBulan }}</strong> tahun <strong>{{ $tahunTeks }}</strong> ({{ $tanggalFormatLengkap }}), kami yang bertanda tangan di bawah ini:
    </p>

    <table class="tabel-pihak" width="100%" cellspacing="0" cellpadding="0">
        <tr>
            <td class="col-no" width="22">1.</td>
            <td class="col-lbl" width="85">Nama</td>
            <td class="col-sep" width="12">:</td>
            <td class="col-isi"><strong>{{ $p1Nama }}</strong></td>
        </tr>
        <tr>
            <td class="col-no" width="22"></td>
            <td class="col-lbl" width="85">NIP</td>
            <td class="col-sep" width="12">:</td>
            <td class="col-isi">{{ $p1Nip }}</td>
        </tr>
        <tr>
            <td class="col-no" width="22"></td>
            <td class="col-lbl" width="85">Jabatan</td>
            <td class="col-sep" width="12">:</td>
            <td class="col-isi">{{ $p1Jabatan }}</td>
        </tr>
    </table>
    <p style="margin: 0 0 4px 0; font-size: 10.5pt;">
        Selaku Unit Asal (Transfer Keluar), selanjutnya disebut <strong>PIHAK PERTAMA</strong>.
    </p>

    <table class="tabel-pihak" width="100%" cellspacing="0" cellpadding="0">
        <tr>
            <td class="col-no" width="22">2.</td>
            <td class="col-lbl" width="85">Nama</td>
            <td class="col-sep" width="12">:</td>
            <td class="col-isi"><strong>{{ $p2Nama }}</strong></td>
        </tr>
        <tr>
            <td class="col-no" width="22"></td>
            <td class="col-lbl" width="85">NIP</td>
            <td class="col-sep" width="12">:</td>
            <td class="col-isi">{{ $p2Nip }}</td>
        </tr>
        <tr>
            <td class="col-no" width="22"></td>
            <td class="col-lbl" width="85">Jabatan</td>
            <td class="col-sep" width="12">:</td>
            <td class="col-isi">{{ $p2Jabatan }}</td>
        </tr>
    </table>
    <p style="margin: 0 0 5px 0; font-size: 10.5pt;">
        Selaku Unit Tujuan (Transfer Masuk), selanjutnya disebut <strong>PIHAK KEDUA</strong>.
    </p>

    <p>
        Dengan ini menyatakan telah melaksanakan mutasi pencatatan administrasi Transfer Keluar – Transfer Masuk Barang Milik Universitas Andalas (BM UNAND)
        @if($referensiTeks)
            berdasarkan referensi <strong>{{ $referensiTeks }}</strong>
        @endif
        @if($keteranganTambahan)
            ({{ $keteranganTambahan }})
        @endif
        dengan 5 (lima) ketentuan mutasi data sebagai berikut:
    </p>

    <!-- 5 POIN KETENTUAN MUTASI DATA BM UNAND -->
    <ol class="ketentuan">
        <li><strong>PIHAK PERTAMA</strong> melakukan transaksi <em>Transfer Keluar</em> untuk menghapus pencatatan BM UNAND sebagaimana tercantum pada lampiran berita acara ini dari daftar inventaris dan neraca Unit Asal (Fakultas Teknologi Informasi Universitas Andalas).</li>
        <li><strong>PIHAK KEDUA</strong> melakukan transaksi <em>Transfer Masuk</em> untuk mencatat dan membukukan BM UNAND tersebut ke dalam daftar inventaris, Kartu Inventaris Ruangan (KIR), dan laporan BM UNAND pada Unit Tujuan.</li>
        <li>Nilai perolehan, tahun perolehan, kode barang, NUP, serta akumulasi penyusutan yang dimutasikan mengacu pada data tercatat terakhir pada sistem penatausahaan aset Universitas Andalas.</li>
        <li>Pelaksanaan mutasi pencatatan administrasi ini wajib dilaporkan kepada Bagian Aset / Penatausahaan BM UNAND untuk keperluan rekonsiliasi data aset tingkat Universitas Andalas.</li>
        <li>Segala akibat hukum, pengawasan, pemeliharaan, dan pelaporan administratif atas BM UNAND yang ditransfer beralih sepenuhnya kepada <strong>PIHAK KEDUA</strong> terhitung sejak tanggal penandatanganan Berita Acara ini.</li>
    </ol>

    <p>
        Demikian Berita Acara Transfer Keluar – Transfer Masuk BM UNAND ini dibuat dengan sebenarnya untuk dipergunakan sebagai dasar mutasi data aset sebagaimana mestinya.
    </p>

    <!-- BLOK TANDA TANGAN BASAH (PIHAK KEDUA KIRI, PIHAK PERTAMA KANAN) -->
    <table class="ttd" width="100%" cellspacing="0" cellpadding="0">
        <tr>
            <td width="50%" style="width: 50%; vertical-align: top; text-align: center;">
                <p>&nbsp;</p>
                <p><strong>PIHAK KEDUA</strong> (Transfer Masuk)</p>
                <p style="font-size: 9.5pt;">{{ $p2Jabatan }}</p>
                <div class="ttd-ruang"></div>
                <p class="ttd-nama">{{ $p2Nama }}</p>
                <p class="ttd-nip">NIP. {{ $p2Nip }}</p>
            </td>
            <td width="50%" style="width: 50%; vertical-align: top; text-align: center;">
                <p>Padang, {{ $tanggalFormatLengkap }}</p>
                <p><strong>PIHAK PERTAMA</strong> (Transfer Keluar)</p>
                <p style="font-size: 9.5pt;">{{ $p1Jabatan }}</p>
                <div class="ttd-ruang"></div>
                <p class="ttd-nama">{{ $p1Nama }}</p>
                <p class="ttd-nip">NIP. {{ $p1Nip }}</p>
            </td>
        </tr>
    </table>

    <!-- LAMPIRAN TABEL BARANG -->
    <div class="page-break"></div>
    <div class="lampiran-header">
        <strong>LAMPIRAN BERITA ACARA TRANSFER KELUAR – TRANSFER MASUK BM UNAND</strong><br>
        Nomor: {{ $bast->nomor_bast }} &nbsp;|&nbsp; Tanggal: {{ $tanggalFormatLengkap }}
    </div>

    <table class="tabel-barang" width="100%" cellspacing="0" cellpadding="0">
        <thead>
            <tr>
                <th style="width: 24px;">No</th>
                <th style="width: 78px;">Kode Barang</th>
                <th style="width: 34px;">NUP</th>
                <th>Nama Barang &amp; Merek/Type</th>
                <th style="width: 52px;">Thn Perolehan</th>
                <th style="width: 48px;">Jumlah</th>
                <th style="width: 86px;">Nilai Perolehan</th>
                <th style="width: 60px;">Kondisi</th>
            </tr>
        </thead>
        <tbody>
            @forelse($bast->items as $idx => $item)
                @php
                    $nilai = (float) ($item->nilai_perolehan ?? $item->aset?->harga_perolehan ?? 0);
                    $totalNilai += $nilai;
                    $thPerolehan = $item->tahun_perolehan ?: ($item->aset?->tahun_perolehan ?: ($item->tanggal_perolehan?->format('Y') ?? '-'));
                    $merek = $item->merek_tipe ?: ($item->aset?->merek_tipe ?: $item->spesifikasi);
                @endphp
                <tr>
                    <td class="tc">{{ $idx + 1 }}</td>
                    <td class="tc">{{ $item->kode_aset ?: '-' }}</td>
                    <td class="tc">{{ $item->nup ?: ($item->id_aset ?: ($idx + 1)) }}</td>
                    <td>
                        <strong>{{ $item->nama_barang }}</strong>
                        @if($merek)
                            <br><span style="font-size: 8.5pt;">{{ $merek }}</span>
                        @endif
                    </td>
                    <td class="tc">{{ $thPerolehan }}</td>
                    <td class="tc">{{ $item->jumlah }} {{ $item->satuan ?? 'unit' }}</td>
                    <td class="tr nowrap">{{ $nilai > 0 ? 'Rp ' . number_format($nilai, 0, ',', '.') : '-' }}</td>
                    <td class="tc" style="text-transform: capitalize;">{{ str_replace('_', ' ', $item->kondisi ?? 'baik') }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="8" class="tc" style="font-style: italic;">Tidak ada rincian barang tercatat.</td>
                </tr>
            @endforelse
            @if($bast->items->count() > 0)
                <tr>
                    <td colspan="6" style="text-align: right; font-weight: bold;">Total Nilai Perolehan</td>
                    <td class="tr nowrap" style="font-weight: bold;">{{ $totalNilai > 0 ? 'Rp ' . number_format($totalNilai, 0, ',', '.') : '-' }}</td>
                    <td></td>
                </tr>
            @endif
        </tbody>
    </table>

    <table class="ttd" width="100%" cellspacing="0" cellpadding="0">
        <tr>
            <td width="50%" style="width: 50%; vertical-align: top; text-align: center;">
                <p>&nbsp;</p>
                <p><strong>PIHAK KEDUA</strong></p>
                <p style="font-size: 10pt;">{{ $p2Jabatan }}</p>
                <div class="ttd-ruang"></div>
                <p class="ttd-nama">{{ $p2Nama }}</p>
                <p class="ttd-nip">NIP. {{ $p2Nip }}</p>
            </td>
            <td width="50%" style="width: 50%; vertical-align: top; text-align: center;">
                <p>Padang, {{ $tanggalFormatLengkap }}</p>
                <p><strong>PIHAK PERTAMA</strong></p>
                <p style="font-size: 10pt;">{{ $p1Jabatan }}</p>
                <div class="ttd-ruang"></div>
                <p class="ttd-nama">{{ $p1Nama }}</p>
                <p class="ttd-nip">NIP. {{ $p1Nip }}</p>
            </td>
        </tr>
    </table>
</body>
</html>
