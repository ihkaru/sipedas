<?php

namespace App\Filament\Resources\KegiatanResource\Pages;

use App\Filament\Resources\KegiatanResource;
use App\Models\Kegiatan;
use Filament\Resources\Pages\CreateRecord;

class CreateKegiatan extends CreateRecord
{
    protected static string $resource = KegiatanResource::class;

    protected function afterFill(): void
    {
        $prefill = [];
        $manmitId = request()->query('kegiatan_manmit_id');
        if (is_string($manmitId) && trim($manmitId) !== '') {
            $prefill['kegiatan_manmit_id'] = trim($manmitId);
        }

        $hasTranslok = request()->query('has_translok');
        if ($hasTranslok !== null && $hasTranslok !== '') {
            $prefill['has_translok'] = filter_var($hasTranslok, FILTER_VALIDATE_BOOL);
        }

        $nama = request()->query('nama');
        if (is_string($nama) && trim($nama) !== '') {
            $prefill['nama'] = trim($nama);
        }

        $jenisSt = request()->query('jenis_surat_tugas_default');
        if (is_string($jenisSt) && trim($jenisSt) !== '') {
            $prefill['jenis_surat_tugas_default'] = trim($jenisSt);
        }

        if ($prefill !== []) {
            $this->form->fill(array_merge($this->data ?? [], $prefill));
        }
    }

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
