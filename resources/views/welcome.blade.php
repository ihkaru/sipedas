@php
    $satkerNama = config('satker.nama', 'BPS Kabupaten Mempawah');
    $satkerKode = config('satker.kode', '6104');
    $satkerAlamat = config('satker.alamat', 'Jl. Raden Kusno No. 59, Mempawah');
    $satkerEmail = config('satker.email', 'bps6104@bps.go.id');
    $satkerWebsite = config('satker.website', 'https://mempawahkab.bps.go.id');
    $pwaUrl = rtrim((string) (config('pwa.url') ?: 'https://dokterv.dvlpid.my.id'), '/');
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#f8fafc" id="dv-theme-meta">
    <title>Dokter V — Digitalisasi dan Otomatisasi Kelola Transaksi Keuangan Elektronik Real-time - Verifikasi | {{ $satkerNama }}</title>
    <meta name="description" content="Dokter V (Digitalisasi dan Otomatisasi Kelola Transaksi Keuangan Elektronik Real-time - Verifikasi): layanan web dan aplikasi HP {{ $satkerNama }} untuk input sekali, cetak 21 dokumen keuangan & dinas, pemeriksaan kelengkapan berkas, serta verifikasi pencairan real-time.">
    <link rel="icon" type="image/svg+xml" href="/logo.svg?v=2">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Google+Sans:wght@400;500;600;700&family=IBM+Plex+Mono:wght@500;600&family=Newsreader:ital,opsz,wght@1,6..72,500;1,6..72,600&display=swap" rel="stylesheet">
    <script>
        (function () {
            try {
                var saved = localStorage.getItem('dv_landing_theme');
                var prefersDark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
                var dark = saved === 'dark' || (!saved && prefersDark);
                if (dark) {
                    document.documentElement.classList.add('dark');
                    var m = document.getElementById('dv-theme-meta');
                    if (m) m.setAttribute('content', '#000000');
                }
                if (!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches)) {
                    document.documentElement.classList.add('dvc-boot-blank', 'dv-js-reveal');
                    window.setTimeout(function () {
                        document.documentElement.classList.remove('dvc-boot-blank');
                    }, 1600);
                    window.setTimeout(function () {
                        if (!window.__dvRevealMounted) {
                            document.documentElement.classList.remove('dv-js-reveal');
                        }
                    }, 2600);
                }
            } catch (e) {}
        })();
    </script>
    <link rel="stylesheet" href="/css/landing.css?v=8">
