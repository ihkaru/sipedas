<?php

namespace App\Services\Keuangan;

use App\Models\Honor;
use App\Models\Kegiatan;
use App\Models\Pegawai;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Generator Daftar Nominatif Bersih (tanpa kolom rekening bank & tanpa NPWP — keputusan K1).
 */
class NominatifExportService
{
    /**
     * @return array{
     *     judul: string,
     *     subjudul: string,
     *     tanggal: string,
     *     ppk: Pegawai|null,
     *     rows: list<array{
     *         no: int,
     *         nama: string,
     *         identitas: string,
     *         peran: string,
     *         volume: float,
     *         tarif: float,
     *         bruto: float,
     *         pph21_rate: float,
     *         pph21: float,
     *         netto: float
     *     }>,
     *     total_bruto: float,
     *     total_pph21: float,
     *     total_netto: float
     * }
     */
    public function buildFromHonor(Honor $honor, ?float $pph21Rate = null): array
    {
        $honor->loadMissing(['kegiatanManmit', 'alokasiHonors.mitra']);
        $rate = $pph21Rate ?? (float) config('dokter_v.pph21_default_rate', 0.0);

        $rows = [];
        $no = 1;
        $totalBruto = 0.0;
        $totalPph = 0.0;
        $totalNetto = 0.0;

        foreach ($honor->alokasiHonors as $alokasi) {
            $volume = (float) ($alokasi->target_per_satuan_honor ?? 0);
            $tarif = (float) ($honor->harga_per_satuan ?? 0);
            $bruto = (float) ($alokasi->total_honor ?? ($volume * $tarif));
            $pph = round($bruto * $rate);
            $netto = $bruto - $pph;

            $rows[] = [
                'no' => $no++,
                'nama' => (string) ($alokasi->mitra->nama_1 ?? '-'),
                'identitas' => (string) ($alokasi->mitra->id_sobat ?? '-'),
                'peran' => (string) ($honor->jabatan ?? 'Petugas'),
                'volume' => $volume,
                'tarif' => $tarif,
                'bruto' => $bruto,
                'pph21_rate' => $rate,
                'pph21' => $pph,
                'netto' => $netto,
            ];

            $totalBruto += $bruto;
            $totalPph += $pph;
            $totalNetto += $netto;
        }

        $isoTanggal = TanggalIndonesiaHelper::isoDate($honor->tanggal_akhir_kegiatan, now()->toDateString()) ?? now()->toDateString();

        return [
            'judul' => 'DAFTAR NOMINATIF PENERIMAAN HONOR',
            'subjudul' => trim(($honor->kegiatanManmit->nama ?? '').' — '.$honor->jabatan.' ('.$honor->jenis_honor.')'),
            'tanggal' => TanggalIndonesiaHelper::format($isoTanggal),
            'ppk' => Pegawai::getPpkByDate($isoTanggal),
            'rows' => $rows,
            'total_bruto' => $totalBruto,
            'total_pph21' => $totalPph,
            'total_netto' => $totalNetto,
        ];
    }

    /**
     * @return array{
     *     judul: string,
     *     subjudul: string,
     *     tanggal: string,
     *     ppk: Pegawai|null,
     *     rows: list<array{
     *         no: int,
     *         nama: string,
     *         identitas: string,
     *         peran: string,
     *         volume: float,
     *         tarif: float,
     *         bruto: float,
     *         pph21_rate: float,
     *         pph21: float,
     *         netto: float
     *     }>,
     *     total_bruto: float,
     *     total_pph21: float,
     *     total_netto: float
     * }
     */
    public function buildFromKegiatan(Kegiatan $kegiatan, float $tarifPerUnit = 170_000.0, float $pph21Rate = 0.0): array
    {
        $kegiatan->loadMissing(['penugasans.pegawai', 'penugasans.mitra', 'penugasans.riwayatPengajuan']);

        $rows = [];
        $no = 1;
        $totalBruto = 0.0;
        $totalPph = 0.0;
        $totalNetto = 0.0;

        foreach ($kegiatan->penugasans as $p) {
            $status = $p->riwayatPengajuan->status ?? '';
            if (in_array($status, ['DITOLAK', 'DIBATALKAN'], true)) {
                continue;
            }

            $volume = max(1, (int) (($p->tgl_mulai_tugas && $p->tgl_akhir_tugas)
                ? (Carbon::parse($p->tgl_mulai_tugas)->diffInDays(Carbon::parse($p->tgl_akhir_tugas)) + 1)
                : 1));
            $bruto = $volume * $tarifPerUnit;
            $pph = round($bruto * $pph21Rate);
            $netto = $bruto - $pph;

            $isMitra = $p->mitra !== null;
            $nama = $isMitra ? (string) ($p->mitra->nama_1 ?? '-') : (string) ($p->pegawai->nama ?? '-');
            $identitas = $isMitra ? (string) ($p->mitra->id_sobat ?? '-') : (string) ($p->pegawai->nip ?? '-');

            $rows[] = [
                'no' => $no++,
                'nama' => $nama,
                'identitas' => $identitas,
                'peran' => $isMitra ? 'Mitra' : (string) ($p->pegawai->jabatan ?? 'Pegawai'),
                'volume' => (float) $volume,
                'tarif' => $tarifPerUnit,
                'bruto' => $bruto,
                'pph21_rate' => $pph21Rate,
                'pph21' => $pph,
                'netto' => $netto,
            ];

            $totalBruto += $bruto;
            $totalPph += $pph;
            $totalNetto += $netto;
        }

        $isoTanggal = TanggalIndonesiaHelper::isoDate($kegiatan->tgl_akhir_perjadin, now()->toDateString()) ?? now()->toDateString();

        return [
            'judul' => 'DAFTAR NOMINATIF TRANSPORT LOKAL / PERJADIN',
            'subjudul' => $kegiatan->nama,
            'tanggal' => TanggalIndonesiaHelper::format($isoTanggal),
            'ppk' => Pegawai::getPpkByDate($isoTanggal),
            'rows' => $rows,
            'total_bruto' => $totalBruto,
            'total_pph21' => $totalPph,
            'total_netto' => $totalNetto,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function renderPdf(array $data, string $filename = 'daftar_nominatif.pdf'): Response
    {
        return Pdf::loadView('pdf.keuangan.nominatif', $data)
            ->setPaper('legal', 'landscape')
            ->stream($filename);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function downloadExcel(array $data, string $filename = 'daftar_nominatif.xlsx'): BinaryFileResponse
    {
        $exportRows = array_map(
            static fn (array $r): array => [
                $r['no'],
                $r['nama'],
                $r['identitas'],
                $r['peran'],
                $r['volume'],
                $r['tarif'],
                $r['bruto'],
                $r['pph21'],
                $r['netto'],
            ],
            $data['rows'] ?? []
        );

        $export = new class($exportRows) implements FromArray, WithHeadings
        {
            /** @param list<list<int|float|string>> $rows */
            public function __construct(private readonly array $rows) {}

            /** @return list<list<int|float|string>> */
            public function array(): array
            {
                return $this->rows;
            }

            /** @return list<string> */
            public function headings(): array
            {
                // Sengaja TANPA rekening bank & NPWP (keputusan K1)
                return ['No', 'Nama', 'NIP / ID Sobat', 'Jabatan / Peran', 'Volume', 'Tarif (Rp)', 'Bruto (Rp)', 'PPh 21 (Rp)', 'Netto (Rp)'];
            }
        };

        return Excel::download($export, $filename);
    }
}
