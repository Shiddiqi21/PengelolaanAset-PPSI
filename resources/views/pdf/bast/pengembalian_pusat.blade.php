<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>BAST Pengembalian Barang ke Pusat UNAND - {{ $bast->nomor_bast }}</title>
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
        .kop-univ { font-size: 13pt; font-weight: bold; text-transform: uppercase; margin: 1px 0; line-height: 1.2; }
        .kop-fakultas { font-size: 13.5pt; font-weight: bold; text-transform: uppercase; margin: 1px 0; line-height: 1.2; }
        .kop-alamat { font-size: 9pt; font-weight: normal; color: #000000; margin: 2px 0 0 0; line-height: 1.25; }
        .kop-garis { border-top: 2.5px solid #000000; border-bottom: 1px solid #000000; height: 2px; margin: 5px 0 10px 0; }
        .judul { text-align: center; margin-bottom: 10px; }
        .judul h1 { font-size: 11.5pt; font-weight: bold; text-transform: uppercase; text-decoration: underline; margin: 0; }
        .judul p { font-size: 10.5pt; font-weight: bold; margin: 2px 0 0 0; text-align: center; }
        p { margin: 0 0 6px 0; text-align: justify; }
        .tabel-pihak { width: 100%; border-collapse: collapse; margin: 2px 0 3px 0; }
        .tabel-pihak td { vertical-align: top; padding: 1px 0; font-size: 11pt; color: #000000; line-height: 1.3; }
        .tabel-pihak .col-no { width: 22px; text-align: left; }
        .tabel-pihak .col-lbl { width: 85px; text-align: left; }
        .tabel-pihak .col-sep { width: 12px; text-align: center; }
        .tabel-pihak .col-isi { width: auto; text-align: left; }
        .page-break { page-break-before: always; }
        .lampiran-title { margin-bottom: 8px; border-bottom: 1.5px solid #000000; padding-bottom: 4px; }
        .lampiran-title h2 { font-size: 11pt; font-weight: bold; text-transform: uppercase; margin: 0; }
        .lampiran-title p { font-size: 9.5pt; margin: 2px 0 0 0; text-align: left; }
        .tabel-barang { width: 100%; border-collapse: collapse; margin: 6px 0 10px 0; font-size: 9pt; color: #000000; }
        .tabel-barang th, .tabel-barang td { border: 1px solid #000000; padding: 4px 5px; vertical-align: top; }
        .tabel-barang th { background-color: #f2f2f2; text-align: center; font-weight: bold; }
        .tc { text-align: center; }
        .tr { text-align: right; }
        .nowrap { white-space: nowrap; }
        .foto-grid { width: 100%; border-collapse: collapse; margin-top: 6px; }
        .foto-grid td { width: 50%; border: 1px solid #000000; padding: 6px; vertical-align: top; text-align: center; }
        .foto-box { width: 100%; max-height: 140px; object-fit: contain; border: 1px solid #000000; }
        .foto-kosong { height: 100px; border: 1px dashed #000000; font-size: 9pt; padding-top: 40px; box-sizing: border-box; }
        .ttd { width: 100%; border-collapse: collapse; margin-top: 14px; page-break-inside: avoid; }
        .ttd td { width: 50%; vertical-align: top; text-align: center; padding: 0 10px; font-size: 10.5pt; color: #000000; }
        .ttd p { text-align: center; margin: 0 0 1px 0; }
        .ttd-ruang { height: 68px; }
        .ttd-nama { font-weight: bold; text-decoration: underline; }
        .ttd-nip { font-size: 10pt; }
    </style>
</head>
<body>
    @php
        $p1Nama = $bast->pihak_pertama ?: 'Husnil Kamil, M.T.';
        $p1Jabatan = $bast->pihak_pertama_jabatan ?: 'Wakil Dekan II Bidang Umum dan Keuangan FTI Universitas Andalas';
        $p1Nip = $bast->pihak_pertama_nip ?: '198201182008121002';

        $p2Nama = $bast->pihak_kedua ?: 'Kepala Seksi Penatausahaan, Pendayagunaan & Pengendalian Aset';
        $p2Jabatan = $bast->pihak_kedua_jabatan ?: 'Kepala Seksi Penatausahaan, Pendayagunaan & Pengendalian Aset Universitas Andalas';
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
                    <img src="{{ $logoBase64 }}" alt="Logo Universitas Andalas" class="kop-img" width="72">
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
        <h1>Berita Acara Pengembalian Barang Milik Universitas Andalas</h1>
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
    <p style="margin: 0 0 6px 0;">
        Selanjutnya disebut sebagai <strong>PIHAK PERTAMA</strong> (Yang Mengembalikan Barang).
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
    <p style="margin: 0 0 7px 0;">
        Selanjutnya disebut sebagai <strong>PIHAK KEDUA</strong> (Yang Menerima Pengembalian Barang).
    </p>

    <p>
        Dengan ini <strong>PIHAK PERTAMA</strong> mengembalikan barang lama / rusak / tidak terpakai kepada <strong>PIHAK KEDUA</strong>
        @if($referensiTeks)
            berdasarkan usulan <strong>{{ $referensiTeks }}</strong>
        @endif
        @if($keteranganTambahan)
            ({{ $keteranganTambahan }})
        @endif
        sebagaimana rincian daftar barang dan dokumentasi foto kondisi fisik barang pada <strong>Lampiran I</strong> yang merupakan bagian tidak terpisahkan dari Berita Acara ini.
    </p>

    <p>
        Sejak penandatanganan Berita Acara Pengembalian ini, barang yang dikembalikan beserta tindak lanjut penatausahaan dan penghapusannya berada dalam pengelolaan <strong>PIHAK KEDUA</strong> pada tingkat Universitas Andalas. Demikian Berita Acara ini dibuat dengan sebenarnya dalam rangkap 2 (dua) untuk dipergunakan sebagaimana mestinya.
    </p>

    <!-- BLOK TANDA TANGAN BASAH LEMBAR UTAMA (PIHAK KEDUA KIRI, PIHAK PERTAMA KANAN) -->
    <table class="ttd" width="100%" cellspacing="0" cellpadding="0">
        <tr>
            <td width="50%" style="width: 50%; vertical-align: top; text-align: center;">
                <p>&nbsp;</p>
                <p><strong>PIHAK KEDUA</strong></p>
                <p>Yang Menerima,</p>
                <p style="font-size: 10pt;">{{ $p2Jabatan }}</p>
                <div class="ttd-ruang"></div>
                <p class="ttd-nama">{{ $p2Nama }}</p>
                <p class="ttd-nip">NIP. {{ $p2Nip }}</p>
            </td>
            <td width="50%" style="width: 50%; vertical-align: top; text-align: center;">
                <p>Padang, {{ $tanggalFormatLengkap }}</p>
                <p><strong>PIHAK PERTAMA</strong></p>
                <p>Yang Mengembalikan,</p>
                <p style="font-size: 10pt;">{{ $p1Jabatan }}</p>
                <div class="ttd-ruang"></div>
                <p class="ttd-nama">{{ $p1Nama }}</p>
                <p class="ttd-nip">NIP. {{ $p1Nip }}</p>
            </td>
        </tr>
    </table>

    <!-- LAMPIRAN I: DAFTAR PENGEMBALIAN BARANG + FOTO KONDISI FISIK BARANG -->
    <div class="page-break"></div>
    <div class="lampiran-title">
        <h2>Lampiran I: Daftar Pengembalian Barang dan Foto Kondisi Fisik Barang</h2>
        <p>Berita Acara Pengembalian Barang Nomor: {{ $bast->nomor_bast }} • Tanggal: {{ $tanggalFormatLengkap }}</p>
    </div>

    <table class="tabel-barang" width="100%" cellspacing="0" cellpadding="0">
        <thead>
            <tr>
                <th style="width: 24px;">No</th>
                <th style="width: 80px;">Kode Barang</th>
                <th>Nama Barang &amp; Merek/Type</th>
                <th style="width: 52px;">Thn Perolehan</th>
                <th style="width: 48px;">Jumlah</th>
                <th style="width: 86px;">Nilai Perolehan</th>
                <th style="width: 66px;">Kondisi Fisik</th>
            </tr>
        </thead>
        <tbody>
            @forelse($bast->items as $idx => $item)
                @php
                    $nilai = (float) ($item->nilai_perolehan ?? $item->aset?->harga_perolehan ?? 0);
                    $totalNilai += $nilai;
                    $thPerolehan = $item->tahun_perolehan ?: ($item->aset?->tahun_perolehan ?: '-');
                    $merek = $item->merek_tipe ?: ($item->aset?->merek_tipe ?: $item->spesifikasi);
                @endphp
                <tr>
                    <td class="tc">{{ $idx + 1 }}</td>
                    <td class="tc">{{ $item->kode_aset ?: '-' }}</td>
                    <td>
                        <strong>{{ $item->nama_barang }}</strong>
                        @if($merek)
                            <br><span style="font-size: 8.5pt;">{{ $merek }}</span>
                        @endif
                    </td>
                    <td class="tc">{{ $thPerolehan }}</td>
                    <td class="tc">{{ $item->jumlah }} {{ $item->satuan ?? 'unit' }}</td>
                    <td class="tr nowrap">{{ $nilai > 0 ? 'Rp ' . number_format($nilai, 0, ',', '.') : '-' }}</td>
                    <td class="tc" style="text-transform: capitalize;">{{ str_replace('_', ' ', $item->kondisi ?? 'rusak_berat') }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" class="tc" style="font-style: italic;">Tidak ada rincian barang tercatat.</td>
                </tr>
            @endforelse
            @if($bast->items->count() > 0)
                <tr>
                    <td colspan="5" style="text-align: right; font-weight: bold;">Total Nilai Perolehan</td>
                    <td class="tr nowrap" style="font-weight: bold;">{{ $totalNilai > 0 ? 'Rp ' . number_format($totalNilai, 0, ',', '.') : '-' }}</td>
                    <td></td>
                </tr>
            @endif
        </tbody>
    </table>

    <!-- DOKUMENTASI FOTO KONDISI FISIK BARANG -->
    <p style="font-weight: bold; font-size: 11pt; margin-top: 12px; margin-bottom: 6px;">
        Dokumentasi Foto Kondisi Fisik Barang:
    </p>

    <table class="foto-grid" width="100%" cellspacing="0" cellpadding="0">
        @foreach($bast->items->chunk(2) as $barisItems)
            <tr>
                @foreach($barisItems as $item)
                    @php $fotoUri = $fotoItems[$item->id_item_bast] ?? null; @endphp
                    <td width="50%">
                        @if($fotoUri)
                            <img src="{{ $fotoUri }}" alt="Foto {{ $item->nama_barang }}" class="foto-box">
                        @else
                            <div class="foto-kosong">Foto kondisi fisik belum dilampirkan</div>
                        @endif
                        <p class="tc" style="font-size: 9.5pt; font-weight: bold; margin: 5px 0 1px 0;">
                            {{ $item->nama_barang }}
                        </p>
                        <p class="tc" style="font-size: 8.5pt; margin: 0;">
                            Kode: {{ $item->kode_aset ?: '-' }} • Kondisi: {{ str_replace('_', ' ', $item->kondisi ?? 'rusak_berat') }}
                        </p>
                    </td>
                @endforeach
                @if($barisItems->count() === 1)
                    <td width="50%" style="border: none;"></td>
                @endif
            </tr>
        @endforeach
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
