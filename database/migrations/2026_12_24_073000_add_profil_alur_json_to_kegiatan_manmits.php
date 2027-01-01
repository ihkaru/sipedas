<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('kegiatan_manmits', 'profil_alur_json')) {
            Schema::table('kegiatan_manmits', function (Blueprint $table) {
                $table->json('profil_alur_json')->nullable()->after('kak_induk_updated_at');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('kegiatan_manmits', 'profil_alur_json')) {
            Schema::table('kegiatan_manmits', function (Blueprint $table) {
                $table->dropColumn('profil_alur_json');
            });
        }
    }
};
