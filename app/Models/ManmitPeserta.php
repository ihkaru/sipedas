<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ManmitPeserta extends Model
{
    use HasFactory;

    protected $fillable = [
        'manmit_kegiatan_id',
        'id_mitra_manmit',
        'sobat_id',
        'mitra_id',
        'nama_lengkap',
        'id_posisi',
        'nama_pos',
        'status_manmit',
        'ket_status',
        'is_nik_verified',
        'kd_prov',
        'kd_kab',
        'manmit_created_at',
        'manmit_updated_at',
        'last_synced_at',
    ];

    protected $casts = [
        'is_nik_verified' => 'boolean',
        'manmit_created_at' => 'datetime',
        'manmit_updated_at' => 'datetime',
        'last_synced_at' => 'datetime',
    ];

    public function manmitKegiatan(): BelongsTo
    {
        return $this->belongsTo(ManmitKegiatan::class, 'manmit_kegiatan_id');
    }

    public function mitra(): BelongsTo
    {
        return $this->belongsTo(Mitra::class, 'mitra_id');
    }

    public function isDiterima(): bool
    {
        return strcasecmp(trim((string) $this->ket_status), 'Diterima') === 0
            || trim((string) $this->status_manmit) === '1';
    }
}
