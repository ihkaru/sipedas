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

  <table style="width: 100%; border-collapse: collapse; margin-top: -6px; margin-bottom: 6px; font-size: 8.2pt; color: #334155;">
    <tr>
      <td style="width: 55%;"></td>
      <td style="width: 45%;">
        <table style="width: 100%; border-collapse: collapse;">
          <tr>
            <td style="width: 44%; padding: 1px 0;">Tahun Anggaran</td>
            <td style="width: 5%; padding: 1px 0;">:</td>
            <td style="padding: 1px 0; font-weight: bold;">{{ $tahun_anggaran ?? date('Y') }}</td>
          </tr>
          @if(! empty($kode_akun))
          <tr>
            <td style="padding: 1px 0;">Kode Akun / MAK</td>
            <td style="padding: 1px 0;">:</td>
            <td style="padding: 1px 0;">{{ $kode_akun }}</td>
          </tr>
          @endif
          @if(! empty($nomor_fa))
          <tr>
            <td style="padding: 1px 0;">Detail FA</td>
            <td style="padding: 1px 0;">:</td>
            <td style="padding: 1px 0;">{{ $nomor_fa }}</td>
          </tr>
          @endif
          @if(! empty($nomor_bukti) && $nomor_bukti !== '-')
          <tr>
            <td style="padding: 1px 0;">No. Bukti</td>
            <td style="padding: 1px 0;">:</td>
            <td style="padding: 1px 0;">{{ $nomor_bukti }}</td>
          </tr>
          @endif
        </table>
      </td>
    </tr>
  </table>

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
    @if(($tax_amount ?? 0) > 0)
    <tr>
      <td class="lbl">Rincian Pajak</td>
      <td class="sep">:</td>
      <td>
        Potongan {{ $tax_label }}: Rp {{ number_format((float) $tax_amount, 0, ',', '.') }},-
        <br>Diterima bersih (Netto): <span class="amt-inline">Rp {{ number_format((float) $netto, 0, ',', '.') }},-</span>
      </td>
    </tr>
    @endif
  </table>

  @if(! empty($need_meterai))
    <p style="margin: 10px 0 0; font-size: 8pt; color: #475569; font-style: italic;">
      Catatan: Nilai transaksi mencapai ambang Rp5.000.000,- — wajib dibubuhi Bea Meterai Rp10.000,- (UU No. 10 Tahun 2020).
    </p>
  @endif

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
