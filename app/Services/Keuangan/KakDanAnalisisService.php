<?php

namespace App\Services\Keuangan;

use App\Models\Kegiatan;
use App\Models\KegiatanManmit;
use App\Models\KegiatanManmitKakRevision;
use App\Models\Pegawai;
use App\Models\Sipancong\Pengajuan;
use App\Services\AI\AiJsonClient;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/**
 * Generator 1x KAK Induk per Rangkaian/Survei (dipakai ulang lintas pengajuan)
 * dan Analisis Kebutuhan Anggaran ringkas 1 halaman untuk upload BOS.
 *
 * Angka anggaran POK diambil 100% deterministik dari KakPokContextService
 * (read-only snapshot Backoffice), sedangkan AI hanya menyusun narasi resmi.
 */
class KakDanAnalisisService
{
    public function __construct(
        private readonly AiJsonClient $aiClient = new AiJsonClient,
        private readonly KakPokContextService $pokContext = new KakPokContextService,
    ) {}

    /**
     * Dapatkan atau buat draf KAK Induk 1x per KegiatanManmit (dengan AI opsional + POK deterministik).
     *
     * @param  array{dasar_hukum?: string, pok_item_keys?: list<string>, pok_tahun?: int|null, konteks_tambahan?: string, lokasi_kegiatan?: string, tanggal_pengesahan?: string, pj_nip?: string}  $context
     * @return array<string, mixed>
     */
    public function ensureKakInduk(
        KegiatanManmit $manmit,
        bool $forceRegenerate = false,
        bool $useAi = true,
        array $context = []
    ): array {
        if (! $forceRegenerate && $context === [] && is_array($manmit->kak_induk_json) && ! empty($manmit->kak_induk_json['latar_belakang'])) {
            return $this->normalizeKakPayload($manmit->kak_induk_json, (bool) ($manmit->kak_induk_json['sumber_ai'] ?? false));
        }

        $existing = is_array($manmit->kak_induk_json) ? $manmit->kak_induk_json : [];
        $dasarHukum = trim((string) ($context['dasar_hukum'] ?? ($existing['dasar_hukum'] ?? '')));
        $konteksTambahan = trim((string) ($context['konteks_tambahan'] ?? ($existing['konteks_tambahan'] ?? '')));
        $lokasiKegiatan = trim((string) ($context['lokasi_kegiatan'] ?? ($existing['lokasi_kegiatan'] ?? '')));
        $tanggalPengesahan = trim((string) ($context['tanggal_pengesahan'] ?? ($existing['tanggal_pengesahan'] ?? '')));
        $pjNip = trim((string) ($context['pj_nip'] ?? ($existing['pj_nip'] ?? '')));
        $savedSnap = is_array($existing['pok_snapshot'] ?? null) ? $existing['pok_snapshot'] : null;
        $pokTahun = isset($context['pok_tahun']) && (int) $context['pok_tahun'] > 2000
            ? (int) $context['pok_tahun']
            : $this->pokContext->defaultPokYear($manmit, $tanggalPengesahan !== '' ? $tanggalPengesahan : null, $savedSnap);
        $itemKeys = isset($context['pok_item_keys']) && is_array($context['pok_item_keys'])
            ? $context['pok_item_keys']
            : (is_array($existing['pok_item_keys'] ?? null) ? $existing['pok_item_keys'] : []);

        $draft = $this->generateDraft($manmit, $dasarHukum, $itemKeys, $useAi, $konteksTambahan, $lokasiKegiatan, $pokTahun);
        $draft['tanggal_pengesahan'] = $tanggalPengesahan;
        $draft['pj_nip'] = $pjNip;

        $manmit->forceFill([
            'kak_induk_json' => $draft,
            'kak_induk_updated_at' => now(),
        ])->save();

        return $draft;
    }

