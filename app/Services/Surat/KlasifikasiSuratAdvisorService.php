<?php

namespace App\Services\Surat;

use App\Models\KlasifikasiSurat;
use App\Services\AI\AiJsonClient;
use App\Supports\Constants;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Penasihat Klasifikasi Arsip & Unit Kerja berbasis AI (constrained JSON enum)
 * + fallback deterministik lexical scoring terhadap tabel `klasifikasi_surats`.
 *
 * AI dilarang mengarang kode klasifikasi: kandidat dibatasi top-20 kode resmi dari DB.
 */
class KlasifikasiSuratAdvisorService
{
    public function __construct(
        private readonly AiJsonClient $aiClient = new AiJsonClient,
    ) {}

    /**
     * @return array{
     *     kode_klasifikasi: string,
     *     uraian_klasifikasi: string,
     *     kode_unit: string,
     *     jenis: string,
     *     sifat: string,
     *     rationale: string,
     *     source: 'ai'|'deterministic'
     * }
     */
    public function recommend(
        string $perihal,
        ?string $pembuat = null,
        ?string $jenisHint = null,
        bool $useAi = true,
        ?string $tujuan = null,
    ): array {
        return $this->recommendStrict($perihal, $pembuat, $jenisHint, $useAi, $tujuan)->toArray();
    }

