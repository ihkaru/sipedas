<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('alokasi_transloks')) {
            return;
        }

        Schema::create('alokasi_transloks', function (Blueprint $table) {
            $table->id();
            $table->string('kegiatan_id');
            $table->foreign('kegiatan_id')->references('id')->on('kegiatans')->cascadeOnDelete();
            $table->string('jenis_petugas', 16)->index();
            $table->string('nip', 50)->nullable()->index();
            $table->string('id_sobat', 50)->nullable()->index();
            $table->string('peran', 32)->nullable();
            $table->unsignedSmallInteger('kuota_translok')->default(1);
            $table->string('level_lokasi_mitra', 50)->nullable();
            $table->json('lokasi_penugasan')->nullable();
            $table->unsignedBigInteger('penugasan_mitra_id')->nullable();
            $table->foreign('penugasan_mitra_id')->references('id')->on('penugasans')->nullOnDelete();
            $table->text('catatan')->nullable();
            $table->timestamps();

            $table->unique(['kegiatan_id', 'nip'], 'alokasi_transloks_keg_nip_unique');
            $table->unique(['kegiatan_id', 'id_sobat'], 'alokasi_transloks_keg_sobat_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alokasi_transloks');
    }
};
