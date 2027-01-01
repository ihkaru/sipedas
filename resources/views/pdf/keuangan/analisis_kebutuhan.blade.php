<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<style>
  @page { margin: 22mm 22mm 22mm 24mm; }
  body { font-family: DejaVu Serif, "Times New Roman", serif; font-size: 10pt; color: #111; line-height: 1.5; }
  .title { text-align: center; font-weight: bold; font-size: 11.5pt; line-height: 1.35; margin: 0 0 18px; text-transform: uppercase; }
  h4 { margin: 12px 0 3px; font-size: 10pt; font-weight: bold; }
  p { margin: 2px 0 6px 18px; text-align: justify; }
  ul { margin: 3px 0 6px 26px; padding-left: 14px; }
  ul li { margin-bottom: 3px; text-align: justify; }
  .sig { width: 100%; margin-top: 34px; border-collapse: collapse; page-break-inside: avoid; font-size: 9.8pt; }
  .sig td { width: 52%; vertical-align: top; }
  .sig td.r { width: 48%; text-align: center; }
  .space { height: 58px; }
  .note { margin-top: 22px; font-size: 7.8pt; color: #64748b; }
</style>
</head>
<body>
  @php
    $kpaNama = $kpa->nama ?? ($ppk->nama ?? '..............................');
    $kpaNip = $kpa->nip ?? ($ppk->nip ?? '..............................');
    $jabatanTtd = $kpa !== null ? 'Kepala '.$satker : 'Pejabat Pembuat Komitmen';
    $pokItems = is_array($pok_items ?? null) ? $pok_items : [];
    $firstPok = is_array($pok_item ?? null) ? $pok_item : (is_array($pokItems[0] ?? null) ? $pokItems[0] : null);
    $kodeRingkas = $firstPok
        ? trim(implode('.', array_filter([
            $firstPok['kode_program'] ?? '',
            $firstPok['kode_kegiatan'] ?? '',
            $firstPok['kode_kro'] ?? '',
            $firstPok['kode_ro'] ?? '',
            $firstPok['kode_komponen'] ?? '',
            $firstPok['kode_subkomponen'] ?? '',
            $firstPok['kode_akun'] ?? '',
        ])))
        : '';
  @endphp

  <div class="title">
    ANALISIS KEBUTUHAN ANGGARAN<br>
    {{ $judul_sub ?? 'PERJALANAN DINAS BIASA/DALAM KOTA' }}
  </div>

  <h4>1. Maksud dan Tujuan {{ ! empty($is_perjadin) ? 'Perjalanan Dinas' : 'Kegiatan' }}</h4>
  <p>{{ $uraian_singkat }}</p>

  <h4>2. Waktu {{ ! empty($is_perjadin) ? 'Perjalanan Dinas' : 'Pelaksanaan' }}</h4>
  <p>{{ ! empty($is_perjadin) ? 'Perjalanan dinas' : 'Kegiatan' }} dilaksanakan pada tanggal {{ $periode ?? \App\Services\Keuangan\TanggalIndonesiaHelper::range($kegiatan->tgl_awal_perjadin, $kegiatan->tgl_akhir_perjadin) }}.</p>

  <h4>3. Pelaksana {{ ! empty($is_perjadin) ? 'Perjalanan Dinas' : 'Kegiatan' }}</h4>
  <p>{{ $pelaksana ?? "Pegawai organik pada {$satker}." }}@if(($jumlah_penugasan ?? 0) > 0) ({{ $jumlah_penugasan }} orang/penugasan)@endif</p>

  <h4>4. Kebutuhan Anggaran</h4>
  <p>
    {{ ! empty($is_perjadin) ? 'Perjalanan dinas' : 'Kegiatan' }} dalam rangka: <strong>{{ $kegiatan->nama }}</strong>@if(! empty($manmit->nama)) (rangkaian {{ $manmit->nama }})@endif,
    dengan kebutuhan anggaran sebesar:
  </p>
  <ul>
    <li>
      {{ $kegiatan->nama }}@if($kodeRingkas !== '') ({{ $kodeRingkas }})@endif:
      <strong>Rp {{ number_format((float) $estimasi_nominal, 0, ',', '.') }}</strong>
      <em>({{ $terbilang }})</em>
    </li>
  </ul>

  <h4>5. Keluaran</h4>
  <ul>
    <li>{{ ! empty($is_perjadin) ? 'Laporan Perjalanan Dinas dan kelengkapan SPJ ' : 'Dokumen hasil pelaksanaan ' }}{{ $kegiatan->nama }}</li>
  </ul>

  <table class="sig">
    <tr>
      <td></td>
      <td class="r">
        {{ $ibukota }}, {{ $tanggal }}<br>
        {{ $jabatanTtd }}
        <div class="space"></div>
        <strong><u>{{ $kpaNama }}</u></strong><br>
        NIP. {{ $kpaNip }}
      </td>
    </tr>
  </table>

  <div class="note">Lampiran pengajuan Form Permintaan (FP) pada Backoffice Selindo (BOS).</div>
</body>
</html>
