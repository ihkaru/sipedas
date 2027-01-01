<?php

namespace App\Filament\Pages;

use App\Models\FieldPhoto;
use App\Models\LaporanPerjadin;
use App\Models\Penugasan;
use App\Models\PresetRutePerjadin;
use App\Services\AIService;
use App\Services\FieldPhotoService;
use App\Services\PerjadinDeadlineService;
use App\Supports\Constants;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\WithFileUploads;
use Exception;

class LaporanPerjadinPage extends Page
{
    use WithFileUploads;

    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-document-text';
    protected static ?string $title = 'Laporan Perjalanan Dinas';
    protected static bool $shouldRegisterNavigation = false;
    protected static ?string $slug = 'laporan-perjadin/{penugasanId?}';
    protected string $view = 'filament.pages.laporan-perjadin-page';

    public static function canAccess(): bool
    {
        return true;
    }

    // Form inputs and selection state
    public ?int $selectedSuratTugasId = null;
    public ?string $selectedPelaksanaNip = null;
    public string $tanggalLaporan;
    public string $kegiatanNama = '';
    public string $nomorSuratTugas = '';
    public string $nomorSpd = '';
    public string $modaTransportasi = 'Kendaraan Pribadi';
    public string $daerahDikunjungi = '';
    public array $kecamatanOptions = [];
    public array $desaSuggestions = [];
    public ?string $kantorCamatKoordinat = null;
    public bool $isLevelKabupaten = false;
    public string $modeLaporan = 'harian'; // 'harian' (Default) or 'periodik'
    public ?string $minDate = null;
    public ?string $maxDate = null;
    public ?string $periodeStr = '';

    // Standard Itinerary Preset for the detected Kecamatan
    public array $presetSteps = [];

    // Dynamic daily items with Sequential Stops (Titik Singgah Berurutan)
    public array $harian = [];
    public array $photos = []; // Holds temp file uploads per day index

    // Periodic items
    public array $periodikData = [
        'cakupan_wilayah' => '',
        'uraian_draft' => '',
        'kendala' => '',
        'titik_kegiatan' => [
            ['nama_titik' => 'Titik Utama / Posko', 'koordinat' => '', 'uraian' => '', 'foto' => []]
        ],
        'foto' => [],
    ];
    public array $periodikPhotos = [];

    // Dropdown list options
    public array $suratTugasOptions = [];
    public array $pelaksanaOptions = [];

    // State parameters
    public bool $isGenerating = false;
    public bool $isGenerated = false;
    public bool $isEditing = false;
    public bool $hasSaved = false;
    public bool $hasDraft = false;
    public ?string $draftSavedAt = null;
    public ?string $errorMessage = null;

    // Transisi PWA & optimistic concurrency guard (anti silent overwrite dari edit HP)
    public ?string $loadedUpdatedAt = null;
    public bool $hasVersionConflict = false;
    public ?string $conflictUpdatedAt = null;
    /** @var array<int, string> */
    public array $removedPhotoPaths = [];
    /** @var array<int, array{url: string, path: string, time_label: string|null, coords: string|null, caption: string|null}> */
    public array $pwaPhotos = [];

    // Kepatuhan tenggat 1 bulan & SPTJM keterlambatan
    /** @var array<string, mixed> */
    public array $deadlineEval = [];
    public string $alasanKeterlambatan = '';
    public mixed $sptjmUpload = null;
    public ?string $sptjmFilePath = null;
    public bool $canApproveDispensasi = false;

    // The generated AI report layout (5-column official BPS standard format)
    public array $reportData = [
        'dasar_pelaksanaan' => '',
        'moda_transportasi' => '',
        'daerah_dikunjungi' => '',
        'tabel_kegiatan' => [],
        'ringkasan' => '',
        'kesimpulan' => '',
        'tindak_lanjut' => '',
    ];

    public function getPenugasan(): ?Penugasan
    {
        if (!$this->selectedSuratTugasId || !$this->selectedPelaksanaNip) {
            return null;
        }

        return Penugasan::where('surat_tugas_id', $this->selectedSuratTugasId)
            ->where('nip', $this->selectedPelaksanaNip)
            ->with(['kegiatan', 'laporanPerjadin', 'pegawai', 'suratTugas', 'tujuanSuratTugas'])
            ->first();
    }

    public function mount(?int $penugasanId = null): void
    {
        $this->tanggalLaporan = now()->toDateString();
        $this->kecamatanOptions = PresetRutePerjadin::getAllKecamatanOptions();
        $this->loadSuratTugasOptions();

        if ($penugasanId) {
            $penugasan = Penugasan::find($penugasanId);
            if ($penugasan) {
                $this->selectedSuratTugasId = $penugasan->surat_tugas_id;
                $this->loadPelaksanaOptions();
                $this->selectedPelaksanaNip = $penugasan->nip;
                $this->loadPenugasanData();
            }
        }
    }

    protected function loadSuratTugasOptions(): void
    {
        $user = auth()->user();
        $isAdmin = $user?->hasAnyRole(['super_admin', 'operator_umum', 'kepala_satker', 'ppk', 'ppspm', 'bendahara']) ?? false;

        $query = Penugasan::whereNotNull('surat_tugas_id')
            ->whereHas('riwayatPengajuan', function ($q) {
                $q->whereIn('status', [
                    Constants::STATUS_PENGAJUAN_DISETUJUI,
                    Constants::STATUS_PENGAJUAN_DICETAK,
                    Constants::STATUS_PENGAJUAN_DIKUMPULKAN,
                    Constants::STATUS_PENGAJUAN_DICAIRKAN,
                ]);
            });

        if (!$isAdmin) {
            $userNip = $user?->pegawai?->nip;
            $query->where(function ($q) use ($userNip) {
                $q->where('nip', $userNip)
                  ->orWhere('nip_pengaju', $userNip);
            });
        }

        $this->suratTugasOptions = $query
            ->with(['kegiatan', 'suratTugas', 'suratPerjadin'])
            ->get()
            ->groupBy('surat_tugas_id')
            ->mapWithKeys(function ($group) {
                $first = $group->first();
                $nomorST = $first->suratTugas?->nomor_surat_tugas ?? ($first->suratTugas?->nomor ? "B-{$first->suratTugas->nomor}" : 'Draft/Belum Ada Nomor');
                $nomorSPD = $first->suratPerjadin?->nomor_surat_perjadin ? " (SPD: {$first->suratPerjadin->nomor_surat_perjadin})" : '';
                $label = "ST: {$nomorST}{$nomorSPD} - {$first->kegiatan?->nama} (" . Carbon::parse($first->tgl_mulai_tugas)->format('d M') . " s.d " . Carbon::parse($first->tgl_akhir_tugas)->format('d M Y') . ")";
                return [$first->surat_tugas_id => $label];
            })
            ->toArray();
    }

    public function updatedSelectedSuratTugasId($value): void
    {
        $this->selectedPelaksanaNip = null;
        $this->isGenerated = false;
        $this->isEditing = false;
        $this->hasSaved = false;
        $this->hasDraft = false;
        $this->draftSavedAt = null;
        $this->loadedUpdatedAt = null;
        $this->hasVersionConflict = false;
        $this->conflictUpdatedAt = null;
        $this->removedPhotoPaths = [];
        $this->pwaPhotos = [];
        $this->deadlineEval = [];
        $this->alasanKeterlambatan = '';
        $this->sptjmUpload = null;
        $this->sptjmFilePath = null;
        $this->canApproveDispensasi = false;
        $this->harian = [];
        $this->photos = [];
        $this->periodikPhotos = [];
        $this->kegiatanNama = '';
        $this->nomorSuratTugas = '';
        $this->nomorSpd = '';
        $this->modaTransportasi = 'Kendaraan Pribadi';
        $this->daerahDikunjungi = '';

        if ($value) {
            $this->loadPelaksanaOptions();
            if (count($this->pelaksanaOptions) === 1) {
                $this->selectedPelaksanaNip = array_key_first($this->pelaksanaOptions);
                $this->loadPenugasanData();
            }
        } else {
            $this->pelaksanaOptions = [];
        }
    }