    /**
     * Buat draf KAK Induk (belum disimpan ke DB) untuk direview/diedit Ketua Kegiatan di modal.
     *
     * @param  list<string>  $pokItemKeys
     * @return array<string, mixed>
     */
    public function generateDraft(
        KegiatanManmit $manmit,
        string $dasarHukum = '',
        array $pokItemKeys = [],
        bool $useAi = true,
        string $konteksTambahan = '',
        string $lokasiKegiatan = '',
        ?int $pokTahun = null,
    ): array {
        $existingSnap = is_array($manmit->kak_induk_json['pok_snapshot'] ?? null)
            ? $manmit->kak_induk_json['pok_snapshot']
            : null;
        $targetYear = ($pokTahun !== null && $pokTahun > 2000)
            ? $pokTahun
            : $this->pokContext->defaultPokYear($manmit, null, $existingSnap);
        $snapshot = $this->pokContext->latestSnapshot($targetYear);
        $pokSummary = $this->pokContext->resolveSelectedItems($pokItemKeys, $snapshot);

        $fallback = $this->deterministicKak($manmit, $dasarHukum, $pokSummary, $lokasiKegiatan);
        $narrative = $fallback;
        $fromAi = false;

        if ($useAi) {
            $aiDraft = $this->requestAiKak($manmit, $dasarHukum, $pokSummary, $konteksTambahan, $lokasiKegiatan);
            if ($aiDraft !== null) {
                $narrative = $aiDraft;
                $fromAi = true;
            }
        }

        // Kunci Target/Keluaran secara deterministik dari baris POK output (bukan volume input OK/OJP/LMBR)
        $deterministicKeluaran = $this->pokContext->deriveTargetKeluaran(
            $manmit,
            is_array($pokSummary['pok_items'] ?? null) ? $pokSummary['pok_items'] : []
        );
        if ($deterministicKeluaran !== null) {
            $narrative['keluaran'] = $deterministicKeluaran;
        }

        return array_merge(
            $this->normalizeKakPayload($narrative, $fromAi, $fallback),
            [
                'dasar_hukum' => trim($dasarHukum),
                'konteks_tambahan' => trim($konteksTambahan),
                'lokasi_kegiatan' => trim($lokasiKegiatan) !== '' ? trim($lokasiKegiatan) : (string) config('satker.kabkot', 'Kabupaten Mempawah'),
                'pok_snapshot' => $pokSummary['pok_snapshot'],
                'pok_item_keys' => $pokSummary['pok_item_keys'],
                'pok_hierarchy' => $pokSummary['pok_hierarchy'],
                'pok_items' => $pokSummary['pok_items'],
                'total_pagu' => $pokSummary['total_pagu'],
                'total_realisasi' => $pokSummary['total_realisasi'],
                'total_sisa' => $pokSummary['total_sisa'],
            ]
        );
    }

    /**
     * Simpan hasil edit manual Ketua Kegiatan sambil menjaga rincian angka POK tetap 100% deterministik.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function saveManualKak(KegiatanManmit $manmit, array $data): array
    {
        $dasarHukum = trim((string) ($data['dasar_hukum'] ?? ''));
        $konteksTambahan = trim((string) ($data['konteks_tambahan'] ?? ''));
        $lokasiKegiatan = trim((string) ($data['lokasi_kegiatan'] ?? ''));
        $tanggalPengesahan = trim((string) (TanggalIndonesiaHelper::isoDate($data['tanggal_pengesahan'] ?? null, '') ?? ''));
        $pjNip = trim((string) ($data['pj_nip'] ?? ''));
        $pokItemKeys = is_array($data['pok_item_keys'] ?? null) ? $data['pok_item_keys'] : [];
        $existing = is_array($manmit->kak_induk_json) ? $manmit->kak_induk_json : [];
        $existingSnap = is_array($existing['pok_snapshot'] ?? null) ? $existing['pok_snapshot'] : null;
        $pokTahun = isset($data['pok_tahun']) && (int) $data['pok_tahun'] > 2000
            ? (int) $data['pok_tahun']
            : $this->pokContext->defaultPokYear($manmit, $tanggalPengesahan !== '' ? $tanggalPengesahan : null, $existingSnap);
        $snapshot = $this->pokContext->latestSnapshot($pokTahun);
        $pokSummary = $this->pokContext->resolveSelectedItems($pokItemKeys, $snapshot);

        $wasAi = (bool) ($data['sumber_ai'] ?? ($manmit->kak_induk_json['sumber_ai'] ?? false));
        $fallback = $this->deterministicKak($manmit, $dasarHukum, $pokSummary, $lokasiKegiatan);

        $payload = array_merge(
            $this->normalizeKakPayload($data, $wasAi, $fallback),
            [
                'dasar_hukum' => $dasarHukum,
                'konteks_tambahan' => $konteksTambahan,
                'lokasi_kegiatan' => $lokasiKegiatan !== '' ? $lokasiKegiatan : (string) config('satker.kabkot', 'Kabupaten Mempawah'),
                'tanggal_pengesahan' => $tanggalPengesahan,
                'pj_nip' => $pjNip,
                'pok_snapshot' => $pokSummary['pok_snapshot'],
                'pok_item_keys' => $pokSummary['pok_item_keys'],
                'pok_hierarchy' => $pokSummary['pok_hierarchy'],
                'pok_items' => $pokSummary['pok_items'],
                'total_pagu' => $pokSummary['total_pagu'],
                'total_realisasi' => $pokSummary['total_realisasi'],
                'total_sisa' => $pokSummary['total_sisa'],
            ]
        );

        if ($existing !== [] && ! empty($existing['latar_belakang']) && $this->kakPayloadChanged($existing, $payload)) {
            $this->archiveKakRevision($manmit, $existing, (string) ($data['revision_reason'] ?? 'Pembaruan KAK / POK'));
        }

        $manmit->forceFill([
            'kak_induk_json' => $payload,
            'kak_induk_updated_at' => now(),
        ])->save();

        return $payload;
    }

    /**
     * Arsipkan KAK lama lalu segarkan seluruh baris POK dari snapshot Backoffice terbaru (tanpa mengulang AI).
     *
     * @return array<string, mixed>
     */
    public function refreshPokAndArchive(KegiatanManmit $manmit, ?string $reason = null): array
    {
        $existing = is_array($manmit->kak_induk_json) ? $manmit->kak_induk_json : [];
        if ($existing === []) {
            return $this->ensureKakInduk($manmit, true, false);
        }

        $existing['revision_reason'] = $reason ?? 'Sinkronisasi ulang snapshot POK Backoffice terbaru';
        if (isset($existing['pok_snapshot']['tahun']) && (int) $existing['pok_snapshot']['tahun'] > 2000) {
            $existing['pok_tahun'] = (int) $existing['pok_snapshot']['tahun'];
        }

        return $this->saveManualKak($manmit, $existing);
    }

