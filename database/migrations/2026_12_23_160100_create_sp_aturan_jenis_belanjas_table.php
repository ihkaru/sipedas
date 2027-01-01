<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('sp_aturan_jenis_belanjas')) {
            Schema::create('sp_aturan_jenis_belanjas', function (Blueprint $table) {
                $table->id();
                $table->string('kode', 32)->unique();
                $table->string('nama', 150);
                $table->string('akun_prefix', 32)->nullable();
                $table->string('tipe_form_bos', 100)->nullable();
                $table->string('blok_presensi', 24)->default('TIDAK_BERLAKU'); // WAJIB | DILARANG | TIDAK_BERLAKU
                $table->string('jalur_sakti_default', 120)->nullable();
                $table->json('checklist_json')->nullable();
                $table->text('banner_warning_sakti')->nullable();
                $table->unsignedSmallInteger('urutan')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        Schema::table('kegiatan_manmits', function (Blueprint $table) {
            if (! Schema::hasColumn('kegiatan_manmits', 'kak_induk_json')) {
                $table->json('kak_induk_json')->nullable()->after('template_kontrak');
            }
            if (! Schema::hasColumn('kegiatan_manmits', 'kak_induk_updated_at')) {
                $table->timestamp('kak_induk_updated_at')->nullable()->after('kak_induk_json');
            }
        });
    }

    public function down(): void
    {
        Schema::table('kegiatan_manmits', function (Blueprint $table) {
            if (Schema::hasColumn('kegiatan_manmits', 'kak_induk_updated_at')) {
                $table->dropColumn('kak_induk_updated_at');
            }
            if (Schema::hasColumn('kegiatan_manmits', 'kak_induk_json')) {
                $table->dropColumn('kak_induk_json');
            }
        });

        Schema::dropIfExists('sp_aturan_jenis_belanjas');
    }
};
