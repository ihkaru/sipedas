@php
    $penugasanActive = $this->getPenugasan();
    $pwaDeepUrl = $this->getPwaLaporanUrl();
    $pwaPhotoCount = count($pwaPhotos ?? []);
@endphp

{{-- Conflict Banner (Optimistic Concurrency Guard — prevents silent overwrite of newer Mobile PWA edits) --}}
@if ($hasVersionConflict)
    <div
        role="alert"
        class="no-print rounded-xl border border-amber-300 bg-amber-50 p-4 text-amber-950 shadow-sm dark:border-amber-500/40 dark:bg-amber-950/35 dark:text-amber-100"
    >
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex items-start gap-3">
                <svg class="mt-0.5 h-5 w-5 shrink-0 text-amber-600 dark:text-amber-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/>
                    <path d="M12 9v4M12 17h.01"/>
                </svg>
                <div>
                    <h3 class="text-sm font-bold">Ada perubahan lebih baru dari perangkat lain</h3>
                    <p class="mt-0.5 text-xs leading-relaxed text-amber-900/90 dark:text-amber-200/90">
                        Laporan ini baru diperbarui @if($conflictUpdatedAt) pada <strong>{{ $conflictUpdatedAt }}</strong> @endif (misalnya dari Dokter V Mobile). Penyimpanan ditahan sementara agar perubahan terbaru tidak tertimpa.
                    </p>
                </div>
            </div>
            <div class="flex shrink-0 flex-wrap items-center gap-2 pl-8 sm:pl-0">
                <button
                    type="button"
                    wire:click="reloadLatestFromDb"
                    class="inline-flex min-h-[36px] items-center gap-1.5 rounded-lg bg-amber-600 px-3.5 py-1.5 text-xs font-semibold text-white transition hover:bg-amber-700"
                >
                    Muat Ulang Versi Terbaru
                </button>
                <button
                    type="button"
                    wire:click="{{ $isGenerated ? 'forceSaveReport' : 'forceSaveDraft' }}"
                    class="inline-flex min-h-[36px] items-center rounded-lg border border-amber-400 bg-white px-3 py-1.5 text-xs font-semibold text-amber-900 transition hover:bg-amber-100 dark:border-amber-500/40 dark:bg-transparent dark:text-amber-100 dark:hover:bg-amber-900/40"
                >
                    Timpa dengan Halaman Ini
                </button>
            </div>
        </div>
    </div>
@endif

{{-- Value-Led Transition Bridge Banner (Option C — Jan 2027 Progressive Transition UX) --}}
<div
    x-data="{
        dismissed: false,
        storageKey: 'dv_laporan_pwa_bridge_dismissed_at',
        init() {
            try {
                const raw = localStorage.getItem(this.storageKey);
                if (raw) {
                    const ageDays = (Date.now() - Number(raw)) / (1000 * 60 * 60 * 24);
                    if (ageDays < 14) this.dismissed = true;
                }
            } catch (e) {}
        },
        dismiss() {
            this.dismissed = true;
            try { localStorage.setItem(this.storageKey, String(Date.now())); } catch (e) {}
        }
    }"
    x-show="!dismissed"
    x-transition
    class="no-print rounded-xl border border-primary-200 bg-primary-50/70 p-4 dark:border-primary-500/25 dark:bg-primary-950/25"
