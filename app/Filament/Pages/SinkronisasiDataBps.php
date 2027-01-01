<?php

namespace App\Filament\Pages;

use App\Models\ApiKey;
use App\Models\BackofficePokItem;
use App\Models\BackofficePokSnapshot;
use App\Models\BackofficePokSyncRun;
use App\Models\KegiatanManmit;
use App\Models\ManmitKegiatan;
use App\Models\ManmitSyncRun;
use App\Services\BackofficePokSyncService;
use App\Services\Manmit\ManmitKegiatanGrouper;
use App\Services\ManmitSyncService;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

class SinkronisasiDataBps extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-arrow-path-rounded-square';

    protected static ?string $navigationLabel = 'Sinkronisasi Data BPS';

    protected static ?string $title = 'Sinkronisasi Data BPS';

    protected static ?string $slug = 'sinkronisasi-data-bps';

    protected static string|\UnitEnum|null $navigationGroup = 'Integrasi & API';

    protected static ?int $navigationSort = 3;

    protected string $view = 'filament.pages.sinkronisasi-data-bps';

    public string $activeTab = 'manmit';

    public ?string $generatedApiKey = null;

    public array $selectedLegacyLinks = [];

    public ?array $selectedPesertaReport = null;

    // Filter tab Manajemen Mitra
    public string $manmitSearch = '';

    public string $manmitStatusFilter = '';

    // Filter tab POK Backoffice
    public string $pokSearch = '';

    public string $pokAkunFilter = '';

    public string $pokIbFilter = '';

    public bool $pokOnlyWithSisa = false;

    public ?int $pokTahunFilter = null;

    public function mount(): void
    {
        $tab = request()->query('tab');
        if (in_array($tab, ['manmit', 'pok', 'setup'], true)) {
            $this->activeTab = $tab;
        }
    }

    public function setTab(string $tab): void
    {
        if (in_array($tab, ['manmit', 'pok', 'setup'], true)) {
            $this->activeTab = $tab;
        }
    }

    public static function canAccess(): bool
    {
        return auth()->check();
    }

    public function canManageIntegration(): bool
    {
        return auth()->user()?->hasRole(['super_admin', 'operator_umum']) ?? false;
    }

    public function getSummaryProperty(): array
    {
        return app(ManmitSyncService::class)->getStatusSummary();
    }

    public function getPokSummaryProperty(): array
    {
        return app(BackofficePokSyncService::class)->getStatusSummary();
    }

    public function getPokSnapshotProperty(): ?BackofficePokSnapshot
    {
        $query = BackofficePokSnapshot::where('is_latest', true);
        if ($this->pokTahunFilter) {
            $query->where('tahun', $this->pokTahunFilter);
        }

        return $query->orderByDesc('tahun')->orderByDesc('synced_at')->first();
    }

    /**
     * @return array<int, int>
     */
    public function getPokAvailableYearsProperty(): array
    {
        return BackofficePokSnapshot::where('is_latest', true)
            ->distinct()
            ->orderByDesc('tahun')
            ->pluck('tahun')
            ->map(fn ($y) => (int) $y)
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function getPokRevisionDiffProperty(): array
    {
        return app(BackofficePokSyncService::class)->getSnapshotDiffDetails($this->pokSnapshot, null, 50);
    }

    public function getPokItemsProperty()
    {
        $snapshot = $this->pokSnapshot;
        if (! $snapshot) {
            return collect();
        }

        $query = BackofficePokItem::where('snapshot_id', $snapshot->id);

        if (trim($this->pokSearch) !== '') {
            $q = trim($this->pokSearch);
            $query->where(function ($sub) use ($q) {
                $sub->where('kode_pok', 'like', "%{$q}%")
                    ->orWhere('uraian', 'like', "%{$q}%")
                    ->orWhere('uraian_ro', 'like', "%{$q}%")
                    ->orWhere('kode_akun', 'like', "%{$q}%");
            });
        }
        if (trim($this->pokAkunFilter) !== '') {
            $query->where('kode_akun', trim($this->pokAkunFilter));
        }
        if (trim($this->pokIbFilter) !== '') {
            $query->where('kode_ib', trim($this->pokIbFilter));
        }
        if ($this->pokOnlyWithSisa) {
            $query->where('sisa', '>', 0);
        }

        return $query->orderBy('kode_pok')->limit(150)->get();
    }

    public function getPokAkunOptionsProperty(): array
    {
        $snapshot = $this->pokSnapshot;
        if (! $snapshot) {
            return [];
        }

        return BackofficePokItem::where('snapshot_id', $snapshot->id)
            ->whereNotNull('kode_akun')
            ->distinct()
            ->orderBy('kode_akun')
            ->pluck('kode_akun')
            ->all();
    }

    public function getPokRecentRunsProperty()
    {
        return BackofficePokSyncRun::query()
            ->with(['user:id,name', 'apiKey:id,name'])
            ->latest()
            ->limit(10)
            ->get();
    }

    public function getManmitKegiatansProperty()
    {
        $query = ManmitKegiatan::query()
            ->withCount([
                'pesertas',
                'pesertas as diterima_count' => fn ($q) => $q->where(function ($sub) {
                    $sub->where('ket_status', 'Diterima')->orWhere('status_manmit', '1');
                }),
            ])
            ->with('kegiatanManmit:id,nama');

        if (trim($this->manmitSearch) !== '') {
            $q = trim($this->manmitSearch);
            $query->where(function ($sub) use ($q) {
                $sub->where('kd_survei', 'like', "%{$q}%")
                    ->orWhere('nama_survei', 'like', "%{$q}%")
                    ->orWhere('nama_kegiatan', 'like', "%{$q}%")
                    ->orWhere('kegiatan_manmit_id', 'like', "%{$q}%")
                    ->orWhere('legacy_candidate_id', 'like', "%{$q}%");
            });
        }

        if (trim($this->manmitStatusFilter) !== '') {
            $query->where('match_status', trim($this->manmitStatusFilter));
        }

        return $query
            ->orderByRaw('CASE WHEN tgl_mulai IS NULL THEN 1 ELSE 0 END')
            ->orderByDesc('tgl_mulai')
            ->orderByDesc('tgl_selesai')
            ->orderBy('kd_survei')
            ->orderByDesc('id')
            ->limit(250)
            ->get();
    }

    public function getRecentRunsProperty()
    {
        return ManmitSyncRun::query()
            ->with(['user:id,name', 'apiKey:id,name'])
            ->latest()
            ->limit(10)
            ->get();
    }

    public function getLegacyOptionsProperty(): array
    {
        return KegiatanManmit::query()
            ->orderByDesc('updated_at')
            ->limit(250)
            ->get(['id', 'nama'])
            ->mapWithKeys(fn (KegiatanManmit $km) => [$km->id => "({$km->id}) {$km->nama}"])
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getSplitCreatedGroupsProperty(): array
    {
        return app(ManmitKegiatanGrouper::class)->findSplitCreatedGroups();
    }

    public function consolidateSplitCreatedGroups(): void
    {
        if (! $this->canManageIntegration()) {
            Notification::make()->title('Akses ditolak')->danger()->send();

            return;
        }

        $res = app(ManmitKegiatanGrouper::class)->consolidateSplitCreatedGroups(false);

        Notification::make()
            ->title("Berhasil menggabungkan {$res['groups_consolidated']} pasang kegiatan")
            ->body("Record kosong dibersihkan: {$res['orphans_removed']}. Dilewati karena sudah ada data user: {$res['groups_skipped_has_data']}.")
            ->success()
            ->send();
    }

    public function generateExtensionApiKey(): void
    {
        if (! $this->canManageIntegration()) {
            Notification::make()->title('Akses ditolak')->danger()->send();

            return;
        }

        $key = ApiKey::generateSecureKey();
        ApiKey::create([
            'user_id' => auth()->id(),
            'name' => 'Dokter-V BPS Sync - '.(auth()->user()->name ?? 'Operator').' ('.now()->format('Y-m-d').')',
            'key' => $key,
            'is_active' => true,
        ]);

        $this->generatedApiKey = $key;
        $this->activeTab = 'setup';

        Notification::make()
            ->title('Kunci Akses Ekstensi berhasil dibuat')
            ->body('Salin token sekarang dan simpan di pengaturan popup Dokter-V BPS Sync.')
            ->success()
            ->send();
    }

    public function createNewFromMirror(int $manmitKegiatanId, bool $splitByStage = false): void
    {
        if (! $this->canManageIntegration()) {
            Notification::make()->title('Akses ditolak')->danger()->send();

            return;
        }

        $mk = ManmitKegiatan::findOrFail($manmitKegiatanId);
        if ($mk->kegiatan_manmit_id) {
            Notification::make()->title('Sudah terhubung ke Kegiatan Manmit')->warning()->send();

            return;
        }

        $result = app(ManmitSyncService::class)->createOrAttachKegiatanManmit($mk, $splitByStage);
        $km = $result['km'];

        Notification::make()
            ->title($result['created'] ? 'Kegiatan Manmit baru dibuat' : 'Digabung ke Kegiatan Manmit yang sama')
            ->body($result['created']
                ? "ID baru: {$km->id} (record legacy tetap utuh)."
                : "Tahap {$mk->nama_kegiatan} ditautkan ke induk {$km->id}.")
            ->success()
            ->send();
    }

    public function linkLegacyCandidate(int $manmitKegiatanId, ?string $targetId = null): void
    {
        if (! $this->canManageIntegration()) {
            Notification::make()->title('Akses ditolak')->danger()->send();

            return;
        }

        $mk = ManmitKegiatan::findOrFail($manmitKegiatanId);
        $resolvedId = $targetId ?: ($this->selectedLegacyLinks[$manmitKegiatanId] ?? $mk->legacy_candidate_id);

        if (! $resolvedId) {
            Notification::make()->title('Pilih Kegiatan Manmit tujuan terlebih dahulu')->warning()->send();

            return;
        }

        app(ManmitSyncService::class)->linkToKegiatanManmit($mk, $resolvedId);

        Notification::make()
            ->title('Berhasil dihubungkan (record legacy tetap utuh)')
            ->body("Terhubung ke {$resolvedId} tanpa mengubah nama/tanggal record lama.")
            ->success()
            ->send();
    }

    public function ignoreMirror(int $manmitKegiatanId): void
    {
        if (! $this->canManageIntegration()) {
            Notification::make()->title('Akses ditolak')->danger()->send();

            return;
        }

        $mk = ManmitKegiatan::findOrFail($manmitKegiatanId);
        $mk->update([
            'match_status' => ManmitKegiatan::STATUS_IGNORED,
            'is_legacy_protected' => true,
        ]);

        Notification::make()->title('Item ditandai diabaikan')->success()->send();
    }

    public function unlinkMirror(int $manmitKegiatanId): void
    {
        if (! $this->canManageIntegration()) {
            Notification::make()->title('Akses ditolak')->danger()->send();

            return;
        }

        $mk = ManmitKegiatan::findOrFail($manmitKegiatanId);
        if ($mk->match_status !== ManmitKegiatan::STATUS_LINKED_MANUAL) {
            Notification::make()->title('Hanya tautan manual yang bisa diputus')->warning()->send();

            return;
        }

        $previousId = $mk->kegiatan_manmit_id;
        app(ManmitSyncService::class)->linkToKegiatanManmit($mk, null);

        Notification::make()
            ->title('Tautan manual diputus')
            ->body("Referensi ke {$previousId} dilepas. Record {$previousId} di Dokter-V tetap utuh.")
            ->success()
            ->send();
    }

    public function restoreMirror(int $manmitKegiatanId): void
    {
        if (! $this->canManageIntegration()) {
            Notification::make()->title('Akses ditolak')->danger()->send();

            return;
        }

        $mk = ManmitKegiatan::findOrFail($manmitKegiatanId);
        if ($mk->match_status !== ManmitKegiatan::STATUS_IGNORED) {
            Notification::make()->title('Item tidak berstatus diabaikan')->warning()->send();

            return;
        }

        $hasLegacy = filled($mk->legacy_candidate_id);
        $mk->update([
            'match_status' => $hasLegacy
                ? ManmitKegiatan::STATUS_LEGACY_PROTECTED
                : ManmitKegiatan::STATUS_NEW,
            'is_legacy_protected' => $hasLegacy,
        ]);

        Notification::make()->title('Item dipulihkan')->success()->send();
    }

    public function viewPesertaReport(int $manmitKegiatanId): void
    {
        $mk = ManmitKegiatan::findOrFail($manmitKegiatanId);
        $this->selectedPesertaReport = app(ManmitSyncService::class)->getPesertaAllocationReport($mk);
    }

    public function closePesertaReport(): void
    {
        $this->selectedPesertaReport = null;
    }
}
