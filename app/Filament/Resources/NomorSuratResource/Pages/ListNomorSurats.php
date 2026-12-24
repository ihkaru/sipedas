<?php

namespace App\Filament\Resources\NomorSuratResource\Pages;

use App\Filament\Resources\NomorSuratResource;
use App\Filament\Support\AgendaSuratAction;
use App\Services\Surat\AgendaSuratSheetSyncService;
use Filament\Actions;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListNomorSurats extends ListRecords
{
    protected static string $resource = NomorSuratResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('ambil_nomor_ai')
                ->label('Ambil / Tag Nomor (AI)')
                ->icon('heroicon-o-sparkles')
                ->color('primary')
                ->modalHeading('Ambil, Tag, atau Klaim Nomor Surat (AI-Assisted)')
                ->modalDescription('Tersinkron dengan klasifikasi arsip resmi BPS (PerBPS 1/2023) & dilengkapi peringatan audit TTE BSrE / tanggal mundur.')
                ->modalWidth('3xl')
                ->modalSubmitActionLabel('Catat Nomor')
                ->form(AgendaSuratAction::formSchema())
                ->action(fn (array $data) => AgendaSuratAction::execute($data)),

            Actions\Action::make('sync_gsheet_agenda')
                ->label('Sync GSheet Agenda')
                ->icon('heroicon-o-arrow-path')
                ->color('gray')
                ->modalHeading('Sinkronisasi Google Sheet Agenda Surat BPS')
                ->modalDescription('Mengimpor tabel Klasifikasi Arsip, Surat Keluar, SK KPA, SK Kepala, dan Surat Pesanan secara idempoten tanpa menghapus nomor Dokter V.')
                ->form([
                    TextInput::make('year')
                        ->label('Tahun Register')
                        ->numeric()
                        ->default(now()->year)
                        ->required(),
                    Toggle::make('dry_run')
                        ->label('Simulasi saja (Dry Run — tidak menyimpan ke DB)')
                        ->default(false),
                ])
                ->action(function (array $data): void {
                    try {
                        $stats = app(AgendaSuratSheetSyncService::class)->syncFromGoogleSheet(
                            null,
                            (int) ($data['year'] ?? now()->year),
                            (bool) ($data['dry_run'] ?? false),
                        );

                        $prefix = $stats['dry_run'] ? '[DRY-RUN] ' : '';
                        Notification::make()
                            ->success()
                            ->title("{$prefix}Sinkronisasi Agenda Surat TA {$stats['year']} selesai")
                            ->body("Klasifikasi: {$stats['klasifikasi_upserted']} · Baru: {$stats['imported']} · Diperbarui: {$stats['updated']} · Anomali GSheet: {$stats['anomalies_count']}")
                            ->send();
                    } catch (\Throwable $e) {
                        Notification::make()
                            ->danger()
                            ->title('Sinkronisasi GSheet gagal')
                            ->body($e->getMessage())
                            ->send();
                    }
                }),

            Actions\CreateAction::make()
                ->label('Input Langsung'),
        ];
    }
}
