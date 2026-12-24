<?php

namespace App\Services\Keuangan;

use App\Models\BackofficePokItem;
use App\Models\BackofficePokSnapshot;
use App\Models\KegiatanManmit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Penghubung read-only antara KAK Induk dan snapshot POK Backoffice.
 *
 * Prinsip:
 * - Tidak pernah mengubah tabel Backoffice POK.
 * - Angka anggaran (volume, harga satuan, pagu, realisasi, sisa) 100% deterministik dari DB.
 * - Tautan memakai item_key (hash kode_pok) agar tahan terhadap re-sync snapshot baru.
 */
class KakPokContextService
{
    /** @var list<string> */
    private const STOP_WORDS = [
        'SURVEI', 'SENSUS', 'TAHUN', 'TAHUNAN', 'KEGIATAN', 'PENDATAAN',
        'PELAKSANAAN', 'DAN', 'DARI', 'UNTUK', 'YANG', 'PADA', 'UJI',
        'END', 'TO', 'DRAF', 'DRAFT', 'TIM', 'BPS', 'KAB', 'KOTA', 'PROV',
    ];

    public function latestSnapshot(?int $preferredYear = null): ?BackofficePokSnapshot
    {
        if ($preferredYear !== null) {
            $match = BackofficePokSnapshot::query()
                ->where('is_latest', true)
                ->where('tahun', $preferredYear)
                ->orderByDesc('synced_at')
                ->orderByDesc('id')
                ->first();

            if ($match !== null) {
                return $match;
            }
        }

        return BackofficePokSnapshot::query()
            ->where('is_latest', true)
            ->orderByDesc('tahun')
            ->orderByDesc('synced_at')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Ekstrak kata kunci unik dari kode/nama rangkaian untuk menyarankan baris POK aktif.
     *
     * @return list<string>
     */
    public function extractKeywords(KegiatanManmit $manmit): array
    {
        $rawId = strtoupper(trim((string) $manmit->id));
        $rawNama = strtoupper(trim((string) $manmit->nama));

        $tokens = preg_split('/[^A-Z0-9]+/', "{$rawId} {$rawNama}") ?: [];
        $keywords = [];

        foreach ($tokens as $tok) {
            if (strlen($tok) < 3) {
                continue;
            }
            if (ctype_digit($tok)) {
                continue;
            }
            if (in_array($tok, self::STOP_WORDS, true)) {
                continue;
            }
            // Strip suffix tahun 2 digit seperti IMK26 -> IMK
            $base = preg_replace('/\d{2,4}$/', '', $tok);
            if (is_string($base) && strlen($base) >= 3 && ! in_array($base, self::STOP_WORDS, true)) {
                $keywords[] = $base;
            } else {
                $keywords[] = $tok;
            }
        }

        return array_values(array_unique(array_slice($keywords, 0, 6)));
    }

    /**
     * Daftar tahun anggaran snapshot POK yang tersedia (terbaru lebih dulu).
     *
     * @return list<int>
     */
    public function availableYears(): array
    {
        return BackofficePokSnapshot::query()
            ->where('is_latest', true)
            ->distinct()
            ->orderByDesc('tahun')
            ->pluck('tahun')
            ->map(static fn ($y): int => (int) $y)
            ->values()
            ->all();
    }

    /**
     * Parse tanggal/timestamp ke kalender WIB (Asia/Jakarta).
     * Mencegah artefak UTC "2026-12-31 17:00:00" terbaca sebagai tahun 2026 padahal 2027-01-01 WIB.
     */
    public function parseWibDate(?string $value): ?CarbonImmutable
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        $raw = trim($value);
        try {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw) === 1 || str_ends_with($raw, '00:00:00')) {
                return CarbonImmutable::parse(substr($raw, 0, 10), 'Asia/Jakarta')->startOfDay();
            }

            return CarbonImmutable::parse($raw, 'UTC')->setTimezone('Asia/Jakarta');
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Deteksi rentang lintas Tahun Anggaran (berbasis WIB, abaikan tanggal terbalik legacy).
     *
     * @return array{start_year: int, end_year: int, start_date: string, end_date: string}|null
     */
    public function multiYearRange(KegiatanManmit $manmit): ?array
    {
        $start = $this->parseWibDate($manmit->tgl_mulai_pelaksanaan);
        $end = $this->parseWibDate($manmit->tgl_akhir_pelaksanaan);
        if ($start === null || $end === null) {
            return null;
        }

        if ($end->lt($start) || $start->year === $end->year) {
            return null;
        }

        return [
            'start_year' => $start->year,
            'end_year' => $end->year,
            'start_date' => $start->toDateString(),
            'end_date' => $end->toDateString(),
        ];
    }

    /**
     * Deteksi apakah rentang pelaksanaan kegiatan melintasi lebih dari 1 Tahun Anggaran (WIB).
     */
    public function isMultiYear(KegiatanManmit $manmit): bool
    {
        return $this->multiYearRange($manmit) !== null;
    }