    protected function loadPelaksanaOptions(): void
    {
        if (!$this->selectedSuratTugasId) {
            $this->pelaksanaOptions = [];
            return;
        }

        $this->pelaksanaOptions = Penugasan::where('surat_tugas_id', $this->selectedSuratTugasId)
            ->with('pegawai')
            ->get()
            ->mapWithKeys(function ($p) {
                $name = $p->pegawai?->nama ?? $p->nip;
                return [$p->nip => "{$name} (NIP. {$p->nip})"];
            })
            ->toArray();
    }

    public function updatedSelectedPelaksanaNip($value): void
    {
        $this->isGenerated = false;
        $this->isEditing = false;
        $this->hasSaved = false;
        $this->hasDraft = false;
        $this->draftSavedAt = null;
        $this->loadedUpdatedAt = null;
        $this->hasVersionConflict = false;
        $this->conflictUpdatedAt = null;
        $this->removedPhotoPaths = [];
        $this->pwaPhotos = [];
        $this->deadlineEval = [];
        $this->alasanKeterlambatan = '';
        $this->sptjmUpload = null;
        $this->sptjmFilePath = null;
        $this->canApproveDispensasi = false;
        $this->harian = [];
        $this->photos = [];
        $this->periodikPhotos = [];

        if ($value) {
            $this->loadPenugasanData();
        }
    }

    public function setModeLaporan(string $mode): void
    {
        $this->modeLaporan = $mode;
    }

    public function updatedDaerahDikunjungi($value): void
    {
        $this->applyKecamatanPreset($value, updateExistingStops: true);
    }

    /**
     * Apply or switch the active Kecamatan route template, updating coordinates, camat stop, and daily hours.
     */
    public function applyKecamatanPreset(?string $targetKecamatan = null, bool $updateExistingStops = true): void
    {
        if ($targetKecamatan) {
            $this->daerahDikunjungi = $targetKecamatan;
        }

        if (empty($this->daerahDikunjungi)) {
            $this->daerahDikunjungi = 'Kecamatan Mempawah Hilir';
        }

        $presetModel = PresetRutePerjadin::getPresetForKecamatan($this->daerahDikunjungi);
        $this->presetSteps = PresetRutePerjadin::getStepsForKecamatan($this->daerahDikunjungi, $this->minDate);
        $this->desaSuggestions = PresetRutePerjadin::getDesaListForKecamatan($this->daerahDikunjungi);
        $this->kantorCamatKoordinat = $presetModel ? $presetModel->kantor_camat_koordinat : '0.354167, 108.961111';

        $camatName = $presetModel ? $presetModel->kantor_camat_nama : 'Kantor Camat (Visum SPPD & Koordinasi)';
        $camatCoord = $presetModel ? $presetModel->kantor_camat_koordinat : '';

        if ($updateExistingStops && !empty($this->harian)) {
            foreach ($this->harian as $idx => &$day) {
                $date = $day['tanggal'] ?? $this->minDate;
                $dayPresets = PresetRutePerjadin::getStepsForKecamatan($this->daerahDikunjungi, $date);
                $startTime = !empty($dayPresets[0]['waktu']) ? explode('-', $dayPresets[0]['waktu'])[0] : '08.00';
                $endTime = !empty($dayPresets[5]['waktu']) ? explode('-', $dayPresets[5]['waktu'])[1] : '15.15';

                $day['waktu_mulai'] = trim($startTime);
                $day['waktu_selesai'] = trim($endTime);

                // Update Stop 1 (Kantor Camat & Visum SPPD)
                if (!empty($day['titik_kegiatan'])) {
                    $day['titik_kegiatan'][0]['kategori'] = 'kantor_camat';
                    $day['titik_kegiatan'][0]['nama_titik'] = $camatName . ' (Visum SPPD)';
                    $day['titik_kegiatan'][0]['koordinat'] = $camatCoord;
                    $day['titik_kegiatan'][0]['uraian'] = "Perjalanan menuju {$camatName} untuk koordinasi pelaksanaan tugas dan penandatanganan/cap visum SPPD.";
                }
            }
            unset($day);
        }

        if ($this->modeLaporan === 'periodik') {
            $this->periodikData['cakupan_wilayah'] = $this->daerahDikunjungi;
            if (!empty($this->periodikData['titik_kegiatan'])) {
                $this->periodikData['titik_kegiatan'][0]['nama_titik'] = $camatName . ' (Posko / Visum)';
                $this->periodikData['titik_kegiatan'][0]['koordinat'] = $camatCoord;
            }
        }

        $formattedName = $presetModel?->nama_kecamatan ? 'Kecamatan ' . \Illuminate\Support\Str::title(strtolower($presetModel->nama_kecamatan)) : $this->daerahDikunjungi;

        Notification::make()
            ->title("Template Rute {$formattedName} Diterapkan")
            ->body("Titik 1 (Kantor Camat & Visum), koordinat, serta jam dinas disesuaikan.")
            ->success()
            ->send();
    }

    /**
     * Quick-insert a suggested village name into a stop's title.
     */
    public function setSpotDesa(int $dayIndex, int $spotIndex, string $desaName, bool $isPeriodic = false): void
    {
        $spotNumber = $spotIndex;
        $label = "{$desaName} (Sampel {$spotNumber})";

        if ($isPeriodic) {
            if (isset($this->periodikData['titik_kegiatan'][$spotIndex])) {
                $this->periodikData['titik_kegiatan'][$spotIndex]['nama_titik'] = $label;
            }
        } else {
            if (isset($this->harian[$dayIndex]['titik_kegiatan'][$spotIndex])) {
                $this->harian[$dayIndex]['titik_kegiatan'][$spotIndex]['nama_titik'] = $label;
            }
        }

        Notification::make()
            ->title("Lokasi Diisi: {$desaName}")
            ->success()
            ->duration(1800)
            ->send();
    }

    /**
     * Apply a specific Kecamatan route preset to a single day (useful for multi-day regency-wide assignments).
     */
    public function applyPresetToSpecificDay(int $dayIndex, string $kecamatanName): void
    {
        if (!isset($this->harian[$dayIndex]) || empty($kecamatanName)) {
            return;
        }

        $presetModel = PresetRutePerjadin::getPresetForKecamatan($kecamatanName);
        $date = $this->harian[$dayIndex]['tanggal'] ?? $this->minDate;
        $dayPresets = PresetRutePerjadin::getStepsForKecamatan($kecamatanName, $date);

        $startTime = !empty($dayPresets[0]['waktu']) ? explode('-', $dayPresets[0]['waktu'])[0] : '08.00';
        $endTime = !empty($dayPresets[5]['waktu']) ? explode('-', $dayPresets[5]['waktu'])[1] : '15.15';

        $this->harian[$dayIndex]['waktu_mulai'] = trim($startTime);
        $this->harian[$dayIndex]['waktu_selesai'] = trim($endTime);

        $camatName = $presetModel ? $presetModel->kantor_camat_nama : 'Kantor Camat (Visum SPPD)';
        $camatCoord = $presetModel ? $presetModel->kantor_camat_koordinat : '';

        if (!empty($this->harian[$dayIndex]['titik_kegiatan'])) {
            $this->harian[$dayIndex]['titik_kegiatan'][0]['kategori'] = 'kantor_camat';
            $this->harian[$dayIndex]['titik_kegiatan'][0]['nama_titik'] = $camatName . ' (Visum SPPD)';
            $this->harian[$dayIndex]['titik_kegiatan'][0]['koordinat'] = $camatCoord;
            $this->harian[$dayIndex]['titik_kegiatan'][0]['uraian'] = "Perjalanan menuju {$camatName} untuk koordinasi pelaksanaan tugas dan penandatanganan/cap visum SPPD.";
        }

        $formattedName = $presetModel?->nama_kecamatan ? 'Kecamatan ' . \Illuminate\Support\Str::title(strtolower($presetModel->nama_kecamatan)) : $kecamatanName;

        Notification::make()
            ->title("Rute Hari Ke-" . ($dayIndex + 1) . ": {$formattedName}")
            ->body("Titik 1 (Kantor Camat & Visum) dan jam dinas disesuaikan.")
            ->success()
            ->send();
    }

