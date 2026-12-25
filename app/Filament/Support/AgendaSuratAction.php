<?php

namespace App\Filament\Support;

use App\Models\KlasifikasiSurat;
use App\Models\NomorSurat;
use App\Services\Surat\AgendaSuratService;
use App\Services\Surat\KlasifikasiSuratAdvisorService;
use App\Supports\Constants;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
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
 * Helper Filament bersama untuk alokasi / booking / klaim / input manual nomor surat.
 *
 * Dirancang ramah untuk dua alur sekaligus:
 * - Tepat waktu (default): pilih tanggal hari ini -> 1 klik tanpa kolom alasan tambahan.
 * - Sudah terlewat (non-TTE): otomatis sisipan (.1/.2) dengan preview nomor jangkar,
 *   preset alasan 1-klik, serta opsi klaim slot di-tag atau input manual dari GSheet.
 *
 * Asistensi AI membaca perihal + tujuan + pembuat untuk menyarankan kode klasifikasi,
 * unit pengolah, jenis register, dan sifat naskah dari tabel resmi `klasifikasi_surats`.
 */
class AgendaSuratAction
{
    public const PRESET_ALASAN = [
        'Terlewat / disusun pasca-kegiatan (TTD basah)' => 'Terlewat / disusun pasca-kegiatan (TTD basah)',
        'Penyelarasan arsip / nomor Google Sheet lama' => 'Penyelarasan arsip / nomor Google Sheet lama',
        'Perubahan / revisi dokumen sebelumnya' => 'Perubahan / revisi dokumen sebelumnya',
        'Kegiatan mendesak di lapangan' => 'Kegiatan mendesak di lapangan',
        'LAINNYA' => 'Alasan lain (isi sendiri)',
    ];

