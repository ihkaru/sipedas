<?php

namespace App\Filament\Resources;

use App\Filament\Resources\KegiatanResource\Pages;
use App\Filament\Resources\KegiatanResource\RelationManagers;
use App\Models\Kegiatan;
use App\Models\KegiatanManmit;
use App\Models\Pegawai;
use App\Services\SuratTugas\SuratTugasValidationService;
use App\Supports\Constants;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Filters\SelectFilter;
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

    /**
     * Pilihan level lokasi penugasan pegawai untuk form Kegiatan.
     *
     * @return array<string, string>
     */
    public static function levelLokasiPegawaiOptions(): array
    {
        return [
            Constants::LEVEL_PENUGASAN_KECAMATAN => 'Level Kecamatan',
            Constants::LEVEL_PENUGASAN_NAMA_TEMPAT => 'Level Nama Tempat / Instansi',
            Constants::LEVEL_PENUGASAN_DESA_KELURAHAN => 'Level Desa / Kelurahan',
            Constants::LEVEL_PENUGASAN_KABUPATEN_KOTA => 'Level Kabupaten / Kota (Luar Kota)',
            Constants::LEVEL_PENUGASAN_TANPA_LOKASI => 'Tanpa Lokasi Tujuan',
        ];
    }

    /**
     * Pilihan label Rangkaian tanpa duplikasi prefix kode `(KODE)`.
     *
     * @return array<string, string>
     */
    public static function rangkaianOptions(): array
    {
        return KegiatanManmit::orderByDesc('updated_at')
            ->pluck('nama', 'id')
            ->map(function ($v, $k): string {
                $name = trim((string) $v);
                $prefix = "({$k})";

                return str_starts_with($name, $prefix) ? $name : "{$prefix} {$name}";
            })
            ->all();
    }

    /**
     * Aksi duplikat kegiatan untuk membuat kegiatan baru dalam Rangkaian yang sama.
     */
    public static function makeDuplicateAction(): Action
    {
        return Action::make('duplikat')
            ->label('Duplikat')
            ->icon('heroicon-o-document-duplicate')
            ->color('gray')
            ->modalHeading(fn (Kegiatan $record): string => "Duplikat Kegiatan: {$record->nama}")
            ->modalDescription('Buat kegiatan baru dalam Rangkaian yang sama (tanpa menyalin Surat Tugas atau Matriks Translok). Cocok untuk memisahkan jenis ST, mis. Pelatihan Zoom (Non-SPPD) dan Pelatihan Hotel (Paket Meeting).')
            ->fillForm(fn (Kegiatan $record): array => [
                'nama' => "{$record->nama} (Salinan)",
                'jenis_surat_tugas_default' => $record->jenis_surat_tugas_default,
                'has_translok' => $record->has_translok === null ? '0' : ((bool) $record->has_translok ? '1' : '0'),
                'kegiatan_manmit_id' => $record->kegiatan_manmit_id,
                'tgl_awal_perjadin' => $record->tgl_awal_perjadin,
                'tgl_akhir_perjadin' => $record->tgl_akhir_perjadin,
            ])
            ->form([
                TextInput::make('nama')
                    ->label('Nama Kegiatan Baru')
                    ->required()
                    ->maxLength(255),
                Select::make('jenis_surat_tugas_default')
                    ->label('Jenis Surat Tugas Kegiatan')
                    ->options(Constants::JENIS_SURAT_TUGAS_OPTIONS)
                    ->required(),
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
                    ->required(),
                Select::make('kegiatan_manmit_id')
                    ->label('Rangkaian')
                    ->options(fn () => self::rangkaianOptions())
                    ->searchable()
                    ->nullable(),
                DatePicker::make('tgl_awal_perjadin')
                    ->label('Awal Kegiatan'),
                DatePicker::make('tgl_akhir_perjadin')
                    ->label('Akhir Kegiatan'),
            ])
            ->action(function (Kegiatan $record, array $data): mixed {
                $hasTranslok = (string) ($data['has_translok'] ?? '0') === '1';

                $copy = Kegiatan::create([
                    'id' => Kegiatan::generateUniqueSlug((string) $data['nama']),
                    'nama' => trim((string) $data['nama']),
                    'pj_kegiatan_id' => $record->pj_kegiatan_id,
                    'kegiatan_manmit_id' => ! empty($data['kegiatan_manmit_id']) ? $data['kegiatan_manmit_id'] : null,
                    'jenis_surat_tugas_default' => $data['jenis_surat_tugas_default'],
                    'has_translok' => $hasTranslok,
                    'level_lokasi_pegawai' => $hasTranslok
                        ? ($record->level_lokasi_pegawai ?: Constants::LEVEL_PENUGASAN_KECAMATAN)
                        : null,
                    'enforce_kuota_translok' => $hasTranslok
                        ? (bool) ($record->enforce_kuota_translok ?? true)
                        : false,
                    'target_pengumpulan_at' => $hasTranslok ? $record->target_pengumpulan_at : null,
                    'tgl_awal_perjadin' => $data['tgl_awal_perjadin'] ?? null,
                    'tgl_akhir_perjadin' => $data['tgl_akhir_perjadin'] ?? null,
                ]);

                Notification::make()
                    ->title('Kegiatan Berhasil Diduplikasi')
                    ->body("Kegiatan baru '{$copy->nama}' siap digunakan.")
                    ->success()
                    ->send();

                return redirect()->to(self::getUrl('edit', ['record' => $copy]));
            });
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
                            ->required(fn (?Kegiatan $record): bool => $record === null || $record->jenis_surat_tugas_default !== null)
                            ->disabled(fn (?Kegiatan $record): bool => $record !== null && $record->jenis_surat_tugas_default !== null && $record->hasActivePenugasans())
                            ->dehydrated(true)
                            ->live()
                            ->helperText(fn (?Kegiatan $record): string => ($record !== null && $record->jenis_surat_tugas_default !== null && $record->hasActivePenugasans())
                                ? 'Dikunci karena kegiatan sudah memiliki Surat Tugas aktif. Gunakan tombol Duplikat untuk membuat kegiatan baru dengan jenis ST berbeda dalam Rangkaian yang sama.'
                                : 'Setiap kegiatan memiliki tepat 1 jenis Surat Tugas (Non-SPPD atau SPPD).')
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
                            ->required(fn (?Kegiatan $record): bool => $record === null || $record->has_translok !== null)
                            ->disabled(fn (?Kegiatan $record): bool => $record !== null && $record->has_translok !== null && $record->hasActivePenugasans())
                            ->dehydrated(true)
                            ->formatStateUsing(fn ($state): ?string => $state === null ? null : ((bool) $state ? '1' : '0'))
                            ->dehydrateStateUsing(fn ($state): ?bool => $state === null || $state === '' ? null : ((string) $state === '1'))
                            ->helperText(fn (?Kegiatan $record): string => ($record !== null && $record->has_translok !== null && $record->hasActivePenugasans())
                                ? 'Dikunci karena kegiatan sudah memiliki Surat Tugas aktif. Gunakan tombol Duplikat untuk memisahkan kegiatan.'
                                : 'Berlaku untuk SPPD maupun Non-SPPD yang mencairkan uang translok. Jika Ya, tab Matriks Alokasi Translok akan tersedia di halaman Edit Kegiatan.')
                            ->columnSpanFull(),

                        Select::make('level_lokasi_pegawai')
                            ->label('Level Lokasi Penugasan Pegawai')
                            ->options(self::levelLokasiPegawaiOptions())
                            ->default(Constants::LEVEL_PENUGASAN_KECAMATAN)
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
                Select::make('kegiatan_manmit_id')
                    ->label('Rangkaian')
                    ->options(fn () => self::rangkaianOptions())
                    ->searchable()
                    ->preload()
                    ->helperText('Opsional. Kelompokkan beberapa Kegiatan (mis. Pelatihan, Pendataan, Pengawasan) ke dalam 1 Rangkaian yang sama.')
                    ->createOptionForm([
                        TextInput::make('nama')
                            ->label('Nama Rangkaian')
                            ->required()
                            ->maxLength(255)
                            ->helperText('Contoh: Pembinaan Desa Cantik 2026 atau (DESCAN26) Desa Cantik 2026'),
                        DatePicker::make('tgl_mulai_pelaksanaan')
                            ->label('Mulai Pelaksanaan (Opsional)')
                            ->native(false),
                        DatePicker::make('tgl_akhir_pelaksanaan')
                            ->label('Akhir Pelaksanaan (Opsional)')
                            ->native(false)
                            ->afterOrEqual('tgl_mulai_pelaksanaan'),
                    ])
                    ->createOptionUsing(function (array $data): string {
                        $nama = trim((string) $data['nama']);
                        $id = KegiatanManmit::generateUniqueId($nama);
                        KegiatanManmit::create([
                            'id' => $id,
                            'nama' => $nama,
                            'tgl_mulai_pelaksanaan' => $data['tgl_mulai_pelaksanaan'] ?? null,
                            'tgl_akhir_pelaksanaan' => $data['tgl_akhir_pelaksanaan'] ?? null,
                            'jenis_kegiatan' => null,
                            'frekuensi_kegiatan' => null,
                        ]);

                        return $id;
                    }),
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
                Tables\Columns\TextColumn::make('kegiatanManmit.nama')
                    ->label('Rangkaian')
                    ->searchable()
                    ->placeholder('-')
                    ->limit(40)
                    ->toggleable(),
                Tables\Columns\TextColumn::make('pj.nama')
                    ->sortable()
                    ->label("PJ Kegiatan")
                    ->searchable(),
                Tables\Columns\TextColumn::make('jenis_surat_tugas_default')
                    ->label('Jenis ST')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => $state ? SuratTugasValidationService::formatJenisSuratLabel($state) : '-')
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
                SelectFilter::make('jenis_surat_tugas_default')
                    ->label('Jenis ST')
                    ->options(Constants::JENIS_SURAT_TUGAS_OPTIONS),
            ])
            ->actions([
                \Filament\Actions\EditAction::make(),
                self::makeDuplicateAction(),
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
            RelationManagers\PenugasansRelationManager::class,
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
