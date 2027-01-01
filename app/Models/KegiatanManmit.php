<?php

namespace App\Models;

use App\Models\Sipancong\Pengajuan;
use App\Supports\Constants;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Support\Str;

class KegiatanManmit extends Model
{
    use HasFactory;

    public $incrementing = false;
    protected $keyType = 'string';
    protected $primaryKey = 'id';

    protected $fillable = [
        'id',
        'parent_manmit_id',
        'nama',
        'tgl_mulai_pelaksanaan',
        'tgl_akhir_pelaksanaan',
        'tgl_mulai_penawaran',   // Ini yang akan kita gunakan
        'tgl_akhir_penawaran',    // Ini yang akan kita gunakan
        'jenis_kegiatan',
        'frekuensi_kegiatan',
        'template_kontrak',
        'kak_induk_json',
        'kak_induk_updated_at',
        'profil_alur_json',
    ];

    protected $casts = [
        'kak_induk_json' => 'array',
        'kak_induk_updated_at' => 'datetime',
        'profil_alur_json' => 'array',
    ];



    public static function importKegiatanManmit($data)
    {
        $res = [];
        $res['id'] = $data['id_kegiatan_manmit'];
        $res['nama'] = $data['nama_kegiatan_manmit'];
        $res['tgl_mulai_pelaksanaan'] = $data['tanggal_mulai_pelaksanaan'] ?? null;
        $res['tgl_akhir_pelaksanaan'] = $data['tanggal_akhir_pelaksanaan'] ?? null;
        $res['tgl_mulai_penawaran'] = $data['tanggal_mulai_penawaran'] ?? null;
        $res['tgl_akhir_penawaran'] = $data['tanggal_akhir_penawaran'] ?? null;
        return new KegiatanManmit($res);
    }
    /**
     * @return HasMany<Kegiatan, $this>
     */
    public function kegiatans(): HasMany
    {
        return $this->hasMany(Kegiatan::class, 'kegiatan_manmit_id', 'id');
    }

    /**
     * Induk survei tahunan opsional (mis. KSA-2026 untuk KSA-JANUARI..DESEMBER).
     *
     * @return BelongsTo<self, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_manmit_id', 'id');
    }

    /**
     * @return HasMany<self, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_manmit_id', 'id');
    }

    /**
     * Kembalikan sumber KAK Induk efektif: milik sendiri bila ada, atau warisan dari parent.
     */
    public function resolveEffectiveKakManmit(): self
    {
        if (is_array($this->kak_induk_json) && ! empty($this->kak_induk_json['latar_belakang'])) {
            return $this;
        }

        if ($this->parent_manmit_id !== null) {
            $parent = $this->relationLoaded('parent') ? $this->parent : $this->parent()->first();
            if ($parent !== null && is_array($parent->kak_induk_json) && ! empty($parent->kak_induk_json['latar_belakang'])) {
                return $parent;
            }
        }

        return $this;
    }

    /**
     * @return HasMany<KegiatanManmitKakRevision, $this>
     */
    public function kakRevisions(): HasMany
    {
        return $this->hasMany(KegiatanManmitKakRevision::class, 'kegiatan_manmit_id', 'id')
            ->orderByDesc('version_number');
    }

    /**
     * Buat ID unik untuk Rangkaian (kegiatan_manmits.id) dari teks dalam tanda kurung atau slug nama.
     */
    public static function generateUniqueId(string $nama): string
    {
        $baseId = trim((string) Constants::getTextInParentheses($nama));
        if ($baseId === '') {
            $slug = Str::upper(Str::slug(Str::limit($nama, 40, ''), '-'));
            $baseId = $slug !== '' ? $slug : 'RANGKAIAN';
        }

        $baseId = Str::limit($baseId, 60, '');
        $id = $baseId;
        $counter = 2;
        while (self::where('id', $id)->exists()) {
            $suffix = "-{$counter}";
            $id = Str::limit($baseId, 60 - strlen($suffix), '').$suffix;
            $counter++;
        }

        return $id;
    }
    protected function idNama(): Attribute
    {
        return Attribute::make(
            get: fn(mixed $value, array $attributes) => "(" . $attributes["id"] . ")" . " " . $attributes["nama"],
        );
    }
    public static function getSelectOptions()
    {
        return self::pluck('nama', 'id')->map(fn($v, $k) => "($k) " . $v);
    }

    public function honors(): HasMany
    {
        return $this->hasMany(Honor::class);
    }
    public function alokasiHonors(): HasManyThrough
    {
        return $this->hasManyThrough(AlokasiHonor::class, Honor::class, 'kegiatan_manmit_id', 'honor_id', 'id', 'id');
    }

    /**
     * @return HasMany<Pengajuan, $this>
     */
    public function pengajuans(): HasMany
    {
        return $this->hasMany(Pengajuan::class, 'kegiatan_manmit_id', 'id');
    }
}
