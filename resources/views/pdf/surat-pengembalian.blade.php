<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Surat Pengembalian Barang - {{ $pengajuan->nomor_pengajuan }}</title>
    <style>
        @page { size: A4 portrait; margin: 16mm 18mm 16mm 18mm; }
        body { font-family: 'DejaVu Sans', Arial, Helvetica, sans-serif; font-size: 9.8pt; line-height: 1.45; color: #111827; }
        .kop { border-bottom: 3px double #111827; padding-bottom: 8px; margin-bottom: 14px; }
        .kop table { width: 100%; border-collapse: collapse; }
        .kop .kementerian { font-size: 9.5pt; text-transform: uppercase; letter-spacing: 0.4px; margin: 0; }
        .kop .univ { font-size: 10.5pt; font-weight: bold; text-transform: uppercase; margin: 1px 0; }
        .kop .fakultas { font-size: 12.5pt; font-weight: bold; text-transform: uppercase; margin: 1px 0; }
        .kop .alamat { font-size: 8pt; color: #374151; margin: 2px 0 0 0; }
        .judul { text-align: center; margin-bottom: 14px; }
        .judul h1 { font-size: 11.8pt; font-weight: bold; text-transform: uppercase; text-decoration: underline; margin: 0; }
        .judul p { font-size: 9.5pt; font-weight: bold; margin: 3px 0 0 0; }
        p { margin: 0 0 8px 0; text-align: justify; }
        .meta { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        .meta td { vertical-align: top; padding: 2px 0; font-size: 9.5pt; }
        .meta .lbl { width: 145px; font-weight: bold; color: #374151; }
        .meta .sep { width: 14px; text-align: center; }
        .kotak-keputusan { border: 1px solid #9ca3af; background-color: #f9fafb; padding: 8px 10px; margin: 10px 0 12px 0; font-size: 9.3pt; }
        .tabel-barang { width: 100%; border-collapse: collapse; margin: 10px 0 14px 0; font-size: 8.5pt; }
        .tabel-barang th, .tabel-barang td { border: 1px solid #1f2937; padding: 5px 6px; vertical-align: top; }
        .tabel-barang th { background-color: #f3f4f6; text-align: center; font-weight: bold; }
        .tc { text-align: center; }
        .tr { text-align: right; }
        .ttd { width: 100%; border-collapse: collapse; margin-top: 24px; page-break-inside: avoid; }
        .ttd td { width: 50%; vertical-align: top; text-align: center; padding: 0 10px; font-size: 9.3pt; }
        .ttd-ruang { height: 62px; }
        .ttd-nama { font-weight: bold; text-decoration: underline; margin-bottom: 2px; }
        .ttd-nip { font-size: 8.5pt; color: #374151; margin: 0; }
        .mengetahui { text-align: center; margin-top: 18px; page-break-inside: avoid; font-size: 9.3pt; }
        .catatan-kaki { margin-top: 20px; border-top: 1px dashed #9ca3af; padding-top: 5px; font-size: 7.5pt; color: #6b7280; }
    </style>
</head>
<body>
    <!-- KOP SURAT FTI UNAND -->
    <div class="kop">
        <table>
            <tr>
                @if(!empty($logoBase64))
                    <td style="width: 56px; vertical-align: middle; text-align: left;">
                        <img src="{{ $logoBase64 }}" alt="Logo FTI" style="width: 48px; height: 48px;">
                    </td>
                @endif
                <td style="vertical-align: middle; text-align: center;">
                    <p class="kementerian">Kementerian Pendidikan Tinggi, Sains, dan Teknologi</p>
                    <p class="univ">Universitas Andalas</p>
                    <p class="fakultas">Fakultas Teknologi Informasi</p>
                    <p class="alamat">Gedung FTI Kampus Limau Manis, Padang 25163 • Laman: https://fti.unand.ac.id • Pos-el: fti@unand.ac.id</p>
                </td>
                @if(!empty($logoBase64))
                    <td style="width: 56px;"></td>
                @endif
            </tr>
        </table>
    </div>

    <!-- JUDUL -->
    <div class="judul">
        <h1>Surat Pengembalian Barang</h1>
        <p>Nomor Referensi: {{ $pengajuan->nomor_pengajuan }}</p>
    </div>

    <table class="meta">
        <tr>
            <td class="lbl">Tanggal</td>
            <td class="sep">:</td>
            <td>{{ $tanggalSurat }}</td>
        </tr>
        <tr>
            <td class="lbl">Perihal</td>
            <td class="sep">:</td>
            <td><strong>{{ $perihal }}</strong></td>
        </tr>
        <tr>
            <td class="lbl">Unit Pengembali</td>
            <td class="sep">:</td>
            <td>{{ $pengajuan->pemohon?->unit?->nama_unit ?? 'Fakultas Teknologi Informasi' }}</td>
        </tr>
        <tr>
            <td class="lbl">Penanggung Jawab Unit</td>
            <td class="sep">:</td>
            <td>{{ $pengajuan->pemohon?->nama_lengkap ?? '-' }} (NIP. {{ $pengajuan->pemohon?->nip ?? '-' }})</td>
        </tr>
        <tr>
            <td class="lbl">Dasar Pengembalian</td>
            <td class="sep">:</td>
            <td>{{ $dasarUsulan }}</td>
        </tr>
    </table>

    <p>
        Dengan hormat, bersama surat ini kami mengembalikan barang milik Fakultas Teknologi Informasi Universitas Andalas yang dalam kondisi rusak / tidak terpakai kepada pihak Fakultas melalui alur disposisi Dekan untuk dilakukan tindak lanjut pengelolaan aset sesuai rincian berikut:
    </p>

    <table class="tabel-barang">
        <thead>
            <tr>
                <th style="width: 24px;">No</th>
                <th style="width: 90px;">Kode Aset</th>
                <th>Nama Barang &amp; Kategori</th>
                <th style="width: 54px;">Tahun</th>
                <th style="width: 85px;">Nilai Perolehan</th>
                <th style="width: 68px;">Kondisi</th>
            </tr>
        </thead>
        <tbody>
            @forelse($pengajuan->itemPenghapusan as $idx => $item)
                @php $aset = $item->aset; @endphp
                <tr>
                    <td class="tc">{{ $idx + 1 }}</td>
                    <td class="tc">{{ $aset?->kode_aset ?? '-' }}</td>
                    <td>
                        <strong>{{ $aset?->nama_barang ?? '-' }}</strong>
                        @if($aset?->kategori)
                            <br><span style="font-size: 7.8pt; color: #4b5563;">Kategori: {{ $aset->kategori->nama_kategori }}</span>
                        @endif
                    </td>
                    <td class="tc">{{ $aset?->tahun_perolehan ?? '-' }}</td>
                    <td class="tr">{{ $aset?->harga_perolehan ? 'Rp ' . number_format((float) $aset->harga_perolehan, 0, ',', '.') : '-' }}</td>
                    <td class="tc" style="text-transform: capitalize;">{{ str_replace('_', ' ', $aset?->kondisi ?? 'rusak_berat') }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" class="tc" style="font-style: italic; color: #6b7280;">Tidak ada daftar barang tercatat.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <p><strong>Penjelasan Kondisi:</strong> {{ $alasan }}</p>

    <div class="kotak-keputusan">
        <strong>Keputusan Tindak Lanjut Fakultas:</strong> {{ $labelTindakLanjut }}
        @if($tindakLanjut === 'dilelang')
            <br><strong>Harga Lelang:</strong>
            {{ $hargaLelang !== null ? 'Rp ' . number_format((float) $hargaLelang, 0, ',', '.') : 'Belum ditetapkan' }}
        @endif
    </div>

    <p>
        Demikian Surat Pengembalian Barang ini dibuat dengan sebenarnya untuk dipergunakan sebagai bukti penyerahan kembali barang kepada Fakultas Teknologi Informasi Universitas Andalas.
    </p>

    <!-- TANDA TANGAN -->
    <table class="ttd">
        <tr>
            <td>
                <p class="tc" style="margin-bottom: 2px;">Yang Mengembalikan,</p>
                <p class="tc" style="font-size: 8.6pt;">{{ $pengajuan->pemohon?->unit?->nama_unit ?? 'Unit Pengusul' }}</p>
                <div class="ttd-ruang"></div>
                <p class="tc ttd-nama">{{ $pengajuan->pemohon?->nama_lengkap ?? '-' }}</p>
                <p class="tc ttd-nip">NIP. {{ $pengajuan->pemohon?->nip ?? '-' }}</p>
            </td>
            <td>
                <p class="tc" style="margin-bottom: 2px;">Padang, {{ $tanggalSurat }}</p>
                <p class="tc" style="margin-bottom: 2px;">Yang Menerima (Fakultas),</p>
                <p class="tc" style="font-size: 8.6pt;">Wakil Dekan II Bidang Umum dan Keuangan</p>
                <div class="ttd-ruang"></div>
                <p class="tc ttd-nama">Husnil Kamil, M.T.</p>
                <p class="tc ttd-nip">NIP. 198201182008121002</p>
            </td>
        </tr>
    </table>

    <div class="mengetahui">
        <p class="tc" style="margin-bottom: 2px;">Mengetahui,</p>
        <p class="tc" style="font-weight: bold; margin-bottom: 0;">Dekan Fakultas Teknologi Informasi Universitas Andalas</p>
        <div style="height: 54px;"></div>
        <p class="tc ttd-nama">Dr. Ahmad Syafruddin Indrapriyatna, M.T.</p>
        <p class="tc ttd-nip">NIP. 196608121993031002</p>
    </div>

    <div class="catatan-kaki">
        <span>Surat Pengembalian Barang • Sistem Informasi Pengelolaan Aset FTI Universitas Andalas</span>
        <span style="float: right;">Dicetak: {{ now()->translatedFormat('d F Y, H:i') }} WIB</span>
    </div>
</body>
</html>
