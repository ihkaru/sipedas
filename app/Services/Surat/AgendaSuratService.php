<?php

namespace App\Services\Surat;

use App\Models\NomorSurat;
use App\Supports\Constants;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Mesin Agenda Surat Terpusat Dokter V (audit-safe, concurrency-safe).
 *
 * Mendukung 4 mode:
 * - auto           : nomor urut berikutnya, atau sisipan (.1/.2) bila tanggal lebih awal dari nomor terakhir
 * - reserve        : booking / tagging nomor pada tanggal tertentu (status RESERVED)
 * - claim_reserved : memakai slot RESERVED yang sudah di-tag sebelumnya
 * - manual         : input nomor manual / nomor lama dari GSheet dengan validasi anti-duplikat
 *
 * Guardrail kepatuhan PerBPS No. 1 Tahun 2023, SAKTI 5 hari kerja, & TTE BSrE:
 * tanggal mundur pada dokumen ber-TTE ditandai/diblokir karena timestamp kriptografis tidak dapat dimundurkan.
 */
class AgendaSuratService
{
    /**
     * Evaluasi risiko kepatuhan tanggal surat & apakah akan menghasilkan nomor sisipan.
     *
     * @return array{
     *     level: 'ok'|'warning_sisipan'|'warning_backdate_basah'|'blocked_backdate_tte',
     *     is_backdate: bool,
     *     requires_sisipan: bool,
     *     requires_reason: bool,
     *     message: string
     * }
     */
    public function evaluateDateCompliance(
        string $jenis,
        Carbon $tanggalNomor,
        bool $usesTte = false,
        ?Carbon $today = null,
    ): array {
        $refToday = ($today ?? now())->copy()->startOfDay();
        $target = $tanggalNomor->copy()->startOfDay();
        $isBackdate = $target->lt($refToday);

        $latestDateRaw = NomorSurat::query()
            ->where('tahun', $target->year)
            ->where('jenis', $jenis)
            ->where('status', '!=', Constants::STATUS_NOMOR_SURAT_BATAL)
            ->max('tanggal_nomor');
        $requiresSisipan = $latestDateRaw !== null && Carbon::parse($latestDateRaw)->startOfDay()->gt($target);

        if ($isBackdate && $usesTte) {
            return [
                'level' => 'blocked_backdate_tte',
                'is_backdate' => true,
                'requires_sisipan' => $requiresSisipan,
                'requires_reason' => true,
                'message' => 'Dokumen bertanda tangan TTE BSrE tidak boleh diberi tanggal mundur (backdate) karena QR/timestamp kriptografis terkunci pada tanggal tanda tangan riil. Gunakan tanggal hari ini atau simpan catatan kronologis terpisah.',
            ];
        }

        if ($isBackdate && in_array($jenis, [Constants::JENIS_NOMOR_SURAT_PERJANJIAN_KERJA, Constants::JENIS_NOMOR_SK_KPA, Constants::JENIS_NOMOR_SURAT_BAST], true)) {
            $extra = $jenis === Constants::JENIS_NOMOR_SURAT_PERJANJIAN_KERJA
                ? ' Catatan: pendaftaran kontrak SAKTI tetap maksimal 5 hari kerja sejak tanggal TTD.'
                : '';

            return [
                'level' => 'warning_backdate_basah',
                'is_backdate' => true,
                'requires_sisipan' => $requiresSisipan,
                'requires_reason' => true,
                'message' => 'Mode penyesuaian tanggal lama (non-TTE): nomor tetap dapat diterbitkan sebagai arsip/TTD basah yang rapi. Pilih alasan singkat di bawah untuk jejak administrasi.'.$extra,
            ];
        }

        if ($requiresSisipan) {
            return [
                'level' => 'warning_sisipan',
                'is_backdate' => $isBackdate,
                'requires_sisipan' => true,
                'requires_reason' => true,
                'message' => 'Tanggal ini lebih awal dari nomor terakhir, sehingga sistem otomatis membuat nomor sisipan (.1/.2) tepat di dekat nomor pada tanggal tersebut. Pilih alasan singkat untuk jejak administrasi.',
            ];
        }

        return [
            'level' => 'ok',
            'is_backdate' => false,
            'requires_sisipan' => false,
            'requires_reason' => false,
            'message' => 'Tepat waktu & urut kronologis. Langsung simpan tanpa perlu alasan tambahan.',
        ];
    }

