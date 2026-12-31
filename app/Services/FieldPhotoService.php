<?php

namespace App\Services;

use App\Models\FieldPhoto;
use App\Models\LaporanPerjadin;
use App\Models\Penugasan;
use App\Models\User;
use Aws\S3\S3Client;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use League\Flysystem\AwsS3V3\AwsS3V3Adapter;
use League\Flysystem\PathPrefixer;

class FieldPhotoService
{
    public function __construct(
        protected PerjadinDeadlineService $deadlineService
    ) {}

    private function parseToAppTimezone(string $raw): Carbon
    {
        $tz = (string) config('app.timezone', 'Asia/Jakarta');

        return Carbon::parse($raw, $tz)->setTimezone($tz);
    }

    private function formatIsoInAppTimezone(?Carbon $value): ?string
    {
        if (! $value) {
            return null;
        }
        $tz = (string) config('app.timezone', 'Asia/Jakarta');

        return $value->copy()->setTimezone($tz)->toIso8601String();
    }

    /**
     * Unggah foto lapangan bebas-ST ke disk terkonfigurasi (S3 RustFS bucket dokterv / public fallback).
     * Idempoten berdasarkan client_uuid per pengguna.
     *
     * @param  array<string, mixed>  $data
     * @return array{photo: FieldPhoto, created: bool}
     */
    public function store(User $user, UploadedFile $file, array $data): array
    {
        $clientUuid = (string) $data['client_uuid'];
        $existing = FieldPhoto::where('client_uuid', $clientUuid)->first();

        if ($existing !== null) {
            if (! $this->isOwnedBy($existing, $user)) {
                throw new \DomainException('client_uuid sudah digunakan oleh pengguna lain.');
            }

            return ['photo' => $existing, 'created' => false];
        }

        $user->loadMissing('pegawai');
        $nip = $user->pegawai?->nip;
        $ownerFolder = $nip ?: ('user-'.$user->id);
        $disk = (string) config('pwa.field_photos_disk', 'public');
        $takenAtCarbon = $this->parseToAppTimezone((string) $data['effective_taken_at']);
        $ext = strtolower($file->getClientOriginalExtension() ?: $file->guessExtension() ?: 'jpg');
        if (! in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            $ext = 'jpg';
        }

        $dir = sprintf('field-photos/%s/%s/%s', $ownerFolder, $takenAtCarbon->format('Y'), $takenAtCarbon->format('m'));
        $filename = $clientUuid.'.'.$ext;
        $storageKey = $dir.'/'.$filename;

        $options = $disk === 's3' ? ['visibility' => 'private'] : [];
        $stored = Storage::disk($disk)->putFileAs($dir, $file, $filename, $options);
        if ($stored === false) {
            throw new \RuntimeException("Gagal menyimpan foto lapangan ke disk '{$disk}'.");
        }

        $realPath = $file->getRealPath();
        $sha256 = $realPath !== false ? (hash_file('sha256', $realPath) ?: null) : null;

        $coordSource = (string) $data['coord_source'];
        $timeSource = (string) $data['time_source'];
        $isManualOverride = filter_var($data['is_manual_override'] ?? false, FILTER_VALIDATE_BOOLEAN)
            || $coordSource === FieldPhoto::SOURCE_MANUAL_ADJUSTED
            || $timeSource === FieldPhoto::SOURCE_MANUAL_ADJUSTED;

        $photo = FieldPhoto::create([
            'user_id' => $user->id,
            'nip' => $nip,
            'client_uuid' => $clientUuid,
            'status' => FieldPhoto::STATUS_UNLINKED,
            'storage_disk' => $disk,
            'storage_key' => $storageKey,
            'mime_type' => $file->getClientMimeType() ?: $file->getMimeType(),
            'size_bytes' => (int) ($file->getSize() ?: 0),
            'sha256' => $sha256,
            'captured_at' => ! empty($data['captured_at']) ? $this->parseToAppTimezone((string) $data['captured_at']) : $takenAtCarbon,
            'device_latitude' => isset($data['device_latitude']) && $data['device_latitude'] !== '' ? (float) $data['device_latitude'] : null,
            'device_longitude' => isset($data['device_longitude']) && $data['device_longitude'] !== '' ? (float) $data['device_longitude'] : null,
            'accuracy_m' => isset($data['accuracy_m']) && $data['accuracy_m'] !== '' ? (float) $data['accuracy_m'] : null,
            'effective_taken_at' => $takenAtCarbon,
            'effective_latitude' => isset($data['effective_latitude']) && $data['effective_latitude'] !== '' ? (float) $data['effective_latitude'] : null,
            'effective_longitude' => isset($data['effective_longitude']) && $data['effective_longitude'] !== '' ? (float) $data['effective_longitude'] : null,
            'alamat_terdeteksi' => isset($data['alamat_terdeteksi']) ? trim((string) $data['alamat_terdeteksi']) ?: null : null,
            'catatan' => isset($data['catatan']) ? trim((string) $data['catatan']) ?: null : null,
            'coord_source' => $coordSource,
            'time_source' => $timeSource,
            'is_manual_override' => $isManualOverride,
        ]);

        return ['photo' => $photo, 'created' => true];
    }

