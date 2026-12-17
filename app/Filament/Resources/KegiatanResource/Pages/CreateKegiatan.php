<?php

namespace App\Filament\Resources\KegiatanResource\Pages;

use App\Filament\Resources\KegiatanResource;
use App\Models\Kegiatan;
use App\Supports\Constants;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Str;

class CreateKegiatan extends CreateRecord
{
    protected static string $resource = KegiatanResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $baseSlug = Str::slug((string) ($data['nama'] ?? 'kegiatan'));
        if ($baseSlug === '') {
            $baseSlug = 'kegiatan';
        }

        $slug = $baseSlug;
        $counter = 2;
        while (Kegiatan::where('id', $slug)->exists()) {
            $slug = "{$baseSlug}-{$counter}";
            $counter++;
        }

        $data['id'] = $slug;

        if (($data['has_translok'] ?? null) === false) {
            $data['level_lokasi_pegawai'] = null;
            $data['enforce_kuota_translok'] = false;
        }

        return $data;
    }
}
