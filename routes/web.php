<?php

use App\Http\Controllers\CetakLabelController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\HakAksesController;
use App\Http\Controllers\LogAktivitasController;
use App\Http\Controllers\ModulBelumTersediaController;
use App\Http\Controllers\PanduanController;
use App\Http\Controllers\PenggunaController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReferensiController;
use App\Http\Controllers\UnitController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
});

// Halaman hasil pindai (scan) QR label inventaris aset: dapat dibuka langsung dari kamera HP maupun dari dalam aplikasi
Route::get('/aset-qr/{kodeAset}', [CetakLabelController::class, 'scan'])->name('label.scan');

Route::middleware(['auth', 'aktif'])->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');

    Route::middleware('role:operator')->group(function () {
        Route::get('/pengguna', [PenggunaController::class, 'index'])->name('pengguna.index');
        Route::get('/pengguna/create', [PenggunaController::class, 'create'])->name('pengguna.create');
        Route::post('/pengguna', [PenggunaController::class, 'store'])->name('pengguna.store');
        Route::get('/pengguna/{user}/edit', [PenggunaController::class, 'edit'])->name('pengguna.edit');
        Route::put('/pengguna/{user}', [PenggunaController::class, 'update'])->name('pengguna.update');
        Route::patch('/pengguna/{user}/status', [PenggunaController::class, 'status'])->name('pengguna.status');
        Route::delete('/pengguna/{user}', [PenggunaController::class, 'destroy'])->name('pengguna.destroy');
        Route::post('/pengguna/{user}/reset-password', [PenggunaController::class, 'resetPassword'])->name('pengguna.reset-password');
        Route::get('/unit', [UnitController::class, 'index'])->name('unit.index');
        Route::post('/unit', [UnitController::class, 'storeUnit'])->name('unit.store');
        Route::put('/unit/{unit}', [UnitController::class, 'updateUnit'])->name('unit.update');
        Route::delete('/unit/{unit}', [UnitController::class, 'destroyUnit'])->name('unit.destroy');
        Route::post('/sub-unit', [UnitController::class, 'storeSubUnit'])->name('sub-unit.store');
        Route::put('/sub-unit/{subUnit}', [UnitController::class, 'updateSubUnit'])->name('sub-unit.update');
        Route::delete('/sub-unit/{subUnit}', [UnitController::class, 'destroySubUnit'])->name('sub-unit.destroy');
        Route::get('/referensi', [ReferensiController::class, 'index'])->name('referensi.index');
        Route::post('/referensi/kategori', [ReferensiController::class, 'storeKategori'])->name('referensi.kategori.store');
        Route::put('/referensi/kategori/{kategori}', [ReferensiController::class, 'updateKategori'])->name('referensi.kategori.update');
        Route::delete('/referensi/kategori/{kategori}', [ReferensiController::class, 'destroyKategori'])->name('referensi.kategori.destroy');
        Route::post('/referensi/gedung', [ReferensiController::class, 'storeGedung'])->name('referensi.gedung.store');
        Route::put('/referensi/gedung/{gedung}', [ReferensiController::class, 'updateGedung'])->name('referensi.gedung.update');
        Route::delete('/referensi/gedung/{gedung}', [ReferensiController::class, 'destroyGedung'])->name('referensi.gedung.destroy');
        Route::get('/hak-akses', [HakAksesController::class, 'index'])->name('hak-akses.index');
        Route::get('/log-aktivitas', [LogAktivitasController::class, 'index'])->name('log-aktivitas.index');
        Route::put('/panduan/{peran}', [PanduanController::class, 'update'])->name('panduan.update');
        Route::post('/panduan/{peran}/reset', [PanduanController::class, 'resetDefault'])->name('panduan.reset');
    });

    Route::get('/panduan', [PanduanController::class, 'index'])->name('panduan');
    Route::middleware('role:kasi-aset')->group(function () {
        Route::post('/referensi/vendor', [ReferensiController::class, 'storeVendor'])->name('referensi.vendor.store');
        Route::put('/referensi/vendor/{vendor}', [ReferensiController::class, 'updateVendor'])->name('referensi.vendor.update');
        Route::delete('/referensi/vendor/{vendor}', [ReferensiController::class, 'destroyVendor'])->name('referensi.vendor.destroy');
        Route::post('/referensi/vendor/cepat', [ReferensiController::class, 'storeVendorCepat'])->name('referensi.vendor.cepat');
    });

    // Galeri komponen UI untuk tim pengembang. Hanya tersedia di environment local.
    if (app()->environment('local')) {
        Route::inertia('/komponen', 'Komponen/Galeri')->name('komponen');
    }

    // Route modul per peran (dashboard dan menu sidebar): lihat routes/modul.php
    require __DIR__.'/modul.php';
});

require __DIR__.'/auth.php';
