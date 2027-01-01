<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int|null $user_id
 * @property string|null $nip
 * @property string $client_uuid
 * @property string $status
 * @property int|null $penugasan_id
 * @property string $storage_disk
 * @property string $storage_key
 * @property string|null $mime_type
 * @property int $size_bytes
 * @property string|null $sha256
 * @property Carbon|null $captured_at
 * @property float|null $device_latitude
 * @property float|null $device_longitude
 * @property float|null $accuracy_m
 * @property Carbon $effective_taken_at
 * @property float|null $effective_latitude
 * @property float|null $effective_longitude
 * @property string|null $alamat_terdeteksi
 * @property string|null $catatan
 * @property string $coord_source
 * @property string $time_source
 * @property bool $is_manual_override
 * @property Carbon|null $linked_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class FieldPhoto extends Model
{
    use HasFactory;

    public const STATUS_UNLINKED = 'UNLINKED';

    public const STATUS_LINKED = 'LINKED';

    public const STATUS_ARCHIVED = 'ARCHIVED';

    public const SOURCE_GPS_DEVICE = 'GPS_DEVICE';

    public const SOURCE_DEVICE_CLOCK = 'DEVICE_CLOCK';

    public const SOURCE_EXIF = 'EXIF';

    public const SOURCE_MANUAL_ADJUSTED = 'MANUAL_ADJUSTED';

    protected $fillable = [
        'user_id',
        'nip',
        'client_uuid',
        'status',
        'penugasan_id',
        'storage_disk',
        'storage_key',
        'mime_type',
        'size_bytes',
        'sha256',
        'captured_at',
        'device_latitude',
        'device_longitude',
        'accuracy_m',
        'effective_taken_at',
        'effective_latitude',
        'effective_longitude',
        'alamat_terdeteksi',
        'catatan',
        'coord_source',
        'time_source',
        'is_manual_override',
        'linked_at',
    ];

    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
            'captured_at' => 'datetime',
            'effective_taken_at' => 'datetime',
            'linked_at' => 'datetime',
            'device_latitude' => 'float',
            'device_longitude' => 'float',
            'effective_latitude' => 'float',
            'effective_longitude' => 'float',
            'accuracy_m' => 'float',
            'is_manual_override' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function penugasan(): BelongsTo
    {
        return $this->belongsTo(Penugasan::class);
    }

    public function scopeOwnedBy($query, User $user)
    {
        $user->loadMissing('pegawai');
        $nip = $user->pegawai?->nip;

        return $query->where(function ($q) use ($user, $nip): void {
            $q->where('user_id', $user->id);
            if (! empty($nip)) {
                $q->orWhere('nip', $nip);
            }
        });
    }
}
