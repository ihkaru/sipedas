<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('jadwal_transloks')) {
            return;
        }

        Schema::create('jadwal_transloks', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('alokasi_translok_id');
            $table->foreign('alokasi_translok_id')->references('id')->on('alokasi_transloks')->cascadeOnDelete();
            $table->string('kegiatan_id')->index();
            $table->foreign('kegiatan_id')->references('id')->on('kegiatans')->cascadeOnDelete();
            $table->unsignedBigInteger('penugasan_id')->nullable()->index();
            $table->foreign('penugasan_id')->references('id')->on('penugasans')->nullOnDelete();
            $table->date('tanggal')->index();
            $table->string('level_lokasi', 50)->nullable();
            $table->json('lokasi_tujuan')->nullable();
            $table->string('transportasi', 50)->nullable();
            $table->string('foto_path', 255)->nullable();
            $table->timestamp('foto_taken_at')->nullable();
            $table->decimal('foto_latitude', 10, 7)->nullable();
            $table->decimal('foto_longitude', 10, 7)->nullable();
            $table->string('foto_lokasi_label', 255)->nullable();
            $table->text('catatan_lapangan')->nullable();
            $table->boolean('sudah_dikumpulkan')->default(false)->index();
            $table->timestamp('dikumpulkan_at')->nullable();
            $table->string('dikumpulkan_by_nip', 50)->nullable();
            $table->text('catatan_pengumpulan')->nullable();
            $table->timestamps();

            $table->unique(['alokasi_translok_id', 'tanggal'], 'jadwal_transloks_alokasi_tanggal_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('jadwal_transloks');
    }
};
