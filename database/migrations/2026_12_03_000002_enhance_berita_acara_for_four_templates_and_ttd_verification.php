<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('berita_acara', function (Blueprint $table) {
            if (! Schema::hasColumn('berita_acara', 'pihak_pertama_jabatan')) {
                $table->string('pihak_pertama_jabatan', 150)->nullable()->after('pihak_pertama');
            }
            if (! Schema::hasColumn('berita_acara', 'pihak_pertama_nip')) {
                $table->string('pihak_pertama_nip', 50)->nullable()->after('pihak_pertama_jabatan');
            }
            if (! Schema::hasColumn('berita_acara', 'pihak_kedua_jabatan')) {
                $table->string('pihak_kedua_jabatan', 150)->nullable()->after('pihak_kedua');
            }
            if (! Schema::hasColumn('berita_acara', 'pihak_kedua_nip')) {
                $table->string('pihak_kedua_nip', 50)->nullable()->after('pihak_kedua_jabatan');
            }
            if (! Schema::hasColumn('berita_acara', 'status_tanda_tangan')) {
                $table->string('status_tanda_tangan', 30)->default('belum_diunggah')->after('status');
            }
            if (! Schema::hasColumn('berita_acara', 'id_verifikator_ttd')) {
                $table->unsignedBigInteger('id_verifikator_ttd')->nullable()->after('status_tanda_tangan');
            }
            if (! Schema::hasColumn('berita_acara', 'waktu_verifikasi_ttd')) {
                $table->timestamp('waktu_verifikasi_ttd')->nullable()->after('id_verifikator_ttd');
            }
            if (! Schema::hasColumn('berita_acara', 'catatan_verifikasi_ttd')) {
                $table->text('catatan_verifikasi_ttd')->nullable()->after('waktu_verifikasi_ttd');
            }
        });

        Schema::table('berita_acara_item', function (Blueprint $table) {
            if (! Schema::hasColumn('berita_acara_item', 'nup')) {
                $table->string('nup', 50)->nullable()->after('kode_aset');
            }
            if (! Schema::hasColumn('berita_acara_item', 'merek_tipe')) {
                $table->string('merek_tipe', 150)->nullable()->after('nama_barang');
            }
            if (! Schema::hasColumn('berita_acara_item', 'tahun_pembuatan')) {
                $table->string('tahun_pembuatan', 10)->nullable()->after('merek_tipe');
            }
            if (! Schema::hasColumn('berita_acara_item', 'tahun_perolehan')) {
                $table->string('tahun_perolehan', 10)->nullable()->after('tahun_pembuatan');
            }
            if (! Schema::hasColumn('berita_acara_item', 'tanggal_perolehan')) {
                $table->date('tanggal_perolehan')->nullable()->after('tahun_perolehan');
            }
            if (! Schema::hasColumn('berita_acara_item', 'nilai_perolehan')) {
                $table->decimal('nilai_perolehan', 15, 2)->nullable()->after('tanggal_perolehan');
            }
            if (! Schema::hasColumn('berita_acara_item', 'foto_kondisi_path')) {
                $table->string('foto_kondisi_path', 255)->nullable()->after('keterangan');
            }
        });
    }

    public function down(): void
    {
        Schema::table('berita_acara_item', function (Blueprint $table) {
            $kolomItem = array_values(array_filter([
                'nup',
                'merek_tipe',
                'tahun_pembuatan',
                'tahun_perolehan',
                'tanggal_perolehan',
                'nilai_perolehan',
                'foto_kondisi_path',
            ], fn ($col) => Schema::hasColumn('berita_acara_item', $col)));

            if ($kolomItem !== []) {
                $table->dropColumn($kolomItem);
            }
        });

        Schema::table('berita_acara', function (Blueprint $table) {
            $kolomBast = array_values(array_filter([
                'pihak_pertama_jabatan',
                'pihak_pertama_nip',
                'pihak_kedua_jabatan',
                'pihak_kedua_nip',
                'status_tanda_tangan',
                'id_verifikator_ttd',
                'waktu_verifikasi_ttd',
                'catatan_verifikasi_ttd',
            ], fn ($col) => Schema::hasColumn('berita_acara', $col)));

            if ($kolomBast !== []) {
                $table->dropColumn($kolomBast);
            }
        });
    }
};
