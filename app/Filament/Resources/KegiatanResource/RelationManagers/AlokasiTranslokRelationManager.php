<?php

namespace App\Filament\Resources\KegiatanResource\RelationManagers;

use App\Filament\Resources\KegiatanResource;
use App\Filament\Support\SuratTugasBersamaAction;
use App\Filament\Support\TranslokLocationForm;
use App\Filament\Support\TranslokMatrixActions;
use App\Models\AlokasiTranslok;
use App\Models\JadwalTranslok;
use App\Models\Kegiatan;
use App\Models\Mitra;
use App\Models\Pegawai;
use App\Models\Setting;
use App\Services\SuratTugas\TranslokQuotaService;
use App\Services\SuratTugas\TranslokScheduleService;
use App\Services\TranslokReminderService;
use App\Supports\Constants;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AlokasiTranslokRelationManager extends RelationManager
{
    protected static string $relationship = 'alokasiTransloks';

    protected static ?string $title = 'Daftar Peserta & Jatah Translok';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $ownerRecord instanceof Kegiatan && $ownerRecord->has_translok === true;
    }

    private function canEditMatrix(): bool
    {
        return KegiatanResource::canEdit($this->getOwnerRecord());
    }

    private function getKegiatanOwner(): Kegiatan
    {
        /** @var Kegiatan $kegiatan */
        $kegiatan = $this->getOwnerRecord();

        return $kegiatan;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->schema([
            Forms\Components\Select::make('peran')
                ->label('Peran')
                ->options(AlokasiTranslok::PERAN_OPTIONS)
                ->required(),
            Forms\Components\TextInput::make('kuota_translok')
                ->label('Jumlah Kali Translok (Kuota)')
                ->numeric()
                ->minValue(1)
                ->required(),
            Forms\Components\Select::make('level_lokasi_mitra')
                ->label('Level Lokasi Penugasan (Khusus Mitra)')
                ->options([
                    Constants::LEVEL_PENUGASAN_DESA_KELURAHAN => 'Level Desa / Kelurahan',
                    Constants::LEVEL_PENUGASAN_KECAMATAN => 'Level Kecamatan',
                    Constants::LEVEL_PENUGASAN_KABUPATEN_KOTA => 'Level Kabupaten / Kota',
                    Constants::LEVEL_PENUGASAN_NAMA_TEMPAT => 'Level Nama Tempat',
                    Constants::LEVEL_PENUGASAN_TANPA_LOKASI => 'Tanpa Lokasi Tujuan',
                ])
                ->live()
                ->visible(fn (?AlokasiTranslok $record): bool => $record?->jenis_petugas === AlokasiTranslok::JENIS_MITRA),
            ...TranslokLocationForm::make('lokasi_penugasan', null, 'level_lokasi_mitra'),
            Forms\Components\Textarea::make('catatan')
                ->label('Catatan')
                ->rows(2)
                ->columnSpanFull(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('id')
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->with(['pegawai', 'mitra', 'kegiatan', 'penugasanMitra.riwayatPengajuan'])
                ->withCount(['jadwalTransloks' => fn (Builder $jq) => JadwalTranslok::applyActiveFilter($jq)]))
            ->columns([
                Tables\Columns\TextColumn::make('nama_petugas')
                    ->label('Nama Petugas')
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        return $query->where(function (Builder $q) use ($search) {
                            $q->whereHas('pegawai', fn (Builder $p) => $p->where('nama', 'like', "%{$search}%"))
                                ->orWhereHas('mitra', fn (Builder $m) => $m->where('nama_1', 'like', "%{$search}%"))
                                ->orWhere('nip', 'like', "%{$search}%")
                                ->orWhere('id_sobat', 'like', "%{$search}%");
                        });
                    }),
                Tables\Columns\TextColumn::make('kode_petugas')
                    ->label('NIP / ID Sobat')
                    ->copyable(),
                Tables\Columns\TextColumn::make('jenis_petugas')
                    ->label('Jenis')
                    ->badge()
                    ->color(fn (string $state): string => $state === AlokasiTranslok::JENIS_PEGAWAI ? 'primary' : 'info'),
                Tables\Columns\SelectColumn::make('peran')
                    ->label('Peran')
                    ->options(AlokasiTranslok::PERAN_OPTIONS)
                    ->selectablePlaceholder(false)
                    ->rules(['required', Rule::in(array_keys(AlokasiTranslok::PERAN_OPTIONS))])
                    ->disabled(fn (): bool => ! $this->canEditMatrix())
                    ->extraInputAttributes(['style' => 'min-width: 8.5rem;']),
                Tables\Columns\TextInputColumn::make('kuota_translok')
                    ->label('Jatah Translok')
                    ->type('number')
                    ->inputMode('numeric')
                    ->step(1)
                    ->sortable()
                    ->disabled(fn (): bool => ! $this->canEditMatrix())
                    ->rules(function (AlokasiTranslok $record): array {
                        $filledCount = (int) ($record->getAttribute('jadwal_transloks_count')
                            ?? JadwalTranslok::applyActiveFilter($record->jadwalTransloks()->getQuery())->count());

                        return ['required', 'integer', 'min:'.max(1, $filledCount), 'max:365'];
                    })
                    ->validationMessages([
                        'min' => 'Jatah translok tidak boleh kurang dari jadwal yang sudah terisi.',
                    ])
                    ->extraInputAttributes(['min' => 1, 'max' => 365, 'style' => 'width: 5.5rem; text-align: center;'])
                    ->updateStateUsing(function (AlokasiTranslok $record, mixed $state): int {
                        $record->kuota_translok = (int) $state;
                        $record->save();

                        return $record->kuota_translok;
                    }),
                Tables\Columns\TextColumn::make('jadwal_transloks_count')
                    ->label('Jadwal / Status ST')
                    ->badge()
                    ->formatStateUsing(function (int $state, AlokasiTranslok $record): string {
                        if ($record->jenis_petugas !== AlokasiTranslok::JENIS_MITRA) {
                            return "{$state} / {$record->kuota_translok}";
                        }

                        if ($record->penugasan_mitra_id === null || $record->penugasanMitra === null) {
                            return 'Belum Ajukan ST';
                        }

                        $status = (string) ($record->penugasanMitra->riwayatPengajuan->status ?? '');

                        return 'ST: '.(Constants::STATUS_PENGAJUAN_OPTIONS[$status] ?? 'Diajukan');
                    })
                    ->color(function (int $state, AlokasiTranslok $record): string {
                        if ($record->jenis_petugas !== AlokasiTranslok::JENIS_MITRA) {
                            return $state >= $record->kuota_translok ? 'success' : 'warning';
                        }

                        if ($record->penugasan_mitra_id === null || $record->penugasanMitra === null) {
                            return 'warning';
                        }

                        $status = (string) ($record->penugasanMitra->riwayatPengajuan->status ?? '');

                        return match ($status) {
                            Constants::STATUS_PENGAJUAN_DIKIRIM => 'info',
                            Constants::STATUS_PENGAJUAN_PERLU_REVISI => 'warning',
                            Constants::STATUS_PENGAJUAN_DISETUJUI,
                            Constants::STATUS_PENGAJUAN_DICETAK,
                            Constants::STATUS_PENGAJUAN_DIKUMPULKAN,
                            Constants::STATUS_PENGAJUAN_DICAIRKAN => 'success',
                            Constants::STATUS_PENGAJUAN_DITOLAK,
                            Constants::STATUS_PENGAJUAN_DIBATALKAN => 'danger',
                            default => 'info',
                        };
                    }),
                Tables\Columns\TextColumn::make('lokasi_mitra_ringkas')
                    ->label('Lokasi (Mitra)')
                    ->limit(45)
                    ->tooltip(fn (string $state): string => $state)
                    ->placeholder('-'),
                Tables\Columns\TextInputColumn::make('catatan')
                    ->label('Catatan')
                    ->placeholder('Ketik catatan...')
                    ->rules(['nullable', 'string', 'max:500'])
                    ->disabled(fn (): bool => ! $this->canEditMatrix())
                    ->extraInputAttributes(['style' => 'min-width: 10rem;'])
                    ->toggleable(isToggledHiddenByDefault: false),
            ])
            ->paginated([25, 50, 100, 'all'])
            ->defaultPaginationPageOption(50)
            ->filters([
                SelectFilter::make('jenis_petugas')
                    ->label('Jenis Petugas')
                    ->options([
                        AlokasiTranslok::JENIS_PEGAWAI => 'Pegawai Organik',
                        AlokasiTranslok::JENIS_MITRA => 'Mitra Statistik',
                    ]),
            ])
            ->emptyStateIcon('heroicon-o-users')
            ->emptyStateHeading('Belum ada peserta terdaftar')
            ->emptyStateDescription('Klik "Tambah Peserta" untuk memilih Pegawai/Mitra secara manual, atau buka "Impor Cepat" untuk tempel dari Google Sheet/Excel maupun menarik Mitra dari kegiatan utama.')
            ->headerActions([
                Action::make('tambah_alokasi')
                    ->label('Tambah Peserta')
                    ->icon('heroicon-o-user-plus')
                    ->color('primary')
                    ->visible(fn (): bool => $this->canEditMatrix())
                    ->form([
                        Forms\Components\Select::make('jenis_petugas')
                            ->label('Jenis Petugas')
                            ->options([
                                AlokasiTranslok::JENIS_PEGAWAI => 'Pegawai Organik',
                                AlokasiTranslok::JENIS_MITRA => 'Mitra Statistik (PPL/PML)',
                            ])
                            ->default(AlokasiTranslok::JENIS_PEGAWAI)
                            ->live()
                            ->required(),
                        Forms\Components\Select::make('nips')
                            ->label('Pilih Pegawai')
                            ->multiple()
                            ->searchable()
                            ->options(fn (): array => Pegawai::query()->orderBy('nama')->pluck('nama', 'nip')->toArray())
                            ->visible(fn (Get $get): bool => $get('jenis_petugas') === AlokasiTranslok::JENIS_PEGAWAI)
                            ->required(fn (Get $get): bool => $get('jenis_petugas') === AlokasiTranslok::JENIS_PEGAWAI),
                        Forms\Components\Select::make('id_sobats')
                            ->label('Pilih Mitra')
                            ->multiple()
                            ->searchable()
                            ->getSearchResultsUsing(function (string $search): array {
                                return Mitra::query()
                                    ->where(function (Builder $q) use ($search) {
                                        $q->where('nama_1', 'like', "%{$search}%")
                                            ->orWhere('id_sobat', 'like', "%{$search}%");
                                    })
                                    ->limit(50)
                                    ->get()
                                    ->mapWithKeys(fn (Mitra $m): array => [
                                        $m->id_sobat => "({$m->id_sobat}) {$m->nama_1}",
                                    ])
                                    ->toArray();
                            })
                            ->getOptionLabelsUsing(function (array $values): array {
                                return Mitra::query()
                                    ->whereIn('id_sobat', $values)
                                    ->get()
                                    ->mapWithKeys(fn (Mitra $m): array => [
                                        $m->id_sobat => "({$m->id_sobat}) {$m->nama_1}",
                                    ])
                                    ->toArray();
                            })
                            ->visible(fn (Get $get): bool => $get('jenis_petugas') === AlokasiTranslok::JENIS_MITRA)
                            ->required(fn (Get $get): bool => $get('jenis_petugas') === AlokasiTranslok::JENIS_MITRA),
                        Forms\Components\Select::make('peran')
                            ->label('Peran')
                            ->options(AlokasiTranslok::PERAN_OPTIONS)
                            ->default('PEGAWAI')
                            ->required(),
                        Forms\Components\TextInput::make('kuota_translok')
                            ->label('Berapa Kali Translok (Kuota)')
                            ->numeric()
                            ->minValue(1)
                            ->default(1)
                            ->required(),
                        Forms\Components\Select::make('level_lokasi_mitra')
                            ->label('Level Lokasi Penugasan Mitra')
                            ->options([
                                Constants::LEVEL_PENUGASAN_DESA_KELURAHAN => 'Level Desa / Kelurahan',
                                Constants::LEVEL_PENUGASAN_KECAMATAN => 'Level Kecamatan',
                                Constants::LEVEL_PENUGASAN_KABUPATEN_KOTA => 'Level Kabupaten / Kota',
                                Constants::LEVEL_PENUGASAN_NAMA_TEMPAT => 'Level Nama Tempat',
                                Constants::LEVEL_PENUGASAN_TANPA_LOKASI => 'Tanpa Lokasi Tujuan',
                            ])
                            ->default(fn (): string => $this->getKegiatanOwner()->level_lokasi_pegawai ?: Constants::LEVEL_PENUGASAN_KECAMATAN)
                            ->live()
                            ->visible(fn (Get $get): bool => $get('jenis_petugas') === AlokasiTranslok::JENIS_MITRA)
                            ->required(fn (Get $get): bool => $get('jenis_petugas') === AlokasiTranslok::JENIS_MITRA),
                        ...TranslokLocationForm::make('lokasi_penugasan', null, 'level_lokasi_mitra'),
                        Forms\Components\Textarea::make('catatan')
                            ->label('Catatan')
                            ->rows(2),
                    ])
                    ->action(function (array $data): void {
                        /** @var Kegiatan $kegiatan */
                        $kegiatan = $this->getOwnerRecord();
                        $jenis = (string) $data['jenis_petugas'];
                        $saved = 0;
                        $protected = [];

                        if ($jenis === AlokasiTranslok::JENIS_PEGAWAI) {
                            foreach ((array) ($data['nips'] ?? []) as $nip) {
                                $nipStr = (string) $nip;
                                $existing = AlokasiTranslok::where('kegiatan_id', $kegiatan->id)
                                    ->where('nip', $nipStr)
                                    ->withCount(['jadwalTransloks' => fn (Builder $jq) => JadwalTranslok::applyActiveFilter($jq)])
                                    ->first();
                                $activeCount = (int) ($existing?->getAttribute('jadwal_transloks_count') ?? 0);
                                if ($existing && (int) $data['kuota_translok'] < $activeCount) {
                                    $protected[] = ($existing->pegawai->nama ?? $nipStr)." (terisi {$activeCount})";

                                    continue;
                                }

                                AlokasiTranslok::updateOrCreate(
                                    ['kegiatan_id' => $kegiatan->id, 'nip' => $nipStr],
                                    [
                                        'jenis_petugas' => AlokasiTranslok::JENIS_PEGAWAI,
                                        'id_sobat' => null,
                                        'peran' => $data['peran'] ?? 'PEGAWAI',
                                        'kuota_translok' => (int) $data['kuota_translok'],
                                        'catatan' => $data['catatan'] ?? null,
                                    ]
                                );
                                $saved++;
                            }
                        } else {
                            foreach ((array) ($data['id_sobats'] ?? []) as $sobat) {
                                AlokasiTranslok::updateOrCreate(
                                    ['kegiatan_id' => $kegiatan->id, 'id_sobat' => (string) $sobat],
                                    [
                                        'jenis_petugas' => AlokasiTranslok::JENIS_MITRA,
                                        'nip' => null,
                                        'peran' => $data['peran'] ?? 'PPL',
                                        'kuota_translok' => (int) $data['kuota_translok'],
                                        'level_lokasi_mitra' => $data['level_lokasi_mitra'] ?? null,
                                        'lokasi_penugasan' => $data['lokasi_penugasan'] ?? null,
                                        'catatan' => $data['catatan'] ?? null,
                                    ]
                                );
                                $saved++;
                            }
                        }

                        $body = "{$saved} petugas berhasil ditambahkan/diperbarui pada matriks translok.";
                        if (! empty($protected)) {
                            $body .= ' Dilewati (kuota < jadwal terisi): '.implode(', ', $protected);
                        }

                        Notification::make()
                            ->title('Matriks Translok Diperbarui')
                            ->body($body)
                            ->color(empty($protected) ? 'success' : 'warning')
                            ->send();
                    }),

                ActionGroup::make([
                    TranslokMatrixActions::makeIsiCepatPegawaiAction(
                        fn (): Kegiatan => $this->getKegiatanOwner(),
                        fn (): bool => $this->canEditMatrix()
                    ),
                    TranslokMatrixActions::makePasteExcelAction(
                        fn (): Kegiatan => $this->getKegiatanOwner(),
                        fn (): bool => $this->canEditMatrix()
                    ),
                    Action::make('tarik_dari_manmit')
                        ->label('Tarik Mitra dari Kegiatan Utama')
                        ->icon('heroicon-o-arrow-down-tray')
                        ->color('success')
                        ->visible(fn (): bool => $this->canEditMatrix()
                            && ! empty($this->getKegiatanOwner()->kegiatan_manmit_id)
                            && $this->getKegiatanOwner()->kegiatanManmit()->whereHas('honors')->exists())
                        ->form([
                            Forms\Components\TextInput::make('kuota_default')
                                ->label('Jumlah Kali Translok Default per Petugas')
                                ->numeric()
                                ->minValue(1)
                                ->default(1)
                                ->required(),
                        ])
                        ->action(function (array $data): void {
                            $kegiatan = $this->getKegiatanOwner();
                            $res = app(TranslokQuotaService::class)->importFromKegiatanManmit(
                                $kegiatan,
                                (int) $data['kuota_default']
                            );

                            Notification::make()
                                ->title('Impor dari Manmit Selesai')
                                ->body("Ditambahkan: {$res['created']} mitra. Dilewati (sudah ada): {$res['skipped']} mitra.")
                                ->success()
                                ->send();
                        }),
                ])
                    ->label('Impor Cepat')
                    ->icon('heroicon-o-table-cells')
                    ->color('gray')
                    ->button()
                    ->visible(fn (): bool => $this->canEditMatrix()),

                Action::make('ajukan_st_mitra')
                    ->label('Ajukan ST Mitra')
                    ->icon('heroicon-o-paper-airplane')
                    ->color('warning')
                    ->visible(fn (): bool => $this->canEditMatrix() && $this->pendingMitraQuery()->exists())
                    ->modalWidth('lg')
                    ->modalHeading(fn (): string => "Ajukan Surat Tugas untuk {$this->pendingMitraQuery()->count()} Mitra?")
                    ->modalDescription(function (): string {
                        $kegiatan = $this->getKegiatanOwner();
                        $summary = $this->summarizePendingMitras();

                        $tglMulai = $kegiatan->tgl_awal_perjadin ? Carbon::parse($kegiatan->tgl_awal_perjadin)->translatedFormat('d M Y') : '-';
                        $tglAkhir = $kegiatan->tgl_akhir_perjadin ? Carbon::parse($kegiatan->tgl_akhir_perjadin)->translatedFormat('d M Y') : '-';

                        $globalMode = Setting::get('st_approval_mode', 'delegasi_ppspm');
                        $nonSppdMode = Setting::get('st_non_sppd_mode', 'auto_approve_notify');
                        $isAutoApprove = ($globalMode === 'auto_approve')
                            || ($kegiatan->jenis_surat_tugas_default === Constants::NON_SPPD && in_array($nonSppdMode, ['auto_approve_notify', 'auto_approve_silent'], true));

                        $lines = [
                            "Sistem akan mengajukan Surat Tugas bagi {$summary['count']} Mitra pada kegiatan \"{$kegiatan->nama}\" untuk periode {$tglMulai} s.d. {$tglAkhir}.",
                            $isAutoApprove
                                ? 'Status awal: Disetujui otomatis.'
                                : 'Status awal: Dikirim (menunggu persetujuan di Pengajuan Surat Tugas).',
                        ];

                        if ($summary['without_location'] > 0) {
                            $lines[] = "Catatan: {$summary['without_location']} Mitra belum memiliki lokasi (akan diisi Tanpa Lokasi).";
                        }

                        return implode(' ', $lines);
                    })
                    ->modalSubmitActionLabel('Konfirmasi & Ajukan')
                    ->form([
                        Forms\Components\Radio::make('mode')
                            ->label('Mode Penerbitan Surat Tugas')
                            ->options([
                                TranslokScheduleService::MITRA_SUBMIT_PER_MITRA => 'Terpisah per Mitra (1 ST per Mitra)',
                                TranslokScheduleService::MITRA_SUBMIT_BERSAMA_PER_LOKASI => 'Gabung ST Bersama per Lokasi (1 ST untuk lokasi sama)',
                            ])
                            ->descriptions(function (): array {
                                $s = $this->summarizePendingMitras();

                                return [
                                    TranslokScheduleService::MITRA_SUBMIT_PER_MITRA => "Membuat {$s['count']} nomor ST terpisah (cocok untuk pendataan lapangan di lokasi berbeda).",
                                    TranslokScheduleService::MITRA_SUBMIT_BERSAMA_PER_LOKASI => "Membuat {$s['group_count']} nomor ST Bersama (cocok untuk pelatihan/briefing di lokasi yang sama).",
                                ];
                            })
                            ->default(function (): string {
                                $s = $this->summarizePendingMitras();

                                return ($s['count'] > 1 && $s['group_count'] === 1)
                                    ? TranslokScheduleService::MITRA_SUBMIT_BERSAMA_PER_LOKASI
                                    : TranslokScheduleService::MITRA_SUBMIT_PER_MITRA;
                            })
                            ->required(),
                        Forms\Components\Select::make('transportasi')
                            ->label('Moda Transportasi')
                            ->options(collect(Constants::JENIS_TRANSPORTASI_OPTIONS)->except(Constants::NON_TRANSPORTASI)->all())
                            ->default(fn (): ?string => TranslokScheduleService::defaultTransportasiForJenis(
                                $this->getKegiatanOwner()->jenis_surat_tugas_default ?: Constants::PERJALAN_DINAS_DALAM_KOTA
                            ))
                            ->visible(function (): bool {
                                $s = $this->summarizePendingMitras();
                                $jenis = $this->getKegiatanOwner()->jenis_surat_tugas_default ?: Constants::PERJALAN_DINAS_DALAM_KOTA;

                                return $jenis !== Constants::NON_SPPD && $s['count'] > $s['without_location'];
                            })
                            ->required(function (): bool {
                                $s = $this->summarizePendingMitras();
                                $jenis = $this->getKegiatanOwner()->jenis_surat_tugas_default ?: Constants::PERJALAN_DINAS_DALAM_KOTA;

                                return $jenis !== Constants::NON_SPPD && $s['count'] > $s['without_location'];
                            }),
                    ])
                    ->action(function (array $data): void {
                        $kegiatan = $this->getKegiatanOwner();
                        $pengajuNip = auth()->user()?->pegawai?->nip;
                        $mode = (string) ($data['mode'] ?? TranslokScheduleService::MITRA_SUBMIT_PER_MITRA);
                        $transportasi = isset($data['transportasi']) && $data['transportasi'] !== ''
                            ? (string) $data['transportasi']
                            : null;

                        $globalMode = Setting::get('st_approval_mode', 'delegasi_ppspm');
                        $nonSppdMode = Setting::get('st_non_sppd_mode', 'auto_approve_notify');
                        $isAutoApprove = ($globalMode === 'auto_approve')
                            || ($kegiatan->jenis_surat_tugas_default === Constants::NON_SPPD && in_array($nonSppdMode, ['auto_approve_notify', 'auto_approve_silent'], true));

                        try {
                            $res = app(TranslokScheduleService::class)->submitMitraSuratTugas(
                                $kegiatan,
                                $pengajuNip,
                                $mode,
                                $transportasi
                            );
                            $body = $mode === TranslokScheduleService::MITRA_SUBMIT_BERSAMA_PER_LOKASI
                                ? "Berhasil diajukan: {$res['created']} Mitra dalam {$res['groups_created']} ST Bersama."
                                : "Berhasil diajukan: {$res['created']} ST Mitra.";
                            if (($res['skipped'] ?? 0) > 0) {
                                $body .= " Dilewati: {$res['skipped']}.";
                            }
                            if (($res['created'] ?? 0) > 0) {
                                $body .= $isAutoApprove
                                    ? ' Otomatis disetujui.'
                                    : ' Status awal: Menunggu persetujuan (lihat Pengajuan Surat Tugas).';
                            }
                            if (! empty($res['errors'])) {
                                $body .= ' Gagal: '.implode(' | ', $res['errors']);
                            }
                            Notification::make()
                                ->title('Pengajuan ST Mitra Selesai')
                                ->body($body)
                                ->color(empty($res['errors']) ? 'success' : 'warning')
                                ->send();
                        } catch (\Throwable $e) {
                            Notification::make()
                                ->title('Gagal Mengajukan ST Mitra')
                                ->body($e->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),

                Action::make('kirim_notifikasi_matriks')
                    ->label('Kirim WA ke Peserta')
                    ->icon('heroicon-o-megaphone')
                    ->color('info')
                    ->visible(fn (): bool => $this->canEditMatrix() && $this->getKegiatanOwner()->alokasiTransloks()->exists())
                    ->form([
                        Forms\Components\Radio::make('only_unnotified')
                            ->label('Target Pengiriman WhatsApp')
                            ->options([
                                '1' => 'Hanya pegawai yang belum pernah dinotifikasi (Rekomendasi)',
                                '0' => 'Semua pegawai yang masih memiliki sisa kuota',
                            ])
                            ->default('1')
                            ->required(),
                    ])
                    ->action(function (array $data): void {
                        $kegiatan = $this->getKegiatanOwner();
                        $res = app(TranslokReminderService::class)->notifyMatrixAllocations(
                            $kegiatan,
                            (string) ($data['only_unnotified'] ?? '1') === '1'
                        );

                        $body = "Terkirim: {$res['sent']} pegawai. Dilewati: {$res['skipped']}.";
                        if (! empty($res['errors'])) {
                            $body .= ' Gagal: '.implode(' | ', $res['errors']);
                        }

                        Notification::make()
                            ->title('Notifikasi Matriks Selesai')
                            ->body($body)
                            ->color(empty($res['errors']) ? 'success' : 'warning')
                            ->send();
                    }),
            ])
            ->actions([
                Action::make('ingatkan_sekarang')
                    ->label('Ingatkan')
                    ->icon('heroicon-o-bell-alert')
                    ->color('warning')
                    ->visible(function (AlokasiTranslok $record): bool {
                        if (! $this->canEditMatrix() || $record->jenis_petugas !== AlokasiTranslok::JENIS_PEGAWAI) {
                            return false;
                        }

                        $terisi = (int) ($record->getAttribute('jadwal_transloks_count') ?? $record->jadwalTransloks()->count());

                        return $terisi < $record->kuota_translok;
                    })
                    ->requiresConfirmation()
                    ->modalHeading('Kirim Pengingat WhatsApp ke Pegawai Ini?')
                    ->action(function (AlokasiTranslok $record): void {
                        $user = auth()->user();
                        if (! $user) {
                            return;
                        }

                        try {
                            $ok = app(TranslokReminderService::class)->nudgeAlokasi($record, $user);
                            Notification::make()
                                ->title($ok ? 'Pengingat WhatsApp Terkirim' : 'Pengingat Tidak Terkirim (Cek Pengaturan/WA)')
                                ->color($ok ? 'success' : 'warning')
                                ->send();
                        } catch (ValidationException $e) {
                            Notification::make()
                                ->title('Pengingat Ditolak')
                                ->body($e->getMessage())
                                ->warning()
                                ->send();
                        }
                    }),
                EditAction::make(),
                DeleteAction::make()
                    ->before(function (DeleteAction $action, AlokasiTranslok $record): void {
                        $hasActiveJadwal = JadwalTranslok::applyActiveFilter($record->jadwalTransloks()->getQuery())->exists();
                        if ($hasActiveJadwal || $record->penugasan_mitra_id !== null) {
                            Notification::make()
                                ->title('Tidak Dapat Menghapus Alokasi')
                                ->body("Petugas '{$record->nama_petugas}' sudah memiliki jadwal translok atau Surat Tugas aktif. Batalkan ST/jadwal terkait terlebih dahulu.")
                                ->danger()
                                ->send();
                            $action->cancel();
                        }
                    }),
            ])
            ->bulkActions([
                BulkActionGroup::make([
                    SuratTugasBersamaAction::makeBulkFromMatrix(
                        fn (): Kegiatan => $this->getKegiatanOwner(),
                        fn (): bool => $this->canEditMatrix()
                    ),
                    DeleteBulkAction::make()
                        ->action(function (Collection $records): void {
                            $deleted = 0;
                            $protected = [];

                            foreach ($records as $record) {
                                /** @var AlokasiTranslok $record */
                                $hasActiveJadwal = JadwalTranslok::applyActiveFilter($record->jadwalTransloks()->getQuery())->exists();
                                if ($hasActiveJadwal || $record->penugasan_mitra_id !== null) {
                                    $protected[] = $record->nama_petugas;

                                    continue;
                                }

                                $record->delete();
                                $deleted++;
                            }

                            $body = "Dihapus: {$deleted} alokasi.";
                            if (! empty($protected)) {
                                $body .= ' Dilindungi (sudah ada jadwal/ST): '.implode(', ', array_slice($protected, 0, 5));
                            }

                            Notification::make()
                                ->title('Hapus Massal Selesai')
                                ->body($body)
                                ->color(empty($protected) ? 'success' : 'warning')
                                ->send();
                        }),
                ]),
            ]);
    }

    /**
     * @return Builder<AlokasiTranslok>
     */
    private function pendingMitraQuery(): Builder
    {
        return AlokasiTranslok::query()
            ->where('kegiatan_id', $this->getKegiatanOwner()->id)
            ->where('jenis_petugas', AlokasiTranslok::JENIS_MITRA)
            ->whereNull('penugasan_mitra_id');
    }

    /**
     * @return array{count: int, group_count: int, without_location: int}
     */
    private function summarizePendingMitras(): array
    {
        $scheduleService = app(TranslokScheduleService::class);
        $rows = $this->pendingMitraQuery()->get(['id', 'level_lokasi_mitra', 'lokasi_penugasan']);
        $groups = [];
        $withoutLocation = 0;

        foreach ($rows as $row) {
            $loc = $scheduleService->resolveMitraLocationForAlokasi($row);
            $groups[$loc['group_key']] = true;
            if ($loc['level'] === Constants::LEVEL_PENUGASAN_TANPA_LOKASI) {
                $withoutLocation++;
            }
        }

        return [
            'count' => $rows->count(),
            'group_count' => count($groups),
            'without_location' => $withoutLocation,
        ];
    }
}
