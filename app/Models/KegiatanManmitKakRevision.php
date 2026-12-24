<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Arsip snapshot versi KAK Induk yang telah digantikan (mis. setelah revisi POK Backoffice).
 */
class KegiatanManmitKakRevision extends Model
{
    protected $table = 'kegiatan_manmit_kak_revisions';

    protected $fillable = [
        'kegiatan_manmit_id',
        'version_number',
        'pok_snapshot_id',
        'pok_as_of_date',
        'total_pagu',
        'total_sisa',
        'reason',
        'kak_payload_json',
        'created_by_user_id',
    ];

    protected $casts = [
        'version_number' => 'integer',
        'pok_as_of_date' => 'date',
        'total_pagu' => 'decimal:2',
        'total_sisa' => 'decimal:2',
        'kak_payload_json' => 'array',
    ];

    /**
     * @return BelongsTo<KegiatanManmit, $this>
     */
    public function kegiatanManmit(): BelongsTo
    {
        return $this->belongsTo(KegiatanManmit::class, 'kegiatan_manmit_id', 'id');
    }
}
