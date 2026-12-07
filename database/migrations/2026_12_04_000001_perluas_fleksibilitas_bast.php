<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('berita_acara', function (Blueprint $table) {
            if (! Schema::hasColumn('berita_acara', 'judul_bast')) {
                $table->string('judul_bast', 255)->nullable()->after('jenis_bast');
            }
            if (! Schema::hasColumn('berita_acara', 'format_template')) {
                $table->string('format_template', 50)->default('serah_terima')->after('judul_bast');
            }
            if (! Schema::hasColumn('berita_acara', 'dasar_hukum')) {
                $table->text('dasar_hukum')->nullable()->after('keterangan');
            }
            if (! Schema::hasColumn('berita_acara', 'ketentuan')) {
                $table->text('ketentuan')->nullable()->after('dasar_hukum');
            }
            if (! Schema::hasColumn('berita_acara', 'pihak_pertama_nip')) {
                $table->string('pihak_pertama_nip', 50)->nullable()->after('pihak_pertama');
            }
            if (! Schema::hasColumn('berita_acara', 'pihak_pertama_jabatan')) {
                $table->string('pihak_pertama_jabatan', 150)->nullable()->after('pihak_pertama_nip');
            }
            if (! Schema::hasColumn('berita_acara', 'pihak_pertama_unit')) {
                $table->string('pihak_pertama_unit', 200)->nullable()->after('pihak_pertama_jabatan');
            }
            if (! Schema::hasColumn('berita_acara', 'pihak_pertama_selaku')) {
                $table->string('pihak_pertama_selaku', 200)->nullable()->after('pihak_pertama_unit');
            }
            if (! Schema::hasColumn('berita_acara', 'pihak_kedua_nip')) {
                $table->string('pihak_kedua_nip', 50)->nullable()->after('pihak_kedua');
            }
            if (! Schema::hasColumn('berita_acara', 'pihak_kedua_jabatan')) {
                $table->string('pihak_kedua_jabatan', 150)->nullable()->after('pihak_kedua_nip');
            }
            if (! Schema::hasColumn('berita_acara', 'pihak_kedua_unit')) {
                $table->string('pihak_kedua_unit', 200)->nullable()->after('pihak_kedua_jabatan');
            }
            if (! Schema::hasColumn('berita_acara', 'pihak_kedua_selaku')) {
                $table->string('pihak_kedua_selaku', 200)->nullable()->after('pihak_kedua_unit');
            }
            if (! Schema::hasColumn('berita_acara', 'tampilkan_mengetahui')) {
                $table->boolean('tampilkan_mengetahui')->default(false)->after('ketentuan');
            }
            if (! Schema::hasColumn('berita_acara', 'mengetahui_nama')) {
                $table->string('mengetahui_nama', 150)->nullable()->after('tampilkan_mengetahui');
            }
            if (! Schema::hasColumn('berita_acara', 'mengetahui_nip')) {
                $table->string('mengetahui_nip', 50)->nullable()->after('mengetahui_nama');
            }
            if (! Schema::hasColumn('berita_acara', 'mengetahui_jabatan')) {
                $table->string('mengetahui_jabatan', 150)->nullable()->after('mengetahui_nip');
            }
        });

        Schema::table('berita_acara_item', function (Blueprint $table) {
            if (! Schema::hasColumn('berita_acara_item', 'tahun_pembuatan')) {
                $table->string('tahun_pembuatan', 20)->nullable()->after('nomor_seri');
            }
            if (! Schema::hasColumn('berita_acara_item', 'tahun_perolehan')) {
                $table->string('tahun_perolehan', 30)->nullable()->after('tahun_pembuatan');
            }
            if (! Schema::hasColumn('berita_acara_item', 'nilai_perolehan')) {
                $table->decimal('nilai_perolehan', 15, 2)->nullable()->after('tahun_perolehan');
            }
        });
    }

    public function down(): void
    {
        Schema::table('berita_acara', function (Blueprint $table) {
            $cols = [
                'judul_bast',
                'format_template',
                'dasar_hukum',
                'ketentuan',
                'pihak_pertama_nip',
                'pihak_pertama_jabatan',
                'pihak_pertama_unit',
                'pihak_pertama_selaku',
                'pihak_kedua_nip',
                'pihak_kedua_jabatan',
                'pihak_kedua_unit',
                'pihak_kedua_selaku',
                'tampilkan_mengetahui',
                'mengetahui_nama',
                'mengetahui_nip',
                'mengetahui_jabatan',
            ];
            $existing = array_filter($cols, fn ($c) => Schema::hasColumn('berita_acara', $c));
            if ($existing !== []) {
                $table->dropColumn($existing);
            }
        });

        Schema::table('berita_acara_item', function (Blueprint $table) {
            $cols = ['tahun_pembuatan', 'tahun_perolehan', 'nilai_perolehan'];
            $existing = array_filter($cols, fn ($c) => Schema::hasColumn('berita_acara_item', $c));
            if ($existing !== []) {
                $table->dropColumn($existing);
            }
        });
    }
};
