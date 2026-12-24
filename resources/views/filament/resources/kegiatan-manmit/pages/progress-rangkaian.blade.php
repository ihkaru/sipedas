<x-filament-panels::page>
    @php
        $summary = $progress['summary'] ?? [];
        $phases = $progress['phases'] ?? [];
        $links = $progress['links'] ?? [];
        $honors = $progress['honors'] ?? [];
        $subKegiatans = $progress['sub_kegiatans'] ?? [];
        $cases = $progress['pengajuan_by_case'] ?? [];
        $pengajuansList = $progress['pengajuans_list'] ?? [];
        $kakDrift = $progress['kak_drift'] ?? [];
        $kakRevisions = $progress['kak_revisions'] ?? [];
        $kakRevisionsCount = (int) ($progress['kak_revisions_count'] ?? 0);
        $multiYear = $progress['multi_year'] ?? [];
        $profile = $progress['profile'] ?? [];
        $profileItems = [
            'has_mitra' => 'Mitra (SK KPA / SPK / BAST)',
            'has_pelatihan' => 'Pelatihan / Briefing (Multi-Gel.)',
            'has_translok' => 'Translok / Supervisi',
            'has_jln' => 'Perjadin Luar Kota (SPD)',
            'has_belanja_lain' => 'Belanja Lain (Cetak/Konsumsi)',
        ];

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
        {{-- Peringatan Revisi POK / Sinkronisasi Backoffice --}}
        @if(! empty($kakDrift['has_drift']))
            <div class="rounded-lg border border-amber-300 bg-amber-50 p-4 dark:border-amber-700 dark:bg-amber-950/40">
                <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                    <div>
                        <div class="text-sm font-bold text-amber-900 dark:text-amber-200">
                            Terdeteksi Revisi POK pada {{ $kakDrift['changed_count'] ?? 0 }} baris setelah KAK dibuat
                        </div>
                        <p class="mt-0.5 text-xs text-amber-800 dark:text-amber-300">
                            KAK saat ini merujuk snapshot {{ $kakDrift['saved_as_of'] ?? '-' }}, sedangkan POK terbaru as-of {{ $kakDrift['latest_as_of'] ?? '-' }}.
                            Versi KAK lama akan otomatis diarsipkan saat diperbarui.
                        </p>
                        @if(! empty($kakDrift['changes']))
                            <ul class="mt-2 list-disc space-y-0.5 pl-4 text-xs text-amber-900 dark:text-amber-200">
                                @foreach(array_slice($kakDrift['changes'], 0, 4) as $chg)
                                    <li><strong>[{{ $chg['kode_akun'] }}]</strong> {{ $chg['uraian'] }} &mdash; {{ implode(', ', $chg['fields']) }}</li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                    <div class="flex shrink-0 flex-wrap gap-2">
                        <x-filament::button tag="a" size="sm" color="gray" outlined href="{{ $links['integrasi_manmit'] ?? '#' }}">
                            1. Sinkronkan POK
                        </x-filament::button>
                        <x-filament::button size="sm" color="warning" wire:click="mountAction('refresh_pok_kak')">
                            2. Perbarui KAK (Arsipkan Lama)
                        </x-filament::button>
                    </div>
                </div>
            </div>
        @elseif(! empty($kakDrift['sync_is_stale']))
            <div class="rounded-lg border border-sky-200 bg-sky-50 px-4 py-3 text-xs text-sky-900 dark:border-sky-800 dark:bg-sky-950/30 dark:text-sky-200">
                Data snapshot POK Backoffice terakhir lebih dari 7 hari (atau belum tersedia).
                <a href="{{ $links['integrasi_manmit'] ?? '#' }}" class="font-semibold underline">Sinkronkan POK Backoffice terlebih dahulu</a>
                bila ada revisi DIPA sebelum menyusun/mencetak ulang KAK.
            </div>
        @endif

        {{-- Peringatan Kegiatan Lintas Tahun Anggaran (berbasis WIB, bebas false positive UTC) --}}
        @if(! empty($multiYear['is_multi_year']))
            <div class="flex flex-col gap-3 rounded-lg border border-indigo-200 bg-indigo-50 px-4 py-3 text-xs text-indigo-950 dark:border-indigo-800 dark:bg-indigo-950/30 dark:text-indigo-100 lg:flex-row lg:items-center lg:justify-between">
                <div>
                    <div class="font-semibold">
                        Kegiatan lintas tahun anggaran ({{ $multiYear['start_year'] }} &rarr; {{ $multiYear['end_year'] }})
                        @if(! empty($multiYear['kak_year']))
                            <span class="ml-1 rounded bg-indigo-600 px-1.5 py-0.5 text-[10px] font-semibold text-white">KAK aktif: TA {{ $multiYear['kak_year'] }}</span>
                        @endif
                    </div>
                    <p class="mt-0.5 text-indigo-900/80 dark:text-indigo-200/80">
                        Sesuai asas tahunan APBN, bendahara memisahkan KAK, Honor, ST, Nominatif, Kuitansi, dan FP BOS per Tahun Anggaran.
                        Gunakan induk terpisah agar transaksi TA {{ $multiYear['start_year'] }} dan TA {{ $multiYear['end_year'] }} tidak tercampur.
                    </p>
                </div>
                <div class="shrink-0">
                    @if(! empty($multiYear['continuation_exists']) && ! empty($multiYear['continuation_url']))
                        <x-filament::button tag="a" size="sm" color="info" href="{{ $multiYear['continuation_url'] }}">
                            Buka Induk TA {{ $multiYear['end_year'] }} &rarr;
                        </x-filament::button>
                    @else
                        <x-filament::button size="sm" color="info" wire:click="mountAction('buat_induk_ta_berikutnya')">
                            + Buat Induk TA {{ $multiYear['end_year'] }}
                        </x-filament::button>
                    @endif
                </div>
            </div>
        @endif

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

        {{-- Triage Mini (Progressive Disclosure): tampilkan hanya komponen yang dipakai --}}
        <div class="rounded-lg border border-gray-200 bg-white px-4 py-3 dark:border-gray-800 dark:bg-gray-900">
            <div class="flex flex-wrap items-center gap-2">
                <span class="mr-1 text-xs font-semibold text-gray-600 dark:text-gray-300">Komponen kegiatan ini:</span>
                @foreach($profileItems as $pKey => $pLabel)
                    @php $active = (bool) ($profile[$pKey] ?? false); @endphp
                    <button
                        type="button"
                        wire:click="toggleProfile('{{ $pKey }}')"
                        class="inline-flex min-h-[32px] items-center gap-1.5 rounded-full border px-3 py-1 text-xs font-medium transition {{ $active ? 'border-primary-500 bg-primary-50 text-primary-800 dark:border-primary-500 dark:bg-primary-900/30 dark:text-primary-200' : 'border-gray-300 bg-white text-gray-600 hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300' }}"
                    >
                        <span>{{ $active ? '✓' : '+' }}</span>
                        <span>{{ $pLabel }}</span>
                    </button>
                @endforeach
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
                                        @if(($step['action_type'] ?? null) === 'kak_modal')
                                            <x-filament::button
                                                size="sm"
                                                :color="$step['status'] === 'done' ? 'gray' : 'primary'"
                                                :outlined="$step['status'] === 'done'"
                                                wire:click="mountAction('kelola_kak')"
                                                class="min-h-[36px]"
                                            >
                                                {{ $step['action_label'] }}
                                            </x-filament::button>
                                            @if(! empty($step['secondary_url']))
                                                <x-filament::button
                                                    tag="a"
                                                    size="sm"
                                                    color="primary"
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
                                                :target="! empty($step['target_blank']) ? '_blank' : null"
                                                class="min-h-[36px]"
                                            >
                                                {{ $step['action_label'] }}
                                            </x-filament::button>
                                            @if(! empty($step['extra_links']))
                                                @foreach($step['extra_links'] as $ex)
                                                    <a
                                                        href="{{ $ex['url'] }}"
                                                        @if(! str_starts_with($ex['label'], '+')) target="_blank" @endif
                                                        class="inline-flex min-h-[32px] items-center rounded-md border border-gray-200 px-2.5 py-1 text-xs font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-gray-800"
                                                    >
                                                        {{ $ex['label'] }}
                                                    </a>
                                                @endforeach
                                            @endif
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
                            <div class="mt-2 flex flex-wrap items-center gap-3 text-xs">
                                <a href="{{ $h['nominatif_pdf_url'] }}" target="_blank" class="font-medium text-primary-600 hover:underline">Nominatif PDF</a>
                                <a href="{{ $h['nominatif_xlsx_url'] }}" target="_blank" class="font-medium text-emerald-600 hover:underline">Nominatif Excel</a>
                                <a href="{{ $h['sk_kpa_url'] }}" target="_blank" class="font-medium text-amber-600 hover:underline">SK KPA + Lamp. 1</a>
                                @if(! empty($h['sk_kpa_nomor']))
                                    <span class="rounded bg-amber-100 px-1.5 py-0.5 font-mono text-[11px] font-semibold text-amber-900 dark:bg-amber-900/40 dark:text-amber-200">
                                        {{ $h['sk_kpa_nomor'] }}
                                    </span>
                                @endif
                                <button
                                    type="button"
                                    wire:click="mountAction('terbitkan_sk_kpa', { honor_id: {{ (int) $h['id'] }} })"
                                    class="font-medium text-indigo-600 hover:underline"
                                >
                                    {{ ! empty($h['sk_kpa_nomor']) ? 'Ganti No. SK' : '+ No. SK KPA' }}
                                </button>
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

        {{-- Nomor Surat & SK KPA Tertaut --}}
        @if(! empty($progress['agenda_surats']))
            <x-filament::section heading="Agenda Nomor Surat & SK KPA Tertaut" collapsible>
                <x-slot name="afterHeader">
                    <x-filament::button size="xs" color="gray" outlined wire:click="mountAction('ambil_nomor_surat')">
                        + Ambil / Tag Nomor
                    </x-filament::button>
                </x-slot>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="border-b border-gray-200 text-[11px] uppercase tracking-wide text-gray-500 dark:border-gray-800">
                            <tr>
                                <th class="py-2 pr-3">Nomor</th>
                                <th class="px-2 py-2">Jenis</th>
                                <th class="px-2 py-2">Tanggal</th>
                                <th class="px-2 py-2">Status</th>
                                <th class="px-2 py-2">Perihal</th>
                                <th class="py-2 pl-2">Catatan Audit</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            @foreach($progress['agenda_surats'] as $sr)
                                <tr>
                                    <td class="py-2 pr-3 font-mono font-semibold text-gray-900 dark:text-white whitespace-nowrap">{{ $sr['nomor'] }}</td>
                                    <td class="px-2 py-2">{{ $sr['jenis_label'] }}</td>
                                    <td class="px-2 py-2 whitespace-nowrap">{{ $sr['tanggal'] }}</td>
                                    <td class="px-2 py-2">{{ $sr['status'] }}</td>
                                    <td class="px-2 py-2">{{ $sr['perihal'] }}</td>
                                    <td class="py-2 pl-2 text-amber-700 dark:text-amber-300">{{ $sr['alasan'] ?? '-' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-filament::section>
        @endif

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

        {{-- Daftar Pengajuan (FP BOS) per Batch — Cetak Dokumen 1:1 per FP --}}
        @if(! empty($pengajuansList))
            <x-filament::section
                heading="Dokumen per Pengajuan FP BOS ({{ count($pengajuansList) }} FP)"
                description="Satu survei bisa memiliki banyak FP (lintas bulan / kasus / batch ST). Klik Kelola ST agar AK, Nominatif & Kuitansi hanya memuat penerima pada FP tersebut."
            >
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="border-b border-gray-200 uppercase tracking-wide text-gray-500 dark:border-gray-800">
                            <tr>
                                <th class="py-2 pr-2">No. FP / FA</th>
                                <th class="px-2 py-2">Uraian</th>
                                <th class="px-2 py-2 text-right">Nilai (Rp)</th>
                                <th class="px-2 py-2 text-center">ST Batch</th>
                                <th class="px-2 py-2 text-center">Status</th>
                                <th class="py-2 pl-2 text-right">Cetak / Kelola</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            @foreach($pengajuansList as $fp)
                                <tr>
                                    <td class="py-2 pr-2 whitespace-nowrap">
                                        <div class="font-semibold text-gray-900 dark:text-white">FP {{ $fp['nomor_fp'] }}</div>
                                        <div class="text-[11px] text-gray-500">FA {{ $fp['nomor_fa'] }}</div>
                                    </td>
                                    <td class="px-2 py-2 text-gray-700 dark:text-gray-300">{{ $fp['uraian'] }}</td>
                                    <td class="px-2 py-2 text-right font-medium tabular-nums">{{ number_format($fp['nominal'], 0, ',', '.') }}</td>
                                    <td class="px-2 py-2 text-center tabular-nums">
                                        <span class="rounded-full px-2 py-0.5 text-[11px] font-medium {{ $fp['penugasans_count'] > 0 ? 'bg-indigo-100 text-indigo-800 dark:bg-indigo-900/40 dark:text-indigo-300' : 'bg-gray-100 text-gray-500 dark:bg-gray-800 dark:text-gray-400' }}">
                                            {{ $fp['penugasans_count'] }} ST
                                        </span>
                                    </td>
                                    <td class="px-2 py-2 text-center whitespace-nowrap">
                                        <span class="rounded-full px-2 py-0.5 text-[11px] font-semibold {{ $fp['bucket'] === 'cair' ? 'bg-emerald-100 text-emerald-800' : ($fp['bucket'] === 'bendahara' ? 'bg-blue-100 text-blue-800' : ($fp['bucket'] === 'ppspm' ? 'bg-amber-100 text-amber-800' : 'bg-rose-100 text-rose-800')) }}">
                                            {{ $fp['status_label'] }}
                                        </span>
                                    </td>
                                    <td class="py-2 pl-2 text-right whitespace-nowrap">
                                        <div class="inline-flex flex-wrap justify-end gap-2">
                                            <button type="button" wire:click="mountAction('kelola_batch_fp', { pengajuan_id: {{ $fp['id'] }} })" class="font-semibold text-indigo-600 hover:underline">Kelola ST</button>
                                            <a href="{{ $fp['ak_url'] }}" target="_blank" class="text-gray-700 hover:underline dark:text-gray-300">AK</a>
                                            <a href="{{ $fp['nominatif_pdf_url'] }}" target="_blank" class="text-emerald-600 hover:underline">Nominatif</a>
                                            <a href="{{ $fp['kuitansi_url'] }}" target="_blank" class="text-amber-600 hover:underline">Kuitansi</a>
                                            @if(! empty($fp['gdrive_url']))
                                                <a href="{{ $fp['gdrive_url'] }}" target="_blank" class="text-primary-600 hover:underline">GDrive</a>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-filament::section>
        @endif

        {{-- Arsip Riwayat Revisi KAK (tampil bila sudah pernah diperbarui) --}}
        @if($kakRevisionsCount > 0)
            <x-filament::section heading="Riwayat Revisi KAK ({{ $kakRevisionsCount }} versi arsip)" collapsible collapsed>
                <div class="divide-y divide-gray-100 text-xs dark:divide-gray-800">
                    @foreach($kakRevisions as $rev)
                        <div class="flex flex-wrap items-center justify-between gap-2 py-2">
                            <div>
                                <span class="font-semibold text-gray-900 dark:text-white">Versi {{ $rev['version'] }}</span>
                                <span class="text-gray-500">&middot; {{ $rev['reason'] }} &middot; POK as-of {{ $rev['as_of'] }}</span>
                            </div>
                            <div class="tabular-nums text-gray-600 dark:text-gray-300">
                                Rp {{ number_format($rev['total_pagu'], 0, ',', '.') }} &middot; Diarsipkan {{ $rev['created_at'] }}
                            </div>
                        </div>
                    @endforeach
                </div>
            </x-filament::section>
        @endif
    </div>
</x-filament-panels::page>
