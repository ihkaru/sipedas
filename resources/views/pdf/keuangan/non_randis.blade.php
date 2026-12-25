<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<style>
  @page { margin: 22mm 22mm 22mm 24mm; }
  body { font-family: DejaVu Serif, "Times New Roman", serif; font-size: 10pt; color: #111; line-height: 1.55; }
  .title { text-align: center; font-weight: bold; font-size: 11pt; line-height: 1.4; margin: 0 0 18px; }
  .title .no { font-size: 9.8pt; margin-top: 2px; }
  table.meta { width: 100%; border-collapse: collapse; margin: 10px 0 14px 18px; font-size: 9.8pt; }
  table.meta td { padding: 2.5px 3px; vertical-align: top; }
  table.meta td.lbl { width: 27%; }
  table.meta td.sep { width: 3%; text-align: center; }
  p { margin: 6px 0 10px; text-align: justify; }
  p.italic-warn { font-style: italic; }
  .sig { width: 100%; margin-top: 32px; border-collapse: collapse; page-break-inside: avoid; font-size: 9.8pt; }
  .sig td { width: 52%; vertical-align: top; }
  .sig td.r { width: 48%; text-align: center; }
  .space { height: 56px; }
</style>
</head>
<body>
  <div class="title">
    <u>SURAT PERNYATAAN</u><br>
    TIDAK MENGGUNAKAN KENDARAAN DINAS
    <div class="no">{{ ! empty($is_spd) ? 'No. SPD' : 'No. ST' }}: {{ $nomor_referensi }}</div>
  </div>

  <p>Yang bertanda tangan di bawah ini:</p>

  <table class="meta">
    <tr><td class="lbl">Nama</td><td class="sep">:</td><td>{{ $nama }}</td></tr>
    <tr><td class="lbl">{{ $identitas_label }}</td><td class="sep">:</td><td>{{ $identitas }}</td></tr>
    <tr><td class="lbl">Pangkat/Golongan</td><td class="sep">:</td><td>{{ $pangkat_golongan ?? '-' }}</td></tr>
    <tr><td class="lbl">Jabatan</td><td class="sep">:</td><td>{{ $jabatan }}</td></tr>
    <tr><td class="lbl">Unit Kerja</td><td class="sep">:</td><td>{{ $unit_kerja ?? $satker }}</td></tr>
  </table>

  <p>
    Menerangkan bahwa dalam rangka melaksanakan perjalanan dinas untuk melaksanakan tugas
    <strong>{{ $kegiatan }}</strong> tujuan <strong>{{ $tujuan }}</strong> pada tanggal
    <strong>{{ $tgl_mulai }}</strong> s.d. <strong>{{ $tgl_akhir }}</strong> sesuai
    {{ $nomor_referensi_label }}: <strong>{{ $nomor_referensi }}</strong>,
    saya benar-benar <strong>tidak menggunakan kendaraan dinas</strong>.
  </p>

  <p>
    Demikian pernyataan ini saya buat dengan sebenar-benarnya untuk digunakan sebagaimana mestinya.
    <span class="italic-warn">
      Apabila terdapat kekeliruan dalam pertanggungjawaban {{ ! empty($is_spd) ? 'SPD' : 'ST' }} dan mengakibatkan kerugian negara,
      saya bersedia dituntut sesuai peraturan yang berlaku dan mengembalikan biaya transport lokal yang sudah terlanjur saya terima ke kas negara.
    </span>
  </p>

  <table class="sig">
    <tr>
      <td></td>
      <td class="r">
        {{ $ibukota }}, {{ $tanggal }}<br>
        Pelaksana Perjalanan Dinas
        <div class="space"></div>
        <strong><u>{{ $nama }}</u></strong><br>
        {{ $identitas_label }}. {{ $identitas }}
      </td>
    </tr>
  </table>
</body>
</html>