>
    <div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
        <div class="flex items-start gap-3">
            <svg class="mt-0.5 h-5 w-5 shrink-0 text-primary-600 dark:text-primary-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <rect x="7" y="2" width="10" height="20" rx="2"/>
                <path d="M11 18h2"/>
            </svg>
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="text-sm font-bold text-gray-900 dark:text-white">
                        Isi laporan &amp; foto GPS lebih cepat di Dokter V Mobile
                    </span>
                    <span class="rounded-full border border-primary-300 bg-white px-2 py-0.5 text-[11px] font-semibold text-primary-700 dark:border-primary-500/30 dark:bg-primary-900/40 dark:text-primary-300">
                        Masa Transisi
                    </span>
                </div>
                <p class="mt-0.5 text-xs leading-relaxed text-gray-700 dark:text-gray-300">
                    Versi baru mendukung kamera peta satelit, simpan tanpa sinyal, dan pengamanan bentrok edit otomatis. Halaman ini tetap tersedia untuk tinjauan, cetak F4, SPTJM, dan keputusan dispensasi PPK.
                    @if ($pwaPhotoCount > 0)
                        <strong class="text-primary-700 dark:text-primary-300">{{ $pwaPhotoCount }} foto dari Dokter V Mobile sudah tersambung.</strong>
                    @else
                        Seluruh draf &amp; foto lama tetap aman.
                    @endif
                </p>
            </div>
        </div>

        <div class="flex shrink-0 flex-wrap items-center gap-2 pl-8 md:pl-0">
            <a
                href="{{ $pwaDeepUrl }}"
                target="_blank"
                rel="noopener"
                class="inline-flex min-h-[36px] items-center gap-1.5 rounded-lg bg-primary-600 px-3.5 py-1.5 text-xs font-semibold text-white shadow-sm transition hover:bg-primary-500"
            >
                {{ $penugasanActive ? 'Buka Surat Tugas Ini di Mobile' : 'Buka Dokter V Mobile' }}
                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 17 17 7M7 7h10v10"/></svg>
            </a>
            <button
                type="button"
                @click="dismiss()"
                class="inline-flex min-h-[36px] items-center rounded-lg px-2.5 py-1.5 text-xs font-medium text-gray-600 transition hover:bg-white/70 hover:text-gray-900 dark:text-gray-400 dark:hover:bg-white/10 dark:hover:text-white"
            >
                Nanti saja
            </button>
        </div>
    </div>
</div>

{{-- Unified Field Photo Strip (Photos synced from Dokter V Mobile / S3 / foto_dokumentasi) --}}
@if ($penugasanActive && $pwaPhotoCount > 0)
    <div class="no-print rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-white/10 dark:bg-gray-900">
        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
            <div class="flex items-center gap-2">
                <svg class="h-4 w-4 text-primary-600 dark:text-primary-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <rect x="3" y="5" width="18" height="14" rx="2"/>
                    <circle cx="8.5" cy="10" r="1.5"/>
                    <path d="m21 15-4.5-4.5L9 18"/>
                </svg>
                <h3 class="text-xs font-bold text-gray-900 dark:text-white">
                    Foto Lapangan Tersinkron ({{ $pwaPhotoCount }})
                </h3>
                <span class="text-[11px] text-gray-500 dark:text-gray-400">Otomatis ikut saat cetak PDF F4</span>
            </div>
            <a
                href="{{ $pwaDeepUrl }}"
                target="_blank"
                rel="noopener"
                class="text-xs font-semibold text-primary-600 hover:underline dark:text-primary-400"
            >
                Kelola foto di Mobile →
            </a>
        </div>

        <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5">
            @foreach ($pwaPhotos as $photo)
                <a
                    href="{{ $photo['url'] }}"
                    target="_blank"
                    rel="noopener"
                    class="group overflow-hidden rounded-lg border border-gray-200 bg-gray-50 transition hover:border-primary-400 dark:border-white/10 dark:bg-gray-800"
                >
                    <div class="aspect-[4/3] w-full overflow-hidden bg-gray-100 dark:bg-gray-800">
                        <img
                            src="{{ $photo['url'] }}"
                            alt="{{ $photo['caption'] ?: 'Foto lapangan' }}"
                            loading="lazy"
                            class="h-full w-full object-cover transition duration-200 group-hover:scale-105"
                        />
                    </div>
                    <div class="space-y-0.5 p-2 text-[11px] leading-tight">
                        <div class="truncate font-semibold text-gray-800 dark:text-gray-100">
                            {{ $photo['time_label'] ?: 'Foto dokumentasi' }}
                        </div>
                        @if (! empty($photo['coords']))
                            <div class="truncate font-mono text-[10px] text-gray-500 dark:text-gray-400">
                                {{ $photo['coords'] }}
                            </div>
                        @endif
                    </div>
                </a>
            @endforeach
        </div>
    </div>
@endif
