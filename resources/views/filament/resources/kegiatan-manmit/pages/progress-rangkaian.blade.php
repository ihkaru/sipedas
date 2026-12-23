<x-filament-panels::page>
    @php
        $summary = $progress['summary'] ?? [];
        $phases = $progress['phases'] ?? [];
        $links = $progress['links'] ?? [];
        $honors = $progress['honors'] ?? [];
        $subKegiatans = $progress['sub_kegiatans'] ?? [];
        $cases = $progress['pengajuan_by_case'] ?? [];

        $badgeClass = static fn (string $status): string => match ($status) {
            'done' => 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300',
            'active' => 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300',
            default => 'bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-300',
        };
        $badgeLabel = static fn (string $status): string => match ($status) {
            'done' => 'Selesai',
            'active' => 'Berjalan',
            default => 'Belum Dimulai',
        };
    @endphp

    <div class="space-y-6">
        {{-- Ringkasan Eksekutif (angka jujur & terpisah antara Tahap vs Pencairan) --}}
        <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
            <div class="rounded-lg border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-gray-900">
                <div class="text-xs font-medium text-gray-500">Kesiapan Tahapan</div>
                <div class="mt-1 text-2xl font-bold tabular-nums text-gray-900 dark:text-white">
                    {{ $summary['stages_done'] ?? 0 }} / {{ $summary['stages_total'] ?? 5 }}
                </div>
                <div class="mt-0.5 text-xs text-gray-500">Pra &rarr; Saat &rarr; Pasca</div>
            </div>

            <div class="rounded-lg border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-gray-900">
                <div class="text-xs font-medium text-gray-500">Progres Pencairan</div>
                <div class="mt-1 text-2xl font-bold tabular-nums text-gray-900 dark:text-white">{{ $summary['progress_percent'] ?? 0 }}%</div>
                <div class="mt-0.5 text-xs text-gray-500">{{ $summary['cair_count'] ?? 0 }} / {{ $summary['total_pengajuan'] ?? 0 }} pengajuan cair</div>
            </div>

            <div class="rounded-lg border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-gray-900">
                <div class="text-xs font-medium text-gray-500">Total Nilai Bertaut</div>
                <div class="mt-1 text-xl font-bold tabular-nums text-gray-900 dark:text-white">
                    Rp {{ number_format($summary['total_nominal'] ?? 0, 0, ',', '.') }}
                </div>
                <div class="mt-0.5 text-xs text-gray-500">{{ count($cases) }} jenis kasus belanja</div>
            </div>

            <div class="rounded-lg border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-gray-900">
                <div class="text-xs font-medium text-gray-500">Antrean Verifikasi</div>
                <div class="mt-1 flex items-baseline gap-2">
                    <span class="text-2xl font-bold tabular-nums text-amber-600">{{ $summary['ppspm_count'] ?? 0 }}</span>
                    <span class="text-xs text-gray-500">PPSPM</span>
                    <span class="text-gray-300 dark:text-gray-700">&middot;</span>
                    <span class="text-2xl font-bold tabular-nums text-emerald-600">{{ $summary['bendahara_count'] ?? 0 }}</span>
                    <span class="text-xs text-gray-500">Siap Cair</span>
                </div>
                <div class="mt-0.5 text-xs text-gray-500">ST: {{ $summary['st_dikumpulkan'] ?? 0 }} kumpul, {{ $summary['st_dicairkan'] ?? 0 }} cair dari {{ $summary['st_total'] ?? 0 }}</div>
            </div>
        </div>

        {{-- Panduan Ketua Kegiatan: Pra -> Saat -> Pasca --}}
        <x-filament::section
            heading="Panduan Ketua Kegiatan (Dari Awal sampai Cair)"
            description="Ikuti urutan dari atas ke bawah. Setiap tombol langsung membawa Anda ke formulir yang sudah terhubung ke rangkaian ini."
        >
            <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
                @foreach($phases as $phase)
                    <div class="flex flex-col border-t-2 pt-4 {{ $phase['status'] === 'done' ? 'border-emerald-500' : ($phase['status'] === 'active' ? 'border-amber-500' : 'border-gray-300 dark:border-gray-700') }}">
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <h3 class="text-sm font-bold text-gray-900 dark:text-white">{{ $phase['label'] }}</h3>
                                <p class="mt-0.5 text-xs text-gray-500">{{ $phase['subtitle'] }}</p>
                            </div>
                            <span class="shrink-0 rounded-full px-2.5 py-0.5 text-[11px] font-semibold {{ $badgeClass($phase['status']) }}">
                                {{ $badgeLabel($phase['status']) }}
                            </span>
                        </div>

                        <ul class="mt-4 divide-y divide-gray-100 dark:divide-gray-800">
                            @foreach($phase['steps'] as $step)
                                <li class="py-3 first:pt-0 last:pb-0">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ $step['title'] }}</span>
                                        <span class="h-2.5 w-2.5 shrink-0 rounded-full {{ $step['status'] === 'done' ? 'bg-emerald-500' : ($step['status'] === 'active' ? 'bg-amber-500' : 'bg-gray-300 dark:bg-gray-600') }}" title="{{ $badgeLabel($step['status']) }}"></span>
                                    </div>
                                    <p class="mt-1 text-xs leading-relaxed text-gray-600 dark:text-gray-400">{{ $step['hint'] }}</p>

                                    <div class="mt-2.5 flex flex-wrap items-center gap-2">
                                        @if(($step['action_type'] ?? null) === 'kak_ai')
                                            <x-filament::button
                                                size="sm"
                                                color="primary"
                                                wire:click="generateKakAi"
                                                wire:loading.attr="disabled"
                                                wire:target="generateKakAi"
                                                class="min-h-[36px]"
                                            >
                                                <span wire:loading.remove wire:target="generateKakAi">{{ $step['action_label'] }}</span>
                                                <span wire:loading wire:target="generateKakAi">Menyusun via AI...</span>
                                            </x-filament::button>
                                            @if(! empty($step['secondary_url']))
                                                <x-filament::button
                                                    tag="a"
                                                    size="sm"
                                                    color="gray"
                                                    outlined
                                                    href="{{ $step['secondary_url'] }}"
                                                    target="_blank"
                                                    class="min-h-[36px]"
                                                >
                                                    {{ $step['secondary_label'] }}
                                                </x-filament::button>
                                            @endif
                                        @else
                                            <x-filament::button
                                                tag="a"
                                                size="sm"
                                                :color="$step['status'] === 'done' ? 'gray' : 'primary'"
                                                :outlined="$step['status'] === 'done'"
                                                href="{{ $step['url'] }}"
                                                class="min-h-[36px]"
                                            >
                                                {{ $step['action_label'] }}
                                            </x-filament::button>
                                        @endif
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endforeach
            </div>
        </x-filament::section>

        {{-- Honor & Sub-Kegiatan Turunan --}}
        <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
            <x-filament::section heading="Honor Mitra (SPK, BAST, Nominatif & SK KPA)">
                <x-slot name="afterHeader">
                    <x-filament::button tag="a" size="xs" color="gray" outlined href="{{ $links['create_honor'] ?? '#' }}">
                        + Tambah Honor
                    </x-filament::button>
                </x-slot>

                <div class="divide-y divide-gray-100 dark:divide-gray-800">
                    @forelse($honors as $h)
                        <div class="py-3 first:pt-0 last:pb-0">
                            <div class="flex items-start justify-between gap-2">
                                <div>
                                    <div class="text-sm font-semibold text-gray-900 dark:text-white">{{ $h['jabatan'] }} ({{ $h['jenis_honor'] }})</div>
                                    <div class="text-xs text-gray-500 tabular-nums">{{ $h['alokasi_count'] }} mitra &middot; Rp {{ number_format($h['total_honor'], 0, ',', '.') }}</div>
                                </div>
                                <a href="{{ $h['edit_url'] }}" class="shrink-0 text-xs font-medium text-primary-600 hover:underline">Kelola Alokasi</a>
                            </div>
                            <div class="mt-2 flex flex-wrap gap-3 text-xs">
                                <a href="{{ $h['nominatif_pdf_url'] }}" target="_blank" class="font-medium text-primary-600 hover:underline">Nominatif PDF</a>
                                <a href="{{ $h['nominatif_xlsx_url'] }}" target="_blank" class="font-medium text-emerald-600 hover:underline">Nominatif Excel</a>
                                <a href="{{ $h['sk_kpa_url'] }}" target="_blank" class="font-medium text-amber-600 hover:underline">SK KPA + Lamp. 1</a>
                            </div>
                        </div>
                    @empty
                        <div class="py-4 text-center">
                            <p class="text-xs text-gray-500">Belum ada komponen Honor Mitra di rangkaian ini.</p>
                            <a href="{{ $links['create_honor'] ?? '#' }}" class="mt-2 inline-flex text-xs font-semibold text-primary-600 hover:underline">
                                + Tambah Honor Mitra sekarang &rarr;
                            </a>
                        </div>
                    @endforelse
                </div>
            </x-filament::section>

            <x-filament::section heading="Sub-Kegiatan Turunan (ST, Matriks & Dokumen)">
                <x-slot name="afterHeader">
                    <x-filament::button tag="a" size="xs" color="gray" outlined href="{{ $links['create_translok'] ?? '#' }}">
                        + Buat Sub-Kegiatan
                    </x-filament::button>
                </x-slot>

                <div class="divide-y divide-gray-100 dark:divide-gray-800">
                    @forelse($subKegiatans as $kg)
                        <div class="py-3 first:pt-0 last:pb-0">
                            <div class="text-sm font-semibold text-gray-900 dark:text-white">{{ $kg['nama'] }}</div>
                            <div class="mt-0.5 text-xs text-gray-500 tabular-nums">
                                {{ $kg['jenis_surat_tugas_default'] }} &middot; {{ $kg['st_total'] }} ST ({{ $kg['st_dikumpulkan'] }} kumpul, {{ $kg['st_dicairkan'] }} cair)
                            </div>
                            <div class="mt-2 flex flex-wrap gap-3 text-xs">
                                <a href="{{ $kg['edit_url'] }}" class="font-medium text-primary-600 hover:underline">Buka / Matriks</a>
                                <a href="{{ $kg['ak_url'] }}" target="_blank" class="font-medium text-gray-700 hover:underline dark:text-gray-300">AK 1 Hal.</a>
                                <a href="{{ $kg['nominatif_url'] }}" target="_blank" class="font-medium text-emerald-600 hover:underline">Nominatif</a>
                                <a href="{{ $kg['kuitansi_url'] }}" target="_blank" class="font-medium text-amber-600 hover:underline">Kuitansi</a>
                                <a href="{{ $kg['ajukan_fp_url'] }}" class="font-medium text-indigo-600 hover:underline">+ Drop FP BOS</a>
                            </div>
                        </div>
                    @empty
                        <div class="py-4 text-center">
                            <p class="text-xs text-gray-500">Belum ada sub-kegiatan tertaut ke rangkaian ini.</p>
                            <a href="{{ $links['create_translok'] ?? '#' }}" class="mt-2 inline-flex text-xs font-semibold text-primary-600 hover:underline">
                                + Buat Sub-Kegiatan / ST sekarang &rarr;
                            </a>
                        </div>
                    @endforelse
                </div>
            </x-filament::section>
        </div>

        {{-- Matriks Pengajuan Sipancong per Jenis Belanja --}}
        <x-filament::section heading="Pengajuan Sipancong per Jenis Belanja">
            <x-slot name="afterHeader">
                <x-filament::button tag="a" size="xs" color="success" href="{{ $links['ajukan_fp'] ?? '#' }}">
                    + Ajukan via Drop PDF FP BOS
                </x-filament::button>
            </x-slot>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-gray-200 text-xs uppercase tracking-wide text-gray-500 dark:border-gray-800">
                        <tr>
                            <th class="py-2 pr-3">Jenis Belanja</th>
                            <th class="px-2 py-2 text-right">Total</th>
                            <th class="px-2 py-2 text-right">Nilai (Rp)</th>
                            <th class="px-2 py-2 text-center">Perbaikan</th>
                            <th class="px-2 py-2 text-center">PPSPM</th>
                            <th class="px-2 py-2 text-center">Siap Cair</th>
                            <th class="px-2 py-2 text-center">Cair</th>
                            <th class="py-2 pl-2 text-right">Aksi Cepat</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @forelse($cases as $case)
                            <tr>
                                <td class="py-2.5 pr-3 font-medium text-gray-900 dark:text-white">{{ $case['nama'] }}</td>
                                <td class="px-2 py-2.5 text-right tabular-nums">{{ $case['total'] }}</td>
                                <td class="px-2 py-2.5 text-right tabular-nums">{{ number_format($case['nominal'], 0, ',', '.') }}</td>
                                <td class="px-2 py-2.5 text-center tabular-nums">{{ $case['pengaju'] }}</td>
                                <td class="px-2 py-2.5 text-center font-semibold tabular-nums text-amber-600">{{ $case['ppspm'] }}</td>
                                <td class="px-2 py-2.5 text-center font-semibold tabular-nums text-blue-600">{{ $case['bendahara'] }}</td>
                                <td class="px-2 py-2.5 text-center font-semibold tabular-nums text-emerald-600">{{ $case['cair'] }}</td>
                                <td class="py-2.5 pl-2 text-right">
                                    <a href="{{ $case['ajukan_url'] }}" class="text-xs font-medium text-primary-600 hover:underline">+ Ajukan FP</a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="py-6 text-center text-xs text-gray-500">
                                    Belum ada pengajuan Sipancong tertaut. Setelah FP BOS terbit dari BOS, klik <strong>+ Ajukan via Drop PDF FP BOS</strong> untuk mengisi No. FP, Detail FA, Uraian &amp; Nominal secara otomatis.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-filament::section>
    </div>
</x-filament-panels::page>
