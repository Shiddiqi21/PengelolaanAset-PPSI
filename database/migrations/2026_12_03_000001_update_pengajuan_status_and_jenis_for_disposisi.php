<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Perluas kolom status dan jenis_pengajuan pada tabel pengajuan serta
     * kolom status_baru pada riwayat_status_pengajuan agar mendukung alur
     * disposisi atas-ke-bawah (Dekan -> WD II -> Kakan -> Kasi Aset -> Operator)
     * dan jenis pengembalian secara kompatibel di MySQL maupun SQLite.
     */
    public function up(): void
    {
        Schema::table('pengajuan', function (Blueprint $table) {
            $table->string('jenis_pengajuan', 30)->change();
            $table->string('status', 40)->change();
        });

        Schema::table('riwayat_status_pengajuan', function (Blueprint $table) {
            $table->string('status_baru', 40)->change();
        });
    }

    public function down(): void
    {
        Schema::table('riwayat_status_pengajuan', function (Blueprint $table) {
            $table->string('status_baru', 20)->change();
        });

        Schema::table('pengajuan', function (Blueprint $table) {
            $table->enum('jenis_pengajuan', ['pengadaan', 'perbaikan', 'mutasi', 'penghapusan'])->change();
            $table->enum('status', [
                'draft',
                'diajukan',
                'disetujui_kadep',
                'disetujui_pimpinan',
                'diproses',
                'selesai',
                'ditolak',
            ])->change();
        });
    }
};
