<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>SPTJM Keterlambatan Pengajuan Perjalanan Dinas</title>
    <style>
        @page {
            size: 215mm 330mm;
            margin: 20mm 20mm 20mm 25mm;
        }
        body {
            font-family: 'Times New Roman', Times, serif;
            font-size: 11.5pt;
            line-height: 1.5;
            color: #111;
        }
        .header {
            text-align: center;
            border-bottom: 2px solid #000;
            padding-bottom: 8px;
            margin-bottom: 18px;
        }
        .header h2 {
            margin: 0;
            font-size: 13pt;
            text-transform: uppercase;
        }
        .header p {
            margin: 2px 0 0;
            font-size: 10pt;
        }
        .title {
            text-align: center;
            font-weight: bold;
            text-decoration: underline;
            font-size: 12pt;
            margin: 14px 0 18px;
            text-transform: uppercase;
        }
        table.meta {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 14px;
        }
        table.meta td {
            padding: 3px 4px;
            vertical-align: top;
        }
        table.meta td.label {
            width: 34%;
        }
        table.meta td.sep {
            width: 3%;
        }
        .box-alasan {
            border: 1px solid #444;
            padding: 10px 12px;
            margin: 10px 0 16px;
            background: #fafafa;
        }
        table.ttd {
            width: 100%;
            margin-top: 32px;
            border-collapse: collapse;
        }
        table.ttd td {
            width: 50%;
            vertical-align: top;
            text-align: center;
        }
        .spacer {
            height: 64px;
        }
    </style>
</head>
<body>
    @php
        $satkerNama = strtoupper((string) config('satker.nama_instansi', 'BADAN PUSAT STATISTIK KABUPATEN MEMPAWAH'));
        $ibuKota = (string) config('satker.ibu_kota', 'Mempawah');
        $pelaksanaNama = $penugasan->pegawai?->nama ?? $penugasan->mitra?->nama_1 ?? '-';
        $pelaksanaId = $penugasan->pegawai?->nip ?? $penugasan->mitra?->id_sobat ?? '-';
        $pelaksanaLabel = $penugasan->pegawai ? 'NIP' : 'ID Sobat';
        $pelaksanaJabatan = $penugasan->pegawai?->jabatan ?? 'Mitra Statistik';
        $noSt = $penugasan->suratTugas?->nomor_surat_tugas ?? '-';
        $noSpd = $penugasan->suratPerjadin?->nomor_surat_perjadin ?? '-';
        $tglMulai = $penugasan->tgl_mulai_tugas ? \Illuminate\Support\Carbon::parse($penugasan->tgl_mulai_tugas)->translatedFormat('d F Y') : '-';
        $tglAkhir = $penugasan->tgl_akhir_tugas ? \Illuminate\Support\Carbon::parse($penugasan->tgl_akhir_tugas)->translatedFormat('d F Y') : '-';
        $tglBatas = !empty($evaluasi['batas_pengajuan_at']) ? \Illuminate\Support\Carbon::parse($evaluasi['batas_pengajuan_at'])->translatedFormat('d F Y') : '-';
    @endphp

    <div class="header">
        <h2>{{ $satkerNama }}</h2>
        <p>Dokumen Pertanggungjawaban Keterlambatan Pengajuan Perjalanan Dinas</p>
    </div>

    <div class="title">Surat Pernyataan Tanggung Jawab Mutlak (SPTJM)<br>Keterlambatan Pengajuan Pembayaran Perjalanan Dinas</div>

    <p>Yang bertanda tangan di bawah ini:</p>
    <table class="meta">
        <tr>
            <td class="label">Nama</td>
            <td class="sep">:</td>
            <td><strong>{{ $pelaksanaNama }}</strong></td>
        </tr>
        <tr>
            <td class="label">{{ $pelaksanaLabel }}</td>
            <td class="sep">:</td>
            <td>{{ $pelaksanaId }}</td>
        </tr>
        <tr>
            <td class="label">Jabatan / Peran</td>
            <td class="sep">:</td>
            <td>{{ $pelaksanaJabatan }}</td>
        </tr>
    </table>

    <p>Dengan ini menyatakan dengan sesungguhnya bahwa pelaksanaan perjalanan dinas berikut:</p>
    <table class="meta">
        <tr>
            <td class="label">Kegiatan</td>
            <td class="sep">:</td>
            <td>{{ $penugasan->kegiatan?->nama ?? '-' }}</td>
        </tr>
        <tr>
            <td class="label">Nomor Surat Tugas</td>
            <td class="sep">:</td>
            <td>{{ $noSt }}</td>
        </tr>
        <tr>
            <td class="label">Nomor SPD</td>
            <td class="sep">:</td>
            <td>{{ $noSpd }}</td>
        </tr>
        <tr>
            <td class="label">Tanggal Pelaksanaan</td>
            <td class="sep">:</td>
            <td>{{ $tglMulai }} s.d. {{ $tglAkhir }}</td>
        </tr>
        <tr>
            <td class="label">Batas Pengajuan Normal (1 Bulan)</td>
            <td class="sep">:</td>
            <td>{{ $tglBatas }}</td>
        </tr>
    </table>

    <p>Benar telah dilaksanakan sesuai ketentuan yang berlaku, namun pengajuan pencairannya melewati batas waktu 1 (satu) bulan disebabkan oleh:</p>
    <div class="box-alasan">
        {{ $alasan }}
    </div>

    <p>Demikian Surat Pernyataan ini dibuat dengan penuh kesadaran dan tanggung jawab mutlak sebagai kelengkapan administrasi pencairan biaya perjalanan dinas. Apabila di kemudian hari ditemukan ketidaksesuaian, saya bersedia mempertanggungjawabkannya sesuai peraturan perundang-undangan yang berlaku.</p>

    <table class="ttd">
        <tr>
            <td>
                Mengetahui,<br>
                Pejabat Pembuat Komitmen (PPK)
                <div class="spacer"></div>
                <strong><u>{{ $ppk?->nama ?? '..............................' }}</u></strong><br>
                NIP. {{ $ppk?->nip ?? '..............................' }}
            </td>
            <td>
                {{ $ibuKota }}, {{ now()->translatedFormat('d F Y') }}<br>
                Yang Membuat Pernyataan,
                <div class="spacer"></div>
                <strong><u>{{ $pelaksanaNama }}</u></strong><br>
                {{ $pelaksanaLabel }}. {{ $pelaksanaId }}
            </td>
        </tr>
    </table>
</body>
</html>
