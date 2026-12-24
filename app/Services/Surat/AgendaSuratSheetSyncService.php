<?php

namespace App\Services\Surat;

use App\Models\KlasifikasiSurat;
use App\Models\NomorSurat;
use App\Supports\Constants;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use RuntimeException;

/**
 * Sinkronisasi idempoten Google Sheet "Agenda Surat BPS Mempawah" -> Dokter V.
 *
 * Mengimpor:
 * - Tab `Klasifikasi` / `Klasifikasi_1` -> `klasifikasi_surats`
 * - Tab `Surat Keluar <year>` -> `JENIS_NOMOR_SURAT_KELUAR`
 * - Tab `SK_KPA_<year>` -> `JENIS_NOMOR_SK_KPA`
 * - Tab `SK_Kepala <year>` -> `JENIS_NOMOR_SK_KEPALA`
 * - Tab `Surat Pesanan TA <year>` -> `JENIS_NOMOR_SURAT_PESANAN`
 *
 * Baris asli Dokter V tidak pernah dihapus atau ditimpa; anomali GSheet dicatat di `meta_json.anomalies`.
 */
class AgendaSuratSheetSyncService
{
    /**
     * @return array<string, mixed>
     */
    public function syncFromGoogleSheet(?string $sheetId = null, ?int $year = null, bool $dryRun = false): array
    {
        $resolvedId = trim((string) ($sheetId ?: config('satker.agenda_surat.gsheet_id')));
        if ($resolvedId === '') {
            throw new RuntimeException('ID Google Sheet Agenda Surat belum dikonfigurasi.');
        }

        $exportUrl = "https://docs.google.com/spreadsheets/d/{$resolvedId}/export?format=xlsx";
        $response = Http::timeout(45)->withOptions(['allow_redirects' => true])->get($exportUrl);
        if ($response->failed() || strlen($response->body()) < 1024) {
            throw new RuntimeException("Gagal mengunduh Google Sheet (HTTP {$response->status()}). Pastikan akses link aktif.");
        }

        $tmpFile = tempnam(sys_get_temp_dir(), 'agenda_surat_').'.xlsx';
        file_put_contents($tmpFile, $response->body());

        try {
            return $this->syncFromFile($tmpFile, $year ?? (int) now()->year, $dryRun);
        } finally {
            @unlink($tmpFile);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function syncFromFile(string $xlsxPath, int $year = 2026, bool $dryRun = false): array
    {
        if (! is_file($xlsxPath)) {
            throw new RuntimeException("File Excel tidak ditemukan: {$xlsxPath}");
        }

        $reader = IOFactory::createReaderForFile($xlsxPath);
        $reader->setReadDataOnly(true);
        $spreadsheet = $reader->load($xlsxPath);

        $stats = [
            'dry_run' => $dryRun,
            'year' => $year,
            'klasifikasi_upserted' => 0,
            'imported' => 0,
            'updated' => 0,
            'skipped' => 0,
            'anomalies_count' => 0,
            'sheets_processed' => [],
        ];

        try {
            foreach (['Klasifikasi', 'Klasifikasi_1'] as $tab) {
                $sheet = $spreadsheet->getSheetByName($tab);
                if ($sheet === null) {
                    continue;
                }
                $stats['sheets_processed'][] = $tab;
                $stats['klasifikasi_upserted'] += $this->importKlasifikasiRows($sheet->toArray(null, false, false, true), $dryRun);
            }

            $tabSpecs = [
                ["Surat Keluar {$year}", Constants::JENIS_NOMOR_SURAT_KELUAR, 'agenda'],
                ["SK_KPA_{$year}", Constants::JENIS_NOMOR_SK_KPA, 'sk'],
                ["SK_Kepala {$year}", Constants::JENIS_NOMOR_SK_KEPALA, 'sk'],
                ["Surat Pesanan TA {$year}", Constants::JENIS_NOMOR_SURAT_PESANAN, 'pesanan'],
            ];

            foreach ($tabSpecs as [$tabName, $jenis, $layout]) {
                $sheet = $spreadsheet->getSheetByName($tabName);
                if ($sheet === null) {
                    continue;
                }
                $stats['sheets_processed'][] = $tabName;
                $rows = $sheet->toArray(null, false, false, true);
                $this->importRegisterRows($rows, $tabName, $jenis, $layout, $year, $dryRun, $stats);
            }
        } finally {
            $spreadsheet->disconnectWorksheets();
        }

        return $stats;
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function importKlasifikasiRows(array $rows, bool $dryRun): int
    {
        $now = now()->toDateTimeString();
        $batch = [];
        foreach ($rows as $rowNum => $row) {
            if ($rowNum === 1) {
                continue;
            }
            $rawKode = strtoupper(trim((string) ($row['A'] ?? '')));
            $uraian = trim((string) ($row['B'] ?? ''));
            if ($rawKode === '' || $uraian === '' || $rawKode === 'KODE') {
                continue;
            }

            // Normalisasi spasi "SS 190" -> "SS.190"
            $kode = preg_replace('/^([A-Z]{2})\s+(\d{2,4})$/', '$1.$2', $rawKode) ?: $rawKode;
            if (! preg_match('/^[A-Z]{2}(?:\.[0-9]{2,4})?$/', $kode)) {
                continue;
            }
            $batch[$kode] = [
                'kode' => $kode,
                'kelompok' => substr($kode, 0, 2),
                'uraian' => $uraian,
                'aktif' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if (! $dryRun && $batch !== []) {
            foreach (array_chunk(array_values($batch), 250) as $chunk) {
                KlasifikasiSurat::upsert($chunk, ['kode'], ['kelompok', 'uraian', 'aktif', 'updated_at']);
            }
        }

        return count($batch);
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @param  array<string, mixed>  $stats
     */
    private function importRegisterRows(
        array $rows,
        string $tabName,
        string $jenis,
        string $layout,
        int $year,
        bool $dryRun,
        array &$stats,
    ): void {
        $startRow = $layout === 'pesanan' ? 4 : 2;
        $now = now()->toDateTimeString();
        $records = [];

        foreach ($rows as $rowNum => $row) {
            if ($rowNum < $startRow) {
                continue;
            }

            $parsed = match ($layout) {
                'pesanan' => [
                    'raw_date' => $row['D'] ?? null,
                    'raw_nomor' => trim((string) ($row['E'] ?? '')),
                    'perihal' => trim((string) ($row['B'] ?? '')),
                    'tujuan' => null,
                    'pembuat' => 'PPBJ/Umum',
                    'link' => null,
                    'status_raw' => '',
                ],
                'sk' => [
                    'raw_date' => $row['B'] ?? null,
                    'raw_nomor' => trim((string) ($row['C'] ?? '')),
                    'perihal' => trim((string) ($row['D'] ?? '')),
                    'tujuan' => null,
                    'pembuat' => $jenis === Constants::JENIS_NOMOR_SK_KEPALA ? 'Kepala BPS' : 'KPA',
                    'link' => trim((string) ($row['E'] ?? '')) ?: null,
                    'status_raw' => trim((string) ($row['F'] ?? '')),
                ],
                default => [
                    'raw_date' => $row['B'] ?? null,
                    'raw_nomor' => trim((string) ($row['C'] ?? '')),
                    'perihal' => trim((string) ($row['D'] ?? '')),
                    'tujuan' => trim((string) ($row['E'] ?? '')) ?: null,
                    'pembuat' => trim((string) ($row['F'] ?? '')) ?: null,
                    'link' => trim((string) ($row['G'] ?? '')) ?: null,
                    'status_raw' => '',
                ],
            };

            if ($parsed['raw_nomor'] === '' && $parsed['perihal'] === '') {
                continue;
            }

            $anomalies = [];
            $nomorData = $this->parseNomorString($parsed['raw_nomor'], $row['A'] ?? null);
            if ($nomorData['nomor'] <= 0) {
                $stats['skipped']++;

                continue;
            }

            if ($parsed['raw_nomor'] !== '' && preg_match('/\b(20\d{2})\b/', $parsed['raw_nomor'], $ym) && (int) $ym[1] !== $year) {
                $anomalies[] = "tahun_nomor_mismatch:{$ym[1]}_in_{$year}";
            }
            if ($layout === 'agenda' && $parsed['raw_nomor'] !== '' && count(explode('/', $parsed['raw_nomor'])) < 3) {
                $anomalies[] = 'format_tidak_lengkap';
            }

            $dateResult = $this->parseExcelDate($parsed['raw_date'], $year);
            if ($dateResult['missing']) {
                $anomalies[] = 'tanggal_kosong_di_gsheet';
            }

            $status = $this->resolveStatus($parsed['perihal'], $parsed['status_raw']);
            if ($anomalies !== []) {
                $stats['anomalies_count']++;
            }

            $externalRef = "gsheet:{$tabName}:row:{$rowNum}";
            $records[$externalRef] = [
                'external_ref' => $externalRef,
                'nomor' => $nomorData['nomor'],
                'sub_nomor' => $nomorData['sub_nomor'],
                'sub_huruf' => $nomorData['sub_huruf'],
                'tanggal_nomor' => $dateResult['carbon']->toDateTimeString(),
                'tahun' => $year,
                'jenis' => $jenis,
                'sifat' => $nomorData['sifat'],
                'kode_unit' => $nomorData['kode_unit'],
                'kode_klasifikasi' => $nomorData['kode_klasifikasi'],
                'nomor_formatted' => $parsed['raw_nomor'] !== '' ? $parsed['raw_nomor'] : null,
                'status' => $status,
                'perihal' => $parsed['perihal'] !== '' ? mb_strimwidth($parsed['perihal'], 0, 500, '...') : null,
                'tujuan' => $parsed['tujuan'] !== null ? mb_strimwidth($parsed['tujuan'], 0, 255, '...') : null,
                'pembuat' => $parsed['pembuat'] !== null ? mb_strimwidth($parsed['pembuat'], 0, 120, '...') : null,
                'link_dokumen' => $parsed['link'] !== null ? mb_strimwidth($parsed['link'], 0, 500, '...') : null,
                'sumber' => 'GSHEET',
                'meta_json' => json_encode([
                    'sheet' => $tabName,
                    'row' => $rowNum,
                    'missing_date' => $dateResult['missing'],
                    'raw_date' => is_scalar($parsed['raw_date']) ? (string) $parsed['raw_date'] : null,
                    'anomalies' => $anomalies,
                ], JSON_UNESCAPED_UNICODE),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($records === []) {
            return;
        }

        if ($dryRun) {
            $stats['imported'] += count($records);

            return;
        }

        $existingRefs = NomorSurat::query()
            ->whereIn('external_ref', array_keys($records))
            ->pluck('external_ref')
            ->flip()
            ->all();

        $updated = 0;
        $imported = 0;
        foreach (array_keys($records) as $ref) {
            if (isset($existingRefs[$ref])) {
                $updated++;
            } else {
                $imported++;
            }
        }

        $updateCols = [
            'nomor', 'sub_nomor', 'sub_huruf', 'tanggal_nomor', 'tahun', 'jenis',
            'sifat', 'kode_unit', 'kode_klasifikasi', 'nomor_formatted', 'status',
            'perihal', 'tujuan', 'pembuat', 'link_dokumen', 'sumber', 'meta_json', 'updated_at',
        ];
        foreach (array_chunk(array_values($records), 250) as $chunk) {
            NomorSurat::upsert($chunk, ['external_ref'], $updateCols);
        }

        $stats['imported'] += $imported;
        $stats['updated'] += $updated;
    }

    /**
     * @return array{nomor: int, sub_nomor: int|null, sub_huruf: string|null, sifat: string|null, kode_unit: string|null, kode_klasifikasi: string|null}
     */
    private function parseNomorString(string $raw, mixed $fallbackNo): array
    {
        $sifat = null;
        $nomor = 0;
        $subNomor = null;
        $subHuruf = null;
        $kodeUnit = null;
        $kodeKlasifikasi = null;

        if (preg_match('/^(?:([A-Z])-)?(\d+)(?:[.,](\d+))?([a-zA-Z]{1,2})?(?:\/|\s|$)/', trim($raw), $m)) {
            $sifat = $m[1] !== '' ? $m[1] : null;
            $nomor = (int) $m[2];
            $subNomor = isset($m[3]) && $m[3] !== '' ? (int) $m[3] : null;
            $subHuruf = isset($m[4]) ? strtolower($m[4]) : null;
        } elseif (is_numeric($fallbackNo)) {
            $nomor = (int) $fallbackNo;
        }

        $parts = array_values(array_filter(array_map('trim', explode('/', $raw))));
        if (isset($parts[1]) && preg_match('/^\d{5}$/', $parts[1])) {
            $kodeUnit = $parts[1];
        }
        if (isset($parts[2]) && preg_match('/^[A-Z]{2}(?:\.\d{2,3})?$/i', $parts[2])) {
            $kodeKlasifikasi = strtoupper($parts[2]);
        }

        return [
            'nomor' => $nomor,
            'sub_nomor' => $subNomor,
            'sub_huruf' => $subHuruf,
            'sifat' => $sifat,
            'kode_unit' => $kodeUnit,
            'kode_klasifikasi' => $kodeKlasifikasi,
        ];
    }

    /**
     * @return array{carbon: Carbon, missing: bool}
     */
    private function parseExcelDate(mixed $raw, int $defaultYear): array
    {
        if ($raw === null || trim((string) $raw) === '') {
            return ['carbon' => Carbon::create($defaultYear, 1, 1, 0, 0, 0), 'missing' => true];
        }

        if (is_numeric($raw) && (float) $raw > 30000 && (float) $raw < 60000) {
            return ['carbon' => Carbon::instance(ExcelDate::excelToDateTimeObject((float) $raw))->startOfDay(), 'missing' => false];
        }

        $text = mb_strtolower(trim((string) $raw));
        $bulanMap = [
            'januari' => 'January', 'februari' => 'February', 'febuari' => 'February',
            'maret' => 'March', 'april' => 'April', 'mei' => 'May', 'juni' => 'June',
            'juli' => 'July', 'agustus' => 'August', 'september' => 'September',
            'oktober' => 'October', 'nopember' => 'November', 'november' => 'November',
            'desember' => 'December',
        ];
        foreach ($bulanMap as $id => $en) {
            if (str_contains($text, $id)) {
                $text = str_replace($id, $en, $text);
            }
        }
        if (! preg_match('/\b20\d{2}\b/', $text)) {
            $text .= " {$defaultYear}";
        }

        try {
            return ['carbon' => Carbon::parse($text)->startOfDay(), 'missing' => false];
        } catch (\Throwable) {
            return ['carbon' => Carbon::create($defaultYear, 1, 1, 0, 0, 0), 'missing' => true];
        }
    }

    private function resolveStatus(string $perihal, string $statusRaw): string
    {
        $p = mb_strtolower(trim($perihal));
        $s = mb_strtolower(trim($statusRaw));
        if (str_contains($p, 'batal') || str_contains($s, 'batal')) {
            return Constants::STATUS_NOMOR_SURAT_BATAL;
        }
        if (str_contains($s, 'perubahan')) {
            return Constants::STATUS_NOMOR_SURAT_PERUBAHAN;
        }
        if ($p === '') {
            return Constants::STATUS_NOMOR_SURAT_RESERVED;
        }

        return Constants::STATUS_NOMOR_SURAT_TERPAKAI;
    }
}
