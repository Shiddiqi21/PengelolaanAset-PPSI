<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>{{ $judulDokumen ?? 'BERITA ACARA SERAH TERIMA (BAST)' }} - {{ $bast->nomor_bast }}</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 18mm 20mm 18mm 20mm;
        }
        body {
            font-family: 'DejaVu Serif', 'Times New Roman', Times, serif;
            font-size: 11pt;
            line-height: 1.45;
            color: #111827;
        }
        .header {
            text-align: center;
            border-bottom: 3px solid #111827;
            padding-bottom: 6px;
            margin-bottom: 14px;
        }
        .header-inner {
            border-bottom: 1px solid #111827;
            padding-bottom: 6px;
        }
        .header .univ-title {
            font-size: 11pt;
            text-transform: uppercase;
            letter-spacing: 0.3px;
            margin: 0;
            font-weight: normal;
        }
        .header .faculty-title {
            font-size: 12.5pt;
            font-weight: bold;
            text-transform: uppercase;
            margin: 2px 0;
        }
        .header .contact-info {
            font-size: 9.5pt;
            color: #1f2937;
            margin: 1px 0 0 0;
        }
        .header .web-info {
            font-size: 9pt;
            font-style: italic;
            color: #1f2937;
            margin: 1px 0 0 0;
        }
        .doc-title {
            text-align: center;
            margin-bottom: 14px;
        }
        .doc-title h2 {
            font-size: 11.5pt;
            font-weight: bold;
            text-transform: uppercase;
            margin: 0;
            line-height: 1.35;
        }
        .doc-title p {
            font-size: 10.5pt;
            margin: 2px 0 0 0;
            text-align: center;
        }
        p {
            margin: 0 0 8px 0;
            text-align: justify;
        }
        .parties-table {
            width: 100%;
            margin-bottom: 6px;
            border-collapse: collapse;
        }
        .parties-table td {
            vertical-align: top;
            padding: 1.5px 0;
            font-size: 10.5pt;
        }
        .parties-table .col-num {
            width: 22px;
        }
        .parties-table .col-label {
            width: 110px;
        }
        .parties-table .col-separator {
            width: 14px;
            text-align: center;
        }
        .items-table {
            width: 100%;
            border-collapse: collapse;
            margin: 10px 0 12px 0;
            font-size: 9.5pt;
        }
        .items-table th, .items-table td {
            border: 1px solid #111827;
            padding: 5px 6px;
            vertical-align: top;
        }
        .items-table th {
            background-color: #f3f4f6;
            text-align: center;
            font-weight: bold;
            font-size: 9pt;
        }
        .text-center {
            text-align: center;
        }
        .text-right {
            text-align: right;
        }
        .ketentuan-list {
            margin: 4px 0 10px 0;
            padding-left: 20px;
        }
        .ketentuan-list li {
            margin-bottom: 3px;
            text-align: justify;
            font-size: 10.5pt;
        }
        .signatures {
            width: 100%;
            margin-top: 22px;
            border-collapse: collapse;
        }
        .signatures td {
            width: 50%;
            vertical-align: top;
            text-align: center;
            font-size: 10.5pt;
        }
        .signatures.transfer-mode td {
            text-align: left;
            padding-left: 16px;
        }
        .signature-box {
            height: 62px;
        }
        .knowing-section {
            width: 100%;
            margin-top: 18px;
            text-align: center;
            font-size: 10.5pt;
        }
        .page-break {
            page-break-before: always;
        }
        .meta-footer {
            margin-top: 24px;
            border-top: 1px dashed #9ca3af;
            padding-top: 4px;
            font-family: 'DejaVu Sans', Arial, sans-serif;
            font-size: 7.5pt;
            color: #6b7280;
        }
    </style>
