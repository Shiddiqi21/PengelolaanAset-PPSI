<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('item_pengadaan', function (Blueprint $table) {
            if (! Schema::hasColumn('item_pengadaan', 'id_vendor')) {
                $table->unsignedInteger('id_vendor')->nullable()->after('id_kategori');
                $table->foreign('id_vendor')
                    ->references('id_vendor')
                    ->on('vendor')
                    ->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('item_pengadaan', function (Blueprint $table) {
            if (Schema::hasColumn('item_pengadaan', 'id_vendor')) {
                $table->dropForeign(['id_vendor']);
                $table->dropColumn('id_vendor');
            }
        });
    }
};
