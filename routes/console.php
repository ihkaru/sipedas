<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote')->hourly();

// Pemeliharaan storage rutin: memotong log yang membengkak (>50MB) dan menghapus log lama (>14 hari)
Schedule::call(function () {
    $logPath = storage_path('logs');
    if (is_dir($logPath)) {
        $files = glob($logPath . '/*.log') ?: [];
        $fourteenDaysAgo = time() - (14 * 86400);
        foreach ($files as $file) {
            if (is_file($file)) {
                if (filemtime($file) < $fourteenDaysAgo) {
                    @unlink($file);
                } elseif (filesize($file) > 50 * 1024 * 1024) {
                    @file_put_contents($file, '');
                }
            }
        }
    }
})->daily()->name('storage:prune-logs');

// Pengingat otomatis hari kerja untuk jadwal translok, pra-berangkat/visum, rekap PJ, & batas 1 bulan SPTJM
Schedule::command('perjadin:remind-field-check --window=h0_pagi')
    ->weekdays()
    ->at((string) config('dokter_v.reminders.h0_pagi_time', '07:00'))
    ->withoutOverlapping();

Schedule::command('perjadin:remind-deadlines')
    ->weekdays()
    ->at((string) config('dokter_v.reminders.digest_pagi_time', '08:00'))
    ->withoutOverlapping();

Schedule::command('perjadin:remind-pj-summary')
    ->weekdays()
    ->at((string) config('dokter_v.reminders.pj_digest_time', '08:30'))
    ->withoutOverlapping();

Schedule::command('perjadin:remind-field-check --window=h0_siang')
    ->weekdays()
    ->at((string) config('dokter_v.reminders.h0_siang_time', '14:00'))
    ->withoutOverlapping();

Schedule::command('perjadin:remind-field-check --window=h1')
    ->weekdays()
    ->at((string) config('dokter_v.reminders.h1_sore_time', '15:30'))
    ->withoutOverlapping();