    /**
     * Tentukan TA POK default secara deterministik:
     * 1. TA yang sudah tersimpan pada KAK (tidak boleh berpindah TA diam-diam).
     * 2. Tahun tanggal pengesahan KAK (bila snapshot TA tersebut tersedia).
     * 3. Tahun dari rentang/nama kegiatan.
     *
     * @param  array<string, mixed>|null  $savedSnapshot
     */
    public function defaultPokYear(KegiatanManmit $manmit, ?string $tanggalPengesahan = null, ?array $savedSnapshot = null): ?int
    {
        if (isset($savedSnapshot['tahun']) && (int) $savedSnapshot['tahun'] > 2000) {
            return (int) $savedSnapshot['tahun'];
        }

        if ($tanggalPengesahan !== null && trim($tanggalPengesahan) !== '') {
            $ts = strtotime($tanggalPengesahan);
            if ($ts !== false) {
                $pengesahanYear = (int) date('Y', $ts);
                if (BackofficePokSnapshot::query()->where('is_latest', true)->where('tahun', $pengesahanYear)->exists()) {
                    return $pengesahanYear;
                }
            }
        }

        return $this->yearFromManmit($manmit);
    }

    /**
     * Sarankan item_key POK aktif yang relevan dengan nama, frekuensi, ketersediaan sisa/blokir,
     * serta Tahun Anggaran (TA) snapshot yang dipilih / tanggal pengesahan KAK.
     *
     * @return list<string>
     */
    public function suggestItemKeys(
        KegiatanManmit $manmit,
        ?BackofficePokSnapshot $snapshot = null,
        int $limit = 10,
        ?string $tanggalPengesahan = null
    ): array {
        $snap = $snapshot ?? $this->latestSnapshot($this->defaultPokYear($manmit, $tanggalPengesahan));
        if ($snap === null) {
            return [];
        }

        $keywords = $this->extractKeywords($manmit);
        if ($keywords === []) {
            return [];
        }

        $candidates = BackofficePokItem::query()
            ->where('snapshot_id', $snap->id)
            ->where('pagu', '>', 0)
            ->where(function ($q) use ($keywords): void {
                foreach ($keywords as $kw) {
                    $like = '%'.$kw.'%';
                    $q->orWhere('uraian', 'like', $like)
                        ->orWhere('uraian_ro', 'like', $like)
                        ->orWhere('uraian_komponen', 'like', $like)
                        ->orWhere('uraian_subkomponen', 'like', $like);
                }
            })
            ->orderBy('kode_pok')
            ->limit(60)
            ->get();

        if ($candidates->isEmpty()) {
            return [];
        }

        $frek = strtoupper(trim((string) $manmit->frekuensi_kegiatan));
        $namaUpper = strtoupper(trim((string) $manmit->nama));
        $wantsListing = str_contains($namaUpper, 'LISTING') || str_contains($namaUpper, 'PEMUTAKHIRAN');
        $primaryKw = $keywords[0] ?? '';

        $scored = $candidates->map(function (BackofficePokItem $item) use ($frek, $wantsListing, $primaryKw): array {
            $uraianUpper = strtoupper(trim((string) $item->uraian));
            $score = 0;

            if ($primaryKw !== '' && str_contains($uraianUpper, $primaryKw)) {
                $score += 10;
            }

            $isTahunan = str_contains($uraianUpper, 'TAHUNAN');
            $isTriwulan = preg_match('/\b(TRIWULAN|TRIWULANAN|TW\s*[1-4]|TW\s*(?:IV|III|II|I))\b/', $uraianUpper) === 1;
            $isBulanan = str_contains($uraianUpper, 'BULANAN');
            $isSubround = preg_match('/\b(SUBROUND|SR\s*[1-3])\b/', $uraianUpper) === 1;

            if ($frek === 'TAHUNAN') {
                if ($isTahunan) {
                    $score += 20;
                }
                if ($isTriwulan || $isBulanan || $isSubround) {
                    $score -= 18;
                }
            } elseif ($frek === 'TRIWULANAN') {
                if ($isTriwulan) {
                    $score += 20;
                }
                if ($isTahunan) {
                    $score -= 15;
                }
            } elseif ($frek === 'BULANAN') {
                if ($isBulanan) {
                    $score += 20;
                }
                if ($isTahunan || $isTriwulan) {
                    $score -= 15;
                }
            } elseif ($frek === 'SUBROUND') {
                if ($isSubround) {
                    $score += 20;
                }
                if ($isTahunan) {
                    $score -= 15;
                }
            }

            if (str_contains($uraianUpper, 'LISTING') && ! $wantsListing) {
                $score -= 6;
            }

            $pagu = (float) $item->pagu;
            $blocked = (float) $item->self_blocking;
            $sisa = (float) $item->sisa;

            if ($blocked >= $pagu && $pagu > 0) {
                return ['item' => $item, 'score' => -100];
            }

            if ($sisa > 0) {
                $score += 8;
            }

            return ['item' => $item, 'score' => $score];
        });

        $positive = $scored->filter(static fn (array $row): bool => $row['score'] > 0);
        $pool = $positive->isNotEmpty() ? $positive : $scored->filter(static fn (array $row): bool => $row['score'] >= 0);

        return $pool
            ->sortByDesc(static fn (array $row): array => [$row['score'], (float) $row['item']->sisa, -strcmp((string) $row['item']->kode_pok, '')])
            ->take($limit)
            ->map(static fn (array $row): string => (string) $row['item']->item_key)
            ->values()
            ->all();
    }

