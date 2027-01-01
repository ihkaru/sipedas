<?php

namespace App\Models;

use App\Models\AlokasiTranslok;
use App\Services\SuratTugas\SuratTugasNotificationService;
use App\Services\SuratTugas\SuratTugasService;
use App\Services\SuratTugas\SuratTugasValidationService;
use App\Services\SuratTugas\TranslokQuotaService;
use App\Supports\Constants;
use App\Supports\TanggalMerah;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Filament\Notifications\Notification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * @property int $id
 * @property string|null $nip
 * @property string|null $id_sobat
 * @property int|null $kegiatan_id
 * @property int|null $surat_tugas_id
 * @property int|null $surat_perjadin_id
 * @property string|null $plh_id
 * @property string|null $tgl_pengajuan_tugas
 * @property string|null $tgl_mulai_tugas
 * @property string|null $tgl_akhir_tugas
 * @property string|null $jenis_surat_tugas
 * @property string|null $transportasi
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read bool $is_mitra
 * @property-read bool $is_magang
 * @property-read string $label_identitas
 * @property-read string|null $jenis_surat
 * @property-read string $jenis_transportasi
 * @property-read int $lama_perjadin
 * @property-read string|null $jenis_perjadin
 * @property-read string|null $tujuan_penugasan
 * @property-read string|null $tertugas
 * @property-read string $jenis_petugas
 * @property-read string $tgl_perjadin
 * @property-read NomorSurat|null $suratTugas
 * @property-read NomorSurat|null $suratPerjadin
 * @property-read Pegawai|null $pegawai
 * @property-read Pegawai|null $pengaju
 * @property-read Mitra|null $mitra
 * @property-read Pegawai|null $plh
 * @property-read RiwayatPengajuan|null $riwayatPengajuan
 * @property-read LaporanPerjadin|null $laporanPerjadin
 * @property-read Kegiatan|null $kegiatan
 */
class Penugasan extends Model
{
    use HasFactory;

    protected $guarded = [];

    public static Collection $masterSls;

    protected ?Pegawai $pegawaiPlh = null;

    protected ?Pegawai $plhSaatMulaiPerjalanan = null;

    protected function casts(): array
    {
        return [
            'plh_id' => 'string',
        ];
    }

    protected function pemberiPerintah(): Attribute
    {
        return Attribute::make(
            get: fn (mixed $value, array $attributes) => Plh::getApprover([$attributes['nip']], $attributes['tgl_pengajuan_tugas'], true),
        );
    }

    protected function penandaTanganHariPertama(): Attribute
    {
        return $this->pemberiPerintah();
    }

    protected function isMitra(): Attribute
    {
        return Attribute::make(
            get: fn (mixed $value, array $attributes) => (bool) ($attributes['id_sobat'] ?? null),
        );
    }

    protected function isMagang(): Attribute
    {
        return Attribute::make(
            get: fn (mixed $value, array $attributes) => $this->pegawai ? (bool) $this->pegawai->is_magang : false,
        );
    }

    protected function labelIdentitas(): Attribute
    {
        return Attribute::make(
            get: function (mixed $value, array $attributes) {
                if ($this->is_mitra) {
                    return 'ID Sobat';
                }
                if ($this->is_magang) {
                    return 'NIK';
                }

                return 'NIP';
            },
        );
    }

    protected function jenisSurat(): Attribute
    {
        return Attribute::make(
            get: fn (mixed $value, array $attributes) => Constants::JENIS_SURAT_TUGAS_OPTIONS[$attributes['jenis_surat_tugas'] ?? ''] ?? null,
        );
    }

    protected function jenisTransportasi(): Attribute
    {
        return Attribute::make(
            get: fn (mixed $value, array $attributes) => Constants::JENIS_TRANSPORTASI_OPTIONS[$attributes['transportasi'] ?? ''] ?? 'Kendaraan Pribadi',
        );
    }

    protected function lamaPerjadin(): Attribute
    {

        return Attribute::make(
            get: function (mixed $value, array $attributes) {
                return ((int) Carbon::parse($attributes['tgl_mulai_tugas'])->diffInDays(Carbon::parse($attributes['tgl_akhir_tugas']))) + 1;
            },
        );
    }

    protected function jenisPerjadin(): Attribute
    {
        return Attribute::make(
            get: function (mixed $value, array $attributes) {
                if (! $attributes['jenis_surat_tugas']) {
                    return null;
                }

                return Constants::JENIS_SURAT_TUGAS_OPTIONS[$attributes['jenis_surat_tugas']];
            },
        );
    }

    protected function tujuanPenugasan(): Attribute
    {
        $masterSls = self::$masterSls ??= MasterSls::get();

        return Attribute::make(get: function (mixed $value, array $attributes) use ($masterSls) {
            $tujuanSuratTugas = $this->tujuanSuratTugas;
            if (($attributes['level_tujuan_penugasan'] ?? null) == Constants::LEVEL_PENUGASAN_NAMA_TEMPAT) {
                $nama = $tujuanSuratTugas?->first()->nama_tempat_tujuan ?? $attributes['nama_tempat_tujuan'] ?? null;

                return $nama ? ucwords(strtolower($nama)) : '-';
            }

            return ($tujuanSuratTugas && $tujuanSuratTugas->isNotEmpty()) ? TujuanSuratTugas::combinerTujuan($tujuanSuratTugas, $masterSls) : '-';
        });
    }

