<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<style>
  body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #111; line-height: 1.6; }
  h2 { text-align: center; text-decoration: underline; margin-bottom: 18px; }
  table.meta { width: 100%; border-collapse: collapse; margin: 10px 0; }
  table.meta td { padding: 3px 2px; vertical-align: top; }
  .sig { width: 100%; margin-top: 32px; border-collapse: collapse; }
  .sig td { width: 50%; text-align: center; vertical-align: top; }
</style>
</head>
<body>
  <div style="text-align:center;font-weight:bold;margin-bottom:8px;">BADAN PUSAT STATISTIK<br>{{ strtoupper($satker) }}</div>
  <h2>SURAT PERNYATAAN TIDAK MENGGUNAKAN KENDARAAN DINAS</h2>
  <p>Yang bertanda tangan di bawah ini:</p>
  <table class="meta">
    <tr><td style="width:28%;">Nama</td><td style="width:3%;">:</td><td>{{ $nama }}</td></tr>
    <tr><td>{{ $identitas_label }}</td><td>:</td><td>{{ $identitas }}</td></tr>
    <tr><td>Jabatan</td><td>:</td><td>{{ $jabatan }}</td></tr>
  </table>
  <p>Dengan ini menyatakan dengan sesungguhnya bahwa dalam melaksanakan tugas <strong>{{ $kegiatan }}</strong> tujuan <strong>{{ $tujuan }}</strong> pada tanggal <strong>{{ $tgl_mulai }}</strong> s.d. <strong>{{ $tgl_akhir }}</strong> berdasarkan <strong>{{ $nomor_referensi_label }}: {{ $nomor_referensi }}</strong>, saya <strong>tidak menggunakan kendaraan dinas operasional kantor</strong>.</p>
  <p>Demikian surat pernyataan ini saya buat dengan sebenar-benarnya untuk digunakan sebagai kelengkapan administrasi pertanggungjawaban keuangan.</p>
  <table class="sig">
    <tr>
      <td>Mengetahui,<br>Pejabat Pembuat Komitmen<br><br><br><br><strong>{{ $ppk->nama ?? '..............................' }}</strong><br>NIP. {{ $ppk->nip ?? '..............................' }}</td>
      <td>{{ $ibukota }}, {{ $tanggal }}<br>Yang Membuat Pernyataan<br><br><br><br><strong>{{ $nama }}</strong><br>{{ $identitas_label }}. {{ $identitas }}</td>
    </tr>
  </table>
</body>
</html>
