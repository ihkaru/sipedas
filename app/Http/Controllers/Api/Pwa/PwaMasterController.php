<?php

namespace App\Http\Controllers\Api\Pwa;

use App\Http\Controllers\Controller;
use App\Models\Kegiatan;
use App\Models\LaporanPerjadin;
use App\Models\MasterSls;
use App\Models\PresetRutePerjadin;
use App\Supports\Constants;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PwaMasterController extends Controller
{
    public function options(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => [
                'jenis_surat_tugas' => Constants::JENIS_SURAT_TUGAS_OPTIONS,
                'transportasi' => Constants::JENIS_TRANSPORTASI_OPTIONS,
                'level_penugasan' => Constants::LEVEL_PENUGASAN_OPTIONS,
                'status_pengajuan' => Constants::STATUS_PENGAJUAN_OPTIONS,
                'status_dispensasi' => [
                    LaporanPerjadin::DISPENSASI_NONE => 'Tidak Ada',
                    LaporanPerjadin::DISPENSASI_MENUNGGU_PPK => 'Menunggu Persetujuan PPK',
                    LaporanPerjadin::DISPENSASI_DISETUJUI => 'Disetujui PPK',
                    LaporanPerjadin::DISPENSASI_DITOLAK => 'Ditolak PPK',
                ],
                'satker' => [
                    'kode' => (string) config('satker.kode', ''),
                    'nama' => (string) config('satker.nama', ''),
                    'ibukota' => (string) config('satker.ibukota', ''),
                    'kabkot' => (string) config('satker.kabkot', ''),
                    'provinsi' => (string) config('satker.provinsi', ''),
                ],
            ],
        ]);
    }

    public function wilayah(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'level' => ['required', 'in:kabkot,kecamatan,desa'],
            'kec_id' => ['nullable', 'string', 'max:32'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $level = $validated['level'];
        $search = trim((string) ($validated['q'] ?? ''));
        $query = MasterSls::query();

        if ($level === 'kabkot') {
            $query->select(['kabkot_id as id', 'kabkot as label'])
                ->distinct()
                ->orderBy('kabkot');
            if ($search !== '') {
                $query->where('kabkot', 'like', "%{$search}%");
            }
        } elseif ($level === 'kecamatan') {
            $query->select(['kec_id as id', 'kecamatan as label', 'kabkot_id', 'kabkot'])
                ->distinct()
                ->orderBy('kecamatan');
            if ($search !== '') {
                $query->where('kecamatan', 'like', "%{$search}%");
            }
        } else {
            $query->select(['desa_kel_id as id', 'desa_kel as label', 'kec_id', 'kecamatan'])
                ->distinct()
                ->orderBy('desa_kel');
            if (! empty($validated['kec_id'])) {
                $query->where('kec_id', $validated['kec_id']);
            }
            if ($search !== '') {
                $query->where(function (Builder $q) use ($search): void {
                    $q->where('desa_kel', 'like', "%{$search}%")
                        ->orWhere('kecamatan', 'like', "%{$search}%");
                });
            }
        }

        $items = $query->limit(200)->get()->map(static function (MasterSls $row): array {
            $arr = $row->toArray();
            $arr['id'] = (string) ($arr['id'] ?? '');

            return $arr;
        })->values()->all();

        return response()->json([
            'success' => true,
            'data' => $items,
        ]);
    }

    public function presetRute(Request $request): JsonResponse
    {
        $kecamatan = trim((string) $request->query('kecamatan', ''));
        $includeVisumSppd = $request->boolean('include_visum_sppd', true);

        if ($kecamatan === '') {
            return response()->json([
                'success' => true,
                'data' => [
                    'kecamatan_options' => PresetRutePerjadin::getAllKecamatanOptions(),
                ],
            ]);
        }

        $preset = PresetRutePerjadin::getPresetForKecamatan($kecamatan);

        return response()->json([
            'success' => true,
            'data' => [
                'matched_kecamatan' => $preset?->nama_kecamatan,
                'estimasi_menit' => $preset?->estimasi_menit,
                'jarak_kategori' => $preset?->jarak_kategori,
                'kantor_camat_koordinat' => $preset?->kantor_camat_koordinat,
                'default_steps' => PresetRutePerjadin::getStepsForKecamatan($kecamatan, null, $includeVisumSppd),
                'desa_suggestions' => PresetRutePerjadin::getDesaListForKecamatan($kecamatan),
            ],
        ]);
    }

    public function kegiatan(Request $request): JsonResponse
    {
        $query = Kegiatan::query()->with('pj:nip,nama');

        if ($request->has('has_translok') ? $request->boolean('has_translok') : true) {
            $query->where('has_translok', true);
        }

        if ($request->boolean('active_only', false)) {
            $today = now()->toDateString();
            $query->where(function (Builder $q) use ($today): void {
                $q->whereNull('tgl_akhir_perjadin')
                    ->orWhereDate('tgl_akhir_perjadin', '>=', $today);
            });
        }

        $search = trim((string) $request->query('q', ''));
        if ($search !== '') {
            $query->where(function (Builder $q) use ($search): void {
                $q->where('id', 'like', "%{$search}%")
                    ->orWhere('nama', 'like', "%{$search}%");
            });
        }

        $perPage = min(max((int) $request->query('per_page', 30), 1), 100);
        $paginator = $query->orderByDesc('created_at')->paginate($perPage);

        $items = collect($paginator->items())->map(fn (Kegiatan $k): array => [
            'id' => $k->id,
            'nama' => $k->nama,
            'tgl_awal_perjadin' => $k->tgl_awal_perjadin,
            'tgl_akhir_perjadin' => $k->tgl_akhir_perjadin,
            'target_pengumpulan_at' => $k->target_pengumpulan_at?->toDateString(),
            'pj_kegiatan_id' => $k->pj_kegiatan_id,
            'pj_nama' => $k->pj?->nama,
            'has_translok' => (bool) $k->has_translok,
            'enforce_kuota_translok' => (bool) $k->enforce_kuota_translok,
            'jenis_surat_tugas_default' => $k->jenis_surat_tugas_default,
            'level_lokasi_pegawai' => $k->level_lokasi_pegawai,
        ])->values()->all();

        return response()->json([
            'success' => true,
            'data' => $items,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }
}
