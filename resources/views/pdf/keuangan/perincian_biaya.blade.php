<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<style>
  @page { margin: 18mm 18mm 18mm 18mm; }
  body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 9.2pt; color: #111; line-height: 1.42; }
  h2 { text-align: center; font-size: 11pt; font-weight: bold; margin: 0 0 12px; text-transform: uppercase; text-decoration: underline; }
  table.headmeta { width: 70%; border-collapse: collapse; margin-bottom: 10px; font-size: 9pt; }
  table.headmeta td { padding: 1.5px 3px; vertical-align: top; }
  table.headmeta td.lbl { width: 38%; }
  table.headmeta td.sep { width: 4%; text-align: center; }
  table.data { width: 100%; border-collapse: collapse; font-size: 8.8pt; }
  table.data th, table.data td { border: 1px solid #222; padding: 4px 6px; vertical-align: top; }
  table.data th { background: #ffffff; font-weight: bold; text-align: center; }
  table.data tr.colnum td { text-align: center; font-size: 7.8pt; padding: 2px; background: #f3f4f6; }
  table.inner { width: 100%; border-collapse: collapse; border: none; font-size: 8.8pt; }
  table.inner td { border: none; padding: 1.5px 2px; vertical-align: top; }
  table.inner td.lbl { width: 32%; }
  table.inner td.sep { width: 4%; }
  .num { text-align: right; white-space: nowrap; }
  .ctr { text-align: center; }
  .terbilang-row td { font-style: italic; text-align: center; padding: 4px; }
  .dual { width: 100%; margin-top: 20px; border-collapse: collapse; page-break-inside: avoid; font-size: 8.8pt; }
  .dual td { width: 50%; vertical-align: top; padding: 0 6px; }
  .dual .ttd { text-align: center; margin-top: 10px; }
  .space { height: 48px; }
  .rampung-title { text-align: center; font-weight: bold; font-size: 9.8pt; margin: 20px 0 10px; text-transform: uppercase; }
  table.rampung { width: 100%; border-collapse: collapse; page-break-inside: avoid; font-size: 8.8pt; }
  table.rampung td { vertical-align: top; padding: 2px 4px; }
  table.rampung td.kiri { width: 52%; }
  table.rampung td.kanan { width: 48%; text-align: center; }
  table.rampung-calc { width: 100%; border-collapse: collapse; font-size: 8.8pt; }
  table.rampung-calc td { padding: 2px 2px; }
  table.rampung-calc td.num { text-align: right; white-space: nowrap; }
</style>
</head>
<body>
  @php
    $lampLbl = $lampiran_label ?? 'Lampiran ST Nomor';
    $tglSt = $tanggal_st ?? $tanggal;
    $idLabel = $identitas_label ?? 'NIP';
    $dibayarSemulaVal = (float) ($dibayar_semula ?? 0);
    $sisaVal = (float) ($sisa_kurang_lebih ?? ($total - $dibayarSemulaVal));
    $sisaText = abs($sisaVal) < 0.01 ? 'Rp. -' : 'Rp. '.number_format($sisaVal, 0, ',', '.');
  @endphp

  <h2>PERINCIAN PERHITUNGAN BIAYA PERJALANAN DINAS</h2>

  <table class="headmeta">
    <tr><td class="lbl">{{ $lampLbl }}</td><td class="sep">:</td><td>{{ $nomor_spd }}</td></tr>
    <tr><td class="lbl">Tanggal</td><td class="sep">:</td><td>{{ $tglSt }}</td></tr>
  </table>

  <table class="data">
    <thead>
      <tr>
        <th style="width:6%;">No.</th>
        <th style="width:56%;">Perincian Biaya</th>
        <th style="width:20%;">Jumlah (Rp)</th>
        <th style="width:18%;">Keterangan</th>
      </tr>
    </thead>
    <tbody>
      <tr class="colnum">
        <td>(1)</td><td>(2)</td><td>(3)</td><td>(4)</td>
      </tr>
      <tr>
        <td class="ctr">1.</td>
        <td>
          <table class="inner">
            <tr><td class="lbl">Nama yang bertugas</td><td class="sep">:</td><td>{{ $nama }}</td></tr>
            <tr><td class="lbl">{{ $idLabel }}</td><td class="sep">:</td><td>{{ $identitas }}</td></tr>
            <tr><td class="lbl">Golongan</td><td class="sep">:</td><td>{{ $golongan ?? '-' }}</td></tr>
            <tr><td class="lbl">Tempat Tugas</td><td class="sep">:</td><td>{{ $tempat_tugas ?? '-' }}</td></tr>
            <tr><td class="lbl">Lamanya Tugas</td><td class="sep">:</td><td>{{ $lamanya_tugas ?? '-' }}</td></tr>
          </table>
        </td>
        <td></td>
        <td></td>
      </tr>
      @foreach($items as $idx => $it)
      <tr>
        <td class="ctr">{{ $idx === 0 ? '2.' : '' }}</td>
        <td>{{ $it['uraian'] }}</td>
        <td class="num">Rp. {{ number_format((float) $it['jumlah'], 0, ',', '.') }}</td>
        <td>{{ $it['keterangan'] ?? '' }}</td>
      </tr>
      @endforeach
      <tr>
        <td class="ctr">3.</td>
        <td><strong>Total</strong></td>
        <td class="num"><strong>Rp. {{ number_format((float) $total, 0, ',', '.') }}</strong></td>
        <td></td>
      </tr>
      <tr class="terbilang-row">
        <td colspan="4">{{ $terbilang }}</td>
      </tr>
    </tbody>
  </table>

  <table class="dual">
    <tr>
      <td>
        <em>Telah dibayar sejumlah</em><br>
        <strong><em>Rp. {{ number_format((float) $total, 0, ',', '.') }}</em></strong><br>
        ({{ $terbilang }})<br>
        Lunas pada tanggal :
        <div class="ttd">
          Bendahara Pengeluaran<br>
          {{ $satker }}
          <div class="space"></div>
          <strong><u>{{ $bendahara->nama ?? '..............................' }}</u></strong><br>
          NIP. {{ $bendahara->nip ?? '..............................' }}
        </div>
      </td>
      <td>
        <div style="text-align:right;margin-bottom:4px;">{{ $ibukota }}, {{ $tanggal }}</div>
        <em>Telah menerima uang sebesar</em><br>
        <strong><em>Rp. {{ number_format((float) $total, 0, ',', '.') }}</em></strong><br>
        ({{ $terbilang }})
        <div class="ttd">
          Yang menerima,<br>&nbsp;
          <div class="space"></div>
          <strong><u>{{ $nama }}</u></strong><br>
          {{ $idLabel }}. {{ $identitas }}
        </div>
      </td>
    </tr>
  </table>

  <div class="rampung-title">PERHITUNGAN SPD RAMPUNG</div>
  <table class="rampung">
    <tr>
      <td class="kiri">
        <table class="rampung-calc">
          <tr><td>Ditetapkan sejumlah</td><td>:</td><td class="num">Rp. {{ number_format((float) $total, 0, ',', '.') }}</td></tr>
          <tr><td>Yang telah dibayar semula</td><td>:</td><td class="num">Rp. {{ number_format($dibayarSemulaVal, 0, ',', '.') }}</td></tr>
          <tr><td>Sisa Kurang/Lebih</td><td>:</td><td class="num">{{ $sisaText }}</td></tr>
        </table>
      </td>
      <td class="kanan">
        Pejabat Pembuat Komitmen<br>
        {{ $satker }},
        <div class="space"></div>
        <strong><u>{{ $ppk->nama ?? '..............................' }}</u></strong><br>
        NIP. {{ $ppk->nip ?? '..............................' }}
      </td>
    </tr>
  </table>
</body>
</html>
