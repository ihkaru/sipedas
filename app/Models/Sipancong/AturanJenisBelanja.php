<?php

namespace App\Models\Sipancong;

use Illuminate\Database\Eloquent\Model;

/**
 * Tabel aturan statis 12 jenis belanja (Opsi B: Zero POK Table).
 *
 * @property string $kode
 * @property string $nama
 * @property string|null $akun_prefix
 * @property string|null $tipe_form_bos
 * @property string $blok_presensi
 * @property string|null $jalur_sakti_default
 * @property array<int, array<string, mixed>>|null $checklist_json
 * @property string|null $banner_warning_sakti
 * @property int $urutan
 * @property bool $is_active
 */
class AturanJenisBelanja extends Model
{
    public const BLOK_WAJIB = 'WAJIB';

    public const BLOK_DILARANG = 'DILARANG';

    public const BLOK_TIDAK_BERLAKU = 'TIDAK_BERLAKU';

    protected $table = 'sp_aturan_jenis_belanjas';

    protected $guarded = ['id'];

    protected $casts = [
        'checklist_json' => 'array',
        'is_active' => 'boolean',
        'urutan' => 'integer',
    ];

    /**
     * Opsi dropdown aktif (kode => label).
     *
     * @return array<string, string>
     */
    public static function selectOptions(): array
    {
        return self::query()
            ->where('is_active', true)
            ->orderBy('urutan')
            ->get(['kode', 'nama', 'akun_prefix'])
            ->mapWithKeys(fn (self $r): array => [
                $r->kode => $r->akun_prefix ? "{$r->nama} ({$r->akun_prefix})" : $r->nama,
            ])
            ->all();
    }

    /**
     * Susun checklist dokumen deterministik beserta ambang PBJ bila berlaku.
     *
     * @return array<int, array{dokumen: string, sumber: string, wajib: bool}>
     */
    public function resolveChecklist(?float $nominal = null): array
    {
        $items = is_array($this->checklist_json) ? $this->checklist_json : [];

        if (in_array($this->kode, ['7_PAKET_MEETING', '8A_PERSEDIAAN', '8B_PERCETAKAN', '11_MODAL_BMN'], true) && $nominal !== null) {
            $pbjDoc = self::pbjRequirementForNominal($nominal);
            $items[] = [
                'dokumen' => $pbjDoc,
                'sumber' => 'INAPROC / PJK / PPBJ (upload ke GDrive)',
                'wajib' => true,
            ];
        }

        return $items;
    }

    /**
     * Tentukan dokumen PBJ sesuai Perka BPS 1/2026 berdasarkan nilai pengadaan.
     */
    public static function pbjRequirementForNominal(float $nominal): string
    {
        if ($nominal > 200_000_000) {
            return 'Kontrak Pengadaan (> Rp 200 jt) + BAPP + BAST + Faktur';
        }
        if ($nominal > 50_000_000) {
            return 'SPK (> Rp 50 jt) / Surat Pesanan E-Purchasing + BAST';
        }
        if ($nominal > 10_000_000) {
            return 'Kuitansi Resmi / Surat Pesanan E-Purchasing (Rp 10–50 jt)';
        }

        return 'Nota / Bukti Pembelian Langsung (≤ Rp 10 jt)';
    }
}
