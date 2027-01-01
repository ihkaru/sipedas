<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BackofficePokItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'snapshot_id',
        'item_key',
        'kode_pok',
        'kode_program',
        'uraian_program',
        'kode_kegiatan',
        'uraian_kegiatan',
        'kode_kro',
        'uraian_kro',
        'kode_ro',
        'uraian_ro',
        'kode_komponen',
        'uraian_komponen',
        'kode_subkomponen',
        'uraian_subkomponen',
        'kode_akun',
        'uraian_akun',
        'nomor_urut',
        'uraian',
        'kode_ib',
        'volume',
        'satuan',
        'volume_label',
        'harga_satuan',
        'pagu_awal',
        'pagu',
        'self_blocking',
        'booked',
        'realisasi',
        'sisa',
    ];

    protected $casts = [
        'volume' => 'decimal:3',
        'harga_satuan' => 'decimal:2',
        'pagu_awal' => 'decimal:2',
        'pagu' => 'decimal:2',
        'self_blocking' => 'decimal:2',
        'booked' => 'decimal:2',
        'realisasi' => 'decimal:2',
        'sisa' => 'decimal:2',
    ];

    public function snapshot(): BelongsTo
    {
        return $this->belongsTo(BackofficePokSnapshot::class, 'snapshot_id');
    }

    public static function buildItemKey(string $kodePok): string
    {
        $normalized = strtoupper(trim(preg_replace('/\s+/', ' ', $kodePok) ?? $kodePok));

        return hash('sha256', $normalized);
    }

    /**
     * Pisahkan "40 DOK" atau "12.5 OB" menjadi [volume, satuan].
     *
     * @return array{0: ?float, 1: ?string}
     */
    public static function parseVolumeLabel(?string $label): array
    {
        $clean = trim((string) $label);
        if ($clean === '') {
            return [null, null];
        }

        if (preg_match('/^([0-9]+(?:[.,][0-9]+)?)\s*(.*)$/', $clean, $m)) {
            $num = (float) str_replace(',', '.', $m[1]);
            $unit = trim($m[2]);

            return [$num, $unit !== '' ? substr($unit, 0, 50) : null];
        }

        return [null, substr($clean, 0, 50)];
    }
}
