<?php

namespace App\Services;

use App\Models\LaporanPerjadin;
use App\Models\Penugasan;
use App\Services\SuratTugas\TranslokQuotaService;
use App\Supports\Constants;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class PerjadinDeadlineService
{
    /**
     * Hitung batas pengajuan pembayaran (1 bulan tanpa overflow sejak tanggal akhir perjadin).
     */
    public function calculateDeadline(Penugasan $penugasan): ?Carbon
    {
        $anchor = $penugasan->tgl_akhir_tugas ?? $penugasan->tgl_mulai_tugas;
        if (! $anchor) {
            return null;
        }

        return Carbon::parse($anchor)->addMonthNoOverflow()->endOfDay();
    }

    /**
     * Ambil tanggal batas minimal (cut-off) tgl_akhir_tugas untuk transisi pengingat dan evaluasi ST lama.
     */
    public function getCutoffDate(): ?Carbon
    {
        $raw = config('dokter_v.reminders.deadline_cutoff_date');
        if (! is_string($raw) || trim($raw) === '') {
            return null;
        }

        return Carbon::parse(trim($raw))->startOfDay();
    }

    /**
     * Tentukan apakah penugasan berakhir sebelum tanggal cut-off transisi.
     */
    public function isBeforeCutoff(Penugasan $penugasan): bool
    {
        $cutoff = $this->getCutoffDate();
        $anchor = $penugasan->tgl_akhir_tugas ?? $penugasan->tgl_mulai_tugas;
        if ($cutoff === null || ! $anchor) {
            return false;
        }

        return Carbon::parse($anchor)->startOfDay()->lt($cutoff);
    }

    /**
     * Evaluasi status kepatuhan tenggat 1 bulan dan kewajiban SPTJM keterlambatan.
     *
     * @return array<string, mixed>
     */
    public function evaluate(Penugasan $penugasan, ?LaporanPerjadin $laporan = null, ?Carbon $asOf = null): array
    {
        $laporan = $laporan ?? $penugasan->laporanPerjadin;
        $now = $asOf ?? now();

        $deadline = $laporan?->batas_pengajuan_at
            ? $laporan->batas_pengajuan_at->copy()->endOfDay()
            : $this->calculateDeadline($penugasan);

        $riwayatStatus = $penugasan->riwayatPengajuan?->status;
        $isLegacySettled = $laporan?->diajukan_pencairan_at === null && (
            $riwayatStatus === Constants::STATUS_PENGAJUAN_DICAIRKAN
            || ($riwayatStatus === Constants::STATUS_PENGAJUAN_DIKUMPULKAN && $this->isBeforeCutoff($penugasan))
        );

        $isSubmitted = $laporan?->diajukan_pencairan_at !== null || $isLegacySettled;
        $referenceTime = $laporan->diajukan_pencairan_at ?? $now;
        $isLate = ! $isLegacySettled && $deadline !== null && $referenceTime->gt($deadline);

        $sisaHari = $deadline !== null
            ? (int) $now->copy()->startOfDay()->diffInDays($deadline->copy()->startOfDay(), false)
            : null;

        if ($isSubmitted) {
            $statusTenggat = 'SELESAI_DIAJUKAN';
        } elseif ($isLate) {
            $statusTenggat = 'TERLAMBAT';
        } elseif ($sisaHari !== null && $sisaHari <= 7) {
            $statusTenggat = 'MENDEKATI_BATAS';
        } else {
            $statusTenggat = 'AMAN';
        }

        return [
            'batas_pengajuan_at' => $deadline?->toDateString(),
            'sisa_hari' => $sisaHari,
            'is_terlambat' => $isLate,
            'wajib_sptjm' => $isLate,
            'status_tenggat' => $statusTenggat,
            'diajukan_pencairan_at' => $laporan?->diajukan_pencairan_at?->toIso8601String(),
            'alasan_keterlambatan' => $laporan?->alasan_keterlambatan,
            'sptjm_file_path' => $laporan?->sptjm_file_path,
            'sptjm_file_url' => $laporan?->sptjm_file_path ? asset('storage/'.ltrim($laporan->sptjm_file_path, '/')) : null,
            'status_dispensasi' => $laporan->status_dispensasi ?? LaporanPerjadin::DISPENSASI_NONE,
            'url_cetak_sptjm' => url("/cetak/laporan-perjadin/{$penugasan->id}/sptjm"),
        ];
    }

    /**
     * Temukan penugasan perjadin/translok aktif yang belum diajukan pencairannya dan jatuh pada H-7 / H-3 / H-1.
     *
     * @param  list<int>  $daysBefore
     * @return Collection<int, array{penugasan: Penugasan, evaluation: array<string, mixed>}>
     */
    public function findDueForReminder(?Carbon $asOf = null, array $daysBefore = [7, 3, 1], bool $skipAlreadyRemindedStage = true): Collection
    {
        $now = $asOf ?? now();

        $query = Penugasan::query()
            ->with(['pegawai', 'mitra', 'kegiatan', 'suratTugas', 'riwayatPengajuan', 'laporanPerjadin'])
            ->whereNotNull('tgl_akhir_tugas')
            ->whereHas('riwayatPengajuan', function ($q) {
                $q->whereIn('status', [
                    Constants::STATUS_PENGAJUAN_DISETUJUI,
                    Constants::STATUS_PENGAJUAN_DICETAK,
                    Constants::STATUS_PENGAJUAN_DIKUMPULKAN,
                ]);
            });

        TranslokQuotaService::applyPerjadinOrTranslokFilter($query);
        $cutoff = $this->getCutoffDate();
        if ($cutoff !== null) {
            $query->whereDate('tgl_akhir_tugas', '>=', $cutoff->toDateString());
        }

        $penugasans = $query->get();

        $results = collect();

        foreach ($penugasans as $penugasan) {
            if ($penugasan->laporanPerjadin?->diajukan_pencairan_at !== null) {
                continue;
            }

            $eval = $this->evaluate($penugasan, $penugasan->laporanPerjadin, $now);
            if ($eval['status_tenggat'] === 'SELESAI_DIAJUKAN') {
                continue;
            }

            if ($eval['sisa_hari'] !== null && in_array($eval['sisa_hari'], $daysBefore, true)) {
                $stage = "H-{$eval['sisa_hari']}";
                if ($skipAlreadyRemindedStage && (
                    $penugasan->laporanPerjadin?->last_deadline_reminded_stage === $stage
                    || Cache::has("perjadin_deadline_reminded:{$penugasan->id}:{$stage}")
                )) {
                    continue;
                }

                $results->push([
                    'penugasan' => $penugasan,
                    'evaluation' => $eval,
                ]);
            }
        }

        return $results;
    }
}
