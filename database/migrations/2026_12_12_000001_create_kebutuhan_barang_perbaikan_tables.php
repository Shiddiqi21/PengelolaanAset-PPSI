<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kebutuhan_barang_perbaikan', function (Blueprint $table) {
            $table->id('id_kebutuhan_barang');
            $table->unsignedBigInteger('id_item_perbaikan');
            $table->unsignedBigInteger('id_evaluasi_vendor')->nullable();
            $table->unsignedInteger('id_vendor')->nullable();
            $table->unsignedBigInteger('id_teknisi')->nullable();
            $table->string('penyedia_barang', 20); // vendor | fakultas
            $table->string('nama_barang', 150);
            $table->text('spesifikasi')->nullable();
            $table->unsignedInteger('jumlah')->default(1);
            $table->text('alasan_kebutuhan');
            $table->decimal('perkiraan_harga', 15, 2)->nullable();
            $table->decimal('biaya_disetujui', 15, 2)->nullable();
            $table->string('dokumen_pendukung_path', 255)->nullable();
            $table->string('status_pengadaan', 35)->default('menunggu_persetujuan');
            $table->unsignedBigInteger('id_kasi_penyetuju')->nullable();
            $table->text('catatan_kasi')->nullable();
            $table->text('alasan_penolakan')->nullable();
            $table->timestamp('diajukan_pada')->nullable();
            $table->timestamp('diputuskan_pada')->nullable();
            $table->timestamp('tersedia_pada')->nullable();
            $table->timestamps();

            $table->foreign('id_item_perbaikan')
                ->references('id_item_perbaikan')
                ->on('item_perbaikan')
                ->cascadeOnDelete();
            $table->foreign('id_evaluasi_vendor')
                ->references('id_evaluasi_vendor')
                ->on('evaluasi_vendor')
                ->nullOnDelete();
            $table->foreign('id_vendor')
                ->references('id_vendor')
                ->on('vendor')
                ->nullOnDelete();
            $table->foreign('id_teknisi')
                ->references('id_pengguna')
                ->on('pengguna')
                ->nullOnDelete();
            $table->foreign('id_kasi_penyetuju')
                ->references('id_pengguna')
                ->on('pengguna')
                ->nullOnDelete();

            $table->index(['id_item_perbaikan', 'status_pengadaan'], 'kb_perbaikan_item_status_idx');
        });

        Schema::create('riwayat_kebutuhan_barang_perbaikan', function (Blueprint $table) {
            $table->id('id_riwayat_kebutuhan');
            $table->unsignedBigInteger('id_kebutuhan_barang');
            $table->unsignedBigInteger('id_pengguna')->nullable();
            $table->string('peran_pengguna', 50);
            $table->string('aksi', 50);
            $table->string('status_sebelum', 35)->nullable();
            $table->string('status_sesudah', 35);
            $table->decimal('nilai_biaya', 15, 2)->nullable();
            $table->text('catatan')->nullable();
            $table->timestamp('waktu');
            $table->timestamps();

            $table->foreign('id_kebutuhan_barang')
                ->references('id_kebutuhan_barang')
                ->on('kebutuhan_barang_perbaikan')
                ->cascadeOnDelete();
            $table->foreign('id_pengguna')
                ->references('id_pengguna')
                ->on('pengguna')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('riwayat_kebutuhan_barang_perbaikan');
        Schema::dropIfExists('kebutuhan_barang_perbaikan');
    }
};