    /**
     * Perbarui metadata efektif foto tanpa pernah menimpa snapshot asal perangkat/EXIF.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateMetadata(FieldPhoto $photo, array $data): FieldPhoto
    {
        $coordSource = (string) ($data['coord_source'] ?? $photo->coord_source);
        $timeSource = (string) ($data['time_source'] ?? $photo->time_source);

        $updates = [
            'coord_source' => $coordSource,
            'time_source' => $timeSource,
        ];

        if (array_key_exists('effective_taken_at', $data) && $data['effective_taken_at'] !== null) {
            $updates['effective_taken_at'] = $this->parseToAppTimezone((string) $data['effective_taken_at']);
        }
        if (array_key_exists('effective_latitude', $data)) {
            $updates['effective_latitude'] = $data['effective_latitude'] !== null && $data['effective_latitude'] !== '' ? (float) $data['effective_latitude'] : null;
        }
        if (array_key_exists('effective_longitude', $data)) {
            $updates['effective_longitude'] = $data['effective_longitude'] !== null && $data['effective_longitude'] !== '' ? (float) $data['effective_longitude'] : null;
        }
        if (array_key_exists('alamat_terdeteksi', $data)) {
            $updates['alamat_terdeteksi'] = $data['alamat_terdeteksi'] !== null ? (trim((string) $data['alamat_terdeteksi']) ?: null) : null;
        }
        if (array_key_exists('catatan', $data)) {
            $updates['catatan'] = $data['catatan'] !== null ? (trim((string) $data['catatan']) ?: null) : null;
        }

        $updates['is_manual_override'] = $photo->is_manual_override
            || filter_var($data['is_manual_override'] ?? false, FILTER_VALIDATE_BOOLEAN)
            || $coordSource === FieldPhoto::SOURCE_MANUAL_ADJUSTED
            || $timeSource === FieldPhoto::SOURCE_MANUAL_ADJUSTED;

        $photo->update($updates);
        $photo->refresh();

        if ($photo->status === FieldPhoto::STATUS_LINKED && $photo->penugasan_id !== null) {
            $penugasan = Penugasan::with('laporanPerjadin')->find($photo->penugasan_id);
            if ($penugasan?->laporanPerjadin) {
                $this->syncPhotoMetadataIntoLaporan($photo, $penugasan->laporanPerjadin, null);
            }
        }

        return $photo;
    }

    /**
     * Hubungkan satu foto lapangan ke Penugasan & lampirkan ke laporan_perjadins (zero copy!).
     */
    public function link(FieldPhoto $photo, Penugasan $penugasan, ?string $tanggalOverride = null): FieldPhoto
    {
        return DB::transaction(function () use ($photo, $penugasan, $tanggalOverride): FieldPhoto {
            if ($photo->penugasan_id !== null && $photo->penugasan_id !== $penugasan->id) {
                $this->detachFromLaporan($photo);
            }

            $existingLaporan = LaporanPerjadin::where('penugasan_id', $penugasan->id)->first();
            $deadlineDate = $existingLaporan->batas_pengajuan_at ?? $this->deadlineService->calculateDeadline($penugasan);
            $effectiveDate = $tanggalOverride
                ? Carbon::parse($tanggalOverride)->toDateString()
                : $photo->effective_taken_at->copy()->timezone('Asia/Jakarta')->toDateString();

            $fotos = is_array($existingLaporan?->foto_dokumentasi) ? array_values($existingLaporan->foto_dokumentasi) : [];
            if (! in_array($photo->storage_key, $fotos, true)) {
                $fotos[] = $photo->storage_key;
            }

            $isi = is_array($existingLaporan?->isi_kegiatan) ? $existingLaporan->isi_kegiatan : ['mode_laporan' => 'harian', 'items' => []];
            if (($isi['mode_laporan'] ?? 'harian') === 'harian' && (! isset($isi['items']) || ! is_array($isi['items']))) {
                $isi['items'] = [];
            }
            if (! isset($isi['foto_metadata']) || ! is_array($isi['foto_metadata'])) {
                $isi['foto_metadata'] = [];
            }
            $isi['foto_metadata'][$photo->storage_key] = $this->buildLaporanMetaEntry($photo, $effectiveDate);

            $defaultTanggalLaporan = $existingLaporan?->tanggal_laporan?->format('Y-m-d')
                ?? ($penugasan->tgl_akhir_tugas ? Carbon::parse($penugasan->tgl_akhir_tugas)->toDateString() : now()->toDateString());

            LaporanPerjadin::updateOrCreate(
                ['penugasan_id' => $penugasan->id],
                [
                    'tanggal_laporan' => $defaultTanggalLaporan,
                    'batas_pengajuan_at' => $deadlineDate?->toDateString(),
                    'status_dispensasi' => ($existingLaporan?->status_dispensasi ?: null) ?? LaporanPerjadin::DISPENSASI_NONE,
                    'isi_kegiatan' => $isi,
                    'foto_dokumentasi' => $fotos,
                ]
            );

            $photo->update([
                'status' => FieldPhoto::STATUS_LINKED,
                'penugasan_id' => $penugasan->id,
                'linked_at' => now(),
            ]);

            return $photo->refresh();
        });
    }

