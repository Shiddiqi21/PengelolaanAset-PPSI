<?php
use App\Http\Controllers\AsetController;
use App\Http\Controllers\BastController;
use App\Http\Controllers\CetakLabelController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EvaluasiVendorController;
use App\Http\Controllers\FeedbackPengadaanController;
use App\Http\Controllers\KartuKendaliController;
use App\Http\Controllers\KebutuhanBarangPerbaikanController;
use App\Http\Controllers\LaporanController;
use App\Http\Controllers\LokasiController;
use App\Http\Controllers\ModulBelumTersediaController;
use App\Http\Controllers\MutasiController;
use App\Http\Controllers\PemeliharaanController;
use App\Http\Controllers\PenerimaanController;
use App\Http\Controllers\PengadaanController;
use App\Http\Controllers\PengajuanController;
use App\Http\Controllers\PenghapusanController;
use App\Http\Controllers\PerbaikanController;
use App\Http\Controllers\TeknisiTugasController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Route modul per peran
|--------------------------------------------------------------------------
| Setiap menu sidebar (lihat app/Support/MenuPeran.php) punya satu route di sini.
| Route yang modulnya belum dibuat memakai ModulBelumTersediaController sebagai
| halaman sementara. Untuk membuat modul sungguhan, GANTI controller pada baris
| route tersebut (nama route dan URL jangan diubah agar menu tetap menyala), contoh:
|
|   Route::get('/master-aset', [AsetController::class, 'index'])->name('aset.index');
|
| Pembatasan peran memakai middleware role:. Akun dengan beberapa peran lolos
| bila memiliki salah satu peran yang diminta.
*/

$sementara = ModulBelumTersediaController::class;

Route::middleware('role:operator')->group(function () {
    Route::get('/operator', [DashboardController::class, 'operator'])->name('operator.dashboard');
});