    /**
     * Add a dynamic day entry with Smart Sequential Stops.
     */
    public function addHarian(?string $date = null): void
    {
        $nextDate = $date;
        if (!$nextDate) {
            if (!empty($this->harian)) {
                $lastDate = end($this->harian)['tanggal'];
                $candidate = Carbon::parse($lastDate)->addDay();
                if ($this->maxDate && $candidate->gt(Carbon::parse($this->maxDate))) {
                    $nextDate = $this->maxDate;
                } else {
                    $nextDate = $candidate->toDateString();
                }
            } else {
                $nextDate = $this->minDate ?? now()->toDateString();
            }
        }

        $presetModel = PresetRutePerjadin::getPresetForKecamatan($this->daerahDikunjungi);
        $dayPresets = PresetRutePerjadin::getStepsForKecamatan($this->daerahDikunjungi, $nextDate);
        $startTime = !empty($dayPresets[0]['waktu']) ? explode('-', $dayPresets[0]['waktu'])[0] : '08.00';
        $endTime = !empty($dayPresets[5]['waktu']) ? explode('-', $dayPresets[5]['waktu'])[1] : '15.15';

        $camatName = $presetModel ? $presetModel->kantor_camat_nama : 'Kantor Camat (Visum SPPD & Koordinasi)';
        $camatCoord = $presetModel ? $presetModel->kantor_camat_koordinat : '';

        $this->harian[] = [
            'tanggal' => $nextDate,
            'waktu_mulai' => trim($startTime),
            'waktu_selesai' => trim($endTime),
            'titik_kegiatan' => [
                [
                    'kategori' => 'kantor_camat',
                    'nama_titik' => $camatName . ' (Visum SPPD)',
                    'koordinat' => $camatCoord,
                    'uraian' => "Perjalanan menuju {$camatName} untuk koordinasi pelaksanaan tugas dan penandatanganan/cap visum SPPD.",
                    'kendala' => '',
                    'foto' => [],
                ],
                [
                    'kategori' => 'lapangan',
                    'nama_titik' => '',
                    'koordinat' => '',
                    'uraian' => '',
                    'kendala' => '',
                    'foto' => [],
                ],
            ],
            'gunakan_timestamp' => true,
        ];
    }

    public function removeHarian(int $index): void
    {
        if (count($this->harian) <= 1) {
            Notification::make()
                ->title('Minimal harus ada 1 tanggal kegiatan')
                ->warning()
                ->send();
            return;
        }

        unset($this->harian[$index]);
        $this->harian = array_values($this->harian);
    }

    /**
     * Add a sequential stop / activity spot to a specific date.
     */
    public function addTitikKegiatan(int $dayIndex): void
    {
        $spotNumber = count($this->harian[$dayIndex]['titik_kegiatan'] ?? []) + 1;
        $this->harian[$dayIndex]['titik_kegiatan'][] = [
            'kategori' => 'lapangan',
            'nama_titik' => '',
            'koordinat' => '',
            'uraian' => '',
            'kendala' => '',
            'foto' => [],
        ];
    }

    /**
     * Remove a stop from a specific date.
     */
    public function removeTitikKegiatan(int $dayIndex, int $spotIndex): void
    {
        if (count($this->harian[$dayIndex]['titik_kegiatan'] ?? []) <= 1) {
            Notification::make()
                ->title('Minimal harus ada 1 titik kegiatan')
                ->warning()
                ->send();
            return;
        }
        unset($this->harian[$dayIndex]['titik_kegiatan'][$spotIndex]);
        $this->harian[$dayIndex]['titik_kegiatan'] = array_values($this->harian[$dayIndex]['titik_kegiatan']);
    }

    /**
     * Quick action to load workdays only (Mon - Fri).
     */
    public function loadWorkdaysOnly(): void
    {
        if (!$this->minDate || !$this->maxDate) {
            return;
        }

        $start = Carbon::parse($this->minDate);
        $end = Carbon::parse($this->maxDate);

        $this->harian = [];

        for ($date = $start->copy(); $date->lte($end); $date->addDay()) {
            if (!$date->isWeekend()) {
                $this->addHarian($date->toDateString());
            }
        }

        if (empty($this->harian)) {
            $this->addHarian($this->minDate);
        }

        Notification::make()
            ->title('Berhasil memuat ' . count($this->harian) . ' hari kerja')
            ->success()
            ->send();
    }

    /**
     * Get the official assignment region for the header (Wilayah Tugas).
     */
    public function getWilayahTugasLabel(): string
    {
        $penugasan = $this->getPenugasan();
        if ($penugasan && !empty($penugasan->tujuan_penugasan)) {
            return $penugasan->tujuan_penugasan;
        }

        return $this->daerahDikunjungi ?: 'Kabupaten Mempawah';
    }

    /**
     * Get the summary of actual regions/kecamatans visited across all days in this report.
     */
    public function getSummaryDaerahDikunjungi(): string
    {
        if ($this->modeLaporan === 'periodik') {
            return $this->periodikData['cakupan_wilayah'] ?: $this->daerahDikunjungi;
        }

        $kecamatanSet = [];
        foreach ($this->harian as $day) {
            $spot1 = $day['titik_kegiatan'][0]['nama_titik'] ?? '';
            $matched = PresetRutePerjadin::getPresetForKecamatan($spot1);
            if ($matched) {
                $formatted = 'Kecamatan ' . \Illuminate\Support\Str::title(strtolower($matched->nama_kecamatan));
                $kecamatanSet[$formatted] = true;
            } else {
                foreach ($day['titik_kegiatan'] ?? [] as $spot) {
                    $m = PresetRutePerjadin::getPresetForKecamatan($spot['nama_titik'] ?? '');
                    if ($m) {
                        $formatted = 'Kecamatan ' . \Illuminate\Support\Str::title(strtolower($m->nama_kecamatan));
                        $kecamatanSet[$formatted] = true;
                    }
                }
            }
        }

        if (!empty($kecamatanSet)) {
            return implode(', ', array_keys($kecamatanSet));
        }

        return $this->daerahDikunjungi ?: 'Kecamatan Mempawah Hilir';
    }

