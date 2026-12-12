<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('item_pengadaan')) {
            Schema::table('item_pengadaan', function (Blueprint $table) {
                if (! Schema::hasColumn('item_pengadaan', 'tanggal_diterima_kasi')) {
                    $table->date('tanggal_diterima_kasi')->nullable()->after('id_vendor');
                }
                if (! Schema::hasColumn('item_pengadaan', 'catatan_penerimaan_kasi')) {
                    $table->text('catatan_penerimaan_kasi')->nullable()->after('tanggal_diterima_kasi');
                }
                if (! Schema::hasColumn('item_pengadaan', 'diteruskan_operator_at')) {
                    $table->timestamp('diteruskan_operator_at')->nullable()->after('catatan_penerimaan_kasi');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('item_pengadaan')) {
            Schema::table('item_pengadaan', function (Blueprint $table) {
                $cols = array_filter(
                    ['tanggal_diterima_kasi', 'catatan_penerimaan_kasi', 'diteruskan_operator_at'],
                    fn ($col) => Schema::hasColumn('item_pengadaan', $col)
                );
                if (! empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};
