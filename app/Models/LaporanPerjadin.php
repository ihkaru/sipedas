<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $penugasan_id
 * @property \Illuminate\Support\Carbon|null $tanggal_laporan
 * @property \Illuminate\Support\Carbon|null $batas_pengajuan_at
 * @property \Illuminate\Support\Carbon|null $diajukan_pencairan_at
 * @property bool $is_terlambat
 * @property string|null $alasan_keterlambatan
 * @property string|null $sptjm_file_path
 * @property string $status_dispensasi
 * @property string|null $last_deadline_reminded_stage
 * @property \Illuminate\Support\Carbon|null $last_deadline_reminded_at
 * @property array<string, mixed>|null $isi_kegiatan
 * @property array<string, mixed>|null $hasil_kegiatan
 * @property array<int, string>|null $foto_dokumentasi
 * @property-read \App\Models\Penugasan|null $penugasan
 */
class LaporanPerjadin extends Model
{
    use HasFactory;

    public const DISPENSASI_NONE = 'NONE';
    public const DISPENSASI_MENUNGGU_PPK = 'MENUNGGU_PPK';
    public const DISPENSASI_DISETUJUI = 'DISETUJUI';
    public const DISPENSASI_DITOLAK = 'DITOLAK';

    protected $fillable = [
        'penugasan_id',
        'tanggal_laporan',
        'batas_pengajuan_at',
        'diajukan_pencairan_at',
        'is_terlambat',
        'alasan_keterlambatan',
        'sptjm_file_path',
        'status_dispensasi',
        'last_deadline_reminded_stage',
        'last_deadline_reminded_at',
        'isi_kegiatan',
        'hasil_kegiatan',
        'foto_dokumentasi',
    ];

    protected $casts = [
        'tanggal_laporan' => 'date',
        'batas_pengajuan_at' => 'date',
        'diajukan_pencairan_at' => 'datetime',
        'is_terlambat' => 'boolean',
        'last_deadline_reminded_at' => 'datetime',
        'isi_kegiatan' => 'array',
        'hasil_kegiatan' => 'array',
        'foto_dokumentasi' => 'array',
    ];

    public function penugasan(): BelongsTo
    {
        return $this->belongsTo(Penugasan::class);
    }
}
