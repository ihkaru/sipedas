<?php

namespace App\Filament\Resources\JadwalTranslokResource\Pages;

use App\Filament\Resources\JadwalTranslokResource;
use App\Filament\Support\TranslokLocationForm;
use App\Models\AlokasiTranslok;
use App\Models\JadwalTranslok;
use App\Models\Penugasan;
use App\Services\SuratTugas\TranslokScheduleService;
use App\Supports\Constants;
use App\Supports\TanggalMerah;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Database\Eloquent\Builder;

class ListJadwalTransloks extends ListRecords
{
    protected static string $resource = JadwalTranslokResource::class;

    public function getSubheading(): ?string
    {
        $nip = auth()->user()?->pegawai?->nip;
        if (empty($nip)) {
            return null;
        }

        $summary = app(TranslokScheduleService::class)->getPersonalSummary($nip);
        $parts = [];

        if ($summary['incomplete_slots'] > 0) {
            $parts[] = "Sisa {$summary['incomplete_slots']} tanggal translok belum dijadwalkan pada {$summary['incomplete_kegiatan']} kegiatan aktif";
        }
        if ($summary['uncollected_overdue'] > 0) {
            $parts[] = "{$summary['uncollected_overdue']} berkas translok (>H+7) belum ditandai Sudah Dikumpulkan";
        }

        return ! empty($parts) ? '⚠️ Pengingat Anda: ' . implode(' | ', $parts) : null;
    }

    protected function getHeaderActions(): array
    {
        $nip = auth()->user()?->pegawai?->nip;
        $personalSummary = app(TranslokScheduleService::class)->getPersonalSummary($nip);

        return [
            Action::make('isi_jadwal_saya')
                ->label('Isi Jadwal & Ajukan Translok')
                ->icon('heroicon-o-calendar-days')
                ->color('primary')
                ->badge($personalSummary['incomplete_slots'] > 0 ? (string) $personalSummary['incomplete_slots'] : null)
                ->badgeColor('warning')
                ->form([
                    Select::make('alokasi_translok_id')
                        ->label('Pilih Tugas Kegiatan (Kuota Translok)')
                        ->required()
                        ->live()
                        ->searchable()
                        ->options(function (): array {
                            $user = auth()->user();
                            $nip = $user?->pegawai?->nip;
                            $today = now()->toDateString();

                            $query = AlokasiTranslok::query()
                                ->with(['kegiatan', 'pegawai'])
                                ->withCount(['jadwalTransloks' => fn (Builder $q) => JadwalTranslok::applyActiveFilter($q)])
                                ->where('jenis_petugas', AlokasiTranslok::JENIS_PEGAWAI)
                                ->whereHas('kegiatan', function (Builder $q) use ($today): void {
                                    $q->where('has_translok', true)
                                        ->where(function (Builder $dq) use ($today): void {
                                            $dq->whereNull('tgl_akhir_perjadin')
                                                ->orWhereDate('tgl_akhir_perjadin', '>=', $today);
                                        });
                                });

                            if (! $user?->hasAnyRole(['super_admin', 'operator_umum'])) {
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
                            $alokasi = AlokasiTranslok::with('kegiatan')
                                ->withCount(['jadwalTransloks' => fn (Builder $q) => JadwalTranslok::applyActiveFilter($q)])
                                ->find($get('alokasi_translok_id'));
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
                                ->minDate(function (Get $get): ?string {
                                    $alokasiId = $get('../../alokasi_translok_id') ?? $get('../../../../alokasi_translok_id');

                                    return $alokasiId ? AlokasiTranslok::with('kegiatan')->find($alokasiId)?->kegiatan?->tgl_awal_perjadin : null;
                                })
                                ->maxDate(function (Get $get): ?string {
                                    $alokasiId = $get('../../alokasi_translok_id') ?? $get('../../../../alokasi_translok_id');

                                    return $alokasiId ? AlokasiTranslok::with('kegiatan')->find($alokasiId)?->kegiatan?->tgl_akhir_perjadin : null;
                                })
                                ->disabledDates(function (Get $get): array {
                                    $alokasiId = $get('../../alokasi_translok_id') ?? $get('../../../../alokasi_translok_id');
                                    if (! $alokasiId) {
                                        return [];
                                    }

                                    $alokasi = AlokasiTranslok::with('kegiatan')->find($alokasiId);
                                    if (! $alokasi || empty($alokasi->nip)) {
                                        return [];
                                    }

                                    $disabled = Penugasan::getDisabledDates([$alokasi->nip]);
                                    $jenisSurat = $alokasi->kegiatan->jenis_surat_tugas_default ?? Constants::PERJALAN_DINAS_DALAM_KOTA;

                                    return $jenisSurat === Constants::NON_SPPD
                                        ? $disabled
                                        : array_merge($disabled, TanggalMerah::getLiburDates());
                                })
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
                        ])
                        ->helperText('Foto dokumentasi & catatan lapangan diunggah melalui halaman Laporan Perjadin (atau PWA) setelah ST terbit.')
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

                    if (! TranslokScheduleService::canSubmitForAlokasi(auth()->user(), $alokasi)) {
                        Notification::make()
                            ->title('Akses Ditolak')
                            ->body('Anda hanya dapat mengajukan jadwal untuk alokasi translok milik Anda sendiri.')
                            ->danger()
                            ->send();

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
        $baseQuery = JadwalTranslokResource::getEloquentQuery();

        $tabs = [
            'belum_dikumpulkan' => Tab::make('Belum Dikumpulkan (Terlama)')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('sudah_dikumpulkan', false)->orderBy('tanggal', 'asc'))
                ->badge((clone $baseQuery)->where('sudah_dikumpulkan', false)->count())
                ->badgeColor('warning')
                ->icon('heroicon-o-clock'),
        ];

        if ($nip) {
            $tabs['tugas_saya'] = Tab::make('Tugas Translok Saya')
                ->modifyQueryUsing(fn (Builder $query) => $query->whereHas('alokasiTranslok', fn (Builder $q) => $q->where('nip', $nip)))
                ->badge((clone $baseQuery)->whereHas('alokasiTranslok', fn (Builder $q) => $q->where('nip', $nip))->count())
                ->icon('heroicon-o-user');
        }

        $tabs['sudah_dikumpulkan'] = Tab::make('Sudah Dikumpulkan')
            ->modifyQueryUsing(fn (Builder $query) => $query->where('sudah_dikumpulkan', true)->orderByDesc('dikumpulkan_at'))
            ->badge((clone $baseQuery)->where('sudah_dikumpulkan', true)->count())
            ->badgeColor('success')
            ->icon('heroicon-o-check-circle');

        $tabs['semua'] = Tab::make('Semua Jadwal');

        return $tabs;
    }
}
