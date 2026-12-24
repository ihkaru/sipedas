<?php

namespace App\Services\Surat;

use InvalidArgumentException;

/**
 * DTO strictly-typed untuk hasil rekomendasi klasifikasi & atribut surat.
 * Menjamin tidak ada kode klasifikasi fiktif, jenis kosong, atau sifat/unit di luar enum resmi.
 */
final readonly class KlasifikasiSuggestion
{
    /**
     * @param  'ai'|'deterministic'  $source
     */
    public function __construct(
        public string $kodeKlasifikasi,
        public string $uraianKlasifikasi,
        public string $kodeUnit,
        public string $jenis,
        public string $sifat,
        public string $rationale,
        public string $source,
    ) {
        if ($this->kodeKlasifikasi === '' || $this->kodeUnit === '' || $this->jenis === '' || $this->sifat === '' || $this->rationale === '') {
            throw new InvalidArgumentException('KlasifikasiSuggestion tidak boleh memiliki field wajib yang kosong.');
        }
        if (! in_array($this->source, ['ai', 'deterministic'], true)) {
            throw new InvalidArgumentException("Source tidak valid: {$this->source}");
        }
    }

    /**
     * @param  array<string, mixed>  $raw
     * @param  list<string>  $allowedCodes
     * @param  list<string>  $allowedUnits
     * @param  list<string>  $allowedJenis
     * @param  list<string>  $allowedSifat
     * @param  array<string, string>  $uraianByCode
     */
    public static function fromStrictAiPayload(
        array $raw,
        array $allowedCodes,
        array $allowedUnits,
        array $allowedJenis,
        array $allowedSifat,
        array $uraianByCode,
        ?string $pembuatUnitOverride = null,
        ?string $jenisHint = null,
    ): self {
        foreach (['kode_klasifikasi', 'kode_unit', 'jenis', 'sifat', 'rationale'] as $requiredKey) {
            if (! array_key_exists($requiredKey, $raw) || ! is_string($raw[$requiredKey]) || trim($raw[$requiredKey]) === '') {
                throw new InvalidArgumentException("Output AI tidak lengkap: field '{$requiredKey}' hilang atau bukan string valid.");
            }
        }

        $code = strtoupper(trim($raw['kode_klasifikasi']));
        if (! in_array($code, $allowedCodes, true)) {
            throw new InvalidArgumentException("Output AI di luar daftar kode klasifikasi resmi: '{$code}'.");
        }

        $unit = trim($raw['kode_unit']);
        if (! in_array($unit, $allowedUnits, true)) {
            throw new InvalidArgumentException("Output AI di luar daftar kode unit satker: '{$unit}'.");
        }
        if ($pembuatUnitOverride !== null && in_array($pembuatUnitOverride, $allowedUnits, true)) {
            $unit = $pembuatUnitOverride;
        }

        $jenis = $jenisHint !== null && $jenisHint !== '' ? $jenisHint : trim($raw['jenis']);
        if (! in_array($jenis, $allowedJenis, true)) {
            throw new InvalidArgumentException("Output AI di luar daftar jenis register resmi: '{$jenis}'.");
        }

        $sifat = strtoupper(trim($raw['sifat']));
        if (! in_array($sifat, $allowedSifat, true)) {
            throw new InvalidArgumentException("Output AI di luar daftar sifat naskah resmi: '{$sifat}'.");
        }

        $rationale = trim($raw['rationale']);
        $uraian = $uraianByCode[$code] ?? $code;

        return new self(
            kodeKlasifikasi: $code,
            uraianKlasifikasi: $uraian,
            kodeUnit: $unit,
            jenis: $jenis,
            sifat: $sifat,
            rationale: $rationale,
            source: 'ai',
        );
    }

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
    public function toArray(): array
    {
        return [
            'kode_klasifikasi' => $this->kodeKlasifikasi,
            'uraian_klasifikasi' => $this->uraianKlasifikasi,
            'kode_unit' => $this->kodeUnit,
            'jenis' => $this->jenis,
            'sifat' => $this->sifat,
            'rationale' => $this->rationale,
            'source' => $this->source,
        ];
    }
}
