@php
    $items = $this->getTransitionItems();
    $storageKey = 'dokterv_transition_guide_dismissed_v1';
@endphp

<x-filament-widgets::widget>
    <div
        x-data="{
            dismissed: false,
            init() {
                try {
                    this.dismissed = localStorage.getItem('{{ $storageKey }}') === '1';
                } catch (e) {
                    this.dismissed = false;
                }
            },
            dismiss() {
                this.dismissed = true;
                try {
                    localStorage.setItem('{{ $storageKey }}', '1');
                } catch (e) {}
            },
            reopen() {
                this.dismissed = false;
                try {
                    localStorage.removeItem('{{ $storageKey }}');
                } catch (e) {}
            },
        }"
    >
        <div
            x-show="dismissed"
            x-cloak
            class="flex items-center justify-end"
        >
            <button
                type="button"
                @click="reopen()"
                class="text-xs font-medium text-gray-500 hover:text-gray-800 dark:text-gray-400 dark:hover:text-gray-100 underline underline-offset-2 py-1"
            >
                Tampilkan panduan perubahan menu
            </button>
        </div>

        <section
            x-show="!dismissed"
            class="rounded-xl bg-white dark:bg-gray-900 ring-1 ring-gray-950/10 dark:ring-white/10 overflow-hidden"
        >
            <div class="flex flex-wrap items-start justify-between gap-3 px-5 py-4 border-b border-gray-950/10 dark:border-white/10">
                <div class="min-w-0">
                    <h2 class="text-sm font-semibold text-gray-950 dark:text-white leading-6">
                        Yang Baru di Dokter V — Peta Perpindahan Menu
                    </h2>
                    <p class="text-xs text-gray-600 dark:text-gray-400 mt-0.5 leading-5">
                        Seluruh data, nomor surat, dan tautan persetujuan WhatsApp lama tetap berjalan normal.
                    </p>
                </div>
                <button
                    type="button"
                    @click="dismiss()"
                    class="shrink-0 px-3 py-1.5 min-h-[36px] text-xs font-medium text-gray-600 hover:text-gray-950 dark:text-gray-300 dark:hover:text-white rounded-lg hover:bg-gray-100 dark:hover:bg-white/5 transition-colors"
                >
                    Tutup panduan
                </button>
            </div>

            <div class="divide-y divide-gray-950/10 dark:divide-white/10">
                @foreach ($items as $item)
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 px-5 py-3 text-xs">
                        <div class="grid grid-cols-1 sm:grid-cols-12 gap-1 sm:gap-4 min-w-0 flex-1">
                            <span class="sm:col-span-4 text-gray-500 dark:text-gray-400 font-medium">
                                {{ $item['old'] }}
                            </span>
                            <span class="sm:col-span-8 text-gray-900 dark:text-gray-100">
                                {{ $item['next'] }}
                            </span>
                        </div>
                        <a
                            href="{{ $item['href'] }}"
                            @if ($item['external']) target="_blank" rel="noopener noreferrer" @endif
                            class="shrink-0 self-start sm:self-center text-xs font-semibold text-primary-700 hover:text-primary-800 dark:text-primary-400 dark:hover:text-primary-300 underline underline-offset-2"
                        >
                            {{ $item['cta'] }}
                        </a>
                    </div>
                @endforeach
            </div>
        </section>
    </div>
</x-filament-widgets::widget>
