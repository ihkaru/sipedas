<?php

namespace App\Console\Commands;

use App\Models\Kegiatan;
use App\Models\KegiatanManmit;
use App\Models\Sipancong\Pengajuan;
use Illuminate\Console\Command;

/**
 * Mengusulkan / menautkan baris legacy `kegiatans` dan `sp_pengajuan` yang masih NULL
 * ke `kegiatan_manmits` (`Rangkaian`) secara aman (non-destruktif).
 */
class SuggestRangkaianLinksCommand extends Command
{
    protected $signature = 'rangkaian:suggest-links {--apply : Terapkan tautan yang ditemukan ke database (default dry-run)} {--year=2026 : Tahun data legacy}';

    protected $description = 'Usulkan atau tautkan Kegiatan & Pengajuan legacy (kegiatan_manmit_id NULL) ke Rangkaian survei';

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        $year = (int) $this->option('year');

        $keywords = [
            'imk' => ['imk', 'vimk'],
            'susenas' => ['susenas'],
            'ubinan' => ['ubinan'],
            'sakernas' => ['sakernas'],
            'ksa' => ['ksa'],
            'seruti' => ['seruti'],
            'spkrt' => ['spkrt'],
            'skgb' => ['skgb'],
            'vhts' => ['vhts'],
            'se2026' => ['se2026', 'se 2026', 'sensus ekonomi'],
        ];

        $manmits = KegiatanManmit::query()->get(['id', 'nama']);
        $targetByKeyword = [];
        foreach ($keywords as $key => $tokens) {
            foreach ($manmits as $m) {
                $hay = strtolower($m->id.' '.$m->nama);
                foreach ($tokens as $tok) {
                    if (str_contains($hay, $tok)) {
                        $targetByKeyword[$key] = $m->id;
                        break 2;
                    }
                }
            }
        }

        $kegMatched = 0;
        $kegs = Kegiatan::query()->whereNull('kegiatan_manmit_id')->whereYear('created_at', $year)->get(['id', 'nama']);
        foreach ($kegs as $k) {
            $matchId = $this->matchManmit((string) $k->nama, $keywords, $targetByKeyword);
            if ($matchId !== null) {
                $kegMatched++;
                $this->line("[KEGIATAN] {$k->id} -> {$matchId}");
                if ($apply) {
                    $k->update(['kegiatan_manmit_id' => $matchId]);
                }
            }
        }

        $spMatched = 0;
        $pengajuans = Pengajuan::query()->whereNull('kegiatan_manmit_id')->whereYear('created_at', $year)->get(['id', 'uraian_pengajuan']);
        foreach ($pengajuans as $p) {
            $matchId = $this->matchManmit((string) $p->uraian_pengajuan, $keywords, $targetByKeyword);
            if ($matchId !== null) {
                $spMatched++;
                $this->line("[PENGAJUAN #{$p->id}] -> {$matchId}");
                if ($apply) {
                    $p->update(['kegiatan_manmit_id' => $matchId]);
                }
            }
        }

        $mode = $apply ? 'APPLIED' : 'DRY-RUN';
        $this->info("[{$mode}] Tahun {$year}: {$kegMatched} kegiatan & {$spMatched} pengajuan cocok.");

        return self::SUCCESS;
    }

    /**
     * @param  array<string, list<string>>  $keywords
     * @param  array<string, string>  $targetByKeyword
     */
    private function matchManmit(string $text, array $keywords, array $targetByKeyword): ?string
    {
        $lower = strtolower($text);
        foreach ($keywords as $key => $tokens) {
            if (! isset($targetByKeyword[$key])) {
                continue;
            }
            foreach ($tokens as $tok) {
                if (str_contains($lower, $tok)) {
                    return $targetByKeyword[$key];
                }
            }
        }

        return null;
    }
}
