<?php

namespace App\Filament\Resources\KegiatanManmitResource\Pages;

use App\Filament\Resources\KegiatanManmitResource;
use App\Filament\Support\AgendaSuratAction;
use App\Filament\Support\KuitansiActionHelper;
use App\Models\AlokasiHonor;
use App\Models\Honor;
use App\Models\Kegiatan;
use App\Models\KegiatanManmit;
use App\Models\KegiatanManmitKakRevision;
use App\Models\NomorSurat;
use App\Models\Pegawai;
use App\Models\Penugasan;
use App\Models\Sipancong\Pengajuan;
use App\Services\Keuangan\KakDanAnalisisService;
use App\Services\Keuangan\KakPokContextService;
use App\Services\Keuangan\TanggalIndonesiaHelper;
use App\Services\Rangkaian\RangkaianProgressService;
use App\Supports\Constants;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;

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
        return "Alur Kegiatan & Pencairan: {$this->record->nama}";
    }

    public function refreshProgress(): void
    {
        $this->record->refresh();
        $this->progress = app(RangkaianProgressService::class)->for($this->record);
    }

    /**
     * Toggle komponen alur kegiatan (progressive disclosure) tanpa modal tambahan.
     */
    public function toggleProfile(string $key): void
    {
        $allowed = ['has_mitra', 'has_pelatihan', 'has_translok', 'has_jln', 'has_belanja_lain'];
        if (! in_array($key, $allowed, true)) {
            return;
        }

        $current = is_array($this->progress['profile'] ?? null) ? $this->progress['profile'] : [];
        $saved = is_array($this->record->profil_alur_json) ? $this->record->profil_alur_json : [];
        $saved[$key] = ! (bool) ($current[$key] ?? false);

        $this->record->forceFill(['profil_alur_json' => $saved])->save();
        $this->refreshProgress();
    }

    public function kelolaKakAction(): Action
    {
        return Action::make('kelola_kak')
            ->label(fn (): string => ($this->progress['has_kak_induk'] ?? false) ? 'Edit KAK / POK' : 'Buat KAK (POK + AI)')
            ->icon('heroicon-o-document-text')
            ->color('primary')
            ->modalHeading("KAK Induk — {$this->record->nama}")
            ->modalDescription('Pilih baris anggaran dari data POK Backoffice (angka dihitung otomatis dari DB), susun draf narasi dengan AI, lalu periksa sebelum menyimpan.')
            ->modalWidth('5xl')
            ->modalSubmitActionLabel('Simpan KAK Induk')
            ->mountUsing(function (Schema $form): void {
                $pokCtx = app(KakPokContextService::class);
                $existing = is_array($this->record->kak_induk_json) ? $this->record->kak_induk_json : [];
                $savedKeys = is_array($existing['pok_item_keys'] ?? null) ? $existing['pok_item_keys'] : [];
                $savedSnap = is_array($existing['pok_snapshot'] ?? null) ? $existing['pok_snapshot'] : null;
                $tanggalPengesahan = (string) ($existing['tanggal_pengesahan'] ?? now()->toDateString());
                $defaultYear = $pokCtx->defaultPokYear($this->record, $tanggalPengesahan, $savedSnap);
                $initialKeys = $savedKeys;

                $form->fill([
                    'pok_tahun' => $defaultYear,
                    'include_zero_pagu' => false,
                    'pok_item_keys' => $initialKeys,
                    'tanggal_pengesahan' => $tanggalPengesahan,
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
                            return 'Belum ada data POK Backoffice yang disinkronkan. Sinkronkan via menu Sinkronisasi Data BPS atau lanjutkan tanpa tabel POK.';
                        }

                        $asOf = TanggalIndonesiaHelper::format($snap->as_of_date);

                        return "Data POK terbaru: {$snap->judul} (satker {$snap->satker_kode}, per {$asOf}, {$snap->items_count} item). Pilihan dimulai kosong agar Anda memilih sendiri baris anggaran yang tepat.";
                    })
                    ->headerActions([
                        Action::make('isi_saran_pok')
                            ->label('Isi Saran Otomatis')
                            ->icon('heroicon-o-light-bulb')
                            ->color('gray')
                            ->action(function (Get $get, Set $set): void {
                                $pokCtx = app(KakPokContextService::class);
                                $chosenYear = $get('pok_tahun') ? (int) $get('pok_tahun') : $pokCtx->defaultPokYear($this->record, $get('tanggal_pengesahan'));
                                $snap = $pokCtx->latestSnapshot($chosenYear);
                                $suggested = $pokCtx->suggestItemKeys($this->record, $snap, 10, $get('tanggal_pengesahan'));

                                if ($suggested === []) {
                                    Notification::make()
                                        ->warning()
                                        ->title('Tidak ada saran otomatis untuk TA '.($chosenYear ?? '-'))
                                        ->body('Silakan cari dan pilih baris POK secara manual menggunakan kata kunci akun atau nama kegiatan.')
                                        ->send();

                                    return;
                                }

                                $set('pok_item_keys', $suggested);
                                Notification::make()
                                    ->warning()
                                    ->title(count($suggested).' saran baris POK TA '.($snap !== null ? $snap->tahun : $chosenYear).' diisi')
                                    ->body('Saran sudah disaring menurut TA, frekuensi kegiatan, dan status blokir/sisa. Tetap periksa ulang satu per satu sebelum menyimpan.')
                                    ->send();
                            }),
                        Action::make('kosongkan_pok')
                            ->label('Kosongkan')
                            ->icon('heroicon-o-x-mark')
                            ->color('gray')
                            ->action(function (Set $set): void {
                                $set('pok_item_keys', []);
                            }),
                    ])
                    ->columns(2)
                    ->schema([
                        Select::make('pok_tahun')
                            ->label('Tahun Anggaran (TA) POK')
                            ->options(function (): array {
                                $years = app(KakPokContextService::class)->availableYears();
                                $opts = [];
                                foreach ($years as $y) {
                                    $opts[$y] = "TA {$y}";
                                }

                                return $opts;
                            })
                            ->live()
                            ->afterStateUpdated(function (Set $set): void {
                                // Cegah pencampuran baris POK antar tahun anggaran dalam 1 KAK.
                                $set('pok_item_keys', []);
                            })
                            ->helperText(function (): string {
                                $pokCtx = app(KakPokContextService::class);
                                if ($pokCtx->isMultiYear($this->record)) {
                                    return 'Kegiatan ini lintas tahun anggaran. Sesuai asas tahunan APBN, bendahara memisahkan KAK/SPJ per TA — pilih satu TA untuk KAK ini atau buat KegiatanManmit terpisah per TA.';
                                }

                                return 'Pilih Tahun Anggaran POK. Mengganti TA otomatis mengosongkan pilihan baris agar tidak tercampur lintas tahun.';
                            })
                            ->placeholder('Belum ada data POK'),

                        Toggle::make('include_zero_pagu')
                            ->label('Tampilkan juga item revisi berpagu Rp 0')
                            ->default(false)
                            ->live(),

                        Select::make('pok_item_keys')
                            ->label('Baris Rincian POK untuk Tabel G (Sumber Pembiayaan)')
                            ->multiple()
                            ->searchable()
                            ->options(function (Get $get): array {
                                $pokCtx = app(KakPokContextService::class);
                                $chosenYear = $get('pok_tahun') ? (int) $get('pok_tahun') : $pokCtx->defaultPokYear($this->record, $get('tanggal_pengesahan'));
                                $snap = $pokCtx->latestSnapshot($chosenYear);

                                return $pokCtx->itemOptions($snap, (bool) $get('include_zero_pagu'));
                            })
                            ->helperText('Dimulai kosong agar Anda memilih sendiri baris anggaran (mis. bedakan Tahunan vs Triwulanan). Klik "Isi Saran Otomatis" di kanan atas jika butuh bantuan pencarian awal. Angka ditarik 100% dari DB.')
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
                            ->icon('heroicon-o-document-plus')
                            ->color('info')
                            ->action(function (Get $get, Set $set): void {
                                $draft = app(KakDanAnalisisService::class)->generateDraft(
                                    $this->record,
                                    (string) ($get('dasar_hukum') ?? ''),
                                    is_array($get('pok_item_keys')) ? $get('pok_item_keys') : [],
                                    true,
                                    (string) ($get('konteks_tambahan') ?? ''),
                                    (string) ($get('lokasi_kegiatan') ?? ''),
                                    $get('pok_tahun') ? (int) $get('pok_tahun') : null,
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
                            ->placeholder('Contoh: N Dokumen / Publikasi / Laporan Kegiatan')
                            ->helperText('Diisi deterministik dari target output POK (521213 non-pelatihan bersatuan DOK/BS/SLS/RT, bukan volume OK transport/cetak/konsumsi). Tetap dapat Anda edit manual.')
                            ->required()
                            ->columnSpanFull(),
                        Textarea::make('sasaran')
                            ->label('E. Petugas Kegiatan')
                            ->placeholder('Contoh: Pegawai organik BPS dan Mitra Statistik.')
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

    public function refreshPokKakAction(): Action
    {
        return Action::make('refreshPokKak')
            ->label('Perbarui Angka POK (Arsipkan KAK Lama)')
            ->icon('heroicon-o-arrow-path')
            ->color('warning')
            ->requiresConfirmation()
            ->modalHeading('Perbarui KAK dari Data POK Terbaru?')
            ->modalDescription('Versi KAK saat ini otomatis diarsipkan ke Riwayat Revisi, lalu angka pagu/volume/harga satuan pada tabel G diperbarui dari data POK terbaru.')
            ->action(function (): void {
                $saved = app(KakDanAnalisisService::class)->refreshPokAndArchive($this->record);
                $this->refreshProgress();

                $pagu = number_format((float) ($saved['total_pagu'] ?? 0), 0, ',', '.');
                Notification::make()
                    ->success()
                    ->title('KAK diperbarui ke POK terbaru')
                    ->body("Versi lama sudah diarsipkan. Total Pagu terkini: Rp {$pagu}.")
                    ->send();
            });
    }

    public function cetakKuitansiFpAction(): Action
    {
        return Action::make('cetakKuitansiFp')
            ->label('Cetak Kuitansi')
            ->icon('heroicon-o-printer')
            ->color('gray')
            ->modalHeading('Cetak Kuitansi FP (Minim Input)')
            ->modalDescription('Nilai, Kode Akun/MAK, dan skema pajak sudah diisi otomatis dari FP ini. Periksa sekilas lalu klik Cetak PDF.')
            ->modalSubmitActionLabel('Cetak PDF')
            ->mountUsing(function (Schema $form, array $arguments): void {
                $fp = Pengajuan::query()
                    ->where('kegiatan_manmit_id', $this->record->id)
                    ->findOrFail((int) ($arguments['pengajuan_id'] ?? 0));
                $form->fill(array_merge(KuitansiActionHelper::mountDefaults($fp), ['pengajuan_id' => $fp->id]));
            })
            ->form(function (array $arguments): array {
                $fp = Pengajuan::query()
                    ->where('kegiatan_manmit_id', $this->record->id)
                    ->find((int) ($arguments['pengajuan_id'] ?? 0));

                return array_merge(
                    [Hidden::make('pengajuan_id')],
                    $fp ? KuitansiActionHelper::formSchema($fp) : [],
                );
            })
            ->action(function (array $data): void {
                $fp = Pengajuan::query()
                    ->where('kegiatan_manmit_id', $this->record->id)
                    ->findOrFail((int) ($data['pengajuan_id'] ?? 0));
                $url = KuitansiActionHelper::buildPdfUrl($fp, $data);
                $this->js('window.open('.json_encode($url, JSON_UNESCAPED_SLASHES).", '_blank', 'noopener,noreferrer')");
            });
    }

    public function kelolaBatchFpAction(): Action
    {
        return Action::make('kelolaBatchFp')
            ->label('Pilih Penerima FP')
            ->icon('heroicon-o-list-bullet')
            ->color('info')
            ->modalHeading('Pilih Penerima FP BOS (ST / Mitra Honor)')
            ->modalDescription('Pilih ST/Translok atau sebagian/seluruh Mitra Honor untuk FP ini agar Daftar Nominatif, Analisis Kebutuhan & Kuitansi tercetak tepat per FP tanpa dobel bayar.')
            ->modalWidth('4xl')
            ->mountUsing(function (Schema $form, array $arguments): void {
                $pengajuanId = (int) ($arguments['pengajuan_id'] ?? 0);
                $pengajuan = Pengajuan::query()->with(['penugasans:id', 'alokasiHonors:id'])->find($pengajuanId);

                $form->fill([
                    'pengajuan_id' => $pengajuanId,
                    'fp_nominal' => (float) ($pengajuan->nominal_pengajuan ?? 0),
                    'nomor_bukti_kuitansi' => (string) ($pengajuan->nomor_bukti_kuitansi ?? ''),
                    'alokasi_honor_ids' => $pengajuan !== null ? $pengajuan->alokasiHonors->pluck('id')->all() : [],
                    'penugasan_ids' => $pengajuan !== null ? $pengajuan->penugasans->pluck('id')->all() : [],
                ]);
            })
            ->form([
                Hidden::make('pengajuan_id'),
                Hidden::make('fp_nominal'),
                Placeholder::make('reconciliation_bar')
                    ->hiddenLabel()
                    ->content(function (Get $get): HtmlString {
                        $fpNom = (float) ($get('fp_nominal') ?? 0);
                        $ahIds = array_values(array_filter(array_map('intval', (array) ($get('alokasi_honor_ids') ?? []))));
                        $stCount = count(array_filter((array) ($get('penugasan_ids') ?? [])));

                        if ($ahIds === []) {
                            return new HtmlString(
                                '<div class="rounded-md border border-gray-200 bg-gray-50 px-3 py-2 text-xs text-gray-700 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200">'
                                .'Nilai FP BOS: <strong>Rp '.number_format($fpNom, 0, ',', '.').'</strong>'
                                .' &middot; Terpilih: <strong>'.$stCount.' ST</strong>'
                                .' &middot; <em>(Pilih Mitra Honor di bawah untuk cek selisih nominal otomatis)</em>'
                                .'</div>'
                            );
                        }

                        $selectedSum = (float) AlokasiHonor::query()->whereIn('id', $ahIds)->sum('total_honor');
                        $delta = round($fpNom - $selectedSum, 2);
                        $matched = abs($delta) < 1.0;
                        $cls = $matched
                            ? 'border-emerald-300 bg-emerald-50 text-emerald-900 dark:border-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-200'
                            : 'border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-700 dark:bg-amber-950/40 dark:text-amber-200';
                        $statusTxt = $matched
                            ? 'Cocok 100% dengan nilai FP BOS'
                            : 'Selisih Rp '.number_format(abs($delta), 0, ',', '.').($delta > 0 ? ' (kurang dialokasikan)' : ' (melebihi FP)');

                        return new HtmlString(
                            '<div class="rounded-md border px-3 py-2 text-xs '.$cls.'">'
                            .'Nilai FP: <strong>Rp '.number_format($fpNom, 0, ',', '.').'</strong>'
                            .' &middot; Daftar Mitra ('.count($ahIds).' orang): <strong>Rp '.number_format($selectedSum, 0, ',', '.').'</strong>'
                            .' &middot; <strong>'.e($statusTxt).'</strong>'
                            .'</div>'
                        );
                    })
                    ->columnSpanFull(),
                TextInput::make('nomor_bukti_kuitansi')
                    ->label('Nomor Bukti Kuitansi (Opsional)')
                    ->placeholder('Biarkan kosong untuk memakai No. FP otomatis'),
                Select::make('alokasi_honor_ids')
                    ->label('Batch Mitra Honor (untuk FP Honor / Pecah Bayar Termin)')
                    ->multiple()
                    ->searchable()
                    ->live()
                    ->options(function (Get $get): array {
                        $currentFpId = (int) ($get('pengajuan_id') ?? 0);
                        $honorIds = Honor::query()->where('kegiatan_manmit_id', $this->record->id)->pluck('id')->all();
                        if ($honorIds === []) {
                            return [];
                        }

                        $otherAhLinks = DB::table('sp_pengajuan_alokasi_honor as pah')
                            ->join('sp_pengajuan as sp', 'sp.id', '=', 'pah.pengajuan_id')
                            ->where('pah.pengajuan_id', '!=', $currentFpId)
                            ->where('sp.kegiatan_manmit_id', $this->record->id)
                            ->pluck('sp.nomor_form_pembayaran', 'pah.alokasi_honor_id')
                            ->all();

                        return AlokasiHonor::query()
                            ->with(['mitra:id,nama_1,id_sobat', 'honor:id,jabatan,jenis_honor,satuan_honor'])
                            ->whereIn('honor_id', $honorIds)
                            ->orderBy('honor_id')
                            ->orderBy('id')
                            ->limit(300)
                            ->get()
                            ->mapWithKeys(static function (AlokasiHonor $ah) use ($otherAhLinks): array {
                                $nama = $ah->mitra->nama_1 ?? '-';
                                $jab = $ah->honor ? "{$ah->honor->jabatan} ({$ah->honor->jenis_honor})" : 'Honor';
                                $nom = 'Rp '.number_format((float) ($ah->total_honor ?? 0), 0, ',', '.');
                                $warn = isset($otherAhLinks[$ah->id]) ? " [SUDAH DI FP {$otherAhLinks[$ah->id]}]" : '';

                                return [$ah->id => "{$nama} — {$jab} · {$nom}{$warn}"];
                            })->all();
                    })
                    ->helperText('Kosongkan bila FP ini bukan pembayaran Honor Mitra. Label [SUDAH DI FP ...] mencegah dobel bayar.')
                    ->columnSpanFull(),
                Select::make('penugasan_ids')
                    ->label('Daftar ST / Penugasan (untuk FP Translok / Perjadin)')
                    ->multiple()
                    ->searchable()
                    ->live()
                    ->options(function (Get $get): array {
                        $currentFpId = (int) ($get('pengajuan_id') ?? 0);
                        $kegIds = Kegiatan::query()->where('kegiatan_manmit_id', $this->record->id)->pluck('id')->all();
                        if ($kegIds === []) {
                            return [];
                        }

                        // Peta ST yang sudah tertaut ke FP lain agar tidak dobel bayar
                        $otherLinks = DB::table('sp_pengajuan_penugasan as pp')
                            ->join('sp_pengajuan as sp', 'sp.id', '=', 'pp.pengajuan_id')
                            ->where('pp.pengajuan_id', '!=', $currentFpId)
                            ->where('sp.kegiatan_manmit_id', $this->record->id)
                            ->pluck('sp.nomor_form_pembayaran', 'pp.penugasan_id')
                            ->all();

                        return Penugasan::query()
                            ->with(['pegawai:nip,nama', 'mitra:id_sobat,nama_1', 'suratTugas:id,nomor_surat_tugas', 'kegiatan:id,nama'])
                            ->whereIn('kegiatan_id', $kegIds)
                            ->orderByDesc('tgl_mulai_tugas')
                            ->limit(250)
                            ->get()
                            ->mapWithKeys(static function (Penugasan $p) use ($otherLinks): array {
                                $nama = $p->mitra->nama_1 ?? $p->pegawai->nama ?? '-';
                                $st = $p->suratTugas->nomor_surat_tugas ?? "ST#{$p->id}";
                                $tgl = TanggalIndonesiaHelper::range($p->tgl_mulai_tugas, $p->tgl_akhir_tugas);
                                $warn = isset($otherLinks[$p->id]) ? " [SUDAH DI FP {$otherLinks[$p->id]}]" : '';

                                return [$p->id => "{$st} — {$nama} ({$tgl}) · ".($p->kegiatan->nama ?? '').$warn];
                            })->all();
                    })
                    ->helperText('Kosongkan bila FP ini bukan pembayaran ST/Translok. Label [SUDAH DI FP ...] mencegah pembayaran ganda.')
                    ->columnSpanFull(),
            ])
            ->action(function (array $data): void {
                $pengajuan = Pengajuan::query()
                    ->where('kegiatan_manmit_id', $this->record->id)
                    ->findOrFail((int) ($data['pengajuan_id'] ?? 0));

                $stIds = array_values(array_unique(array_map('intval', is_array($data['penugasan_ids'] ?? null) ? $data['penugasan_ids'] : [])));
                $ahIds = array_values(array_unique(array_map('intval', is_array($data['alokasi_honor_ids'] ?? null) ? $data['alokasi_honor_ids'] : [])));
                $pengajuan->penugasans()->sync($stIds);
                $pengajuan->alokasiHonors()->sync($ahIds);
                $pengajuan->forceFill([
                    'nomor_bukti_kuitansi' => trim((string) ($data['nomor_bukti_kuitansi'] ?? '')) !== ''
                        ? trim((string) $data['nomor_bukti_kuitansi'])
                        : null,
                ])->save();

                $this->refreshProgress();

                Notification::make()
                    ->success()
                    ->title('Penerima FP berhasil disimpan')
                    ->body(count($ahIds).' mitra honor & '.count($stIds)." ST tertaut ke FP {$pengajuan->nomor_form_pembayaran}. AK, Nominatif & Kuitansi kini spesifik 1:1.")
                    ->send();
            });
    }

    public function lepasSubKegiatanAction(): Action
    {
        return Action::make('lepasSubKegiatan')
            ->label('Lepas Tautan')
            ->icon('heroicon-o-link-slash')
            ->color('warning')
            ->requiresConfirmation()
            ->modalHeading('Lepas Sub-Kegiatan dari Kegiatan Utama Ini?')
            ->modalDescription(function (array $arguments): string {
                $keg = Kegiatan::find((string) ($arguments['kegiatan_id'] ?? ''));
                $nama = $keg ? $keg->nama : 'Sub-kegiatan ini';

                return "'{$nama}' hanya dilepas dari {$this->record->nama}. Data kegiatan, peserta, dan Surat Tugas aslinya TIDAK dihapus dan dapat ditautkan kembali kapan saja.";
            })
            ->modalSubmitActionLabel('Ya, Lepas Tautan')
            ->action(function (array $arguments): void {
                $kegId = (string) ($arguments['kegiatan_id'] ?? '');
                $keg = Kegiatan::query()
                    ->where('kegiatan_manmit_id', $this->record->id)
                    ->find($kegId);

                if ($keg === null) {
                    return;
                }

                $keg->forceFill(['kegiatan_manmit_id' => null])->save();
                $this->refreshProgress();

                Notification::make()
                    ->success()
                    ->title('Tautan sub-kegiatan dilepas')
                    ->body("'{$keg->nama}' tidak lagi terhubung ke {$this->record->nama}. Data aslinya tetap aman.")
                    ->send();
            });
    }

    public function lepasPengajuanAction(): Action
    {
        return Action::make('lepasPengajuan')
            ->label('Lepas Tautan')
            ->icon('heroicon-o-link-slash')
            ->color('warning')
            ->requiresConfirmation()
            ->modalHeading('Lepas FP BOS dari Kegiatan Utama Ini?')
            ->modalDescription(function (array $arguments): string {
                $fp = Pengajuan::find((int) ($arguments['pengajuan_id'] ?? 0));
                $no = $fp ? "FP {$fp->nomor_form_pembayaran}" : 'FP ini';

                return "{$no} hanya dilepas dari {$this->record->nama}. Data pengajuan aslinya TIDAK dihapus dan dapat ditautkan kembali kapan saja lewat menu Lainnya → Tautkan Data Lama.";
            })
            ->modalSubmitActionLabel('Ya, Lepas Tautan')
            ->action(function (array $arguments): void {
                $fpId = (int) ($arguments['pengajuan_id'] ?? 0);
                $fp = Pengajuan::query()
                    ->where('kegiatan_manmit_id', $this->record->id)
                    ->find($fpId);

                if ($fp === null) {
                    return;
                }

                $fp->forceFill(['kegiatan_manmit_id' => null])->save();
                $this->refreshProgress();

                Notification::make()
                    ->success()
                    ->title('Tautan FP BOS dilepas')
                    ->body("FP {$fp->nomor_form_pembayaran} tidak lagi terhubung ke {$this->record->nama}. Data aslinya tetap aman.")
                    ->send();
            });
    }

    public function pulihkanKakAction(): Action
    {
        return Action::make('pulihkanKak')
            ->label('Pulihkan Versi Ini')
            ->icon('heroicon-o-arrow-uturn-left')
            ->color('info')
            ->requiresConfirmation()
            ->modalHeading('Pulihkan Versi Arsip KAK Induk?')
            ->modalDescription(function (array $arguments): string {
                $rev = KegiatanManmitKakRevision::find((int) ($arguments['revision_id'] ?? 0));
                $ver = $rev ? "Versi {$rev->version_number}" : 'versi ini';

                return "KAK aktif saat ini akan diarsipkan terlebih dahulu sebelum memulihkan {$ver}, sehingga Anda tetap bisa kembali kapan saja.";
            })
            ->modalSubmitActionLabel('Ya, Pulihkan')
            ->action(function (array $arguments): void {
                $revId = (int) ($arguments['revision_id'] ?? 0);
                $rev = KegiatanManmitKakRevision::query()
                    ->where('kegiatan_manmit_id', $this->record->id)
                    ->findOrFail($revId);

                app(KakDanAnalisisService::class)->restoreKakRevision($this->record, $rev);
                $this->record->refresh();
                $this->refreshProgress();

                Notification::make()
                    ->success()
                    ->title("KAK Versi {$rev->version_number} dipulihkan")
                    ->body('KAK sebelumnya tetap tersimpan di Riwayat Revisi KAK.')
                    ->send();
            });
    }

    public function buatIndukTaBerikutnyaAction(): Action
    {
        return Action::make('buatIndukTaBerikutnya')
            ->label('Buat Induk TA Berikutnya')
            ->icon('heroicon-o-calendar-days')
            ->color('info')
            ->requiresConfirmation()
            ->modalHeading(function (): string {
                $my = $this->progress['multi_year'] ?? [];

                return 'Buat Induk Terpisah untuk TA '.($my['end_year'] ?? '-').'?';
            })
            ->modalDescription(function (): string {
                $my = $this->progress['multi_year'] ?? [];
                $nextYear = $my['end_year'] ?? '-';
                $contId = $my['continuation_id'] ?? '-';
                $endDate = $my['end_date'] ?? '-';

                return "Membuat KegiatanManmit terpisah ({$contId}) untuk periode {$nextYear}-01-01 s.d. {$endDate} agar KAK, Honor, ST, Nominatif, Kuitansi, dan FP BOS TA {$nextYear} tidak tercampur dengan TA ".($my['start_year'] ?? '-').'. Data rangkaian ini tetap utuh.';
            })
            ->action(function (): void {
                $my = $this->progress['multi_year'] ?? [];
                if (empty($my['is_multi_year']) || empty($my['continuation_id']) || empty($my['end_year'])) {
                    return;
                }

                $contId = (string) $my['continuation_id'];
                $nextYear = (int) $my['end_year'];
                $endDate = (string) ($my['end_date'] ?? "{$nextYear}-12-31");

                if (! KegiatanManmit::where('id', $contId)->exists()) {
                    $cleanNama = preg_replace('/\s*-\s*TA\s*20\d{2}$/i', '', trim((string) $this->record->nama)) ?? trim((string) $this->record->nama);
                    KegiatanManmit::create([
                        'id' => $contId,
                        'nama' => "{$cleanNama} - TA {$nextYear}",
                        'tgl_mulai_pelaksanaan' => "{$nextYear}-01-01 00:00:00",
                        'tgl_akhir_pelaksanaan' => "{$endDate} 00:00:00",
                        'jenis_kegiatan' => $this->record->jenis_kegiatan,
                        'frekuensi_kegiatan' => $this->record->frekuensi_kegiatan,
                    ]);
                }

                Notification::make()
                    ->success()
                    ->title("Induk TA {$nextYear} siap digunakan")
                    ->body("Dialihkan ke {$contId}.")
                    ->send();

                $this->redirect(KegiatanManmitResource::getUrl('progress', ['record' => $contId]));
            });
    }

    public function ambilNomorSuratAction(): Action
    {
        return Action::make('ambil_nomor_surat')
            ->label('Ambil / Tag Nomor Surat')
            ->icon('heroicon-o-hashtag')
            ->color('gray')
            ->modalHeading("Agenda Surat — {$this->record->nama}")
            ->modalDescription('Ambil nomor urut baru, pesan nomor di tanggal tertentu, pakai nomor yang sudah dipesan, atau input nomor manual dari Google Sheet. Dilengkapi saran klasifikasi arsip AI & pemeriksaan tanggal sesuai aturan PerBPS 1/2023.')
            ->modalWidth('3xl')
            ->modalSubmitActionLabel('Catat Nomor')
            ->form(fn (array $arguments): array => AgendaSuratAction::formSchema([
                'jenis' => (string) ($arguments['jenis'] ?? Constants::JENIS_NOMOR_SURAT_KELUAR),
                'perihal' => (string) ($arguments['perihal'] ?? $this->record->nama),
                'tanggal_nomor' => (string) ($arguments['tanggal_nomor'] ?? now()->toDateString()),
            ]))
            ->action(function (array $data, array $arguments): void {
                $honorId = isset($arguments['honor_id']) && filled($arguments['honor_id']) ? (string) $arguments['honor_id'] : null;
                $record = AgendaSuratAction::execute($data, $this->record->id, $honorId);
                if ($record !== null) {
                    $this->refreshProgress();
                }
            });
    }

    public function terbitkanSkKpaAction(): Action
    {
        return Action::make('terbitkanSkKpa')
            ->label('Ambil No. SK KPA')
            ->icon('heroicon-o-document-check')
            ->color('warning')
            ->modalHeading('Terbitkan / Tautkan Nomor SK KPA')
            ->modalDescription('Pilih nomor urut baru, sisipan (.1), nomor yang sudah dipesan, atau input manual SK KPA lama. Setelah disimpan, PDF SK KPA otomatis memakai nomor & tanggal ini.')
            ->modalWidth('3xl')
            ->modalSubmitActionLabel('Simpan Nomor SK KPA')
            ->form(function (array $arguments): array {
                $honorId = isset($arguments['honor_id']) && filled($arguments['honor_id']) ? trim((string) $arguments['honor_id']) : '';
                $parentSkId = isset($arguments['parent_nomor_surat_id']) && filled($arguments['parent_nomor_surat_id']) ? (int) $arguments['parent_nomor_surat_id'] : null;
                $honor = $honorId !== '' ? Honor::find($honorId) : null;
                $parentSk = $parentSkId !== null ? NomorSurat::find($parentSkId) : null;
                $basePerihal = $honor
                    ? "Penetapan Petugas {$honor->jabatan} ({$honor->jenis_honor}) {$this->record->nama}"
                    : "SK KPA {$this->record->nama}";
                $perihal = $parentSk !== null
                    ? "Perubahan atas SK {$parentSk->display_nomor} — {$basePerihal}"
                    : $basePerihal;

                return AgendaSuratAction::formSchema([
                    'jenis' => Constants::JENIS_NOMOR_SK_KPA,
                    'lock_jenis' => true,
                    'parent_nomor_surat_id' => $parentSkId,
                    'perihal' => $perihal,
                    'pembuat' => 'KPA',
                    'tanggal_nomor' => now()->toDateString(),
                ]);
            })
            ->action(function (array $data, array $arguments): void {
                $honorId = isset($arguments['honor_id']) && filled($arguments['honor_id']) ? trim((string) $arguments['honor_id']) : null;
                $data['jenis'] = Constants::JENIS_NOMOR_SK_KPA;
                $record = AgendaSuratAction::execute($data, $this->record->id, $honorId);
                if ($record !== null) {
                    $this->refreshProgress();
                    if ($honorId !== null) {
                        Notification::make()
                            ->success()
                            ->title("SK KPA {$record->display_nomor} siap dicetak")
                            ->body('Nomor dan tanggal resmi sudah tertaut ke PDF SK KPA & Daftar Nominatif Honor.')
                            ->actions([
                                Action::make('cetak_sk_kpa_baru')
                                    ->label('Cetak PDF SK KPA')
                                    ->url(route('keuangan.sk-kpa.honor', [
                                        'honor' => $honorId,
                                        'v' => $record->id.'-'.($record->updated_at->timestamp ?? time()),
                                    ]), shouldOpenInNewTab: true),
                            ])
                            ->send();
                    }
                }
            });
    }

    protected function getHeaderActions(): array
    {
        $primary = is_array($this->progress['primary_action'] ?? null) ? $this->progress['primary_action'] : null;
        $hasKak = (bool) ($this->progress['has_kak_induk'] ?? false);

        $actions = [];

        if ($primary !== null) {
            if (($primary['modal_action'] ?? null) === 'kelola_kak') {
                $actions[] = $this->kelolaKakAction();
            } else {
                $actions[] = Action::make('next_primary_cta')
                    ->label((string) ($primary['label'] ?? 'Lanjutkan'))
                    ->icon((string) ($primary['icon'] ?? 'heroicon-o-arrow-right'))
                    ->color((string) ($primary['color'] ?? 'primary'))
                    ->url((string) ($primary['url'] ?? '#'));
            }
        }

        if ($hasKak) {
            $actions[] = Action::make('cetak_kak')
                ->label('Cetak PDF KAK')
                ->icon('heroicon-o-printer')
                ->color('gray')
                ->outlined()
                ->url(fn (): string => route('keuangan.kak-induk.rangkaian', [
                    'manmit' => $this->record->id,
                    'v' => $this->record->kak_induk_updated_at->timestamp ?? time(),
                ]))
                ->openUrlInNewTab();
        }

        $overflow = [];

        if (($primary['modal_action'] ?? null) !== 'kelola_kak') {
            $overflow[] = $this->kelolaKakAction();
        }

        $overflow[] = $this->ambilNomorSuratAction();

        if (($primary['key'] ?? null) !== 'fp_bos') {
            $overflow[] = Action::make('ajukan_fp')
                ->label('Ajukan FP BOS')
                ->icon('heroicon-o-paper-airplane')
                ->url(url('/a/pembayaran/pengajuans?'.http_build_query([
                    'action' => 'ajukan',
                    'kegiatan_manmit_id' => $this->record->id,
                ])));
        }

        $overflow[] = Action::make('tautkan_legacy')
            ->label('Tautkan Data Lama')
            ->icon('heroicon-o-link')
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
                    ->label('Pengajuan Pembayaran Belum Bertaut')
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
                    ->body(count($kegIds).' kegiatan & '.count($spIds).' pengajuan ditautkan ke kegiatan utama ini.')
                    ->send();
            });

        $overflow[] = Action::make('edit_rangkaian')
            ->label('Edit Kegiatan Utama')
            ->icon('heroicon-o-pencil-square')
            ->url(KegiatanManmitResource::getUrl('edit', ['record' => $this->record]));

        $actions[] = ActionGroup::make($overflow)
            ->label('Lainnya')
            ->icon('heroicon-m-ellipsis-vertical')
            ->color('gray')
            ->button();

        return $actions;
    }
}
