<?php

namespace App\Services\AI;

use Illuminate\Support\Carbon;

/**
 * Evaluasi klarifikasi selektif 1-sesi (Mixed-Initiative / MCP Elicitation Form Mode)
 * untuk draf Laporan Perjalanan Dinas.
 *
 * Prinsip:
 * - Determinism first, AI second: deteksi rentang jam terlalu lebar (mis. 07:00-18:00
 *   dalam 1 baris untuk perjalanan dinas luar daerah), konteks tipis, & selisih tanggal foto.
 * - Non-blocking untuk metadata foto: perbedaan tanggal EXIF/taken_at HANYA menghasilkan
 *   advisory/warning (tidak pernah memblokir penyimpanan maupun memicu interogasi wajib).
 * - Maksimal 1 sesi pertanyaan (max_rounds = 1) agar laporan cepat terkumpul.
 */
class LaporanClarificationService
{
    public const MODE_AUTO = 'auto';

    public const MODE_STRICT = 'strict';

    public const MODE_OFF = 'off';

    public const VALID_MODES = [
        self::MODE_AUTO,
        self::MODE_STRICT,
        self::MODE_OFF,
    ];

    /**
     * Ambang durasi minimum (menit) agar 1 baris waktu dianggap terlalu kasar / perlu dipecah.
     */
    private const COARSE_SINGLE_ROW_MINUTES = 300; // >= 5 jam bila hanya 1 baris

    private const COARSE_ANY_ROW_MINUTES = 360; // >= 6 jam pada baris manapun

    private const THIN_CONTEXT_AUTO_CHARS = 15;

    private const THIN_CONTEXT_STRICT_CHARS = 40;

    public function resolveMode(mixed $requestedMode): string
    {
        $raw = strtolower(trim((string) ($requestedMode ?? '')));
        if (in_array($raw, self::VALID_MODES, true)) {
            return $raw;
        }

        $configured = strtolower(trim((string) config('services.ai.clarification_mode', self::MODE_AUTO)));

        return in_array($configured, self::VALID_MODES, true) ? $configured : self::MODE_AUTO;
    }

    public function resolveMaxRounds(): int
    {
        return max(1, (int) config('services.ai.clarification_max_rounds', 1));
    }

