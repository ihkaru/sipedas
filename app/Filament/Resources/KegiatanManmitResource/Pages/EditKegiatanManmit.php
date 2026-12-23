<?php

namespace App\Filament\Resources\KegiatanManmitResource\Pages;

use App\Filament\Resources\KegiatanManmitResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditKegiatanManmit extends EditRecord
{
    protected static string $resource = KegiatanManmitResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('progress')
                ->label('Progress End-to-End')
                ->icon('heroicon-o-chart-bar-square')
                ->color('info')
                ->url(fn (): string => KegiatanManmitResource::getUrl('progress', ['record' => $this->record])),
            Actions\DeleteAction::make(),
        ];
    }
}
