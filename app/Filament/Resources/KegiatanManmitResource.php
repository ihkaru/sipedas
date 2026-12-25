<?php

namespace App\Filament\Resources;

use App\Filament\Resources\KegiatanManmitResource\Pages;
use App\Filament\Resources\KegiatanManmitResource\RelationManagers\AlokasiHonorRelationManager;
use App\Filament\Resources\KegiatanManmitResource\RelationManagers\KegiatansRelationManager;
use App\Models\KegiatanManmit;
use App\Supports\Constants;
use Filament\Forms;
use Filament\Schemas\Schema;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Illuminate\Support\Str;

class KegiatanManmitResource extends Resource
{
    protected static ?string $model = KegiatanManmit::class;

    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-calendar';

    protected static ?string $slug = 'kegiatan-manmit';

    protected static string | \UnitEnum | null $navigationGroup = "Honor Mitra";
    protected static ?int $navigationSort = 1;



    public static function form(Schema $schema): Schema
    {
        return $schema->schema([
                Section::make('Informasi Utama')
                    ->schema([
                        Forms\Components\TextInput::make('nama')
                            ->label('Nama Kegiatan Utama')
                            ->required()
                            ->maxLength(255)
                            ->live(onBlur: true)
                            ->helperText('Contoh: (VHTS25) Survei Hotel Bulanan 2025')
                            ->rules([
                                function () {
                                    return function (string $attribute, $value, \Closure $fail) {
                                        $code = \App\Supports\Constants::getTextInParentheses($value ?? '');
                                        if (empty(trim($code))) {
                                            $fail('Nama kegiatan harus menyertakan kode identitas unik di dalam tanda kurung. Contoh: (VHTS25) Nama Kegiatan.');
                                        }
                                    };
                                }
                            ]),

                        Forms\Components\Select::make('parent_manmit_id')
                            ->label('Kegiatan Induk Tahunan (Ikuti KAK Induk, opsional)')
                            ->helperText('Untuk survei bulanan (mis. KSA/HD/HKD), pilih kegiatan induk tahunan agar KAK cukup dibuat 1× dan langsung dipakai bersama.')
                            ->options(fn (?KegiatanManmit $record): array => KegiatanManmit::query()
                                ->when($record !== null, fn ($q) => $q->where('id', '!=', $record->id))
                                ->whereNull('parent_manmit_id')
                                ->orderByDesc('created_at')
                                ->limit(120)
                                ->get(['id', 'nama'])
                                ->mapWithKeys(fn (KegiatanManmit $m): array => [$m->id => "({$m->id}) {$m->nama}"])
                                ->all())
                            ->searchable()
                            ->nullable(),

                        Forms\Components\Select::make('jenis_kegiatan')
                            ->options([
                                'SENSUS' => 'SENSUS',
                                'SURVEI' => 'SURVEI',
                            ])
                            ->required()
                            ->live()
                            ->default('SURVEI'),

                        Forms\Components\Select::make('frekuensi_kegiatan')
                            ->options(Constants::FREKUENSI_KEGIATAN_OPTIONS)
                            ->required()
                            ->live()
                            ->afterStateUpdated(function (Set $set, Get $get, $state) {
                                // Reset periods when frequency changes
                                $options = [];
                                switch ($state) {
                                    case Constants::FREKUENSI_TRIWULANAN:
                                        $options = Constants::TRIWULAN_OPTIONS;
                                        break;
                                    case Constants::FREKUENSI_BULANAN:
                                        $options = Constants::BULAN_OPTIONS;
                                        break;
                                    case Constants::FREKUENSI_SEMESTERAN:
                                        $options = Constants::SEMESTER_OPTIONS;
                                        break;
                                    case Constants::FREKUENSI_SUBROUND:
                                        $options = Constants::SUBROUND_OPTIONS;
                                        break;
                                }

                                $items = [];
                                foreach ($options as $key => $name) {
                                    $items[] = [
                                        'period_key' => $key,
                                        'period_name' => $name,
                                        'tgl_mulai' => null,
                                        'tgl_akhir' => null
                                    ];
                                }
                                $set('periods', $items);
                            }),
                    ]),

                Section::make('Template Kontrak Sensus')
                    ->description('Isi bagian ini jika kegiatan adalah SENSUS dan membutuhkan pasal-pasal khusus.')
                    ->visible(fn(Get $get) => $get('jenis_kegiatan') === 'SENSUS')
                    ->schema([
                        Forms\Components\Placeholder::make('helper_placeholders')
                            ->label('Panduan Kustomisasi Kontrak')
                            ->content(new \Illuminate\Support\HtmlString('
                                <div class="space-y-4">
                                    <div class="bg-blue-50 dark:bg-blue-900/20 p-3 rounded-lg border border-blue-200 dark:border-blue-800 text-sm">
                                        <b>Info Layout:</b> 
                                        <ul class="list-disc ml-4 mt-1 space-y-1">
                                            <li>Editor ini hanya mengganti bagian <u>Pasal-Pasal Kontrak</u>.</li>
                                            <li>Halaman pertama setiap bagian (Kontrak/Lampiran) <b>tidak memiliki nomor halaman</b>.</li>
                                            <li>Nomor halaman otomatis muncul di <b>Tengah Atas</b> mulai halaman ke-2.</li>
                                            <li>Sistem secara otomatis mendeteksi lebar kertas (Tegak/Mendatar) untuk memastikan posisi nomor halaman tetap presisi di tengah.</li>
                                            <li><b>Lampiran 1</b> (Daftar Kegiatan & Honor) akan otomatis ditambahkan oleh sistem di lembar terpisah dengan format <b>Landscape</b> dan nomor halaman yang di-reset.</li>
                                        </ul>
                                    </div>
                                    
                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-2 text-sm border p-3 rounded-lg bg-gray-50 dark:bg-gray-800 dark:border-gray-700 font-mono">
                                        <div><span class="text-primary-600 font-bold">[NAMA_MITRA]</span>: Nama Lengkap</div>
                                        <div><span class="text-primary-600 font-bold">[NIK_MITRA]</span>: NIK Mitra</div>
                                        <div><span class="text-primary-600 font-bold">[ALAMAT_MITRA]</span>: Alamat Detail</div>
                                        <div><span class="text-primary-600 font-bold">[NAMA_PPK]</span>: Nama PPK</div>
                                        <div><span class="text-primary-600 font-bold">[NIP_PPK]</span>: NIP PPK</div>
                                        <div><span class="text-primary-600 font-bold">[NAMA_KEGIATAN]</span>: Nama Kegiatan</div>
                                        <div><span class="text-primary-600 font-bold">[TOTAL_HONOR]</span>: Total Rp. Honor</div>
                                        <div><span class="text-primary-600 font-bold">[TANGGAL_MULAI]</span>: Tgl Mulai</div>
                                        <div><span class="text-primary-600 font-bold">[TANGGAL_SELESAI]</span>: Tgl Selesai</div>
                                        <div><span class="text-primary-600 font-bold">[NOMOR_SURAT]</span>: Nomor SPK</div>
                                    </div>

                                    <div class="bg-amber-50 dark:bg-amber-900/20 p-3 rounded-lg border border-amber-200 dark:border-amber-800 text-sm">
                                        <b>Tips Pindah Halaman & Orientasi:</b> Jika ingin pindah halaman atau mengubah arah kertas manual, klik tombol <b>"Source Code" (&lt;&gt;)</b> di editor dan masukkan: <br>
                                        <ul class="list-disc ml-4 mt-1 font-mono text-xs space-y-1">
                                            <li><code class="bg-white dark:bg-gray-900 px-1 py-0.5 rounded border">&lt;div class="page-break"&gt;&lt;/div&gt;</code> (Pindah Halaman Saja)</li>
                                            <li><code class="bg-white dark:bg-gray-900 px-1 py-0.5 rounded border">&lt;div class="lanskap"&gt;&lt;/div&gt;</code> (Pindah Halaman + Jadi Lanskap)</li>
                                            <li><code class="bg-white dark:bg-gray-900 px-1 py-0.5 rounded border">&lt;div class="potret"&gt;&lt;/div&gt;</code> (Pindah Halaman + Jadi Potret)</li>
                                        </ul>
                                    </div>
                                </div>
                            ')),
                        Forms\Components\RichEditor::make('template_kontrak')
                            ->label('Isi Pasal-Pasal Kontrak')
                            ->helperText('Gunakan editor ini untuk menentukan isi Pasal 1, Pasal 2, dst secara spesifik. Jika kosong, akan menggunakan template default.')
                            ->columnSpanFull(),
                    ]),

                // --- REPEATER DINAMIS YANG SUDAH DIPERBAIKI ---
                Repeater::make('periods')
                    ->label('Jadwal Periode Kegiatan')
                    ->schema([
                        Forms\Components\Hidden::make('period_key'),
                        Forms\Components\TextInput::make('period_name')
                            ->label('Nama Periode')
                            ->required(),
                        Forms\Components\DatePicker::make('tgl_mulai')
                            ->date()
                            ->label('Tanggal Mulai')
                            ->required(),
                        Forms\Components\DatePicker::make('tgl_akhir')
                            ->date()
                            ->label('Tanggal Selesai')
                            ->required(),
                    ])
                    ->columns(4)
                    ->addable(false)
                    ->deletable(true)
                    ->reorderable(false)
                    ->required(fn(Get $get, string $operation): bool => $operation === 'create' && !in_array($get('frekuensi_kegiatan'), Constants::SINGLE_OCCURRENCE_FREQUENCIES, true))
                    ->minItems(fn(Get $get, string $operation): int => ($operation === 'create' && !in_array($get('frekuensi_kegiatan'), Constants::SINGLE_OCCURRENCE_FREQUENCIES, true)) ? 1 : 0)
                    ->validationMessages([
                        'required' => 'Minimal satu periode kegiatan wajib diisi.',
                        'min' => 'Minimal satu periode kegiatan wajib diisi.',
                    ])
                    ->visible(fn(Get $get, string $operation) => $operation === 'create' && !in_array($get('frekuensi_kegiatan'), Constants::SINGLE_OCCURRENCE_FREQUENCIES))
                    ->default([]), // Start with empty array

                // --- BAGIAN UNTUK FREKUENSI TUNGGAL / EDIT MODE ---
                Section::make('Jadwal Pelaksanaan Kegiatan')
                    ->description('Rentang ini harus mencakup SELURUH fase kegiatan — dari hari pertama lapangan hingga hari terakhir entri/pengolahan selesai.')
                    ->schema([
                        Forms\Components\Placeholder::make('jadwal_info')
                            ->label('')
                            ->content(new \Illuminate\Support\HtmlString('
                                <div class="rounded-lg border border-amber-300 bg-amber-50 dark:bg-amber-900/20 dark:border-amber-700 p-3 text-sm text-amber-800 dark:text-amber-200">
                                    <div class="flex items-start gap-2">
                                        <svg class="mt-0.5 h-4 w-4 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M8.485 2.495c.673-1.167 2.357-1.167 3.03 0l6.28 10.875c.673 1.167-.17 2.625-1.516 2.625H3.72c-1.347 0-2.189-1.458-1.515-2.625L8.485 2.495zM10 5a.75.75 0 01.75.75v3.5a.75.75 0 01-1.5 0v-3.5A.75.75 0 0110 5zm0 9a1 1 0 100-2 1 1 0 000 2z" clip-rule="evenodd"/></svg>
                                        <div>
                                            <b>Panduan Pengisian Jadwal:</b>
                                            <ul class="mt-1 ml-4 list-disc space-y-1">
                                                <li><b>Tanggal Mulai</b> = hari pertama fase paling awal (biasanya mulai lapangan)</li>
                                                <li><b>Tanggal Selesai</b> = hari terakhir fase paling akhir (biasanya selesai entri data)</li>
                                                <li>Pastikan <b>semua</b> <code>Tanggal Akhir Kegiatan</code> dari Honor di bawah berada dalam rentang ini</li>
                                                <li>Rentang ini <b>tidak mempengaruhi</b> tanggal kontrak SPK atau BAST — hanya sebagai referensi dan validasi</li>
                                            </ul>
                                        </div>
                                    </div>
                                </div>
                            '))
                            ->columnSpanFull(),
                        Forms\Components\DatePicker::make('tgl_mulai_pelaksanaan')
                            ->label('Tanggal Mulai Pelaksanaan')
                            ->native(false)
                            ->displayFormat('d M Y')
                            ->required()
                            ->helperText('Hari pertama kegiatan dimulai (mis. mulai lapangan)')
                            ->rules([
                                function (Get $get, ?KegiatanManmit $record) {
                                    return function (string $attribute, $value, \Closure $fail) use ($get, $record) {
                                        if (!$record) return;

                                        $tglAkhirVal = $get('tgl_akhir_pelaksanaan');
                                        if (!$tglAkhirVal || !$value) return;

                                        $start = \Carbon\Carbon::parse($value);
                                        $end = \Carbon\Carbon::parse($tglAkhirVal);

                                        $outOfRangeHonors = $record->honors()
                                            ->where(function ($query) use ($start, $end) {
                                                $query->where('tanggal_akhir_kegiatan', '<', $start)
                                                      ->orWhere('tanggal_akhir_kegiatan', '>', $end);
                                            })
                                            ->get();

                                        if ($outOfRangeHonors->isNotEmpty()) {
                                            $roles = $outOfRangeHonors->map(fn($h) => "{$h->jabatan} (" . \Carbon\Carbon::parse($h->tanggal_akhir_kegiatan)->format('d M Y') . ")")->implode(', ');
                                            $fail("Rentang pelaksanaan tidak mencakup tanggal akhir kegiatan dari honor berikut: {$roles}. Harap sesuaikan rentang agar mencakup seluruh tanggal tersebut.");
                                        }
                                    };
                                }
                            ]),
                        Forms\Components\DatePicker::make('tgl_akhir_pelaksanaan')
                            ->label('Tanggal Selesai Pelaksanaan')
                            ->native(false)
                            ->displayFormat('d M Y')
                            ->required()
                            ->helperText('Hari terakhir kegiatan selesai (mis. selesai entri data)')
                            ->rules([
                                function (Get $get, ?KegiatanManmit $record) {
                                    return function (string $attribute, $value, \Closure $fail) use ($get, $record) {
                                        if (!$record) return;

                                        $tglMulaiVal = $get('tgl_mulai_pelaksanaan');
                                        if (!$tglMulaiVal || !$value) return;

                                        $start = \Carbon\Carbon::parse($tglMulaiVal);
                                        $end = \Carbon\Carbon::parse($value);

                                        $outOfRangeHonors = $record->honors()
                                            ->where(function ($query) use ($start, $end) {
                                                $query->where('tanggal_akhir_kegiatan', '<', $start)
                                                      ->orWhere('tanggal_akhir_kegiatan', '>', $end);
                                            })
                                            ->get();

                                        if ($outOfRangeHonors->isNotEmpty()) {
                                            $roles = $outOfRangeHonors->map(fn($h) => "{$h->jabatan} (" . \Carbon\Carbon::parse($h->tanggal_akhir_kegiatan)->format('d M Y') . ")")->implode(', ');
                                            $fail("Rentang pelaksanaan tidak mencakup tanggal akhir kegiatan dari honor berikut: {$roles}. Harap sesuaikan rentang agar mencakup seluruh tanggal tersebut.");
                                        }
                                    };
                                }
                            ]),
                    ])
                    ->columns(2)
                    ->visible(fn(Get $get, string $operation) => $operation === 'edit' || in_array($get('frekuensi_kegiatan'), Constants::SINGLE_OCCURRENCE_FREQUENCIES)),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort("updated_at", "desc")
            ->columns([
                Tables\Columns\TextColumn::make('nama')
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('jenis_kegiatan')
                    ->badge()
                    ->color(fn(?string $state): string => match ($state) {
                        Constants::SENSUS => 'danger',
                        Constants::SURVEI => 'success',
                        default => 'gray',
                    })
                    ->placeholder('-')
                    ->searchable(),

                Tables\Columns\TextColumn::make('kegiatans_count')
                    ->counts('kegiatans')
                    ->label('Kegiatan')
                    ->badge()
                    ->color('info'),

                Tables\Columns\TextColumn::make('frekuensi_kegiatan')
                    ->badge()
                    ->searchable(),

                Tables\Columns\TextColumn::make('tgl_mulai_pelaksanaan')
                    ->label('Mulai Pelaksanaan')
                    ->dateTime('d M Y')
                    ->sortable(),

                Tables\Columns\TextColumn::make('tgl_akhir_pelaksanaan')
                    ->label('Akhir Pelaksanaan')
                    ->dateTime('d M Y')
                    ->sortable(),

                Tables\Columns\TextColumn::make('id')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                //
            ])
            ->actions([
                \Filament\Actions\Action::make('progress')
                    ->label('Progress E2E')
                    ->icon('heroicon-o-chart-bar-square')
                    ->color('info')
                    ->url(fn (KegiatanManmit $record): string => static::getUrl('progress', ['record' => $record])),
                \Filament\Actions\ViewAction::make(),
                \Filament\Actions\EditAction::make(),
                \Filament\Actions\DeleteAction::make(),
            ])
            ->bulkActions([
                \Filament\Actions\BulkActionGroup::make([
                    \Filament\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            KegiatansRelationManager::class,
            AlokasiHonorRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListKegiatanManmits::route('/'),
            'create' => Pages\CreateKegiatanManmit::route('/create'),
            'edit' => Pages\EditKegiatanManmit::route('/{record}/edit'),
            'progress' => Pages\ProgressRangkaian::route('/{record}/progress'),
        ];
    }
}
