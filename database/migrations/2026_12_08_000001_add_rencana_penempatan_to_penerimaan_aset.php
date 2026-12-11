<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('penerimaan_aset', function (Blueprint $table) {
            if (! Schema::hasColumn('penerimaan_aset', 'id_ruangan_tujuan')) {
                $table->unsignedInteger('id_ruangan_tujuan')->nullable()->after('id_vendor');
                $table->foreign('id_ruangan_tujuan')
                    ->references('id_ruangan')
                    ->on('ruangan')
                    ->nullOnDelete();
            }

            if (! Schema::hasColumn('penerimaan_aset', 'id_pengguna_pj_tujuan')) {
                $table->unsignedBigInteger('id_pengguna_pj_tujuan')->nullable()->after('id_ruangan_tujuan');
                $table->foreign('id_pengguna_pj_tujuan')
                    ->references('id_pengguna')
                    ->on('pengguna')
                    ->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('penerimaan_aset', function (Blueprint $table) {
            if (Schema::hasColumn('penerimaan_aset', 'id_pengguna_pj_tujuan')) {
                $table->dropForeign(['id_pengguna_pj_tujuan']);
                $table->dropColumn('id_pengguna_pj_tujuan');
            }

            if (Schema::hasColumn('penerimaan_aset', 'id_ruangan_tujuan')) {
                $table->dropForeign(['id_ruangan_tujuan']);
                $table->dropColumn('id_ruangan_tujuan');
            }
        });
    }
};
