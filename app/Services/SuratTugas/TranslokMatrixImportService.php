<?php

namespace App\Services\SuratTugas;

use App\Models\AlokasiTranslok;
use App\Models\JadwalTranslok;
use App\Models\Kegiatan;
use App\Models\Mitra;
use App\Models\Pegawai;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class TranslokMatrixImportService
{
    /**
     * Siapkan baris awal matriks pegawai (seluruh pegawai organik digabung dengan alokasi yang sudah ada).
     *
     * @return list<array{nip: string, nama: string, kuota_translok: int, peran: string, catatan: string|null}>
     */
    public function buildPegawaiMatrixRows(Kegiatan $kegiatan): array
    {
        $pegawais = Pegawai::query()
            ->orderBy('nama')
            ->get(['nip', 'nama']);

        /** @var Collection<string, AlokasiTranslok> $existing */
        $existing = AlokasiTranslok::query()
            ->where('kegiatan_id', $kegiatan->id)
            ->where('jenis_petugas', AlokasiTranslok::JENIS_PEGAWAI)
            ->withCount(['jadwalTransloks' => fn ($q) => JadwalTranslok::applyActiveFilter($q)])
            ->get()
            ->keyBy('nip');

        $rows = [];
        foreach ($pegawais as $pegawai) {
            $nip = (string) $pegawai->nip;
            /** @var AlokasiTranslok|null $alokasi */
            $alokasi = $existing->get($nip);
            $scheduledCount = $alokasi ? (int) $alokasi->getAttribute('jadwal_transloks_count') : 0;

            $rows[] = [
                'nip' => $nip,
                'nama' => $scheduledCount > 0
                    ? "{$pegawai->nama} (sudah jadwal: {$scheduledCount})"
                    : (string) $pegawai->nama,
                'kuota_translok' => $alokasi ? (int) $alokasi->kuota_translok : 0,
                'peran' => $alokasi && $alokasi->peran ? (string) $alokasi->peran : 'PEGAWAI',
                'catatan' => $alokasi ? $alokasi->catatan : null,
            ];
        }

        return $rows;
    }

    /**
     * Sinkronisasi massal matriks pegawai dari tabel cepat (0 = lewati / hapus jika belum terjadwal).
     *
     * @param  array<int|string, array<string, mixed>>  $rows
     * @return array{created: int, updated: int, deleted: int, skipped_protected: int, protected_names: list<string>}
     */
    public function syncPegawaiMatrix(Kegiatan $kegiatan, array $rows): array
    {
        return DB::transaction(function () use ($kegiatan, $rows): array {
            /** @var Collection<string, string> $pegawaiNames */
            $pegawaiNames = Pegawai::query()->pluck('nama', 'nip');

            /** @var Collection<string, AlokasiTranslok> $existingMap */
            $existingMap = AlokasiTranslok::query()
                ->where('kegiatan_id', $kegiatan->id)
                ->where('jenis_petugas', AlokasiTranslok::JENIS_PEGAWAI)
                ->withCount(['jadwalTransloks' => fn ($q) => JadwalTranslok::applyActiveFilter($q)])
                ->get()
                ->keyBy('nip');

            $stats = [
                'created' => 0,
                'updated' => 0,
                'deleted' => 0,
                'skipped_protected' => 0,
                'protected_names' => [],
            ];

            $validPerans = array_keys(AlokasiTranslok::PERAN_OPTIONS);
            $seenNips = [];

            foreach ($rows as $row) {
                $nip = trim((string) ($row['nip'] ?? ''));
                if ($nip === '' || ! $pegawaiNames->has($nip) || isset($seenNips[$nip])) {
                    continue;
                }
                $seenNips[$nip] = true;

                $kuota = max(0, min(365, (int) ($row['kuota_translok'] ?? 0)));
                $rawPeran = strtoupper(trim((string) ($row['peran'] ?? 'PEGAWAI')));
                $peran = in_array($rawPeran, $validPerans, true) ? $rawPeran : 'PEGAWAI';
                $catatan = $this->normalizeNullableText($row['catatan'] ?? null);

                /** @var AlokasiTranslok|null $existing */
                $existing = $existingMap->get($nip);
                $nama = (string) $pegawaiNames->get($nip, $nip);

                if ($kuota <= 0) {
                    $this->handleZeroQuotaRow($existing, $existingMap, $nip, $nama, $stats);
                    continue;
                }

                $this->upsertPositiveQuotaPegawaiRow(
                    $kegiatan,
                    $existing,
                    $existingMap,
                    $nip,
                    $nama,
                    $kuota,
                    $peran,
                    $catatan,
                    $stats
                );
            }

            return $stats;
        });
    }

    /**
     * Impor matriks dari hasil salin-tempel Excel / Google Sheets (TSV, semicolon, atau CSV).
     *
     * @param  array<int, array<string, mixed>>|null  $defaultLokasiMitra
     * @return array{created: int, updated: int, skipped_headers: int, not_found: list<string>, invalid_rows: list<string>}
     */
    public function importFromSpreadsheetPaste(
        Kegiatan $kegiatan,
        string $jenisPetugas,
        string $rawText,
        int $defaultKuota = 1,
        ?string $defaultLevelMitra = null,
        ?array $defaultLokasiMitra = null
    ): array {
        $cleanedText = preg_replace('/^\xEF\xBB\xBF/', '', $rawText) ?? $rawText;
        $lines = preg_split('/\r\n|\r|\n/', $cleanedText) ?: [];
        $fallbackKuota = max(1, min(365, $defaultKuota));
        $levelMitra = ($jenisPetugas === AlokasiTranslok::JENIS_MITRA && filled($defaultLevelMitra))
            ? $defaultLevelMitra
            : null;
        $lokasiMitra = $levelMitra !== null ? $defaultLokasiMitra : null;

        return DB::transaction(function () use ($kegiatan, $jenisPetugas, $lines, $fallbackKuota, $levelMitra, $lokasiMitra): array {
            $lookup = $this->buildPetugasLookupMaps($jenisPetugas);
            $codeColumn = $jenisPetugas === AlokasiTranslok::JENIS_MITRA ? 'id_sobat' : 'nip';

            /** @var Collection<string, AlokasiTranslok> $existingMap */
            $existingMap = AlokasiTranslok::query()
                ->where('kegiatan_id', $kegiatan->id)
                ->where('jenis_petugas', $jenisPetugas)
                ->whereNotNull($codeColumn)
                ->withCount(['jadwalTransloks' => fn ($q) => JadwalTranslok::applyActiveFilter($q)])
                ->get()
                ->keyBy($codeColumn);

            $result = [
                'created' => 0,
                'updated' => 0,
                'skipped_headers' => 0,
                'not_found' => [],
                'invalid_rows' => [],
            ];

            foreach ($lines as $line) {
                if (trim($line) === '') {
                    continue;
                }

                $cells = $this->splitSpreadsheetLine($line);
                if ($this->isHeaderRow($cells)) {
                    $result['skipped_headers']++;
                    continue;
                }

                $identifier = trim((string) ($cells[0] ?? ''));
                if ($identifier === '') {
                    continue;
                }

                $resolvedKey = $this->resolvePetugasIdentifier($identifier, $lookup);
                if ($resolvedKey === '__AMBIGUOUS__') {
                    $result['invalid_rows'][] = "{$identifier} (nama ganda — gunakan NIP/ID Sobat)";
                    continue;
                }
                if ($resolvedKey === null) {
                    $result['not_found'][] = $identifier;
                    continue;
                }

                $kuota = $this->parseKuotaCell($cells[1] ?? null, $fallbackKuota);
                if ($kuota === null) {
                    $rawKuota = trim((string) ($cells[1] ?? ''));
                    $result['invalid_rows'][] = "{$identifier} (kuota tidak valid: {$rawKuota})";
                    continue;
                }

                /** @var AlokasiTranslok|null $existing */
                $existing = $existingMap->get($resolvedKey);
                $peran = $this->normalizePeran($cells[2] ?? null, $jenisPetugas, $existing?->peran);
                $catatan = $this->normalizeNullableText($cells[3] ?? null);

                if ($existing !== null) {
                    $scheduledCount = (int) ($existing->getAttribute('jadwal_transloks_count') ?? 0);
                    if ($kuota < $scheduledCount) {
                        $result['invalid_rows'][] = "{$identifier} (sudah terisi {$scheduledCount} jadwal, tidak bisa diturunkan ke {$kuota})";
                        continue;
                    }

                    $existing->peran = $peran;
                    $existing->kuota_translok = $kuota;
                    if ($catatan !== null) {
                        $existing->catatan = $catatan;
                    }
                    if ($levelMitra !== null) {
                        $existing->level_lokasi_mitra = $levelMitra;
                        $existing->lokasi_penugasan = $lokasiMitra;
                    }
                    $existing->save();
                    $result['updated']++;
                    continue;
                }

                $created = AlokasiTranslok::create([
                    'kegiatan_id' => $kegiatan->id,
                    'jenis_petugas' => $jenisPetugas,
                    'nip' => $jenisPetugas === AlokasiTranslok::JENIS_PEGAWAI ? $resolvedKey : null,
                    'id_sobat' => $jenisPetugas === AlokasiTranslok::JENIS_MITRA ? $resolvedKey : null,
                    'peran' => $peran,
                    'kuota_translok' => $kuota,
                    'level_lokasi_mitra' => $levelMitra,
                    'lokasi_penugasan' => $lokasiMitra,
                    'catatan' => $catatan,
                ]);
                $existingMap->put($resolvedKey, $created);
                $result['created']++;
            }

            return $result;
        });
    }

    /**
     * Resolve daftar peserta campuran (Pegawai + Mitra) dari hasil salin-tempel Excel / Google Sheets.
     * Mendukung NIP, ID Sobat, Nama lengkap, "Nama\tNIP/ID_Sobat", dan baris bernomor "1\t61040001\tBudi".
     *
     * @return array{nips: list<string>, mitras: list<string>, skipped_headers: int, not_found: list<string>, ambiguous: list<string>}
     */
    public function resolveMixedParticipantsFromPaste(string $rawText): array
    {
        $cleanedText = preg_replace('/^\xEF\xBB\xBF/', '', $rawText) ?? $rawText;
        $lines = preg_split('/\r\n|\r|\n/', $cleanedText) ?: [];

        $pegawaiLookup = $this->buildPetugasLookupMaps(AlokasiTranslok::JENIS_PEGAWAI);
        $mitraLookup = $this->buildPetugasLookupMaps(AlokasiTranslok::JENIS_MITRA);

        $nips = [];
        $mitras = [];
        $seenNips = [];
        $seenMitras = [];
        $skippedHeaders = 0;
        $notFound = [];
        $ambiguous = [];

        $matchToken = function (string $token) use ($pegawaiLookup, $mitraLookup): array {
            $compact = $this->compactCode($token);
            $exactPeg = $pegawaiLookup['by_code'][$token] ?? $pegawaiLookup['by_code_compact'][$compact] ?? null;
            $exactMit = $mitraLookup['by_code'][$token] ?? $mitraLookup['by_code_compact'][$compact] ?? null;

            if ($exactPeg !== null && $exactMit === null) {
                return ['type' => 'pegawai', 'id' => $exactPeg];
            }
            if ($exactMit !== null && $exactPeg === null) {
                return ['type' => 'mitra', 'id' => $exactMit];
            }
            if ($exactPeg !== null && $exactMit !== null) {
                return ['type' => 'ambiguous', 'id' => null];
            }

            $peg = $this->resolvePetugasIdentifier($token, $pegawaiLookup);
            $mit = $this->resolvePetugasIdentifier($token, $mitraLookup);

            if ($peg === '__AMBIGUOUS__' || $mit === '__AMBIGUOUS__' || ($peg !== null && $mit !== null)) {
                return ['type' => 'ambiguous', 'id' => null];
            }
            if ($peg !== null) {
                return ['type' => 'pegawai', 'id' => $peg];
            }
            if ($mit !== null) {
                return ['type' => 'mitra', 'id' => $mit];
            }

            return ['type' => 'not_found', 'id' => null];
        };

        foreach ($lines as $line) {
            if (trim($line) === '') {
                continue;
            }

            $cells = $this->splitSpreadsheetLine($line);
            if ($this->isHeaderRow($cells)) {
                $skippedHeaders++;
                continue;
            }

            $primary = trim((string) ($cells[0] ?? ''));
            $secondary = trim((string) ($cells[1] ?? ''));
            $tertiary = trim((string) ($cells[2] ?? ''));

            if ($primary === '') {
                continue;
            }

            $res = $matchToken($primary);

            // Tangani baris bernomor urut (mis. "1\t61040001\tBudi" atau "1\tBudi Santoso")
            if ($res['type'] === 'not_found' && preg_match('/^\d{1,4}$/', $primary) && $secondary !== '') {
                $primary = $secondary;
                $secondary = $tertiary;
                $res = $matchToken($primary);
            }

            // Jika primary ambigu / tidak ketemu tapi kolom sebelah berisi kode NIP/ID Sobat
            if ($res['type'] !== 'pegawai' && $res['type'] !== 'mitra'
                && $secondary !== ''
                && preg_match('/^\d{6,}$/', $this->compactCode($secondary))) {
                $alt = $matchToken($secondary);
                if ($alt['type'] === 'pegawai' || $alt['type'] === 'mitra') {
                    $res = $alt;
                }
            }

            if ($res['type'] === 'pegawai' && $res['id'] !== null) {
                if (! isset($seenNips[$res['id']])) {
                    $seenNips[$res['id']] = true;
                    $nips[] = $res['id'];
                }
            } elseif ($res['type'] === 'mitra' && $res['id'] !== null) {
                if (! isset($seenMitras[$res['id']])) {
                    $seenMitras[$res['id']] = true;
                    $mitras[] = $res['id'];
                }
            } elseif ($res['type'] === 'ambiguous') {
                $ambiguous[] = "{$primary} (nama ganda — gunakan NIP/ID Sobat)";
            } else {
                $notFound[] = $primary;
            }
        }

        return [
            'nips' => $nips,
            'mitras' => $mitras,
            'skipped_headers' => $skippedHeaders,
            'not_found' => $notFound,
            'ambiguous' => $ambiguous,
        ];
    }

    /**
     * @param  Collection<string, AlokasiTranslok>  $existingMap
     * @param  array{created: int, updated: int, deleted: int, skipped_protected: int, protected_names: list<string>}  $stats
     */
    private function handleZeroQuotaRow(
        ?AlokasiTranslok $existing,
        Collection $existingMap,
        string $nip,
        string $nama,
        array &$stats
    ): void {
        if ($existing === null) {
            return;
        }

        $scheduledCount = (int) ($existing->getAttribute('jadwal_transloks_count') ?? 0);
        if ($scheduledCount > 0) {
            $stats['skipped_protected']++;
            $stats['protected_names'][] = "{$nama} (jadwal terisi: {$scheduledCount})";

            return;
        }

        $existing->delete();
        $existingMap->forget($nip);
        $stats['deleted']++;
    }

    /**
     * @param  Collection<string, AlokasiTranslok>  $existingMap
     * @param  array{created: int, updated: int, deleted: int, skipped_protected: int, protected_names: list<string>}  $stats
     */
    private function upsertPositiveQuotaPegawaiRow(
        Kegiatan $kegiatan,
        ?AlokasiTranslok $existing,
        Collection $existingMap,
        string $nip,
        string $nama,
        int $kuota,
        string $peran,
        ?string $catatan,
        array &$stats
    ): void {
        if ($existing !== null) {
            $scheduledCount = (int) ($existing->getAttribute('jadwal_transloks_count') ?? 0);
            if ($kuota < $scheduledCount) {
                $stats['skipped_protected']++;
                $stats['protected_names'][] = "{$nama} (jadwal terisi: {$scheduledCount})";

                return;
            }

            $isChanged = (int) $existing->kuota_translok !== $kuota
                || (string) $existing->peran !== $peran
                || $existing->catatan !== $catatan;

            if ($isChanged) {
                $existing->kuota_translok = $kuota;
                $existing->peran = $peran;
                $existing->catatan = $catatan;
                $existing->save();
                $stats['updated']++;
            }

            return;
        }

        $created = AlokasiTranslok::create([
            'kegiatan_id' => $kegiatan->id,
            'jenis_petugas' => AlokasiTranslok::JENIS_PEGAWAI,
            'nip' => $nip,
            'id_sobat' => null,
            'peran' => $peran,
            'kuota_translok' => $kuota,
            'catatan' => $catatan,
        ]);
        $existingMap->put($nip, $created);
        $stats['created']++;
    }

    /**
     * @return array{by_code: array<string, string>, by_code_compact: array<string, string>, by_name: array<string, string>, ambiguous_names: array<string, bool>}
     */
    private function buildPetugasLookupMaps(string $jenisPetugas): array
    {
        $byCode = [];
        $byCodeCompact = [];
        $byName = [];
        $ambiguousNames = [];

        if ($jenisPetugas === AlokasiTranslok::JENIS_PEGAWAI) {
            foreach (Pegawai::query()->get(['nip', 'nama']) as $pegawai) {
                $code = trim((string) $pegawai->nip);
                if ($code === '') {
                    continue;
                }
                $byCode[$code] = $code;
                $byCodeCompact[$this->compactCode($code)] = $code;
                $nameKey = $this->normalizeName((string) ($pegawai->nama ?? ''));
                if ($nameKey !== '') {
                    if (isset($byName[$nameKey]) && $byName[$nameKey] !== $code) {
                        $ambiguousNames[$nameKey] = true;
                    } else {
                        $byName[$nameKey] = $code;
                    }
                }
            }

            return [
                'by_code' => $byCode,
                'by_code_compact' => $byCodeCompact,
                'by_name' => $byName,
                'ambiguous_names' => $ambiguousNames,
            ];
        }

        foreach (Mitra::query()->whereNotNull('id_sobat')->get(['id_sobat', 'nama_1']) as $mitra) {
            $code = trim((string) $mitra->id_sobat);
            if ($code === '') {
                continue;
            }
            $byCode[$code] = $code;
            $byCodeCompact[$this->compactCode($code)] = $code;
            $nameKey = $this->normalizeName((string) ($mitra->nama_1 ?? ''));
            if ($nameKey !== '') {
                if (isset($byName[$nameKey]) && $byName[$nameKey] !== $code) {
                    $ambiguousNames[$nameKey] = true;
                } else {
                    $byName[$nameKey] = $code;
                }
            }
        }

        return [
            'by_code' => $byCode,
            'by_code_compact' => $byCodeCompact,
            'by_name' => $byName,
            'ambiguous_names' => $ambiguousNames,
        ];
    }

    /**
     * @param  array{by_code: array<string, string>, by_code_compact: array<string, string>, by_name: array<string, string>, ambiguous_names: array<string, bool>}  $lookup
     */
    private function resolvePetugasIdentifier(string $identifier, array $lookup): ?string
    {
        if (isset($lookup['by_code'][$identifier])) {
            return $lookup['by_code'][$identifier];
        }

        $compact = $this->compactCode($identifier);
        if ($compact !== '' && isset($lookup['by_code_compact'][$compact])) {
            return $lookup['by_code_compact'][$compact];
        }

        $nameKey = $this->normalizeName($identifier);
        if ($nameKey === '') {
            return null;
        }

        if (isset($lookup['ambiguous_names'][$nameKey])) {
            return '__AMBIGUOUS__';
        }

        return $lookup['by_name'][$nameKey] ?? null;
    }

    /**
     * @return list<string>
     */
    private function splitSpreadsheetLine(string $line): array
    {
        if (str_contains($line, "\t")) {
            $rawCells = explode("\t", $line);
        } elseif (str_contains($line, ';')) {
            $rawCells = explode(';', $line);
        } else {
            $rawCells = str_getcsv($line, ',');
        }

        return array_map(static fn ($cell): string => trim((string) $cell), $rawCells);
    }

    /**
     * @param  list<string>  $cells
     */
    private function isHeaderRow(array $cells): bool
    {
        $first = mb_strtolower(trim($cells[0] ?? ''));
        $second = mb_strtolower(trim($cells[1] ?? ''));

        $headerFirstValues = [
            'nip',
            'id sobat',
            'id_sobat',
            'sobat',
            'nama',
            'nama petugas',
            'nama pegawai',
            'nama mitra',
            'petugas',
            'pegawai',
            'mitra',
            'no',
        ];

        $headerSecondValues = [
            'kuota',
            'jatah',
            'jatah translok',
            'translok',
            'jumlah',
            'kali',
            'peran',
        ];

        return in_array($first, $headerFirstValues, true)
            || ($second !== '' && in_array($second, $headerSecondValues, true));
    }

    private function parseKuotaCell(mixed $rawCell, int $fallbackKuota): ?int
    {
        $text = trim((string) ($rawCell ?? ''));
        if ($text === '') {
            return $fallbackKuota;
        }

        $cleaned = preg_replace('/\b(kali|hari|x)\b/i', '', $text) ?? $text;
        $cleaned = trim($cleaned);

        if (! preg_match('/^\d+$/', $cleaned)) {
            return null;
        }

        $value = (int) $cleaned;
        if ($value < 1 || $value > 365) {
            return null;
        }

        return $value;
    }

    private function normalizePeran(mixed $rawPeran, string $jenisPetugas, ?string $existingPeran): string
    {
        $text = strtoupper(trim((string) ($rawPeran ?? '')));
        if ($text === '') {
            if ($existingPeran !== null && $existingPeran !== '') {
                return $existingPeran;
            }

            return $jenisPetugas === AlokasiTranslok::JENIS_MITRA ? 'PPL' : 'PEGAWAI';
        }

        if (str_contains($text, 'PML') || str_contains($text, 'PENGAWAS') || str_contains($text, 'KORTIM')) {
            return 'PML';
        }

        if (str_contains($text, 'PPL') || str_contains($text, 'PENCACAH')) {
            return 'PPL';
        }

        $validPerans = array_keys(AlokasiTranslok::PERAN_OPTIONS);
        if (in_array($text, $validPerans, true)) {
            return $text;
        }

        return $jenisPetugas === AlokasiTranslok::JENIS_MITRA ? 'PPL' : 'PEGAWAI';
    }

    private function normalizeNullableText(mixed $value): ?string
    {
        $text = trim((string) ($value ?? ''));

        return $text !== '' ? $text : null;
    }

    private function compactCode(string $code): string
    {
        return preg_replace('/\s+/', '', $code) ?? $code;
    }

    private function normalizeName(string $name): string
    {
        $collapsed = preg_replace('/\s+/', ' ', trim($name)) ?? trim($name);

        return mb_strtolower($collapsed);
    }
}
