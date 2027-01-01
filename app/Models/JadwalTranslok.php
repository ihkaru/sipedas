<?php

namespace App\Models;

use App\Services\PerjadinDeadlineService;
use App\Services\SuratTugas\TranslokQuotaService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $alokasi_translok_id
 * @property string $kegiatan_id
 * @property int|null $penugasan_id
 * @property \Illuminate\Support\Carbon $tanggal
 * @property string|null $level_lokasi
 * @property array<int, array<string, mixed>>|null $lokasi_tujuan
 * @property string|null $transportasi
 * @property bool $sudah_dikumpulkan
 * @property \Illuminate\Support\Carbon|null $dikumpulkan_at
 * @property string|null $dikumpulkan_by_nip
 * @property string|null $catatan_pengumpulan
 * @property \Illuminate\Support\Carbon|null $last_uncollected_reminded_at
 * @property \Illuminate\Support\Carbon|null $reminded_h1_at
 * @property \Illuminate\Support\Carbon|null $reminded_h0_pagi_at
 * @property \Illuminate\Support\Carbon|null $reminded_h0_siang_at
 * @property \Illuminate\Support\Carbon|null $reminded_h1_post_at
 * @property \Illuminate\Support\Carbon|null $last_nudged_at
 * @property \Illuminate\Support\Carbon|null $visum_dicap_at
 * @property-read \App\Models\AlokasiTranslok|null $alokasiTranslok
 * @property-read \App\Models\Kegiatan|null $kegiatan
 * @property-read \App\Models\Penugasan|null $penugasan
 * @property-read string $ringkasan_lokasi
 * @property-read int $lama_hari_belum_kumpul
 */
class JadwalTranslok extends Model
{
    use HasFactory;

    protected $fillable = [
        'alokasi_translok_id',
        'kegiatan_id',
        'penugasan_id',
        'tanggal',
        'level_lokasi',
        'lokasi_tujuan',
        'transportasi',
        'sudah_dikumpulkan',
        'dikumpulkan_at',
        'dikumpulkan_by_nip',
        'catatan_pengumpulan',
        'last_uncollected_reminded_at',
        'reminded_h1_at',
        'reminded_h0_pagi_at',
        'reminded_h0_siang_at',
        'reminded_h1_post_at',
        'last_nudged_at',
        'visum_dicap_at',
    ];

    protected $casts = [
        'tanggal' => 'date',
        'lokasi_tujuan' => 'array',
        'sudah_dikumpulkan' => 'boolean',
        'dikumpulkan_at' => 'datetime',
        'last_uncollected_reminded_at' => 'datetime',
        'reminded_h1_at' => 'datetime',
        'reminded_h0_pagi_at' => 'datetime',
        'reminded_h0_siang_at' => 'datetime',
        'reminded_h1_post_at' => 'datetime',
        'last_nudged_at' => 'datetime',
        'visum_dicap_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<AlokasiTranslok, $this>
     */
    public function alokasiTranslok(): BelongsTo
    {
        return $this->belongsTo(AlokasiTranslok::class, 'alokasi_translok_id', 'id');
    }

    /**
     * @return BelongsTo<Kegiatan, $this>
     */
    public function kegiatan(): BelongsTo
    {
        return $this->belongsTo(Kegiatan::class, 'kegiatan_id', 'id');
    }

    /**
     * @return BelongsTo<Penugasan, $this>
     */
    public function penugasan(): BelongsTo
    {
        return $this->belongsTo(Penugasan::class, 'penugasan_id', 'id');
    }

    protected function ringkasanLokasi(): Attribute
    {
        return Attribute::make(
            get: fn (): string => AlokasiTranslok::formatLokasiRows(
                (string) ($this->level_lokasi ?? ''),
                is_array($this->lokasi_tujuan) ? $this->lokasi_tujuan : []
            )
        );
    }

    /**
     * Filter hanya jadwal translok aktif (belum punya ST atau ST-nya berstatus aktif).
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public static function applyActiveFilter(Builder $query): Builder
    {
        return $query->where(function (Builder $q): void {
            $q->whereNull('penugasan_id')
                ->orWhereHas('penugasan.riwayatPengajuan', fn (Builder $rq) => $rq->whereIn('status', TranslokQuotaService::ACTIVE_STATUSES));
        });
    }

    /**
     * Tentukan apakah jadwal belum dikumpulkan dan melewati batas pengajuan 1 bulan.
     */
    public function isOverdueDeadline(?Carbon $asOf = null): bool
    {
        if ($this->sudah_dikumpulkan) {
            return false;
        }

        if ($this->penugasan) {
            $eval = app(PerjadinDeadlineService::class)->evaluate($this->penugasan, $this->penugasan->laporanPerjadin, $asOf);

            return (bool) ($eval['is_terlambat'] ?? false);
        }

        if (! $this->tanggal) {
            return false;
        }

        return ($asOf ?? now())->gt($this->tanggal->copy()->addMonthNoOverflow()->endOfDay());
    }

    protected function lamaHariBelumKumpul(): Attribute
    {
        return Attribute::make(
            get: function (): int {
                if ($this->sudah_dikumpulkan || ! $this->tanggal) {
                    return 0;
                }

                return max(0, (int) $this->tanggal->copy()->startOfDay()->diffInDays(now()->startOfDay(), false));
            }
        );
    }
}
