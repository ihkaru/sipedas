<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Referensi resmi Kode Klasifikasi Arsip BPS (disinkronkan dari tab Klasifikasi Agenda Surat).
 *
 * @property int $id
 * @property string $kode
 * @property string|null $kelompok
 * @property string $uraian
 * @property bool $aktif
 */
class KlasifikasiSurat extends Model
{
    use HasFactory;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'aktif' => 'boolean',
        ];
    }

    public function getLabelAttribute(): string
    {
        return "{$this->kode} — {$this->uraian}";
    }
}
