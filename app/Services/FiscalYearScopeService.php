<?php

namespace App\Services;

use App\Models\FieldPhoto;
use App\Models\Penugasan;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Mengelola cakupan Tahun Anggaran (Fiscal Year Rollover) untuk seluruh API PWA.
 * Prinsip: default ke tahun aktif (non-destruktif), ST lintas tahun tetap aktif
 * selama `tgl_akhir_tugas >= 1 Jan`, dan arsip tetap dapat diakses via `?tahun=`
 * atau `?include_archived=true`.
 */
class FiscalYearScopeService
{
    public function graceDays(): int
    {
        return max(0, (int) config('pwa.fiscal_cutoff_grace_days', 0));
    }

    public function activeYear(?Carbon $now = null): int
    {
        $ref = $now ? $now->copy() : now();
        $grace = $this->graceDays();
        if ($grace > 0 && $ref->month === 1 && $ref->day <= $grace) {
            return $ref->year - 1;
        }

        return $ref->year;
    }

    /**
     * @return array{tahun: ?int, active_year: int, include_archived: bool, is_archived: bool}
     */
    public function resolveFilter(Request $request, ?Carbon $now = null): array
    {
        $activeYear = $this->activeYear($now);
        $includeArchived = $request->boolean('include_archived', false);

        if ($request->filled('tahun')) {
            $parsed = (int) $request->query('tahun');
            if ($parsed >= 2000 && $parsed <= 2100) {
                return [
                    'tahun' => $parsed,
                    'active_year' => $activeYear,
                    'include_archived' => $includeArchived,
                    'is_archived' => $parsed < $activeYear,
                ];
            }
        }

        if ($includeArchived) {
            return [
                'tahun' => null,
                'active_year' => $activeYear,
                'include_archived' => true,
                'is_archived' => false,
            ];
        }

        return [
            'tahun' => $activeYear,
            'active_year' => $activeYear,
            'include_archived' => false,
            'is_archived' => false,
        ];
    }

    /**
     * Filter penugasan yang rentang tugasnya bersinggungan dengan tahun yang diminta.
     * Contoh: ST 29 Des 2026 - 2 Jan 2027 tetap muncul di tahun 2026 maupun 2027.
     * Bila `$includeFuture = true` (default tahun aktif tanpa `?tahun=`), ST mendatang
     * yang sudah terbit untuk awal tahun berikutnya (mis. 4 Jan 2027 saat 30 Des 2026)
     * tetap ikut tampil.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public function applyPenugasanYearScope(Builder $query, ?int $tahun, bool $includeFuture = false): Builder
    {
        if ($tahun === null) {
            return $query;
        }

        $startOfYear = Carbon::create($tahun, 1, 1)->toDateString();
        $endOfYear = Carbon::create($tahun, 12, 31)->toDateString();

        return $query->where(function (Builder $q) use ($startOfYear, $endOfYear, $includeFuture): void {
            if (! $includeFuture) {
                $q->whereDate('tgl_mulai_tugas', '<=', $endOfYear);
            }
            $q->where(function (Builder $eq) use ($startOfYear): void {
                $eq->whereDate('tgl_akhir_tugas', '>=', $startOfYear)
                    ->orWhere(function (Builder $nf) use ($startOfYear): void {
                        $nf->whereNull('tgl_akhir_tugas')
                            ->whereDate('tgl_mulai_tugas', '>=', $startOfYear);
                    });
            });
        });
    }

    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public function applyJadwalYearScope(Builder $query, ?int $tahun): Builder
    {
        if ($tahun === null) {
            return $query;
        }

        $startOfYear = Carbon::create($tahun, 1, 1)->toDateString();
        $endOfYear = Carbon::create($tahun, 12, 31)->toDateString();

        return $query->whereBetween(DB::raw('DATE(tanggal)'), [$startOfYear, $endOfYear]);
    }

    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public function applyFieldPhotoYearScope(Builder $query, ?int $tahun): Builder
    {
        if ($tahun === null) {
            return $query;
        }

        $start = Carbon::create($tahun, 1, 1, 0, 0, 0)->toDateTimeString();
        $end = Carbon::create($tahun, 12, 31, 23, 59, 59)->toDateTimeString();

        return $query->whereBetween('effective_taken_at', [$start, $end]);
    }

    public function fiscalYearForPenugasan(Penugasan $penugasan): int
    {
        $endDate = $penugasan->tgl_akhir_tugas ?? $penugasan->tgl_mulai_tugas;
        if ($endDate) {
            return Carbon::parse($endDate)->year;
        }

        return $this->activeYear();
    }

    public function fiscalYearForDate(mixed $date): int
    {
        if ($date) {
            return Carbon::parse($date)->year;
        }

        return $this->activeYear();
    }

    public function isArchivedYear(int $year, ?Carbon $now = null): bool
    {
        return $year < $this->activeYear($now);
    }

    /**
     * @return list<int>
     */
    public function availableYearsForUser(User $user, ?Carbon $now = null): array
    {
        $activeYear = $this->activeYear($now);
        $years = [$activeYear => true];

        $user->loadMissing('pegawai');
        $nip = $user->pegawai?->nip;

        if (! empty($nip)) {
            $penugasanDates = Penugasan::query()
                ->where('nip', $nip)
                ->selectRaw('tgl_mulai_tugas, tgl_akhir_tugas')
                ->get();

            foreach ($penugasanDates as $row) {
                if ($row->tgl_mulai_tugas) {
                    $years[Carbon::parse($row->tgl_mulai_tugas)->year] = true;
                }
                if ($row->tgl_akhir_tugas) {
                    $years[Carbon::parse($row->tgl_akhir_tugas)->year] = true;
                }
            }
        }

        $photoDates = FieldPhoto::query()
            ->ownedBy($user)
            ->pluck('effective_taken_at');

        foreach ($photoDates as $dt) {
            if ($dt) {
                $years[Carbon::parse($dt)->year] = true;
            }
        }

        $list = array_map('intval', array_keys($years));
        rsort($list);

        return $list;
    }

    /**
     * @param  array{tahun: ?int, active_year: int, include_archived: bool, is_archived: bool}  $filter
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    public function buildMeta(array $filter, User $user, array $extra = []): array
    {
        return array_merge($extra, [
            'tahun_aktif' => $filter['active_year'],
            'tahun' => $filter['tahun'],
            'is_archived' => $filter['is_archived'],
            'available_years' => $this->availableYearsForUser($user),
        ]);
    }
}