Route::middleware('role:kasi-aset')->prefix('kasi-aset')->group(function () {
    Route::get('/', [DashboardController::class, 'kasiAset'])->name('kasi-aset.dashboard');
    Route::get('/disposisi', [PengajuanController::class, 'disposisiKasiIndex'])->name('kasi-aset.disposisi');
    Route::post('/disposisi/tetapkan-vendor', [PengajuanController::class, 'tetapkanVendorKasi'])->name('kasi-aset.disposisi.tetapkan-vendor');
    Route::post('/disposisi/terima-grup-vendor', [PengajuanController::class, 'terimaBarangGrupVendorKasi'])->name('kasi-aset.disposisi.terima-grup-vendor');
    Route::post('/disposisi/item/{itemPengadaan}/terima', [PengajuanController::class, 'catatPenerimaanItemKasi'])
        ->whereNumber('itemPengadaan')
        ->name('kasi-aset.disposisi.item.terima');
    Route::post('/disposisi/item/{itemPengadaan}/teruskan-operator', [PengajuanController::class, 'teruskanItemKeOperatorKasi'])
        ->whereNumber('itemPengadaan')
        ->name('kasi-aset.disposisi.item.teruskan');
    Route::get('/evaluasi-vendor', [EvaluasiVendorController::class, 'index'])->name('kasi-aset.evaluasi-vendor');
    Route::post('/evaluasi-vendor/pemilihan', [EvaluasiVendorController::class, 'storePemilihan'])->name('kasi-aset.evaluasi-vendor.pemilihan');
    Route::put('/evaluasi-vendor/{evaluasiVendor}/pemilihan', [EvaluasiVendorController::class, 'updatePemilihan'])->name('kasi-aset.evaluasi-vendor.pemilihan.update');
    Route::post('/evaluasi-vendor/{evaluasiVendor}/penerimaan', [EvaluasiVendorController::class, 'storePenerimaan'])->name('kasi-aset.evaluasi-vendor.penerimaan');
    Route::post('/disposisi/{pengajuan}/eksekusi-langsung', [PengajuanController::class, 'eksekusiLangsungKasi'])
        ->whereNumber('pengajuan')
        ->name('kasi-aset.disposisi.eksekusi-langsung');
    Route::post('/disposisi/{pengajuan}', [PengajuanController::class, 'prosesDisposisiKasi'])->name('kasi-aset.disposisi.proses');
    Route::get('/monitoring-penerimaan', [PenerimaanController::class, 'monitoringKasi'])->name('kasi-aset.monitoring-penerimaan');
    Route::post('/monitoring-penerimaan/{penerimaan}', [PenerimaanController::class, 'verifikasiMonitoringKasi'])->name('kasi-aset.monitoring-penerimaan.verifikasi');
    Route::get('/tindak-lanjut-teknisi', [TeknisiTugasController::class, 'tindakLanjutKasiIndex'])->name('kasi-aset.tindak-lanjut');
    Route::post('/tindak-lanjut-teknisi/perbaikan/{itemPerbaikan}', [TeknisiTugasController::class, 'prosesTindakLanjutKasiPerbaikan'])
        ->whereNumber('itemPerbaikan')
        ->name('kasi-aset.tindak-lanjut.perbaikan');
    Route::post('/tindak-lanjut-teknisi/pemeliharaan/{pemeliharaan}', [TeknisiTugasController::class, 'prosesTindakLanjutKasiPemeliharaan'])
        ->whereNumber('pemeliharaan')
        ->name('kasi-aset.tindak-lanjut.pemeliharaan');

    // Evaluasi & Pemilihan Vendor oleh Kasi Aset (Perbaikan & Pemeliharaan)
    Route::post('/evaluasi-vendor/{tipe}/{id}/penawaran', [EvaluasiVendorController::class, 'simpanPenawaran'])
        ->whereIn('tipe', ['perbaikan', 'pemeliharaan'])
        ->whereNumber('id')
        ->name('kasi-aset.evaluasi-vendor.penawaran.store');
    Route::delete('/evaluasi-vendor/penawaran/{penawaranVendor}', [EvaluasiVendorController::class, 'hapusPenawaran'])
        ->whereNumber('penawaranVendor')
        ->name('kasi-aset.evaluasi-vendor.penawaran.destroy');
    Route::post('/evaluasi-vendor/{tipe}/{id}/tetapkan', [EvaluasiVendorController::class, 'tetapkanVendor'])
        ->whereIn('tipe', ['perbaikan', 'pemeliharaan'])
        ->whereNumber('id')
        ->name('kasi-aset.evaluasi-vendor.tetapkan');
    Route::post('/evaluasi-vendor/{evaluasiVendor}/hasil', [EvaluasiVendorController::class, 'simpanEvaluasiHasil'])
        ->whereNumber('evaluasiVendor')
        ->name('kasi-aset.evaluasi-vendor.hasil');

    // Persetujuan & Tindak Lanjut Pengadaan Barang Tambahan (Perbaikan)
    Route::post('/kebutuhan-barang/{kebutuhanBarang}/proses', [KebutuhanBarangPerbaikanController::class, 'prosesKasi'])
        ->whereNumber('kebutuhanBarang')
        ->name('kasi-aset.kebutuhan-barang.proses');
});