    /**
     * Hubungkan banyak foto sekaligus dalam satu transaksi atomik.
     *
     * @param  Collection<int, FieldPhoto>  $photos
     * @return Collection<int, FieldPhoto>
     */
    public function linkBatch(Collection $photos, Penugasan $penugasan, ?string $tanggalOverride = null): Collection
    {
        return DB::transaction(function () use ($photos, $penugasan, $tanggalOverride): Collection {
            return $photos->map(fn (FieldPhoto $photo): FieldPhoto => $this->link($photo, $penugasan, $tanggalOverride))->values();
        });
    }

    /**
     * Lepas foto dari Penugasan kembali ke inbox UNLINKED (objek S3 tetap aman).
     */
    public function unlink(FieldPhoto $photo): FieldPhoto
    {
        return DB::transaction(function () use ($photo): FieldPhoto {
            if ($photo->penugasan_id !== null) {
                $this->detachFromLaporan($photo);
            }

            $photo->update([
                'status' => FieldPhoto::STATUS_UNLINKED,
                'penugasan_id' => null,
                'linked_at' => null,
            ]);

            return $photo->refresh();
        });
    }

    /**
     * Hapus foto dari DB, lepaskan dari laporan jika terhubung, lalu hapus objek dari disk penyimpanan.
     */
    public function delete(FieldPhoto $photo): void
    {
        $disk = $photo->storage_disk;
        $key = $photo->storage_key;

        DB::transaction(function () use ($photo): void {
            if ($photo->penugasan_id !== null) {
                $this->detachFromLaporan($photo);
            }
            $photo->delete();
        });

        try {
            if ($key !== '') {
                Storage::disk($disk)->delete($key);
            }
        } catch (\Throwable) {
            // Hindari kegagalan response jika objek sudah terhapus manual di S3
        }
    }

