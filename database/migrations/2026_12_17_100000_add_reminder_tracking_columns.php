<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('alokasi_transloks') && ! Schema::hasColumn('alokasi_transloks', 'last_incomplete_reminded_at')) {
            Schema::table('alokasi_transloks', function (Blueprint $table) {
                $table->timestamp('last_incomplete_reminded_at')->nullable()->after('catatan');
            });
        }

        if (Schema::hasTable('jadwal_transloks') && ! Schema::hasColumn('jadwal_transloks', 'last_uncollected_reminded_at')) {
            Schema::table('jadwal_transloks', function (Blueprint $table) {
                $table->timestamp('last_uncollected_reminded_at')->nullable()->after('catatan_pengumpulan');
            });
        }

        if (Schema::hasTable('laporan_perjadins')) {
            Schema::table('laporan_perjadins', function (Blueprint $table) {
                if (! Schema::hasColumn('laporan_perjadins', 'last_deadline_reminded_stage')) {
                    $table->string('last_deadline_reminded_stage', 16)->nullable()->after('status_dispensasi');
                }
                if (! Schema::hasColumn('laporan_perjadins', 'last_deadline_reminded_at')) {
                    $table->timestamp('last_deadline_reminded_at')->nullable()->after('last_deadline_reminded_stage');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('laporan_perjadins')) {
            Schema::table('laporan_perjadins', function (Blueprint $table) {
                if (Schema::hasColumn('laporan_perjadins', 'last_deadline_reminded_at')) {
                    $table->dropColumn('last_deadline_reminded_at');
                }
                if (Schema::hasColumn('laporan_perjadins', 'last_deadline_reminded_stage')) {
                    $table->dropColumn('last_deadline_reminded_stage');
                }
            });
        }

        if (Schema::hasTable('jadwal_transloks') && Schema::hasColumn('jadwal_transloks', 'last_uncollected_reminded_at')) {
            Schema::table('jadwal_transloks', function (Blueprint $table) {
                $table->dropColumn('last_uncollected_reminded_at');
            });
        }

        if (Schema::hasTable('alokasi_transloks') && Schema::hasColumn('alokasi_transloks', 'last_incomplete_reminded_at')) {
            Schema::table('alokasi_transloks', function (Blueprint $table) {
                $table->dropColumn('last_incomplete_reminded_at');
            });
        }
    }
};
