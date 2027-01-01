<?php

namespace App\Filament\Resources;

use App\Filament\Resources\PenugasanResource\Pages;
use App\Filament\Resources\PenugasanResource\Widgets\StatusSuratTugasChart;
use App\Models\AlokasiTranslok;
use App\Models\Kegiatan;
use App\Models\MasterSls;
use App\Models\Mitra;
use App\Models\Pegawai;
use App\Models\Penugasan;
use App\Services\SuratTugas\SuratTugasService;
use App\Services\SuratTugas\SuratTugasValidationService;
use App\Services\SuratTugas\TranslokQuotaService;
use App\Supports\Constants;
use App\Supports\TanggalMerah;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Illuminate\Database\Eloquent\Collection;
use Filament\Forms;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Malzariey\FilamentDaterangepickerFilter\Filters\DateRangeFilter;

class PenugasanResource extends Resource
{
    protected static ?string $model = Penugasan::class;

    protected static ?string $label = 'Pengajuan ST';

    protected static ?string $navigationLabel = 'Pengajuan ST';

    protected static ?string $pluralModelLabel = 'Pengajuan ST';

    protected static string|\BackedEnum|null $navigationIcon = 'fluentui-document-add-24-o';

    protected static string|\UnitEnum|null $navigationGroup = 'Surat Tugas';

    public static function canViewAny(): bool
    {
        return auth()->user()->hasRole('super_admin') ||
            auth()->user()->hasRole('kepala_satker') ||
            auth()->user()->hasRole('operator_umum');
    }

    public static function getWidgets(): array
    {
        return [
            StatusSuratTugasChart::class,
        ];
    }

    public static function formFilterPengajuan()
    {
        return [
            SelectFilter::make('tahun_dibuat')
                ->label('Tahun Dibuat')
                ->options(function () {
                    $conn = Penugasan::query()->getConnection();
                    $driver = $conn instanceof \Illuminate\Database\Connection ? $conn->getDriverName() : 'mysql';
                    $yearExpr = $driver === 'sqlite'
                        ? "CAST(strftime('%Y', created_at) AS INTEGER)"
                        : 'YEAR(created_at)';

                    $years = Penugasan::selectRaw("DISTINCT {$yearExpr} as year")
                        ->whereNotNull('created_at')
                        ->orderByDesc('year')
                        ->pluck('year', 'year')
                        ->toArray();

                    return $years ?: [now()->year => now()->year];
                })
                ->default(now()->year)
                ->query(function (Builder $query, array $data) {
                    if (! empty($data['value'])) {
                        $query->whereYear('penugasans.created_at', $data['value']);
                    }
                }),
            SelectFilter::make('pegawai')
                ->label('Pegawai')
                ->relationship('pegawai', 'nama', fn (Builder $query) => $query->orderBy('nama'))
                ->getOptionLabelFromRecordUsing(fn (Pegawai $record): string => "{$record->nama} ({$record->nip})")
                ->multiple()
                ->searchable(['nama', 'nip']),
            SelectFilter::make('mitra')
                ->label('Mitra')
                ->relationship('mitra', 'nama_1', fn (Builder $query) => $query->orderBy('nama_1'))
                ->getOptionLabelFromRecordUsing(fn (Mitra $record): string => $record->id_sobat ? "{$record->nama_1} ({$record->id_sobat})" : (string) $record->nama_1)
                ->multiple()
                ->searchable(['nama_1', 'id_sobat']),
            DateRangeFilter::make('tgl_pengajuan_tugas')
                ->label('Tanggal Pengajuan'),
            DateRangeFilter::make('tgl_mulai_tugas')
                ->label('Tanggal Mulai Tugas'),
            DateRangeFilter::make('tgl_akhir_tugas')
                ->label('Tanggal Akhir Tugas'),
            SelectFilter::make('kegiatan')
                ->label('Kegiatan')
                ->relationship('kegiatan', 'nama', fn (Builder $query) => $query->orderBy('nama'))
                ->searchable(['nama'])
                ->multiple(),
            SelectFilter::make('riwayatPengajuan')
                ->label('Status Pengajuan')
                ->options(Constants::STATUS_PENGAJUAN_OPTIONS)
                ->searchable()
                ->multiple()
                ->query(function (Builder $query, array $data) {
                    if (! empty($data['values'])) {
                        // if we have a value (the aircraft ID from our options() query), just query a nested
                        // set of whereHas() clauses to reach our target, in this case two deep
                        $query->whereHas(
                            'riwayatPengajuan',
                            fn (Builder $query) => $query->whereIn('status', $data['values'])
                        );
                    }
                }),
        ];
    }

