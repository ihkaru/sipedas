<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $alokasi_translok_id
 * @property string $kegiatan_id
 * @property int|null $penugasan_id
 * @property \Illuminate\Support\Carbon $tanggal
 * @property string|null $level_lokasi
 * @property array<int, array<string, mixed>>|null $lokasi_tujuan
 * @property string|null $transportasi
 * @property string|null $foto_path
 * @property \Illuminate\Support\Carbon|null $foto_taken_at
 * @property string|null $foto_latitude
 * @property string|null $foto_longitude
 * @property string|null $foto_lokasi_label
 * @property string|null $catatan_lapangan
 * @property bool $sudah_dikumpulkan
 * @property \Illuminate\Support\Carbon|null $dikumpulkan_at
 * @property string|null $dikumpulkan_by_nip
 * @property string|null $catatan_pengumpulan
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
        'foto_path',
        'foto_taken_at',
        'foto_latitude',
        'foto_longitude',
        'foto_lokasi_label',
        'catatan_lapangan',
        'sudah_dikumpulkan',
        'dikumpulkan_at',
        'dikumpulkan_by_nip',
        'catatan_pengumpulan',
    ];

    protected $casts = [
        'tanggal' => 'date',
        'lokasi_tujuan' => 'array',
        'foto_taken_at' => 'datetime',
        'sudah_dikumpulkan' => 'boolean',
        'dikumpulkan_at' => 'datetime',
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
