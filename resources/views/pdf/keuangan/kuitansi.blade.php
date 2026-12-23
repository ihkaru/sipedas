<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<style>
  body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #111; line-height: 1.5; }
  .box { border: 1.5px solid #222; padding: 18px 22px; }
  h2 { text-align: center; text-decoration: underline; margin: 0 0 12px; }
  table.meta { width: 100%; border-collapse: collapse; }
  table.meta td { padding: 4px 2px; vertical-align: top; }
  .sig { width: 100%; margin-top: 28px; border-collapse: collapse; page-break-inside: avoid; }
  .sig td { width: 50%; text-align: center; vertical-align: top; }
  .amt { display: inline-block; border: 1px solid #222; padding: 4px 12px; font-weight: bold; font-size: 13px; background: #f8fafc; }
</style>
</head>
<body>
  <div class="box">
    @include('pdf.keuangan._kop_bps')
    <div style="text-align:right;font-size:10px;">No. Bukti: <strong>{{ $nomor_bukti }}</strong></div>
    <h2>KUITANSI</h2>
    <table class="meta">
      <tr><td style="width:28%;">Sudah terima dari</td><td style="width:3%;">:</td><td>Pejabat Pembuat Komitmen {{ $satker }}</td></tr>
      <tr><td>Uang sebanyak</td><td>:</td><td><em>{{ $terbilang }}</em></td></tr>
      <tr><td>Untuk pembayaran</td><td>:</td><td>{{ $keperluan }}</td></tr>
      <tr><td>Penerima</td><td>:</td><td>{{ $nama_penerima }} @if($identitas_penerima !== '-') ({{ $identitas_penerima }}) @endif</td></tr>
      <tr><td>Jumlah</td><td>:</td><td><span class="amt">Rp {{ number_format($nominal, 0, ',', '.') }},-</span></td></tr>
    </table>
    <table class="sig">
      <tr>
        <td>Mengetahui / Setuju Dibayar,<br>Pejabat Pembuat Komitmen<br><br><br><br><strong>{{ $ppk->nama ?? '..............................' }}</strong><br>NIP. {{ $ppk->nip ?? '..............................' }}</td>
        <td>{{ $ibukota }}, {{ $tanggal }}<br>Lunas Dibayar / Bendahara Pengeluaran<br><br><br><br><strong>{{ $bendahara->nama ?? '..............................' }}</strong><br>NIP. {{ $bendahara->nip ?? '..............................' }}</td>
      </tr>
    </table>
  </div>
</body>
</html>
