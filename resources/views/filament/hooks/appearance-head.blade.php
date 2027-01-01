@php
    use App\Support\AppearanceCatalog;

    $prefs = $dvAppearance ?? AppearanceCatalog::resolveForRequest(request());
    $font = AppearanceCatalog::fontFor($prefs);
    $palette = AppearanceCatalog::paletteFor($prefs);
    $primaryHex = AppearanceCatalog::primaryHexFor($prefs);
    $presetsWithPalettes = AppearanceCatalog::presetsWithPalettes();
    $fonts = AppearanceCatalog::FONT_PRESETS;
@endphp

@if (! empty($font['href']))
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link id="dv-active-font-link" rel="stylesheet" href="{{ $font['href'] }}">
@endif

<style id="dv-appearance-vars">
    :root {
        --font-family: {!! $font['cssFamily'] !!};
        @foreach ($palette as $shade => $value)
        --primary-{{ $shade }}: {{ $value }};
        @endforeach
    }

    body.fi-body {
        font-family: var(--font-family);
    }

    /* Consistent numeric alignment across financial & dashboard tables */
    .fi-ta-text,
    .fi-wi-stats-overview-stat-value {
        font-variant-numeric: tabular-nums;
    }

    /* Data density scales (power-user toggle for dense tables) */
    html[data-dv-density="compact"] .fi-ta-cell {
        padding-top: 0.375rem !important;
        padding-bottom: 0.375rem !important;
    }
    html[data-dv-density="compact"] .fi-ta-header-cell {
        padding-top: 0.5rem !important;
        padding-bottom: 0.5rem !important;
    }
    html[data-dv-density="compact"] .fi-sidebar-item-button {
        padding-top: 0.35rem !important;
        padding-bottom: 0.35rem !important;
    }

    html[data-dv-density="spacious"] .fi-ta-cell {
        padding-top: 0.95rem !important;
        padding-bottom: 0.95rem !important;
    }
    html[data-dv-density="spacious"] .fi-ta-header-cell {
        padding-top: 0.85rem !important;
        padding-bottom: 0.85rem !important;
    }

    /* Personalization Drawer (single-container segmented controls, zero double borders) */
    .dv-ap-seg {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 2px;
        padding: 3px;
        border-radius: 10px;
        background: rgba(15, 23, 42, 0.06);
    }
    .dark .dv-ap-seg {
        background: rgba(255, 255, 255, 0.08);
    }
    .dv-ap-seg-btn {
        border: 0;
        border-radius: 7px;
        padding: 7px 8px;
        font-size: 0.78rem;
        font-weight: 600;
        line-height: 1.2;
        color: #475569;
        background: transparent;
        cursor: pointer;
        transition: background-color 140ms ease, color 140ms ease, box-shadow 140ms ease;
    }
    .dark .dv-ap-seg-btn {
        color: #a1a1aa;
    }
    .dv-ap-seg-btn.is-active {
        background: #ffffff;
        color: #0f172a;
        box-shadow: 0 1px 2px rgba(15, 23, 42, 0.1);
    }
    .dark .dv-ap-seg-btn.is-active {
        background: #27272a;
        color: #f8fafc;
        box-shadow: none;
    }

    .dv-ap-swatch {
        position: relative;
        width: 36px;
        height: 36px;
        border-radius: 999px;
        border: 2px solid transparent;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        transition: transform 140ms cubic-bezier(0.22, 1, 0.36, 1), box-shadow 140ms ease;
    }
    .dv-ap-swatch:hover {
        transform: scale(1.06);
    }
    .dv-ap-swatch.is-selected {
        box-shadow: 0 0 0 2px #ffffff, 0 0 0 4px var(--dv-swatch-ring, var(--primary-600));
    }
    .dark .dv-ap-swatch.is-selected {
        box-shadow: 0 0 0 2px #18181b, 0 0 0 4px var(--dv-swatch-ring, var(--primary-400));
    }
    .dv-ap-swatch-custom {
        background: conic-gradient(from 0deg, #006aa3, #3d7a16, #b45309, #b91c1c, #0f766e, #006aa3);
        overflow: hidden;
    }
    .dv-ap-swatch-custom input[type="color"] {
        position: absolute;
        inset: -8px;
        width: 54px;
        height: 54px;
        opacity: 0;
        cursor: pointer;
    }

    .dv-ap-font-grid {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 8px;
    }
    .dv-ap-font-btn {
        display: flex;
        flex-direction: column;
        align-items: flex-start;
        gap: 1px;
        padding: 9px 10px;
        border-radius: 10px;
        border: 1px solid rgba(15, 23, 42, 0.12);
        background: transparent;
        text-align: left;
        cursor: pointer;
        transition: border-color 140ms ease, background-color 140ms ease;
    }
    .dark .dv-ap-font-btn {
        border-color: rgba(255, 255, 255, 0.12);
    }
    .dv-ap-font-btn:hover {
        border-color: var(--primary-500);
    }
    .dv-ap-font-btn.is-selected {
        border-color: var(--primary-600);
        background: color-mix(in oklab, var(--primary-500) 11%, transparent);
    }
    .dv-ap-font-aa {
        font-size: 1.2rem;
        font-weight: 600;
        line-height: 1.1;
        color: #0f172a;
    }
    .dark .dv-ap-font-aa {
        color: #f8fafc;
    }
    .dv-ap-font-label {
        font-size: 0.72rem;
        font-weight: 600;
        color: #0f172a;
        line-height: 1.2;
        margin-top: 2px;
    }
    .dark .dv-ap-font-label {
        color: #f1f5f9;
    }
    .dv-ap-font-vibe {
        font-size: 0.64rem;
        color: #64748b;
        line-height: 1.2;
    }
    .dark .dv-ap-font-vibe {
        color: #a1a1aa;
    }

    @media (prefers-reduced-motion: reduce) {
        .dv-ap-swatch,
        .dv-ap-seg-btn,
        .dv-ap-font-btn {
            transition: none !important;
        }
    }
</style>

<script>
    window.__dvAppearanceConfig = {
        current: @json($prefs),
        defaults: @json(AppearanceCatalog::defaults()),
        primaryHex: @json($primaryHex),
        presets: @json($presetsWithPalettes),
        fonts: @json($fonts),
        saveUrl: @json(route('filament.appearance.store')),
        resetUrl: @json(route('filament.appearance.reset')),
        csrf: @json(csrf_token()),
    };

    window.dvApplyAppearanceDOM = function (prefs, explicitPalette) {
        if (!prefs) return;
        const cfg = window.__dvAppearanceConfig;
        const root = document.documentElement;

        // 1. Density
        root.setAttribute('data-dv-density', prefs.density || 'normal');

        // 2. Theme mode synced with Filament's native localStorage.theme
        const mode = prefs.mode || 'system';
        try { localStorage.setItem('theme', mode); } catch (e) {}
        const wantsDark = mode === 'dark' || (mode === 'system' && window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches);
        root.classList.toggle('dark', wantsDark);
        if (window.Alpine && window.Alpine.store && window.Alpine.store('theme') !== undefined) {
            try { window.Alpine.store('theme', mode); } catch (e) {}
        }

        // 3. Font family + stylesheet injection
        const fontMeta = cfg.fonts[prefs.font_id] || cfg.fonts['google-sans'];
        if (fontMeta) {
            if (fontMeta.href) {
                const linkId = 'dv-font-live-' + prefs.font_id;
                if (!document.getElementById(linkId)) {
                    const link = document.createElement('link');
                    link.id = linkId;
                    link.rel = 'stylesheet';
                    link.href = fontMeta.href;
                    document.head.appendChild(link);
                }
            }
            root.style.setProperty('--font-family', fontMeta.cssFamily);
            if (document.body) {
                document.body.style.fontFamily = fontMeta.cssFamily;
            }
        }

        // 4. Primary OKLCH palette (live on every Filament button, tab, badge, ring)
        const palette = explicitPalette || (cfg.presets[prefs.accent_id] && cfg.presets[prefs.accent_id].palette) || null;
        if (palette) {
            Object.entries(palette).forEach(([shade, val]) => {
                root.style.setProperty('--primary-' + shade, val);
            });
        } else if (prefs.custom_hex && /^#[0-9a-fA-F]{6}$/.test(prefs.custom_hex)) {
            // Instant local fallback until server returns exact OKLCH stops
            root.style.setProperty('--primary-500', prefs.custom_hex);
            root.style.setProperty('--primary-600', prefs.custom_hex);
        }

        cfg.current = { ...prefs };
    };

    // Apply immediately on boot and re-apply after every Livewire SPA navigation
    (function () {
        const bootApply = () => {
            if (window.__dvAppearanceConfig && window.__dvAppearanceConfig.current) {
                window.dvApplyAppearanceDOM(window.__dvAppearanceConfig.current);
            }
        };
        bootApply();
        document.addEventListener('livewire:navigated', bootApply);
    })();
</script>