    public function recommendStrict(
        string $perihal,
        ?string $pembuat = null,
        ?string $jenisHint = null,
        bool $useAi = true,
        ?string $tujuan = null,
    ): KlasifikasiSuggestion {
        $satkerKode = (string) config('satker.kode', '6104');
        $combinedContext = trim($perihal.' '.($tujuan ?? ''));
        $candidates = $this->findCandidates($combinedContext, $pembuat);
        $fallbackArray = $this->deterministicRecommend($combinedContext, $pembuat, $jenisHint, $satkerKode, $candidates);
        $fallback = new KlasifikasiSuggestion(
            kodeKlasifikasi: (string) $fallbackArray['kode_klasifikasi'],
            uraianKlasifikasi: (string) $fallbackArray['uraian_klasifikasi'],
            kodeUnit: (string) $fallbackArray['kode_unit'],
            jenis: (string) $fallbackArray['jenis'],
            sifat: (string) $fallbackArray['sifat'],
            rationale: (string) $fallbackArray['rationale'],
            source: 'deterministic',
        );

        if (! $useAi || $combinedContext === '' || $candidates->isEmpty()) {
            return $fallback;
        }

        $allowedCodes = array_values(array_map('strval', $candidates->pluck('kode')->all()));
        $uraianByCode = $candidates->pluck('uraian', 'kode')->map(fn ($v): string => (string) $v)->all();
        $unitOptions = array_map('strval', array_keys(config('satker.agenda_surat.units', [])));
        if ($unitOptions === []) {
            $unitOptions = ["{$satkerKode}0", "{$satkerKode}1", "{$satkerKode}2", "{$satkerKode}3", "{$satkerKode}4", "{$satkerKode}5", "{$satkerKode}6"];
        }

        $catalogText = $candidates
            ->map(fn (KlasifikasiSurat $k): string => "- {$k->kode}: {$k->uraian}")
            ->implode("\n");

        $allowedJenis = [
            Constants::JENIS_NOMOR_SURAT_KELUAR,
            Constants::JENIS_NOMOR_SK_KPA,
            Constants::JENIS_NOMOR_SK_KEPALA,
            Constants::JENIS_NOMOR_SURAT_PESANAN,
        ];
        $allowedSifat = ['B', 'R', 'S', 'T'];

        $schema = [
            'name' => 'bps_klasifikasi_surat_recommendation',
            'strict' => true,
            'schema' => [
                'type' => 'object',
                'additionalProperties' => false,
                'properties' => [
                    'kode_klasifikasi' => ['type' => 'string', 'enum' => $allowedCodes],
                    'kode_unit' => ['type' => 'string', 'enum' => $unitOptions],
                    'jenis' => ['type' => 'string', 'enum' => $allowedJenis],
                    'sifat' => ['type' => 'string', 'enum' => $allowedSifat],
                    'rationale' => ['type' => 'string'],
                ],
                'required' => ['kode_klasifikasi', 'kode_unit', 'jenis', 'sifat', 'rationale'],
            ],
        ];

        $messages = [
            [
                'role' => 'system',
                'content' => "Anda adalah arsiparis resmi BPS (Peraturan BPS No. 1 Tahun 2023). Pilih HANYA kode klasifikasi dari daftar kandidat yang diberikan.\n"
                    ."Aturan jenis register:\n"
                    ."- Undangan, permohonan, pemberitahuan, pengantar, nota dinas, surat keterangan => JENIS_NOMOR_SURAT_KELUAR\n"
                    ."- SK KPA / penetapan tim / honor => JENIS_NOMOR_SK_KPA\n"
                    ."- SK Kepala BPS => JENIS_NOMOR_SK_KEPALA\n"
                    ."- Surat Pesanan / INAPROC / PBJ => JENIS_NOMOR_SURAT_PESANAN\n"
                    ."Pemetaan unit satker (prioritaskan Tim Pembuat bila diisi):\n"
                    ."{$satkerKode}0=Pimpinan/Kepala, {$satkerKode}1=Umum/TU/Keuangan/Kepegawaian, {$satkerKode}2=Statistik Sosial, {$satkerKode}3=Statistik Produksi, {$satkerKode}4=Statistik Distribusi, {$satkerKode}5=Nerwilis/PDRB, {$satkerKode}6=IPDS/TI/Diseminasi.\n"
                    .'Kembalikan JSON LENGKAP berisi kode_klasifikasi, kode_unit, jenis, sifat, dan rationale singkat Bahasa Indonesia.',
            ],
            [
                'role' => 'user',
                'content' => "Perihal surat: {$perihal}\nTujuan surat: ".($tujuan ?: '-')."\nTim pembuat/hint: ".($pembuat ?: '-')."\nJenis hint: ".($jenisHint ?: '-')."\n\nKandidat kode klasifikasi resmi:\n{$catalogText}",
            ],
        ];

        $pembuatUnit = filled($pembuat) ? $this->inferUnit(mb_strtolower((string) $pembuat), $satkerKode, true) : null;

        try {
            $result = $this->aiClient->requestJson(
                $messages,
                'agenda_surat_klasifikasi',
                null,
                0.0,
                25,
                $schema,
                function (array $data) use ($allowedCodes, $unitOptions, $allowedJenis, $allowedSifat, $uraianByCode, $pembuatUnit, $jenisHint): array {
                    // Validasi ketat: wajib 5 field lengkap & seluruh enum cocok daftar resmi DB/satker.
                    // Jika upstream mengembalikan JSON parsial (silent downgrade), langsung ditolak!
                    return KlasifikasiSuggestion::fromStrictAiPayload(
                        $data,
                        $allowedCodes,
                        $unitOptions,
                        $allowedJenis,
                        $allowedSifat,
                        $uraianByCode,
                        $pembuatUnit,
                        $jenisHint,
                    )->toArray();
                },
            );

            return new KlasifikasiSuggestion(
                kodeKlasifikasi: (string) $result['kode_klasifikasi'],
                uraianKlasifikasi: (string) $result['uraian_klasifikasi'],
                kodeUnit: (string) $result['kode_unit'],
                jenis: (string) $result['jenis'],
                sifat: (string) $result['sifat'],
                rationale: (string) $result['rationale'],
                source: 'ai',
            );
        } catch (\Throwable $e) {
            Log::warning('KlasifikasiSuratAdvisorService strict validation rejected AI / fallback to deterministic', [
                'error' => $e->getMessage(),
            ]);

            return $fallback;
        }
    }

