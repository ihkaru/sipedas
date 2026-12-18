<?php

namespace App\Http\Resources\Api\Pwa;

use App\Http\Resources\Api\PenugasanApiResource;
use App\Models\Penugasan;
use App\Services\LaporanPerjadinService;
use App\Services\PerjadinDeadlineService;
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

        if (isset($data['dokumen']['laporan_perjadin']) && is_array($data['dokumen']['laporan_perjadin'])) {
            $data['dokumen']['laporan_perjadin']['url_api'] = url("/api/pwa/penugasan/{$penugasan->id}/laporan-perjadin");
        }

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
