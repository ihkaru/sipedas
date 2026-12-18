<?php

$deadlineCutoff = trim((string) env('REMINDER_DEADLINE_CUTOFF_DATE', ''));

return [
    /*
    |--------------------------------------------------------------------------
    | Dokter V API Key for Coding Agents and Automated Integrations
    |--------------------------------------------------------------------------
    |
    | Digunakan untuk autentikasi REST API oleh coding agent atau servis eksternal
    | via header 'X-API-KEY' atau 'Authorization: Bearer <key>'.
    | Mendukung fallback ke SIPEDAS_API_KEY untuk backward compatibility.
    |
    */
    'api_key' => env('DOKTER_V_API_KEY', env('SIPEDAS_API_KEY')),

    /*
    |--------------------------------------------------------------------------
    | Jadwal & Ritme Pengingat WhatsApp Translok/Perjadin (Phase 006)
    |--------------------------------------------------------------------------
    */
    'reminders' => [
        'h0_pagi_time' => env('REMINDER_H0_PAGI_TIME', '07:00'),
        'digest_pagi_time' => env('REMINDER_DIGEST_PAGI_TIME', '08:00'),
        'pj_digest_time' => env('REMINDER_PJ_DIGEST_TIME', '08:30'),
        'h0_siang_time' => env('REMINDER_H0_SIANG_TIME', '14:00'),
        'h1_sore_time' => env('REMINDER_H1_SORE_TIME', '15:30'),
        'cooldown_days' => (int) env('REMINDER_COOLDOWN_DAYS', 3),
        'urgent_days_threshold' => (int) env('REMINDER_URGENT_DAYS_THRESHOLD', 3),
        'overdue_start_days' => (int) env('REMINDER_OVERDUE_START_DAYS', 3),
        'nudge_cooldown_hours' => (int) env('REMINDER_NUDGE_COOLDOWN_HOURS', 24),
        'deadline_cutoff_date' => $deadlineCutoff !== '' ? $deadlineCutoff : null,
    ],
];