    /**
     * Opsi Select Filament berformat ringkas & informatif (key = item_key).
     *
     * @return array<string, string>
     */
    public function itemOptions(?BackofficePokSnapshot $snapshot = null, bool $includeZeroPagu = false): array
    {
        if ($snapshot === null) {
            return [];
        }

        $query = BackofficePokItem::query()
            ->where('snapshot_id', $snapshot->id)
            ->orderBy('kode_pok');

        if (! $includeZeroPagu) {
            $query->where('pagu', '>', 0);
        }

        return $query->get([
            'item_key',
            'kode_akun',
            'kode_ro',
            'kode_komponen',
            'uraian',
            'volume_label',
            'pagu',
            'self_blocking',
            'sisa',
        ])->mapWithKeys(static function (BackofficePokItem $item): array {
            $uraian = mb_strimwidth(trim((string) $item->uraian), 0, 72, '...');
            $vol = trim((string) ($item->volume_label ?? ''));
            $pagu = number_format((float) $item->pagu, 0, ',', '.');
            $sisa = number_format((float) $item->sisa, 0, ',', '.');
            $volText = $vol !== '' ? " · {$vol}" : '';
            $blocked = (float) $item->self_blocking;
            $blockText = $blocked > 0 ? ' [BLOKIR Rp '.number_format($blocked, 0, ',', '.').']' : '';

            return [
                $item->item_key => "[{$item->kode_akun} · RO {$item->kode_ro}.{$item->kode_komponen}] {$uraian}{$volText}{$blockText} · Pagu Rp {$pagu} (Sisa Rp {$sisa})",
            ];
        })->all();
    }

    /**
     * Resolusi deterministik item POK terpilih menjadi payload terstruktur siap simpan & cetak.
     *
     * @param  list<string>  $itemKeys
     * @return array{
     *     pok_snapshot: array<string, mixed>|null,
     *     pok_item_keys: list<string>,
     *     pok_hierarchy: list<array{kode: string, label: string}>,
     *     pok_items: list<array<string, mixed>>,
     *     total_pagu: float,
     *     total_realisasi: float,
     *     total_sisa: float
     * }
     */
    public function resolveSelectedItems(array $itemKeys, ?BackofficePokSnapshot $snapshot = null): array
    {
        $cleanKeys = array_values(array_unique(array_filter(array_map(
            static fn ($k): string => trim((string) $k),
            $itemKeys
        ), static fn (string $k): bool => $k !== '')));

        $snap = $snapshot ?? $this->latestSnapshot();
        if ($snap === null || $cleanKeys === []) {
            return [
                'pok_snapshot' => $snap !== null ? $this->serializeSnapshotMeta($snap) : null,
                'pok_item_keys' => $cleanKeys,
                'pok_hierarchy' => [],
                'pok_items' => [],
                'total_pagu' => 0.0,
                'total_realisasi' => 0.0,
                'total_sisa' => 0.0,
            ];
        }

        /** @var Collection<int, BackofficePokItem> $rows */
        $rows = BackofficePokItem::query()
            ->where('snapshot_id', $snap->id)
            ->whereIn('item_key', $cleanKeys)
            ->orderBy('kode_pok')
            ->get();

        $totalPagu = 0.0;
        $totalRealisasi = 0.0;
        $totalSisa = 0.0;
        $hierarchyMap = [];
        $items = [];

        foreach ($rows as $row) {
            $pagu = (float) $row->pagu;
            $realisasi = (float) $row->realisasi;
            $sisa = (float) $row->sisa;

            $totalPagu += $pagu;
            $totalRealisasi += $realisasi;
            $totalSisa += $sisa;

            $hierKey = trim(implode('.', array_filter([
                $row->kode_program,
                $row->kode_kegiatan,
                $row->kode_kro,
                $row->kode_ro,
                $row->kode_komponen,
                $row->kode_subkomponen,
            ])));
            if ($hierKey !== '' && ! isset($hierarchyMap[$hierKey])) {
                $hierarchyMap[$hierKey] = [
                    'kode' => $hierKey,
                    'label' => trim(implode(' — ', array_filter([
                        $row->uraian_ro,
                        $row->uraian_komponen,
                    ]))),
                ];
            }

            $items[] = [
                'item_key' => $row->item_key,
                'kode_pok' => $row->kode_pok,
                'kode_program' => $row->kode_program,
                'uraian_program' => $row->uraian_program,
                'kode_kegiatan' => $row->kode_kegiatan,
                'uraian_kegiatan' => $row->uraian_kegiatan,
                'kode_kro' => $row->kode_kro,
                'uraian_kro' => $row->uraian_kro,
                'kode_ro' => $row->kode_ro,
                'uraian_ro' => $row->uraian_ro,
                'kode_komponen' => $row->kode_komponen,
                'uraian_komponen' => $row->uraian_komponen,
                'kode_subkomponen' => $row->kode_subkomponen,
                'uraian_subkomponen' => $row->uraian_subkomponen,
                'kode_akun' => $row->kode_akun,
                'uraian_akun' => $row->uraian_akun,
                'uraian' => $row->uraian,
                'volume' => $row->volume !== null ? (float) $row->volume : null,
                'satuan' => $row->satuan,
                'volume_label' => $row->volume_label,
                'harga_satuan' => (float) $row->harga_satuan,
                'pagu_awal' => $row->pagu_awal !== null ? (float) $row->pagu_awal : null,
                'pagu' => $pagu,
                'self_blocking' => (float) $row->self_blocking,
                'realisasi' => $realisasi,
                'sisa' => $sisa,
            ];
        }

        return [
            'pok_snapshot' => $this->serializeSnapshotMeta($snap),
            'pok_item_keys' => array_values(array_column($items, 'item_key')),
            'pok_hierarchy' => array_values($hierarchyMap),
            'pok_items' => $items,
            'total_pagu' => $totalPagu,
            'total_realisasi' => $totalRealisasi,
            'total_sisa' => $totalSisa,
        ];
    }

