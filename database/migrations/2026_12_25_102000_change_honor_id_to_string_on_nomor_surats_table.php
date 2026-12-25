<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('nomor_surats') && Schema::hasColumn('nomor_surats', 'honor_id')) {
            Schema::table('nomor_surats', function (Blueprint $table) {
                $table->string('honor_id', 191)->nullable()->change();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('nomor_surats') && Schema::hasColumn('nomor_surats', 'honor_id')) {
            Schema::table('nomor_surats', function (Blueprint $table) {
                $table->unsignedBigInteger('honor_id')->nullable()->change();
            });
        }
    }
};
