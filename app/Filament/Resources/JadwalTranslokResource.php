<?php

namespace App\Filament\Resources;

use App\Filament\Resources\JadwalTranslokResource\Pages;
use App\Models\AlokasiTranslok;
use App\Models\JadwalTranslok;
use App\Models\Kegiatan;
use App\Models\Penugasan;
use App\Services\SuratTugas\TranslokDeepLinkService;
use App\Services\SuratTugas\TranslokScheduleService;
use App\Services\TranslokReminderService;
use App\Supports\Constants;
use App\Supports\TanggalMerah;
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

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()->with([
            'kegiatan',
            'alokasiTranslok.pegawai',
            'penugasan.suratTugas',
            'penugasan.riwayatPengajuan',
            'penugasan.laporanPerjadin',
        ]);

        JadwalTranslok::applyActiveFilter($query);

        return TranslokScheduleService::scopeVisibleForUser($query, auth()->user());
    }

    public static function table(Table $table): Table
    {
        return $table
            ->description('Menampilkan jadwal translok Pegawai. Bukti foto & laporan perjadin disimpan terpusat di menu Laporan Perjadin (atau PWA mobile). ST Mitra dikelola melalui tab Matriks Alokasi Translok pada Master Kegiatan.')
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
                        $record->isOverdueDeadline() => 'danger',
                        $state >= (int) config('dokter_v.reminders.overdue_start_days', 3) => 'warning',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('penugasan.suratTugas.nomor_surat_tugas')
                    ->label('No. ST & Status')
                    ->placeholder('Belum ada ST')
                    ->description(fn (JadwalTranslok $record): string => (string) ($record->penugasan->riwayatPengajuan->last_status ?? '')),
                Tables\Columns\TextColumn::make('bukti_laporan')
                    ->label('Bukti / Laporan')
                    ->badge()
                    ->state(function (JadwalTranslok $record): string {
                        $laporan = $record->penugasan?->laporanPerjadin;
                        if (! $laporan) {
                            return 'Belum Ada';
                        }

                        $fotoCount = count(is_array($laporan->foto_dokumentasi) ? $laporan->foto_dokumentasi : []);
                        $hasil = is_array($laporan->hasil_kegiatan) ? $laporan->hasil_kegiatan : [];
                        $hasContent = ! empty($hasil['tabel_kegiatan']) || ! empty($hasil['uraian_kegiatan_polished']);

                        return $hasContent ? "Selesai ({$fotoCount} foto)" : "Draf ({$fotoCount} foto)";
                    })
                    ->color(function (JadwalTranslok $record): string {
                        $laporan = $record->penugasan?->laporanPerjadin;
                        if (! $laporan) {
                            return 'warning';
                        }

                        $hasil = is_array($laporan->hasil_kegiatan) ? $laporan->hasil_kegiatan : [];
                        $hasContent = ! empty($hasil['tabel_kegiatan']) || ! empty($hasil['uraian_kegiatan_polished']);

                        return $hasContent ? 'success' : 'info';
                    }),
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
                TernaryFilter::make('sudah_dikumpulkan')
                    ->label('Status Pengumpulan'),
                TernaryFilter::make('ada_laporan')
                    ->label('Laporan Perjadin')
                    ->queries(
                        true: fn (Builder $q) => $q->whereHas('penugasan.laporanPerjadin'),
                        false: fn (Builder $q) => $q->whereDoesntHave('penugasan.laporanPerjadin'),
                    ),
            ])
            ->actions([

                Action::make('ubah_tanggal')
                    ->label('Ubah Tanggal')
                    ->icon('heroicon-o-calendar')
                    ->color('warning')
                    ->visible(fn (JadwalTranslok $record): bool => TranslokScheduleService::canManageSchedule(auth()->user(), $record)
                        && TranslokScheduleService::canRescheduleOrCancel($record))
                    ->form(fn (JadwalTranslok $record): array => [
                        Forms\Components\DatePicker::make('tanggal_baru')
                            ->label('Tanggal Baru')
                            ->native(false)
                            ->default($record->tanggal?->toDateString())
                            ->minDate($record->kegiatan?->tgl_awal_perjadin)
                            ->maxDate($record->kegiatan?->tgl_akhir_perjadin)
                            ->disabledDates(function () use ($record): array {
                                $nip = $record->alokasiTranslok?->nip;
                                $disabled = $nip ? Penugasan::getDisabledDates([$nip]) : [];
                                $jenisSurat = $record->penugasan->jenis_surat_tugas
                                    ?? $record->kegiatan->jenis_surat_tugas_default
                                    ?? Constants::PERJALAN_DINAS_DALAM_KOTA;

                                return $jenisSurat === Constants::NON_SPPD
                                    ? $disabled
                                    : array_merge($disabled, TanggalMerah::getLiburDates());
                            })
                            ->required(),
                    ])
                    ->action(function (JadwalTranslok $record, array $data): void {
                        $user = auth()->user();
                        if (! $user) {
                            return;
                        }

                        try {
                            app(TranslokScheduleService::class)->rescheduleSchedule($record, (string) $data['tanggal_baru'], $user);
                            Notification::make()
                                ->title('Tanggal Translok Diperbarui')
                                ->success()
                                ->send();
                        } catch (\Throwable $e) {
                            Notification::make()
                                ->title('Gagal Mengubah Tanggal')
                                ->body($e->getMessage())
                                ->danger()
                                ->persistent()
                                ->send();
                        }
                    }),

                Action::make('batalkan_jadwal')
                    ->label('Batalkan')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->visible(fn (JadwalTranslok $record): bool => TranslokScheduleService::canManageSchedule(auth()->user(), $record)
                        && TranslokScheduleService::canRescheduleOrCancel($record))
                    ->requiresConfirmation()
                    ->modalHeading('Batalkan Jadwal Translok Ini?')
                    ->modalDescription('Baris jadwal akan dihapus dan ST 1 hari terkait (jika masih menunggu approval/revisi) akan dibatalkan sehingga kuota kembali tersedia.')
                    ->action(function (JadwalTranslok $record): void {
                        $user = auth()->user();
                        if (! $user) {
                            return;
                        }

                        try {
                            app(TranslokScheduleService::class)->cancelSchedule($record, $user);
                            Notification::make()
                                ->title('Jadwal Translok Dibatalkan')
                                ->success()
                                ->send();
                        } catch (\Throwable $e) {
                            Notification::make()
                                ->title('Gagal Membatalkan Jadwal')
                                ->body($e->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),

                Action::make('buka_laporan')
                    ->label('Laporan & Foto')
                    ->icon('heroicon-o-clipboard-document-check')
                    ->color('info')
                    ->visible(fn (JadwalTranslok $record): bool => $record->penugasan?->surat_tugas_id !== null)
                    ->url(fn (JadwalTranslok $record): string => url("/a/laporan-perjadin/{$record->penugasan_id}"))
                    ->openUrlInNewTab(),

                Action::make('ingatkan_sekarang')
                    ->label('Ingatkan')
                    ->icon('heroicon-o-bell-alert')
                    ->color('warning')
                    ->visible(fn (JadwalTranslok $record): bool => ! $record->sudah_dikumpulkan && TranslokReminderService::canNudge(auth()->user(), $record->kegiatan))
                    ->requiresConfirmation()
                    ->modalHeading('Kirim Pengingat WhatsApp ke Petugas Ini?')
                    ->action(function (JadwalTranslok $record): void {
                        $user = auth()->user();
                        if (! $user) {
                            return;
                        }

                        try {
                            $ok = app(TranslokReminderService::class)->nudgeJadwal($record, $user);
                            Notification::make()
                                ->title($ok ? 'Pengingat WhatsApp Terkirim' : 'Pengingat Tidak Terkirim (Cek Pengaturan/WA)')
                                ->color($ok ? 'success' : 'warning')
                                ->send();
                        } catch (\Illuminate\Validation\ValidationException $e) {
                            Notification::make()
                                ->title('Pengingat Ditolak')
                                ->body($e->getMessage())
                                ->warning()
                                ->send();
                        }
                    }),

                Action::make('tandai_visum_dicap')
                    ->label('Visum Dicap')
                    ->icon('heroicon-o-check-circle')
                    ->color('info')
                    ->visible(function (JadwalTranslok $record): bool {
                        if ($record->sudah_dikumpulkan || $record->visum_dicap_at !== null) {
                            return false;
                        }

                        $jenis = $record->penugasan->jenis_surat_tugas
                            ?? $record->kegiatan->jenis_surat_tugas_default
                            ?? Constants::PERJALAN_DINAS_DALAM_KOTA;

                        return TranslokDeepLinkService::requiresVisum($jenis, $record->kegiatan?->has_translok)
                            && TranslokScheduleService::canManageSchedule(auth()->user(), $record);
                    })
                    ->requiresConfirmation()
                    ->modalHeading('Tandai Lembar Visum Sudah Dicap?')
                    ->action(function (JadwalTranslok $record): void {
                        $user = auth()->user();
                        if (! $user) {
                            return;
                        }

                        try {
                            app(TranslokScheduleService::class)->markVisumStamped($record, $user);
                            Notification::make()
                                ->title('Status Visum Dicap Tersimpan')
                                ->success()
                                ->send();
                        } catch (\Illuminate\Validation\ValidationException $e) {
                            Notification::make()
                                ->title('Gagal Memperbarui Status Visum')
                                ->body($e->getMessage())
                                ->danger()
                                ->send();
                        }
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
                    ->visible(fn (JadwalTranslok $record): bool => $record->isOverdueDeadline() && $record->penugasan_id !== null)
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
