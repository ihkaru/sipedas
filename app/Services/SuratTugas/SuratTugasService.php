<?php

namespace App\Services\SuratTugas;

use App\Models\AlokasiTranslok;
use App\Models\JadwalTranslok;
use App\Models\Kegiatan;
use App\Models\Pegawai;
use App\Models\Pengaturan;
use App\Models\Penugasan;
use App\Models\Plh;
use App\Models\RiwayatPengajuan;
use App\Models\Setting;
use App\Models\TujuanSuratTugas;
use App\Supports\Constants;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SuratTugasService
{
    protected SuratTugasValidationService $validator;

    public function __construct(SuratTugasValidationService $validator)
    {
        $this->validator = $validator;
    }

    /**
     * Dapatkan instance validator.
     */
    public function validator(): SuratTugasValidationService
    {
        return $this->validator;
    }

    /**
     * Validasi input penugasan.
     *
     * @throws ValidationException
     */
    public function validate(array $data): array
    {
        return $this->validator->validate($data);
    }

    /**
     * Pre-flight dry-run check kelayakan penugasan (Agent-Native).
     */
    public function check(array $data): array
    {
        return $this->validator->checkEligibility($data);
    }

    /**
     * Buat penugasan baru (Tunggal atau Tim) secara atomik.
     * Mengembalikan array dari instance Penugasan yang berhasil dibuat.
     *
     * @throws ValidationException
     */
    public function create(array $rawData, ?string $pengajuNip = null): array
    {
        $data = $this->validator->validate($rawData);

        $globalApprovalMode = Setting::get('st_approval_mode', 'delegasi_ppspm');
        $nonSppdMode = Setting::get('st_non_sppd_mode', 'auto_approve_notify');
        $isNonSppd = ($data['jenis_surat_tugas'] === Constants::NON_SPPD);
        $isAutoApprove = ($globalApprovalMode === 'auto_approve')
            || ($isNonSppd && in_array($nonSppdMode, ['auto_approve_notify', 'auto_approve_silent']));

        $createdPenugasans = DB::transaction(function () use ($data, $pengajuNip, $isAutoApprove) {
            $kegiatanObj = ! empty($data['kegiatan_id']) ? Kegiatan::find($data['kegiatan_id']) : null;

            // Kunci baris pegawai dan validasi ulang anti dobel perjadin/translok secara atomik
            if (! empty($data['nips'])) {
                $sortedNips = array_values(array_unique(array_map('strval', $data['nips'])));
                sort($sortedNips);
                Pegawai::whereIn('nip', $sortedNips)->lockForUpdate()->get(['nip']);

                if (TranslokQuotaService::isPerjadinOrTranslok((string) $data['jenis_surat_tugas'], $kegiatanObj)) {
                    $requestedDates = Penugasan::generateDateRange(
                        Carbon::parse($data['tgl_mulai_tugas'])->startOfDay(),
                        Carbon::parse($data['tgl_akhir_tugas'])->startOfDay()
                    );
                    $conflict = app(TranslokQuotaService::class)->findPegawaiDateConflicts($sortedNips, $requestedDates);
                    if (! empty($conflict['overlapping_dates'])) {
                        throw ValidationException::withMessages(['jadwal_bentrok' => $conflict['messages']]);
                    }
                }
            }

            // Tentukan NIP Pengaju
            $user = auth()->user();
            $effectivePengajuNip = $pengajuNip
                ?? ($user && $user->pegawai ? $user->pegawai->nip : null)
                ?? $data['nip_pengaju']
                ?? (! empty($data['nips']) ? $data['nips'][0] : null)
                ?? (Pengaturan::key('ID_PLH_DEFAULT') ? Pengaturan::key('ID_PLH_DEFAULT')->nilai : null)
                ?? '198008112005021004';

            $tglMulai = Carbon::parse($data['tgl_mulai_tugas'])->toDateTimeString();
            $tglAkhir = Carbon::parse($data['tgl_akhir_tugas'])->toDateTimeString();

            // Selesaikan Approver / Plh
            $pegawaiPlh = Plh::getApprover($data['nips'] ?? null, $tglMulai, true);
            $plhNip = $pegawaiPlh ? $pegawaiPlh->nip : (Pengaturan::key('ID_PLH_DEFAULT') ? Pengaturan::key('ID_PLH_DEFAULT')->nilai : null);

            $grupId = Penugasan::getGrupId();
            $createdPenugasans = [];

            // 1. Buat Penugasan untuk semua Pegawai
            foreach ($data['nips'] as $nip) {
                $tglPengajuan = $data['tgl_pengajuan_tugas'] ?? Penugasan::getNearestPemberiTugasDate(
                    now() >= Carbon::parse($data['tgl_mulai_tugas']) ? Carbon::parse($data['tgl_mulai_tugas'])->toDateString() : now(),
                    Carbon::parse($data['tgl_mulai_tugas'])->toDateString(),
                    $data['nips']
                );

                $pengajuan = Penugasan::create([
                    'nip' => $nip,
                    'kegiatan_id' => $data['kegiatan_id'],
                    'nip_pengaju' => $effectivePengajuNip,
                    'level_tujuan_penugasan' => $data['level_tujuan_penugasan'],
                    'nama_tempat_tujuan' => $data['nama_tempat_tujuan'] ?? null,
                    'tgl_mulai_tugas' => $tglMulai,
                    'tgl_akhir_tugas' => $tglAkhir,
                    'tbh_hari_jalan_awal' => $data['tbh_hari_jalan_awal'] ?? null,
                    'tbh_hari_jalan_akhir' => $data['tbh_hari_jalan_akhir'] ?? null,
                    'tgl_pengajuan_tugas' => $tglPengajuan,
                    'jenis_peserta' => $data['jenis_peserta'],
                    'grup_id' => $grupId,
                    'jenis_surat_tugas' => $data['jenis_surat_tugas'],
                    'plh_id' => $plhNip,
                    'transportasi' => $data['transportasi'] ?? null,
                ]);

                RiwayatPengajuan::kirim([$pengajuan->id]);
                TujuanSuratTugas::ajukan($data, $pengajuan->id);

                // Sinkronkan ke JadwalTranslok jika kegiatan ber-translok dan pegawai ada di Matriks
                if ($kegiatanObj && $kegiatanObj->has_translok === true && TranslokQuotaService::isPerjadinOrTranslok((string) $data['jenis_surat_tugas'], $kegiatanObj)) {
                    $alokasi = AlokasiTranslok::query()
                        ->where('kegiatan_id', $kegiatanObj->id)
                        ->where('jenis_petugas', AlokasiTranslok::JENIS_PEGAWAI)
                        ->where('nip', $nip)
                        ->first();
                    if ($alokasi) {
                        TranslokScheduleService::syncFromPenugasan($alokasi, $pengajuan, $data);
                    }
                }

                // Jika mode auto-approve aktif, langsung otomatis disetujui (auto-approved)
                if ($isAutoApprove) {
                    $pengajuan->setujui(checkRole: false);
                }

                $createdPenugasans[] = $pengajuan->fresh(['riwayatPengajuan', 'tujuanSuratTugas', 'suratTugas', 'suratPerjadin', 'pegawai', 'kegiatan']);
            }

            // 2. Buat Penugasan untuk semua Mitra
            foreach ($data['mitras'] as $idSobat) {
                $tglPengajuan = $data['tgl_pengajuan_tugas'] ?? Penugasan::getNearestPemberiTugasDate(
                    now() >= Carbon::parse($data['tgl_mulai_tugas']) ? Carbon::parse($data['tgl_mulai_tugas'])->toDateString() : now(),
                    Carbon::parse($data['tgl_mulai_tugas'])->toDateString(),
                    $data['nips']
                );

                $pengajuan = Penugasan::create([
                    'id_sobat' => $idSobat,
                    'kegiatan_id' => $data['kegiatan_id'],
                    'nip_pengaju' => $effectivePengajuNip,
                    'level_tujuan_penugasan' => $data['level_tujuan_penugasan'],
                    'nama_tempat_tujuan' => $data['nama_tempat_tujuan'] ?? null,
                    'tgl_mulai_tugas' => $tglMulai,
                    'tgl_akhir_tugas' => $tglAkhir,
                    'tbh_hari_jalan_awal' => $data['tbh_hari_jalan_awal'] ?? null,
                    'tbh_hari_jalan_akhir' => $data['tbh_hari_jalan_akhir'] ?? null,
                    'tgl_pengajuan_tugas' => $tglPengajuan,
                    'jenis_peserta' => $data['jenis_peserta'],
                    'grup_id' => $grupId,
                    'jenis_surat_tugas' => $data['jenis_surat_tugas'],
                    'plh_id' => $plhNip,
                    'transportasi' => $data['transportasi'] ?? null,
                ]);

                RiwayatPengajuan::kirim([$pengajuan->id]);
                TujuanSuratTugas::ajukan($data, $pengajuan->id);

                // Sinkronkan penugasan_mitra_id ke Matriks Translok jika kegiatan ber-translok dan belum tertaut
                if ($kegiatanObj && $kegiatanObj->has_translok === true) {
                    $alokasiMitra = AlokasiTranslok::query()
                        ->where('kegiatan_id', $kegiatanObj->id)
                        ->where('jenis_petugas', AlokasiTranslok::JENIS_MITRA)
                        ->where('id_sobat', $idSobat)
                        ->whereNull('penugasan_mitra_id')
                        ->first();
                    if ($alokasiMitra) {
                        $alokasiMitra->update(['penugasan_mitra_id' => $pengajuan->id]);
                    }
                }

                // Jika mode auto-approve aktif, langsung otomatis disetujui (auto-approved)
                if ($isAutoApprove) {
                    $pengajuan->setujui(checkRole: false);
                }

                $createdPenugasans[] = $pengajuan->fresh(['riwayatPengajuan', 'tujuanSuratTugas', 'suratTugas', 'suratPerjadin', 'mitra', 'kegiatan']);
            }

            return $createdPenugasans;
        });

        // Kirim notifikasi WhatsApp pengajuan baru jika ada penugasan yang masih menunggu persetujuan (DIKIRIM)
        if (! empty($createdPenugasans)) {
            $hasPendingApproval = collect($createdPenugasans)->contains(
                fn ($p) => $p->riwayatPengajuan?->status === Constants::STATUS_PENGAJUAN_DIKIRIM
            );
            if ($hasPendingApproval) {
                SuratTugasNotificationService::notifyPengajuanBaru($createdPenugasans);
            } elseif ($isNonSppd && $nonSppdMode === 'auto_approve_notify') {
                SuratTugasNotificationService::notifyNonSppdAutoApproved($createdPenugasans);
            }
        }

        return $createdPenugasans;
    }

    /**
     * Perbarui data penugasan yang masih dalam draf, dikirim, atau perlu revisi.
     */
    public function update(Penugasan $penugasan, array $updateData): Penugasan
    {
        $status = $penugasan->riwayatPengajuan?->status;
        $editableStatuses = [
            Constants::STATUS_PENGAJUAN_DIKIRIM,
            Constants::STATUS_PENGAJUAN_PERLU_REVISI,
        ];

        if (! in_array($status, $editableStatuses)) {
            throw new \RuntimeException("Penugasan #{$penugasan->id} dengan status '{$status}' tidak dapat diubah lagi secara langsung.");
        }

        return DB::transaction(function () use ($penugasan, $updateData) {
            $fillable = [
                'kegiatan_id',
                'level_tujuan_penugasan',
                'nama_tempat_tujuan',
                'tgl_mulai_tugas',
                'tgl_akhir_tugas',
                'tbh_hari_jalan_awal',
                'tbh_hari_jalan_akhir',
                'tgl_pengajuan_tugas',
                'transportasi',
                'jenis_surat_tugas',
            ];

            $updates = array_intersect_key($updateData, array_flip($fillable));

            if (array_key_exists('jenis_surat_tugas', $updates)) {
                $normalizedJenis = SuratTugasValidationService::normalizeJenisSuratTugas(
                    $updates['jenis_surat_tugas'] !== null ? (string) $updates['jenis_surat_tugas'] : null
                );
                if ($normalizedJenis === null) {
                    unset($updates['jenis_surat_tugas']);
                } else {
                    $updates['jenis_surat_tugas'] = $normalizedJenis;
                }
            }

            if (isset($updates['tgl_mulai_tugas'])) {
                $updates['tgl_mulai_tugas'] = Carbon::parse($updates['tgl_mulai_tugas'])->toDateTimeString();
            }
            if (isset($updates['tgl_akhir_tugas'])) {
                $updates['tgl_akhir_tugas'] = Carbon::parse($updates['tgl_akhir_tugas'])->toDateTimeString();
            }
            if (isset($updates['tgl_pengajuan_tugas'])) {
                $updates['tgl_pengajuan_tugas'] = Carbon::parse($updates['tgl_pengajuan_tugas'])->toDateTimeString();
            }

            $kegiatanChanged = array_key_exists('kegiatan_id', $updates) && $updates['kegiatan_id'] !== $penugasan->kegiatan_id;
            $effectiveKegiatanId = $updates['kegiatan_id'] ?? $penugasan->kegiatan_id;
            $effectiveKegiatan = $effectiveKegiatanId ? Kegiatan::find($effectiveKegiatanId) : null;

            if ($effectiveKegiatan && ! empty($effectiveKegiatan->jenis_surat_tugas_default)) {
                if ($kegiatanChanged && ! array_key_exists('jenis_surat_tugas', $updates)) {
                    $updates['jenis_surat_tugas'] = $effectiveKegiatan->jenis_surat_tugas_default;
                } else {
                    $effectiveJenisCheck = (string) ($updates['jenis_surat_tugas'] ?? $penugasan->jenis_surat_tugas);
                    if ($effectiveJenisCheck !== $effectiveKegiatan->jenis_surat_tugas_default) {
                        $expectedLabel = SuratTugasValidationService::formatJenisSuratLabel((string) $effectiveKegiatan->jenis_surat_tugas_default);
                        throw ValidationException::withMessages([
                            'jenis_surat_tugas' => [
                                "Kegiatan '{$effectiveKegiatan->nama}' ditetapkan menggunakan jenis surat tugas {$expectedLabel}.",
                            ],
                        ]);
                    }
                }
            }

            if (($updates['jenis_surat_tugas'] ?? null) === Constants::NON_SPPD && ! array_key_exists('transportasi', $updates)) {
                $updates['transportasi'] = null;
            }

            $touchesScheduleOrType = isset($updates['kegiatan_id'])
                || isset($updates['jenis_surat_tugas'])
                || isset($updates['tgl_mulai_tugas'])
                || isset($updates['tgl_akhir_tugas']);

            if ($touchesScheduleOrType && ! empty($penugasan->nip)) {
                $effectiveJenis = (string) ($updates['jenis_surat_tugas'] ?? $penugasan->jenis_surat_tugas);
                $effectiveMulai = $updates['tgl_mulai_tugas'] ?? $penugasan->tgl_mulai_tugas;
                $effectiveAkhir = $updates['tgl_akhir_tugas'] ?? $penugasan->tgl_akhir_tugas;

                if ($effectiveMulai && $effectiveAkhir && TranslokQuotaService::isPerjadinOrTranslok($effectiveJenis, $effectiveKegiatan)) {
                    Pegawai::where('nip', $penugasan->nip)->lockForUpdate()->first(['nip']);
                    $requestedDates = Penugasan::generateDateRange(
                        Carbon::parse($effectiveMulai)->startOfDay(),
                        Carbon::parse($effectiveAkhir)->startOfDay()
                    );
                    $conflict = app(TranslokQuotaService::class)->findPegawaiDateConflicts(
                        [(string) $penugasan->nip],
                        $requestedDates,
                        (int) $penugasan->id
                    );
                    if (! empty($conflict['overlapping_dates'])) {
                        throw ValidationException::withMessages(['jadwal_bentrok' => $conflict['messages']]);
                    }
                }
            }

            $oldStart = $penugasan->tgl_mulai_tugas ? Carbon::parse($penugasan->tgl_mulai_tugas)->toDateString() : null;
            $oldEnd = $penugasan->tgl_akhir_tugas ? Carbon::parse($penugasan->tgl_akhir_tugas)->toDateString() : null;

            $penugasan->update($updates);

            $newStart = $penugasan->tgl_mulai_tugas ? Carbon::parse($penugasan->tgl_mulai_tugas)->toDateString() : null;
            $newEnd = $penugasan->tgl_akhir_tugas ? Carbon::parse($penugasan->tgl_akhir_tugas)->toDateString() : null;

            if (! empty($penugasan->nip) && $oldStart !== null && $oldStart === $oldEnd && $newStart !== null && $newStart === $newEnd) {
                $linkedJadwals = JadwalTranslok::where('penugasan_id', $penugasan->id)->get();
                if ($linkedJadwals->count() === 1) {
                    $jadwalPayload = ['tanggal' => $newStart];
                    if (isset($updates['transportasi'])) {
                        $jadwalPayload['transportasi'] = $updates['transportasi'];
                    }
                    $linkedJadwals->first()?->update($jadwalPayload);
                }
            }

            // Perbarui tujuan jika ada field lokasi yang diubah
            if (isset($updateData['level_tujuan_penugasan']) || isset($updateData['nama_tempat_tujuan']) || isset($updateData['kabkot_ids']) || isset($updateData['kecamatan_ids']) || isset($updateData['desa_kel_ids'])) {
                TujuanSuratTugas::where('penugasan_id', $penugasan->id)->delete();
                $mergedLocationData = array_merge([
                    'level_tujuan_penugasan' => $penugasan->level_tujuan_penugasan,
                    'nama_tempat_tujuan' => $penugasan->nama_tempat_tujuan,
                ], $updateData);
                $normalized = $this->validator->normalize($mergedLocationData);
                TujuanSuratTugas::ajukan($normalized, $penugasan->id);
            }

            return $penugasan->fresh(['riwayatPengajuan', 'tujuanSuratTugas', 'suratTugas', 'suratPerjadin', 'pegawai', 'mitra', 'kegiatan']);
        });
    }

    /**
     * Batalkan penugasan dengan pembersihan nomor surat jika tidak terbagi dengan anggota lain.
     */
    public function batalkan(Penugasan $penugasan, bool $checkRole = false): bool
    {
        return DB::transaction(function () use ($penugasan, $checkRole) {
            return (bool) $penugasan->batalkan($checkRole);
        });
    }

    /**
     * Eksekusi transisi status penugasan secara deterministik.
     */
    public function transition(Penugasan $penugasan, string $action, array $params = [], bool $checkRole = false): Penugasan
    {
        $action = strtolower(trim($action));

        DB::transaction(function () use ($penugasan, $action, $params, $checkRole) {
            switch ($action) {
                case 'setujui':
                case 'approve':
                    $modeLangsung = $params['mode_langsung'] ?? false;
                    $dataNomor = $params['nomor_manual'] ?? null;
                    $success = $penugasan->setujui($checkRole, $modeLangsung, $dataNomor);
                    if (! $success) {
                        throw new \RuntimeException("Gagal menyetujui penugasan #{$penugasan->id}. Periksa hak akses dan status saat ini.");
                    }
                    break;

                case 'tolak':
                case 'reject':
                    $success = $penugasan->tolak($checkRole);
                    if (! $success) {
                        throw new \RuntimeException("Gagal menolak penugasan #{$penugasan->id}. Periksa hak akses dan status saat ini.");
                    }
                    break;

                case 'revisi':
                case 'perlu_perbaikan':
                    $catatan = $params['catatan'] ?? $params['catatan_butuh_perbaikan'] ?? 'Perlu perbaikan data';
                    $success = Penugasan::perluPerbaikan(['id' => $penugasan->id, 'catatan_butuh_perbaikan' => $catatan], $checkRole);
                    if (! $success) {
                        throw new \RuntimeException("Gagal mengirim arahan perbaikan untuk penugasan #{$penugasan->id}.");
                    }
                    break;

                case 'ajukan_revisi':
                case 'submit_revisi':
                    $success = Penugasan::ajukanRevisi(array_merge($params, ['id' => $penugasan->id]));
                    if (! $success) {
                        throw new \RuntimeException("Gagal mengajukan revisi penugasan #{$penugasan->id}.");
                    }
                    break;

                case 'cetak':
                case 'print':
                    $success = $penugasan->cetak($checkRole);
                    if (! $success) {
                        throw new \RuntimeException("Gagal mengubah status penugasan #{$penugasan->id} menjadi Dicetak.");
                    }
                    break;

                case 'kumpulkan':
                    $success = $penugasan->kumpulkan($checkRole);
                    if (! $success) {
                        throw new \RuntimeException("Gagal mengubah status penugasan #{$penugasan->id} menjadi Dikumpulkan.");
                    }
                    break;

                case 'batalkan_pengumpulan':
                    $success = $penugasan->batalkanPengumpulan($checkRole);
                    if (! $success) {
                        throw new \RuntimeException("Gagal membatalkan pengumpulan penugasan #{$penugasan->id}.");
                    }
                    break;

                case 'cairkan':
                    $success = $penugasan->cairkan($checkRole);
                    if (! $success) {
                        throw new \RuntimeException("Gagal mengubah status penugasan #{$penugasan->id} menjadi Dicairkan.");
                    }
                    break;

                default:
                    throw new \InvalidArgumentException("Aksi transisi '{$action}' tidak dikenal. Aksi valid: setujui, tolak, revisi, ajukan_revisi, cetak, kumpulkan, batalkan_pengumpulan, cairkan.");
            }
        });

        return $penugasan->fresh(['riwayatPengajuan', 'tujuanSuratTugas', 'suratTugas', 'suratPerjadin']);
    }

    /**
     * Setujui seluruh penugasan berstatus DIKIRIM dalam satu grup_id secara atomik.
     * Memeriksa bentrok tanggal Pegawai dengan lockForUpdate() sebelum menerbitkan nomor surat.
     *
     * @return array{approved: int, skipped: int, nomor_st: ?string, nomor_spd: ?string}
     */
    public function approveGroup(string $grupId, bool $checkRole = true, ?string $approverLabel = null): array
    {
        if (trim($grupId) === '') {
            return ['approved' => 0, 'skipped' => 0, 'nomor_st' => null, 'nomor_spd' => null];
        }

        return DB::transaction(function () use ($grupId, $checkRole, $approverLabel): array {
            $members = Penugasan::where('grup_id', $grupId)
                ->with(['riwayatPengajuan', 'kegiatan'])
                ->orderBy('id')
                ->get();

            $nips = $members->pluck('nip')
                ->filter()
                ->map(static fn ($v): string => (string) $v)
                ->unique()
                ->sort()
                ->values()
                ->all();

            if (! empty($nips)) {
                Pegawai::whereIn('nip', $nips)->lockForUpdate()->get(['nip']);
            }

            $approved = 0;
            $skipped = 0;
            /** @var Penugasan|null $firstApproved */
            $firstApproved = null;
            $translokQuota = app(TranslokQuotaService::class);

            foreach ($members as $p) {
                if ($p->riwayatPengajuan?->status !== Constants::STATUS_PENGAJUAN_DIKIRIM) {
                    $skipped++;
                    continue;
                }

                if ($checkRole && ! $p->canSetujui(true)) {
                    $skipped++;
                    continue;
                }

                if (! empty($p->nip) && $p->tgl_mulai_tugas && $p->tgl_akhir_tugas
                    && TranslokQuotaService::isPerjadinOrTranslok((string) $p->jenis_surat_tugas, $p->kegiatan)) {
                    $dates = Penugasan::generateDateRange(
                        Carbon::parse($p->tgl_mulai_tugas)->startOfDay(),
                        Carbon::parse($p->tgl_akhir_tugas)->startOfDay()
                    );
                    $conflict = $translokQuota->findPegawaiDateConflicts([(string) $p->nip], $dates, (int) $p->id);
                    if (! empty($conflict['overlapping_dates'])) {
                        throw new \RuntimeException(implode(' ', $conflict['messages']));
                    }
                }

                if (! $p->surat_tugas_id) {
                    $p->assignNomorSuratTugas();
                }
                if ($p->jenis_surat_tugas !== Constants::NON_SPPD && ! $p->surat_perjadin_id) {
                    $p->assignNomorSuratPerjadin();
                }

                $p->riwayatPengajuan->updateStatus(Constants::STATUS_PENGAJUAN_DISETUJUI, 'tgl_diterima', now());
                SuratTugasNotificationService::notifyDisetujui($p, $approverLabel);

                $approved++;
                if ($firstApproved === null) {
                    $firstApproved = $p;
                }
            }

            if ($firstApproved !== null) {
                $firstApproved->load(['suratTugas', 'suratPerjadin']);
            }

            return [
                'approved' => $approved,
                'skipped' => $skipped,
                'nomor_st' => $firstApproved?->suratTugas?->nomor_surat_tugas,
                'nomor_spd' => $firstApproved?->suratPerjadin?->nomor_surat_perjadin,
            ];
        });
    }

    /**
     * Tolak seluruh penugasan berstatus DIKIRIM dalam satu grup_id secara atomik.
     *
     * @return array{rejected: int, skipped: int}
     */
    public function rejectGroup(string $grupId, bool $checkRole = true): array
    {
        if (trim($grupId) === '') {
            return ['rejected' => 0, 'skipped' => 0];
        }

        return DB::transaction(function () use ($grupId, $checkRole): array {
            $members = Penugasan::where('grup_id', $grupId)
                ->with('riwayatPengajuan')
                ->orderBy('id')
                ->get();

            $rejected = 0;
            $skipped = 0;

            foreach ($members as $p) {
                if ($p->riwayatPengajuan?->status === Constants::STATUS_PENGAJUAN_DIKIRIM && $p->tolak($checkRole)) {
                    $rejected++;
                } else {
                    $skipped++;
                }
            }

            return [
                'rejected' => $rejected,
                'skipped' => $skipped,
            ];
        });
    }
}
