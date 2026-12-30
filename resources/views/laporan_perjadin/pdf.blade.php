@php
    $isPdfMode = $isPdf ?? false;
    $hasPhotos = !empty($photos) && count($photos) > 0;
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Perjalanan Dinas - {{ $namaPelaksana }}</title>
    <style>
        @page {
            size: 215mm 330mm;
            margin: 12mm 14mm;
        }
        * {
            box-sizing: border-box;
        }
        body {
            font-family: Arial, Helvetica, sans-serif;
            font-size: 10.5pt;
            line-height: 1.4;
            color: #111827;
            margin: 0;
            padding: 0;
            background: {{ $isPdfMode ? '#ffffff' : '#e5e7eb' }};
        }
        .toolbar-no-print {
            position: sticky;
            top: 0;
            z-index: 50;
            background: #1f2937;
            color: #f9fafb;
            padding: 10px 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 13px;
        }
        .toolbar-actions {
            display: flex;
            gap: 8px;
        }
        .btn-toolbar {
            display: inline-block;
            padding: 6px 14px;
            border-radius: 6px;
            text-decoration: none;
            font-weight: 600;
            cursor: pointer;
            border: 0;
            font-size: 12.5px;
        }
        .btn-print {
            background: #2563eb;
            color: #ffffff;
        }
        .btn-pdf {
            background: #10b981;
            color: #ffffff;
        }
        .f4-sheet {
            width: {{ $isPdfMode ? '100%' : '215mm' }};
            min-height: {{ $isPdfMode ? 'auto' : '330mm' }};
            margin: {{ $isPdfMode ? '0' : '16px auto' }};
            padding: {{ $isPdfMode ? '0' : '14mm 15mm' }};
            background: #ffffff;
            box-shadow: {{ $isPdfMode ? 'none' : '0 4px 18px rgba(0, 0, 0, 0.14)' }};
        }
        .doc-title {
            text-align: center;
            font-size: 12.5pt;
            font-weight: 700;
            letter-spacing: 0.4px;
            margin: 0 0 14px 0;
            text-transform: uppercase;
        }
        .meta-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 12px;
            font-size: 10pt;
        }
        .meta-table td {
            padding: 2.5px 4px;
            vertical-align: top;
        }
        .meta-label {
            width: 168px;
            font-weight: 600;
        }
        .meta-sep {
            width: 14px;
            text-align: center;
        }
        .report-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 8px;
            margin-bottom: 12px;
            font-size: 9.5pt;
        }
        .report-table th,
        .report-table td {
            border: 1px solid #000000;
            padding: 5px 6px;
            vertical-align: top;
        }
        .report-table th {
            background: #f3f4f6;
            font-weight: 700;
            text-align: center;
        }
        .report-table td.col-no {
            width: 28px;
            text-align: center;
        }
        .report-table td.col-waktu {
            width: 112px;
            text-align: center;
        }
        .report-table td.col-uraian {
            width: 36%;
        }
        .report-table td.col-masalah {
            width: 24%;
        }
        .report-table td.col-ket {
            width: 22%;
        }
        .section-block {
            margin-top: 8px;
            font-size: 10pt;
            page-break-inside: avoid;
        }
        .section-title {
            font-weight: 700;
            margin: 6px 0 2px 0;
        }
        .section-body {
            text-align: justify;
            margin: 0 0 6px 0;
            white-space: pre-line;
        }
        .signature-wrap {
            width: 100%;
            margin-top: 14px;
            page-break-inside: avoid;
            break-inside: avoid;
        }
        .signature-table {
            width: 100%;
            border-collapse: collapse;
        }
        .signature-cell-right {
            width: 44%;
            text-align: center;
            vertical-align: top;
            font-size: 10pt;
        }
        .photos-section {
            margin-top: 20px;
            padding-top: 14px;
            border-top: 1px dashed #9ca3af;
        }
        .photos-keep-together {
            page-break-inside: avoid;
            break-inside: avoid;
        }
        .photos-heading {
            page-break-after: avoid;
            break-after: avoid;
        }
        .photo-grid-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 8px;
        }
        .photo-grid-table tr {
            page-break-inside: avoid;
            break-inside: avoid;
        }
        .photo-card {
            width: 50%;
            border: 1px solid #cbd5e1;
            padding: 6px;
            vertical-align: top;
            background: #ffffff;
        }
        .photo-img {
            width: 100%;
            height: 200px;
            object-fit: cover;
            display: block;
            margin-bottom: 6px;
            border: 1px solid #e5e7eb;
        }
        .photo-meta {
            font-size: 8.5pt;
            line-height: 1.35;
            color: #1f2937;
        }
        .photo-caption {
            font-weight: 700;
            margin-bottom: 2px;
            color: #111827;
        }
        .photo-note {
            font-size: 7.5pt;
            color: #6b7280;
            margin-top: 2px;
        }
        @media print {
            body {
                background: #ffffff;
            }
            .toolbar-no-print {
                display: none !important;
            }
            .f4-sheet {
                width: 100%;
                min-height: auto;
                margin: 0;
                padding: 0;
                box-shadow: none;
            }
        }
    </style>
