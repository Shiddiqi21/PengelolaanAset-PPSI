<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('evaluasi_vendor')) {
            return;
        }

        Schema::table('evaluasi_vendor', function (Blueprint $table) {
            if (! Schema::hasColumn('evaluasi_vendor', 'jenis_pekerjaan')) {
                $table->string('jenis_pekerjaan', 20)->nullable()->after('id_evaluasi_vendor');
            }
            if (! Schema::hasColumn('evaluasi_vendor', 'nomor_siklus')) {
                $table->unsignedInteger('nomor_siklus')->default(1)->after('jenis_pekerjaan');
            }
            if (! Schema::hasColumn('evaluasi_vendor', 'id_item_perbaikan')) {
                $table->unsignedBigInteger('id_item_perbaikan')->nullable()->after('nomor_siklus');
                $table->foreign('id_item_perbaikan')->references('id_item_perbaikan')->on('item_perbaikan')->nullOnDelete();
            }
            if (! Schema::hasColumn('evaluasi_vendor', 'id_pemeliharaan')) {
                $table->unsignedBigInteger('id_pemeliharaan')->nullable()->after('id_item_perbaikan');
                $table->foreign('id_pemeliharaan')->references('id_pemeliharaan')->on('pemeliharaan_aset')->nullOnDelete();
            }
            if (! Schema::hasColumn('evaluasi_vendor', 'id_aset')) {
                $table->unsignedBigInteger('id_aset')->nullable()->after('id_pemeliharaan');
                $table->foreign('id_aset')->references('id_aset')->on('aset')->nullOnDelete();
            }
            if (! Schema::hasColumn('evaluasi_vendor', 'id_teknisi')) {
                $table->unsignedBigInteger('id_teknisi')->nullable()->after('id_aset');
                $table->foreign('id_teknisi')->references('id_pengguna')->on('pengguna')->nullOnDelete();
            }
            if (! Schema::hasColumn('evaluasi_vendor', 'alasan_teknisi')) {
                $table->text('alasan_teknisi')->nullable();
            }
            if (! Schema::hasColumn('evaluasi_vendor', 'bukti_pemeriksaan_path')) {
                $table->string('bukti_pemeriksaan_path', 255)->nullable();
            }
            if (! Schema::hasColumn('evaluasi_vendor', 'diminta_pada')) {
                $table->timestamp('diminta_pada')->nullable();
            }
            if (! Schema::hasColumn('evaluasi_vendor', 'id_penawaran_terpilih')) {
                $table->unsignedBigInteger('id_penawaran_terpilih')->nullable();
            }
            if (! Schema::hasColumn('evaluasi_vendor', 'ditetapkan_pada')) {
                $table->timestamp('ditetapkan_pada')->nullable();
            }
            if (! Schema::hasColumn('evaluasi_vendor', 'catatan_kasi')) {
                $table->text('catatan_kasi')->nullable();
            }
            if (! Schema::hasColumn('evaluasi_vendor', 'id_kasi_aset')) {
                $table->unsignedBigInteger('id_kasi_aset')->nullable();
                $table->foreign('id_kasi_aset')->references('id_pengguna')->on('pengguna')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        // Idempotent schema alignment migration — no destructive rollback.
    }
};
