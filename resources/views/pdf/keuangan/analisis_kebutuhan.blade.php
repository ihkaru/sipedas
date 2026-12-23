<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<style>
  body { font-family: DejaVu Sans, sans-serif; font-size: 10.5px; color: #111; line-height: 1.5; }
  h2 { text-align: center; text-decoration: underline; margin-bottom: 14px; }
  table.meta { width: 100%; border-collapse: collapse; margin: 10px 0; }
  table.meta td { border: 1px solid #333; padding: 6px; vertical-align: top; }
  table.meta td.lbl { width: 32%; background: #f1f5f9; font-weight: bold; }
  .sig { width: 100%; margin-top: 28px; border-collapse: collapse; }
  .sig td { width: 50%; text-align: center; vertical-align: top; }
</style>
</head>
<body>
  <div style="text-align:center;font-weight:bold;margin-bottom:6px;">{{ strtoupper($satker) }}</div>
  <h2>ANALISIS KEBUTUHAN ANGGARAN (RINGKAS)</h2>
  <table class="meta">
    <tr><td class="lbl">Rangkaian / Survei Induk</td><td>{{ $manmit->nama ?? '-' }}</td></tr>
    <tr><td class="lbl">Sub-Kegiatan</td><td>{{ $kegiatan->nama }}</td></tr>
    <tr><td class="lbl">Penanggung Jawab</td><td>{{ $kegiatan->pj->nama ?? '-' }}</td></tr>
    <tr><td class="lbl">Periode Pelaksanaan</td><td>{{ $periode ?? \App\Services\Keuangan\TanggalIndonesiaHelper::range($kegiatan->tgl_awal_perjadin, $kegiatan->tgl_akhir_perjadin) }}</td></tr>
    <tr><td class="lbl">Jumlah Penugasan (ST)</td><td>{{ $jumlah_penugasan }} orang/penugasan</td></tr>
    <tr><td class="lbl">Estimasi Kebutuhan Dana</td><td><strong>Rp {{ number_format($estimasi_nominal, 0, ',', '.') }},-</strong> ({{ $terbilang }})</td></tr>
    <tr><td class="lbl">Dasar Urgensi &amp; Justifikasi</td><td>{{ $uraian_singkat }}</td></tr>
  </table>
  <p style="font-size:8.5px;color:#555;">Dokumen 1 halaman ringkas untuk lampiran pengajuan Form Permintaan (FP) pada Backoffice Selindo (BOS).</p>
  <table class="sig">
    <tr>
      <td>Pejabat Pembuat Komitmen<br><br><br><br><strong>{{ $ppk->nama ?? '..............................' }}</strong><br>NIP. {{ $ppk->nip ?? '..............................' }}</td>
      <td>{{ $ibukota }}, {{ $tanggal }}<br>Penanggung Jawab Kegiatan<br><br><br><br><strong>{{ $kegiatan->pj->nama ?? '..............................' }}</strong><br>NIP. {{ $kegiatan->pj->nip ?? '..............................' }}</td>
    </tr>
  </table>
</body>
</html>
