<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<style>
  body { font-family: DejaVu Sans, sans-serif; font-size: 10.5px; color: #111; line-height: 1.55; }
  h2 { text-align: center; margin: 0 0 4px; }
  h3 { text-align: center; font-weight: normal; margin: 0 0 16px; }
  h4 { margin: 12px 0 4px; }
  p { margin: 4px 0; text-align: justify; }
  .sig { width: 100%; margin-top: 28px; border-collapse: collapse; }
  .sig td { width: 50%; text-align: center; vertical-align: top; }
</style>
</head>
<body>
  <h2>KERANGKA ACUAN KERJA (KAK) INDUK</h2>
  <h3>{{ $manmit->nama }} — {{ $satker }}</h3>
  <h4>1. Latar Belakang</h4><p>{{ $kak['latar_belakang'] }}</p>
  <h4>2. Maksud dan Tujuan</h4><p>{{ $kak['maksud_tujuan'] }}</p>
  <h4>3. Sasaran</h4><p>{{ $kak['sasaran'] }}</p>
  <h4>4. Ruang Lingkup</h4><p>{{ $kak['ruang_lingkup'] }}</p>
  <h4>5. Keluaran (Output)</h4><p>{{ $kak['keluaran'] }}</p>
  <h4>6. Jadwal Pelaksanaan</h4><p>{{ $kak['jadwal_pelaksanaan'] }}</p>
  <p style="font-size:8.5px;color:#555;margin-top:14px;">Dokumen KAK Induk ini dibuat 1× per Rangkaian survei/kegiatan dan digunakan ulang lintas pengajuan terkait.</p>
  <table class="sig">
    <tr>
      <td></td>
      <td>{{ $ibukota }}, {{ $tanggal }}<br>Pejabat Pembuat Komitmen<br><br><br><br><strong>{{ $ppk->nama ?? '..............................' }}</strong><br>NIP. {{ $ppk->nip ?? '..............................' }}</td>
    </tr>
  </table>
</body>
</html>
