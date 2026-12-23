<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<style>
  body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #111; line-height: 1.45; }
  h2 { text-align: center; text-decoration: underline; margin-bottom: 10px; }
  table.data { width: 100%; border-collapse: collapse; margin-top: 10px; }
  table.data th, table.data td { border: 1px solid #222; padding: 5px; }
  table.data th { background: #eef2f7; }
  .num { text-align: right; }
  .ctr { text-align: center; }
  .sig { width: 100%; margin-top: 24px; border-collapse: collapse; page-break-inside: avoid; }
  .sig td { width: 50%; text-align: center; vertical-align: top; }
</style>
</head>
<body>
  @include('pdf.keuangan._kop_bps')

  <h2>RINCIAN BIAYA PERJALANAN DINAS</h2>
  <p>Lampiran SPD Nomor: <strong>{{ $nomor_spd }}</strong> | Tanggal: <strong>{{ $tanggal }}</strong></p>
  <table class="data">
    <thead><tr><th style="width:6%;">No</th><th>Perincian Biaya</th><th style="width:22%;">Jumlah (Rp)</th><th style="width:22%;">Keterangan</th></tr></thead>
    <tbody>
      @foreach($items as $i => $it)
      <tr>
        <td class="ctr">{{ $i + 1 }}</td>
        <td>{{ $it['uraian'] }}</td>
        <td class="num">{{ number_format($it['jumlah'], 0, ',', '.') }}</td>
        <td>{{ $it['keterangan'] }}</td>
      </tr>
      @endforeach
      <tr>
        <td colspan="2" style="text-align:right;font-weight:bold;">JUMLAH TOTAL</td>
        <td class="num" style="font-weight:bold;">{{ number_format($total, 0, ',', '.') }}</td>
        <td></td>
      </tr>
    </tbody>
  </table>
  <p>Terbilang: <em>{{ $terbilang }}</em></p>
  <table class="sig">
    <tr>
      <td>Pejabat Pembuat Komitmen<br><br><br><br><strong>{{ $ppk->nama ?? '..............................' }}</strong><br>NIP. {{ $ppk->nip ?? '..............................' }}</td>
      <td>{{ $ibukota }}, {{ $tanggal }}<br>Yang Menerima<br><br><br><br><strong>{{ $nama }}</strong><br>{{ $identitas }}</td>
    </tr>
  </table>
</body>
</html>
