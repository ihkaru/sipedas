<?php

namespace App\Models;

use App\Supports\Constants;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $kegiatan_id
 * @property string $jenis_petugas
 * @property string|null $nip
 * @property string|null $id_sobat
 * @property string|null $peran
 * @property int $kuota_translok
 * @property string|null $level_lokasi_mitra
 * @property array<int, array<string, mixed>>|null $lokasi_penugasan
 * @property int|null $penugasan_mitra_id
 * @property string|null $catatan
 * @property \Illuminate\Support\Carbon|null $last_incomplete_reminded_at
 * @property \Illuminate\Support\Carbon|null $last_notified_at
 * @property \Illuminate\Support\Carbon|null $last_nudged_at
 * @property-read \App\Models\Kegiatan|null $kegiatan
 * @property-read \App\Models\Pegawai|null $pegawai
 * @property-read \App\Models\Mitra|null $mitra
 * @property-read \App\Models\Penugasan|null $penugasanMitra
 * @property-read string $nama_petugas
 * @property-read string $kode_petugas
 * @property-read string $lokasi_mitra_ringkas
 */
class AlokasiTranslok extends Model
{
    use HasFactory;

    public const JENIS_PEGAWAI = 'PEGAWAI';
    public const JENIS_MITRA = 'MITRA';

    public const PERAN_OPTIONS = [
        'PEGAWAI' => 'Pegawai Organik',
        'PML' => 'PML (Pengawas)',
        'PPL' => 'PPL (Pencacah)',
        'LAINNYA' => 'Lainnya',
    ];

    protected $fillable = [
        'kegiatan_id',
        'jenis_petugas',
        'nip',
        'id_sobat',
        'peran',
        'kuota_translok',
        'level_lokasi_mitra',
        'lokasi_penugasan',
        'penugasan_mitra_id',
        'catatan',
        'last_incomplete_reminded_at',
        'last_notified_at',
        'last_nudged_at',
    ];

    protected $casts = [
        'kuota_translok' => 'integer',
        'lokasi_penugasan' => 'array',
        'penugasan_mitra_id' => 'integer',
        'last_incomplete_reminded_at' => 'datetime',
        'last_notified_at' => 'datetime',
        'last_nudged_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<Kegiatan, $this>
     */
    public function kegiatan(): BelongsTo
    {
        return $this->belongsTo(Kegiatan::class, 'kegiatan_id', 'id');
    }

    /**
     * @return BelongsTo<Pegawai, $this>
     */
    public function pegawai(): BelongsTo
    {
        return $this->belongsTo(Pegawai::class, 'nip', 'nip');
    }

    /**
     * @return BelongsTo<Mitra, $this>
     */
    public function mitra(): BelongsTo
    {
        return $this->belongsTo(Mitra::class, 'id_sobat', 'id_sobat');
    }

    /**
     * @return BelongsTo<Penugasan, $this>
     */
    public function penugasanMitra(): BelongsTo
    {
        return $this->belongsTo(Penugasan::class, 'penugasan_mitra_id', 'id');
    }

    /**
     * @return HasMany<JadwalTranslok, $this>
     */
    public function jadwalTransloks(): HasMany
    {
        return $this->hasMany(JadwalTranslok::class, 'alokasi_translok_id', 'id');
    }

    protected function namaPetugas(): Attribute
    {
        return Attribute::make(
            get: fn (): string => $this->jenis_petugas === self::JENIS_MITRA
                ? ($this->mitra->nama_1 ?? $this->id_sobat ?? '-')
                : ($this->pegawai->nama ?? $this->nip ?? '-')
        );
    }

    protected function kodePetugas(): Attribute
    {
        return Attribute::make(
            get: fn (): string => $this->jenis_petugas === self::JENIS_MITRA
                ? ($this->id_sobat ?? '-')
                : ($this->nip ?? '-')
        );
    }

    protected function lokasiMitraRingkas(): Attribute
    {
        return Attribute::make(
            get: fn (): string => self::formatLokasiRows(
                (string) ($this->level_lokasi_mitra ?? ''),
                is_array($this->lokasi_penugasan) ? $this->lokasi_penugasan : []
            )
        );
    }

    /**
     * Format daftar baris lokasi JSON menjadi teks ringkas terbaca manusia.
     *
     * @param  array<int, array<string, mixed>>  $rows
     */
    public static function formatLokasiRows(string $level, array $rows): string
    {
        if (empty($rows)) {
            return '-';
        }

        $indexed = MasterSls::getIndexedSls();
        $labels = [];

        foreach ($rows as $row) {
            if ($level === Constants::LEVEL_PENUGASAN_NAMA_TEMPAT) {
                $tempat = trim((string) ($row['nama_tempat'] ?? $row['nama_tempat_tujuan'] ?? ''));
                if ($tempat !== '') {
                    $labels[] = $tempat;
                }
                continue;
            }

            if ($level === Constants::LEVEL_PENUGASAN_DESA_KELURAHAN) {
                $desaIds = (array) ($row['desa_kel_ids'] ?? (isset($row['desa_kel_id']) ? [$row['desa_kel_id']] : []));
                foreach ($desaIds as $desaId) {
                    $sls = $indexed['by_desa'][(string) $desaId] ?? null;
                    if ($sls) {
                        $labels[] = ucwords(strtolower("{$sls->desa_kel} ({$sls->kecamatan})"));
                    }
                }
                continue;
            }

            if ($level === Constants::LEVEL_PENUGASAN_KECAMATAN) {
                $kecIds = (array) ($row['kecamatan_ids'] ?? (isset($row['kecamatan_id']) ? [$row['kecamatan_id']] : []));
                foreach ($kecIds as $kecId) {
                    $sls = $indexed['by_kec'][(string) $kecId] ?? null;
                    if ($sls) {
                        $labels[] = 'Kec. ' . ucwords(strtolower((string) $sls->kecamatan));
                    }
                }
                continue;
            }

            if ($level === Constants::LEVEL_PENUGASAN_KABUPATEN_KOTA) {
                $kabIds = (array) ($row['kabkot_ids'] ?? (isset($row['kabkot_id']) ? [$row['kabkot_id']] : []));
                foreach ($kabIds as $kabId) {
                    $sls = $indexed['by_kab'][(string) $kabId] ?? null;
                    if ($sls) {
                        $labels[] = ucwords(strtolower((string) $sls->kabkot));
                    }
                }
            }
        }

        $unique = array_values(array_unique(array_filter($labels)));

        return ! empty($unique) ? implode(', ', $unique) : '-';
    }
}
