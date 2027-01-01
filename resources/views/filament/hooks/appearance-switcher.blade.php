@php
    use App\Support\AppearanceCatalog;

    $presets = AppearanceCatalog::ACCENT_PRESETS;
    $fonts = AppearanceCatalog::FONT_PRESETS;
@endphp

<div
    wire:ignore
    x-data="{
        open: false,
        saving: false,
        savedHint: '',
        saveTimer: null,
        prefs: Object.assign({ mode: 'system', accent_id: 'bps-blue', custom_hex: '#006aa3', font_id: 'google-sans', density: 'normal' }, window.__dvAppearanceConfig?.current || {}),
        primaryHex: window.__dvAppearanceConfig?.primaryHex || '#006aa3',
        presets: window.__dvAppearanceConfig?.presets || {},
        fonts: window.__dvAppearanceConfig?.fonts || {},

        init() {
            document.addEventListener('livewire:navigated', () => {
                if (window.__dvAppearanceConfig?.current) {
                    this.prefs = Object.assign({}, window.__dvAppearanceConfig.current);
                    this.primaryHex = window.__dvAppearanceConfig.primaryHex || this.primaryHex;
                }
            });
        },

        toggle() {
            this.open = !this.open;
            if (this.open) this.preloadFontSpecimens();
        },

        close() {
            this.open = false;
        },

        preloadFontSpecimens() {
            Object.entries(this.fonts).forEach(([id, meta]) => {
                if (!meta.href) return;
                const elId = 'dv-specimen-' + id;
                if (document.getElementById(elId)) return;
                const link = document.createElement('link');
                link.id = elId;
                link.rel = 'stylesheet';
                link.href = meta.href.includes('fonts.googleapis.com') ? meta.href + '&text=Aa' : meta.href;
                document.head.appendChild(link);
            });
        },

        get activeFont() {
            return this.fonts[this.prefs.font_id] || this.fonts['google-sans'];
        },

        get activeAccentLabel() {
            if (this.prefs.accent_id === 'custom') return (this.prefs.custom_hex || '').toUpperCase();
            return this.presets[this.prefs.accent_id]?.label || 'Biru BPS';
        },

        get previewGradient() {
            const p = this.presets[this.prefs.accent_id];
            if (p) return `linear-gradient(135deg, ${p.shade} 0%, ${p.primary} 54%, ${p.tint} 100%)`;
            return `linear-gradient(135deg, ${this.prefs.custom_hex} 0%, ${this.prefs.custom_hex} 100%)`;
        },

        get isDefault() {
            const d = window.__dvAppearanceConfig?.defaults || { mode: 'system', accent_id: 'bps-blue', font_id: 'google-sans', density: 'normal' };
            return this.prefs.mode === d.mode && this.prefs.accent_id === d.accent_id && this.prefs.font_id === d.font_id && this.prefs.density === d.density;
        },

        applyAndSave(patch, debounce = false) {
            this.prefs = Object.assign({}, this.prefs, patch);
            const p = this.presets[this.prefs.accent_id];
            this.primaryHex = p ? p.primary : this.prefs.custom_hex;
            window.dvApplyAppearanceDOM(this.prefs, p ? p.palette : null);

            this.savedHint = '';
            clearTimeout(this.saveTimer);
            const runSave = () => this.persist();
            if (debounce) {
                this.saveTimer = setTimeout(runSave, 220);
            } else {
                runSave();
            }
        },

        async persist() {
            const cfg = window.__dvAppearanceConfig;
            if (!cfg?.saveUrl) return;
            this.saving = true;
            try {
                const res = await fetch(cfg.saveUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': cfg.csrf,
                    },
                    body: JSON.stringify(this.prefs),
                });
                if (!res.ok) throw new Error('save_failed');
                const data = await res.json();
                if (data.appearance) {
                    this.prefs = data.appearance;
                    cfg.current = data.appearance;
                    cfg.primaryHex = data.primary_hex;
                    this.primaryHex = data.primary_hex;
                    window.dvApplyAppearanceDOM(data.appearance, data.palette);
                }
                this.savedHint = 'Tersimpan';
                setTimeout(() => { if (this.savedHint === 'Tersimpan') this.savedHint = ''; }, 1800);
            } catch (e) {
                this.savedHint = 'Gagal menyimpan';
            } finally {
                this.saving = false;
            }
        },

        async resetAll() {
            const cfg = window.__dvAppearanceConfig;
            if (!cfg?.resetUrl) return;
            this.saving = true;
            try {
                const res = await fetch(cfg.resetUrl, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': cfg.csrf,
                    },
                });
                if (!res.ok) throw new Error('reset_failed');
                const data = await res.json();
                this.prefs = data.appearance;
                cfg.current = data.appearance;
                cfg.primaryHex = data.primary_hex;
                this.primaryHex = data.primary_hex;
                window.dvApplyAppearanceDOM(data.appearance, data.palette);
                this.savedHint = 'Kembali bawaan';
                setTimeout(() => { if (this.savedHint === 'Kembali bawaan') this.savedHint = ''; }, 1800);
            } catch (e) {
                this.savedHint = 'Gagal mereset';
            } finally {
                this.saving = false;
            }
        }
    }"
    @keydown.escape.window="if (open) close()"
    class="relative flex items-center"
