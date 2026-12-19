<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pengguna_peran', function (Blueprint $table) {
            $table->unsignedBigInteger('id_pengguna');
            $table->unsignedInteger('id_peran');

            $table->primary(['id_pengguna', 'id_peran']);
            $table->foreign('id_pengguna')->references('id_pengguna')->on('pengguna')->cascadeOnDelete();
            $table->foreign('id_peran')->references('id_peran')->on('peran')->restrictOnDelete();
        });

        DB::table('pengguna_peran')->insertUsing(
            ['id_pengguna', 'id_peran'],
            DB::table('pengguna')->select('id_pengguna', 'id_peran')
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('pengguna_peran');
    }
};
