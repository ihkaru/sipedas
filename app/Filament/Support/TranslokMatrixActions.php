<?php

namespace App\Filament\Support;

use App\Models\AlokasiTranslok;
use App\Models\Kegiatan;
use App\Services\SuratTugas\TranslokMatrixImportService;
use App\Supports\Constants;
use Closure;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;

class TranslokMatrixActions
{
    public static function makeIsiCepatPegawaiAction(Closure $resolveKegiatan, Closure $canEdit): Action
    {
        return Action::make('isi_cepat_pegawai')
            ->label('Isi Cepat Pegawai (Tabel Excel)')
            ->icon('heroicon-o-table-cells')
            ->color('primary')
            ->visible($canEdit)
            ->modalHeading('Matriks Cepat Alokasi Translok Pegawai')
            ->modalDescription('Ketik jatah translok per pegawai (gunakan tombol Tab untuk berpindah cepat seperti Excel). Isi 0 untuk melewati atau menghapus pegawai yang belum memiliki jadwal.')
            ->modalWidth('5xl')
            ->modalSubmitActionLabel('Simpan Matriks Pegawai')
            ->fillForm(fn (): array => [
                'pegawai_rows' => app(TranslokMatrixImportService::class)
                    ->buildPegawaiMatrixRows($resolveKegiatan()),
            ])
            ->form([
                Forms\Components\Repeater::make('pegawai_rows')
                    ->hiddenLabel()
                    ->compact()
                    ->table([
                        TableColumn::make('Nama Pegawai')->width('38%'),
                        TableColumn::make('Jatah Translok (0 = Lewati)')->width('18%'),
                        TableColumn::make('Peran')->width('20%'),
                        TableColumn::make('Catatan')->width('24%'),
                    ])
                    ->schema([
                        Forms\Components\Hidden::make('nip'),
                        Forms\Components\TextInput::make('nama')
                            ->disabled()
                            ->dehydrated(false),
                        Forms\Components\TextInput::make('kuota_translok')
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(365)
                            ->default(0)
                            ->required()
                            ->extraInputAttributes(['style' => 'text-align: center;']),
                        Forms\Components\Select::make('peran')
                            ->options(AlokasiTranslok::PERAN_OPTIONS)
                            ->default('PEGAWAI')
                            ->selectablePlaceholder(false)
                            ->required(),
                        Forms\Components\TextInput::make('catatan')
                            ->placeholder('Opsional...')
                            ->maxLength(500),
                    ])
                    ->addable(false)
                    ->deletable(false)
                    ->reorderable(false),
            ])
            ->action(function (array $data) use ($resolveKegiatan): void {
                /** @var Kegiatan $kegiatan */
                $kegiatan = $resolveKegiatan();
                $res = app(TranslokMatrixImportService::class)
                    ->syncPegawaiMatrix($kegiatan, (array) ($data['pegawai_rows'] ?? []));

                $parts = [
                    "Ditambah: {$res['created']}",
                    "Diperbarui: {$res['updated']}",
                    "Dihapus: {$res['deleted']}",
                ];
                if ($res['skipped_protected'] > 0) {
                    $preview = implode(', ', array_slice($res['protected_names'], 0, 5));
                    $parts[] = "Dilindungi (sudah ada jadwal): {$res['skipped_protected']} [{$preview}]";
                }

                Notification::make()
                    ->title('Matriks Pegawai Disimpan')
                    ->body(implode(' | ', $parts))
                    ->color($res['skipped_protected'] > 0 ? 'warning' : 'success')
                    ->send();
            });
    }

