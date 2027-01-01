<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('klasifikasi_surats')) {
            Schema::create('klasifikasi_surats', function (Blueprint $table) {
                $table->id();
                $table->string('kode', 32)->unique();
                $table->string('kelompok', 16)->nullable()->index();
                $table->text('uraian');
                $table->boolean('aktif')->default(true)->index();
                $table->timestamps();
            });
        }

        Schema::table('nomor_surats', function (Blueprint $table) {
            if (! Schema::hasColumn('nomor_surats', 'sifat')) {
                $table->string('sifat', 8)->nullable()->after('jenis');
            }
            if (! Schema::hasColumn('nomor_surats', 'kode_unit')) {
                $table->string('kode_unit', 16)->nullable()->after('sifat');
            }
            if (! Schema::hasColumn('nomor_surats', 'kode_klasifikasi')) {
                $table->string('kode_klasifikasi', 32)->nullable()->index()->after('kode_unit');
            }
            if (! Schema::hasColumn('nomor_surats', 'sub_huruf')) {
                $table->string('sub_huruf', 8)->nullable()->after('sub_nomor');
            }
            if (! Schema::hasColumn('nomor_surats', 'nomor_formatted')) {
                $table->string('nomor_formatted', 120)->nullable()->index()->after('kode_klasifikasi');
            }
            if (! Schema::hasColumn('nomor_surats', 'status')) {
                $table->string('status', 24)->default('TERPAKAI')->index()->after('nomor_formatted');
            }
            if (! Schema::hasColumn('nomor_surats', 'perihal')) {
                $table->string('perihal', 500)->nullable()->after('status');
            }
            if (! Schema::hasColumn('nomor_surats', 'tujuan')) {
                $table->string('tujuan', 255)->nullable()->after('perihal');
            }
            if (! Schema::hasColumn('nomor_surats', 'pembuat')) {
                $table->string('pembuat', 120)->nullable()->after('tujuan');
            }
            if (! Schema::hasColumn('nomor_surats', 'link_dokumen')) {
                $table->string('link_dokumen', 500)->nullable()->after('pembuat');
            }
            if (! Schema::hasColumn('nomor_surats', 'sumber')) {
                $table->string('sumber', 24)->default('DOKTERV')->after('link_dokumen');
            }
            if (! Schema::hasColumn('nomor_surats', 'alasan_tanggal_mundur')) {
                $table->string('alasan_tanggal_mundur', 255)->nullable()->after('sumber');
            }
            if (! Schema::hasColumn('nomor_surats', 'kegiatan_manmit_id')) {
                $table->string('kegiatan_manmit_id')->nullable()->index()->after('alasan_tanggal_mundur');
            }
            if (! Schema::hasColumn('nomor_surats', 'honor_id')) {
                $table->unsignedBigInteger('honor_id')->nullable()->index()->after('kegiatan_manmit_id');
            }
            if (! Schema::hasColumn('nomor_surats', 'created_by_user_id')) {
                $table->unsignedBigInteger('created_by_user_id')->nullable()->after('honor_id');
            }
            if (! Schema::hasColumn('nomor_surats', 'external_ref')) {
                $table->string('external_ref', 120)->nullable()->unique()->after('created_by_user_id');
            }
            if (! Schema::hasColumn('nomor_surats', 'meta_json')) {
                $table->json('meta_json')->nullable()->after('external_ref');
            }

            $table->index(['tahun', 'jenis', 'tanggal_nomor'], 'idx_nomor_surats_tahun_jenis_tgl');
        });
    }

    public function down(): void
    {
        Schema::table('nomor_surats', function (Blueprint $table) {
            $table->dropIndex('idx_nomor_surats_tahun_jenis_tgl');
            $cols = [
                'sifat', 'kode_unit', 'kode_klasifikasi', 'sub_huruf', 'nomor_formatted',
                'status', 'perihal', 'tujuan', 'pembuat', 'link_dokumen', 'sumber',
                'alasan_tanggal_mundur', 'kegiatan_manmit_id', 'honor_id',
                'created_by_user_id', 'external_ref', 'meta_json',
            ];
            $existing = array_values(array_filter($cols, fn (string $c): bool => Schema::hasColumn('nomor_surats', $c)));
            if ($existing !== []) {
                $table->dropColumn($existing);
            }
        });

        Schema::dropIfExists('klasifikasi_surats');
    }
};
