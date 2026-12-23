<?php

namespace App\Filament\Resources\KegiatanManmitResource\Pages;

use App\Filament\Pages\SinkronisasiDataBps;
use App\Filament\Resources\KegiatanManmitResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListKegiatanManmits extends ListRecords
{
    protected static string $resource = KegiatanManmitResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('sinkronisasiDataBps')
                ->label('Sinkronkan dari Manmit')
                ->icon('heroicon-o-arrow-path')
                ->color('primary')
                ->url(SinkronisasiDataBps::getUrl(['tab' => 'manmit'])),
        ];
    }
}
