<?php

namespace App\Filament\Support;

use App\Models\KlasifikasiSurat;
use App\Models\NomorSurat;
use App\Services\Surat\AgendaSuratService;
use App\Services\Surat\KlasifikasiSuratAdvisorService;
use App\Supports\Constants;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;

/**
 * Helper Filament bersama untuk alokasi / booking / klaim / input manual nomor surat
 * dengan bantuan AI klasifikasi arsip dan guardrail kepatuhan PerBPS 1/2023 + BSrE.
 */
class AgendaSuratAction
{
    /**
     * @param  array<string, mixed>  $defaults
     * @return array<int, mixed>
     */
    public static function formSchema(array $defaults = []): array
    {
        $defaultJenis = (string) ($defaults['jenis'] ?? Constants::JENIS_NOMOR_SURAT_KELUAR);
        $defaultUnit = (string) ($defaults['kode_unit'] ?? config('satker.kode_surat', config('satker.kode', '6104').'1'));

        return [
            Section::make('Preview Nomor & Kepatuhan Tanggal')
                ->schema([
                    Placeholder::make('preview_nomor_box')
                        ->label('Nomor yang akan diterbitkan / dicatat')
                        ->content(function (Get $get): HtmlString {
                            $preview = app(AgendaSuratService::class)->previewNomor([
                                'mode' => $get('mode') ?? 'auto',
                                'reserved_id' => $get('reserved_id'),
                                'jenis' => $get('jenis') ?? Constants::JENIS_NOMOR_SURAT_KELUAR,
                                'sifat' => $get('sifat') ?? 'B',
                                'nomor' => $get('nomor'),
                                'sub_nomor' => $get('sub_nomor'),
                                'sub_huruf' => $get('sub_huruf'),
                                'nomor_formatted' => $get('nomor_formatted'),
                                'kode_unit' => $get('kode_unit'),
                                'kode_klasifikasi' => $get('kode_klasifikasi'),
                                'tanggal_nomor' => $get('tanggal_nomor') ?? now()->toDateString(),
                            ]);

                            return new HtmlString(
                                '<div class="rounded-md border border-primary-200 bg-primary-50 px-3 py-2 font-mono text-base font-bold text-primary-900 dark:border-primary-800 dark:bg-primary-950/40 dark:text-primary-200">'
                                .e($preview)
                                .'</div>'
                            );
                        }),

                    Placeholder::make('compliance_banner')
                        ->label('Status Kepatuhan Audit')
                        ->content(function (Get $get): HtmlString {
                            $mode = (string) ($get('mode') ?? 'auto');
                            if ($mode === 'claim_reserved') {
                                return new HtmlString('<div class="rounded-md border border-sky-200 bg-sky-50 px-3 py-2 text-xs text-sky-900 dark:border-sky-800 dark:bg-sky-950/40 dark:text-sky-200">Mengklaim slot nomor yang sebelumnya sudah di-tag/dipesan. Jejak pengklaim & waktu klaim dicatat otomatis.</div>');
                            }
                            $jenis = (string) ($get('jenis') ?? Constants::JENIS_NOMOR_SURAT_KELUAR);
                            $tgl = Carbon::parse($get('tanggal_nomor') ?? now()->toDateString());
                            $usesTte = (bool) ($get('uses_tte') ?? false);
                            $res = app(AgendaSuratService::class)->evaluateDateCompliance($jenis, $tgl, $usesTte);

                            $classes = match ($res['level']) {
                                'blocked_backdate_tte' => 'border-rose-300 bg-rose-50 text-rose-900 dark:border-rose-800 dark:bg-rose-950/40 dark:text-rose-200',
                                'warning_backdate_basah', 'warning_sisipan' => 'border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200',
                                default => 'border-emerald-200 bg-emerald-50 text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-200',
                            };

                            return new HtmlString('<div class="rounded-md border px-3 py-2 text-xs '.$classes.'">'.e($res['message']).'</div>');
                        }),
                ])
                ->columns(1),

            Section::make('Detail Penomoran & Klasifikasi Arsip')
                ->schema([
                    Select::make('mode')
                        ->label('Mode Pengambilan')
                        ->options([
                            'auto' => 'Otomatis (Urut / Sisipan .1)',
                            'reserve' => 'Tag / Booking Slot di Tanggal Tertentu',
                            'claim_reserved' => 'Pakai Slot yang Sudah Di-Tag',
                            'manual' => 'Manual / Nomor Lama GSheet',
                        ])
                        ->default((string) ($defaults['mode'] ?? 'auto'))
                        ->required()
                        ->live(),

                    Select::make('jenis')
                        ->label('Jenis Register')
                        ->options(Constants::JENIS_NOMOR_SURAT_AGENDA_OPTIONS)
                        ->default($defaultJenis)
                        ->required()
                        ->live()
                        ->afterStateUpdated(fn (Set $set) => $set('reserved_id', null)),

                    Select::make('reserved_id')
                        ->label('Pilih Slot Di-Tag yang Tersedia')
                        ->options(function (Get $get): array {
                            $jenis = (string) ($get('jenis') ?? Constants::JENIS_NOMOR_SURAT_KELUAR);
                            $tgl = $get('tanggal_nomor') ? Carbon::parse($get('tanggal_nomor'))->year : null;

                            return app(AgendaSuratService::class)
                                ->availableReservedSlots($jenis, $tgl)
                                ->mapWithKeys(fn (NomorSurat $s): array => [
                                    $s->id => $s->display_nomor.' — '.($s->tanggal_nomor ? Carbon::parse($s->tanggal_nomor)->format('d/m/Y') : '-').($s->perihal ? " ({$s->perihal})" : ''),
                                ])
                                ->all();
                        })
                        ->searchable()
                        ->live()
                        ->visible(fn (Get $get): bool => ($get('mode') ?? '') === 'claim_reserved')
                        ->required(fn (Get $get): bool => ($get('mode') ?? '') === 'claim_reserved'),

                    DatePicker::make('tanggal_nomor')
                        ->label('Tanggal Surat / Penetapan')
                        ->default((string) ($defaults['tanggal_nomor'] ?? now()->toDateString()))
                        ->required(fn (Get $get): bool => ($get('mode') ?? '') !== 'claim_reserved')
                        ->visible(fn (Get $get): bool => ($get('mode') ?? '') !== 'claim_reserved')
                        ->live(),

                    Toggle::make('uses_tte')
                        ->label('Ditandatangani via TTE BSrE / SRIKANDI?')
                        ->helperText('Jika aktif, tanggal mundur (backdate) diblokir demi integritas timestamp kriptografis.')
                        ->default(false)
                        ->visible(fn (Get $get): bool => ($get('mode') ?? '') !== 'claim_reserved')
                        ->live(),

                    TextInput::make('perihal')
                        ->label('Perihal / Judul Surat')
                        ->placeholder('Contoh: Undangan Pelatihan Petugas Survei IMK 2026')
                        ->default((string) ($defaults['perihal'] ?? ''))
                        ->maxLength(500)
                        ->columnSpanFull()
                        ->hintAction(
                            Action::make('suggest_klasifikasi_ai')
                                ->label('Sarankan Klasifikasi & Unit (AI)')
                                ->icon('heroicon-o-sparkles')
                                ->color('primary')
                                ->action(function (Get $get, Set $set): void {
                                    $perihal = trim((string) ($get('perihal') ?? ''));
                                    if ($perihal === '') {
                                        Notification::make()
                                            ->warning()
                                            ->title('Isi perihal terlebih dahulu')
                                            ->body('AI memerlukan perihal agar dapat memilih kode klasifikasi arsip resmi.')
                                            ->send();

                                        return;
                                    }
                                    $rec = app(KlasifikasiSuratAdvisorService::class)->recommend(
                                        $perihal,
                                        (string) ($get('pembuat') ?? ''),
                                        $get('jenis') ? (string) $get('jenis') : null,
                                        true,
                                    );
                                    $set('kode_klasifikasi', $rec['kode_klasifikasi']);
                                    $set('kode_unit', $rec['kode_unit']);
                                    $set('sifat', $rec['sifat']);
                                    $set('ai_suggested', $rec['source'] === 'ai');

                                    Notification::make()
                                        ->success()
                                        ->title($rec['source'] === 'ai' ? 'Saran AI diterapkan' : 'Saran deterministik diterapkan')
                                        ->body("{$rec['kode_klasifikasi']} ({$rec['kode_unit']}) — {$rec['rationale']}")
                                        ->send();
                                })
                        ),

                    Select::make('kode_unit')
                        ->label('Kode Unit Pengolah')
                        ->options(config('satker.agenda_surat.units', []))
                        ->default($defaultUnit)
                        ->searchable()
                        ->live()
                        ->visible(fn (Get $get): bool => in_array($get('jenis'), [
                            Constants::JENIS_NOMOR_SURAT_KELUAR,
                            Constants::JENIS_NOMOR_SURAT_PESANAN,
                        ], true)),

                    Select::make('kode_klasifikasi')
                        ->label('Kode Klasifikasi Arsip')
                        ->searchable()
                        ->getSearchResultsUsing(fn (string $search): array => KlasifikasiSurat::query()
                            ->where('aktif', true)
                            ->where(fn ($q) => $q->where('kode', 'like', "%{$search}%")->orWhere('uraian', 'like', "%{$search}%"))
                            ->orderBy('kode')
                            ->limit(30)
                            ->get()
                            ->mapWithKeys(fn (KlasifikasiSurat $k): array => [$k->kode => "{$k->kode} — ".mb_strimwidth($k->uraian, 0, 70, '...')])
                            ->all())
                        ->getOptionLabelUsing(function (?string $value): ?string {
                            if (! $value) {
                                return null;
                            }
                            $k = KlasifikasiSurat::where('kode', $value)->first();

                            return $k ? "{$k->kode} — ".mb_strimwidth($k->uraian, 0, 70, '...') : $value;
                        })
                        ->live()
                        ->visible(fn (Get $get): bool => in_array($get('jenis'), [
                            Constants::JENIS_NOMOR_SURAT_KELUAR,
                        ], true)),

                    Select::make('sifat')
                        ->label('Sifat Naskah')
                        ->options([
                            'B' => 'B — Biasa',
                            'R' => 'R — Rahasia',
                            'S' => 'S — Segera',
                            'T' => 'T — Terbatas',
                        ])
                        ->default('B')
                        ->live()
                        ->visible(fn (Get $get): bool => ($get('jenis') ?? '') === Constants::JENIS_NOMOR_SURAT_KELUAR),

                    TextInput::make('pembuat')
                        ->label('Tim Kerja / Pembuat')
                        ->default((string) ($defaults['pembuat'] ?? ''))
                        ->maxLength(120),

                    TextInput::make('tujuan')
                        ->label('Tujuan Surat')
                        ->maxLength(255),

                    TextInput::make('link_dokumen')
                        ->label('Tautan Dokumen (GDrive / Arsip)')
                        ->url()
                        ->maxLength(500)
                        ->columnSpanFull(),

                    TextInput::make('nomor')
                        ->label('Nomor Urut Manual')
                        ->numeric()
                        ->visible(fn (Get $get): bool => ($get('mode') ?? '') === 'manual')
                        ->live(),

                    TextInput::make('sub_nomor')
                        ->label('Sub-Nomor Sisipan (opsional)')
                        ->numeric()
                        ->placeholder('1 untuk .1')
                        ->visible(fn (Get $get): bool => ($get('mode') ?? '') === 'manual')
                        ->live(),

                    TextInput::make('sub_huruf')
                        ->label('Akhiran Huruf (opsional)')
                        ->maxLength(4)
                        ->placeholder('a/b')
                        ->visible(fn (Get $get): bool => ($get('mode') ?? '') === 'manual')
                        ->live(),

                    TextInput::make('nomor_formatted')
                        ->label('Override String Nomor Lengkap (opsional)')
                        ->placeholder('Contoh: 016.1/KPA/2026')
                        ->visible(fn (Get $get): bool => ($get('mode') ?? '') === 'manual')
                        ->live()
                        ->columnSpanFull(),

                    TextInput::make('alasan_tanggal_mundur')
                        ->label('Alasan Tanggal Mundur / Sisipan (Wajib bila backdate/sisipan)')
                        ->placeholder('Contoh: Penyelarasan nomor SK/register historis TTD basah pra-migrasi Dokter V')
                        ->maxLength(255)
                        ->visible(fn (Get $get): bool => ($get('mode') ?? '') !== 'claim_reserved')
                        ->required(function (Get $get): bool {
                            if (($get('mode') ?? '') === 'claim_reserved') {
                                return false;
                            }
                            $res = app(AgendaSuratService::class)->evaluateDateCompliance(
                                (string) ($get('jenis') ?? Constants::JENIS_NOMOR_SURAT_KELUAR),
                                Carbon::parse($get('tanggal_nomor') ?? now()->toDateString()),
                                (bool) ($get('uses_tte') ?? false),
                            );

                            return $res['requires_reason'];
                        })
                        ->columnSpanFull(),

                    Hidden::make('ai_suggested')->default(false),
                ])
                ->columns(2),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function execute(array $data, ?string $kegiatanManmitId = null, ?int $honorId = null): ?NomorSurat
    {
        if ($kegiatanManmitId !== null) {
            $data['kegiatan_manmit_id'] = $kegiatanManmitId;
        }
        if ($honorId !== null) {
            $data['honor_id'] = $honorId;
        }

        try {
            $record = app(AgendaSuratService::class)->allocate($data, auth()->id());

            Notification::make()
                ->success()
                ->title('Nomor surat berhasil dicatat')
                ->body("{$record->display_nomor} (status: {$record->status})")
                ->send();

            return $record;
        } catch (\Throwable $e) {
            Notification::make()
                ->danger()
                ->title('Gagal mencatat nomor surat')
                ->body($e->getMessage())
                ->send();

            return null;
        }
    }
}
