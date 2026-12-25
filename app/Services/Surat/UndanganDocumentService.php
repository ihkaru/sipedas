<?php

namespace App\Services\Surat;

use App\Models\AlokasiTranslok;
use App\Models\Kegiatan;
use App\Models\NomorSurat;
use App\Models\Pegawai;
use App\Models\Penugasan;
use App\Services\Keuangan\TanggalIndonesiaHelper;
use App\Services\SuratTugas\TranslokQuotaService;
use App\Supports\Constants;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Generator Surat Undangan resmi BPS + Lampiran Daftar Peserta & Daftar Hadir kosong (siap TTD).
 *
 * Nol migrasi DB: metadata undangan disimpan di `nomor_surats.meta_json` (doc_type = 'undangan')
 * sehingga setiap undangan terhubung ke Agenda Nomor Surat dan dapat dicetak ulang kapan saja.
 */
class UndanganDocumentService
{
    public const KATEGORI_PELATIHAN = 'pelatihan';

    public const KATEGORI_RAPAT = 'rapat';

    public const KATEGORI_SOSIALISASI = 'sosialisasi';

    /**
     * @var array<string, string>
     */
    public const KATEGORI_OPTIONS = [
        self::KATEGORI_PELATIHAN => 'Pelatihan / Briefing / Bimtek Petugas',
        self::KATEGORI_RAPAT => 'Pertemuan / Rapat / Koordinasi / Evaluasi',
        self::KATEGORI_SOSIALISASI => 'Pembinaan / Sosialisasi / Diseminasi / FGD Eksternal',
    ];

    public function __construct(
        private readonly AgendaSuratService $agendaSurat = new AgendaSuratService,
    ) {}

    public function detectDefaultKategori(Kegiatan $kegiatan): string
    {
        $name = mb_strtolower((string) $kegiatan->nama);
        if (preg_match('/pembinaan|sosialisasi|diseminasi|fgd|desa cantik|sdi|epss/', $name)) {
            return self::KATEGORI_SOSIALISASI;
        }
        if (preg_match('/rapat|rakor|pertemuan|koordinasi|evaluasi/', $name)) {
            return self::KATEGORI_RAPAT;
        }

        return self::KATEGORI_PELATIHAN;
    }

    public function defaultKlasifikasiFor(string $kategori, string $kegiatanNama = ''): string
    {
        $lower = mb_strtolower($kegiatanNama);

        return match ($kategori) {
            self::KATEGORI_PELATIHAN => str_contains($lower, 'pengolahan') ? 'VS.230' : 'VS.220',
            self::KATEGORI_RAPAT => 'SS.330',
            self::KATEGORI_SOSIALISASI => 'HM.310',
            default => 'VS.220',
        };
    }