    /**
     * Evaluasi apakah draf perlu 1 sesi pertanyaan singkat sebelum dipoles AI.
     *
     * @param  array<string, mixed>  $identitas
     * @param  array<string, mixed>  $isi
     * @param  array<string, mixed>  $hasil
     * @param  array<string, mixed>  $payload
     * @return array{
     *     status: 'proceed'|'needs_clarification',
     *     mode: string,
     *     round: int,
     *     max_rounds: int,
     *     reason_code: string|null,
     *     summary: string|null,
     *     detected_issues: list<array<string, mixed>>,
     *     questions: list<array<string, mixed>>,
     *     advisories: list<array<string, mixed>>
     * }
     */
    public function evaluate(array $identitas, array $isi, array $hasil, array $payload = []): array
    {
        $mode = $this->resolveMode($payload['clarification_mode'] ?? null);
        $maxRounds = $this->resolveMaxRounds();
        $round = max(0, (int) ($payload['clarification_round'] ?? 0));
        $skip = filter_var($payload['skip_clarification'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $answers = $this->normalizeAnswers($payload['clarification_answers'] ?? []);

        // Advisory non-blocking tanggal foto (selalu diperiksa, TIDAK PERNAH memblokir!)
        $advisories = $this->collectPhotoDateAdvisories($identitas, $isi);

        $isPeriodik = ($isi['mode_laporan'] ?? 'harian') === 'periodik';
        $tabel = is_array($hasil['tabel_kegiatan'] ?? null) ? array_values($hasil['tabel_kegiatan']) : [];
        $daerah = (string) ($hasil['daerah_dikunjungi'] ?? '');
        $isOutOfDistrict = $this->isOutOfDistrict($identitas, $daerah);

        $hasExplicitTime = $this->hasExplicitTimeInPayload($payload);
        $coarseIssues = $isPeriodik ? [] : $this->detectCoarseTimeRows($tabel, $isOutOfDistrict, $hasExplicitTime, $mode);
        $thinContextIssue = $this->detectThinContext($isi, $hasil, $isPeriodik, $mode);

        $detectedIssues = $coarseIssues;
        if ($thinContextIssue !== null) {
            $detectedIssues[] = $thinContextIssue;
        }

        // Jika mode off / sudah dijawab / sudah mencapai batas ronde / di-skip / tidak ada isu -> langsung lanjut
        if (
            $mode === self::MODE_OFF
            || $skip
            || $round >= $maxRounds
            || $answers !== []
            || ($mode === self::MODE_AUTO && $detectedIssues === [])
            || ($mode === self::MODE_STRICT && $detectedIssues === [] && $isPeriodik)
        ) {
            return [
                'status' => 'proceed',
                'mode' => $mode,
                'round' => $round,
                'max_rounds' => $maxRounds,
                'reason_code' => null,
                'summary' => null,
                'detected_issues' => $detectedIssues,
                'questions' => [],
                'advisories' => $advisories,
            ];
        }

        $questions = $this->buildQuestions($coarseIssues, $thinContextIssue, $isOutOfDistrict, $mode);
        if ($questions === []) {
            return [
                'status' => 'proceed',
                'mode' => $mode,
                'round' => $round,
                'max_rounds' => $maxRounds,
                'reason_code' => null,
                'summary' => null,
                'detected_issues' => $detectedIssues,
                'questions' => [],
                'advisories' => $advisories,
            ];
        }

        $hasCoarse = $coarseIssues !== [];
        $reasonCode = $hasCoarse ? 'coarse_time_block' : 'incomplete_context';

        if ($hasCoarse) {
            $first = $coarseIssues[0];
            $durText = rtrim(rtrim(number_format((float) ($first['duration_hours'] ?? 0), 1, ',', ''), '0'), ',');
            $lokasiHint = $isOutOfDistrict ? ' (perjalanan luar daerah)' : '';
            $summary = "Terdeteksi 1 baris rentang waktu lebar ({$first['waktu']}, sekitar {$durText} jam){$lokasiHint}. "
                .'Jawab 1 sesi singkat ini agar AI bisa memecahnya menjadi rincian jam yang wajar sesuai standar laporan BPS.';
        } else {
            $summary = 'Catatan kegiatan masih terlalu singkat untuk disusun menjadi laporan lengkap. '
                .'Lengkapi beberapa poin singkat berikut agar hasilnya lebih akurat (cukup 1 kali konfirmasi).';
        }

        return [
            'status' => 'needs_clarification',
            'mode' => $mode,
            'round' => $round,
            'max_rounds' => $maxRounds,
            'reason_code' => $reasonCode,
            'summary' => $summary,
            'detected_issues' => $detectedIssues,
            'questions' => $questions,
            'advisories' => $advisories,
        ];
    }

    /**
     * Normalisasi jawaban klarifikasi menjadi map key => string|list<string>.
     *
     * @return array<string, mixed>
     */
    public function normalizeAnswers(mixed $raw): array
    {
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $raw = (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) ? $decoded : [];
        }

        if (! is_array($raw)) {
            return [];
        }

        $clean = [];
        foreach ($raw as $key => $val) {
            $k = trim((string) $key);
            if ($k === '') {
                continue;
            }
            if (is_array($val)) {
                $items = array_values(array_filter(array_map(
                    static fn (mixed $v): string => trim((string) $v),
                    $val
                ), static fn (string $s): bool => $s !== ''));
                if ($items !== []) {
                    $clean[$k] = $items;
                }
            } else {
                $s = trim((string) $val);
                if ($s !== '') {
                    $clean[$k] = $s;
                }
            }
        }

        return $clean;
    }

    /**
     * Ringkas jawaban klarifikasi menjadi konteks terstruktur untuk prompt AI.
     *
     * @param  array<string, mixed>  $answers
     * @return array<string, mixed>
     */
    public function buildPromptContextFromAnswers(array $answers): array
    {
        if ($answers === []) {
            return [];
        }

        $context = ['klarifikasi_pengguna' => []];
        $labels = [
            'session_breakdown' => 'Rangkaian sesi yang harus dipecah per slot jam',
            'jam_inti_siang' => 'Preferensi jeda istirahat siang / ishoma',
            'output_utama' => 'Pihak ditemui / hasil utama lapangan',
            'kendala_lapangan' => 'Kendala dan pemecahan di lapangan',
        ];

        foreach ($answers as $key => $val) {
            $label = $labels[$key] ?? $key;
            $context['klarifikasi_pengguna'][$label] = is_array($val) ? implode(', ', $val) : (string) $val;
        }

        return $context;
    }

    /**
     * Advisory NON-BLOCKING apabila tanggal metadata/EXIF foto berbeda dari rentang ST.
     *
     * @param  array<string, mixed>  $identitas
     * @param  array<string, mixed>  $isi
     * @return list<array<string, mixed>>
     */
    public function collectPhotoDateAdvisories(array $identitas, array $isi): array
    {
        $photoMetaMap = is_array($isi['foto_metadata'] ?? null) ? $isi['foto_metadata'] : [];
        if ($photoMetaMap === []) {
            return [];
        }

        $stStartRaw = (string) ($identitas['tgl_mulai_tugas'] ?? '');
        $stEndRaw = (string) ($identitas['tgl_akhir_tugas'] ?? $stStartRaw);
        if ($stStartRaw === '') {
            return [];
        }

        try {
            $stStart = Carbon::parse($stStartRaw)->startOfDay();
            $stEnd = Carbon::parse($stEndRaw)->startOfDay();
        } catch (\Throwable) {
            return [];
        }

        $mismatches = [];
        foreach ($photoMetaMap as $path => $meta) {
            if (! is_array($meta)) {
                continue;
            }
            $rawDate = $meta['taken_at'] ?? $meta['tanggal'] ?? null;
            if (empty($rawDate)) {
                continue;
            }
            try {
                $photoDate = Carbon::parse((string) $rawDate)->startOfDay();
            } catch (\Throwable) {
                continue;
            }

            if ($photoDate->lt($stStart) || $photoDate->gt($stEnd)) {
                $daysDiff = $photoDate->lt($stStart)
                    ? (int) $photoDate->diffInDays($stStart)
                    : (int) $stEnd->diffInDays($photoDate);

                $mismatches[] = [
                    'path' => (string) $path,
                    'photo_date' => $photoDate->toDateString(),
                    'days_outside_st' => $daysDiff,
                ];
            }
        }

        if ($mismatches === []) {
            return [];
        }

        $datesText = implode(', ', array_unique(array_column($mismatches, 'photo_date')));
        $stRangeText = $stStart->isSameDay($stEnd)
            ? $stStart->toDateString()
            : $stStart->toDateString().' s.d. '.$stEnd->toDateString();

        return [[
            'code' => 'photo_date_mismatch',
            'severity' => 'info',
            'blocking' => false,
            'photo_dates' => array_values(array_unique(array_column($mismatches, 'photo_date'))),
            'st_range' => $stRangeText,
            'count' => count($mismatches),
            'message' => count($mismatches)." foto memiliki tanggal metadata di luar rentang ST ({$datesText} vs ST {$stRangeText}). Ini hanya pemberitahuan — Anda tetap bebas menyimpan dan mengumpulkan laporan tanpa wajib mengganti foto.",
        ]];
    }

    /**
     * @param  array<int, mixed>  $tabel
     * @return list<array<string, mixed>>
     */
    private function detectCoarseTimeRows(array $tabel, bool $isOutOfDistrict, bool $hasExplicitTime, string $mode): array
    {
        if ($tabel === []) {
            return [];
        }

        // Hindari false-positive ketika caller tidak mengirim jam sama sekali dan server
        // mengisi placeholder bawaan '08.00 - 15.00' (khusus dalam daerah pada mode auto).
        if (! $hasExplicitTime && ! $isOutOfDistrict && $mode === self::MODE_AUTO) {
            return [];
        }

        $rowsByDate = [];
        foreach ($tabel as $row) {
            if (! is_array($row)) {
                continue;
            }
            $tgl = (string) ($row['tanggal'] ?? 'unknown');
            $rowsByDate[$tgl][] = $row;
        }

        $issues = [];
        foreach ($rowsByDate as $tgl => $dayRows) {
            $singleRowOnDay = count($dayRows) === 1;
            foreach ($dayRows as $row) {
                $waktu = trim((string) ($row['waktu'] ?? ''));
                $minutes = $this->parseDurationMinutes($waktu);

                $isCoarseRange = ($minutes !== null && $minutes >= self::COARSE_ANY_ROW_MINUTES)
                    || ($singleRowOnDay && $minutes !== null && $minutes >= self::COARSE_SINGLE_ROW_MINUTES);
                $isVagueSingle = $singleRowOnDay && $minutes === null && ($waktu === '' || $waktu === '-' || preg_match('/sehari|penuh|pagi.*sore/i', $waktu));

                if ($isCoarseRange || $isVagueSingle) {
                    $issues[] = [
                        'code' => 'coarse_time_block',
                        'date' => $tgl,
                        'waktu' => $waktu !== '' ? $waktu : '-',
                        'duration_hours' => $minutes !== null ? round($minutes / 60, 1) : null,
                        'rows_on_date' => count($dayRows),
                        'is_out_of_district' => $isOutOfDistrict,
                    ];
                }
            }
        }

        return $issues;
    }

    /**
     * Cek apakah payload benar-benar menyertakan kolom jam (`waktu`) dari user/klien.
     *
     * @param  array<string, mixed>  $payload
     */
    private function hasExplicitTimeInPayload(array $payload): bool
    {
        if ($payload === []) {
            // Unit-test / evaluasi langsung terhadap $hasil sudah merupakan baris eksplisit.
            return true;
        }

        if (is_array($payload['tabel_kegiatan'] ?? null)) {
            foreach ($payload['tabel_kegiatan'] as $row) {
                if (is_array($row) && array_key_exists('waktu', $row)) {
                    return true;
                }
            }
        }

        if (is_array($payload['harian'] ?? null)) {
            foreach ($payload['harian'] as $item) {
                if (! is_array($item)) {
                    continue;
                }
                if (array_key_exists('waktu', $item)) {
                    return true;
                }
                if (is_array($item['steps'] ?? null)) {
                    foreach ($item['steps'] as $step) {
                        if (is_array($step) && array_key_exists('waktu', $step)) {
                            return true;
                        }
                    }
                }
            }
        }

        return isset($payload['waktu']) && trim((string) $payload['waktu']) !== '';
    }

    /**
     * @param  array<string, mixed>  $isi
     * @param  array<string, mixed>  $hasil
     * @return array<string, mixed>|null
     */
    private function detectThinContext(array $isi, array $hasil, bool $isPeriodik, string $mode): ?array
    {
        $minChars = $mode === self::MODE_STRICT
            ? self::THIN_CONTEXT_STRICT_CHARS
            : self::THIN_CONTEXT_AUTO_CHARS;

        if ($isPeriodik) {
            $pData = is_array($isi['data'] ?? null) ? $isi['data'] : [];
            $draft = trim((string) ($pData['uraian_draft'] ?? $pData['summary'] ?? $hasil['ringkasan'] ?? ''));
            if (mb_strlen($draft) < $minChars) {
                return [
                    'code' => 'incomplete_context',
                    'detail' => "Uraian periodik masih kurang dari {$minChars} karakter.",
                ];
            }

            return null;
        }

        $tabel = is_array($hasil['tabel_kegiatan'] ?? null) ? $hasil['tabel_kegiatan'] : [];
        if ($tabel === []) {
            return null;
        }

        $combined = '';
        foreach ($tabel as $row) {
            if (is_array($row)) {
                $combined .= ' '.trim((string) ($row['uraian_kegiatan'] ?? ''));
            }
        }
        $combined = trim($combined);

        if ($combined === '' || mb_strlen($combined) < $minChars) {
            return [
                'code' => 'incomplete_context',
                'detail' => 'Deskripsi kegiatan masih sangat singkat sehingga hasil & pihak yang ditemui belum jelas.',
            ];
        }

        return null;
    }

    /**
     * @param  list<array<string, mixed>>  $coarseIssues
     * @param  array<string, mixed>|null  $thinContextIssue
     * @return list<array<string, mixed>>
     */
    private function buildQuestions(array $coarseIssues, ?array $thinContextIssue, bool $isOutOfDistrict, string $mode): array
    {
        $questions = [];

        if ($coarseIssues !== []) {
            $questions[] = [
                'id' => 'session_breakdown',
                'label' => 'Rangkaian sesi yang dijalani agar jadwal bisa dipecah wajar per jam?',
                'input_type' => 'multi_choice',
                'options' => $isOutOfDistrict
                    ? [
                        'Perjalanan berangkat & kembali',
                        'Registrasi / pembukaan / koordinasi awal',
                        'Sesi materi / rapat / pertemuan inti',
                        'Istirahat, sholat, & makan siang (ishoma)',
                        'Diskusi / kunjungan lapangan / praktik',
                        'Penyusunan resume / penutupan',
                    ]
                    : [
                        'Perjalanan berangkat & kembali',
                        'Koordinasi awal di lokasi / instansi',
                        'Pelaksanaan kegiatan inti pagi & siang',
                        'Istirahat, sholat, & makan siang (ishoma)',
                        'Istirahat / sholat Ashar singkat',
                        'Evaluasi / rekap hasil lapangan',
                    ],
                'allow_other' => true,
                'required' => true,
                'default' => [
                    'Perjalanan berangkat & kembali',
                    'Sesi materi / rapat / pertemuan inti',
                    'Istirahat, sholat, & makan siang (ishoma)',
                ],
            ];

            $questions[] = [
                'id' => 'jam_inti_siang',
                'label' => 'Perkiraan jeda istirahat siang / ishoma?',
                'input_type' => 'single_choice',
                'options' => [
                    '12.00 - 13.00',
                    '11.30 - 13.00 (hari Jumat)',
                    'Menyesuaikan di lokasi',
                    'Tidak ada jeda khusus',
                ],
                'allow_other' => false,
                'required' => false,
                'default' => '12.00 - 13.00',
            ];
        }

        if ($thinContextIssue !== null || ($mode === self::MODE_STRICT && $coarseIssues !== [])) {
            $questions[] = [
                'id' => 'output_utama',
                'label' => 'Siapa yang ditemui / apa hasil utama yang ingin ditonjolkan?',
                'input_type' => 'short_text',
                'placeholder' => 'Mis. koordinasi dengan tim BPS Provinsi / 2 materi selesai / berita acara disepakati',
                'required' => false,
            ];
        }

        if ($mode === self::MODE_STRICT) {
            $questions[] = [
                'id' => 'kendala_lapangan',
                'label' => 'Apakah ada kendala & pemecahan yang perlu dicatat?',
                'input_type' => 'short_text',
                'placeholder' => 'Kosongkan bila kegiatan berjalan lancar',
                'required' => false,
            ];
        }

        return array_slice($questions, 0, 4);
    }

    /**
     * @param  array<string, mixed>  $identitas
     */
    private function isOutOfDistrict(array $identitas, string $daerah): bool
    {
        if (($identitas['jenis_surat_tugas'] ?? '') === 'PERJALANAN_DINAS_LUAR_KOTA') {
            return true;
        }

        $kab = mb_strtolower(trim((string) config('satker.kabupaten', 'Mempawah')));
        $lower = mb_strtolower(trim($daerah));
        if ($lower === '') {
            return false;
        }

        return ! str_contains($lower, $kab)
            && (bool) preg_match('/kota|kab\.?|kabupaten|provinsi|pontianak|kubu raya|singkawang|sambas|bengkayang|landak|sanggau|sekadau|sintang|melawi|kapuas|ketapang|kayong|jakarta|bandung|surabaya|yogyakarta|bogor/', $lower);
    }

    /**
     * Parse rentang waktu seperti "07:00-18:00", "07.00 - 18.00", atau "08.00 s.d. 17.00".
     */
    private function parseDurationMinutes(string $waktu): ?int
    {
        if ($waktu === '') {
            return null;
        }

        $pattern = '/(\d{1,2})[:.](\d{2})\s*(?:-|–|—|s\.?\s*d\.?|sampai)\s*(\d{1,2})[:.](\d{2})/iu';
        if (! preg_match($pattern, $waktu, $m)) {
            return null;
        }

        $startMin = ((int) $m[1] * 60) + (int) $m[2];
        $endMin = ((int) $m[3] * 60) + (int) $m[4];

        if ($endMin <= $startMin || $m[1] > 23 || $m[3] > 23 || $m[2] > 59 || $m[4] > 59) {
            return null;
        }

        return $endMin - $startMin;
    }
}
