<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('kegiatans')) {
            return;
        }

        Schema::table('kegiatans', function (Blueprint $table) {
            if (! Schema::hasColumn('kegiatans', 'has_translok')) {
                $table->boolean('has_translok')
                    ->nullable()
                    ->default(null)
                    ->after('kegiatan_manmit_id')
                    ->index();
            }

            if (! Schema::hasColumn('kegiatans', 'enforce_kuota_translok')) {
                $table->boolean('enforce_kuota_translok')
                    ->default(true)
                    ->after('has_translok');
            }

            if (! Schema::hasColumn('kegiatans', 'jenis_surat_tugas_default')) {
                $table->string('jenis_surat_tugas_default', 50)
                    ->nullable()
                    ->after('enforce_kuota_translok');
            }

            if (! Schema::hasColumn('kegiatans', 'level_lokasi_pegawai')) {
                $table->string('level_lokasi_pegawai', 50)
                    ->nullable()
                    ->after('jenis_surat_tugas_default');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('kegiatans')) {
            return;
        }

        Schema::table('kegiatans', function (Blueprint $table) {
            if (Schema::hasColumn('kegiatans', 'level_lokasi_pegawai')) {
                $table->dropColumn('level_lokasi_pegawai');
            }
            if (Schema::hasColumn('kegiatans', 'jenis_surat_tugas_default')) {
                $table->dropColumn('jenis_surat_tugas_default');
            }
            if (Schema::hasColumn('kegiatans', 'enforce_kuota_translok')) {
                $table->dropColumn('enforce_kuota_translok');
            }
            if (Schema::hasColumn('kegiatans', 'has_translok')) {
                $table->dropIndex(['has_translok']);
                $table->dropColumn('has_translok');
            }
        });
    }
};
