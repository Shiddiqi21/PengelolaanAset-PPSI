<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Surat Penolakan Pengajuan - {{ $pengajuan['nomor_pengajuan'] }}</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 18mm 20mm 18mm 20mm;
        }
        body {
            font-family: 'DejaVu Sans', Arial, Helvetica, sans-serif;
            font-size: 10.5pt;
            line-height: 1.45;
            color: #111827;
        }
        .header {
            text-align: center;
            border-bottom: 3px double #111827;
            padding-bottom: 8px;
            margin-bottom: 18px;
        }
        .header .ministry {
            font-size: 9.5pt;
            text-transform: uppercase;
            margin: 0;
        }
        .header .univ {
            font-size: 11pt;
            font-weight: bold;
            text-transform: uppercase;
            margin: 2px 0;
        }
        .header .faculty {
            font-size: 12.5pt;
            font-weight: bold;
            text-transform: uppercase;
            margin: 2px 0;
        }
        .header .contact {
            font-size: 8.5pt;
            color: #4b5563;
            margin: 2px 0 0 0;
        }
        .doc-title {
            text-align: center;
            margin-bottom: 16px;
        }
        .doc-title h2 {
            font-size: 12pt;
            font-weight: bold;
            text-transform: uppercase;
            text-decoration: underline;
            margin: 0;
        }
        .doc-title p {
            font-size: 9.5pt;
            margin: 4px 0 0 0;
            font-family: monospace;
            font-weight: bold;
        }
        .meta-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 14px;
        }
        .meta-table td {
            vertical-align: top;
            padding: 3px 0;
            font-size: 10pt;
        }
        .meta-table .label {
            width: 155px;
            font-weight: bold;
            color: #374151;
        }
        .meta-table .sep {
            width: 14px;
            text-align: center;
        }
        .box-alasan {
            border: 1.5px solid #b91c1c;
            background-color: #fef2f2;
            padding: 12px 14px;
            margin: 14px 0;
        }
        .box-alasan .box-title {
            font-size: 9.5pt;
            font-weight: bold;
            text-transform: uppercase;
            color: #991b1b;
            margin: 0 0 6px 0;
        }
        .box-alasan .box-body {
            font-size: 10.5pt;
            color: #111827;
            margin: 0;
            white-space: pre-wrap;
        }
        .items-table {
            width: 100%;
            border-collapse: collapse;
            margin: 12px 0 16px 0;
            font-size: 9pt;
        }
        .items-table th, .items-table td {
            border: 1px solid #374151;
            padding: 6px 8px;
        }
        .items-table th {
            background-color: #f3f4f6;
            font-weight: bold;
            text-transform: uppercase;
            font-size: 8.5pt;
            text-align: center;
        }
        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .ttd-wrapper {
            width: 100%;
            margin-top: 28px;
            border-collapse: collapse;
        }
        .ttd-wrapper td {
            width: 50%;
            vertical-align: top;
        }
        .ttd-box {
            text-align: left;
            padding-left: 20px;
        }
        .ttd-space {
            height: 62px;
        }
        .footer-note {
            margin-top: 24px;
            border-top: 1px solid #d1d5db;
            padding-top: 6px;
            font-size: 8pt;
            color: #6b7280;
        }
    </style>
