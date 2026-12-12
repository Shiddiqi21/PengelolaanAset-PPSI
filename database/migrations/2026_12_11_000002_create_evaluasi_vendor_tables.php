<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('evaluasi_vendor')) {
            Schema::create('evaluasi_vendor', function (Blueprint $table) {
                $table->id('id_evaluasi_vendor');

                // Konteks Perbaikan & Pemeliharaan (mendukung multi-siklus)
                $table->string('jenis_pekerjaan', 20)->nullable(); // 'perbaikan' | 'pemeliharaan'
                $table->unsignedInteger('nomor_siklus')->default(1);
                $table->unsignedBigInteger('id_item_perbaikan')->nullable();
                $table->unsignedBigInteger('id_pemeliharaan')->nullable();
                $table->unsignedBigInteger('id_aset')->nullable();
                $table->unsignedBigInteger('id_teknisi')->nullable();
                $table->text('alasan_teknisi')->nullable();
                $table->string('bukti_pemeriksaan_path', 255)->nullable();
                $table->timestamp('diminta_pada')->nullable();
                $table->unsignedBigInteger('id_penawaran_terpilih')->nullable();
                $table->timestamp('ditetapkan_pada')->nullable();

                // Konteks Pengadaan Barang
                $table->unsignedBigInteger('id_pengajuan')->nullable();
                $table->json('pengajuan_ids')->nullable();
                $table->json('kandidat_vendor')->nullable();
                $table->decimal('harga_penawaran_terpilih', 15, 2)->nullable()->default(0);
                $table->string('lama_garansi', 100)->nullable();
                $table->string('metode_pembayaran', 20)->nullable(); // LS | GU | langsung | gu | utang
                $table->unsignedInteger('estimasi_hari_pengiriman')->nullable()->default(1);
                $table->timestamp('tanggal_pemilihan')->nullable();
                $table->date('tanggal_diterima')->nullable();
                $table->string('ketepatan_pengiriman', 30)->nullable(); // tepat_waktu | terlambat
                $table->string('kesesuaian_spesifikasi', 30)->nullable(); // sesuai | kurang_sesuai | tidak_sesuai
                $table->string('kelengkapan_dokumen', 30)->nullable(); // lengkap | tidak_lengkap
                $table->unsignedTinyInteger('skor_vendor')->nullable(); // 1-5
                $table->text('catatan_penerimaan')->nullable();
                $table->timestamp('waktu_evaluasi_penerimaan')->nullable();

                // Kolom Bersama (Perbaikan, Pemeliharaan, & Pengadaan)
                $table->unsignedBigInteger('id_kasi_aset')->nullable();
                $table->unsignedInteger('id_vendor_terpilih')->nullable();
                $table->text('alasan_pemilihan')->nullable();
                $table->text('catatan_kasi')->nullable();
                $table->string('status_evaluasi', 30)->default('draft_penawaran'); // draft_penawaran | vendor_ditetapkan | selesai_dievaluasi | pemilihan | selesai
                $table->timestamps();

                // Unique gabungan berbasis siklus agar 1 item/pemeliharaan dapat memiliki beberapa siklus evaluasi
                $table->unique(['id_item_perbaikan', 'nomor_siklus'], 'evaluasi_vendor_item_siklus_unique');
                $table->unique(['id_pemeliharaan', 'nomor_siklus'], 'evaluasi_vendor_pmh_siklus_unique');

                $table->foreign('id_item_perbaikan')->references('id_item_perbaikan')->on('item_perbaikan')->nullOnDelete();
                $table->foreign('id_pemeliharaan')->references('id_pemeliharaan')->on('pemeliharaan_aset')->nullOnDelete();
                $table->foreign('id_aset')->references('id_aset')->on('aset')->nullOnDelete();
                $table->foreign('id_teknisi')->references('id_pengguna')->on('pengguna')->nullOnDelete();
                $table->foreign('id_kasi_aset')->references('id_pengguna')->on('pengguna')->nullOnDelete();
                $table->foreign('id_vendor_terpilih')->references('id_vendor')->on('vendor')->nullOnDelete();
                $table->foreign('id_pengajuan')->references('id_pengajuan')->on('pengajuan')->nullOnDelete();
            });
        }

        if (! Schema::hasTable('penawaran_vendor')) {
            Schema::create('penawaran_vendor', function (Blueprint $table) {
                $table->id('id_penawaran_vendor');
                $table->unsignedBigInteger('id_evaluasi_vendor');
                $table->unsignedInteger('id_vendor');
                $table->decimal('harga_penawaran', 15, 2);
                $table->text('rincian_pekerjaan');
                $table->string('garansi_pekerjaan', 150)->nullable();
                $table->string('garansi_suku_cadang', 150)->nullable();
                $table->string('metode_pembayaran', 20); // langsung | gu | utang
                $table->string('estimasi_waktu_pengerjaan', 100)->nullable();
                $table->string('estimasi_waktu_pengiriman', 100)->nullable();
                $table->string('ketersediaan_suku_cadang', 150)->nullable();
                $table->date('masa_berlaku_penawaran')->nullable();
                $table->string('dokumen_penawaran_path', 255)->nullable();
                $table->text('catatan_penawaran')->nullable();
                $table->boolean('is_terpilih')->default(false);
                $table->timestamps();

                $table->foreign('id_evaluasi_vendor')->references('id_evaluasi_vendor')->on('evaluasi_vendor')->cascadeOnDelete();
                $table->foreign('id_vendor')->references('id_vendor')->on('vendor');
            });
        }

        if (! Schema::hasTable('evaluasi_hasil_vendor')) {
            Schema::create('evaluasi_hasil_vendor', function (Blueprint $table) {
                $table->id('id_evaluasi_hasil');
                $table->unsignedBigInteger('id_evaluasi_vendor')->unique();
                $table->unsignedInteger('id_vendor');
                $table->unsignedBigInteger('id_evaluator');
                $table->string('kesesuaian_kebutuhan', 40); // sesuai | sebagian_sesuai | tidak_sesuai
                $table->string('kualitas_pekerjaan', 40); // sangat_baik | baik | cukup | kurang
                $table->string('ketepatan_waktu', 40); // lebih_cepat | tepat_waktu | terlambat
                $table->decimal('biaya_aktual', 15, 2)->nullable();
                $table->string('kesesuaian_biaya', 40); // sesuai_penawaran | lebih_hemat | melebihi_penawaran
                $table->string('kesesuaian_material', 150)->nullable();
                $table->string('garansi_realisasi', 150)->nullable();
                $table->text('kelebihan_vendor')->nullable();
                $table->text('kekurangan_vendor')->nullable();
                $table->text('catatan_evaluasi')->nullable();
                $table->string('bukti_hasil_path', 255)->nullable();
                $table->timestamp('dievaluasi_pada')->nullable();
                $table->timestamps();

                $table->foreign('id_evaluasi_vendor')->references('id_evaluasi_vendor')->on('evaluasi_vendor')->cascadeOnDelete();
                $table->foreign('id_vendor')->references('id_vendor')->on('vendor');
                $table->foreign('id_evaluator')->references('id_pengguna')->on('pengguna');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('evaluasi_hasil_vendor');
        Schema::dropIfExists('penawaran_vendor');
        Schema::dropIfExists('evaluasi_vendor');
    }
};