Route::middleware('role:operator,kasi-aset')->group(function () use ($sementara) {
    // Master Aset
    Route::get('/master-aset', [AsetController::class, 'index'])->name('aset.index');
    Route::get('/master-aset/ekspor', [AsetController::class, 'export'])->name('aset.export');
    Route::post('/master-aset/impor', [AsetController::class, 'import'])->name('aset.import');
    Route::get('/master-aset/create', [AsetController::class, 'create'])->name('aset.create');
    Route::post('/master-aset', [AsetController::class, 'store'])->name('aset.store');
    Route::get('/master-aset/{aset}', [AsetController::class, 'show'])->whereNumber('aset')->name('aset.show');
    Route::get('/master-aset/{aset}/edit', [AsetController::class, 'edit'])->whereNumber('aset')->name('aset.edit');
    Route::put('/master-aset/{aset}', [AsetController::class, 'update'])->whereNumber('aset')->name('aset.update');
    Route::delete('/master-aset/{aset}', [AsetController::class, 'destroy'])->whereNumber('aset')->name('aset.destroy');

    // Lokasi dan Penanggung Jawab
    Route::get('/lokasi', [LokasiController::class, 'index'])->name('lokasi.index');
    Route::get('/lokasi/ekspor', [LokasiController::class, 'export'])->name('lokasi.export');
    Route::post('/lokasi/penetapan-pj', [LokasiController::class, 'tetapkanPj'])->name('lokasi.penetapan-pj');
    Route::post('/lokasi', [LokasiController::class, 'store'])->name('lokasi.store');
    Route::put('/lokasi/{ruangan}', [LokasiController::class, 'update'])->whereNumber('ruangan')->name('lokasi.update');
    Route::delete('/lokasi/{ruangan}', [LokasiController::class, 'destroy'])->whereNumber('ruangan')->name('lokasi.destroy');

    // Pemeriksaan / Antrean Eksekusi Pengajuan
    Route::get('/pemeriksaan', [PengajuanController::class, 'indexOperator'])->name('pemeriksaan.index');
    Route::post('/pemeriksaan/{pengajuan}', [PengajuanController::class, 'prosesPemeriksaanOperator'])->name('pemeriksaan.proses');

    Route::get('/penerimaan', [PenerimaanController::class, 'index'])->name('penerimaan.index');
    Route::post('/penerimaan', [PenerimaanController::class, 'store'])->name('penerimaan.store');
    Route::get('/penerimaan/item/{itemPenerimaan}/foto', [PenerimaanController::class, 'lihatFotoItem'])
        ->whereNumber('itemPenerimaan')
        ->name('penerimaan.item.foto');
    Route::get('/evaluasi-vendor/{evaluasiVendor}/nota', [EvaluasiVendorController::class, 'lihatNota'])
        ->whereNumber('evaluasiVendor')
        ->name('evaluasi-vendor.nota');
    Route::get('/disposisi/item/{itemPengadaan}/nota', [PengajuanController::class, 'lihatNotaItem'])
        ->whereNumber('itemPengadaan')
        ->name('disposisi.item.nota');
    Route::get('/mutasi', [MutasiController::class, 'indexOperator'])->name('mutasi.index');
    Route::post('/mutasi/{pengajuan}/proses', [MutasiController::class, 'proses'])->name('mutasi.proses');
    Route::get('/penghapusan', [PenghapusanController::class, 'indexOperator'])->name('penghapusan.index');
    Route::post('/penghapusan/{pengajuan}/proses', [PenghapusanController::class, 'proses'])->name('penghapusan.proses');

    // Perbaikan
    Route::get('/perbaikan', [PerbaikanController::class, 'indexOperator'])->name('perbaikan.index');
    Route::post('/perbaikan/{itemPerbaikan}/tugaskan', [PerbaikanController::class, 'tugaskanTeknisi'])->name('perbaikan.tugaskan');
    Route::post('/perbaikan/{itemPerbaikan}/selesai-vendor', [PerbaikanController::class, 'selesaikanVendor'])->name('perbaikan.selesai-vendor');

    // Pemeliharaan
    Route::get('/pemeliharaan', [PemeliharaanController::class, 'index'])->name('pemeliharaan.index');
    Route::post('/pemeliharaan', [PemeliharaanController::class, 'store'])->name('pemeliharaan.store');
    Route::put('/pemeliharaan/{pemeliharaan}', [PemeliharaanController::class, 'update'])->name('pemeliharaan.update');
    Route::delete('/pemeliharaan/{pemeliharaan}', [PemeliharaanController::class, 'destroy'])->name('pemeliharaan.destroy');

    Route::get('/cetak-label', [CetakLabelController::class, 'index'])->name('label.index');
    Route::get('/kartu-kendali', [KartuKendaliController::class, 'index'])->name('kartu-kendali.index');
    Route::get('/kartu-kendali/pdf', [KartuKendaliController::class, 'cetakPdf'])->name('kartu-kendali.pdf');
    Route::patch('/kartu-kendali/{ruangan}/identitas', [KartuKendaliController::class, 'updateIdentitas'])->whereNumber('ruangan')->name('kartu-kendali.identitas.update');

    // Arsip BAST
    Route::get('/arsip-bast', [BastController::class, 'index'])->name('bast.index');
    Route::post('/arsip-bast', [BastController::class, 'store'])->name('bast.store');
    Route::put('/arsip-bast/{beritaAcara}', [BastController::class, 'update'])->name('bast.update');
    Route::delete('/arsip-bast/{beritaAcara}', [BastController::class, 'destroy'])->name('bast.destroy');
    Route::get('/arsip-bast/{beritaAcara}/pdf', [BastController::class, 'cetakPdf'])->name('bast.pdf');
    Route::post('/arsip-bast/{beritaAcara}/arsipkan', [BastController::class, 'arsipkan'])->name('bast.arsipkan');

    Route::get('/laporan', [LaporanController::class, 'index'])->name('laporan.index');
    Route::post('/laporan/tutup-periode', [LaporanController::class, 'tutupPeriode'])->name('laporan.tutup-periode');
});

