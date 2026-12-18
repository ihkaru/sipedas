<?php

namespace App\Filament\Resources;

use App\Filament\Resources\KegiatanResource\Pages;
use App\Filament\Resources\KegiatanResource\RelationManagers;
use App\Models\Kegiatan;
use App\Models\KegiatanManmit;
use App\Models\Pegawai;
use App\Supports\Constants;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class KegiatanResource extends Resource
{
    protected static ?string $model = Kegiatan::class;

    protected static ?string $label = "Kegiatan";
    protected static ?string $navigationLabel = "Kegiatan";
    protected static ?string $pluralModelLabel = "Kegiatan";
    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-clipboard-document-list';
    protected static string | \UnitEnum | null $navigationGroup = "Surat Tugas";
    protected static ?int $navigationSort = 6;

    public static function canViewAny(): bool
    {
        return auth()->user()->hasRole('super_admin') ||
            auth()->user()->hasRole('kepala_satker') ||
            auth()->user()->hasRole('operator_umum') ||
            auth()->user()->hasRole('pegawai');
    }

    public static function canCreate(): bool
    {
        return auth()->user()->hasRole('super_admin') ||
            auth()->user()->hasRole('operator_umum') ||
            auth()->user()->hasRole('pegawai');
    }

    public static function canEdit($record): bool
    {
        return auth()->user()->hasRole('super_admin') ||
            auth()->user()->hasRole('operator_umum') ||
            auth()->user()->hasRole('pegawai');
    }

    public static function canDelete($record): bool
    {
        return auth()->user()->hasRole('super_admin') ||
            auth()->user()->hasRole('operator_umum') ||
            auth()->user()->hasRole('pegawai');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->schema([
                TextInput::make('id')
                    ->label('Slug (ID)')
                    ->hiddenOn('create')
                    ->disabled()
                    ->dehydrated(true)
                    ->unique(ignoreRecord: true)
                    ->helperText('⚠️ Slug dikunci setelah kegiatan dibuat untuk mencegah kerusakan data penugasan.'),
                TextInput::make('nama')
                    ->label('Nama Kegiatan')
                    ->required()
                    ->maxLength(255)
                    ->columnSpanFull(),
                Section::make('Jenis Surat Tugas & Alokasi Translok')
                    ->description('Tentukan jenis surat tugas kegiatan (Non-SPPD atau SPPD) serta apakah kegiatan ini memiliki alokasi uang translok secara terpisah.')
                    ->schema([
                        Select::make('jenis_surat_tugas_default')
                            ->label('Jenis Surat Tugas Kegiatan')
                            ->options(Constants::JENIS_SURAT_TUGAS_OPTIONS)
                            ->required()
                            ->live()
                            ->helperText('Tentukan apakah kegiatan ini menggunakan Surat Tugas Non-SPPD atau SPPD (Dalam Kota / Luar Kota / Paket Meeting).')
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
                            ->icons([
                                '1' => 'heroicon-o-banknotes',
                                '0' => 'heroicon-o-document-text',
                            ])
                            ->inline()
                            ->live()
                            ->required()
                            ->formatStateUsing(fn ($state): ?string => $state === null ? null : ((bool) $state ? '1' : '0'))
                            ->dehydrateStateUsing(fn ($state): ?bool => $state === null || $state === '' ? null : ((string) $state === '1'))
                            ->helperText('Berlaku untuk SPPD maupun Non-SPPD yang mencairkan uang translok. Jika Ya, tab Matriks Alokasi Translok akan tersedia di halaman Edit Kegiatan.')
                            ->columnSpanFull(),

                        Select::make('level_lokasi_pegawai')
                            ->label('Level Lokasi Penugasan Pegawai')
                            ->options([
                                Constants::LEVEL_PENUGASAN_DESA_KELURAHAN => 'Level Desa / Kelurahan',
                                Constants::LEVEL_PENUGASAN_KECAMATAN => 'Level Kecamatan',
                                Constants::LEVEL_PENUGASAN_KABUPATEN_KOTA => 'Level Kabupaten / Kota (Luar Kota)',
                                Constants::LEVEL_PENUGASAN_NAMA_TEMPAT => 'Level Nama Tempat / Instansi',
                            ])
                            ->default(Constants::LEVEL_PENUGASAN_DESA_KELURAHAN)
                            ->required(fn (Get $get): bool => (string) $get('has_translok') === '1')
                            ->visible(fn (Get $get): bool => (string) $get('has_translok') === '1')
                            ->helperText('Menentukan kedalaman pilihan lokasi ketika Pegawai mengisi tanggal ke lapangan.'),

                        Toggle::make('enforce_kuota_translok')
                            ->label('Enforce Kuota Matriks Translok')
                            ->helperText('Jika aktif, pengajuan Surat Tugas untuk kegiatan ini wajib melalui Matriks Translok dengan sisa kuota mencukupi.')
                            ->default(true)
                            ->visible(fn (Get $get): bool => (string) $get('has_translok') === '1'),

                        DatePicker::make('target_pengumpulan_at')
                            ->label('Target Batas Kumpul Berkas (Opsional)')
                            ->native(false)
                            ->helperText('Isi jika PJ mengejar pencairan cepat; pengingat WA otomatis lebih rapat menjelang & melewati tanggal ini.')
                            ->visible(fn (Get $get): bool => (string) $get('has_translok') === '1'),
                    ])
                    ->columns(2)
                    ->columnSpanFull(),
                Select::make("kegiatan_manmit_id")
                    ->label("Rangkaian")
                    ->options(KegiatanManmit::getSelectOptions())
                    ->searchable()
                    ->preload(),
                DatePicker::make('tgl_awal_perjadin')
                    ->helperText('Tanggal ini digunakan sebagai batas awal tanggal mulai surat tugas'),
                DatePicker::make('tgl_akhir_perjadin')
                    ->helperText('Tanggal ini digunakan sebagai batas akhir tanggal selesai surat tugas'),
                Select::make('pj_kegiatan_id')
                    ->options(function () {
                        return Pegawai::get()->pluck('nama', 'nip');
                    })
                    ->required()
                    ->preload()
                    ->searchable(['nama'])
                    ->label("PJ Kegiatan"),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('nama')
                    ->sortable()
                    ->searchable(),
                Tables\Columns\TextColumn::make('pj.nama')
                    ->sortable()
                    ->label("PJ Kegiatan")
                    ->searchable(),
                Tables\Columns\TextColumn::make('jenis_surat_tugas_default')
                    ->label('Jenis ST')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => $state ? (Constants::JENIS_SURAT_TUGAS_OPTIONS[$state] ?? $state) : '-')
                    ->color(fn (?string $state): string => $state === Constants::NON_SPPD ? 'gray' : ($state ? 'primary' : 'gray'))
                    ->placeholder('-'),
                Tables\Columns\IconColumn::make('has_translok')
                    ->label('Ada Translok')
                    ->boolean()
                    ->sortable(),
                Tables\Columns\TextColumn::make('alokasi_transloks_count')
                    ->counts('alokasiTransloks')
                    ->label('Petugas Translok')
                    ->badge()
                    ->color('info'),
                Tables\Columns\TextColumn::make('created_at')
                    ->label("Dibuat Pada")
                    ->sortable()
                    ->dateTime()
                    ->sortable()
                    ->toggleable(),
                Tables\Columns\TextColumn::make('tgl_awal_perjadin')
                    ->sortable()
                    ->label("Awal Kegiatan")
                    ->date()
                    ->searchable(),
                Tables\Columns\TextColumn::make('tgl_akhir_perjadin')
                    ->sortable()
                    ->label("Akhir Kegiatan")
                    ->date()
                    ->searchable(),
                Tables\Columns\TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                TernaryFilter::make('has_translok')
                    ->label('Ada Translok POK'),
            ])
            ->actions([
                \Filament\Actions\EditAction::make(),
            ])
            ->bulkActions([
                \Filament\Actions\BulkActionGroup::make([
                    \Filament\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\AlokasiTranslokRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListKegiatans::route('/'),
            'create' => Pages\CreateKegiatan::route('/create'),
            'edit' => Pages\EditKegiatan::route('/{record}/edit'),
        ];
    }
}