    /**
     * Render Analisis Kebutuhan Anggaran 1:1 per pengajuan FP BOS (hanya ST/nominal batch tersebut).
     */
    public function renderAnalisisKebutuhanFromPengajuan(Pengajuan $pengajuan): Response
    {
        $pengajuan->loadMissing(['kegiatanManmit', 'kegiatan.pj', 'penugasans.pegawai', 'penugasans.mitra']);
        $isoTanggal = TanggalIndonesiaHelper::isoDate($pengajuan->tanggal_pengajuan, now()->toDateString()) ?? now()->toDateString();
        $stCollection = $pengajuan->penugasans;
        $jumlahSt = $stCollection->count();

        $hasPegawai = $stCollection->contains(static fn ($p): bool => $p->pegawai !== null);
        $hasMitra = $stCollection->contains(static fn ($p): bool => $p->mitra !== null);
        $satker = (string) config('satker.nama', 'BPS Kabupaten Mempawah');
        $pelaksana = match (true) {
            $hasPegawai && $hasMitra => "Pegawai organik dan Mitra Statistik pada {$satker}.",
            $hasMitra => "Mitra Statistik pada {$satker}.",
            default => "Fungsional dan Struktural pada {$satker}.",
        };

        $kepalaNip = config('satker.pejabat.nip_kepala');
        $kpa = $kepalaNip ? Pegawai::where('nip', $kepalaNip)->first() : null;
        $pokItems = is_array($pengajuan->kegiatanManmit?->kak_induk_json['pok_items'] ?? null)
            ? $pengajuan->kegiatanManmit->kak_induk_json['pok_items']
            : [];

        $jenisKode = strtoupper((string) ($pengajuan->jenis_belanja_kode ?? ''));
        $isPerjadin = str_contains($jenisKode, 'TRANSLOK') || str_contains($jenisKode, 'JLN') || $jumlahSt > 0;
        $matchedPok = $this->pokContext->findBestItemForAkun(
            $pokItems,
            $isPerjadin ? ['524113', '524111', '524119'] : ['521213', '521211']
        );

        $nominal = (float) ($pengajuan->nominal_pengajuan ?? 0);
        $namaKeg = (string) ($pengajuan->uraian_pengajuan ?: ($pengajuan->kegiatan->nama ?? "FP-{$pengajuan->nomor_form_pembayaran}"));
        $virtualKeg = $pengajuan->kegiatan ?? new Kegiatan(['id' => "fp-{$pengajuan->id}", 'nama' => $namaKeg]);
        if ($pengajuan->kegiatan === null) {
            $virtualKeg->nama = $namaKeg;
        }

        $minTgl = $stCollection->pluck('tgl_mulai_tugas')->filter()->sort()->first() ?? $isoTanggal;
        $maxTgl = $stCollection->pluck('tgl_akhir_tugas')->filter()->sort()->last() ?? $minTgl;

        return Pdf::loadView('pdf.keuangan.analisis_kebutuhan', [
            'satker' => $satker,
            'ibukota' => config('satker.ibukota', 'Mempawah'),
            'judul_sub' => $isPerjadin ? 'PERJALANAN DINAS BIASA/DALAM KOTA' : 'PELAKSANAAN KEGIATAN',
            'is_perjadin' => $isPerjadin,
            'kegiatan' => $virtualKeg,
            'manmit' => $pengajuan->kegiatanManmit,
            'pelaksana' => $pelaksana,
            'pok_item' => $matchedPok,
            'pok_items' => $pokItems,
            'periode' => TanggalIndonesiaHelper::range($minTgl, $maxTgl),
            'estimasi_nominal' => $nominal,
            'terbilang' => TerbilangHelper::rupiah($nominal),
            'uraian_singkat' => "Pengajuan FP {$pengajuan->nomor_form_pembayaran} (FA {$pengajuan->nomor_detail_fa}): {$namaKeg}.",
            'jumlah_penugasan' => $jumlahSt,
            'tanggal' => TanggalIndonesiaHelper::format($isoTanggal),
            'kpa' => $kpa,
            'ppk' => Pegawai::getPpkByDate($isoTanggal),
        ])->setPaper('a4', 'portrait')->stream("analisis_kebutuhan_fp_{$pengajuan->id}.pdf");
    }