    /**
     * Hapus banyak foto sekaligus dalam 1 transaksi DB + 1 request S3 DeleteObjects per disk
     * (menghindari N+1 HTTP HEAD/DELETE ke RustFS s3-core).
     *
     * @param  Collection<int, FieldPhoto>  $photos
     */
    public function deleteMany(Collection $photos): int
    {
        if ($photos->isEmpty()) {
            return 0;
        }

        $ids = $photos->pluck('id')->filter()->values()->all();
        $keysByDisk = [];
        foreach ($photos as $photo) {
            if ($photo->storage_key !== '') {
                $keysByDisk[$photo->storage_disk][] = $photo->storage_key;
            }
        }

        $deletedCount = DB::transaction(function () use ($photos, $ids): int {
            $linkedByPenugasan = $photos
                ->filter(static fn (FieldPhoto $p): bool => $p->penugasan_id !== null)
                ->groupBy('penugasan_id');

            foreach ($linkedByPenugasan as $penugasanId => $group) {
                $keysToRemove = $group->pluck('storage_key')->all();
                $this->detachKeysFromLaporan((int) $penugasanId, $keysToRemove);
            }

            return FieldPhoto::whereIn('id', $ids)->delete();
        });

        foreach ($keysByDisk as $diskName => $keys) {
            $this->deleteStorageKeysBatch((string) $diskName, array_values(array_unique($keys)));
        }

        return $deletedCount;
    }

    /**
     * @param  array<int, string>  $keys
     */
    protected function deleteStorageKeysBatch(string $diskName, array $keys): void
    {
        if ($keys === []) {
            return;
        }

        $disk = Storage::disk($diskName);
        if ($disk instanceof FilesystemAdapter) {
            $adapter = $disk->getAdapter();
            if ($adapter instanceof AwsS3V3Adapter) {
                try {
                    $ref = new \ReflectionObject($adapter);
                    $clientProp = $ref->getProperty('client');
                    $clientProp->setAccessible(true);
                    $client = $clientProp->getValue($adapter);

                    $bucketProp = $ref->getProperty('bucket');
                    $bucketProp->setAccessible(true);
                    $bucket = $bucketProp->getValue($adapter);

                    $prefixerProp = $ref->getProperty('prefixer');
                    $prefixerProp->setAccessible(true);
                    $prefixer = $prefixerProp->getValue($adapter);

                    if ($client instanceof S3Client && is_string($bucket) && $bucket !== '') {
                        foreach (array_chunk($keys, 1000) as $chunk) {
                            $objects = array_map(
                                static fn (string $k): array => [
                                    'Key' => $prefixer instanceof PathPrefixer ? $prefixer->prefixPath($k) : $k,
                                ],
                                $chunk
                            );
                            $client->deleteObjects([
                                'Bucket' => $bucket,
                                'Delete' => [
                                    'Objects' => $objects,
                                    'Quiet' => true,
                                ],
                            ]);
                        }

                        return;
                    }
                } catch (\Throwable) {
                    // Fallback ke delete Flysystem standar bila endpoint/IAM tidak mendukung DeleteObjects
                }
            }
        }

        try {
            $disk->delete($keys);
        } catch (\Throwable) {
            // Hindari kegagalan response jika sebagian objek sudah terhapus manual di S3
        }
    }

    public function isOwnedBy(FieldPhoto $photo, User $user): bool
    {
        if ($photo->user_id !== null && $photo->user_id === $user->id) {
            return true;
        }
        $user->loadMissing('pegawai');
        $nip = $user->pegawai?->nip;

        return ! empty($nip) && $photo->nip === $nip;
    }

    public function makePreviewUrl(FieldPhoto $photo): string
    {
        $ttlMinutes = max((int) config('pwa.field_photos_preview_ttl_minutes', 120), 5);

        return URL::temporarySignedRoute(
            'media.field-photo',
            now()->addMinutes($ttlMinutes),
            [
                'fieldPhoto' => $photo->id,
                'filename' => basename($photo->storage_key),
            ]
        );
    }

