<?php

namespace App\Services;

use App\Models\BeritaAcara;
use Carbon\Carbon;

class BastDocumentService
{
    public const DASAR_HUKUM_DEFAULT = 'Berdasarkan Peraturan Rektor Nomor 10 Tahun 2023 tentang Pengelolaan Kekayaan Berupa Barang Milik Universitas Andalas.';

    /**
     * Siapkan seluruh data dokumen BAST yang bersih, baku, dan bebas duplikasi
     * untuk digunakan oleh template PDF dan pratinjau BAST.
     *
     * @param  array<string, array<string, string>>  $pejabatDefault
     * @return array<string, mixed>
     */
    public function siapkanDataDokumen(BeritaAcara $beritaAcara, array $pejabatDefault = []): array
    {
        Carbon::setLocale('id');

        $beritaAcara->loadMissing([
            'items.aset',
            'penerimaan.vendor',
            'pengajuan.pemohon.unit',
            'pengajuan.itemPenghapusan',
        ]);

        $tanggal = Carbon::parse($beritaAcara->tanggal_bast);

        $namaHari = $tanggal->translatedFormat('l');
        $tanggalHari = $this->terbilang((int) $tanggal->format('d'));
        $namaBulan = $tanggal->translatedFormat('F');
        $tahunTeks = $this->terbilang((int) $tanggal->format('Y'));
        $tanggalFormatLengkap = $tanggal->format('j-n-Y');
        $tanggalIndoPanjang = $tanggal->translatedFormat('d F Y');

        $jenis = $beritaAcara->jenis_bast ?? 'penerimaan';
        $formatTemplate = $beritaAcara->format_template
            ?: ($jenis === 'transfer_keluar' ? 'transfer_keluar' : 'serah_terima');

        $judulDokumen = $this->bersihkanTeksDinas($beritaAcara->judul_bast) ?: match ($jenis) {
            'penerimaan' => 'BERITA ACARA SERAH TERIMA (BAST)',
            'hibah' => 'BERITA ACARA SERAH TERIMA BARANG HIBAH',
            'mutasi' => 'BERITA ACARA SERAH TERIMA MUTASI ASET',
            'pengembalian', 'penghapusan' => 'BERITA ACARA PENGEMBALIAN BARANG MILIK UNAND',
            'transfer_keluar' => 'BERITA ACARA TRANSFER KELUAR DAN TRANSFER MASUK BARANG MILIK UNAND DARI FAKULTAS TEKNOLOGI INFORMASI',
            'penjualan', 'lelang' => 'BERITA ACARA SERAH TERIMA ASET LELANG',
            default => 'BERITA ACARA SERAH TERIMA (BAST)',
        };

        $dasarHukum = $this->bersihkanTeksDinas($beritaAcara->dasar_hukum) ?: self::DASAR_HUKUM_DEFAULT;

        $ketentuanBaris = [];
        if ($beritaAcara->ketentuan) {
            $ketentuanBaris = array_values(array_filter(
                array_map(
                    fn ($line) => $this->bersihkanTeksDinas($line),
                    preg_split('/\r\n|\r|\n/', $beritaAcara->ketentuan) ?: []
                ),
                fn ($line) => $line !== ''
            ));
        }

        $selakuP1 = $this->bersihkanTeksDinas($beritaAcara->pihak_pertama_selaku) ?: match ($jenis) {
            'penerimaan' => 'Penanggung Jawab Barang Milik UNAND',
            'hibah' => 'Pihak Pemberi Barang Hibah',
            'pengembalian', 'penghapusan' => 'Pemegang/Pengguna Barang Milik UNAND',
            'transfer_keluar' => 'Penanggung Jawab Barang Milik UNAND pada Unit Kerja Fakultas Teknologi Informasi',
            'penjualan', 'lelang' => 'Penanggung Jawab Barang Milik UNAND',
            default => 'Pihak yang Menyerahkan Barang Milik UNAND',
        };

        $selakuP2 = $this->bersihkanTeksDinas($beritaAcara->pihak_kedua_selaku) ?: match ($jenis) {
            'penerimaan' => 'Pemegang/Pengguna Barang Milik UNAND',
            'hibah' => 'Penanggung Jawab Barang Milik UNAND (Penerima Hibah)',
            'pengembalian', 'penghapusan' => 'Penanggung Jawab Barang Milik UNAND',
            'transfer_keluar' => 'Pengelola Barang Milik UNAND',
            'penjualan', 'lelang' => 'Pihak Penerima atau Pelaksana Lelang Barang Milik UNAND',
            default => 'Pemegang/Pengguna Barang Milik UNAND',
        };

        $p1Unit = $this->bersihkanTeksDinas($beritaAcara->pihak_pertama_unit);
        $p2Unit = $this->bersihkanTeksDinas($beritaAcara->pihak_kedua_unit);

        $ketentuanTransferDefault = [
            'Barang tersebut merupakan barang yang tercatat dalam administrasi Barang Milik Universitas Andalas (BM UNAND).',
            'Transfer dilakukan dari ' . ($p1Unit ?: 'Fakultas Teknologi Informasi Universitas Andalas') . ' kepada ' . ($p2Unit ?: $beritaAcara->pihak_kedua) . '.',
            'PIHAK PERTAMA bertanggung jawab memastikan kesesuaian identitas, jumlah, kondisi, dan dokumen pendukung barang yang diserahkan.',
            'PIHAK KEDUA menerima barang sesuai dengan rincian yang tercantum dalam berita acara ini.',
            'Berita acara ini menjadi dokumen pendukung untuk proses pemutakhiran data dan pencatatan mutasi barang pada unit asal dan unit tujuan sesuai ketentuan yang berlaku.',
        ];

        $keteranganRingkas = $this->susunKeteranganRingkas($beritaAcara);

        $logoPngPath = public_path('images/logo-unand.png');
        $logoJpgPath = public_path('images/logo-unand.jpg');
        if (extension_loaded('gd') && is_file($logoPngPath)) {
            $logoBase64 = 'data:image/png;base64,' . base64_encode((string) file_get_contents($logoPngPath));
        } elseif (is_file($logoJpgPath)) {
            $logoBase64 = 'data:image/jpeg;base64,' . base64_encode((string) file_get_contents($logoJpgPath));
        } else {
            $logoBase64 = null;
        }

        $mengetahuiNama = $this->bersihkanTeksDinas($beritaAcara->mengetahui_nama)
            ?: ($pejabatDefault['wadek2']['nama'] ?? 'Husnil Kamil, M.T.');
        $mengetahuiNip = trim((string) ($beritaAcara->mengetahui_nip ?: ($pejabatDefault['wadek2']['nip'] ?? '198201182008121002')));
        $mengetahuiJabatan = $this->bersihkanTeksDinas($beritaAcara->mengetahui_jabatan)
            ?: 'Wakil Dekan II Fakultas Teknologi Informasi Universitas Andalas';

        return [
            'bast' => $beritaAcara,
            'logoBase64' => $logoBase64,
            'judulDokumen' => $judulDokumen,
            'formatTemplate' => $formatTemplate,
            'isTransfer' => $formatTemplate === 'transfer_keluar',
            'dasarHukum' => $dasarHukum,
            'ketentuanBaris' => $ketentuanBaris,
            'daftarKetentuan' => ! empty($ketentuanBaris) ? $ketentuanBaris : $ketentuanTransferDefault,
            'pejabatDefault' => $pejabatDefault,
            'namaHari' => $namaHari,
            'tanggalHari' => $tanggalHari,
            'tanggalAngka' => (int) $tanggal->format('d'),
            'namaBulan' => $namaBulan,
            'tahunTeks' => $tahunTeks,
            'tanggalFormatLengkap' => $tanggalFormatLengkap,
            'tanggalIndoPanjang' => $tanggalIndoPanjang,
            'keteranganRingkas' => $keteranganRingkas,
            'selakuP1' => $selakuP1,
            'selakuP2' => $selakuP2,
            'p1Unit' => $p1Unit,
            'p2Unit' => $p2Unit,
            'mengetahuiNama' => $mengetahuiNama,
            'mengetahuiNip' => $mengetahuiNip,
            'mengetahuiJabatan' => $mengetahuiJabatan,
        ];
    }