    public static function formLihatPengajuan()
    {
        return [
            Hidden::make('id'),
            Hidden::make('level_tujuan_penugasan')->live(),
            Hidden::make('jenis_surat_tugas')->live(),
            Hidden::make('jenis_peserta')->live(),
            Select::make('kegiatan_id')
                ->label('Kegiatan')
                ->relationship('kegiatan', 'id')
                ->searchDebounce(100)
                ->getOptionLabelFromRecordUsing(fn (Kegiatan $record) => $record->nama)
                ->disabled()
                ->searchable(['nama']),
            DatePicker::make('tgl_pengajuan_tugas')
                ->native(false)
                ->required()
                ->label('Tanggal Pengajuan')
                ->live(),
            Select::make('jenis_surat_tugas')
                ->options(
                    Constants::JENIS_SURAT_TUGAS_OPTIONS
                )
                ->searchable()
                ->disabled(),
            Select::make('nama_pegawai')
                ->label('Pegawai Ditugaskan')
                ->hidden(function (Get $get, Penugasan $record) {
                    return $record->jenis_peserta == Constants::JENIS_PESERTA_SURAT_TUGAS_MITRA;
                })
                ->relationship('satuSurat.pegawai', 'nip')
                ->getOptionLabelFromRecordUsing(fn (Pegawai $record) => $record->nama)
                ->searchable(['nama'])
                ->multiple()
                ->disabled(),
            Select::make('nama_mitra')
                ->label('Mitra Ditugaskan')
                ->hidden(function (Get $get, Penugasan $record) {
                    return $record->jenis_peserta == Constants::JENIS_PESERTA_SURAT_TUGAS_PEGAWAI;
                })
                ->relationship('satuSurat.mitra', 'id_sobat')
                ->getOptionLabelFromRecordUsing(fn (Mitra $record) => $record->nama_1)
                ->searchable(['nama_1'])
                ->multiple()
                ->disabled(),
            Select::make('plh_id')
                ->label('Penyetuju')
                ->relationship('plh', 'nip')
                ->getOptionLabelFromRecordUsing(fn (Pegawai $record) => $record->nama)
                ->searchable(['nip'])
                ->disabled(),
            Select::make('nip_pengaju')
                ->label('Pengaju')
                ->relationship('pengaju', 'nip_pengaju')
                ->getOptionLabelFromRecordUsing(fn (Pegawai $record) => $record->nama)
                ->searchable(['nama'])
                ->disabled(),
            DatePicker::make('tgl_mulai_tugas')
                ->disabled()
                ->label('Tanggal Mulai Penugasan'),
            DatePicker::make('tgl_akhir_tugas')
                ->disabled()
                ->label('Tanggal Selesai Penugasan'),
            TextInput::make('tbh_hari_jalan_awal')
                ->disabled()
                ->hidden(function (Get $get) {
                    if ($get('jenis_surat_tugas') != Constants::PERJALANAN_DINAS_LUAR_KOTA) {
                        return true;
                    }

                    return collect([
                        null,
                        Constants::NON_SPPD,
                    ])->contains($get('jenis_surat_tugas'))
                        || collect([
                            null,
                            Constants::LEVEL_PENUGASAN_TANPA_LOKASI,
                        ])->contains($get('level_tujuan_penugasan'));
                })
                ->placeholder('Masukan tanggal')
                ->numeric()
                ->label('Tambah Hari Awal Perjalanan'),
            TextInput::make('tbh_hari_jalan_akhir')
                ->disabled()
                ->hidden(function (Get $get) {
                    if ($get('jenis_surat_tugas') != Constants::PERJALANAN_DINAS_LUAR_KOTA) {
                        return true;
                    }

                    return collect([
                        null,
                        Constants::NON_SPPD,
                    ])->contains($get('jenis_surat_tugas'))
                        || collect([
                            null,
                            Constants::LEVEL_PENUGASAN_TANPA_LOKASI,
                        ])->contains($get('level_tujuan_penugasan'));
                })
                ->placeholder('Masukan tanggal')
                ->numeric()
                ->label('Tambah Hari Akhir Perjalanan'),
            Select::make('prov_ids')
                ->label('Provinsi')
                ->disabled()
                ->relationship('tujuanSuratTugas.provinsi', 'prov_id')
                ->searchDebounce(100)
                ->getOptionLabelFromRecordUsing(fn (MasterSls $record) => $record->provinsi)
                ->searchable(['provinsi']),
            Select::make('kabkot_ids')
                ->disabled()
                ->hidden(function (Get $get) {
                    return collect([
                        null,
                        Constants::LEVEL_PENUGASAN_TANPA_LOKASI,
                    ])->contains($get('level_tujuan_penugasan'));
                })
                ->multiple(function (Get $get) {
                    return self::butuhMultipleTujuan($get('jenis_surat_tugas'), $get('level_tujuan_penugasan'), Constants::LEVEL_PENUGASAN_KABUPATEN_KOTA);
                })
                ->label('Kabupaten/Kota')
                ->relationship('tujuanSuratTugas.kabkot', 'kabkot_id')
                ->searchDebounce(100)
                ->getOptionLabelFromRecordUsing(fn (MasterSls $record) => $record->kabkot)
                ->searchable(['kabkot']),
            Select::make('kecamatan_ids')
                ->disabled()
                ->hidden(function (Get $get) {
                    return collect([
                        null,
                        Constants::LEVEL_PENUGASAN_TANPA_LOKASI,
                        Constants::LEVEL_PENUGASAN_KABUPATEN_KOTA,
                    ])->contains($get('level_tujuan_penugasan'));
                })
                ->multiple(function (Get $get) {
                    return self::butuhMultipleTujuan($get('jenis_surat_tugas'), $get('level_tujuan_penugasan'), Constants::LEVEL_PENUGASAN_KECAMATAN);
                })
                ->label('Kecamatan')
                ->relationship('tujuanSuratTugas.kecamatan', 'kec_id')
                ->searchDebounce(100)
                ->getOptionLabelFromRecordUsing(fn (MasterSls $record) => $record->kecamatan)
                ->searchable(['kecamatan']),
            Select::make('desa_kel_ids')
                ->label('Desa/Kelurahan')
                ->hidden(function (Get $get) {
                    return ! collect([
                        Constants::LEVEL_PENUGASAN_DESA_KELURAHAN,
                    ])->contains($get('level_tujuan_penugasan'));
                })
                ->multiple(function (Get $get) {
                    return self::butuhMultipleTujuan($get('jenis_surat_tugas'), $get('level_tujuan_penugasan'), Constants::LEVEL_PENUGASAN_DESA_KELURAHAN);
                })
                ->disabled()
                ->relationship('tujuanSuratTugas.desa', 'desa_kel_id')
                ->searchDebounce(100)
                ->getOptionLabelFromRecordUsing(fn (MasterSls $record) => $record->desa_kel)
                ->searchable(['desa_kel']),
            Select::make('transportasi')
                ->options(
                    Constants::JENIS_TRANSPORTASI_OPTIONS
                )
                ->hidden(function (Get $get) {
                    return collect([
                        null,
                        Constants::NON_SPPD,
                    ])->contains($get('jenis_surat_tugas'))
                        || collect([
                            null,
                            Constants::LEVEL_PENUGASAN_TANPA_LOKASI,
                        ])->contains($get('level_tujuan_penugasan'));
                })
                ->searchable()
                ->disabled(),
        ];
    }

    private static function kegiatanHasLockedJenisSurat(?string $kegiatanId): bool
    {
        if (empty($kegiatanId)) {
            return false;
        }

        return Kegiatan::whereKey($kegiatanId)->whereNotNull('jenis_surat_tugas_default')->exists();
    }