Route::middleware('role:pimpinan1,pimpinan2')->prefix('pimpinan')->group(function () use ($sementara) {
    Route::get('/', [DashboardController::class, 'pimpinan'])->name('pimpinan.dashboard');
    Route::get('/persetujuan', [PengajuanController::class, 'indexPimpinan'])->name('pimpinan.persetujuan');
    Route::get('/persetujuan/{pengajuan}', [PengajuanController::class, 'showPimpinan'])->name('pimpinan.persetujuan.show');
    Route::post('/persetujuan/{pengajuan}', [PengajuanController::class, 'prosesPimpinan'])->name('pimpinan.persetujuan.proses');
    Route::get('/laporan', [LaporanController::class, 'pimpinan'])->name('pimpinan.laporan');
    Route::get('/laporan/pratinjau', [LaporanController::class, 'pratinjau'])->name('pimpinan.laporan.pratinjau');
});

Route::middleware('role:kepala-kantor')->prefix('kepala-kantor')->group(function () use ($sementara) {
    Route::get('/', [DashboardController::class, 'kepalaKantor'])->name('kepala-kantor.dashboard');
    Route::get('/pengajuan', [PengajuanController::class, 'indexKepalaKantor'])->name('kepala-kantor.pengajuan');
    Route::post('/pengajuan/tetapkan-vendor', [PengajuanController::class, 'tetapkanVendorItem'])->name('kepala-kantor.pengajuan.tetapkan-vendor');
    Route::post('/pengajuan/disposisi-vendor', [PengajuanController::class, 'disposisiGrupVendor'])->name('kepala-kantor.pengajuan.disposisi-vendor');
    Route::get('/pengajuan/{pengajuan}', [PengajuanController::class, 'showKepalaKantor'])->name('kepala-kantor.pengajuan.show');
    Route::post('/pengajuan/{pengajuan}', [PengajuanController::class, 'prosesKepalaKantor'])->name('kepala-kantor.pengajuan.proses');
    Route::get('/laporan', [LaporanController::class, 'kepalaKantor'])->name('kepala-kantor.laporan');
    Route::get('/laporan/pratinjau', [LaporanController::class, 'pratinjauKepalaKantor'])->name('kepala-kantor.laporan.pratinjau');
});