    /**
     * Prediksi preview nomor beserta informasi jangkar sisipan bila tanggal lebih awal.
     *
     * @param  array<string, mixed>  $input
     * @return array{preview: string, is_sisipan: bool, anchor_nomor: string|null, anchor_tanggal: string|null}
     */
    public function previewDetail(array $input): array
    {
        $jenis = (string) ($input['jenis'] ?? Constants::JENIS_NOMOR_SURAT_KELUAR);
        $tanggal = Carbon::parse($input['tanggal_nomor'] ?? now()->toDateString());
        $mode = (string) ($input['mode'] ?? 'auto');

        if ($mode === 'claim_reserved' || $mode === 'manual') {
            return [
                'preview' => $this->previewNomor($input),
                'is_sisipan' => false,
                'anchor_nomor' => null,
                'anchor_tanggal' => null,
            ];
        }

        [$nomor, $subNomor] = $this->computeNextSlot($jenis, $tanggal, false);
        $anchorNomor = null;
        $anchorTanggal = null;

        if ($subNomor !== null) {
            $anchor = NomorSurat::query()
                ->where('tahun', $tanggal->year)
                ->where('jenis', $jenis)
                ->where('nomor', $nomor)
                ->whereNull('sub_nomor')
                ->first();
            if ($anchor) {
                $anchorNomor = $anchor->display_nomor;
                $anchorTanggal = $anchor->tanggal_nomor ? Carbon::parse($anchor->tanggal_nomor)->format('d M Y') : null;
            }
        }

        return [
            'preview' => $this->previewNomor($input),
            'is_sisipan' => $subNomor !== null,
            'anchor_nomor' => $anchorNomor,
            'anchor_tanggal' => $anchorTanggal,
        ];
    }

    /**
     * Prediksi preview nomor surat sebelum disimpan (read-only).
     *
     * @param  array<string, mixed>  $input
     */
    public function previewNomor(array $input): string
    {
        $jenis = (string) ($input['jenis'] ?? Constants::JENIS_NOMOR_SURAT_KELUAR);
        $tanggal = Carbon::parse($input['tanggal_nomor'] ?? now()->toDateString());
        $mode = (string) ($input['mode'] ?? 'auto');

        if ($mode === 'claim_reserved' && ! empty($input['reserved_id'])) {
            $slot = NomorSurat::find($input['reserved_id']);
            if ($slot) {
                return $slot->display_nomor;
            }
        }

        if ($mode === 'manual') {
            $draft = new NomorSurat([
                'jenis' => $jenis,
                'sifat' => $input['sifat'] ?? 'B',
                'nomor' => (int) ($input['nomor'] ?? 1),
                'sub_nomor' => filled($input['sub_nomor'] ?? null) ? (int) $input['sub_nomor'] : null,
                'sub_huruf' => filled($input['sub_huruf'] ?? null) ? (string) $input['sub_huruf'] : null,
                'kode_unit' => $input['kode_unit'] ?? config('satker.kode_surat'),
                'kode_klasifikasi' => $input['kode_klasifikasi'] ?? 'UM.000',
                'tanggal_nomor' => $tanggal,
                'tahun' => $tanggal->year,
                'nomor_formatted' => filled($input['nomor_formatted'] ?? null) ? trim((string) $input['nomor_formatted']) : null,
            ]);

            return $draft->display_nomor;
        }

        [$nomor, $subNomor] = $this->computeNextSlot($jenis, $tanggal, false);
        $draft = new NomorSurat([
            'jenis' => $jenis,
            'sifat' => $input['sifat'] ?? 'B',
            'nomor' => $nomor,
            'sub_nomor' => $subNomor,
            'kode_unit' => $input['kode_unit'] ?? config('satker.kode_surat'),
            'kode_klasifikasi' => $input['kode_klasifikasi'] ?? 'UM.000',
            'tanggal_nomor' => $tanggal,
            'tahun' => $tanggal->year,
        ]);

        return $draft->display_nomor;
    }

