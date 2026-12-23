@php
  $kopLogoPath = public_path('SPPD_files/Image_001.png');
  $kopLogoSrc = is_file($kopLogoPath)
      ? 'data:image/png;base64,'.base64_encode((string) file_get_contents($kopLogoPath))
      : null;

  $kopSatker = strtoupper((string) config('satker.kabkot', config('satker.nama', 'Kabupaten Mempawah')));
  $kopAlamat = trim((string) config('satker.alamat', 'Jl. Raden Kusno No. 59, Mempawah'));
  $kopKodepos = trim((string) config('satker.kodepos', '78912'));
  $kopTelp = trim((string) config('satker.telepon', ''));
  $kopFax = trim((string) config('satker.fax', ''));
  $kopWeb = trim((string) config('satker.website', 'https://mempawahkab.bps.go.id'));
  $kopEmail = trim((string) config('satker.email', 'bps6104@bps.go.id'));

  $kopKontakParts = [];
  if ($kopAlamat !== '') {
      $kopKontakParts[] = $kopAlamat.($kopKodepos !== '' ? " {$kopKodepos}" : '');
  }
  if ($kopTelp !== '') {
      $kopKontakParts[] = "Telp. {$kopTelp}";
  }
  if ($kopFax !== '') {
      $kopKontakParts[] = "Fax. {$kopFax}";
  }
@endphp
<table style="width:100%;border-collapse:collapse;margin-bottom:4px;border:none;">
  <tr>
    @if($kopLogoSrc)
      <td style="width:74px;vertical-align:middle;border:none;padding:0 10px 6px 0;">
        <img src="{{ $kopLogoSrc }}" alt="Logo BPS" style="width:68px;height:auto;display:block;">
      </td>
    @endif
    <td style="vertical-align:middle;border:none;padding:0 0 6px 0;text-align:left;line-height:1.25;">
      <div style="font-size:13px;font-weight:bold;letter-spacing:0.3px;color:#0f172a;font-style:italic;">BADAN PUSAT STATISTIK</div>
      <div style="font-size:13px;font-weight:bold;letter-spacing:0.3px;color:#0f172a;font-style:italic;">{{ $kopSatker }}</div>
      <div style="font-size:8px;color:#334155;margin-top:2px;">
        {{ implode(' · ', $kopKontakParts) }}<br>
        Homepage: <span style="color:#1d4ed8;text-decoration:underline;">{{ $kopWeb }}</span> &nbsp; E-mail: {{ $kopEmail }}
      </div>
    </td>
  </tr>
</table>
<div style="border-top:2px solid #0f172a;border-bottom:0.8px solid #0f172a;height:2px;margin-bottom:12px;"></div>