    /**
     * @param  Collection<int, Penugasan>|null  $candidatePenugasans
     * @return array<string, mixed>
     */
    public function serialize(FieldPhoto $photo, ?Collection $candidatePenugasans = null): array
    {
        $suggestions = $candidatePenugasans !== null
            ? $this->matchSuggestedPenugasans($photo, $candidatePenugasans)
            : [];

        $fiscalService = app(FiscalYearScopeService::class);
        $fiscalYear = $fiscalService->fiscalYearForDate($photo->effective_taken_at);

        return [
            'id' => $photo->id,
            'client_uuid' => $photo->client_uuid,
            'status' => $photo->status,
            'fiscal_year' => $fiscalYear,
            'is_archived' => $photo->status === FieldPhoto::STATUS_ARCHIVED || $fiscalService->isArchivedYear($fiscalYear),
            'penugasan_id' => $photo->penugasan_id,
            'storage_disk' => $photo->storage_disk,
            'storage_key' => $photo->storage_key,
            'preview_url' => $this->makePreviewUrl($photo),
            'mime_type' => $photo->mime_type,
            'size_bytes' => $photo->size_bytes,
            'sha256' => $photo->sha256,
            'captured_at' => $this->formatIsoInAppTimezone($photo->captured_at),
            'device_latitude' => $photo->device_latitude,
            'device_longitude' => $photo->device_longitude,
            'accuracy_m' => $photo->accuracy_m,
            'effective_taken_at' => $this->formatIsoInAppTimezone($photo->effective_taken_at),
            'effective_latitude' => $photo->effective_latitude,
            'effective_longitude' => $photo->effective_longitude,
            'coord_source' => $photo->coord_source,
            'time_source' => $photo->time_source,
            'is_manual_override' => $photo->is_manual_override,
            'alamat_terdeteksi' => $photo->alamat_terdeteksi,
            'catatan' => $photo->catatan,
            'linked_at' => $this->formatIsoInAppTimezone($photo->linked_at),
            'suggested_penugasans' => $suggestions,
            'created_at' => $this->formatIsoInAppTimezone($photo->created_at),
        ];
    }

    /**
     * Muat kandidat Penugasan milik user sekali saja untuk mencegah N+1 saat serialisasi list.
     *
     * @return Collection<int, Penugasan>
     */
    public function loadCandidatePenugasansForUser(User $user, ?int $tahun = null): Collection
    {
        $user->loadMissing('pegawai');
        $nip = $user->pegawai?->nip;
        if (empty($nip)) {
            return collect();
        }

        $query = Penugasan::query()
            ->with(['kegiatan', 'suratTugas', 'tujuanSuratTugas'])
            ->where('nip', $nip)
            ->orderByDesc('tgl_mulai_tugas')
            ->limit(60);

        if ($tahun !== null) {
            app(FiscalYearScopeService::class)->applyPenugasanYearScope($query, $tahun);
        }

        return $query->get();
    }

    /**
     * @param  Collection<int, Penugasan>  $candidates
     * @return array<int, array<string, mixed>>
     */
    protected function matchSuggestedPenugasans(FieldPhoto $photo, Collection $candidates): array
    {
        $photoDate = $photo->effective_taken_at->copy()->timezone('Asia/Jakarta')->toDateString();
        $photoAddr = Str::lower((string) ($photo->alamat_terdeteksi ?? ''));

        $scored = [];
        foreach ($candidates as $p) {
            if (! $p->tgl_mulai_tugas) {
                continue;
            }
            $start = Carbon::parse($p->tgl_mulai_tugas)->toDateString();
            $end = Carbon::parse($p->tgl_akhir_tugas ?: $p->tgl_mulai_tugas)->toDateString();

            if ($photoDate < $start || $photoDate > $end) {
                continue;
            }

            $wilayah = $p->nama_tempat_tujuan ?? '';
            if ($wilayah === '' && $p->relationLoaded('tujuanSuratTugas')) {
                $wilayah = $p->tujuanSuratTugas->pluck('nama_tempat_tujuan')->filter()->implode(', ');
            }

            $score = 10;
            if ($photoAddr !== '' && $wilayah !== '' && Str::contains($photoAddr, Str::lower(trim($wilayah)))) {
                $score += 5;
            }

            $scored[] = [
                'score' => $score,
                'item' => [
                    'penugasan_id' => $p->id,
                    'kegiatan_nama' => $p->kegiatan->nama ?? '-',
                    'no_st' => $p->suratTugas->nomor_surat_tugas ?? null,
                    'wilayah_tugas' => $wilayah !== '' ? $wilayah : null,
                    'tgl_mulai_tugas' => $start,
                    'tgl_akhir_tugas' => $end,
                ],
            ];
        }

        usort($scored, static fn (array $a, array $b): int => $b['score'] <=> $a['score']);

        return array_slice(array_column($scored, 'item'), 0, 5);
    }

