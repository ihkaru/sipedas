<?php

namespace App\Filament\Widgets;

use Filament\Widgets\Widget;

class TransitionGuideWidget extends Widget
{
    protected string $view = 'filament.widgets.transition-guide-widget';

    protected static ?int $sort = -10;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return auth()->check();
    }

    /**
     * @return array<int, array{old: string, next: string, href: string, cta: string, external: bool}>
     */
    public function getTransitionItems(): array
    {
        $pwaUrl = rtrim((string) config('pwa.url', ''), '/');
        $pwaEnabled = (bool) config('pwa.enabled', false) && $pwaUrl !== '';

        $items = [
            [
                'old' => 'Menu verifikasi tagihan lama',
                'next' => 'Pembayaran → Pengajuan Pembayaran (URL lama otomatis diarahkan)',
                'href' => url('/a/pembayaran/pengajuans'),
                'cta' => 'Buka',
                'external' => false,
            ],
            [
                'old' => 'Menu Integrasi Manmit',
                'next' => 'Integrasi & API → Sinkronisasi Data BPS',
                'href' => url('/a/sinkronisasi-data-bps'),
                'cta' => 'Buka',
                'external' => false,
            ],
            [
                'old' => 'Pengajuan Surat Tugas di Dashboard',
                'next' => 'Untuk ST ber-translok gunakan Monitoring Translok / Dokter V Mobile setelah PJ menyiapkan kuota. ST Non-SPPD tanpa translok / non-kuota tetap bisa diajukan dari tombol Pengajuan Surat Tugas di Beranda.',
                'href' => url('/a/jadwal-transloks'),
                'cta' => 'Buka',
                'external' => false,
            ],
            [
                'old' => 'Pengaturan (dua menu sama)',
                'next' => 'Dipisah menjadi Pengaturan Sistem & Konfigurasi Kunci',
                'href' => url('/a/pengaturan'),
                'cta' => 'Buka',
                'external' => false,
            ],
            [
                'old' => 'Laporan Perjadin & foto GPS',
                'next' => $pwaEnabled
                    ? 'Tetap bisa di web, atau gunakan Dokter V Mobile untuk foto GPS & draf otomatis'
                    : 'Tetap tersedia di Laporan Perjadin Web dengan perlindungan konflik versi',
                'href' => $pwaEnabled ? $pwaUrl.'/laporan' : url('/a/laporan-perjadin'),
                'cta' => $pwaEnabled ? 'Buka Mobile' : 'Buka',
                'external' => $pwaEnabled,
            ],
        ];

        return $items;
    }
}
