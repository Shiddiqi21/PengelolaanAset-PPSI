<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('item_perbaikan', function (Blueprint $table) {
            $table->string('status_perbaikan', 40)->default('menunggu')->change();

            if (! Schema::hasColumn('item_perbaikan', 'jenis_tindak_lanjut')) {
                $table->string('jenis_tindak_lanjut', 40)->nullable()->after('estimasi_biaya');
            }
            if (! Schema::hasColumn('item_perbaikan', 'alasan_tindak_lanjut')) {
                $table->text('alasan_tindak_lanjut')->nullable()->after('hasil_pemeriksaan');
            }
            if (! Schema::hasColumn('item_perbaikan', 'bukti_pemeriksaan_path')) {
                $table->string('bukti_pemeriksaan_path', 255)->nullable()->after('alasan_tindak_lanjut');
            }
            if (! Schema::hasColumn('item_perbaikan', 'catatan_kasi')) {
                $table->text('catatan_kasi')->nullable()->after('bukti_pemeriksaan_path');
            }
        });

        Schema::table('pemeliharaan_aset', function (Blueprint $table) {
            $table->string('status', 40)->default('ditugaskan')->change();

            if (! Schema::hasColumn('pemeliharaan_aset', 'hasil_pemeriksaan')) {
                $table->text('hasil_pemeriksaan')->nullable()->after('uraian');
            }
            if (! Schema::hasColumn('pemeliharaan_aset', 'jenis_tindak_lanjut')) {
                $table->string('jenis_tindak_lanjut', 40)->nullable()->after('hasil_pemeriksaan');
            }
            if (! Schema::hasColumn('pemeliharaan_aset', 'alasan_tindak_lanjut')) {
                $table->text('alasan_tindak_lanjut')->nullable()->after('jenis_tindak_lanjut');
            }
            if (! Schema::hasColumn('pemeliharaan_aset', 'bukti_pemeriksaan_path')) {
                $table->string('bukti_pemeriksaan_path', 255)->nullable()->after('alasan_tindak_lanjut');
            }
            if (! Schema::hasColumn('pemeliharaan_aset', 'catatan_kasi')) {
                $table->text('catatan_kasi')->nullable()->after('bukti_pemeriksaan_path');
            }
        });
    }

    public function down(): void
    {
        Schema::table('item_perbaikan', function (Blueprint $table) {
            foreach (['jenis_tindak_lanjut', 'alasan_tindak_lanjut', 'bukti_pemeriksaan_path', 'catatan_kasi'] as $kolom) {
                if (Schema::hasColumn('item_perbaikan', $kolom)) {
                    $table->dropColumn($kolom);
                }
            }
        });

        Schema::table('pemeliharaan_aset', function (Blueprint $table) {
            foreach (['hasil_pemeriksaan', 'jenis_tindak_lanjut', 'alasan_tindak_lanjut', 'bukti_pemeriksaan_path', 'catatan_kasi'] as $kolom) {
                if (Schema::hasColumn('pemeliharaan_aset', $kolom)) {
                    $table->dropColumn($kolom);
                }
            }
        });
    }
};
