<?php

namespace App\Filament\Pages;

use App\Models\ApiKey;
use App\Models\KegiatanManmit;
use App\Models\ManmitKegiatan;
use App\Models\ManmitSyncRun;
use App\Services\ManmitSyncService;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

class IntegrasiManmit extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-puzzle-piece';

    protected static ?string $navigationLabel = 'Sinkronisasi Manmit';

    protected static ?string $title = 'Sinkronisasi Kegiatan dari Manajemen Mitra';

    protected static string|\UnitEnum|null $navigationGroup = 'Integrasi & API';

    protected static ?int $navigationSort = 3;

    protected string $view = 'filament.pages.integrasi-manmit';

    public ?string $generatedApiKey = null;

    public array $selectedLegacyLinks = [];

    public ?array $selectedPesertaReport = null;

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

    public function getManmitKegiatansProperty()
    {
        return ManmitKegiatan::query()
            ->withCount([
                'pesertas',
                'pesertas as diterima_count' => fn ($q) => $q->where(function ($sub) {
                    $sub->where('ket_status', 'Diterima')->orWhere('status_manmit', '1');
                }),
            ])
            ->with('kegiatanManmit:id,nama')
            ->orderByDesc('last_synced_at')
            ->orderBy('kd_survei')
            ->limit(50)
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

    public function generateExtensionApiKey(): void
    {
        if (! $this->canManageIntegration()) {
            Notification::make()->title('Akses ditolak')->danger()->send();

            return;
        }

        $key = ApiKey::generateSecureKey();
        ApiKey::create([
            'user_id' => auth()->id(),
            'name' => 'Manmit Sync Extension - '.(auth()->user()->name ?? 'Operator').' ('.now()->format('Y-m-d').')',
            'key' => $key,
            'is_active' => true,
        ]);

        $this->generatedApiKey = $key;

        Notification::make()
            ->title('API Key Extension berhasil dibuat')
            ->body('Salin token sekarang dan simpan di popup Chrome Extension.')
            ->success()
            ->send();
    }

    public function createNewFromMirror(int $manmitKegiatanId): void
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

        $km = app(ManmitSyncService::class)->createNewKegiatanManmit($mk);

        Notification::make()
            ->title('Kegiatan Manmit baru dibuat')
            ->body("ID baru: {$km->id} (record legacy tetap utuh).")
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