Route::middleware('role:pemohon')->prefix('pemohon')->group(function () use ($sementara) {
    Route::get('/', [DashboardController::class, 'pemohon'])->name('pemohon.dashboard');

    // Daftar Aset Unit
    Route::get('/aset-unit', [AsetController::class, 'asetUnit'])->name('pemohon.aset-unit');
    Route::get('/aset-unit/{aset}', [AsetController::class, 'showAsetUnit'])->whereNumber('aset')->name('pemohon.aset-unit.show');

    // Pengajuan Pengadaan
    Route::get('/pengajuan/pengadaan', [PengadaanController::class, 'create'])->name('pemohon.pengadaan');
    Route::post('/pengajuan/pengadaan', [PengadaanController::class, 'store'])->name('pemohon.pengadaan.store');

    // Pengajuan Perbaikan
    Route::get('/pengajuan/perbaikan', [PerbaikanController::class, 'pengajuanPemohon'])->name('pemohon.perbaikan');
    Route::post('/pengajuan/perbaikan', [PerbaikanController::class, 'store'])->name('pemohon.perbaikan.store');

    // Pengajuan Mutasi
    Route::get('/pengajuan/mutasi', [MutasiController::class, 'create'])->name('pemohon.mutasi');
    Route::post('/pengajuan/mutasi', [MutasiController::class, 'store'])->name('pemohon.pengajuan.mutasi.store');
    Route::get('/pengajuan/mutasi/{pengajuan}/edit', [MutasiController::class, 'edit'])->name('pemohon.mutasi.edit');
    Route::match(['put', 'patch', 'post'], '/pengajuan/mutasi/{pengajuan}', [MutasiController::class, 'update'])->name('pemohon.mutasi.update');

    // Pengajuan Penghapusan
    Route::get('/pengajuan/penghapusan', [PenghapusanController::class, 'create'])->name('pemohon.penghapusan');
    Route::get('/pengajuan/penghapusan/baru', [PenghapusanController::class, 'create'])->name('pemohon.pengajuan.penghapusan.create');
    Route::post('/pengajuan/penghapusan', [PenghapusanController::class, 'store'])->name('pemohon.pengajuan.penghapusan.store');
    Route::get('/pengajuan/penghapusan/{pengajuan}/edit', [PenghapusanController::class, 'edit'])->name('pemohon.penghapusan.edit');
    Route::match(['put', 'patch', 'post'], '/pengajuan/penghapusan/{pengajuan}', [PenghapusanController::class, 'update'])->name('pemohon.penghapusan.update');

    // Riwayat Pengajuan
    Route::get('/pengajuan', [PengajuanController::class, 'indexPemohon'])->name('pemohon.pengajuan');
    Route::get('/pengajuan/{pengajuan}', [PengajuanController::class, 'showPemohon'])->name('pemohon.pengajuan.show');
    Route::get('/pengajuan/{pengajuan}/edit', [PengadaanController::class, 'edit'])->name('pemohon.pengajuan.edit');
    Route::match(['put', 'patch', 'post'], '/pengajuan/{pengajuan}', [PengadaanController::class, 'update'])->name('pemohon.pengajuan.update');
    Route::post('/pengajuan/{pengajuan}/kirim', [PengajuanController::class, 'kirimDraft'])->name('pemohon.pengajuan.kirim');
    Route::delete('/pengajuan/{pengajuan}', [PengajuanController::class, 'destroyDraft'])->name('pemohon.pengajuan.destroy');

    Route::get('/riwayat-perpindahan', [AsetController::class, 'riwayatPerpindahan'])->name('pemohon.riwayat-perpindahan');
});

Route::middleware('role:pegawai')->prefix('pegawai')->group(function () use ($sementara) {
    Route::get('/usulan', [PengajuanController::class, 'indexPegawai'])->name('pegawai.usulan');
    Route::post('/usulan/pengadaan', [PengajuanController::class, 'storeUsulanPengadaanPegawai'])->name('pegawai.usulan.pengadaan.store');
    Route::post('/usulan/perbaikan', [PengajuanController::class, 'storeUsulanPerbaikanPegawai'])->name('pegawai.usulan.perbaikan.store');
    Route::post('/usulan/mutasi', [PengajuanController::class, 'storeUsulanMutasiPegawai'])->name('pegawai.usulan.mutasi.store');
    Route::post('/usulan/penghapusan', [PengajuanController::class, 'storeUsulanPenghapusanPegawai'])->name('pegawai.usulan.penghapusan.store');
    Route::get('/riwayat-pengajuan', [PengajuanController::class, 'riwayatPegawai'])->name('pegawai.riwayat-pengajuan');
    Route::get('/riwayat-pengajuan/{pengajuan}', [PengajuanController::class, 'showPegawai'])->whereNumber('pengajuan')->name('pegawai.riwayat-pengajuan.show');
});

