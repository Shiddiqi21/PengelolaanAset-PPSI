<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        // 1. item_penghapusan: tambah tindak_lanjut_fakultas dan harga_lelang
        Schema::table('item_penghapusan', function (Blueprint $table) {
            if (! Schema::hasColumn('item_penghapusan', 'tindak_lanjut_fakultas')) {
                $table->string('tindak_lanjut_fakultas', 30)->nullable()->after('jalur_penghapusan');
            }
            if (! Schema::hasColumn('item_penghapusan', 'harga_lelang')) {
                $table->decimal('harga_lelang', 15, 2)->nullable()->after('nilai_penjualan');
            }
        });

        // 2. aset: perluas status_aset agar mendukung 'disimpan_gudang'
        Schema::table('aset', function (Blueprint $table) {
            $table->string('status_aset', 30)->default('aktif')->change();
        });

        // 2b. dokumen: perluas jenis_dokumen agar mendukung 'surat_hibah' & bukti penerimaan
        Schema::table('dokumen', function (Blueprint $table) {
            $table->string('jenis_dokumen', 40)->change();
        });

        // 3. penerimaan_aset: id_pengajuan & id_vendor nullable + metode_perolehan, asal_hibah, id_dokumen_bukti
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
            if (! Schema::hasColumn('penerimaan_aset', 'metode_perolehan')) {
                $table->string('metode_perolehan', 40)->default('kuitansi')->after('id_verifikator');
            }
            if (! Schema::hasColumn('penerimaan_aset', 'asal_hibah')) {
                $table->string('asal_hibah', 150)->nullable()->after('metode_perolehan');
            }
            if (! Schema::hasColumn('penerimaan_aset', 'id_dokumen_bukti')) {
                $table->unsignedBigInteger('id_dokumen_bukti')->nullable()->after('catatan');
            }
        });

        // 4. item_penerimaan: id_item_pengadaan nullable + kolom barang hibah langsung
        if ($driver === 'mysql') {
            Schema::table('item_penerimaan', function (Blueprint $table) {
                $table->dropForeign('item_penerimaan_id_item_pengadaan_foreign');
                $table->unsignedBigInteger('id_item_pengadaan')->nullable()->change();
                $table->foreign('id_item_pengadaan')->references('id_item_pengadaan')->on('item_pengadaan')->nullOnDelete();
            });
        } else {
            Schema::table('item_penerimaan', function (Blueprint $table) {
                $table->unsignedBigInteger('id_item_pengadaan')->nullable()->change();
            });
        }

        Schema::table('item_penerimaan', function (Blueprint $table) {
            if (! Schema::hasColumn('item_penerimaan', 'id_kategori')) {
                $table->unsignedInteger('id_kategori')->nullable()->after('id_item_pengadaan');
            }
            if (! Schema::hasColumn('item_penerimaan', 'nama_barang')) {
                $table->string('nama_barang', 150)->nullable()->after('id_kategori');
            }
            if (! Schema::hasColumn('item_penerimaan', 'harga_satuan')) {
                $table->decimal('harga_satuan', 15, 2)->nullable()->after('nama_barang');
            }
        });
    }

    public function down(): void
    {
        Schema::table('item_penerimaan', function (Blueprint $table) {
            $cols = array_values(array_filter(['id_kategori', 'nama_barang', 'harga_satuan'], fn ($c) => Schema::hasColumn('item_penerimaan', $c)));
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });

        Schema::table('penerimaan_aset', function (Blueprint $table) {
            $cols = array_values(array_filter(['metode_perolehan', 'asal_hibah', 'id_dokumen_bukti'], fn ($c) => Schema::hasColumn('penerimaan_aset', $c)));
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });

        Schema::table('item_penghapusan', function (Blueprint $table) {
            $cols = array_values(array_filter(['tindak_lanjut_fakultas', 'harga_lelang'], fn ($c) => Schema::hasColumn('item_penghapusan', $c)));
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });
    }
};