    /**
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     */
    private function kakPayloadChanged(array $old, array $new): bool
    {
        if ((int) ($old['pok_snapshot']['id'] ?? 0) !== (int) ($new['pok_snapshot']['id'] ?? 0)) {
            return true;
        }
        if (abs((float) ($old['total_pagu'] ?? 0) - (float) ($new['total_pagu'] ?? 0)) >= 0.01) {
            return true;
        }

        foreach (['latar_belakang', 'maksud_tujuan', 'sasaran', 'ruang_lingkup', 'keluaran', 'jadwal_pelaksanaan', 'dasar_hukum'] as $key) {
            if (trim((string) ($old[$key] ?? '')) !== trim((string) ($new[$key] ?? ''))) {
                return true;
            }
        }

        return ($old['pok_item_keys'] ?? []) !== ($new['pok_item_keys'] ?? []);
    }

    /**
     * @param  array<string, mixed>  $previousPayload
     */
    private function archiveKakRevision(KegiatanManmit $manmit, array $previousPayload, string $reason): void
    {
        $nextVersion = ((int) KegiatanManmitKakRevision::query()
            ->where('kegiatan_manmit_id', $manmit->id)
            ->max('version_number')) + 1;

        $snap = is_array($previousPayload['pok_snapshot'] ?? null) ? $previousPayload['pok_snapshot'] : [];

        KegiatanManmitKakRevision::create([
            'kegiatan_manmit_id' => $manmit->id,
            'version_number' => $nextVersion,
            'pok_snapshot_id' => isset($snap['id']) ? (int) $snap['id'] : null,
            'pok_as_of_date' => TanggalIndonesiaHelper::isoDate($snap['as_of_date'] ?? null, null),
            'total_pagu' => (float) ($previousPayload['total_pagu'] ?? 0),
            'total_sisa' => (float) ($previousPayload['total_sisa'] ?? 0),
            'reason' => mb_strimwidth($reason, 0, 250, '...'),
            'kak_payload_json' => $previousPayload,
            'created_by_user_id' => auth()->id(),
        ]);
    }

    /**
     * Pulihkan versi arsip KAK Induk secara aman (versi aktif diarsipkan dulu agar pemulihan pun bisa dibalik).
     *
     * @return array<string, mixed>
     */
    public function restoreKakRevision(KegiatanManmit $manmit, KegiatanManmitKakRevision $revision): array
    {
        if ((string) $revision->kegiatan_manmit_id !== (string) $manmit->id) {
            throw new \InvalidArgumentException('Versi arsip KAK tidak cocok dengan kegiatan utama ini.');
        }

        $targetPayload = is_array($revision->kak_payload_json) ? $revision->kak_payload_json : [];
        if ($targetPayload === []) {
            throw new \RuntimeException('Isi arsip KAK kosong dan tidak dapat dipulihkan.');
        }

        $current = is_array($manmit->kak_induk_json) ? $manmit->kak_induk_json : [];
        if ($current !== [] && ! empty($current['latar_belakang'])) {
            $this->archiveKakRevision($manmit, $current, "Sebelum memulihkan Versi {$revision->version_number}");
        }

        $manmit->forceFill([
            'kak_induk_json' => $targetPayload,
            'kak_induk_updated_at' => now(),
        ])->save();

        return $targetPayload;
    }

