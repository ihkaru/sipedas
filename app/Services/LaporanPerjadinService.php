<?php

namespace App\Services;

use App\Models\FieldPhoto;
use App\Models\LaporanPerjadin;
use App\Models\Pegawai;
use App\Models\Pengaturan;
use App\Models\Penugasan;
use App\Models\PresetRutePerjadin;
use App\Models\User;
use App\Services\AI\LaporanClarificationService;
use App\Services\SuratTugas\TranslokDeepLinkService;
use App\Services\SuratTugas\TranslokScheduleService;
use App\Supports\Constants;
use App\Supports\TanggalMerah;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LaporanPerjadinService
{
    public function __construct(
        protected AIService $aiService
    ) {}

    public static function canViewPenugasan(?User $user, Penugasan $penugasan): bool
    {
        if (! $user) {
            return false;
        }

        if (TranslokScheduleService::isGlobalMonitor($user)) {
            return true;
        }

        $nip = $user->pegawai?->nip;
        if (! empty($nip) && (
            $nip === $penugasan->nip
            || $nip === $penugasan->nip_pengaju
            || $nip === $penugasan->kegiatan?->pj_kegiatan_id
        )) {
            return true;
        }

        return Penugasan::isUserApprover($user, $penugasan->plh_id);
    }

    public static function canEditTenggat(?User $user, Penugasan $penugasan): bool
    {
        if (! $user) {
            return false;
        }

        if ($user->hasAnyRole(['super_admin', 'operator_umum', 'ppk', 'bendahara', 'ppspm'])) {
            return true;
        }

        $nip = $user->pegawai?->nip;

        return ! empty($nip) && ($nip === $penugasan->nip || $nip === $penugasan->nip_pengaju);
    }

    public static function canApproveDispensasi(?User $user, ?Penugasan $penugasan = null): bool
    {
        if (! $user) {
            return false;
        }

        if ($user->hasAnyRole(['super_admin', 'ppk'])) {
            return true;
        }

        $nip = $user->pegawai?->nip;
        if (empty($nip)) {
            return false;
        }

        $ppk = Pegawai::getPpkByDate($penugasan->tgl_pengajuan_tugas ?? now());

        return $ppk !== null && $ppk->nip === $nip;
    }

    /**
     * Muat seluruh konteks penugasan & discovery agent untuk endpoint GET/check/print.
     *
     * @return array<string, mixed>
     */
    public function serialize(Penugasan $penugasan, bool $includeDiscovery = true, bool $workdaysOnly = false): array
    {
        $penugasan->loadMissing([
            'pegawai',
            'mitra',
            'kegiatan',
            'suratTugas',
            'suratPerjadin',
            'tujuanSuratTugas',
            'riwayatPengajuan',
            'laporanPerjadin',
        ]);

        $laporan = $penugasan->laporanPerjadin;
        $identitas = $this->buildIdentityContext($penugasan);
        $hasil = is_array($laporan?->hasil_kegiatan) ? $laporan->hasil_kegiatan : [];
        $isi = is_array($laporan?->isi_kegiatan) ? $laporan->isi_kegiatan : [];
        $fotos = is_array($laporan?->foto_dokumentasi) ? array_values($laporan->foto_dokumentasi) : [];

        $status = $this->resolveStatus($laporan);

        $data = [
            'penugasan_id' => $penugasan->id,
            'sudah_dibuat' => $laporan !== null,
            'status' => $status,
            'tanggal_laporan' => $laporan?->tanggal_laporan?->format('Y-m-d') ?? $identitas['tgl_akhir_tugas'],
            'updated_at' => $laporan?->updated_at?->toIso8601String(),
            'identitas' => $identitas,
            'dokumen' => [
                'url_api' => url("/api/v1/penugasan/{$penugasan->id}/laporan-perjadin"),
                'url_check' => url("/api/v1/penugasan/{$penugasan->id}/laporan-perjadin/check"),
                'url_cetak' => url("/cetak/laporan-perjadin/{$penugasan->id}"),
                'url_cetak_pdf' => url("/cetak/laporan-perjadin/{$penugasan->id}?format=pdf"),
                'url_cetak_sptjm' => url("/cetak/laporan-perjadin/{$penugasan->id}/sptjm"),
                'url_halaman' => url("/a/laporan-perjadin/{$penugasan->id}"),
            ],
            'kepatuhan_tenggat' => app(PerjadinDeadlineService::class)->evaluate($penugasan, $laporan),
            'isi_kegiatan' => $isi,
            'hasil_kegiatan' => [
                'dasar_pelaksanaan' => $hasil['dasar_pelaksanaan'] ?? $identitas['dasar_pelaksanaan'],
                'moda_transportasi' => $this->formatModaTransportasi((string) ($hasil['moda_transportasi'] ?? $identitas['moda_transportasi'])),
                'daerah_dikunjungi' => $hasil['daerah_dikunjungi'] ?? $identitas['daerah_dikunjungi'],
                'tabel_kegiatan' => array_values(is_array($hasil['tabel_kegiatan'] ?? null) ? $hasil['tabel_kegiatan'] : []),
                'uraian_kegiatan_polished' => $hasil['uraian_kegiatan_polished'] ?? null,
                'permasalahan_dan_solusi_polished' => $hasil['permasalahan_dan_solusi_polished'] ?? null,
                'ringkasan' => $hasil['ringkasan'] ?? '',
                'kesimpulan' => $hasil['kesimpulan'] ?? '',
                'tindak_lanjut' => $hasil['tindak_lanjut'] ?? '',
            ],
            'foto_dokumentasi' => $fotos,
            'foto_detail' => $this->buildPhotoDetails($penugasan, $identitas['wilayah_tugas'], $fotos, $isi, $hasil, false),
        ];

        if ($includeDiscovery) {
            $data['agent_discovery'] = $this->buildDiscoveryMetadata($penugasan, $identitas, $workdaysOnly);
        }

        return $data;
    }

    /**
     * Simulasi pre-flight dry-run tanpa mutasi database atau penyimpanan file.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function check(Penugasan $penugasan, array $payload): array
    {
        $penugasan->loadMissing(['pegawai', 'mitra', 'kegiatan', 'suratTugas', 'suratPerjadin', 'tujuanSuratTugas', 'laporanPerjadin']);
        $identitas = $this->buildIdentityContext($penugasan);
        $errors = [];
        $warnings = [];

        if (! empty($payload['tanggal_laporan'])) {
            try {
                Carbon::parse((string) $payload['tanggal_laporan']);
            } catch (\Throwable) {
                $errors[] = 'Format tanggal_laporan tidak valid. Gunakan YYYY-MM-DD.';
            }
        }

        if (! empty($payload['foto_base64']) && is_array($payload['foto_base64'])) {
            foreach ($payload['foto_base64'] as $idx => $item) {
                $raw = is_array($item) ? (string) ($item['data'] ?? '') : (string) $item;
                if (trim($raw) === '') {
                    $errors[] = "foto_base64[{$idx}] kosong.";

                    continue;
                }
                if ($this->extractBase64Binary($raw) === null) {
                    $errors[] = "foto_base64[{$idx}] bukan string base64 gambar yang valid.";
                }
            }
        }

        if (array_key_exists('tabel_kegiatan', $payload) && $payload['tabel_kegiatan'] !== null && ! is_array($payload['tabel_kegiatan'])) {
            $errors[] = 'Field tabel_kegiatan harus berupa array of objects.';
        } elseif (is_array($payload['tabel_kegiatan'] ?? null)) {
            foreach ($payload['tabel_kegiatan'] as $idx => $row) {
                if (! is_array($row)) {
                    $errors[] = "tabel_kegiatan[{$idx}] harus berupa object, bukan ".gettype($row).'.';
                    break;
                }
            }
        }

        foreach (['harian', 'items'] as $harianKey) {
            if (array_key_exists($harianKey, $payload) && $payload[$harianKey] !== null && ! is_array($payload[$harianKey])) {
                $errors[] = "Field {$harianKey} harus berupa array of objects.";
            } elseif (is_array($payload[$harianKey] ?? null)) {
                foreach ($payload[$harianKey] as $idx => $dayItem) {
                    if (! is_array($dayItem)) {
                        $errors[] = "{$harianKey}[{$idx}] harus berupa object, bukan ".gettype($dayItem).'.';
                        break;
                    }
                }
            }
        }

        $hasTabel = ! empty($payload['tabel_kegiatan']) && is_array($payload['tabel_kegiatan']);
        $hasSingleUraian = ! empty($payload['uraian_kegiatan']) || ! empty($payload['uraian']);
        $hasHarian = ! empty($payload['harian']) || ! empty($payload['items']);
        $hasPeriodik = ! empty($payload['periodik']) && is_array($payload['periodik']);
        $isDraft = filter_var($payload['is_draft'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $existing = $penugasan->laporanPerjadin;

        if (! $isDraft && ! $hasTabel && ! $hasSingleUraian && ! $hasHarian && ! $hasPeriodik && $existing === null) {
            $errors[] = 'Minimal sertakan salah satu konten laporan: tabel_kegiatan, uraian_kegiatan, harian/items, atau periodik.';
        }

        if ($penugasan->suratTugas === null) {
            $warnings[] = 'Penugasan belum memiliki nomor Surat Tugas resmi; dasar_pelaksanaan akan memakai fallback keterangan ST.';
        }

        $deadlineEval = app(PerjadinDeadlineService::class)->evaluate($penugasan, $existing);
        $submitPencairan = filter_var($payload['submit_pencairan'] ?? false, FILTER_VALIDATE_BOOLEAN);
        if ($submitPencairan && $deadlineEval['is_terlambat']) {
            $alasan = trim((string) ($payload['alasan_keterlambatan'] ?? $existing->alasan_keterlambatan ?? ''));
            if ($alasan === '') {
                $errors[] = 'Pengajuan pencairan melewati batas 1 bulan ('.$deadlineEval['batas_pengajuan_at'].'). Field alasan_keterlambatan wajib diisi untuk penerbitan SPTJM.';
            }
        }

        $normalizedPreview = null;
        $clarification = null;
        if (empty($errors)) {
            $normalized = $this->normalizePayloadWithoutSideEffects($penugasan, $identitas, $payload);
            $clarification = app(LaporanClarificationService::class)->evaluate(
                $identitas,
                $normalized['isi_kegiatan'],
                $normalized['hasil_kegiatan'],
                $payload
            );
            foreach ($clarification['advisories'] as $adv) {
                $warnings[] = (string) ($adv['message'] ?? '');
            }
            $normalizedPreview = [
                'tanggal_laporan' => $normalized['tanggal_laporan'],
                'dasar_pelaksanaan' => $normalized['hasil_kegiatan']['dasar_pelaksanaan'],
                'moda_transportasi' => $normalized['hasil_kegiatan']['moda_transportasi'],
                'daerah_dikunjungi' => $normalized['hasil_kegiatan']['daerah_dikunjungi'],
                'jumlah_baris_tabel' => count($normalized['hasil_kegiatan']['tabel_kegiatan'] ?? []),
                'tabel_kegiatan_sample' => array_slice($normalized['hasil_kegiatan']['tabel_kegiatan'] ?? [], 0, 3),
            ];
        }

        return [
            'eligible' => empty($errors),
            'errors' => $errors,
            'warnings' => array_values(array_filter($warnings)),
            'clarification' => $clarification,
            'normalized_preview' => $normalizedPreview,
            'remediation_hint' => empty($errors)
                ? 'Payload valid dan siap disimpan via POST/PUT /api/v1/penugasan/'.$penugasan->id.'/laporan-perjadin.'
                : 'Perbaiki field pada errors[]. Anda dapat menyalin kerangka siap pakai dari GET /api/v1/penugasan/'.$penugasan->id.'/laporan-perjadin -> agent_discovery.ready_template.',
        ];
    }

    /**
     * Simpan atau perbarui laporan perjadin secara atomik dari berbagai bentuk payload agent.
     *
     * @param  array<string, mixed>  $payload
     * @param  array<int, UploadedFile>  $uploadedFiles
     * @return array<string, mixed>
     */
    public function upsert(
        Penugasan $penugasan,
        array $payload,
        array $uploadedFiles = [],
        bool $allowDispensasiOverride = false,
        ?UploadedFile $sptjmFile = null
    ): array {
        $penugasan->loadMissing([
            'pegawai',
            'mitra',
            'kegiatan',
            'suratTugas',
            'suratPerjadin',
            'tujuanSuratTugas',
            'riwayatPengajuan',
            'laporanPerjadin',
        ]);

        $identitas = $this->buildIdentityContext($penugasan);
        $useAi = filter_var($payload['use_ai'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $aiUsed = false;
        $aiError = null;

        $normalized = $this->normalizePayloadWithoutSideEffects($penugasan, $identitas, $payload);
        $clarificationService = app(LaporanClarificationService::class);
        $clarification = $clarificationService->evaluate(
            $identitas,
            $normalized['isi_kegiatan'],
            $normalized['hasil_kegiatan'],
            $payload
        );
        $clarificationRequired = false;

        if ($useAi) {
            if ($clarification['status'] === 'needs_clarification') {
                // Jangan blokir penyimpanan draf; kembalikan pertanyaan 1-sesi agar user bisa melengkapi tanpa kehilangan data.
                $clarificationRequired = true;
            } else {
                $answers = $clarificationService->normalizeAnswers($payload['clarification_answers'] ?? []);
                $clarificationContext = $clarificationService->buildPromptContextFromAnswers($answers);
                [$aiResult, $aiUsed, $aiError] = $this->tryAiPolish(
                    $identitas,
                    $normalized['isi_kegiatan'],
                    $normalized['hasil_kegiatan'],
                    $clarificationContext
                );
                if ($aiResult !== null) {
                    $existingManualRows = $normalized['hasil_kegiatan']['tabel_kegiatan'] ?? [];
                    $normalized['hasil_kegiatan'] = array_merge($normalized['hasil_kegiatan'], $aiResult);
                    if (empty($normalized['hasil_kegiatan']['tabel_kegiatan']) && ! empty($existingManualRows)) {
                        $normalized['hasil_kegiatan']['tabel_kegiatan'] = $existingManualRows;
                    }
                }
            }
        }

        $storedPhotoPaths = $this->resolveAndPersistPhotos($penugasan, $payload, $uploadedFiles);
        $deadlineService = app(PerjadinDeadlineService::class);
        $existing = $penugasan->laporanPerjadin;
        $deadlineDate = $existing->batas_pengajuan_at ?? $deadlineService->calculateDeadline($penugasan);
        $submitPencairan = filter_var($payload['submit_pencairan'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $diajukanAt = $existing->diajukan_pencairan_at ?? ($submitPencairan ? now() : null);
        $alasanTerlambat = array_key_exists('alasan_keterlambatan', $payload)
            ? (trim((string) $payload['alasan_keterlambatan']) ?: null)
            : $existing?->alasan_keterlambatan;
        $isTerlambat = $deadlineDate !== null && ($diajukanAt ?? now())->gt($deadlineDate->copy()->endOfDay());
        $validDispensasi = [
            LaporanPerjadin::DISPENSASI_NONE,
            LaporanPerjadin::DISPENSASI_MENUNGGU_PPK,
            LaporanPerjadin::DISPENSASI_DISETUJUI,
            LaporanPerjadin::DISPENSASI_DITOLAK,
        ];
        $existingDispensasi = $existing?->status_dispensasi;
        if ($allowDispensasiOverride && isset($payload['status_dispensasi']) && in_array((string) $payload['status_dispensasi'], $validDispensasi, true)) {
            $statusDispensasi = (string) $payload['status_dispensasi'];
        } else {
            $statusDispensasi = $this->computeDispensasiTransition($existingDispensasi, $isTerlambat, $submitPencairan);
        }

        $sptjmFilePath = $existing?->sptjm_file_path;
        if ($sptjmFile !== null) {
            $storedSptjm = $sptjmFile->store('laporan-perjadin-sptjm', 'public');
            if ($storedSptjm !== false) {
                $sptjmFilePath = $storedSptjm;
            }
        } elseif (array_key_exists('sptjm_file_path', $payload)) {
            $rawSptjmPath = trim((string) ($payload['sptjm_file_path'] ?? ''));
            if ($rawSptjmPath === '') {
                $sptjmFilePath = null;
            } else {
                $cleanSptjm = $this->sanitizeStoragePath($rawSptjmPath);
                if ($cleanSptjm !== null && str_starts_with($cleanSptjm, 'laporan-perjadin-sptjm/')) {
                    $sptjmFilePath = $cleanSptjm;
                }
            }
        }

        /** @var LaporanPerjadin $laporan */
        $laporan = DB::transaction(function () use ($penugasan, $normalized, $storedPhotoPaths, $deadlineDate, $diajukanAt, $isTerlambat, $alasanTerlambat, $sptjmFilePath, $statusDispensasi): LaporanPerjadin {
            return LaporanPerjadin::updateOrCreate(
                ['penugasan_id' => $penugasan->id],
                [
                    'tanggal_laporan' => $normalized['tanggal_laporan'],
                    'batas_pengajuan_at' => $deadlineDate?->toDateString(),
                    'diajukan_pencairan_at' => $diajukanAt,
                    'is_terlambat' => $isTerlambat,
                    'alasan_keterlambatan' => $alasanTerlambat,
                    'sptjm_file_path' => $sptjmFilePath,
                    'status_dispensasi' => $statusDispensasi,
                    'isi_kegiatan' => $normalized['isi_kegiatan'],
                    'hasil_kegiatan' => $normalized['hasil_kegiatan'],
                    'foto_dokumentasi' => $storedPhotoPaths,
                ]
            );
        });

        $penugasan->setRelation('laporanPerjadin', $laporan);

        return [
            'laporan' => $laporan,
            'serialized' => $this->serialize($penugasan, false),
            'ai_used' => $aiUsed,
            'ai_error' => $aiError,
            'clarification_required' => $clarificationRequired,
            'clarification' => $clarification,
        ];
    }

    public function saveSptjm(
        Penugasan $penugasan,
        ?string $alasanKeterlambatan,
        ?UploadedFile $sptjmFile = null,
        ?string $tanggalLaporanFallback = null
    ): LaporanPerjadin {
        $penugasan->loadMissing('laporanPerjadin');
        $existing = $penugasan->laporanPerjadin;
        $deadlineDate = $existing->batas_pengajuan_at ?? app(PerjadinDeadlineService::class)->calculateDeadline($penugasan);
        $alasan = trim((string) ($alasanKeterlambatan ?? ''));
        $path = $existing?->sptjm_file_path;

        if ($sptjmFile !== null) {
            $stored = $sptjmFile->store('laporan-perjadin-sptjm', 'public');
            if ($stored !== false) {
                $path = $stored;
            }
        }

        /** @var LaporanPerjadin $laporan */
        $laporan = DB::transaction(fn (): LaporanPerjadin => LaporanPerjadin::updateOrCreate(
            ['penugasan_id' => $penugasan->id],
            [
                'tanggal_laporan' => $this->resolveDefaultTanggalLaporan($penugasan, $existing, $tanggalLaporanFallback),
                'batas_pengajuan_at' => $deadlineDate?->toDateString(),
                'alasan_keterlambatan' => $alasan !== '' ? $alasan : null,
                'sptjm_file_path' => $path,
                'status_dispensasi' => ($existing?->status_dispensasi ?: null) ?? LaporanPerjadin::DISPENSASI_NONE,
            ]
        ));

        $penugasan->setRelation('laporanPerjadin', $laporan);

        return $laporan;
    }

    /**
     * @throws ValidationException
     */
    public function submitPencairan(
        Penugasan $penugasan,
        ?string $alasanKeterlambatan = null,
        ?UploadedFile $sptjmFile = null,
        ?string $tanggalLaporanFallback = null
    ): LaporanPerjadin {
        $penugasan->loadMissing('laporanPerjadin');
        $existing = $penugasan->laporanPerjadin;
        $deadlineService = app(PerjadinDeadlineService::class);
        $eval = $deadlineService->evaluate($penugasan, $existing);
        $isLate = (bool) ($eval['is_terlambat'] ?? false);

        $alasan = trim((string) ($alasanKeterlambatan ?? $existing->alasan_keterlambatan ?? ''));
        if ($isLate && $alasan === '') {
            throw ValidationException::withMessages([
                'alasan_keterlambatan' => [
                    'Pengajuan melewati batas 1 bulan ('.($eval['batas_pengajuan_at'] ?? '-').'). Isi alasan keterlambatan terlebih dahulu.',
                ],
            ]);
        }

        $path = $existing?->sptjm_file_path;
        if ($sptjmFile !== null) {
            $stored = $sptjmFile->store('laporan-perjadin-sptjm', 'public');
            if ($stored !== false) {
                $path = $stored;
            }
        }

        $deadlineDate = $existing->batas_pengajuan_at ?? $deadlineService->calculateDeadline($penugasan);
        $wasPendingBefore = $existing?->status_dispensasi === LaporanPerjadin::DISPENSASI_MENUNGGU_PPK;
        $statusDispensasi = $this->computeDispensasiTransition($existing?->status_dispensasi, $isLate, true);

        /** @var LaporanPerjadin $laporan */
        $laporan = DB::transaction(fn (): LaporanPerjadin => LaporanPerjadin::updateOrCreate(
            ['penugasan_id' => $penugasan->id],
            [
                'tanggal_laporan' => $this->resolveDefaultTanggalLaporan($penugasan, $existing, $tanggalLaporanFallback),
                'batas_pengajuan_at' => $deadlineDate?->toDateString(),
                'diajukan_pencairan_at' => $existing->diajukan_pencairan_at ?? now(),
                'is_terlambat' => $isLate,
                'alasan_keterlambatan' => $alasan !== '' ? $alasan : null,
                'sptjm_file_path' => $path,
                'status_dispensasi' => $statusDispensasi,
            ]
        ));

        $penugasan->setRelation('laporanPerjadin', $laporan);

        if (! $wasPendingBefore && $laporan->status_dispensasi === LaporanPerjadin::DISPENSASI_MENUNGGU_PPK) {
            $this->notifyDispensasiRequested($penugasan, $laporan);
        }

        return $laporan;
    }

    public function markSubmittedByCollection(Penugasan $penugasan, ?Carbon $collectedAt = null): LaporanPerjadin
    {
        $penugasan->loadMissing('laporanPerjadin');
        $existing = $penugasan->laporanPerjadin;
        if ($existing !== null && $existing->diajukan_pencairan_at !== null) {
            return $existing;
        }

        $deadlineService = app(PerjadinDeadlineService::class);
        $deadlineDate = $existing->batas_pengajuan_at ?? $deadlineService->calculateDeadline($penugasan);
        $submittedAt = $collectedAt ?? now();
        $isLate = $deadlineDate !== null && $submittedAt->gt($deadlineDate->copy()->endOfDay());
        $statusDispensasi = $this->computeDispensasiTransition($existing?->status_dispensasi, $isLate, true);

        /** @var LaporanPerjadin $laporan */
        $laporan = DB::transaction(fn (): LaporanPerjadin => LaporanPerjadin::updateOrCreate(
            ['penugasan_id' => $penugasan->id],
            [
                'tanggal_laporan' => $this->resolveDefaultTanggalLaporan($penugasan, $existing),
                'batas_pengajuan_at' => $deadlineDate?->toDateString(),
                'diajukan_pencairan_at' => $submittedAt,
                'is_terlambat' => $isLate,
                'status_dispensasi' => $statusDispensasi,
            ]
        ));

        $penugasan->setRelation('laporanPerjadin', $laporan);

        return $laporan;
    }

    /**
     * @throws ValidationException
     */
    public function decideDispensasi(Penugasan $penugasan, string $decision): LaporanPerjadin
    {
        if (! in_array($decision, [LaporanPerjadin::DISPENSASI_DISETUJUI, LaporanPerjadin::DISPENSASI_DITOLAK], true)) {
            throw ValidationException::withMessages([
                'decision' => ['Keputusan dispensasi harus DISETUJUI atau DITOLAK.'],
            ]);
        }

        $penugasan->loadMissing('laporanPerjadin');
        $laporan = $penugasan->laporanPerjadin;
        if (! $laporan) {
            throw ValidationException::withMessages([
                'laporan_perjadin' => ['Laporan perjadin untuk penugasan ini belum dibuat.'],
            ]);
        }

        $laporan->update(['status_dispensasi' => $decision]);
        $fresh = $laporan->fresh() ?? $laporan;
        $penugasan->setRelation('laporanPerjadin', $fresh);

        $this->notifyDispensasiDecided($penugasan, $fresh);

        return $fresh;
    }

    protected function notifyDispensasiRequested(Penugasan $penugasan, LaporanPerjadin $laporan): void
    {
        try {
            $penugasan->loadMissing(['pegawai', 'kegiatan', 'suratTugas']);
            $targets = [];

            $ppkByDate = Pegawai::getPpkByDate($penugasan->tgl_pengajuan_tugas ?? now());
            if ($ppkByDate && ! empty($ppkByDate->nomor_wa)) {
                $targets[] = (string) $ppkByDate->nomor_wa;
            }

            try {
                foreach (User::getPpk(true) as $ppkUser) {
                    if ($ppkUser instanceof User && ! empty($ppkUser->pegawai->nomor_wa)) {
                        $targets[] = (string) $ppkUser->pegawai->nomor_wa;
                    }
                }
            } catch (\Throwable) {
                // Abaikan jika role 'ppk' belum dibuat pada lingkungan test
            }

            $targets = array_values(array_unique($targets));
            if (empty($targets)) {
                return;
            }

            $nama = $penugasan->pegawai->nama ?? $penugasan->nip ?? 'Pegawai';
            $kegNama = $penugasan->kegiatan->nama ?? '-';
            $alasan = $laporan->alasan_keterlambatan ?: '-';
            $link = TranslokDeepLinkService::dispensasiUrl();

            $msg = "*Permohonan Dispensasi Keterlambatan Perjadin | DOKTER-V*\n\n"
                ."Yth. *PPK*,\n"
                ."*{$nama}* mengajukan pencairan perjadin melewati batas 1 bulan untuk kegiatan *{$kegNama}*.\n"
                ."Alasan: _{$alasan}_\n\n"
                ."Tinjau & putuskan dispensasi di:\n{$link}";

            foreach ($targets as $wa) {
                WhatsappNotifier::send($wa, $msg, 'whatsapp_notify_perjadin_deadline');
            }
        } catch (\Throwable $e) {
            Log::warning('T9 notifyDispensasiRequested gagal: '.$e->getMessage());
        }
    }

    protected function notifyDispensasiDecided(Penugasan $penugasan, LaporanPerjadin $laporan): void
    {
        try {
            $penugasan->loadMissing(['pegawai', 'kegiatan']);
            $targetWa = $penugasan->pegawai?->nomor_wa;
            if (empty($targetWa)) {
                return;
            }

            $nama = $penugasan->pegawai->nama ?? $penugasan->nip ?? 'Pegawai';
            $kegNama = $penugasan->kegiatan->nama ?? '-';
            $statusLabel = $laporan->status_dispensasi === LaporanPerjadin::DISPENSASI_DISETUJUI
                ? 'DISETUJUI PPK'
                : 'DITOLAK PPK';
            $link = TranslokDeepLinkService::laporanUrl($penugasan);

            $msg = "*Keputusan Dispensasi PPK | DOKTER-V*\n\n"
                ."Halo, *{$nama}*,\n"
                ."Permohonan dispensasi keterlambatan Anda untuk kegiatan *{$kegNama}* dinyatakan *{$statusLabel}*.\n\n"
                ."Detail laporan & SPTJM:\n{$link}";

            WhatsappNotifier::send((string) $targetWa, $msg, 'whatsapp_notify_perjadin_deadline');
        } catch (\Throwable $e) {
            Log::warning('T9 notifyDispensasiDecided gagal: '.$e->getMessage());
        }
    }

    /**
     * Unggah 1 foto dokumentasi lapangan beserta metadata GPS/waktu/catatan ke laporan_perjadins.
     *
     * @param  array<string, mixed>  $meta
     * @return array{laporan: LaporanPerjadin, path: string, photo: array<string, mixed>|null, serialized: array<string, mixed>}
     */
    public function attachFieldPhoto(Penugasan $penugasan, UploadedFile $file, array $meta = []): array
    {
        $penugasan->loadMissing([
            'pegawai',
            'mitra',
            'kegiatan',
            'suratTugas',
            'suratPerjadin',
            'tujuanSuratTugas',
            'riwayatPengajuan',
            'laporanPerjadin',
        ]);

        $storedPath = $file->store('laporan-perjadin', 'public');
        if ($storedPath === false) {
            throw new \RuntimeException('Gagal menyimpan file foto ke penyimpanan publik.');
        }

        $lat = isset($meta['latitude']) && $meta['latitude'] !== '' ? (float) $meta['latitude'] : null;
        $lng = isset($meta['longitude']) && $meta['longitude'] !== '' ? (float) $meta['longitude'] : null;
        $koordinat = trim((string) ($meta['koordinat'] ?? ''));
        if ($koordinat === '' && $lat !== null && $lng !== null) {
            $koordinat = "{$lat}, {$lng}";
        }

        $takenAt = null;
        if (! empty($meta['taken_at'])) {
            try {
                $appTz = (string) config('app.timezone', 'Asia/Jakarta');
                $takenAt = Carbon::parse((string) $meta['taken_at'], $appTz)->setTimezone($appTz)->toIso8601String();
            } catch (\Throwable) {
                $takenAt = (string) $meta['taken_at'];
            }
        }

        $tanggal = null;
        if (! empty($meta['tanggal'])) {
            try {
                $tanggal = Carbon::parse((string) $meta['tanggal'])->toDateString();
            } catch (\Throwable) {
                $tanggal = null;
            }
        }

        $lokasiLabel = trim((string) ($meta['lokasi_label'] ?? ''));
        $catatan = trim((string) ($meta['catatan'] ?? ''));

        $existing = $penugasan->laporanPerjadin;
        $deadlineDate = $existing->batas_pengajuan_at ?? app(PerjadinDeadlineService::class)->calculateDeadline($penugasan);

        /** @var LaporanPerjadin $laporan */
        $laporan = DB::transaction(function () use ($penugasan, $existing, $storedPath, $deadlineDate, $takenAt, $lat, $lng, $koordinat, $lokasiLabel, $tanggal, $catatan): LaporanPerjadin {
            $fotos = is_array($existing?->foto_dokumentasi) ? array_values($existing->foto_dokumentasi) : [];
            if (! in_array($storedPath, $fotos, true)) {
                $fotos[] = $storedPath;
            }

            $isi = is_array($existing?->isi_kegiatan) ? $existing->isi_kegiatan : ['mode_laporan' => 'harian', 'items' => []];
            if (($isi['mode_laporan'] ?? 'harian') === 'harian' && (! isset($isi['items']) || ! is_array($isi['items']))) {
                $isi['items'] = [];
            }
            if (! isset($isi['foto_metadata']) || ! is_array($isi['foto_metadata'])) {
                $isi['foto_metadata'] = [];
            }
            $isi['foto_metadata'][$storedPath] = [
                'taken_at' => $takenAt,
                'latitude' => $lat,
                'longitude' => $lng,
                'koordinat' => $koordinat !== '' ? $koordinat : null,
                'lokasi_label' => $lokasiLabel !== '' ? $lokasiLabel : null,
                'tanggal' => $tanggal,
                'catatan' => $catatan !== '' ? $catatan : null,
            ];

            return LaporanPerjadin::updateOrCreate(
                ['penugasan_id' => $penugasan->id],
                [
                    'tanggal_laporan' => $this->resolveDefaultTanggalLaporan($penugasan, $existing),
                    'batas_pengajuan_at' => $deadlineDate?->toDateString(),
                    'status_dispensasi' => ($existing?->status_dispensasi ?: null) ?? LaporanPerjadin::DISPENSASI_NONE,
                    'isi_kegiatan' => $isi,
                    'foto_dokumentasi' => $fotos,
                ]
            );
        });

        $penugasan->setRelation('laporanPerjadin', $laporan);
        $serialized = $this->serialize($penugasan, false);
        $matchingPhoto = null;
        foreach ($serialized['foto_detail'] ?? [] as $detail) {
            if (($detail['path'] ?? null) === $storedPath) {
                $matchingPhoto = $detail;
                break;
            }
        }

        return [
            'laporan' => $laporan,
            'path' => $storedPath,
            'photo' => $matchingPhoto,
            'serialized' => $serialized,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function deleteFieldPhoto(Penugasan $penugasan, string $rawPath): ?array
    {
        $cleanPath = $this->sanitizeStoragePath($rawPath);
        $penugasan->loadMissing('laporanPerjadin');
        $laporan = $penugasan->laporanPerjadin;

        if ($cleanPath === null || ! $laporan) {
            return null;
        }

        $fotos = is_array($laporan->foto_dokumentasi) ? array_values($laporan->foto_dokumentasi) : [];
        if (! in_array($cleanPath, $fotos, true)) {
            return null;
        }

        $remaining = array_values(array_filter($fotos, static fn (mixed $p): bool => (string) $p !== $cleanPath));
        $isi = is_array($laporan->isi_kegiatan) ? $laporan->isi_kegiatan : [];
        if (isset($isi['foto_metadata']) && is_array($isi['foto_metadata'])) {
            unset($isi['foto_metadata'][$cleanPath]);
        }

        $linkedFieldPhoto = FieldPhoto::where('storage_key', $cleanPath)
            ->where('penugasan_id', $penugasan->id)
            ->first();

        if ($linkedFieldPhoto !== null) {
            app(FieldPhotoService::class)->unlink($linkedFieldPhoto);
            $penugasan->setRelation('laporanPerjadin', $laporan->fresh() ?? $laporan);

            return $this->serialize($penugasan, false);
        }

        DB::transaction(function () use ($laporan, $remaining, $isi): void {
            $laporan->update([
                'foto_dokumentasi' => $remaining,
                'isi_kegiatan' => $isi,
            ]);
        });

        if (Storage::disk('public')->exists($cleanPath)) {
            Storage::disk('public')->delete($cleanPath);
        }

        $penugasan->setRelation('laporanPerjadin', $laporan->fresh() ?? $laporan);

        return $this->serialize($penugasan, false);
    }

    protected function resolveDefaultTanggalLaporan(Penugasan $penugasan, ?LaporanPerjadin $existing = null, ?string $fallback = null): string
    {
        if ($existing?->tanggal_laporan !== null) {
            return $existing->tanggal_laporan->toDateString();
        }

        if ($fallback !== null && trim($fallback) !== '') {
            try {
                return Carbon::parse($fallback)->toDateString();
            } catch (\Throwable) {
                // fallback below
            }
        }

        if ($penugasan->tgl_akhir_tugas) {
            return Carbon::parse($penugasan->tgl_akhir_tugas)->toDateString();
        }

        if ($penugasan->tgl_mulai_tugas) {
            return Carbon::parse($penugasan->tgl_mulai_tugas)->toDateString();
        }

        return now()->toDateString();
    }

    protected function computeDispensasiTransition(?string $existingStatus, bool $isLate, bool $isSubmitting): string
    {
        if ($isLate && $isSubmitting && ($existingStatus === null || $existingStatus === '' || $existingStatus === LaporanPerjadin::DISPENSASI_NONE)) {
            return LaporanPerjadin::DISPENSASI_MENUNGGU_PPK;
        }

        return ($existingStatus !== null && $existingStatus !== '')
            ? $existingStatus
            : LaporanPerjadin::DISPENSASI_NONE;
    }

    /**
     * Hapus laporan perjadin (dan kembalikan state sebelumnya untuk audit log).
     *
     * @return array<string, mixed>|null
     */
    public function delete(Penugasan $penugasan): ?array
    {
        $laporan = $penugasan->laporanPerjadin;
        if (! $laporan) {
            return null;
        }

        $stateBefore = $laporan->getAttributes();
        $laporan->delete();
        $penugasan->unsetRelation('laporanPerjadin');

        return $stateBefore;
    }

    /**
     * Siapkan seluruh data terformat untuk cetak HTML / PDF resmi F4 (215mm x 330mm).
     *
     * @return array<string, mixed>
     */
    public function preparePrintData(Penugasan $penugasan, bool $asPdfDataUri = false): array
    {
        $penugasan->loadMissing([
            'pegawai',
            'mitra',
            'kegiatan',
            'suratTugas',
            'suratPerjadin',
            'tujuanSuratTugas',
            'riwayatPengajuan',
            'laporanPerjadin',
        ]);

        $laporan = $penugasan->laporanPerjadin;
        $identitas = $this->buildIdentityContext($penugasan);
        $hasil = is_array($laporan?->hasil_kegiatan) ? $laporan->hasil_kegiatan : [];
        $isi = is_array($laporan?->isi_kegiatan) ? $laporan->isi_kegiatan : [];
        $fotos = is_array($laporan?->foto_dokumentasi) ? array_values($laporan->foto_dokumentasi) : [];

        $tabelKegiatan = array_values(is_array($hasil['tabel_kegiatan'] ?? null) ? $hasil['tabel_kegiatan'] : []);
        $tabelKegiatan = array_map(fn (array $row): array => $this->normalizeTabelRow($row, $identitas['tgl_mulai_tugas'] ?? now()->format('Y-m-d')), $tabelKegiatan);

        $tanggalLaporanRaw = $laporan?->tanggal_laporan?->format('Y-m-d')
            ?? $identitas['tgl_akhir_tugas']
            ?? now()->format('Y-m-d');

        try {
            $tanggalLaporanFormatted = Carbon::parse($tanggalLaporanRaw)->locale('id')->translatedFormat('d F Y');
        } catch (\Throwable) {
            $tanggalLaporanFormatted = $tanggalLaporanRaw;
        }

        $kotaRaw = (string) (Pengaturan::namaSatker(false) ?: config('satker.ibukota', 'Mempawah'));
        $kotaSurat = Str::title(strtolower(trim($kotaRaw)));
        $namaSatker = (string) (Pengaturan::namaSatker(true) ?: config('satker.kabkot', 'KABUPATEN MEMPAWAH'));

        return [
            'penugasan' => $penugasan,
            'laporan' => $laporan,
            'status' => $this->resolveStatus($laporan),
            'identitas' => $identitas,
            'dasar' => $hasil['dasar_pelaksanaan'] ?? $identitas['dasar_pelaksanaan'],
            'moda' => $this->formatModaTransportasi((string) ($hasil['moda_transportasi'] ?? $identitas['moda_transportasi'])),
            'daerahDikunjungi' => $hasil['daerah_dikunjungi'] ?? $identitas['daerah_dikunjungi'],
            'tabelKegiatan' => $tabelKegiatan,
            'uraianPolished' => $hasil['uraian_kegiatan_polished'] ?? null,
            'permasalahanSolusiPolished' => $hasil['permasalahan_dan_solusi_polished'] ?? null,
            'ringkasan' => $hasil['ringkasan'] ?? '',
            'kesimpulan' => $hasil['kesimpulan'] ?? '',
            'tindakLanjut' => $hasil['tindak_lanjut'] ?? '',
            'tanggalLaporanFormatted' => $tanggalLaporanFormatted,
            'kotaSurat' => $kotaSurat,
            'namaSatker' => $namaSatker,
            'namaPelaksana' => $identitas['pelaksana_nama'],
            'nipPelaksana' => $identitas['pelaksana_nip_label'],
            'pangkatGolPelaksana' => $identitas['pangkat_golongan'],
            'jabatanPelaksana' => $identitas['jabatan'],
            'photos' => $this->buildPhotoDetails($penugasan, $identitas['wilayah_tugas'], $fotos, $isi, $hasil, $asPdfDataUri),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function buildIdentityContext(Penugasan $penugasan): array
    {
        $isPegawai = ! empty($penugasan->nip);
        $pegawai = $penugasan->pegawai;
        $mitra = $penugasan->mitra;
        $kegiatan = $penugasan->kegiatan;
        $suratTugas = $penugasan->suratTugas;
        $suratPerjadin = $penugasan->suratPerjadin;

        $namaPelaksana = $isPegawai
            ? ($pegawai->nama ?? $penugasan->nip)
            : ($mitra->nama_1 ?? $penugasan->id_sobat ?? '-');

        $pangkatGolongan = $isPegawai ? ($pegawai->pangkat_golongan ?? '-') : 'Mitra Statistik';
        $jabatan = $isPegawai ? ($pegawai->jabatan ?? 'Pegawai') : Constants::JABATAN_MITRA;
        $pelaksanaId = $isPegawai ? $penugasan->nip : $penugasan->id_sobat;
        $pelaksanaNipLabel = $isPegawai ? ('NIP. '.($penugasan->nip ?? '-')) : ('ID Sobat. '.($penugasan->id_sobat ?? '-'));

        $noSt = $suratTugas->nomor_surat_tugas ?? null;
        $noSpd = $suratPerjadin->nomor_surat_perjadin ?? null;
        $tglStRaw = $suratTugas->tanggal_nomor ?? $penugasan->tgl_pengajuan_tugas;
        $tglStFormatted = '-';
        if ($tglStRaw) {
            try {
                $tglStFormatted = Carbon::parse($tglStRaw)->locale('id')->translatedFormat('d F Y');
            } catch (\Throwable) {
                $tglStFormatted = (string) $tglStRaw;
            }
        }

        $tglMulai = $penugasan->tgl_mulai_tugas ? Carbon::parse($penugasan->tgl_mulai_tugas)->format('Y-m-d') : null;
        $tglAkhir = $penugasan->tgl_akhir_tugas ? Carbon::parse($penugasan->tgl_akhir_tugas)->format('Y-m-d') : $tglMulai;
        $wilayahTugas = $this->resolveWilayahTugas($penugasan);
        $dates = $this->buildDateRange($tglMulai, $tglAkhir);
        [$workdays, $offdays] = $this->partitionWorkdays($dates);

        return [
            'pelaksana_jenis' => $isPegawai ? 'PEGAWAI' : 'MITRA',
            'pelaksana_id' => $pelaksanaId,
            'pelaksana_nama' => $namaPelaksana,
            'pelaksana_nip_label' => $pelaksanaNipLabel,
            'pangkat' => $isPegawai && $pegawai !== null ? $pegawai->pangkat : null,
            'golongan' => $isPegawai && $pegawai !== null ? $pegawai->golongan : null,
            'pangkat_golongan' => $pangkatGolongan,
            'jabatan' => $jabatan,
            'kegiatan_id' => $penugasan->kegiatan_id,
            'kegiatan_nama' => $kegiatan->nama ?? '-',
            'jenis_surat_tugas' => $penugasan->jenis_surat_tugas,
            'no_st' => $noSt,
            'no_spd' => $noSpd,
            'tanggal_st' => $tglStFormatted,
            'dasar_pelaksanaan' => $noSt
                ? "Surat Tugas Nomor {$noSt} tanggal {$tglStFormatted}"
                : ($kegiatan->nama ?? 'Surat Tugas Perjalanan Dinas'),
            'moda_transportasi' => $this->formatModaTransportasi($penugasan->transportasi),
            'wilayah_tugas' => $wilayahTugas,
            'daerah_dikunjungi' => $wilayahTugas,
            'tgl_mulai_tugas' => $tglMulai,
            'tgl_akhir_tugas' => $tglAkhir,
            'tanggal_rentang' => $dates,
            'tanggal_hari_kerja' => $workdays,
            'tanggal_libur_akhir_pekan' => $offdays,
        ];
    }

    /**
     * @param  array<string, mixed>  $identitas
     * @return array<string, mixed>
     */
    protected function buildDiscoveryMetadata(Penugasan $penugasan, array $identitas, bool $workdaysOnly = false): array
    {
        $wilayah = (string) ($identitas['wilayah_tugas'] ?? '');
        $dates = is_array($identitas['tanggal_rentang'] ?? null) ? $identitas['tanggal_rentang'] : [];
        $workdays = is_array($identitas['tanggal_hari_kerja'] ?? null) ? $identitas['tanggal_hari_kerja'] : [];
        $templateDates = ($workdaysOnly && ! empty($workdays)) ? $workdays : $dates;

        $firstDate = $templateDates[0] ?? ($dates[0] ?? now()->format('Y-m-d'));
        $includeVisumSppd = ($penugasan->jenis_surat_tugas !== Constants::NON_SPPD);
        $preset = PresetRutePerjadin::getPresetForKecamatan($wilayah);
        $steps = PresetRutePerjadin::getStepsForKecamatan($wilayah, $firstDate, $includeVisumSppd);

        $templateTabel = [];
        foreach ($templateDates as $date) {
            $daySteps = PresetRutePerjadin::getStepsForKecamatan($wilayah, $date, $includeVisumSppd);
            foreach ($daySteps as $step) {
                $templateTabel[] = [
                    'tanggal' => $date,
                    'waktu' => $step['waktu'] ?? '08.00 - 15.00',
                    'uraian_kegiatan' => $step['uraian'] ?? '',
                    'permasalahan_pemecahan' => '-',
                    'keterangan' => '-',
                ];
            }
        }

        return [
            'accepted_payload_modes' => [
                'direct_table' => 'Kirim hasil_kegiatan atau tabel_kegiatan + ringkasan/kesimpulan/tindak_lanjut (siap cetak tanpa AI).',
                'simple_daily' => 'Kirim uraian_kegiatan + masalah + solusi + keterangan (langsung dikonversi menjadi tabel 5 kolom).',
                'harian_ai' => 'Kirim mode_laporan=harian + items[] + use_ai=true untuk dirapikan AIService.',
                'periodik_ai' => 'Kirim mode_laporan=periodik + periodik{} + use_ai=true.',
            ],
            'photo_upload_options' => [
                'multipart' => 'Upload file via field foto_files[] atau foto[] (image max 10MB).',
                'base64' => 'Array string data URI (data:image/jpeg;base64,...) atau object {data, filename} pada field foto_base64[].',
                'existing_paths' => 'Array path relatif storage public pada field foto_dokumentasi[].',
                'replace_photos' => 'Set true jika ingin mengganti seluruh foto lama; default false (append/preserve).',
            ],
            'preset_rute' => [
                'matched_kecamatan' => $preset?->nama_kecamatan,
                'estimasi_menit' => $preset?->estimasi_menit,
                'jarak_kategori' => $preset?->jarak_kategori,
                'kantor_camat_koordinat' => $preset?->kantor_camat_koordinat,
                'default_steps_sample' => $steps,
                'desa_suggestions' => PresetRutePerjadin::getDesaListForKecamatan($wilayah),
            ],
            'ready_template' => [
                'tanggal_laporan' => $identitas['tgl_akhir_tugas'] ?? $firstDate,
                'dasar_pelaksanaan' => $identitas['dasar_pelaksanaan'],
                'moda_transportasi' => $identitas['moda_transportasi'],
                'daerah_dikunjungi' => $identitas['daerah_dikunjungi'],
                'tabel_kegiatan' => $templateTabel,
                'ringkasan' => "Pelaksanaan {$identitas['kegiatan_nama']} di {$wilayah} oleh {$identitas['pelaksana_nama']} berjalan lancar sesuai jadwal penugasan.",
                'kesimpulan' => 'Seluruh rangkaian kegiatan lapangan terlaksana dengan baik sesuai target dan SOP BPS.',
                'tindak_lanjut' => 'Melaporkan hasil kegiatan kepada penanggung jawab kegiatan dan mengarsipkan dokumen pertanggungjawaban.',
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $identitas
     * @param  array<string, mixed>  $payload
     * @return array{tanggal_laporan: string, isi_kegiatan: array<string, mixed>, hasil_kegiatan: array<string, mixed>}
     */
    protected function normalizePayloadWithoutSideEffects(Penugasan $penugasan, array $identitas, array $payload): array
    {
        $existing = $penugasan->laporanPerjadin;
        $existingIsi = is_array($existing?->isi_kegiatan) ? $existing->isi_kegiatan : [];
        $existingHasil = is_array($existing?->hasil_kegiatan) ? $existing->hasil_kegiatan : [];
        $existingDates = is_array($identitas['tanggal_rentang']) ? $identitas['tanggal_rentang'] : [];
        $defaultDate = $existingDates[0] ?? ($identitas['tgl_mulai_tugas'] ?? now()->format('Y-m-d'));

        $tanggalLaporanRaw = $payload['tanggal_laporan']
            ?? $existing?->tanggal_laporan?->format('Y-m-d')
            ?? $identitas['tgl_akhir_tugas']
            ?? $defaultDate;
        $tanggalLaporan = Carbon::parse((string) $tanggalLaporanRaw)->format('Y-m-d');

        $modeLaporan = (string) ($payload['mode_laporan'] ?? $existingIsi['mode_laporan'] ?? (! empty($payload['periodik']) ? 'periodik' : 'harian'));

        $hasil = [
            'dasar_pelaksanaan' => (string) ($payload['dasar_pelaksanaan'] ?? $payload['hasil_kegiatan']['dasar_pelaksanaan'] ?? $existingHasil['dasar_pelaksanaan'] ?? $identitas['dasar_pelaksanaan']),
            'moda_transportasi' => $this->formatModaTransportasi((string) ($payload['moda_transportasi'] ?? $payload['hasil_kegiatan']['moda_transportasi'] ?? $existingHasil['moda_transportasi'] ?? $identitas['moda_transportasi'])),
            'daerah_dikunjungi' => (string) ($payload['daerah_dikunjungi'] ?? $payload['hasil_kegiatan']['daerah_dikunjungi'] ?? $existingHasil['daerah_dikunjungi'] ?? $identitas['daerah_dikunjungi']),
            'tabel_kegiatan' => is_array($existingHasil['tabel_kegiatan'] ?? null) ? $existingHasil['tabel_kegiatan'] : [],
            'ringkasan' => (string) ($payload['ringkasan'] ?? $payload['hasil_kegiatan']['ringkasan'] ?? $existingHasil['ringkasan'] ?? ''),
            'kesimpulan' => (string) ($payload['kesimpulan'] ?? $payload['hasil_kegiatan']['kesimpulan'] ?? $existingHasil['kesimpulan'] ?? ''),
            'tindak_lanjut' => (string) ($payload['tindak_lanjut'] ?? $payload['hasil_kegiatan']['tindak_lanjut'] ?? $existingHasil['tindak_lanjut'] ?? ''),
        ];

        if (! empty($payload['hasil_kegiatan']['uraian_kegiatan_polished']) || ! empty($payload['uraian_kegiatan_polished'])) {
            $hasil['uraian_kegiatan_polished'] = (string) ($payload['hasil_kegiatan']['uraian_kegiatan_polished'] ?? $payload['uraian_kegiatan_polished']);
        } elseif (! empty($existingHasil['uraian_kegiatan_polished'])) {
            $hasil['uraian_kegiatan_polished'] = (string) $existingHasil['uraian_kegiatan_polished'];
        }

        if (! empty($payload['hasil_kegiatan']['permasalahan_dan_solusi_polished']) || ! empty($payload['permasalahan_dan_solusi_polished'])) {
            $hasil['permasalahan_dan_solusi_polished'] = (string) ($payload['hasil_kegiatan']['permasalahan_dan_solusi_polished'] ?? $payload['permasalahan_dan_solusi_polished']);
        } elseif (! empty($existingHasil['permasalahan_dan_solusi_polished'])) {
            $hasil['permasalahan_dan_solusi_polished'] = (string) $existingHasil['permasalahan_dan_solusi_polished'];
        }

        $isi = $existingIsi;
        $isi['mode_laporan'] = $modeLaporan;

        $directRows = $payload['tabel_kegiatan'] ?? $payload['hasil_kegiatan']['tabel_kegiatan'] ?? null;
        $harianInput = $payload['harian'] ?? $payload['items'] ?? null;
        $periodikInput = $payload['periodik'] ?? null;

        if (is_array($harianInput) && ! empty($harianInput)) {
            $isi['mode_laporan'] = 'harian';
            $isi['items'] = array_values($harianInput);
        }

        if (is_array($periodikInput) && ! empty($periodikInput)) {
            $isi['mode_laporan'] = 'periodik';
            $isi['data'] = $periodikInput;
        }

        if (is_array($directRows) && ! empty($directRows)) {
            $hasil['tabel_kegiatan'] = array_values(array_map(
                fn ($row): array => $this->normalizeTabelRow(is_array($row) ? $row : ['uraian_kegiatan' => (string) $row], $defaultDate),
                $directRows
            ));
            if (empty($isi['items']) && $modeLaporan === 'harian') {
                $isi['items'] = $this->convertTabelToIsiItems($hasil['tabel_kegiatan'], $identitas['wilayah_tugas']);
            }
        } elseif (! empty($payload['uraian_kegiatan']) || ! empty($payload['uraian'])) {
            $singleRow = $this->normalizeTabelRow([
                'tanggal' => $payload['tanggal'] ?? $defaultDate,
                'waktu' => $payload['waktu'] ?? '08.00 - 15.00',
                'uraian_kegiatan' => $payload['uraian_kegiatan'] ?? $payload['uraian'],
                'masalah' => $payload['masalah'] ?? null,
                'solusi' => $payload['solusi'] ?? null,
                'permasalahan_pemecahan' => $payload['permasalahan_pemecahan'] ?? null,
                'keterangan' => $payload['keterangan'] ?? '-',
            ], $defaultDate);
            $hasil['tabel_kegiatan'] = [$singleRow];
            if (empty($isi['items'])) {
                $isi['items'] = $this->convertTabelToIsiItems($hasil['tabel_kegiatan'], $identitas['wilayah_tugas']);
            }
        } elseif (is_array($harianInput) && ! empty($harianInput)) {
            $hasil['tabel_kegiatan'] = $this->convertHarianItemsToTabel($harianInput, $defaultDate);
        } elseif (is_array($periodikInput) && ! empty($periodikInput)) {
            $hasil['tabel_kegiatan'] = $this->convertPeriodikToTabel($periodikInput, $identitas, $defaultDate);
            $hasil['uraian_kegiatan_polished'] = $hasil['uraian_kegiatan_polished']
                ?? (string) ($periodikInput['summary'] ?? $periodikInput['uraian_draft'] ?? '');
            $hasil['permasalahan_dan_solusi_polished'] = $hasil['permasalahan_dan_solusi_polished']
                ?? $this->formatMasalahSolusi($periodikInput['masalah'] ?? $periodikInput['kendala'] ?? null, $periodikInput['solusi'] ?? null);
        }

        if ($hasil['ringkasan'] === '' && ! empty($hasil['tabel_kegiatan'])) {
            $hasil['ringkasan'] = "Pelaksanaan {$identitas['kegiatan_nama']} di {$identitas['daerah_dikunjungi']} oleh {$identitas['pelaksana_nama']} telah dilaksanakan sesuai rencana tugas.";
        }
        if ($hasil['kesimpulan'] === '' && ! empty($hasil['tabel_kegiatan'])) {
            $hasil['kesimpulan'] = 'Kegiatan perjalanan dinas berjalan lancar dan menghasilkan data/output sesuai jadwal penugasan.';
        }
        if ($hasil['tindak_lanjut'] === '' && ! empty($hasil['tabel_kegiatan'])) {
            $hasil['tindak_lanjut'] = 'Menyampaikan hasil pelaksanaan tugas kepada atasan langsung / penanggung jawab kegiatan.';
        }

        return [
            'tanggal_laporan' => $tanggalLaporan,
            'isi_kegiatan' => $isi,
            'hasil_kegiatan' => $hasil,
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{tanggal: string, waktu: string, uraian_kegiatan: string, permasalahan_pemecahan: string, keterangan: string}
     */
    protected function normalizeTabelRow(array $row, string $fallbackDate): array
    {
        $tanggalRaw = (string) ($row['tanggal'] ?? $row['tgl'] ?? $fallbackDate);
        try {
            $tanggal = Carbon::parse($tanggalRaw)->format('Y-m-d');
        } catch (\Throwable) {
            $tanggal = $fallbackDate;
        }

        $uraian = trim((string) ($row['uraian_kegiatan'] ?? $row['uraian'] ?? $row['kegiatan'] ?? ''));
        $permasalahanPemecahan = trim((string) ($row['permasalahan_pemecahan'] ?? ''));

        if ($permasalahanPemecahan === '') {
            $permasalahanPemecahan = $this->formatMasalahSolusi(
                $row['masalah'] ?? $row['kendala'] ?? $row['permasalahan'] ?? null,
                $row['solusi'] ?? $row['pemecahan'] ?? null
            );
        }

        $keterangan = trim((string) ($row['keterangan'] ?? $row['output'] ?? ''));

        return [
            'tanggal' => $tanggal,
            'waktu' => trim((string) ($row['waktu'] ?? $row['jam'] ?? '08.00 - 15.00')),
            'uraian_kegiatan' => $uraian !== '' ? $uraian : '-',
            'permasalahan_pemecahan' => $permasalahanPemecahan !== '' ? $permasalahanPemecahan : '-',
            'keterangan' => $keterangan !== '' ? $keterangan : '-',
        ];
    }

    protected function formatMasalahSolusi(mixed $masalah, mixed $solusi): string
    {
        $m = trim((string) ($masalah ?? ''));
        $s = trim((string) ($solusi ?? ''));

        if ($m === '' && $s === '') {
            return '-';
        }
        if ($m !== '' && $s !== '') {
            return "Permasalahan: {$m}. Solusi: {$s}.";
        }
        if ($m !== '') {
            return $m;
        }

        return "Solusi: {$s}.";
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, string>>
     */
    protected function convertHarianItemsToTabel(array $items, string $fallbackDate): array
    {
        $rows = [];
        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }
            $date = (string) ($item['tanggal'] ?? $fallbackDate);
            $masalahSolusi = $this->formatMasalahSolusi(
                $item['kendala'] ?? $item['masalah'] ?? null,
                $item['solusi'] ?? null
            );
            $output = trim((string) ($item['output'] ?? $item['keterangan'] ?? ''));

            if (! empty($item['steps']) && is_array($item['steps'])) {
                foreach ($item['steps'] as $step) {
                    if (! is_array($step)) {
                        continue;
                    }
                    $stepMasalah = $this->formatMasalahSolusi(
                        $step['kendala'] ?? $step['masalah'] ?? null,
                        $step['solusi'] ?? null
                    );
                    $rows[] = $this->normalizeTabelRow([
                        'tanggal' => $date,
                        'waktu' => $step['waktu'] ?? '08.00 - 15.00',
                        'uraian_kegiatan' => $step['uraian'] ?? $step['uraian_kegiatan'] ?? $item['rencana_kegiatan'] ?? '',
                        'permasalahan_pemecahan' => $stepMasalah !== '-' ? $stepMasalah : $masalahSolusi,
                        'keterangan' => $step['keterangan'] ?? $step['output'] ?? $output,
                    ], $fallbackDate);
                }
            } else {
                $rows[] = $this->normalizeTabelRow([
                    'tanggal' => $date,
                    'waktu' => $item['waktu'] ?? '08.00 - 15.00',
                    'uraian_kegiatan' => $item['rencana_kegiatan'] ?? $item['uraian_kegiatan'] ?? $item['uraian'] ?? '',
                    'permasalahan_pemecahan' => $item['permasalahan_pemecahan'] ?? $masalahSolusi,
                    'keterangan' => $output !== '' ? $output : ($item['keterangan'] ?? '-'),
                ], $fallbackDate);
            }
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $periodik
     * @param  array<string, mixed>  $identitas
     * @return array<int, array<string, string>>
     */
    protected function convertPeriodikToTabel(array $periodik, array $identitas, string $fallbackDate): array
    {
        $summary = trim((string) ($periodik['summary'] ?? $periodik['uraian_draft'] ?? $periodik['uraian_kegiatan'] ?? ''));
        $masalahSolusi = $this->formatMasalahSolusi(
            $periodik['masalah'] ?? $periodik['kendala'] ?? null,
            $periodik['solusi'] ?? null
        );
        $keterangan = trim((string) ($periodik['keterangan'] ?? $periodik['output'] ?? ''));

        return [$this->normalizeTabelRow([
            'tanggal' => $identitas['tgl_mulai_tugas'] ?? $fallbackDate,
            'waktu' => ($identitas['tgl_mulai_tugas'] ?? $fallbackDate).' s.d. '.($identitas['tgl_akhir_tugas'] ?? $fallbackDate),
            'uraian_kegiatan' => $summary !== '' ? $summary : "Pelaksanaan tugas {$identitas['kegiatan_nama']}",
            'permasalahan_pemecahan' => $masalahSolusi,
            'keterangan' => $keterangan !== '' ? $keterangan : '-',
        ], $fallbackDate)];
    }

    /**
     * @param  array<int, array<string, string>>  $tabel
     * @return array<int, array<string, mixed>>
     */
    protected function convertTabelToIsiItems(array $tabel, string $wilayahTugas): array
    {
        $grouped = [];
        foreach ($tabel as $row) {
            $date = $row['tanggal'] ?? now()->format('Y-m-d');
            if (! isset($grouped[$date])) {
                $grouped[$date] = [
                    'tanggal' => $date,
                    'kecamatan' => $wilayahTugas,
                    'rencana_kegiatan' => $row['uraian_kegiatan'] ?? '',
                    'kendala' => $row['permasalahan_pemecahan'] ?? '-',
                    'output' => $row['keterangan'] ?? '-',
                    'steps' => [],
                ];
            }
            $grouped[$date]['steps'][] = [
                'waktu' => $row['waktu'] ?? '08.00 - 15.00',
                'uraian' => $row['uraian_kegiatan'] ?? '',
                'kendala' => $row['permasalahan_pemecahan'] ?? '-',
                'keterangan' => $row['keterangan'] ?? '-',
            ];
        }

        return array_values($grouped);
    }

    /**
     * @param  array<string, mixed>  $identitas
     * @param  array<string, mixed>  $isi
     * @param  array<string, mixed>  $hasil
     * @param  array<string, mixed>  $clarificationContext
     * @return array{0: array<string, mixed>|null, 1: bool, 2: string|null}
     */
    protected function tryAiPolish(array $identitas, array $isi, array $hasil, array $clarificationContext = []): array
    {
        $metaContext = [
            'kegiatan_nama' => $identitas['kegiatan_nama'],
            'nomor_surat_tugas' => $identitas['no_st'] ?? $identitas['dasar_pelaksanaan'],
            'moda_transportasi' => $hasil['moda_transportasi'],
            'daerah_dikunjungi' => $hasil['daerah_dikunjungi'],
            'pelaksana_nama' => $identitas['pelaksana_nama'],
            'periode_str' => ($identitas['tgl_mulai_tugas'] ?? '').' s.d. '.($identitas['tgl_akhir_tugas'] ?? ''),
        ];

        try {
            if (($isi['mode_laporan'] ?? 'harian') === 'periodik') {
                $pData = is_array($isi['data'] ?? null) ? $isi['data'] : [];
                $uraianDraft = trim((string) ($pData['uraian_draft'] ?? $pData['summary'] ?? $hasil['uraian_kegiatan_polished'] ?? $hasil['ringkasan'] ?? ''));
                if ($uraianDraft === '') {
                    return [null, false, 'Isi draf uraian terlebih dahulu sebelum merapikan laporan dengan AI.'];
                }

                $aiResponse = $this->aiService->generatePeriodicStructuredReport(array_merge([
                    'cakupan_wilayah' => $pData['cakupan_wilayah'] ?? $hasil['daerah_dikunjungi'],
                    'uraian_draft' => $uraianDraft,
                    'kendala' => $pData['kendala'] ?? $pData['masalah'] ?? '',
                    'koordinat' => $pData['koordinat'] ?? '-',
                ], $clarificationContext), $metaContext);

                return [$aiResponse, true, null];
            }

            $items = is_array($isi['items'] ?? null) ? $isi['items'] : [];
            $tabelDraft = is_array($hasil['tabel_kegiatan'] ?? null) ? $hasil['tabel_kegiatan'] : [];
            if ($items === [] && $tabelDraft === []) {
                return [null, false, 'Isi catatan kegiatan atau tabel manual terlebih dahulu sebelum merapikan laporan dengan AI.'];
            }

            $aiResponse = $this->aiService->generateStructuredReport(array_merge([
                'items' => $items,
                'tabel_kegiatan_draft' => $tabelDraft,
                'ringkasan_draft' => $hasil['ringkasan'] ?? '',
            ], $clarificationContext), $metaContext);

            return [$aiResponse, true, null];
        } catch (\Throwable $e) {
            return [null, false, $e->getMessage()];
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<int, UploadedFile>  $uploadedFiles
     * @return array<int, string>
     */
    protected function resolveAndPersistPhotos(Penugasan $penugasan, array $payload, array $uploadedFiles): array
    {
        $replace = filter_var($payload['replace_photos'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $existingPhotos = is_array($penugasan->laporanPerjadin?->foto_dokumentasi)
            ? array_values($penugasan->laporanPerjadin->foto_dokumentasi)
            : [];

        $paths = $replace ? [] : $existingPhotos;

        if (array_key_exists('foto_dokumentasi', $payload) && is_array($payload['foto_dokumentasi'])) {
            $explicitPaths = [];
            foreach ($payload['foto_dokumentasi'] as $rawPath) {
                $cleanPath = $this->sanitizeStoragePath((string) $rawPath);
                if ($cleanPath !== null) {
                    $explicitPaths[] = $cleanPath;
                }
            }
            $paths = $replace ? $explicitPaths : array_values(array_unique(array_merge($paths, $explicitPaths)));
        }

        if (! empty($payload['foto_base64']) && is_array($payload['foto_base64'])) {
            foreach ($payload['foto_base64'] as $idx => $item) {
                $rawData = is_array($item) ? (string) ($item['data'] ?? '') : (string) $item;
                $parsed = $this->extractBase64Binary($rawData);
                if ($parsed === null) {
                    throw ValidationException::withMessages([
                        "foto_base64.{$idx}" => ['Data foto base64 tidak valid atau bukan gambar (jpg/png/webp).'],
                    ]);
                }

                $filename = 'laporan-perjadin/st-'.$penugasan->id.'-'.Str::random(12).'.'.$parsed['extension'];
                Storage::disk('public')->put($filename, $parsed['binary']);
                $paths[] = $filename;
            }
        }

        foreach ($uploadedFiles as $file) {
            $storedPath = $file->store('laporan-perjadin', 'public');
            if ($storedPath !== false) {
                $paths[] = $storedPath;
            }
        }

        return array_values(array_unique(array_filter($paths, fn ($p) => is_string($p) && trim($p) !== '')));
    }

    /**
     * @return array{binary: string, extension: string}|null
     */
    protected function extractBase64Binary(string $rawInput): ?array
    {
        $trimmed = trim($rawInput);
        $declaredExt = null;

        if (preg_match('/^data:image\/(jpeg|jpg|png|webp);base64,(.+)$/is', $trimmed, $matches)) {
            $declaredExt = strtolower($matches[1]) === 'jpeg' ? 'jpg' : strtolower($matches[1]);
            $trimmed = $matches[2];
        } elseif (str_starts_with($trimmed, 'data:')) {
            return null;
        }

        $binary = base64_decode($trimmed, true);
        if ($binary === false || $binary === '') {
            return null;
        }

        if ($declaredExt === null) {
            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $mime = (string) $finfo->buffer($binary);
            $declaredExt = match ($mime) {
                'image/jpeg', 'image/jpg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp',
                default => null,
            };
        }

        if ($declaredExt === null) {
            return null;
        }

        return [
            'binary' => $binary,
            'extension' => $declaredExt,
        ];
    }

    protected function sanitizeStoragePath(string $rawPath): ?string
    {
        $trimmed = trim($rawPath);
        if ($trimmed === '' || str_contains($trimmed, '..')) {
            return null;
        }

        $parsedPath = parse_url($trimmed, PHP_URL_PATH);
        $path = is_string($parsedPath) && $parsedPath !== '' ? $parsedPath : $trimmed;
        $path = ltrim($path, '/');

        if (str_starts_with($path, 'storage/')) {
            $path = substr($path, strlen('storage/'));
        }

        return $path !== '' ? $path : null;
    }

    /**
     * @param  array<int, string>  $fotoPaths
     * @param  array<string, mixed>  $isi
     * @param  array<string, mixed>  $hasil
     * @return array<int, array<string, mixed>>
     */
    protected function buildPhotoDetails(
        Penugasan $penugasan,
        string $wilayahTugas,
        array $fotoPaths,
        array $isi,
        array $hasil,
        bool $asPdfDataUri
    ): array {
        $items = is_array($isi['items'] ?? null) ? $isi['items'] : [];
        $tabel = is_array($hasil['tabel_kegiatan'] ?? null) ? $hasil['tabel_kegiatan'] : [];
        $photoMetaMap = is_array($isi['foto_metadata'] ?? null) ? $isi['foto_metadata'] : [];
        $fallbackDate = $penugasan->tgl_mulai_tugas ? Carbon::parse($penugasan->tgl_mulai_tugas)->format('Y-m-d') : now()->format('Y-m-d');

        $spotCoordsByPhoto = [];
        foreach ($items as $itemEntry) {
            if (! is_array($itemEntry) || empty($itemEntry['titik_kegiatan']) || ! is_array($itemEntry['titik_kegiatan'])) {
                continue;
            }
            foreach ($itemEntry['titik_kegiatan'] as $spot) {
                if (! is_array($spot) || empty($spot['foto']) || ! is_array($spot['foto'])) {
                    continue;
                }
                $spotCoord = trim((string) ($spot['koordinat'] ?? ''));
                if ($spotCoord === '') {
                    continue;
                }
                foreach ($spot['foto'] as $spotPhoto) {
                    $cleanSpotPhoto = $this->sanitizeStoragePath((string) $spotPhoto) ?? (string) $spotPhoto;
                    if ($cleanSpotPhoto !== '') {
                        $spotCoordsByPhoto[$cleanSpotPhoto] = $spotCoord;
                    }
                }
            }
        }

        $details = [];
        foreach ($fotoPaths as $idx => $path) {
            $cleanPath = $this->sanitizeStoragePath((string) $path) ?? (string) $path;
            $meta = is_array($photoMetaMap[$cleanPath] ?? null) ? $photoMetaMap[$cleanPath] : [];
            $itemCtx = is_array($items[$idx] ?? ($items[0] ?? null)) ? ($items[$idx] ?? $items[0]) : [];
            $tabelCtx = is_array($tabel[$idx] ?? ($tabel[0] ?? null)) ? ($tabel[$idx] ?? $tabel[0]) : [];

            $kecName = (string) ($itemCtx['kecamatan'] ?? $wilayahTugas);
            $takenAtRaw = ! empty($meta['taken_at']) ? (string) $meta['taken_at'] : null;
            $takenWibDate = null;
            $takenUtcDate = null;
            if ($takenAtRaw !== null) {
                try {
                    $takenCarbon = Carbon::parse($takenAtRaw);
                    $takenWibDate = $takenCarbon->copy()->timezone('Asia/Jakarta')->toDateString();
                    $takenUtcDate = $takenCarbon->copy()->timezone('UTC')->toDateString();
                } catch (\Throwable) {
                    $takenWibDate = null;
                    $takenUtcDate = null;
                }
            }

            // Self-heal tanggal yang tergeser 1 hari akibat konversi UTC saat penyimpanan lama
            $storedMetaDate = ! empty($meta['tanggal']) ? (string) $meta['tanggal'] : null;
            if ($takenWibDate !== null && ($storedMetaDate === null || ($storedMetaDate === $takenUtcDate && $takenWibDate !== $takenUtcDate))) {
                $metaDate = $takenWibDate;
            } else {
                $metaDate = $storedMetaDate ?: $takenWibDate;
            }
            $dateStr = $metaDate ?: (string) ($itemCtx['tanggal'] ?? $tabelCtx['tanggal'] ?? $fallbackDate);
            try {
                $dateFormatted = Carbon::parse($dateStr)->locale('id')->translatedFormat('d F Y');
            } catch (\Throwable) {
                $dateFormatted = $dateStr;
            }

            $metaCoord = trim((string) ($meta['koordinat'] ?? ''));
            if ($metaCoord === '' && isset($meta['latitude'], $meta['longitude'])) {
                $metaCoord = "{$meta['latitude']}, {$meta['longitude']}";
            }
            $itemCoord = trim((string) ($itemCtx['koordinat'] ?? ''));
            $actualCoord = $metaCoord !== '' ? $metaCoord : ($spotCoordsByPhoto[$cleanPath] ?? ($itemCoord !== '' ? $itemCoord : null));
            $hasRealGps = $actualCoord !== null;
            $coordinate = $actualCoord ?: PresetRutePerjadin::getResolvedCoordinateForSpot($kecName, null, (string) ($meta['lokasi_label'] ?? ''));

            $explicitLokasiLabel = trim((string) ($meta['lokasi_label'] ?? ''));
            $spotTitle = $explicitLokasiLabel !== ''
                ? $explicitLokasiLabel
                : ($hasRealGps ? '' : (string) ($itemCtx['desa'] ?? $itemCtx['lokasi'] ?? ''));
            $uraian = (string) (! empty($meta['catatan']) ? $meta['catatan'] : ($tabelCtx['uraian_kegiatan'] ?? $itemCtx['rencana_kegiatan'] ?? ''));

            if ($hasRealGps && $explicitLokasiLabel === '') {
                $cleanNote = trim((string) preg_replace('/\s+/', ' ', strip_tags($uraian)));
                if ($cleanNote !== '') {
                    $shortNote = Str::words($cleanNote, 8, '');
                    $caption = "{$shortNote} ({$dateFormatted})";
                } else {
                    $caption = "Dokumentasi Lapangan ({$dateFormatted})";
                }
                // Jangan menimpa foto berkoordinat GPS asli dengan alamat preset kantor camat yang tidak cocok
                $address = null;
            } else {
                $caption = PresetRutePerjadin::formatCleanPhotoCaption($spotTitle, $uraian, $kecName, $dateFormatted);
                $address = $explicitLokasiLabel !== ''
                    ? $explicitLokasiLabel
                    : PresetRutePerjadin::getResolvedAddressForSpot($kecName, $spotTitle);
            }

            $photoDisk = (string) ($meta['storage_disk'] ?? 'public');
            $fieldPhotoId = isset($meta['field_photo_id']) ? (int) $meta['field_photo_id'] : null;

            $photoUrl = asset('storage/'.$cleanPath);
            if ($fieldPhotoId !== null) {
                $ttlMinutes = max((int) config('pwa.field_photos_preview_ttl_minutes', 120), 5);
                $photoUrl = URL::temporarySignedRoute(
                    'media.field-photo',
                    now()->addMinutes($ttlMinutes),
                    [
                        'fieldPhoto' => $fieldPhotoId,
                        'filename' => basename($cleanPath),
                    ]
                );
            }

            $src = $photoUrl;
            if ($asPdfDataUri) {
                try {
                    $diskInstance = Storage::disk($photoDisk);
                    if ($diskInstance->exists($cleanPath)) {
                        $raw = $diskInstance->get($cleanPath);
                        if (is_string($raw) && $raw !== '') {
                            $finfo = new \finfo(FILEINFO_MIME_TYPE);
                            $mime = (string) ($finfo->buffer($raw) ?: 'image/jpeg');
                            $src = 'data:'.$mime.';base64,'.base64_encode($raw);
                        }
                    }
                } catch (\Throwable) {
                    // Fallback to signed/public URL when disk read fails
                }
            }

            $details[] = [
                'index' => $idx + 1,
                'field_photo_id' => $fieldPhotoId,
                'path' => $cleanPath,
                'url' => $photoUrl,
                'src' => $src,
                'caption' => $caption,
                'address' => $address,
                'coordinate' => $coordinate,
                'date_label' => $dateFormatted,
                'taken_at' => $meta['taken_at'] ?? null,
                'latitude' => isset($meta['latitude']) ? (float) $meta['latitude'] : null,
                'longitude' => isset($meta['longitude']) ? (float) $meta['longitude'] : null,
                'lokasi_label' => $meta['lokasi_label'] ?? null,
                'catatan' => $meta['catatan'] ?? null,
                'coord_source' => $meta['coord_source'] ?? null,
                'time_source' => $meta['time_source'] ?? null,
                'is_manual_override' => (bool) ($meta['is_manual_override'] ?? false),
                'has_embedded_watermark' => $fieldPhotoId !== null,
            ];
        }

        return $details;
    }

    /**
     * Format kode moda transportasi (mis. TRANSPORTASI_KENDARAAN_PRIBADI) menjadi label resmi.
     */
    public function formatModaTransportasi(?string $raw): string
    {
        $trimmed = trim((string) $raw);
        if ($trimmed === '') {
            return 'Kendaraan Pribadi';
        }
        if (isset(Constants::JENIS_TRANSPORTASI_OPTIONS[$trimmed])) {
            return Constants::JENIS_TRANSPORTASI_OPTIONS[$trimmed];
        }
        // Fallback aman bila ada enum UPPER_SNAKE_CASE lain yang belum terpetakan
        if (preg_match('/^[A-Z0-9]+(?:_[A-Z0-9]+)+$/', $trimmed) === 1) {
            $cleaned = (string) preg_replace('/^TRANSPORTASI_/', '', $trimmed);

            return Str::title(str_replace('_', ' ', strtolower($cleaned)));
        }

        return $trimmed;
    }

    protected function resolveWilayahTugas(Penugasan $penugasan): string
    {
        if (! empty($penugasan->tujuanSuratTugas) && $penugasan->tujuanSuratTugas->isNotEmpty()) {
            $places = $penugasan->tujuanSuratTugas
                ->pluck('nama_tempat_tujuan')
                ->filter()
                ->unique()
                ->values()
                ->toArray();
            if (! empty($places)) {
                return implode(', ', $places);
            }
        }

        return trim((string) ($penugasan->nama_tempat_tujuan ?? $penugasan->tujuan_penugasan ?? '-')) ?: '-';
    }

    /**
     * @return array<int, string>
     */
    protected function buildDateRange(?string $start, ?string $end): array
    {
        if (! $start) {
            return [];
        }

        try {
            $cursor = Carbon::parse($start)->startOfDay();
            $limit = Carbon::parse($end ?: $start)->startOfDay();
        } catch (\Throwable) {
            return [];
        }

        if ($limit->lt($cursor)) {
            return [$cursor->format('Y-m-d')];
        }

        $dates = [];
        $guard = 0;
        while ($cursor->lte($limit) && $guard < 60) {
            $dates[] = $cursor->format('Y-m-d');
            $cursor->addDay();
            $guard++;
        }

        return $dates;
    }

    /**
     * Pisahkan rentang tanggal menjadi hari kerja vs akhir pekan/tanggal merah.
     *
     * @param  array<int, string>  $dates
     * @return array{0: array<int, string>, 1: array<int, string>}
     */
    protected function partitionWorkdays(array $dates): array
    {
        $workdays = [];
        $offdays = [];

        foreach ($dates as $date) {
            $carbon = Carbon::parse($date);
            $isHoliday = $carbon->isWeekend();

            if (! $isHoliday) {
                try {
                    $isHoliday = (bool) TanggalMerah::isLibur($carbon);
                } catch (\Throwable) {
                    $isHoliday = false;
                }
            }

            if ($isHoliday) {
                $offdays[] = $date;
            } else {
                $workdays[] = $date;
            }
        }

        return [$workdays, $offdays];
    }

    protected function resolveStatus(?LaporanPerjadin $laporan): string
    {
        if ($laporan === null) {
            return 'belum_dibuat';
        }

        $hasil = is_array($laporan->hasil_kegiatan) ? $laporan->hasil_kegiatan : [];
        if (! empty($hasil['tabel_kegiatan']) || ! empty($hasil['uraian_kegiatan_polished'])) {
            return 'selesai';
        }

        return 'draft';
    }
}