    /**
     * Metadata halaman sampul KAK resmi BPS (Program, Kegiatan, Output, Komponen, Lokasi).
     *
     * @param  list<array<string, mixed>>  $pokItems
     * @param  array<string, mixed>|null  $pokSnapshot
     * @return array{program: string, kegiatan: string, output: string, komponen: string, lokasi: string, tahun: int}
     */
    public function buildKakCoverMeta(array $pokItems, ?array $pokSnapshot = null, ?int $fallbackYear = null): array
    {
        $tahun = (int) ($pokSnapshot['tahun'] ?? $fallbackYear ?? now()->year);
        $kabkot = strtoupper((string) config('satker.kabkot', 'KABUPATEN MEMPAWAH'));

        if ($pokItems === []) {
            return [
                'program' => (string) config('satker.program_default', '054.01.GG. PROGRAM PENYEDIAAN DAN PELAYANAN INFORMASI STATISTIK'),
                'kegiatan' => '-',
                'output' => '-',
                'komponen' => '-',
                'lokasi' => $kabkot,
                'tahun' => $tahun,
            ];
        }

        $programs = [];
        $kegiatans = [];
        $outputs = [];
        $komponens = [];

        foreach ($pokItems as $item) {
            $progCode = trim((string) ($item['kode_program'] ?? ''));
            $progName = trim((string) ($item['uraian_program'] ?? ''));
            if ($progCode !== '' || $progName !== '') {
                $prefix = strtoupper($progCode) === 'GG' ? '054.01.GG.' : ($progCode !== '' ? "{$progCode}." : '');
                $programs[$prefix.$progName] = trim($prefix.' '.($progName !== '' ? $progName : 'PROGRAM PENYEDIAAN DAN PELAYANAN INFORMASI STATISTIK'));
            }

            $kegCode = trim((string) ($item['kode_kegiatan'] ?? ''));
            $kegName = trim((string) ($item['uraian_kegiatan'] ?? ''));
            if ($kegCode !== '' || $kegName !== '') {
                $kegiatans[$kegCode.'|'.$kegName] = trim("{$kegCode} {$kegName}");
            }

            $kroCode = trim((string) ($item['kode_kro'] ?? ''));
            $roCode = trim((string) ($item['kode_ro'] ?? ''));
            $roName = trim((string) ($item['uraian_ro'] ?? ''));
            $outKey = trim(implode('.', array_filter([$kroCode, $roCode])));
            if ($outKey !== '' || $roName !== '') {
                $outputs[$outKey.'|'.$roName] = trim("{$outKey} {$roName}");
            }

            $kompCode = trim((string) ($item['kode_komponen'] ?? ''));
            $subCode = trim((string) ($item['kode_subkomponen'] ?? ''));
            $kompName = trim((string) ($item['uraian_komponen'] ?? ''));
            $kompLabelCode = trim(implode(' ', array_filter([$kompCode, $subCode])));
            if ($kompLabelCode !== '' || $kompName !== '') {
                $komponens[$kompLabelCode.'|'.$kompName] = trim("{$kompLabelCode} {$kompName}");
            }
        }

        return [
            'program' => $programs !== [] ? implode('; ', array_values($programs)) : (string) config('satker.program_default', '054.01.GG. PROGRAM PENYEDIAAN DAN PELAYANAN INFORMASI STATISTIK'),
            'kegiatan' => $kegiatans !== [] ? implode('; ', array_values($kegiatans)) : '-',
            'output' => $outputs !== [] ? implode('; ', array_values($outputs)) : '-',
            'komponen' => $komponens !== [] ? implode('; ', array_values($komponens)) : '-',
            'lokasi' => $kabkot,
            'tahun' => $tahun,
        ];
    }

