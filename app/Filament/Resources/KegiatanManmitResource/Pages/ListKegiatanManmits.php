<?php

namespace App\Filament\Resources\KegiatanManmitResource\Pages;

use App\Filament\Pages\IntegrasiManmit;
use App\Filament\Resources\KegiatanManmitResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListKegiatanManmits extends ListRecords
{
    protected static string $resource = KegiatanManmitResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('integrasiManmit')
                ->label('Sinkronkan dari Manmit')
                ->icon('heroicon-o-arrow-path')
                ->color('primary')
                ->url(IntegrasiManmit::getUrl()),
        ];
    }
}