</head>
<body>
@if (!$isPdfMode)
    <div class="toolbar-no-print">
        <div>
            <strong>Pratinjau Cetak Laporan Perjalanan Dinas (F4)</strong> &mdash; {{ $namaPelaksana }}
        </div>
        <div class="toolbar-actions">
            <a class="btn-toolbar btn-pdf" href="{{ url("/cetak/laporan-perjadin/{$penugasan->id}?format=pdf&download=1") }}">Download PDF</a>
            <button type="button" class="btn-toolbar btn-print" onclick="window.print()">Cetak (F4)</button>
        </div>
    </div>
@endif

<div class="f4-sheet">
    <h1 class="doc-title">LAPORAN HASIL PERJALANAN DINAS</h1>

    <table class="meta-table">
        <tr>
            <td class="meta-label">Nama Kegiatan</td>
            <td class="meta-sep">:</td>
            <td>{{ $identitas['kegiatan_nama'] }}</td>
        </tr>
        <tr>
            <td class="meta-label">Pelaksana Tugas</td>
            <td class="meta-sep">:</td>
            <td>
                <strong>{{ $namaPelaksana }}</strong> ({{ $nipPelaksana }})
                @if (!empty($pangkatGolPelaksana) && $pangkatGolPelaksana !== '-')
                    &mdash; {{ $pangkatGolPelaksana }}
                @endif
            </td>
        </tr>
        <tr>
            <td class="meta-label">Jabatan</td>
            <td class="meta-sep">:</td>
            <td>{{ $jabatanPelaksana }}</td>
        </tr>
        <tr>
            <td class="meta-label">Dasar Pelaksanaan</td>
            <td class="meta-sep">:</td>
            <td>{{ $dasar }}</td>
        </tr>
        <tr>
            <td class="meta-label">Moda Transportasi</td>
            <td class="meta-sep">:</td>
            <td>{{ $moda }}</td>
        </tr>
        <tr>
            <td class="meta-label">Daerah yang Dikunjungi</td>
            <td class="meta-sep">:</td>
            <td>{{ $daerahDikunjungi }}</td>
        </tr>
        <tr>
            <td class="meta-label">Tanggal Penugasan</td>
            <td class="meta-sep">:</td>
            <td>
                {{ $identitas['tgl_mulai_tugas'] ? \Illuminate\Support\Carbon::parse($identitas['tgl_mulai_tugas'])->locale('id')->translatedFormat('d F Y') : '-' }}
                @if ($identitas['tgl_akhir_tugas'] && $identitas['tgl_akhir_tugas'] !== $identitas['tgl_mulai_tugas'])
                    s.d. {{ \Illuminate\Support\Carbon::parse($identitas['tgl_akhir_tugas'])->locale('id')->translatedFormat('d F Y') }}
                @endif
            </td>
        </tr>
    </table>

    @if (!empty($uraianPolished) && empty($tabelKegiatan))
        <div class="section-block">
            <div class="section-title">Uraian Pelaksanaan Tugas</div>
            <div class="section-body">{{ $uraianPolished }}</div>
            @if (!empty($permasalahanSolusiPolished))
                <div class="section-title">Permasalahan &amp; Solusi</div>
                <div class="section-body">{{ $permasalahanSolusiPolished }}</div>
            @endif
        </div>
    @else
        <table class="report-table">
            <thead>
                <tr>
                    <th>No</th>
                    <th>Hari / Tanggal &amp; Waktu</th>
                    <th>Uraian Kegiatan</th>
                    <th>Permasalahan / Pemecahan</th>
                    <th>Keterangan</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($tabelKegiatan as $index => $row)
                    @php
                        $tglLabel = $row['tanggal'] ?? '';
                        try {
                            $tglLabel = $tglLabel ? \Illuminate\Support\Carbon::parse($tglLabel)->locale('id')->translatedFormat('d M Y') : '-';
                        } catch (\Throwable $e) {
                            // Keep raw date
                        }
                    @endphp
                    <tr>
                        <td class="col-no">{{ $index + 1 }}</td>
                        <td class="col-waktu">
                            <div><strong>{{ $tglLabel }}</strong></div>
                            <div>{{ $row['waktu'] ?? '-' }}</div>
                        </td>
                        <td class="col-uraian">{!! nl2br(e($row['uraian_kegiatan'] ?? '-')) !!}</td>
                        <td class="col-masalah">{!! nl2br(e($row['permasalahan_pemecahan'] ?? '-')) !!}</td>
                        <td class="col-ket">{!! nl2br(e($row['keterangan'] ?? '-')) !!}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" style="text-align: center; padding: 14px; color: #6b7280;">
                            Belum ada rincian kegiatan yang diisikan.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    @endif

    @if (!empty($ringkasan))
        <div class="section-block">
            <div class="section-title">Ringkasan Pelaksanaan</div>
            <div class="section-body">{{ $ringkasan }}</div>
        </div>
    @endif

    @if (!empty($kesimpulan))
        <div class="section-block">
            <div class="section-title">Kesimpulan</div>
            <div class="section-body">{{ $kesimpulan }}</div>
        </div>
    @endif

    @if (!empty($tindakLanjut))
        <div class="section-block">
            <div class="section-title">Tindak Lanjut</div>
            <div class="section-body">{{ $tindakLanjut }}</div>
        </div>
    @endif

    <div class="signature-wrap">
        <table class="signature-table">
            <tr>
                <td style="width: 56%;"></td>
                <td class="signature-cell-right">
                    <div>{{ $kotaSurat }}, {{ $tanggalLaporanFormatted }}</div>
                    <div>Pelaksana Perjalanan Dinas,</div>
                    <div style="height: 48px;"></div>
                    <div><strong><u>{{ $namaPelaksana }}</u></strong></div>
                    <div>{{ $nipPelaksana }}</div>
                </td>
            </tr>
        </table>
    </div>

    @if ($hasPhotos)
        @php
            $photoPairs = array_chunk($photos, 2);
            $firstPair = $photoPairs[0] ?? [];
            $remainingPairs = array_slice($photoPairs, 1);
        @endphp
        <div class="photos-section">
            <div class="photos-keep-together">
                <div class="photos-heading">
                    <h2 class="doc-title" style="font-size: 11pt; margin-bottom: 4px;">LAMPIRAN DOKUMENTASI KEGIATAN</h2>
                    <div style="text-align: center; font-size: 9pt; margin-bottom: 8px; color: #374151;">
                        {{ $identitas['kegiatan_nama'] }} &mdash; {{ $daerahDikunjungi }}
                    </div>
                </div>
                <table class="photo-grid-table">
                    <tr>
                        @foreach ($firstPair as $photo)
                            <td class="photo-card">
                                <img class="photo-img" src="{{ $photo['src'] }}" alt="{{ $photo['caption'] }}">
                                <div class="photo-meta">
                                    <div class="photo-caption">Foto {{ $photo['index'] }}: {{ $photo['caption'] }}</div>
                                    @if (!empty($photo['address']))
                                        <div>Lokasi: {{ $photo['address'] }}</div>
                                    @endif
                                    @if (!empty($photo['has_embedded_watermark']))
                                        <div>{{ $photo['date_label'] }}@if (!empty($photo['coordinate'])) &middot; {{ $photo['coordinate'] }}@endif</div>
                                        <div class="photo-note">Timestamp &amp; koordinat tertanam dari kamera lapangan</div>
                                    @else
                                        @if (!empty($photo['coordinate']))
                                            <div>Koordinat: {{ $photo['coordinate'] }}</div>
                                        @endif
                                        <div>Tanggal: {{ $photo['date_label'] }}</div>
                                    @endif
                                </div>
                            </td>
                        @endforeach
                        @if (count($firstPair) === 1)
                            <td style="width: 50%;"></td>
                        @endif
                    </tr>
                </table>
            </div>

            @if (!empty($remainingPairs))
                <table class="photo-grid-table" style="margin-top: -8px;">
                    @foreach ($remainingPairs as $pair)
                        <tr>
                            @foreach ($pair as $photo)
                                <td class="photo-card">
                                    <img class="photo-img" src="{{ $photo['src'] }}" alt="{{ $photo['caption'] }}">
                                    <div class="photo-meta">
                                        <div class="photo-caption">Foto {{ $photo['index'] }}: {{ $photo['caption'] }}</div>
                                        @if (!empty($photo['address']))
                                            <div>Lokasi: {{ $photo['address'] }}</div>
                                        @endif
                                        @if (!empty($photo['has_embedded_watermark']))
                                            <div>{{ $photo['date_label'] }}@if (!empty($photo['coordinate'])) &middot; {{ $photo['coordinate'] }}@endif</div>
                                            <div class="photo-note">Timestamp &amp; koordinat tertanam dari kamera lapangan</div>
                                        @else
                                            @if (!empty($photo['coordinate']))
                                                <div>Koordinat: {{ $photo['coordinate'] }}</div>
                                            @endif
                                            <div>Tanggal: {{ $photo['date_label'] }}</div>
                                        @endif
                                    </div>
                                </td>
                            @endforeach
                            @if (count($pair) === 1)
                                <td style="width: 50%;"></td>
                            @endif
                        </tr>
                    @endforeach
                </table>
            @endif
        </div>
    @endif
</div>
</body>
</html>
