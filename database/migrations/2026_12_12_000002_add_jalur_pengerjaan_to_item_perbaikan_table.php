<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('item_perbaikan', function (Blueprint $table) {
            if (! Schema::hasColumn('item_perbaikan', 'jalur_pengerjaan')) {
                $table->string('jalur_pengerjaan', 20)->nullable()->after('jenis_tindak_lanjut');
            }
        });

        // Backfill data lama secara aman sesuai kondisi saat ini
        DB::table('item_perbaikan')
            ->whereNull('jalur_pengerjaan')
            ->where(function ($q) {
                $q->whereNotNull('id_vendor')
                    ->orWhere('perlu_vendor', true)
                    ->orWhere('jenis_tindak_lanjut', 'butuh_vendor');
            })
            ->update(['jalur_pengerjaan' => 'vendor']);

        DB::table('item_perbaikan')
            ->whereNull('jalur_pengerjaan')
            ->where(function ($q) {
                $q->whereIn('jenis_tindak_lanjut', ['kerjakan_sendiri', 'butuh_pengadaan'])
                    ->orWhere('status_perbaikan', 'dalam_pengerjaan');
            })
            ->update(['jalur_pengerjaan' => 'internal']);
    }

    public function down(): void
    {
        Schema::table('item_perbaikan', function (Blueprint $table) {
            if (Schema::hasColumn('item_perbaikan', 'jalur_pengerjaan')) {
                $table->dropColumn('jalur_pengerjaan');
            }
        });
    }
};