</head>
<body>
    <!-- Top Navigation -->
    <nav class="dv-nav" aria-label="Navigasi utama">
        <div class="dv-container dv-nav-inner">
            <a href="#beranda" class="dv-brand" data-dvc="nav-brand">
                <img src="/logo.svg?v=2" alt="Logo Dokter V">
                <span class="dv-brand-text">
                    <span class="dv-brand-name">Dokter V</span>
                    <span class="dv-brand-sub">{{ $satkerNama }}</span>
                </span>
            </a>

            <div class="dv-nav-links" data-dvc="nav-links">
                <a href="#dokumen">21 Dokumen</a>
                <a href="#alur">Alur Kerja</a>
                <a href="#pwa">Aplikasi HP</a>
                <a href="#bantuan-ai">Bantuan AI</a>
            </div>

            <div class="dv-nav-actions">
                <button type="button" class="dv-btn dv-btn-ghost" id="dv-theme-toggle" data-dvc="nav-theme" aria-label="Ubah tema terang/gelap" title="Ubah tema">
                    <svg id="dv-icon-sun" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" style="display:none;">
                        <circle cx="12" cy="12" r="4"></circle>
                        <path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"></path>
                    </svg>
                    <svg id="dv-icon-moon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"></path>
                    </svg>
                </button>
                <a href="{{ $pwaUrl }}" target="_blank" rel="noopener" class="dv-btn dv-btn-outline dv-btn-sm dv-btn-hide-xs" data-dvc="nav-pwa">Versi HP</a>
                <a href="/a" class="dv-btn dv-btn-primary dv-btn-sm" data-dvc="nav-login">Masuk Web</a>
            </div>
        </div>
        <div class="dv-scroll-progress" aria-hidden="true"></div>
    </nav>

    <!-- Asymmetric Hero + Dual Interactive Showcase -->
    <header class="dv-hero-section" id="beranda">
        <!-- Calm Abstract Interactive SVG Contour Backdrop (Mouse + Scroll Reactive, Pure GPU) -->
        <div class="dv-hero-grid-texture" data-px-depth="-10" aria-hidden="true"></div>
        <div class="dv-mouse-spotlight" id="dv-mouse-spotlight" aria-hidden="true"></div>
        <div class="dv-ambient-bg" id="dv-ambient-bg" aria-hidden="true">
            <svg viewBox="0 0 1440 720" fill="none" preserveAspectRatio="xMidYMid slice">
                <defs>
                    <radialGradient id="dv-aura-blue" cx="50%" cy="50%" r="50%">
                        <stop offset="0%" stop-color="var(--dv-amb-blue)" stop-opacity="var(--dv-amb-aura-blue)"/>
                        <stop offset="100%" stop-color="var(--dv-amb-blue)" stop-opacity="0"/>
                    </radialGradient>
                    <radialGradient id="dv-aura-green" cx="50%" cy="50%" r="50%">
                        <stop offset="0%" stop-color="var(--dv-amb-green)" stop-opacity="var(--dv-amb-aura-green)"/>
                        <stop offset="100%" stop-color="var(--dv-amb-green)" stop-opacity="0"/>
                    </radialGradient>
                    <radialGradient id="dv-aura-amber" cx="50%" cy="50%" r="50%">
                        <stop offset="0%" stop-color="var(--dv-amb-amber)" stop-opacity="var(--dv-amb-aura-amber)"/>
                        <stop offset="100%" stop-color="var(--dv-amb-amber)" stop-opacity="0"/>
                    </radialGradient>
                </defs>

                <g data-px-depth="12">
                    <circle cx="220" cy="190" r="390" fill="url(#dv-aura-blue)"/>
                    <circle cx="1180" cy="480" r="420" fill="url(#dv-aura-green)"/>
                    <circle cx="960" cy="135" r="280" fill="url(#dv-aura-amber)"/>
                </g>

                <g data-px-depth="18">
                    <g class="dv-amb-drift-a">
                        <path d="M-80 510 C 210 340, 440 580, 760 400 C 1020 250, 1240 310, 1520 170" stroke="var(--dv-amb-blue)" stroke-width="1.9" stroke-opacity="0.46" stroke-linecap="round"/>
                        <path d="M-80 560 C 230 400, 470 620, 790 445 C 1050 300, 1260 355, 1520 225" stroke="var(--dv-amb-blue)" stroke-width="1.35" stroke-opacity="0.28"/>
                        <path d="M-80 612 C 250 462, 500 660, 820 492 C 1080 352, 1280 402, 1520 280" stroke="var(--dv-amb-blue)" stroke-width="1" stroke-opacity="0.16"/>
                    </g>
                </g>
                <g data-px-depth="-24">
                    <g class="dv-amb-drift-b">
                        <path d="M-60 430 C 220 600, 500 320, 820 490 C 1080 625, 1260 420, 1520 350" stroke="var(--dv-amb-green)" stroke-width="1.7" stroke-opacity="0.42" stroke-linecap="round"/>
                        <path d="M-60 472 C 240 640, 520 365, 840 532 C 1100 662, 1280 468, 1520 400" stroke="var(--dv-amb-green)" stroke-width="1.1" stroke-opacity="0.22"/>
                    </g>
                </g>
                <g data-px-depth="26">
                    <g class="dv-amb-drift-c">
                        <path d="M-40 310 C 260 150, 560 390, 900 185 C 1140 40, 1300 130, 1500 70" stroke="var(--dv-amb-amber)" stroke-width="1.5" stroke-opacity="0.38" stroke-dasharray="7 9" stroke-linecap="round"/>
                    </g>
                </g>
                <g data-px-depth="-30">
                    <g class="dv-amb-orbit" transform="translate(1150 190)">
                        <circle r="118" stroke="var(--dv-amb-blue)" stroke-width="1.3" stroke-opacity="0.32" stroke-dasharray="5 7"/>
                        <circle r="178" stroke="var(--dv-amb-green)" stroke-width="1.15" stroke-opacity="0.24"/>
                        <circle r="236" stroke="var(--dv-amb-amber)" stroke-width="0.9" stroke-opacity="0.16" stroke-dasharray="2 8"/>
                        <circle cx="118" cy="0" r="5" fill="var(--dv-amb-blue)" fill-opacity="0.72"/>
                        <circle cx="0" cy="-178" r="4.5" fill="var(--dv-amb-green)" fill-opacity="0.68"/>
                        <circle cx="-168" cy="166" r="4.2" fill="var(--dv-amb-amber)" fill-opacity="0.72"/>
                    </g>
                </g>
                <g data-px-depth="20">
                    <g class="dv-amb-pulse" stroke-linecap="round">
                        <line x1="118" y1="128" x2="138" y2="128" stroke="var(--dv-amb-blue)" stroke-width="1.5" stroke-opacity="0.52"/>
                        <line x1="128" y1="118" x2="128" y2="138" stroke="var(--dv-amb-blue)" stroke-width="1.5" stroke-opacity="0.52"/>
                        <line x1="690" y1="110" x2="704" y2="110" stroke="var(--dv-amb-green)" stroke-width="1.3" stroke-opacity="0.45"/>
                        <line x1="697" y1="103" x2="697" y2="117" stroke="var(--dv-amb-green)" stroke-width="1.3" stroke-opacity="0.45"/>
                        <circle cx="1015" cy="542" r="5" fill="var(--dv-amb-amber)" fill-opacity="0.48"/>
                        <circle cx="420" cy="596" r="3.5" fill="var(--dv-amb-blue)" fill-opacity="0.42"/>
                    </g>
                </g>
            </svg>
        </div>

        <div class="dv-container dv-hero-grid">
            <div>
                <div class="dv-satker-meta" data-dvc="hero-satker">
                    <span class="dv-status-dot"></span>
                    <span>{{ $satkerNama }}</span>
                    <span class="dv-mono" style="opacity:0.7;">· {{ $satkerKode }}</span>
                </div>

                <p class="dv-hero-acronym" data-dvc="hero-acronym">
                    <span class="dv-acronym-code">DOKTER-V</span>
                    <span><strong>D</strong>igitalisasi dan <strong>O</strong>tomatisasi <strong>K</strong>elola <strong>T</strong>ransaksi Keuangan <strong>E</strong>lektronik <strong>R</strong>eal-time — <strong>V</strong>erifikasi</span>
                </p>

                <h1 class="dv-hero-title" data-dvc="hero-title">
                    Input sekali, cetak <em>21 dokumen</em> keuangan &amp; dinas.
                </h1>

                <p class="dv-hero-desc" data-dvc="hero-desc">
                    Satu sumber data dari tarikan POK &amp; Manmit, unggah PDF FP BOS, Surat Tugas, jadwal translok, hingga foto GPS lapangan—menghasilkan 21 berkas PDF &amp; Excel siap periksa dan verifikasi pencairan tanpa mengetik ulang.
                </p>

                <div class="dv-hero-ctas">
                    <a href="/a" class="dv-btn dv-btn-primary" data-dvc="cta-primary">
                        Masuk Panel Web
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 5l7 7-7 7"/></svg>
                    </a>
                    <a href="{{ $pwaUrl }}" target="_blank" rel="noopener" class="dv-btn dv-btn-outline" data-dvc="cta-pwa">
                        Buka Aplikasi HP
                    </a>
                    <button type="button" class="dv-btn dv-btn-ghost" data-dvc="replay" title="Putar ulang animasi" aria-label="Putar ulang animasi">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/></svg>
                    </button>
                </div>

                <div class="dv-hero-trust" data-dvc="hero-trust">
                    <span class="dv-hero-trust-item">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                        Login Akun BPS (SSO)
                    </span>
                    <span class="dv-hero-trust-item">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                        Pemeriksaan &amp; Verifikasi Dokumen
                    </span>
                    <span class="dv-hero-trust-item">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M8 13h8M8 17h5"/></svg>
                        Cetak PDF F4 Otomatis
                    </span>
                </div>
            </div>

            <!-- Interactive Live Stage (Web Workbench + Mobile PWA Frame) -->
            <div class="dv-stage" data-dvc="stage" aria-label="Pratinjau tampilan Dokter V di komputer dan HP">
                <div class="dv-web-mock" data-dvc="web-mock">
                    <div class="dv-web-chrome">
                        <div class="dv-window-dots"><span></span><span></span><span></span></div>
                        <span class="dv-url-pill">Dokter V · Panel Web</span>
                        <span style="width:28px;"></span>
                    </div>
                    <div class="dv-web-body">
                        <div class="dv-mock-hero" data-dvc="mock-hero">
                            <div class="dv-mock-hero-content">
                                <div class="dv-mock-top-row">
                                    <div>
                                        <div class="dv-mock-satker">{{ $satkerNama }}</div>
                                        <div class="dv-mock-heading" data-dvc="mock-heading">Ringkasan Penugasan</div>
                                    </div>
                                    <span class="dv-mock-pill">{{ $satkerKode }}</span>
                                </div>
                                <div class="dv-mock-kpis tabular-nums">
                                    <div class="dv-mock-kpi" data-dvc="mock-kpi">
                                        <div class="dv-mock-kpi-val">18</div>
                                        <div class="dv-mock-kpi-lbl">ST Aktif</div>
                                    </div>
                                    <div class="dv-mock-kpi" data-dvc="mock-kpi">
                                        <div class="dv-mock-kpi-val">42</div>
                                        <div class="dv-mock-kpi-lbl">Jadwal Translok</div>
                                    </div>
                                    <div class="dv-mock-kpi" data-dvc="mock-kpi">
                                        <div class="dv-mock-kpi-val">96%</div>
                                        <div class="dv-mock-kpi-lbl">Terkumpul</div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="dv-mock-rows">
                            <div class="dv-mock-row" data-dvc="mock-row">
                                <div class="dv-mock-row-main">
                                    <div class="dv-mock-row-title">ST Bersama · Pendataan Lapangan</div>
                                    <div class="dv-mock-row-meta dv-mono">B-142/{{ $satkerKode }}1 · 6 petugas</div>
                                </div>
                                <span class="dv-mock-badge is-blue">Siap Cetak</span>
                            </div>
                            <div class="dv-mock-row" data-dvc="mock-row">
                                <div class="dv-mock-row-main">
                                    <div class="dv-mock-row-title">Jadwal Translok (Cegah Ganda)</div>
                                    <div class="dv-mock-row-meta">Sinkron jadwal pegawai &amp; mitra</div>
                                </div>
                                <span class="dv-mock-badge is-green">Terverifikasi</span>
                            </div>
                            <div class="dv-mock-row" data-dvc="mock-row">
                                <div class="dv-mock-row-main">
                                    <div class="dv-mock-row-title">Verifikasi Pembayaran</div>
                                    <div class="dv-mock-row-meta">Bendahara → PPSPM → PPK</div>
                                </div>
                                <span class="dv-mock-badge is-amber">Tinjau PPK</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Companion Mobile Preview -->
                <div class="dv-phone-mock" data-dvc="phone-mock">
                    <div class="dv-phone-notch"></div>
                    <div class="dv-phone-head">
                        <div class="dv-phone-brand">
                            <img src="/logo.svg?v=2" alt="Dokter V Mobile">
                            <span>Dokter V Mobile</span>
                        </div>
                        <span class="dv-mock-badge is-blue" style="font-size:0.56rem;padding:2px 6px;">HP</span>
                    </div>
                    <div class="dv-phone-card" data-dvc="phone-card">
                        <div class="dv-phone-card-title">Kamera GPS Satelit</div>
                        <div class="dv-phone-card-sub">Foto beruntun · simpan tanpa sinyal</div>
                    </div>
                    <div class="dv-phone-card" data-dvc="phone-card">
                        <div class="dv-phone-card-title">Draf Laporan · Bantuan AI</div>
                        <div class="dv-phone-card-sub">Tinjau sebelum cetak F4</div>
                        <div class="dv-phone-shimmer"></div>
                    </div>
                    <div class="dv-phone-tabs">
                        <span class="dv-phone-tab is-active">
                            <svg class="dv-ico-tab" viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" fill-opacity="0.16" d="M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/><path d="M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/></svg>
                            <span>Beranda</span>
                        </span>
                        <span class="dv-phone-tab">
                            <svg class="dv-ico-tab" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="4" width="18" height="17" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>
                            <span>Jadwal</span>
                        </span>
                        <span class="dv-phone-tab">
                            <svg class="dv-ico-tab" viewBox="0 0 24 24" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M8 13h8M8 17h5"/></svg>
                            <span>Laporan</span>
                        </span>
                        <span class="dv-phone-tab">
                            <svg class="dv-ico-tab" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M5 20a7 7 0 0 1 14 0"/></svg>
                            <span>Profil</span>
                        </span>
                    </div>
                </div>
            </div>
        </div>
    </header>

    <!-- Identity & Document Verification Strip (DOKTER-V Canonical Meaning) -->
    <section class="dv-identity-strip" aria-label="Identitas dan pilar verifikasi Dokter V">
        <div class="dv-container">
            <div class="dv-acronym-breakdown" data-reveal="up" aria-label="Kepanjangan DOKTER-V">
                <div class="dv-acr-cell"><span class="dv-acr-letter">D</span><span class="dv-acr-word">Digitalisasi</span></div>
                <div class="dv-acr-cell"><span class="dv-acr-letter">O</span><span class="dv-acr-word">Otomatisasi</span></div>
                <div class="dv-acr-cell"><span class="dv-acr-letter">K</span><span class="dv-acr-word">Kelola</span></div>
                <div class="dv-acr-cell"><span class="dv-acr-letter">T</span><span class="dv-acr-word">Transaksi Keuangan</span></div>
                <div class="dv-acr-cell"><span class="dv-acr-letter">E</span><span class="dv-acr-word">Elektronik</span></div>
                <div class="dv-acr-cell"><span class="dv-acr-letter">R</span><span class="dv-acr-word">Real-time</span></div>
                <div class="dv-acr-cell is-accent"><span class="dv-acr-letter">V</span><span class="dv-acr-word">Verifikasi</span></div>
            </div>

            <div class="dv-identity-inner">
            <div class="dv-identity-main" data-reveal="left">
                <span class="dv-identity-kicker dv-mono">PEMERIKSAAN &amp; VERIFIKASI · HURUF V</span>
                <p class="dv-identity-origin" style="color: var(--dv-text); font-size: 0.92rem; line-height: 1.55;">
                    Inisiatif Subbagian Umum &amp; Pranata Komputer <strong>{{ $satkerNama }}</strong> agar setiap dokumen dinas dan pengajuan pembayaran siap diperiksa kelengkapannya secara real-time sebelum pencairan.
                </p>
            </div>

            <div class="dv-identity-pillars">
                <div class="dv-identity-pillar" data-reveal="up" style="--rv-delay:40ms">
                    <div class="dv-pillar-head">
                        <svg class="dv-ico dv-ico-sm dv-c-blue" viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="3" width="16" height="18" rx="2" fill="currentColor" fill-opacity="0.12" stroke="none"/><path d="M9 3h6v3H9z"/><path d="M9 4H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2h-3"/><path d="m9 14 2 2 4-4"/></svg>
                        <span class="dv-identity-pillar-idx dv-mono">V·01</span>
                    </div>
                    <strong>Kelengkapan Berkas</strong>
                    <span>Pantau dokumen Transport Lokal, Perjadin, Honor, hingga Lembur secara real-time.</span>
                </div>
                <div class="dv-identity-pillar" data-reveal="up" style="--rv-delay:90ms">
                    <div class="dv-pillar-head">
                        <svg class="dv-ico dv-ico-sm dv-c-green" viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" fill-opacity="0.13" stroke="none" d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/></svg>
                        <span class="dv-identity-pillar-idx dv-mono">V·02</span>
                    </div>
                    <strong>Validasi Otomatis</strong>
                    <span>Cek bentrok tanggal, batas honor SBM, serta konsistensi nomor &amp; nominal antar berkas.</span>
                </div>
                <div class="dv-identity-pillar" data-reveal="up" style="--rv-delay:140ms">
                    <div class="dv-pillar-head">
                        <svg class="dv-ico dv-ico-sm dv-c-amber" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9" fill="currentColor" fill-opacity="0.12" stroke="none"/><path d="M3 7h4m4 0h10M3 12h10m4 0h4M3 17h7m4 0h7"/><circle cx="9" cy="7" r="2"/><circle cx="15" cy="12" r="2"/><circle cx="12" cy="17" r="2"/></svg>
                        <span class="dv-identity-pillar-idx dv-mono">V·03</span>
                    </div>
                    <strong>Verifikasi Berjenjang</strong>
                    <span>Jejak pemeriksaan Bendahara → PPSPM → PPK lengkap dengan catatan revisi terpusat.</span>
                </div>
            </div>
        </div>
    </section>

    <!-- Flagship Feature: Single Source of Truth -> 21 Generated Documents -->
    <section class="dv-section" id="dokumen">
        <div class="dv-container">
            <div class="dv-section-head" data-reveal>
                <div class="dv-section-kicker">01 · FITUR UNGGULAN · HEMAT WAKTU INPUT</div>
                <h2 class="dv-section-title">Input sekali di sumber data, cetak otomatis ke PDF &amp; Excel resmi.</h2>
                <p class="dv-section-desc">Seluruh nomor surat, identitas pejabat, akun POK, daftar peserta, nominal, terbilang, dan tanggal Indonesia terisi otomatis—tanpa mengetik ulang di setiap dokumen pencairan.</p>
            </div>

            <div class="dv-ssot-grid">
                <!-- Kolom 1: 4 Sumber Sekali Input -->
                <div class="dv-ssot-col">
                    <div class="dv-ssot-col-head" data-reveal="left">Sumber Sekali Input</div>
                    <div class="dv-ssot-item" data-reveal="left" style="--rv-delay:0ms">
                        <svg class="dv-ico dv-c-blue" viewBox="0 0 24 24" aria-hidden="true"><ellipse cx="12" cy="5" rx="8" ry="3" fill="currentColor" fill-opacity="0.16"/><path d="M4 5v14c0 1.66 3.58 3 8 3s8-1.34 8-3V5"/><path d="M4 12c0 1.66 3.58 3 8 3s8-1.34 8-3"/></svg>
                        <div>
                            <strong>POK &amp; Manmit Backoffice</strong>
                            <span>Tarik data otomatis, tampilkan perubahan Semula–Menjadi &amp; tandai selisih SAKTI.</span>
                        </div>
                    </div>
                    <div class="dv-ssot-item" data-reveal="left" style="--rv-delay:45ms">
                        <svg class="dv-ico dv-c-green" viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" fill-opacity="0.14" stroke="none" d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M12 18v-6m-3 3 3-3 3 3"/></svg>
                        <div>
                            <strong>Unggah PDF FP BOS</strong>
                            <span>Isi otomatis dari 1 file PDF pengajuan tanpa mengetik tabel POK manual.</span>
                        </div>
                    </div>
                    <div class="dv-ssot-item" data-reveal="left" style="--rv-delay:90ms">
                        <svg class="dv-ico dv-c-amber" viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" fill-opacity="0.13" stroke="none" d="M4 4h6a2 2 0 0 1 2 2v14H6a2 2 0 0 1-2-2z"/><path d="M2 5a2 2 0 0 1 2-2h6a2 2 0 0 1 2 2v15H4a2 2 0 0 1-2-2z"/><path d="M22 5a2 2 0 0 0-2-2h-6a2 2 0 0 0-2 2v15h8a2 2 0 0 0 2-2z"/><path d="M12 7h0"/></svg>
                        <div>
                            <strong>Agenda Surat Terpusat</strong>
                            <span>Nomor SK KPA &amp; Surat Tugas otomatis terhubung ke Kuitansi &amp; Nominatif.</span>
                        </div>
                    </div>
                    <div class="dv-ssot-item" data-reveal="left" style="--rv-delay:135ms">
                        <svg class="dv-ico dv-c-teal" viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" fill-opacity="0.14" stroke="none" d="M20 10c0 5-8 11-8 11S4 15 4 10a8 8 0 1 1 16 0z"/><path d="M20 10c0 5-8 11-8 11S4 15 4 10a8 8 0 1 1 16 0z"/><circle cx="12" cy="10" r="3"/></svg>
                        <div>
                            <strong>Foto GPS &amp; Catatan HP</strong>
                            <span>Cap peta lokasi &amp; jam WIB di foto, ST Bersama otomatis masuk jadwal tanpa ganda.</span>
                        </div>
                    </div>
                </div>

                <!-- Kolom 2: Hub SSOT -->
                <div class="dv-ssot-hub" aria-hidden="false" data-reveal="scale" style="--rv-delay:80ms">
                    <div class="dv-ssot-connector"></div>
                    <div class="dv-ssot-core">
                        <img src="/logo.svg?v=2" alt="Heritage Knot V">
                        <div class="dv-ssot-core-count dv-mono" data-count-to="21">21</div>
                        <div class="dv-ssot-core-label">Jenis Dokumen<br>PDF &amp; Excel</div>
                        <div class="dv-ssot-core-meta">Terbilang · Kop BPS Resmi<br>Siap Periksa · Riwayat Tercatat</div>
                    </div>
                    <div class="dv-ssot-connector"></div>
                </div>

                <!-- Kolom 3: Output Dokumen + Filter Segmented -->
                <div class="dv-ssot-col" data-reveal="right" style="--rv-delay:100ms">
                    <div class="dv-ssot-out-head">
                        <span class="dv-ssot-col-head" style="margin:0;">Dokumen Siap Cetak</span>
                        <div class="dv-seg" role="tablist" aria-label="Filter kategori dokumen">
                            <button type="button" class="dv-seg-btn is-active" data-doc-filter="all" role="tab" aria-selected="true">Semua</button>
                            <button type="button" class="dv-seg-btn" data-doc-filter="surat" role="tab" aria-selected="false">Surat</button>
                            <button type="button" class="dv-seg-btn" data-doc-filter="perjadin" role="tab" aria-selected="false">Perjadin</button>
                            <button type="button" class="dv-seg-btn" data-doc-filter="keuangan" role="tab" aria-selected="false">Keuangan</button>
                        </div>
                    </div>

                    <div class="dv-doc-list" id="dv-doc-list">
                        <div class="dv-doc-row" data-doc-cat="surat">
                            <span class="dv-doc-name"><svg class="dv-ico-row" viewBox="0 0 24 24" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M8 13h8M8 17h5"/></svg>Surat Tugas Individu &amp; ST Bersama</span>
                            <span class="dv-doc-fmt dv-mono">PDF</span>
                        </div>
                        <div class="dv-doc-row" data-doc-cat="surat">
                            <span class="dv-doc-name"><svg class="dv-ico-row" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg>Undangan Pelatihan (Daring / Tatap Muka) + Daftar Hadir</span>
                            <span class="dv-doc-fmt dv-mono">PDF</span>
                        </div>
                        <div class="dv-doc-row" data-doc-cat="surat">
                            <span class="dv-doc-name"><svg class="dv-ico-row" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/></svg>SK KPA Honor (termasuk perubahan &amp; revisi)</span>
                            <span class="dv-doc-fmt dv-mono">PDF</span>
                        </div>
                        <div class="dv-doc-row" data-doc-cat="perjadin">
                            <span class="dv-doc-name"><svg class="dv-ico-row" viewBox="0 0 24 24" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/><circle cx="10" cy="14" r="1.5"/><path d="m8 19 2.5-2.5L13 19l2-2 1 1"/></svg>Laporan Perjadin F4 (foto ikut di halaman tanda tangan)</span>
                            <span class="dv-doc-fmt dv-mono">PDF · AI</span>
                        </div>
                        <div class="dv-doc-row" data-doc-cat="perjadin">
                            <span class="dv-doc-name"><svg class="dv-ico-row" viewBox="0 0 24 24" aria-hidden="true"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg>SPTJM Keterlambatan, Non-Randis &amp; DPR</span>
                            <span class="dv-doc-fmt dv-mono">PDF</span>
                        </div>
                        <div class="dv-doc-row" data-doc-cat="perjadin">
                            <span class="dv-doc-name"><svg class="dv-ico-row" viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="2" width="16" height="20" rx="2"/><path d="M8 6h8M8 10h8M8 14h2M14 14h2M8 18h2M14 18h2"/></svg>Perincian Biaya Perjalanan Dinas</span>
                            <span class="dv-doc-fmt dv-mono">PDF</span>
                        </div>
                        <div class="dv-doc-row" data-doc-cat="keuangan">
                            <span class="dv-doc-name"><svg class="dv-ico-row" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>KAK Induk Rangkaian (otomatis turun &amp; arsip revisi)</span>
                            <span class="dv-doc-fmt dv-mono">PDF</span>
                        </div>
                        <div class="dv-doc-row" data-doc-cat="keuangan">
                            <span class="dv-doc-name"><svg class="dv-ico-row" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 3v18h18"/><path d="m7 14 4-4 3 3 5-6"/></svg>Analisis Kebutuhan (per Kegiatan &amp; per FP)</span>
                            <span class="dv-doc-fmt dv-mono">PDF</span>
                        </div>
                        <div class="dv-doc-row" data-doc-cat="keuangan">
                            <span class="dv-doc-name"><svg class="dv-ico-row" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18M3 15h18M9 3v18"/></svg>Nominatif Honor, Kegiatan &amp; per FP</span>
                            <span class="dv-doc-fmt dv-mono">PDF / Excel</span>
                        </div>
                        <div class="dv-doc-row" data-doc-cat="keuangan">
                            <span class="dv-doc-name"><svg class="dv-ico-row" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 2v20l2-1 2 1 2-1 2 1 2-1 2 1 2-1 2 1V2l-2 1-2-1-2 1-2-1-2 1-2-1-2 1z"/><path d="M8 8h8M8 12h8M8 16h5"/></svg>Kuitansi (Kegiatan, FP &amp; Penugasan) + SPK &amp; BAST</span>
                            <span class="dv-doc-fmt dv-mono">PDF</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Section 2: End-to-End 4-Step Pipeline -->
    <section class="dv-section" id="alur">
        <div class="dv-container">
            <div class="dv-section-head" data-reveal>
                <div class="dv-section-kicker">02 · ALUR KERJA LENGKAP</div>
                <h2 class="dv-section-title">Satu alur kerja dari penugasan sampai pencairan.</h2>
                <p class="dv-section-desc">Setiap tahapan saling terhubung otomatis agar pegawai lapangan, penanggung jawab kegiatan, dan tim keuangan bekerja dengan dokumen yang seragam.</p>
            </div>

            <div class="dv-pipeline">
                <article class="dv-step" data-reveal="up" style="--rv-delay:0ms">
                    <div class="dv-step-head">
                        <div class="dv-step-num">01 / PENUGASAN</div>
                        <svg class="dv-ico dv-c-blue" viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" fill-opacity="0.12" stroke="none" d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M12 20h9M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/></svg>
                    </div>
                    <h3>Surat Tugas &amp; Penomoran</h3>
                    <p>Terbitkan ST individu maupun ST Bersama mitra per lokasi dengan nomor otomatis, delegasi PLH, dan persetujuan cepat satu klik.</p>
                </article>
                <article class="dv-step" data-reveal="up" style="--rv-delay:50ms">
                    <div class="dv-step-head">
                        <div class="dv-step-num">02 / PENJADWALAN</div>
                        <svg class="dv-ico dv-c-green" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="4" width="18" height="17" rx="2" fill="currentColor" fill-opacity="0.12" stroke="none"/><rect x="3" y="4" width="18" height="17" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/><path d="m9 15 2 2 4-4"/></svg>
                    </div>
                    <h3>Jadwal &amp; Kuota Translok</h3>
                    <p>Atur kuota translok dengan pencegahan tanggal ganda per pegawai, kalender perjadin lintas kegiatan, dan pengingat WhatsApp terjadwal.</p>
                </article>
                <article class="dv-step" data-reveal="up" style="--rv-delay:100ms">
                    <div class="dv-step-head">
                        <div class="dv-step-num">03 / LAPANGAN &amp; AI</div>
                        <svg class="dv-ico dv-c-teal" viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" fill-opacity="0.13" stroke="none" d="M3 8a2 2 0 0 1 2-2h2l2-2h6l2 2h2a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><path d="M3 8a2 2 0 0 1 2-2h2l2-2h6l2 2h2a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><circle cx="12" cy="13" r="3.5"/></svg>
                    </div>
                    <h3>Foto GPS &amp; Draf Laporan</h3>
                    <p>Ambil foto bercap lokasi peta satelit lewat HP, tautkan ke ST, lalu rapikan catatan kegiatan menjadi draf laporan dengan konfirmasi singkat.</p>
                </article>
                <article class="dv-step" data-reveal="up" style="--rv-delay:150ms">
                    <div class="dv-step-head">
                        <div class="dv-step-num">04 / KEUANGAN</div>
                        <svg class="dv-ico dv-c-amber" viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" fill-opacity="0.14" stroke="none" d="M4 2v20l2-1 2 1 2-1 2 1 2-1 2 1 2-1 2 1V2l-2 1-2-1-2 1-2-1-2 1-2-1-2 1z"/><path d="M4 2v20l2-1 2 1 2-1 2 1 2-1 2 1 2-1 2 1V2l-2 1-2-1-2 1-2-1-2 1-2-1-2 1z"/><path d="m9 11 2 2 4-4M8 16h8"/></svg>
                    </div>
                    <h3>Verifikasi &amp; Cetak Dokumen</h3>
                    <p>Alur pemeriksaan Bendahara → PPSPM → PPK lengkap dengan cetak Kuitansi, Nominatif, DPR, Non-Randis, SPK, BAST, dan SPTJM siap tanda tangan.</p>
                </article>
            </div>
        </div>
    </section>

    <!-- Section 3: PWA Companion Spotlight -->
    <section class="dv-section" id="pwa" style="background: var(--dv-surface-muted);">
        <div class="dv-container dv-pwa-split">
            <div data-reveal="left">
                <div class="dv-section-kicker">03 · APLIKASI PENDAMPING DI HP</div>
                <h2 class="dv-section-title">Dokter V Mobile untuk kerja cepat di luar kantor.</h2>
                <p class="dv-section-desc">Pasang langsung ke layar utama Android atau iPhone tanpa toko aplikasi. Terhubung otomatis ke akun dan data tahun anggaran aktif Anda.</p>

                <div class="dv-feature-list">
                    <div class="dv-feature-row" data-reveal="up" style="--rv-delay:40ms">
                        <svg class="dv-ico dv-c-blue" viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" fill-opacity="0.14" stroke="none" d="M20 10c0 5-8 11-8 11S4 15 4 10a8 8 0 1 1 16 0z"/><path d="M20 10c0 5-8 11-8 11S4 15 4 10a8 8 0 1 1 16 0z"/><circle cx="12" cy="10" r="3"/></svg>
                        <div>
                            <h4>Kamera GPS Peta Satelit &amp; Simpan Tanpa Sinyal</h4>
                            <p>Ambil 2–3 foto beruntun tanpa menunggu unggah selesai. Koordinat, alamat, dan jam WIB tersimpan aman di HP saat sinyal lemah.</p>
                        </div>
                    </div>
                    <div class="dv-feature-row" data-reveal="up" style="--rv-delay:85ms">
                        <svg class="dv-ico dv-c-green" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="15" height="14" rx="2" fill="currentColor" fill-opacity="0.14" stroke="none"/><rect x="3" y="5" width="15" height="14" rx="2"/><circle cx="8" cy="10" r="1.4"/><path d="m3 16 4-4 3 3 3-3 5 5"/><path d="M21 9v10a2 2 0 0 1-2 2H8"/></svg>
                        <div>
                            <h4>Galeri Foto Layar Penuh &amp; Pilih Banyak</h4>
                            <p>Geser kiri/kanan mulus, bagikan foto langsung, hapus sekaligus, atau hubungkan banyak foto ke Surat Tugas dalam satu langkah.</p>
                        </div>
                    </div>
                    <div class="dv-feature-row" data-reveal="up" style="--rv-delay:130ms">
                        <svg class="dv-ico dv-c-amber" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9" fill="currentColor" fill-opacity="0.12" stroke="none"/><circle cx="12" cy="12" r="9"/><path d="M12 3a9 9 0 0 1 0 18z" fill="currentColor" fill-opacity="0.18" stroke="none"/><path d="M12 3v18"/></svg>
                        <div>
                            <h4>Arsip Tahun Sebelumnya &amp; Tampilan Nyaman</h4>
                            <p>Pemisahan tahun aktif dan arsip lama (hanya lihat), mode terang / gelap pekat, pilihan warna aksen, serta 12 pilihan huruf yang mudah dibaca.</p>
                        </div>
                    </div>
                </div>

                <a href="{{ $pwaUrl }}" target="_blank" rel="noopener" class="dv-btn dv-btn-primary">
                    Buka {{ parse_url($pwaUrl, PHP_URL_HOST) ?: 'dokterv.dvlpid.my.id' }}
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M7 17L17 7M7 7h10v10"/></svg>
                </a>
            </div>

            <aside class="dv-install-box" data-reveal="right" style="--rv-delay:90ms">
                <h3>Pasang ke Layar Utama</h3>
                <p>Nyaman dipakai seperti aplikasi biasa di HP, selalu terbaru tanpa perlu unduh ulang manual.</p>
                <ol class="dv-install-steps">
                    <li>
                        <span class="dv-install-idx">1</span>
                        <span>Buka <strong>{{ parse_url($pwaUrl, PHP_URL_HOST) ?: 'dokterv.dvlpid.my.id' }}</strong> di Chrome (Android) atau Safari (iPhone).</span>
                    </li>
                    <li>
                        <span class="dv-install-idx">2</span>
                        <span>Masuk menggunakan <strong>akun BPS (SSO)</strong> yang sama dengan versi web.</span>
                    </li>
                    <li>
                        <span class="dv-install-idx">3</span>
                        <span>Ketuk menu <strong>Pasang Aplikasi</strong> (Android) atau <strong>Bagikan → Tambahkan ke Layar Utama</strong> (iPhone).</span>
                    </li>
                </ol>
                <a href="{{ $pwaUrl }}" target="_blank" rel="noopener" class="dv-btn dv-btn-outline" style="width:100%;">
                    Luncurkan Dokter V Mobile
                </a>
            </aside>
        </div>
    </section>

    <!-- Section 4: AI-Assisted Transparency (Human-in-the-Loop) -->
    <section class="dv-section" id="bantuan-ai">
        <div class="dv-container">
            <div class="dv-ai-panel" data-reveal>
                <div>
                    <span class="dv-ai-tag"><svg class="dv-ico-tag" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 21v-7M4 10V3M12 21v-9M12 8V3M20 21v-5M20 12V3M1 14h6M9 8h6M17 16h6"/></svg>Opsional · Tetap Anda yang Memutuskan</span>
                    <h2 class="dv-section-title" style="margin-bottom:12px;">Bantuan AI yang rapi dan mudah diperiksa.</h2>
                    <p class="dv-section-desc">Alih-alih menggantikan keputusan pegawai, AI di Dokter V hanya bertugas membantu menyusun draf awal laporan perjalanan dinas. Setiap hasil tetap terbuka untuk diperiksa dan diedit sebelum dicetak menjadi dokumen resmi.</p>
                </div>
                <div class="dv-ai-list">
                    <div class="dv-ai-item dv-ai-item-flex" data-reveal="right" style="--rv-delay:50ms">
                        <svg class="dv-ico dv-c-blue" viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" fill-opacity="0.12" stroke="none" d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M8 13h5M8 17h8"/></svg>
                        <div>
                            <strong>Draf jadwal dari cerita singkat</strong>
                            Mengubah catatan lapangan bebas menjadi tabel kegiatan per jam yang rapi di formulir laporan.
                        </div>
                    </div>
                    <div class="dv-ai-item dv-ai-item-flex" data-reveal="right" style="--rv-delay:100ms">
                        <svg class="dv-ico dv-c-teal" viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" fill-opacity="0.13" stroke="none" d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/><path d="M9.5 9a2.5 2.5 0 0 1 4.5 1.5c0 1.5-2 2-2 3"/><path d="M12 16h.01"/></svg>
                        <div>
                            <strong>Tanya balik singkat bila perlu</strong>
                            Jika rincian waktu atau kendaraan belum jelas, sistem menanyakan satu kali saja—tanpa menghalangi penyimpanan draf.
                        </div>
                    </div>
                    <div class="dv-ai-item dv-ai-item-flex" data-reveal="right" style="--rv-delay:150ms">
                        <svg class="dv-ico dv-c-green" viewBox="0 0 24 24" aria-hidden="true"><circle cx="9" cy="8" r="4" fill="currentColor" fill-opacity="0.14" stroke="none"/><circle cx="9" cy="8" r="4"/><path d="M3 20a6 6 0 0 1 12 0"/><path d="m16 11 2 2 4-4"/></svg>
                        <div>
                            <strong>Kendali penuh di pegawai</strong>
                            Fitur boleh dilewati seluruhnya, diedit baris demi baris, dan wajib diperiksa pegawai sebelum cetak PDF atau pengajuan pencairan.
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Section 5: Real Module Index -->
    <section class="dv-section" id="modul">
        <div class="dv-container">
            <div class="dv-section-head" data-reveal>
                <div class="dv-section-kicker">04 · MENU TERINTEGRASI</div>
                <h2 class="dv-section-title">Seluruh kebutuhan operasional satker dalam satu tempat.</h2>
                <p class="dv-section-desc">Daftar menu aktif di Dokter V Web yang menyesuaikan hak akses sesuai jabatan masing-masing.</p>
            </div>

            <div class="dv-module-grid">
                <article class="dv-module-item" data-reveal="left" style="--rv-delay:0ms">
                    <div class="dv-module-top">
                        <span class="dv-module-title-wrap"><svg class="dv-ico dv-ico-sm dv-c-blue" viewBox="0 0 24 24" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M8 14h8M8 18h5"/></svg><h3>Penugasan &amp; Surat Tugas</h3></span>
                        <span class="dv-module-code">ST / PLH</span>
                    </div>
                    <p>Pengajuan ST individu &amp; bersama, penomoran naskah otomatis, delegasi PLH, dan cetak Surat Tugas / SPPD.</p>
                </article>
                <article class="dv-module-item" data-reveal="right" style="--rv-delay:40ms">
                    <div class="dv-module-top">
                        <span class="dv-module-title-wrap"><svg class="dv-ico dv-ico-sm dv-c-green" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="4" width="18" height="17" rx="2"/><path d="M16 2v4M8 2v4M3 10h18M8 14h2M14 14h2"/></svg><h3>Translok &amp; Kalender Bersama</h3></span>
                        <span class="dv-module-code">JADWAL</span>
                    </div>
                    <p>Daftar pembagian translok per kegiatan, deteksi bentrok tanggal pegawai, rekap perjadin, dan pengingat WhatsApp PJ.</p>
                </article>
                <article class="dv-module-item" data-reveal="left" style="--rv-delay:80ms">
                    <div class="dv-module-top">
                        <span class="dv-module-title-wrap"><svg class="dv-ico dv-ico-sm dv-c-teal" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><path d="m3 16 5-4 4 3 3-2 6 5"/></svg><h3>Laporan Perjadin &amp; Foto GPS</h3></span>
                        <span class="dv-module-code">F4 / AI</span>
                    </div>
                    <p>Penyusunan laporan per jam dibantu AI, lampiran foto GPS dari HP, dan cetak PDF F4 beserta SPTJM keterlambatan.</p>
                </article>
                <article class="dv-module-item" data-reveal="right" style="--rv-delay:120ms">
                    <div class="dv-module-top">
                        <span class="dv-module-title-wrap"><svg class="dv-ico dv-ico-sm dv-c-amber" viewBox="0 0 24 24" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6m-11 7 2 2 4-4"/></svg><h3>Honor Mitra &amp; Kontrak</h3></span>
                        <span class="dv-module-code">SBM 2026</span>
                    </div>
                    <p>Pembagian dan pemantauan batas honor mitra statistik, pembuatan dokumen SPK/Kontrak, serta Berita Acara Serah Terima (BAST).</p>
                </article>
                <article class="dv-module-item" data-reveal="left" style="--rv-delay:160ms">
                    <div class="dv-module-top">
                        <span class="dv-module-title-wrap"><svg class="dv-ico dv-ico-sm dv-c-blue" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 2v20l2-1 2 1 2-1 2 1 2-1 2 1 2-1 2 1V2l-2 1-2-1-2 1-2-1-2 1-2-1-2 1z"/><path d="M8 9h8M8 13h8M8 17h4"/></svg><h3>Verifikasi Berkas Pembayaran</h3></span>
                        <span class="dv-module-code">PEMBAYARAN</span>
                    </div>
                    <p>Alur pemeriksaan berjenjang, cetak Nominatif, Kuitansi, Perincian Biaya, DPR, Non-Randis, Analisis Kebutuhan, dan SK KPA.</p>
                </article>
                <article class="dv-module-item" data-reveal="right" style="--rv-delay:200ms">
                    <div class="dv-module-top">
                        <span class="dv-module-title-wrap"><svg class="dv-ico dv-ico-sm dv-c-green" viewBox="0 0 24 24" aria-hidden="true"><path d="M21 12a9 9 0 0 0-9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5M3 12a9 9 0 0 0 9 9 9.75 9.75 0 0 0 6.74-2.74L21 16"/><path d="M16 16h5v5"/></svg><h3>Sinkronisasi, Login BPS &amp; Riwayat</h3></span>
                        <span class="dv-module-code">AKUN BPS</span>
                    </div>
                    <p>Penarikan data kegiatan &amp; mitra BPS, masuk terpusat dengan akun BPS, pengaturan sambungan aplikasi, dan catatan riwayat aktivitas.</p>
                </article>
            </div>
        </div>
    </section>

    <!-- Footer -->
    <footer class="dv-footer">
        <div class="dv-container dv-footer-inner">
            <div>
                <div class="dv-brand">
                    <img src="/logo.svg?v=2" alt="Logo Dokter V">
                    <span class="dv-brand-text">
                        <span class="dv-brand-name">Dokter V</span>
                        <span class="dv-brand-sub">{{ $satkerNama }}</span>
                    </span>
                </div>
                <p class="dv-footer-meta">
                    <strong>DOKTER-V</strong> — Digitalisasi dan Otomatisasi Kelola Transaksi Keuangan Elektronik Real-time - Verifikasi.<br>
                    {{ $satkerAlamat }} · {{ $satkerEmail }}<br>
                    &copy; {{ date('Y') }} {{ $satkerNama }}. Versi Web &amp; Aplikasi HP.
                </p>
            </div>
            <div class="dv-footer-links">
                <a href="/a">Panel Web</a>
                <a href="{{ $pwaUrl }}" target="_blank" rel="noopener">Aplikasi HP</a>
                <a href="{{ route('login') }}">Masuk Akun BPS</a>
                <a href="{{ $satkerWebsite }}" target="_blank" rel="noopener">Website Satker</a>
            </div>
        </div>
    </footer>

    <script>
        (function () {
            var btn = document.getElementById('dv-theme-toggle');
            var sun = document.getElementById('dv-icon-sun');
            var moon = document.getElementById('dv-icon-moon');
            var meta = document.getElementById('dv-theme-meta');
            var amb = document.getElementById('dv-ambient-bg');

            function syncIcons() {
                var dark = document.documentElement.classList.contains('dark');
                if (sun) sun.style.display = dark ? 'block' : 'none';
                if (moon) moon.style.display = dark ? 'none' : 'block';
                if (meta) meta.setAttribute('content', dark ? '#000000' : '#f8fafc');
            }

            if (btn) {
                btn.addEventListener('click', function () {
                    var dark = document.documentElement.classList.toggle('dark');
                    try { localStorage.setItem('dv_landing_theme', dark ? 'dark' : 'light'); } catch (e) {}
                    syncIcons();
                });
            }

            document.addEventListener('visibilitychange', function () {
                if (amb) amb.classList.toggle('is-paused', document.hidden);
            });

            // Filter kategori dokumen pada section SSOT (zero-dependency, staggered glide-in)
            var segBtns = document.querySelectorAll('[data-doc-filter]');
            var docRows = document.querySelectorAll('[data-doc-cat]');
            var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            segBtns.forEach(function (b) {
                b.addEventListener('click', function () {
                    var cat = b.getAttribute('data-doc-filter') || 'all';
                    segBtns.forEach(function (x) {
                        var active = x === b;
                        x.classList.toggle('is-active', active);
                        x.setAttribute('aria-selected', active ? 'true' : 'false');
                    });
                    var visIdx = 0;
                    docRows.forEach(function (r) {
                        var show = cat === 'all' || r.getAttribute('data-doc-cat') === cat;
                        r.classList.toggle('is-hidden', !show);
                        r.classList.remove('is-filter-enter');
                        if (show && !reduceMotion) {
                            r.style.setProperty('--fi-delay', Math.min(visIdx * 32, 220) + 'ms');
                            // Force restart animation cleanly for GPU glide-in
                            void r.offsetWidth;
                            r.classList.add('is-filter-enter');
                            visIdx += 1;
                        }
                    });
                });
            });

            syncIcons();
        })();
    </script>
    <script src="/js/landing-cursors.js?v=6" defer></script>
</body>
</html>
