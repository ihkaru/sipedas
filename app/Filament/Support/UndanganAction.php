<?php

namespace App\Filament\Support;

use App\Models\Kegiatan;
use App\Services\Surat\AgendaSuratService;
use App\Services\Surat\UndanganDocumentService;
use App\Supports\Constants;
use Closure;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;
use InvalidArgumentException;

/**
 * Modal pembuatan & cetak ulang Surat Undangan resmi BPS + Daftar Peserta & Daftar Hadir.
 * Terhubung langsung ke Agenda Nomor Surat (`PerBPS 1/2023`, 0 migrasi DB).
 */
class UndanganAction
{
    public static function make(Closure $resolveKegiatan, Closure $canAccess): Action
    {
        return Action::make('buat_cetak_undangan')
            ->label('Buat / Cetak Undangan')
            ->icon('heroicon-o-envelope')
            ->color('gray')
            ->visible($canAccess)
            ->modalWidth('3xl')
            ->closeModalByClickingAway(false)
            ->modalSubmitActionLabel('Terbitkan Nomor & Cetak Undangan')
            ->modalHeading(fn (): string => 'Surat Undangan & Daftar Hadir — '.$resolveKegiatan()->nama)
            ->fillForm(function () use ($resolveKegiatan): array {
                /** @var Kegiatan $kegiatan */
                $kegiatan = $resolveKegiatan();
                $svc = app(UndanganDocumentService::class);
                $existing = $svc->findLatestUndangan($kegiatan);
                $meta = is_array($existing?->meta_json) ? $existing->meta_json : [];
                $kategori = (string) ($meta['undangan_kategori'] ?? $svc->detectDefaultKategori($kegiatan));
                $tglMulai = $meta['tgl_mulai'] ?? $kegiatan->tgl_awal_perjadin ?? now()->toDateString();
                $tglSuratDefault = $existing->tanggal_nomor
                    ?? Carbon::parse((string) $tglMulai)->subDays(2)->toDateString();

                return [
                    'kategori' => $kategori,
                    'perihal' => $existing->perihal ?? "Undangan {$kegiatan->nama}",
                    'tujuan' => $existing->tujuan ?? 'Daftar Peserta Terlampir',
                    'mode' => 'auto',
                    'tanggal_surat' => $tglSuratDefault,
                    'kode_unit' => $existing->kode_unit ?? config('satker.kode_surat', '61041'),
                    'kode_klasifikasi' => $existing->kode_klasifikasi ?? $svc->defaultKlasifikasiFor($kategori, (string) $kegiatan->nama),
                    'tgl_mulai' => $tglMulai,
                    'tgl_akhir' => $meta['tgl_akhir'] ?? $kegiatan->tgl_akhir_perjadin ?? $tglMulai,
                    'waktu' => $meta['waktu'] ?? '08.30 s.d. 16.00 WIB',
                    'tempat' => $meta['tempat'] ?? 'Aula '.config('satker.nama', 'BPS Kabupaten Mempawah'),
                    'tautan_daring' => $meta['tautan_daring'] ?? '',
                    'agenda' => $meta['agenda'] ?? $kegiatan->nama,
                    'pakaian' => $meta['pakaian'] ?? '',
                    'catatan' => $meta['catatan'] ?? '',
                    'penandatangan_mode' => $meta['penandatangan_mode'] ?? 'kepala',
                    'sertakan_daftar_peserta' => (bool) ($meta['sertakan_daftar_peserta'] ?? true),
                    'sertakan_daftar_hadir' => (bool) ($meta['sertakan_daftar_hadir'] ?? true),
                    'sesi_jadwal' => is_array($meta['sesi_jadwal'] ?? null) ? $meta['sesi_jadwal'] : [],
                ];
            })
            ->form(function () use ($resolveKegiatan): array {
                /** @var Kegiatan $kegiatan */
                $kegiatan = $resolveKegiatan();
                $existing = app(UndanganDocumentService::class)->findLatestUndangan($kegiatan);

                $fields = [];
                if ($existing !== null) {
                    $reprintUrl = route('keuangan.undangan.kegiatan', [
                        'kegiatan' => $kegiatan->id,
                        'nomor_surat_id' => $existing->id,
                    ]);
                    $fields[] = Forms\Components\Placeholder::make('existing_undangan_info')
                        ->label('Undangan Sebelumnya Tersimpan')
                        ->content(new HtmlString(
                            'Nomor <strong>'.e($existing->display_nomor).'</strong> sudah tercatat di Agenda Nomor Surat. '
                            .'<a href="'.e($reprintUrl).'" target="_blank" class="font-semibold text-primary-600 underline">Cetak Ulang PDF &rarr;</a>'
                            .' <span class="text-xs text-gray-500">(Atau isi ulang di bawah untuk menerbitkan nomor undangan baru.)</span>'
                        ))
                        ->columnSpanFull();
                }

                return array_merge($fields, [
                    Forms\Components\Select::make('kategori')
                        ->label('Jenis Acara Undangan')
                        ->options(UndanganDocumentService::KATEGORI_OPTIONS)
                        ->live()
                        ->afterStateUpdated(function (Set $set, ?string $state) use ($kegiatan): void {
                            if ($state) {
                                $set('kode_klasifikasi', app(UndanganDocumentService::class)->defaultKlasifikasiFor($state, (string) $kegiatan->nama));
                            }
                        })
                        ->required(),
                    Forms\Components\TextInput::make('perihal')
                        ->label('Perihal / Judul Surat')
                        ->required()
                        ->maxLength(255),
                    Forms\Components\TextInput::make('tujuan')
                        ->label('Tujuan Surat')
                        ->helperText('Biarkan "Daftar Peserta Terlampir" untuk internal/mitra, atau isi instansi/OPD untuk undangan eksternal.')
                        ->required()
                        ->maxLength(255),
                    Forms\Components\Select::make('mode')
                        ->label('Cara Penomoran')
                        ->options([
                            'auto' => 'Otomatis (Urut / Sisipan .1 bila tanggal lama)',
                            'manual' => 'Input Nomor Manual / Lama',
                        ])
                        ->live()
                        ->required(),
                    Forms\Components\TextInput::make('nomor_manual')
                        ->label('Nomor Urut Manual')
                        ->numeric()
                        ->visible(fn (Get $get): bool => $get('mode') === 'manual')
                        ->required(fn (Get $get): bool => $get('mode') === 'manual'),
                    Forms\Components\TextInput::make('nomor_formatted')
                        ->label('Nomor Lengkap Manual (Opsional)')
                        ->placeholder('Contoh: B-1201/61043/VS.220/2026')
                        ->visible(fn (Get $get): bool => $get('mode') === 'manual'),
                    Forms\Components\DatePicker::make('tanggal_surat')
                        ->label('Tanggal Surat')
                        ->live()
                        ->native(false)
                        ->required(),
                    Forms\Components\Select::make('kode_unit')
                        ->label('Unit Pengolah')
                        ->options((array) config('satker.unit_pengolah', ['61041' => 'Subbagian Umum / TU']))
                        ->required(),
                    Forms\Components\TextInput::make('kode_klasifikasi')
                        ->label('Kode Klasifikasi (PerBPS 1/2023)')
                        ->helperText('Umum 2026: VS.220 (Pelatihan Pendataan), VS.230 (Pengolahan), SS.330 (Rapat/Evaluasi), HM.310 (Pembinaan/Sosialisasi).')
                        ->required()
                        ->maxLength(20),
                    Forms\Components\TextInput::make('alasan_tanggal_mundur')
                        ->label('Alasan Tanggal Lama / Sisipan (Wajib bila backdate)')
                        ->placeholder('Contoh: Terlewat mencatat saat pelaksanaan / penyesuaian arsip')
                        ->visible(function (Get $get): bool {
                            $tgl = $get('tanggal_surat');
                            if (empty($tgl)) {
                                return false;
                            }

                            return app(AgendaSuratService::class)
                                ->evaluateDateCompliance(Constants::JENIS_NOMOR_SURAT_KELUAR, Carbon::parse((string) $tgl), false)['requires_reason'];
                        })
                        ->required(function (Get $get): bool {
                            $tgl = $get('tanggal_surat');
                            if (empty($tgl)) {
                                return false;
                            }

                            return app(AgendaSuratService::class)
                                ->evaluateDateCompliance(Constants::JENIS_NOMOR_SURAT_KELUAR, Carbon::parse((string) $tgl), false)['requires_reason'];
                        })
                        ->columnSpanFull(),
                    Forms\Components\DatePicker::make('tgl_mulai')
                        ->label('Tanggal Mulai Acara')
                        ->native(false)
                        ->required(),
                    Forms\Components\DatePicker::make('tgl_akhir')
                        ->label('Tanggal Selesai Acara')
                        ->native(false)
                        ->afterOrEqual('tgl_mulai')
                        ->required(),
                    Forms\Components\TextInput::make('waktu')
                        ->label('Waktu Pelaksanaan')
                        ->required(),
                    Forms\Components\TextInput::make('tempat')
                        ->label('Tempat / Lokasi')
                        ->required(),
                    Forms\Components\TextInput::make('tautan_daring')
                        ->label('Tautan Zoom / Daring (Opsional)')
                        ->placeholder('Kosongkan bila tatap muka'),
                    Forms\Components\Textarea::make('agenda')
                        ->label('Agenda')
                        ->rows(2)
                        ->required()
                        ->columnSpanFull(),
                    Forms\Components\TextInput::make('pakaian')
                        ->label('Pakaian / Perlengkapan (Opsional)')
                        ->placeholder('Contoh: Membawa laptop / HP Android'),
                    Forms\Components\TextInput::make('catatan')
                        ->label('Catatan Tambahan (Opsional)'),
                    Forms\Components\Select::make('penandatangan_mode')
                        ->label('Penandatangan')
                        ->options([
                            'kepala' => 'Kepala BPS (Default Resmi)',
                            'pj' => 'Penanggung Jawab Kegiatan',
                        ])
                        ->required(),
                    Forms\Components\Repeater::make('sesi_jadwal')
                        ->label('Jadwal Bertahap / Campuran (Opsional: MOOC, Synchronous/Zoom, Offline)')
                        ->helperText('Kosongkan bila hanya 1 sesi. Untuk pelatihan campuran (mis. MOOC tanggal A–B, Zoom tanggal C, Offline ruang rapat tanggal D–E), tambahkan per tahap. Daftar Hadir otomatis memakai tanggal & tempat sesi Offline.')
                        ->defaultItems(0)
                        ->addActionLabel('+ Tambah Sesi / Tahap')
                        ->columns(3)
                        ->schema([
                            Forms\Components\TextInput::make('nama_sesi')
                                ->label('Nama Sesi / Tahap')
                                ->placeholder('Contoh: Pembelajaran Mandiri / Tatap Muka')
                                ->required(),
                            Forms\Components\Select::make('metode')
                                ->label('Metode')
                                ->options(UndanganDocumentService::METODE_OPTIONS)
                                ->default('offline')
                                ->required(),
                            Forms\Components\TextInput::make('jp_catatan')
                                ->label('JP / Keterangan')
                                ->placeholder('Mis. 3 JP / Ada Translok'),
                            Forms\Components\DatePicker::make('tgl_mulai')
                                ->label('Mulai')
                                ->native(false)
                                ->required(),
                            Forms\Components\DatePicker::make('tgl_akhir')
                                ->label('Selesai')
                                ->native(false)
                                ->afterOrEqual('tgl_mulai')
                                ->required(),
                            Forms\Components\TextInput::make('waktu')
                                ->label('Waktu')
                                ->placeholder('Mandiri / 08.30–16.00 WIB'),
                            Forms\Components\TextInput::make('tempat_media')
                                ->label('Tempat / Platform / Media')
                                ->placeholder('GOJAGS / Zoom / Ruang Rapat BPS')
                                ->columnSpanFull(),
                        ])
                        ->columnSpanFull(),
                    Forms\Components\Checkbox::make('sertakan_daftar_peserta')
                        ->label('Sertakan Lampiran Daftar Peserta Terundang')
                        ->default(true),
                    Forms\Components\Checkbox::make('sertakan_daftar_hadir')
                        ->label('Sertakan Lampiran Daftar Hadir Kosong (siap TTD untuk SPJ)')
                        ->default(true),
                ]);
            })
            ->action(function (array $data) use ($resolveKegiatan): void {
                /** @var Kegiatan $kegiatan */
                $kegiatan = $resolveKegiatan();
                try {
                    $surat = app(UndanganDocumentService::class)->issueUndangan($kegiatan, $data, auth()->id());
                } catch (InvalidArgumentException $e) {
                    Notification::make()
                        ->danger()
                        ->title('Gagal menerbitkan undangan')
                        ->body($e->getMessage())
                        ->persistent()
                        ->send();

                    return;
                }

                $url = route('keuangan.undangan.kegiatan', [
                    'kegiatan' => $kegiatan->id,
                    'nomor_surat_id' => $surat->id,
                ]);

                Notification::make()
                    ->success()
                    ->title('Nomor Undangan Diterbitkan')
                    ->body("Nomor {$surat->display_nomor} tercatat di Agenda Nomor Surat dan siap dicetak beserta lampiran.")
                    ->persistent()
                    ->actions([
                        Action::make('cetak_undangan_pdf')
                            ->label('Buka PDF Undangan')
                            ->url($url, shouldOpenInNewTab: true),
                    ])
                    ->send();
            });
    }
}