>
    {{-- Topbar trigger button (aligned with Filament icon buttons) --}}
    <button
        type="button"
        @click="toggle()"
        title="Ubah tampilan, warna &amp; font"
        aria-label="Ubah tampilan, warna, dan font"
        class="fi-icon-btn relative flex h-9 w-9 items-center justify-center rounded-lg text-gray-500 transition hover:bg-gray-100 hover:text-gray-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 dark:text-gray-400 dark:hover:bg-white/5 dark:hover:text-gray-200"
    >
        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <circle cx="13.5" cy="6.5" r=".75" fill="currentColor"></circle>
            <circle cx="17.5" cy="10.5" r=".75" fill="currentColor"></circle>
            <circle cx="8.5" cy="7.5" r=".75" fill="currentColor"></circle>
            <circle cx="6.5" cy="12.5" r=".75" fill="currentColor"></circle>
            <path d="M12 2C6.5 2 2 6.5 2 12s4.5 10 10 10c.926 0 1.648-.746 1.648-1.688 0-.437-.18-.835-.437-1.125-.29-.289-.438-.652-.438-1.125a1.64 1.64 0 0 1 1.668-1.668h1.996c3.051 0 5.555-2.503 5.555-5.554C21.965 6.012 17.461 2 12 2z"></path>
        </svg>
        <span
            class="absolute bottom-1 right-1 h-2 w-2 rounded-full ring-2 ring-white dark:ring-gray-900"
            :style="{ backgroundColor: primaryHex }"
            aria-hidden="true"
        ></span>
    </button>

    {{-- Teleported Slide-Over Personalization Drawer --}}
    <template x-teleport="body">
        <div
            x-show="open"
            x-cloak
            class="fixed inset-0 z-50 flex justify-end"
            role="dialog"
            aria-modal="true"
            aria-label="Pengaturan Tampilan Dokter V"
        >
            {{-- Backdrop --}}
            <div
                x-show="open"
                x-transition:enter="transition ease-out duration-200"
                x-transition:enter-start="opacity-0"
                x-transition:enter-end="opacity-100"
                x-transition:leave="transition ease-in duration-150"
                x-transition:leave-start="opacity-100"
                x-transition:leave-end="opacity-0"
                @click="close()"
                class="fixed inset-0 bg-gray-950/45 backdrop-blur-[2px]"
            ></div>

            {{-- Drawer Panel --}}
            <aside
                x-show="open"
                x-transition:enter="transition ease-out duration-220 transform"
                x-transition:enter-start="translate-x-full"
                x-transition:enter-end="translate-x-0"
                x-transition:leave="transition ease-in duration-160 transform"
                x-transition:leave-start="translate-x-0"
                x-transition:leave-end="translate-x-full"
                class="relative z-10 flex h-full w-full max-w-[360px] flex-col border-l border-gray-200 bg-white shadow-2xl dark:border-white/10 dark:bg-gray-900"
            >
                {{-- Header --}}
                <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4 dark:border-white/10">
                    <div>
                        <h2 class="text-sm font-bold text-gray-900 dark:text-white">Tampilan &amp; Personalisasi</h2>
                        <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">Pratinjau langsung, otomatis tersimpan ke akun.</p>
                    </div>
                    <button
                        type="button"
                        @click="close()"
                        aria-label="Tutup panel tampilan"
                        class="flex h-8 w-8 items-center justify-center rounded-lg text-gray-500 transition hover:bg-gray-100 hover:text-gray-900 dark:text-gray-400 dark:hover:bg-white/10 dark:hover:text-white"
                    >
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 6 6 18M6 6l12 12"/></svg>
                    </button>
                </div>

                {{-- Body --}}
                <div class="flex-1 space-y-5 overflow-y-auto px-5 py-4">
                    {{-- Live Mini Preview --}}
                    <div
                        class="flex items-center justify-between gap-3 rounded-xl px-4 py-3.5 text-white shadow-sm"
                        :style="{ background: previewGradient }"
                    >
                        <div class="min-w-0">
                            <div class="text-[11px] font-medium opacity-85">Pratinjau langsung</div>
                            <div
                                class="mt-0.5 truncate text-[15px] font-bold tracking-tight"
                                :style="{ fontFamily: activeFont?.cssFamily }"
                            >
                                Dokter V · Rp 2.450.000
                            </div>
                        </div>
                        <span class="shrink-0 rounded-full bg-white/20 px-2.5 py-0.5 text-[11px] font-semibold" x-text="activeFont?.label"></span>
                    </div>

                    {{-- Mode Tampilan --}}
                    <div>
                        <div class="mb-2 flex items-center justify-between">
                            <span class="text-xs font-semibold text-gray-700 dark:text-gray-300">Mode tampilan</span>
                            <button
                                type="button"
                                x-show="!isDefault"
                                @click="resetAll()"
                                class="text-xs font-semibold text-primary-600 hover:underline dark:text-primary-400"
                            >
                                Reset bawaan
                            </button>
                        </div>
                        <div class="dv-ap-seg" role="tablist" aria-label="Mode tampilan">
                            <button type="button" class="dv-ap-seg-btn" :class="{ 'is-active': prefs.mode === 'system' }" @click="applyAndSave({ mode: 'system' })">Sistem</button>
                            <button type="button" class="dv-ap-seg-btn" :class="{ 'is-active': prefs.mode === 'light' }" @click="applyAndSave({ mode: 'light' })">Terang</button>
                            <button type="button" class="dv-ap-seg-btn" :class="{ 'is-active': prefs.mode === 'dark' }" @click="applyAndSave({ mode: 'dark' })">Gelap</button>
                        </div>
                    </div>

                    {{-- Tema Warna Utama --}}
                    <div class="border-t border-gray-100 pt-4 dark:border-white/10">
                        <div class="mb-2.5 flex items-center justify-between">
                            <span class="text-xs font-semibold text-gray-700 dark:text-gray-300">Warna utama</span>
                            <span class="font-mono text-[11px] text-gray-500 dark:text-gray-400" x-text="activeAccentLabel"></span>
                        </div>
                        <div class="flex flex-wrap items-center gap-2.5">
                            @foreach ($presets as $id => $meta)
                                <button
                                    type="button"
                                    class="dv-ap-swatch"
                                    :class="{ 'is-selected': prefs.accent_id === '{{ $id }}' }"
                                    style="background-color: {{ $meta['primary'] }}; --dv-swatch-ring: {{ $meta['primary'] }};"
                                    aria-label="Tema {{ $meta['label'] }}"
                                    title="{{ $meta['label'] }}"
                                    @click="applyAndSave({ accent_id: '{{ $id }}' })"
                                >
                                    <svg x-show="prefs.accent_id === '{{ $id }}'" class="h-4 w-4 text-white" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12 5 5L20 7"/></svg>
                                </button>
                            @endforeach

                            {{-- Warna Kustom --}}
                            <label
                                class="dv-ap-swatch dv-ap-swatch-custom"
                                :class="{ 'is-selected': prefs.accent_id === 'custom' }"
                                :style="prefs.accent_id === 'custom' ? { background: prefs.custom_hex, '--dv-swatch-ring': prefs.custom_hex } : {}"
                                title="Pilih warna kustom"
                                aria-label="Pilih warna kustom"
                            >
                                <input
                                    type="color"
                                    :value="prefs.custom_hex"
                                    @input="applyAndSave({ accent_id: 'custom', custom_hex: $event.target.value }, true)"
                                    aria-label="Pilih warna kustom"
                                />
                                <svg x-show="prefs.accent_id === 'custom'" class="relative h-4 w-4 text-white drop-shadow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12 5 5L20 7"/></svg>
                            </label>
                        </div>
                        <p class="mt-2 text-[11px] leading-relaxed text-gray-500 dark:text-gray-400">
                            Warna status (merah, kuning, hijau) tetap dijaga agar hasil verifikasi pembayaran selalu jelas.
                        </p>
                    </div>

                    {{-- Kepadatan Tabel & Navigasi --}}
                    <div class="border-t border-gray-100 pt-4 dark:border-white/10">
                        <div class="mb-2 flex items-center justify-between">
                            <span class="text-xs font-semibold text-gray-700 dark:text-gray-300">Kepadatan tampilan</span>
                            <span class="text-[11px] text-gray-500 dark:text-gray-400" x-text="prefs.density === 'compact' ? 'Lebih banyak baris' : (prefs.density === 'spacious' ? 'Ruang lega' : 'Seimbang')"></span>
                        </div>
                        <div class="dv-ap-seg" role="tablist" aria-label="Kepadatan tampilan">
                            <button type="button" class="dv-ap-seg-btn" :class="{ 'is-active': prefs.density === 'compact' }" @click="applyAndSave({ density: 'compact' })">Ringkas</button>
                            <button type="button" class="dv-ap-seg-btn" :class="{ 'is-active': prefs.density === 'normal' }" @click="applyAndSave({ density: 'normal' })">Normal</button>
                            <button type="button" class="dv-ap-seg-btn" :class="{ 'is-active': prefs.density === 'spacious' }" @click="applyAndSave({ density: 'spacious' })">Lega</button>
                        </div>
                    </div>

                    {{-- Pilihan Font (12 font sama dengan Aplikasi HP) --}}
                    <div class="border-t border-gray-100 pt-4 dark:border-white/10">
                        <div class="mb-2.5 flex items-center justify-between">
                            <span class="text-xs font-semibold text-gray-700 dark:text-gray-300">Jenis huruf ({{ count($fonts) }} pilihan)</span>
                            <span class="text-[11px] text-gray-500 dark:text-gray-400" x-text="activeFont?.label + ' · ' + activeFont?.vibe"></span>
                        </div>
                        <div class="dv-ap-font-grid">
                            @foreach ($fonts as $id => $meta)
                                <button
                                    type="button"
                                    class="dv-ap-font-btn"
                                    :class="{ 'is-selected': prefs.font_id === '{{ $id }}' }"
                                    @click="applyAndSave({ font_id: '{{ $id }}' })"
                                >
                                    <span class="dv-ap-font-aa" style='font-family: {!! $meta['cssFamily'] !!};'>Aa</span>
                                    <span class="dv-ap-font-label">{{ $meta['label'] }}</span>
                                    <span class="dv-ap-font-vibe">{{ $meta['vibe'] }}</span>
                                </button>
                            @endforeach
                        </div>
                    </div>
                </div>

                {{-- Footer Status --}}
                <div class="flex items-center justify-between border-t border-gray-200 px-5 py-3 text-xs dark:border-white/10">
                    <span class="text-gray-500 dark:text-gray-400" x-text="saving ? 'Menyimpan...' : (savedHint || 'Berlaku di seluruh panel')"></span>
                    <button
                        type="button"
                        @click="close()"
                        class="rounded-lg bg-primary-600 px-3.5 py-1.5 font-semibold text-white transition hover:bg-primary-500"
                    >
                        Selesai
                    </button>
                </div>
            </aside>
        </div>
    </template>
</div>
