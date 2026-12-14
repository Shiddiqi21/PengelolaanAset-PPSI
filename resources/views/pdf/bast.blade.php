<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>{{ $judulDokumen ?? 'BERITA ACARA SERAH TERIMA (BAST)' }} - {{ $bast->nomor_bast }}</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 1.0cm 1.7cm 1.0cm 1.7cm;
        }
        body {
            font-family: 'Times New Roman', Times, serif;
            font-size: 10.5pt;
            line-height: 1.2;
            color: #000000;
            margin: 0;
            padding: 0;
        }
        .header {
            border-bottom: 0.75pt solid #000000;
            padding-bottom: 0;
            margin-bottom: 7pt;
        }
        .header-inner {
            border-bottom: 2.5pt solid #000000;
            padding-bottom: 3pt;
            margin-bottom: 1.5pt;
        }
        .kop-table {
            width: 100%;
            border-collapse: collapse;
        }
        .kop-table td {
            vertical-align: middle;
            padding: 0;
        }
        .kop-logo-col {
            width: 2.1cm;
            text-align: left;
        }
        .kop-spacer-col {
            width: 2.1cm;
        }
        .kop-text-col {
            text-align: center;
        }
        .kop-baris-1 {
            font-size: 11pt;
            font-weight: normal;
            text-transform: uppercase;
            line-height: 1.15;
            margin: 0;
            text-align: center;
        }
        .kop-baris-2 {
            font-size: 13pt;
            font-weight: bold;
            text-transform: uppercase;
            line-height: 1.15;
            margin: 1pt 0 0 0;
            text-align: center;
        }
        .kop-baris-3 {
            font-size: 12pt;
            font-weight: bold;
            text-transform: uppercase;
            line-height: 1.15;
            margin: 1pt 0 2pt 0;
            text-align: center;
        }
        .kop-baris-4 {
            font-size: 9pt;
            font-weight: normal;
            line-height: 1.15;
            margin: 0;
            text-align: center;
        }
        .kop-baris-5 {
            font-size: 9pt;
            font-weight: normal;
            line-height: 1.15;
            margin: 1pt 0 0 0;
            text-align: center;
        }
        .doc-title {
            text-align: center;
            margin-bottom: 6pt;
        }
        .doc-title h2 {
            font-size: 11.5pt;
            font-weight: bold;
            text-transform: uppercase;
            margin: 0;
            line-height: 1.18;
        }
        .doc-title p {
            font-size: 10.5pt;
            margin: 1.5pt 0 0 0;
            text-align: center;
        }
        p {
            margin: 0 0 3.5pt 0;
            text-align: justify;
        }
        .parties-table {
            width: 100%;
            margin-bottom: 1.5pt;
            border-collapse: collapse;
        }
        .parties-table td {
            vertical-align: top;
            padding: 0.5pt 0;
            font-size: 10.5pt;
            line-height: 1.18;
        }
        .parties-table .col-num {
            width: 18pt;
        }
        .parties-table .col-label {
            width: 82pt;
        }
        .parties-table .col-separator {
            width: 10pt;
            text-align: center;
        }
        .items-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            margin: 4pt 0 5pt 0;
            font-size: 9.5pt;
        }
        .items-table th, .items-table td {
            border: 0.75pt solid #000000;
            padding: 2.5pt 4pt;
            vertical-align: top;
            line-height: 1.15;
            word-wrap: break-word;
            overflow-wrap: break-word;
        }
        .items-table th {
            background-color: #f3f4f6;
            text-align: center;
            font-weight: bold;
            font-size: 9.5pt;
            vertical-align: middle;
        }
        .item-sub {
            font-size: 8.5pt;
            color: #1f2937;
        }
        .text-center {
            text-align: center;
        }
        .text-right {
            text-align: right;
        }
        .ketentuan-list {
            margin: 3pt 0 6pt 0;
            padding-left: 16pt;
        }
        .ketentuan-list li {
            margin-bottom: 1.5pt;
            text-align: justify;
            font-size: 10.5pt;
            line-height: 1.2;
        }
        .signatures {
            width: 100%;
            margin-top: 8pt;
            border-collapse: collapse;
            table-layout: fixed;
            page-break-inside: avoid;
        }
        .signatures td {
            width: 50%;
            vertical-align: top;
            text-align: center;
            font-size: 10.5pt;
            line-height: 1.2;
            padding: 0 6pt;
        }
        .signature-box {
            height: 40pt;
        }
        .knowing-section {
            width: 100%;
            margin-top: 8pt;
            text-align: center;
            font-size: 10.5pt;
            line-height: 1.2;
            page-break-inside: avoid;
        }
        .page-break {
            page-break-before: always;
        }
    </style>