</head>
<body>
    <div class="header">
        <p class="ministry">Kementerian Pendidikan Tinggi, Sains, dan Teknologi</p>
        <p class="univ">Universitas Andalas</p>
        <p class="faculty">Fakultas Teknologi Informasi</p>
        <p class="contact">Kampus Universitas Andalas Limau Manis, Padang 25163 • Laman: fti.unand.ac.id</p>
    </div>

    <div class="doc-title">
        <h2>Surat Pemberitahuan Penolakan Pengajuan Aset</h2>
        <p>Nomor: {{ $nomorSurat }}</p>
    </div>

    <p style="margin: 0 0 10px 0;">
        Dengan hormat, berdasarkan hasil peninjauan dan disposisi pada Sistem Informasi Pengelolaan Aset Tetap
        Fakultas Teknologi Informasi Universitas Andalas, bersama ini diberitahukan bahwa usulan pengajuan berikut
        <strong>tidak dapat disetujui (ditolak)</strong>:
    </p>

    <table class="meta-table">
        <tr>
            <td class="label">Nomor Pengajuan</td>
            <td class="sep">:</td>
            <td><strong>{{ $pengajuan['nomor_pengajuan'] }}</strong></td>
        </tr>
        <tr>
            <td class="label">Jenis Pengajuan</td>
            <td class="sep">:</td>
            <td>{{ $pengajuan['jenis_label'] }}</td>
        </tr>
        <tr>
            <td class="label">Tanggal Pengajuan</td>
            <td class="sep">:</td>
            <td>{{ $pengajuan['tanggal_pengajuan'] }}</td>
        </tr>
        <tr>
            <td class="label">Pemohon / Unit Kerja</td>
            <td class="sep">:</td>
            <td>{{ $pengajuan['pemohon']['nama_lengkap'] }} — {{ $pengajuan['pemohon']['unit_nama'] }}</td>
        </tr>
        <tr>
            <td class="label">Perihal Usulan</td>
            <td class="sep">:</td>
            <td>{{ $pengajuan['perihal'] }}</td>
        </tr>
        <tr>
            <td class="label">Status Akhir</td>
            <td class="sep">:</td>
            <td><strong style="color: #991b1b;">DITOLAK</strong></td>
        </tr>
    </table>

    <div class="box-alasan">
        <p class="box-title">Alasan Penolakan Resmi</p>
        <p class="box-body">{{ $infoPenolakan['alasan'] ?? 'Pengajuan ditolak oleh pejabat berwenang.' }}</p>
        <p style="margin: 8px 0 0 0; font-size: 9pt; color: #6b7280;">
            Diputuskan oleh: <strong>{{ $infoPenolakan['penolak_nama'] ?? '-' }}</strong>
            ({{ $infoPenolakan['penolak_peran'] ?? '-' }}) pada {{ $infoPenolakan['waktu'] ?? $tanggalCetak }} WIB.
        </p>
    </div>

    @if(count($pengajuan['items']) > 0)
        <p style="margin: 12px 0 4px 0; font-weight: bold; font-size: 9.5pt;">Rincian Objek / Barang yang Diajukan:</p>
        <table class="items-table">
            <thead>
                <tr>
                    <th style="width: 30px;">No</th>
                    <th>Nama Barang / Aset</th>
                    <th>Spesifikasi / Keterangan</th>
                    <th style="width: 55px;">Jumlah</th>
                </tr>
            </thead>
            <tbody>
                @foreach($pengajuan['items'] as $idx => $item)
                    <tr>
                        <td class="text-center">{{ $idx + 1 }}</td>
                        <td>
                            <strong>{{ $item['nama_barang'] ?? '-' }}</strong>
                            @if(!empty($item['kode_aset']) && $item['kode_aset'] !== '-')
                                <br><span style="font-family: monospace; font-size: 8.5pt; color: #4b5563;">{{ $item['kode_aset'] }}</span>
                            @endif
                        </td>
                        <td>{{ $item['spesifikasi'] ?? '-' }}</td>
                        <td class="text-center">{{ $item['jumlah'] ?? 1 }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <p style="margin: 10px 0 0 0;">
        Demikian surat pemberitahuan penolakan ini diterbitkan sebagai dasar tindak lanjut administratif di lingkungan
        unit kerja terkait. Atas perhatian dan kerja samanya diucapkan terima kasih.
    </p>

    <table class="ttd-wrapper">
        <tr>
            <td></td>
            <td class="ttd-box">
                Padang, {{ $tanggalCetak }}<br>
                <strong>{{ $infoPenolakan['penolak_peran'] ?? 'Pimpinan Fakultas' }}</strong><br>
                Fakultas Teknologi Informasi Universitas Andalas
                <div class="ttd-space"></div>
                <strong><u>{{ $infoPenolakan['penolak_nama'] ?? 'Pejabat Fakultas' }}</u></strong>
                @if(!empty($infoPenolakan['penolak_nip']))
                    <br>NIP. {{ $infoPenolakan['penolak_nip'] }}
                @endif
            </td>
        </tr>
    </table>

    <div class="footer-note">
        Dokumen ini diterbitkan secara sah melalui Sistem Informasi Pengelolaan Aset Tetap FTI Universitas Andalas
        dan berlaku sebagai pemberitahuan resmi penolakan pengajuan aset.
    </div>
</body>
</html>
