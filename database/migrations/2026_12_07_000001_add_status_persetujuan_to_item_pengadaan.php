<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('item_pengadaan', 'status_persetujuan')) {
            Schema::table('item_pengadaan', function (Blueprint $table) {
                $table->string('status_persetujuan', 30)->default('disetujui')->after('estimasi_anggaran');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('item_pengadaan', 'status_persetujuan')) {
            Schema::table('item_pengadaan', function (Blueprint $table) {
                $table->dropColumn('status_persetujuan');
            });
        }
    }
};
