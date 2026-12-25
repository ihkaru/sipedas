<?php

namespace App\Filament\Resources\KegiatanResource\RelationManagers;

use App\Filament\Resources\KegiatanResource;
use App\Filament\Support\SuratTugasBersamaAction;
use App\Models\Kegiatan;
use App\Models\Penugasan;
use App\Services\SuratTugas\SuratTugasService;
use App\Supports\Constants;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class PenugasansRelationManager extends RelationManager
{
    protected static string $relationship = 'penugasans';

    protected static ?string $title = 'Surat Tugas';

    private function getKegiatanOwner(): Kegiatan
    {
        /** @var Kegiatan $kegiatan */
        $kegiatan = $this->getOwnerRecord();

        return $kegiatan;
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('id')
            ->defaultSort('penugasans.created_at', 'desc')
            ->paginated([10, 25, 50, 100])
            ->defaultPaginationPageOption(25)
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->with(['riwayatPengajuan', 'pegawai', 'mitra', 'suratTugas', 'satuSurat.riwayatPengajuan'])
                ->withCount('satuGrupPengajuan'))
            ->columns([
                Tables\Columns\TextColumn::make('tertugas')
                    ->label('Tertugas')
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        return $query->where(function (Builder $q) use ($search) {
                            $q->whereHas('pegawai', fn (Builder $p) => $p->where('nama', 'like', "%{$search}%")->orWhere('nip', 'like', "%{$search}%"))
                                ->orWhereHas('mitra', fn (Builder $m) => $m->where('nama_1', 'like', "%{$search}%")->orWhere('id_sobat', 'like', "%{$search}%"));
                        });
                    }),
                Tables\Columns\TextColumn::make('jenisPetugas')
                    ->label('Pegawai/Mitra')
                    ->description(function (Penugasan $record): ?string {
                        $count = (int) ($record->getAttribute('satu_grup_pengajuan_count') ?? 0);

                        return $count > 1 ? "ST Bersama ({$count} org)" : null;
                    }),
                Tables\Columns\TextColumn::make('tgl_perjadin')
                    ->label('Tanggal Perjadin')
                    ->badge()
                    ->sortable(['tgl_mulai_tugas', 'tgl_akhir_tugas']),
                Tables\Columns\TextColumn::make('suratTugas.nomor_surat_tugas')
                    ->label('Nomor ST')
                    ->placeholder('-'),
                Tables\Columns\TextColumn::make('riwayatPengajuan.last_status')
                    ->label('Status')
                    ->badge()
                    ->color(fn (?string $state): string => match ($state) {
                        'Dikirim' => 'primary',
                        'Disetujui', 'Dicetak', 'Dikumpulkan', 'Dicairkan' => 'success',
                        'Perlu Revisi' => 'warning',
                        'Dibatalkan', 'Ditolak' => 'danger',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('created_at')
                    ->label('Dibuat Pada')
                    ->dateTime('d M Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->headerActions([
                SuratTugasBersamaAction::make(
                    fn (): Kegiatan => $this->getKegiatanOwner(),
                    fn (): bool => KegiatanResource::canEdit($this->getKegiatanOwner())
                ),
            ])
            ->actions([
                Action::make('pdf')
                    ->label(fn (Penugasan $record): string => self::approvedGroupCount($record) > 1 ? 'PDF Bersama' : 'PDF')
                    ->color('success')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->visible(fn (Penugasan $record): bool => in_array($record->riwayatPengajuan?->status, [
                        Constants::STATUS_PENGAJUAN_DISETUJUI,
                        Constants::STATUS_PENGAJUAN_DICETAK,
                        Constants::STATUS_PENGAJUAN_DIKUMPULKAN,
                        Constants::STATUS_PENGAJUAN_DICAIRKAN,
                    ], true))
                    ->url(fn (Penugasan $record): string => self::approvedGroupCount($record) > 1
                        ? route('cetak.penugasan-bersama', ['id' => $record->id])
                        : route('cetak.penugasan', ['id' => $record->id]))
                    ->openUrlInNewTab(),
                Action::make('batalkan_st')
                    ->label('Batalkan ST')
                    ->color('danger')
                    ->icon('heroicon-o-x-circle')
                    ->visible(fn (Penugasan $record): bool => $record->canBatalkan(true))
                    ->requiresConfirmation()
                    ->modalHeading(fn (Penugasan $record): string => "Batalkan ST untuk {$record->tertugas}?")
                    ->modalDescription(function (Penugasan $record): string {
                        $nomor = $record->suratTugas->nomor_surat_tugas ?? "ST #{$record->id}";
                        $isGroup = self::approvedGroupCount($record) > 1;
                        $impact = $isGroup
                            ? 'Hanya baris peserta ini yang dilepas dari ST Bersama; anggota lain tetap aktif.'
                            : "Nomor {$nomor} ikut dihapus karena tidak dipakai anggota lain.";

                        return "Dampak: kuota dan jadwal tanggal akan otomatis bebas kembali. {$impact} Hanya lakukan jika belum dikumpulkan/dicairkan.";
                    })
                    ->modalSubmitActionLabel('Ya, Batalkan ST')
                    ->action(function (Penugasan $record): void {
                        $nama = (string) $record->tertugas;
                        $ok = app(SuratTugasService::class)->batalkan($record, true);

                        Notification::make()
                            ->title($ok ? "ST {$nama} dibatalkan" : 'Gagal membatalkan ST')
                            ->body($ok
                                ? 'Kuota dan jadwal tanggal sudah kembali tersedia.'
                                : 'Periksa hak akses atau status ST saat ini (ST yang sudah dikumpulkan/dicairkan tidak dapat dibatalkan).')
                            ->color($ok ? 'success' : 'danger')
                            ->send();
                    }),
            ])
            ->bulkActions([
                BulkActionGroup::make([
                    BulkAction::make('batalkan_st_terpilih')
                        ->label('Batalkan ST Terpilih')
                        ->color('danger')
                        ->icon('heroicon-o-x-circle')
                        ->requiresConfirmation()
                        ->modalHeading('Batalkan ST yang Dipilih?')
                        ->modalDescription('Hanya ST yang belum dikumpulkan/dicairkan dan sesuai hak akses Anda yang akan dibatalkan. Kuota dan jadwal tanggal otomatis bebas kembali.')
                        ->modalSubmitActionLabel('Ya, Batalkan Terpilih')
                        ->action(function (Collection $records): void {
                            $cancelled = 0;
                            $skipped = 0;
                            $svc = app(SuratTugasService::class);

                            foreach ($records as $record) {
                                /** @var Penugasan $record */
                                if (! $record->canBatalkan(true)) {
                                    $skipped++;

                                    continue;
                                }

                                if ($svc->batalkan($record, true)) {
                                    $cancelled++;
                                } else {
                                    $skipped++;
                                }
                            }

                            $body = "Dibatalkan: {$cancelled} ST.";
                            if ($skipped > 0) {
                                $body .= " Dilewati (sudah dikumpulkan/dicairkan atau tidak berhak): {$skipped}.";
                            }

                            Notification::make()
                                ->title('Pembatalan massal selesai')
                                ->body($body)
                                ->color($cancelled > 0 ? ($skipped > 0 ? 'warning' : 'success') : 'danger')
                                ->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                ]),
            ]);
    }

    private static function approvedGroupCount(Penugasan $record): int
    {
        if (! $record->surat_tugas_id) {
            return 0;
        }

        if ($record->relationLoaded('satuSurat')) {
            return $record->satuSurat->filter(fn ($p): bool => $p instanceof Penugasan && in_array($p->riwayatPengajuan?->status, [
                Constants::STATUS_PENGAJUAN_DISETUJUI,
                Constants::STATUS_PENGAJUAN_DICETAK,
                Constants::STATUS_PENGAJUAN_DIKUMPULKAN,
                Constants::STATUS_PENGAJUAN_DICAIRKAN,
            ], true))->count();
        }

        return $record->isSuratTugasBersama() ? 2 : 1;
    }
}