    /**
     * Kelompokkan rincian POK per Komponen -> Akun agar sama persis dengan tabel Sumber Pembiayaan KAK BPS.
     *
     * @param  list<array<string, mixed>>  $pokItems
     * @return list<array{
     *     komponen_header: string,
     *     akun_groups: list<array{
     *         akun_kode: string,
     *         akun_header: string,
     *         has_revision: bool,
     *         items: list<array<string, mixed>>,
     *         subtotal_pagu_awal: float,
     *         subtotal_pagu: float,
     *         subtotal_sisa: float
     *     }>
     * }>
     */
    public function groupItemsByKomponenAkun(array $pokItems): array
    {
        $tree = [];
        foreach ($pokItems as $item) {
            $kompCode = trim((string) ($item['kode_komponen'] ?? ''));
            $kompName = trim((string) ($item['uraian_komponen'] ?? ''));
            $kompHeader = trim(implode('. ', array_filter([$kompCode, $kompName])));
            if ($kompHeader === '') {
                $kompHeader = 'Rincian Komponen Anggaran';
            }

            $akunCode = trim((string) ($item['kode_akun'] ?? '-'));
            $akunName = trim((string) ($item['uraian_akun'] ?? ''));
            $akunHeader = trim(implode(' ', array_filter([$akunCode !== '' ? "{$akunCode}." : '', $akunName])));

            if (! isset($tree[$kompHeader])) {
                $tree[$kompHeader] = [];
            }
            if (! isset($tree[$kompHeader][$akunCode])) {
                $tree[$kompHeader][$akunCode] = [
                    'akun_kode' => $akunCode,
                    'akun_header' => $akunHeader !== '' ? $akunHeader : $akunCode,
                    'has_revision' => false,
                    'items' => [],
                    'subtotal_pagu_awal' => 0.0,
                    'subtotal_pagu' => 0.0,
                    'subtotal_sisa' => 0.0,
                ];
            }

            $paguAwal = isset($item['pagu_awal']) ? (float) $item['pagu_awal'] : null;
            $pagu = (float) ($item['pagu'] ?? 0);
            $sisa = (float) ($item['sisa'] ?? 0);

            if ($paguAwal !== null && $paguAwal > 0 && abs($paguAwal - $pagu) >= 0.01) {
                $tree[$kompHeader][$akunCode]['has_revision'] = true;
            }

            // Parse volume & satuan jika field numerik kosong pada snapshot lama
            $vol = $item['volume'] ?? null;
            $satuan = trim((string) ($item['satuan'] ?? ''));
            if (($vol === null || $satuan === '') && ! empty($item['volume_label'])) {
                [$parsedVol, $parsedSat] = BackofficePokItem::parseVolumeLabel((string) $item['volume_label']);
                $vol = $vol ?? $parsedVol;
                $satuan = $satuan !== '' ? $satuan : (string) ($parsedSat ?? '');
            }

            $item['volume_display'] = $vol !== null
                ? rtrim(rtrim(number_format((float) $vol, 2, ',', '.'), '0'), ',')
                : '-';
            $item['satuan_display'] = $satuan !== '' ? $satuan : '-';

            $tree[$kompHeader][$akunCode]['items'][] = $item;
            $tree[$kompHeader][$akunCode]['subtotal_pagu_awal'] += $paguAwal ?? $pagu;
            $tree[$kompHeader][$akunCode]['subtotal_pagu'] += $pagu;
            $tree[$kompHeader][$akunCode]['subtotal_sisa'] += $sisa;
        }

        $result = [];
        foreach ($tree as $kompHeader => $akunMap) {
            $result[] = [
                'komponen_header' => $kompHeader,
                'akun_groups' => array_values($akunMap),
            ];
        }

        return $result;
    }

    /**
     * Pilih baris POK yang paling sesuai dengan daftar kode akun target (mis. 524113 untuk Translok, 521213 untuk Honor).
     *
     * @param  list<array<string, mixed>>  $pokItems
     * @param  list<string>  $preferredAkuns
     * @return array<string, mixed>|null
     */
    public function findBestItemForAkun(array $pokItems, array $preferredAkuns): ?array
    {
        foreach ($preferredAkuns as $akun) {
            $needle = trim($akun);
            foreach ($pokItems as $item) {
                if (trim((string) ($item['kode_akun'] ?? '')) === $needle) {
                    return $item;
                }
            }
        }

        return is_array($pokItems[0] ?? null) ? $pokItems[0] : null;
    }

    /**
     * Peta satuan output statistik pada akun 521213 ke label resmi Indonesia untuk bagian D. Target/Keluaran.
     *
     * @var array<string, string>
     */
    private const OUTPUT_UNIT_LABELS = [
        'DOK' => 'Dokumen',
        'DOKUMEN' => 'Dokumen',
        'BS' => 'Blok Sensus',
        'SLS' => 'SLS',
        'SEG' => 'Segmen',
        'SEGMEN' => 'Segmen',
        'RT' => 'Rumah Tangga',
        'RUTA' => 'Rumah Tangga',
        'USAHA' => 'Usaha',
        'PERUSAHAAN' => 'Perusahaan',
        'SAMPEL' => 'Sampel',
        'RESPONDEN' => 'Responden',
        'LAP' => 'Laporan',
        'LAPORAN' => 'Laporan',
        'PUB' => 'Publikasi',
        'PUBLIKASI' => 'Publikasi',
        'OB' => 'Orang Bulan',
        'KEGIATAN' => 'Kegiatan',
        'DATA' => 'Paket Data',
    ];