    public function renderKakIndukPdf(KegiatanManmit $manmit): Response
    {
        $manmit->loadMissing(['kegiatans.pj', 'parent']);
        $sourceManmit = $manmit->resolveEffectiveKakManmit();
        $kak = $this->ensureKakInduk($sourceManmit, false, false);
        // Gunakan tanggal_pengesahan yang dipilih Ketua Kegiatan (fallback hari ini agar PPK sesuai pejabat aktif)
        $isoTanggal = TanggalIndonesiaHelper::isoDate(
            ($kak['tanggal_pengesahan'] ?? '') !== '' ? $kak['tanggal_pengesahan'] : now()->toDateString(),
            now()->toDateString()
        ) ?? now()->toDateString();
        $pokItems = is_array($kak['pok_items'] ?? null) ? $kak['pok_items'] : [];
        $pokSnap = is_array($kak['pok_snapshot'] ?? null) ? $kak['pok_snapshot'] : null;

        // Lengkapi metadata hierarki bila KAK disimpan sebelum pembaruan field POK cover
        $pokItemKeys = is_array($kak['pok_item_keys'] ?? null) ? $kak['pok_item_keys'] : [];
        if ($pokItems !== [] && ! array_key_exists('kode_kegiatan', $pokItems[0]) && $pokItemKeys !== []) {
            $snap = $this->pokContext->latestSnapshot($this->pokContext->yearFromManmit($sourceManmit));
            $freshPok = $this->pokContext->resolveSelectedItems($pokItemKeys, $snap);
            if ($freshPok['pok_items'] !== []) {
                $pokItems = $freshPok['pok_items'];
                $pokSnap = $freshPok['pok_snapshot'];
                $kak['pok_items'] = $pokItems;
                $kak['pok_hierarchy'] = $freshPok['pok_hierarchy'];
                $kak['pok_snapshot'] = $pokSnap;
                $kak['total_pagu'] = $freshPok['total_pagu'];
                $kak['total_sisa'] = $freshPok['total_sisa'];
            }
        }

        $coverMeta = $this->pokContext->buildKakCoverMeta($pokItems, $pokSnap, $this->pokContext->yearFromManmit($sourceManmit));
        $lokasi = trim((string) ($kak['lokasi_kegiatan'] ?? ''));
        if ($lokasi !== '') {
            $coverMeta['lokasi'] = strtoupper($lokasi);
        }
        $groupedPok = $this->pokContext->groupItemsByKomponenAkun($pokItems);

        $kepalaNip = config('satker.pejabat.nip_kepala');
        $kpa = $kepalaNip ? Pegawai::where('nip', $kepalaNip)->first() : null;
        $pjNip = trim((string) ($kak['pj_nip'] ?? ''));
        $ketuaTim = $pjNip !== ''
            ? Pegawai::where('nip', $pjNip)->first()
            : $manmit->kegiatans->first(static fn (Kegiatan $k): bool => $k->pj !== null)?->pj;

        $tahun = $coverMeta['tahun'];
        $dasarHukumList = $this->buildDasarHukumList((string) ($kak['dasar_hukum'] ?? ''), $tahun);
        $tujuanList = $this->splitNumberedLines((string) ($kak['maksud_tujuan'] ?? ''));

        $satkerNama = (string) config('satker.nama', 'BPS Kabupaten Mempawah');
        $satkerLengkap = str_starts_with(strtoupper($satkerNama), 'BPS ')
            ? 'Badan Pusat Statistik '.substr($satkerNama, 4)
            : $satkerNama;

        return Pdf::loadView('pdf.keuangan.kak_induk', [
            'satker' => $satkerNama,
            'satker_lengkap' => $satkerLengkap,
            'ibukota' => config('satker.ibukota', 'Mempawah'),
            'kabkot' => $lokasi !== '' ? $lokasi : config('satker.kabkot', 'Kabupaten Mempawah'),
            'dipa_nomor' => config('satker.dipa_nomor', "SP DIPA-054.01.2.428403/{$tahun}"),
            'dipa_tanggal' => config('satker.dipa_tanggal', '1 Desember '.($tahun - 1)),
            'manmit' => $manmit,
            'kak' => $kak,
            'cover' => $coverMeta,
            'pok_grouped' => $groupedPok,
            'dasar_hukum_list' => $dasarHukumList,
            'tujuan_list' => $tujuanList,
            'periode' => TanggalIndonesiaHelper::range($manmit->tgl_mulai_pelaksanaan, $manmit->tgl_akhir_pelaksanaan),
            'tanggal' => TanggalIndonesiaHelper::format($isoTanggal),
            'kpa' => $kpa,
            'ppk' => Pegawai::getPpkByDate($isoTanggal),
            'ketua_tim' => $ketuaTim,
        ])->setPaper('a4', 'portrait')->stream("kak_induk_{$manmit->id}.pdf");
    }

