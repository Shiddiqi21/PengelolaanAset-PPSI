<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('evaluasi_vendor')) {
            // 1. Selaraskan identitas Kasi Aset: rename id_kasi -> id_kasi_aset dengan tetap menjaga data & FK
            if (Schema::hasColumn('evaluasi_vendor', 'id_kasi') && ! Schema::hasColumn('evaluasi_vendor', 'id_kasi_aset')) {
                Schema::table('evaluasi_vendor', function (Blueprint $table) {
                    try {
                        $table->dropForeign(['id_kasi']);
                    } catch (\Throwable) {
                    }
                    $table->renameColumn('id_kasi', 'id_kasi_aset');
                });

                Schema::table('evaluasi_vendor', function (Blueprint $table) {
                    $table->foreign('id_kasi_aset')->references('id_pengguna')->on('pengguna')->nullOnDelete();
                });
            } elseif (! Schema::hasColumn('evaluasi_vendor', 'id_kasi_aset')) {
                Schema::table('evaluasi_vendor', function (Blueprint $table) {
                    $table->unsignedBigInteger('id_kasi_aset')->nullable()->after('id_teknisi');
                    $table->foreign('id_kasi_aset')->references('id_pengguna')->on('pengguna')->nullOnDelete();
                });
            }

            // 2. Pastikan kolom khusus Perbaikan/Pemeliharaan nullable pada DB lama agar transaksi Pengadaan dapat disimpan
            if (DB::getDriverName() === 'mysql') {
                $dbName = DB::getDatabaseName();

                $jenisCol = DB::table('information_schema.COLUMNS')
                    ->where('TABLE_SCHEMA', $dbName)
                    ->where('TABLE_NAME', 'evaluasi_vendor')
                    ->where('COLUMN_NAME', 'jenis_pekerjaan')
                    ->first(['IS_NULLABLE']);

                if ($jenisCol && $jenisCol->IS_NULLABLE === 'NO') {
                    Schema::table('evaluasi_vendor', function (Blueprint $table) {
                        $table->string('jenis_pekerjaan', 20)->nullable()->change();
                    });
                }

                $asetCol = DB::table('information_schema.COLUMNS')
                    ->where('TABLE_SCHEMA', $dbName)
                    ->where('TABLE_NAME', 'evaluasi_vendor')
                    ->where('COLUMN_NAME', 'id_aset')
                    ->first(['IS_NULLABLE']);

                if ($asetCol && $asetCol->IS_NULLABLE === 'NO') {
                    Schema::table('evaluasi_vendor', function (Blueprint $table) {
                        try {
                            $table->dropForeign(['id_aset']);
                        } catch (\Throwable) {
                        }
                        $table->unsignedBigInteger('id_aset')->nullable()->change();
                        $table->foreign('id_aset')->references('id_aset')->on('aset')->nullOnDelete();
                    });
                }
            }

            // 3. Pastikan kolom siklus/pemeriksaan dan seluruh kolom Pengadaan tersedia tanpa menghapus data/indeks lama
            Schema::table('evaluasi_vendor', function (Blueprint $table) {
                if (! Schema::hasColumn('evaluasi_vendor', 'nomor_siklus')) {
                    $table->unsignedInteger('nomor_siklus')->default(1)->after('jenis_pekerjaan');
                }
                if (! Schema::hasColumn('evaluasi_vendor', 'alasan_teknisi')) {
                    $table->text('alasan_teknisi')->nullable()->after('id_teknisi');
                }
                if (! Schema::hasColumn('evaluasi_vendor', 'bukti_pemeriksaan_path')) {
                    $table->string('bukti_pemeriksaan_path', 255)->nullable()->after('alasan_teknisi');
                }
                if (! Schema::hasColumn('evaluasi_vendor', 'diminta_pada')) {
                    $table->timestamp('diminta_pada')->nullable()->after('status_evaluasi');
                }

                if (! Schema::hasColumn('evaluasi_vendor', 'id_pengajuan')) {
                    $table->unsignedBigInteger('id_pengajuan')->nullable()->after('ditetapkan_pada');
                    $table->foreign('id_pengajuan')->references('id_pengajuan')->on('pengajuan')->nullOnDelete();
                }
                if (! Schema::hasColumn('evaluasi_vendor', 'pengajuan_ids')) {
                    $table->json('pengajuan_ids')->nullable()->after('id_pengajuan');
                }
                if (! Schema::hasColumn('evaluasi_vendor', 'kandidat_vendor')) {
                    $table->json('kandidat_vendor')->nullable()->after('pengajuan_ids');
                }
                if (! Schema::hasColumn('evaluasi_vendor', 'harga_penawaran_terpilih')) {
                    $table->decimal('harga_penawaran_terpilih', 15, 2)->nullable()->default(0)->after('kandidat_vendor');
                }
                if (! Schema::hasColumn('evaluasi_vendor', 'lama_garansi')) {
                    $table->string('lama_garansi', 100)->nullable()->after('harga_penawaran_terpilih');
                }
                if (! Schema::hasColumn('evaluasi_vendor', 'metode_pembayaran')) {
                    $table->string('metode_pembayaran', 20)->nullable()->after('lama_garansi');
                }
                if (! Schema::hasColumn('evaluasi_vendor', 'estimasi_hari_pengiriman')) {
                    $table->unsignedInteger('estimasi_hari_pengiriman')->nullable()->default(1)->after('metode_pembayaran');
                }
                if (! Schema::hasColumn('evaluasi_vendor', 'tanggal_pemilihan')) {
                    $table->timestamp('tanggal_pemilihan')->nullable()->after('estimasi_hari_pengiriman');
                }
                if (! Schema::hasColumn('evaluasi_vendor', 'tanggal_diterima')) {
                    $table->date('tanggal_diterima')->nullable()->after('tanggal_pemilihan');
                }
                if (! Schema::hasColumn('evaluasi_vendor', 'ketepatan_pengiriman')) {
                    $table->string('ketepatan_pengiriman', 30)->nullable()->after('tanggal_diterima');
                }
                if (! Schema::hasColumn('evaluasi_vendor', 'kesesuaian_spesifikasi')) {
                    $table->string('kesesuaian_spesifikasi', 30)->nullable()->after('ketepatan_pengiriman');
                }
                if (! Schema::hasColumn('evaluasi_vendor', 'kelengkapan_dokumen')) {
                    $table->string('kelengkapan_dokumen', 30)->nullable()->after('kesesuaian_spesifikasi');
                }
                if (! Schema::hasColumn('evaluasi_vendor', 'skor_vendor')) {
                    $table->unsignedTinyInteger('skor_vendor')->nullable()->after('kelengkapan_dokumen');
                }
                if (! Schema::hasColumn('evaluasi_vendor', 'catatan_penerimaan')) {
                    $table->text('catatan_penerimaan')->nullable()->after('skor_vendor');
                }
                if (! Schema::hasColumn('evaluasi_vendor', 'waktu_evaluasi_penerimaan')) {
                    $table->timestamp('waktu_evaluasi_penerimaan')->nullable()->after('catatan_penerimaan');
                }
            });
        }

        if (! Schema::hasTable('feedback_pengadaan')) {
            Schema::create('feedback_pengadaan', function (Blueprint $table) {
                $table->id('id_feedback_pengadaan');
                $table->unsignedBigInteger('id_pengajuan');
                $table->unsignedBigInteger('id_pengguna');
                $table->unsignedTinyInteger('rating_kesesuaian'); // 1-5
                $table->unsignedTinyInteger('rating_kualitas');   // 1-5
                $table->unsignedTinyInteger('rating_kecepatan');  // 1-5
                $table->boolean('barang_berfungsi_baik')->default(true);
                $table->text('komentar');
                $table->timestamps();

                $table->unique(['id_pengajuan', 'id_pengguna'], 'uq_feedback_pengajuan_pengguna');
                $table->foreign('id_pengajuan')->references('id_pengajuan')->on('pengajuan')->cascadeOnDelete();
                $table->foreign('id_pengguna')->references('id_pengguna')->on('pengguna')->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('feedback_pengadaan');
    }
};
