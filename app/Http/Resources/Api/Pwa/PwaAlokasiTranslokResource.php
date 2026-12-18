<?php

namespace App\Http\Resources\Api\Pwa;

use App\Models\AlokasiTranslok;
use App\Services\SuratTugas\SuratTugasValidationService;
use App\Services\SuratTugas\TranslokDeepLinkService;
use App\Services\SuratTugas\TranslokScheduleService;
use App\Supports\Constants;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin AlokasiTranslok
 */
class PwaAlokasiTranslokResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $terisi = (int) ($this->jadwal_transloks_count ?? $this->jadwalTransloks()->count());
        $kuota = (int) $this->kuota_translok;
        $sisa = max(0, $kuota - $terisi);
        $kegiatan = $this->kegiatan;
        $jenisDefault = $kegiatan?->jenis_surat_tugas_default ?: Constants::PERJALAN_DINAS_DALAM_KOTA;
        $levelPegawai = $kegiatan?->level_lokasi_pegawai ?: Constants::LEVEL_PENUGASAN_KECAMATAN;
        $requiresTransportasi = $jenisDefault !== Constants::NON_SPPD
            && $levelPegawai !== Constants::LEVEL_PENUGASAN_TANPA_LOKASI;

        return [
            'id' => $this->id,
            'kegiatan_id' => $this->kegiatan_id,
            'jenis_petugas' => $this->jenis_petugas,
            'peran' => $this->peran,
            'kuota_translok' => $kuota,
            'terisi' => $terisi,
            'sisa' => $sisa,
            'catatan' => $this->catatan,
            'kegiatan' => $kegiatan ? [
                'id' => $kegiatan->id,
                'nama' => $kegiatan->nama,
                'rangkaian_nama' => $kegiatan->relationLoaded('kegiatanManmit') ? $kegiatan->kegiatanManmit?->nama : null,
                'tgl_awal_perjadin' => $kegiatan->tgl_awal_perjadin,
                'tgl_akhir_perjadin' => $kegiatan->tgl_akhir_perjadin,
                'target_pengumpulan_at' => $kegiatan->target_pengumpulan_at?->toDateString(),
                'jenis_surat_tugas_default' => $jenisDefault,
                'jenis_surat_tugas_label' => SuratTugasValidationService::formatJenisSuratLabel($jenisDefault),
                'level_lokasi_pegawai' => $levelPegawai,
                'level_lokasi_pegawai_label' => Constants::LEVEL_PENUGASAN_OPTIONS[$levelPegawai] ?? $levelPegawai,
                'enforce_kuota_translok' => (bool) $kegiatan->enforce_kuota_translok,
                'requires_visum' => TranslokDeepLinkService::requiresVisum($jenisDefault, $kegiatan->has_translok),
                'requires_spd' => TranslokDeepLinkService::requiresSpd($jenisDefault),
                'requires_transportasi' => $requiresTransportasi,
                'default_transportasi' => $requiresTransportasi
                    ? TranslokScheduleService::defaultTransportasiForJenis($jenisDefault)
                    : null,
                'pj_kegiatan_id' => $kegiatan->pj_kegiatan_id,
            ] : null,
            'pegawai' => [
                'nip' => $this->nip,
                'nama' => $this->pegawai->nama ?? $this->nip,
                'jabatan' => $this->pegawai?->jabatan,
            ],
            'can_submit' => TranslokScheduleService::canSubmitForAlokasi($request->user(), $this->resource),
        ];
    }
}