</head>
<body>

    @php
        $logoPath = public_path('images/logo-fti-ikon.png');
        $logoBase64 = (extension_loaded('gd') && file_exists($logoPath))
            ? 'data:image/png;base64,' . base64_encode(file_get_contents($logoPath))
            : null;

        $jenis = $bast->jenis_bast ?? 'penerimaan';
        $isTransfer = ($formatTemplate ?? 'serah_terima') === 'transfer_keluar';

        $selakuP1 = $bast->pihak_pertama_selaku ?: match ($jenis) {
            'penerimaan' => 'Penanggung Jawab Barang Milik UNAND',
            'hibah' => 'Pihak Pemberi Barang Hibah',
            'pengembalian', 'penghapusan' => 'Pemegang/Pengguna Barang Milik UNAND',
            'transfer_keluar' => 'Penanggung Jawab Barang Milik UNAND pada Unit Kerja Fakultas Teknologi Informasi',
            'penjualan', 'lelang' => 'Penanggung Jawab Barang Milik UNAND',
            default => 'Pihak yang Menyerahkan Barang Milik UNAND',
        };

        $selakuP2 = $bast->pihak_kedua_selaku ?: match ($jenis) {
            'penerimaan' => 'Pemegang/Pengguna Barang Milik UNAND',
            'hibah' => 'Penanggung Jawab Barang Milik UNAND (Penerima Hibah)',
            'pengembalian', 'penghapusan' => 'Penanggung Jawab Barang Milik UNAND',
            'transfer_keluar' => 'Pengelola Barang Milik UNAND',
            'penjualan', 'lelang' => 'Pihak Penerima / Pelaksana Lelang Barang Milik UNAND',
            default => 'Pemegang/Pengguna Barang Milik UNAND',
        };

        $ketentuanTransferDefault = [
            'Barang tersebut merupakan barang yang tercatat dalam administrasi Barang Milik Universitas Andalas (BM UNAND).',
            'Transfer dilakukan dari ' . ($bast->pihak_pertama_unit ?: 'Fakultas Teknologi Informasi Universitas Andalas') . ' kepada ' . ($bast->pihak_kedua_unit ?: $bast->pihak_kedua) . '.',
            'PIHAK PERTAMA bertanggung jawab memastikan kesesuaian identitas, jumlah, kondisi, dan dokumen pendukung barang yang diserahkan.',
            'PIHAK KEDUA menerima barang sesuai dengan rincian yang tercantum dalam berita acara ini.',
            'Berita acara ini menjadi dokumen pendukung untuk proses pemutakhiran data dan pencatatan mutasi barang pada unit asal dan unit tujuan sesuai ketentuan yang berlaku.',
        ];
        $daftarKetentuan = ! empty($ketentuanBaris) ? $ketentuanBaris : $ketentuanTransferDefault;

        $mengetahuiNama = $bast->mengetahui_nama ?: ($pejabatDefault['wadek2']['nama'] ?? 'Husnil Kamil, M.T.');
        $mengetahuiNip = $bast->mengetahui_nip ?: ($pejabatDefault['wadek2']['nip'] ?? '198201182008121002');
        $mengetahuiJabatan = $bast->mengetahui_jabatan ?: 'Wakil Dekan II Fakultas Teknologi Informasi Universitas Andalas';
    @endphp

    <!-- KOP SURAT RESMI UNIVERSITAS ANDALAS / FTI -->
    <div class="header">
        <div class="header-inner">
            <table style="width: 100%; border-collapse: collapse;">
                <tr>
                    @if($logoBase64)
                        <td style="width: 68px; vertical-align: middle; text-align: left;">
                            <img src="{{ $logoBase64 }}" alt="Logo Unand / FTI" style="width: 58px; height: 58px;">
                        </td>
                    @endif
                    <td style="vertical-align: middle; text-align: center;">
                        <p class="univ-title">KEMENTERIAN PENDIDIKAN TINGGI, SAINS DAN TEKNOLOGI</p>
                        <p class="univ-title" style="font-weight: bold;">UNIVERSITAS ANDALAS</p>
                        @if(! $isTransfer)
                            <p class="faculty-title">FAKULTAS TEKNOLOGI INFORMASI</p>
                            <p class="contact-info">Kampus Universitas Andalas, Limau Manis, Padang - 25163</p>
                            <p class="web-info">website: http://fti.unand.ac.id &nbsp; email: sekretariat@it.unand.ac.id</p>
                        @else
                            <p class="faculty-title">FAKULTAS TEKNOLOGI INFORMASI</p>
                            <p class="contact-info">Alamat: Gedung FTI, Kampus Limau Manis Padang - 25163</p>
                            <p class="web-info">Laman: http://fti.unand.ac.id &nbsp; e-mail: sekretariat@it.unand.ac.id</p>
                        @endif
                    </td>
                    @if($logoBase64)
                        <td style="width: 68px;"></td>
                    @endif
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
        {{-- ===================================================================== --}}
        {{-- FORMAT 1: BAST SERAH TERIMA BM UNAND (Sesuai BAST Wadek ke Kadep.pdf) --}}
        {{-- ===================================================================== --}}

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
            @if($bast->pihak_pertama_unit)
                <tr>
                    <td class="col-label">Unit Kerja</td>
                    <td class="col-separator">:</td>
                    <td>{{ $bast->pihak_pertama_unit }}</td>
                </tr>
            @endif
        </table>
        <p style="margin-bottom: 10px;">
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
            @if($bast->pihak_kedua_unit)
                <tr>
                    <td class="col-label">Unit Kerja</td>
                    <td class="col-separator">:</td>
                    <td>{{ $bast->pihak_kedua_unit }}</td>
                </tr>
            @endif
        </table>
        <p style="margin-bottom: 10px;">
            Dalam hal ini bertindak untuk dan atas nama {{ $selakuP2 }} yang selanjutnya disebut <strong>PIHAK KEDUA</strong>.
        </p>

        <!-- DASAR HUKUM & KETERANGAN -->
        <p>{{ $dasarHukum }}</p>

        <p>
            <strong>PIHAK PERTAMA</strong> dan <strong>PIHAK KEDUA</strong> sepakat melakukan serah terima Barang Milik UNAND
            @if($referensiTeks)
                ({{ $referensiTeks }})
            @endif
            @if($bast->keterangan)
                — {{ $bast->keterangan }}
            @endif
            dengan ketentuan sebagai berikut:
        </p>

        <p style="margin-bottom: 4px;">
            1. <strong>PIHAK PERTAMA</strong> menyerahkan Barang Milik UNAND kepada <strong>PIHAK KEDUA</strong> berupa:
        </p>

        <!-- TABEL BM UNAND (Mengikuti BAST Wadek ke Kadep.pdf) -->
        <table class="items-table">
            <thead>
                <tr>
                    <th style="width: 24px;">No.</th>
                    <th style="width: 82px;">Kode Aset / Jenis BM UNAND</th>
                    <th>Nama Barang &amp; Merk/Type</th>
                    <th style="width: 48px;">Jml</th>
                    <th style="width: 58px;">Tahun Pembuatan</th>
                    <th style="width: 58px;">Tahun Perolehan</th>
                    <th style="width: 78px;">Nilai (Rp)</th>
                    <th style="width: 68px;">Kondisi</th>
                </tr>
            </thead>
            <tbody>
                @forelse($bast->items as $index => $item)
                    <tr>
                        <td class="text-center">{{ $index + 1 }}</td>
                        <td class="text-center" style="font-size: 8.5pt;">
                            {{ $item->kode_aset ?: '-' }}
                            @if($item->nomor_seri)
                                <br><span style="font-size: 7.5pt; color: #4b5563;">S/N: {{ $item->nomor_seri }}</span>
                            @endif
                        </td>
                        <td>
                            <strong>{{ $item->nama_barang }}</strong>
                            @if($item->spesifikasi)
                                <br><span style="font-size: 8.5pt;">{{ $item->spesifikasi }}</span>
                            @endif
                            @if($item->keterangan)
                                <br><span style="font-size: 8pt; font-style: italic; color: #374151;">Ket: {{ $item->keterangan }}</span>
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

        <p style="margin-top: 8px;">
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
                <p style="text-align: center; margin-bottom: 2px;">Mengetahui,</p>
                <p style="text-align: center; font-weight: bold; margin-bottom: 0;">{{ $mengetahuiJabatan }}</p>
                <div style="height: 55px;"></div>
                <p style="text-align: center; font-weight: bold; text-decoration: underline; margin-bottom: 0;">{{ $mengetahuiNama }}</p>
                @if($mengetahuiNip)
                    <p style="text-align: center; font-size: 9.5pt; margin-top: 1px;">NIP. {{ $mengetahuiNip }}</p>
                @endif
            </div>
        @endif

    @else
        {{-- ================================================================================ --}}
        {{-- FORMAT 2: TRANSFER KELUAR – TRANSFER MASUK (Sesuai BAST Barang FTI Ke Luar FTI)  --}}
        {{-- ================================================================================ --}}

        <p>
            Pada hari <strong>{{ $namaHari }}</strong> tanggal <strong>{{ $tanggalHari }}</strong> bulan <strong>{{ $namaBulan }}</strong> tahun <strong>{{ ucwords($tahunTeks) }}</strong> bertempat di Padang, kami yang bertandatangan dibawah ini:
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
                <td colspan="3" style="padding-top: 3px; text-align: justify;">
                    dalam hal ini bertindak selaku {{ $selakuP1 }}, yang selanjutnya disebut <strong>PIHAK PERTAMA</strong>.
                </td>
            </tr>
        </table>

        <table class="parties-table" style="margin-top: 6px;">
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
                <td colspan="3" style="padding-top: 3px; text-align: justify;">
                    dalam hal ini bertindak selaku {{ $selakuP2 }}, yang selanjutnya disebut <strong>PIHAK KEDUA</strong>.
                </td>
            </tr>
        </table>

        <p style="margin-top: 10px;">
            Dengan ini menyatakan bahwa <strong>PIHAK PERTAMA</strong> telah menyerahkan barang kepada <strong>PIHAK KEDUA</strong> untuk dilakukan transfer keluar dari <strong>PIHAK PERTAMA</strong> dan transfer masuk ke <strong>PIHAK KEDUA</strong>
            @if($bast->keterangan)
                ({{ $bast->keterangan }})
            @endif
            , dengan rincian sebagaimana terlampir dan merupakan bagian yang tidak terpisahkan dari berita acara ini.
        </p>

        <p style="margin-bottom: 3px;"><strong>Ketentuan:</strong></p>
        <ol class="ketentuan-list">
            @foreach($daftarKetentuan as $poin)
                <li>{{ $poin }}</li>
            @endforeach
        </ol>

        <p>Demikian berita acara ini dibuat dengan sebenarnya untuk dipergunakan sebagaimana mestinya.</p>

        <table class="signatures transfer-mode">
            <tr>
                <td>
                    <br>
                    <strong>PIHAK PERTAMA</strong><br>
                    {{ $bast->pihak_pertama_jabatan ? $bast->pihak_pertama_jabatan . ',' : 'Yang Menyerahkan,' }}
                    <div class="signature-box"></div>
                    <strong>{{ $bast->pihak_pertama }}</strong>
                    @if($bast->pihak_pertama_nip)
                        <br>NIP {{ $bast->pihak_pertama_nip }}
                    @endif
                </td>
                <td>
                    Dibuat di Padang, {{ $tanggalIndoPanjang }}<br>
                    <strong>PIHAK KEDUA</strong><br>
                    {{ $bast->pihak_kedua_jabatan ? $bast->pihak_kedua_jabatan . ',' : 'Yang Menerima,' }}
                    <div class="signature-box"></div>
                    <strong>{{ $bast->pihak_kedua }}</strong>
                    @if($bast->pihak_kedua_nip)
                        <br>NIP {{ $bast->pihak_kedua_nip }}
                    @endif
                </td>
            </tr>
        </table>

        <!-- LAMPIRAN DAFTAR BARANG MILIK UNAND (Halaman 2 sesuai contoh PDF) -->
        <div class="page-break"></div>

        <table style="font-size: 9.5pt; margin-bottom: 12px; border-collapse: collapse;">
            <tr>
                <td style="width: 70px;">Lampiran</td>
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

        <p style="text-align: center; font-weight: bold; margin-bottom: 10px;">
            Daftar Barang Milik UNAND yang diserahkan dari {{ $bast->pihak_pertama_unit ?: 'Fakultas Teknologi Informasi' }} kepada {{ $bast->pihak_kedua_unit ?: $bast->pihak_kedua }}
        </p>

        <table class="items-table">
            <thead>
                <tr>
                    <th style="width: 26px;">No.</th>
                    <th style="width: 82px;">Kode Barang</th>
                    <th style="width: 54px;">NUP / S/N</th>
                    <th>Nama Barang</th>
                    <th>Merek/Type</th>
                    <th style="width: 68px;">Tahun/Tgl Perolehan</th>
                    <th style="width: 80px;">Nilai Perolehan (Rp)</th>
                    <th style="width: 64px;">Kondisi</th>
                </tr>
            </thead>
            <tbody>
                @forelse($bast->items as $index => $item)
                    <tr>
                        <td class="text-center">{{ $index + 1 }}.</td>
                        <td class="text-center" style="font-size: 8.5pt;">{{ $item->kode_aset ?: '-' }}</td>
                        <td class="text-center" style="font-size: 8.5pt;">{{ $item->nomor_seri ?: $item->jumlah }}</td>
                        <td>{{ $item->nama_barang }}</td>
                        <td>{{ $item->spesifikasi ?: '-' }}</td>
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

        <table class="signatures transfer-mode" style="margin-top: 24px;">
            <tr>
                <td>
                    <strong>PIHAK PERTAMA</strong><br>
                    {{ $bast->pihak_pertama_jabatan ? $bast->pihak_pertama_jabatan . ',' : 'Yang Menyerahkan,' }}
                    <div class="signature-box"></div>
                    <strong>{{ $bast->pihak_pertama }}</strong>
                    @if($bast->pihak_pertama_nip)
                        <br>NIP {{ $bast->pihak_pertama_nip }}
                    @endif
                </td>
                <td>
                    <strong>PIHAK KEDUA</strong><br>
                    {{ $bast->pihak_kedua_jabatan ? $bast->pihak_kedua_jabatan . ',' : 'Yang Menerima,' }}
                    <div class="signature-box"></div>
                    <strong>{{ $bast->pihak_kedua }}</strong>
                    @if($bast->pihak_kedua_nip)
                        <br>NIP {{ $bast->pihak_kedua_nip }}
                    @endif
                </td>
            </tr>
        </table>
    @endif

    <div class="meta-footer">
        <span>Sistem Informasi Pengelolaan Aset FTI Universitas Andalas • SOP 05/UN16.15.D/SOP/IV/2026</span>
        <span style="float: right;">Dicetak: {{ now()->translatedFormat('d F Y, H:i') }} WIB</span>
    </div>

</body>
</html>
