<?php

namespace App\Models\Sipancong;

use App\Models\AlokasiHonor;
use App\Models\Kegiatan;
use App\Models\KegiatanManmit;
use App\Models\Pegawai;
use App\Models\Penugasan;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class Pengajuan extends Model implements HasMedia
{
    use HasFactory;
    use InteractsWithMedia;
    protected $table = 'sp_pengajuan';
    protected $guarded = [];

    /**
     * @return BelongsTo<KegiatanManmit, $this>
     */
    public function kegiatanManmit(): BelongsTo
    {
        return $this->belongsTo(KegiatanManmit::class, 'kegiatan_manmit_id', 'id');
    }

    /**
     * @return BelongsTo<Kegiatan, $this>
     */
    public function kegiatan(): BelongsTo
    {
        return $this->belongsTo(Kegiatan::class, 'kegiatan_id', 'id');
    }

    /**
     * @return BelongsTo<AturanJenisBelanja, $this>
     */
    public function aturanJenisBelanja(): BelongsTo
    {
        return $this->belongsTo(AturanJenisBelanja::class, 'jenis_belanja_kode', 'kode');
    }

    /**
     * Batch penugasan (ST/SPD) yang masuk ke dalam 1 pengajuan FP BOS ini (tanpa duplikasi data ST).
     *
     * @return BelongsToMany<Penugasan, $this>
     */
    public function penugasans(): BelongsToMany
    {
        return $this->belongsToMany(Penugasan::class, 'sp_pengajuan_penugasan', 'pengajuan_id', 'penugasan_id')
            ->withTimestamps();
    }

    /**
     * Batch alokasi honor mitra yang dibayar melalui 1 pengajuan FP BOS ini (mendukung pecah bayar/termin).
     *
     * @return BelongsToMany<AlokasiHonor, $this>
     */
    public function alokasiHonors(): BelongsToMany
    {
        return $this->belongsToMany(AlokasiHonor::class, 'sp_pengajuan_alokasi_honor', 'pengajuan_id', 'alokasi_honor_id')
            ->withPivot('nominal_batch')
            ->withTimestamps();
    }

    public function pegawai()
    {
        return $this->belongsTo(Pegawai::class, "nip_pengaju", "nip");
    }
    public function pengaju()
    {
        return $this->belongsTo(Pegawai::class, "nip_pengaju", "nip");
    }
    public function penanggungJawab()
    {
        return $this->belongsTo(Pegawai::class, "nip_penanggung_jawab", "nip");
    }
    public function posisiDokumen()
    {
        return $this->belongsTo(PosisiDokumen::class, "posisi_dokumen_id", "id");
    }
    public function subfungsi()
    {
        return $this->belongsTo(Subfungsi::class, "sub_fungsi_id", "id");
    }
    public function statusPembayaran()
    {
        return $this->belongsTo(StatusPembayaran::class, "status_pembayaran_id", "id");
    }
    public function jenisDokumen()
    {
        return $this->belongsTo(JenisDokumen::class, "jenis_dokumen_id", "id");
    }
    public function statusPengajuanPpk()
    {
        return $this->belongsTo(StatusPengajuan::class, "status_pengajuan_ppk_id", "id");
    }
    public function statusPengajuanPpspm()
    {
        return $this->belongsTo(StatusPengajuan::class, "status_pengajuan_ppspm_id", "id");
    }
    public function statusPengajuanBendahara()
    {
        return $this->belongsTo(StatusPengajuan::class, "status_pengajuan_bendahara_id", "id");
    }
    public function getRowClassAttribute()
    {
        if ($this->posisiDokumen?->nama == "Selesai") {
            return "bg-green-100";
        } else if ($this->posisiDokumen?->nama == "Di Pengaju Pembayaran" && auth()->user()->pegawai?->nip == $this->nip_pengaju) {
            return "bg-blue-100";
        }
        return "bg-blue-100";
    }
}
