<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('sp_pengajuan_penugasan')) {
            Schema::create('sp_pengajuan_penugasan', function (Blueprint $table) {
                $table->id();
                $table->foreignId('pengajuan_id')
                    ->constrained('sp_pengajuan')
                    ->cascadeOnDelete();
                $table->foreignId('penugasan_id')
                    ->constrained('penugasans')
                    ->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['pengajuan_id', 'penugasan_id'], 'uq_sp_pengajuan_penugasan');
                $table->index('penugasan_id', 'idx_sp_pp_penugasan_id');
            });
        }

        if (! Schema::hasColumn('sp_pengajuan', 'nomor_bukti_kuitansi')) {
            Schema::table('sp_pengajuan', function (Blueprint $table) {
                $table->string('nomor_bukti_kuitansi', 80)->nullable()->after('nomor_detail_fa');
            });
        }

        if (! Schema::hasTable('kegiatan_manmit_kak_revisions')) {
            Schema::create('kegiatan_manmit_kak_revisions', function (Blueprint $table) {
                $table->id();
                $table->string('kegiatan_manmit_id');
                $table->unsignedInteger('version_number');
                $table->unsignedBigInteger('pok_snapshot_id')->nullable();
                $table->date('pok_as_of_date')->nullable();
                $table->decimal('total_pagu', 15, 2)->default(0);
                $table->decimal('total_sisa', 15, 2)->default(0);
                $table->string('reason', 255)->nullable();
                $table->json('kak_payload_json');
                $table->unsignedBigInteger('created_by_user_id')->nullable();
                $table->timestamps();

                $table->foreign('kegiatan_manmit_id', 'fk_km_kak_rev_manmit')
                    ->references('id')
                    ->on('kegiatan_manmits')
                    ->cascadeOnDelete();
                $table->unique(['kegiatan_manmit_id', 'version_number'], 'uq_km_kak_rev_version');
                $table->index('pok_snapshot_id', 'idx_km_kak_rev_snap');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('kegiatan_manmit_kak_revisions');

        if (Schema::hasColumn('sp_pengajuan', 'nomor_bukti_kuitansi')) {
            Schema::table('sp_pengajuan', function (Blueprint $table) {
                $table->dropColumn('nomor_bukti_kuitansi');
            });
        }

        Schema::dropIfExists('sp_pengajuan_penugasan');
    }
};