    /**
     * Alokasikan / booking / klaim / catat manual nomor surat secara atomik.
     *
     * @param  array<string, mixed>  $input
     */
    public function allocate(array $input, ?int $userId = null): NomorSurat
    {
        $mode = (string) ($input['mode'] ?? 'auto');
        $jenis = (string) ($input['jenis'] ?? Constants::JENIS_NOMOR_SURAT_KELUAR);
        $tanggal = Carbon::parse($input['tanggal_nomor'] ?? now()->toDateString());
        $usesTte = (bool) ($input['uses_tte'] ?? false);
        $alasan = trim((string) ($input['alasan_tanggal_mundur'] ?? ''));

        $compliance = $this->evaluateDateCompliance($jenis, $tanggal, $usesTte);
        if ($mode !== 'claim_reserved' && $compliance['level'] === 'blocked_backdate_tte') {
            throw new InvalidArgumentException($compliance['message']);
        }
        if ($mode !== 'claim_reserved' && $compliance['requires_reason'] && $alasan === '') {
            throw new InvalidArgumentException('Alasan tanggal mundur / sisipan wajib diisi untuk jejak audit.');
        }

        return DB::transaction(function () use ($input, $mode, $jenis, $tanggal, $usesTte, $alasan, $compliance, $userId): NomorSurat {
            if ($mode === 'claim_reserved') {
                return $this->claimReserved($input, $userId);
            }

            if ($mode === 'manual') {
                return $this->storeManual($input, $jenis, $tanggal, $usesTte, $alasan, $compliance, $userId);
            }

            [$nomor, $subNomor] = $this->computeNextSlot($jenis, $tanggal, true);
            $status = $mode === 'reserve'
                ? Constants::STATUS_NOMOR_SURAT_RESERVED
                : (string) ($input['status'] ?? Constants::STATUS_NOMOR_SURAT_TERPAKAI);

            $parentId = filled($input['parent_nomor_surat_id'] ?? null) ? (int) $input['parent_nomor_surat_id'] : null;
            $perubahanKe = 0;
            if ($parentId !== null) {
                $parent = NomorSurat::find($parentId);
                if ($parent !== null) {
                    $maxSibling = (int) NomorSurat::query()
                        ->where('parent_nomor_surat_id', $parent->id)
                        ->where('status', '!=', Constants::STATUS_NOMOR_SURAT_BATAL)
                        ->max('perubahan_ke');
                    $perubahanKe = max((int) $parent->perubahan_ke, $maxSibling) + 1;
                } else {
                    $parentId = null;
                }
            }

            $record = new NomorSurat([
                'nomor' => $nomor,
                'sub_nomor' => $subNomor,
                'sub_huruf' => null,
                'tanggal_nomor' => $tanggal,
                'tahun' => $tanggal->year,
                'jenis' => $jenis,
                'sifat' => $this->defaultSifatFor($jenis, $input['sifat'] ?? null),
                'kode_unit' => $input['kode_unit'] ?? config('satker.kode_surat'),
                'kode_klasifikasi' => filled($input['kode_klasifikasi'] ?? null) ? strtoupper(trim((string) $input['kode_klasifikasi'])) : null,
                'status' => $status,
                'perihal' => filled($input['perihal'] ?? null) ? trim((string) $input['perihal']) : null,
                'tujuan' => filled($input['tujuan'] ?? null) ? trim((string) $input['tujuan']) : null,
                'pembuat' => filled($input['pembuat'] ?? null) ? trim((string) $input['pembuat']) : null,
                'link_dokumen' => filled($input['link_dokumen'] ?? null) ? trim((string) $input['link_dokumen']) : null,
                'sumber' => 'DOKTERV',
                'alasan_tanggal_mundur' => $alasan !== '' ? $alasan : null,
                'kegiatan_manmit_id' => $input['kegiatan_manmit_id'] ?? null,
                'honor_id' => $input['honor_id'] ?? null,
                'parent_nomor_surat_id' => $parentId,
                'perubahan_ke' => $perubahanKe,
                'created_by_user_id' => $userId,
                'meta_json' => [
                    'mode' => $mode,
                    'uses_tte' => $usesTte,
                    'compliance_level' => $compliance['level'],
                    'is_sisipan' => $subNomor !== null,
                    'ai_suggested' => (bool) ($input['ai_suggested'] ?? false),
                    'is_perubahan' => $perubahanKe > 0,
                ],
            ]);
            $record->nomor_formatted = $record->display_nomor;
            $record->save();

            return $record;
        });
    }

