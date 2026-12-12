<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('evaluasi_vendor')) {
            Schema::table('evaluasi_vendor', function (Blueprint $table) {
                if (! Schema::hasColumn('evaluasi_vendor', 'nota_path')) {
                    $table->string('nota_path')->nullable()->after('catatan_penerimaan');
                }
            });
        }

        if (Schema::hasTable('item_pengadaan')) {
            Schema::table('item_pengadaan', function (Blueprint $table) {
                if (! Schema::hasColumn('item_pengadaan', 'nota_path')) {
                    $table->string('nota_path')->nullable()->after('catatan_penerimaan_kasi');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('evaluasi_vendor') && Schema::hasColumn('evaluasi_vendor', 'nota_path')) {
            Schema::table('evaluasi_vendor', function (Blueprint $table) {
                $table->dropColumn('nota_path');
            });
        }

        if (Schema::hasTable('item_pengadaan') && Schema::hasColumn('item_pengadaan', 'nota_path')) {
            Schema::table('item_pengadaan', function (Blueprint $table) {
                $table->dropColumn('nota_path');
            });
        }
    }
};
