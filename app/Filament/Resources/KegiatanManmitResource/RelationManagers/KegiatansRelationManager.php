<?php

namespace App\Filament\Resources\KegiatanManmitResource\RelationManagers;

use App\Filament\Resources\KegiatanResource;
use App\Models\Kegiatan;
use App\Models\Pegawai;
use App\Services\SuratTugas\SuratTugasValidationService;
use App\Supports\Constants;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;

class KegiatansRelationManager extends RelationManager
{
    protected static string $relationship = 'kegiatans';

    protected static ?string $title = 'Daftar Kegiatan (Surat Tugas)';

    public function form(Schema $schema): Schema
    {
        return $schema->schema([
            TextInput::make('nama')
                ->label('Nama Kegiatan')
                ->required()
                ->maxLength(255)
                ->columnSpanFull(),
            Select::make('jenis_surat_tugas_default')
                ->label('Jenis Surat Tugas Kegiatan')
                ->options(Constants::JENIS_SURAT_TUGAS_OPTIONS)
                ->required()
                ->live()
                ->helperText('Non-SPPD tanpa translok terbit otomatis namun tetap tercatat & dinotifikasi ke PJ/PPSPM.')
                ->columnSpanFull(),
            ToggleButtons::make('has_translok')
                ->label('Apakah kegiatan ini memiliki alokasi uang translok?')
                ->options([
                    '1' => 'Ya — Ada Translok',
                    '0' => 'Tidak — Tanpa Translok',
                ])
                ->colors([
                    '1' => 'success',
                    '0' => 'gray',
                ])
                ->inline()
                ->live()
                ->default('0')
                ->required()
                ->formatStateUsing(fn ($state): string => $state === null ? '0' : ((bool) $state ? '1' : '0'))
                ->dehydrateStateUsing(fn ($state): bool => (string) $state === '1')
                ->columnSpanFull(),
            Checkbox::make('non_sppd_no_translok_confirmed')
                ->label('Saya memastikan kegiatan ini benar-benar tanpa biaya perjalanan dinas maupun uang translok (tercatat & dinotifikasi ke PJ/PPSPM).')
                ->dehydrated(false)
                ->visible(fn (Get $get, string $operation): bool => $operation === 'create'
                    && (string) $get('jenis_surat_tugas_default') === Constants::NON_SPPD
                    && (string) $get('has_translok') === '0')
                ->required(fn (Get $get, string $operation): bool => $operation === 'create'
                    && (string) $get('jenis_surat_tugas_default') === Constants::NON_SPPD
                    && (string) $get('has_translok') === '0')
                ->accepted()
                ->validationMessages([
                    'accepted' => 'Centang pernyataan ini untuk memastikan kegiatan Non-SPPD benar-benar tanpa biaya translok.',
                ])
                ->columnSpanFull(),
            Select::make('level_lokasi_pegawai')
                ->label('Level Lokasi Penugasan Pegawai')
                ->options(KegiatanResource::levelLokasiPegawaiOptions())
                ->default(Constants::LEVEL_PENUGASAN_KECAMATAN)
                ->required(fn (Get $get): bool => (string) $get('has_translok') === '1')
                ->visible(fn (Get $get): bool => (string) $get('has_translok') === '1'),
            Toggle::make('enforce_kuota_translok')
                ->label('Wajibkan Kuota dari Daftar Peserta')
                ->default(true)
                ->visible(fn (Get $get): bool => (string) $get('has_translok') === '1'),
            DatePicker::make('tgl_awal_perjadin')
                ->label('Tanggal Mulai')
                ->native(false)
                ->required(),
            DatePicker::make('tgl_akhir_perjadin')
                ->label('Tanggal Selesai')
                ->native(false)
                ->required()
                ->afterOrEqual('tgl_awal_perjadin'),
            Select::make('pj_kegiatan_id')
                ->label('PJ Kegiatan')
                ->options(fn () => Pegawai::orderBy('nama')->pluck('nama', 'nip')->toArray())
                ->default(fn () => auth()->user()?->pegawai?->nip)
                ->searchable()
                ->preload()
                ->required()
                ->columnSpanFull(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('nama')
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('nama')
                    ->label('Nama Kegiatan')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('jenis_surat_tugas_default')
                    ->label('Jenis ST')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => $state ? SuratTugasValidationService::formatJenisSuratLabel($state) : '-')
                    ->color(fn (?string $state): string => $state === Constants::NON_SPPD ? 'gray' : ($state ? 'primary' : 'gray'))
                    ->placeholder('-'),
                Tables\Columns\IconColumn::make('has_translok')
                    ->label('Ada Translok')
                    ->boolean(),
                Tables\Columns\TextColumn::make('penugasans_count')
                    ->counts('penugasans')
                    ->label('ST')
                    ->badge()
                    ->color('info'),
                Tables\Columns\TextColumn::make('pj.nama')
                    ->label('PJ Kegiatan')
                    ->placeholder('-'),
                Tables\Columns\TextColumn::make('tgl_awal_perjadin')
                    ->label('Awal Kegiatan')
                    ->date(),
                Tables\Columns\TextColumn::make('tgl_akhir_perjadin')
                    ->label('Akhir Kegiatan')
                    ->date(),
            ])
            ->headerActions([
                CreateAction::make()
                    ->label('Tambah Kegiatan')
                    ->mutateFormDataUsing(function (array $data): array {
                        $data['id'] = Kegiatan::generateUniqueSlug((string) ($data['nama'] ?? 'kegiatan'));
                        if (($data['has_translok'] ?? false) === false) {
                            $data['level_lokasi_pegawai'] = null;
                            $data['enforce_kuota_translok'] = false;
                        }

                        return $data;
                    }),
            ])
            ->actions([
                Action::make('kelola')
                    ->label('Kelola')
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->url(fn (Kegiatan $record): string => KegiatanResource::getUrl('edit', ['record' => $record])),
                KegiatanResource::makeDuplicateAction(),
            ]);
    }
}
