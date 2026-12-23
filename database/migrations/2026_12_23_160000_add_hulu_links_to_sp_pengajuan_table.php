<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sp_pengajuan', function (Blueprint $table) {
            if (! Schema::hasColumn('sp_pengajuan', 'kegiatan_manmit_id')) {
                $table->string('kegiatan_manmit_id')->nullable()->after('sub_fungsi_id');
                $table->index('kegiatan_manmit_id', 'idx_sp_pengajuan_kegiatan_manmit_id');
                $table->foreign('kegiatan_manmit_id')
                    ->references('id')
                    ->on('kegiatan_manmits')
                    ->nullOnDelete();
            }

            if (! Schema::hasColumn('sp_pengajuan', 'kegiatan_id')) {
                $table->string('kegiatan_id')->nullable()->after('kegiatan_manmit_id');
                $table->index('kegiatan_id', 'idx_sp_pengajuan_kegiatan_id');
                $table->foreign('kegiatan_id')
                    ->references('id')
                    ->on('kegiatans')
                    ->nullOnDelete();
            }

            if (! Schema::hasColumn('sp_pengajuan', 'jenis_belanja_kode')) {
                $table->string('jenis_belanja_kode', 32)->nullable()->after('kegiatan_id');
                $table->index('jenis_belanja_kode', 'idx_sp_pengajuan_jenis_belanja_kode');
            }

            if (! Schema::hasColumn('sp_pengajuan', 'sumber_ref_type')) {
                $table->string('sumber_ref_type', 64)->nullable()->after('jenis_belanja_kode');
            }

            if (! Schema::hasColumn('sp_pengajuan', 'sumber_ref_id')) {
                $table->string('sumber_ref_id', 64)->nullable()->after('sumber_ref_type');
            }
        });
    }

    public function down(): void
    {
        Schema::table('sp_pengajuan', function (Blueprint $table) {
            if (Schema::hasColumn('sp_pengajuan', 'kegiatan_id')) {
                $table->dropForeign(['kegiatan_id']);
                $table->dropIndex('idx_sp_pengajuan_kegiatan_id');
                $table->dropColumn('kegiatan_id');
            }

            if (Schema::hasColumn('sp_pengajuan', 'kegiatan_manmit_id')) {
                $table->dropForeign(['kegiatan_manmit_id']);
                $table->dropIndex('idx_sp_pengajuan_kegiatan_manmit_id');
                $table->dropColumn('kegiatan_manmit_id');
            }

            foreach (['jenis_belanja_kode', 'sumber_ref_type', 'sumber_ref_id'] as $col) {
                if (Schema::hasColumn('sp_pengajuan', $col)) {
                    if ($col === 'jenis_belanja_kode') {
                        $table->dropIndex('idx_sp_pengajuan_jenis_belanja_kode');
                    }
                    $table->dropColumn($col);
                }
            }
        });
    }
};
