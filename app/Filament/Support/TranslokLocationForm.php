<?php

namespace App\Filament\Support;

use App\Models\MasterSls;
use App\Supports\Constants;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;

class TranslokLocationForm
{
    /**
     * Skema input lokasi dinamis yang mendukung multi-lokasi lintas kecamatan.
     *
     * @return array<int, \Filament\Schemas\Components\Component>
     */
    public static function make(
        string $name = 'lokasi_tujuan',
        ?string $fixedLevel = null,
        string $levelField = 'level_lokasi',
        ?\Closure $customLevelResolver = null
    ): array {
        $resolveLevel = $customLevelResolver ?? static function (Get $get) use ($fixedLevel, $levelField): ?string {
            if ($fixedLevel !== null) {
                return $fixedLevel;
            }

            $val = $get($levelField)
                ?? $get("../../{$levelField}")
                ?? $get("../../../../{$levelField}");

            return $val ? (string) $val : null;
        };

        return [
            Repeater::make($name)
                ->label('Lokasi Penugasan (Bisa lebih dari 1 lokasi / lintas kecamatan)')
                ->schema([
                    // Level Desa/Kelurahan: pilih Kecamatan -> pilih banyak Desa di Kecamatan tersebut
                    Select::make('kec_filter')
                        ->label('Kecamatan')
                        ->searchable()
                        ->preload()
                        ->options(fn (): array => MasterSls::query()->distinct()->orderBy('kecamatan')->pluck('kecamatan', 'kec_id')->all())
                        ->live()
                        ->afterStateUpdated(fn (Set $set) => $set('desa_kel_ids', []))
                        ->visible(fn (Get $get): bool => $resolveLevel($get) === Constants::LEVEL_PENUGASAN_DESA_KELURAHAN),

                    Select::make('desa_kel_ids')
                        ->label('Desa / Kelurahan')
                        ->multiple()
                        ->searchable()
                        ->options(function (Get $get): array {
                            $kecId = $get('kec_filter');
                            $query = MasterSls::query()->distinct();
                            if ($kecId) {
                                $query->where('kec_id', $kecId);
                            }

                            return $query->orderBy('desa_kel')
                                ->get(['desa_kel_id', 'desa_kel', 'kecamatan'])
                                ->mapWithKeys(fn ($row): array => [
                                    $row->desa_kel_id => "{$row->desa_kel} ({$row->kecamatan})",
                                ])
                                ->all();
                        })
                        ->visible(fn (Get $get): bool => $resolveLevel($get) === Constants::LEVEL_PENUGASAN_DESA_KELURAHAN)
                        ->required(fn (Get $get): bool => $resolveLevel($get) === Constants::LEVEL_PENUGASAN_DESA_KELURAHAN),

                    // Level Kecamatan: pilih satu atau banyak Kecamatan
                    Select::make('kecamatan_ids')
                        ->label('Kecamatan Tujuan')
                        ->multiple()
                        ->searchable()
                        ->options(fn (): array => MasterSls::query()->distinct()->orderBy('kecamatan')->pluck('kecamatan', 'kec_id')->all())
                        ->visible(fn (Get $get): bool => $resolveLevel($get) === Constants::LEVEL_PENUGASAN_KECAMATAN)
                        ->required(fn (Get $get): bool => $resolveLevel($get) === Constants::LEVEL_PENUGASAN_KECAMATAN),

                    // Level Kabupaten/Kota
                    Select::make('kabkot_ids')
                        ->label('Kabupaten / Kota Tujuan')
                        ->multiple()
                        ->searchable()
                        ->options(fn (): array => MasterSls::query()->distinct()->orderBy('kabkot')->pluck('kabkot', 'kabkot_id')->all())
                        ->visible(fn (Get $get): bool => $resolveLevel($get) === Constants::LEVEL_PENUGASAN_KABUPATEN_KOTA)
                        ->required(fn (Get $get): bool => $resolveLevel($get) === Constants::LEVEL_PENUGASAN_KABUPATEN_KOTA),

                    // Level Nama Tempat
                    TextInput::make('nama_tempat')
                        ->label('Nama Tempat / Instansi Tujuan')
                        ->placeholder('Contoh: BPS Provinsi Kalbar / Kantor Camat')
                        ->maxLength(255)
                        ->visible(fn (Get $get): bool => $resolveLevel($get) === Constants::LEVEL_PENUGASAN_NAMA_TEMPAT)
                        ->required(fn (Get $get): bool => $resolveLevel($get) === Constants::LEVEL_PENUGASAN_NAMA_TEMPAT),
                ])
                ->defaultItems(1)
                ->minItems(1)
                ->addActionLabel('Tambah Baris Lokasi / Kecamatan Lain')
                ->visible(fn (Get $get): bool => in_array($resolveLevel($get), [
                    Constants::LEVEL_PENUGASAN_DESA_KELURAHAN,
                    Constants::LEVEL_PENUGASAN_KECAMATAN,
                    Constants::LEVEL_PENUGASAN_KABUPATEN_KOTA,
                    Constants::LEVEL_PENUGASAN_NAMA_TEMPAT,
                ], true))
                ->columnSpanFull(),
        ];
    }
}