    public static function formPengajuan()
    {
        return [
            Select::make('kegiatan_id')
                ->label('Kegiatan')
                ->preload()
                ->live()
                ->options(function (): array {
                    $startOfYear = now()->startOfYear()->toDateString();

                    return Kegiatan::query()
                        ->where(function (Builder $q) use ($startOfYear): void {
                            $q->whereDate('tgl_akhir_perjadin', '>=', $startOfYear)
                                ->orWhereNull('tgl_akhir_perjadin');
                        })
                        ->orderBy('created_at', 'desc')
                        ->get(['id', 'nama', 'jenis_surat_tugas_default', 'tgl_akhir_perjadin', 'has_translok', 'enforce_kuota_translok'])
                        ->mapWithKeys(function (Kegiatan $k): array {
                            $suffix = $k->jenis_surat_tugas_default
                                ? ' — '.SuratTugasValidationService::formatJenisSuratLabel((string) $k->jenis_surat_tugas_default)
                                : '';
                            $translokTag = ($k->has_translok && $k->enforce_kuota_translok)
                                ? ' [Translok — Kuota PJ]'
                                : '';
                            $yr = $k->tgl_akhir_perjadin
                                ? ' ('.\Illuminate\Support\Carbon::parse($k->tgl_akhir_perjadin)->year.')'
                                : '';

                            return [$k->id => "{$k->nama}{$yr}{$suffix}{$translokTag}"];
                        })
                        ->toArray();
                })
                ->afterStateUpdated(function (?string $state, Set $set): void {
                    if (! $state) {
                        $set('jenis_surat_tugas', null);
                        $set('transportasi', null);

                        return;
                    }

                    $defaultJenis = Kegiatan::whereKey($state)->value('jenis_surat_tugas_default');
                    $set('jenis_surat_tugas', $defaultJenis ?: null);
                    if ($defaultJenis === Constants::NON_SPPD) {
                        $set('transportasi', null);
                    }
                    $set('tgl_mulai_tugas', null);
                })
                ->required()
                ->searchable(),
            Select::make('jenis_surat_tugas')
                ->label('Jenis Surat Tugas')
                ->options(
                    Constants::JENIS_SURAT_TUGAS_OPTIONS
                )
                ->live()
                ->required()
                ->hidden(fn (Get $get): bool => empty($get('kegiatan_id')))
                ->disabled(fn (Get $get): bool => self::kegiatanHasLockedJenisSurat($get('kegiatan_id')))
                ->dehydrated(true)
                ->helperText(fn (Get $get): string => self::kegiatanHasLockedJenisSurat($get('kegiatan_id'))
                    ? 'Otomatis mengikuti pengaturan Kegiatan (1 Kegiatan = 1 Jenis ST). Untuk jenis lain, pilih atau buat Kegiatan terpisah dalam Rangkaian yang sama.'
                    : 'Kegiatan lama ini belum memiliki jenis ST tetap; silakan pilih secara manual.'),
            Placeholder::make('info_translok_kegiatan')
                ->label('Status Jenis Surat & Alokasi Translok')
                ->visible(function (Get $get): bool {
                    $kegiatanId = $get('kegiatan_id');
                    if (! $kegiatanId) {
                        return false;
                    }
                    $kegiatan = Kegiatan::find($kegiatanId);

                    return $kegiatan && ($kegiatan->has_translok !== null || $kegiatan->jenis_surat_tugas_default !== null);
                })
                ->content(function (Get $get): string {
                    $kegiatan = Kegiatan::withCount('alokasiTransloks')->find($get('kegiatan_id'));
                    if (! $kegiatan) {
                        return '-';
                    }

                    $jenisSurat = $get('jenis_surat_tugas');
                    if (! empty($kegiatan->jenis_surat_tugas_default) && $jenisSurat && $jenisSurat !== $kegiatan->jenis_surat_tugas_default) {
                        $expectedLabel = SuratTugasValidationService::formatJenisSuratLabel((string) $kegiatan->jenis_surat_tugas_default);

                        return "⚠️ Kegiatan ini ditetapkan menggunakan jenis surat tugas {$expectedLabel}. Ubah Jenis Surat Tugas menjadi {$expectedLabel}.";
                    }

                    if ($kegiatan->has_translok !== true) {
                        return 'Kegiatan ini tanpa alokasi translok khusus.';
                    }

                    $jenisLabel = Constants::JENIS_SURAT_TUGAS_OPTIONS[$kegiatan->jenis_surat_tugas_default ?? ''] ?? 'Fleksibel';
                    $mode = $kegiatan->enforce_kuota_translok ? 'Enforced (Wajib ada di Matriks & Sisa Kuota Cukup)' : 'Monitoring Saja';

                    return "Jenis ST Kegiatan: {$jenisLabel} | Terdaftar di Matriks: {$kegiatan->alokasi_transloks_count} petugas | Mode: {$mode}";
                }),
            Select::make('jenis_peserta')
                ->hidden(function (Get $get) {
                    return $get('jenis_surat_tugas') == null;
                })
                ->options(
                    Constants::JENIS_PESERTA_SURAT_TUGAS
                )
                ->live()
                ->required(),
            Select::make('mitras')
                ->hidden(function (Get $get) {
                    return ! ($get('jenis_peserta') != Constants::JENIS_PESERTA_SURAT_TUGAS_PEGAWAI);
                })
                ->afterStateUpdated(function (?array $state, ?array $old, Set $set) {
                    $set('tgl_mulai_tugas', null);
                })

                ->label('Mitra Ditugaskan')
                ->live()
                ->options(function (Get $get): array {
                    $kegiatanId = $get('kegiatan_id');
                    $jenisSurat = $get('jenis_surat_tugas');
                    if ($kegiatanId && $jenisSurat) {
                        $kegiatan = Kegiatan::find($kegiatanId);
                        $isNonSppdTranslok = ($kegiatan?->jenis_surat_tugas_default === Constants::NON_SPPD);
                        if ($kegiatan && $kegiatan->has_translok === true && ($jenisSurat !== Constants::NON_SPPD || $isNonSppdTranslok)) {
                            $alokasis = AlokasiTranslok::where('kegiatan_id', $kegiatan->id)
                                ->where('jenis_petugas', AlokasiTranslok::JENIS_MITRA)
                                ->with('mitra')
                                ->get()
                                ->keyBy('id_sobat');
                            $usage = app(TranslokQuotaService::class)->getUsageSummaryForKegiatan((string) $kegiatan->id, null, $isNonSppdTranslok);

                            return Mitra::query()
                                ->orderBy('nama_1')
                                ->get()
                                ->mapWithKeys(function (Mitra $m) use ($alokasis, $kegiatan): array {
                                    $sobat = (string) $m->id_sobat;
                                    /** @var AlokasiTranslok|null $alokasi */
                                    $alokasi = $alokasis->get($sobat);
                                    if ($alokasi) {
                                        $label = "{$m->nama_1} [Di Matriks — Jatah: {$alokasi->kuota_translok}x]";
                                    } else {
                                        $label = $kegiatan->enforce_kuota_translok
                                            ? "{$m->nama_1} [❌ Tidak di Matriks]"
                                            : "{$m->nama_1} [Belum di Matriks]";
                                    }

                                    return [$sobat => $label];
                                })
                                ->toArray();
                        }
                    }

                    return Mitra::pluck('nama_1', 'id_sobat')->toArray();
                })
                ->searchDebounce(100)
                ->searchable()
                ->getOptionLabelUsing(function ($value) {
                    if (is_array($value)) {
                        $value = array_filter($value);
                        $value = ! empty($value) ? reset($value) : null;
                    }
                    if (! $value) {
                        return '';
                    }

                    return Mitra::where('id_sobat', $value)->value('nama_1') ?? '';
                })
                ->getOptionLabelsUsing(function ($values) {
                    if (! is_array($values)) {
                        $values = [$values];
                    }
                    $values = array_filter($values);
                    if (empty($values)) {
                        return [];
                    }

                    return Mitra::whereIn('id_sobat', $values)->pluck('nama_1', 'id_sobat')->toArray();
                })
                ->required(function (Get $get) {
                    return $get('jenis_peserta') == Constants::JENIS_PESERTA_SURAT_TUGAS_MITRA
                        || $get('jenis_peserta') == Constants::JENIS_PESERTA_SURAT_TUGAS_PEGAWAI_MITRA;
                })
                ->multiple(),
            Select::make('nips')
                ->hidden(function (Get $get) {
                    return $get('jenis_peserta') == Constants::JENIS_PESERTA_SURAT_TUGAS_MITRA;
                })
                ->afterStateUpdated(function (?array $state, ?array $old, Set $set) {
                    $set('tgl_mulai_tugas', null);
                })
                ->label('Pegawai Ditugaskan')
                ->live()
                ->options(function (Get $get): array {
                    $kegiatanId = $get('kegiatan_id');
                    $jenisSurat = $get('jenis_surat_tugas');
                    if ($kegiatanId && $jenisSurat) {
                        $kegiatan = Kegiatan::find($kegiatanId);
                        $isNonSppdTranslok = ($kegiatan?->jenis_surat_tugas_default === Constants::NON_SPPD);
                        if ($kegiatan && $kegiatan->has_translok === true && ($jenisSurat !== Constants::NON_SPPD || $isNonSppdTranslok)) {
                            $alokasis = AlokasiTranslok::where('kegiatan_id', $kegiatan->id)
                                ->where('jenis_petugas', AlokasiTranslok::JENIS_PEGAWAI)
                                ->get()
                                ->keyBy('nip');
                            $usage = app(TranslokQuotaService::class)->getUsageSummaryForKegiatan((string) $kegiatan->id, null, $isNonSppdTranslok);

                            return Pegawai::query()
                                ->orderBy('nama')
                                ->get()
                                ->mapWithKeys(function (Pegawai $p) use ($alokasis, $usage, $kegiatan): array {
                                    $nip = (string) $p->nip;
                                    /** @var AlokasiTranslok|null $alokasi */
                                    $alokasi = $alokasis->get($nip);
                                    if ($alokasi) {
                                        $used = $usage['by_nip'][$nip] ?? 0;
                                        $sisa = max(0, $alokasi->kuota_translok - $used);
                                        $label = "{$p->nama} [Sisa Translok: {$sisa}/{$alokasi->kuota_translok} hr]";
                                    } else {
                                        $label = $kegiatan->enforce_kuota_translok
                                            ? "{$p->nama} [❌ Tidak di Matriks]"
                                            : "{$p->nama} [Belum di Matriks]";
                                    }

                                    return [$nip => $label];
                                })
                                ->toArray();
                        }
                    }

                    return Pegawai::pluck('nama', 'nip')->toArray();
                })
                ->searchDebounce(100)
                ->searchable()
                ->getOptionLabelUsing(function ($value) {
                    if (is_array($value)) {
                        $value = array_filter($value);
                        $value = ! empty($value) ? reset($value) : null;
                    }
                    if (! $value) {
                        return '';
                    }

                    return Pegawai::where('nip', $value)->value('nama') ?? '';
                })
                ->getOptionLabelsUsing(function ($values) {
                    if (! is_array($values)) {
                        $values = [$values];
                    }
                    $values = array_filter($values);
                    if (empty($values)) {
                        return [];
                    }

                    return Pegawai::whereIn('nip', $values)->pluck('nama', 'nip')->toArray();
                })
                ->required()
                ->multiple(),
            DatePicker::make('tgl_pengajuan_tugas')
                ->native(false)
                ->helperText('Tanggal ini bukan tanggal mulai surat tugas, tapi tanggal Anda membuat pengajuan ini.')
                ->maxDate(now()->endOfDay())
                ->required()
                ->label('Tanggal Anda Membuat Pengajuan Surat Tugas (Hari Ini)')
                ->default(now()->startOfDay())
                ->live(),
            DatePicker::make('tgl_mulai_tugas')
                ->hidden(function (Get $get) {
                    return ! ($get('nips') != null || $get('mitras') != null);
                })
                ->afterStateUpdated(function (?string $state, ?string $old, Set $set) {
                    $set('tgl_akhir_tugas', null);
                })
                ->native(false)
                ->live()
                ->minDate(function (Get $get) {
                    $kegiatan = Kegiatan::find($get('kegiatan_id')) ?? null;

                    return max($get('tgl_pengajuan_tugas'), $kegiatan?->tgl_awal_perjadin);
                })
                ->maxDate(function (Get $get) {
                    $kegiatan = Kegiatan::find($get('kegiatan_id')) ?? null;

                    // if($get('tgl_akhir_tugas')) return $get('tgl_akhir_tugas');
                    return min(now()->addMonth(5), $kegiatan?->tgl_akhir_perjadin, $get('tgl_akhir_tugas'));
                })
                ->disabledDates(function (Get $get) {
                    $nips = (array) ($get('nips') ?? []);
                    $kegiatan = $get('kegiatan_id') ? Kegiatan::find($get('kegiatan_id')) : null;

                    if ($get('jenis_surat_tugas') == Constants::NON_SPPD) {
                        return TranslokQuotaService::isNonSppdTranslok($kegiatan)
                            ? Penugasan::getDisabledDates($nips)
                            : [];
                    }

                    return array_merge(Penugasan::getDisabledDates($nips), TanggalMerah::getLiburDates());
                })
                ->required()
                ->label('Tanggal Mulai Penugasan'),
            DatePicker::make('tgl_akhir_tugas')
                ->hidden(function (Get $get) {
                    return ! (($get('nips') != null || $get('mitras') != null) && $get('tgl_mulai_tugas') != null);
                })
                ->native(false)
                ->live()
                ->minDate(function (Get $get) {
                    if ($get('tgl_mulai_tugas')) {
                        return $get('tgl_mulai_tugas');
                    }

                    return now()->subMonth(2);
                })
                ->maxDate(function (Get $get) {
                    $kegiatan = $get('kegiatan_id') ? Kegiatan::find($get('kegiatan_id')) : null;
                    if (! TranslokQuotaService::isPerjadinOrTranslok((string) $get('jenis_surat_tugas'), $kegiatan)) {
                        return now()->addMonth(5);
                    }

                    return Penugasan::getMinDate($get('tgl_mulai_tugas'), (array) ($get('nips') ?? [])) ?? now()->addMonth(5);
                })
                ->disabledDates(function (Get $get) {
                    $kegiatan = $get('kegiatan_id') ? Kegiatan::find($get('kegiatan_id')) : null;
                    if (! TranslokQuotaService::isPerjadinOrTranslok((string) $get('jenis_surat_tugas'), $kegiatan)) {
                        return [];
                    }

                    return Penugasan::getDisabledDates((array) ($get('nips') ?? []));
                })
                ->required()
                ->label('Tanggal Selesai Penugasan'),
            TextInput::make('tbh_hari_jalan_awal')
                ->hidden(function (Get $get) {
                    if ($get('jenis_surat_tugas') != Constants::PERJALANAN_DINAS_LUAR_KOTA) {
                        return true;
                    }

                    return collect([
                        null,
                        Constants::NON_SPPD,
                    ])->contains($get('jenis_surat_tugas'))
                        || collect([
                            null,
                            Constants::LEVEL_PENUGASAN_TANPA_LOKASI,
                        ])->contains($get('level_tujuan_penugasan'));
                })
                ->required(function (Get $get) {
                    return ! (collect([
                        null,
                        Constants::NON_SPPD,
                    ])->contains($get('jenis_surat_tugas'))
                        || collect([
                            null,
                            Constants::LEVEL_PENUGASAN_TANPA_LOKASI,
                        ])->contains($get('level_tujuan_penugasan')));
                })
                ->placeholder('Masukan jumlah hari')
                ->numeric()
                ->default(0)
                ->label('Tambah Hari Awal Perjalanan'),

            TextInput::make('tbh_hari_jalan_akhir')
                ->hidden(function (Get $get) {
                    if ($get('jenis_surat_tugas') != Constants::PERJALANAN_DINAS_LUAR_KOTA) {
                        return true;
                    }

                    return collect([
                        null,
                        Constants::NON_SPPD,
                    ])->contains($get('jenis_surat_tugas'))
                        || collect([
                            null,
                            Constants::LEVEL_PENUGASAN_TANPA_LOKASI,
                        ])->contains($get('level_tujuan_penugasan'));
                })
                ->required(function (Get $get) {
                    return ! (collect([
                        null,
                        Constants::NON_SPPD,
                    ])->contains($get('jenis_surat_tugas'))
                        || collect([
                            null,
                            Constants::LEVEL_PENUGASAN_TANPA_LOKASI,
                        ])->contains($get('level_tujuan_penugasan')));
                })
                ->placeholder('Masukan jumlah hari')
                ->default(0)
                ->numeric()
                ->label('Tambah Hari Akhir Perjalanan'),
            Select::make('level_tujuan_penugasan')
                ->afterStateUpdated(function (Set $set) {
                    $set('nama_tempat_tujuan', null);
                    $set('prov_ids', null);
                    $set('kabkot_ids', null);
                    $set('kecamatan_ids', null);
                    $set('desa_kel_ids', null);
                })
                ->label('Level Tujuan Penugasan')
                ->options(Constants::LEVEL_PENUGASAN_OPTIONS)
                ->live()
                ->required(),
            TextInput::make('nama_tempat_tujuan')
                ->helperText('Contoh: Kantor BPS Kabupaten Kubu Raya; Kantor BPS Provinsi Kalimantan Barat; Pusat Pendidikan dan Pelatihan')
                ->label('Nama Lokasi Tujuan')
                ->hidden(function (Get $get) {
                    return $get('level_tujuan_penugasan') != Constants::LEVEL_PENUGASAN_NAMA_TEMPAT;
                })
                ->required(function (Get $get) {
                    return $get('level_tujuan_penugasan') == Constants::LEVEL_PENUGASAN_NAMA_TEMPAT;
                }),

            Select::make('prov_ids')
                ->live()
                ->afterStateUpdated(function (Set $set) {
                    $set('kabkot_ids', null);
                    $set('kecamatan_ids', null);
                    $set('desa_kel_ids', null);
                })
                ->label('Provinsi Tujuan')
                ->hidden(function (Get $get) {
                    return collect([
                        null,
                        Constants::LEVEL_PENUGASAN_TANPA_LOKASI,
                        Constants::LEVEL_PENUGASAN_NAMA_TEMPAT,
                    ])->contains($get('level_tujuan_penugasan'));
                })
                ->required(function (Get $get) {
                    return ! collect([
                        null,
                        Constants::LEVEL_PENUGASAN_TANPA_LOKASI,
                        Constants::LEVEL_PENUGASAN_NAMA_TEMPAT,
                    ])->contains($get('level_tujuan_penugasan'));
                })
                ->options(function () {
                    return MasterSls::pluck('provinsi', 'prov_id');
                })
                ->searchable()
                ->getOptionLabelUsing(function ($value) {
                    if (is_array($value)) {
                        $value = array_filter($value);
                        $value = ! empty($value) ? reset($value) : null;
                    }
                    if (! $value) {
                        return '';
                    }

                    return MasterSls::where('prov_id', $value)->value('provinsi') ?? '';
                })
                ->getOptionLabelsUsing(function ($values) {
                    if (! is_array($values)) {
                        $values = [$values];
                    }
                    $values = array_filter($values);
                    if (empty($values)) {
                        return [];
                    }

                    return MasterSls::whereIn('prov_id', $values)->pluck('provinsi', 'prov_id')->toArray();
                }),
            Select::make('kabkot_ids')
                ->afterStateUpdated(function (Set $set) {
                    $set('kecamatan_ids', null);
                    $set('desa_kel_ids', null);
                })
                ->multiple(function (Get $get) {
                    return self::butuhMultipleTujuan($get('jenis_surat_tugas'), $get('level_tujuan_penugasan'), Constants::LEVEL_PENUGASAN_KABUPATEN_KOTA);
                })
                ->live()
                ->required(function (Get $get) {
                    return ! collect([
                        null,
                        Constants::LEVEL_PENUGASAN_TANPA_LOKASI,
                        Constants::LEVEL_PENUGASAN_NAMA_TEMPAT,
                    ])->contains($get('level_tujuan_penugasan'));
                })
                ->hidden(function (Get $get) {
                    return collect([
                        null,
                        Constants::LEVEL_PENUGASAN_TANPA_LOKASI,
                        Constants::LEVEL_PENUGASAN_NAMA_TEMPAT,
                    ])->contains($get('level_tujuan_penugasan'));
                })
                ->label('Kabupaten/Kota Tujuan')
                ->options(function (Get $get) {
                    $provId = $get('prov_ids');
                    if (is_array($provId)) {
                        $provId = array_filter($provId);
                        $provId = ! empty($provId) ? reset($provId) : null;
                    }
                    if (! $provId) {
                        return [];
                    }

                    return MasterSls::where('prov_id', $provId)
                        ->pluck('kabkot', 'kabkot_id');
                })
                ->searchable()
                ->getOptionLabelUsing(function ($value) {
                    if (is_array($value)) {
                        $value = array_filter($value);
                        $value = ! empty($value) ? reset($value) : null;
                    }
                    if (! $value) {
                        return '';
                    }

                    return MasterSls::where('kabkot_id', $value)->value('kabkot') ?? '';
                })
                ->getOptionLabelsUsing(function ($values) {
                    if (! is_array($values)) {
                        $values = [$values];
                    }
                    $values = array_filter($values);
                    if (empty($values)) {
                        return [];
                    }

                    return MasterSls::whereIn('kabkot_id', $values)->pluck('kabkot', 'kabkot_id')->toArray();
                }),
            Select::make('kecamatan_ids')
                ->afterStateUpdated(function (Set $set) {
                    $set('desa_kel_ids', null);
                })
                ->multiple(function (Get $get) {
                    return self::butuhMultipleTujuan($get('jenis_surat_tugas'), $get('level_tujuan_penugasan'), Constants::LEVEL_PENUGASAN_KECAMATAN);
                })
                ->live()
                ->required(function (Get $get) {
                    return ! collect([
                        null,
                        Constants::LEVEL_PENUGASAN_TANPA_LOKASI,
                        Constants::LEVEL_PENUGASAN_KABUPATEN_KOTA,
                        Constants::LEVEL_PENUGASAN_NAMA_TEMPAT,
                    ])->contains($get('level_tujuan_penugasan'));
                })
                ->hidden(function (Get $get) {
                    return collect([
                        null,
                        Constants::LEVEL_PENUGASAN_TANPA_LOKASI,
                        Constants::LEVEL_PENUGASAN_KABUPATEN_KOTA,
                        Constants::LEVEL_PENUGASAN_NAMA_TEMPAT,
                    ])->contains($get('level_tujuan_penugasan'));
                })
                ->label('Kecamatan Tujuan')
                ->options(function (Get $get) {
                    $kabkotIds = $get('kabkot_ids');
                    $query = MasterSls::query();
                    if (is_array($kabkotIds)) {
                        $query->whereIn('kabkot_id', array_filter($kabkotIds));
                    } elseif ($kabkotIds) {
                        $query->where('kabkot_id', $kabkotIds);
                    } else {
                        return [];
                    }

                    return $query->pluck('kecamatan', 'kec_id');
                })
                ->searchable()
                ->getOptionLabelUsing(function ($value) {
                    if (is_array($value)) {
                        $value = array_filter($value);
                        $value = ! empty($value) ? reset($value) : null;
                    }
                    if (! $value) {
                        return '';
                    }

                    return MasterSls::where('kec_id', $value)->value('kecamatan') ?? '';
                })
                ->getOptionLabelsUsing(function ($values) {
                    if (! is_array($values)) {
                        $values = [$values];
                    }
                    $values = array_filter($values);
                    if (empty($values)) {
                        return [];
                    }

                    return MasterSls::whereIn('kec_id', $values)->pluck('kecamatan', 'kec_id')->toArray();
                }),
            Select::make('desa_kel_ids')
                ->multiple(function (Get $get) {
                    return self::butuhMultipleTujuan($get('jenis_surat_tugas'), $get('level_tujuan_penugasan'), Constants::LEVEL_PENUGASAN_DESA_KELURAHAN);
                })
                ->label('Desa/Kelurahan Tujuan')
                ->required(function (Get $get) {
                    return collect([
                        Constants::LEVEL_PENUGASAN_DESA_KELURAHAN,
                    ])->contains($get('level_tujuan_penugasan'));
                })
                ->hidden(function (Get $get) {
                    return ! collect([
                        Constants::LEVEL_PENUGASAN_DESA_KELURAHAN,
                    ])->contains($get('level_tujuan_penugasan'));
                })
                ->options(function (Get $get) {
                    $kecIds = $get('kecamatan_ids');
                    $query = MasterSls::query();
                    if (is_array($kecIds)) {
                        $query->whereIn('kec_id', array_filter($kecIds));
                    } elseif ($kecIds) {
                        $query->where('kec_id', $kecIds);
                    } else {
                        return [];
                    }

                    return $query->pluck('desa_kel', 'desa_kel_id');
                })
                ->searchable()
                ->getOptionLabelUsing(function ($value) {
                    if (is_array($value)) {
                        $value = array_filter($value);
                        $value = ! empty($value) ? reset($value) : null;
                    }
                    if (! $value) {
                        return '';
                    }

                    return MasterSls::where('desa_kel_id', $value)->value('desa_kel') ?? '';
                })
                ->getOptionLabelsUsing(function ($values) {
                    if (! is_array($values)) {
                        $values = [$values];
                    }
                    $values = array_filter($values);
                    if (empty($values)) {
                        return [];
                    }

                    return MasterSls::whereIn('desa_kel_id', $values)->pluck('desa_kel', 'desa_kel_id')->toArray();
                }),
            Select::make('transportasi')
                ->hidden(function (Get $get) {
                    return collect([
                        null,
                        Constants::NON_SPPD,
                    ])->contains($get('jenis_surat_tugas'))
                        || collect([
                            null,
                            Constants::LEVEL_PENUGASAN_TANPA_LOKASI,
                        ])->contains($get('level_tujuan_penugasan'));
                })
                ->options(
                    Constants::JENIS_TRANSPORTASI_OPTIONS
                )
                ->searchable()
                ->required(function (Get $get) {
                    return ! (collect([
                        Constants::NON_SPPD,
                    ])->contains($get('jenis_surat_tugas'))
                        || collect([
                            Constants::LEVEL_PENUGASAN_TANPA_LOKASI,
                        ])->contains($get('level_tujuan_penugasan')));
                }),
        ];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->schema([
            TextInput::make('nip')
                ->required()
                ->maxLength(255),
            TextInput::make('kegiatan_id')
                ->required()
                ->numeric(),
            TextInput::make('jenis_perjadin')
                ->required()
                ->maxLength(255),
            Forms\Components\DateTimePicker::make('tgl_mulai_tugas'),
            Forms\Components\DateTimePicker::make('tgl_akhir_tugas'),
            TextInput::make('tbh_hari_jalan_awal')
                ->default(0)
                ->required()
                ->numeric(),
            TextInput::make('tbh_hari_jalan_akhir')
                ->default(0)
                ->required()
                ->numeric(),
            TextInput::make('prov_id')
                ->required()
                ->maxLength(255),
            TextInput::make('kabkot_id')
                ->required()
                ->maxLength(255),
            TextInput::make('kecamatan_id')
                ->required()
                ->maxLength(255),
            TextInput::make('desa_kel_id')
                ->required()
                ->maxLength(255),
            TextInput::make('jenis_surat_tugas')
                ->required()
                ->maxLength(255),
            TextInput::make('surat_tugas_id')
                ->required()
                ->maxLength(255),
            TextInput::make('pegawai_id')
                ->required()
                ->numeric(),
            TextInput::make('transportasi')
                ->required()
                ->maxLength(255),
        ]);
    }

