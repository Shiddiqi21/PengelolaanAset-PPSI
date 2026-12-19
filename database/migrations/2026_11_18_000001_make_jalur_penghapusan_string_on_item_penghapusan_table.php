<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('item_penghapusan', function (Blueprint $table) {
            $table->string('jalur_penghapusan', 50)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('item_penghapusan', function (Blueprint $table) {
            $table->enum('jalur_penghapusan', ['penjualan', 'hibah', 'pemusnahan', 'lainnya'])->nullable()->change();
        });
    }
};
