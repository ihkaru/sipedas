<?php

namespace Tests\Feature;

use App\Filament\Pages\Pengaturan as PengaturanPage;
use App\Filament\Resources\PengaturanResource;
use App\Filament\Resources\PenugasanResource;
use App\Filament\Resources\Sipancong\PengajuanResource as PembayaranPengajuanResource;
use App\Filament\Widgets\TransitionGuideWidget;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class NavigationAndTransitionGuideTest extends TestCase
{
    public function test_filament_navigation_labels_are_disambiguated_and_unique(): void
    {
        $labels = [
            PenugasanResource::getNavigationLabel(),
            PembayaranPengajuanResource::getNavigationLabel(),
            PengaturanResource::getNavigationLabel(),
            PengaturanPage::getNavigationLabel(),
        ];

        $this->assertSame('Pengajuan ST', $labels[0]);
        $this->assertSame('Pengajuan Pembayaran', $labels[1]);
        $this->assertSame('Konfigurasi Kunci', $labels[2]);
        $this->assertSame('Pengaturan Sistem', $labels[3]);
        $this->assertCount(4, array_unique($labels));
    }

    public function test_transition_guide_widget_contains_expected_links_without_legacy_name(): void
    {
        Config::set('pwa.enabled', true);
        Config::set('pwa.url', 'https://dokterv.dvlpid.my.id');

        $widget = new TransitionGuideWidget();
        $items = $widget->getTransitionItems();

        $this->assertNotEmpty($items);
        $joined = json_encode($items, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('Monitoring Translok', $joined);
        $this->assertStringContainsString('Pengajuan Pembayaran', $joined);
        $this->assertStringContainsString('Pengaturan Sistem', $joined);
        $this->assertStringContainsString('Konfigurasi Kunci', $joined);
        $this->assertStringContainsString('https://dokterv.dvlpid.my.id/laporan', $joined);
        $this->assertStringNotContainsStringIgnoringCase('sipancong', $joined);
        $this->assertStringNotContainsStringIgnoringCase('sparkles', $joined);
    }
}