    /**
     * Turunkan D. Target / Keluaran secara deterministik dari baris POK yang benar-benar
     * merepresentasikan OUTPUT kegiatan (akun 521213 non-pelatihan bersatuan statistik),
     * bukan input biaya pendukung seperti OK transport, OJP pengajar, LMBR cetak, atau SET perlengkapan.
     *
     * @param  list<array<string, mixed>>  $pokItems
     */
    public function deriveTargetKeluaran(KegiatanManmit $manmit, array $pokItems): ?string
    {
        if ($pokItems === []) {
            return null;
        }

        $cleanNama = trim((string) preg_replace('/^\([^)]+\)\s*/', '', trim((string) $manmit->nama)));
        if ($cleanNama === '') {
            $cleanNama = trim((string) $manmit->nama);
        }

        $outputs = [];
        $hasPelatihan = false;
        $hasEvaluasi = false;

        foreach ($pokItems as $item) {
            $kodeAkun = trim((string) ($item['kode_akun'] ?? ''));
            $uraianUpper = strtoupper(trim((string) ($item['uraian'] ?? '')));

            if (preg_match('/\b(PENGAJAR|PELATIHAN|BRIEFING|BIMTEK|BINTEK|INNAS|INDA|INSTRUKTUR)\b/', $uraianUpper) === 1) {
                $hasPelatihan = true;

                continue;
            }

            if (str_contains($uraianUpper, 'EVALUASI') && in_array($kodeAkun, ['521211', '524113', '524114', '524119'], true)) {
                $hasEvaluasi = true;

                continue;
            }

            if ($kodeAkun !== '521213') {
                continue;
            }
            if (preg_match('/\b(PANITIA|NARASUMBER|MODERATOR)\b/', $uraianUpper) === 1) {
                continue;
            }

            $vol = $item['volume'] ?? null;
            $satuanRaw = strtoupper(trim((string) ($item['satuan'] ?? '')));
            if (($vol === null || $satuanRaw === '') && ! empty($item['volume_label'])) {
                [$parsedVol, $parsedSat] = BackofficePokItem::parseVolumeLabel((string) $item['volume_label']);
                $vol = $vol ?? $parsedVol;
                $satuanRaw = $satuanRaw !== '' ? $satuanRaw : strtoupper(trim((string) ($parsedSat ?? '')));
            }

            if ($vol === null || (float) $vol <= 0 || ! isset(self::OUTPUT_UNIT_LABELS[$satuanRaw])) {
                continue;
            }

            $volText = rtrim(rtrim(number_format((float) $vol, 2, ',', '.'), '0'), ',');
            $unitText = self::OUTPUT_UNIT_LABELS[$satuanRaw];
            $stageTag = match (true) {
                str_contains($uraianUpper, 'LISTING') || str_contains($uraianUpper, 'PEMUTAKHIRAN') => 'Listing',
                str_contains($uraianUpper, 'PENGOLAHAN') || str_contains($uraianUpper, 'ENTRI') => 'Pengolahan',
                str_contains($uraianUpper, 'PENDATAAN') || str_contains($uraianUpper, 'PENCACAHAN') => 'Pendataan',
                default => '',
            };

            $outputs[] = [
                'vol' => (float) $vol,
                'label' => trim("{$volText} {$unitText}".($stageTag !== '' ? " {$stageTag}" : '')),
                'stage' => $stageTag,
                'base_label' => "{$volText} {$unitText}",
            ];
        }

        $stageOutputs = [];
        foreach ($outputs as $out) {
            $stageOutputs[$out['label']] = $out['label'];
        }
        if ($hasPelatihan) {
            $stageOutputs['pelatihan'] = '1 Kegiatan Pelatihan Petugas';
        }
        if ($hasEvaluasi) {
            $stageOutputs['evaluasi'] = '1 Laporan Rapat Evaluasi';
        }

        if ($stageOutputs !== []) {
            $values = array_values($stageOutputs);
            // Satu output statistik murni tanpa tahapan pelatihan/evaluasi: format paling ringkas.
            if (count($values) === 1 && count($outputs) === 1 && ! $hasPelatihan && ! $hasEvaluasi) {
                return "{$outputs[0]['base_label']} {$cleanNama}";
            }

            return implode(', ', $values)." ({$cleanNama})";
        }

        // Bila tidak ada 521213 output (mis. hanya translok/pelatihan/konsumsi), pakai uraian RO — JANGAN pakai OK/LMBR/SET!
        foreach ($pokItems as $item) {
            $roName = trim((string) ($item['uraian_ro'] ?? ''));
            if ($roName !== '') {
                return '1 '.mb_convert_case(mb_strtolower($roName), MB_CASE_TITLE, 'UTF-8');
            }
        }

        return null;
    }

    /**
     * Susun konteks ringkas & terverifikasi untuk prompt AI penyusun narasi KAK.
     * Sengaja TIDAK mendump nominal pagu rupiah agar AI tidak mengulang tabel G di bagian E/F,
     * namun menyertakan uraian ringkas seluruh rincian POK terpilih + target keluaran deterministik.
     *
     * @param  array<string, mixed>  $pokSummary
     */
    public function buildPromptContext(
        KegiatanManmit $manmit,
        string $dasarHukum,
        array $pokSummary,
        string $konteksTambahan = '',
        string $lokasiKegiatan = '',
    ): string {
        $satker = (string) config('satker.nama', 'BPS Kabupaten Mempawah');
        $lokasi = trim($lokasiKegiatan) !== '' ? trim($lokasiKegiatan) : (string) config('satker.kabkot', 'Kabupaten Mempawah');
        $lines = [
            "Satker: {$satker}",
            "Rangkaian Kegiatan: {$manmit->nama}",
            'Jenis/Frekuensi: '.($manmit->jenis_kegiatan ?? 'SURVEI').' / '.($manmit->frekuensi_kegiatan ?? '-'),
            'Periode: '.TanggalIndonesiaHelper::range($manmit->tgl_mulai_pelaksanaan, $manmit->tgl_akhir_pelaksanaan),
            "Lokasi: {$lokasi}",
        ];

        if (trim($dasarHukum) !== '') {
            $lines[] = 'Dasar Hukum / Surat Pusat: '.trim($dasarHukum);
        }

        $hierarchy = $pokSummary['pok_hierarchy'] ?? [];
        if (is_array($hierarchy) && $hierarchy !== []) {
            $labels = array_values(array_unique(array_filter(array_map(
                static fn (array $h): string => trim((string) ($h['label'] ?? $h['kode'] ?? '')),
                $hierarchy
            ))));
            if ($labels !== []) {
                $lines[] = 'Output/Komponen POK (RO): '.implode('; ', $labels);
            }
        }

        $items = $pokSummary['pok_items'] ?? [];
        if (is_array($items) && $items !== []) {
            $targetKeluaran = $this->deriveTargetKeluaran($manmit, $items);
            if ($targetKeluaran !== null) {
                $lines[] = "Target / Keluaran Utama (DETERMINISTIK untuk kunci \"keluaran\", JANGAN ganti dengan volume transport/konsumsi/cetak): {$targetKeluaran}";
            }

            $scopeItems = array_map(static function (array $item): string {
                $uraian = mb_strimwidth(trim((string) ($item['uraian'] ?? '-')), 0, 58, '...');
                $vol = trim((string) ($item['volume_label'] ?? ''));
                $akun = trim((string) ($item['kode_akun'] ?? ''));

                return trim("[{$akun}] {$uraian}".($vol !== '' ? " ({$vol})" : ''));
            }, array_slice($items, 0, 30));

            $suffix = count($items) > 30 ? '; dll.' : '';
            $lines[] = "Rincian Cakupan Kegiatan dari POK Terpilih (referensi substansi B/C/E/F; JANGAN salin ulang daftar ini atau nominal rupiah):\n- ".implode("\n- ", $scopeItems).$suffix;
        }

        if (trim($konteksTambahan) !== '') {
            $lines[] = "Konteks Tambahan dari Ketua Kegiatan (prioritaskan fakta ini tanpa mengarang):\n".trim($konteksTambahan);
        }

        return implode("\n", $lines);
    }

