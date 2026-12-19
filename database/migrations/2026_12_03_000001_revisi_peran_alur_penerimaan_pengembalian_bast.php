<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        Schema::table('pengajuan', function (Blueprint $table) {
            $table->string('jenis_pengajuan', 40)->change();
            $table->string('status', 40)->change();
        });

        Schema::table('riwayat_status_pengajuan', function (Blueprint $table) {
            $table->string('status_baru', 40)->change();
        });

        Schema::table('aset', function (Blueprint $table) {
            $table->string('status_aset', 40)->change();
        });

        if ($driver === 'mysql') {
            Schema::table('penerimaan_aset', function (Blueprint $table) {
                $table->dropForeign('penerimaan_aset_id_pengajuan_foreign');
                $table->unsignedBigInteger('id_pengajuan')->nullable()->change();
                $table->foreign('id_pengajuan')->references('id_pengajuan')->on('pengajuan')->nullOnDelete();

                $table->dropForeign('penerimaan_aset_id_vendor_foreign');
                $table->unsignedInteger('id_vendor')->nullable()->change();
                $table->foreign('id_vendor')->references('id_vendor')->on('vendor')->nullOnDelete();
            });
        } else {
            Schema::table('penerimaan_aset', function (Blueprint $table) {
                $table->unsignedBigInteger('id_pengajuan')->nullable()->change();
                $table->unsignedInteger('id_vendor')->nullable()->change();
            });
        }

        Schema::table('penerimaan_aset', function (Blueprint $table) {
            if (! Schema::hasColumn('penerimaan_aset', 'jenis_penerimaan')) {
                $table->string('jenis_penerimaan', 30)->default('pengadaan')->after('id_verifikator');
            }
            if (! Schema::hasColumn('penerimaan_aset', 'metode_perolehan')) {
                $table->string('metode_perolehan', 150)->nullable()->after('jenis_penerimaan');
            }
            if (! Schema::hasColumn('penerimaan_aset', 'pemberi_barang')) {
                $table->string('pemberi_barang', 200)->nullable()->after('metode_perolehan');
            }
            if (! Schema::hasColumn('penerimaan_aset', 'status_monitoring_kasi')) {
                $table->string('status_monitoring_kasi', 30)->default('menunggu')->after('catatan');
            }
            if (! Schema::hasColumn('penerimaan_aset', 'catatan_monitoring_kasi')) {
                $table->text('catatan_monitoring_kasi')->nullable()->after('status_monitoring_kasi');
            }
            if (! Schema::hasColumn('penerimaan_aset', 'id_kasi_pemeriksa')) {
                $table->unsignedBigInteger('id_kasi_pemeriksa')->nullable()->after('catatan_monitoring_kasi');
                $table->foreign('id_kasi_pemeriksa')->references('id_pengguna')->on('pengguna')->nullOnDelete();
            }
            if (! Schema::hasColumn('penerimaan_aset', 'waktu_monitoring_kasi')) {
                $table->dateTime('waktu_monitoring_kasi')->nullable()->after('id_kasi_pemeriksa');
            }
        });

        if ($driver === 'mysql') {
            Schema::table('item_penerimaan', function (Blueprint $table) {
                $table->dropForeign('item_penerimaan_id_item_pengadaan_foreign');
                $table->unsignedBigInteger('id_item_pengadaan')->nullable()->change();
                $table->foreign('id_item_pengadaan')->references('id_item_pengadaan')->on('item_pengadaan')->nullOnDelete();
                $table->string('hasil_verifikasi', 30)->change();
            });
        } else {
            Schema::table('item_penerimaan', function (Blueprint $table) {
                $table->unsignedBigInteger('id_item_pengadaan')->nullable()->change();
                $table->string('hasil_verifikasi', 30)->change();
            });
        }

        Schema::table('item_penerimaan', function (Blueprint $table) {
            if (! Schema::hasColumn('item_penerimaan', 'id_kategori')) {
                $table->unsignedInteger('id_kategori')->nullable()->after('id_item_pengadaan');
                $table->foreign('id_kategori')->references('id_kategori')->on('kategori_aset')->nullOnDelete();
            }
            if (! Schema::hasColumn('item_penerimaan', 'nama_barang')) {
                $table->string('nama_barang', 150)->nullable()->after('id_kategori');
            }
            if (! Schema::hasColumn('item_penerimaan', 'merek_tipe')) {
                $table->string('merek_tipe', 100)->nullable()->after('nama_barang');
            }
            if (! Schema::hasColumn('item_penerimaan', 'harga_satuan')) {
                $table->decimal('harga_satuan', 15, 2)->nullable()->after('merek_tipe');
            }
        });

        Schema::table('berita_acara', function (Blueprint $table) {
            $table->string('pihak_pertama', 255)->change();
            $table->string('pihak_kedua', 255)->change();
        });

        if (Schema::hasTable('peran') && DB::table('peran')->count() > 0) {
            DB::table('peran')
                ->where('nama_peran', 'Pimpinan')
                ->update([
                    'nama_peran' => 'Pimpinan 1 (Dekan)',
                    'deskripsi' => 'Menyetujui atau menolak pengajuan dari Ketua Departemen sebelum diverifikasi Wakil Dekan II.',
                ]);

            if (! DB::table('peran')->where('nama_peran', 'Pimpinan 2 (Wakil Dekan II)')->exists()) {
                DB::table('peran')->insert([
                    'nama_peran' => 'Pimpinan 2 (Wakil Dekan II)',
                    'deskripsi' => 'Memverifikasi diterima atau ditolaknya pengajuan dari Dekan sebelum diteruskan ke Kepala Kantor.',
                ]);
            }

            if (! DB::table('peran')->where('nama_peran', 'Kasi Aset')->exists()) {
                DB::table('peran')->insert([
                    'nama_peran' => 'Kasi Aset',
                    'deskripsi' => 'Mendisposisikan pengajuan ke Operator, memiliki akses eksekusi, dan memonitor hasil input penerimaan barang.',
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('item_penerimaan', function (Blueprint $table) {
            if (Schema::hasColumn('item_penerimaan', 'id_kategori')) {
                $table->dropForeign(['id_kategori']);
                $table->dropColumn('id_kategori');
            }
            foreach (['nama_barang', 'merek_tipe', 'harga_satuan'] as $col) {
                if (Schema::hasColumn('item_penerimaan', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('penerimaan_aset', function (Blueprint $table) {
            if (Schema::hasColumn('penerimaan_aset', 'id_kasi_pemeriksa')) {
                $table->dropForeign(['id_kasi_pemeriksa']);
                $table->dropColumn('id_kasi_pemeriksa');
            }
            foreach (['jenis_penerimaan', 'metode_perolehan', 'pemberi_barang', 'status_monitoring_kasi', 'catatan_monitoring_kasi', 'waktu_monitoring_kasi'] as $col) {
                if (Schema::hasColumn('penerimaan_aset', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
