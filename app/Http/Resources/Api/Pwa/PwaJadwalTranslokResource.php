<?php

namespace App\Http\Resources\Api\Pwa;

use App\Models\JadwalTranslok;
use App\Models\LaporanPerjadin;
use App\Services\FiscalYearScopeService;
use App\Services\PerjadinDeadlineService;
use App\Services\SuratTugas\TranslokDeepLinkService;
use App\Services\SuratTugas\TranslokScheduleService;
use App\Services\TranslokReminderService;
use App\Supports\Constants;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

/**
 * @mixin JadwalTranslok
 */
class PwaJadwalTranslokResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $penugasan = $this->penugasan;
        $laporan = $penugasan?->laporanPerjadin;
        $alokasi = $this->alokasiTranslok;
        $kegiatan = $this->kegiatan;

        $fotoCount = is_array($laporan?->foto_dokumentasi) ? count($laporan->foto_dokumentasi) : 0;
        $hasil = is_array($laporan?->hasil_kegiatan) ? $laporan->hasil_kegiatan : [];
        $hasContent = ! empty($hasil['tabel_kegiatan']) || ! empty($hasil['uraian_kegiatan_polished']);
        $laporanStatus = $laporan === null ? 'belum_dibuat' : ($hasContent ? 'selesai' : 'draft');

        $penugasanStatus = $penugasan?->riwayatPengajuan?->status;
        $isSingleDay = false;
        if ($penugasan?->tgl_mulai_tugas && $penugasan->tgl_akhir_tugas) {
            $isSingleDay = Carbon::parse($penugasan->tgl_mulai_tugas)->toDateString()
                === Carbon::parse($penugasan->tgl_akhir_tugas)->toDateString();
        }

        $levelLokasi = $this->level_lokasi;
        $transportasi = $this->transportasi;
        $canManage = TranslokScheduleService::canManageSchedule($user, $this->resource);
        $canRescheduleOrCancel = $canManage && TranslokScheduleService::canRescheduleOrCancel($this->resource);

        $grupCount = 1;
        if ($penugasan) {
            $rawCount = $penugasan->getAttribute('satu_grup_pengajuan_count');
            if ($rawCount !== null) {
                $grupCount = max(1, (int) $rawCount);
            } elseif (! empty($penugasan->grup_id)) {
                $grupCount = max(1, $penugasan->satuGrupPengajuan()->count());
            }
        }
        $isBersama = $grupCount > 1;

        $fiscalService = app(FiscalYearScopeService::class);
        $fiscalYear = $fiscalService->fiscalYearForDate($this->tanggal);

        return [
            'id' => $this->id,
            'fiscal_year' => $fiscalYear,
            'is_archived' => $fiscalService->isArchivedYear($fiscalYear),
            'alokasi_translok_id' => $this->alokasi_translok_id,
            'kegiatan_id' => $this->kegiatan_id,
            'kegiatan_nama' => $kegiatan?->nama,
            'penugasan_id' => $this->penugasan_id,
            'tanggal' => $this->tanggal->toDateString(),
            'level_lokasi' => $levelLokasi,
            'level_lokasi_label' => $levelLokasi ? (Constants::LEVEL_PENUGASAN_OPTIONS[$levelLokasi] ?? $levelLokasi) : null,
            'lokasi_tujuan' => is_array($this->lokasi_tujuan) ? $this->lokasi_tujuan : [],
            'ringkasan_lokasi' => $this->ringkasan_lokasi,
            'transportasi' => $transportasi,
            'transportasi_label' => $transportasi ? (Constants::JENIS_TRANSPORTASI_OPTIONS[$transportasi] ?? $transportasi) : null,
            'petugas' => [
                'nip' => $alokasi?->nip,
                'nama' => $alokasi->nama_petugas ?? '-',
            ],
            'sudah_dikumpulkan' => (bool) $this->sudah_dikumpulkan,
            'dikumpulkan_at' => $this->dikumpulkan_at?->toIso8601String(),
            'dikumpulkan_by_nip' => $this->dikumpulkan_by_nip,
            'catatan_pengumpulan' => $this->catatan_pengumpulan,
            'visum_dicap_at' => $this->visum_dicap_at?->toIso8601String(),
            'lama_hari_belum_kumpul' => $this->lama_hari_belum_kumpul,
            'is_overdue_deadline' => $this->isOverdueDeadline(),
            'penugasan' => $penugasan ? [
                'id' => $penugasan->id,
                'grup_id' => $penugasan->grup_id,
                'grup_member_count' => $grupCount,
                'is_surat_tugas_bersama' => $isBersama,
                'surat_tugas_id' => $penugasan->surat_tugas_id,
                'nomor_st' => $penugasan->suratTugas?->nomor_surat_tugas,
                'nomor_spd' => $penugasan->suratPerjadin?->nomor_surat_perjadin,
                'jenis_surat_tugas' => $penugasan->jenis_surat_tugas,
                'jenis_surat_tugas_label' => Constants::JENIS_SURAT_TUGAS_OPTIONS[$penugasan->jenis_surat_tugas] ?? $penugasan->jenis_surat_tugas,
                'requires_visum' => TranslokDeepLinkService::requiresVisum((string) $penugasan->jenis_surat_tugas, $kegiatan?->has_translok),
                'requires_spd' => TranslokDeepLinkService::requiresSpd((string) $penugasan->jenis_surat_tugas),
                'geotag_policy' => TranslokDeepLinkService::geotagPolicy((string) $penugasan->jenis_surat_tugas),
                'status' => $penugasanStatus,
                'status_label' => $penugasanStatus ? (Constants::STATUS_PENGAJUAN_OPTIONS[$penugasanStatus] ?? $penugasanStatus) : null,
                'tgl_mulai_tugas' => $penugasan->tgl_mulai_tugas ? Carbon::parse($penugasan->tgl_mulai_tugas)->toDateString() : null,
                'tgl_akhir_tugas' => $penugasan->tgl_akhir_tugas ? Carbon::parse($penugasan->tgl_akhir_tugas)->toDateString() : null,
                'is_single_day' => $isSingleDay,
                'url_cetak' => $isBersama ? url("/cetak/penugasan-bersama/{$penugasan->id}") : url("/cetak/penugasan/{$penugasan->id}"),
                'url_cetak_bersama' => url("/cetak/penugasan-bersama/{$penugasan->id}"),
            ] : null,
            'laporan' => [
                'sudah_dibuat' => $laporan !== null,
                'status' => $laporanStatus,
                'foto_count' => $fotoCount,
                'diajukan_pencairan_at' => $laporan?->diajukan_pencairan_at?->toIso8601String(),
                'status_dispensasi' => $laporan->status_dispensasi ?? LaporanPerjadin::DISPENSASI_NONE,
            ],
            'kepatuhan_tenggat' => $penugasan
                ? app(PerjadinDeadlineService::class)->evaluate($penugasan, $laporan)
                : null,
            'permissions' => [
                'can_reschedule' => $canRescheduleOrCancel,
                'can_cancel' => $canRescheduleOrCancel,
                'can_mark_collected' => ! $this->sudah_dikumpulkan && TranslokScheduleService::canMarkCollected($user, $this->resource),
                'can_mark_visum_stamped' => ! $this->sudah_dikumpulkan
                    && $this->visum_dicap_at === null
                    && $canManage
                    && TranslokDeepLinkService::requiresVisum(
                        $penugasan->jenis_surat_tugas ?? $kegiatan->jenis_surat_tugas_default ?? Constants::PERJALAN_DINAS_DALAM_KOTA,
                        $kegiatan?->has_translok
                    ),
                'can_remind' => ! $this->sudah_dikumpulkan && TranslokReminderService::canNudge($user, $kegiatan),
                'can_open_laporan' => $penugasan?->surat_tugas_id !== null,
            ],
        ];
    }
}
