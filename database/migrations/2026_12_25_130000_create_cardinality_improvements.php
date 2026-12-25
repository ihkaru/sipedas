<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('sp_pengajuan_alokasi_honor')) {
            Schema::create('sp_pengajuan_alokasi_honor', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('pengajuan_id');
                $table->unsignedBigInteger('alokasi_honor_id');
                $table->decimal('nominal_batch', 15, 2)->nullable();
                $table->timestamps();

                $table->unique(['pengajuan_id', 'alokasi_honor_id'], 'uniq_sp_pengajuan_alokasi_honor');
                $table->index('alokasi_honor_id', 'idx_sp_pah_alokasi_honor_id');
                $table->foreign('pengajuan_id', 'fk_sp_pah_pengajuan')
                    ->references('id')
                    ->on('sp_pengajuan')
                    ->cascadeOnDelete();
                $table->foreign('alokasi_honor_id', 'fk_sp_pah_alokasi_honor')
                    ->references('id')
                    ->on('alokasi_honors')
                    ->cascadeOnDelete();
            });
        }

        Schema::table('nomor_surats', function (Blueprint $table) {
            if (! Schema::hasColumn('nomor_surats', 'parent_nomor_surat_id')) {
                $table->unsignedBigInteger('parent_nomor_surat_id')->nullable()->after('honor_id');
                $table->index('parent_nomor_surat_id', 'idx_nomor_surats_parent_id');
                $table->foreign('parent_nomor_surat_id', 'fk_nomor_surats_parent')
                    ->references('id')
                    ->on('nomor_surats')
                    ->nullOnDelete();
            }

            if (! Schema::hasColumn('nomor_surats', 'perubahan_ke')) {
                $table->unsignedTinyInteger('perubahan_ke')->default(0)->after('parent_nomor_surat_id');
            }
        });

        Schema::table('kegiatan_manmits', function (Blueprint $table) {
            if (! Schema::hasColumn('kegiatan_manmits', 'parent_manmit_id')) {
                $table->string('parent_manmit_id')->nullable()->after('id');
                $table->index('parent_manmit_id', 'idx_kegiatan_manmits_parent_id');
                $table->foreign('parent_manmit_id', 'fk_kegiatan_manmits_parent')
                    ->references('id')
                    ->on('kegiatan_manmits')
                    ->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('kegiatan_manmits', function (Blueprint $table) {
            if (Schema::hasColumn('kegiatan_manmits', 'parent_manmit_id')) {
                $table->dropForeign('fk_kegiatan_manmits_parent');
                $table->dropIndex('idx_kegiatan_manmits_parent_id');
                $table->dropColumn('parent_manmit_id');
            }
        });

        Schema::table('nomor_surats', function (Blueprint $table) {
            if (Schema::hasColumn('nomor_surats', 'parent_nomor_surat_id')) {
                $table->dropForeign('fk_nomor_surats_parent');
                $table->dropIndex('idx_nomor_surats_parent_id');
                $table->dropColumn('parent_nomor_surat_id');
            }

            if (Schema::hasColumn('nomor_surats', 'perubahan_ke')) {
                $table->dropColumn('perubahan_ke');
            }
        });

        Schema::dropIfExists('sp_pengajuan_alokasi_honor');
    }
};
