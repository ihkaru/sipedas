<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Tabel mirror kegiatan & rangkaian dari manajemen-mitra.bps.go.id.
        // Sengaja terpisah dari kegiatans (Surat Tugas) dan tidak pernah
        // menghapus/mengubah PK kegiatan_manmits lama (nullOnDelete).
        Schema::create('manmit_kegiatans', function (Blueprint $table) {
            $table->id();
            $table->string('kd_survei', 100)->index();
            $table->string('id_kegiatan', 50)->index();
            $table->string('nama_kegiatan', 255);
            $table->string('sync_key', 64)->unique();
            $table->string('nama_survei', 255);
            $table->date('tgl_mulai')->nullable();
            $table->date('tgl_selesai')->nullable();
            $table->date('tgl_rek_mulai')->nullable();
            $table->date('tgl_rek_selesai')->nullable();
            $table->boolean('is_cocard_published')->default(false);
            $table->boolean('view_mitra')->default(false);
            $table->string('source_endpoint', 100)->default('kegiatan-aktif');

            $table->string('kegiatan_manmit_id', 255)->nullable()->index();
            $table->foreign('kegiatan_manmit_id')
                ->references('id')
                ->on('kegiatan_manmits')
                ->nullOnDelete();

            $table->string('match_status', 32)->default('new')->index();
            $table->string('legacy_candidate_id', 255)->nullable();
            $table->boolean('is_legacy_protected')->default(false);
            $table->json('raw_payload')->nullable();
            $table->timestamp('first_seen_at')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();
        });

        // Tabel roster peserta Manmit — TERPISAH TOTAL dari alokasi_honors.
        // Status "Diterima" di Manmit TIDAK berarti otomatis dialokasikan honor.
        // Sengaja tidak menyimpan NIK penuh, foto KTP, ijazah, atau rekening.
        Schema::create('manmit_pesertas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('manmit_kegiatan_id')
                ->constrained('manmit_kegiatans')
                ->cascadeOnDelete();
            $table->string('id_mitra_manmit', 64)->index();
            $table->string('sobat_id', 64)->nullable()->index();
            $table->foreignId('mitra_id')
                ->nullable()
                ->constrained('mitras')
                ->nullOnDelete();
            $table->string('nama_lengkap', 255)->nullable();
            $table->string('id_posisi', 50)->nullable();
            $table->string('nama_pos', 255)->nullable();
            $table->string('status_manmit', 20)->nullable();
            $table->string('ket_status', 100)->nullable()->index();
            $table->boolean('is_nik_verified')->default(false);
            $table->string('kd_prov', 10)->nullable();
            $table->string('kd_kab', 10)->nullable();
            $table->timestamp('manmit_created_at')->nullable();
            $table->timestamp('manmit_updated_at')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();

            $table->unique(['manmit_kegiatan_id', 'id_mitra_manmit'], 'manmit_pesertas_kegiatan_mitra_unique');
        });

        // Log setiap eksekusi preview/sync dari Chrome Extension.
        Schema::create('manmit_sync_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('api_key_id')->nullable()->constrained('api_keys')->nullOnDelete();
            $table->string('mode', 20)->index();
            $table->string('satker_kode', 16)->nullable();
            $table->string('extension_version', 32)->nullable();
            $table->json('scope')->nullable();
            $table->json('stats')->nullable();
            $table->string('status', 20)->default('completed');
            $table->text('error_message')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('manmit_sync_runs');
        Schema::dropIfExists('manmit_pesertas');
        Schema::dropIfExists('manmit_kegiatans');
    }
};