    /**
     * Load core assignment data and existing reports if they exist.
     */
    protected function loadPenugasanData(): void
    {
        if (!$this->selectedSuratTugasId || !$this->selectedPelaksanaNip) {
            return;
        }

        $penugasan = $this->getPenugasan();

        if (!$penugasan) {
            return;
        }

        $this->kegiatanNama = $penugasan->kegiatan?->nama ?? '';
        $this->nomorSuratTugas = $penugasan->suratTugas?->nomor_surat_tugas ?? ($penugasan->suratTugas?->nomor ? "B-{$penugasan->suratTugas->nomor}" : '-');
        $this->nomorSpd = $penugasan->suratPerjadin?->nomor_surat_perjadin ?? ($penugasan->suratPerjadin?->nomor ? "{$penugasan->suratPerjadin->nomor}/SPD" : ($penugasan->jenis_surat_tugas === Constants::NON_SPPD ? 'Non-SPPD' : '-'));
        $this->modaTransportasi = $penugasan->jenis_transportasi ?? 'Kendaraan Pribadi';
        
        $this->kecamatanOptions = PresetRutePerjadin::getAllKecamatanOptions();
        $tujuanRaw = $penugasan->tujuan_penugasan ?: 'Kecamatan Mempawah Timur';
        
        $this->isLevelKabupaten = (
            $penugasan->level_tujuan_penugasan === Constants::LEVEL_PENUGASAN_KABUPATEN_KOTA ||
            $penugasan->level_tujuan_penugasan === Constants::LEVEL_PENUGASAN_TANPA_LOKASI ||
            str_contains(strtoupper($tujuanRaw), 'KABUPATEN MEMPAWAH') ||
            str_contains(strtoupper($tujuanRaw), 'KAB. MEMPAWAH') ||
            trim(strtoupper($tujuanRaw)) === 'MEMPAWAH' ||
            trim(strtoupper($tujuanRaw)) === 'KABUPATEN'
        );

        $matchedPreset = PresetRutePerjadin::getPresetForKecamatan($tujuanRaw);
        if ($matchedPreset && !$this->isLevelKabupaten) {
            $this->daerahDikunjungi = 'Kecamatan ' . \Illuminate\Support\Str::title(strtolower($matchedPreset->nama_kecamatan));
            $this->kantorCamatKoordinat = $matchedPreset->kantor_camat_koordinat;
        } else {
            if (empty($this->daerahDikunjungi) || $this->daerahDikunjungi === 'Kabupaten Mempawah') {
                $this->daerahDikunjungi = 'Kecamatan Mempawah Hilir';
            }
            $presetModel = PresetRutePerjadin::getPresetForKecamatan($this->daerahDikunjungi);
            $this->kantorCamatKoordinat = $presetModel ? $presetModel->kantor_camat_koordinat : '0.354167, 108.961111';
        }
        
        $this->minDate = Carbon::parse($penugasan->tgl_mulai_tugas)->toDateString();
        $this->maxDate = Carbon::parse($penugasan->tgl_akhir_tugas)->toDateString();
        $this->periodeStr = Carbon::parse($this->minDate)->translatedFormat('d F Y') . ' s.d ' . Carbon::parse($this->maxDate)->translatedFormat('d F Y');

        $this->presetSteps = PresetRutePerjadin::getStepsForKecamatan($this->daerahDikunjungi, $this->minDate);
        $this->desaSuggestions = PresetRutePerjadin::getDesaListForKecamatan($this->daerahDikunjungi);
        $this->removedPhotoPaths = [];
        $this->hasVersionConflict = false;
        $this->conflictUpdatedAt = null;
        $this->syncDeadlineState($penugasan);

        // If report already exists in database
        if ($penugasan->laporanPerjadin) {
            $laporan = $penugasan->laporanPerjadin;
            $this->loadedUpdatedAt = $laporan->updated_at?->toIso8601String();
            $this->tanggalLaporan = $laporan->tanggal_laporan->toDateString();
            
            $isiKegiatan = $laporan->isi_kegiatan ?? [];
            if (isset($isiKegiatan['mode_laporan']) && $isiKegiatan['mode_laporan'] === 'periodik') {
                $this->modeLaporan = 'periodik';
                $this->periodikData = $isiKegiatan['data'] ?? [
                    'cakupan_wilayah' => $this->daerahDikunjungi,
                    'uraian_draft' => '',
                    'kendala' => '',
                    'titik_kegiatan' => [
                        ['nama_titik' => 'Titik Utama / Posko', 'koordinat' => '', 'uraian' => '', 'foto' => []]
                    ],
                    'foto' => [],
                ];
            } else {
                $this->modeLaporan = 'harian';
                if (isset($isiKegiatan['items']) && is_array($isiKegiatan['items'])) {
                    $rawItems = $isiKegiatan['items'];
                } elseif (is_array($isiKegiatan) && !isset($isiKegiatan['mode_laporan']) && !isset($isiKegiatan['foto_metadata']) && !isset($isiKegiatan['data'])) {
                    $rawItems = $isiKegiatan;
                } else {
                    $rawItems = [];
                }
                $rawItems = array_values(array_filter($rawItems, 'is_array'));

                // Ensure backward compatibility with titik_kegiatan
                $this->harian = array_map(function ($item) {
                    if (!isset($item['titik_kegiatan']) || !is_array($item['titik_kegiatan'])) {
                        $spots = [];
                        if (!empty($item['koordinat_list']) && is_array($item['koordinat_list'])) {
                            foreach ($item['koordinat_list'] as $s) {
                                $spots[] = [
                                    'kategori' => 'lapangan',
                                    'nama_titik' => is_array($s) ? ($s['label'] ?? 'Lokasi Sampel') : 'Lokasi Sampel',
                                    'koordinat' => is_array($s) ? ($s['coords'] ?? '') : (string) $s,
                                    'uraian' => $item['uraian_draft'] ?? '',
                                    'kendala' => $item['kendala'] ?? '',
                                    'foto' => $item['foto'] ?? [],
                                ];
                            }
                        } else {
                            $presetModel = PresetRutePerjadin::getPresetForKecamatan($this->daerahDikunjungi);
                            $camatName = $presetModel ? $presetModel->kantor_camat_nama : 'Kantor Camat (Visum SPPD & Koordinasi)';
                            $camatCoord = !empty($item['koordinat']) ? $item['koordinat'] : ($presetModel ? $presetModel->kantor_camat_koordinat : '');

                            $spots[] = [
                                'kategori' => 'kantor_camat',
                                'nama_titik' => $camatName . ' (Visum SPPD)',
                                'koordinat' => $camatCoord,
                                'uraian' => "Perjalanan menuju {$camatName} untuk koordinasi pelaksanaan tugas dan penandatanganan/cap visum SPPD.",
                                'kendala' => '',
                                'foto' => [],
                            ];
                            $spots[] = [
                                'kategori' => 'lapangan',
                                'nama_titik' => '',
                                'koordinat' => '',
                                'uraian' => $item['uraian_draft'] ?? '',
                                'kendala' => $item['kendala'] ?? '',
                                'foto' => $item['foto'] ?? [],
                            ];
                        }
                        $item['titik_kegiatan'] = $spots;
                    }
                    return $item;
                }, $rawItems);

                if (empty($this->harian)) {
                    $diffDays = Carbon::parse($this->minDate)->diffInDays(Carbon::parse($this->maxDate)) + 1;
                    if ($diffDays <= 5) {
                        $dates = Penugasan::generateDateRange(
                            Carbon::parse($this->minDate),
                            Carbon::parse($this->maxDate)
                        );
                        foreach ($dates as $date) {
                            $this->addHarian($date);
                        }
                    } else {
                        $this->addHarian($this->minDate);
                    }
                }
            }

            $this->reportData = $laporan->hasil_kegiatan ?? [
                'dasar_pelaksanaan' => $this->nomorSuratTugas,
                'moda_transportasi' => $this->modaTransportasi,
                'daerah_dikunjungi' => $this->daerahDikunjungi,
                'tabel_kegiatan' => [],
                'ringkasan' => '',
                'kesimpulan' => '',
                'tindak_lanjut' => '',
            ];

            if (!empty($this->reportData['tabel_kegiatan']) || !empty($this->reportData['uraian_kegiatan_polished'])) {
                $this->isGenerated = true;
                $this->hasSaved = true;
                $this->hasDraft = false;
            } else {
                $this->isGenerated = false;
                $this->hasDraft = true;
                $this->draftSavedAt = $laporan->updated_at ? $laporan->updated_at->translatedFormat('d F Y, H:i') . ' WIB' : null;
            }
            $this->syncPwaPhotos($penugasan);
            return;
        }

        // Initialize default days for Mode 1
        $this->modeLaporan = 'harian';
        $diffDays = Carbon::parse($this->minDate)->diffInDays(Carbon::parse($this->maxDate)) + 1;

        $this->harian = [];

        if ($diffDays <= 5) {
            $dates = Penugasan::generateDateRange(
                Carbon::parse($this->minDate),
                Carbon::parse($this->maxDate)
            );
            foreach ($dates as $date) {
                $this->addHarian($date);
            }
        } else {
            $this->addHarian($this->minDate);
        }

        $this->syncPwaPhotos($penugasan);
    }