    /**
     * @return Collection<int, KlasifikasiSurat>
     */
    private function findCandidates(string $perihal, ?string $pembuat): Collection
    {
        $all = KlasifikasiSurat::query()->where('aktif', true)->get(['id', 'kode', 'kelompok', 'uraian']);
        if ($all->isEmpty()) {
            return collect();
        }

        $haystack = mb_strtolower(trim($perihal.' '.($pembuat ?? '')));
        $tokens = array_values(array_filter(
            preg_split('/[^a-z0-9]+/i', $haystack) ?: [],
            fn (string $t): bool => strlen($t) >= 3 && ! in_array($t, ['dan', 'yang', 'untuk', 'dari', 'pada', 'dengan', 'tahun', 'kabupaten', 'mempawah', 'bps', 'surat'], true)
        ));

        $ruleBoosts = $this->keywordCodeBoosts($haystack);

        $scored = $all->map(function (KlasifikasiSurat $item) use ($tokens, $ruleBoosts): array {
            $text = mb_strtolower($item->kode.' '.$item->uraian);
            $score = (int) ($ruleBoosts[$item->kode] ?? 0);
            foreach ($tokens as $tok) {
                if (str_contains($text, $tok)) {
                    $score += strlen($tok) >= 5 ? 4 : 2;
                }
            }
            if (str_ends_with($item->kode, '.000')) {
                $score -= 1;
            }

            return ['item' => $item, 'score' => $score];
        })
            ->sortByDesc('score')
            ->take(20)
            ->pluck('item')
            ->values();

        return $scored;
    }

    /**
     * @param  Collection<int, KlasifikasiSurat>  $candidates
     * @return array<string, mixed>
     */
    private function deterministicRecommend(string $perihal, ?string $pembuat, ?string $jenisHint, string $satkerKode, Collection $candidates): array
    {
        $text = mb_strtolower(trim($perihal.' '.($pembuat ?? '')));
        $pembuatUnit = filled($pembuat) ? $this->inferUnit(mb_strtolower((string) $pembuat), $satkerKode, true) : null;
        $kodeUnit = $pembuatUnit ?? (string) $this->inferUnit($text, $satkerKode);
        $jenis = $jenisHint ?: $this->inferJenis($text);
        $sifat = (str_contains($text, 'rahasia') || str_contains($text, 'bap pns') || str_contains($text, 'hukuman disiplin')) ? 'R' : 'B';

        $best = $candidates->first();
        $defaultCode = match (true) {
            str_contains($text, 'sensus') => 'SS.190',
            str_contains($text, 'pdrb') || str_contains($text, 'permintaan data') => 'HM.310',
            str_contains($text, 'pelatihan') || str_contains($text, 'briefing') => 'VS.220',
            str_contains($text, 'pesanan') || str_contains($text, 'pengadaan') || str_contains($text, 'inaproc') => 'PL.200',
            str_contains($text, 'surat tugas') || str_contains($text, 'perjalanan dinas') => 'KP.650',
            str_contains($text, 'honor') || str_contains($text, 'dipa') || str_contains($text, 'pembayaran') => 'KU.200',
            str_contains($text, 'publikasi') || str_contains($text, 'brs') || str_contains($text, 'rilis') => 'KS.200',
            default => 'UM.000',
        };

        $kode = $best->kode ?? $defaultCode;
        $uraian = $best->uraian ?? 'Kode default berdasarkan kata kunci perihal';

        return [
            'kode_klasifikasi' => $kode,
            'uraian_klasifikasi' => $uraian,
            'kode_unit' => $kodeUnit,
            'jenis' => $jenis,
            'sifat' => $sifat,
            'rationale' => "Dipilih deterministik berdasarkan kemiripan kata kunci perihal terhadap {$kode}.",
            'source' => 'deterministic',
        ];
    }

