<?php

namespace App\Filament\Support;

use App\Models\Sipancong\Pengajuan;
use App\Services\Keuangan\KuitansiDocumentService;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;

/**
 * Shared lean 2-click Kuitansi modal (SRP/DRY) dipakai oleh PengajuanResource
 * dan ProgressRangkaian agar smart-default, pajak fleksibel, & override manual selalu konsisten.
 */
class KuitansiActionHelper
{
    /**
     * @return array<string, mixed>
     */
    public static function mountDefaults(Pengajuan $record): array
    {
        $defaults = app(KuitansiDocumentService::class)->inferDefaultsFromPengajuan($record);

        return [
            'nominal' => $defaults['nominal'],
            'kode_akun' => $defaults['kode_akun'],
            'tax_preset' => $defaults['tax_preset'],
            'custom_tax_label' => '',
            'custom_tax_amount' => null,
            'nomor_bukti' => $defaults['nomor_bukti'],
            'tahun_anggaran' => $defaults['tahun_anggaran'],
            'tanggal' => $defaults['tanggal'],
            'keperluan' => $defaults['keperluan'],
            'hide_st' => false,
            'nama_penerima' => '',
            'identitas_penerima' => '',
        ];
    }

    /**
     * @return array<int, \Filament\Schemas\Components\Component>
     */
    public static function formSchema(Pengajuan $record): array
    {
        $defaults = app(KuitansiDocumentService::class)->inferDefaultsFromPengajuan($record);
        $taxNote = $defaults['suggested_tax_note'];

        return [
            TextInput::make('nama_penerima')
                ->label('Nama Penerima / Katering / Toko')
                ->placeholder('Kosongkan untuk otomatis dari ST/Honor')
                ->datalist(fn (): array => array_keys(app(KuitansiDocumentService::class)->getRecentPayees()))
                ->live(onBlur: true)
                ->afterStateUpdated(function (?string $state, Set $set): void {
                    if (! $state) {
                        return;
                    }
                    $payees = app(KuitansiDocumentService::class)->getRecentPayees();
                    if (! empty($payees[$state])) {
                        $set('identitas_penerima', $payees[$state]);
                    }
                }),
            TextInput::make('nominal')
                ->label('Nominal Bruto (Rp)')
                ->numeric()
                ->required()
                ->live(onBlur: true)
                ->helperText(function (Get $get) use ($taxNote): string {
                    $bruto = (float) ($get('nominal') ?? 0);
                    $tax = app(KuitansiDocumentService::class)->calculateTax(
                        $bruto,
                        (string) ($get('tax_preset') ?? 'none'),
                        (string) ($get('custom_tax_label') ?? ''),
                        $get('custom_tax_amount') !== null ? (float) $get('custom_tax_amount') : null,
                    );
                    if ($tax['amount'] <= 0) {
                        $parts = ['Tanpa potongan pajak (Bruto).'];
                        if ($taxNote) {
                            $parts[] = $taxNote;
                        }
                        if ($bruto >= 5_000_000) {
                            $parts[] = 'Meterai Rp10.000,- berlaku (≥ Rp5jt).';
                        }

                        return implode(' ', $parts);
                    }

                    return sprintf(
                        'Potongan %s: Rp%s • Netto: Rp%s',
                        $tax['label'],
                        number_format($tax['amount'], 0, ',', '.'),
                        number_format($tax['netto'], 0, ',', '.')
                    );
                }),
            Section::make('Opsi Pajak, Akun, Tanggal & Uraian')
                ->collapsed(! $defaults['is_vendor_expense'])
                ->columns(2)
                ->schema([
                    TextInput::make('identitas_penerima')
                        ->label('NPWP / KTP / NIP (Opsional)'),
                    Select::make('tax_preset')
                        ->label('Skema Pajak')
                        ->options(KuitansiDocumentService::taxPresetOptions())
                        ->default('none')
                        ->live(),
                    TextInput::make('custom_tax_label')
                        ->label('Nama Pajak Manual')
                        ->placeholder('Contoh: PPh 23 (4%) / PPN / PB1')
                        ->visible(fn (Get $get): bool => (string) $get('tax_preset') === 'custom'),
                    TextInput::make('custom_tax_amount')
                        ->label('Nominal Potongan (Rp)')
                        ->numeric()
                        ->live(onBlur: true)
                        ->visible(fn (Get $get): bool => (string) $get('tax_preset') === 'custom'),
                    TextInput::make('kode_akun')
                        ->label('Kode Akun / MAK')
                        ->placeholder('521211'),
                    TextInput::make('nomor_bukti')
                        ->label('No. Bukti'),
                    DatePicker::make('tanggal')
                        ->label('Tanggal Kuitansi (menentukan PPK)')
                        ->native(false),
                    TextInput::make('tahun_anggaran')
                        ->label('Tahun Anggaran')
                        ->maxLength(4),
                    Textarea::make('keperluan')
                        ->label('Untuk Pembayaran (Override Uraian)')
                        ->rows(2)
                        ->columnSpanFull(),
                    Toggle::make('hide_st')
                        ->label('Sembunyikan baris "Berdasarkan Surat Tugas"')
                        ->default(false)
                        ->columnSpanFull(),
                ]),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function buildPdfUrl(Pengajuan $record, array $data): string
    {
        $query = array_filter([
            'nominal' => $data['nominal'] ?? null,
            'nama_penerima' => $data['nama_penerima'] ?? null,
            'identitas_penerima' => $data['identitas_penerima'] ?? null,
            'kode_akun' => $data['kode_akun'] ?? null,
            'tax_preset' => $data['tax_preset'] ?? null,
            'custom_tax_label' => ($data['tax_preset'] ?? '') === 'custom' ? ($data['custom_tax_label'] ?? null) : null,
            'custom_tax_amount' => ($data['tax_preset'] ?? '') === 'custom' ? ($data['custom_tax_amount'] ?? null) : null,
            'nomor_bukti' => $data['nomor_bukti'] ?? null,
            'tahun_anggaran' => $data['tahun_anggaran'] ?? null,
            'tanggal' => $data['tanggal'] ?? null,
            'keperluan' => $data['keperluan'] ?? null,
            'hide_st' => ! empty($data['hide_st']) ? '1' : null,
        ], static fn ($v): bool => $v !== null && $v !== '');

        return route('keuangan.kuitansi.pengajuan', array_merge(['pengajuan' => $record->id], $query));
    }
}