    /**
     * Deteksi apakah rincian POK pada KAK tersimpan sudah berbeda dari snapshot POK Backoffice terbaru.
     * Digunakan untuk mengingatkan Ketua Kegiatan agar menyinkronkan Backoffice & merevisi KAK.
     *
     * @return array{
     *     has_drift: bool,
     *     snapshot_available: bool,
     *     sync_is_stale: bool,
     *     saved_snapshot_id: int|null,
     *     saved_as_of: string|null,
     *     latest_snapshot_id: int|null,
     *     latest_as_of: string|null,
     *     latest_synced_at: string|null,
     *     changed_count: int,
     *     changes: list<array{kode_akun: string, uraian: string, fields: list<string>}>
     * }
     */
    public function detectRevisionDrift(KegiatanManmit $manmit): array
    {
        $kak = is_array($manmit->kak_induk_json) ? $manmit->kak_induk_json : [];
        $savedItems = is_array($kak['pok_items'] ?? null) ? $kak['pok_items'] : [];
        $savedSnap = is_array($kak['pok_snapshot'] ?? null) ? $kak['pok_snapshot'] : [];
        // Bandingkan terhadap TA snapshot yang tersimpan pada KAK (bukan menebak ulang dari tgl_mulai)
        $targetYear = $this->defaultPokYear($manmit, $kak['tanggal_pengesahan'] ?? null, $savedSnap);
        $latestSnap = $this->latestSnapshot($targetYear);

        $syncIsStale = $latestSnap === null
            || $latestSnap->synced_at === null
            || $latestSnap->synced_at->lt(now()->subDays(7));

        if ($savedItems === [] || $latestSnap === null) {
            return [
                'has_drift' => false,
                'snapshot_available' => $latestSnap !== null,
                'sync_is_stale' => $syncIsStale,
                'saved_snapshot_id' => isset($savedSnap['id']) ? (int) $savedSnap['id'] : null,
                'saved_as_of' => TanggalIndonesiaHelper::format($savedSnap['as_of_date'] ?? null, '') ?: null,
                'latest_snapshot_id' => $latestSnap?->id,
                'latest_as_of' => $latestSnap ? (TanggalIndonesiaHelper::format($latestSnap->as_of_date, '') ?: null) : null,
                'latest_synced_at' => $latestSnap?->synced_at?->toDateTimeString(),
                'changed_count' => 0,
                'changes' => [],
            ];
        }

        $keys = array_values(array_unique(array_filter(array_map(
            static fn ($i): string => trim((string) ($i['item_key'] ?? '')),
            $savedItems
        ), static fn (string $k): bool => $k !== '')));

        $latestMap = BackofficePokItem::query()
            ->where('snapshot_id', $latestSnap->id)
            ->whereIn('item_key', $keys)
            ->get()
            ->keyBy('item_key');

        $allLatestByPrefix = null;
        $savedKeySet = array_flip($keys);

        $changes = [];
        foreach ($savedItems as $old) {
            $key = trim((string) ($old['item_key'] ?? ''));
            if ($key === '') {
                continue;
            }
            $kodeAkun = (string) ($old['kode_akun'] ?? '-');
            $uraian = mb_strimwidth((string) ($old['uraian'] ?? '-'), 0, 70, '...');
            $new = $latestMap->get($key);

            if ($new === null) {
                if ($allLatestByPrefix === null) {
                    $allLatestByPrefix = BackofficePokItem::query()
                        ->where('snapshot_id', $latestSnap->id)
                        ->get(['item_key', 'kode_ro', 'kode_komponen', 'kode_subkomponen', 'kode_akun', 'uraian', 'pagu'])
                        ->groupBy(static fn (BackofficePokItem $it): string => implode('.', [
                            trim((string) $it->kode_ro),
                            trim((string) $it->kode_komponen),
                            trim((string) $it->kode_subkomponen),
                            trim((string) $it->kode_akun),
                        ]));
                }

                $prefix = implode('.', [
                    trim((string) ($old['kode_ro'] ?? '')),
                    trim((string) ($old['kode_komponen'] ?? '')),
                    trim((string) ($old['kode_subkomponen'] ?? '')),
                    trim((string) ($old['kode_akun'] ?? '')),
                ]);

                $replacements = ($allLatestByPrefix->get($prefix) ?? collect())
                    ->filter(static fn (BackofficePokItem $it): bool => ! isset($savedKeySet[$it->item_key]) && (float) $it->pagu > 0)
                    ->values();

                if ($replacements->isNotEmpty()) {
                    $sample = mb_strimwidth(trim((string) $replacements->first()->uraian), 0, 48, '...');
                    $cnt = $replacements->count();
                    $changes[] = [
                        'kode_akun' => $kodeAkun,
                        'uraian' => $uraian,
                        'fields' => ["baris hilang — terdeteksi {$cnt} rincian pengganti/pecahan/gabungan pada akun yang sama (mis. \"{$sample}\")"],
                    ];
                } else {
                    $changes[] = ['kode_akun' => $kodeAkun, 'uraian' => $uraian, 'fields' => ['baris dihapus di POK terbaru']];
                }

                continue;
            }

            $fields = [];
            $oldPagu = (float) ($old['pagu'] ?? 0);
            $newPagu = (float) $new->pagu;
            if (abs($oldPagu - $newPagu) >= 0.01) {
                $fields[] = $newPagu <= 0.0 && $oldPagu > 0.0
                    ? 'pagu menjadi Rp 0 (dibatalkan/digeser)'
                    : 'pagu (Rp '.number_format($oldPagu, 0, ',', '.').' → Rp '.number_format($newPagu, 0, ',', '.').')';
            }

            if (array_key_exists('self_blocking', $old)) {
                $oldBlock = (float) ($old['self_blocking'] ?? 0);
                $newBlock = (float) $new->self_blocking;
                if (abs($oldBlock - $newBlock) >= 0.01) {
                    $fields[] = $newBlock > $oldBlock
                        ? 'blokir/self-blocking bertambah (Rp '.number_format($oldBlock, 0, ',', '.').' → Rp '.number_format($newBlock, 0, ',', '.').')'
                        : 'blokir/self-blocking dibuka/berkurang (Rp '.number_format($oldBlock, 0, ',', '.').' → Rp '.number_format($newBlock, 0, ',', '.').')';
                }
            } elseif ((float) $new->self_blocking > 0.01) {
                $fields[] = 'terdapat blokir/self-blocking Rp '.number_format((float) $new->self_blocking, 0, ',', '.');
            }

            if (abs((float) ($old['harga_satuan'] ?? 0) - (float) $new->harga_satuan) >= 0.01) {
                $fields[] = 'harga satuan (Rp '.number_format((float) ($old['harga_satuan'] ?? 0), 0, ',', '.').' → Rp '.number_format((float) $new->harga_satuan, 0, ',', '.').')';
            }
            if (trim((string) ($old['volume_label'] ?? '')) !== '' && trim((string) $new->volume_label) !== ''
                && strtoupper(trim((string) ($old['volume_label'] ?? ''))) !== strtoupper(trim((string) $new->volume_label))) {
                $fields[] = 'volume ('.trim((string) ($old['volume_label'] ?? '')).' → '.trim((string) $new->volume_label).')';
            }
            if (trim((string) ($old['uraian'] ?? '')) !== trim((string) $new->uraian)) {
                $fields[] = 'uraian';
            }

            if ($fields !== []) {
                $changes[] = ['kode_akun' => $kodeAkun, 'uraian' => $uraian, 'fields' => $fields];
            }
        }

        return [
            'has_drift' => $changes !== [],
            'snapshot_available' => true,
            'sync_is_stale' => $syncIsStale,
            'saved_snapshot_id' => isset($savedSnap['id']) ? (int) $savedSnap['id'] : null,
            'saved_as_of' => TanggalIndonesiaHelper::format($savedSnap['as_of_date'] ?? null, '') ?: null,
            'latest_snapshot_id' => $latestSnap->id,
            'latest_as_of' => TanggalIndonesiaHelper::format($latestSnap->as_of_date, '') ?: null,
            'latest_synced_at' => $latestSnap->synced_at?->toDateTimeString(),
            'changed_count' => count($changes),
            'changes' => $changes,
        ];
    }

    public function yearFromManmit(KegiatanManmit $manmit): ?int
    {
        $start = $this->parseWibDate($manmit->tgl_mulai_pelaksanaan);
        if ($start !== null) {
            return $start->year;
        }

        if (preg_match('/20(\d{2})/', (string) $manmit->nama, $m)) {
            return (int) ('20'.$m[1]);
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeSnapshotMeta(BackofficePokSnapshot $snap): array
    {
        return [
            'id' => $snap->id,
            'tahun' => $snap->tahun,
            'satker_kode' => $snap->satker_kode,
            'satker_nama' => $snap->satker_nama,
            'as_of_date' => $snap->as_of_date?->toDateString(),
            'synced_at' => $snap->synced_at?->toIso8601String(),
        ];
    }
}
