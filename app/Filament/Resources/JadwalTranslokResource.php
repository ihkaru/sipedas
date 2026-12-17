<?php

namespace App\Filament\Resources;

use App\Filament\Resources\JadwalTranslokResource\Pages;
use App\Models\AlokasiTranslok;
use App\Models\JadwalTranslok;
use App\Models\Kegiatan;
use App\Services\SuratTugas\TranslokScheduleService;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class JadwalTranslokResource extends Resource
{
    protected static ?string $model = JadwalTranslok::class;

    protected static ?string $label = 'Monitoring Translok';
    protected static ?string $navigationLabel = 'Monitoring Translok';
    protected static ?string $pluralModelLabel = 'Monitoring & Tugas Translok';
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-map-pin';
    protected static string|\UnitEnum|null $navigationGroup = 'Surat Tugas';
    protected static ?int $navigationSort = 7;

    public static function canViewAny(): bool
    {
        return true;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->schema([]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with([
                'kegiatan',
                'alokasiTranslok.pegawai',
                'alokasiTranslok.mitra',
                'penugasan.suratTugas',
                'penugasan.riwayatPengajuan',
            ]))
            ->defaultSort('tanggal', 'asc')
            ->columns([
                Tables\Columns\TextColumn::make('kegiatan.nama')
                    ->label('Kegiatan')
                    ->searchable()
                    ->sortable()
                    ->limit(35),
                Tables\Columns\TextColumn::make('alokasiTranslok.nama_petugas')
                    ->label('Petugas')
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        return $query->whereHas('alokasiTranslok', function (Builder $q) use ($search) {
                            $q->whereHas('pegawai', fn (Builder $p) => $p->where('nama', 'like', "%{$search}%"))
                                ->orWhereHas('mitra', fn (Builder $m) => $m->where('nama_1', 'like', "%{$search}%"))
                                ->orWhere('nip', 'like', "%{$search}%")
                                ->orWhere('id_sobat', 'like', "%{$search}%");
                        });
                    }),
                Tables\Columns\TextColumn::make('alokasiTranslok.jenis_petugas')
                    ->label('Jenis')
                    ->badge()
                    ->color(fn (?string $state): string => $state === AlokasiTranslok::JENIS_PEGAWAI ? 'primary' : 'info'),
                Tables\Columns\TextColumn::make('tanggal')
                    ->label('Tgl Translok')
                    ->date('d M Y')
                    ->sortable(),
                Tables\Columns\TextColumn::make('ringkasan_lokasi')
                    ->label('Lokasi')
                    ->limit(35)
                    ->tooltip(fn (string $state): string => $state),
                Tables\Columns\TextColumn::make('lama_hari_belum_kumpul')
                    ->label('Lama Belum Kumpul')
                    ->badge()
                    ->formatStateUsing(fn (int $state, JadwalTranslok $record): string => $record->sudah_dikumpulkan
                        ? 'Selesai'
                        : ($state > 0 ? "{$state} hari" : 'Hari ini / Akan datang'))
                    ->color(fn (int $state, JadwalTranslok $record): string => match (true) {
                        $record->sudah_dikumpulkan => 'success',
                        $state > 30 => 'danger',
                        $state >= 7 => 'warning',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('penugasan.suratTugas.nomor_surat_tugas')
                    ->label('No. ST & Status')
                    ->placeholder('Belum ada ST')
                    ->description(fn (JadwalTranslok $record): string => (string) ($record->penugasan->riwayatPengajuan->last_status ?? '')),
                Tables\Columns\TextColumn::make('foto_path')
                    ->label('Foto Lapangan')
                    ->badge()
                    ->formatStateUsing(fn (?string $state, JadwalTranslok $record): string => $state
                        ? ('Ada Foto' . ($record->foto_taken_at ? ' (' . $record->foto_taken_at->format('d/m H:i') . ')' : ''))
                        : 'Belum Foto')
                    ->color(fn (?string $state): string => $state ? 'success' : 'warning'),
                Tables\Columns\IconColumn::make('sudah_dikumpulkan')
                    ->label('Dikumpulkan')
                    ->boolean()
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('kegiatan_id')
                    ->label('Filter Kegiatan')
                    ->searchable()
                    ->options(fn (): array => Kegiatan::query()
                        ->where('has_translok', true)
                        ->orderByDesc('created_at')
                        ->pluck('nama', 'id')
                        ->toArray()),
                SelectFilter::make('jenis_petugas')
                    ->label('Jenis Petugas')
                    ->options([
                        AlokasiTranslok::JENIS_PEGAWAI => 'Pegawai Organik',
                        AlokasiTranslok::JENIS_MITRA => 'Mitra Statistik',
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        if (empty($data['value'])) {
                            return $query;
                        }

                        return $query->whereHas('alokasiTranslok', fn (Builder $q) => $q->where('jenis_petugas', $data['value']));
                    }),
                TernaryFilter::make('sudah_dikumpulkan')
                    ->label('Status Pengumpulan'),
                TernaryFilter::make('ada_foto')
                    ->label('Bukti Foto Lapangan')
                    ->queries(
                        true: fn (Builder $q) => $q->whereNotNull('foto_path'),
                        false: fn (Builder $q) => $q->whereNull('foto_path'),
                    ),
            ])
            ->actions([
                Action::make('unggah_bukti')
                    ->label('Unggah Foto / Bukti')
                    ->icon('heroicon-o-camera')
                    ->color('info')
                    ->form([
                        Forms\Components\FileUpload::make('foto_path')
                            ->label('Foto Dokumentasi Lapangan')
                            ->image()
                            ->disk('public')
                            ->directory('translok-foto')
                            ->required(),
                        Forms\Components\DateTimePicker::make('foto_taken_at')
                            ->label('Timestamp Pengambilan Foto')
                            ->default(now())
                            ->required(),
                        Forms\Components\TextInput::make('foto_latitude')
                            ->label('Latitude GPS (Opsional)')
                            ->numeric(),
                        Forms\Components\TextInput::make('foto_longitude')
                            ->label('Longitude GPS (Opsional)')
                            ->numeric(),
                        Forms\Components\TextInput::make('foto_lokasi_label')
                            ->label('Keterangan Lokasi Foto (Opsional)')
                            ->maxLength(255),
                        Forms\Components\Textarea::make('catatan_lapangan')
                            ->label('Catatan Lapangan')
                            ->rows(2),
                    ])
                    ->action(function (JadwalTranslok $record, array $data): void {
                        $record->update([
                            'foto_path' => $data['foto_path'],
                            'foto_taken_at' => $data['foto_taken_at'],
                            'foto_latitude' => $data['foto_latitude'] ?? null,
                            'foto_longitude' => $data['foto_longitude'] ?? null,
                            'foto_lokasi_label' => $data['foto_lokasi_label'] ?? null,
                            'catatan_lapangan' => $data['catatan_lapangan'] ?? $record->catatan_lapangan,
                        ]);

                        Notification::make()
                            ->title('Bukti Foto Lapangan Tersimpan')
                            ->success()
                            ->send();
                    }),

                Action::make('tandai_dikumpulkan')
                    ->label('Sudah Dikumpulkan')
                    ->icon('heroicon-o-check-badge')
                    ->color('success')
                    ->visible(fn (JadwalTranslok $record): bool => ! $record->sudah_dikumpulkan && TranslokScheduleService::canMarkCollected(auth()->user(), $record))
                    ->form([
                        Forms\Components\Textarea::make('catatan_pengumpulan')
                            ->label('Catatan Penerimaan Berkas (Opsional)')
                            ->rows(2),
                    ])
                    ->requiresConfirmation()
                    ->modalHeading('Tandai Berkas Translok Sudah Dikumpulkan?')
                    ->action(function (JadwalTranslok $record, array $data): void {
                        $user = auth()->user();
                        if ($user && app(TranslokScheduleService::class)->markCollected($record, $user, $data['catatan_pengumpulan'] ?? null)) {
                            Notification::make()
                                ->title('Berkas Ditandai Sudah Dikumpulkan')
                                ->success()
                                ->send();
                        }
                    }),

                Action::make('cetak_sptjm')
                    ->label('Cetak SPTJM')
                    ->icon('heroicon-o-document-text')
                    ->color('danger')
                    ->visible(fn (JadwalTranslok $record): bool => ! $record->sudah_dikumpulkan && $record->lama_hari_belum_kumpul > 30 && $record->penugasan_id !== null)
                    ->url(fn (JadwalTranslok $record): string => route('cetak.laporan-perjadin.sptjm', [
                        'penugasan_id' => $record->penugasan_id,
                        'format' => 'pdf',
                    ]))
                    ->openUrlInNewTab(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListJadwalTransloks::route('/'),
        ];
    }
}
