<x-filament-panels::page>
    @php
        $summary = $progress['summary'] ?? [];
        $steps = $progress['steps'] ?? [];
        $nextActions = $progress['next_actions'] ?? [];
        $honors = $progress['honors'] ?? [];
        $subKegiatans = $progress['sub_kegiatans'] ?? [];
        $cases = $progress['pengajuan_by_case'] ?? [];
    @endphp

    <div class="space-y-6">
        {{-- Ringkasan Eksekutif --}}
        <div class="grid grid-cols-2 gap-4 md:grid-cols-4">
            <x-filament::section compact>
                <div class="text-xs text-gray-500">Progres Pencairan</div>
                <div class="mt-1 text-2xl font-bold">{{ $summary['progress_percent'] ?? 0 }}%</div>
                <div class="text-xs text-gray-500">{{ $summary['cair_count'] ?? 0 }} / {{ $summary['total_pengajuan'] ?? 0 }} pengajuan cair</div>
            </x-filament::section>
            <x-filament::section compact>
                <div class="text-xs text-gray-500">Total Nilai Bertaut</div>
                <div class="mt-1 text-xl font-bold">Rp {{ number_format($summary['total_nominal'] ?? 0, 0, ',', '.') }}</div>
                <div class="text-xs text-gray-500">{{ count($cases) }} jenis kasus belanja</div>
            </x-filament::section>
            <x-filament::section compact>
                <div class="text-xs text-gray-500">Menunggu PPSPM</div>
                <div class="mt-1 text-2xl font-bold text-amber-600">{{ $summary['ppspm_count'] ?? 0 }}</div>
                <div class="text-xs text-gray-500">1 gerbang substantif</div>
            </x-filament::section>
            <x-filament::section compact>
                <div class="text-xs text-gray-500">Siap Cair Bendahara</div>
                <div class="mt-1 text-2xl font-bold text-emerald-600">{{ $summary['bendahara_count'] ?? 0 }}</div>
                <div class="text-xs text-gray-500">CMS / LS / Tunai massal</div>
            </x-filament::section>
        </div>

        {{-- Stepper 5 Tahap End-to-End --}}
        <x-filament::section heading="Alur End-to-End Survei (5 Tahap)">
            <div class="grid grid-cols-1 gap-3 md:grid-cols-5">
                @foreach($steps as $step)
                    @php
                        $borderClass = match($step['status']) {
                            'done' => 'border-emerald-400 bg-emerald-50 dark:bg-emerald-950/30',
                            'active' => 'border-amber-400 bg-amber-50 dark:bg-amber-950/30',
                            default => 'border-gray-200 bg-gray-50 dark:bg-gray-900/40',
                        };
                    @endphp
                    <div class="rounded-lg border p-3 {{ $borderClass }}">
                        <div class="text-xs font-semibold text-gray-600 dark:text-gray-300">Tahap {{ $step['no'] }}</div>
                        <div class="mt-0.5 text-sm font-bold">{{ $step['label'] }}</div>
                        <div class="mt-1 text-xs text-gray-600 dark:text-gray-400">{{ $step['detail'] }}</div>
                    </div>
                @endforeach
            </div>
        </x-filament::section>

        {{-- Langkah Berikutnya (1-Klik) --}}
        <x-filament::section heading="Langkah Berikutnya (Klik Langsung)">
            <div class="grid grid-cols-1 gap-3 md:grid-cols-3">
                @foreach($nextActions as $act)
                    <a href="{{ $act['url'] }}" class="block rounded-lg border border-gray-200 p-4 transition hover:border-primary-500 hover:bg-primary-50/40 dark:border-gray-700">
                        <div class="text-sm font-semibold text-primary-600 dark:text-primary-400">{{ $act['label'] }} &rarr;</div>
                        <div class="mt-1 text-xs text-gray-600 dark:text-gray-400">{{ $act['description'] }}</div>
                    </a>
                @endforeach
            </div>
        </x-filament::section>

        {{-- Matriks Pengajuan Sipancong per Jenis Belanja --}}
        <x-filament::section heading="Pengajuan Sipancong per Jenis Belanja">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="border-b text-xs uppercase text-gray-500">
                        <tr>
                            <th class="py-2 pr-3">Jenis Belanja</th>
                            <th class="py-2 px-2 text-right">Total</th>
                            <th class="py-2 px-2 text-right">Nilai (Rp)</th>
                            <th class="py-2 px-2 text-center">Perbaikan</th>
                            <th class="py-2 px-2 text-center">PPSPM</th>
                            <th class="py-2 px-2 text-center">Siap Cair</th>
                            <th class="py-2 px-2 text-center">Cair</th>
                            <th class="py-2 pl-2 text-right">Aksi Cepat</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        @forelse($cases as $case)
                            <tr>
                                <td class="py-2 pr-3 font-medium">{{ $case['nama'] }}</td>
                                <td class="py-2 px-2 text-right">{{ $case['total'] }}</td>
                                <td class="py-2 px-2 text-right">{{ number_format($case['nominal'], 0, ',', '.') }}</td>
                                <td class="py-2 px-2 text-center">{{ $case['pengaju'] }}</td>
                                <td class="py-2 px-2 text-center font-semibold text-amber-600">{{ $case['ppspm'] }}</td>
                                <td class="py-2 px-2 text-center font-semibold text-blue-600">{{ $case['bendahara'] }}</td>
                                <td class="py-2 px-2 text-center font-semibold text-emerald-600">{{ $case['cair'] }}</td>
                                <td class="py-2 pl-2 text-right">
                                    <a href="{{ $case['ajukan_url'] }}" class="text-xs font-medium text-primary-600 hover:underline">+ Ajukan FP</a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="py-4 text-center text-xs text-gray-500">
                                    Belum ada pengajuan Sipancong tertaut ke rangkaian ini. Gunakan tombol <strong>+ Ajukan via Drop PDF FP BOS</strong> atau <strong>Tautkan Kegiatan / Pengajuan Lama</strong> di atas.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-filament::section>

        {{-- Honor & Sub-Kegiatan Turunan --}}
        <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
            <x-filament::section heading="Honor Mitra (SPK, BAST, Nominatif & SK KPA)">
                <div class="space-y-3">
                    @forelse($honors as $h)
                        <div class="rounded-lg border border-gray-200 p-3 dark:border-gray-700">
                            <div class="flex items-start justify-between gap-2">
                                <div>
                                    <div class="font-semibold">{{ $h['jabatan'] }} ({{ $h['jenis_honor'] }})</div>
                                    <div class="text-xs text-gray-500">{{ $h['alokasi_count'] }} mitra · Rp {{ number_format($h['total_honor'], 0, ',', '.') }}</div>
                                </div>
                            </div>
                            <div class="mt-2 flex flex-wrap gap-3 text-xs">
                                <a href="{{ $h['nominatif_pdf_url'] }}" target="_blank" class="font-medium text-primary-600 hover:underline">Nominatif PDF</a>
                                <a href="{{ $h['nominatif_xlsx_url'] }}" target="_blank" class="font-medium text-emerald-600 hover:underline">Nominatif Excel</a>
                                <a href="{{ $h['sk_kpa_url'] }}" target="_blank" class="font-medium text-amber-600 hover:underline">SK KPA + Lamp. 1</a>
                            </div>
                        </div>
                    @empty
                        <p class="text-xs text-gray-500">Belum ada komponen Honor Mitra di rangkaian ini.</p>
                    @endforelse
                </div>
            </x-filament::section>

            <x-filament::section heading="Sub-Kegiatan Turunan (ST, Matriks & Dokumen)">
                <div class="space-y-3">
                    @forelse($subKegiatans as $kg)
                        <div class="rounded-lg border border-gray-200 p-3 dark:border-gray-700">
                            <div class="font-semibold">{{ $kg['nama'] }}</div>
                            <div class="text-xs text-gray-500">
                                Jenis: {{ $kg['jenis_surat_tugas_default'] }} · {{ $kg['st_total'] }} ST ({{ $kg['st_dikumpulkan'] }} kumpul, {{ $kg['st_dicairkan'] }} cair)
                            </div>
                            <div class="mt-2 flex flex-wrap gap-3 text-xs">
                                <a href="{{ $kg['edit_url'] }}" class="font-medium text-primary-600 hover:underline">Buka Kegiatan / Matriks</a>
                                <a href="{{ $kg['ak_url'] }}" target="_blank" class="font-medium text-gray-700 hover:underline dark:text-gray-300">AK 1 Hal.</a>
                                <a href="{{ $kg['nominatif_url'] }}" target="_blank" class="font-medium text-emerald-600 hover:underline">Nominatif</a>
                                <a href="{{ $kg['kuitansi_url'] }}" target="_blank" class="font-medium text-amber-600 hover:underline">Kuitansi</a>
                                <a href="{{ $kg['ajukan_fp_url'] }}" class="font-medium text-indigo-600 hover:underline">+ Drop FP BOS</a>
                            </div>
                        </div>
                    @empty
                        <p class="text-xs text-gray-500">Belum ada sub-kegiatan tertaut. Klik <strong>Tautkan Kegiatan / Pengajuan Lama</strong> di atas untuk menghubungkan.</p>
                    @endforelse
                </div>
            </x-filament::section>
        </div>
    </div>
</x-filament-panels::page>
