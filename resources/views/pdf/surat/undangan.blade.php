<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<style>
  @page { margin: 18mm 20mm 18mm 22mm; }
  body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 9.5pt; color: #111; line-height: 1.48; }
  table.meta { border-collapse: collapse; margin-bottom: 10px; font-size: 9.3pt; }
  table.meta td { padding: 1.5px 4px; vertical-align: top; }
  table.meta td.lbl { width: 108px; }
  table.meta td.sep { width: 12px; text-align: center; }
  .date-right { text-align: right; margin-bottom: 10px; }
  .yth { margin: 6px 0 12px; }
  p { margin: 0 0 9px; text-align: justify; }
  table.detail { width: 95%; margin: 6px 0 12px 18px; border-collapse: collapse; font-size: 9.2pt; }
  table.detail td { padding: 2.5px 4px; vertical-align: top; }
  table.detail td.lbl { width: 132px; }
  table.detail td.sep { width: 12px; text-align: center; }
  .sig { width: 100%; margin-top: 24px; border-collapse: collapse; page-break-inside: avoid; font-size: 9.3pt; }
  .sig td.spacer { width: 52%; }
  .sig td.ttd { width: 48%; text-align: center; vertical-align: top; }
  .space { height: 54px; }
  .page-break { page-break-before: always; }
  .lamp-meta { width: 48%; margin-left: 52%; font-size: 8.4pt; line-height: 1.35; margin-bottom: 12px; }
  .lamp-title { text-align: center; font-weight: bold; font-size: 10.5pt; margin: 4px 0 12px; text-transform: uppercase; }
  table.grid { width: 100%; border-collapse: collapse; font-size: 8.5pt; }
  table.grid th, table.grid td { border: 1px solid #222; padding: 5px 6px; vertical-align: middle; }
  table.grid th { background: #f1f5f9; font-weight: bold; text-align: center; }
  .ctr { text-align: center; }
  .ttd-cell { height: 28px; vertical-align: middle; font-size: 8pt; color: #334155; }
</style>
</head>
<body>
  @php
    $pembuka = match ($kategori) {
        'rapat' => 'Dalam rangka koordinasi dan evaluasi pelaksanaan kegiatan',
        'sosialisasi' => 'Dalam rangka pembinaan, sosialisasi, dan peningkatan sinergi kegiatan',
        default => 'Dalam rangka pelaksanaan kegiatan',
    };
  @endphp

  @include('pdf.keuangan._kop_bps', ['kopRingkas' => true])

  <div class="date-right">{{ $ibukota }}, {{ $tanggal_surat }}</div>

  <table class="meta">
    <tr><td class="lbl">Nomor</td><td class="sep">:</td><td>{{ $nomor_surat }}</td></tr>
    <tr><td class="lbl">Sifat</td><td class="sep">:</td><td>{{ $sifat }}</td></tr>
    <tr><td class="lbl">Lampiran</td><td class="sep">:</td><td>{{ $lampiran }}</td></tr>
    <tr><td class="lbl">Hal</td><td class="sep">:</td><td><strong>{{ $perihal }}</strong></td></tr>
  </table>

  <div class="yth">
    Yth. {{ $tujuan }}<br>
    di Tempat
  </div>

  <p>
    Dengan hormat,<br>
    {{ $pembuka }} <strong>{{ $kegiatan_nama }}</strong> pada {{ $satker }}, bersama ini kami mengundang Bapak/Ibu/Saudara/i untuk menghadiri kegiatan dimaksud yang akan diselenggarakan pada:
  </p>

  @if(! empty($sesi_jadwal))
    <p style="margin-bottom:4px;"><strong>Jadwal &amp; Metode Pelaksanaan (Blended / Bertahap):</strong></p>
    <table class="grid" style="margin: 2px 0 12px; font-size: 8.1pt;">
      <thead>
        <tr>
          <th style="width:5%;">No</th>
          <th style="width:18%;">Tahap / Sesi</th>
          <th style="width:17%;">Metode</th>
          <th style="width:22%;">Hari / Tanggal</th>
          <th style="width:12%;">Waktu</th>
          <th style="width:16%;">Tempat / Media</th>
          <th style="width:10%;">Ket. / JP</th>
        </tr>
      </thead>
      <tbody>
        @foreach($sesi_jadwal as $sesi)
          <tr>
            <td class="ctr">{{ $sesi['no'] }}</td>
            <td>{{ $sesi['nama_sesi'] }}</td>
            <td class="ctr">{{ $sesi['metode_label'] }}</td>
            <td>{{ $sesi['hari_tanggal'] }}</td>
            <td class="ctr">{{ $sesi['waktu'] }}</td>
            <td>{{ $sesi['tempat_media'] !== '' ? $sesi['tempat_media'] : '-' }}</td>
            <td class="ctr">{{ $sesi['jp_catatan'] !== '' ? $sesi['jp_catatan'] : '-' }}</td>
          </tr>
        @endforeach
      </tbody>
    </table>
    @if($agenda !== '' || $pakaian !== '' || $catatan !== '')
      <table class="detail">
        @if($agenda !== '')
          <tr><td class="lbl">Agenda</td><td class="sep">:</td><td>{{ $agenda }}</td></tr>
        @endif
        @if($tautan_daring !== '')
          <tr><td class="lbl">Tautan Daring</td><td class="sep">:</td><td>{{ $tautan_daring }}</td></tr>
        @endif
        @if($pakaian !== '')
          <tr><td class="lbl">Pakaian / Perlengkapan</td><td class="sep">:</td><td>{{ $pakaian }}</td></tr>
        @endif
        @if($catatan !== '')
          <tr><td class="lbl">Catatan</td><td class="sep">:</td><td>{{ $catatan }}</td></tr>
        @endif
      </table>
    @endif
  @else
    <table class="detail">
      <tr><td class="lbl">Hari / Tanggal</td><td class="sep">:</td><td>{{ $hari_tanggal }}</td></tr>
      <tr><td class="lbl">Waktu</td><td class="sep">:</td><td>{{ $waktu }}</td></tr>
      <tr><td class="lbl">Tempat</td><td class="sep">:</td><td>{{ $tempat }}</td></tr>
      @if($tautan_daring !== '')
        <tr><td class="lbl">Tautan Daring</td><td class="sep">:</td><td>{{ $tautan_daring }}</td></tr>
      @endif
      <tr><td class="lbl">Agenda</td><td class="sep">:</td><td>{{ $agenda }}</td></tr>
      @if($pakaian !== '')
        <tr><td class="lbl">Pakaian / Perlengkapan</td><td class="sep">:</td><td>{{ $pakaian }}</td></tr>
      @endif
      @if($catatan !== '')
        <tr><td class="lbl">Catatan</td><td class="sep">:</td><td>{{ $catatan }}</td></tr>
      @endif
    </table>
  @endif

  <p>
    Mengingat pentingnya kegiatan tersebut, dimohon kesediaan Bapak/Ibu/Saudara/i untuk hadir tepat waktu. Atas perhatian dan kehadirannya, diucapkan terima kasih.
  </p>

  <table class="sig">
    <tr>
      <td class="spacer"></td>
      <td class="ttd">
        {{ $ttd_jabatan }},
        <div class="space"></div>
        <strong><u>{{ $ttd_nama }}</u></strong><br>
        NIP. {{ $ttd_nip }}
      </td>
    </tr>
  </table>

  @if($sertakan_daftar_peserta)
    <div class="page-break"></div>
    <div class="lamp-meta">
      <strong>LAMPIRAN I</strong><br>
      Surat Nomor: {{ $nomor_surat }}<br>
      Tanggal: {{ $tanggal_surat }}
    </div>
    <div class="lamp-title">DAFTAR PESERTA TERUNDANG<br>{{ $kegiatan_nama }}</div>
    <table class="grid">
      <thead>
        <tr>
          <th style="width:6%;">No</th>
          <th style="width:36%;">Nama</th>
          <th style="width:22%;">NIP / ID Sobat</th>
          <th style="width:18%;">Unsur</th>
          <th style="width:18%;">Peran</th>
        </tr>
      </thead>
      <tbody>
        @foreach($peserta as $p)
          <tr>
            <td class="ctr">{{ $p['no'] }}</td>
            <td>{{ $p['nama'] }}</td>
            <td class="ctr">{{ $p['identitas'] }}</td>
            <td class="ctr">{{ $p['unsur'] }}</td>
            <td>{{ $p['peran'] }}</td>
          </tr>
        @endforeach
      </tbody>
    </table>
  @endif

  @if($sertakan_daftar_hadir)
    <div class="page-break"></div>
    <div class="lamp-meta">
      <strong>LAMPIRAN {{ $sertakan_daftar_peserta ? 'II' : 'I' }}</strong><br>
      Surat Nomor: {{ $nomor_surat }}<br>
      Tanggal: {{ $tanggal_surat }}
    </div>
    <div class="lamp-title">DAFTAR HADIR PESERTA<br>{{ $kegiatan_nama }}</div>
    <table class="detail" style="margin: 0 0 10px 0; font-size: 8.6pt;">
      <tr><td class="lbl">Hari / Tanggal</td><td class="sep">:</td><td>{{ $hadir_hari_tanggal ?? $hari_tanggal }}</td></tr>
      <tr><td class="lbl">Waktu / Tempat</td><td class="sep">:</td><td>{{ $hadir_waktu ?? $waktu }} &middot; {{ $hadir_tempat ?? $tempat }}</td></tr>
    </table>
    <table class="grid">
      <thead>
        <tr>
          <th style="width:6%;">No</th>
          <th style="width:31%;">Nama</th>
          <th style="width:19%;">NIP / ID Sobat</th>
          <th style="width:18%;">Unsur / Peran</th>
          <th colspan="2" style="width:26%;">Tanda Tangan</th>
        </tr>
      </thead>
      <tbody>
        @forelse($peserta as $p)
          <tr>
            <td class="ctr">{{ $p['no'] }}</td>
            <td>{{ $p['nama'] }}</td>
            <td class="ctr">{{ $p['identitas'] }}</td>
            <td>{{ $p['unsur'] }}<br><span style="font-size:7.6pt;color:#475569;">{{ $p['peran'] }}</span></td>
            @if($p['no'] % 2 === 1)
              <td class="ttd-cell" style="width:13%;">{{ $p['no'] }}.</td>
              <td class="ttd-cell" style="width:13%;">&nbsp;</td>
            @else
              <td class="ttd-cell" style="width:13%;">&nbsp;</td>
              <td class="ttd-cell" style="width:13%;">{{ $p['no'] }}.</td>
            @endif
          </tr>
        @empty
          @for($i = 1; $i <= 10; $i++)
            <tr>
              <td class="ctr">{{ $i }}</td>
              <td class="ttd-cell">&nbsp;</td>
              <td class="ttd-cell">&nbsp;</td>
              <td class="ttd-cell">&nbsp;</td>
              @if($i % 2 === 1)
                <td class="ttd-cell" style="width:13%;">{{ $i }}.</td>
                <td class="ttd-cell" style="width:13%;">&nbsp;</td>
              @else
                <td class="ttd-cell" style="width:13%;">&nbsp;</td>
                <td class="ttd-cell" style="width:13%;">{{ $i }}.</td>
              @endif
            </tr>
          @endfor
        @endforelse
      </tbody>
    </table>
    <table class="sig">
      <tr>
        <td class="spacer"></td>
        <td class="ttd">
          {{ $ibukota }}, {{ $tanggal_surat }}<br>
          {{ $ttd_jabatan }},
          <div class="space"></div>
          <strong><u>{{ $ttd_nama }}</u></strong><br>
          NIP. {{ $ttd_nip }}
        </td>
      </tr>
    </table>
  @endif
</body>
</html>
