<?php

namespace App\Filament\Resources\KegiatanResource\Pages;

use App\Filament\Resources\KegiatanResource;
use App\Models\Kegiatan;
use Filament\Resources\Pages\CreateRecord;

class CreateKegiatan extends CreateRecord
{
    protected static string $resource = KegiatanResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['id'] = Kegiatan::generateUniqueSlug((string) ($data['nama'] ?? 'kegiatan'));

        if (($data['has_translok'] ?? null) === false) {
            $data['level_lokasi_pegawai'] = null;
            $data['enforce_kuota_translok'] = false;
        }

        return $data;
    }
}
