<?php

namespace App\Filament\Resources\KegiatanManmitResource\Pages;

use App\Filament\Resources\KegiatanManmitResource;
use App\Models\Kegiatan;
use App\Models\KegiatanManmit;
use App\Models\Pegawai;
use App\Models\Sipancong\Pengajuan;
use App\Services\Keuangan\KakDanAnalisisService;
use App\Services\Keuangan\KakPokContextService;
use App\Services\Keuangan\TanggalIndonesiaHelper;
use App\Services\Rangkaian\RangkaianProgressService;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

class ProgressRangkaian extends Page
{
    protected static string $resource = KegiatanManmitResource::class;

    protected string $view = 'filament.resources.kegiatan-manmit.pages.progress-rangkaian';

    public KegiatanManmit $record;

    /** @var array<string, mixed> */
    public array $progress = [];

    public function mount(KegiatanManmit|int|string $record): void
    {
        $this->record = $record instanceof KegiatanManmit
            ? $record
            : KegiatanManmit::findOrFail($record);

        $this->refreshProgress();
    }

    public function getTitle(): string
    {
        return "Alur End-to-End: {$this->record->nama}";
    }

    public function refreshProgress(): void
    {
        $this->record->refresh();
        $this->progress = app(RangkaianProgressService::class)->for($this->record);
    }

