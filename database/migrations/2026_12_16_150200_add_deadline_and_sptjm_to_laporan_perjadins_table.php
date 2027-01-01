<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('laporan_perjadins')) {
            return;
        }

        Schema::table('laporan_perjadins', function (Blueprint $table) {
            if (! Schema::hasColumn('laporan_perjadins', 'batas_pengajuan_at')) {
                $table->date('batas_pengajuan_at')
                    ->nullable()
                    ->after('tanggal_laporan')
                    ->index();
            }

            if (! Schema::hasColumn('laporan_perjadins', 'diajukan_pencairan_at')) {
                $table->timestamp('diajukan_pencairan_at')
                    ->nullable()
                    ->after('batas_pengajuan_at');
            }

            if (! Schema::hasColumn('laporan_perjadins', 'is_terlambat')) {
                $table->boolean('is_terlambat')
                    ->default(false)
                    ->after('diajukan_pencairan_at')
                    ->index();
            }

            if (! Schema::hasColumn('laporan_perjadins', 'alasan_keterlambatan')) {
                $table->text('alasan_keterlambatan')
                    ->nullable()
                    ->after('is_terlambat');
            }

            if (! Schema::hasColumn('laporan_perjadins', 'sptjm_file_path')) {
                $table->string('sptjm_file_path', 255)
                    ->nullable()
                    ->after('alasan_keterlambatan');
            }

            if (! Schema::hasColumn('laporan_perjadins', 'status_dispensasi')) {
                $table->string('status_dispensasi', 32)
                    ->default('NONE')
                    ->after('sptjm_file_path');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('laporan_perjadins')) {
            return;
        }

        Schema::table('laporan_perjadins', function (Blueprint $table) {
            if (Schema::hasColumn('laporan_perjadins', 'status_dispensasi')) {
                $table->dropColumn('status_dispensasi');
            }
            if (Schema::hasColumn('laporan_perjadins', 'sptjm_file_path')) {
                $table->dropColumn('sptjm_file_path');
            }
            if (Schema::hasColumn('laporan_perjadins', 'alasan_keterlambatan')) {
                $table->dropColumn('alasan_keterlambatan');
            }
            if (Schema::hasColumn('laporan_perjadins', 'is_terlambat')) {
                $table->dropIndex(['is_terlambat']);
                $table->dropColumn('is_terlambat');
            }
            if (Schema::hasColumn('laporan_perjadins', 'diajukan_pencairan_at')) {
                $table->dropColumn('diajukan_pencairan_at');
            }
            if (Schema::hasColumn('laporan_perjadins', 'batas_pengajuan_at')) {
                $table->dropIndex(['batas_pengajuan_at']);
                $table->dropColumn('batas_pengajuan_at');
            }
        });
    }
};