    /**
     * @return array<string, int>
     */
    private function keywordCodeBoosts(string $text): array
    {
        $boosts = [];
        $map = [
            'SS.190' => ['sensus', 'se2026', 'wilkerstat', 'koordinasi sensus'],
            'HM.310' => ['permintaan data', 'pdrb', 'data sektoral', 'penyusunan pdrb'],
            'HM.330' => ['publikasi', 'diseminasi', 'sosialisasi', 'undangan rapat'],
            'VS.220' => ['pelatihan', 'briefing', 'inda', 'survei', 'imk', 'susenas', 'sakernas'],
            'PL.200' => ['pesanan', 'inaproc', 'pengadaan', 'pembelian', 'sewa', 'vendor', 'penyedia', 'rekanan', 'katalog'],
            'PL.300' => ['kontrak', 'spk', 'perjanjian kerja', 'mitra'],
            'KU.200' => ['honor', 'pembayaran', 'spp', 'spm', 'spby', 'anggaran', 'dipa', 'kppn', 'bendahara'],
            'KP.650' => ['surat tugas', 'penugasan', 'perjalanan dinas', 'supervisi'],
            'KS.200' => ['brs', 'rilis', 'arc'],
            'KA.500' => ['arsip', 'pemusnahan arsip', 'penilai arsip', 'anri'],
        ];

        foreach ($map as $code => $keywords) {
            foreach ($keywords as $kw) {
                if (str_contains($text, $kw)) {
                    $boosts[$code] = ($boosts[$code] ?? 0) + 12;
                }
            }
        }

        return $boosts;
    }

    private function inferUnit(string $text, string $satkerKode, bool $strictNull = false): ?string
    {
        return match (true) {
            str_contains($text, 'neraca') || str_contains($text, 'nerwilis') || str_contains($text, 'pdrb') => "{$satkerKode}5",
            str_contains($text, 'ipds') || str_contains($text, 'jaringan') || str_contains($text, 'website') || str_contains($text, 'pengolahan') => "{$satkerKode}6",
            str_contains($text, 'produksi') || str_contains($text, 'imk') || str_contains($text, 'pertanian') || str_contains($text, 'ubinan') || str_contains($text, 'industri') => "{$satkerKode}3",
            str_contains($text, 'distribusi') || str_contains($text, 'harga') || str_contains($text, 'ihk') || str_contains($text, 'inflasi') || str_contains($text, 'hkd') => "{$satkerKode}4",
            str_contains($text, 'sosial') || str_contains($text, 'susenas') || str_contains($text, 'sakernas') || str_contains($text, 'kemiskinan') => "{$satkerKode}2",
            str_contains($text, 'umum') || str_contains($text, 'tata usaha') || str_contains($text, 'keuangan') || str_contains($text, 'subbag') => "{$satkerKode}1",
            str_contains($text, 'sk kepala') || str_contains($text, 'kepala bps') => "{$satkerKode}0",
            default => $strictNull ? null : "{$satkerKode}1",
        };
    }

    private function inferJenis(string $text): string
    {
        $t = mb_strtolower($text);

        return match (true) {
            str_contains($t, 'sk kpa')
                || str_contains($t, 'kuasa pengguna anggaran')
                || str_contains($t, 'sk honor')
                || str_contains($t, 'sk petugas')
                || str_contains($t, 'penetapan petugas')
                || preg_match('/\bkpa\b/', $t) === 1 => Constants::JENIS_NOMOR_SK_KPA,
            str_contains($t, 'sk kepala')
                || str_contains($t, 'penunjukan ppk')
                || str_contains($t, 'penunjukan bendahara')
                || str_contains($t, 'kepala bps') => Constants::JENIS_NOMOR_SK_KEPALA,
            str_contains($t, 'surat pesanan') || str_contains($t, 'inaproc') => Constants::JENIS_NOMOR_SURAT_PESANAN,
            default => Constants::JENIS_NOMOR_SURAT_KELUAR,
        };
    }
}
