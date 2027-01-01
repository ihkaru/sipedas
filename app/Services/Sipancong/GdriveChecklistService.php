<?php

namespace App\Services\Sipancong;

use App\Models\Sipancong\AturanJenisBelanja;

/**
 * Standar 1 Link Google Drive sebagai arsip SPJ tunggal (nol dual-storage dengan s3-core).
 */
class GdriveChecklistService
{
    /**
     * Validasi URL Google Drive (folder atau file).
     */
    public static function isValidGoogleDriveUrl(?string $url): bool
    {
        $trimmed = trim((string) ($url ?? ''));
        if ($trimmed === '' || ! filter_var($trimmed, FILTER_VALIDATE_URL)) {
            return false;
        }

        $host = strtolower((string) parse_url($trimmed, PHP_URL_HOST));

        return in_array($host, ['drive.google.com', 'docs.google.com'], true);
    }

    /**
     * Susun checklist dokumen & konvensi penamaan standar untuk 1 folder Google Drive.
     *
     * @return array{
     *     aturan: AturanJenisBelanja|null,
     *     checklist: list<array{dokumen: string, sumber: string, wajib: bool}>,
     *     recommended_filenames: list<string>
     * }
     */
    public static function buildFor(?string $jenisBelanjaKode, ?float $nominal = null): array
    {
        $aturan = $jenisBelanjaKode
            ? AturanJenisBelanja::where('kode', $jenisBelanjaKode)->first()
            : null;

        $checklist = $aturan ? $aturan->resolveChecklist($nominal) : [
            ['dokumen' => 'Form Permintaan (FP) BOS', 'sumber' => 'BOS', 'wajib' => true],
            ['dokumen' => 'KAK / Analisis Kebutuhan', 'sumber' => 'Dokter-V', 'wajib' => true],
            ['dokumen' => 'Bukti Pengeluaran / Nominatif / Kuitansi', 'sumber' => 'Dokter-V / Rekanan', 'wajib' => true],
            ['dokumen' => 'SPBy / SP2D-BANK / Transfer-Receipts (pasca-bayar)', 'sumber' => 'SAKTI / CMS Bank', 'wajib' => false],
        ];

        $filenames = [
            '01_FP_BOS.pdf',
            '02_KAK_dan_Analisis_Kebutuhan.pdf',
            '03_Nominatif_Kuitansi_NonRandis.pdf',
            '04_Dokumen_Pendukung_Eksternal.pdf',
            '99_Bukti_Bayar_SPBy_SP2D_Transfer.pdf',
        ];

        return [
            'aturan' => $aturan,
            'checklist' => array_values($checklist),
            'recommended_filenames' => $filenames,
        ];
    }
}