    /**
     * Render Analisis Kebutuhan Anggaran ringkas 1 halaman per Kegiatan / FP BOS.
     */
    public function renderAnalisisKebutuhanPdf(Kegiatan $kegiatan, float $estimasiNominal = 0, ?string $uraianSingkat = null): Response
    {
        $kegiatan->loadMissing(['kegiatanManmit', 'pj', 'penugasans.pegawai', 'penugasans.mitra']);
        $isoTanggal = TanggalIndonesiaHelper::isoDate($kegiatan->tgl_awal_perjadin, now()->toDateString()) ?? now()->toDateString();
        $jumlahSt = $kegiatan->penugasans->count();

        $hasPegawai = $kegiatan->penugasans->contains(static fn ($p): bool => $p->pegawai !== null);
        $hasMitra = $kegiatan->penugasans->contains(static fn ($p): bool => $p->mitra !== null);
        $satker = (string) config('satker.nama', 'BPS Kabupaten Mempawah');
        $pelaksana = match (true) {
            $hasPegawai && $hasMitra => "Pegawai organik dan Mitra Statistik pada {$satker}.",
            $hasMitra => "Mitra Statistik pada {$satker}.",
            default => "Fungsional dan Struktural pada {$satker}.",
        };

        $kepalaNip = config('satker.pejabat.nip_kepala');
        $kpa = $kepalaNip ? Pegawai::where('nip', $kepalaNip)->first() : null;
        $pokItems = is_array($kegiatan->kegiatanManmit?->kak_induk_json['pok_items'] ?? null)
            ? $kegiatan->kegiatanManmit->kak_induk_json['pok_items']
            : [];

        $isPerjadin = (bool) $kegiatan->has_translok || $jumlahSt > 0 || ! empty($kegiatan->tgl_awal_perjadin);
        $judulSub = $isPerjadin ? 'PERJALANAN DINAS BIASA/DALAM KOTA' : 'PELAKSANAAN KEGIATAN';
        $matchedPok = $this->pokContext->findBestItemForAkun(
            $pokItems,
            $isPerjadin ? ['524113', '524111', '524119'] : ['521213', '521211']
        );

        // Fallback nominal otomatis dari total pengajuan pembayaran tertaut bila tidak dikirim lewat query
        if ($estimasiNominal <= 0) {
            $linkedSum = (float) Pengajuan::query()
                ->where('kegiatan_id', $kegiatan->id)
                ->sum('nominal_pengajuan');
            if ($linkedSum > 0) {
                $estimasiNominal = $linkedSum;
            }
        }

        return Pdf::loadView('pdf.keuangan.analisis_kebutuhan', [
            'satker' => $satker,
            'ibukota' => config('satker.ibukota', 'Mempawah'),
            'judul_sub' => $judulSub,
            'is_perjadin' => $isPerjadin,
            'kegiatan' => $kegiatan,
            'manmit' => $kegiatan->kegiatanManmit,
            'pelaksana' => $pelaksana,
            'pok_item' => $matchedPok,
            'pok_items' => $pokItems,
            'periode' => TanggalIndonesiaHelper::range($kegiatan->tgl_awal_perjadin, $kegiatan->tgl_akhir_perjadin),
            'estimasi_nominal' => $estimasiNominal,
            'terbilang' => TerbilangHelper::rupiah($estimasiNominal),
            'uraian_singkat' => $uraianSingkat ?? "Pelaksanaan {$kegiatan->nama} untuk mendukung pencapaian target output survei/kegiatan satker sesuai pedoman dan prosedur yang berlaku.",
            'jumlah_penugasan' => $jumlahSt,
            'tanggal' => TanggalIndonesiaHelper::format($isoTanggal),
            'kpa' => $kpa,
            'ppk' => Pegawai::getPpkByDate($isoTanggal),
        ])->setPaper('a4', 'portrait')->stream("analisis_kebutuhan_{$kegiatan->id}.pdf");
    }

    /**
     * Daftar Dasar Hukum baku KAK BPS + tambahan surat pusat/dasar khusus dari Ketua Kegiatan.
     *
     * @return list<string>
     */
    private function buildDasarHukumList(string $dasarHukumTambahan, int $tahun): array
    {
        $defaults = [
            'Undang-Undang Nomor 16 Tahun 1997 tentang Statistik (Lembaran Negara Republik Indonesia Tahun 1997 Nomor 39, Tambahan Lembaran Negara Republik Indonesia Nomor 3683);',
            'Undang-Undang Nomor 17 Tahun 2003 tentang Keuangan Negara;',
            'Peraturan Pemerintah Nomor 51 Tahun 1999 tentang Penyelenggaraan Statistik (Lembaran Negara Republik Indonesia Tahun 1999 Nomor 96, Tambahan Lembaran Negara Republik Indonesia Nomor 3854);',
            'Peraturan Presiden Nomor 39 Tahun 2019 tentang Satu Data Indonesia (Lembaran Negara Republik Indonesia Tahun 2019 Nomor 112);',
            'Peraturan Menteri Keuangan tentang Standar Biaya Masukan yang berlaku untuk Tahun Anggaran '.$tahun.';',
            'Peraturan Kepala Badan Pusat Statistik Nomor 31 Tahun 2013 tentang Pedoman Penyelenggaraan Rapat, Konsinyasi, dan Kegiatan Sejenis di Lingkungan Badan Pusat Statistik;',
        ];

        $extras = $this->splitNumberedLines($dasarHukumTambahan);

        return array_values(array_merge($defaults, $extras));
    }

    /**
     * Pecah teks bernomor/baris baru menjadi list bersih untuk ditampilkan sebagai <ol>.
     *
     * @return list<string>
     */
    private function splitNumberedLines(string $text): array
    {
        $clean = trim($text);
        if ($clean === '') {
            return [];
        }

        $lines = preg_split('/\r?\n+/', $clean) ?: [$clean];
        $items = [];
        foreach ($lines as $line) {
            $t = trim((string) preg_replace('/^\s*\d+[\.\)]\s*/', '', trim($line)));
            if ($t !== '') {
                $items[] = $t;
            }
        }

        return $items;
    }