Route::middleware('role:teknisi')->prefix('teknisi')->group(function () use ($sementara) {
    Route::get('/', [DashboardController::class, 'teknisi'])->name('teknisi.dashboard');
    Route::get('/tugas', [TeknisiTugasController::class, 'index'])->name('teknisi.tugas');
    Route::post('/tugas/{itemPerbaikan}', [TeknisiTugasController::class, 'update'])->name('teknisi.tugas.update');
    Route::post('/tugas/{itemPerbaikan}/kebutuhan-barang', [KebutuhanBarangPerbaikanController::class, 'store'])
        ->whereNumber('itemPerbaikan')
        ->name('teknisi.perbaikan.kebutuhan-barang.store');
    Route::post('/kebutuhan-barang/{kebutuhanBarang}/perbaiki', [KebutuhanBarangPerbaikanController::class, 'perbaiki'])
        ->whereNumber('kebutuhanBarang')
        ->name('teknisi.kebutuhan-barang.perbaiki');
    Route::post('/pemeliharaan/{pemeliharaan}/kebutuhan-barang', [KebutuhanBarangPerbaikanController::class, 'storePemeliharaan'])
        ->whereNumber('pemeliharaan')
        ->name('teknisi.pemeliharaan.kebutuhan-barang.store');
    Route::match(['put', 'post'], '/pemeliharaan/{pemeliharaan}', [TeknisiTugasController::class, 'updatePemeliharaan'])->name('teknisi.pemeliharaan.update');
    Route::get('/riwayat', [TeknisiTugasController::class, 'riwayat'])->name('teknisi.riwayat');
});

Route::middleware('role:pemohon,pegawai')->group(function () {
    Route::get('/feedback-pengadaan', [FeedbackPengadaanController::class, 'index'])->name('feedback-pengadaan.index');
    Route::post('/feedback-pengadaan/{pengajuan}', [FeedbackPengadaanController::class, 'store'])->whereNumber('pengajuan')->name('feedback-pengadaan.store');
});

Route::middleware('auth')->group(function () {
    Route::get('/pegawai', [DashboardController::class, 'pegawai'])->name('pegawai.dashboard');
    Route::get('/pegawai/aset', [AsetController::class, 'asetPribadi'])->name('pegawai.aset');
    Route::get('/pegawai/aset/{aset}', [AsetController::class, 'showAsetPribadi'])->whereNumber('aset')->name('pegawai.aset.show');
    Route::get('/dokumen/{dokumen}/unduh', [PengajuanController::class, 'unduhDokumen'])->name('dokumen.unduh');
    Route::get('/perbaikan/item/{itemPerbaikan}/foto', [PengajuanController::class, 'lihatFotoPerbaikan'])
        ->whereNumber('itemPerbaikan')
        ->name('perbaikan.foto');
    // Bukti pemeriksaan Perbaikan
    Route::get('/perbaikan/item/{itemPerbaikan}/bukti-pemeriksaan', [TeknisiTugasController::class, 'lihatBuktiPerbaikan'])
        ->whereNumber('itemPerbaikan')
        ->name('perbaikan.bukti');

    // Dokumen kebutuhan barang tambahan Perbaikan
    Route::get('/perbaikan/kebutuhan-barang/{kebutuhanBarang}/dokumen', [KebutuhanBarangPerbaikanController::class, 'lihatDokumen'])
        ->whereNumber('kebutuhanBarang')
        ->name('perbaikan.kebutuhan-barang.dokumen');

    // Bukti pemeriksaan Pemeliharaan
    Route::get('/pemeliharaan/{pemeliharaan}/bukti-pemeriksaan', [TeknisiTugasController::class, 'lihatBuktiPemeliharaan'])
        ->whereNumber('pemeliharaan')
        ->name('pemeliharaan.bukti');

    // Dokumen penawaran dan hasil evaluasi vendor
    Route::get('/evaluasi-vendor/penawaran/{penawaranVendor}/dokumen', [EvaluasiVendorController::class, 'lihatDokumenPenawaran'])
        ->whereNumber('penawaranVendor')
        ->name('evaluasi-vendor.penawaran.dokumen');

    Route::get('/evaluasi-vendor/hasil/{evaluasiHasil}/bukti', [EvaluasiVendorController::class, 'lihatBuktiHasil'])
        ->whereNumber('evaluasiHasil')
        ->name('evaluasi-vendor.hasil.bukti');

    // Foto item Pengadaan
    Route::get('/pengadaan/item/{itemPengadaan}/foto', [PengajuanController::class, 'lihatFotoPengadaan'])
        ->whereNumber('itemPengadaan')
        ->name('pengadaan.foto');
});
