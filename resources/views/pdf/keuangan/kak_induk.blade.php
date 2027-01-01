<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<style>
  @page { margin: 16mm 18mm 18mm 20mm; }
  body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 9pt; color: #111; line-height: 1.42; }
  .paraf-box {
    position: fixed;
    right: 0;
    bottom: -12mm;
    width: 68px;
    border: 1px solid #111;
    font-size: 7.5pt;
    text-align: left;
  }
  .paraf-box .hd { padding: 2px 5px; border-bottom: 1px solid #111; font-weight: normal; }
  .paraf-box .bd { height: 22px; }
  .cover { page-break-after: always; border: 1.5px solid #111; padding: 14mm 12mm 16mm; min-height: 230mm; }
  .cover-title { text-align: center; font-size: 14.5pt; font-weight: bold; letter-spacing: 0.4px; margin: 10mm 0 20mm; }
  table.cover-meta { width: 92%; margin: 0 auto; border-collapse: collapse; font-size: 9.5pt; }
  table.cover-meta td { padding: 4px 3px; vertical-align: top; }
  table.cover-meta td.lbl { width: 32%; font-weight: normal; }
  table.cover-meta td.sep { width: 3%; text-align: center; }
  .cover-year { text-align: center; font-size: 11.5pt; font-weight: bold; margin-top: 56mm; letter-spacing: 0.5px; }
  .doc-title { text-align: center; font-size: 10.5pt; font-weight: bold; line-height: 1.32; margin: 0 0 10px; text-transform: uppercase; }
  h4.sec { margin: 10px 0 3px; font-size: 9.2pt; font-weight: bold; text-transform: none; page-break-after: avoid; }
  h4.sec .up { text-transform: uppercase; }
  p.body { margin: 2px 0 4px 16px; text-align: justify; }
  ol.list { margin: 2px 0 4px 14px; padding-left: 16px; }
  ol.list li { margin-bottom: 2px; text-align: justify; }
  .komp-hdr { margin: 8px 0 2px 16px; font-weight: bold; font-size: 8.7pt; page-break-after: avoid; }
  .akun-hdr { margin: 5px 0 2px 16px; font-weight: bold; font-size: 8.4pt; page-break-after: avoid; }
  .akun-block { page-break-inside: avoid; }
  .closing-block { page-break-inside: avoid; }
  table.grid { width: 97%; margin: 3px 0 5px 16px; border-collapse: collapse; font-size: 8pt; }
  table.grid th { border: 1px solid #222; background: #f3f4f6; padding: 3px 4px; font-weight: bold; text-align: center; vertical-align: middle; }
  table.grid td { border: 1px solid #222; padding: 3px 4px; vertical-align: top; }
  table.grid td.ctr { text-align: center; }
  table.grid td.num, table.grid th.num { text-align: right; white-space: nowrap; }
  table.grid tr.sub td { font-weight: bold; background: #f8fafc; }
  table.grid tr.grand td { font-weight: bold; background: #eef2f7; }
  table.grid tr { page-break-inside: avoid; }
  .note { margin: 4px 0 0 16px; font-size: 7.4pt; color: #475569; }
  .sig { width: 100%; margin-top: 16px; border-collapse: collapse; page-break-inside: avoid; font-size: 8.8pt; }
  .sig td { width: 50%; text-align: center; vertical-align: top; padding: 0 8px; }
  .sig .space { height: 44px; }
</style>
</head>
<body>
  @php
    $pokItems = is_array($kak['pok_items'] ?? null) ? $kak['pok_items'] : [];
    $pokSnap = is_array($kak['pok_snapshot'] ?? null) ? $kak['pok_snapshot'] : null;
    $coverData = is_array($cover ?? null) ? $cover : [];
    $grouped = is_array($pok_grouped ?? null) ? $pok_grouped : [];
    $tahunAnggaran = (int) ($coverData['tahun'] ?? now()->year);
    $satkerUpper = strtoupper((string) ($satker_lengkap ?? $satker));
    $kpaNama = $kpa->nama ?? '..............................';
    $ppkNama = $ppk->nama ?? '..............................';
    $ppkNip = $ppk->nip ?? '..............................';
    $ketuaNama = $ketua_tim->nama ?? '..............................';
    $ketuaNip = $ketua_tim->nip ?? '..............................';
    $dasarList = is_array($dasar_hukum_list ?? null) ? $dasar_hukum_list : [];
    $tujuanItems = is_array($tujuan_list ?? null) ? $tujuan_list : [];
    $periodeLabel = $periode ?? \App\Services\Keuangan\TanggalIndonesiaHelper::range($manmit->tgl_mulai_pelaksanaan, $manmit->tgl_akhir_pelaksanaan);
  @endphp

  <div class="paraf-box">
    <div class="hd">Paraf PPK</div>
    <div class="bd"></div>
  </div>

  {{-- HALAMAN 1: SAMPUL KAK RESMI BPS --}}
  <div class="cover">
    @include('pdf.keuangan._kop_bps', ['kopCover' => true])
    <div class="cover-title">KERANGKA ACUAN KERJA (KAK)</div>
    <table class="cover-meta">
      <tr>
        <td class="lbl">PENGGUNA ANGGARAN</td>
        <td class="sep">:</td>
        <td>BADAN PUSAT STATISTIK</td>
      </tr>
      <tr>
        <td class="lbl">SATKER/SKPD</td>
        <td class="sep">:</td>
        <td>{{ $satkerUpper }}</td>
      </tr>
      <tr>
        <td class="lbl">NAMA KPA</td>
        <td class="sep">:</td>
        <td>{{ strtoupper($kpaNama) }}</td>
      </tr>
      <tr>
        <td class="lbl">NAMA PPK</td>
        <td class="sep">:</td>
        <td>{{ strtoupper($ppkNama) }}</td>
      </tr>
      <tr>
        <td class="lbl">PROGRAM</td>
        <td class="sep">:</td>
        <td>{{ $coverData['program'] ?? config('satker.program_default', '054.01.GG. PROGRAM PENYEDIAAN DAN PELAYANAN INFORMASI STATISTIK') }}</td>
      </tr>
      <tr>
        <td class="lbl">KEGIATAN</td>
        <td class="sep">:</td>
        <td>{{ $coverData['kegiatan'] ?? $manmit->nama }}</td>
      </tr>
      <tr>
        <td class="lbl">OUTPUT</td>
        <td class="sep">:</td>
        <td>{{ $coverData['output'] ?? '-' }}</td>
      </tr>
      <tr>
        <td class="lbl">KOMPONEN</td>
        <td class="sep">:</td>
        <td>{{ $coverData['komponen'] ?? '-' }}</td>
      </tr>
      <tr>
        <td class="lbl">LOKASI KEGIATAN</td>
        <td class="sep">:</td>
        <td>{{ strtoupper((string) ($kabkot ?? 'KABUPATEN MEMPAWAH')) }}</td>
      </tr>
    </table>
    <div class="cover-year">TAHUN ANGGARAN {{ $tahunAnggaran }}</div>
  </div>

  {{-- HALAMAN ISI: STRUKTUR A s.d. H STANDAR BPS --}}
  <div class="doc-title">
    KERANGKA ACUAN KERJA (KAK)<br>
    {{ $manmit->nama }}
  </div>

  <h4 class="sec">A. Dasar Hukum</h4>
  <ol class="list">
    @foreach($dasarList as $dasar)
      <li>{{ $dasar }}</li>
    @endforeach
  </ol>

  <h4 class="sec">B. Latar Belakang</h4>
  <p class="body" style="text-indent:24px;">{{ $kak['latar_belakang'] }}</p>

  <h4 class="sec">C. <span class="up">TUJUAN</span></h4>
  @if(count($tujuanItems) > 1)
    <ol class="list">
      @foreach($tujuanItems as $tujuan)
        <li>{{ $tujuan }}</li>
      @endforeach
    </ol>
  @else
    <p class="body">{{ $kak['maksud_tujuan'] }}</p>
  @endif

  <h4 class="sec">D. <span class="up">KELUARAN/OUTPUT</span></h4>
  <p class="body">Terlaksananya kegiatan {{ $manmit->nama }} yang berkualitas dan tepat waktu dengan target:</p>
  <table class="grid">
    <thead>
      <tr>
        <th style="width:6%;">No</th>
        <th style="width:60%;">Nama Survei/Kegiatan</th>
        <th style="width:34%;">Target / Keluaran</th>
      </tr>
    </thead>
    <tbody>
      <tr>
        <td class="ctr">1</td>
        <td>{{ $manmit->nama }}</td>
        <td>{{ $kak['keluaran'] }}</td>
      </tr>
    </tbody>
  </table>

  <h4 class="sec">E. <span class="up">PETUGAS KEGIATAN</span></h4>
  <p class="body">{{ $kak['sasaran'] }}</p>

  <h4 class="sec">F. <span class="up">JADWAL DAN LOKASI KEGIATAN</span></h4>
  @if(trim((string) ($kak['ruang_lingkup'] ?? '')) !== '')
    <p class="body">{{ $kak['ruang_lingkup'] }}</p>
  @endif
  <table class="grid">
    <thead>
      <tr>
        <th style="width:6%;">No</th>
        <th style="width:38%;">Nama Kegiatan</th>
        <th style="width:30%;">Jadwal Kegiatan</th>
        <th style="width:26%;">Lokasi Kegiatan</th>
      </tr>
    </thead>
    <tbody>
      <tr>
        <td class="ctr">1</td>
        <td>{{ $manmit->nama }}</td>
        <td>{{ $kak['jadwal_pelaksanaan'] ?: $periodeLabel }}</td>
        <td>{{ $kabkot ?? 'Kabupaten Mempawah' }}</td>
      </tr>
    </tbody>
  </table>

  <h4 class="sec">G. <span class="up">SUMBER PEMBIAYAAN</span></h4>
  <p class="body">
    Biaya yang diperlukan untuk kegiatan {{ $manmit->nama }} dibebankan pada DIPA {{ $satker }} Nomor:
    <strong>{{ $dipa_nomor }}</strong> tanggal {{ $dipa_tanggal }} dengan rincian anggaran sebagai berikut:
  </p>

  @if(! empty($grouped))
    @foreach($grouped as $kompGroup)
      @foreach($kompGroup['akun_groups'] as $aIdx => $akunGroup)
      <div class="akun-block">
        @if($aIdx === 0)
          <div class="komp-hdr">{{ $kompGroup['komponen_header'] }}</div>
        @endif
        <div class="akun-hdr">{{ $akunGroup['akun_header'] }}</div>
        @if($akunGroup['has_revision'])
          <table class="grid">
            <thead>
              <tr>
                <th rowspan="2" style="width:5%;">No</th>
                <th rowspan="2" style="width:33%;">Detil</th>
                <th rowspan="2" style="width:8%;">Satuan</th>
                <th colspan="1" style="width:12%;">SEMULA</th>
                <th colspan="3" style="width:42%;">MENJADI (REVISI SAAT INI)</th>
              </tr>
              <tr>
                <th class="num">Jumlah (Rp)</th>
                <th class="ctr" style="width:9%;">Vol</th>
                <th class="num" style="width:16%;">Harga Satuan (Rp)</th>
                <th class="num" style="width:17%;">Jumlah (Rp)</th>
              </tr>
            </thead>
            <tbody>
              @foreach($akunGroup['items'] as $idx => $item)
                <tr>
                  <td class="ctr">{{ $idx + 1 }}</td>
                  <td>{{ $item['uraian'] ?? '-' }}</td>
                  <td class="ctr">{{ $item['satuan_display'] ?? '-' }}</td>
                  <td class="num">{{ number_format((float) ($item['pagu_awal'] ?? $item['pagu'] ?? 0), 0, ',', '.') }}</td>
                  <td class="ctr">{{ $item['volume_display'] ?? '-' }}</td>
                  <td class="num">{{ number_format((float) ($item['harga_satuan'] ?? 0), 0, ',', '.') }}</td>
                  <td class="num">{{ number_format((float) ($item['pagu'] ?? 0), 0, ',', '.') }}</td>
                </tr>
              @endforeach
              <tr class="sub">
                <td colspan="3" style="text-align:right;">Subtotal {{ $akunGroup['akun_kode'] }}</td>
                <td class="num">{{ number_format((float) $akunGroup['subtotal_pagu_awal'], 0, ',', '.') }}</td>
                <td colspan="2"></td>
                <td class="num">{{ number_format((float) $akunGroup['subtotal_pagu'], 0, ',', '.') }}</td>
              </tr>
            </tbody>
          </table>
        @else
          <table class="grid">
            <thead>
              <tr>
                <th rowspan="2" style="width:5%;">No</th>
                <th rowspan="2" style="width:44%;">Detil</th>
                <th rowspan="2" style="width:9%;">Satuan</th>
                <th colspan="3" style="width:42%;">RINCIAN</th>
              </tr>
              <tr>
                <th class="ctr" style="width:9%;">Vol</th>
                <th class="num" style="width:16%;">Harga Satuan (Rupiah)</th>
                <th class="num" style="width:17%;">Jumlah (Rupiah)</th>
              </tr>
            </thead>
            <tbody>
              @foreach($akunGroup['items'] as $idx => $item)
                <tr>
                  <td class="ctr">{{ $idx + 1 }}</td>
                  <td>{{ $item['uraian'] ?? '-' }}</td>
                  <td class="ctr">{{ $item['satuan_display'] ?? '-' }}</td>
                  <td class="ctr">{{ $item['volume_display'] ?? '-' }}</td>
                  <td class="num">{{ number_format((float) ($item['harga_satuan'] ?? 0), 0, ',', '.') }}</td>
                  <td class="num">{{ number_format((float) ($item['pagu'] ?? 0), 0, ',', '.') }}</td>
                </tr>
              @endforeach
              <tr class="sub">
                <td colspan="5" style="text-align:right;">Subtotal {{ $akunGroup['akun_kode'] }}</td>
                <td class="num">{{ number_format((float) $akunGroup['subtotal_pagu'], 0, ',', '.') }}</td>
              </tr>
            </tbody>
          </table>
        @endif
      </div>
      @endforeach
    @endforeach

    <table class="grid" style="margin-top:4px;">
      <tr class="grand">
        <td style="width:66%;text-align:right;">TOTAL ANGGARAN POK TERPILIH</td>
        <td class="num" style="width:17%;">Rp {{ number_format((float) ($kak['total_pagu'] ?? 0), 0, ',', '.') }}</td>
        <td class="num" style="width:17%;">Sisa: Rp {{ number_format((float) ($kak['total_sisa'] ?? 0), 0, ',', '.') }}</td>
      </tr>
      <tr>
        <td colspan="3" style="font-style:italic;text-align:center;font-size:7.8pt;">
          Terbilang: {{ \App\Services\Keuangan\TerbilangHelper::rupiah((float) ($kak['total_pagu'] ?? 0)) }}
        </td>
      </tr>
    </table>
    @if($pokSnap)
      <p class="note">
        Sumber angka: snapshot read-only POK Backoffice BPS TA {{ $pokSnap['tahun'] ?? $tahunAnggaran }}
        (satker {{ $pokSnap['satker_kode'] ?? '-' }}, per tanggal {{ \App\Services\Keuangan\TanggalIndonesiaHelper::format($pokSnap['as_of_date'] ?? null) }}).
        @if(! empty($kak['sumber_ai'])) Narasi disusun dengan bantuan draf AI dan dapat direview sebelum disahkan.@endif
      </p>
    @endif
  @else
    <p class="body"><em>Belum ada rincian POK Backoffice yang ditautkan. Pilih rincian POK melalui modal KAK Induk di Dokter V agar tabel anggaran terisi otomatis.</em></p>
  @endif

  <div class="closing-block">
  <h4 class="sec">H. <span class="up">PENUTUP</span></h4>
  <ol class="list">
    <li>Apabila terdapat hal-hal yang bertentangan dengan ketentuan, peraturan, pedoman, dan kebijaksanaan pemerintah yang berlaku, maka segala yang termaktub di dalam Kerangka Acuan Kerja (KAK) ini akan diteliti kembali.</li>
    <li>Hal-hal yang belum diatur dalam KAK ini akan ditetapkan lebih lanjut.</li>
    <li>Demikian KAK ini dibuat untuk dipergunakan sebagaimana mestinya.</li>
  </ol>

  <table class="sig">
    <tr>
      <td>
        Ditetapkan dan disahkan oleh:<br>
        Pejabat Pembuat Komitmen<br>
        {{ $satker }},
        <div class="space"></div>
        <strong><u>{{ $ppkNama }}</u></strong><br>
        NIP. {{ $ppkNip }}
      </td>
      <td>
        {{ $ibukota }}, {{ $tanggal }}<br>
        Penanggung Jawab / Ketua Tim<br>
        {{ $satker }},
        <div class="space"></div>
        <strong><u>{{ $ketuaNama }}</u></strong><br>
        NIP. {{ $ketuaNip }}
      </td>
    </tr>
  </table>
  </div>
</body>
</html>
