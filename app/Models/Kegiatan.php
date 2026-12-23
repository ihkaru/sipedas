<?php

namespace App\Models;

use App\Services\SuratTugas\TranslokQuotaService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * @property string $id
 * @property string $nama
 * @property string|null $nomor_surat_referensi
 * @property string|null $tgl_awal_perjadin
 * @property string|null $tgl_akhir_perjadin
 * @property \Illuminate\Support\Carbon|null $target_pengumpulan_at
 * @property \Illuminate\Support\Carbon|null $last_pj_digest_at
 * @property string|null $pj_kegiatan_id
 * @property string|null $kegiatan_manmit_id
 * @property bool|null $has_translok
 * @property bool $enforce_kuota_translok
 * @property string|null $jenis_surat_tugas_default
 * @property string|null $level_lokasi_pegawai
 */
class Kegiatan extends Model
{
    use HasFactory;
    protected $guarded=[];
    protected $primaryKey = "id";
    public $incrementing = false;
    // In Laravel 6.0+ make sure to also set $keyType
    protected $keyType = 'string';

    protected $casts = [
        'has_translok' => 'boolean',
        'enforce_kuota_translok' => 'boolean',
        'target_pengumpulan_at' => 'date',
        'last_pj_digest_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<Pegawai, $this>
     */
    public function pj(): BelongsTo
    {
        return $this->belongsTo(Pegawai::class,"pj_kegiatan_id","nip");
    }
    /**
     * @return HasMany<Penugasan, $this>
     */
    public function penugasans(): HasMany
    {
        return $this->hasMany(Penugasan::class,"kegiatan_id","id");
    }

    /**
     * @return BelongsTo<KegiatanManmit, $this>
     */
    public function kegiatanManmit(): BelongsTo
    {
        return $this->belongsTo(KegiatanManmit::class, 'kegiatan_manmit_id', 'id');
    }

    /**
     * @return HasMany<AlokasiTranslok, $this>
     */
    public function alokasiTransloks(): HasMany
    {
        return $this->hasMany(AlokasiTranslok::class, 'kegiatan_id', 'id');
    }

    /**
     * @return HasMany<JadwalTranslok, $this>
     */
    public function jadwalTransloks(): HasMany
    {
        return $this->hasMany(JadwalTranslok::class, 'kegiatan_id', 'id');
    }

    /**
     * Buat slug unik untuk primary key `kegiatans.id`.
     */
    public static function generateUniqueSlug(string $nama): string
    {
        $baseSlug = Str::slug($nama);
        if ($baseSlug === '') {
            $baseSlug = 'kegiatan';
        }

        $slug = $baseSlug;
        $counter = 2;
        while (self::where('id', $slug)->exists()) {
            $slug = "{$baseSlug}-{$counter}";
            $counter++;
        }

        return $slug;
    }

    /**
     * Cek apakah kegiatan sudah memiliki Penugasan aktif (selain DITOLAK/DIBATALKAN).
     */
    public function hasActivePenugasans(): bool
    {
        return $this->penugasans()
            ->whereHas('riwayatPengajuan', fn ($q) => $q->whereIn('status', TranslokQuotaService::ACTIVE_STATUSES))
            ->exists();
    }

    /**
     * Tolak perubahan `jenis_surat_tugas_default` atau `has_translok` bila sudah ada ST aktif.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function assertConfigChangeAllowed(array $data): void
    {
        if (! $this->hasActivePenugasans()) {
            return;
        }

        if ($this->jenis_surat_tugas_default !== null
            && array_key_exists('jenis_surat_tugas_default', $data)
            && $data['jenis_surat_tugas_default'] !== $this->jenis_surat_tugas_default) {
            throw ValidationException::withMessages([
                'jenis_surat_tugas_default' => [
                    'Jenis Surat Tugas tidak dapat diubah karena kegiatan sudah memiliki Surat Tugas aktif. Gunakan tombol Duplikat untuk membuat kegiatan terpisah dalam Rangkaian yang sama.',
                ],
            ]);
        }

        if ($this->has_translok !== null
            && array_key_exists('has_translok', $data)
            && (bool) $data['has_translok'] !== (bool) $this->has_translok) {
            throw ValidationException::withMessages([
                'has_translok' => [
                    'Status alokasi translok tidak dapat diubah karena kegiatan sudah memiliki Surat Tugas aktif. Gunakan tombol Duplikat untuk membuat kegiatan terpisah dalam Rangkaian yang sama.',
                ],
            ]);
        }
    }

}
