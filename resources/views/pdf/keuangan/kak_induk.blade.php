<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<style>
  body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #111; line-height: 1.5; }
  h2 { text-align: center; margin: 0 0 3px; font-size: 13px; letter-spacing: 0.4px; }
  h3 { text-align: center; font-weight: normal; margin: 0 0 12px; font-size: 10.5px; color: #333; }
  h4 { margin: 11px 0 3px; font-size: 10px; text-transform: uppercase; letter-spacing: 0.2px; }
  p { margin: 3px 0; text-align: justify; }
  .meta { width: 100%; border-collapse: collapse; margin-bottom: 10px; font-size: 9px; border-top: 1.5px solid #222; border-bottom: 1px solid #999; }
  .meta td { padding: 3px 4px; vertical-align: top; }
  .meta td.lbl { width: 26%; font-weight: bold; color: #333; }
  table.pok { width: 100%; border-collapse: collapse; margin-top: 5px; font-size: 8.5px; }
  table.pok th { background: #f1f5f9; border: 1px solid #64748b; padding: 4px; text-align: left; }
  table.pok td { border: 1px solid #94a3b8; padding: 3.5px 4px; vertical-align: top; }
  table.pok td.num, table.pok th.num { text-align: right; white-space: nowrap; }
  table.pok tr.total td { font-weight: bold; background: #f8fafc; }
  .note { font-size: 8px; color: #475569; margin-top: 8px; }
  .sig { width: 100%; margin-top: 26px; border-collapse: collapse; page-break-inside: avoid; }
  .sig td { width: 50%; text-align: center; vertical-align: top; font-size: 9.5px; }
</style>
</head>
<body>
  @php
    $pokItems = is_array($kak['pok_items'] ?? null) ? $kak['pok_items'] : [];
    $pokHierarchy = is_array($kak['pok_hierarchy'] ?? null) ? $kak['pok_hierarchy'] : [];
    $pokSnap = is_array($kak['pok_snapshot'] ?? null) ? $kak['pok_snapshot'] : null;
  @endphp

  @include('pdf.keuangan._kop_bps')

  <h2>KERANGKA ACUAN KERJA (KAK) INDUK</h2>
  <h3>{{ $manmit->nama }} &mdash; {{ $satker }}</h3>

  <table class="meta">
    <tr>
      <td class="lbl">Satuan Kerja</td>
      <td>{{ $satker }}</td>
    </tr>
    <tr>
      <td class="lbl">Nama / Kode Rangkaian</td>
      <td>{{ $manmit->nama }} ({{ $manmit->id }})</td>
    </tr>
    <tr>
      <td class="lbl">Periode Pelaksanaan</td>
      <td>{{ $periode ?? \App\Services\Keuangan\TanggalIndonesiaHelper::range($manmit->tgl_mulai_pelaksanaan, $manmit->tgl_akhir_pelaksanaan) }}</td>
    </tr>
    @if(! empty($pokHierarchy))
    <tr>
      <td class="lbl">Program / RO / Komponen</td>
      <td>
        @foreach($pokHierarchy as $h)
          <div><strong>{{ $h['kode'] }}</strong>@if(! empty($h['label'])) &mdash; {{ $h['label'] }}@endif</div>
        @endforeach
      </td>
    </tr>
    @endif
    @if(! empty($pokItems))
    <tr>
      <td class="lbl">Total Pagu POK Terpilih</td>
      <td><strong>Rp {{ number_format((float) ($kak['total_pagu'] ?? 0), 0, ',', '.') }}</strong> (Sisa per snapshot: Rp {{ number_format((float) ($kak['total_sisa'] ?? 0), 0, ',', '.') }})</td>
    </tr>
    @endif
  </table>

  <h4>1. Latar Belakang</h4>
  <p>{{ $kak['latar_belakang'] }}</p>

  @if(! empty($kak['dasar_hukum']))
  <h4>2. Dasar Pelaksanaan</h4>
  <p>{{ $kak['dasar_hukum'] }}</p>
  @endif

  <h4>{{ ! empty($kak['dasar_hukum']) ? '3' : '2' }}. Maksud dan Tujuan</h4>
  <p>{{ $kak['maksud_tujuan'] }}</p>

  <h4>{{ ! empty($kak['dasar_hukum']) ? '4' : '3' }}. Sasaran</h4>
  <p>{{ $kak['sasaran'] }}</p>

  <h4>{{ ! empty($kak['dasar_hukum']) ? '5' : '4' }}. Ruang Lingkup</h4>
  <p>{{ $kak['ruang_lingkup'] }}</p>

  <h4>{{ ! empty($kak['dasar_hukum']) ? '6' : '5' }}. Keluaran (Output)</h4>
  <p>{{ $kak['keluaran'] }}</p>

  <h4>{{ ! empty($kak['dasar_hukum']) ? '7' : '6' }}. Jadwal Pelaksanaan</h4>
  <p>{{ $kak['jadwal_pelaksanaan'] }}</p>

  <h4>{{ ! empty($kak['dasar_hukum']) ? '8' : '7' }}. Sumber Pembiayaan &amp; Rincian Anggaran (POK)</h4>
  @if(! empty($pokItems))
    <table class="pok">
      <thead>
        <tr>
          <th style="width:24%;">Kode POK / Akun</th>
          <th style="width:30%;">Uraian Detail</th>
          <th style="width:12%;">Volume</th>
          <th class="num" style="width:11%;">Harga Satuan</th>
          <th class="num" style="width:11.5%;">Pagu (Rp)</th>
          <th class="num" style="width:11.5%;">Sisa (Rp)</th>
        </tr>
      </thead>
      <tbody>
        @foreach($pokItems as $item)
          <tr>
            <td><strong>{{ $item['kode_akun'] ?? '-' }}</strong><br><span style="color:#475569;">{{ $item['kode_pok'] ?? '-' }}</span></td>
            <td>{{ $item['uraian'] ?? '-' }}</td>
            <td>{{ $item['volume_label'] ?? '-' }}</td>
            <td class="num">{{ number_format((float) ($item['harga_satuan'] ?? 0), 0, ',', '.') }}</td>
            <td class="num">{{ number_format((float) ($item['pagu'] ?? 0), 0, ',', '.') }}</td>
            <td class="num">{{ number_format((float) ($item['sisa'] ?? 0), 0, ',', '.') }}</td>
          </tr>
        @endforeach
        <tr class="total">
          <td colspan="4" style="text-align:right;">Total Anggaran POK Terpilih</td>
          <td class="num">{{ number_format((float) ($kak['total_pagu'] ?? 0), 0, ',', '.') }}</td>
          <td class="num">{{ number_format((float) ($kak['total_sisa'] ?? 0), 0, ',', '.') }}</td>
        </tr>
      </tbody>
    </table>
    @if($pokSnap)
      <p class="note">
        Sumber angka: snapshot read-only POK Backoffice BPS TA {{ $pokSnap['tahun'] ?? '-' }} (satker {{ $pokSnap['satker_kode'] ?? '-' }}, as-of {{ \App\Services\Keuangan\TanggalIndonesiaHelper::format($pokSnap['as_of_date'] ?? null) }}).
        @if(! empty($kak['sumber_ai'])) Narasi disusun dengan bantuan draf AI dan dapat direview sebelum digunakan.@endif
      </p>
    @endif
  @else
    <p><em>Belum ada baris POK Backoffice yang ditautkan. Pilih rincian POK melalui modal KAK Induk di Dokter V agar tabel anggaran terisi otomatis.</em></p>
  @endif

  <p class="note">Dokumen KAK Induk ini dibuat 1&times; per Rangkaian survei/kegiatan dan digunakan ulang lintas pengajuan terkait.</p>

  <table class="sig">
    <tr>
      <td></td>
      <td>
        {{ $ibukota }}, {{ $tanggal }}<br>
        Pejabat Pembuat Komitmen<br><br><br><br>
        <strong>{{ $ppk->nama ?? '..............................' }}</strong><br>
        NIP. {{ $ppk->nip ?? '..............................' }}
      </td>
    </tr>
  </table>
</body>
</html>