    public function findLatestUndangan(Kegiatan $kegiatan): ?NomorSurat
    {
        return NomorSurat::query()
            ->where('jenis', Constants::JENIS_NOMOR_SURAT_KELUAR)
            ->where('status', '!=', Constants::STATUS_NOMOR_SURAT_BATAL)
            ->where('meta_json->doc_type', 'undangan')
            ->where('meta_json->kegiatan_id', $kegiatan->id)
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Terbitkan nomor surat keluar resmi via AgendaSuratService & simpan metadata undangan.
     *
     * @param  array<string, mixed>  $input
     */
    public function issueUndangan(Kegiatan $kegiatan, array $input, ?int $userId = null): NomorSurat
    {
        $kategori = array_key_exists((string) ($input['kategori'] ?? ''), self::KATEGORI_OPTIONS)
            ? (string) $input['kategori']
            : $this->detectDefaultKategori($kegiatan);

        $perihal = trim((string) ($input['perihal'] ?? "Undangan {$kegiatan->nama}"));
        $tujuan = trim((string) ($input['tujuan'] ?? 'Daftar Peserta Terlampir'));
        $tanggalSurat = TanggalIndonesiaHelper::isoDate($input['tanggal_surat'] ?? null, now()->toDateString())
            ?? now()->toDateString();
        $kodeKlasifikasi = strtoupper(trim((string) ($input['kode_klasifikasi'] ?? '')));
        if ($kodeKlasifikasi === '') {
            $kodeKlasifikasi = $this->defaultKlasifikasiFor($kategori, (string) $kegiatan->nama);
        }
        $kodeUnit = trim((string) ($input['kode_unit'] ?? config('satker.kode_surat', '61041')));
        $alasanMundur = trim((string) ($input['alasan_tanggal_mundur'] ?? ''));

        $manualMode = (string) ($input['mode'] ?? 'auto') === 'manual';
        $payload = [
            'mode' => $manualMode ? 'manual' : 'auto',
            'jenis' => Constants::JENIS_NOMOR_SURAT_KELUAR,
            'sifat' => (string) ($input['sifat'] ?? 'B'),
            'tanggal_nomor' => $tanggalSurat,
            'kode_unit' => $kodeUnit,
            'kode_klasifikasi' => $kodeKlasifikasi,
            'perihal' => $perihal,
            'tujuan' => $tujuan,
            'pembuat' => trim((string) ($input['pembuat'] ?? ($kegiatan->pj->nama ?? ''))),
            'kegiatan_manmit_id' => $kegiatan->kegiatan_manmit_id,
            'alasan_tanggal_mundur' => $alasanMundur,
            'uses_tte' => false,
        ];
        if ($manualMode) {
            if (! filled($input['nomor_manual'] ?? null)) {
                throw new InvalidArgumentException('Nomor urut manual wajib diisi bila memilih mode manual.');
            }
            $payload['nomor'] = (int) $input['nomor_manual'];
            $payload['nomor_formatted'] = filled($input['nomor_formatted'] ?? null)
                ? trim((string) $input['nomor_formatted'])
                : null;
        }

        $undanganMeta = [
            'doc_type' => 'undangan',
            'kegiatan_id' => $kegiatan->id,
            'undangan_kategori' => $kategori,
            'tgl_mulai' => TanggalIndonesiaHelper::isoDate($input['tgl_mulai'] ?? $kegiatan->tgl_awal_perjadin, $tanggalSurat),
            'tgl_akhir' => TanggalIndonesiaHelper::isoDate($input['tgl_akhir'] ?? $kegiatan->tgl_akhir_perjadin, $tanggalSurat),
            'waktu' => trim((string) ($input['waktu'] ?? '08.30 s.d. 16.00 WIB')),
            'tempat' => trim((string) ($input['tempat'] ?? 'Aula '.config('satker.nama', 'BPS Kabupaten Mempawah'))),
            'tautan_daring' => trim((string) ($input['tautan_daring'] ?? '')),
            'agenda' => trim((string) ($input['agenda'] ?? $kegiatan->nama)),
            'pakaian' => trim((string) ($input['pakaian'] ?? '')),
            'catatan' => trim((string) ($input['catatan'] ?? '')),
            'penandatangan_mode' => ((string) ($input['penandatangan_mode'] ?? 'kepala')) === 'pj' ? 'pj' : 'kepala',
            'sertakan_daftar_peserta' => (bool) ($input['sertakan_daftar_peserta'] ?? true),
            'sertakan_daftar_hadir' => (bool) ($input['sertakan_daftar_hadir'] ?? true),
        ];

        return DB::transaction(function () use ($payload, $undanganMeta, $userId): NomorSurat {
            $surat = $this->agendaSurat->allocate($payload, $userId);
            $meta = is_array($surat->meta_json) ? $surat->meta_json : [];
            $surat->forceFill([
                'meta_json' => array_merge($meta, $undanganMeta),
            ])->save();

            return $surat;
        });
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public function buildPayload(Kegiatan $kegiatan, ?NomorSurat $surat = null, array $overrides = []): array
    {
        $kegiatan->loadMissing([
            'pj',
            'alokasiTransloks.pegawai',
            'alokasiTransloks.mitra',
            'penugasans.pegawai',
            'penugasans.mitra',
            'penugasans.riwayatPengajuan',
        ]);

        $surat ??= $this->findLatestUndangan($kegiatan);
        $meta = is_array($surat?->meta_json) ? $surat->meta_json : [];

        $kategori = (string) ($overrides['kategori'] ?? $meta['undangan_kategori'] ?? $this->detectDefaultKategori($kegiatan));
        $tglMulai = TanggalIndonesiaHelper::isoDate($overrides['tgl_mulai'] ?? $meta['tgl_mulai'] ?? $kegiatan->tgl_awal_perjadin, now()->toDateString()) ?? now()->toDateString();
        $tglAkhir = TanggalIndonesiaHelper::isoDate($overrides['tgl_akhir'] ?? $meta['tgl_akhir'] ?? $kegiatan->tgl_akhir_perjadin, $tglMulai) ?? $tglMulai;
        $tglSurat = TanggalIndonesiaHelper::isoDate($overrides['tanggal_surat'] ?? $surat?->tanggal_nomor, now()->toDateString()) ?? now()->toDateString();

        $peserta = $this->collectUniqueParticipants($kegiatan);
        $sertakanPeserta = (bool) ($overrides['sertakan_daftar_peserta'] ?? $meta['sertakan_daftar_peserta'] ?? ($peserta !== []));
        $sertakanHadir = (bool) ($overrides['sertakan_daftar_hadir'] ?? $meta['sertakan_daftar_hadir'] ?? true);

        $penandatanganMode = (string) ($overrides['penandatangan_mode'] ?? $meta['penandatangan_mode'] ?? 'kepala');
        $kepalaNip = config('satker.pejabat.nip_kepala');
        $kepala = $kepalaNip ? Pegawai::where('nip', $kepalaNip)->first() : null;
        $satker = (string) config('satker.nama', 'BPS Kabupaten Mempawah');

        if ($penandatanganMode === 'pj' && $kegiatan->pj !== null) {
            $ttdJabatan = 'Penanggung Jawab Kegiatan';
            $ttdNama = (string) $kegiatan->pj->nama;
            $ttdNip = (string) $kegiatan->pj->nip;
        } else {
            $ttdJabatan = 'Kepala '.$satker;
            $ttdNama = (string) ($kepala->nama ?? '..............................');
            $ttdNip = (string) ($kepala->nip ?? '..............................');
        }

        $lampCount = ($sertakanPeserta && $peserta !== [] ? 1 : 0) + ($sertakanHadir ? 1 : 0);
        $lampLabel = match ($lampCount) {
            0 => '-',
            1 => ($sertakanHadir && ! ($sertakanPeserta && $peserta !== [])) ? '1 (satu) lembar daftar hadir' : '1 (satu) lembar daftar peserta',
            default => '1 (satu) berkas',
        };

        $sifatMap = [
            'B' => 'Biasa',
            'S' => 'Segera',
            'SR' => 'Sangat Segera',
            'R' => 'Rahasia',
        ];
        $sifatKode = (string) ($surat->sifat ?? 'B');

        return [
            'satker' => $satker,
            'ibukota' => (string) config('satker.ibukota', 'Mempawah'),
            'nomor_surat' => $surat ? $surat->display_nomor : 'B-.../'.config('satker.kode_surat', '61041').'/'.$this->defaultKlasifikasiFor($kategori, (string) $kegiatan->nama).'/'.substr($tglSurat, 0, 4),
            'sifat' => $sifatMap[$sifatKode] ?? 'Biasa',
            'lampiran' => $lampLabel,
            'perihal' => (string) ($overrides['perihal'] ?? $surat->perihal ?? "Undangan {$kegiatan->nama}"),
            'tujuan' => (string) ($overrides['tujuan'] ?? $surat->tujuan ?? ($peserta !== [] ? 'Daftar Peserta Terlampir' : 'Bapak/Ibu Calon Peserta')),
            'tanggal_surat' => TanggalIndonesiaHelper::format($tglSurat),
            'kategori' => $kategori,
            'kegiatan_nama' => (string) $kegiatan->nama,
            'hari_tanggal' => $this->formatHariTanggal($tglMulai, $tglAkhir),
            'waktu' => (string) ($overrides['waktu'] ?? $meta['waktu'] ?? '08.30 s.d. 16.00 WIB'),
            'tempat' => (string) ($overrides['tempat'] ?? $meta['tempat'] ?? 'Aula '.$satker),
            'tautan_daring' => (string) ($overrides['tautan_daring'] ?? $meta['tautan_daring'] ?? ''),
            'agenda' => (string) ($overrides['agenda'] ?? $meta['agenda'] ?? $kegiatan->nama),
            'pakaian' => (string) ($overrides['pakaian'] ?? $meta['pakaian'] ?? ''),
            'catatan' => (string) ($overrides['catatan'] ?? $meta['catatan'] ?? ''),
            'ttd_jabatan' => $ttdJabatan,
            'ttd_nama' => $ttdNama,
            'ttd_nip' => $ttdNip,
            'peserta' => $peserta,
            'sertakan_daftar_peserta' => $sertakanPeserta && $peserta !== [],
            'sertakan_daftar_hadir' => $sertakanHadir,
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    public function renderPdf(Kegiatan $kegiatan, ?NomorSurat $surat = null, array $overrides = []): Response
    {
        $payload = $this->buildPayload($kegiatan, $surat, $overrides);

        $response = Pdf::loadView('pdf.surat.undangan', $payload)
            ->setPaper('a4', 'portrait')
            ->stream("undangan_{$kegiatan->id}.pdf");

        $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
        $response->headers->set('Pragma', 'no-cache');

        return $response;
    }

    /**
     * Kumpulkan peserta unik dari Daftar Peserta & Jatah Translok serta Penugasan aktif.
     *
     * @return list<array{no: int, nama: string, identitas: string, unsur: string, peran: string}>
     */
    private function collectUniqueParticipants(Kegiatan $kegiatan): array
    {
        $map = [];

        foreach ($kegiatan->alokasiTransloks as $alokasi) {
            /** @var AlokasiTranslok $alokasi */
            if ($alokasi->jenis_petugas === AlokasiTranslok::JENIS_PEGAWAI && $alokasi->pegawai !== null) {
                $key = 'P:'.$alokasi->pegawai->nip;
                $map[$key] = [
                    'nama' => (string) $alokasi->pegawai->nama,
                    'identitas' => (string) $alokasi->pegawai->nip,
                    'unsur' => 'Pegawai',
                    'peran' => (string) (AlokasiTranslok::PERAN_OPTIONS[$alokasi->peran] ?? $alokasi->peran ?? 'Peserta'),
                ];
            } elseif ($alokasi->mitra !== null) {
                $key = 'M:'.$alokasi->mitra->id_sobat;
                $map[$key] = [
                    'nama' => (string) $alokasi->mitra->nama_1,
                    'identitas' => (string) $alokasi->mitra->id_sobat,
                    'unsur' => 'Mitra Statistik',
                    'peran' => (string) (AlokasiTranslok::PERAN_OPTIONS[$alokasi->peran] ?? $alokasi->peran ?? 'Peserta'),
                ];
            }
        }

        foreach ($kegiatan->penugasans as $p) {
            /** @var Penugasan $p */
            $status = (string) ($p->riwayatPengajuan->status ?? '');
            if ($status !== '' && ! in_array($status, TranslokQuotaService::ACTIVE_STATUSES, true)) {
                continue;
            }
            if ($p->pegawai !== null) {
                $key = 'P:'.$p->pegawai->nip;
                $map[$key] ??= [
                    'nama' => (string) $p->pegawai->nama,
                    'identitas' => (string) $p->pegawai->nip,
                    'unsur' => 'Pegawai',
                    'peran' => 'Peserta',
                ];
            } elseif ($p->mitra !== null) {
                $key = 'M:'.$p->mitra->id_sobat;
                $map[$key] ??= [
                    'nama' => (string) $p->mitra->nama_1,
                    'identitas' => (string) $p->mitra->id_sobat,
                    'unsur' => 'Mitra Statistik',
                    'peran' => 'Peserta',
                ];
            }
        }

        $rows = [];
        $no = 1;
        foreach ($map as $item) {
            $rows[] = ['no' => $no++] + $item;
        }

        return $rows;
    }

    private function formatHariTanggal(string $tglMulai, string $tglAkhir): string
    {
        $start = Carbon::parse($tglMulai)->locale('id');
        $end = Carbon::parse($tglAkhir)->locale('id');

        if ($start->isSameDay($end)) {
            return $start->translatedFormat('l, d F Y');
        }

        return $start->translatedFormat('l, d F Y').' s.d. '.$end->translatedFormat('l, d F Y');
    }
}
