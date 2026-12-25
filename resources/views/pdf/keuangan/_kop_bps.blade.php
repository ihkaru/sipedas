@php
  $kopRingkas = (bool) ($kopRingkas ?? false);
  $kopCover = (bool) ($kopCover ?? false);
  $kopVariant = (string) ($kopVariant ?? 'default'); // 'default' | 'mono_center'

  $logoRel = $kopVariant === 'mono_center'
      ? (string) config('satker.branding.logo_mono_path', 'images/logo-bps-mono.png')
      : (string) config('satker.branding.logo_path', 'images/logo-bps.png');
  $kopLogoPath = public_path($logoRel);
  if (! is_file($kopLogoPath)) {
      $kopLogoPath = public_path('SPPD_files/Image_001.png');
  }
  $kopLogoSrc = is_file($kopLogoPath)
      ? 'data:image/png;base64,'.base64_encode((string) file_get_contents($kopLogoPath))
      : null;

  $kopLogoKananRel = trim((string) ($kopLogoKanan ?? config('satker.branding.logo_kegiatan_path', '')));
  $kopLogoKananPath = $kopLogoKananRel !== '' ? public_path($kopLogoKananRel) : null;
  $kopLogoKananSrc = ($kopLogoKananPath && is_file($kopLogoKananPath))
      ? 'data:image/png;base64,'.base64_encode((string) file_get_contents($kopLogoKananPath))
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
@if($kopVariant === 'mono_center')
  <div style="text-align:center;margin-bottom:10px;">
    @if($kopLogoSrc)
      <img src="{{ $kopLogoSrc }}" alt="Logo BPS" style="width:54px;height:auto;display:inline-block;margin-bottom:4px;"><br>
    @endif
    <div style="font-size:10.5pt;font-weight:bold;font-style:italic;letter-spacing:0.3px;color:#111111;font-family:Arial,DejaVu Sans,sans-serif;line-height:1.25;">
      BADAN PUSAT STATISTIK {{ $kopSatker }}
    </div>
  </div>
@elseif($kopCover)
  <table style="width:100%;border-collapse:collapse;border:none;margin:0 auto 10px;">
    <tr>
      <td style="width:14%;border:none;"></td>
      @if($kopLogoSrc)
        <td style="width:68px;vertical-align:middle;border:none;padding:0 12px 0 0;">
          <img src="{{ $kopLogoSrc }}" alt="Logo BPS" style="width:64px;height:auto;display:block;">
        </td>
      @endif
      <td style="vertical-align:middle;border:none;padding:0;text-align:left;line-height:1.22;">
        <div style="font-size:13pt;font-weight:bold;letter-spacing:0.3px;color:#0a2540;font-style:italic;font-family:Arial,DejaVu Sans,sans-serif;">BADAN PUSAT STATISTIK</div>
        <div style="font-size:13pt;font-weight:bold;letter-spacing:0.3px;color:#0a2540;font-style:italic;font-family:Arial,DejaVu Sans,sans-serif;">{{ $kopSatker }}</div>
      </td>
    </tr>
  </table>
  <div style="border-top:2pt solid #0a2540;margin-bottom:18px;"></div>
@else
  <table style="width:100%;border-collapse:collapse;margin-bottom:{{ $kopRingkas ? '10px' : '4px' }};border:none;">
    <tr>
      @if($kopLogoSrc)
        <td style="width:{{ $kopRingkas ? '58px' : '68px' }};vertical-align:middle;border:none;padding:0 12px {{ $kopRingkas ? '0' : '6px' }} 0;">
          <img src="{{ $kopLogoSrc }}" alt="Logo BPS" style="width:{{ $kopRingkas ? '52px' : '60px' }};height:auto;display:block;">
        </td>
      @endif
      <td style="vertical-align:middle;border:none;padding:0 0 {{ $kopRingkas ? '0' : '6px' }} 0;text-align:left;line-height:1.22;">
        <div style="font-size:{{ $kopRingkas ? '11pt' : '13pt' }};font-weight:bold;letter-spacing:0.3px;color:#0a2540;font-style:italic;font-family:Arial,DejaVu Sans,sans-serif;">BADAN PUSAT STATISTIK</div>
        <div style="font-size:{{ $kopRingkas ? '11pt' : '13pt' }};font-weight:bold;letter-spacing:0.3px;color:#0a2540;font-style:italic;font-family:Arial,DejaVu Sans,sans-serif;">{{ $kopSatker }}</div>
        @if(! $kopRingkas)
          <div style="font-size:7.8pt;color:#222222;margin-top:2px;font-family:Arial,DejaVu Sans,sans-serif;">
            {{ implode(' · ', $kopKontakParts) }}<br>
            Homepage: <span style="color:#1d4ed8;text-decoration:underline;">{{ $kopWeb }}</span> &nbsp; E-mail: {{ $kopEmail }}
          </div>
        @endif
      </td>
      @if($kopLogoKananSrc && ! $kopRingkas)
        <td style="width:92px;vertical-align:middle;border:none;padding:0 0 6px 8px;text-align:right;">
          <img src="{{ $kopLogoKananSrc }}" alt="Logo Kegiatan" style="width:86px;height:auto;display:inline-block;">
        </td>
      @endif
    </tr>
  </table>
  @if(! $kopRingkas)
    <div style="border-top:2pt solid #0a2540;margin-bottom:12px;"></div>
  @endif
@endif
