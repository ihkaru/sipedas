<?php

namespace App\Filament\Resources\KegiatanManmitResource\Pages;

use App\Filament\Resources\KegiatanManmitResource;
use App\Models\Kegiatan;
use App\Models\KegiatanManmit;
use App\Models\Sipancong\Pengajuan;
use App\Services\Keuangan\KakDanAnalisisService;
use App\Services\Rangkaian\RangkaianProgressService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;

class ProgressRangkaian extends Page
{
    protected static string $resource = KegiatanManmitResource::class;

    protected string $view = 'filament.resources.kegiatan-manmit.pages.progress-rangkaian';

    public KegiatanManmit $record;

    /** @var array<string, mixed> */
    public array $progress = [];

    public function mount(KegiatanManmit|int|string $record): void
    {
        $this->record = $record instanceof KegiatanManmit
            ? $record
            : KegiatanManmit::findOrFail($record);

        $this->refreshProgress();
    }

    public function getTitle(): string
    {
        return "Alur End-to-End: {$this->record->nama}";
    }

    public function refreshProgress(): void
    {
        $this->record->refresh();
        $this->progress = app(RangkaianProgressService::class)->for($this->record);
    }

    public function generateKakAi(): void
    {
        $force = (bool) ($this->progress['has_kak_induk'] ?? false);
        $kak = app(KakDanAnalisisService::class)->ensureKakInduk($this->record, $force, true);
        $this->refreshProgress();

        if (! empty($kak['sumber_ai'])) {
            Notification::make()
                ->success()
                ->title('KAK Induk dibuat dengan AI')
                ->body('Draf siap dicetak PDF dan dipakai ulang di seluruh pengajuan rangkaian ini.')
                ->send();

            return;
        }

        Notification::make()
            ->warning()
            ->title('KAK Induk dibuat dengan draf standar')
            ->body('Layanan AI sedang tidak merespons, sehingga draf standar BPS disimpan agar proses tidak terhenti.')
            ->send();
    }

    protected function getHeaderActions(): array
    {
        $hasKak = (bool) ($this->progress['has_kak_induk'] ?? false);

        return [
            Action::make('kak_action')
                ->label($hasKak ? 'Cetak KAK Induk' : 'Generate KAK Induk (AI)')
                ->icon('heroicon-o-document-text')
                ->color('primary')
                ->url($hasKak ? route('keuangan.kak-induk.rangkaian', ['manmit' => $this->record->id]) : null)
                ->openUrlInNewTab($hasKak)
                ->action($hasKak ? null : fn () => $this->generateKakAi()),

            Action::make('tautkan_legacy')
                ->label('Tautkan Data Lama')
                ->icon('heroicon-o-link')
                ->color('gray')
                ->form([
                    Select::make('kegiatan_ids')
                        ->label('Sub-Kegiatan Belum Bertaut')
                        ->multiple()
                        ->searchable()
                        ->options(fn (): array => Kegiatan::query()
                            ->whereNull('kegiatan_manmit_id')
                            ->orderByDesc('created_at')
                            ->limit(100)
                            ->pluck('nama', 'id')
                            ->all()),
                    Select::make('pengajuan_ids')
                        ->label('Pengajuan Sipancong Belum Bertaut')
                        ->multiple()
                        ->searchable()
                        ->options(fn (): array => Pengajuan::query()
                            ->whereNull('kegiatan_manmit_id')
                            ->orderByDesc('created_at')
                            ->limit(100)
                            ->get(['id', 'nomor_form_pembayaran', 'uraian_pengajuan'])
                            ->mapWithKeys(fn (Pengajuan $p): array => [
                                $p->id => "[FP {$p->nomor_form_pembayaran}] ".mb_strimwidth((string) $p->uraian_pengajuan, 0, 70, '...'),
                            ])
                            ->all()),
                ])
                ->action(function (array $data): void {
                    $kegIds = array_filter($data['kegiatan_ids'] ?? []);
                    $spIds = array_filter($data['pengajuan_ids'] ?? []);

                    if (! empty($kegIds)) {
                        Kegiatan::whereIn('id', $kegIds)->whereNull('kegiatan_manmit_id')->update(['kegiatan_manmit_id' => $this->record->id]);
                    }
                    if (! empty($spIds)) {
                        Pengajuan::whereIn('id', $spIds)->whereNull('kegiatan_manmit_id')->update(['kegiatan_manmit_id' => $this->record->id]);
                    }

                    $this->refreshProgress();

                    Notification::make()
                        ->success()
                        ->title('Tautan diperbarui')
                        ->body(count($kegIds).' kegiatan & '.count($spIds).' pengajuan ditautkan ke rangkaian ini.')
                        ->send();
                }),

            Action::make('ajukan_fp')
                ->label('+ Ajukan FP BOS')
                ->icon('heroicon-o-paper-airplane')
                ->color('success')
                ->url(url('/a/pembayaran/pengajuans?'.http_build_query([
                    'action' => 'ajukan',
                    'kegiatan_manmit_id' => $this->record->id,
                ]))),

            Action::make('edit_rangkaian')
                ->label('Edit Rangkaian')
                ->icon('heroicon-o-pencil-square')
                ->color('gray')
                ->url(KegiatanManmitResource::getUrl('edit', ['record' => $this->record])),
        ];
    }
}
