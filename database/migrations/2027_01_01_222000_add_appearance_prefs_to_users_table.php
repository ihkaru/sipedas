<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'appearance_prefs')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->json('appearance_prefs')->nullable()->after('remember_token');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'appearance_prefs')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->dropColumn('appearance_prefs');
            });
        }
    }
};