    /**
     * Eager-load jumlah anggota dan jumlah status DIKIRIM dalam satu grup_id.
     *
     * @param  Builder<Penugasan>  $query
     * @return Builder<Penugasan>
     */
    public static function withGroupCounts(Builder $query): Builder
    {
        return $query->withCount([
            'satuGrupPengajuan',
            'satuGrupPengajuan as grup_pending_count' => fn (Builder $q) => $q->whereHas(
                'riwayatPengajuan',
                fn (Builder $rq) => $rq->where('status', Constants::STATUS_PENGAJUAN_DIKIRIM)
            ),
        ]);
    }

    private static function pendingGroupCount(Penugasan $record): int
    {
        $cached = $record->getAttribute('grup_pending_count');
        if ($cached !== null) {
            return (int) $cached;
        }

        if (empty($record->grup_id)) {
            return 0;
        }

        return $record->satuGrupPengajuan()
            ->whereHas('riwayatPengajuan', fn (Builder $q) => $q->where('status', Constants::STATUS_PENGAJUAN_DIKIRIM))
            ->count();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(function (Builder $query) {
                return self::withGroupCounts($query->with(['riwayatPengajuan']));
            })
            ->defaultSort('penugasans.created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('pegawai.nama')
                    ->toggleable()
                    ->searchable(),
                Tables\Columns\TextColumn::make('kegiatan.nama')
                    ->numeric()
                    ->toggleable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('tgl_perjadin')
                    ->badge()
                    ->label('Tanggal Perjadin')
                    ->toggleable()
                    ->sortable(['tgl_mulai_tugas', 'tgl_akhir_tugas']),
                Tables\Columns\TextColumn::make('tbh_hari_jalan_awal')
                    ->label('Tambah Hari Perjalanan Awal')
                    ->numeric()
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->sortable(),
                Tables\Columns\TextColumn::make('tbh_hari_jalan_akhir')
                    ->label('Tambah Hari Perjalanan Akhir')
                    ->numeric()
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->sortable(),
                Tables\Columns\TextColumn::make('tujuanSuratTugas.provinsi.provinsi')
                    ->label('Provinsi')
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->searchable(),
                Tables\Columns\TextColumn::make('tujuanSuratTugas.kabkot.kabkot')
                    ->label('Kabupaten/Kota')
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->searchable(),
                Tables\Columns\TextColumn::make('tujuanSuratTugas.kecamatan.kecamatan')
                    ->label('Kecamatan')
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->searchable(),
                Tables\Columns\TextColumn::make('tujuanSuratTugas.desa.desa_kel')
                    ->label('Desa/Kelurahan')
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->searchable(),
                Tables\Columns\TextColumn::make('jenis_surat_tugas')
                    ->label('Jenis Surat Tugas')
                    ->state(function (Penugasan $record): string {
                        return $record->jenis_surat;
                    })
                    ->toggleable()
                    ->searchable(),
                Tables\Columns\TextColumn::make('surat_tugas_id')
                    ->label('Nomor Surat Tugas')
                    ->toggleable()
                    ->searchable(),
                Tables\Columns\TextColumn::make('plh.nama')
                    ->label('Penyetuju')
                    ->numeric()
                    ->toggleable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('riawayatPengajuan.status')
                    ->badge()
                    ->state(function (Penugasan $record): string {
                        return $record->riwayatPengajuan?->last_status ?? '';
                    })
                    ->toggleable()
                    ->label('Status'),
                // ->searchable(),
                Tables\Columns\TextColumn::make('transportasi')
                    ->state(function (Penugasan $record): string {
                        return $record->jenis_transportasi;
                    })
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->searchable(),
                Tables\Columns\TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters(self::formFilterPengajuan())
            ->actions([
                EditAction::make()
                    ->visible(function () {
                        return auth()->user()->hasRole('operator_umum');
                    }),
                Action::make('lihat')
                    ->modalHeading('Pengajuan Surat Tugas')
                    ->disabledForm()
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Close')
                    ->mountUsing(function (Schema $form, Penugasan $record) {
                        $status = $record->riwayatPengajuan?->status;
                        $useGrup = in_array($status, [
                            Constants::STATUS_PENGAJUAN_DIKIRIM,
                            Constants::STATUS_PENGAJUAN_PERLU_REVISI,
                        ], true) && ! empty($record->grup_id);

                        if ($useGrup) {
                            $pegawais = Pegawai::whereIn('nip', $record->satuGrupPengajuan()->whereNotNull('nip')->pluck('nip'));
                            $mitras = Mitra::whereIn('id_sobat', $record->satuGrupPengajuan()->whereNotNull('id_sobat')->pluck('id_sobat'));
                        } else {
                            $pegawais = Pegawai::whereIn('nip', $record->satuSurat()->whereHas('riwayatPengajuan', function ($query) {
                                $query->where('status', Constants::STATUS_PENGAJUAN_DISETUJUI);
                            })->pluck('nip'));
                            $mitras = Mitra::whereIn('id_sobat', $record->satuSurat()->whereHas('riwayatPengajuan', function ($query) {
                                $query->where('status', Constants::STATUS_PENGAJUAN_DISETUJUI);
                            })->pluck('id_sobat'));
                        }
                        $form->fill([
                            ...$record->toArray(),
                            ...[
                                'id' => $record->id,
                                'catatan_butuh_perbaikan' => $record->riwayatPengajuan->catatan_butuh_perbaikan,
                                'nama_pegawai' => $pegawais->pluck('nip'),
                                'nama_mitra' => $mitras->pluck('id_sobat'),
                                'prov_ids' => $record->tujuanSuratTugas->pluck('prov_id'),
                                'kabkot_ids' => $record->tujuanSuratTugas->pluck('kabkot_id'),
                                'kecamatan_ids' => $record->tujuanSuratTugas->pluck('kecamatan_id'),
                                'desa_kel_ids' => $record->tujuanSuratTugas->pluck('desa_kel_id'),
                                // "id"=>$record->id,
                                // "id"=>$record->id,
                            ],
                        ]);
                    })
                    ->form([
                        Hidden::make('id'),
                        Textarea::make('catatan_butuh_perbaikan')
                            ->disabled()
                            ->label('Yang Perlu Diperbaiki:'),
                        ...self::formLihatPengajuan(),
                    ]),
                Action::make('setujui')
                    ->visible(function (Penugasan $record) {
                        return $record->canSetujui();
                    })
                    ->action(function (Penugasan $record) {
                        if ($record->setujui()) {
                            return self::notify('success', 'Penugasan berhasil disetujui');
                        }

                        return self::notify('danger', 'Aksi penyetujuan gagal');
                    })
                    ->label('Setujui'),
                Action::make('setujui_grup')
                    ->label(fn (Penugasan $record): string => 'Setujui Grup ('.self::pendingGroupCount($record).')')
                    ->icon('heroicon-o-check-badge')
                    ->color('success')
                    ->visible(fn (Penugasan $record): bool => $record->canSetujui()
                        && ! empty($record->grup_id)
                        && self::pendingGroupCount($record) > 1)
                    ->requiresConfirmation()
                    ->modalHeading('Setujui Seluruh Surat Tugas dalam 1 Grup?')
                    ->modalDescription(function (Penugasan $record): string {
                        $count = self::pendingGroupCount($record);
                        $kegiatanNama = $record->kegiatan->nama ?? '-';

                        return "Sebanyak {$count} pengajuan Surat Tugas pada kegiatan \"{$kegiatanNama}\" akan disetujui sekaligus dan memakai 1 nomor ST"
                            .($record->jenis_surat_tugas !== Constants::NON_SPPD ? ' (serta 1 nomor SPD).' : '.');
                    })
                    ->action(function (Penugasan $record): void {
                        try {
                            $res = app(SuratTugasService::class)->approveGroup((string) $record->grup_id, checkRole: true);
                            $nomor = $res['nomor_st'] ? " (No. ST: {$res['nomor_st']})" : '';
                            self::notify('success', "Berhasil menyetujui {$res['approved']} pengajuan dalam 1 grup{$nomor}.");
                        } catch (\Throwable $e) {
                            Notification::make()
                                ->title('Persetujuan Grup Ditolak')
                                ->body($e->getMessage())
                                ->danger()
                                ->persistent()
                                ->send();
                        }
                    }),
                Action::make('batalkan')
                    ->visible(function (Penugasan $record) {
                        return $record->canBatalkan();
                    })
                    ->requiresConfirmation()
                    ->modalDescription('Apakah anda yakin akan membatalkan pengajuan ini? (Pengajuan ini perlu dibuat ulang jika ingin diajukan kembali)')
                    ->action(function (Penugasan $record) {
                        if ($record->batalkan()) {
                            return self::notify('success', 'Penugasan berhasil dibatalkan');
                        }

                        return self::notify('danger', 'Aksi pembatalan gagal');
                    })
                    ->label('Batalkan'),
                Action::make('tolak')
                    ->visible(function (Penugasan $record) {
                        return $record->canTolak();
                    })
                    ->action(function (Penugasan $record) {
                        if ($record->tolak()) {
                            return self::notify('success', 'Penugasan berhasil ditolak');
                        }

                        return self::notify('danger', 'Aksi penolakan gagal');
                    })
                    ->label('Tolak'),
                Action::make('tolak_grup')
                    ->label(fn (Penugasan $record): string => 'Tolak Grup ('.self::pendingGroupCount($record).')')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->visible(fn (Penugasan $record): bool => $record->canTolak()
                        && ! empty($record->grup_id)
                        && self::pendingGroupCount($record) > 1)
                    ->requiresConfirmation()
                    ->modalHeading('Tolak Seluruh Surat Tugas dalam 1 Grup?')
                    ->modalDescription(fn (Penugasan $record): string => 'Sebanyak '.self::pendingGroupCount($record).' pengajuan pada grup ini akan ditolak sekaligus.')
                    ->action(function (Penugasan $record): void {
                        $res = app(SuratTugasService::class)->rejectGroup((string) $record->grup_id, checkRole: true);
                        self::notify(
                            $res['rejected'] > 0 ? 'success' : 'danger',
                            $res['rejected'] > 0
                                ? "Berhasil menolak {$res['rejected']} pengajuan dalam 1 grup."
                                : 'Aksi penolakan grup gagal.'
                        );
                    }),
                // Action::make("cetak")
                //     ->visible(function (Penugasan $record){
                //         return $record->canCetak();
                //     ;})
                //     ->action(function (Penugasan $record){
                //         if($record->cetak())
                //         return self::notify("success","Penugasan berhasil dicetak");
                //         return self::notify("danger","Aksi pencetakan gagal");
                //     })
                //     ->label("Cetak"),
                Action::make('kumpulkan')
                    ->visible(function (Penugasan $record) {
                        return $record->canKumpulkan();
                    })
                    ->requiresConfirmation()
                    ->modalDescription("Apakah anda yakin akan mengubah status ini menjadi 'Dikumpulkan'?")
                    ->action(function (Penugasan $record) {
                        if ($record->kumpulkan()) {
                            return self::notify('success', 'Penugasan berhasil dikumpulkan');
                        }

                        return self::notify('danger', 'Aksi pengumpulan gagal');
                    })
                    ->label('Kumpulkan'),
                Action::make('batalkanPengumpulan')
                    ->visible(function (Penugasan $record) {
                        return $record->canBatalkanPengumpulan();
                    })
                    ->requiresConfirmation()
                    ->modalDescription("Apakah anda yakin akan mengubah status ini menjadi 'Dicetak'?")
                    ->action(function (Penugasan $record) {
                        if ($record->batalkanPengumpulan()) {
                            return self::notify('success', "Penugasan berhasil diubah menjadi 'Dicetak'");
                        }

                        return self::notify('danger', 'Aksi perubahan gagal');
                    })
                    ->label('Batalkan Pengumpulan'),
                Action::make('Cairkan')
                    ->visible(function (Penugasan $record) {
                        return $record->canCairkan();
                    })
                    ->action(function (Penugasan $record) {
                        if ($record->cairkan()) {
                            return self::notify('success', 'Penugasan berhasil dicairkan');
                        }

                        return self::notify('danger', 'Aksi pencairan gagal');
                    })
                    ->label('Cairkan'),
                Action::make('revisi')
                    ->mountUsing(function (Schema $form, Penugasan $record) {
                        $form->fill([
                            ...$record->toArray(),
                            ...[
                                'id' => $record->id,
                                'catatan_butuh_perbaikan' => $record->riwayatPengajuan->catatan_butuh_perbaikan,
                            ],
                        ]);
                    })

                    ->visible(function (Penugasan $record) {
                        return $record->canPerluPerbaikan();
                    })
                    ->label('Arahkan Revisi')
                    ->form([
                        Hidden::make('id'),
                        Textarea::make('catatan_butuh_perbaikan')
                            ->required()
                            ->label('Yang Perlu Diperbaiki:'),
                        Select::make('jenis_surat_tugas')
                            ->options(
                                Constants::JENIS_SURAT_TUGAS_OPTIONS
                            )
                            ->searchable()
                            ->disabled(),
                        Select::make('nip')
                            ->label('Pegawai')
                            ->options(function () {
                                return Pegawai::pluck('nama', 'nip')->toArray();
                            })
                            ->searchDebounce(100)
                            ->searchable(['nama'])
                            ->disabled(),
                        Select::make('kegiatan_id')
                            ->label('Kegiatan')
                            ->relationship('kegiatan', 'id')
                            ->searchDebounce(100)
                            ->getOptionLabelFromRecordUsing(fn (Kegiatan $record) => $record->nama)
                            ->disabled()
                            ->searchable(['nama']),
                        DatePicker::make('tgl_mulai_tugas')
                            ->disabled()
                            ->label('Tanggal Mulai Penugasan'),
                        DatePicker::make('tgl_akhir_tugas')
                            ->disabled()
                            ->label('Tanggal Selesai Penugasan'),
                        TextInput::make('tbh_hari_jalan_awal')
                            ->disabled()
                            ->placeholder('Masukan tanggal')
                            ->numeric()
                            ->label('Tambah Hari Awal Perjalanan'),
                        TextInput::make('tbh_hari_jalan_akhir')
                            ->disabled()
                            ->placeholder('Masukan tanggal')
                            ->numeric()
                            ->label('Tambah Hari Akhir Perjalanan'),
                        Select::make('prov_id')
                            ->label('Provinsi')
                            ->disabled()
                            ->options(fn () => MasterSls::pluck('provinsi', 'prov_id'))
                            ->searchDebounce(100)
                            ->searchable(),
                        Select::make('kabkot_id')
                            ->disabled()
                            ->label('Kabupaten/Kota')
                            ->options(fn () => MasterSls::pluck('kabkot', 'kabkot_id'))
                            ->searchDebounce(100)
                            ->searchable(),
                        Select::make('kecamatan_id')
                            ->disabled()
                            ->label('Kecamatan')
                            ->options(fn () => MasterSls::pluck('kecamatan', 'kec_id'))
                            ->searchDebounce(100)
                            ->searchable(),
                        Select::make('desa_kel_id')
                            ->label('Desa/Kelurahan')
                            ->disabled()
                            ->options(fn () => MasterSls::pluck('desa_kel', 'desa_kel_id'))
                            ->searchDebounce(100)
                            ->searchable(),
                        Select::make('transportasi')
                            ->options(
                                Constants::JENIS_TRANSPORTASI_OPTIONS
                            )
                            ->searchable()
                            ->disabled(),
                    ])
                    ->action(function (array $data) {
                        if (Penugasan::perluPerbaikan($data)) {
                            return self::notify('success', 'Arahan perbaikan berhasil dikirim');
                        }

                        return self::notify('danger', 'Arahan perbaikan gagal dikirim');
                    }),
                Action::make('ajukan_revisi')
                    ->label('Perbaiki')
                    ->visible(function (Penugasan $record) {
                        return $record->canAjukanRevisi();
                    })
                    ->mountUsing(function (Schema $form, Penugasan $record) {
                        $form->fill([
                            ...$record->toArray(),
                            ...[
                                'id' => $record->id,
                                'catatan_butuh_perbaikan' => $record->riwayatPengajuan->catatan_butuh_perbaikan,
                            ],
                        ]);
                    })
                    ->form([
                        Hidden::make('id'),
                        Textarea::make('catatan_butuh_perbaikan')
                            ->label('Catatan Revisi')
                            ->disabled(),
                        Select::make('kegiatan_id')
                            ->label('Kegiatan')
                            ->relationship('kegiatan', 'id')
                            ->searchDebounce(100)
                            ->getOptionLabelFromRecordUsing(fn (Kegiatan $record) => $record->nama)
                            ->live()
                            ->afterStateUpdated(function (?string $state, Set $set): void {
                                if (! $state) {
                                    return;
                                }
                                $defaultJenis = Kegiatan::whereKey($state)->value('jenis_surat_tugas_default');
                                if ($defaultJenis) {
                                    $set('jenis_surat_tugas', $defaultJenis);
                                    if ($defaultJenis === Constants::NON_SPPD) {
                                        $set('transportasi', null);
                                    }
                                }
                            })
                            ->required()
                            ->searchable(['nama']),
                        Select::make('jenis_surat_tugas')
                            ->options(
                                Constants::JENIS_SURAT_TUGAS_OPTIONS
                            )
                            ->searchable()
                            ->disabled(fn (Get $get): bool => self::kegiatanHasLockedJenisSurat($get('kegiatan_id')))
                            ->dehydrated(true)
                            ->required(),
                        Select::make('nip')
                            ->label('Pegawai')
                            ->options(function () {
                                return Pegawai::pluck('nama', 'nip')->toArray();
                            })
                            ->searchDebounce(100)
                            ->searchable(['nama'])
                            ->required(),
                        DatePicker::make('tgl_mulai_tugas')
                            ->required()
                            ->label('Tanggal Mulai Penugasan'),
                        DatePicker::make('tgl_akhir_tugas')
                            ->required()
                            ->label('Tanggal Selesai Penugasan'),
                        TextInput::make('tbh_hari_jalan_awal')
                            ->required()
                            ->placeholder('Masukan tanggal')
                            ->numeric()
                            ->label('Tambah Hari Awal Perjalanan'),
                        TextInput::make('tbh_hari_jalan_akhir')
                            ->required()
                            ->placeholder('Masukan tanggal')
                            ->numeric()
                            ->label('Tambah Hari Akhir Perjalanan'),
                        Select::make('prov_id')
                            ->label('Provinsi')
                            ->required()
                            ->live()
                            ->afterStateUpdated(function (Set $set) {
                                $set('kabkot_id', null);
                                $set('kecamatan_id', null);
                                $set('desa_kel_id', null);
                            })
                            ->options(fn () => MasterSls::pluck('provinsi', 'prov_id'))
                            ->searchDebounce(100)
                            ->searchable(),
                        Select::make('kabkot_id')
                            ->required()
                            ->label('Kabupaten/Kota')
                            ->live()
                            ->afterStateUpdated(function (Set $set) {
                                $set('kecamatan_id', null);
                                $set('desa_kel_id', null);
                            })
                            ->options(function (Get $get) {
                                return MasterSls::when($get('prov_id'), fn ($q, $prov) => $q->where('prov_id', $prov))
                                    ->pluck('kabkot', 'kabkot_id');
                            })
                            ->searchDebounce(100)
                            ->searchable(),
                        Select::make('kecamatan_id')
                            ->required()
                            ->label('Kecamatan')
                            ->live()
                            ->afterStateUpdated(function (Set $set) {
                                $set('desa_kel_id', null);
                            })
                            ->options(function (Get $get) {
                                return MasterSls::when($get('kabkot_id'), fn ($q, $kabkot) => $q->where('kabkot_id', $kabkot))
                                    ->pluck('kecamatan', 'kec_id');
                            })
                            ->searchDebounce(100)
                            ->searchable(),
                        Select::make('desa_kel_id')
                            ->label('Desa/Kelurahan')
                            ->options(function (Get $get) {
                                return MasterSls::when($get('kecamatan_id'), fn ($q, $kec) => $q->where('kec_id', $kec))
                                    ->pluck('desa_kel', 'desa_kel_id');
                            })
                            ->searchDebounce(100)
                            ->searchable(),
                        Select::make('transportasi')
                            ->options(
                                Constants::JENIS_TRANSPORTASI_OPTIONS
                            )
                            ->searchable()
                            ->required(),
                    ])
                    ->action(function (array $data) {
                        // dd($data);
                        if (Penugasan::ajukanRevisi($data)) {
                            return self::notify('success', 'Revisi pengajuan berhasil dikirim');
                        }

                        return self::notify('danger', 'Revisi pengajuan berhasil dikirim');
                    }),
            ])
            ->bulkActions([
                BulkActionGroup::make([
                    BulkAction::make('bulk_setujui')
                        ->label('Setujui Terpilih')
                        ->icon('heroicon-o-check-circle')
                        ->color('success')
                        ->requiresConfirmation()
                        ->modalHeading('Setujui Surat Tugas Terpilih')
                        ->modalDescription('Semua pengajuan surat tugas terpilih yang memenuhi syarat persetujuan Anda akan disetujui sekaligus. Pengajuan yang bukan wewenang Anda atau sudah diproses akan dilewati.')
                        ->action(function (Collection $records) {
                            $approved = 0;
                            $skipped = 0;

                            foreach ($records as $record) {
                                /** @var Penugasan $record */
                                if ($record->canSetujui() && $record->setujui()) {
                                    $approved++;
                                } else {
                                    $skipped++;
                                }
                            }

                            Notification::make()
                                ->title("Persetujuan Massal Selesai")
                                ->body("Berhasil disetujui: {$approved} pengajuan." . ($skipped > 0 ? " Dilewati: {$skipped} pengajuan." : ''))
                                ->color($approved > 0 ? 'success' : 'warning')
                                ->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPenugasans::route('/'),
            // 'create' => Pages\CreatePenugasan::route('/create'),
            'edit' => Pages\EditPenugasan::route('/{record}/edit'),
        ];
    }

    public static function notify(string $notificationStatus, string $title)
    {
        if ($notificationStatus == 'success') {
            Notification::make()
                ->title($title)
                ->success()
                ->send();
        }
        if ($notificationStatus == 'danger') {
            Notification::make()
                ->title($title)
                ->danger()
                ->send();
        }
    }

    public static function butuhMultipleTujuan($jenis_surat, $level_tujuan_penugasan, $level_tujuan_field)
    {
        if ($jenis_surat == Constants::NON_SPPD) {
            if ($level_tujuan_field == $level_tujuan_penugasan) {
                return true;
            }
        }

        return false;
    }
}