</head>
<body>

    @php
        if (! isset($logoBase64) || ! $logoBase64) {
            $logoPngPath = public_path('images/logo-unand.png');
            $logoJpgPath = public_path('images/logo-unand.jpg');
            if (extension_loaded('gd') && is_file($logoPngPath)) {
                $logoBase64 = 'data:image/png;base64,' . base64_encode((string) file_get_contents($logoPngPath));
            } elseif (is_file($logoJpgPath)) {
                $logoBase64 = 'data:image/jpeg;base64,' . base64_encode((string) file_get_contents($logoJpgPath));
            } else {
                $logoBase64 = null;
            }
        }

        $isTransfer = (bool) ($isTransfer ?? (($formatTemplate ?? 'serah_terima') === 'transfer_keluar'));
        $p1Unit = $p1Unit ?? $bast->pihak_pertama_unit;
        $p2Unit = $p2Unit ?? $bast->pihak_kedua_unit;
        $selakuP1 = $selakuP1 ?? ($bast->pihak_pertama_selaku ?: 'Pihak yang Menyerahkan Barang Milik UNAND');
        $selakuP2 = $selakuP2 ?? ($bast->pihak_kedua_selaku ?: 'Pemegang/Pengguna Barang Milik UNAND');
        $keteranganRingkas = $keteranganRingkas ?? null;
        $daftarKetentuan = $daftarKetentuan ?? [];
        $mengetahuiNama = $mengetahuiNama ?? ($bast->mengetahui_nama ?: ($pejabatDefault['wadek2']['nama'] ?? 'Husnil Kamil, M.T.'));
        $mengetahuiNip = $mengetahuiNip ?? ($bast->mengetahui_nip ?: ($pejabatDefault['wadek2']['nip'] ?? '198201182008121002'));
        $mengetahuiJabatan = $mengetahuiJabatan ?? ($bast->mengetahui_jabatan ?: 'Wakil Dekan II Fakultas Teknologi Informasi Universitas Andalas');
    @endphp

    <!-- KOP SURAT RESMI UNIVERSITAS ANDALAS / FTI -->
    <div class="header">
        <div class="header-inner">
            <table class="kop-table">
                <tr>
                    <td class="kop-logo-col">
                        @if($logoBase64)
                            <img src="{{ $logoBase64 }}" alt="Logo Universitas Andalas" style="width: 1.95cm; height: 2.36cm;">
                        @endif
                    </td>
                    <td class="kop-text-col">
                        <p class="kop-baris-1">KEMENTERIAN PENDIDIKAN TINGGI, SAINS, DAN TEKNOLOGI</p>
                        <p class="kop-baris-2">UNIVERSITAS ANDALAS</p>
                        <p class="kop-baris-3">FAKULTAS TEKNOLOGI INFORMASI</p>
                        <p class="kop-baris-4">Kampus Universitas Andalas, Limau Manis, Padang - 25163</p>
                        <p class="kop-baris-5">website: http://fti.unand.ac.id &nbsp; email: sekretariat@it.unand.ac.id</p>
                    </td>
                    <td class="kop-spacer-col"></td>
                </tr>
            </table>
        </div>
    </div>

    <!-- JUDUL DOKUMEN -->
    <div class="doc-title">
        <h2>{{ $judulDokumen }}</h2>
        <p>Nomor: {{ $bast->nomor_bast }}</p>
    </div>

    @if(! $isTransfer)
        <p>
            Pada hari ini <strong>{{ $namaHari }}</strong> tanggal <strong>{{ $tanggalAngka }}</strong> bulan <strong>{{ $namaBulan }}</strong> tahun <strong>{{ $tahunTeks }}</strong> ({{ $tanggalFormatLengkap }}), kami yang bertanda tangan di bawah ini:
        </p>

        <!-- PIHAK PERTAMA -->
        <table class="parties-table">
            <tr>
                <td class="col-label">Nama</td>
                <td class="col-separator">:</td>
                <td><strong>{{ $bast->pihak_pertama }}</strong></td>
            </tr>
            @if($bast->pihak_pertama_nip)
                <tr>
                    <td class="col-label">NIP</td>
                    <td class="col-separator">:</td>
                    <td>{{ $bast->pihak_pertama_nip }}</td>
                </tr>
            @endif
            @if($bast->pihak_pertama_jabatan)
                <tr>
                    <td class="col-label">Jabatan</td>
                    <td class="col-separator">:</td>
                    <td>{{ $bast->pihak_pertama_jabatan }}</td>
                </tr>
            @endif
            @if($p1Unit)
                <tr>
                    <td class="col-label">Unit Kerja</td>
                    <td class="col-separator">:</td>
                    <td>{{ $p1Unit }}</td>
                </tr>
            @endif
        </table>
        <p style="margin-bottom: 6pt;">
            Dalam hal ini bertindak untuk dan atas nama {{ $selakuP1 }} yang selanjutnya disebut <strong>PIHAK PERTAMA</strong>.
        </p>

        <!-- PIHAK KEDUA -->
        <table class="parties-table">
            <tr>
                <td class="col-label">Nama</td>
                <td class="col-separator">:</td>
                <td><strong>{{ $bast->pihak_kedua }}</strong></td>
            </tr>
            @if($bast->pihak_kedua_nip)
                <tr>
                    <td class="col-label">NIP</td>
                    <td class="col-separator">:</td>
                    <td>{{ $bast->pihak_kedua_nip }}</td>
                </tr>
            @endif
            @if($bast->pihak_kedua_jabatan)
                <tr>
                    <td class="col-label">Jabatan</td>
                    <td class="col-separator">:</td>
                    <td>{{ $bast->pihak_kedua_jabatan }}</td>
                </tr>
            @endif
            @if($p2Unit)
                <tr>
                    <td class="col-label">Unit Kerja</td>
                    <td class="col-separator">:</td>
                    <td>{{ $p2Unit }}</td>
                </tr>
            @endif
        </table>
        <p style="margin-bottom: 6pt;">
            Dalam hal ini bertindak untuk dan atas nama {{ $selakuP2 }} yang selanjutnya disebut <strong>PIHAK KEDUA</strong>.
        </p>

        <!-- DASAR HUKUM & KESEPAKATAN -->
        <p>{{ $dasarHukum }}</p>

        <p>
            <strong>PIHAK PERTAMA</strong> dan <strong>PIHAK KEDUA</strong> sepakat melakukan serah terima Barang Milik UNAND{{ $keteranganRingkas ? ', ' . $keteranganRingkas . ',' : '' }} dengan ketentuan sebagai berikut:
        </p>

        <p style="margin-bottom: 4pt;">
            1. <strong>PIHAK PERTAMA</strong> menyerahkan Barang Milik UNAND kepada <strong>PIHAK KEDUA</strong> berupa:
        </p>

        <!-- TABEL RINCIAN BARANG -->
        <table class="items-table">
            <thead>
                <tr>
                    <th style="width: 5%;">No.</th>
                    <th style="width: 15%;">Kode Aset</th>
                    <th style="width: 31%;">Nama Barang &amp; Merk/Type</th>
                    <th style="width: 8%;">Jml</th>
                    <th style="width: 7%;">Thn Buat</th>
                    <th style="width: 9%;">Thn Perolehan</th>
                    <th style="width: 15%;">Nilai (Rp)</th>
                    <th style="width: 10%;">Kondisi</th>
                </tr>
            </thead>
            <tbody>
                @forelse($bast->items as $index => $item)
                    <tr>
                        <td class="text-center">{{ $index + 1 }}</td>
                        <td class="text-center">
                            {{ $item->kode_aset ?: '-' }}
                            @if($item->nomor_seri)
                                <br><span class="item-sub">S/N: {{ $item->nomor_seri }}</span>
                            @endif
                        </td>
                        <td>
                            @php
                                $spesifikasiBersih = \App\Http\Controllers\BastController::bersihkanSpesifikasi($item->spesifikasi, $item->aset?->merek_tipe);
                            @endphp
                            <strong>{{ $item->nama_barang }}</strong>
                            @if($spesifikasiBersih !== '')
                                <br><span class="item-sub">{{ $spesifikasiBersih }}</span>
                            @endif
                            @if($item->keterangan)
                                <br><span class="item-sub" style="font-style: italic;">Ket: {{ $item->keterangan }}</span>
                            @endif
                        </td>
                        <td class="text-center">{{ $item->jumlah }} {{ $item->satuan ?? 'unit' }}</td>
                        <td class="text-center">{{ $item->tahun_pembuatan ?: ($item->aset?->tahun_perolehan ?? '-') }}</td>
                        <td class="text-center">{{ $item->tahun_perolehan ?: ($item->aset?->tahun_perolehan ?? '-') }}</td>
                        <td class="text-right">
                            @php
                                $nilai = $item->nilai_perolehan ?? $item->aset?->harga_perolehan;
                            @endphp
                            {{ $nilai !== null && $nilai !== '' ? number_format((float) $nilai, 0, ',', '.') : '-' }}
                        </td>
                        <td class="text-center" style="text-transform: capitalize;">{{ str_replace('_', ' ', $item->kondisi) }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="text-center" style="font-style: italic;">Tidak ada rincian barang tercatat.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>

        <p>
            2. <strong>PIHAK KEDUA</strong> telah menerima Barang Milik UNAND yang diserahkan oleh <strong>PIHAK PERTAMA</strong> sesuai rincian di atas setelah dilakukan pengecekan fisik.
        </p>

        @if(! empty($ketentuanBaris))
            @foreach($ketentuanBaris as $idxKet => $barisKet)
                <p>{{ $idxKet + 3 }}. {{ $barisKet }}</p>
            @endforeach
        @endif

        <p style="margin-top: 4pt;">
            Demikian Berita Acara Serah Terima Barang Milik UNAND ini dibuat dan ditandatangani untuk dipergunakan sebagaimana mestinya.
        </p>

        <!-- TANDA TANGAN PIHAK PERTAMA & PIHAK KEDUA -->
        <table class="signatures">
            <tr>
                <td>
                    <strong>PIHAK PERTAMA</strong><br>
                    Yang Menyerahkan,
                    <div class="signature-box"></div>
                    <strong>{{ $bast->pihak_pertama }}</strong>
                    @if($bast->pihak_pertama_nip)
                        <br>NIP. {{ $bast->pihak_pertama_nip }}
                    @endif
                </td>
                <td>
                    <strong>PIHAK KEDUA</strong><br>
                    Yang Menerima,
                    <div class="signature-box"></div>
                    <strong>{{ $bast->pihak_kedua }}</strong>
                    @if($bast->pihak_kedua_nip)
                        <br>NIP. {{ $bast->pihak_kedua_nip }}
                    @endif
                </td>
            </tr>
        </table>

        @if($bast->tampilkan_mengetahui)
            <div class="knowing-section">
                <p style="text-align: center; margin-bottom: 1pt;">Mengetahui,</p>
                <p style="text-align: center; font-weight: bold; margin-bottom: 0;">{{ $mengetahuiJabatan }}</p>
                <div style="height: 40pt;"></div>
                <p style="text-align: center; font-weight: bold; text-decoration: underline; margin-bottom: 0;">{{ $mengetahuiNama }}</p>
                @if($mengetahuiNip)
                    <p style="text-align: center; margin-top: 1pt;">NIP. {{ $mengetahuiNip }}</p>
                @endif
            </div>
        @endif
    @else
        <!-- FORMAT 2: TRANSFER KELUAR DAN TRANSFER MASUK -->
        <p>
            Pada hari <strong>{{ $namaHari }}</strong> tanggal <strong>{{ $tanggalHari }}</strong> bulan <strong>{{ $namaBulan }}</strong> tahun <strong>{{ ucwords($tahunTeks) }}</strong> bertempat di Padang, kami yang bertanda tangan di bawah ini:
        </p>

        <table class="parties-table">
            <tr>
                <td class="col-num">1.</td>
                <td class="col-label">Nama</td>
                <td class="col-separator">:</td>
                <td><strong>{{ $bast->pihak_pertama }}</strong></td>
            </tr>
            @if($bast->pihak_pertama_nip)
                <tr>
                    <td></td>
                    <td class="col-label">NIP</td>
                    <td class="col-separator">:</td>
                    <td>{{ $bast->pihak_pertama_nip }}</td>
                </tr>
            @endif
            @if($bast->pihak_pertama_jabatan)
                <tr>
                    <td></td>
                    <td class="col-label">Jabatan</td>
                    <td class="col-separator">:</td>
                    <td>{{ $bast->pihak_pertama_jabatan }}</td>
                </tr>
            @endif
            <tr>
                <td></td>
                <td colspan="3" style="padding-top: 2pt; text-align: justify;">
                    Dalam hal ini bertindak selaku {{ $selakuP1 }}, yang selanjutnya disebut <strong>PIHAK PERTAMA</strong>.
                </td>
            </tr>
        </table>

        <table class="parties-table" style="margin-top: 5pt;">
            <tr>
                <td class="col-num">2.</td>
                <td class="col-label">Nama</td>
                <td class="col-separator">:</td>
                <td><strong>{{ $bast->pihak_kedua }}</strong></td>
            </tr>
            @if($bast->pihak_kedua_nip)
                <tr>
                    <td></td>
                    <td class="col-label">NIP</td>
                    <td class="col-separator">:</td>
                    <td>{{ $bast->pihak_kedua_nip }}</td>
                </tr>
            @endif
            @if($bast->pihak_kedua_jabatan)
                <tr>
                    <td></td>
                    <td class="col-label">Jabatan</td>
                    <td class="col-separator">:</td>
                    <td>{{ $bast->pihak_kedua_jabatan }}</td>
                </tr>
            @endif
            <tr>
                <td></td>
                <td colspan="3" style="padding-top: 2pt; text-align: justify;">
                    Dalam hal ini bertindak selaku {{ $selakuP2 }}, yang selanjutnya disebut <strong>PIHAK KEDUA</strong>.
                </td>
            </tr>
        </table>

        <p style="margin-top: 7pt;">
            Dengan ini menyatakan bahwa <strong>PIHAK PERTAMA</strong> telah menyerahkan barang kepada <strong>PIHAK KEDUA</strong> untuk dilakukan transfer keluar dari <strong>PIHAK PERTAMA</strong> dan transfer masuk ke <strong>PIHAK KEDUA</strong>{{ $keteranganRingkas ? ' (' . $keteranganRingkas . ')' : '' }}, dengan rincian sebagaimana terlampir dan merupakan bagian yang tidak terpisahkan dari berita acara ini.
        </p>

        <p style="margin-bottom: 3pt;"><strong>Ketentuan:</strong></p>
        <ol class="ketentuan-list">
            @foreach($daftarKetentuan as $poin)
                <li>{{ $poin }}</li>
            @endforeach
        </ol>

        <p>Demikian berita acara ini dibuat dengan sebenarnya untuk dipergunakan sebagaimana mestinya.</p>

        <table class="signatures">
            <tr>
                <td>
                    <br>
                    <strong>PIHAK PERTAMA</strong><br>
                    {{ $bast->pihak_pertama_jabatan ? $bast->pihak_pertama_jabatan . ',' : 'Yang Menyerahkan,' }}
                    <div class="signature-box"></div>
                    <strong>{{ $bast->pihak_pertama }}</strong>
                    @if($bast->pihak_pertama_nip)
                        <br>NIP. {{ $bast->pihak_pertama_nip }}
                    @endif
                </td>
                <td>
                    Dibuat di Padang, {{ $tanggalIndoPanjang }}<br>
                    <strong>PIHAK KEDUA</strong><br>
                    {{ $bast->pihak_kedua_jabatan ? $bast->pihak_kedua_jabatan . ',' : 'Yang Menerima,' }}
                    <div class="signature-box"></div>
                    <strong>{{ $bast->pihak_kedua }}</strong>
                    @if($bast->pihak_kedua_nip)
                        <br>NIP. {{ $bast->pihak_kedua_nip }}
                    @endif
                </td>
            </tr>
        </table>

        <!-- LAMPIRAN DAFTAR BARANG MILIK UNAND (Halaman 2) -->
        <div class="page-break"></div>

        <table style="font-size: 10pt; margin-bottom: 10pt; border-collapse: collapse;">
            <tr>
                <td style="width: 65pt;">Lampiran</td>
                <td>: Berita Acara</td>
            </tr>
            <tr>
                <td>Nomor</td>
                <td>: {{ $bast->nomor_bast }}</td>
            </tr>
            <tr>
                <td>Tanggal</td>
                <td>: {{ $tanggalIndoPanjang }}</td>
            </tr>
        </table>

        <p style="text-align: center; font-weight: bold; margin-bottom: 8pt;">
            Daftar Barang Milik UNAND yang diserahkan dari {{ $p1Unit ?: 'Fakultas Teknologi Informasi' }} kepada {{ $p2Unit ?: $bast->pihak_kedua }}
        </p>

        <table class="items-table">
            <thead>
                <tr>
                    <th style="width: 4.5%;">No.</th>
                    <th style="width: 13%;">Kode Barang</th>
                    <th style="width: 8.5%;">NUP / S/N</th>
                    <th style="width: 20%;">Nama Barang</th>
                    <th style="width: 20%;">Merek/Type</th>
                    <th style="width: 10%;">Thn/Tgl Perolehan</th>
                    <th style="width: 14%;">Nilai Perolehan (Rp)</th>
                    <th style="width: 10%;">Kondisi</th>
                </tr>
            </thead>
            <tbody>
                @forelse($bast->items as $index => $item)
                    <tr>
                        <td class="text-center">{{ $index + 1 }}.</td>
                        <td class="text-center">{{ $item->kode_aset ?: '-' }}</td>
                        <td class="text-center">{{ $item->nomor_seri ?: $item->jumlah }}</td>
                        <td>{{ $item->nama_barang }}</td>
                        <td>{{ \App\Http\Controllers\BastController::bersihkanSpesifikasi($item->spesifikasi, $item->aset?->merek_tipe) ?: '-' }}</td>
                        <td class="text-center">{{ $item->tahun_perolehan ?: ($item->aset?->tahun_perolehan ?? '-') }}</td>
                        <td class="text-right">
                            @php
                                $nilai = $item->nilai_perolehan ?? $item->aset?->harga_perolehan;
                            @endphp
                            {{ $nilai !== null && $nilai !== '' ? number_format((float) $nilai, 0, ',', '.') : '-' }}
                        </td>
                        <td class="text-center" style="text-transform: capitalize;">{{ str_replace('_', ' ', $item->kondisi) }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="text-center" style="font-style: italic;">Tidak ada rincian barang tercatat.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>

        <table class="signatures" style="margin-top: 16pt;">
            <tr>
                <td>
                    <strong>PIHAK PERTAMA</strong><br>
                    {{ $bast->pihak_pertama_jabatan ? $bast->pihak_pertama_jabatan . ',' : 'Yang Menyerahkan,' }}
                    <div class="signature-box"></div>
                    <strong>{{ $bast->pihak_pertama }}</strong>
                    @if($bast->pihak_pertama_nip)
                        <br>NIP. {{ $bast->pihak_pertama_nip }}
                    @endif
                </td>
                <td>
                    <strong>PIHAK KEDUA</strong><br>
                    {{ $bast->pihak_kedua_jabatan ? $bast->pihak_kedua_jabatan . ',' : 'Yang Menerima,' }}
                    <div class="signature-box"></div>
                    <strong>{{ $bast->pihak_kedua }}</strong>
                    @if($bast->pihak_kedua_nip)
                        <br>NIP. {{ $bast->pihak_kedua_nip }}
                    @endif
                </td>
            </tr>
        </table>
    @endif

</body>
</html>
