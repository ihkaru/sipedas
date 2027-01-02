<?php

namespace App\Filament\Resources\KegiatanResource\Pages;

use App\Filament\Resources\KegiatanResource;
use App\Models\Kegiatan;
use App\Supports\Constants;
use Filament\Actions\Action;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Carbon;

class CreateKegiatan extends CreateRecord
{
    protected static string $resource = KegiatanResource::class;

    public bool $shouldOpenStAfterCreate = false;

    protected function afterFill(): void
    {
        $prefill = [];
        $manmitId = request()->query('kegiatan_manmit_id');
        if (is_string($manmitId) && trim($manmitId) !== '') {
            $prefill['kegiatan_manmit_id'] = trim($manmitId);
        }

        $hasTranslok = request()->query('has_translok');
        if ($hasTranslok !== null && $hasTranslok !== '') {
            $prefill['has_translok'] = filter_var($hasTranslok, FILTER_VALIDATE_BOOL) ? '1' : '0';
        }

        $nama = request()->query('nama');
        if (is_string($nama) && trim($nama) !== '') {
            $prefill['nama'] = trim($nama);
        }

        $jenisSt = request()->query('jenis_surat_tugas_default');
        if (is_string($jenisSt) && trim($jenisSt) !== '' && array_key_exists(trim($jenisSt), Constants::JENIS_SURAT_TUGAS_OPTIONS)) {
            $prefill['jenis_surat_tugas_default'] = trim($jenisSt);
        }

        $levelLokasi = request()->query('level_lokasi_pegawai');
        if (is_string($levelLokasi) && trim($levelLokasi) !== '' && array_key_exists(trim($levelLokasi), KegiatanResource::levelLokasiPegawaiOptions())) {
            $prefill['level_lokasi_pegawai'] = trim($levelLokasi);
        }

        foreach (['tgl_awal_perjadin', 'tgl_akhir_perjadin'] as $dateKey) {
            $rawDate = request()->query($dateKey);
            if (is_string($rawDate) && preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($rawDate)) === 1) {
                try {
                    $prefill[$dateKey] = Carbon::createFromFormat('Y-m-d', trim($rawDate))->toDateString();
                } catch (\Throwable) {
                    // Abaikaan tanggal tidak valid dari query string.
                }
            }
        }

        if ($prefill !== []) {
            $this->form->fill(array_merge($this->data ?? [], $prefill));
        }
    }

    /**
     * Split action wireflow: Create & Issue langsung ke modal ST untuk kegiatan tanpa translok (mis. INDA Non-SPPD).
     *
     * @return array<Action>
     */
    protected function getFormActions(): array
    {
        return [
            $this->getCreateFormAction(),
            Action::make('createAndIssueSt')
                ->label('Simpan & Buat ST')
                ->icon('heroicon-o-document-plus')
                ->color('success')
                ->visible(fn (): bool => (string) ($this->data['has_translok'] ?? '') === '0')
                ->action('createAndIssueSt'),
            ...($this->canCreateAnother() ? [$this->getCreateAnotherFormAction()] : []),
            $this->getCancelFormAction(),
        ];
    }

    public function createAndIssueSt(): void
    {
        $this->shouldOpenStAfterCreate = true;
        try {
            $this->create();
        } finally {
            $this->shouldOpenStAfterCreate = false;
        }
    }

    protected function getRedirectUrl(): string
    {
        if ($this->shouldOpenStAfterCreate) {
            return static::getResource()::getUrl('edit', [
                'record' => $this->getRecord(),
                'buat_st' => 1,
            ]);
        }

        return parent::getRedirectUrl();
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['id'] = Kegiatan::generateUniqueSlug((string) ($data['nama'] ?? 'kegiatan'));

        if (($data['has_translok'] ?? null) === false) {
            $data['level_lokasi_pegawai'] = null;
            $data['enforce_kuota_translok'] = false;
        }

        return $data;
    }
}
