<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>BAST Serah Terima Antar Unit - {{ $bast->nomor_bast }}</title>
    <style>
        @page { size: A4 portrait; margin: 1.5cm 2cm 1.5cm 2.2cm; }
        body {
            font-family: "Times New Roman", Times, serif;
            font-size: 10.5pt;
            line-height: 1.3;
            color: #000000;
        }
        .kop-logo { width: 85px; vertical-align: middle; text-align: left; }
        .kop-img { width: 68px; height: auto; display: block; }
        .kop-teks { vertical-align: middle; text-align: center; padding-right: 12px; }
        .kop-teks p { text-align: center; }
        .kop-kementerian { font-size: 11.5pt; font-weight: normal; text-transform: uppercase; margin: 0; line-height: 1.15; }
        .kop-univ { font-size: 13pt; font-weight: bold; text-transform: uppercase; margin: 1px 0; line-height: 1.15; }
        .kop-fakultas { font-size: 13.5pt; font-weight: bold; text-transform: uppercase; margin: 1px 0; line-height: 1.15; }
        .kop-alamat { font-size: 9pt; font-weight: normal; color: #000000; margin: 1px 0 0 0; line-height: 1.2; }
        .kop-garis { border-top: 2.5px solid #000000; border-bottom: 1px solid #000000; height: 2px; margin: 4px 0 7px 0; }
        .judul { text-align: center; margin-bottom: 6px; }
        .judul h1 { font-size: 11.5pt; font-weight: bold; text-transform: uppercase; text-decoration: underline; margin: 0; }
        .judul p { font-size: 10.5pt; font-weight: bold; margin: 1px 0 0 0; text-align: center; }
        p { margin: 0 0 4px 0; text-align: justify; }
        .tabel-pihak { width: 100%; border-collapse: collapse; margin: 1px 0 2px 0; }
        .tabel-pihak td { vertical-align: top; padding: 0.5px 0; font-size: 10.5pt; color: #000000; line-height: 1.25; }
        .tabel-pihak .col-no { width: 22px; text-align: left; }
        .tabel-pihak .col-lbl { width: 85px; text-align: left; }
        .tabel-pihak .col-sep { width: 12px; text-align: center; }
        .tabel-pihak .col-isi { width: auto; text-align: left; }
        .pasal-judul { text-align: center; font-weight: bold; margin: 4px 0 2px 0; font-size: 10.5pt; text-transform: uppercase; }
        .tabel-barang { width: 100%; border-collapse: collapse; margin: 4px 0 5px 0; font-size: 8.5pt; color: #000000; }
        .tabel-barang th, .tabel-barang td { border: 1px solid #000000; padding: 2.5px 4px; vertical-align: top; line-height: 1.2; }
        .tabel-barang th { background-color: #f2f2f2; text-align: center; font-weight: bold; }
        .tc { text-align: center; }
        .tr { text-align: right; }
        .nowrap { white-space: nowrap; }
        .ttd { width: 100%; border-collapse: collapse; margin-top: 8px; page-break-inside: avoid; }
        .ttd td { width: 50%; vertical-align: top; text-align: center; padding: 0 10px; font-size: 10pt; color: #000000; line-height: 1.25; }
        .ttd p { text-align: center; margin: 0 0 1px 0; }
        .ttd-ruang { height: 65px; }
        .kotak-meterai {
            display: inline-block;
            border: 1px dashed #000000;
            padding: 8px 14px;
            margin-top: 12px;
            font-size: 8.5pt;
            color: #000000;
            font-style: italic;
        }
        .ttd-nama { font-weight: bold; text-decoration: underline; }
        .ttd-nip { font-size: 9.5pt; }
    </style>
</head>
<body>
    @php
        $p1Nama = $bast->pihak_pertama ?: 'Dr. Ahmad Syafruddin Indrapriyatna, M.T.';
        $p1Jabatan = $bast->pihak_pertama_jabatan ?: 'Dekan Fakultas Teknologi Informasi Universitas Andalas';
        $p1Nip = $bast->pihak_pertama_nip ?: '196608121993031002';

        $p2Nama = $bast->pihak_kedua ?: 'Pimpinan Unit Penerima Universitas Andalas';
        $p2Jabatan = $bast->pihak_kedua_jabatan ?: 'Kepala Unit / Penanggung Jawab Barang Unit Penerima';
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

    <!-- KOP SURAT RESMI FTI UNIVERSITAS ANDALAS -->
    <table width="100%" cellspacing="0" cellpadding="0" style="width: 100%; border-collapse: collapse;">
        <tr>
            @if(!empty($logoBase64))
                <td class="kop-logo" width="85" style="width: 85px; vertical-align: middle; text-align: left;">
                    <img src="{{ $logoBase64 }}" alt="Logo Universitas Andalas" class="kop-img" width="68">
                </td>
            @endif
            <td class="kop-teks" style="vertical-align: middle; text-align: center;">
                <p class="kop-kementerian">Kementerian Pendidikan Tinggi, Sains, dan Teknologi</p>
                <p class="kop-univ">Universitas Andalas</p>
                <p class="kop-fakultas">Fakultas Teknologi Informasi</p>
                <p class="kop-alamat">
                    Kampus Universitas Andalas, Limau Manis, Padang - 25163<br>
                    website: http://fti.unand.ac.id email: sekretariat@it.unand.ac.id
                </p>
            </td>
        </tr>
    </table>
    <div class="kop-garis"></div>

    <!-- JUDUL DOKUMEN -->
    <div class="judul">
        <h1>Berita Acara Serah Terima Barang Antar Unit</h1>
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
    <p style="margin: 0 0 4px 0; font-size: 10.5pt; line-height: 1.25;">
        Bertindak untuk dan atas nama Fakultas Teknologi Informasi Universitas Andalas, selanjutnya disebut sebagai <strong>PIHAK PERTAMA</strong>.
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
    <p style="margin: 0 0 5px 0; font-size: 10.5pt; line-height: 1.25;">
        Bertindak untuk dan atas nama unit penerima di lingkungan Universitas Andalas, selanjutnya disebut sebagai <strong>PIHAK KEDUA</strong>.
    </p>

    <p>
        Dengan ini kedua belah pihak sepakat melaksanakan serah terima fisik Barang Milik Universitas Andalas (BM UNAND)
        @if($referensiTeks)
            berdasarkan <strong>{{ $referensiTeks }}</strong>
        @endif
        dengan ketentuan sebagai berikut:
    </p>

    <div class="pasal-judul">Pasal 1</div>
    <p>
        <strong>PIHAK PERTAMA</strong> menyerahkan secara fisik kepada <strong>PIHAK KEDUA</strong>, dan <strong>PIHAK KEDUA</strong> menyatakan telah memeriksa serta menerima dengan baik dari <strong>PIHAK PERTAMA</strong> barang-barang inventaris
        @if($keteranganTambahan)
            ({{ $keteranganTambahan }})
        @endif
        sebagaimana tercantum pada tabel rincian berikut:
    </p>

    <!-- TABEL DETAIL BARANG ANTAR UNIT -->
    <table class="tabel-barang" width="100%" cellspacing="0" cellpadding="0">
        <thead>
            <tr>
                <th style="width: 22px;">No</th>
                <th style="width: 72px;">Kode Barang</th>
                <th style="width: 30px;">NUP</th>
                <th>Nama Barang</th>
                <th style="width: 82px;">Merek/Type</th>
                <th style="width: 62px;">Tgl Perolehan</th>
                <th style="width: 80px;">Nilai Perolehan</th>
                <th style="width: 54px;">Kondisi</th>
            </tr>
        </thead>
        <tbody>
            @forelse($bast->items as $idx => $item)
                @php
                    $nilai = (float) ($item->nilai_perolehan ?? $item->aset?->harga_perolehan ?? 0);
                    $totalNilai += $nilai;
                    $tglPerolehan = $item->tanggal_perolehan
                        ? $item->tanggal_perolehan->format('d/m/Y')
                        : ($item->tahun_perolehan ?: ($item->aset?->tahun_perolehan ?: '-'));
                    $merek = $item->merek_tipe ?: ($item->aset?->merek_tipe ?: ($item->spesifikasi ?: '-'));
                @endphp
                <tr>
                    <td class="tc">{{ $idx + 1 }}</td>
                    <td class="tc">{{ $item->kode_aset ?: '-' }}</td>
                    <td class="tc">{{ $item->nup ?: ($item->id_aset ?: ($idx + 1)) }}</td>
                    <td>
                        <strong>{{ $item->nama_barang }}</strong>
                        @if($item->jumlah > 1)
                            <br><span style="font-size: 8pt;">Jumlah: {{ $item->jumlah }} {{ $item->satuan ?? 'unit' }}</span>
                        @endif
                    </td>
                    <td>{{ $merek }}</td>
                    <td class="tc">{{ $tglPerolehan }}</td>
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

    <div class="pasal-judul">Pasal 2</div>
    <p>
        Sejak ditandatanganinya Berita Acara Serah Terima ini, seluruh tanggung jawab penguasaan fisik, penggunaan, pemeliharaan, pengamanan, serta pencatatan administrasi atas barang sebagaimana dimaksud pada Pasal 1 beralih sepenuhnya dari <strong>PIHAK PERTAMA</strong> kepada <strong>PIHAK KEDUA</strong> sesuai peraturan pengelolaan aset Universitas Andalas.
    </p>

    <p>
        Demikian Berita Acara Serah Terima Barang Antar Unit ini dibuat dengan sebenarnya dalam rangkap 2 (dua) bermeterai cukup yang masing-masing mempunyai kekuatan hukum yang sama untuk dipergunakan sebagaimana mestinya.
    </p>

    <!-- BLOK TANDA TANGAN BASAH + METERAI Rp10.000 (PIHAK KEDUA KIRI, PIHAK PERTAMA KANAN) -->
    <table class="ttd" width="100%" cellspacing="0" cellpadding="0">
        <tr>
            <td width="50%" style="width: 50%; vertical-align: top; text-align: center;">
                <p>&nbsp;</p>
                <p><strong>PIHAK KEDUA</strong></p>
                <p>Yang Menerima,</p>
                <p style="font-size: 9.5pt;">{{ $p2Jabatan }}</p>
                <div class="ttd-ruang"></div>
                <p class="ttd-nama">{{ $p2Nama }}</p>
                <p class="ttd-nip">NIP. {{ $p2Nip }}</p>
            </td>
            <td width="50%" style="width: 50%; vertical-align: top; text-align: center;">
                <p>Padang, {{ $tanggalFormatLengkap }}</p>
                <p><strong>PIHAK PERTAMA</strong></p>
                <p>Yang Menyerahkan,</p>
                <p style="font-size: 9.5pt;">{{ $p1Jabatan }}</p>
                <div class="ttd-ruang">
                    <span class="kotak-meterai">Meterai Rp10.000</span>
                </div>
                <p class="ttd-nama">{{ $p1Nama }}</p>
                <p class="ttd-nip">NIP. {{ $p1Nip }}</p>
            </td>
        </tr>
    </table>
</body>
</html>
