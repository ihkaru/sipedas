<?php

namespace App\Http\Controllers\Api\Concerns;

use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

trait ExtractsLaporanPerjadinInput
{
    /**
     * Normalisasi input JSON maupun multipart/form-data agar string JSON otomatis ter-decode.
     *
     * @return array<string, mixed>
     */
    protected function extractNormalizedLaporanInput(Request $request): array
    {
        $input = $request->except(['foto_files', 'foto', 'sptjm_file']);
        $jsonArrayKeys = [
            'tabel_kegiatan',
            'hasil_kegiatan',
            'isi_kegiatan',
            'harian',
            'items',
            'periodik',
            'foto_base64',
            'foto_dokumentasi',
            'clarification_answers',
        ];

        foreach ($jsonArrayKeys as $key) {
            if (isset($input[$key]) && is_string($input[$key])) {
                $decoded = json_decode($input[$key], true);
                if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                    $input[$key] = $decoded;
                }
            }
        }

        return $input;
    }

    /**
     * Kumpulkan file foto upload dari field `foto_files` atau `foto`.
     *
     * @return array<int, UploadedFile>
     */
    protected function extractUploadedLaporanPhotos(Request $request): array
    {
        $files = [];
        foreach (['foto_files', 'foto'] as $field) {
            $item = $request->file($field);
            if ($item instanceof UploadedFile) {
                $files[] = $item;
            } elseif (is_array($item)) {
                foreach ($item as $f) {
                    if ($f instanceof UploadedFile) {
                        $files[] = $f;
                    }
                }
            }
        }

        return $files;
    }
}
