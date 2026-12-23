<?php

namespace App\Services\Keuangan;

use App\Models\BackofficePokItem;
use App\Models\BackofficePokSnapshot;
use App\Models\KegiatanManmit;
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
     * Sarankan item_key POK aktif (pagu > 0) yang cocok dengan nama/kode rangkaian.
     *
     * @return list<string>
     */
    public function suggestItemKeys(KegiatanManmit $manmit, ?BackofficePokSnapshot $snapshot = null, int $limit = 10): array
    {
        $snap = $snapshot ?? $this->latestSnapshot($this->yearFromManmit($manmit));
        if ($snap === null) {
            return [];
        }

        $keywords = $this->extractKeywords($manmit);
        if ($keywords === []) {
            return [];
        }

        $items = BackofficePokItem::query()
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
            ->limit($limit)
            ->pluck('item_key')
            ->all();

        return array_values(array_map('strval', $items));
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
            'sisa',
        ])->mapWithKeys(static function (BackofficePokItem $item): array {
            $uraian = mb_strimwidth(trim((string) $item->uraian), 0, 72, '...');
            $vol = trim((string) ($item->volume_label ?? ''));
            $pagu = number_format((float) $item->pagu, 0, ',', '.');
            $sisa = number_format((float) $item->sisa, 0, ',', '.');
            $volText = $vol !== '' ? " · {$vol}" : '';

            return [
                $item->item_key => "[{$item->kode_akun} · RO {$item->kode_ro}.{$item->kode_komponen}] {$uraian}{$volText} · Pagu Rp {$pagu} (Sisa Rp {$sisa})",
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
                'kode_akun' => $row->kode_akun,
                'uraian_akun' => $row->uraian_akun,
                'uraian' => $row->uraian,
                'volume_label' => $row->volume_label,
                'harga_satuan' => (float) $row->harga_satuan,
                'pagu' => $pagu,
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
     * Susun konteks ringkas & terverifikasi untuk prompt AI penyusun narasi KAK.
     *
     * @param  array<string, mixed>  $pokSummary
     */
    public function buildPromptContext(KegiatanManmit $manmit, string $dasarHukum, array $pokSummary): string
    {
        $satker = (string) config('satker.nama', 'BPS Kabupaten Mempawah');
        $lines = [
            "Satker: {$satker}",
            "Rangkaian Kegiatan: {$manmit->nama}",
            'Jenis/Frekuensi: '.($manmit->jenis_kegiatan ?? 'SURVEI').' / '.($manmit->frekuensi_kegiatan ?? '-'),
            'Periode: '.TanggalIndonesiaHelper::range($manmit->tgl_mulai_pelaksanaan, $manmit->tgl_akhir_pelaksanaan),
        ];

        if (trim($dasarHukum) !== '') {
            $lines[] = 'Dasar Hukum / Surat Pusat: '.trim($dasarHukum);
        }

        $hierarchy = $pokSummary['pok_hierarchy'] ?? [];
        if (is_array($hierarchy) && $hierarchy !== []) {
            $hierText = array_map(
                static fn (array $h): string => "{$h['kode']} ({$h['label']})",
                $hierarchy
            );
            $lines[] = 'Kode RO/Komponen POK: '.implode('; ', $hierText);
        }

        $items = $pokSummary['pok_items'] ?? [];
        if (is_array($items) && $items !== []) {
            $lines[] = 'Rincian Item Anggaran POK Resmi (jangan mengarang angka di luar daftar ini):';
            foreach ($items as $item) {
                $vol = trim((string) ($item['volume_label'] ?? ''));
                $pagu = number_format((float) ($item['pagu'] ?? 0), 0, ',', '.');
                $lines[] = "- [{$item['kode_akun']}] {$item['uraian']} | {$vol} | Pagu Rp {$pagu}";
            }
            $totalPagu = number_format((float) ($pokSummary['total_pagu'] ?? 0), 0, ',', '.');
            $totalSisa = number_format((float) ($pokSummary['total_sisa'] ?? 0), 0, ',', '.');
            $lines[] = "Total Pagu Terpilih: Rp {$totalPagu} | Total Sisa: Rp {$totalSisa}";
        }

        return implode("\n", $lines);
    }

    public function yearFromManmit(KegiatanManmit $manmit): ?int
    {
        if (! empty($manmit->tgl_mulai_pelaksanaan)) {
            $ts = strtotime((string) $manmit->tgl_mulai_pelaksanaan);
            if ($ts !== false) {
                return (int) date('Y', $ts);
            }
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