    /**
     * Tandai nomor batal tanpa menghapusnya dari buku agenda (audit trail utuh).
     */
    public function cancelSlot(NomorSurat $surat, string $reason, ?int $userId = null): NomorSurat
    {
        $meta = is_array($surat->meta_json) ? $surat->meta_json : [];
        $meta['cancelled_by'] = $userId;
        $meta['cancelled_at'] = now()->toIso8601String();
        $meta['cancel_reason'] = trim($reason);

        $surat->forceFill([
            'status' => Constants::STATUS_NOMOR_SURAT_BATAL,
            'alasan_tanggal_mundur' => trim($reason) !== '' ? trim($reason) : $surat->alasan_tanggal_mundur,
            'meta_json' => $meta,
        ])->save();

        return $surat;
    }

    /**
     * Daftar slot yang di-tag / di-reserve dan siap diklaim.
     *
     * @return Collection<int, NomorSurat>
     */
    public function availableReservedSlots(string $jenis, ?int $tahun = null): Collection
    {
        return NomorSurat::query()
            ->where('jenis', $jenis)
            ->when($tahun !== null, fn ($q) => $q->where('tahun', $tahun))
            ->where('status', Constants::STATUS_NOMOR_SURAT_RESERVED)
            ->orderBy('tanggal_nomor')
            ->orderBy('nomor')
            ->orderBy('sub_nomor')
            ->get();
    }