    /**
     * @param  array<string, mixed>  $pokSummary
     * @return array<string, mixed>
     */
    private function deterministicKak(
        KegiatanManmit $manmit,
        string $dasarHukum = '',
        array $pokSummary = [],
        string $lokasiKegiatan = '',
    ): array {
        $periode = TanggalIndonesiaHelper::range($manmit->tgl_mulai_pelaksanaan, $manmit->tgl_akhir_pelaksanaan);
        $satker = (string) config('satker.nama', 'BPS Kabupaten Mempawah');
        $lokasi = trim($lokasiKegiatan) !== '' ? trim($lokasiKegiatan) : (string) config('satker.kabkot', 'Kabupaten Mempawah');
        $items = $pokSummary['pok_items'] ?? [];
        $hasItems = is_array($items) && $items !== [];
        $hasHonor = $hasItems && collect($items)->contains(static fn ($i): bool => trim((string) ($i['kode_akun'] ?? '')) === '521213');
        $hasPerjadin = $hasItems && collect($items)->contains(static fn ($i): bool => str_starts_with(trim((string) ($i['kode_akun'] ?? '')), '524'));

        $tujuanLines = [];
        if ($hasHonor) {
            $tujuanLines[] = "Tersedianya dukungan anggaran untuk honorarium petugas pada kegiatan {$manmit->nama}.";
        }
        if ($hasPerjadin) {
            $tujuanLines[] = "Tersedianya dukungan anggaran untuk pengawasan dan pemeriksaan lapangan {$manmit->nama}.";
        }
        if ($tujuanLines === []) {
            $tujuanLines[] = "Menjamin pelaksanaan kegiatan {$manmit->nama} sesuai pedoman teknis dan standar kualitas BPS.";
        }

        $derivedKeluaran = $this->pokContext->deriveTargetKeluaran($manmit, is_array($items) ? $items : []);

        return [
            'latar_belakang' => "Dalam rangka memenuhi kebutuhan data statistik resmi yang akurat dan tepat waktu, {$satker} melaksanakan rangkaian kegiatan {$manmit->nama}. Pelaksanaan kegiatan yang terencana dan didukung sumber daya memadai diperlukan agar setiap tahapan pengumpulan, pemeriksaan, dan pengolahan data berjalan optimal.",
            'dasar_hukum' => $dasarHukum,
            'maksud_tujuan' => implode("\n", $tujuanLines),
            'sasaran' => "Petugas kegiatan adalah pegawai organik BPS dan Mitra Statistik {$lokasi}.",
            'ruang_lingkup' => '',
            'keluaran' => $derivedKeluaran ?? "Laporan dan dokumen hasil {$manmit->nama}",
            'jadwal_pelaksanaan' => $periode,
            'sumber_ai' => false,
        ];
    }

    /**
     * @param  array<string, mixed>  $pokSummary
     * @return array<string, mixed>|null
     */
    private function requestAiKak(
        KegiatanManmit $manmit,
        string $dasarHukum,
        array $pokSummary,
        string $konteksTambahan = '',
        string $lokasiKegiatan = '',
    ): ?array {
        if (trim((string) config('services.ai.api_key', '')) === '') {
            return null;
        }

        $userContext = $this->pokContext->buildPromptContext($manmit, $dasarHukum, $pokSummary, $konteksTambahan, $lokasiKegiatan);

        try {
            return $this->aiClient->requestJson(
                [
                    [
                        'role' => 'system',
                        'content' => 'Anda penyusun Kerangka Acuan Kerja (KAK) resmi Badan Pusat Statistik (BPS) berbahasa dinas baku (EYD). '.
                            'ATURAN WAJIB: (1) JANGAN mengarang angka, kode surat, atau fakta di luar konteks. '.
                            '(2) JANGAN menyalin ulang daftar baris POK, kode akun [521213]/[524113], atau nominal pagu rupiah ke bagian mana pun — semua angka anggaran sudah ditampilkan otomatis di tabel G. Sumber Pembiayaan. '.
                            '(3) Petakan tiap kunci persis ke format KAK BPS A-H: '.
                            'latar_belakang = B. Latar Belakang (1-2 paragraf substansi mengapa kegiatan penting, tanpa pagu rupiah); '.
                            'maksud_tujuan = C. Tujuan (2-3 poin singkat dipisah baris baru, mis. "Tersedianya dukungan anggaran untuk ..."); '.
                            'keluaran = D. Target/Keluaran (1 frasa SANGAT singkat untuk sel tabel, maks 10 kata, format "<jumlah> <satuan output> <nama kegiatan>"); '.
                            'sasaran = E. Petugas Kegiatan (1 kalimat siapa petugasnya, contoh: "Pegawai organik BPS dan Mitra Statistik.", BUKAN volume dokumen!); '.
                            'ruang_lingkup = F. Catatan singkat tahapan/lokasi pelaksanaan (1 kalimat singkat atau string kosong "", TANPA nominal pagu atau daftar item POK); '.
                            'jadwal_pelaksanaan = kolom Jadwal di tabel F (ringkas saja, contoh: "Januari s.d. Desember 2026", TANPA jam 00:00:00). '.
                            'Balas HANYA SATU objek JSON valid tanpa teks pengantar dan tanpa blok markdown dengan kunci persis: {"latar_belakang":"...","maksud_tujuan":"...","sasaran":"...","ruang_lingkup":"...","keluaran":"...","jadwal_pelaksanaan":"..."}',
                    ],
                    [
                        'role' => 'user',
                        'content' => $userContext,
                    ],
                ],
                'KakDanAnalisis',
                null,
                0.2,
                null,
                $this->kakJsonSchema(),
                fn (array $raw): array => $this->validateKakDraft($raw),
            );
        } catch (\Throwable $e) {
            Log::warning('KakDanAnalisisService fallback to deterministic draft: '.$e->getMessage());

            return null;
        }
    }

