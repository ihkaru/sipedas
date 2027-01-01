<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<style>
  @page { margin: 18mm 14mm 18mm 14mm; }
  body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 8.5pt; color: #111; line-height: 1.38; }
  .title { text-align: center; font-weight: bold; font-size: 11pt; margin: 0 0 2px; text-transform: uppercase; }
  .subtitle { text-align: center; font-weight: bold; font-size: 9.5pt; margin: 0 0 1px; }
  .satker-line { text-align: center; font-size: 9pt; margin: 0 0 12px; }
  table.meta { width: 100%; border-collapse: collapse; margin-bottom: 10px; font-size: 8.3pt; }
  table.meta td { padding: 1.5px 3px; vertical-align: top; }
  table.meta td.lbl { width: 20%; }
  table.meta td.sep { width: 2%; }
  table.data { width: 100%; border-collapse: collapse; font-size: 8pt; }
  table.data th, table.data td { border: 1px solid #222; padding: 3.5px 4px; vertical-align: middle; }
  table.data th { background: #ffffff; font-weight: bold; text-align: center; font-size: 7.4pt; }
  table.data tr.colnum td { background: #d9d9d9; text-align: center; font-size: 7.4pt; font-weight: bold; padding: 2px 3px; }
  .num { text-align: right; white-space: nowrap; }
  .ctr { text-align: center; }
  table.data tr.total td { font-weight: bold; background: #f3f4f6; }
  table.data tr.terbilang td { font-style: italic; text-align: center; font-size: 7.9pt; padding: 4px; }
  .note { margin-top: 5px; font-size: 7.2pt; color: #64748b; }
  .sig { width: 100%; margin-top: 22px; border-collapse: collapse; page-break-inside: avoid; font-size: 8.5pt; }
  .sig td { width: 55%; vertical-align: top; }
  .sig td.r { width: 45%; text-align: center; }
  .space { height: 50px; }
</style>
</head>
<body>
  @php
    $meta = is_array($pok_meta ?? null) ? $pok_meta : [];
    $satkerNama = $satker ?? config('satker.nama', 'BPS Kabupaten Mempawah');
    $ibukotaNama = $ibukota ?? config('satker.ibukota', 'Mempawah');
    $terbilangText = $terbilang_netto ?? strtoupper(\App\Services\Keuangan\TerbilangHelper::rupiah((float) ($total_netto ?? 0)));
    $totalVol = $total_volume ?? array_sum(array_column($rows ?? [], 'volume'));
    $satuanLbl = $satuan_label ?? 'Unit';
  @endphp

  <div class="title">{{ $judul }}</div>
  <div class="subtitle">{{ $subjudul }}</div>
  <div class="satker-line">{{ $satkerNama }}</div>

  <table class="meta">
    <tr><td class="lbl">Program</td><td class="sep">:</td><td>{{ $meta['program'] ?? '-' }}</td></tr>
    <tr><td class="lbl">Aktivitas / Kegiatan</td><td class="sep">:</td><td>{{ $meta['kegiatan'] ?? '-' }}</td></tr>
    <tr><td class="lbl">KRO</td><td class="sep">:</td><td>{{ $meta['kro'] ?? '-' }}</td></tr>
    <tr><td class="lbl">Output / RO</td><td class="sep">:</td><td>{{ $meta['output'] ?? '-' }}</td></tr>
    <tr><td class="lbl">Komponen</td><td class="sep">:</td><td>{{ $meta['komponen'] ?? '-' }}</td></tr>
    <tr><td class="lbl">Akun Belanja</td><td class="sep">:</td><td>{{ $meta['akun'] ?? '-' }}</td></tr>
    <tr><td class="lbl">Periode Pelaksanaan</td><td class="sep">:</td><td>{{ $meta['periode'] ?? $tanggal }}</td></tr>
    <tr><td class="lbl">Tahun Anggaran</td><td class="sep">:</td><td>{{ $meta['tahun_anggaran'] ?? now()->year }}</td></tr>
    @if(! empty($meta['dasar_nomor']))
      <tr><td class="lbl">{{ $meta['dasar_label'] ?? 'Dasar Surat' }}</td><td class="sep">:</td><td>{{ $meta['dasar_nomor'] }}</td></tr>
    @endif
  </table>

  <table class="data">
    <thead>
      <tr>
        <th style="width:4%;">No.</th>
        <th style="width:20%;">Nama</th>
        <th style="width:14%;">Jenis Kegiatan</th>
        <th style="width:7%;">Jumlah {{ $satuanLbl }}</th>
        <th style="width:10%;">Honor / Tarif per {{ $satuanLbl }} (Rp.)</th>
        <th style="width:10%;">Jumlah Bruto (Rp.)</th>
        <th style="width:8%;">Potongan PPh (Rp.)</th>
        <th style="width:10%;">Jumlah yang Diterima (Rp.)</th>
        <th style="width:17%;">Nomor Rekening</th>
      </tr>
    </thead>
    <tbody>
      <tr class="colnum">
        <td>[1]</td><td>[2]</td><td>[3]</td><td>[4]</td><td>[5]</td><td>[6]</td><td>[7]</td><td>[8]</td><td>[9]</td>
      </tr>
      @forelse($rows as $r)
      <tr>
        <td class="ctr">{{ $r['no'] }}</td>
        <td>
          {{ $r['nama'] }}
          @if(! empty($r['identitas']) && $r['identitas'] !== '-')
            <br><span style="font-size:6.8pt;color:#475569;">{{ $r['identitas'] }}</span>
          @endif
        </td>
        <td>{{ $r['peran'] }}</td>
        <td class="ctr">{{ number_format($r['volume'], 0, ',', '.') }}</td>
        <td class="num">{{ number_format($r['tarif'], 0, ',', '.') }}</td>
        <td class="num">{{ number_format($r['bruto'], 0, ',', '.') }}</td>
        <td class="num">{{ $r['pph21'] > 0 ? number_format($r['pph21'], 0, ',', '.') : '-' }}</td>
        <td class="num">{{ number_format($r['netto'], 0, ',', '.') }}</td>
        <td class="ctr">{{ ($r['nomor_rekening'] ?? '') !== '' ? $r['nomor_rekening'] : '' }}</td>
      </tr>
      @empty
      <tr><td colspan="9" class="ctr">Belum ada penerima.</td></tr>
      @endforelse
      <tr class="total">
        <td colspan="3" style="text-align:center;">JUMLAH</td>
        <td class="ctr">{{ number_format($totalVol, 0, ',', '.') }}</td>
        <td></td>
        <td class="num">{{ number_format($total_bruto, 0, ',', '.') }}</td>
        <td class="num">{{ $total_pph21 > 0 ? number_format($total_pph21, 0, ',', '.') : '-' }}</td>
        <td class="num">{{ number_format($total_netto, 0, ',', '.') }}</td>
        <td></td>
      </tr>
      <tr class="terbilang">
        <td colspan="9">TERBILANG: {{ $terbilangText }}</td>
      </tr>
    </tbody>
  </table>

  <table class="sig">
    <tr>
      <td></td>
      <td class="r">
        {{ $ibukotaNama }}, {{ $tanggal }}<br>
        a.n. Kuasa Pengguna Anggaran<br>
        Pejabat Pembuat Komitmen<br>
        {{ $satkerNama }},
        <div class="space"></div>
        <strong><u>{{ $ppk->nama ?? '..............................' }}</u></strong><br>
        NIP. {{ $ppk->nip ?? '..............................' }}
      </td>
    </tr>
  </table>
</body>
</html>
