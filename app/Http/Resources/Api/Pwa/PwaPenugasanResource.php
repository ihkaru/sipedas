<?php

namespace App\Http\Resources\Api\Pwa;

use App\Http\Resources\Api\PenugasanApiResource;
use App\Models\Penugasan;
use App\Services\FiscalYearScopeService;
use App\Services\LaporanPerjadinService;
use App\Services\PerjadinDeadlineService;
use App\Services\SuratTugas\TranslokDeepLinkService;
use App\Supports\Constants;
use Illuminate\Http\Request;

class PwaPenugasanResource extends PenugasanApiResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $data = parent::toArray($request);

        /** @var Penugasan $penugasan */
        $penugasan = $this->resource;
        $user = $request->user();

        $rawCount = $penugasan->getAttribute('satu_grup_pengajuan_count');
        if ($rawCount !== null) {
            $grupCount = max(1, (int) $rawCount);
        } elseif (! empty($penugasan->grup_id)) {
            $grupCount = max(1, $penugasan->satuGrupPengajuan()->count());
        } else {
            $grupCount = 1;
        }
        $isBersama = $grupCount > 1;

        $hasTranslok = $penugasan->kegiatan?->has_translok;
        $data['grup_member_count'] = $grupCount;
        $data['is_surat_tugas_bersama'] = $isBersama;
        $data['is_non_sppd'] = $penugasan->jenis_surat_tugas === Constants::NON_SPPD;
        $data['requires_visum'] = TranslokDeepLinkService::requiresVisum((string) $penugasan->jenis_surat_tugas, $hasTranslok);
        $data['requires_spd'] = TranslokDeepLinkService::requiresSpd((string) $penugasan->jenis_surat_tugas);
        $data['geotag_policy'] = TranslokDeepLinkService::geotagPolicy((string) $penugasan->jenis_surat_tugas);

        if (isset($data['dokumen']['surat_tugas']) && is_array($data['dokumen']['surat_tugas'])) {
            $data['dokumen']['surat_tugas']['url_cetak_efektif'] = $isBersama
                ? url("/cetak/penugasan-bersama/{$penugasan->id}")
                : url("/cetak/penugasan/{$penugasan->id}");
        }

        if (isset($data['kegiatan']) && is_array($data['kegiatan']) && $penugasan->relationLoaded('kegiatan') && $penugasan->kegiatan) {
            $data['kegiatan']['has_translok'] = $penugasan->kegiatan->has_translok;
            $data['kegiatan']['rangkaian_nama'] = $penugasan->kegiatan->relationLoaded('kegiatanManmit')
                ? $penugasan->kegiatan->kegiatanManmit?->nama
                : null;
        }

        if (isset($data['dokumen']['laporan_perjadin']) && is_array($data['dokumen']['laporan_perjadin'])) {
            $data['dokumen']['laporan_perjadin']['url_api'] = url("/api/pwa/penugasan/{$penugasan->id}/laporan-perjadin");
        }

        $fiscalService = app(FiscalYearScopeService::class);
        $fiscalYear = $fiscalService->fiscalYearForPenugasan($penugasan);
        $data['fiscal_year'] = $fiscalYear;
        $data['is_archived'] = $fiscalService->isArchivedYear($fiscalYear);

        $data['kepatuhan_tenggat'] = app(PerjadinDeadlineService::class)->evaluate($penugasan, $penugasan->laporanPerjadin);
        $data['jadwal_translok_count'] = $penugasan->jadwal_transloks_count
            ?? ($penugasan->relationLoaded('jadwalTransloks') ? $penugasan->jadwalTransloks->count() : null);
        $data['permissions'] = [
            'can_edit_laporan' => LaporanPerjadinService::canEditTenggat($user, $penugasan),
            'can_approve_dispensasi' => LaporanPerjadinService::canApproveDispensasi($user, $penugasan),
        ];

        return $data;
    }
}
