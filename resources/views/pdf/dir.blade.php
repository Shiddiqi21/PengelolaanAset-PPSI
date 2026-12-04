<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Daftar Inventaris Ruangan (DIR) Tahun {{ $tahunDir }} - {{ $ruanganAktif['nama_ruangan'] ?? 'FTI' }}</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 18mm 18mm 18mm 18mm;
        }
        body {
            font-family: 'DejaVu Serif', 'Times New Roman', Times, serif;
            font-size: 10.5pt;
            line-height: 1.35;
            color: #111827;
        }
        .header {
            text-align: center;
            margin-bottom: 12px;
        }
        .header p {
            margin: 0;
            font-weight: bold;
            text-transform: uppercase;
            font-size: 10.5pt;
            line-height: 1.3;
        }
        .doc-title {
            text-align: center;
            margin: 10px 0 12px 0;
            font-weight: bold;
            text-transform: uppercase;
            font-size: 10.5pt;
        }
        .meta-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 8px;
            font-size: 10pt;
        }
        .meta-table td {
            padding: 1.5px 0;
            vertical-align: top;
        }
        .meta-label {
            width: 195px;
            text-transform: uppercase;
        }
        .meta-sep {
            width: 14px;
            text-align: center;
        }
        .dir-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 9.5pt;
        }
        .dir-table th, .dir-table td {
            border: 1px solid #111827;
            padding: 3.5px 6px;
            vertical-align: middle;
        }
        .dir-table th {
            text-align: center;
            font-weight: normal;
            background-color: #ffffff;
        }
        .text-center {
            text-align: center;
        }
        .warning-box {
            border: 1px solid #111827;
            border-top: none;
            padding: 8px 8px;
            font-size: 9.5pt;
            text-align: left;
            line-height: 1.4;
        }
        .signatures {
            width: 100%;
            margin-top: 22px;
            border-collapse: collapse;
            font-size: 10pt;
        }
        .signatures td {
            width: 50%;
            vertical-align: top;
            text-align: left;
            padding-right: 16px;
        }
        .signatures td.col-right {
            padding-left: 48px;
            padding-right: 0;
        }
        .sign-space {
            height: 62px;
        }
    </style>
