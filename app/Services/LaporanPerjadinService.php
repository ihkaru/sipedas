<?php

namespace App\Services;

use App\Models\LaporanPerjadin;
use App\Models\Pengaturan;
use App\Models\Penugasan;
use App\Models\PresetRutePerjadin;
use App\Supports\Constants;
use App\Supports\TanggalMerah;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LaporanPerjadinService
{
    public function __construct(
        protected AIService $aiService
    ) {}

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
                'moda_transportasi' => $hasil['moda_transportasi'] ?? $identitas['moda_transportasi'],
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

        $hasTabel = ! empty($payload['tabel_kegiatan']) && is_array($payload['tabel_kegiatan']);
        $hasSingleUraian = ! empty($payload['uraian_kegiatan']) || ! empty($payload['uraian']);
        $hasHarian = ! empty($payload['harian']) || ! empty($payload['items']);
        $hasPeriodik = ! empty($payload['periodik']) && is_array($payload['periodik']);
        $existing = $penugasan->laporanPerjadin;

        if (! $hasTabel && ! $hasSingleUraian && ! $hasHarian && ! $hasPeriodik && $existing === null) {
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
                $errors[] = 'Pengajuan pencairan melewati batas 1 bulan (' . $deadlineEval['batas_pengajuan_at'] . '). Field alasan_keterlambatan wajib diisi untuk penerbitan SPTJM.';
            }
        }

        $normalizedPreview = null;
        if (empty($errors)) {
            $normalized = $this->normalizePayloadWithoutSideEffects($penugasan, $identitas, $payload);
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
            'warnings' => $warnings,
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
    public function upsert(Penugasan $penugasan, array $payload, array $uploadedFiles = []): array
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

        $identitas = $this->buildIdentityContext($penugasan);
        $useAi = filter_var($payload['use_ai'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $aiUsed = false;
        $aiError = null;

        $normalized = $this->normalizePayloadWithoutSideEffects($penugasan, $identitas, $payload);

        if ($useAi && empty($payload['tabel_kegiatan'])) {
            [$aiResult, $aiUsed, $aiError] = $this->tryAiPolish(
                $identitas,
                $normalized['isi_kegiatan'],
                $normalized['hasil_kegiatan']
            );
            if ($aiResult !== null) {
                $normalized['hasil_kegiatan'] = array_merge($normalized['hasil_kegiatan'], $aiResult);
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
        $statusDispensasi = (string) ($payload['status_dispensasi'] ?? $existing->status_dispensasi ?? ($isTerlambat && $submitPencairan ? LaporanPerjadin::DISPENSASI_MENUNGGU_PPK : LaporanPerjadin::DISPENSASI_NONE));

        /** @var LaporanPerjadin $laporan */
        $laporan = DB::transaction(function () use ($penugasan, $normalized, $storedPhotoPaths, $deadlineDate, $diajukanAt, $isTerlambat, $alasanTerlambat, $statusDispensasi): LaporanPerjadin {
            return LaporanPerjadin::updateOrCreate(
                ['penugasan_id' => $penugasan->id],
                [
                    'tanggal_laporan' => $normalized['tanggal_laporan'],
                    'batas_pengajuan_at' => $deadlineDate?->toDateString(),
                    'diajukan_pencairan_at' => $diajukanAt,
                    'is_terlambat' => $isTerlambat,
                    'alasan_keterlambatan' => $alasanTerlambat,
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
        ];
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
            'moda' => $hasil['moda_transportasi'] ?? $identitas['moda_transportasi'],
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
            'no_st' => $noSt,
            'no_spd' => $noSpd,
            'tanggal_st' => $tglStFormatted,
            'dasar_pelaksanaan' => $noSt
                ? "Surat Tugas Nomor {$noSt} tanggal {$tglStFormatted}"
                : ($kegiatan->nama ?? 'Surat Tugas Perjalanan Dinas'),
            'moda_transportasi' => $penugasan->transportasi ?: 'Kendaraan Pribadi',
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
            'moda_transportasi' => (string) ($payload['moda_transportasi'] ?? $payload['hasil_kegiatan']['moda_transportasi'] ?? $existingHasil['moda_transportasi'] ?? $identitas['moda_transportasi']),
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
     * @return array{0: array<string, mixed>|null, 1: bool, 2: string|null}
     */
    protected function tryAiPolish(array $identitas, array $isi, array $hasil): array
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
                $aiResponse = $this->aiService->generatePeriodicStructuredReport([
                    'cakupan_wilayah' => $pData['cakupan_wilayah'] ?? $hasil['daerah_dikunjungi'],
                    'uraian_draft' => $pData['uraian_draft'] ?? $pData['summary'] ?? '',
                    'kendala' => $pData['kendala'] ?? $pData['masalah'] ?? '',
                    'koordinat' => $pData['koordinat'] ?? '-',
                ], $metaContext);

                return [$aiResponse, true, null];
            }

            $aiResponse = $this->aiService->generateStructuredReport([
                'items' => $isi['items'] ?? [],
                'tabel_kegiatan_draft' => $hasil['tabel_kegiatan'] ?? [],
            ], $metaContext);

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
        $fallbackDate = $penugasan->tgl_mulai_tugas ? Carbon::parse($penugasan->tgl_mulai_tugas)->format('Y-m-d') : now()->format('Y-m-d');

        $details = [];
        foreach ($fotoPaths as $idx => $path) {
            $cleanPath = $this->sanitizeStoragePath((string) $path) ?? (string) $path;
            $itemCtx = is_array($items[$idx] ?? ($items[0] ?? null)) ? ($items[$idx] ?? $items[0]) : [];
            $tabelCtx = is_array($tabel[$idx] ?? ($tabel[0] ?? null)) ? ($tabel[$idx] ?? $tabel[0]) : [];

            $kecName = (string) ($itemCtx['kecamatan'] ?? $wilayahTugas);
            $dateStr = (string) ($itemCtx['tanggal'] ?? $tabelCtx['tanggal'] ?? $fallbackDate);
            try {
                $dateFormatted = Carbon::parse($dateStr)->locale('id')->translatedFormat('d F Y');
            } catch (\Throwable) {
                $dateFormatted = $dateStr;
            }

            $spotTitle = (string) ($itemCtx['desa'] ?? $itemCtx['lokasi'] ?? '');
            $uraian = (string) ($tabelCtx['uraian_kegiatan'] ?? $itemCtx['rencana_kegiatan'] ?? '');
            $caption = PresetRutePerjadin::formatCleanPhotoCaption($spotTitle, $uraian, $kecName, $dateFormatted);
            $address = PresetRutePerjadin::getResolvedAddressForSpot($kecName, $spotTitle);
            $coordinate = PresetRutePerjadin::getResolvedCoordinateForSpot($kecName, null, $spotTitle);

            $src = asset('storage/'.$cleanPath);
            if ($asPdfDataUri && Storage::disk('public')->exists($cleanPath)) {
                $absPath = Storage::disk('public')->path($cleanPath);
                $mime = mime_content_type($absPath) ?: 'image/jpeg';
                $raw = file_get_contents($absPath);
                if ($raw !== false) {
                    $src = 'data:'.$mime.';base64,'.base64_encode($raw);
                }
            }

            $details[] = [
                'index' => $idx + 1,
                'path' => $cleanPath,
                'url' => asset('storage/'.$cleanPath),
                'src' => $src,
                'caption' => $caption,
                'address' => $address,
                'coordinate' => $coordinate,
                'date_label' => $dateFormatted,
            ];
        }

        return $details;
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