    /**
     * Save draft directly while in the field without triggering AI.
     */
    public function saveDraftOnly(bool $silent = false, bool $force = false): void
    {
        $penugasan = $this->getPenugasan();
        if (!$penugasan) {
            return;
        }

        if ($this->checkVersionConflict($penugasan, $force)) {
            return;
        }

        $allPhotos = [];

        if ($this->modeLaporan === 'periodik') {
            $periodikSavedPhotos = $this->periodikData['foto'] ?? [];
            if (!empty($this->periodikPhotos)) {
                foreach ($this->periodikPhotos as $uploadedFile) {
                    $path = $uploadedFile->store('laporan-perjadin', 'public');
                    $periodikSavedPhotos[] = $path;
                    $allPhotos[] = $path;
                }
            }
            $this->periodikData['foto'] = array_values(array_unique($periodikSavedPhotos));
            $this->periodikPhotos = [];
            $allPhotos = $this->periodikData['foto'];

            $savedIsiKegiatan = [
                'mode_laporan' => 'periodik',
                'data' => $this->periodikData,
            ];
        } else {
            $savedIsiKegiatan = [
                'mode_laporan' => 'harian',
                'items' => $this->harian,
            ];

            foreach ($this->harian as $day) {
                foreach ($day['titik_kegiatan'] ?? [] as $spot) {
                    if (!empty($spot['foto'])) {
                        $allPhotos = array_merge($allPhotos, $spot['foto']);
                    }
                }
            }
        }

        $existingLaporan = $penugasan->laporanPerjadin()->first();
        $existingFotoMeta = $existingLaporan?->isi_kegiatan['foto_metadata'] ?? null;
        if (is_array($existingFotoMeta) && !empty($existingFotoMeta)) {
            foreach ($this->removedPhotoPaths as $removed) {
                unset($existingFotoMeta[$removed]);
            }
            if (!empty($existingFotoMeta)) {
                $savedIsiKegiatan['foto_metadata'] = $existingFotoMeta;
            }
        }

        $protectedPwaPaths = $this->collectProtectedPwaPaths($penugasan, $existingLaporan);
        $syncedPhotos = self::computeSyncedFotoDokumentasi(
            is_array($existingLaporan?->foto_dokumentasi) ? $existingLaporan->foto_dokumentasi : [],
            $allPhotos,
            $this->removedPhotoPaths,
            $protectedPwaPaths
        );

        $deadlineDate = $existingLaporan?->batas_pengajuan_at
            ?? app(PerjadinDeadlineService::class)->calculateDeadline($penugasan);
        $isTerlambat = $deadlineDate !== null
            && ($existingLaporan?->diajukan_pencairan_at ?? now())->gt($deadlineDate->copy()->endOfDay());

        $saved = LaporanPerjadin::updateOrCreate(
            ['penugasan_id' => $penugasan->id],
            [
                'tanggal_laporan' => $this->tanggalLaporan,
                'batas_pengajuan_at' => $deadlineDate?->toDateString(),
                'is_terlambat' => $isTerlambat,
                'isi_kegiatan' => $savedIsiKegiatan,
                'status_laporan' => 'draft',
                'foto_dokumentasi' => $syncedPhotos,
            ]
        );

        $this->removedPhotoPaths = [];
        $this->loadedUpdatedAt = $saved->updated_at?->toIso8601String();
        $this->hasVersionConflict = false;
        $this->conflictUpdatedAt = null;
        $this->hasDraft = true;
        $this->draftSavedAt = now()->translatedFormat('d F Y, H:i') . ' WIB';
        $this->syncPwaPhotos($penugasan->fresh(['laporanPerjadin']));

        if (!$silent) {
            Notification::make()
                ->title('Draf kegiatan lapangan berhasil disimpan sementara')
                ->body('Data titik singgah, GPS, foto, dan catatan tersimpan di database.')
                ->success()
                ->send();
        }
    }

    /**
     * Save watermarked image data URL directly to public storage.
     */
    public function saveWatermarkedPhoto(int $dayIndex, int $spotIndex, string $dataUrl, bool $isPeriodic = false): void
    {
        if (preg_match('/^data:image\/(\w+);base64,/', $dataUrl, $type)) {
            $data = substr($dataUrl, strpos($dataUrl, ',') + 1);
            $type = strtolower($type[1]); // jpg, png, etc.

            $data = base64_decode($data);
            if ($data === false) {
                return;
            }

            $fileName = 'laporan-perjadin/' . Str::random(24) . '.' . ($type === 'jpeg' ? 'jpg' : $type);
            Storage::disk('public')->put($fileName, $data);

            if ($isPeriodic) {
                $this->periodikData['titik_kegiatan'][$spotIndex]['foto'][] = $fileName;
                $this->periodikData['foto'][] = $fileName;
            } else {
                $this->harian[$dayIndex]['titik_kegiatan'][$spotIndex]['foto'][] = $fileName;
            }

            $this->saveDraftOnly(silent: true);

            Notification::make()
                ->title('Foto berhasil di-watermark & disimpan')
                ->success()
                ->send();
        }
    }

    /**
     * Remove a photo from a specific activity spot.
     */
    public function removeSpotPhoto(int $dayIndex, int $spotIndex, int $photoIndex, bool $isPeriodic = false): void
    {
        if ($isPeriodic) {
            $photoPath = $this->periodikData['titik_kegiatan'][$spotIndex]['foto'][$photoIndex] ?? null;
            if ($photoPath) {
                Storage::disk('public')->delete($photoPath);
                $this->removedPhotoPaths[] = $photoPath;
                unset($this->periodikData['titik_kegiatan'][$spotIndex]['foto'][$photoIndex]);
                $this->periodikData['titik_kegiatan'][$spotIndex]['foto'] = array_values($this->periodikData['titik_kegiatan'][$spotIndex]['foto']);
                $this->periodikData['foto'] = array_values(array_filter(
                    $this->periodikData['foto'] ?? [],
                    static fn ($p): bool => $p !== $photoPath
                ));
            }
        } else {
            $photoPath = $this->harian[$dayIndex]['titik_kegiatan'][$spotIndex]['foto'][$photoIndex] ?? null;
            if ($photoPath) {
                Storage::disk('public')->delete($photoPath);
                $this->removedPhotoPaths[] = $photoPath;
                unset($this->harian[$dayIndex]['titik_kegiatan'][$spotIndex]['foto'][$photoIndex]);
                $this->harian[$dayIndex]['titik_kegiatan'][$spotIndex]['foto'] = array_values($this->harian[$dayIndex]['titik_kegiatan'][$spotIndex]['foto']);
            }
        }

        $this->saveDraftOnly(silent: true);
    }

    /**
     * Delete existing draft and reset the form.
     */
    public function deleteDraft(): void
    {
        $penugasan = $this->getPenugasan();
        if ($penugasan && $penugasan->laporanPerjadin) {
            $penugasan->laporanPerjadin->delete();
        }

        $this->hasDraft = false;
        $this->draftSavedAt = null;
        $this->isGenerated = false;
        $this->hasSaved = false;
        $this->isEditing = false;
        $this->harian = [];
        $this->photos = [];
        $this->periodikPhotos = [];
        $this->reportData = [
            'dasar_pelaksanaan' => '',
            'moda_transportasi' => '',
            'daerah_dikunjungi' => '',
            'tabel_kegiatan' => [],
            'ringkasan' => '',
            'kesimpulan' => '',
            'tindak_lanjut' => '',
        ];

        $this->addHarian($this->minDate ?? now()->toDateString());

        Notification::make()
            ->title('Draf sementara berhasil dihapus')
            ->body('Formulir telah direset ke kondisi awal.')
            ->warning()
            ->send();
    }