    /**
     * Hitung nomor urut atau sisipan (.1/.2) yang bebas bentrok untuk (jenis, tanggal).
     *
     * @return array{0: int, 1: int|null}
     */
    private function computeNextSlot(string $jenis, Carbon $tanggal, bool $lock): array
    {
        $latestQuery = NomorSurat::query()
            ->where('tahun', $tanggal->year)
            ->where('jenis', $jenis)
            ->where('status', '!=', Constants::STATUS_NOMOR_SURAT_BATAL)
            ->orderByDesc('tanggal_nomor')
            ->orderByDesc('nomor');
        if ($lock) {
            $latestQuery->lockForUpdate();
        }

        $latest = $latestQuery->first();
        if (! $latest) {
            return [1, null];
        }

        $latestDate = Carbon::parse($latest->tanggal_nomor)->startOfDay();
        if ($latestDate->lte($tanggal->copy()->startOfDay())) {
            $maxNomorQuery = NomorSurat::query()
                ->where('tahun', $tanggal->year)
                ->where('jenis', $jenis);
            if ($lock) {
                $maxNomorQuery->lockForUpdate();
            }

            return [(int) $maxNomorQuery->max('nomor') + 1, null];
        }

        // Tanggal lebih awal dari nomor terakhir -> sisipan (.1, .2, ...)
        $anchorQuery = NomorSurat::query()
            ->where('tahun', $tanggal->year)
            ->where('jenis', $jenis)
            ->where('status', '!=', Constants::STATUS_NOMOR_SURAT_BATAL)
            ->whereDate('tanggal_nomor', '<=', $tanggal->toDateString())
            ->orderByDesc('tanggal_nomor')
            ->orderBy('nomor', 'asc');
        if ($lock) {
            $anchorQuery->lockForUpdate();
        }

        $anchor = $anchorQuery->first();
        if (! $anchor) {
            $anchor = NomorSurat::query()
                ->where('tahun', $tanggal->year)
                ->where('jenis', $jenis)
                ->orderBy('nomor', 'asc')
                ->first();
        }

        $anchorNomor = (int) ($anchor->nomor ?? 1);
        $maxSubQuery = NomorSurat::query()
            ->where('tahun', $tanggal->year)
            ->where('jenis', $jenis)
            ->where('nomor', $anchorNomor);
        if ($lock) {
            $maxSubQuery->lockForUpdate();
        }
        $maxSub = $maxSubQuery->max('sub_nomor');

        return [$anchorNomor, $maxSub !== null ? (int) $maxSub + 1 : 1];
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function claimReserved(array $input, ?int $userId): NomorSurat
    {
        $slotId = (int) ($input['reserved_id'] ?? 0);
        if ($slotId <= 0) {
            throw new InvalidArgumentException('Pilih slot nomor yang sudah di-tag terlebih dahulu.');
        }

        $slot = NomorSurat::query()->lockForUpdate()->findOrFail($slotId);
        if ($slot->status !== Constants::STATUS_NOMOR_SURAT_RESERVED) {
            throw new InvalidArgumentException("Nomor {$slot->display_nomor} sudah tidak berstatus Di-Tag/Reserved.");
        }

        $meta = is_array($slot->meta_json) ? $slot->meta_json : [];
        $meta['claimed_by'] = $userId;
        $meta['claimed_at'] = now()->toIso8601String();

        $slot->fill([
            'status' => Constants::STATUS_NOMOR_SURAT_TERPAKAI,
            'perihal' => filled($input['perihal'] ?? null) ? trim((string) $input['perihal']) : $slot->perihal,
            'tujuan' => filled($input['tujuan'] ?? null) ? trim((string) $input['tujuan']) : $slot->tujuan,
            'pembuat' => filled($input['pembuat'] ?? null) ? trim((string) $input['pembuat']) : $slot->pembuat,
            'kode_unit' => filled($input['kode_unit'] ?? null) ? (string) $input['kode_unit'] : $slot->kode_unit,
            'kode_klasifikasi' => filled($input['kode_klasifikasi'] ?? null) ? strtoupper(trim((string) $input['kode_klasifikasi'])) : $slot->kode_klasifikasi,
            'link_dokumen' => filled($input['link_dokumen'] ?? null) ? trim((string) $input['link_dokumen']) : $slot->link_dokumen,
            'kegiatan_manmit_id' => $input['kegiatan_manmit_id'] ?? $slot->kegiatan_manmit_id,
            'honor_id' => $input['honor_id'] ?? $slot->honor_id,
            'meta_json' => $meta,
        ]);
        if (blank($slot->nomor_formatted)) {
            $slot->nomor_formatted = $slot->display_nomor;
        }
        $slot->save();

        return $slot;
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $compliance
     */
    private function storeManual(
        array $input,
        string $jenis,
        Carbon $tanggal,
        bool $usesTte,
        string $alasan,
        array $compliance,
        ?int $userId,
    ): NomorSurat {
        $rawFormatted = trim((string) ($input['nomor_formatted'] ?? ''));
        $nomor = (int) ($input['nomor'] ?? 0);
        $subNomor = filled($input['sub_nomor'] ?? null) ? (int) $input['sub_nomor'] : null;
        $subHuruf = filled($input['sub_huruf'] ?? null) ? trim((string) $input['sub_huruf']) : null;

        if ($nomor <= 0 && $rawFormatted !== '' && preg_match('/^(?:[A-Z]-)?(\d+)(?:\.(\d+))?([a-zA-Z]+)?\//', $rawFormatted, $m)) {
            $nomor = (int) $m[1];
            $subNomor = $subNomor ?? (isset($m[2]) && $m[2] !== '' ? (int) $m[2] : null);
            $subHuruf = $subHuruf ?? ($m[3] ?? null);
        }

        if ($nomor <= 0) {
            throw new InvalidArgumentException('Nomor urut manual wajib diisi (angka > 0) atau masukkan nomor surat lengkap yang valid.');
        }

        $duplicate = NomorSurat::query()
            ->where('tahun', $tanggal->year)
            ->where('jenis', $jenis)
            ->where('nomor', $nomor)
            ->where('sub_nomor', $subNomor)
            ->where('sub_huruf', $subHuruf)
            ->where('status', '!=', Constants::STATUS_NOMOR_SURAT_BATAL)
            ->lockForUpdate()
            ->exists();

        if ($duplicate) {
            throw new InvalidArgumentException("Nomor {$nomor}".($subNomor !== null ? ".{$subNomor}" : '').($subHuruf ?? '')." untuk {$jenis} tahun {$tanggal->year} sudah tercatat. Gunakan mode Sisipan atau Klaim Slot.");
        }

        $record = new NomorSurat([
            'nomor' => $nomor,
            'sub_nomor' => $subNomor,
            'sub_huruf' => $subHuruf,
            'tanggal_nomor' => $tanggal,
            'tahun' => $tanggal->year,
            'jenis' => $jenis,
            'sifat' => $this->defaultSifatFor($jenis, $input['sifat'] ?? null),
            'kode_unit' => $input['kode_unit'] ?? config('satker.kode_surat'),
            'kode_klasifikasi' => filled($input['kode_klasifikasi'] ?? null) ? strtoupper(trim((string) $input['kode_klasifikasi'])) : null,
            'nomor_formatted' => $rawFormatted !== '' ? $rawFormatted : null,
            'status' => (string) ($input['status'] ?? Constants::STATUS_NOMOR_SURAT_TERPAKAI),
            'perihal' => filled($input['perihal'] ?? null) ? trim((string) $input['perihal']) : null,
            'tujuan' => filled($input['tujuan'] ?? null) ? trim((string) $input['tujuan']) : null,
            'pembuat' => filled($input['pembuat'] ?? null) ? trim((string) $input['pembuat']) : null,
            'link_dokumen' => filled($input['link_dokumen'] ?? null) ? trim((string) $input['link_dokumen']) : null,
            'sumber' => 'MANUAL',
            'alasan_tanggal_mundur' => $alasan !== '' ? $alasan : null,
            'kegiatan_manmit_id' => $input['kegiatan_manmit_id'] ?? null,
            'honor_id' => $input['honor_id'] ?? null,
            'created_by_user_id' => $userId,
            'meta_json' => [
                'mode' => 'manual',
                'uses_tte' => $usesTte,
                'compliance_level' => $compliance['level'],
            ],
        ]);
        $record->nomor_formatted = $rawFormatted !== '' ? $rawFormatted : $record->display_nomor;
        $record->save();

        return $record;
    }

    private function defaultSifatFor(string $jenis, mixed $sifat): ?string
    {
        if (filled($sifat)) {
            return strtoupper(trim((string) $sifat));
        }

        return match ($jenis) {
            Constants::JENIS_NOMOR_SURAT_KELUAR,
            Constants::JENIS_NOMOR_SURAT_PESANAN,
            Constants::JENIS_NOMOR_SURAT_TUGAS => 'B',
            default => null,
        };
    }
}