    public function kelolaKakAction(): Action
    {
        return Action::make('kelola_kak')
            ->label(fn (): string => ($this->progress['has_kak_induk'] ?? false) ? 'Edit KAK / POK' : 'Buat KAK (POK + AI)')
            ->icon('heroicon-o-document-text')
            ->color('primary')
            ->modalHeading("KAK Induk — {$this->record->nama}")
            ->modalDescription('Pilih baris anggaran dari snapshot POK Backoffice (angka dihitung otomatis & akurat dari DB), susun draf narasi dengan AI, lalu review/edit sebelum menyimpan.')
            ->modalWidth('5xl')
            ->modalSubmitActionLabel('Simpan KAK Induk')
            ->mountUsing(function (Schema $form): void {
                $pokCtx = app(KakPokContextService::class);
                $existing = is_array($this->record->kak_induk_json) ? $this->record->kak_induk_json : [];
                $savedKeys = is_array($existing['pok_item_keys'] ?? null) ? $existing['pok_item_keys'] : [];
                $snapshot = $pokCtx->latestSnapshot($pokCtx->yearFromManmit($this->record));
                $initialKeys = $savedKeys !== [] ? $savedKeys : $pokCtx->suggestItemKeys($this->record, $snapshot);

                $form->fill([
                    'include_zero_pagu' => false,
                    'pok_item_keys' => $initialKeys,
                    'tanggal_pengesahan' => (string) ($existing['tanggal_pengesahan'] ?? now()->toDateString()),
                    'pj_nip' => (string) ($existing['pj_nip'] ?? ($this->record->kegiatans()->whereNotNull('pj_kegiatan_id')->value('pj_kegiatan_id') ?? '')),
                    'lokasi_kegiatan' => (string) ($existing['lokasi_kegiatan'] ?? config('satker.kabkot', 'Kabupaten Mempawah')),
                    'dasar_hukum' => (string) ($existing['dasar_hukum'] ?? ''),
                    'konteks_tambahan' => (string) ($existing['konteks_tambahan'] ?? ''),
                    'latar_belakang' => (string) ($existing['latar_belakang'] ?? ''),
                    'maksud_tujuan' => (string) ($existing['maksud_tujuan'] ?? ''),
                    'keluaran' => (string) ($existing['keluaran'] ?? ''),
                    'sasaran' => (string) ($existing['sasaran'] ?? ''),
                    'ruang_lingkup' => (string) ($existing['ruang_lingkup'] ?? ''),
                    'jadwal_pelaksanaan' => (string) ($existing['jadwal_pelaksanaan'] ?? ''),
                    'sumber_ai' => (bool) ($existing['sumber_ai'] ?? false),
                ]);
            })
            ->form([
                Section::make('1. Sumber Anggaran & Identitas KAK (Deterministik dari DB)')
                    ->description(function (): string {
                        $pokCtx = app(KakPokContextService::class);
                        $snap = $pokCtx->latestSnapshot($pokCtx->yearFromManmit($this->record));
                        if ($snap === null) {
                            return 'Belum ada snapshot POK Backoffice yang disinkronkan. Sinkronkan via menu Sinkronisasi Data BPS atau lanjutkan tanpa tabel POK.';
                        }

                        $asOf = TanggalIndonesiaHelper::format($snap->as_of_date);

                        return "Snapshot terbaru: {$snap->judul} (satker {$snap->satker_kode}, as-of {$asOf}, {$snap->items_count} item). Baris terpilih tampil otomatis di tabel G. Sumber Pembiayaan.";
                    })
                    ->columns(2)
                    ->schema([
                        Toggle::make('include_zero_pagu')
                            ->label('Tampilkan juga item revisi berpagu Rp 0')
                            ->default(false)
                            ->live()
                            ->columnSpanFull(),

                        Select::make('pok_item_keys')
                            ->label('Baris Rincian POK untuk Tabel G (Sumber Pembiayaan)')
                            ->multiple()
                            ->searchable()
                            ->options(function (Get $get): array {
                                $pokCtx = app(KakPokContextService::class);
                                $snap = $pokCtx->latestSnapshot($pokCtx->yearFromManmit($this->record));

                                return $pokCtx->itemOptions($snap, (bool) $get('include_zero_pagu'));
                            })
                            ->helperText('Pastikan hanya memilih baris yang relevan (mis. bedakan Tahunan vs Triwulanan). Angka ditarik 100% dari DB tanpa ditulis ulang AI.')
                            ->columnSpanFull(),

                        DatePicker::make('tanggal_pengesahan')
                            ->label('Tanggal Pengesahan KAK (menentukan PPK aktif)')
                            ->native(false)
                            ->displayFormat('d F Y')
                            ->default(now()->toDateString()),

                        Select::make('pj_nip')
                            ->label('Penanggung Jawab / Ketua Tim (TTD Kanan)')
                            ->searchable()
                            ->options(fn (): array => Pegawai::query()->orderBy('nama')->pluck('nama', 'nip')->all())
                            ->placeholder('Pilih Ketua Tim...'),

                        TextInput::make('lokasi_kegiatan')
                            ->label('Lokasi Kegiatan (Cover & Tabel F)')
                            ->default(config('satker.kabkot', 'Kabupaten Mempawah'))
                            ->columnSpanFull(),

                        Textarea::make('dasar_hukum')
                            ->label('A. Dasar Hukum Tambahan / Surat Pusat (Opsional)')
                            ->rows(2)
                            ->placeholder('1 surat/pedoman per baris. Regulasi baku BPS/UU/PMK sudah otomatis tercantum.')
                            ->columnSpanFull(),

                        Textarea::make('konteks_tambahan')
                            ->label('Konteks Tambahan untuk AI (Opsional — Bebas Copas)')
                            ->rows(3)
                            ->placeholder('Tempel ringkasan surat pusat, catatan WA koordinator, tujuan substansi, target sampel, atau jadwal rinci agar AI tidak menebak-nebak.')
                            ->columnSpanFull(),
                    ]),

                Section::make('2. Isi KAK Induk (Sesuai Bagian B–F di PDF)')
                    ->description('Klik "Susun Draf dengan AI" untuk mengisi draf berdasarkan konteks di atas, lalu review/edit sebelum menyimpan.')
                    ->headerActions([
                        Action::make('susun_draf_ai')
                            ->label('Susun Draf dengan AI')
                            ->icon('heroicon-o-sparkles')
                            ->color('info')
                            ->action(function (Get $get, Set $set): void {
                                $draft = app(KakDanAnalisisService::class)->generateDraft(
                                    $this->record,
                                    (string) ($get('dasar_hukum') ?? ''),
                                    is_array($get('pok_item_keys')) ? $get('pok_item_keys') : [],
                                    true,
                                    (string) ($get('konteks_tambahan') ?? ''),
                                    (string) ($get('lokasi_kegiatan') ?? ''),
                                );

                                $set('latar_belakang', $draft['latar_belakang']);
                                $set('maksud_tujuan', $draft['maksud_tujuan']);
                                $set('keluaran', $draft['keluaran']);
                                $set('sasaran', $draft['sasaran']);
                                $set('ruang_lingkup', $draft['ruang_lingkup']);
                                $set('jadwal_pelaksanaan', $draft['jadwal_pelaksanaan']);
                                $set('sumber_ai', (bool) ($draft['sumber_ai'] ?? false));

                                if (! empty($draft['sumber_ai'])) {
                                    Notification::make()
                                        ->success()
                                        ->title('Draf AI siap direview')
                                        ->body('Narasi B–F sudah diselaraskan dengan format BPS (tanpa menduplikasi tabel angka POK di G). Periksa lalu klik Simpan KAK Induk.')
                                        ->send();
                                } else {
                                    Notification::make()
                                        ->warning()
                                        ->title('Draf standar diisi')
                                        ->body('Layanan AI sedang tidak merespons. Draf standar BPS sudah diisi agar Anda tetap bisa mengedit dan menyimpan.')
                                        ->send();
                                }
                            }),
                    ])
                    ->schema([
                        Textarea::make('latar_belakang')->label('B. Latar Belakang')->rows(3)->required()->columnSpanFull(),
                        Textarea::make('maksud_tujuan')->label('C. Tujuan (1 poin per baris)')->rows(3)->required()->columnSpanFull(),
                        TextInput::make('keluaran')
                            ->label('D. Target / Keluaran (singkat untuk sel tabel)')
                            ->placeholder('Contoh: 122 Dokumen Survei IMK Tahun 2026')
                            ->required()
                            ->columnSpanFull(),
                        Textarea::make('sasaran')
                            ->label('E. Petugas Kegiatan')
                            ->placeholder('Contoh: Pegawai organik BPS dan Mitra Statistik Kabupaten Mempawah.')
                            ->rows(2)
                            ->required()
                            ->columnSpanFull(),
                        TextInput::make('jadwal_pelaksanaan')
                            ->label('F. Jadwal Kegiatan (ringkas untuk tabel)')
                            ->placeholder('Contoh: Januari s.d. Desember 2026')
                            ->required()
                            ->columnSpanFull(),
                        Textarea::make('ruang_lingkup')
                            ->label('F. Catatan Tambahan Tahapan / Lokasi (Opsional)')
                            ->helperText('Boleh dikosongkan bila tabel jadwal & lokasi sudah cukup.')
                            ->rows(2)
                            ->columnSpanFull(),
                        Hidden::make('sumber_ai')->default(false),
                    ]),
            ])
            ->action(function (array $data): void {
                $saved = app(KakDanAnalisisService::class)->saveManualKak($this->record, $data);
                $this->refreshProgress();

                $pokCount = count($saved['pok_items'] ?? []);
                $pagu = number_format((float) ($saved['total_pagu'] ?? 0), 0, ',', '.');

                Notification::make()
                    ->success()
                    ->title('KAK Induk berhasil disimpan')
                    ->body($pokCount > 0
                        ? "{$pokCount} baris POK ditautkan (Total Pagu Rp {$pagu}). Siap dicetak PDF."
                        : 'Narasi tersimpan. Anda dapat menautkan baris POK kapan saja lewat Edit KAK / POK.')
                    ->send();
            });
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->kelolaKakAction(),

            Action::make('cetak_kak')
                ->label('Cetak PDF KAK')
                ->icon('heroicon-o-printer')
                ->color('gray')
                ->visible(fn (): bool => (bool) ($this->progress['has_kak_induk'] ?? false))
                ->url(fn (): string => route('keuangan.kak-induk.rangkaian', [
                    'manmit' => $this->record->id,
                    'v' => $this->record->kak_induk_updated_at->timestamp ?? time(),
                ]))
                ->openUrlInNewTab(),

            Action::make('tautkan_legacy')
                ->label('Tautkan Data Lama')
                ->icon('heroicon-o-link')
                ->color('gray')
                ->form([
                    Select::make('kegiatan_ids')
                        ->label('Sub-Kegiatan Belum Bertaut')
                        ->multiple()
                        ->searchable()
                        ->options(fn (): array => Kegiatan::query()
                            ->whereNull('kegiatan_manmit_id')
                            ->orderByDesc('created_at')
                            ->limit(100)
                            ->pluck('nama', 'id')
                            ->all()),
                    Select::make('pengajuan_ids')
                        ->label('Pengajuan Sipancong Belum Bertaut')
                        ->multiple()
                        ->searchable()
                        ->options(fn (): array => Pengajuan::query()
                            ->whereNull('kegiatan_manmit_id')
                            ->orderByDesc('created_at')
                            ->limit(100)
                            ->get(['id', 'nomor_form_pembayaran', 'uraian_pengajuan'])
                            ->mapWithKeys(fn (Pengajuan $p): array => [
                                $p->id => "[FP {$p->nomor_form_pembayaran}] ".mb_strimwidth((string) $p->uraian_pengajuan, 0, 70, '...'),
                            ])
                            ->all()),
                ])
                ->action(function (array $data): void {
                    $kegIds = array_filter($data['kegiatan_ids'] ?? []);
                    $spIds = array_filter($data['pengajuan_ids'] ?? []);

                    if (! empty($kegIds)) {
                        Kegiatan::whereIn('id', $kegIds)->whereNull('kegiatan_manmit_id')->update(['kegiatan_manmit_id' => $this->record->id]);
                    }
                    if (! empty($spIds)) {
                        Pengajuan::whereIn('id', $spIds)->whereNull('kegiatan_manmit_id')->update(['kegiatan_manmit_id' => $this->record->id]);
                    }

                    $this->refreshProgress();

                    Notification::make()
                        ->success()
                        ->title('Tautan diperbarui')
                        ->body(count($kegIds).' kegiatan & '.count($spIds).' pengajuan ditautkan ke rangkaian ini.')
                        ->send();
                }),

            Action::make('ajukan_fp')
                ->label('+ Ajukan FP BOS')
                ->icon('heroicon-o-paper-airplane')
                ->color('success')
                ->url(url('/a/pembayaran/pengajuans?'.http_build_query([
                    'action' => 'ajukan',
                    'kegiatan_manmit_id' => $this->record->id,
                ]))),

            Action::make('edit_rangkaian')
                ->label('Edit Rangkaian')
                ->icon('heroicon-o-pencil-square')
                ->color('gray')
                ->url(KegiatanManmitResource::getUrl('edit', ['record' => $this->record])),
        ];
    }
}
