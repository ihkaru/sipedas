<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<style>
  body { font-family: DejaVu Sans, sans-serif; font-size: 9px; color: #111; }
  h2, h3 { text-align: center; margin: 2px 0; }
  table { width: 100%; border-collapse: collapse; margin-top: 10px; }
  th, td { border: 1px solid #222; padding: 4px 5px; }
  th { background: #eef2f7; font-weight: bold; text-align: center; }
  .num { text-align: right; white-space: nowrap; }
  .ctr { text-align: center; }
  .total td { font-weight: bold; background: #f8fafc; }
  .sig { width: 100%; border: none; margin-top: 20px; page-break-inside: avoid; }
  .sig td { border: none; width: 50%; text-align: center; vertical-align: top; }
</style>
</head>
<body>
  @include('pdf.keuangan._kop_bps')

  <h2>{{ $judul }}</h2>
  <h3>{{ $subjudul }}</h3>
  <p style="text-align:center;margin:2px 0;font-size:8px;color:#444;">Catatan: Tanpa kolom rekening bank &amp; NPWP (dikelola langsung di SAKTI Supplier / CMS Bank).</p>
  <table>
    <thead>
      <tr>
        <th style="width:4%;">No</th>
        <th style="width:24%;">Nama</th>
        <th style="width:16%;">NIP / ID Sobat</th>
        <th style="width:14%;">Jabatan / Peran</th>
        <th style="width:7%;">Vol</th>
        <th style="width:9%;">Tarif (Rp)</th>
        <th style="width:10%;">Bruto (Rp)</th>
        <th style="width:7%;">PPh 21</th>
        <th style="width:9%;">Netto (Rp)</th>
      </tr>
    </thead>
    <tbody>
      @forelse($rows as $r)
      <tr>
        <td class="ctr">{{ $r['no'] }}</td>
        <td>{{ $r['nama'] }}</td>
        <td class="ctr">{{ $r['identitas'] }}</td>
        <td>{{ $r['peran'] }}</td>
        <td class="ctr">{{ number_format($r['volume'], 0, ',', '.') }}</td>
        <td class="num">{{ number_format($r['tarif'], 0, ',', '.') }}</td>
        <td class="num">{{ number_format($r['bruto'], 0, ',', '.') }}</td>
        <td class="num">{{ number_format($r['pph21'], 0, ',', '.') }}</td>
        <td class="num">{{ number_format($r['netto'], 0, ',', '.') }}</td>
      </tr>
      @empty
      <tr><td colspan="9" class="ctr">Belum ada penerima.</td></tr>
      @endforelse
      <tr class="total">
        <td colspan="6" style="text-align:right;">JUMLAH TOTAL</td>
        <td class="num">{{ number_format($total_bruto, 0, ',', '.') }}</td>
        <td class="num">{{ number_format($total_pph21, 0, ',', '.') }}</td>
        <td class="num">{{ number_format($total_netto, 0, ',', '.') }}</td>
      </tr>
    </tbody>
  </table>
  <table class="sig">
    <tr>
      <td></td>
      <td>
        {{ config('satker.ibukota', 'Mempawah') }}, {{ $tanggal }}<br>
        Pejabat Pembuat Komitmen<br><br><br><br>
        <strong>{{ $ppk->nama ?? '..............................' }}</strong><br>
        NIP. {{ $ppk->nip ?? '..............................' }}
      </td>
    </tr>
  </table>
</body>
</html>
