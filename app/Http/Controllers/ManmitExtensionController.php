<?php

namespace App\Http\Controllers;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use ZipArchive;

class ManmitExtensionController extends Controller
{
    public function download(): BinaryFileResponse
    {
        $sourceDir = base_path('extensions/manmit-sync');
        abort_unless(is_dir($sourceDir), 404, 'Paket Chrome Extension belum tersedia.');
        abort_unless(class_exists(ZipArchive::class), 500, 'Ekstensi PHP ZipArchive tidak tersedia.');

        $tmpFile = tempnam(sys_get_temp_dir(), 'manmit_ext_');
        $zipPath = $tmpFile.'.zip';
        @unlink($tmpFile);

        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            abort(500, 'Gagal membuat arsip extension.');
        }

        $realSource = realpath($sourceDir);
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($realSource, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($iterator as $file) {
            $realPath = $file->getRealPath();
            if (! $realPath || ! str_starts_with($realPath, $realSource)) {
                continue;
            }

            $relative = str_replace('\\', '/', substr($realPath, strlen($realSource) + 1));

            if ($file->isDir()) {
                $zip->addEmptyDir('dokterv-manmit-sync/'.$relative);
                continue;
            }

            // Override defaults.json secara dinamis agar langsung mengarah ke instance Dokter-V & satker ini.
            if ($relative === 'defaults.json') {
                continue;
            }

            $zip->addFile($realPath, 'dokterv-manmit-sync/'.$relative);
        }

        $satkerKode = (string) config('satker.kode', '6104');
        $defaults = [
            'dokterv_url' => rtrim(url('/'), '/'),
            'satker_kode' => $satkerKode,
            'kd_prov' => substr($satkerKode, 0, 2),
            'kd_kab' => substr($satkerKode, 2, 2),
            'satker_nama' => config('satker.nama', 'BPS Kabupaten Mempawah'),
        ];

        $zip->addFromString(
            'dokterv-manmit-sync/defaults.json',
            json_encode($defaults, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n"
        );

        $zip->close();

        return response()
            ->download($zipPath, 'dokterv-manmit-sync-extension.zip', [
                'Content-Type' => 'application/zip',
            ])
            ->deleteFileAfterSend(true);
    }
}
