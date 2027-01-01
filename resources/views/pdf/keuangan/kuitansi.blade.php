<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<style>
  @page { margin: 18mm 20mm 18mm 20mm; }
  body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 9.8pt; color: #111; line-height: 1.48; }
  .bukti { text-align: right; font-size: 8.3pt; color: #334155; margin-top: -8px; margin-bottom: 6px; }
  h2 { text-align: center; font-size: 12pt; letter-spacing: 1px; margin: 10px 0 18px; }
  table.meta { width: 100%; border-collapse: collapse; font-size: 9.5pt; }
  table.meta td { padding: 3.5px 3px; vertical-align: top; }
  table.meta td.lbl { width: 31%; }
  table.meta td.sep { width: 3%; text-align: center; }
  .amt-inline { font-weight: bold; }
  .sig { width: 100%; margin-top: 30px; border-collapse: collapse; page-break-inside: avoid; font-size: 8.8pt; }
  .sig td { width: 33.33%; text-align: center; vertical-align: top; padding: 0 5px; }
  .sig td.left-note { text-align: center; }
  .space { height: 52px; }
  .ttd-name { font-weight: bold; text-decoration: underline; }
</style>
</head>
<body>
  @include('pdf.keuangan._kop_bps', ['kopRingkas' => true])

  @if(! empty($nomor_bukti) && $nomor_bukti !== '-')
    <div class="bukti">No. Bukti: {{ $nomor_bukti }}</div>
  @endif

  <h2>KUITANSI</h2>

  <table class="meta">
    <tr>
      <td class="lbl">Sudah terima dari</td>
      <td class="sep">:</td>
      <td>Kuasa Pengguna Anggaran {{ strtoupper($satker) }}</td>
    </tr>
    <tr>
      <td class="lbl">Uang sebanyak</td>
      <td class="sep">:</td>
      <td><span class="amt-inline">Rp {{ number_format((float) $nominal, 0, ',', '.') }},-</span></td>
    </tr>
    <tr>
      <td class="lbl">Untuk pembayaran</td>
      <td class="sep">:</td>
      <td>{{ $keperluan }}</td>
    </tr>
    @if(! empty($nomor_st) && $nomor_st !== '-')
    <tr>
      <td class="lbl">Berdasarkan Surat Tugas</td>
      <td class="sep">:</td>
      <td>
        Nomor: {{ $nomor_st }}
        @if(! empty($tanggal_st))<br>Tanggal: {{ $tanggal_st }}@endif
      </td>
    </tr>
    @endif
    @if(! empty($lokasi_tugas))
    <tr>
      <td class="lbl">Lokasi / Tujuan Kegiatan</td>
      <td class="sep">:</td>
      <td>{{ $lokasi_tugas }}</td>
    </tr>
    @endif
    <tr>
      <td class="lbl">Terbilang</td>
      <td class="sep">:</td>
      <td><em>{{ $terbilang }}</em></td>
    </tr>
  </table>

  <table class="sig">
    <tr>
      <td class="left-note">
        Lunas pada tanggal : .............<br><br>
        Bendahara Pengeluaran<br>
        {{ $satker }}
        <div class="space"></div>
        <span class="ttd-name">{{ $bendahara->nama ?? '..............................' }}</span><br>
        NIP. {{ $bendahara->nip ?? '..............................' }}
      </td>
      <td>
        <br>
        Setuju dibayar :<br>
        a.n. Kuasa Pengguna Anggaran<br>
        Pejabat Pembuat Komitmen
        <div class="space"></div>
        <span class="ttd-name">{{ $ppk->nama ?? '..............................' }}</span><br>
        NIP. {{ $ppk->nip ?? '..............................' }}
      </td>
      <td>
        {{ $ibukota }}, {{ $tanggal }}<br><br>
        Yang menerima,<br>&nbsp;
        <div class="space"></div>
        <span class="ttd-name">{{ $nama_penerima }}</span><br>
        @if(! empty($identitas_penerima) && $identitas_penerima !== '-')
          {{ $identitas_penerima }}
        @else
          &nbsp;
        @endif
      </td>
    </tr>
  </table>
</body>
</html>
