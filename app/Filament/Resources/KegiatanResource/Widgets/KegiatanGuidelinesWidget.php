<?php

namespace App\Filament\Resources\KegiatanResource\Widgets;

use Filament\Widgets\Widget;

class KegiatanGuidelinesWidget extends Widget
{
    protected string $view = 'filament.resources.kegiatan-resource.widgets.kegiatan-guidelines-widget';

    protected int|string|array $columnSpan = 'full';
}
