<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<style>
  body { font-family: DejaVu Sans, sans-serif; font-size: 10.5px; color: #111; line-height: 1.5; }
  h2 { text-align: center; text-decoration: underline; margin-bottom: 12px; }
  table.meta { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
  table.meta td { padding: 2px 3px; }
  table.data { width: 100%; border-collapse: collapse; margin-top: 8px; }
  table.data th, table.data td { border: 1px solid #222; padding: 5px; }
  table.data th { background: #eef2f7; }
  .num { text-align: right; }
  .ctr { text-align: center; }
  .sig { width: 100%; margin-top: 26px; border-collapse: collapse; page-break-inside: avoid; }
  .sig td { width: 50%; text-align: center; vertical-align: top; }
</style>
</head>
<body>
  @include('pdf.keuangan._kop_bps')

  <h2>DAFTAR PENGELUARAN RIIL</h2>
  <p>Yang bertanda tangan di bawah ini:</p>
  <table class="meta">
    <tr><td style="width:26%;">Nama</td><td style="width:3%;">:</td><td>{{ $nama }}</td></tr>
    <tr><td>NIP / ID Sobat</td><td>:</td><td>{{ $identitas }}</td></tr>
    <tr><td>Jabatan</td><td>:</td><td>{{ $jabatan }}</td></tr>
  </table>
  <p>Berdasarkan SPD Nomor: <strong>{{ $nomor_spd }}</strong> tanggal <strong>{{ $tanggal }}</strong>, menyatakan pengeluaran riil yang tidak dapat diperoleh bukti-buktinya:</p>
  <table class="data">
    <thead><tr><th style="width:7%;">No</th><th>Uraian</th><th style="width:24%;">Jumlah (Rp)</th></tr></thead>
    <tbody>
      @foreach($pengeluaran as $i => $row)
      <tr>
        <td class="ctr">{{ $i + 1 }}</td>
        <td>{{ $row['uraian'] }}</td>
        <td class="num">{{ number_format($row['jumlah'], 0, ',', '.') }}</td>
      </tr>
      @endforeach
      <tr>
        <td colspan="2" style="text-align:right;font-weight:bold;">JUMLAH</td>
        <td class="num" style="font-weight:bold;">{{ number_format($total, 0, ',', '.') }}</td>
      </tr>
    </tbody>
  </table>
  <p>Terbilang: <em>{{ $terbilang }}</em></p>
  <table class="sig">
    <tr>
      <td>Mengetahui / Menyetujui,<br>Pejabat Pembuat Komitmen<br><br><br><br><strong>{{ $ppk->nama ?? '..............................' }}</strong><br>NIP. {{ $ppk->nip ?? '..............................' }}</td>
      <td>{{ $ibukota }}, {{ $tanggal }}<br>Pelaksana SPD<br><br><br><br><strong>{{ $nama }}</strong><br>{{ $identitas }}</td>
    </tr>
  </table>
</body>
</html>
