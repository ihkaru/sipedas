<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BackofficePokSnapshot extends Model
{
    use HasFactory;

    protected $fillable = [
        'tahun',
        'as_of_date',
        'server_generated_at',
        'satker_id',
        'satker_kode',
        'satker_nama',
        'organisasi_kode',
        'organisasi_nama',
        'mode',
        'judul',
        'payload_hash',
        'total_pagu_awal',
        'total_pagu',
        'total_self_blocking',
        'total_booked',
        'total_realisasi',
        'total_sisa',
        'items_count',
        'nodes_count',
        'is_latest',
        'user_id',
        'api_key_id',
        'synced_at',
    ];

    protected $casts = [
        'tahun' => 'integer',
        'as_of_date' => 'date',
        'server_generated_at' => 'datetime',
        'total_pagu_awal' => 'decimal:2',
        'total_pagu' => 'decimal:2',
        'total_self_blocking' => 'decimal:2',
        'total_booked' => 'decimal:2',
        'total_realisasi' => 'decimal:2',
        'total_sisa' => 'decimal:2',
        'items_count' => 'integer',
        'nodes_count' => 'integer',
        'is_latest' => 'boolean',
        'synced_at' => 'datetime',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(BackofficePokItem::class, 'snapshot_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function apiKey(): BelongsTo
    {
        return $this->belongsTo(ApiKey::class);
    }

    public function scopeLatestFor(object $query, string $satkerKode, int $tahun)
    {
        return $query->where('satker_kode', $satkerKode)
            ->where('tahun', $tahun)
            ->where('is_latest', true);
    }
}
