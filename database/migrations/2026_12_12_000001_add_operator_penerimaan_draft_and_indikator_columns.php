<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('item_pengadaan', function (Blueprint $table) {
            if (! Schema::hasColumn('item_pengadaan', 'jumlah_usulan')) {
                $table->unsignedInteger('jumlah_usulan')->nullable()->after('jumlah');
            }
        });

        Schema::table('penerimaan_aset', function (Blueprint $table) {
            if (! Schema::hasColumn('penerimaan_aset', 'is_draft')) {
                $table->boolean('is_draft')->default(false)->after('status_monitoring_kasi');
            }
        });

        Schema::table('item_penerimaan', function (Blueprint $table) {
            if (! Schema::hasColumn('item_penerimaan', 'kesesuaian_jumlah')) {
                $table->string('kesesuaian_jumlah', 30)->nullable()->after('hasil_verifikasi');
            }
            if (! Schema::hasColumn('item_penerimaan', 'kesesuaian_spesifikasi')) {
                $table->string('kesesuaian_spesifikasi', 30)->nullable()->after('kesesuaian_jumlah');
            }
            if (! Schema::hasColumn('item_penerimaan', 'kondisi_fisik')) {
                $table->string('kondisi_fisik', 30)->nullable()->after('kesesuaian_spesifikasi');
            }
            if (! Schema::hasColumn('item_penerimaan', 'status_fungsi')) {
                $table->string('status_fungsi', 30)->nullable()->after('kondisi_fisik');
            }
            if (! Schema::hasColumn('item_penerimaan', 'foto_barang_path')) {
                $table->string('foto_barang_path', 255)->nullable()->after('status_fungsi');
            }
        });
    }

    public function down(): void
    {
        Schema::table('item_penerimaan', function (Blueprint $table) {
            $cols = array_filter(
                ['kesesuaian_jumlah', 'kesesuaian_spesifikasi', 'kondisi_fisik', 'status_fungsi', 'foto_barang_path'],
                fn ($c) => Schema::hasColumn('item_penerimaan', $c)
            );
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });

        Schema::table('penerimaan_aset', function (Blueprint $table) {
            if (Schema::hasColumn('penerimaan_aset', 'is_draft')) {
                $table->dropColumn('is_draft');
            }
        });

        Schema::table('item_pengadaan', function (Blueprint $table) {
            if (Schema::hasColumn('item_pengadaan', 'jumlah_usulan')) {
                $table->dropColumn('jumlah_usulan');
            }
        });
    }
};
