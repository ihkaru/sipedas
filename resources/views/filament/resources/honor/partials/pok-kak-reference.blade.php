@php
    /** @var \App\Models\KegiatanManmit $manmit */
    /** @var array<int, array<string, mixed>> $pokItems */
    /** @var array<string, mixed>|null $pokSnapshot */
    /** @var float $totalPagu */
    /** @var float $totalSisa */
    /** @var string $progressUrl */
    $hasItems = ! empty($pokItems);
    $asOf = $pokSnapshot['as_of_date'] ?? null;
    $asOfFormatted = $asOf ? \App\Services\Keuangan\TanggalIndonesiaHelper::format($asOf) : null;
@endphp

@if(! $hasItems)
    <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-amber-200 bg-amber-50 px-3.5 py-2.5 text-xs text-amber-900 dark:border-amber-800 dark:bg-amber-950/30 dark:text-amber-100">
        <span>Belum ada rincian POK yang dipilih pada KAK Induk untuk <strong>{{ $manmit->id }}</strong>.</span>
        <a href="{{ $progressUrl }}" target="_blank" rel="noopener"
           class="font-semibold text-amber-800 underline hover:text-amber-950 dark:text-amber-200">
            Buat / Pilih POK di KAK Induk &rarr;
        </a>
    </div>
@else
    <div class="space-y-2.5 text-xs">
        <div class="flex flex-wrap items-center justify-between gap-2 text-gray-600 dark:text-gray-300">
            <div>
                Menampilkan <strong>{{ count($pokItems) }} baris POK</strong> dari KAK Induk
                @if($asOfFormatted)
                    <span class="text-gray-500 dark:text-gray-400">· Snapshot per {{ $asOfFormatted }}</span>
                @endif
            </div>
            <div class="flex flex-wrap items-center gap-3">
                <span>Total Pagu: <strong class="font-mono text-gray-900 dark:text-white">Rp {{ number_format($totalPagu, 0, ',', '.') }}</strong></span>
                <span>Total Sisa: <strong class="font-mono text-teal-700 dark:text-teal-300">Rp {{ number_format($totalSisa, 0, ',', '.') }}</strong></span>
                <a href="{{ $progressUrl }}" target="_blank" rel="noopener"
                   class="font-semibold text-teal-700 underline hover:text-teal-900 dark:text-teal-300">
                    Ubah di KAK &rarr;
                </a>
            </div>
        </div>

        <div class="overflow-x-auto rounded-lg border border-gray-200 dark:border-gray-700">
            <table class="min-w-full divide-y divide-gray-200 text-xs dark:divide-gray-700">
                <thead class="bg-gray-50 text-left text-[11px] font-semibold text-gray-600 dark:bg-gray-800/80 dark:text-gray-300">
                    <tr>
                        <th class="px-3 py-2">Akun / Kode POK</th>
                        <th class="px-3 py-2">Uraian Rincian</th>
                        <th class="px-3 py-2 whitespace-nowrap">Volume</th>
                        <th class="px-3 py-2 text-right whitespace-nowrap">Harga Satuan</th>
                        <th class="px-3 py-2 text-right whitespace-nowrap">Pagu</th>
                        <th class="px-3 py-2 text-right whitespace-nowrap">Sisa</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 bg-white dark:divide-gray-800 dark:bg-gray-900">
                    @foreach($pokItems as $item)
                        @php
                            $kodeAkun = (string) ($item['kode_akun'] ?? '');
                            $isHonor = $kodeAkun === '521213';
                            $sisaItem = (float) ($item['sisa'] ?? 0);
                        @endphp
                        <tr class="{{ $isHonor ? 'bg-teal-50/70 dark:bg-teal-950/30' : '' }}">
                            <td class="px-3 py-2 align-top whitespace-nowrap">
                                <div class="flex items-center gap-1.5">
                                    <span class="font-mono font-semibold {{ $isHonor ? 'text-teal-800 dark:text-teal-200' : 'text-gray-800 dark:text-gray-200' }}">
                                        [{{ $kodeAkun ?: '-' }}]
                                    </span>
                                    @if($isHonor)
                                        <span class="rounded bg-teal-600 px-1.5 py-0.5 text-[10px] font-semibold text-white">Honor</span>
                                    @endif
                                </div>
                                <div class="mt-0.5 font-mono text-[10px] text-gray-500 dark:text-gray-400">
                                    {{ trim(implode('.', array_filter([$item['kode_ro'] ?? null, $item['kode_komponen'] ?? null, $item['kode_subkomponen'] ?? null]))) }}
                                </div>
                            </td>
                            <td class="px-3 py-2 align-top text-gray-900 dark:text-gray-100">
                                {{ $item['uraian'] ?? '-' }}
                            </td>
                            <td class="px-3 py-2 align-top whitespace-nowrap font-mono text-gray-700 dark:text-gray-300">
                                {{ $item['volume_label'] ?? '-' }}
                            </td>
                            <td class="px-3 py-2 align-top text-right whitespace-nowrap font-mono {{ $isHonor ? 'font-bold text-teal-800 dark:text-teal-200' : 'text-gray-700 dark:text-gray-300' }}">
                                Rp {{ number_format((float) ($item['harga_satuan'] ?? 0), 0, ',', '.') }}
                            </td>
                            <td class="px-3 py-2 align-top text-right whitespace-nowrap font-mono text-gray-700 dark:text-gray-300">
                                Rp {{ number_format((float) ($item['pagu'] ?? 0), 0, ',', '.') }}
                            </td>
                            <td class="px-3 py-2 align-top text-right whitespace-nowrap font-mono font-semibold {{ $sisaItem <= 0 ? 'text-amber-700 dark:text-amber-300' : 'text-teal-700 dark:text-teal-300' }}">
                                Rp {{ number_format($sisaItem, 0, ',', '.') }}
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <p class="text-[11px] text-gray-500 dark:text-gray-400">
            Baris berwarna teal menandai akun <strong>[521213] Honor</strong> untuk mempermudah kroscek <em>Satuan Honor</em> dan <em>Harga per Satuan</em>.
        </p>
    </div>
@endif
