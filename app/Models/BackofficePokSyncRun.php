<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BackofficePokSyncRun extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'api_key_id',
        'snapshot_id',
        'mode',
        'tahun',
        'satker_kode',
        'extension_version',
        'stats',
        'status',
        'error_message',
        'started_at',
        'finished_at',
    ];

    protected $casts = [
        'tahun' => 'integer',
        'stats' => 'array',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function apiKey(): BelongsTo
    {
        return $this->belongsTo(ApiKey::class);
    }

    public function snapshot(): BelongsTo
    {
        return $this->belongsTo(BackofficePokSnapshot::class, 'snapshot_id');
    }
}
