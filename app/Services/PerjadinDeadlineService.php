<?php

namespace App\Services;

use App\Models\LaporanPerjadin;
use App\Models\Penugasan;
use App\Supports\Constants;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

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

        $isSubmitted = $laporan?->diajukan_pencairan_at !== null;
        $referenceTime = $laporan->diajukan_pencairan_at ?? $now;
        $isLate = $deadline !== null && $referenceTime->gt($deadline);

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
            'status_dispensasi' => $laporan->status_dispensasi ?? LaporanPerjadin::DISPENSASI_NONE,
            'url_cetak_sptjm' => url("/cetak/laporan-perjadin/{$penugasan->id}/sptjm"),
        ];
    }

    /**
     * Temukan penugasan SPPD aktif yang belum diajukan pencairannya dan jatuh pada H-7 / H-3 / H-1.
     *
     * @param  list<int>  $daysBefore
     * @return Collection<int, array{penugasan: Penugasan, evaluation: array<string, mixed>}>
     */
    public function findDueForReminder(?Carbon $asOf = null, array $daysBefore = [7, 3, 1]): Collection
    {
        $now = $asOf ?? now();

        $penugasans = Penugasan::query()
            ->with(['pegawai', 'mitra', 'kegiatan', 'suratTugas', 'riwayatPengajuan', 'laporanPerjadin'])
            ->where('jenis_surat_tugas', '!=', Constants::NON_SPPD)
            ->whereNotNull('tgl_akhir_tugas')
            ->whereHas('riwayatPengajuan', function ($q) {
                $q->whereIn('status', [
                    Constants::STATUS_PENGAJUAN_DISETUJUI,
                    Constants::STATUS_PENGAJUAN_DICETAK,
                    Constants::STATUS_PENGAJUAN_DIKUMPULKAN,
                ]);
            })
            ->get();

        $results = collect();

        foreach ($penugasans as $penugasan) {
            if ($penugasan->laporanPerjadin?->diajukan_pencairan_at !== null) {
                continue;
            }

            $eval = $this->evaluate($penugasan, $penugasan->laporanPerjadin, $now);
            if ($eval['sisa_hari'] !== null && in_array($eval['sisa_hari'], $daysBefore, true)) {
                $results->push([
                    'penugasan' => $penugasan,
                    'evaluation' => $eval,
                ]);
            }
        }

        return $results;
    }
}
