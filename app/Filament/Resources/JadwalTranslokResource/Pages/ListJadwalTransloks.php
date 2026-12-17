<?php

namespace App\Filament\Resources\JadwalTranslokResource\Pages;

use App\Filament\Resources\JadwalTranslokResource;
use App\Filament\Support\TranslokLocationForm;
use App\Models\AlokasiTranslok;
use App\Models\JadwalTranslok;
use App\Services\SuratTugas\TranslokScheduleService;
use App\Supports\Constants;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Database\Eloquent\Builder;

class ListJadwalTransloks extends ListRecords
{
    protected static string $resource = JadwalTranslokResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('isi_jadwal_saya')
                ->label('Isi Jadwal & Ajukan Translok')
                ->icon('heroicon-o-calendar-days')
                ->color('primary')
                ->form([
                    Select::make('alokasi_translok_id')
                        ->label('Pilih Tugas Kegiatan (Kuota Translok)')
                        ->required()
                        ->live()
                        ->searchable()
                        ->options(function (): array {
                            $user = auth()->user();
                            $nip = $user?->pegawai?->nip;

                            $query = AlokasiTranslok::query()
                                ->with(['kegiatan', 'pegawai'])
                                ->withCount('jadwalTransloks')
                                ->where('jenis_petugas', AlokasiTranslok::JENIS_PEGAWAI)
                                ->whereHas('kegiatan', fn (Builder $q) => $q->where('has_translok', true));

                            if (! $user?->hasRole('super_admin')) {
                                if (! $nip) {
                                    return [];
                                }
                                $query->where('nip', $nip);
                            }

                            return $query->get()
                                ->filter(fn (AlokasiTranslok $a): bool => (int) ($a->jadwal_transloks_count ?? 0) < $a->kuota_translok)
                                ->mapWithKeys(function (AlokasiTranslok $a): array {
                                    $terisi = (int) ($a->jadwal_transloks_count ?? 0);
                                    $sisa = max(0, $a->kuota_translok - $terisi);
                                    $kegNama = $a->kegiatan->nama ?? $a->kegiatan_id;
                                    $pegNama = $a->pegawai->nama ?? $a->nip;

                                    return [$a->id => "{$kegNama} — {$pegNama} (Sisa: {$sisa}/{$a->kuota_translok} kali)"];
                                })
                                ->toArray();
                        }),

                    Placeholder::make('info_level_lokasi')
                        ->label('Ketentuan PJ Kegiatan')
                        ->visible(fn (Get $get): bool => ! empty($get('alokasi_translok_id')))
                        ->content(function (Get $get): string {
                            $alokasi = AlokasiTranslok::with('kegiatan')->withCount('jadwalTransloks')->find($get('alokasi_translok_id'));
                            if (! $alokasi || ! $alokasi->kegiatan) {
                                return '-';
                            }
                            $keg = $alokasi->kegiatan;
                            $levelLabel = Constants::LEVEL_PENUGASAN_OPTIONS[$keg->level_lokasi_pegawai ?? Constants::LEVEL_PENUGASAN_DESA_KELURAHAN] ?? '-';
                            $terisi = (int) ($alokasi->jadwal_transloks_count ?? 0);
                            $sisa = max(0, $alokasi->kuota_translok - $terisi);

                            return "Level Lokasi: {$levelLabel} | Sisa Kuota: {$sisa} kali | Tanggal berurutan otomatis digabung menjadi 1 ST, tanggal terpisah dipecah menjadi ST tersendiri.";
                        }),

                    Repeater::make('items')
                        ->label('Daftar Tanggal & Lokasi Ke Lapangan')
                        ->visible(fn (Get $get): bool => ! empty($get('alokasi_translok_id')))
                        ->schema([
                            DatePicker::make('tanggal')
                                ->label('Tanggal Ke Lapangan')
                                ->native(false)
                                ->required()
                                ->helperText('Boleh tanggal rencana ke depan atau tanggal yang sudah lewat jika turun lapangan lebih dulu.'),

                            Select::make('transportasi')
                                ->label('Moda Transportasi')
                                ->options(Constants::JENIS_TRANSPORTASI_OPTIONS)
                                ->default(Constants::TRANSPORTASI_KENDARAAN_PRIBADI)
                                ->required(),

                            ...TranslokLocationForm::make(
                                'lokasi_tujuan',
                                null,
                                'alokasi_translok_id',
                                function (Get $get): ?string {
                                    $alokasiId = $get('alokasi_translok_id')
                                        ?? $get('../../alokasi_translok_id')
                                        ?? $get('../../../../alokasi_translok_id');

                                    if (! $alokasiId) {
                                        return null;
                                    }

                                    return AlokasiTranslok::with('kegiatan')
                                        ->find($alokasiId)?->kegiatan->level_lokasi_pegawai
                                        ?? Constants::LEVEL_PENUGASAN_DESA_KELURAHAN;
                                }
                            ),

                            FileUpload::make('foto_path')
                                ->label('Foto Lapangan (Opsional — isi sekarang jika sudah turun lapangan)')
                                ->image()
                                ->disk('public')
                                ->directory('translok-foto'),

                            DateTimePicker::make('foto_taken_at')
                                ->label('Timestamp Foto (Opsional)')
                                ->default(now()),

                            TextInput::make('foto_latitude')
                                ->label('Latitude GPS (Opsional)')
                                ->numeric(),

                            TextInput::make('foto_longitude')
                                ->label('Longitude GPS (Opsional)')
                                ->numeric(),

                            Textarea::make('catatan_lapangan')
                                ->label('Catatan Lapangan (Opsional)')
                                ->rows(2),
                        ])
                        ->defaultItems(1)
                        ->minItems(1)
                        ->addActionLabel('Tambah Tanggal Translok Lainnya')
                        ->columnSpanFull(),
                ])
                ->action(function (array $data): void {
                    $alokasi = AlokasiTranslok::with('kegiatan')->find($data['alokasi_translok_id'] ?? null);
                    if (! $alokasi) {
                        Notification::make()->title('Alokasi tidak ditemukan')->danger()->send();

                        return;
                    }

                    $items = array_map(function (array $item) use ($alokasi): array {
                        unset($item['__parent_level_lokasi']);
                        $item['level_lokasi'] = $alokasi->kegiatan->level_lokasi_pegawai ?? Constants::LEVEL_PENUGASAN_DESA_KELURAHAN;

                        return $item;
                    }, (array) ($data['items'] ?? []));

                    try {
                        $res = app(TranslokScheduleService::class)->submitPegawaiSchedules(
                            $alokasi,
                            $items,
                            auth()->user()?->pegawai?->nip
                        );

                        Notification::make()
                            ->title('Jadwal & Surat Tugas Otomatis Diajukan')
                            ->body("{$res['jadwals_saved']} tanggal tersimpan dan {$res['st_created']} pengajuan Surat Tugas berhasil dibuat (mengikuti alur approval normal).")
                            ->success()
                            ->send();
                    } catch (\Throwable $e) {
                        Notification::make()
                            ->title('Gagal Mengajukan Jadwal Translok')
                            ->body($e->getMessage())
                            ->danger()
                            ->persistent()
                            ->send();
                    }
                }),
        ];
    }

    public function getTabs(): array
    {
        $nip = auth()->user()?->pegawai?->nip;

        $tabs = [
            'belum_dikumpulkan' => Tab::make('Belum Dikumpulkan (Terlama)')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('sudah_dikumpulkan', false)->orderBy('tanggal', 'asc'))
                ->badge(JadwalTranslok::query()->where('sudah_dikumpulkan', false)->count())
                ->badgeColor('warning')
                ->icon('heroicon-o-clock'),
        ];

        if ($nip) {
            $tabs['tugas_saya'] = Tab::make('Tugas Translok Saya')
                ->modifyQueryUsing(fn (Builder $query) => $query->whereHas('alokasiTranslok', fn (Builder $q) => $q->where('nip', $nip)))
                ->badge(JadwalTranslok::query()->whereHas('alokasiTranslok', fn (Builder $q) => $q->where('nip', $nip))->count())
                ->icon('heroicon-o-user');
        }

        $tabs['sudah_dikumpulkan'] = Tab::make('Sudah Dikumpulkan')
            ->modifyQueryUsing(fn (Builder $query) => $query->where('sudah_dikumpulkan', true)->orderByDesc('dikumpulkan_at'))
            ->badge(JadwalTranslok::query()->where('sudah_dikumpulkan', true)->count())
            ->badgeColor('success')
            ->icon('heroicon-o-check-circle');

        $tabs['semua'] = Tab::make('Semua Jadwal');

        return $tabs;
    }
}