    /**
     * @return array<string, mixed>
     */
    protected function buildLaporanMetaEntry(FieldPhoto $photo, string $effectiveDate): array
    {
        $lat = $photo->effective_latitude;
        $lng = $photo->effective_longitude;
        $koordinat = ($lat !== null && $lng !== null) ? "{$lat}, {$lng}" : null;

        return [
            'field_photo_id' => $photo->id,
            'storage_disk' => $photo->storage_disk,
            'taken_at' => $photo->effective_taken_at->toIso8601String(),
            'captured_at' => $photo->captured_at?->toIso8601String(),
            'latitude' => $lat,
            'longitude' => $lng,
            'koordinat' => $koordinat,
            'lokasi_label' => $photo->alamat_terdeteksi,
            'tanggal' => $effectiveDate,
            'catatan' => $photo->catatan,
            'coord_source' => $photo->coord_source,
            'time_source' => $photo->time_source,
            'is_manual_override' => $photo->is_manual_override,
        ];
    }

    protected function syncPhotoMetadataIntoLaporan(FieldPhoto $photo, LaporanPerjadin $laporan, ?string $tanggalOverride): void
    {
        $isi = is_array($laporan->isi_kegiatan) ? $laporan->isi_kegiatan : ['mode_laporan' => 'harian'];
        if (! isset($isi['foto_metadata']) || ! is_array($isi['foto_metadata'])) {
            $isi['foto_metadata'] = [];
        }
        $existingDate = $isi['foto_metadata'][$photo->storage_key]['tanggal'] ?? null;
        $effectiveDate = $tanggalOverride
            ?: ($existingDate ? (string) $existingDate : $photo->effective_taken_at->copy()->timezone('Asia/Jakarta')->toDateString());

        $isi['foto_metadata'][$photo->storage_key] = $this->buildLaporanMetaEntry($photo, $effectiveDate);
        $laporan->update(['isi_kegiatan' => $isi]);
    }

    protected function detachFromLaporan(FieldPhoto $photo): void
    {
        $this->detachKeysFromLaporan((int) $photo->penugasan_id, [$photo->storage_key]);
    }

    /**
     * @param  array<int, string>  $keys
     */
    protected function detachKeysFromLaporan(int $penugasanId, array $keys): void
    {
        $laporan = LaporanPerjadin::where('penugasan_id', $penugasanId)->first();
        if (! $laporan || $keys === []) {
            return;
        }

        $keySet = array_flip($keys);
        $fotos = is_array($laporan->foto_dokumentasi)
            ? array_values(array_filter(
                $laporan->foto_dokumentasi,
                static fn ($p): bool => ! isset($keySet[(string) $p])
            ))
            : [];

        $isi = is_array($laporan->isi_kegiatan) ? $laporan->isi_kegiatan : [];
        if (isset($isi['foto_metadata']) && is_array($isi['foto_metadata'])) {
            foreach ($keys as $k) {
                unset($isi['foto_metadata'][$k]);
            }
        }

        $laporan->update([
            'foto_dokumentasi' => $fotos,
            'isi_kegiatan' => $isi,
        ]);
    }
}
