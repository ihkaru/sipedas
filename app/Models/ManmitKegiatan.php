<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ManmitKegiatan extends Model
{
    use HasFactory;

    public const STATUS_NEW = 'new';
    public const STATUS_LEGACY_PROTECTED = 'legacy_protected';
    public const STATUS_LINKED_MANUAL = 'linked_manual';
    public const STATUS_CREATED_NEW = 'created_new';
    public const STATUS_IGNORED = 'ignored';

    protected $fillable = [
        'kd_survei',
        'id_kegiatan',
        'nama_kegiatan',
        'sync_key',
        'nama_survei',
        'tgl_mulai',
        'tgl_selesai',
        'tgl_rek_mulai',
        'tgl_rek_selesai',
        'is_cocard_published',
        'view_mitra',
        'source_endpoint',
        'kegiatan_manmit_id',
        'match_status',
        'legacy_candidate_id',
        'is_legacy_protected',
        'raw_payload',
        'first_seen_at',
        'last_synced_at',
    ];

    protected $casts = [
        'tgl_mulai' => 'date',
        'tgl_selesai' => 'date',
        'tgl_rek_mulai' => 'date',
        'tgl_rek_selesai' => 'date',
        'is_cocard_published' => 'boolean',
        'view_mitra' => 'boolean',
        'is_legacy_protected' => 'boolean',
        'raw_payload' => 'array',
        'first_seen_at' => 'datetime',
        'last_synced_at' => 'datetime',
    ];

    public static function buildSyncKey(string $kdSurvei, string $idKegiatan, string $namaKegiatan): string
    {
        $normalized = strtoupper(trim($kdSurvei)).'|'.trim($idKegiatan).'|'.strtolower(trim($namaKegiatan));

        return hash('sha256', $normalized);
    }

    public function kegiatanManmit(): BelongsTo
    {
        return $this->belongsTo(KegiatanManmit::class, 'kegiatan_manmit_id', 'id');
    }

    public function pesertas(): HasMany
    {
        return $this->hasMany(ManmitPeserta::class, 'manmit_kegiatan_id');
    }

    public static function statusLabels(): array
    {
        return [
            self::STATUS_NEW => 'Baru (Belum Dipetakan)',
            self::STATUS_LEGACY_PROTECTED => 'Terdeteksi Legacy (Dilindungi)',
            self::STATUS_LINKED_MANUAL => 'Terhubung Manual',
            self::STATUS_CREATED_NEW => 'Dibuat Baru dari Manmit',
            self::STATUS_IGNORED => 'Diabaikan',
        ];
    }
}