    public static function makePasteExcelAction(Closure $resolveKegiatan, Closure $canEdit): Action
    {
        return Action::make('paste_dari_excel')
            ->label('Paste dari Excel')
            ->icon('heroicon-o-clipboard-document-list')
            ->color('info')
            ->visible($canEdit)
            ->modalHeading('Impor / Paste Cepat dari Excel atau Google Sheets')
            ->modalDescription('Salin (Ctrl+C) baris dari Excel lalu tempel (Ctrl+V) di bawah. Kolom: NIP / ID Sobat / Nama <TAB> Jatah Translok <TAB> Peran (opsional) <TAB> Catatan (opsional). Baris judul akan otomatis dilewati.')
            ->modalWidth('4xl')
            ->modalSubmitActionLabel('Proses & Simpan ke Matriks')
            ->form([
                Forms\Components\Select::make('jenis_petugas')
                    ->label('Jenis Petugas')
                    ->options([
                        AlokasiTranslok::JENIS_PEGAWAI => 'Pegawai Organik',
                        AlokasiTranslok::JENIS_MITRA => 'Mitra Statistik (PPL/PML)',
                    ])
                    ->default(AlokasiTranslok::JENIS_MITRA)
                    ->live()
                    ->required(),
                Forms\Components\TextInput::make('default_kuota')
                    ->label('Jatah Default (jika kolom ke-2 kosong)')
                    ->numeric()
                    ->minValue(1)
                    ->maxValue(365)
                    ->default(1)
                    ->required(),
                Forms\Components\Textarea::make('raw_tsv')
                    ->label('Tempel Data dari Excel (TSV / CSV)')
                    ->rows(10)
                    ->required()
                    ->placeholder("Contoh (dipisah TAB / koma):\n61040001\t3\tPPL\tWilayah Barat\n61040002\t2\tPML\natau ketik Nama lengkap\t2")
                    ->extraInputAttributes(['class' => 'font-mono text-xs']),
                Forms\Components\Select::make('level_lokasi_mitra')
                    ->label('Lokasi Default untuk Mitra yang Diimpor (Opsional)')
                    ->placeholder('Kosongkan (atur lokasi per baris nanti)')
                    ->options([
                        Constants::LEVEL_PENUGASAN_DESA_KELURAHAN => 'Level Desa / Kelurahan',
                        Constants::LEVEL_PENUGASAN_KECAMATAN => 'Level Kecamatan',
                        Constants::LEVEL_PENUGASAN_KABUPATEN_KOTA => 'Level Kabupaten / Kota',
                        Constants::LEVEL_PENUGASAN_NAMA_TEMPAT => 'Level Nama Tempat',
                    ])
                    ->live()
                    ->visible(fn (Get $get): bool => $get('jenis_petugas') === AlokasiTranslok::JENIS_MITRA),
                ...TranslokLocationForm::make('lokasi_penugasan', null, 'level_lokasi_mitra'),
            ])
            ->action(function (array $data) use ($resolveKegiatan): void {
                /** @var Kegiatan $kegiatan */
                $kegiatan = $resolveKegiatan();
                $res = app(TranslokMatrixImportService::class)->importFromSpreadsheetPaste(
                    kegiatan: $kegiatan,
                    jenisPetugas: (string) $data['jenis_petugas'],
                    rawText: (string) ($data['raw_tsv'] ?? ''),
                    defaultKuota: (int) ($data['default_kuota'] ?? 1),
                    defaultLevelMitra: isset($data['level_lokasi_mitra']) ? (string) $data['level_lokasi_mitra'] : null,
                    defaultLokasiMitra: is_array($data['lokasi_penugasan'] ?? null) ? $data['lokasi_penugasan'] : null,
                );

                $hasWarnings = ! empty($res['not_found']) || ! empty($res['invalid_rows']);
                $parts = [
                    "Ditambah: {$res['created']}",
                    "Diperbarui: {$res['updated']}",
                ];
                if ($res['skipped_headers'] > 0) {
                    $parts[] = "Header dilewati: {$res['skipped_headers']}";
                }
                if (! empty($res['not_found'])) {
                    $items = implode(', ', array_slice($res['not_found'], 0, 8));
                    $parts[] = 'Tidak ditemukan (' . count($res['not_found']) . "): {$items}";
                }
                if (! empty($res['invalid_rows'])) {
                    $items = implode(', ', array_slice($res['invalid_rows'], 0, 8));
                    $parts[] = 'Baris ditolak (' . count($res['invalid_rows']) . "): {$items}";
                }

                Notification::make()
                    ->title($hasWarnings ? 'Impor Selesai dengan Catatan' : 'Impor Excel Berhasil')
                    ->body(implode(' | ', $parts))
                    ->color($hasWarnings ? 'warning' : 'success')
                    ->send();
            });
    }
}