    protected function tertugas(): Attribute
    {
        $tertugas = $this->pegawai?->nama ?? $this->mitra?->nama_1;

        return Attribute::make(get: function (mixed $value, array $attributes) use ($tertugas) {
            return $tertugas;
        });
    }

    protected function jenisPetugas(): Attribute
    {
        $jenisPetugas = $this->isMitra ? Constants::JABATAN_MITRA : Constants::JABATAN_PEGAWAI;

        return Attribute::make(get: function (mixed $value, array $attributes) use ($jenisPetugas) {
            return $jenisPetugas;
        });
    }

    protected function tglPerjadin(): Attribute
    {

        return Attribute::make(
            get: function (mixed $value, array $attributes) {
                if (Carbon::parse($attributes['tgl_mulai_tugas'])->toDateString() == Carbon::parse($attributes['tgl_akhir_tugas'])->toDateString()) {
                    return Carbon::parse($attributes['tgl_akhir_tugas'])->toDateString();
                }

                return Carbon::parse($attributes['tgl_mulai_tugas'])->toDateString().' - '.Carbon::parse($attributes['tgl_akhir_tugas'])->toDateString();
            },
        );
    }

    public function suratTugas(): BelongsTo
    {
        return $this->belongsTo(NomorSurat::class, 'surat_tugas_id', 'id');
    }

    public function suratPerjadin(): BelongsTo
    {
        return $this->belongsTo(NomorSurat::class, 'surat_perjadin_id', 'id');
    }

    public function pegawai(): BelongsTo
    {
        return $this->belongsTo(Pegawai::class, 'nip', 'nip');
    }

    public function pengaju(): BelongsTo
    {
        return $this->belongsTo(Pegawai::class, 'nip_pengaju', 'nip');
    }

    public function mitra(): BelongsTo
    {
        return $this->belongsTo(Mitra::class, 'id_sobat', 'id_sobat');
    }

    public function plhSesuai()
    {
        if ($this->pegawaiPlh) {
            return $this->pegawaiPlh;
        }
        $this->pegawaiPlh = Plh::getPlhAktif(Carbon::parse($this->tgl_pengajuan_tugas), returnPegawai: true);

        return $this->pegawaiPlh;
    }

    public function plhSaatMulaiPerjalanan()
    {
        if ($this->plhSaatMulaiPerjalanan) {
            return $this->plhSaatMulaiPerjalanan;
        }
        $this->plhSaatMulaiPerjalanan = Plh::getPlhAktif(Carbon::parse($this->tgl_mulai_tugas), returnPegawai: true);

        return $this->plhSaatMulaiPerjalanan;
    }

    public function plh(): BelongsTo
    {
        return $this->belongsTo(Pegawai::class, 'plh_id', 'nip');
    }

    public function riwayatPengajuan(): HasOne
    {
        return $this->hasOne(RiwayatPengajuan::class, 'penugasan_id', 'id');
    }

    public function laporanPerjadin(): HasOne
    {
        return $this->hasOne(LaporanPerjadin::class, 'penugasan_id', 'id');
    }

    /**
     * @return HasMany<JadwalTranslok, $this>
     */
    public function jadwalTransloks(): HasMany
    {
        return $this->hasMany(JadwalTranslok::class, 'penugasan_id', 'id');
    }

    public function kegiatan(): BelongsTo
    {
        return $this->belongsTo(Kegiatan::class, 'kegiatan_id', 'id');
    }

    /**
     * Pengajuan FP BOS yang memuat penugasan ini (mencegah duplikasi data ST).
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsToMany<\App\Models\Sipancong\Pengajuan, $this>
     */
    public function pengajuans(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(\App\Models\Sipancong\Pengajuan::class, 'sp_pengajuan_penugasan', 'penugasan_id', 'pengajuan_id')
            ->withTimestamps();
    }

    public function satuSurat(): HasMany
    {
        return $this->hasMany(Penugasan::class, 'surat_tugas_id', 'surat_tugas_id');
    }

    public function tujuanSuratTugas(): HasMany
    {
        return $this->hasMany(TujuanSuratTugas::class);
    }

    public function suratTugasBersamaDisetujui(?array $with = null)
    {
        $query = self::query();
        $surat_tugas_id = $this->surat_tugas_id;
        if (! $surat_tugas_id) {
            return collect([]);
        }
        if ($with) {
            $query = $query->with($with);
        }

        return $query->where('surat_tugas_id', $surat_tugas_id)->whereHas('riwayatPengajuan', function ($q) {
            return $q->where(function ($q) {
                $q->where('status', Constants::STATUS_PENGAJUAN_DISETUJUI)
                    ->orWhere('status', Constants::STATUS_PENGAJUAN_DICETAK)
                    ->orWhere('status', Constants::STATUS_PENGAJUAN_DIKUMPULKAN)
                    ->orWhere('status', Constants::STATUS_PENGAJUAN_DICAIRKAN);
            });
        })->get();
    }

