<?php

namespace App\Filament\Support;

use App\Models\AlokasiTranslok;
use App\Models\Kegiatan;
use App\Models\Mitra;
use App\Models\Pegawai;
use App\Models\Penugasan;
use App\Models\Setting;
use App\Services\SuratTugas\SuratTugasService;
use App\Services\SuratTugas\SuratTugasValidationService;
use App\Services\SuratTugas\TranslokMatrixImportService;
use App\Services\SuratTugas\TranslokQuotaService;
use App\Services\SuratTugas\TranslokScheduleService;
use App\Supports\Constants;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SuratTugasBersamaAction
{
    public static function make(Closure $resolveKegiatan, Closure $canSubmit, ?string $defaultSource = null): Action
    {
        return Action::make('ajukan_st_bersama')
            ->label('Buat ST (Individu / Bersama)')
            ->icon('heroicon-o-document-plus')
            ->color('primary')
            ->visible($canSubmit)
            ->modalWidth('3xl')
            ->closeModalByClickingAway(false)
            ->modalSubmitActionLabel('Terbitkan ST')
            ->modalHeading(fn (): string => 'Buat Surat Tugas — '.$resolveKegiatan()->nama)
            ->form(fn (): array => self::buildFormSchema($resolveKegiatan(), $defaultSource, false))
            ->action(function (array $data) use ($resolveKegiatan): void {
                /** @var Kegiatan $kegiatan */
                $kegiatan = $resolveKegiatan();
                $resolved = self::resolveParticipantsFromForm($kegiatan, $data);
                self::executeCreate($kegiatan, $data, $resolved['nips'], $resolved['mitras'], $resolved['warnings']);
            });
    }

    public static function makeBulkFromMatrix(Closure $resolveKegiatan, Closure $canSubmit): BulkAction
    {
        return BulkAction::make('ajukan_st_bersama_terpilih')
            ->label('Ajukan ST Bersama (Terpilih)')
            ->icon('heroicon-o-user-group')
            ->color('primary')
            ->visible($canSubmit)
            ->modalWidth('2xl')
            ->closeModalByClickingAway(false)
            ->modalSubmitActionLabel('Terbitkan ST Bersama')
            ->modalHeading('Ajukan 1 ST Bersama untuk Peserta Terpilih')
            ->modalDescription(function (Collection $records): string {
                $pegawaiCount = $records->where('jenis_petugas', AlokasiTranslok::JENIS_PEGAWAI)->whereNotNull('nip')->pluck('nip')->unique()->count();
                $mitraCount = $records->where('jenis_petugas', AlokasiTranslok::JENIS_MITRA)->whereNotNull('id_sobat')->pluck('id_sobat')->unique()->count();
                $total = $pegawaiCount + $mitraCount;

                return "Peserta terpilih: {$pegawaiCount} Pegawai dan {$mitraCount} Mitra (total {$total} orang) akan digabung ke dalam 1 Surat Tugas Bersama.";
            })
            ->form(fn (): array => self::buildFormSchema($resolveKegiatan(), null, true))
            ->action(function (Collection $records, array $data) use ($resolveKegiatan): void {
                /** @var Kegiatan $kegiatan */
                $kegiatan = $resolveKegiatan();
                $nips = $records->where('jenis_petugas', AlokasiTranslok::JENIS_PEGAWAI)
                    ->pluck('nip')
                    ->filter()
                    ->map(static fn ($v): string => (string) $v)
                    ->unique()
                    ->values()
                    ->all();
                $mitras = $records->where('jenis_petugas', AlokasiTranslok::JENIS_MITRA)
                    ->pluck('id_sobat')
                    ->filter()
                    ->map(static fn ($v): string => (string) $v)
                    ->unique()
                    ->values()
                    ->all();

                self::executeCreate($kegiatan, $data, $nips, $mitras, []);
            })
            ->deselectRecordsAfterCompletion();
    }

    /**
     * @return array<int, Component>
     */
    private static function buildFormSchema(Kegiatan $kegiatan, ?string $defaultSource, bool $fromBulkRecords): array
    {
        $jenisLabel = $kegiatan->jenis_surat_tugas_default
            ? SuratTugasValidationService::formatJenisSuratLabel((string) $kegiatan->jenis_surat_tugas_default)
            : 'Legacy (Pilih di bawah)';

        $globalMode = Setting::get('st_approval_mode', 'delegasi_ppspm');
        $nonSppdMode = Setting::get('st_non_sppd_mode', 'auto_approve_notify');
        $isAutoApprove = ($globalMode === 'auto_approve')
            || ($kegiatan->jenis_surat_tugas_default === Constants::NON_SPPD && in_array($nonSppdMode, ['auto_approve_notify', 'auto_approve_silent'], true));

        $approvalHint = $isAutoApprove
            ? 'Disetujui otomatis'
            : 'Dikirim (1 link Quick Approval WA untuk seluruh grup)';

        $components = [
            Forms\Components\Placeholder::make('info_kegiatan')
                ->label('Ringkasan Kegiatan')
                ->content("Jenis ST: {$jenisLabel} | Status Awal: {$approvalHint} | 1 orang = ST individu, >1 orang = ST Bersama"),
        ];

        if (empty($kegiatan->jenis_surat_tugas_default)) {
            $components[] = Forms\Components\Select::make('jenis_surat_tugas')
                ->label('Jenis Surat Tugas')
                ->options(Constants::JENIS_SURAT_TUGAS_OPTIONS)
                ->live()
                ->required();
        } else {
            $components[] = Forms\Components\Hidden::make('jenis_surat_tugas')
                ->default($kegiatan->jenis_surat_tugas_default)
                ->dehydrated(true);
        }

        $components[] = Forms\Components\DatePicker::make('tgl_mulai_tugas')
            ->label('Tanggal Mulai')
            ->default($kegiatan->tgl_awal_perjadin)
            ->required()
            ->native(false);

        $components[] = Forms\Components\DatePicker::make('tgl_akhir_tugas')
            ->label('Tanggal Selesai')
            ->default($kegiatan->tgl_akhir_perjadin)
            ->required()
            ->afterOrEqual('tgl_mulai_tugas')
            ->native(false);

        if (! $fromBulkRecords) {
            $hasMatriks = $kegiatan->has_translok === true && $kegiatan->alokasiTransloks()->exists();
            $enforcesQuota = $kegiatan->has_translok === true && (bool) $kegiatan->enforce_kuota_translok;
            $hasManmitHonors = ! empty($kegiatan->kegiatan_manmit_id)
                && $kegiatan->kegiatanManmit()->whereHas('alokasiHonors')->exists();

            if ($enforcesQuota && ! $hasMatriks) {
                $components[] = Forms\Components\Placeholder::make('info_kuota_kosong')
                    ->label('Daftar Peserta Masih Kosong')
                    ->content('Tidak masalah — pilih peserta di bawah dan biarkan centang "Daftarkan otomatis" aktif agar ST Bersama langsung terbit tanpa input dua kali.');
            }

            $sourceOptions = [];
            if ($hasMatriks) {
                $sourceOptions['matriks'] = 'Dari Daftar Peserta & Jatah Translok (Pegawai & Mitra)';
            }
            if ($hasManmitHonors) {
                $sourceOptions['manmit'] = 'Tarik Mitra dari Kegiatan Utama + Pegawai';
            }
            $sourceOptions['paste_excel'] = 'Tempel dari Excel / Google Sheet (NIP / ID Sobat / Nama)';
            $sourceOptions['pilih_manual'] = 'Pilih Manual (Pegawai & Mitra)';

            $resolvedDefault = ($defaultSource && isset($sourceOptions[$defaultSource]))
                ? $defaultSource
                : ($hasMatriks ? 'matriks' : 'pilih_manual');

            $components[] = Forms\Components\Radio::make('sumber_peserta')
                ->label('Sumber Peserta')
                ->options($sourceOptions)
                ->default($resolvedDefault)
                ->live()
                ->required();

            if ($enforcesQuota) {
                $components[] = Forms\Components\Checkbox::make('daftarkan_ke_matriks')
                    ->label('Daftarkan otomatis peserta baru ke Daftar Peserta & Jatah Translok')
                    ->helperText('Kuota diisi otomatis sesuai durasi ST agar tidak perlu input dua kali. Matikan jika hanya ingin mengizinkan peserta yang sudah terdaftar sebelumnya.')
                    ->default(true)
                    ->visible(fn (Get $get): bool => (string) $get('sumber_peserta') !== 'matriks');
            }

            if ($hasMatriks) {
                $components[] = Forms\Components\Checkbox::make('sertakan_pegawai')
                    ->label('Sertakan Pegawai di Matriks')
                    ->default(true)
                    ->visible(fn (Get $get): bool => $get('sumber_peserta') === 'matriks');
                $components[] = Forms\Components\Checkbox::make('sertakan_mitra')
                    ->label('Sertakan Mitra di Matriks')
                    ->default(true)
                    ->visible(fn (Get $get): bool => $get('sumber_peserta') === 'matriks');
                $components[] = Forms\Components\Checkbox::make('hanya_belum_ada_st')
                    ->label('Lewati Mitra/Pegawai yang sudah memiliki ST aktif pada kegiatan ini')
                    ->default(true)
                    ->visible(fn (Get $get): bool => $get('sumber_peserta') === 'matriks');
            }

            if ($hasManmitHonors) {
                $components[] = Forms\Components\Placeholder::make('info_manmit')
                    ->label('Peserta Mitra dari Rangkaian (Manmit)')
                    ->visible(fn (Get $get): bool => $get('sumber_peserta') === 'manmit')
                    ->content(function () use ($kegiatan): string {
                        $manmit = $kegiatan->kegiatanManmit()->with('alokasiHonors.mitra')->first();
                        $count = $manmit
                            ? $manmit->alokasiHonors->pluck('mitra.id_sobat')->filter()->unique()->count()
                            : 0;

                        return "Ditemukan {$count} Mitra unik pada Rangkaian ini.";
                    });
                $components[] = Forms\Components\Select::make('nips_manmit')
                    ->label('Tambahkan Pegawai (Opsional, mis. Inda/Panitia/PML)')
                    ->multiple()
                    ->searchable()
                    ->options(fn (): array => Pegawai::query()->orderBy('nama')->pluck('nama', 'nip')->toArray())
                    ->visible(fn (Get $get): bool => $get('sumber_peserta') === 'manmit');
            }

            $components[] = Forms\Components\Textarea::make('raw_peserta')
                ->label('Tempel Daftar Peserta dari Excel / Sheets')
                ->rows(8)
                ->visible(fn (Get $get): bool => $get('sumber_peserta') === 'paste_excel')
                ->required(fn (Get $get): bool => $get('sumber_peserta') === 'paste_excel')
                ->placeholder("1 baris = 1 orang (NIP, ID Sobat, atau Nama lengkap — boleh campur Pegawai & Mitra).\nHeader kolom dan nomor urut otomatis dilewati.\nContoh:\n199101012020011001\n61040001\tBudi Santoso")
                ->extraInputAttributes(['class' => 'font-mono text-xs']);

            $components[] = Forms\Components\Select::make('nips')
                ->label('Pegawai Ditugaskan')
                ->multiple()
                ->searchable()
                ->options(fn (): array => Pegawai::query()->orderBy('nama')->pluck('nama', 'nip')->toArray())
                ->hintAction(
                    Action::make('pilih_saya')
                        ->label('Pilih Saya')
                        ->icon('heroicon-o-user')
                        ->visible(fn (): bool => ! empty(auth()->user()?->pegawai?->nip))
                        ->action(function (\Filament\Schemas\Components\Utilities\Set $set, Get $get): void {
                            $myNip = (string) (auth()->user()?->pegawai?->nip ?? '');
                            if ($myNip === '') {
                                return;
                            }
                            $current = array_values(array_filter(array_map('strval', (array) ($get('nips') ?? []))));
                            if (! in_array($myNip, $current, true)) {
                                $current[] = $myNip;
                            }
                            $set('nips', $current);
                        })
                )
                ->visible(fn (Get $get): bool => $get('sumber_peserta') === 'pilih_manual');

            $components[] = Forms\Components\Select::make('mitras')
                ->label('Mitra Ditugaskan')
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
                ->visible(fn (Get $get): bool => $get('sumber_peserta') === 'pilih_manual');
        }

        $defaultLevelTujuan = self::defaultLevelTujuanForKegiatan($kegiatan);

        $components[] = Forms\Components\Select::make('level_tujuan_penugasan')
            ->label('Level Lokasi Tujuan')
            ->options([
                Constants::LEVEL_PENUGASAN_TANPA_LOKASI => 'Tanpa Lokasi Tujuan (Rekomendasi Daring / Zoom / Internal)',
                Constants::LEVEL_PENUGASAN_NAMA_TEMPAT => 'Level Nama Tempat / Instansi (Rekomendasi Pelatihan/Rapat)',
                Constants::LEVEL_PENUGASAN_KECAMATAN => 'Level Kecamatan',
                Constants::LEVEL_PENUGASAN_DESA_KELURAHAN => 'Level Desa / Kelurahan',
                Constants::LEVEL_PENUGASAN_KABUPATEN_KOTA => 'Level Kabupaten / Kota',
            ])
            ->default($defaultLevelTujuan)
            ->live()
            ->required();

        foreach (TranslokLocationForm::make('lokasi_penugasan', null, 'level_tujuan_penugasan') as $locField) {
            $components[] = $locField;
        }

        $components[] = Forms\Components\Select::make('transportasi')
            ->label('Moda Transportasi')
            ->options(collect(Constants::JENIS_TRANSPORTASI_OPTIONS)->except(Constants::NON_TRANSPORTASI)->all())
            ->default(fn (): ?string => TranslokScheduleService::defaultTransportasiForJenis(
                $kegiatan->jenis_surat_tugas_default ?: Constants::PERJALAN_DINAS_DALAM_KOTA
            ))
            ->visible(fn (Get $get): bool => self::needsTransportasi($kegiatan, $get))
            ->required(fn (Get $get): bool => self::needsTransportasi($kegiatan, $get));

        return $components;
    }

    public static function defaultLevelTujuanForKegiatan(Kegiatan $kegiatan): string
    {
        if ($kegiatan->jenis_surat_tugas_default === Constants::NON_SPPD && $kegiatan->has_translok === false) {
            return Constants::LEVEL_PENUGASAN_TANPA_LOKASI;
        }

        return Constants::LEVEL_PENUGASAN_NAMA_TEMPAT;
    }

    private static function needsTransportasi(Kegiatan $kegiatan, Get $get): bool
    {
        $jenisSurat = $kegiatan->jenis_surat_tugas_default ?: (string) ($get('jenis_surat_tugas') ?? Constants::PERJALAN_DINAS_DALAM_KOTA);
        $level = (string) ($get('level_tujuan_penugasan') ?? Constants::LEVEL_PENUGASAN_NAMA_TEMPAT);

        return $jenisSurat !== Constants::NON_SPPD && $level !== Constants::LEVEL_PENUGASAN_TANPA_LOKASI;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{nips: list<string>, mitras: list<string>, warnings: list<string>}
     */
    private static function resolveParticipantsFromForm(Kegiatan $kegiatan, array $data): array
    {
        $source = (string) ($data['sumber_peserta'] ?? 'pilih_manual');
        $warnings = [];

        if ($source === 'matriks') {
            $skipWithSt = (bool) ($data['hanya_belum_ada_st'] ?? true);
            $nips = [];
            $mitras = [];

            if ((bool) ($data['sertakan_pegawai'] ?? true)) {
                $pegawaiQuery = AlokasiTranslok::query()
                    ->where('kegiatan_id', $kegiatan->id)
                    ->where('jenis_petugas', AlokasiTranslok::JENIS_PEGAWAI)
                    ->whereNotNull('nip');
                if ($skipWithSt) {
                    $activePegNips = Penugasan::query()
                        ->where('kegiatan_id', $kegiatan->id)
                        ->whereNotNull('nip')
                        ->whereHas('riwayatPengajuan', fn (Builder $q) => $q->whereIn('status', TranslokQuotaService::ACTIVE_STATUSES))
                        ->pluck('nip')
                        ->all();
                    if (! empty($activePegNips)) {
                        $pegawaiQuery->whereNotIn('nip', $activePegNips);
                    }
                }
                $nips = $pegawaiQuery->pluck('nip')->filter()->map(static fn ($v): string => (string) $v)->unique()->values()->all();
            }

            if ((bool) ($data['sertakan_mitra'] ?? true)) {
                $mitraQuery = AlokasiTranslok::query()
                    ->where('kegiatan_id', $kegiatan->id)
                    ->where('jenis_petugas', AlokasiTranslok::JENIS_MITRA)
                    ->whereNotNull('id_sobat');
                if ($skipWithSt) {
                    $mitraQuery->whereNull('penugasan_mitra_id');
                }
                $mitras = $mitraQuery->pluck('id_sobat')->filter()->map(static fn ($v): string => (string) $v)->unique()->values()->all();
            }

            return ['nips' => $nips, 'mitras' => $mitras, 'warnings' => $warnings];
        }

        if ($source === 'manmit') {
            $manmit = $kegiatan->kegiatanManmit()->with('alokasiHonors.mitra')->first();
            $mitras = $manmit
                ? $manmit->alokasiHonors->pluck('mitra.id_sobat')->filter()->map(static fn ($v): string => (string) $v)->unique()->values()->all()
                : [];
            $nips = array_values(array_unique(array_filter(array_map('strval', (array) ($data['nips_manmit'] ?? [])))));

            return ['nips' => $nips, 'mitras' => $mitras, 'warnings' => $warnings];
        }

        if ($source === 'paste_excel') {
            $res = app(TranslokMatrixImportService::class)->resolveMixedParticipantsFromPaste((string) ($data['raw_peserta'] ?? ''));
            if (! empty($res['ambiguous'])) {
                $warnings[] = 'Nama ganda (gunakan NIP/ID Sobat): '.implode(', ', array_slice($res['ambiguous'], 0, 5));
            }
            if (! empty($res['not_found'])) {
                $warnings[] = 'Tidak ditemukan ('.count($res['not_found']).'): '.implode(', ', array_slice($res['not_found'], 0, 5));
            }

            return ['nips' => $res['nips'], 'mitras' => $res['mitras'], 'warnings' => $warnings];
        }

        return [
            'nips' => array_values(array_unique(array_filter(array_map('strval', (array) ($data['nips'] ?? []))))),
            'mitras' => array_values(array_unique(array_filter(array_map('strval', (array) ($data['mitras'] ?? []))))),
            'warnings' => $warnings,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<string>  $nips
     * @param  list<string>  $mitras
     * @param  list<string>  $warnings
     */
    private static function executeCreate(Kegiatan $kegiatan, array $data, array $nips, array $mitras, array $warnings): void
    {
        $nips = array_values(array_unique(array_filter(array_map('strval', $nips))));
        $mitras = array_values(array_unique(array_filter(array_map('strval', $mitras))));

        if (empty($nips) && empty($mitras)) {
            $msg = 'Minimal 1 Pegawai atau Mitra harus dipilih.';
            if (! empty($warnings)) {
                $msg .= ' '.implode(' | ', $warnings);
            }
            Notification::make()
                ->title('Pengajuan ST Bersama Ditolak')
                ->body($msg)
                ->danger()
                ->persistent()
                ->send();

            return;
        }

        $level = (string) ($data['level_tujuan_penugasan'] ?? Constants::LEVEL_PENUGASAN_TANPA_LOKASI);
        $locPayload = app(TranslokScheduleService::class)->buildLocationPayload(
            $level,
            is_array($data['lokasi_penugasan'] ?? null) ? $data['lokasi_penugasan'] : []
        );

        $jenisSurat = $kegiatan->jenis_surat_tugas_default ?: (string) ($data['jenis_surat_tugas'] ?? '');
        $transportasi = ($jenisSurat === Constants::NON_SPPD || $level === Constants::LEVEL_PENUGASAN_TANPA_LOKASI)
            ? null
            : (isset($data['transportasi']) && $data['transportasi'] !== ''
                ? (string) $data['transportasi']
                : TranslokScheduleService::defaultTransportasiForJenis($jenisSurat));

        $tglMulai = Carbon::parse((string) $data['tgl_mulai_tugas'])->toDateString();
        $tglAkhir = Carbon::parse((string) $data['tgl_akhir_tugas'])->toDateString();
        $tglPengajuan = now()->toDateString() > $tglMulai ? $tglMulai : now()->toDateString();
        $requestedDays = max(1, (int) Carbon::parse($tglMulai)->startOfDay()->diffInDays(Carbon::parse($tglAkhir)->startOfDay()) + 1);
        $shouldAutoRegister = $kegiatan->has_translok === true
            && (bool) $kegiatan->enforce_kuota_translok
            && (string) ($data['sumber_peserta'] ?? 'pilih_manual') !== 'matriks'
            && (bool) ($data['daftarkan_ke_matriks'] ?? false);

        $payload = array_merge($locPayload, [
            'kegiatan_id' => $kegiatan->id,
            'jenis_surat_tugas' => $jenisSurat,
            'nips' => $nips,
            'mitras' => $mitras,
            'tgl_mulai_tugas' => $tglMulai,
            'tgl_akhir_tugas' => $tglAkhir,
            'tgl_pengajuan_tugas' => $tglPengajuan,
            'transportasi' => $transportasi,
        ]);

        $autoRegistered = 0;

        try {
            $created = DB::transaction(function () use ($kegiatan, $nips, $mitras, $level, $data, $requestedDays, $shouldAutoRegister, $payload, &$autoRegistered): array {
                if ($shouldAutoRegister) {
                    $autoRegistered = self::ensureParticipantsRegistered(
                        $kegiatan,
                        $nips,
                        $mitras,
                        $requestedDays,
                        $level,
                        is_array($data['lokasi_penugasan'] ?? null) ? $data['lokasi_penugasan'] : []
                    );
                }

                return app(SuratTugasService::class)->create($payload, auth()->user()?->pegawai?->nip);
            });
        } catch (ValidationException $e) {
            $errText = collect($e->errors())->flatten()->implode(' ');
            if (array_key_exists('translok_quota', $e->errors()) && ! $shouldAutoRegister && $kegiatan->has_translok === true) {
                $errText .= ' Tip: aktifkan centang "Daftarkan otomatis peserta baru..." di form ST Bersama, atau tambahkan peserta lebih dulu lewat tombol "+ Tambah Peserta".';
            }

            Notification::make()
                ->title('Pengajuan ST Bersama Ditolak')
                ->body($errText)
                ->danger()
                ->persistent()
                ->send();

            return;
        } catch (\Throwable $e) {
            Notification::make()
                ->title('Gagal Menerbitkan ST Bersama')
                ->body($e->getMessage())
                ->danger()
                ->persistent()
                ->send();

            return;
        }

        $first = $created[0] ?? null;
        $isApproved = $first && $first->riwayatPengajuan?->status === Constants::STATUS_PENGAJUAN_DISETUJUI;
        $nomorSt = $first?->suratTugas?->nomor_surat_tugas;

        $totalPeserta = count($nips) + count($mitras);
        $isIndividu = $totalPeserta === 1;
        $labelJenis = $isIndividu ? 'ST' : 'ST Bersama';

        $body = $isIndividu
            ? 'Berhasil menerbitkan ST individu untuk '.(count($nips) === 1 ? '1 Pegawai' : '1 Mitra').'.'
            : 'Berhasil menerbitkan ST Bersama untuk '.count($nips).' Pegawai dan '.count($mitras).' Mitra.';
        if ($autoRegistered > 0) {
            $body .= " {$autoRegistered} peserta baru otomatis masuk ke Daftar Peserta & Jatah Translok.";
        }
        $body .= $isApproved
            ? ($nomorSt ? " Disetujui otomatis (No. ST: {$nomorSt})." : ' Disetujui otomatis.')
            : ' Status awal: Dikirim (menunggu persetujuan pimpinan).';
        if (! empty($warnings)) {
            $body .= ' Catatan: '.implode(' | ', $warnings);
        }

        $notification = Notification::make()
            ->title("{$labelJenis} Berhasil Diajukan")
            ->body($body)
            ->color(! empty($warnings) ? 'warning' : 'success');

        if ($isApproved && $first) {
            $pdfUrl = count($created) > 1
                ? route('cetak.penugasan-bersama', ['id' => $first->id])
                : route('cetak.penugasan', ['id' => $first->id]);

            $notification->actions([
                Action::make('cetak_pdf')
                    ->label(count($created) > 1 ? 'Cetak PDF Bersama' : 'Cetak PDF')
                    ->url($pdfUrl, shouldOpenInNewTab: true),
            ]);
        }

        $notification->send();
    }

    /**
     * Daftarkan otomatis peserta baru ke Daftar Peserta & Jatah Translok secara idempoten.
     *
     * @param  list<string>  $nips
     * @param  list<string>  $mitras
     * @param  array<string, mixed>  $lokasiPenugasan
     */
    private static function ensureParticipantsRegistered(
        Kegiatan $kegiatan,
        array $nips,
        array $mitras,
        int $kuotaDefault,
        string $levelLokasi,
        array $lokasiPenugasan
    ): int {
        $created = 0;

        foreach ($nips as $nip) {
            $row = AlokasiTranslok::firstOrCreate(
                ['kegiatan_id' => $kegiatan->id, 'nip' => $nip],
                [
                    'jenis_petugas' => AlokasiTranslok::JENIS_PEGAWAI,
                    'id_sobat' => null,
                    'peran' => 'PEGAWAI',
                    'kuota_translok' => $kuotaDefault,
                ]
            );
            if ($row->wasRecentlyCreated) {
                $created++;
            }
        }

        foreach ($mitras as $sobat) {
            $row = AlokasiTranslok::firstOrCreate(
                ['kegiatan_id' => $kegiatan->id, 'id_sobat' => $sobat],
                [
                    'jenis_petugas' => AlokasiTranslok::JENIS_MITRA,
                    'nip' => null,
                    'peran' => 'PPL',
                    'kuota_translok' => $kuotaDefault,
                    'level_lokasi_mitra' => $levelLokasi,
                    'lokasi_penugasan' => $lokasiPenugasan,
                ]
            );
            if ($row->wasRecentlyCreated) {
                $created++;
            }
        }

        return $created;
    }
}
