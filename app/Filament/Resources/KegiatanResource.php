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
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;

class KegiatanResource extends Resource
{
    protected static ?string $model = Kegiatan::class;

    protected static ?string $label = 'Kegiatan';

    protected static ?string $navigationLabel = 'Kegiatan';

    protected static ?string $pluralModelLabel = 'Kegiatan';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static string|\UnitEnum|null $navigationGroup = 'Surat Tugas';

    protected static ?int $navigationSort = 6;

    public static function canViewAny(): bool
    {
        return auth()->check();
    }

    public static function canCreate(): bool
    {
        return auth()->check();
    }

    public static function canEdit($record): bool
    {
        return auth()->check();
    }

    public static function canDelete($record): bool
    {
        $user = auth()->user();
        if (! $user) {
            return false;
        }

        return $user->hasRole('super_admin') ||
            $user->hasRole('operator_umum') ||
            ($user->pegawai && $record->pj_kegiatan_id === $user->pegawai->nip);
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
            ->modalDescription('Buat kegiatan baru dalam Rangkaian yang sama (tanpa menyalin Surat Tugas atau Matriks Translok). Pilih preset cepat untuk membuat turunan INDA (Non-SPPD, tanpa translok) atau gelombang pelatihan baru dalam 1 klik.')
            ->fillForm(fn (Kegiatan $record): array => [
                'preset_duplikat' => 'copy',
                'nama' => "{$record->nama} (Salinan)",
                'jenis_surat_tugas_default' => $record->jenis_surat_tugas_default,
                'has_translok' => $record->has_translok === null ? '0' : ((bool) $record->has_translok ? '1' : '0'),
                'kegiatan_manmit_id' => $record->kegiatan_manmit_id,
                'tgl_awal_perjadin' => $record->tgl_awal_perjadin,
                'tgl_akhir_perjadin' => $record->tgl_akhir_perjadin,
            ])
            ->form([
                ToggleButtons::make('preset_duplikat')
                    ->label('Preset Cepat')
                    ->options([
                        'copy' => 'Salin sama',
                        'inda_non_sppd' => 'INDA / Pengajar (Non-SPPD, Tanpa Translok)',
                        'pelatihan_translok' => 'Peserta Pelatihan (Dalam Kota, Translok)',
                    ])
                    ->colors([
                        'copy' => 'gray',
                        'inda_non_sppd' => 'info',
                        'pelatihan_translok' => 'success',
                    ])
                    ->inline()
                    ->live()
                    ->afterStateUpdated(function (?string $state, Kegiatan $record, \Filament\Schemas\Components\Utilities\Set $set): void {
                        if ($state === 'inda_non_sppd') {
                            $baseName = trim((string) $record->nama);
                            $indaName = preg_match('/^inda\b/i', $baseName) === 1 ? $baseName : "INDA {$baseName}";
                            $set('nama', $indaName);
                            $set('jenis_surat_tugas_default', Constants::NON_SPPD);
                            $set('has_translok', '0');

                            return;
                        }
                        if ($state === 'pelatihan_translok') {
                            $set('nama', trim((string) $record->nama).' (Gel. Baru)');
                            $set('jenis_surat_tugas_default', Constants::PERJALAN_DINAS_DALAM_KOTA);
                            $set('has_translok', '1');

                            return;
                        }
                        $set('nama', "{$record->nama} (Salinan)");
                        $set('jenis_surat_tugas_default', $record->jenis_surat_tugas_default);
                        $set('has_translok', $record->has_translok === null ? '0' : ((bool) $record->has_translok ? '1' : '0'));
                    })
                    ->dehydrated(false),
                TextInput::make('nama')
                    ->label('Nama Kegiatan Baru')
                    ->required()
                    ->maxLength(255),
                Select::make('jenis_surat_tugas_default')
                    ->label('Jenis Surat Tugas Kegiatan')
                    ->options(Constants::JENIS_SURAT_TUGAS_OPTIONS)
                    ->live()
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
                    ->live()
                    ->required(),
                Checkbox::make('non_sppd_no_translok_confirmed')
                    ->label('Saya memastikan kegiatan ini benar-benar tanpa biaya perjalanan dinas maupun uang translok (pengajuan tercatat & dinotifikasi ke PJ/PPSPM).')
                    ->dehydrated(false)
                    ->visible(fn (Get $get): bool => (string) $get('jenis_surat_tugas_default') === Constants::NON_SPPD
                        && (string) $get('has_translok') === '0')
                    ->required(fn (Get $get): bool => (string) $get('jenis_surat_tugas_default') === Constants::NON_SPPD
                        && (string) $get('has_translok') === '0')
                    ->accepted()
                    ->validationMessages([
                        'accepted' => 'Centang pernyataan ini untuk memastikan kegiatan Non-SPPD benar-benar tanpa biaya translok.',
                    ]),
                Select::make('kegiatan_manmit_id')
                    ->label('Rangkaian')
                    ->options(fn () => self::rangkaianOptions())
                    ->searchable()
                    ->nullable(),
                DatePicker::make('tgl_awal_perjadin')
                    ->label('Awal Kegiatan')
                    ->required(),
                DatePicker::make('tgl_akhir_perjadin')
                    ->label('Akhir Kegiatan')
                    ->required()
                    ->afterOrEqual('tgl_awal_perjadin'),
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

                $openStDirectly = ! $hasTranslok && $data['jenis_surat_tugas_default'] === Constants::NON_SPPD;

                Notification::make()
                    ->title('Kegiatan Berhasil Diduplikasi')
                    ->body($openStDirectly
                        ? "Kegiatan '{$copy->nama}' siap — form pembuatan ST langsung dibuka."
                        : "Kegiatan baru '{$copy->nama}' siap digunakan.")
                    ->success()
                    ->send();

                return redirect()->to(self::getUrl('edit', array_filter([
                    'record' => $copy,
                    'buat_st' => $openStDirectly ? 1 : null,
                ])));
            });
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->schema([
            Placeholder::make('kegiatan_guide')
                ->hiddenLabel()
                ->visibleOn('create')
                ->content(fn (): HtmlString => new HtmlString(view('filament.pages.partials.kegiatan-guidelines-banner')->render()))
                ->columnSpanFull(),
            TextInput::make('nama')
                ->label('Nama Kegiatan')
                ->required()
                ->maxLength(255)
                ->live(onBlur: true)
                ->columnSpanFull(),
            Placeholder::make('similar_kegiatan_warning')
                ->hiddenLabel()
                ->visible(function (Get $get, string $operation): bool {
                    if ($operation !== 'create') {
                        return false;
                    }
                    $nama = trim((string) $get('nama'));
                    if (mb_strlen($nama) < 5) {
                        return false;
                    }

                    return ! empty(self::findSimilarKegiatans($nama));
                })
                ->content(function (Get $get): HtmlString {
                    $matches = self::findSimilarKegiatans(trim((string) $get('nama')));
                    $items = '';
                    foreach ($matches as $m) {
                        $nama = e($m->nama);
                        $pj = e($m->pj?->nama ?? '-');
                        $tgl = $m->tgl_awal_perjadin ? Carbon::parse($m->tgl_awal_perjadin)->format('Y') : '-';
                        $items .= "<li class='py-0.5'><strong>{$nama}</strong> ({$tgl}) — PJ: {$pj}</li>";
                    }

                    return new HtmlString(
                        "<div class='rounded-lg border border-amber-500/40 bg-amber-50 dark:bg-amber-950/30 px-3 py-2 text-xs text-amber-900 dark:text-amber-200'>"
                        ."<p class='font-semibold mb-1'>Ditemukan kegiatan dengan nama mirip — pastikan tidak membuat kegiatan kembar:</p>"
                        ."<ul class='list-disc pl-4 space-y-0.5'>{$items}</ul>"
                        ."<p class='mt-1'>Jika ini tugas yang sama, minta PJ terkait menambahkan kuota Anda di Matriks Translok.</p>"
                        ."</div>"
                    );
                })
                ->columnSpanFull(),
            Section::make('Pengaturan Kegiatan & Surat Tugas')
                ->description(function (?Kegiatan $record): string {
                    if ($record === null) {
                        return 'Tentukan jenis Surat Tugas (Non-SPPD / SPPD), uang translok, jadwal, dan PJ kegiatan.';
                    }

                    $parts = [
                        $record->jenis_surat_tugas_default
                            ? SuratTugasValidationService::formatJenisSuratLabel($record->jenis_surat_tugas_default)
                            : 'Jenis ST belum diatur',
                        $record->has_translok ? 'Ada Translok' : 'Tanpa Translok',
                    ];
                    if ($record->tgl_awal_perjadin) {
                        $tgl = Carbon::parse($record->tgl_awal_perjadin)->translatedFormat('d M Y');
                        if ($record->tgl_akhir_perjadin && $record->tgl_akhir_perjadin !== $record->tgl_awal_perjadin) {
                            $tgl .= ' s.d. '.Carbon::parse($record->tgl_akhir_perjadin)->translatedFormat('d M Y');
                        }
                        $parts[] = $tgl;
                    }

                    return implode(' · ', $parts).' — klik untuk mengubah';
                })
                ->collapsible()
                ->collapsed(fn (?Kegiatan $record): bool => $record !== null)
                ->schema([
                    Select::make('jenis_surat_tugas_default')
                        ->label('Jenis Surat Tugas Kegiatan')
                        ->options(Constants::JENIS_SURAT_TUGAS_OPTIONS)
                        ->required(fn (?Kegiatan $record): bool => $record === null || $record->jenis_surat_tugas_default !== null)
                        ->disabled(fn (?Kegiatan $record): bool => $record !== null && $record->jenis_surat_tugas_default !== null && $record->hasActivePenugasans())
                        ->dehydrated(true)
                        ->live()
                        ->helperText(fn (?Kegiatan $record): string => ($record !== null && $record->jenis_surat_tugas_default !== null && $record->hasActivePenugasans())
                            ? 'Dikunci karena sudah ada Surat Tugas aktif. Gunakan menu Lainnya -> Duplikat untuk jenis ST berbeda.'
                            : 'Pilih Non-SPPD untuk daring/Zoom atau tugas kantor (terbit otomatis, tetap tercatat & dinotifikasi ke PJ/PPSPM), Dalam Kota untuk translok lokal, Paket Meeting untuk hotel, atau Luar Kota untuk SPD.')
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
                            ? 'Dikunci karena sudah ada Surat Tugas aktif. Gunakan menu Lainnya -> Duplikat untuk memisahkan kegiatan.'
                            : 'Jika Ya, daftar peserta & jatah translok tersedia di bawah halaman Ubah Kegiatan.')
                        ->columnSpanFull(),

                    Checkbox::make('non_sppd_no_translok_confirmed')
                        ->label('Saya memastikan kegiatan ini benar-benar tanpa biaya perjalanan dinas maupun uang translok (pengajuan tercatat & dinotifikasi ke PJ/PPSPM).')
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
                        ->options(self::levelLokasiPegawaiOptions())
                        ->default(Constants::LEVEL_PENUGASAN_KECAMATAN)
                        ->required(fn (Get $get): bool => (string) $get('has_translok') === '1')
                        ->visible(fn (Get $get): bool => (string) $get('has_translok') === '1')
                        ->helperText('Untuk pelatihan di kantor/aula pilih Level Nama Tempat / Instansi.'),

                    Toggle::make('enforce_kuota_translok')
                        ->label('Wajibkan Kuota dari Daftar Peserta')
                        ->helperText('Jika aktif, pengajuan ST wajib memakai kuota dari daftar peserta di bawah.')
                        ->default(true)
                        ->visible(fn (Get $get): bool => (string) $get('has_translok') === '1'),

                    DatePicker::make('target_pengumpulan_at')
                        ->label('Target Batas Kumpul Berkas (Opsional)')
                        ->native(false)
                        ->helperText('Pengingat WA akan lebih rapat menjelang & melewati tanggal ini.')
                        ->visible(fn (Get $get): bool => (string) $get('has_translok') === '1'),

                    Select::make('kegiatan_manmit_id')
                        ->label('Rangkaian')
                        ->options(fn () => self::rangkaianOptions())
                        ->searchable()
                        ->preload()
                        ->helperText('Opsional. Kelompokkan beberapa sub-kegiatan (Pelatihan, Pendataan, Pengawasan) dalam 1 rangkaian.')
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
                        ->label('Tanggal Mulai')
                        ->native(false)
                        ->required()
                        ->helperText('Batas awal tanggal Surat Tugas dan penentuan tahun kegiatan.'),
                    DatePicker::make('tgl_akhir_perjadin')
                        ->label('Tanggal Selesai')
                        ->native(false)
                        ->required()
                        ->afterOrEqual('tgl_awal_perjadin')
                        ->helperText('Batas akhir tanggal Surat Tugas; kegiatan tahun sebelumnya otomatis disembunyikan dari Pengajuan ST baru.'),
                    Select::make('pj_kegiatan_id')
                        ->options(function () {
                            return Pegawai::get()->pluck('nama', 'nip');
                        })
                        ->required()
                        ->preload()
                        ->searchable(['nama'])
                        ->label('PJ Kegiatan'),
                    TextInput::make('id')
                        ->label('ID Unik (Otomatis)')
                        ->hiddenOn('create')
                        ->disabled()
                        ->dehydrated(true)
                        ->unique(ignoreRecord: true)
                        ->helperText('Dikunci otomatis agar riwayat Surat Tugas tetap aman.'),
                ])
                ->columns(2)
                ->columnSpanFull(),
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
                    ->label('PJ Kegiatan')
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
                    ->label('Dibuat Pada')
                    ->sortable()
                    ->dateTime()
                    ->sortable()
                    ->toggleable(),
                Tables\Columns\TextColumn::make('tgl_awal_perjadin')
                    ->sortable()
                    ->label('Awal Kegiatan')
                    ->date()
                    ->searchable(),
                Tables\Columns\TextColumn::make('tgl_akhir_perjadin')
                    ->sortable()
                    ->label('Akhir Kegiatan')
                    ->date()
                    ->searchable(),
                Tables\Columns\TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('tahun_kegiatan')
                    ->label('Tahun Kegiatan')
                    ->options(function (): array {
                        $conn = Kegiatan::query()->getConnection();
                        $yearExpr = $conn->getDriverName() === 'sqlite'
                            ? "CAST(strftime('%Y', tgl_akhir_perjadin) AS INTEGER)"
                            : 'YEAR(tgl_akhir_perjadin)';

                        return Kegiatan::query()
                            ->whereNotNull('tgl_akhir_perjadin')
                            ->selectRaw("{$yearExpr} AS thn")
                            ->distinct()
                            ->orderByDesc('thn')
                            ->pluck('thn', 'thn')
                            ->all();
                    })
                    ->query(function (Builder $query, array $data): Builder {
                        $year = $data['value'] ?? null;
                        if (! $year) {
                            return $query;
                        }
                        $conn = Kegiatan::query()->getConnection();
                        $yearExpr = $conn->getDriverName() === 'sqlite'
                            ? "CAST(strftime('%Y', tgl_akhir_perjadin) AS INTEGER)"
                            : 'YEAR(tgl_akhir_perjadin)';

                        return $query->whereRaw("{$yearExpr} = ?", [(int) $year]);
                    }),
                TernaryFilter::make('has_translok')
                    ->label('Ada Translok POK'),
                SelectFilter::make('jenis_surat_tugas_default')
                    ->label('Jenis ST')
                    ->options(Constants::JENIS_SURAT_TUGAS_OPTIONS),
            ])
            ->actions([
                EditAction::make(),
                self::makeDuplicateAction(),
            ])
            ->bulkActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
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

    public static function getWidgets(): array
    {
        return [
            Widgets\KegiatanGuidelinesWidget::class,
        ];
    }

    /**
     * Cari maksimal 3 kegiatan serupa sebagai soft warning anti-duplikat nama.
     *
     * @return array<int, Kegiatan>
     */
    public static function findSimilarKegiatans(string $nama): array
    {
        $words = array_values(array_filter(
            preg_split('/\s+/', preg_replace('/[^a-zA-Z0-9\s]/', ' ', strtolower($nama)) ?? '') ?: [],
            fn (string $w): bool => mb_strlen($w) >= 4
        ));
        if ($words === []) {
            return [];
        }

        $keywords = array_slice($words, 0, 2);

        return Kegiatan::query()
            ->with('pj:nip,nama')
            ->where(function (Builder $q) use ($keywords): void {
                foreach ($keywords as $kw) {
                    $q->where('nama', 'like', "%{$kw}%");
                }
            })
            ->orderByDesc('tgl_akhir_perjadin')
            ->limit(3)
            ->get(['id', 'nama', 'pj_kegiatan_id', 'tgl_awal_perjadin', 'tgl_akhir_perjadin'])
            ->all();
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
