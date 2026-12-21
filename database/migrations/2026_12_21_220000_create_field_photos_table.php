<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('field_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('nip', 32)->nullable()->index();
            $table->uuid('client_uuid')->unique();
            $table->string('status', 24)->default('UNLINKED')->index();
            $table->foreignId('penugasan_id')->nullable()->constrained('penugasans')->nullOnDelete();

            $table->string('storage_disk', 32)->default('public');
            $table->string('storage_key', 500)->unique();
            $table->string('mime_type', 100)->nullable();
            $table->unsignedBigInteger('size_bytes')->default(0);
            $table->string('sha256', 64)->nullable()->index();

            // Immutable origin capture metadata (device GPS/clock or EXIF)
            $table->timestamp('captured_at')->nullable();
            $table->decimal('device_latitude', 10, 7)->nullable();
            $table->decimal('device_longitude', 10, 7)->nullable();
            $table->decimal('accuracy_m', 8, 2)->nullable();

            // Effective display metadata (used on watermark & travel reports)
            $table->timestamp('effective_taken_at')->index();
            $table->decimal('effective_latitude', 10, 7)->nullable();
            $table->decimal('effective_longitude', 10, 7)->nullable();
            $table->string('alamat_terdeteksi', 255)->nullable();
            $table->text('catatan')->nullable();

            // Provenance audit trail
            $table->string('coord_source', 24)->default('GPS_DEVICE');
            $table->string('time_source', 24)->default('DEVICE_CLOCK');
            $table->boolean('is_manual_override')->default(false)->index();

            $table->timestamp('linked_at')->nullable();
            $table->timestamps();

            $table->index(['nip', 'status', 'effective_taken_at']);
            $table->index(['penugasan_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('field_photos');
    }
};