</head>
<body>

    @php
        $logoPath = public_path('images/logo-fti-ikon.png');
        $logoBase64 = (extension_loaded('gd') && file_exists($logoPath))
            ? 'data:image/png;base64,' . base64_encode(file_get_contents($logoPath))
            : null;
    @endphp

    <!-- KOP INSTANSI RESMI DIR FTI UNAND DENGAN LOGO DI SEBELAH KIRI -->
    <div class="header" style="border-bottom: 2px solid #111827; padding-bottom: 8px;">
        <table style="width: 100%; border-collapse: collapse;">
            <tr>
                @if($logoBase64)
                    <td style="width: 64px; vertical-align: middle; text-align: left;">
                        <img src="{{ $logoBase64 }}" alt="Logo FTI" style="width: 54px; height: 54px;">
                    </td>
                @endif
                <td style="vertical-align: middle; text-align: center;">
                    <p>KEMENTERIAN PENDIDIKAN TINGGI,</p>
                    <p>SAINS, DAN TEKNOLOGI</p>
                    <p>FAKULTAS TEKNOLOGI INFORMASI</p>
                    <p>UNIVERSITAS ANDALAS</p>
                </td>
                @if($logoBase64)
                    <td style="width: 64px;"></td>
                @endif
            </tr>
        </table>
    </div>

    <!-- JUDUL DOKUMEN -->
    <div class="doc-title">
        DAFTAR INVENTARIS RUANGAN (DIR) TAHUN {{ $tahunDir }}
    </div>

    <!-- IDENTITAS RUANGAN (4 BARIS) -->
    <table class="meta-table">
        <tr>
            <td class="meta-label">NAMA RUANGAN</td>
            <td class="meta-sep">:</td>
            <td>{{ $ruanganAktif['nama_ruangan'] ?? '-' }}</td>
        </tr>
        <tr>
            <td class="meta-label">KODE UPB</td>
            <td class="meta-sep">:</td>
            <td>{{ $ruanganAktif['kode_upb'] ?? '018' }}</td>
        </tr>
        <tr>
            <td class="meta-label">NOMOR RUANGAN</td>
            <td class="meta-sep">:</td>
            <td>{{ $ruanganAktif['nomor_ruangan'] ?? '-' }}</td>
        </tr>
        <tr>
            <td class="meta-label">UNIT PEMAKAI BARANG (UPB)</td>
            <td class="meta-sep">:</td>
            <td>{{ $ruanganAktif['unit_pemakai'] ?? ($ruanganAktif['unit'] ?? '-') }}</td>
        </tr>
    </table>

    @php
        $isRinci = ($modeTabel ?? 'dir') === 'rinci';
        $rows = $isRinci ? $daftarAset : $daftarAsetDir;
        $minBaris = 19;
        $jumlahKosong = max(0, $minBaris - count($rows));
    @endphp

    <!-- TABEL INVENTARIS BARANG (HEADER 2 TINGKAT SESUAI CONTOH RESMI DIR) -->
    <table class="dir-table">
        <thead>
            <tr>
                <th rowspan="2" style="width: 28px;">NO</th>
                <th rowspan="2">Nama Barang</th>
                <th colspan="2">Identitas Barang</th>
                <th rowspan="2" style="width: 82px;">Jumlah Barang</th>
                <th rowspan="2" style="width: 96px;">Keterangan</th>
            </tr>
            <tr>
                <th style="width: 112px;">Merk/Type</th>
                <th style="width: 78px;">Tahun Perolehan</th>
            </tr>
        </thead>
        <tbody>
            @foreach($rows as $idx => $item)
                <tr>
                    <td class="text-center">{{ $idx + 1 }}</td>
                    <td>
                        {{ $item['nama_barang'] }}
                        @if($isRinci && !empty($item['kode_aset']))
                            <span style="font-size: 8pt; color: #4b5563;">({{ $item['kode_aset'] }})</span>
                        @endif
                    </td>
                    <td>{{ $item['merek_tipe'] ?? '' }}</td>
                    <td class="text-center">{{ $isRinci ? ($item['tahun'] ?? '') : ($item['tahun_perolehan'] ?? '') }}</td>
                    <td class="text-center">{{ $isRinci ? 1 : ($item['jumlah'] ?? 1) }}</td>
                    <td class="text-center">{{ $item['keterangan'] ?? 'Baik' }}</td>
                </tr>
            @endforeach

            @for($i = 0; $i < $jumlahKosong; $i++)
                <tr>
                    <td class="text-center">{{ count($rows) + $i + 1 }}</td>
                    <td>&nbsp;</td>
                    <td>&nbsp;</td>
                    <td>&nbsp;</td>
                    <td>&nbsp;</td>
                    <td>&nbsp;</td>
                </tr>
            @endfor
        </tbody>
    </table>

    <!-- KOTAK PERINGATAN RESMI UAKPB -->
    <div class="warning-box">
        Tidak dibenarkan memindahkan barang-barang yang ada pada daftar ini tanpa sepengetahuan penanggung jawab Unit Akuntansi Kuasa Pengguna Barang (UAKPB) dan penanggung jawab ruangan ini
    </div>

    <!-- BLOK TANDA TANGAN RESMI -->
    <table class="signatures">
        <tr>
            <td>
                Padang, {{ $tanggalPosisi }}<br>
                {{ $penandatangan['uakpb']['judul'] ?? 'Penanggung Jawab UAKPB,' }}<br>
                {{ $penandatangan['uakpb']['jabatan'] ?? 'Wakil Dekan II' }}
                <div class="sign-space"></div>
                <strong>{{ $penandatangan['uakpb']['nama'] ?? 'Husnil Kamil, M.T.' }}</strong><br>
                NIP. {{ $penandatangan['uakpb']['nip'] ?? '198201182008121002' }}
            </td>
            <td class="col-right">
                <br>
                {{ $penandatangan['pj_ruangan']['judul'] ?? 'Penanggung Jawab Ruangan' }}<br>
                {{ $penandatangan['pj_ruangan']['jabatan'] ?? 'Kepala Seksi Keuangan & Aset' }}
                <div class="sign-space"></div>
                <strong>{{ $penandatangan['pj_ruangan']['nama'] ?? 'Widya Astuti, SE., M.Si' }}</strong><br>
                NIP. {{ $penandatangan['pj_ruangan']['nip'] ?? '198404202010122004' }}
            </td>
        </tr>
    </table>

</body>
</html>
