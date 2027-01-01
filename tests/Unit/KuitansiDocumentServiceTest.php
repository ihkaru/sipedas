<?php

namespace Tests\Unit;

use App\Models\Sipancong\Pengajuan;
use App\Services\Keuangan\KuitansiDocumentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class KuitansiDocumentServiceTest extends TestCase
{
    use RefreshDatabase;
    public function test_infers_mak_and_tax_preset_for_legacy_konsumsi_and_atk_rows(): void
    {
        $svc = new KuitansiDocumentService();

        $konsumsi = new Pengajuan([
            'uraian_pengajuan' => 'Konsumsi Makan Siang Pelatihan Petugas Pengolahan SPKRT 2026',
            'nominal_pengajuan' => 1_224_000,
            'nominal_dibayarkan' => 1_224_000,
            'tanggal_pembayaran' => '2026-11-25',
            'nomor_form_pembayaran' => '468',
        ]);
        $inf = $svc->inferDefaultsFromPengajuan($konsumsi);
        $this->assertSame('521211', $inf['kode_akun']);
        $this->assertSame('none', $inf['tax_preset']);
        $this->assertNotEmpty($inf['suggested_tax_note']);
        $this->assertSame('2026', $inf['tahun_anggaran']);
        $this->assertTrue($inf['is_vendor_expense']);
        $this->assertSame('FP-468', $inf['nomor_bukti']);

        $atk = new Pengajuan([
            'uraian_pengajuan' => 'Pembelian ATK Kegiatan Statistik Harga',
            'nominal_pengajuan' => 562_000,
            'tanggal_pengajuan' => '2026-11-18',
        ]);
        $infAtk = $svc->inferDefaultsFromPengajuan($atk);
        $this->assertSame('521811', $infAtk['kode_akun']);
        $this->assertSame('none', $infAtk['tax_preset']);
        $this->assertTrue($infAtk['is_vendor_expense']);
    }

    public function test_calculates_tax_and_meterai_accurately(): void
    {
        $svc = new KuitansiDocumentService();
        $pph23 = $svc->calculateTax(2_000_000, 'pph23_2');
        $this->assertSame(40_000.0, $pph23['amount']);
        $this->assertSame(1_960_000.0, $pph23['netto']);

        $custom = $svc->calculateTax(2_000_000, 'custom', 'PPh 23 Non-NPWP (4%)', 80_000);
        $this->assertSame('PPh 23 Non-NPWP (4%)', $custom['label']);
        $this->assertSame(80_000.0, $custom['amount']);
        $this->assertSame(1_920_000.0, $custom['netto']);

        $payload = $svc->buildPayload(
            keperluan: 'Konsumsi Pelatihan',
            nominal: 5_500_000,
            tanggal: '2026-11-25',
            namaPenerima: 'CV Katering Melati',
            identitasPenerima: 'NPWP 01.234.567.8-701.000',
            nomorBukti: 'FP-463',
            nomorSt: '-',
            tahunAnggaran: '2026',
            kodeAkun: '521211',
            taxPreset: 'pph23_2',
            nomorFa: '2905.QMA.001.052.A',
        );

        $this->assertTrue($payload['need_meterai']);
        $html = view('pdf.keuangan.kuitansi', $payload)->render();
        $this->assertStringContainsString('521211', $html);
        $this->assertStringContainsString('2905.QMA.001.052.A', $html);
        $this->assertStringContainsString('CV Katering Melati', $html);
        $this->assertStringContainsString('PPh 23 (2%)', $html);
        $this->assertStringContainsString('Bea Meterai', $html);
        $this->assertStringNotContainsString('Berdasarkan Surat Tugas', $html);
    }

    public function test_remembers_recent_payees_without_new_db_table(): void
    {
        Cache::forget('keuangan:kuitansi_recent_payees_v1');
        $svc = new KuitansiDocumentService();
        $svc->rememberPayee('Warung Sederhana', 'NPWP 12.345');
        $payees = $svc->getRecentPayees();
        $this->assertSame('NPWP 12.345', $payees['Warung Sederhana']);
    }
}