    /**
     * @param  array<string, mixed>  $defaults
     * @return array<int, mixed>
     */
    public static function formSchema(array $defaults = []): array
    {
        $defaultJenis = (string) ($defaults['jenis'] ?? Constants::JENIS_NOMOR_SURAT_KELUAR);
        $lockJenis = (bool) ($defaults['lock_jenis'] ?? false);
        $defaultUnit = (string) ($defaults['kode_unit'] ?? config('satker.kode_surat', config('satker.kode', '6104').'1'));
        $enforceTteDefault = (bool) config('satker.agenda_surat.uses_tte_default', false);

        return [
            Section::make('Preview Nomor & Status Tanggal')
                ->schema([
                    Placeholder::make('preview_nomor_box')
                        ->label('Nomor yang akan diterbitkan / dicatat')
                        ->content(function (Get $get): HtmlString {
                            $detail = app(AgendaSuratService::class)->previewDetail([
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

                            $anchorNote = '';
                            if ($detail['is_sisipan'] && $detail['anchor_nomor'] !== null) {
                                $anchorNote = '<div class="mt-1 text-xs font-normal text-amber-800 dark:text-amber-200">'
                                    .'Sisipan otomatis di sebelah <strong>'.e($detail['anchor_nomor']).'</strong>'
                                    .($detail['anchor_tanggal'] ? ' ('.e($detail['anchor_tanggal']).')' : '')
                                    .'</div>';
                            }

                            return new HtmlString(
                                '<div class="rounded-md border border-primary-200 bg-primary-50 px-3 py-2 dark:border-primary-800 dark:bg-primary-950/40">'
                                .'<div class="font-mono text-base font-bold text-primary-900 dark:text-primary-200">'.e($detail['preview']).'</div>'
                                .$anchorNote
                                .'</div>'
                            );
                        }),

                    Placeholder::make('compliance_banner')
                        ->hiddenLabel()
                        ->content(function (Get $get) use ($enforceTteDefault): HtmlString {
                            $mode = (string) ($get('mode') ?? 'auto');
                            if ($mode === 'claim_reserved') {
                                return new HtmlString('<div class="rounded-md border border-sky-200 bg-sky-50 px-3 py-2 text-xs text-sky-900 dark:border-sky-800 dark:bg-sky-950/40 dark:text-sky-200">Memakai nomor yang sebelumnya dipesan. Nama pencatat &amp; waktu otomatis tersimpan.</div>');
                            }
                            if ($mode === 'reserve') {
                                return new HtmlString('<div class="rounded-md border border-sky-200 bg-sky-50 px-3 py-2 text-xs text-sky-900 dark:border-sky-800 dark:bg-sky-950/40 dark:text-sky-200">Nomor akan disimpan (status <strong>Dipesan</strong>) di tanggal pilihan dan bisa dipakai nanti saat perihal/file sudah siap.</div>');
                            }
                            if ($mode === 'manual') {
                                return new HtmlString('<div class="rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200">Mode manual untuk menyamakan nomor yang sudah terlanjur dipakai/diambil di luar Dokter V (anti-duplikat otomatis).</div>');
                            }

                            $jenis = (string) ($get('jenis') ?? Constants::JENIS_NOMOR_SURAT_KELUAR);
                            $tgl = Carbon::parse($get('tanggal_nomor') ?? now()->toDateString());
                            $usesTte = (bool) ($get('uses_tte') ?? $enforceTteDefault);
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

            Section::make('1. Isi Surat & Asistensi AI')
                ->description(
                    $lockJenis && $defaultJenis !== Constants::JENIS_NOMOR_SURAT_KELUAR
                        ? 'Format nomor mengikuti register yang dipilih (mis. SK KPA memakai 071/KPA/2026 tanpa kode klasifikasi/unit).'
                        : 'Isi perihal & tujuan dulu, lalu klik "Sarankan Otomatis (AI)" agar kode klasifikasi, unit, sifat, dan jenis terisi otomatis dari daftar kode arsip resmi BPS.'
                )
                ->schema([
                    TextInput::make('perihal')
                        ->label('Perihal / Judul Surat')
                        ->placeholder('Contoh: Undangan Pelatihan Petugas Survei IMK 2026')
                        ->default((string) ($defaults['perihal'] ?? ''))
                        ->maxLength(500)
                        ->columnSpanFull(),

                    TextInput::make('tujuan')
                        ->label('Tujuan Surat')
                        ->placeholder('Contoh: Mitra Statistik / BPS Provinsi Kalbar / Rekanan')
                        ->maxLength(255)
                        ->hintAction(
                            Action::make('suggest_klasifikasi_ai')
                                ->label('Sarankan Otomatis (AI)')
                                ->icon('heroicon-o-sparkles')
                                ->color('primary')
                                ->visible(fn (Get $get): bool => ! $lockJenis && ($get('jenis') ?? Constants::JENIS_NOMOR_SURAT_KELUAR) === Constants::JENIS_NOMOR_SURAT_KELUAR)
                                ->action(function (Get $get, Set $set) use ($lockJenis, $defaultJenis): void {
                                    $perihal = trim((string) ($get('perihal') ?? ''));
                                    $tujuan = trim((string) ($get('tujuan') ?? ''));
                                    if ($perihal === '' && $tujuan === '') {
                                        Notification::make()
                                            ->warning()
                                            ->title('Isi perihal atau tujuan dulu')
                                            ->body('AI memerlukan perihal dan/atau tujuan untuk memilih kode klasifikasi yang tepat.')
                                            ->send();

                                        return;
                                    }
                                    $rec = app(KlasifikasiSuratAdvisorService::class)->recommend(
                                        $perihal,
                                        (string) ($get('pembuat') ?? ''),
                                        $lockJenis ? $defaultJenis : null,
                                        true,
                                        $tujuan !== '' ? $tujuan : null,
                                    );
                                    if (! $lockJenis) {
                                        $set('jenis', $rec['jenis']);
                                    }
                                    $set('kode_klasifikasi', $rec['kode_klasifikasi']);
                                    $set('kode_unit', $rec['kode_unit']);
                                    $set('sifat', $rec['sifat']);
                                    $set('ai_suggested', $rec['source'] === 'ai');
                                    $set('ai_rationale', "{$rec['kode_klasifikasi']} ({$rec['uraian_klasifikasi']}) · Unit {$rec['kode_unit']} — {$rec['rationale']}");

                                    Notification::make()
                                        ->success()
                                        ->title($rec['source'] === 'ai' ? 'Saran AI diterapkan' : 'Saran cepat diterapkan')
                                        ->body("{$rec['kode_klasifikasi']} · Unit {$rec['kode_unit']} — {$rec['rationale']}")
                                        ->send();
                                })
                        ),

                    TextInput::make('pembuat')
                        ->label('Tim Kerja / Pembuat')
                        ->placeholder('Contoh: Produksi, Neraca, Umum')
                        ->default((string) ($defaults['pembuat'] ?? ''))
                        ->maxLength(120),

                    Placeholder::make('ai_rationale_box')
                        ->hiddenLabel()
                        ->visible(fn (Get $get): bool => filled($get('ai_rationale')))
                        ->content(fn (Get $get): HtmlString => new HtmlString(
                            '<div class="rounded-md border border-indigo-200 bg-indigo-50 px-3 py-1.5 text-xs text-indigo-900 dark:border-indigo-800 dark:bg-indigo-950/40 dark:text-indigo-200">'
                            .'<strong>Saran AI:</strong> '.e((string) $get('ai_rationale'))
                            .'</div>'
                        ))
                        ->columnSpanFull(),
                ])
                ->columns(2),

            Section::make('2. Mode, Tanggal & Nomor Surat')
                ->schema([
                    Select::make('mode')
                        ->label('Pilih Cara Penomoran')
                        ->options([
                            'auto' => 'Otomatis (Urut bila tepat waktu / Sisipan .1 bila tanggal lama)',
                            'reserve' => 'Pesan Nomor di Tanggal Tertentu (Tag)',
                            'claim_reserved' => 'Pakai Nomor yang Sudah Dipesan Sebelumnya',
                            'manual' => 'Manual / Input Nomor dari Google Sheet',
                        ])
                        ->default((string) ($defaults['mode'] ?? 'auto'))
                        ->required()
                        ->live()
                        ->columnSpanFull(),

                    Select::make('jenis')
                        ->label('Jenis Buku Agenda')
                        ->helperText(
                            $lockJenis
                                ? 'Dikunci sesuai dokumen ini.'
                                : 'Di BPS (PerBPS 1/2023), Surat Undangan, Permohonan, Pemberitahuan, Pengantar, Nota Dinas, dan Keterangan masuk ke 1 register "Surat Keluar Dinas"; pembedanya ada pada Kode Klasifikasi.'
                        )
                        ->options(Constants::JENIS_NOMOR_SURAT_AGENDA_OPTIONS)
                        ->default($defaultJenis)
                        ->disabled($lockJenis)
                        ->dehydrated(true)
                        ->required()
                        ->live()
                        ->afterStateUpdated(fn (Set $set) => $set('reserved_id', null)),

                    DatePicker::make('tanggal_nomor')
                        ->label('Tanggal Surat / Penetapan')
                        ->default((string) ($defaults['tanggal_nomor'] ?? now()->toDateString()))
                        ->required(fn (Get $get): bool => ($get('mode') ?? '') !== 'claim_reserved')
                        ->visible(fn (Get $get): bool => ($get('mode') ?? '') !== 'claim_reserved')
                        ->live(),

                    Select::make('reserved_id')
                        ->label('Pilih Nomor yang Sudah Dipesan')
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
                        ->required(fn (Get $get): bool => ($get('mode') ?? '') === 'claim_reserved')
                        ->columnSpanFull(),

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
                        ->label('Kode Klasifikasi Arsip (Manual / Ubah Saran AI)')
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
                        ->visible(fn (Get $get): bool => ($get('jenis') ?? '') === Constants::JENIS_NOMOR_SURAT_KELUAR),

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

                    TextInput::make('link_dokumen')
                        ->label('Tautan Dokumen (GDrive / Arsip, opsional)')
                        ->url()
                        ->maxLength(500),

                    Select::make('parent_nomor_surat_id')
                        ->label('Mengubah SK KPA Sebelumnya (SK Perubahan, opsional)')
                        ->helperText('Pilih SK KPA sebelumnya jika ini adalah SK Perubahan/revisi. Sistem otomatis menandai Perubahan ke-1/2 dan mencantumkan dasar SK induk pada PDF.')
                        ->options(fn (Get $get): array => NomorSurat::query()
                            ->where('jenis', Constants::JENIS_NOMOR_SK_KPA)
                            ->where('status', '!=', Constants::STATUS_NOMOR_SURAT_BATAL)
                            ->orderByDesc('id')
                            ->limit(60)
                            ->get()
                            ->mapWithKeys(fn (NomorSurat $s): array => [
                                $s->id => $s->display_nomor.($s->perihal ? ' — '.mb_strimwidth($s->perihal, 0, 55, '...') : ''),
                            ])
                            ->all())
                        ->default(! empty($defaults['parent_nomor_surat_id']) ? (int) $defaults['parent_nomor_surat_id'] : null)
                        ->searchable()
                        ->nullable()
                        ->visible(fn (Get $get): bool => ($get('jenis') ?? '') === Constants::JENIS_NOMOR_SK_KPA)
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
                        ->label('Atau ketik Nomor Surat Lengkap (opsional)')
                        ->placeholder('Contoh: 016.1/KPA/2026 atau B-122.1/61043/VS.220/2026')
                        ->visible(fn (Get $get): bool => ($get('mode') ?? '') === 'manual')
                        ->live()
                        ->columnSpanFull(),

                    CheckboxList::make('alasan_checklist')
                        ->label('Alasan Penyesuaian Tanggal / Sisipan (Centang yang sesuai)')
                        ->options(self::PRESET_ALASAN)
                        ->default(! empty($defaults['parent_nomor_surat_id'])
                            ? ['Perubahan / revisi dokumen sebelumnya']
                            : ['Terlewat / disusun pasca-kegiatan (TTD basah)'])
                        ->columns(2)
                        ->visible(fn (Get $get): bool => self::needsReason($get, $enforceTteDefault))
                        ->required(fn (Get $get): bool => self::needsReason($get, $enforceTteDefault))
                        ->live()
                        ->columnSpanFull(),

                    TextInput::make('alasan_tanggal_mundur')
                        ->label('Alasan Lainnya (Isi Sendiri)')
                        ->placeholder('Tuliskan alasan singkat penyesuaian tanggal...')
                        ->maxLength(255)
                        ->visible(fn (Get $get): bool => self::needsReason($get, $enforceTteDefault) && in_array('LAINNYA', (array) ($get('alasan_checklist') ?? []), true))
                        ->required(fn (Get $get): bool => self::needsReason($get, $enforceTteDefault) && in_array('LAINNYA', (array) ($get('alasan_checklist') ?? []), true))
                        ->columnSpanFull(),

                    // Toggle TTE hanya ditampilkan bila satker mengaktifkan mode TTE di config
                    Toggle::make('uses_tte')
                        ->label('Dokumen bertanda tangan TTE BSrE / SRIKANDI?')
                        ->default($enforceTteDefault)
                        ->visible($enforceTteDefault)
                        ->live(),

                    Hidden::make('ai_suggested')->default(false),
                    Hidden::make('ai_rationale')->default(''),
                ])
                ->columns(2),
        ];
    }

    private static function needsReason(Get $get, bool $enforceTteDefault): bool
    {
        if (($get('mode') ?? '') === 'claim_reserved') {
            return false;
        }
        $res = app(AgendaSuratService::class)->evaluateDateCompliance(
            (string) ($get('jenis') ?? Constants::JENIS_NOMOR_SURAT_KELUAR),
            Carbon::parse($get('tanggal_nomor') ?? now()->toDateString()),
            (bool) ($get('uses_tte') ?? $enforceTteDefault),
        );

        return $res['requires_reason'];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function execute(array $data, ?string $kegiatanManmitId = null, ?string $honorId = null): ?NomorSurat
    {
        if ($kegiatanManmitId !== null) {
            $data['kegiatan_manmit_id'] = $kegiatanManmitId;
        }
        if ($honorId !== null && trim($honorId) !== '') {
            $data['honor_id'] = trim($honorId);
        }
        $reasons = [];
        foreach ((array) ($data['alasan_checklist'] ?? []) as $item) {
            if ($item !== 'LAINNYA' && filled($item)) {
                $reasons[] = trim((string) $item);
            }
        }
        $customReason = trim((string) ($data['alasan_tanggal_mundur'] ?? ''));
        if ($customReason !== '' && ! in_array($customReason, $reasons, true)) {
            $reasons[] = $customReason;
        }
        if ($reasons !== []) {
            $data['alasan_tanggal_mundur'] = mb_strimwidth(implode('; ', $reasons), 0, 255, '...');
        }
        if (! isset($data['uses_tte'])) {
            $data['uses_tte'] = (bool) config('satker.agenda_surat.uses_tte_default', false);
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
