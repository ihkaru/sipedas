<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pwa_telemetry_events', function (Blueprint $table) {
            $table->id();
            $table->uuid('client_event_id')->unique();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('session_id', 64)->index();
            $table->string('event_type', 32)->index();
            $table->string('event_name', 100)->index();
            $table->string('screen_name', 120)->nullable()->index();
            $table->string('prev_screen', 120)->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->string('display_mode', 24)->nullable();
            $table->string('theme', 16)->nullable();
            $table->string('platform', 24)->nullable();
            $table->string('app_version', 32)->nullable();
            $table->unsignedSmallInteger('viewport_w')->nullable();
            $table->string('network_type', 24)->nullable();
            $table->json('properties')->nullable();
            $table->timestamp('occurred_at')->index();
            $table->timestamp('received_at')->useCurrent()->index();

            $table->index(['event_type', 'occurred_at'], 'idx_pwa_tel_type_time');
            $table->index(['user_id', 'occurred_at'], 'idx_pwa_tel_user_time');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pwa_telemetry_events');
    }
};
