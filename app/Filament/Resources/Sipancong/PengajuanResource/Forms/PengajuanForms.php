<?php

namespace App\Filament\Resources\Sipancong\PengajuanResource\Forms;

use App\Models\Kegiatan;
use App\Models\KegiatanManmit;
use App\Models\Pegawai;
use App\Models\Sipancong\AturanJenisBelanja;
use App\Models\Sipancong\JenisDokumen;
use App\Models\Sipancong\Pengajuan;
use App\Models\Sipancong\StatusPembayaran;
use App\Models\Sipancong\StatusPengajuan;
use App\Models\Sipancong\Subfungsi;
use App\Services\Sipancong\FpBosParserService;
use App\Services\Sipancong\GdriveChecklistService;
use App\Supports\SipancongConstants as Constants;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\HtmlString;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class PengajuanForms
{
    /**
     * Form untuk Aksi "Buat Pengajuan" atau "Perbaiki Pengajuan".
     * Semua field bisa diedit.
     */
    public static function pengajuanPembayaran(): array
    {
        return [
            Fieldset::make('Akselerasi: Drop PDF Form Permintaan (FP) BOS (Opsional)')
                ->schema([
                    FileUpload::make('fp_bos_pdf_temp')
                        ->label('Unggah PDF FP BOS untuk Auto-Isi (tidak disimpan permanen)')
                        ->acceptedFileTypes(['application/pdf'])
                        ->storeFiles(false)
                        ->maxSize(10240)
                        ->live()
                        ->helperText('AI mengekstrak No. FP (mendukung multi-FP), Detail FA, Uraian, Nominal, dan Tanggal. Arsip tetap disimpan di 1 link Google Drive.')
                        ->afterStateUpdated(function ($state, Set $set): void {
                            if (! $state instanceof TemporaryUploadedFile) {
                                return;
                            }
                            try {
                                $realPath = $state->getRealPath();
                                if (! $realPath) {
                                    return;
                                }
                                $parsed = app(FpBosParserService::class)->parsePdfPath($realPath);
                                if ($parsed['nomor_form_pembayaran']) {
                                    $set('nomor_form_pembayaran', $parsed['nomor_form_pembayaran']);
                                }
                                if ($parsed['nomor_detail_fa']) {
                                    $set('nomor_detail_fa', $parsed['nomor_detail_fa']);
                                }
                                if ($parsed['uraian_pengajuan']) {
                                    $set('uraian_pengajuan', $parsed['uraian_pengajuan']);
                                }
                                if ($parsed['nominal_pengajuan']) {
                                    $set('nominal_pengajuan', $parsed['nominal_pengajuan']);
                                }
                                if ($parsed['tanggal_surat']) {
                                    $set('tanggal_pengajuan', $parsed['tanggal_surat']);
                                }

                                $notif = Notification::make()
                                    ->title('PDF FP BOS berhasil dibaca')
                                    ->body(empty($parsed['warnings'])
                                        ? 'Silakan periksa singkat lalu kirim pengajuan.'
                                        : implode(' ', $parsed['warnings']));
                                empty($parsed['warnings']) ? $notif->success()->send() : $notif->warning()->send();
                            } catch (\Throwable $e) {
                                Notification::make()
                                    ->warning()
                                    ->title('Auto-isi FP BOS dilewati')
                                    ->body($e->getMessage())
                                    ->send();
                            }
                        }),
                ]),
            Fieldset::make('Informasi Utama Pengajuan')
                ->schema([
                    Grid::make(3)->schema([
                        Select::make('kegiatan_manmit_id')
                            ->label('Survei / Rangkaian (Opsional)')
                            ->options(fn (): array => KegiatanManmit::getSelectOptions()->all())
                            ->searchable()
                            ->preload()
                            ->live()
                            ->nullable(),
                        Select::make('kegiatan_id')
                            ->label('Sub-Kegiatan (Opsional)')
                            ->options(function (Get $get): array {
                                $q = Kegiatan::query()->orderByDesc('created_at');
                                if ($get('kegiatan_manmit_id')) {
                                    $q->where('kegiatan_manmit_id', $get('kegiatan_manmit_id'));
                                }

                                return $q->limit(100)->pluck('nama', 'id')->all();
                            })
                            ->searchable()
                            ->nullable(),
                        Select::make('jenis_belanja_kode')
                            ->label('Jenis Belanja (12 Kasus)')
                            ->options(fn (): array => AturanJenisBelanja::selectOptions())
                            ->searchable()
                            ->live()
                            ->nullable(),
                    ]),
                    Placeholder::make('guardrail_jenis_belanja')
                        ->label('')
                        ->hidden(fn (Get $get): bool => empty($get('jenis_belanja_kode')))
                        ->content(function (Get $get): HtmlString {
                            $nominal = is_numeric($get('nominal_pengajuan')) ? (float) $get('nominal_pengajuan') : null;
                            $bundle = GdriveChecklistService::buildFor($get('jenis_belanja_kode'), $nominal);
                            $aturan = $bundle['aturan'];
                            if (! $aturan) {
                                return new HtmlString('');
                            }

                            $blokBadge = match ($aturan->blok_presensi) {
                                AturanJenisBelanja::BLOK_WAJIB => '<span style="color:#b45309;font-weight:700;">WAJIB Blok Presensi di BOS</span>',
                                AturanJenisBelanja::BLOK_DILARANG => '<span style="color:#b91c1c;font-weight:700;">DILARANG Blok Presensi di BOS</span>',
                                default => '<span style="color:#475569;">Blok Presensi tidak berlaku</span>',
                            };

                            $items = array_map(
                                fn (array $it): string => '<li>'.e($it['dokumen']).' <em style="color:#64748b;">('.e($it['sumber']).')</em></li>',
                                $bundle['checklist']
                            );
                            $warningHtml = $aturan->banner_warning_sakti
                                ? '<div style="margin-top:6px;padding:6px 8px;border-radius:6px;background:#fef3c7;color:#92400e;font-weight:600;">'.e($aturan->banner_warning_sakti).'</div>'
                                : '';

                            return new HtmlString(
                                '<div style="padding:10px 12px;border:1px solid #cbd5e1;border-radius:8px;background:#f8fafc;font-size:12px;">'
                                .'<div><strong>Tipe Form BOS:</strong> '.e((string) $aturan->tipe_form_bos).' | '.$blokBadge.'</div>'
                                .'<div><strong>Jalur SAKTI:</strong> '.e((string) $aturan->jalur_sakti_default).'</div>'
                                .'<ul style="margin:6px 0 0 18px;list-style:disc;">'.implode('', $items).'</ul>'
                                .$warningHtml
                                .'</div>'
                            );
                        }),
                    Grid::make(2)->schema([
                        Select::make("nip_penanggung_jawab")
                            ->label("Penanggung Jawab")
                            ->relationship('penanggungJawab', 'nama')
                            ->searchable()
                            ->preload()
                            ->required(),
                        Select::make("sub_fungsi_id")
                            ->label("Sub Fungsi")
                            ->preload()
                            ->options(Subfungsi::pluck('nama', 'id'))
                            ->searchable()
                            ->preload()
                            ->required(),
                    ]),
                    Textarea::make("uraian_pengajuan")
                        ->label("Uraian Pengajuan")
                        ->required(),
                    Grid::make(2)->schema([
                        TextInput::make("nomor_form_pembayaran")
                            ->maxLength(50)
                            ->rules([
                                // regex Laravel untuk membatasi agar hanya [0-9], koma, dan spasi
                                'regex:/^[0-9, ]+$/',
                            ])
                            ->extraInputAttributes([
                                // pattern HTML5 agar browser menolak input lain saat submit
                                'pattern' => '^[0-9, ]+$',
                                // tooltip saat user hover memberikan petunjuk input
                                'title'   => 'Hanya boleh angka, koma, dan spasi',
                                // inputmode numeric mendorong keyboard angka di mobile app
                                'inputmode' => 'numeric',
                            ])
                            ->label("Nomor Form Pembayaran (FP)")
                            ->helperText("Pisahkan dengan koma jika lebih dari satu.")
                            ->required(),
                        TextInput::make("nomor_detail_fa")
                            ->maxLength(50)
                            ->rules([
                                // regex Laravel untuk membatasi agar hanya [0-9], koma, dan spasi
                                'regex:/^[0-9, ]+$/',
                            ])
                            ->extraInputAttributes([
                                // pattern HTML5 agar browser menolak input lain saat submit
                                'pattern' => '^[0-9, ]+$',
                                // tooltip saat user hover memberikan petunjuk input
                                'title'   => 'Hanya boleh angka, koma, dan spasi',
                                // inputmode numeric mendorong keyboard angka di mobile app
                                'inputmode' => 'numeric',
                            ])
                            ->label("Nomor Detail FA")
                            ->helperText("Pisahkan dengan koma jika lebih dari satu.")
                            ->required(),
                    ]),
                    Grid::make(2)->schema([
                        TextInput::make("nominal_pengajuan")
                            ->label("Nominal Pengajuan")
                            ->numeric()
                            ->prefix('Rp')
                            ->required(),
                        DatePicker::make("tanggal_pengajuan")
                            ->label("Tanggal Pengajuan")
                            ->helperText("Sesuaikan dengan tanggal di dokumen.")
                            ->required(),
                    ]),
                    TextInput::make("link_folder_dokumen")
                        ->label("Link Folder Bukti Dukung (Google Drive)")
                        ->url()
                        ->rules([
                            fn () => function (string $attribute, $value, \Closure $fail): void {
                                if ($value && ! GdriveChecklistService::isValidGoogleDriveUrl((string) $value)) {
                                    $fail('Gunakan tautan Google Drive yang valid (drive.google.com / docs.google.com).');
                                }
                            },
                        ])
                        ->helperText(new HtmlString("1 folder Google Drive sebagai arsip tunggal. Pastikan akses sudah <strong>terbuka untuk edit</strong>!"))
                        ->required(),
                ])
        ];
    }

    /**
     * Form untuk Aksi "Tanggapan Pengaju" setelah dokumen ditolak.
     * Hanya field tanggapan yang bisa diisi.
     */
    public static function tanggapanPengaju(): array
    {
        return [
            Fieldset::make('Detail Pengajuan (Read-only)')
                ->schema([
                    Textarea::make('uraian_pengajuan')->readOnly(),
                    TextInput::make("nominal_pengajuan")->numeric()->prefix('Rp')->readOnly(),
                ]),

            // Tanggapan pengaju disederhanakan: hanya PPSPM yang aktif (PPK=0%, Bendahara=0.1% di TA 2026).
            Fieldset::make('Tanggapan untuk PPSPM')
                ->hidden(fn(Get $get) => $get('status_pengajuan_ppspm_id') != Constants::STATUS_DITOLAK)
                ->schema([
                    Textarea::make("catatan_ppspm")->label("Catatan dari PPSPM")->readOnly(),
                    Textarea::make("tanggapan_pengaju_ke_ppspm")->label("Tanggapan Anda untuk PPSPM")->required(),
                ]),
        ];
    }

    /**
     * Form untuk Aksi "Pemeriksaan PPK".
     */
    public static function pemeriksaanPpk(): array
    {
        return [
            Fieldset::make('Detail Pengajuan (Read-only)')
                ->schema(self::getReadOnlyInfoFields()),

            Fieldset::make('Tanggapan dari Pengaju (jika ada)')
                ->hidden(fn(Get $get) => is_null($get('tanggapan_pengaju_ke_ppk')))
                ->schema([
                    Textarea::make("tanggapan_pengaju_ke_ppk")->label("Tanggapan Pengaju")->readOnly(),
                ]),

            Fieldset::make('Hasil Pemeriksaan PPK')
                ->schema([
                    ...self::checklistPemeriksaanFields(),
                    Select::make("status_pengajuan_ppk_id")
                        ->label("Status Pemeriksaan")
                        ->preload()
                        ->options(StatusPengajuan::where('id', '!=', Constants::STATUS_DIAJUKAN)->pluck("nama", "id"))
                        ->live()
                        ->required(),
                    Textarea::make("catatan_ppk")
                        ->label("Catatan Tambahan / Kesimpulan PPK")
                        ->helperText("Otomatis digabung dengan rincian perbaikan checklist. Wajib diisi jika status Ditolak/Disetujui dengan Catatan tanpa rincian checklist.")
                        ->required(fn(Get $get) => self::isSummaryNoteRequired($get, 'status_pengajuan_ppk_id')),
                ]),
        ];
    }

    /**
     * Form untuk Aksi "Pemeriksaan PPSPM".
     */
    public static function pemeriksaanPpspm(): array
    {
        return [
            Fieldset::make('Detail Pengajuan & Hasil Pemeriksaan Sebelumnya (Read-only)')
                ->schema(array_merge(self::getReadOnlyInfoFields(), [
                    Textarea::make('catatan_ppk')->label('Catatan PPK')->readOnly(),
                ])),

            Fieldset::make('Tanggapan dari Pengaju (jika ada)')
                ->hidden(fn(Get $get) => is_null($get('tanggapan_pengaju_ke_ppspm')))
                ->schema([
                    Textarea::make("tanggapan_pengaju_ke_ppspm")->label("Tanggapan Pengaju")->readOnly(),
                ]),

            Fieldset::make('Hasil Pemeriksaan PPSPM')
                ->schema([
                    ...self::checklistPemeriksaanFields(),
                    Select::make("status_pengajuan_ppspm_id")
                        ->label("Status Pemeriksaan")
                        ->preload()
                        ->options(StatusPengajuan::where('id', '!=', Constants::STATUS_DIAJUKAN)->pluck("nama", "id"))
                        ->live()
                        ->required(),
                    Textarea::make("catatan_ppspm")
                        ->label("Catatan Tambahan / Kesimpulan PPSPM")
                        ->helperText("Otomatis digabung dengan rincian perbaikan checklist. Wajib diisi jika status Ditolak/Disetujui dengan Catatan tanpa rincian checklist.")
                        ->required(fn(Get $get) => self::isSummaryNoteRequired($get, 'status_pengajuan_ppspm_id')),
                ]),
        ];
    }

    /**
     * Form untuk Aksi "Verifikasi Bendahara".
     */
    public static function pemeriksaanBendahara(): array
    {
        return [
            Fieldset::make('Detail Pengajuan & Hasil Pemeriksaan Sebelumnya (Read-only)')
                ->schema(array_merge(self::getReadOnlyInfoFields(), [
                    Textarea::make('catatan_ppk')->label('Catatan PPK')->readOnly(),
                    Textarea::make('catatan_ppspm')->label('Catatan PPSPM')->readOnly(),
                ])),

            Fieldset::make('Tanggapan dari Pengaju (jika ada)')
                ->hidden(fn(Get $get) => is_null($get('tanggapan_pengaju_ke_bendahara')))
                ->schema([
                    Textarea::make("tanggapan_pengaju_ke_bendahara")->label("Tanggapan Pengaju")->readOnly(),
                ]),

            Fieldset::make('Hasil Verifikasi Bendahara')
                ->schema([
                    ...self::checklistPemeriksaanFields(),
                    Select::make("status_pengajuan_bendahara_id")
                        ->label("Status Verifikasi")
                        ->preload()
                        ->options(StatusPengajuan::where('id', '!=', Constants::STATUS_DIAJUKAN)->pluck("nama", "id"))
                        ->live()
                        ->required(),
                    Textarea::make("catatan_bendahara")
                        ->label("Catatan Tambahan / Kesimpulan Bendahara")
                        ->helperText("Otomatis digabung dengan rincian perbaikan checklist. Wajib diisi jika status Ditolak/Disetujui dengan Catatan tanpa rincian checklist.")
                        ->required(fn(Get $get) => self::isSummaryNoteRequired($get, 'status_pengajuan_bendahara_id')),
                ]),
        ];
    }

    /**
     * Daftar definisi item checklist pemeriksaan dokumen pembayaran.
     *
     * @return array<string, array{label: string, options: array<string, string>, default: string, note_triggers: list<string>}>
     */
    public static function checklistItemDefinitions(): array
    {
        $standardOptions = [
            'SESUAI' => 'Sesuai',
            'PERLU_PERBAIKAN' => 'Perlu Perbaikan',
        ];

        return [
            'kak' => [
                'label' => 'KAK',
                'options' => $standardOptions,
                'default' => 'SESUAI',
                'note_triggers' => ['PERLU_PERBAIKAN'],
            ],
            'nominatif' => [
                'label' => 'Nominatif',
                'options' => $standardOptions,
                'default' => 'SESUAI',
                'note_triggers' => ['PERLU_PERBAIKAN'],
            ],
            'fp' => [
                'label' => 'FP',
                'options' => $standardOptions,
                'default' => 'SESUAI',
                'note_triggers' => ['PERLU_PERBAIKAN'],
            ],
            'bukti_pengeluaran' => [
                'label' => 'Bukti Pengeluaran',
                'options' => $standardOptions,
                'default' => 'SESUAI',
                'note_triggers' => ['PERLU_PERBAIKAN'],
            ],
            'sk' => [
                'label' => 'SK',
                'options' => [
                    'ADA_SESUAI' => 'Ada & Sesuai',
                    'TIDAK_ADA' => 'Tidak Ada',
                    'PERLU_PERBAIKAN' => 'Perlu Perbaikan',
                ],
                'default' => 'ADA_SESUAI',
                'note_triggers' => ['TIDAK_ADA', 'PERLU_PERBAIKAN'],
            ],
            'bukti_lainnya' => [
                'label' => 'Bukti Pendukung Lainnya',
                'options' => $standardOptions,
                'default' => 'SESUAI',
                'note_triggers' => ['PERLU_PERBAIKAN'],
            ],
        ];
    }

    /**
     * Membangun komponen checklist reaktif untuk semua pemeriksa (PPK, PPSPM, Bendahara).
     *
     * @return array<int, \Filament\Schemas\Components\Component>
     */
    private static function checklistPemeriksaanFields(): array
    {
        $components = [];

        foreach (self::checklistItemDefinitions() as $key => $config) {
            $statusField = "checklist_{$key}";
            $noteField = "catatan_checklist_{$key}";
            $triggers = $config['note_triggers'];

            $components[] = Group::make([
                ToggleButtons::make($statusField)
                    ->label($config['label'])
                    ->options($config['options'])
                    ->colors([
                        'SESUAI' => 'success',
                        'ADA_SESUAI' => 'success',
                        'PERLU_PERBAIKAN' => 'warning',
                        'TIDAK_ADA' => 'danger',
                    ])
                    ->icons([
                        'SESUAI' => 'heroicon-o-check-circle',
                        'ADA_SESUAI' => 'heroicon-o-check-circle',
                        'PERLU_PERBAIKAN' => 'heroicon-o-exclamation-triangle',
                        'TIDAK_ADA' => 'heroicon-o-x-circle',
                    ])
                    ->inline()
                    ->default($config['default'])
                    ->live()
                    ->required(),

                Textarea::make($noteField)
                    ->label("Catatan {$config['label']}")
                    ->rows(2)
                    ->placeholder("Jelaskan bagian {$config['label']} yang perlu diperbaiki...")
                    ->visible(fn (Get $get): bool => in_array($get($statusField), $triggers, true))
                    ->required(fn (Get $get): bool => in_array($get($statusField), $triggers, true)),
            ])
                ->columns(1)
                ->columnSpan(1);
        }

        return [
            Fieldset::make('Checklist Kelengkapan & Kesesuaian Dokumen')
                ->columns(['default' => 1, 'md' => 2])
                ->schema($components)
                ->columnSpanFull(),
        ];
    }

    private static function isSummaryNoteRequired(Get $get, string $statusField): bool
    {
        $requiresNote = in_array(
            $get($statusField),
            [Constants::STATUS_DITOLAK, Constants::STATUS_DISETUJUI_DENGAN_CATATAN],
            true
        );

        if (! $requiresNote) {
            return false;
        }

        foreach (self::checklistItemDefinitions() as $key => $config) {
            if (in_array($get("checklist_{$key}"), $config['note_triggers'], true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Form untuk Aksi "Proses Pembayaran" oleh Bendahara.
     */
    public static function pemrosesanBendahara(): array
    {
        return [
            Fieldset::make('Detail Pengajuan (Read-only)')
                ->schema(self::getReadOnlyInfoFields()),

            Fieldset::make('Proses Pembayaran (Lean — 3 Opsi Aktif)')
                ->schema([
                    Select::make("status_pembayaran_id")
                        ->label("Metode / Status Pembayaran")
                        ->options(Constants::activeStatusOptions())
                        ->default(Constants::PEMBAYARAN_SUDAH_CMS)
                        ->live()
                        ->required(),
                    DatePicker::make('tanggal_pembayaran')
                        ->label("Tanggal Pembayaran/Cair")
                        ->default(now())
                        ->maxDate(now())
                        ->rules(['before_or_equal:today'])
                        ->helperText('Nominal dibayarkan otomatis diset = nominal pengajuan (dikembalikan = 0). File SPBy/SP2D cukup disimpan di Google Drive.')
                        ->required(),
                ]),
        ];
    }

    /**
     * Helper untuk field info yang selalu read-only di form pemeriksaan.
     */
    private static function getReadOnlyInfoFields(): array
    {
        return [
            Textarea::make('uraian_pengajuan')->label('Uraian')->readOnly(),
            TextInput::make("nominal_pengajuan")->label('Nominal')->numeric()->prefix('Rp')->readOnly(),
            TextInput::make("link_folder_dokumen")
                ->label("Link Folder Dokumen")
                ->readOnly()
                ->suffixAction(
                    Action::make("bukaFolder")
                        ->icon("heroicon-m-link")
                        ->url(fn(?Pengajuan $record): string => $record?->link_folder_dokumen ?? '#')
                        ->openUrlInNewTab()
                ),
        ];
    }

    /**
     * Form lengkap untuk halaman Edit Admin.
     */
    public static function fullForm(): array
    {
        return [
            // Gabungkan semua field dari form lain di sini jika perlu.
            // Untuk saat ini kita biarkan kosong agar memakai form default dari Resource.
            // Atau bisa diisi dengan skema yang ada di PengajuanResource::form()
        ];
    }
}
