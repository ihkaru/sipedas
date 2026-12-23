<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ManmitSyncRun extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'api_key_id',
        'mode',
        'satker_kode',
        'extension_version',
        'scope',
        'stats',
        'status',
        'error_message',
        'started_at',
        'finished_at',
    ];

    protected $casts = [
        'scope' => 'array',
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
}
