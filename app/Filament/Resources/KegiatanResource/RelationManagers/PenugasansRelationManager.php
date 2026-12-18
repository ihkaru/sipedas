<?php

namespace App\Filament\Resources\KegiatanResource\RelationManagers;

use App\Filament\Resources\KegiatanResource;
use App\Filament\Support\SuratTugasBersamaAction;
use App\Models\Kegiatan;
use App\Models\Penugasan;
use App\Supports\Constants;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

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
