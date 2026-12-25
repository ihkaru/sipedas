<?php

namespace App\Filament\Resources;

use App\Filament\Resources\NomorSuratResource\Pages;
use App\Models\NomorSurat;
use App\Services\Surat\AgendaSuratService;
use App\Supports\Constants;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class NomorSuratResource extends Resource
{
    protected static ?string $model = NomorSurat::class;

    protected static ?string $label = 'Agenda & Nomor Surat';

    protected static ?string $navigationLabel = 'Nomor Surat';

    protected static ?string $pluralModelLabel = 'Agenda & Nomor Surat';

    protected static string|\BackedEnum|null $navigationIcon = 'fluentui-number-symbol-20';

    protected static string|\UnitEnum|null $navigationGroup = 'Surat Tugas';

    public static function canViewAny(): bool
    {
        return auth()->user()->hasRole('super_admin') ||
            auth()->user()->hasRole('operator_umum');
    }

    public static function canCreate(): bool
    {
        return auth()->user()->hasRole('super_admin') ||
            auth()->user()->hasRole('operator_umum');
    }

    public static function canEdit($record): bool
    {
        return auth()->user()->hasRole('super_admin') ||
            auth()->user()->hasRole('operator_umum');
    }

    public static function canDelete($record): bool
    {
        return auth()->user()->hasRole('super_admin') ||
            auth()->user()->hasRole('operator_umum');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->schema([
            Forms\Components\TextInput::make('nomor')
                ->required()
                ->numeric(),
            Forms\Components\TextInput::make('sub_nomor')
                ->label('Sub-Nomor Sisipan')
                ->numeric(),
            Forms\Components\TextInput::make('sub_huruf')
                ->label('Akhiran Huruf')
                ->maxLength(8),
            Forms\Components\Select::make('jenis')
                ->options(Constants::JENIS_NOMOR_SURAT_AGENDA_OPTIONS)
                ->required(),
            Forms\Components\Select::make('status')
                ->options(Constants::STATUS_NOMOR_SURAT_OPTIONS)
                ->default(Constants::STATUS_NOMOR_SURAT_TERPAKAI)
                ->required(),
            Forms\Components\DatePicker::make('tanggal_nomor')
                ->label('Tanggal Surat')
                ->required(),
            Forms\Components\TextInput::make('tahun')
                ->numeric()
                ->default(now()->year)
                ->required(),
            Forms\Components\TextInput::make('nomor_formatted')
                ->label('Nomor Lengkap (Display)')
                ->maxLength(120),
            Forms\Components\Select::make('kode_unit')
                ->label('Unit Pengolah')
                ->options(config('satker.agenda_surat.units', []))
                ->searchable(),
            Forms\Components\TextInput::make('kode_klasifikasi')
                ->label('Kode Klasifikasi')
                ->maxLength(32),
            Forms\Components\TextInput::make('perihal')
                ->maxLength(500)
                ->columnSpanFull(),
            Forms\Components\TextInput::make('tujuan')
                ->maxLength(255),
            Forms\Components\TextInput::make('pembuat')
                ->label('Tim Kerja / Pembuat')
                ->maxLength(120),
            Forms\Components\TextInput::make('link_dokumen')
                ->label('Tautan Dokumen (GDrive)')
                ->maxLength(500)
                ->columnSpanFull(),
            Forms\Components\Select::make('parent_nomor_surat_id')
                ->label('SK / Surat Induk (untuk Perubahan)')
                ->options(fn (?NomorSurat $record): array => NomorSurat::query()
                    ->when($record !== null, fn ($q) => $q->where('id', '!=', $record->id))
                    ->where('jenis', $record->jenis ?? Constants::JENIS_NOMOR_SK_KPA)
                    ->orderByDesc('id')
                    ->limit(80)
                    ->get()
                    ->mapWithKeys(fn (NomorSurat $s): array => [$s->id => $s->display_nomor])
                    ->all())
                ->searchable()
                ->nullable(),
            Forms\Components\TextInput::make('perubahan_ke')
                ->label('Perubahan Ke- (0 = Induk)')
                ->numeric()
                ->default(0),
            Forms\Components\TextInput::make('alasan_tanggal_mundur')
                ->label('Alasan Tanggal Mundur / Sisipan / Batal')
                ->maxLength(255)
                ->columnSpanFull(),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('nomor_surat_tugas')
                    ->label('Nomor Surat')
                    ->formatStateUsing(fn (NomorSurat $record): string => $record->display_nomor)
                    ->description(function (NomorSurat $record): ?string {
                        $notes = [];
                        if ($record->sub_nomor !== null) {
                            $notes[] = 'Sisipan .'.$record->sub_nomor;
                        }
                        if ((int) ($record->perubahan_ke ?? 0) > 0) {
                            $parentTxt = $record->parent?->display_nomor;
                            $notes[] = 'Perubahan ke-'.$record->perubahan_ke.($parentTxt ? " dari {$parentTxt}" : '');
                        }
                        if (is_array($record->meta_json) && ! empty($record->meta_json['anomalies'])) {
                            $notes[] = 'Anomali GSheet: '.implode(', ', (array) $record->meta_json['anomalies']);
                        }

                        return $notes !== [] ? implode(' · ', $notes) : null;
                    })
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        return $query->searchNomor($search);
                    }),
                Tables\Columns\TextColumn::make('jenis')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => Constants::JENIS_NOMOR_SURAT_AGENDA_OPTIONS[$state] ?? (string) $state)
                    ->searchable(),
                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->color(fn (?string $state): string => match ($state) {
                        Constants::STATUS_NOMOR_SURAT_RESERVED => 'warning',
                        Constants::STATUS_NOMOR_SURAT_PERUBAHAN => 'info',
                        Constants::STATUS_NOMOR_SURAT_BATAL => 'danger',
                        default => 'success',
                    })
                    ->formatStateUsing(fn (?string $state): string => Constants::STATUS_NOMOR_SURAT_OPTIONS[$state] ?? ($state ?: 'Terpakai')),
                Tables\Columns\TextColumn::make('tanggal_nomor')
                    ->label('Tanggal Surat')
                    ->date('d M Y')
                    ->sortable()
                    ->searchable(),
                Tables\Columns\TextColumn::make('kode_klasifikasi')
                    ->label('Klasifikasi')
                    ->placeholder('-')
                    ->toggleable(),
                Tables\Columns\TextColumn::make('perihal')
                    ->limit(48)
                    ->wrap()
                    ->placeholder('(Kosong / Di-tag)')
                    ->toggleable(),
                Tables\Columns\TextColumn::make('pembuat')
                    ->label('Unit / Pembuat')
                    ->placeholder('-')
                    ->toggleable(),
                Tables\Columns\TextColumn::make('sumber')
                    ->badge()
                    ->color(fn (?string $state): string => match ($state) {
                        'GSHEET' => 'gray',
                        'MANUAL' => 'warning',
                        default => 'primary',
                    })
                    ->toggleable(),
                Tables\Columns\TextColumn::make('created_at')
                    ->label('Tanggal Dibuat')
                    ->date('d M Y')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('jenis')
                    ->options(Constants::JENIS_NOMOR_SURAT_AGENDA_OPTIONS),
                SelectFilter::make('status')
                    ->options(Constants::STATUS_NOMOR_SURAT_OPTIONS),
                SelectFilter::make('tahun')
                    ->options(fn (): array => NomorSurat::query()->distinct()->orderByDesc('tahun')->pluck('tahun', 'tahun')->all()),
                SelectFilter::make('kode_unit')
                    ->label('Unit Pengolah')
                    ->options(config('satker.agenda_surat.units', [])),
                SelectFilter::make('sumber')
                    ->options([
                        'DOKTERV' => 'Dokter V',
                        'GSHEET' => 'Google Sheet',
                        'MANUAL' => 'Manual',
                    ]),
            ])
            ->actions([
                Action::make('klaim_slot')
                    ->label('Pakai Nomor')
                    ->icon('heroicon-o-check-circle')
                    ->color('warning')
                    ->visible(fn (NomorSurat $record): bool => $record->status === Constants::STATUS_NOMOR_SURAT_RESERVED)
                    ->form([
                        Forms\Components\TextInput::make('perihal')->required()->maxLength(500),
                        Forms\Components\TextInput::make('tujuan')->maxLength(255),
                        Forms\Components\TextInput::make('pembuat')->label('Tim Kerja / Pembuat')->maxLength(120),
                        Forms\Components\TextInput::make('kode_klasifikasi')->label('Kode Klasifikasi')->maxLength(32),
                        Forms\Components\TextInput::make('link_dokumen')->label('Tautan Dokumen')->url()->maxLength(500),
                    ])
                    ->action(function (NomorSurat $record, array $data): void {
                        app(AgendaSuratService::class)->allocate([
                            'mode' => 'claim_reserved',
                            'reserved_id' => $record->id,
                            'jenis' => $record->jenis,
                            'tanggal_nomor' => $record->tanggal_nomor,
                        ] + $data, auth()->id());

                        Notification::make()->success()->title("Nomor {$record->display_nomor} siap dipakai")->send();
                    }),
                EditAction::make(),
                Action::make('tandai_batal')
                    ->label('Batal')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->visible(fn (NomorSurat $record): bool => $record->status !== Constants::STATUS_NOMOR_SURAT_BATAL)
                    ->requiresConfirmation()
                    ->form([
                        Forms\Components\TextInput::make('reason')
                            ->label('Alasan Pembatalan (Audit Trail)')
                            ->required()
                            ->maxLength(255),
                    ])
                    ->action(function (NomorSurat $record, array $data): void {
                        app(AgendaSuratService::class)->cancelSlot($record, (string) $data['reason'], auth()->id());
                        Notification::make()->warning()->title("Nomor {$record->display_nomor} ditandai BATAL (tetap tersimpan di register)")->send();
                    }),
            ])
            ->bulkActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListNomorSurats::route('/'),
            'create' => Pages\CreateNomorSurat::route('/create'),
            'edit' => Pages\EditNomorSurat::route('/{record}/edit'),
        ];
    }
}
