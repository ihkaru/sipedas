<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('kegiatans')) {
            Schema::table('kegiatans', function (Blueprint $table): void {
                if (! Schema::hasColumn('kegiatans', 'target_pengumpulan_at')) {
                    $table->date('target_pengumpulan_at')->nullable()->after('tgl_akhir_perjadin');
                }
                if (! Schema::hasColumn('kegiatans', 'last_pj_digest_at')) {
                    $table->timestamp('last_pj_digest_at')->nullable()->after('target_pengumpulan_at');
                }
            });
        }

        if (Schema::hasTable('alokasi_transloks')) {
            Schema::table('alokasi_transloks', function (Blueprint $table): void {
                if (! Schema::hasColumn('alokasi_transloks', 'last_notified_at')) {
                    $table->timestamp('last_notified_at')->nullable()->after('last_incomplete_reminded_at');
                }
                if (! Schema::hasColumn('alokasi_transloks', 'last_nudged_at')) {
                    $table->timestamp('last_nudged_at')->nullable()->after('last_notified_at');
                }
            });
        }

        if (Schema::hasTable('jadwal_transloks')) {
            Schema::table('jadwal_transloks', function (Blueprint $table): void {
                if (! Schema::hasColumn('jadwal_transloks', 'reminded_h1_at')) {
                    $table->timestamp('reminded_h1_at')->nullable()->after('last_uncollected_reminded_at');
                }
                if (! Schema::hasColumn('jadwal_transloks', 'reminded_h0_pagi_at')) {
                    $table->timestamp('reminded_h0_pagi_at')->nullable()->after('reminded_h1_at');
                }
                if (! Schema::hasColumn('jadwal_transloks', 'reminded_h0_siang_at')) {
                    $table->timestamp('reminded_h0_siang_at')->nullable()->after('reminded_h0_pagi_at');
                }
                if (! Schema::hasColumn('jadwal_transloks', 'reminded_h1_post_at')) {
                    $table->timestamp('reminded_h1_post_at')->nullable()->after('reminded_h0_siang_at');
                }
                if (! Schema::hasColumn('jadwal_transloks', 'last_nudged_at')) {
                    $table->timestamp('last_nudged_at')->nullable()->after('reminded_h1_post_at');
                }
                if (! Schema::hasColumn('jadwal_transloks', 'visum_dicap_at')) {
                    $table->timestamp('visum_dicap_at')->nullable()->after('last_nudged_at');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('jadwal_transloks')) {
            $cols = array_values(array_filter([
                'visum_dicap_at',
                'last_nudged_at',
                'reminded_h1_post_at',
                'reminded_h0_siang_at',
                'reminded_h0_pagi_at',
                'reminded_h1_at',
            ], static fn (string $c): bool => Schema::hasColumn('jadwal_transloks', $c)));

            if (! empty($cols)) {
                Schema::table('jadwal_transloks', fn (Blueprint $table) => $table->dropColumn($cols));
            }
        }

        if (Schema::hasTable('alokasi_transloks')) {
            $cols = array_values(array_filter([
                'last_nudged_at',
                'last_notified_at',
            ], static fn (string $c): bool => Schema::hasColumn('alokasi_transloks', $c)));

            if (! empty($cols)) {
                Schema::table('alokasi_transloks', fn (Blueprint $table) => $table->dropColumn($cols));
            }
        }

        if (Schema::hasTable('kegiatans')) {
            $cols = array_values(array_filter([
                'last_pj_digest_at',
                'target_pengumpulan_at',
            ], static fn (string $c): bool => Schema::hasColumn('kegiatans', $c)));

            if (! empty($cols)) {
                Schema::table('kegiatans', fn (Blueprint $table) => $table->dropColumn($cols));
            }
        }
    }
};
