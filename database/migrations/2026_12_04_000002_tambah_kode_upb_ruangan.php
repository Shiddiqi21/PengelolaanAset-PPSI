<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ruangan', function (Blueprint $table) {
            if (! Schema::hasColumn('ruangan', 'kode_upb')) {
                $table->string('kode_upb', 30)->nullable()->default('018')->after('nomor_ruangan');
            }
            if (! Schema::hasColumn('ruangan', 'unit_pemakai')) {
                $table->string('unit_pemakai', 150)->nullable()->after('kode_upb');
            }
        });
    }

    public function down(): void
    {
        Schema::table('ruangan', function (Blueprint $table) {
            $cols = array_filter(
                ['kode_upb', 'unit_pemakai'],
                fn ($c) => Schema::hasColumn('ruangan', $c)
            );
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });
    }
};