    /**
     * Trigger the AI text generator with Sequential Stops and Auto-Timing.
     */
    public function generateReport(AIService $aiService): void
    {
        $penugasan = $this->getPenugasan();
        if (!$penugasan) {
            return;
        }

        if ($this->modeLaporan === 'periodik') {
            $this->validate([
                'selectedSuratTugasId' => 'required',
                'selectedPelaksanaNip' => 'required',
                'tanggalLaporan' => 'required|date',
                'periodikData.uraian_draft' => 'required|string|min:10',
            ], [
                'periodikData.uraian_draft.required' => 'Draf uraian pelaksanaan & capaian wajib diisi.',
                'periodikData.uraian_draft.min' => 'Draf uraian minimal 10 karakter.',
            ]);

            $hasPeriodicPhotos = !empty($this->periodikData['foto']) || !empty($this->periodikPhotos);
            if (!$hasPeriodicPhotos) {
                Notification::make()
                    ->title('Foto Dokumentasi Wajib Dilampirkan')
                    ->body('Laporan perjalanan dinas wajib melampirkan minimal 1 foto dokumentasi kegiatan.')
                    ->danger()
                    ->send();
                return;
            }
        } else {
            $this->validate([
                'selectedSuratTugasId' => 'required',
                'selectedPelaksanaNip' => 'required',
                'tanggalLaporan' => 'required|date',
                'harian.*.tanggal' => 'required|date',
            ]);

            // VALIDATION: Setiap tanggal wajib minimal 1 foto dokumentasi dan minimal 1 uraian kegiatan
            foreach ($this->harian as $idx => $day) {
                $totalPhotos = 0;
                $hasUraian = false;

                foreach ($day['titik_kegiatan'] ?? [] as $spot) {
                    $totalPhotos += count($spot['foto'] ?? []);
                    if (!empty(trim($spot['uraian'] ?? ''))) {
                        $hasUraian = true;
                    }
                }

                $tglLabel = Carbon::parse($day['tanggal'])->translatedFormat('l, d F Y');

                if (!$hasUraian) {
                    Notification::make()
                        ->title("Catatan Kegiatan Belum Diisi ({$tglLabel})")
                        ->body("Harap isi uraian kegiatan pada salah satu titik lapangan tanggal {$tglLabel}.")
                        ->danger()
                        ->send();
                    return;
                }

                if ($totalPhotos === 0) {
                    Notification::make()
                        ->title("Foto Dokumentasi Kurang ({$tglLabel})")
                        ->body("Tanggal {$tglLabel} wajib melampirkan minimal 1 foto dokumentasi lapangan.")
                        ->danger()
                        ->send();
                    return;
                }
            }
        }

        $this->isGenerating = true;
        $this->errorMessage = null;

        $summaryDaerah = $this->getSummaryDaerahDikunjungi();

        $metaContext = [
            'kegiatan_nama' => $this->kegiatanNama,
            'nomor_surat_tugas' => $this->nomorSuratTugas,
            'moda_transportasi' => $this->modaTransportasi,
            'daerah_dikunjungi' => $summaryDaerah,
            'wilayah_tugas' => $this->getWilayahTugasLabel(),
            'pelaksana_nama' => $penugasan->pegawai?->nama ?? $this->selectedPelaksanaNip,
            'periode_str' => $this->periodeStr,
            'preset_steps' => $this->presetSteps,
        ];

        try {
            if ($this->modeLaporan === 'periodik') {
                $this->reportData = $aiService->generatePeriodicStructuredReport(
                    $this->periodikData,
                    $metaContext
                );
            } else {
                // Map sequential stops for LLM Auto-Timing
                $rawInput = array_map(function ($day) {
                    $dayDistrict = $day['titik_kegiatan'][0]['nama_titik'] ?? $this->daerahDikunjungi;
                    return [
                        'tanggal' => $day['tanggal'],
                        'waktu_dinas' => "{$day['waktu_mulai']} - {$day['waktu_selesai']}",
                        'is_jumat' => Carbon::parse($day['tanggal'])->isFriday(),
                        'titik_kegiatan' => array_map(function ($spot) {
                            return [
                                'kategori' => $spot['kategori'] ?? 'lapangan',
                                'nama_titik' => $spot['nama_titik'] ?? '',
                                'koordinat' => $spot['koordinat'] ?? '',
                                'uraian' => $spot['uraian'] ?? '',
                                'kendala' => $spot['kendala'] ?? '',
                                'foto_count' => count($spot['foto'] ?? []),
                            ];
                        }, $day['titik_kegiatan'] ?? []),
                        'preset_steps' => PresetRutePerjadin::getStepsForKecamatan($dayDistrict, $day['tanggal']),
                    ];
                }, $this->harian);

                $this->reportData = $aiService->generateStructuredReport($rawInput, $metaContext);
            }

            $this->isGenerated = true;

        } catch (\Throwable $e) {
            $this->errorMessage = "Gagal memproses AI: " . $e->getMessage();
            Notification::make()
                ->title('Gagal Memanggil AI Service')
                ->body($e->getMessage())
                ->danger()
                ->send();
        } finally {
            $this->isGenerating = false;
        }
    }

    /**
     * Save the report draft and final AI polished structure.
     */
    public function saveReport(bool $force = false): void
    {
        $penugasan = $this->getPenugasan();
        if (!$penugasan) {
            return;
        }

        if ($this->checkVersionConflict($penugasan, $force)) {
            return;
        }

        $allPhotos = [];

        if ($this->modeLaporan === 'periodik') {
            $savedIsiKegiatan = [
                'mode_laporan' => 'periodik',
                'data' => $this->periodikData,
            ];
            $allPhotos = $this->periodikData['foto'] ?? [];
        } else {
            $savedIsiKegiatan = [
                'mode_laporan' => 'harian',
                'items' => $this->harian,
            ];

            foreach ($this->harian as $day) {
                foreach ($day['titik_kegiatan'] ?? [] as $spot) {
                    if (!empty($spot['foto'])) {
                        $allPhotos = array_merge($allPhotos, $spot['foto']);
                    }
                }
            }
        }

        $existingLaporan = $penugasan->laporanPerjadin()->first();
        $existingFotoMeta = $existingLaporan?->isi_kegiatan['foto_metadata'] ?? null;
        if (is_array($existingFotoMeta) && !empty($existingFotoMeta)) {
            foreach ($this->removedPhotoPaths as $removed) {
                unset($existingFotoMeta[$removed]);
            }
            if (!empty($existingFotoMeta)) {
                $savedIsiKegiatan['foto_metadata'] = $existingFotoMeta;
            }
        }

        $protectedPwaPaths = $this->collectProtectedPwaPaths($penugasan, $existingLaporan);
        $syncedPhotos = self::computeSyncedFotoDokumentasi(
            is_array($existingLaporan?->foto_dokumentasi) ? $existingLaporan->foto_dokumentasi : [],
            $allPhotos,
            $this->removedPhotoPaths,
            $protectedPwaPaths
        );

        $deadlineDate = $existingLaporan?->batas_pengajuan_at
            ?? app(PerjadinDeadlineService::class)->calculateDeadline($penugasan);
        $isTerlambat = $deadlineDate !== null
            && ($existingLaporan?->diajukan_pencairan_at ?? now())->gt($deadlineDate->copy()->endOfDay());

        $saved = LaporanPerjadin::updateOrCreate(
            ['penugasan_id' => $penugasan->id],
            [
                'tanggal_laporan' => $this->tanggalLaporan,
                'batas_pengajuan_at' => $deadlineDate?->toDateString(),
                'is_terlambat' => $isTerlambat,
                'isi_kegiatan' => $savedIsiKegiatan,
                'hasil_kegiatan' => $this->reportData,
                'status_laporan' => 'selesai',
                'foto_dokumentasi' => $syncedPhotos,
            ]
        );

        $this->removedPhotoPaths = [];
        $this->loadedUpdatedAt = $saved->updated_at?->toIso8601String();
        $this->hasVersionConflict = false;
        $this->conflictUpdatedAt = null;
        $this->hasSaved = true;
        $this->isEditing = false;
        $this->hasDraft = false;
        $freshPenugasan = $penugasan->fresh(['laporanPerjadin']);
        $this->syncDeadlineState($freshPenugasan);
        $this->syncPwaPhotos($freshPenugasan);

        Notification::make()
            ->title('Laporan Perjalanan Dinas berhasil disimpan secara permanen')
            ->success()
            ->send();
    }

