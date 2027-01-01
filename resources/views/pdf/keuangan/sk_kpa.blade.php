<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<style>
  @page { margin: 18mm 20mm 18mm 22mm; }
  body { font-family: DejaVu Serif, "Bookman Old Style", "Times New Roman", serif; font-size: 9pt; color: #111; line-height: 1.42; }
  .instansi { text-align: center; font-size: 10.5pt; font-weight: bold; line-height: 1.25; margin-bottom: 12px; }
  .sk-head { text-align: center; font-size: 9.2pt; font-weight: bold; line-height: 1.32; margin-bottom: 10px; }
  .sk-head .sub { font-weight: normal; margin: 3px 0; }
  table.kons { width: 100%; border-collapse: collapse; font-size: 8.7pt; margin-bottom: 6px; }
  table.kons td { padding: 2px 3px; vertical-align: top; text-align: justify; }
  table.kons td.lbl { width: 20%; text-align: left; }
  table.kons td.sep { width: 3%; text-align: center; }
  table.kons ol { margin: 0; padding-left: 16px; }
  table.kons ol li { margin-bottom: 2px; text-align: justify; }
  .memutuskan { text-align: center; font-weight: bold; margin: 10px 0 6px; letter-spacing: 0.4px; }
  .sig { width: 100%; margin-top: 20px; border-collapse: collapse; page-break-inside: avoid; font-size: 8.8pt; }
  .sig td { width: 52%; vertical-align: top; }
  .sig td.r { width: 48%; text-align: left; }
  .sig .center-ttd { text-align: center; }
  .space { height: 48px; }
  .tembusan { margin-top: 16px; font-size: 8pt; line-height: 1.35; page-break-inside: avoid; }
  .tembusan ol { margin: 2px 0 0; padding-left: 16px; }
  .page-break { page-break-before: always; }
  .lamp-head { width: 52%; margin-left: 48%; font-size: 8.5pt; line-height: 1.32; margin-bottom: 14px; }
  .lamp-title { text-align: center; font-weight: bold; font-size: 9.2pt; margin: 10px 0 12px; }
  table.data { width: 100%; border-collapse: collapse; font-size: 8.4pt; }
  table.data th, table.data td { border: 1px solid #222; padding: 4px 5px; vertical-align: middle; }
  table.data th { background: #ffffff; font-weight: bold; text-align: center; }
  table.data tr.colnum td { background: #f3f4f6; text-align: center; font-size: 7.5pt; padding: 2px; }
  .ctr { text-align: center; }
  .num { text-align: right; white-space: nowrap; }
</style>
</head>
<body>
  @php
    $satkerLengkapUpper = strtoupper((string) ($satker_lengkap ?? $satker));
    $kabkotUpper = strtoupper((string) ($kabkot ?? 'KABUPATEN MEMPAWAH'));
    $provinsiNama = (string) ($provinsi ?? 'Kalimantan Barat');
    $tahunAnggaran = (int) ($tahun ?? now()->year);
    $dipaNo = (string) ($dipa_nomor ?? "SP DIPA-054.01.2.428403/{$tahunAnggaran}");
    $dipaTgl = (string) ($dipa_tanggal ?? '1 Desember '.($tahunAnggaran - 1));
    $kpaNama = $kpa->nama ?? '..............................';
    $kpaNip = $kpa->nip ?? '..............................';
    $isPerubahan = ! empty($is_perubahan) && is_array($parent_sk ?? null);
    $ordinalMap = [1 => 'KESATU', 2 => 'KEDUA', 3 => 'KETIGA', 4 => 'KEEMPAT', 5 => 'KELIMA'];
    $ordinalPerubahan = $ordinalMap[(int) ($perubahan_ke ?? 1)] ?? ('KE-'.(int) ($perubahan_ke ?? 1));
  @endphp

  @include('pdf.keuangan._kop_bps', ['kopVariant' => 'center'])

  <div class="sk-head">
    KEPUTUSAN KUASA PENGGUNA ANGGARAN<br>
    {{ $satkerLengkapUpper }}<br>
    NOMOR: {{ $nomor_sk }}
    <div class="sub">TENTANG</div>
    @if($isPerubahan)
      PERUBAHAN {{ $ordinalPerubahan }} ATAS KEPUTUSAN KUASA PENGGUNA ANGGARAN<br>
      NOMOR {{ $parent_sk['nomor'] ?? '-' }} TANGGAL {{ strtoupper((string) ($parent_sk['tanggal'] ?? '-')) }}<br>
      TENTANG PENETAPAN PETUGAS {{ strtoupper($jabatan) }} ({{ strtoupper($jenis_honor) }})<br>
    @else
      PENETAPAN PETUGAS {{ strtoupper($jabatan) }} ({{ strtoupper($jenis_honor) }})<br>
    @endif
    {{ strtoupper($kegiatan_nama) }} {{ $satkerLengkapUpper }}<br>
    TAHUN ANGGARAN {{ $tahunAnggaran }}
    <div class="sub" style="margin-top:8px;">KUASA PENGGUNA ANGGARAN {{ $satkerLengkapUpper }},</div>
  </div>

  <table class="kons">
    <tr>
      <td class="lbl">Menimbang</td>
      <td class="sep">:</td>
      <td>bahwa untuk kelancaran pelaksanaan kegiatan {{ $kegiatan_nama }} Tahun Anggaran {{ $tahunAnggaran }}, perlu menetapkan Petugas {{ $jabatan }} ({{ $jenis_honor }}) dengan Keputusan Kuasa Pengguna Anggaran {{ $satker_lengkap ?? $satker }} Tahun Anggaran {{ $tahunAnggaran }}.</td>
    </tr>
    <tr>
      <td class="lbl">Mengingat</td>
      <td class="sep">:</td>
      <td>
        <ol>
          <li>Undang-Undang Nomor 16 Tahun 1997 tentang Statistik (Lembaran Negara Republik Indonesia Tahun 1997 Nomor 39, Tambahan Lembaran Negara Republik Indonesia Nomor 3683);</li>
          <li>Undang-Undang Nomor 17 Tahun 2003 tentang Keuangan Negara;</li>
          <li>Undang-Undang Nomor 1 Tahun 2004 tentang Perbendaharaan Negara;</li>
          <li>Peraturan Pemerintah Nomor 51 Tahun 1999 tentang Penyelenggaraan Statistik;</li>
          <li>Peraturan Pemerintah Nomor 45 Tahun 2013 tentang Tata Cara Pelaksanaan Anggaran Pendapatan dan Belanja Negara sebagaimana telah diubah dengan Peraturan Pemerintah Nomor 50 Tahun 2018;</li>
          <li>Peraturan Presiden Nomor 86 Tahun 2007 tentang Badan Pusat Statistik;</li>
          <li>Peraturan Menteri Keuangan tentang Tata Cara Pembayaran dalam rangka Pelaksanaan Anggaran Pendapatan dan Belanja Negara yang berlaku;</li>
          <li>Peraturan Menteri Keuangan tentang Standar Biaya Masukan Tahun Anggaran {{ $tahunAnggaran }};</li>
          <li>Peraturan Badan Pusat Statistik Nomor 7 Tahun 2020 tentang Organisasi dan Tata Kerja Badan Pusat Statistik;</li>
          <li>Peraturan Badan Pusat Statistik Nomor 5 Tahun 2023 tentang Organisasi dan Tata Kerja BPS Provinsi dan BPS Kabupaten/Kota{{ ! empty($sk_kpa_pusat) ? ';' : '.' }}</li>
          @if(! empty($sk_kpa_pusat))
          <li>{{ rtrim((string) $sk_kpa_pusat, '.;') }}.</li>
          @endif
        </ol>
      </td>
    </tr>
    <tr>
      <td class="lbl">Memperhatikan</td>
      <td class="sep">:</td>
      <td>
        Daftar Isian Pelaksanaan Anggaran (DIPA) {{ $satker_lengkap ?? $satker }} Nomor: {{ $dipaNo }} tanggal {{ $dipaTgl }} Tahun Anggaran {{ $tahunAnggaran }}@if($isPerubahan); serta Keputusan Kuasa Pengguna Anggaran {{ $satker_lengkap ?? $satker }} Nomor {{ $parent_sk['nomor'] ?? '-' }} tanggal {{ $parent_sk['tanggal'] ?? '-' }}@endif.
      </td>
    </tr>
  </table>

  <div class="memutuskan">MEMUTUSKAN :</div>

  <table class="kons">
    <tr>
      <td class="lbl">Menetapkan</td>
      <td class="sep">:</td>
      <td>KEPUTUSAN KUASA PENGGUNA ANGGARAN {{ $satkerLengkapUpper }} TENTANG PENETAPAN PETUGAS {{ strtoupper($jabatan) }} ({{ strtoupper($jenis_honor) }}) {{ strtoupper($kegiatan_nama) }} TAHUN ANGGARAN {{ $tahunAnggaran }}.</td>
    </tr>
    <tr>
      <td class="lbl"><strong>{{ $diktum_lampiran }}</strong></td>
      <td class="sep">:</td>
      <td>Mengangkat mereka yang namanya tersebut dalam kolom 2 (dua) Lampiran 1 (satu) sebagai Petugas {{ $jabatan }} ({{ $jenis_honor }}) pada kegiatan {{ $kegiatan_nama }} {{ $satker_lengkap ?? $satker }} Tahun Anggaran {{ $tahunAnggaran }}.</td>
    </tr>
    <tr>
      <td class="lbl"><strong>KEDUA</strong></td>
      <td class="sep">:</td>
      <td>Pembayaran honorarium petugas sebagaimana dimaksud pada Diktum {{ $diktum_lampiran }} diberikan sebesar <strong>Rp {{ number_format((float) $harga_per_satuan, 0, ',', '.') }},-</strong> <em>({{ lcfirst(\App\Services\Keuangan\TerbilangHelper::rupiah((float) $harga_per_satuan)) }})</em> per {{ $satuan_honor }} sesuai alokasi masing-masing dan dibebankan pada DIPA {{ $satker_lengkap ?? $satker }} Nomor: {{ $dipaNo }} tanggal {{ $dipaTgl }}.</td>
    </tr>
    <tr>
      <td class="lbl"><strong>KETIGA</strong></td>
      <td class="sep">:</td>
      <td>Keputusan ini mulai berlaku mulai tanggal {{ $tanggal_berlaku ?? $tanggal }}, dengan ketentuan apabila di kemudian hari terdapat kekeliruan akan diadakan perbaikan sebagaimana mestinya.</td>
    </tr>
  </table>

  <table class="sig">
    <tr>
      <td></td>
      <td class="r">
        <table style="width:100%;border-collapse:collapse;font-size:8.7pt;">
          <tr><td style="width:42%;padding:0;">Ditetapkan di</td><td style="padding:0;">{{ $ibukota }}</td></tr>
          <tr><td style="padding:0;">Pada tanggal</td><td style="padding:0;">{{ $tanggal }}</td></tr>
        </table>
        <div class="center-ttd" style="margin-top:8px;">
          KUASA PENGGUNA ANGGARAN<br>
          {{ $satkerLengkapUpper }},
          <div class="space"></div>
          <strong><u>{{ strtoupper($kpaNama) }}</u></strong><br>
          NIP. {{ $kpaNip }}
        </div>
      </td>
    </tr>
  </table>

  <div class="tembusan">
    Tembusan disampaikan kepada Yth :
    <ol>
      <li>Kepala Badan Pusat Statistik Provinsi {{ $provinsiNama }};</li>
      <li>Kepala Kantor Wilayah Direktorat Jenderal Perbendaharaan Provinsi {{ $provinsiNama }};</li>
      <li>Kepala Kantor Pelayanan Perbendaharaan Negara setempat;</li>
      <li>Yang bersangkutan untuk dilaksanakan.</li>
    </ol>
  </div>

  {{-- LAMPIRAN 1: DAFTAR PETUGAS --}}
  <div class="page-break"></div>

  <div class="lamp-head">
    <strong>LAMPIRAN 1</strong><br>
    KEPUTUSAN KUASA PENGGUNA ANGGARAN<br>
    {{ $satkerLengkapUpper }}<br>
    NOMOR: {{ $nomor_sk }}<br>
    MERUJUK DIKTUM <strong>{{ $diktum_lampiran }}</strong><br>
    TENTANG PENETAPAN PETUGAS {{ strtoupper($jabatan) }} {{ strtoupper($kegiatan_nama) }}
  </div>

  <div class="lamp-title">
    DAFTAR PETUGAS {{ strtoupper($jabatan) }} ({{ strtoupper($jenis_honor) }})<br>
    {{ strtoupper($kegiatan_nama) }} TAHUN ANGGARAN {{ $tahunAnggaran }}
  </div>

  <table class="data">
    <thead>
      <tr>
        <th style="width:5%;">No.</th>
        <th style="width:24%;">Nama</th>
        <th style="width:15%;">ID Sobat</th>
        <th style="width:14%;">Jabatan</th>
        <th style="width:22%;">Ditetapkan sebagai</th>
        <th style="width:9%;">Volume</th>
        <th style="width:11%;">Honor per {{ $satuan_honor }}</th>
      </tr>
    </thead>
    <tbody>
      <tr class="colnum">
        <td>(1)</td><td>(2)</td><td>(3)</td><td>(4)</td><td>(5)</td><td>(6)</td><td>(7)</td>
      </tr>
      @forelse($lampiran as $row)
      <tr>
        <td class="ctr">{{ $row['no'] }}</td>
        <td>{{ $row['nama'] }}</td>
        <td class="ctr">{{ $row['id_sobat'] }}</td>
        <td class="ctr">Mitra Statistik</td>
        <td>Petugas {{ $row['jabatan'] }} {{ $kegiatan_nama }}</td>
        <td class="ctr">{{ number_format($row['volume'], 0, ',', '.') }} {{ $row['satuan'] }}</td>
        <td class="num">Rp {{ number_format((float) $harga_per_satuan, 0, ',', '.') }},-</td>
      </tr>
      @empty
      <tr><td colspan="7" class="ctr">Belum ada petugas teralokasi.</td></tr>
      @endforelse
    </tbody>
  </table>

  <table class="sig">
    <tr>
      <td></td>
      <td class="r">
        <table style="width:100%;border-collapse:collapse;font-size:8.7pt;">
          <tr><td style="width:42%;padding:0;">Ditetapkan di</td><td style="padding:0;">{{ $ibukota }}</td></tr>
          <tr><td style="padding:0;">Pada tanggal</td><td style="padding:0;">{{ $tanggal }}</td></tr>
        </table>
        <div class="center-ttd" style="margin-top:8px;">
          KUASA PENGGUNA ANGGARAN<br>
          {{ $satkerLengkapUpper }},
          <div class="space"></div>
          <strong><u>{{ strtoupper($kpaNama) }}</u></strong><br>
          NIP. {{ $kpaNip }}
        </div>
      </td>
    </tr>
  </table>
</body>
</html>
