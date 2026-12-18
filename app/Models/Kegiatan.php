<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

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
    public function penugasans(){
        return $this->hasMany(Penugasan::class,"kegiatan_id","id");
    }

    public function kegiatanManmit(){
        return $this->belongsTo(KegiatanManmit::class);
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

}