    public function getPwaLaporanUrl(): string
    {
        $base = rtrim((string) (config('pwa.url') ?: 'https://dokterv.dvlpid.my.id'), '/');
        $penugasan = $this->getPenugasan();

        return $penugasan ? "{$base}/penugasan/{$penugasan->id}/laporan" : "{$base}/laporan";
    }

    public function forceSaveDraft(): void
    {
        $this->saveDraftOnly(silent: false, force: true);
    }

    public function forceSaveReport(): void
    {
        $this->saveReport(force: true);
    }

    public function reloadLatestFromDb(): void
    {
        $this->hasVersionConflict = false;
        $this->conflictUpdatedAt = null;
        $this->removedPhotoPaths = [];
        $this->loadPenugasanData();

        Notification::make()
            ->title('Versi terbaru berhasil dimuat')
            ->success()
            ->send();
    }

    /**
     * Pure helper: deduplicate foto_dokumentasi, drop deleted Web paths,
     * and always keep photos linked from Dokter V Mobile (field_photos / foto_metadata).
     *
     * @param  array<int, string>  $existingFotos
     * @param  array<int, string>  $currentSpotFotos
     * @param  array<int, string>  $removedPaths
     * @param  array<int, string>  $protectedPwaPaths
     * @return array<int, string>
     */
    public static function computeSyncedFotoDokumentasi(
        array $existingFotos,
        array $currentSpotFotos,
        array $removedPaths = [],
        array $protectedPwaPaths = []
    ): array {
        $removed = array_flip(array_filter($removedPaths, 'is_string'));
        $merged = [];

        foreach ([...$existingFotos, ...$currentSpotFotos, ...$protectedPwaPaths] as $path) {
            if (! is_string($path)) {
                continue;
            }
            $clean = trim($path);
            if ($clean === '' || isset($removed[$clean])) {
                continue;
            }
            $merged[$clean] = $clean;
        }

        return array_values($merged);
    }

    protected function checkVersionConflict(Penugasan $penugasan, bool $force): bool
    {
        if ($force || empty($this->loadedUpdatedAt)) {
            return false;
        }

        $latest = LaporanPerjadin::where('penugasan_id', $penugasan->id)->first(['updated_at']);
        if (! $latest || ! $latest->updated_at) {
            return false;
        }

        $latestIso = $latest->updated_at->toIso8601String();
        if ($latestIso !== $this->loadedUpdatedAt) {
            $this->hasVersionConflict = true;
            $this->conflictUpdatedAt = $latest->updated_at->copy()
                ->setTimezone((string) config('app.timezone', 'Asia/Jakarta'))
                ->translatedFormat('d M Y, H:i') . ' WIB';

            Notification::make()
                ->title('Ada perubahan lebih baru dari perangkat lain')
                ->body('Muat ulang versi terbaru agar tidak menimpa data dari Dokter V Mobile.')
                ->warning()
                ->send();

            return true;
        }

        return false;
    }

    /**
     * Collect photo paths linked from field_photos or uploaded via Mobile PWA foto_metadata.
     *
     * @return array<int, string>
     */
    protected function collectProtectedPwaPaths(Penugasan $penugasan, ?LaporanPerjadin $existingLaporan): array
    {
        $paths = [];
        try {
            $linked = FieldPhoto::query()
                ->where('penugasan_id', $penugasan->id)
                ->pluck('storage_key')
                ->filter()
                ->all();
            $paths = array_merge($paths, $linked);
        } catch (\Throwable) {
            // Safe fallback if field_photos table unavailable in isolated environments
        }

        $meta = $existingLaporan?->isi_kegiatan['foto_metadata'] ?? [];
        if (is_array($meta)) {
            foreach (array_keys($meta) as $k) {
                if (is_string($k) && $k !== '' && ! in_array($k, $this->removedPhotoPaths, true)) {
                    $paths[] = $k;
                }
            }
        }

        return array_values(array_unique($paths));
    }

    /**
     * Hydrate unified field photo preview strip from S3/field_photos and extra foto_dokumentasi entries.
     */
    protected function syncPwaPhotos(?Penugasan $penugasan = null): void
    {
        $this->pwaPhotos = [];
        $penugasan = $penugasan ?? $this->getPenugasan();
        if (! $penugasan) {
            return;
        }

        $items = [];
        $seenKeys = [];
        $appTz = (string) config('app.timezone', 'Asia/Jakarta');

        try {
            $service = app(FieldPhotoService::class);
            $fieldPhotos = FieldPhoto::query()
                ->where('penugasan_id', $penugasan->id)
                ->orderBy('effective_taken_at')
                ->get();

            foreach ($fieldPhotos as $fp) {
                $serialized = $service->serialize($fp);
                $url = (string) ($serialized['preview_url'] ?? '');
                if ($url === '') {
                    continue;
                }
                $takenLabel = null;
                if (! empty($fp->effective_taken_at)) {
                    $takenLabel = Carbon::parse($fp->effective_taken_at)->setTimezone($appTz)->translatedFormat('d M Y, H:i') . ' WIB';
                }
                $coords = ($fp->effective_latitude !== null && $fp->effective_longitude !== null)
                    ? number_format((float) $fp->effective_latitude, 5, '.', '') . ', ' . number_format((float) $fp->effective_longitude, 5, '.', '')
                    : null;
                $items[] = [
                    'url' => $url,
                    'path' => (string) $fp->storage_key,
                    'time_label' => $takenLabel,
                    'coords' => $coords,
                    'caption' => $fp->catatan ?: $fp->alamat_terdeteksi,
                ];
                $seenKeys[(string) $fp->storage_key] = true;
            }
        } catch (\Throwable) {
            // Safe fallback
        }

        // Also include foto_dokumentasi entries not already rendered in titik_kegiatan spots
        $laporan = $penugasan->laporanPerjadin;
        if ($laporan && is_array($laporan->foto_dokumentasi)) {
            $spotPaths = [];
            foreach ($this->harian as $day) {
                foreach ($day['titik_kegiatan'] ?? [] as $spot) {
                    foreach ($spot['foto'] ?? [] as $p) {
                        if (is_string($p)) {
                            $spotPaths[$p] = true;
                        }
                    }
                }
            }
            $meta = is_array($laporan->isi_kegiatan['foto_metadata'] ?? null) ? $laporan->isi_kegiatan['foto_metadata'] : [];
            foreach ($laporan->foto_dokumentasi as $path) {
                if (! is_string($path) || $path === '' || isset($seenKeys[$path]) || isset($spotPaths[$path])) {
                    continue;
                }
                $m = is_array($meta[$path] ?? null) ? $meta[$path] : [];
                $takenLabel = null;
                if (! empty($m['taken_at'])) {
                    try {
                        $takenLabel = Carbon::parse((string) $m['taken_at'])->setTimezone($appTz)->translatedFormat('d M Y, H:i') . ' WIB';
                    } catch (\Throwable) {
                        $takenLabel = null;
                    }
                }
                $items[] = [
                    'url' => Storage::disk('public')->url($path),
                    'path' => $path,
                    'time_label' => $takenLabel,
                    'coords' => isset($m['koordinat']) ? (string) $m['koordinat'] : null,
                    'caption' => isset($m['catatan']) ? (string) $m['catatan'] : (isset($m['lokasi_label']) ? (string) $m['lokasi_label'] : null),
                ];
                $seenKeys[$path] = true;
            }
        }

        $this->pwaPhotos = $items;
    }

