<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<style>
  @page { margin: 20mm 20mm 20mm 22mm; }
  body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 9.8pt; color: #111; line-height: 1.48; }
  h2 { text-align: center; font-size: 11.5pt; font-weight: bold; margin: 0 0 16px; text-transform: uppercase; }
  table.meta { width: 100%; border-collapse: collapse; margin: 4px 0 8px; font-size: 9.6pt; }
  table.meta td { padding: 2px 3px; vertical-align: top; }
  table.meta td.lbl { width: 20%; }
  table.meta td.sep { width: 3%; text-align: center; }
  p { margin: 4px 0 8px; text-align: justify; }
  ol.decl { margin: 4px 0 10px; padding-left: 18px; }
  ol.decl li { margin-bottom: 10px; text-align: justify; }
  table.data { width: 100%; border-collapse: collapse; margin: 6px 0 4px; font-size: 9pt; }
  table.data th, table.data td { border: 1px solid #222; padding: 4px 6px; vertical-align: middle; }
  table.data th { background: #ffffff; font-weight: bold; text-align: center; }
  table.data tr.colnum td { text-align: center; font-size: 7.8pt; padding: 2px; background: #f3f4f6; }
  table.data tr.total td { font-weight: bold; }
  table.data tr.terbilang td { font-style: italic; text-align: left; padding: 4px 6px; }
  .num { text-align: right; white-space: nowrap; }
  .ctr { text-align: center; }
  .sig { width: 100%; margin-top: 28px; border-collapse: collapse; page-break-inside: avoid; font-size: 9.4pt; }
  .sig td { width: 50%; text-align: center; vertical-align: top; padding: 0 6px; }
  .space { height: 54px; }
</style>
</head>
<body>
  @php
    $idLabel = $identitas_label ?? 'NIP / ID Sobat';
    $dasarLbl = $dasar_label ?? 'Berdasarkan Surat Tugas (ST)';
    $tglSt = $tanggal_st ?? $tanggal;
    $pelaksanaRole = ! empty($is_mitra)
        ? 'Pelaksana Perjalanan Dinas'
        : "Pejabat Negara/Pegawai Negeri yang\nmelakukan perjalanan dinas";
  @endphp

  <h2>DAFTAR PENGELUARAN RIIL</h2>

  <p>Yang bertanda tangan di bawah ini :</p>
  <table class="meta">
    <tr><td class="lbl">Nama</td><td class="sep">:</td><td>{{ $nama }}</td></tr>
    <tr><td class="lbl">{{ $idLabel }}</td><td class="sep">:</td><td>{{ $identitas }}</td></tr>
    <tr><td class="lbl">Jabatan</td><td class="sep">:</td><td>{{ $jabatan }}</td></tr>
  </table>

  <p style="margin-bottom:2px;">{{ $dasarLbl }}</p>
  <p style="margin:0;">Tanggal : {{ $tglSt }}<br>Nomor : {{ $nomor_spd }}</p>

  <p style="margin-top:10px;">Dengan ini kami menyatakan dengan sesungguhnya bahwa :</p>

  <ol class="decl">
    <li>
      Biaya transport pegawai di bawah ini yang tidak dapat diperoleh bukti-bukti pengeluaran, meliputi :
      <table class="data">
        <thead>
          <tr>
            <th style="width:7%;">NO.</th>
            <th style="width:50%;">URAIAN</th>
            <th style="width:22%;">JUMLAH (RP)</th>
            <th style="width:21%;">KETERANGAN</th>
          </tr>
        </thead>
        <tbody>
          <tr class="colnum">
            <td>(1)</td><td>(2)</td><td>(3)</td><td>(4)</td>
          </tr>
          @forelse($pengeluaran as $i => $row)
          <tr>
            <td class="ctr">{{ $i + 1 }}.</td>
            <td>{{ $row['uraian'] }}</td>
            <td class="num">Rp. {{ number_format((float) $row['jumlah'], 0, ',', '.') }}</td>
            <td>{{ $row['keterangan'] ?? '' }}</td>
          </tr>
          @empty
          <tr>
            <td class="ctr">1.</td>
            <td style="color:#64748b;"><em>....................................................</em></td>
            <td class="num" style="color:#64748b;">Rp. ..............</td>
            <td></td>
          </tr>
          @endforelse
          <tr class="total">
            <td colspan="2" style="text-align:center;">JUMLAH</td>
            <td class="num">{{ ($has_pengeluaran ?? count($pengeluaran) > 0) ? 'Rp. '.number_format((float) $total, 0, ',', '.') : 'Rp. ..............' }}</td>
            <td></td>
          </tr>
          <tr class="terbilang">
            <td colspan="4">{{ $terbilang }}</td>
          </tr>
        </tbody>
      </table>
    </li>
    <li>
      Jumlah uang tersebut pada angka 1 di atas benar-benar dikeluarkan untuk pelaksanaan perjalanan dinas
      dimaksud dan apabila di kemudian hari terdapat kelebihan atas pembayaran, kami bersedia untuk
      menyetorkan kelebihan tersebut ke Kas Negara.
    </li>
  </ol>

  <p>Demikian pernyataan ini kami buat dengan sebenarnya, untuk dipergunakan sebagaimana mestinya.</p>

  <table class="sig">
    <tr>
      <td>
        Mengetahui / Menyetujui<br>
        Pejabat Pembuat Komitmen,
        <div class="space"></div>
        <strong><u>{{ $ppk->nama ?? '..............................' }}</u></strong><br>
        NIP. {{ $ppk->nip ?? '..............................' }}
      </td>
      <td>
        {{ $ibukota }}, {{ $tanggal }}<br>
        {!! nl2br(e($pelaksanaRole)) !!}
        <div class="space"></div>
        <strong><u>{{ $nama }}</u></strong><br>
        {{ $idLabel }}. {{ $identitas }}
      </td>
    </tr>
  </table>
</body>
</html>
