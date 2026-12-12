<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pemeliharaan_aset', function (Blueprint $table) {
            if (! Schema::hasColumn('pemeliharaan_aset', 'jalur_pengerjaan')) {
                $table->string('jalur_pengerjaan', 20)->nullable()->after('jenis_tindak_lanjut');
            }
        });

        DB::table('pemeliharaan_aset')
            ->whereNull('jalur_pengerjaan')
            ->where(function ($q) {
                $q->whereNotNull('id_vendor')
                    ->orWhere('jenis_tindak_lanjut', 'butuh_vendor');
            })
            ->update(['jalur_pengerjaan' => 'vendor']);

        DB::table('pemeliharaan_aset')
            ->whereNull('jalur_pengerjaan')
            ->where(function ($q) {
                $q->whereIn('jenis_tindak_lanjut', ['kerjakan_sendiri', 'butuh_pengadaan'])
                    ->orWhere('status', 'dalam_pengerjaan');
            })
            ->update(['jalur_pengerjaan' => 'internal']);

        Schema::table('kebutuhan_barang_perbaikan', function (Blueprint $table) {
            try {
                $table->dropForeign(['id_item_perbaikan']);
            } catch (\Throwable) {
            }
        });

        Schema::table('kebutuhan_barang_perbaikan', function (Blueprint $table) {
            $table->unsignedBigInteger('id_item_perbaikan')->nullable()->change();

            if (! Schema::hasColumn('kebutuhan_barang_perbaikan', 'id_pemeliharaan')) {
                $table->unsignedBigInteger('id_pemeliharaan')->nullable()->after('id_item_perbaikan');
            }

            $table->foreign('id_item_perbaikan')
                ->references('id_item_perbaikan')
                ->on('item_perbaikan')
                ->cascadeOnDelete();

            $table->foreign('id_pemeliharaan')
                ->references('id_pemeliharaan')
                ->on('pemeliharaan_aset')
                ->cascadeOnDelete();

            $table->index(['id_pemeliharaan', 'status_pengadaan'], 'kb_pemeliharaan_status_idx');
        });
    }

    public function down(): void
    {
        Schema::table('kebutuhan_barang_perbaikan', function (Blueprint $table) {
            try {
                $table->dropForeign(['id_pemeliharaan']);
            } catch (\Throwable) {
            }
            try {
                $table->dropIndex('kb_pemeliharaan_status_idx');
            } catch (\Throwable) {
            }
            if (Schema::hasColumn('kebutuhan_barang_perbaikan', 'id_pemeliharaan')) {
                $table->dropColumn('id_pemeliharaan');
            }
        });

        Schema::table('pemeliharaan_aset', function (Blueprint $table) {
            if (Schema::hasColumn('pemeliharaan_aset', 'jalur_pengerjaan')) {
                $table->dropColumn('jalur_pengerjaan');
            }
        });
    }
};