    public function isSuratTugasBersama()
    {
        $query = self::query();
        $surat_tugas_id = $this->surat_tugas_id;
        if (! $surat_tugas_id) {
            return collect([]);
        }

        return $query->where('surat_tugas_id', $surat_tugas_id)->count() > 1;
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<Penugasan, $this>
     */
    public function satuGrupPengajuan()
    {
        return $this->hasMany(Penugasan::class, 'grup_id', 'grup_id');
    }

    public static function ajukan(array $data)
    {
        try {
            $created = app(SuratTugasService::class)->create($data);

            return ! empty($created) ? true : null;
        } catch (ValidationException $e) {
            Log::warning('Pengajuan penugasan ditolak oleh validasi: ' . $e->getMessage(), [
                'errors' => $e->errors(),
            ]);

            if (! app()->runningInConsole()) {
                Notification::make()
                    ->danger()
                    ->title('Pengajuan Surat Tugas Ditolak')
                    ->body(collect($e->errors())->flatten()->implode(' '))
                    ->persistent()
                    ->send();
            }

            return null;
        } catch (\Throwable $e) {
            Log::error('Gagal mengajukan penugasan: '.$e->getMessage(), [
                'exception' => $e,
                'data' => $data,
            ]);

            return null;
        }
    }

    public static function perluPerbaikan($data, bool $checkRole = false)
    {
        $res = 0;
        $pengajuan = self::with('riwayatPengajuan')->find($data['id']);
        if (! $pengajuan || ! $pengajuan->canPerluPerbaikan($checkRole)) {
            return 0;
        }
        $res += $pengajuan->riwayatPengajuan->updateStatus(Constants::STATUS_PENGAJUAN_PERLU_REVISI, 'tgl_arahan_revisi', now());
        $res += $pengajuan->riwayatPengajuan->update(['catatan_butuh_perbaikan' => $data['catatan_butuh_perbaikan']]);
        if ($res) {
            SuratTugasNotificationService::notifyPerluRevisi($pengajuan, $data['catatan_butuh_perbaikan'] ?? '');
        }

        return $res != 0;
    }

    public static function ajukanRevisi($data)
    {
        $res = 0;
        $pengajuan = self::with(['riwayatPengajuan', 'kegiatan'])->find($data['id']);
        if (! $pengajuan || ! $pengajuan->canAjukanRevisi()) {
            return 0;
        }

        $effectiveKegiatanId = $data['kegiatan_id'] ?? $pengajuan->kegiatan_id;
        $effectiveKegiatan = $effectiveKegiatanId === $pengajuan->kegiatan_id
            ? $pengajuan->kegiatan
            : Kegiatan::find($effectiveKegiatanId);

        if ($effectiveKegiatan && ! empty($effectiveKegiatan->jenis_surat_tugas_default)) {
            $incomingJenis = isset($data['jenis_surat_tugas']) && trim((string) $data['jenis_surat_tugas']) !== ''
                ? SuratTugasValidationService::normalizeJenisSuratTugas((string) $data['jenis_surat_tugas'])
                : null;

            if ($incomingJenis !== null && $incomingJenis !== $effectiveKegiatan->jenis_surat_tugas_default) {
                $expectedLabel = SuratTugasValidationService::formatJenisSuratLabel((string) $effectiveKegiatan->jenis_surat_tugas_default);
                $msg = "Kegiatan '{$effectiveKegiatan->nama}' ditetapkan menggunakan jenis surat tugas {$expectedLabel}.";
                Log::warning('Pengajuan revisi penugasan ditolak karena jenis surat tugas tidak sesuai kegiatan.', [
                    'penugasan_id' => $pengajuan->id,
                    'expected' => $effectiveKegiatan->jenis_surat_tugas_default,
                    'actual' => $incomingJenis,
                ]);
                if (! app()->runningInConsole()) {
                    Notification::make()
                        ->danger()
                        ->title('Pengajuan Revisi Ditolak — Jenis ST Tidak Sesuai')
                        ->body($msg)
                        ->persistent()
                        ->send();
                }

                return 0;
            }

            $data['jenis_surat_tugas'] = $effectiveKegiatan->jenis_surat_tugas_default;
        }

        if (! empty($pengajuan->nip)) {
            $effectiveJenis = (string) ($data['jenis_surat_tugas'] ?? $pengajuan->jenis_surat_tugas);
            $effectiveMulai = $data['tgl_mulai_tugas'] ?? $pengajuan->tgl_mulai_tugas;
            $effectiveAkhir = $data['tgl_akhir_tugas'] ?? $pengajuan->tgl_akhir_tugas;

            $conflictMessages = self::findConflictMessagesForPegawai(
                (string) $pengajuan->nip,
                $effectiveJenis,
                $effectiveKegiatan,
                $effectiveMulai,
                $effectiveAkhir,
                (int) $pengajuan->id
            );

            if (! empty($conflictMessages)) {
                Log::warning('Pengajuan revisi penugasan ditolak karena bentrok tanggal perjadin/translok.', [
                    'penugasan_id' => $pengajuan->id,
                    'errors' => $conflictMessages,
                ]);
                if (! app()->runningInConsole()) {
                    Notification::make()
                        ->danger()
                        ->title('Pengajuan Revisi Ditolak — Jadwal Bentrok')
                        ->body(implode(' ', $conflictMessages))
                        ->persistent()
                        ->send();
                }

                return 0;
            }
        }

        $res += $pengajuan->riwayatPengajuan->updateStatus(Constants::STATUS_PENGAJUAN_DIKIRIM, 'tgl_dikirim', now());
        $res += $pengajuan->update($data);

        return $res != 0;
    }

    /**
     * Cek bentrok tanggal perjadin/translok untuk 1 NIP pegawai (dengan row lock).
     *
     * @return list<string>
     */
    private static function findConflictMessagesForPegawai(
        string $nip,
        string $jenisSuratTugas,
        ?Kegiatan $kegiatan,
        mixed $tglMulai,
        mixed $tglAkhir,
        ?int $excludePenugasanId = null
    ): array {
        if (! $tglMulai || ! $tglAkhir || ! TranslokQuotaService::isPerjadinOrTranslok($jenisSuratTugas, $kegiatan)) {
            return [];
        }

        Pegawai::where('nip', $nip)->lockForUpdate()->first(['nip']);

        $dates = self::generateDateRange(
            Carbon::parse($tglMulai)->startOfDay(),
            Carbon::parse($tglAkhir)->startOfDay()
        );

        $conflict = app(TranslokQuotaService::class)->findPegawaiDateConflicts(
            [$nip],
            $dates,
            $excludePenugasanId
        );

        return $conflict['messages'];
    }

    /**
     * Memeriksa apakah seorang user memiliki wewenang approval berdasarkan delegasi di Setting.
     */
    public static function isUserApprover(?User $user, ?string $plhId = null): bool
    {
        if (! $user) {
            return false;
        }

        if ($user->hasRole('super_admin')) {
            return true;
        }

        if ($plhId && $user->pegawai?->nip === $plhId) {
            return true;
        }

        $approvalMode = Setting::where('key', 'st_approval_mode')->value('value') ?? 'delegasi_ppspm';

        $kasubbagNip = Pengaturan::getValue('NIP_KASUBBAG_TU', config('satker.pejabat.kasubbag_tu_nip', '198008112005021004'));
        $kepalaNip = Pengaturan::getValue('ID_PLH_DEFAULT', config('satker.pejabat.kepala_nip', '196908031992111001'));

        $isPpspm = $user->hasRole('ppspm') || ($user->pegawai && $user->pegawai->nip === $kasubbagNip);
        $isKepala = $user->hasRole('kepala_satker') || ($user->pegawai && $user->pegawai->nip === $kepalaNip);

        switch ($approvalMode) {
            case 'auto_approve':
                return $isKepala || $isPpspm;

            case 'ppspm_only':
                return $isPpspm;

            case 'kepala_only':
                return $isKepala;

            case 'delegasi_ppspm':
            default:
                return $isKepala || $isPpspm;
        }
    }

    public function isApprover(?User $user = null): bool
    {
        $user = $user ?? auth()->user();

        return self::isUserApprover($user, $this->plh_id);
    }

    public function canSetujui(bool $checkRole = true)
    {
        if ($checkRole == false) {
            return true;
        }

        return
            $this->riwayatPengajuan?->status == Constants::STATUS_PENGAJUAN_DIKIRIM &&
            self::isUserApprover(auth()->user(), $this->plh_id);
    }

    public function canRevisi(bool $checkRole = true)
    {
        if ($checkRole == false) {
            return true;
        }

        return $this->riwayatPengajuan?->status == Constants::STATUS_PENGAJUAN_DIKIRIM;
    }

    public function canAjukanRevisi(bool $checkRole = true)
    {
        if ($checkRole == false) {
            return true;
        }

        return $this->riwayatPengajuan?->status == Constants::STATUS_PENGAJUAN_PERLU_REVISI;
    }

    public function canTolak(bool $checkRole = true)
    {
        if ($checkRole == false) {
            return true;
        }

        return
            $this->riwayatPengajuan?->status == Constants::STATUS_PENGAJUAN_DIKIRIM &&
            self::isUserApprover(auth()->user(), $this->plh_id);
    }

    public function canBatalkan(bool $checkRole = true)
    {
        if ($checkRole == false) {
            return true;
        }

        return (
            $this->riwayatPengajuan->status == Constants::STATUS_PENGAJUAN_DIKIRIM ||
            $this->riwayatPengajuan->status == Constants::STATUS_PENGAJUAN_PERLU_REVISI ||
            $this->riwayatPengajuan->status == Constants::STATUS_PENGAJUAN_DISETUJUI ||
            $this->riwayatPengajuan->status == Constants::STATUS_PENGAJUAN_DICETAK
        ) &&
            (
                auth()->user()->pegawai?->nip == $this->nip ||
                auth()->user()->pegawai?->nip == $this->nip_pengaju ||
                auth()->user()->pegawai?->nip == $this->kegiatan?->pj_kegiatan_id ||
                auth()->user()->hasRole('operator_umum')
            );
    }

    public function canCetak(bool $checkRole = true)
    {
        if ($checkRole == false) {
            return true;
        }

        return
            $this->riwayatPengajuan->status == Constants::STATUS_PENGAJUAN_DISETUJUI &&
            (
                auth()->user()->pegawai?->nip == $this->nip ||
                auth()->user()->hasRole('operator_umum')
            );
    }

    public function canKumpulkan(bool $checkRole = true)
    {
        if ($checkRole == false) {
            return true;
        }

        return
            $this->riwayatPengajuan->status == Constants::STATUS_PENGAJUAN_DICETAK &&
            $this->jenis_surat_tugas != Constants::NON_SPPD &&
            (
                auth()->user()->hasRole('operator_umum') ||
                auth()->user()->email == $this->pegawai?->email ||
                auth()->user()->pegawai?->nip == $this->nip_pengaju ||
                auth()->user()->pegawai?->nip == $this->kegiatan?->pj_kegiatan_id
            );
    }

    public function canBatalkanPengumpulan(bool $checkRole = true)
    {
        if ($checkRole == false) {
            return true;
        }

        return
            $this->riwayatPengajuan->status == Constants::STATUS_PENGAJUAN_DIKUMPULKAN &&
            $this->jenis_surat_tugas != Constants::NON_SPPD &&
            (
                auth()->user()->hasRole('operator_umum') ||
                auth()->user()->email == $this->nip ||
                auth()->user()->nip == $this->nip_pengaju ||
                auth()->user()->nip == $this->kegiatan?->pj_kegiatan_id
            );
    }

    public function canCairkan(bool $checkRole = true)
    {
        if ($checkRole == false) {
            return true;
        }

        return
            $this->riwayatPengajuan->status == Constants::STATUS_PENGAJUAN_DIKUMPULKAN &&
            $this->jenis_surat_tugas != Constants::NON_SPPD &&
            (
                auth()->user()->hasRole('operator_umum')
            );
    }

    public function canPerluPerbaikan(bool $checkRole = true)
    {
        if ($checkRole == false) {
            return true;
        }

        return $this->riwayatPengajuan?->status == Constants::STATUS_PENGAJUAN_DIKIRIM &&
            self::isUserApprover(auth()->user(), $this->plh_id);
    }

    public function assignNomorSuratTugas($mode_langsung = false, $data = null)
    {
        $p = Penugasan::where('grup_id', $this->grup_id)
            ->whereNotNull('surat_tugas_id')
            ->first();
        if ($p) {
            $this->surat_tugas_id = $p->surat_tugas_id;

            return $this->save();
        }
        $this->loadMissing('kegiatan');
        $context = [
            'sifat' => 'B',
            'kode_klasifikasi' => 'KP.650',
            'perihal' => $this->kegiatan?->nama ? "Surat Tugas: {$this->kegiatan->nama}" : 'Surat Tugas',
            'kegiatan_manmit_id' => $this->kegiatan?->kegiatan_manmit_id,
        ];

        if ($mode_langsung) {
            $surat_tugas = new NomorSurat([
                'nomor' => $data['nomor'],
                'sub_nomor' => $data['subnomor'] == '' ? null : $data['subnomor'],
                'tanggal_nomor' => $data['tanggal_nomor'],
                'jenis' => Constants::JENIS_NOMOR_SURAT_TUGAS,
                'tahun' => $data['tanggal_nomor']->year,
                'status' => Constants::STATUS_NOMOR_SURAT_TERPAKAI,
                'sumber' => 'MANUAL',
            ] + $context);
            $surat_tugas->nomor_formatted = $surat_tugas->display_nomor;
            $surat_tugas->save();
            $this->surat_tugas_id = $surat_tugas->id;

            return $this->save();
        }
        $this->surat_tugas_id = NomorSurat::generateNomorSuratTugas(Carbon::parse($this->tgl_pengajuan_tugas), $context)->id;

        return $this->save();
    }

    public function assignNomorSuratPerjadin()
    {
        $p = Penugasan::where('grup_id', $this->grup_id)
            ->whereNotNull('surat_perjadin_id')
            ->first();
        if ($p) {
            $this->surat_perjadin_id = $p->surat_perjadin_id;

            return $this->save();
        }
        $this->loadMissing('kegiatan');
        $this->surat_perjadin_id = NomorSurat::generateNomorSuratPerjadin(Carbon::parse($this->tgl_pengajuan_tugas), [
            'kode_klasifikasi' => 'PL.300',
            'perihal' => $this->kegiatan?->nama ? "SPD: {$this->kegiatan->nama}" : 'Surat Perjalanan Dinas',
            'kegiatan_manmit_id' => $this->kegiatan?->kegiatan_manmit_id,
        ])->id;

        return $this->save();
    }

    public function setujui(bool $checkRole = true, $mode_langsung = false, $data = null)
    {
        if (! $this->canSetujui($checkRole)) {
            return 0;
        }

        if (! empty($this->nip)) {
            $this->loadMissing('kegiatan');
            $conflictMessages = self::findConflictMessagesForPegawai(
                (string) $this->nip,
                (string) $this->jenis_surat_tugas,
                $this->kegiatan,
                $this->tgl_mulai_tugas,
                $this->tgl_akhir_tugas,
                (int) $this->id
            );

            if (! empty($conflictMessages)) {
                Log::warning('Persetujuan penugasan ditolak karena bentrok tanggal perjadin/translok.', [
                    'penugasan_id' => $this->id,
                    'errors' => $conflictMessages,
                ]);
                if (! app()->runningInConsole()) {
                    Notification::make()
                        ->danger()
                        ->title('Persetujuan Ditolak — Jadwal Bentrok')
                        ->body(implode(' ', $conflictMessages))
                        ->persistent()
                        ->send();
                }

                return 0;
            }
        }

        if (! $this->surat_tugas_id) {
            $this->assignNomorSuratTugas($mode_langsung, $data);
        }
        if ($this->jenis_surat_tugas != Constants::NON_SPPD) {
            $this->assignNomorSuratPerjadin();
        }
        $res = $this->riwayatPengajuan->updateStatus(Constants::STATUS_PENGAJUAN_DISETUJUI, 'tgl_diterima', now());
        if ($res) {
            $approvalMode = Setting::get('st_approval_mode', 'delegasi_ppspm');
            $nonSppdMode = Setting::get('st_non_sppd_mode', 'auto_approve_notify');
            $isNonSppdAuto = ($this->jenis_surat_tugas === Constants::NON_SPPD && in_array($nonSppdMode, ['auto_approve_notify', 'auto_approve_silent']));

            $approverLabel = null;
            if ($approvalMode === 'auto_approve' || $isNonSppdAuto) {
                $approverLabel = 'Sistem (Otomatis)';
            } elseif ($mode_langsung) {
                $authUser = auth()->user();
                if (! $authUser || ! self::isUserApprover($authUser, $this->plh_id)) {
                    $approverLabel = 'Sistem (Otomatis)';
                }
            }
            SuratTugasNotificationService::notifyDisetujui($this, $approverLabel);
        }

        return $res;
    }

    public function tolak(bool $checkRole = true)
    {
        if (! $this->canTolak($checkRole)) {
            return 0;
        }
        $suratTugasId = $this->surat_tugas_id;
        $suratPerjadinId = $this->surat_perjadin_id;
        $this->surat_tugas_id = null;
        $this->surat_perjadin_id = null;
        $this->save();

        $idsToDelete = [];
        if ($suratTugasId && ! self::where('id', '!=', $this->id)->where('surat_tugas_id', $suratTugasId)->exists()) {
            $idsToDelete[] = $suratTugasId;
        }
        if ($suratPerjadinId && ! self::where('id', '!=', $this->id)->where('surat_perjadin_id', $suratPerjadinId)->exists()) {
            $idsToDelete[] = $suratPerjadinId;
        }
        if (! empty($idsToDelete)) {
            NomorSurat::whereIn('id', $idsToDelete)->delete();
        }

        $res = $this->riwayatPengajuan?->updateStatus(Constants::STATUS_PENGAJUAN_DITOLAK, 'tgl_ditolak', now());
        if ($res) {
            JadwalTranslok::where('penugasan_id', $this->id)->delete();
            AlokasiTranslok::where('penugasan_mitra_id', $this->id)->update(['penugasan_mitra_id' => null]);
            SuratTugasNotificationService::notifyDitolak($this);
        }

        return $res;
    }

    public function batalkan(bool $checkRole = true)
    {
        if (! $this->canBatalkan($checkRole)) {
            return 0;
        }
        $suratTugasId = $this->surat_tugas_id;
        $suratPerjadinId = $this->surat_perjadin_id;
        $this->surat_tugas_id = null;
        $this->surat_perjadin_id = null;
        $this->save();

        $idsToDelete = [];
        if ($suratTugasId && ! self::where('id', '!=', $this->id)->where('surat_tugas_id', $suratTugasId)->exists()) {
            $idsToDelete[] = $suratTugasId;
        }
        if ($suratPerjadinId && ! self::where('id', '!=', $this->id)->where('surat_perjadin_id', $suratPerjadinId)->exists()) {
            $idsToDelete[] = $suratPerjadinId;
        }
        if (! empty($idsToDelete)) {
            NomorSurat::whereIn('id', $idsToDelete)->delete();
        }

        $this->riwayatPengajuan?->updateStatus(Constants::STATUS_PENGAJUAN_DIBATALKAN, 'tgl_dibatalkan', now());

        JadwalTranslok::where('penugasan_id', $this->id)->delete();
        AlokasiTranslok::where('penugasan_mitra_id', $this->id)->update(['penugasan_mitra_id' => null]);

        return $this->delete();
    }

    public function cetak(bool $checkRole = true)
    {
        if (! $this->canCetak($checkRole)) {
            return 0;
        }

        return $this->riwayatPengajuan->updateStatus(Constants::STATUS_PENGAJUAN_DICETAK, 'tgl_dibuat', now());
    }

    public function kumpulkan(bool $checkRole = true)
    {
        if (! $this->canKumpulkan($checkRole)) {
            return 0;
        }

        return $this->riwayatPengajuan->updateStatus(Constants::STATUS_PENGAJUAN_DIKUMPULKAN, 'tgl_dikumpulkan', now());
    }

    public function batalkanPengumpulan(bool $checkRole = true)
    {
        if (! $this->canBatalkanPengumpulan($checkRole)) {
            return 0;
        }

        return $this->riwayatPengajuan->updateStatus(Constants::STATUS_PENGAJUAN_DICETAK, 'tgl_dibuat', now());
    }

    public function cairkan(bool $checkRole = true)
    {
        if (! $this->canCairkan($checkRole)) {
            return 0;
        }

        return $this->riwayatPengajuan->updateStatus(Constants::STATUS_PENGAJUAN_DICAIRKAN, 'tgl_pencairan', now());
    }

    public static function sedangPerjadin($nip, $date)
    {
        $res = self::whereNotIn('jenis_surat_tugas', [
            Constants::NON_SPPD,
        ])
            ->where('nip', $nip)
            ->whereDate('tgl_mulai_tugas', '<=', $date)
            ->whereDate('tgl_akhir_tugas', '>=', $date)
            ->whereHas('riwayatPengajuan', function ($q) {
                $q->whereIn('status', [
                    Constants::STATUS_PENGAJUAN_DISETUJUI,
                    Constants::STATUS_PENGAJUAN_DICETAK,
                    Constants::STATUS_PENGAJUAN_DIKUMPULKAN,
                    Constants::STATUS_PENGAJUAN_DICAIRKAN,
                ]);
            })->first();

        return $res;
    }

    public static function getGrupId(): string
    {
        $id = Str::orderedUuid();

        return $id;
    }

    public static function getDisabledDates(array $nips): array
    {
        if (empty($nips)) {
            return [];
        }

        $windowStart = now()->subMonths(2)->toDateString();
        $windowEnd = now()->addMonths(5)->toDateString();

        $penugasanQuery = Penugasan::whereIn('nip', $nips)
            ->whereDate('tgl_akhir_tugas', '>=', $windowStart)
            ->whereDate('tgl_mulai_tugas', '<=', $windowEnd)
            ->whereHas('riwayatPengajuan', function (Builder $query) {
                $query->whereIn('status', TranslokQuotaService::ACTIVE_STATUSES);
            });

        TranslokQuotaService::applyPerjadinOrTranslokFilter($penugasanQuery);
        $penugasans = $penugasanQuery->get();

        $res = [];
        foreach ($penugasans as $p) {
            if (! $p->tgl_mulai_tugas || ! $p->tgl_akhir_tugas) {
                continue;
            }
            $res = array_merge($res, self::generateDateRange(
                Carbon::parse($p->tgl_mulai_tugas)->startOfDay(),
                Carbon::parse($p->tgl_akhir_tugas)->startOfDay()
            ));
        }

        $unlinkedJadwals = JadwalTranslok::query()
            ->whereNull('penugasan_id')
            ->whereDate('tanggal', '>=', $windowStart)
            ->whereDate('tanggal', '<=', $windowEnd)
            ->whereHas('alokasiTranslok', function (Builder $q) use ($nips): void {
                $q->where('jenis_petugas', AlokasiTranslok::JENIS_PEGAWAI)
                    ->whereIn('nip', $nips);
            })
            ->get(['tanggal']);

        foreach ($unlinkedJadwals as $jadwal) {
            if ($jadwal->tanggal) {
                $res[] = $jadwal->tanggal->toDateString();
            }
        }

        return collect($res)->unique()->flatten()->toArray();
    }

    public static function generateDateRange(Carbon $start_date, Carbon $end_date)
    {
        $dates = [];

        for ($date = $start_date->copy(); $date->lte($end_date); $date->addDay()) {
            $dates[] = $date->format('Y-m-d');
        }

        return $dates;
    }

    public static function getMinDate(string $date, array $nips)
    {
        $date = Carbon::parse($date);
        // dd( collect(self::getDisabledDates($nips)));
        $res = collect(self::getDisabledDates($nips))->filter(fn ($v) => Carbon::parse($v) > $date)->sort()->flatten()->toArray();

        return $res ? $res[0] : null;
    }

    public static function getNearestPemberiTugasDate(string $tanggalPengajuan, string $tanggalMulaiTugas, array $nips)
    {
        $dateRange = self::generateDateRange(Carbon::parse($tanggalPengajuan), Carbon::parse($tanggalMulaiTugas));
        $disabledDate = self::getDisabledDates($nips);
        $tanggalMerah = TanggalMerah::getLiburDates();

        return collect(array_diff($dateRange, $disabledDate, $tanggalMerah))->unique()->sort()->flatten()->toArray()[0] ?? $tanggalMulaiTugas;
    }

    public static function dataToArray($data, $key)
    {
        if (! isset($data[$key])) {
            return null;
        }
        if (! is_array($data[$key])) {
            return [$data[$key]];
        }

        return $data[$key];
    }

    public static function importSuratTugas($data)
    {
        $now = $data['tanggal_mulai'];
        if ($data['jenis_petugas'] == 'MITRA') {
            $data['mitras'] = [$data['nip']];
        } else {
            $data['nips'] = [$data['nip']];
        }
        $grupId = $data['grup_id'];
        $res = 0;
        $pegawaiPlh = Plh::getApprover($data['nips'] ?? null, Carbon::parse($data['tanggal_mulai'])->toDateTimeString(), true);
        $data['mitras'] = $data['mitras'] ?? [];
        $data['nips'] = $data['nips'] ?? [];

        $data['nama_tempat_tujuan'] = $data['lokasi'];
        $data['prov_ids'] = ['61'];

        $lokasi = [];
        if ($data['level_tujuan'] == Constants::LEVEL_PENUGASAN_KABUPATEN_KOTA) {
            $lokasi = MasterSls::getIdByName($data['kabupaten'], $data['level_tujuan']);
        }
        if ($data['level_tujuan'] == Constants::LEVEL_PENUGASAN_KECAMATAN) {
            $lokasi = MasterSls::getIdByName($data['kecamatan'], $data['level_tujuan'], $data);
        }
        if ($data['level_tujuan'] == Constants::LEVEL_PENUGASAN_DESA_KELURAHAN) {
            $lokasi = MasterSls::getIdByName($data['desa'], $data['level_tujuan']);
        }

        $data['prov_ids'] = $lokasi['prov_ids'] ?? null;
        $data['kabkot_ids'] = $lokasi['kabkot_ids'] ?? null;
        $data['kecamatan_ids'] = $lokasi['kecamatan_ids'] ?? null;
        $data['desa_kel_ids'] = $lokasi['desa_kel_ids'] ?? null;

        $data['prov_ids'] = self::dataToArray($data, 'prov_ids');
        $data['kabkot_ids'] = self::dataToArray($data, 'kabkot_ids');
        $data['kecamatan_ids'] = self::dataToArray($data, 'kecamatan_ids');
        $data['desa_kel_ids'] = self::dataToArray($data, 'desa_kel_ids');

        $data['kegiatan_id'] = Kegiatan::where('nama', trim($data['nama_kegiatan']))?->first()?->id;
        if ($data['kegiatan_id'] == null) {
            dd($data['nama_kegiatan']);
        }
        $data['level_tujuan_penugasan'] = $data['level_tujuan'];
        $data['tbh_hari_jalan_awal'] = null;
        $data['tbh_hari_jalan_akhir'] = null;
        $data['tgl_mulai_tugas'] = $data['tanggal_mulai'];
        $data['tgl_akhir_tugas'] = $data['tanggal_selesai'];
        $data['tgl_pengajuan_tugas'] = Carbon::parse($data['tanggal_mulai'])->addDay(-1);
        $data['jenis_peserta'] = ($data['jenis_petugas'] == 'MITRA') ? Constants::JENIS_PESERTA_SURAT_TUGAS_MITRA : Constants::JENIS_PESERTA_SURAT_TUGAS_PEGAWAI;
        $data['jenis_surat_tugas'] = (1 * $data['apakah_sppd'] == 1) ? Constants::PERJALAN_DINAS_DALAM_KOTA : Constants::NON_SPPD;
        $data['transportasi'] = Constants::TRANSPORTASI_KENDARAAN_PRIBADI;
        $pengajuan = null;
        $createdPenugasans = [];
        $pengajuNip = auth()->user()?->pegawai?->nip ?? null;

        foreach ($data['nips'] as $n) {
            $pengajuan = self::create([
                'nip' => $n,
                'kegiatan_id' => $data['kegiatan_id'],
                'nip_pengaju' => $pengajuNip ?? $n,
                'level_tujuan_penugasan' => $data['level_tujuan_penugasan'],
                'nama_tempat_tujuan' => $data['nama_tempat_tujuan'] ?? null,
                'tgl_mulai_tugas' => Carbon::parse($data['tgl_mulai_tugas'])->toDateTimeString(),
                'tgl_akhir_tugas' => Carbon::parse($data['tgl_akhir_tugas'])->toDateTimeString(),
                'tbh_hari_jalan_awal' => $data['tbh_hari_jalan_awal'] ?? null,
                'tbh_hari_jalan_akhir' => $data['tbh_hari_jalan_akhir'] ?? null,
                'tgl_pengajuan_tugas' => $data['tgl_pengajuan_tugas'] ?? self::getNearestPemberiTugasDate(now() >= Carbon::parse($data['tgl_mulai_tugas']) ? Carbon::parse($data['tgl_mulai_tugas'])->toDateString() : now(), Carbon::parse($data['tgl_mulai_tugas'])->toDateString(), $data['nips']),
                'jenis_peserta' => $data['jenis_peserta'] ?? null,
                'grup_id' => $grupId,
                'jenis_surat_tugas' => $data['jenis_surat_tugas'],
                'plh_id' => $pegawaiPlh->nip,
                'transportasi' => $data['transportasi'] ?? null,
            ]);
            RiwayatPengajuan::kirim([$pengajuan->id]);
            TujuanSuratTugas::ajukan($data, $pengajuan->id);
            if ($pengajuan) {
                $res += 1;
                $createdPenugasans[] = $pengajuan;
            }
        }
        foreach ($data['mitras'] as $n) {
            $pengajuan = self::create([
                'id_sobat' => $n,
                'kegiatan_id' => $data['kegiatan_id'],
                'nip_pengaju' => $pengajuNip ?? $n,
                'level_tujuan_penugasan' => $data['level_tujuan_penugasan'],
                'nama_tempat_tujuan' => $data['nama_tempat_tujuan'] ?? null,
                'tgl_mulai_tugas' => Carbon::parse($data['tgl_mulai_tugas'])->toDateTimeString(),
                'tgl_akhir_tugas' => Carbon::parse($data['tgl_akhir_tugas'])->toDateTimeString(),
                'tbh_hari_jalan_awal' => $data['tbh_hari_jalan_awal'] ?? null,
                'tbh_hari_jalan_akhir' => $data['tbh_hari_jalan_akhir'] ?? null,
                'tgl_pengajuan_tugas' => $data['tgl_pengajuan_tugas'] ?? self::getNearestPemberiTugasDate(now() >= Carbon::parse($data['tgl_mulai_tugas']) ? Carbon::parse($data['tgl_mulai_tugas'])->toDateString() : now(), Carbon::parse($data['tgl_mulai_tugas'])->toDateString(), $data['nips']),
                'jenis_peserta' => $data['jenis_peserta'] ?? null,
                'grup_id' => $grupId,
                'jenis_surat_tugas' => $data['jenis_surat_tugas'],
                'plh_id' => $pegawaiPlh->nip,
                'transportasi' => $data['transportasi'] ?? null,
            ]);
            RiwayatPengajuan::kirim([$pengajuan->id]);
            TujuanSuratTugas::ajukan($data, $pengajuan->id);
            if ($pengajuan) {
                $res += 1;
                $createdPenugasans[] = $pengajuan;
            }
        }

        $globalApprovalMode = Setting::get('st_approval_mode', 'delegasi_ppspm');
        $nonSppdMode = Setting::get('st_non_sppd_mode', 'auto_approve_notify');
        $isNonSppd = ($data['jenis_surat_tugas'] === Constants::NON_SPPD);
        $isAutoApprove = ($globalApprovalMode === 'auto_approve')
            || ($isNonSppd && in_array($nonSppdMode, ['auto_approve_notify', 'auto_approve_silent']));

        if ($isAutoApprove) {
            foreach ($createdPenugasans as $p) {
                $p->setujui(checkRole: false, mode_langsung: true, data: $data);
            }
            if ($isNonSppd && $nonSppdMode === 'auto_approve_notify') {
                SuratTugasNotificationService::notifyNonSppdAutoApproved($createdPenugasans);
            }
        } else {
            if (! empty($createdPenugasans)) {
                SuratTugasNotificationService::notifyPengajuanBaru($createdPenugasans);
            }
        }

        return $res > 0;
    }
}
