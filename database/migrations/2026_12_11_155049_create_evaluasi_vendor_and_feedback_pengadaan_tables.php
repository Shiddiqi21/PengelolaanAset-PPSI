<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('evaluasi_vendor', function (Blueprint $table) {
            $table->id('id_evaluasi_vendor');
            $table->unsignedBigInteger('id_pengajuan')->nullable();
            $table->json('pengajuan_ids')->nullable();
            $table->unsignedInteger('id_vendor_terpilih');
            $table->unsignedBigInteger('id_kasi_aset');

            // Tahap 1: Evaluasi saat pemilihan vendor
            $table->json('kandidat_vendor');
            $table->decimal('harga_penawaran_terpilih', 15, 2)->default(0);
            $table->string('lama_garansi', 100);
            $table->string('metode_pembayaran', 10); // LS | GU
            $table->unsignedInteger('estimasi_hari_pengiriman')->default(1);
            $table->text('alasan_pemilihan');
            $table->timestamp('tanggal_pemilihan')->useCurrent();

            // Tahap 2: Evaluasi saat barang diterima (satu rangkaian)
            $table->string('status_evaluasi', 20)->default('pemilihan'); // pemilihan | selesai
            $table->date('tanggal_diterima')->nullable();
            $table->string('ketepatan_pengiriman', 30)->nullable(); // tepat_waktu | terlambat
            $table->string('kesesuaian_spesifikasi', 30)->nullable(); // sesuai | kurang_sesuai | tidak_sesuai
            $table->string('kelengkapan_dokumen', 30)->nullable(); // lengkap | tidak_lengkap
            $table->unsignedTinyInteger('skor_vendor')->nullable(); // 1-5
            $table->text('catatan_penerimaan')->nullable();
            $table->timestamp('waktu_evaluasi_penerimaan')->nullable();

            $table->timestamps();

            $table->foreign('id_pengajuan')->references('id_pengajuan')->on('pengajuan')->nullOnDelete();
            $table->foreign('id_vendor_terpilih')->references('id_vendor')->on('vendor')->cascadeOnDelete();
            $table->foreign('id_kasi_aset')->references('id_pengguna')->on('pengguna')->cascadeOnDelete();
        });

        Schema::create('feedback_pengadaan', function (Blueprint $table) {
            $table->id('id_feedback_pengadaan');
            $table->unsignedBigInteger('id_pengajuan');
            $table->unsignedBigInteger('id_pengguna');
            $table->unsignedTinyInteger('rating_kesesuaian'); // 1-5
            $table->unsignedTinyInteger('rating_kualitas');   // 1-5
            $table->unsignedTinyInteger('rating_kecepatan');  // 1-5
            $table->boolean('barang_berfungsi_baik')->default(true);
            $table->text('komentar');
            $table->timestamps();

            $table->unique(['id_pengajuan', 'id_pengguna'], 'uq_feedback_pengajuan_pengguna');
            $table->foreign('id_pengajuan')->references('id_pengajuan')->on('pengajuan')->cascadeOnDelete();
            $table->foreign('id_pengguna')->references('id_pengguna')->on('pengguna')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('feedback_pengadaan');
        Schema::dropIfExists('evaluasi_vendor');
    }
};