    /**
     * Strict JSON Schema (OpenAI-compatible constrained decoding) untuk KAK Induk.
     *
     * @return array<string, mixed>
     */
    private function kakJsonSchema(): array
    {
        return [
            'name' => 'bps_kak_induk_draft',
            'strict' => true,
            'schema' => [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => [
                    'latar_belakang',
                    'maksud_tujuan',
                    'sasaran',
                    'ruang_lingkup',
                    'keluaran',
                    'jadwal_pelaksanaan',
                ],
                'properties' => [
                    'latar_belakang' => ['type' => 'string'],
                    'maksud_tujuan' => ['type' => 'string'],
                    'sasaran' => ['type' => 'string'],
                    'ruang_lingkup' => ['type' => 'string'],
                    'keluaran' => ['type' => 'string'],
                    'jadwal_pelaksanaan' => ['type' => 'string'],
                ],
            ],
        ];
    }

    /**
     * Validasi semantik PHP: pastikan bagian wajib KAK terisi string valid & bersihkan timestamp 00:00:00.
     * `ruang_lingkup` boleh string kosong karena tabel F sudah memuat jadwal & lokasi.
     *
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    private function validateKakDraft(array $raw): array
    {
        $required = [
            'latar_belakang',
            'maksud_tujuan',
            'sasaran',
            'keluaran',
            'jadwal_pelaksanaan',
        ];

        $validated = [];
        foreach ($required as $field) {
            if (! array_key_exists($field, $raw) || ! is_string($raw[$field]) || trim($raw[$field]) === '') {
                throw new \RuntimeException("Validasi skema KAK gagal: bagian {$field} kosong atau bukan string.");
            }
            $validated[$field] = $this->stripRawMidnightTimestamps(trim($raw[$field]));
        }

        $rl = $raw['ruang_lingkup'] ?? '';
        $validated['ruang_lingkup'] = is_string($rl) ? $this->stripRawMidnightTimestamps(trim($rl)) : '';

        return $validated;
    }

    private function stripRawMidnightTimestamps(string $text): string
    {
        return (string) preg_replace_callback(
            '/\b(\d{4}-\d{2}-\d{2})\s+00:00:00\b/',
            static fn (array $m): string => TanggalIndonesiaHelper::format($m[1], $m[1]),
            $text
        );
    }

    /**
     * @param  array<string, mixed>  $raw
     * @param  array<string, mixed>  $fallback
     * @return array<string, mixed>
     */
    private function normalizeKakPayload(array $raw, bool $fromAi, array $fallback = []): array
    {
        return [
            'latar_belakang' => (string) ($raw['latar_belakang'] ?? $fallback['latar_belakang'] ?? ''),
            'dasar_hukum' => (string) ($raw['dasar_hukum'] ?? $fallback['dasar_hukum'] ?? ''),
            'konteks_tambahan' => (string) ($raw['konteks_tambahan'] ?? $fallback['konteks_tambahan'] ?? ''),
            'lokasi_kegiatan' => (string) ($raw['lokasi_kegiatan'] ?? $fallback['lokasi_kegiatan'] ?? ''),
            'tanggal_pengesahan' => (string) ($raw['tanggal_pengesahan'] ?? $fallback['tanggal_pengesahan'] ?? ''),
            'pj_nip' => (string) ($raw['pj_nip'] ?? $fallback['pj_nip'] ?? ''),
            'maksud_tujuan' => (string) ($raw['maksud_tujuan'] ?? $fallback['maksud_tujuan'] ?? ''),
            'sasaran' => (string) ($raw['sasaran'] ?? $fallback['sasaran'] ?? ''),
            'ruang_lingkup' => (string) ($raw['ruang_lingkup'] ?? $fallback['ruang_lingkup'] ?? ''),
            'keluaran' => (string) ($raw['keluaran'] ?? $fallback['keluaran'] ?? ''),
            'jadwal_pelaksanaan' => (string) ($raw['jadwal_pelaksanaan'] ?? $fallback['jadwal_pelaksanaan'] ?? ''),
            'sumber_ai' => $fromAi,
            'pok_snapshot' => $raw['pok_snapshot'] ?? null,
            'pok_item_keys' => is_array($raw['pok_item_keys'] ?? null) ? array_values($raw['pok_item_keys']) : [],
            'pok_hierarchy' => is_array($raw['pok_hierarchy'] ?? null) ? array_values($raw['pok_hierarchy']) : [],
            'pok_items' => is_array($raw['pok_items'] ?? null) ? array_values($raw['pok_items']) : [],
            'total_pagu' => (float) ($raw['total_pagu'] ?? 0),
            'total_realisasi' => (float) ($raw['total_realisasi'] ?? 0),
            'total_sisa' => (float) ($raw['total_sisa'] ?? 0),
        ];
    }
}
