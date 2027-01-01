<?php

namespace App\Filament\Resources\NomorSuratResource\Pages;

use App\Filament\Resources\NomorSuratResource;
use App\Filament\Support\AgendaSuratAction;
use App\Models\NomorSurat;
use App\Services\Surat\AgendaSuratSheetSyncService;
use App\Supports\Constants;
use Filament\Actions;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ListNomorSurats extends ListRecords
{
    protected static string $resource = NomorSuratResource::class;

    protected function getHeaderActions(): array
    {
        $cutoffDate = (string) config('satker.agenda_surat.ssot_cutoff_date', '2027-01-01');
        $cutoffYear = (int) substr($cutoffDate, 0, 4);

        return [
            Actions\Action::make('ambil_nomor_ai')
                ->label('Ambil / Tag Nomor (AI)')
                ->icon('heroicon-o-sparkles')
                ->color('primary')
                ->modalHeading('Ambil, Tag, atau Klaim Nomor Surat (AI-Assisted)')
                ->modalDescription("Sumber nomor resmi (SSOT) mulai {$cutoffDate}. Dilengkapi saran klasifikasi arsip AI & checklist alasan untuk tanggal lama (non-TTE).")
                ->modalWidth('3xl')
                ->modalSubmitActionLabel('Catat Nomor')
                ->form(AgendaSuratAction::formSchema())
                ->action(fn (array $data) => AgendaSuratAction::execute($data)),

            Actions\Action::make('ekspor_excel_agenda')
                ->label('Ekspor Excel')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->modalHeading('Ekspor Buku Agenda Surat (.xlsx)')
                ->modalDescription('Unduh rekap Agenda Surat dari Dokter V (SSOT) untuk kebutuhan arsip atau Tata Usaha tanpa perlu duplikasi di Google Sheet.')
                ->form([
                    TextInput::make('year')
                        ->label('Tahun Register')
                        ->numeric()
                        ->default(now()->year)
                        ->required(),
                ])
                ->action(fn (array $data): BinaryFileResponse => self::downloadExcel((int) ($data['year'] ?? now()->year))),

            Actions\Action::make('sync_gsheet_agenda')
                ->label('Sync Arsip GSheet')
                ->icon('heroicon-o-arrow-path')
                ->color('gray')
                ->modalHeading('Sinkronisasi Arsip Google Sheet (<= '.($cutoffYear - 1).')')
                ->modalDescription("Mulai {$cutoffDate}, Dokter V menjadi satu-satunya sumber nomor (SSOT). Sinkronisasi ini khusus untuk menarik arsip historis Google Sheet s.d. TA ".($cutoffYear - 1).' secara idempoten.')
                ->form([
                    TextInput::make('year')
                        ->label('Tahun Arsip GSheet')
                        ->numeric()
                        ->default(min((int) now()->year, $cutoffYear - 1))
                        ->maxValue($cutoffYear - 1)
                        ->required(),
                    Toggle::make('dry_run')
                        ->label('Simulasi saja (Dry Run — tidak menyimpan ke DB)')
                        ->default(false),
                ])
                ->action(function (array $data) use ($cutoffYear, $cutoffDate): void {
                    $year = (int) ($data['year'] ?? ($cutoffYear - 1));
                    if ($year >= $cutoffYear) {
                        Notification::make()
                            ->warning()
                            ->title("Cut-off SSOT aktif mulai {$cutoffDate}")
                            ->body("TA {$year} dikelola langsung di Dokter V; tidak ditarik dari Google Sheet.")
                            ->send();

                        return;
                    }

                    try {
                        $stats = app(AgendaSuratSheetSyncService::class)->syncFromGoogleSheet(
                            null,
                            $year,
                            (bool) ($data['dry_run'] ?? false),
                        );

                        $prefix = $stats['dry_run'] ? '[DRY-RUN] ' : '';
                        Notification::make()
                            ->success()
                            ->title("{$prefix}Sinkronisasi Arsip GSheet TA {$stats['year']} selesai")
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

    public static function downloadExcel(int $year): BinaryFileResponse
    {
        $rows = NomorSurat::query()
            ->where('tahun', $year)
            ->orderBy('jenis')
            ->orderBy('tanggal_nomor')
            ->orderBy('nomor')
            ->orderBy('sub_nomor')
            ->get()
            ->map(fn (NomorSurat $s): array => [
                $s->display_nomor,
                Constants::JENIS_NOMOR_SURAT_AGENDA_OPTIONS[$s->jenis] ?? (string) $s->jenis,
                $s->status ?? Constants::STATUS_NOMOR_SURAT_TERPAKAI,
                $s->tanggal_nomor ? Carbon::parse($s->tanggal_nomor)->format('Y-m-d') : '',
                $s->kode_unit ?? '',
                $s->kode_klasifikasi ?? '',
                $s->perihal ?? '',
                $s->tujuan ?? '',
                $s->pembuat ?? '',
                $s->link_dokumen ?? '',
                $s->sumber ?? 'DOKTERV',
                $s->alasan_tanggal_mundur ?? '',
            ]);

        $export = new class($rows) implements FromCollection, WithHeadings
        {
            public function __construct(private readonly Collection $rows) {}

            public function collection(): Collection
            {
                return $this->rows;
            }

            public function headings(): array
            {
                return [
                    'Nomor Surat', 'Jenis Register', 'Status', 'Tanggal Surat',
                    'Kode Unit', 'Kode Klasifikasi', 'Perihal', 'Tujuan',
                    'Tim / Pembuat', 'Link Dokumen', 'Sumber', 'Catatan Tanggal Lama',
                ];
            }
        };

        return Excel::download($export, "agenda_surat_{$year}.xlsx");
    }
}
