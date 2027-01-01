<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Snapshot header read-only dari Backoffice BPS (ReportpokService/GetReportPOK).
        // Tidak pernah mengubah sp_pengajuan, kegiatan_manmits, honors, alokasi_honors, atau kegiatans.
        Schema::create('backoffice_pok_snapshots', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('tahun')->index();
            $table->date('as_of_date')->nullable()->index();
            $table->timestamp('server_generated_at')->nullable();
            $table->string('satker_id', 32)->nullable();
            $table->string('satker_kode', 32)->index();
            $table->string('satker_nama', 255)->nullable();
            $table->string('organisasi_kode', 32)->nullable()->index();
            $table->string('organisasi_nama', 255)->nullable();
            $table->string('mode', 32)->default('organisasi');
            $table->string('judul', 255)->nullable();
            $table->string('payload_hash', 64)->index();

            $table->decimal('total_pagu_awal', 18, 2)->default(0);
            $table->decimal('total_pagu', 18, 2)->default(0);
            $table->decimal('total_self_blocking', 18, 2)->default(0);
            $table->decimal('total_booked', 18, 2)->default(0);
            $table->decimal('total_realisasi', 18, 2)->default(0);
            $table->decimal('total_sisa', 18, 2)->default(0);

            $table->unsignedInteger('items_count')->default(0);
            $table->unsignedInteger('nodes_count')->default(0);
            $table->boolean('is_latest')->default(false)->index();

            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('api_key_id')->nullable()->constrained('api_keys')->nullOnDelete();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->index(['satker_kode', 'tahun', 'is_latest'], 'bo_pok_snap_satker_tahun_latest_idx');
        });

        // Baris detail item POK (level daun dari pohon 8-level Report POK).
        // Hierarki terdenormalisasi agar pencarian, agregasi akun, dan diff revisi cepat.
        Schema::create('backoffice_pok_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('snapshot_id')
                ->constrained('backoffice_pok_snapshots')
                ->cascadeOnDelete();
            $table->string('item_key', 64)->index();
            $table->string('kode_pok', 160)->index();

            $table->string('kode_program', 20)->nullable()->index();
            $table->string('uraian_program', 255)->nullable();
            $table->string('kode_kegiatan', 20)->nullable()->index();
            $table->string('uraian_kegiatan', 255)->nullable();
            $table->string('kode_kro', 20)->nullable()->index();
            $table->string('uraian_kro', 255)->nullable();
            $table->string('kode_ro', 20)->nullable()->index();
            $table->string('uraian_ro', 255)->nullable();
            $table->string('kode_komponen', 20)->nullable()->index();
            $table->string('uraian_komponen', 255)->nullable();
            $table->string('kode_subkomponen', 20)->nullable()->index();
            $table->string('uraian_subkomponen', 255)->nullable();
            $table->string('kode_akun', 20)->nullable()->index();
            $table->string('uraian_akun', 255)->nullable();

            $table->string('nomor_urut', 20)->nullable();
            $table->text('uraian');
            $table->string('kode_ib', 16)->nullable()->index();
            $table->decimal('volume', 14, 3)->nullable();
            $table->string('satuan', 50)->nullable();
            $table->string('volume_label', 80)->nullable();
            $table->decimal('harga_satuan', 18, 2)->default(0);

            $table->decimal('pagu_awal', 18, 2)->default(0);
            $table->decimal('pagu', 18, 2)->default(0);
            $table->decimal('self_blocking', 18, 2)->default(0);
            $table->decimal('booked', 18, 2)->default(0);
            $table->decimal('realisasi', 18, 2)->default(0);
            $table->decimal('sisa', 18, 2)->default(0);
            $table->timestamps();

            $table->unique(['snapshot_id', 'item_key'], 'bo_pok_items_snap_key_unique');
        });

        // Log eksekusi preview/sync POK Backoffice.
        Schema::create('backoffice_pok_sync_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('api_key_id')->nullable()->constrained('api_keys')->nullOnDelete();
            $table->foreignId('snapshot_id')->nullable()->constrained('backoffice_pok_snapshots')->nullOnDelete();
            $table->string('mode', 20)->index();
            $table->unsignedSmallInteger('tahun')->nullable();
            $table->string('satker_kode', 32)->nullable();
            $table->string('extension_version', 32)->nullable();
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
        Schema::dropIfExists('backoffice_pok_sync_runs');
        Schema::dropIfExists('backoffice_pok_items');
        Schema::dropIfExists('backoffice_pok_snapshots');
    }
};