    public string $revisionInstruction = '';
    public bool $isRevising = false;

    /**
     * Request AI to revise the existing report based on specific instructions.
     */
    public function reviseReport(AIService $aiService): void
    {
        $penugasan = $this->getPenugasan();
        if (!$penugasan || empty(trim($this->revisionInstruction))) {
            return;
        }

        $this->isRevising = true;
        $this->errorMessage = null;

        $metaContext = [
            'kegiatan_nama' => $this->kegiatanNama,
            'nomor_surat_tugas' => $this->nomorSuratTugas,
            'moda_transportasi' => $this->modaTransportasi,
            'daerah_dikunjungi' => $this->daerahDikunjungi,
            'pelaksana_nama' => $penugasan->pegawai?->nama ?? $this->selectedPelaksanaNip,
            'periode_str' => $this->periodeStr,
            'preset_steps' => $this->presetSteps,
        ];

        try {
            $this->reportData = $aiService->reviseStructuredReport(
                $this->reportData,
                $this->revisionInstruction,
                $metaContext
            );

            $this->revisionInstruction = '';
            $this->hasSaved = false;

            Notification::make()
                ->title('Tabel berhasil disempurnakan oleh AI sesuai instruksi revisi')
                ->success()
                ->send();

        } catch (\Throwable $e) {
            $this->errorMessage = "Gagal memproses revisi AI: " . $e->getMessage();
            Notification::make()
                ->title('Gagal Memproses Revisi')
                ->body($e->getMessage())
                ->danger()
                ->send();
        } finally {
            $this->isRevising = false;
        }
    }

    /**
     * Add a blank row to the generated 5-column table.
     */
    public function addTableRow(?string $targetDate = null): void
    {
        $date = $targetDate ?? ($this->harian[0]['tanggal'] ?? $this->minDate ?? now()->toDateString());
        
        $this->reportData['tabel_kegiatan'][] = [
            'tanggal' => $date,
            'waktu' => '13.00 - 14.00',
            'uraian_kegiatan' => 'Melanjutkan pelaksanaan kegiatan lapangan di ...',
            'permasalahan_pemecahan' => '-',
            'keterangan' => '1. Pendataan berjalan lancar sesuai SOP.',
        ];

        $this->isEditing = true;
    }

    /**
     * Remove a specific row from the generated table.
     */
    public function removeTableRow(int $rowIndex): void
    {
        if (isset($this->reportData['tabel_kegiatan'][$rowIndex])) {
            unset($this->reportData['tabel_kegiatan'][$rowIndex]);
            $this->reportData['tabel_kegiatan'] = array_values($this->reportData['tabel_kegiatan']);
        }
    }

    public function toggleEditMode(): void
    {
        $this->isEditing = !$this->isEditing;
    }

    public function editDraft(): void
    {
        $this->isGenerated = false;
        $this->hasSaved = false;
        $this->isEditing = false;
    }

    protected function syncDeadlineState(?Penugasan $penugasan = null): void
    {
        $penugasan = $penugasan ?? $this->getPenugasan();
        if (! $penugasan) {
            $this->deadlineEval = [];
            $this->alasanKeterlambatan = '';
            $this->sptjmFilePath = null;
            $this->canApproveDispensasi = false;

            return;
        }

        $penugasan->loadMissing('laporanPerjadin');
        $this->deadlineEval = app(PerjadinDeadlineService::class)->evaluate($penugasan, $penugasan->laporanPerjadin);
        $this->alasanKeterlambatan = (string) ($penugasan->laporanPerjadin->alasan_keterlambatan ?? '');
        $this->sptjmFilePath = $penugasan->laporanPerjadin?->sptjm_file_path;

        $this->canApproveDispensasi = \App\Services\LaporanPerjadinService::canApproveDispensasi(auth()->user(), $penugasan);
    }

    protected function canEditTenggat(Penugasan $penugasan): bool
    {
        return \App\Services\LaporanPerjadinService::canEditTenggat(auth()->user(), $penugasan);
    }

    public function simpanSptjm(): void
    {
        $penugasan = $this->getPenugasan();
        if (! $penugasan || ! $this->canEditTenggat($penugasan)) {
            Notification::make()->title('Anda tidak berhak memperbarui SPTJM ini.')->danger()->send();

            return;
        }

        $this->validate([
            'sptjmUpload' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ]);

        $uploadedFile = $this->sptjmUpload instanceof \Illuminate\Http\UploadedFile ? $this->sptjmUpload : null;
        app(\App\Services\LaporanPerjadinService::class)->saveSptjm(
            $penugasan,
            $this->alasanKeterlambatan,
            $uploadedFile,
            $this->tanggalLaporan ?: null
        );
        $this->sptjmUpload = null;

        $this->syncDeadlineState($penugasan->fresh(['laporanPerjadin']));
        Notification::make()->title('Data SPTJM keterlambatan tersimpan.')->success()->send();
    }

    public function ajukanPencairan(): void
    {
        $penugasan = $this->getPenugasan();
        if (! $penugasan || ! $this->canEditTenggat($penugasan)) {
            Notification::make()->title('Anda tidak berhak mengajukan pencairan ini.')->danger()->send();

            return;
        }

        $this->validate([
            'sptjmUpload' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ]);

        $uploadedFile = $this->sptjmUpload instanceof \Illuminate\Http\UploadedFile ? $this->sptjmUpload : null;

        try {
            $laporan = app(\App\Services\LaporanPerjadinService::class)->submitPencairan(
                $penugasan,
                $this->alasanKeterlambatan,
                $uploadedFile,
                $this->tanggalLaporan ?: null
            );
        } catch (\Illuminate\Validation\ValidationException $e) {
            Notification::make()
                ->title('Pengajuan Pencairan Gagal')
                ->body($e->getMessage())
                ->danger()
                ->send();

            return;
        }

        $this->sptjmUpload = null;
        $this->syncDeadlineState($penugasan->fresh(['laporanPerjadin']));

        Notification::make()
            ->title($laporan->is_terlambat ? 'Pencairan Diajukan (Menunggu Dispensasi PPK)' : 'Pengajuan Pencairan Tercatat')
            ->success()
            ->send();
    }

    public function putuskanDispensasi(string $decision): void
    {
        $penugasan = $this->getPenugasan();
        $user = auth()->user();
        if (! $penugasan || ! \App\Services\LaporanPerjadinService::canApproveDispensasi($user, $penugasan)) {
            Notification::make()->title('Hanya PPK atau Super Admin yang berhak memutuskan dispensasi.')->danger()->send();

            return;
        }

        try {
            app(\App\Services\LaporanPerjadinService::class)->decideDispensasi($penugasan, $decision);
        } catch (\Illuminate\Validation\ValidationException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();

            return;
        }

        $this->syncDeadlineState($penugasan->fresh(['laporanPerjadin']));

        Notification::make()
            ->title('Status Dispensasi Diperbarui: ' . str_replace('_', ' ', $decision))
            ->color($decision === LaporanPerjadin::DISPENSASI_DISETUJUI ? 'success' : 'warning')
            ->send();
    }
}