    /**
     * Bersihkan tanda baca dekoratif gaya AI (em-dash, en-dash dekoratif, double hyphen, bullet)
     * menjadi tanda baca resmi surat dinas bahasa Indonesia.
     */
    public function bersihkanTeksDinas(?string $teks): string
    {
        if ($teks === null || trim($teks) === '') {
            return '';
        }

        $hasil = preg_replace('/\s*\[Arsip:[^\]]*\]/u', '', $teks) ?? $teks;
        $hasil = preg_replace('/\s*(?:—|–|--+|•)\s*/u', ', ', $hasil) ?? $hasil;
        $hasil = preg_replace('/,\s*,+/', ',', $hasil) ?? $hasil;
        $hasil = preg_replace('/\s{2,}/', ' ', $hasil) ?? $hasil;

        return trim($hasil, " \t\n\r\0\x0B,;");
    }

    /**
     * Susun satu klausa keterangan ringkas dan baku tanpa duplikasi nomor nota,
     * nomor pengajuan, maupun metode perolehan.
     */
    public function susunKeteranganRingkas(BeritaAcara $beritaAcara): ?string
    {
        $ketBersih = $this->bersihkanTeksDinas($beritaAcara->keterangan);
        $ketLower = mb_strtolower($ketBersih);

        $tambahan = [];

        if ($beritaAcara->penerimaan) {
            $nomorNota = trim((string) $beritaAcara->penerimaan->nomor_nota);
            if ($nomorNota !== '' && ! str_contains($ketLower, mb_strtolower($nomorNota))) {
                $tambahan[] = 'berdasarkan Nota ' . $nomorNota;
            }

            $metode = $this->bersihkanTeksDinas($beritaAcara->penerimaan->metode_perolehan);
            if ($metode !== '' && ! str_contains($ketLower, mb_strtolower($metode))) {
                $tambahan[] = 'metode perolehan ' . $metode;
            }
        }

        if ($beritaAcara->pengajuan) {
            $nomorPengajuan = trim((string) $beritaAcara->pengajuan->nomor_pengajuan);
            if ($nomorPengajuan !== '' && ! str_contains($ketLower, mb_strtolower($nomorPengajuan))) {
                $tambahan[] = 'Pengajuan Nomor ' . $nomorPengajuan;
            }

            $itemHps = $beritaAcara->pengajuan->itemPenghapusan?->first();
            if ($itemHps && $itemHps->jalur_penghapusan) {
                $jalurLabel = ucfirst(str_replace('_', ' ', $itemHps->jalur_penghapusan));
                if (! str_contains($ketLower, mb_strtolower($jalurLabel)) && ! str_contains($ketLower, mb_strtolower($itemHps->jalur_penghapusan))) {
                    $tambahan[] = 'tindak lanjut ' . $jalurLabel;
                }
                if ($itemHps->nilai_penjualan) {
                    $hargaFmt = number_format((float) $itemHps->nilai_penjualan, 0, ',', '.');
                    if (! str_contains($ketLower, $hargaFmt)) {
                        $tambahan[] = 'harga lelang Rp ' . $hargaFmt;
                    }
                }
            }
        }

        $bagian = [];
        if ($ketBersih !== '') {
            $bagian[] = $ketBersih;
        }
        foreach ($tambahan as $item) {
            $bagian[] = $item;
        }

        if (empty($bagian)) {
            return null;
        }

        return implode(', ', $bagian);
    }

    private function terbilang(int $angka): string
    {
        $angka = abs($angka);
        $bilangan = ['', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan', 'sepuluh', 'sebelas'];

        if ($angka < 12) {
            return $bilangan[$angka];
        }
        if ($angka < 20) {
            return $this->terbilang($angka - 10) . ' belas';
        }
        if ($angka < 100) {
            return $this->terbilang((int) ($angka / 10)) . ' puluh' . ($angka % 10 ? ' ' . $this->terbilang($angka % 10) : '');
        }
        if ($angka < 200) {
            return 'seratus' . ($angka % 100 ? ' ' . $this->terbilang($angka % 100) : '');
        }
        if ($angka < 1000) {
            return $this->terbilang((int) ($angka / 100)) . ' ratus' . ($angka % 100 ? ' ' . $this->terbilang($angka % 100) : '');
        }
        if ($angka < 2000) {
            return 'seribu' . ($angka % 1000 ? ' ' . $this->terbilang($angka % 1000) : '');
        }
        if ($angka < 1000000) {
            return $this->terbilang((int) ($angka / 1000)) . ' ribu' . ($angka % 1000 ? ' ' . $this->terbilang($angka % 1000) : '');
        }

        return (string) $angka;
    }
}
