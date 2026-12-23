<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<style>
  body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #111; line-height: 1.5; }
  h2, h3 { text-align: center; margin: 2px 0; }
  table.data { width: 100%; border-collapse: collapse; margin-top: 10px; }
  table.data th, table.data td { border: 1px solid #222; padding: 4px; }
  table.data th { background: #eef2f7; }
  .ctr { text-align: center; }
  .page-break { page-break-before: always; }
  .sig { width: 100%; margin-top: 24px; border-collapse: collapse; page-break-inside: avoid; }
  .sig td { width: 50%; text-align: center; vertical-align: top; }
</style>
</head>
<body>
  @include('pdf.keuangan._kop_bps')

  <h2>KEPUTUSAN KUASA PENGGUNA ANGGARAN {{ strtoupper($satker) }}</h2>
  <h3>NOMOR: {{ $nomor_sk }}</h3>
  <h3>TENTANG PENETAPAN PETUGAS {{ strtoupper($jabatan) }} — {{ strtoupper($kegiatan_nama) }}</h3>
  <p><strong>MEMUTUSKAN:</strong></p>
  <p><strong>{{ $diktum_lampiran }}:</strong> Menetapkan nama-nama sebagaimana tercantum dalam Lampiran 1 Keputusan ini sebagai Petugas <strong>{{ $jabatan }}</strong> ({{ $jenis_honor }}) pada kegiatan <strong>{{ $kegiatan_nama }}</strong>.</p>
  <p><strong>KEDUA:</strong> Kepada petugas diberikan honorarium sebesar <strong>Rp {{ number_format($harga_per_satuan, 0, ',', '.') }}</strong> per {{ $satuan_honor }} sesuai alokasi masing-masing dan ketentuan yang berlaku.</p>
  <table class="sig">
    <tr>
      <td></td>
      <td>Ditetapkan di {{ $ibukota }}, {{ $tanggal }}<br>Kuasa Pengguna Anggaran<br><br><br><br><strong>{{ $kpa->nama ?? '..............................' }}</strong><br>NIP. {{ $kpa->nip ?? '..............................' }}</td>
    </tr>
  </table>
  <div class="page-break"></div>
  <div style="font-size:9px;text-align:right;">LAMPIRAN 1 — SK KPA Nomor: {{ $nomor_sk }}<br>Merujuk Diktum <strong>{{ $diktum_lampiran }}</strong></div>
  <h3>DAFTAR PETUGAS {{ strtoupper($jabatan) }} — {{ strtoupper($kegiatan_nama) }}</h3>
  <table class="data">
    <thead><tr><th style="width:6%;">No</th><th>Nama</th><th>ID Sobat</th><th>Jabatan</th><th style="width:12%;">Volume</th><th style="width:14%;">Satuan</th></tr></thead>
    <tbody>
      @forelse($lampiran as $row)
      <tr>
        <td class="ctr">{{ $row['no'] }}</td>
        <td>{{ $row['nama'] }}</td>
        <td class="ctr">{{ $row['id_sobat'] }}</td>
        <td>{{ $row['jabatan'] }}</td>
        <td class="ctr">{{ number_format($row['volume'], 0, ',', '.') }}</td>
        <td class="ctr">{{ $row['satuan'] }}</td>
      </tr>
      @empty
      <tr><td colspan="6" class="ctr">Belum ada petugas teralokasi.</td></tr>
      @endforelse
    </tbody>
  </table>
</body>
</html>
