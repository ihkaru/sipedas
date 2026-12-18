<?php

namespace App\Filament\Resources\KegiatanResource\Pages;

use App\Filament\Resources\KegiatanResource;
use App\Filament\Support\SuratTugasBersamaAction;
use App\Models\Kegiatan;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Validation\ValidationException;

class EditKegiatan extends EditRecord
{
    protected static string $resource = KegiatanResource::class;

    protected function getHeaderActions(): array
    {
        return [
            SuratTugasBersamaAction::make(
                function (): Kegiatan {
                    /** @var Kegiatan $record */
                    $record = $this->getRecord();

                    return $record;
                },
                fn (): bool => KegiatanResource::canEdit($this->getRecord())
            ),
            KegiatanResource::makeDuplicateAction(),
            Actions\DeleteAction::make(),
        ];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        /** @var Kegiatan $record */
        $record = $this->getRecord();

        try {
            $record->assertConfigChangeAllowed($data);
        } catch (ValidationException $e) {
            Notification::make()
                ->danger()
                ->title('Perubahan Ditolak')
                ->body(collect($e->errors())->flatten()->implode(' '))
                ->persistent()
                ->send();

            $this->halt();
        }

        if ($record->hasActivePenugasans()) {
            if ($record->jenis_surat_tugas_default !== null) {
                $data['jenis_surat_tugas_default'] = $record->jenis_surat_tugas_default;
            }
            if ($record->has_translok !== null) {
                $data['has_translok'] = $record->has_translok;
            }
        }

        if (($data['has_translok'] ?? null) === false) {
            $data['level_lokasi_pegawai'] = null;
            $data['enforce_kuota_translok'] = false;
            $data['target_pengumpulan_at'] = null;
        }

        return $data;
    }
}
