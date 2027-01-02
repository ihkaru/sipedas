<x-filament-panels::page>
    @php
        $summary = $progress['summary'] ?? [];
        $stepsOverview = $progress['steps'] ?? [];
        $links = $progress['links'] ?? [];
        $honors = $progress['honors'] ?? [];
        $subKegiatans = $progress['sub_kegiatans'] ?? [];
        $cases = $progress['pengajuan_by_case'] ?? [];
        $pengajuansList = $progress['pengajuans_list'] ?? [];
        $konsumsiBarangFps = $progress['konsumsi_barang_fps'] ?? [];
        $agendaSurats = $progress['agenda_surats'] ?? [];
        $contractLinks = $progress['contract_links'] ?? [];
        $bastLinks = $progress['bast_links'] ?? [];
        $kakDrift = $progress['kak_drift'] ?? [];
        $kakRevisions = $progress['kak_revisions'] ?? [];
        $kakRevisionsCount = (int) ($progress['kak_revisions_count'] ?? 0);
        $multiYear = $progress['multi_year'] ?? [];
        $profile = $progress['profile'] ?? [];
        $hasKak = (bool) ($progress['has_kak_induk'] ?? false);
        $kakIsAi = (bool) ($progress['kak_is_ai'] ?? false);
        $kakPokCount = (int) ($summary['kak_pok_count'] ?? 0);
        $kakPagu = (float) ($summary['kak_total_pagu'] ?? 0);
        $kakSisa = (float) ($summary['kak_total_sisa'] ?? 0);
        $kakAsOf = $summary['kak_as_of_date'] ?? null;
        $totalSt = (int) ($summary['st_total'] ?? 0);
        $stKumpul = (int) ($summary['st_dikumpulkan'] ?? 0);
        $stCair = (int) ($summary['st_dicairkan'] ?? 0);
        $totalPengajuan = (int) ($summary['total_pengajuan'] ?? 0);
        $ppspmCount = (int) ($summary['ppspm_count'] ?? 0);
        $bendaharaCount = (int) ($summary['bendahara_count'] ?? 0);
        $cairCount = (int) ($summary['cair_count'] ?? 0);
        $revisiCount = (int) ($summary['perlu_perbaikan_count'] ?? 0);
        $primaryKey = (string) ($progress['primary_action']['key'] ?? '');

        $profileItems = [
            'has_mitra' => 'Mitra (SK KPA / SPK / BAST)',
            'has_pelatihan' => 'Pelatihan / Briefing',
            'has_translok' => 'Translok / Supervisi',
            'has_jln' => 'Perjadin Luar Kota (SPD)',
            'has_belanja_lain' => 'Belanja Lain',
        ];

        $pelatihanKegs = array_values(array_filter(
            $subKegiatans,
            static fn (array $k): bool => (bool) preg_match('/pelatihan|briefing|bimtek|bintek|rakor|workshop|inda/i', (string) ($k['nama'] ?? ''))
        ));
        $pelPendataanCount = count(array_filter(
            $pelatihanKegs,
            static fn (array $k): bool => (bool) preg_match('/pendataan|pencacahan|listing/i', (string) ($k['nama'] ?? ''))
        ));
        $pelPengolahanCount = count(array_filter(
            $pelatihanKegs,
            static fn (array $k): bool => (bool) preg_match('/pengolahan|entri|validasi|coding|editing/i', (string) ($k['nama'] ?? ''))
        ));
        $lapanganKegs = array_values(array_filter(
            $subKegiatans,
            static fn (array $k): bool => ! preg_match('/pelatihan|briefing|bimtek|bintek|rakor|workshop|inda/i', (string) ($k['nama'] ?? ''))
        ));

        $totalMitraHonor = array_sum(array_map(static fn (array $h): int => (int) ($h['alokasi_count'] ?? 0), $honors));

        $badgeClass = static fn (string $status): string => match ($status) {
            'done' => 'bg-emerald-50 text-emerald-700 ring-1 ring-inset ring-emerald-600/20 dark:bg-emerald-950/40 dark:text-emerald-300 dark:ring-emerald-500/30',
            'active' => 'bg-amber-50 text-amber-800 ring-1 ring-inset ring-amber-600/20 dark:bg-amber-950/40 dark:text-amber-300 dark:ring-amber-500/30',
            default => 'bg-gray-50 text-gray-600 ring-1 ring-inset ring-gray-500/20 dark:bg-gray-800/70 dark:text-gray-300 dark:ring-gray-600/30',
        };
        $badgeLabel = static fn (string $status, string $pendingText = 'Belum Dimulai'): string => match ($status) {
            'done' => 'Selesai',
            'active' => 'Berjalan',
            default => $pendingText,
        };
        $stepDot = static fn (string $status): string => match ($status) {
            'done' => 'bg-emerald-600 text-white',
            'active' => 'bg-amber-500 text-white',
            default => 'bg-gray-100 text-gray-600 ring-1 ring-inset ring-gray-300 dark:bg-gray-800 dark:text-gray-300 dark:ring-gray-700',
        };

        $praDone = $hasKak && (! $profile['has_mitra'] || ! empty($honors)) && (! ($profile['has_translok'] || $profile['has_jln']) || ! empty($lapanganKegs));
        $praStatus = $praDone ? 'done' : (($hasKak || ! empty($honors) || ! empty($subKegiatans)) ? 'active' : 'pending');
        $saatStatus = ($totalSt > 0 && ($stKumpul + $stCair) === $totalSt) ? 'done' : ($totalSt > 0 ? 'active' : 'pending');
        $pascaStatus = ($totalPengajuan > 0 && $cairCount === $totalPengajuan) ? 'done' : (($totalPengajuan > 0 || $ppspmCount > 0 || $bendaharaCount > 0) ? 'active' : 'pending');

        $pelPendataanUrl = url('/a/kegiatans/create?'.http_build_query([
            'kegiatan_manmit_id' => $this->record->id,
            'has_translok' => 1,
            'nama' => 'Pelatihan Pendataan '.$this->record->nama.' (Gel. '.($pelPendataanCount + 1).')',
            'jenis_surat_tugas_default' => \App\Supports\Constants::PERJALAN_DINAS_DALAM_KOTA,
            'level_lokasi_pegawai' => \App\Supports\Constants::LEVEL_PENUGASAN_NAMA_TEMPAT,
        ]));
        $pelPengolahanUrl = url('/a/kegiatans/create?'.http_build_query([
            'kegiatan_manmit_id' => $this->record->id,
            'has_translok' => 1,
            'nama' => 'Pelatihan Pengolahan '.$this->record->nama.' (Gel. '.($pelPengolahanCount + 1).')',
            'jenis_surat_tugas_default' => \App\Supports\Constants::PERJALAN_DINAS_DALAM_KOTA,
            'level_lokasi_pegawai' => \App\Supports\Constants::LEVEL_PENUGASAN_NAMA_TEMPAT,
        ]));
        $pelLainUrl = url('/a/kegiatans/create?'.http_build_query([
            'kegiatan_manmit_id' => $this->record->id,
            'has_translok' => 1,
            'nama' => 'Pelatihan / Briefing '.$this->record->nama.' (Topik / Dokumen)',
            'jenis_surat_tugas_default' => \App\Supports\Constants::PERJALAN_DINAS_DALAM_KOTA,
            'level_lokasi_pegawai' => \App\Supports\Constants::LEVEL_PENUGASAN_NAMA_TEMPAT,
        ]));
        $pelIndaUrl = url('/a/kegiatans/create?'.http_build_query([
            'kegiatan_manmit_id' => $this->record->id,
            'has_translok' => 0,
            'nama' => 'INDA / Pengajar Pelatihan '.$this->record->nama,
            'jenis_surat_tugas_default' => \App\Supports\Constants::NON_SPPD,
        ]));
        $ajukanKonsumsiUrl = url('/a/pembayaran/pengajuans?'.http_build_query([
            'action' => 'ajukan',
            'kegiatan_manmit_id' => $this->record->id,
            'jenis_belanja_kode' => '9_KONSUMSI',
        ]));
        $showKonsumsiFlow = ! empty($profile['has_pelatihan'])
            || ! empty($profile['has_belanja_lain'])
            || ! empty($pelatihanKegs)
            || ! empty($konsumsiBarangFps);
    @endphp

    <div class="space-y-5">
        {{-- Peringatan Revisi POK / Sinkronisasi Backoffice --}}
        @if(! empty($kakDrift['has_drift']))
            <div class="rounded-lg border border-amber-300 bg-amber-50 p-4 dark:border-amber-700 dark:bg-amber-950/40">
                <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                    <div>
                        <div class="text-sm font-semibold text-amber-900 dark:text-amber-200">
                            Terdeteksi revisi POK pada {{ $kakDrift['changed_count'] ?? 0 }} baris setelah KAK dibuat
                        </div>
                        <p class="mt-0.5 text-xs text-amber-800 dark:text-amber-300">
                            KAK merujuk snapshot {{ $kakDrift['saved_as_of'] ?? '-' }}, sedangkan POK terbaru as-of {{ $kakDrift['latest_as_of'] ?? '-' }}.
                            Versi lama otomatis diarsipkan saat diperbarui.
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
                        <x-filament::button size="sm" color="warning" wire:click="mountAction('refreshPokKak')">
                            2. Perbarui KAK
                        </x-filament::button>
                    </div>
                </div>
            </div>
        @elseif(! empty($kakDrift['sync_is_stale']))
            <div class="rounded-lg border border-sky-200 bg-sky-50 px-4 py-2.5 text-xs text-sky-900 dark:border-sky-800 dark:bg-sky-950/30 dark:text-sky-200">
                Snapshot POK Backoffice lebih dari 7 hari (atau belum tersedia).
                <a href="{{ $links['integrasi_manmit'] ?? '#' }}" class="font-semibold underline">Sinkronkan POK terlebih dahulu</a>
                bila ada revisi DIPA sebelum mencetak ulang KAK.
            </div>
        @endif

        {{-- Peringatan Kegiatan Lintas Tahun Anggaran --}}
        @if(! empty($multiYear['is_multi_year']))
            <div class="flex flex-col gap-3 rounded-lg border border-indigo-200 bg-indigo-50 px-4 py-3 text-xs text-indigo-950 dark:border-indigo-800 dark:bg-indigo-950/30 dark:text-indigo-100 lg:flex-row lg:items-center lg:justify-between">
                <div>
                    <div class="font-semibold">
                        Kegiatan lintas tahun anggaran ({{ $multiYear['start_year'] }} &rarr; {{ $multiYear['end_year'] }})
                        @if(! empty($multiYear['kak_year']))
                            <span class="ml-1.5 rounded bg-indigo-600 px-1.5 py-0.5 text-[11px] font-medium text-white">KAK aktif: TA {{ $multiYear['kak_year'] }}</span>
                        @endif
                    </div>
                    <p class="mt-0.5 text-indigo-900/80 dark:text-indigo-200/80">
                        Sesuai asas tahunan APBN, pisahkan KAK, Honor, ST, Nominatif, Kuitansi, dan FP BOS per Tahun Anggaran.
                    </p>
                </div>
                <div class="shrink-0">
                    @if(! empty($multiYear['continuation_exists']) && ! empty($multiYear['continuation_url']))
                        <x-filament::button tag="a" size="sm" color="info" href="{{ $multiYear['continuation_url'] }}">
                            Buka Induk TA {{ $multiYear['end_year'] }} &rarr;
                        </x-filament::button>
                    @else
                        <x-filament::button size="sm" color="info" wire:click="mountAction('buatIndukTaBerikutnya')">
                            Buat Induk TA {{ $multiYear['end_year'] }}
                        </x-filament::button>
                    @endif
                </div>
            </div>
        @endif

        {{-- Strip Ringkasan Datar (Hairline Dividers) + Pemetaan 1:1 ke 5 Tahap --}}
        <div class="overflow-hidden rounded-lg border border-gray-200 bg-white dark:border-gray-800 dark:bg-gray-900">
            <div class="grid grid-cols-2 divide-y divide-gray-100 dark:divide-gray-800 lg:grid-cols-4 lg:divide-x lg:divide-y-0">
                <div class="px-5 py-4">
                    <div class="text-xs font-medium text-gray-500 dark:text-gray-400">Tahap Selesai</div>
                    <div class="mt-1 text-2xl font-semibold tabular-nums text-gray-900 dark:text-white">
                        {{ $summary['stages_done'] ?? 0 }} / {{ $summary['stages_total'] ?? 5 }}
                    </div>
                    <div class="mt-0.5 text-xs text-gray-500">Pra &rarr; Saat &rarr; Pasca</div>
                </div>
                <div class="px-5 py-4">
                    <div class="text-xs font-medium text-gray-500 dark:text-gray-400">Progres Pencairan</div>
                    <div class="mt-1 text-2xl font-semibold tabular-nums text-gray-900 dark:text-white">{{ $summary['progress_percent'] ?? 0 }}%</div>
                    <div class="mt-0.5 text-xs text-gray-500 tabular-nums">{{ $cairCount }} dari {{ $totalPengajuan }} pengajuan cair</div>
                </div>
                <div class="px-5 py-4">
                    <div class="text-xs font-medium text-gray-500 dark:text-gray-400">Nilai Bertaut</div>
                    <div class="mt-1 text-xl font-semibold tabular-nums text-gray-900 dark:text-white">
                        Rp {{ number_format($summary['total_nominal'] ?? 0, 0, ',', '.') }}
                    </div>
                    <div class="mt-0.5 text-xs text-gray-500 tabular-nums">{{ count($cases) }} jenis kasus belanja</div>
                </div>
                <div class="px-5 py-4">
                    <div class="text-xs font-medium text-gray-500 dark:text-gray-400">ST &amp; Verifikasi</div>
                    <div class="mt-1 text-xl font-semibold tabular-nums text-gray-900 dark:text-white">
                        {{ $stKumpul }} / {{ $totalSt }} <span class="text-xs font-normal text-gray-500">kumpul</span>
                    </div>
                    <div class="mt-0.5 text-xs text-gray-500 tabular-nums">
                        {{ $stCair }} cair
                        @if($ppspmCount > 0) &middot; <span class="font-medium text-amber-600">{{ $ppspmCount }} PPSPM</span>@endif
                        @if($bendaharaCount > 0) &middot; <span class="font-medium text-emerald-600">{{ $bendaharaCount }} siap cair</span>@endif
                    </div>
                </div>
            </div>

            {{-- Peta 1:1 untuk angka X / 5 Tahap --}}
            <div class="border-t border-gray-100 bg-gray-50/70 px-5 py-3 dark:border-gray-800 dark:bg-gray-950/40">
                <ol class="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-5">
                    @foreach($stepsOverview as $ov)
                        <li class="flex items-center gap-2 text-xs" @if($ov['status'] === 'active') aria-current="step" @endif>
                            <span class="inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-[11px] font-semibold {{ $stepDot($ov['status']) }}">
                                @if($ov['status'] === 'done') ✓ @else {{ $ov['no'] }} @endif
                            </span>
                            <span class="truncate {{ $ov['status'] === 'done' ? 'font-medium text-gray-900 dark:text-white' : ($ov['status'] === 'active' ? 'font-semibold text-amber-800 dark:text-amber-300' : 'text-gray-500 dark:text-gray-400') }}" title="{{ $ov['detail'] }}">
                                {{ $ov['label'] }}
                            </span>
                        </li>
                    @endforeach
                </ol>
            </div>
        </div>

        {{-- Pengaturan Cakupan Kegiatan (Checkbox Signifier — jelas bukan tombol tambah data) --}}
        <div class="flex flex-wrap items-center gap-x-4 gap-y-2 rounded-lg border border-gray-200 bg-white px-4 py-2.5 text-xs dark:border-gray-800 dark:bg-gray-900">
            <span class="font-medium text-gray-600 dark:text-gray-300">Tampilkan langkah untuk:</span>
            <div class="flex flex-wrap items-center gap-1.5">
                @foreach($profileItems as $pKey => $pLabel)
                    @php $active = (bool) ($profile[$pKey] ?? false); @endphp
                    <button
                        type="button"
                        wire:click="toggleProfile('{{ $pKey }}')"
                        aria-pressed="{{ $active ? 'true' : 'false' }}"
                        class="inline-flex min-h-[32px] items-center gap-1.5 rounded-md border px-2.5 py-1 font-medium transition {{ $active ? 'border-primary-500/60 bg-primary-50 text-primary-800 dark:border-primary-500/50 dark:bg-primary-900/30 dark:text-primary-200' : 'border-gray-200 bg-transparent text-gray-600 hover:bg-gray-50 dark:border-gray-700 dark:text-gray-400 dark:hover:bg-gray-800' }}"
                    >
                        <span class="inline-flex h-4 w-4 shrink-0 items-center justify-center rounded-[3px] border text-[11px] font-bold leading-none {{ $active ? 'border-teal-600 bg-teal-600 text-white dark:border-teal-500 dark:bg-teal-500 dark:text-white' : 'border-gray-400 bg-transparent dark:border-gray-500' }}">
                            @if($active) &#10003; @endif
                        </span>
                        <span>{{ $pLabel }}</span>
                    </button>
                @endforeach
            </div>
        </div>

        {{-- Vertical Stepper Terpadu (1 Sumber Kebenaran — Zero Duplikasi Section) --}}
        <div class="overflow-hidden rounded-lg border border-gray-200 bg-white dark:border-gray-800 dark:bg-gray-900">
            {{-- FASE 1 · PRA-KEGIATAN --}}
            <div class="border-b border-gray-200 dark:border-gray-800">
                <div class="flex items-center justify-between gap-3 border-b border-gray-100 bg-gray-50/60 px-5 py-3 dark:border-gray-800 dark:bg-gray-950/30">
                    <div>
                        <h2 class="text-sm font-semibold text-gray-900 dark:text-white">Fase 1 · Pra-Kegiatan</h2>
                        <p class="text-xs text-gray-500">Siapkan KAK induk, penetapan mitra, dan sub-kegiatan sebelum turun lapangan.</p>
                    </div>
                    <span class="shrink-0 rounded-full px-2.5 py-0.5 text-xs font-medium {{ $badgeClass($praStatus) }}">
                        {{ $badgeLabel($praStatus) }}
                    </span>
                </div>

                <div class="divide-y divide-gray-100 dark:divide-gray-800">
                    {{-- Langkah 1: KAK Induk --}}
                    <div class="flex flex-col gap-3 px-5 py-4 sm:flex-row sm:items-start sm:justify-between">
                        <div class="flex gap-3">
                            <span class="mt-0.5 inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-xs font-semibold {{ $stepDot($hasKak ? 'done' : 'active') }}">
                                @if($hasKak) ✓ @else 1 @endif
                            </span>
                            <div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="text-sm font-semibold text-gray-900 dark:text-white">KAK Induk (1× pakai ulang)</span>
                                    @if(($progress['kak_source'] ?? 'none') === 'inherited' && ! empty($progress['parent_manmit']))
                                        <span class="rounded bg-sky-100 px-1.5 py-0.5 text-[11px] font-medium text-sky-800 dark:bg-sky-900/40 dark:text-sky-200">
                                            Pakai KAK {{ $progress['parent_manmit']['id'] }}
                                        </span>
                                    @endif
                                </div>
                                <p class="mt-0.5 text-xs text-gray-600 dark:text-gray-400">
                                    @if($hasKak)
                                        @if(($progress['kak_source'] ?? 'none') === 'inherited' && ! empty($progress['parent_manmit']))
                                            Mengikuti KAK induk tahunan <a href="{{ $progress['parent_manmit']['progress_url'] }}" class="font-medium text-primary-600 hover:underline">{{ $progress['parent_manmit']['nama'] }}</a>.
                                        @endif
                                        @if($kakPokCount > 0)
                                            {{ $kakIsAi ? 'Draf AI' : 'Draf standar' }} &middot; {{ $kakPokCount }} baris POK &middot; Pagu Rp {{ number_format($kakPagu, 0, ',', '.') }} &middot; Sisa Rp {{ number_format($kakSisa, 0, ',', '.') }}@if($kakAsOf) (per {{ $kakAsOf }})@endif
                                        @else
                                            Sudah dibuat, belum ada rincian POK ditautkan.
                                        @endif
                                    @else
                                        Pilih baris anggaran POK Backoffice lalu susun draf narasi KAK.
                                    @endif
                                </p>
                            </div>
                        </div>
                        <div class="flex shrink-0 flex-wrap items-center gap-2 pl-9 sm:pl-0">
                            <button
                                type="button"
                                wire:click="mountAction('kelola_kak')"
                                class="inline-flex min-h-[34px] items-center rounded-md border border-gray-300 bg-white px-3 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200 dark:hover:bg-gray-700"
                            >
                                {{ ($progress['kak_source'] ?? 'none') === 'inherited' ? 'Buat KAK Sendiri' : ($hasKak ? 'Edit KAK / POK' : 'Buat KAK') }}
                            </button>
                            @if($hasKak)
                                <a
                                    href="{{ $links['kak_pdf'] }}?v={{ $this->record->kak_induk_updated_at->timestamp ?? time() }}"
                                    target="_blank"
                                    class="inline-flex min-h-[34px] items-center rounded-md px-2.5 py-1.5 text-xs font-medium text-primary-600 hover:underline dark:text-primary-400"
                                >
                                    Cetak PDF
                                </a>
                            @endif
                        </div>
                    </div>

                    {{-- Langkah 2: Honor Mitra, SK KPA & SPK --}}
                    @if($profile['has_mitra'])
                        @php
                            $mitraStatus = (! empty($honors) && $totalMitraHonor > 0) ? 'done' : (! empty($honors) ? 'active' : 'pending');
                        @endphp
                        <div class="px-5 py-4">
                            <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                                <div class="flex gap-3">
                                    <span class="mt-0.5 inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-xs font-semibold {{ $stepDot($mitraStatus) }}">
                                        @if($mitraStatus === 'done') ✓ @else 2 @endif
                                    </span>
                                    <div>
                                        <div class="text-sm font-semibold text-gray-900 dark:text-white">SK KPA, SPK &amp; Honor Mitra</div>
                                        <p class="mt-0.5 text-xs text-gray-600 dark:text-gray-400">
                                            @if(! empty($honors))
                                                {{ count($honors) }} komponen honor &middot; {{ $totalMitraHonor }} mitra teralokasi. Terbitkan nomor SK KPA &amp; cetak SPK sebelum lapangan.
                                            @else
                                                Belum ada komponen Honor Mitra di rangkaian ini.
                                            @endif
                                        </p>
                                    </div>
                                </div>
                                <div class="flex shrink-0 flex-wrap items-center gap-2 pl-9 sm:pl-0">
                                    @foreach(array_slice($contractLinks, 0, 2) as $cl)
                                        <a
                                            href="{{ $cl['url'] }}"
                                            target="_blank"
                                            class="inline-flex min-h-[34px] items-center rounded-md border border-gray-200 px-2.5 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-gray-800"
                                        >
                                            {{ $cl['label'] }}
                                        </a>
                                    @endforeach
                                    <a
                                        href="{{ $links['create_honor'] ?? '#' }}"
                                        class="inline-flex min-h-[34px] items-center rounded-md border border-gray-300 bg-white px-3 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200 dark:hover:bg-gray-700"
                                    >
                                        + Tambah Honor
                                    </a>
                                </div>
                            </div>

                            @if(! empty($honors))
                                <div class="mt-3 divide-y divide-gray-100 rounded-md border border-gray-100 bg-gray-50/40 pl-0 dark:divide-gray-800 dark:border-gray-800 dark:bg-gray-950/30 sm:ml-9">
                                    @foreach($honors as $h)
                                        <div class="flex flex-col gap-2 px-4 py-3 lg:flex-row lg:items-center lg:justify-between">
                                            <div>
                                                <div class="flex flex-wrap items-center gap-2">
                                                    <span class="text-sm font-medium text-gray-900 dark:text-white">{{ $h['jabatan'] }} ({{ $h['jenis_honor'] }})</span>
                                                    @if(! empty($h['sk_kpa_nomor']))
                                                        <span class="rounded bg-amber-100 px-1.5 py-0.5 font-mono text-[11px] font-semibold text-amber-900 dark:bg-amber-900/40 dark:text-amber-200" @if(! empty($h['sk_kpa_parent_nomor'])) title="Mengubah SK {{ $h['sk_kpa_parent_nomor'] }}" @endif>
                                                            {{ $h['sk_kpa_nomor'] }}
                                                            @if((int) ($h['sk_kpa_perubahan_ke'] ?? 0) > 0)
                                                                &middot; Perubahan ke-{{ $h['sk_kpa_perubahan_ke'] }}
                                                            @endif
                                                        </span>
                                                    @endif
                                                    @if(($h['disbursement_status'] ?? 'none') === 'partial')
                                                        <span class="rounded bg-blue-50 px-1.5 py-0.5 text-[11px] font-medium text-blue-700 ring-1 ring-inset ring-blue-600/20 dark:bg-blue-950/40 dark:text-blue-300">
                                                            Sebagian: {{ $h['disbursed_mitra_count'] }}/{{ $h['alokasi_count'] }} mitra
                                                        </span>
                                                    @elseif(($h['disbursement_status'] ?? 'none') === 'full')
                                                        <span class="rounded bg-emerald-50 px-1.5 py-0.5 text-[11px] font-medium text-emerald-700 ring-1 ring-inset ring-emerald-600/20 dark:bg-emerald-950/40 dark:text-emerald-300">
                                                            Semua Masuk FP
                                                        </span>
                                                    @endif
                                                </div>
                                                <div class="text-xs text-gray-500 tabular-nums">
                                                    {{ $h['alokasi_count'] }} mitra &middot; Rp {{ number_format($h['total_honor'], 0, ',', '.') }}
                                                    @if(($h['disbursed_mitra_count'] ?? 0) > 0)
                                                        &middot; Masuk FP: Rp {{ number_format($h['disbursed_nominal'], 0, ',', '.') }}
                                                        @if(($h['remaining_nominal'] ?? 0) > 0)
                                                            (sisa Rp {{ number_format($h['remaining_nominal'], 0, ',', '.') }})
                                                        @endif
                                                    @endif
                                                </div>
                                                @if(($h['disbursed_mitra_count'] ?? 0) > 0 && ($h['total_honor'] ?? 0) > 0)
                                                    @php
                                                        $pctHonor = min(100, (int) round(($h['disbursed_nominal'] / $h['total_honor']) * 100));
                                                    @endphp
                                                    <div class="mt-1.5 h-1.5 w-48 overflow-hidden rounded-full bg-gray-200 dark:bg-gray-700">
                                                        <div class="h-full rounded-full {{ $pctHonor >= 100 ? 'bg-emerald-600' : 'bg-blue-600' }}" style="width: {{ $pctHonor }}%"></div>
                                                    </div>
                                                @endif
                                            </div>
                                            <div class="flex flex-wrap items-center gap-x-3 gap-y-1.5 text-xs">
                                                <a href="{{ $h['edit_url'] }}" class="font-medium text-primary-600 hover:underline dark:text-primary-400">Kelola Alokasi</a>
                                                <a href="{{ $h['sk_kpa_url'] }}" target="_blank" class="font-medium text-amber-700 hover:underline dark:text-amber-400">SK KPA + Lamp. 1</a>
                                                <button
                                                    type="button"
                                                    wire:click="mountAction('terbitkanSkKpa', { honor_id: @js((string) $h['id']), parent_nomor_surat_id: @js($h['sk_kpa_id'] ?? null) })"
                                                    class="font-medium text-indigo-600 hover:underline dark:text-indigo-400"
                                                >
                                                    {{ ! empty($h['sk_kpa_nomor']) ? 'SK Perubahan' : 'Ambil No. SK' }}
                                                </button>
                                                <a href="{{ $h['nominatif_pdf_url'] }}" target="_blank" class="text-gray-700 hover:underline dark:text-gray-300">Nominatif PDF</a>
                                                <a href="{{ $h['nominatif_xlsx_url'] }}" target="_blank" class="text-emerald-700 hover:underline dark:text-emerald-400">Excel</a>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    @endif

                    {{-- Langkah Opsional: Pelatihan / Briefing --}}
                    @if($profile['has_pelatihan'])
                        <div class="px-5 py-4">
                            <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                                <div class="flex gap-3">
                                    <span class="mt-0.5 inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-xs font-semibold {{ $stepDot(! empty($pelatihanKegs) ? 'done' : 'pending') }}">
                                        @if(! empty($pelatihanKegs)) ✓ @else P @endif
                                    </span>
                                    <div>
                                        <div class="text-sm font-semibold text-gray-900 dark:text-white">Pelatihan / Briefing (Multi-Gelombang &amp; Multi-Topik)</div>
                                        <p class="mt-0.5 text-xs text-gray-600 dark:text-gray-400">
                                            @if(! empty($pelatihanKegs))
                                                {{ count($pelatihanKegs) }} kegiatan pelatihan terdaftar (bebas tambah gelombang atau jenis dokumen berbeda bulan).
                                            @else
                                                Tiap gelombang, jenis dokumen, atau peran (Pendataan / Pengolahan / Inda) dibuat sebagai sub-kegiatan terpisah.
                                            @endif
                                            ST hanya untuk legalitas peserta/panitia bila ada translok &mdash; pencairan konsumsi (<span class="font-mono tabular-nums">521211</span>) tidak wajib ST.
                                        </p>
                                    </div>
                                </div>
                                <div class="flex shrink-0 flex-wrap items-center gap-2 pl-9 sm:pl-0">
                                    <a href="{{ $pelPendataanUrl }}" class="inline-flex min-h-[34px] items-center rounded-md border border-gray-300 bg-white px-3 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200">
                                        + Pelatihan Pendataan
                                    </a>
                                    <a href="{{ $pelPengolahanUrl }}" class="inline-flex min-h-[34px] items-center rounded-md border border-gray-200 px-3 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300">
                                        + Pelatihan Pengolahan
                                    </a>
                                    <a href="{{ $pelIndaUrl }}" class="inline-flex min-h-[34px] items-center rounded-md border border-sky-200 bg-sky-50/70 px-3 py-1.5 text-xs font-medium text-sky-800 hover:bg-sky-100/70 dark:border-sky-800 dark:bg-sky-950/40 dark:text-sky-200">
                                        + INDA (Non-SPPD)
                                    </a>
                                    <a href="{{ $pelLainUrl }}" class="inline-flex min-h-[34px] items-center rounded-md border border-dashed border-gray-300 px-3 py-1.5 text-xs font-medium text-gray-600 hover:bg-gray-50 dark:border-gray-600 dark:text-gray-300">
                                        + Topik / Dokumen Lain
                                    </a>
                                </div>
                            </div>
                        </div>
                    @endif

                    {{-- Langkah Sub-Kegiatan & ST Lapangan --}}
                    @if($profile['has_translok'] || $profile['has_jln'] || ! empty($subKegiatans))
                        <div class="px-5 py-4">
                            <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                                <div class="flex gap-3">
                                    <span class="mt-0.5 inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-xs font-semibold {{ $stepDot(! empty($subKegiatans) ? 'done' : ($primaryKey === 'sub_kegiatan' ? 'active' : 'pending')) }}">
                                        @if(! empty($subKegiatans)) ✓ @else 3 @endif
                                    </span>
                                    <div>
                                        <div class="text-sm font-semibold text-gray-900 dark:text-white">Sub-Kegiatan &amp; ST Lapangan</div>
                                        <p class="mt-0.5 text-xs text-gray-600 dark:text-gray-400">
                                            @if(! empty($subKegiatans))
                                                {{ count($subKegiatans) }} sub-kegiatan tertaut &middot; {{ $totalSt }} ST terbit.
                                            @else
                                                Belum ada sub-kegiatan tertaut. Buat untuk menerbitkan ST / SPD / jadwal translok.
                                            @endif
                                        </p>
                                    </div>
                                </div>
                                <div class="flex shrink-0 flex-wrap items-center gap-2 pl-9 sm:pl-0">
                                    @if($primaryKey !== 'sub_kegiatan' || ! empty($subKegiatans))
                                        <a
                                            href="{{ $links['create_translok'] ?? '#' }}"
                                            class="inline-flex min-h-[34px] items-center rounded-md border border-gray-300 bg-white px-3 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200 dark:hover:bg-gray-700"
                                        >
                                            + Buat Sub-Kegiatan
                                        </a>
                                    @else
                                        <x-filament::button tag="a" size="sm" color="primary" href="{{ $links['create_translok'] ?? '#' }}">
                                            + Buat Sub-Kegiatan
                                        </x-filament::button>
                                    @endif
                                </div>
                            </div>

                            @if(! empty($subKegiatans))
                                <div class="mt-3 divide-y divide-gray-100 rounded-md border border-gray-100 bg-gray-50/40 dark:divide-gray-800 dark:border-gray-800 dark:bg-gray-950/30 sm:ml-9">
                                    @foreach($subKegiatans as $kg)
                                        @php
                                            $isPelatihanSub = (bool) preg_match('/pelatihan|briefing|bimtek|bintek|rakor|workshop|inda/i', (string) ($kg['nama'] ?? ''));
                                        @endphp
                                        <div class="flex flex-col gap-2 px-4 py-3 lg:flex-row lg:items-center lg:justify-between">
                                            <div>
                                                <div class="flex flex-wrap items-center gap-2">
                                                    <span class="text-sm font-medium text-gray-900 dark:text-white">{{ $kg['nama'] }}</span>
                                                    <span class="rounded px-1.5 py-0.5 text-[10px] font-medium {{ $isPelatihanSub ? 'bg-sky-50 text-sky-700 ring-1 ring-inset ring-sky-600/20 dark:bg-sky-950/40 dark:text-sky-300' : 'bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-300' }}">
                                                        {{ $isPelatihanSub ? 'Pelatihan' : 'Lapangan' }}
                                                    </span>
                                                </div>
                                                <div class="text-xs text-gray-500 tabular-nums">
                                                    {{ $kg['jenis_surat_tugas_default'] }} &middot; {{ $kg['st_total'] }} ST ({{ $kg['st_dikumpulkan'] }} kumpul, {{ $kg['st_dicairkan'] }} cair)
                                                </div>
                                            </div>
                                            <div class="flex flex-wrap items-center gap-x-3 gap-y-1.5 text-xs">
                                                <a href="{{ $kg['edit_url'] }}" class="font-medium text-primary-600 hover:underline dark:text-primary-400">Buka / Matriks</a>
                                                @if($isPelatihanSub)
                                                    <a href="{{ route('keuangan.undangan.kegiatan', ['kegiatan' => $kg['id']]) }}" target="_blank" class="font-medium text-sky-700 hover:underline dark:text-sky-400">Undangan</a>
                                                    @if(($kg['jenis_surat_tugas_default'] ?? '') !== \App\Supports\Constants::NON_SPPD && ! preg_match('/\binda\b/i', (string) ($kg['nama'] ?? '')))
                                                        @php
                                                            $kgIndaUrl = url('/a/kegiatans/create?'.http_build_query(array_filter([
                                                                'kegiatan_manmit_id' => $this->record->id,
                                                                'has_translok' => 0,
                                                                'nama' => 'INDA '.$kg['nama'],
                                                                'jenis_surat_tugas_default' => \App\Supports\Constants::NON_SPPD,
                                                                'tgl_awal_perjadin' => $kg['tgl_awal_perjadin'] ?? null,
                                                                'tgl_akhir_perjadin' => $kg['tgl_akhir_perjadin'] ?? null,
                                                            ], static fn ($v): bool => $v !== null && $v !== '')));
                                                        @endphp
                                                        <a href="{{ $kgIndaUrl }}" class="font-medium text-indigo-700 hover:underline dark:text-indigo-300">+ INDA</a>
                                                    @endif
                                                @endif
                                                <a href="{{ $kg['ak_url'] }}" target="_blank" class="text-gray-700 hover:underline dark:text-gray-300">AK</a>
                                                <a href="{{ $kg['nominatif_url'] }}" target="_blank" class="text-emerald-700 hover:underline dark:text-emerald-400">Nominatif</a>
                                                <a href="{{ $kg['kuitansi_url'] }}" target="_blank" class="text-amber-700 hover:underline dark:text-amber-400">Kuitansi</a>
                                                <a href="{{ $kg['ajukan_fp_url'] }}" class="font-medium text-indigo-600 hover:underline dark:text-indigo-400">Ajukan FP</a>
                                                <button type="button" wire:click="mountAction('lepasSubKegiatan', { kegiatan_id: @js((string) $kg['id']) })" class="text-gray-500 hover:text-amber-700 hover:underline dark:text-gray-400 dark:hover:text-amber-400">Lepas</button>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    @endif
                </div>
            </div>

            {{-- FASE 2 · SAAT KEGIATAN --}}
            <div class="border-b border-gray-200 dark:border-gray-800">
                <div class="flex items-center justify-between gap-3 border-b border-gray-100 bg-gray-50/60 px-5 py-3 dark:border-gray-800 dark:bg-gray-950/30">
                    <div>
                        <h2 class="text-sm font-semibold text-gray-900 dark:text-white">Fase 2 · Saat Kegiatan</h2>
                        <p class="text-xs text-gray-500">Pantau pelaksanaan lapangan &amp; pengumpulan laporan ST.</p>
                    </div>
                    <span class="shrink-0 rounded-full px-2.5 py-0.5 text-xs font-medium {{ $badgeClass($saatStatus) }}">
                        {{ $badgeLabel($saatStatus, 'Menunggu ST') }}
                    </span>
                </div>
                <div class="flex flex-col gap-2 px-5 py-3.5 sm:flex-row sm:items-center sm:justify-between">
                    <div class="text-xs text-gray-600 dark:text-gray-400">
                        @if($totalSt > 0)
                            <span class="font-medium text-gray-900 dark:text-white tabular-nums">{{ $totalSt }} ST terbit</span>
                            &middot; {{ $stKumpul }} dikumpulkan &middot; {{ $stCair }} dicairkan.
                        @else
                            Belum ada ST terbit. Selesaikan pembuatan sub-kegiatan di Fase 1 agar progres lapangan tampil di sini.
                        @endif
                    </div>
                    @if(! empty($subKegiatans))
                        <a href="{{ $subKegiatans[0]['edit_url'] }}" class="shrink-0 text-xs font-medium text-primary-600 hover:underline dark:text-primary-400">
                            Kelola ST &amp; Laporan &rarr;
                        </a>
                    @endif
                </div>
            </div>

            {{-- FASE 3 · PASCA-KEGIATAN & PENCAIRAN --}}
            <div>
                <div class="flex items-center justify-between gap-3 border-b border-gray-100 bg-gray-50/60 px-5 py-3 dark:border-gray-800 dark:bg-gray-950/30">
                    <div>
                        <h2 class="text-sm font-semibold text-gray-900 dark:text-white">Fase 3 · Pasca-Kegiatan &amp; Pencairan</h2>
                        <p class="text-xs text-gray-500">BAST mitra, unggah PDF FP BOS, verifikasi PPSPM, dan pencairan Bendahara.</p>
                    </div>
                    <span class="shrink-0 rounded-full px-2.5 py-0.5 text-xs font-medium {{ $badgeClass($pascaStatus) }}">
                        {{ $badgeLabel($pascaStatus) }}
                    </span>
                </div>

                <div class="divide-y divide-gray-100 dark:divide-gray-800">
                    @if($profile['has_mitra'] && ! empty($bastLinks))
                        <div class="flex flex-col gap-3 px-5 py-3.5 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <div class="text-sm font-semibold text-gray-900 dark:text-white">BAST Penyelesaian Pekerjaan Mitra</div>
                                <p class="mt-0.5 text-xs text-gray-600 dark:text-gray-400">Cetak setelah mitra menyerahkan dokumen/pekerjaan, sebelum pengajuan FP honor.</p>
                            </div>
                            <div class="flex shrink-0 flex-wrap gap-2">
                                @foreach(array_slice($bastLinks, 0, 3) as $bl)
                                    <a href="{{ $bl['url'] }}" target="_blank" class="inline-flex min-h-[34px] items-center rounded-md border border-gray-200 px-3 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-gray-800">
                                        {{ $bl['label'] }}
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    @if($showKonsumsiFlow)
                        @php
                            $konsumsiCairCount = count(array_filter($konsumsiBarangFps, static fn (array $fp): bool => ($fp['bucket'] ?? '') === 'cair'));
                            $firstKonsumsiFp = $konsumsiBarangFps[0] ?? null;
                            $firstPelatihanKeg = $pelatihanKegs[0] ?? null;
                            $hasUndanganSource = $firstPelatihanKeg !== null;
                            $konsumsiStatus = ($konsumsiCairCount > 0 && $konsumsiCairCount === count($konsumsiBarangFps))
                                ? 'done'
                                : (! empty($konsumsiBarangFps) ? 'active' : 'pending');
                        @endphp
                        <div class="px-5 py-4">
                            <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                                <div class="flex gap-3">
                                    <span class="mt-0.5 inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-xs font-semibold {{ $stepDot($konsumsiStatus) }}">
                                        @if($konsumsiStatus === 'done') ✓ @else K @endif
                                    </span>
                                    <div>
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="text-sm font-semibold text-gray-900 dark:text-white">Pencairan Konsumsi Pelatihan / Briefing &amp; Belanja Bahan</span>
                                            <span class="rounded bg-gray-100 px-1.5 py-0.5 font-mono text-[11px] font-medium text-gray-700 tabular-nums dark:bg-gray-800 dark:text-gray-300">521211&ndash;521811</span>
                                            @if(! empty($konsumsiBarangFps))
                                                <span class="rounded px-1.5 py-0.5 text-[11px] font-medium tabular-nums {{ $konsumsiStatus === 'done' ? 'bg-emerald-50 text-emerald-700 ring-1 ring-inset ring-emerald-600/20 dark:bg-emerald-950/40 dark:text-emerald-300' : 'bg-sky-50 text-sky-700 ring-1 ring-inset ring-sky-600/20 dark:bg-sky-950/40 dark:text-sky-300' }}">
                                                    {{ count($konsumsiBarangFps) }} FP{{ $konsumsiCairCount > 0 ? " · {$konsumsiCairCount} cair" : '' }}
                                                </span>
                                            @endif
                                        </div>
                                        <p class="mt-0.5 text-xs text-gray-600 dark:text-gray-400">
                                            Tidak wajib ST (cukup bila ada translok peserta/panitia). Siapkan 3 kelompok berkas SPJ berikut sebelum pencairan.
                                        </p>
                                    </div>
                                </div>
                                <div class="flex shrink-0 flex-wrap items-center gap-2 pl-9 sm:pl-0">
                                    <a
                                        href="{{ $ajukanKonsumsiUrl }}"
                                        class="inline-flex min-h-[34px] items-center rounded-md border border-gray-300 bg-white px-3 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200 dark:hover:bg-gray-700"
                                    >
                                        + Ajukan FP Konsumsi
                                    </a>
                                </div>
                            </div>

                            <div class="mt-3 divide-y divide-gray-100 border-t border-gray-100 dark:divide-gray-800 dark:border-gray-800 sm:ml-9">
                                <div class="flex flex-col gap-1.5 py-2.5 sm:flex-row sm:items-center sm:justify-between">
                                    <div class="flex items-start gap-2.5 text-xs">
                                        <span class="mt-0.5 inline-flex h-4 w-4 shrink-0 items-center justify-center rounded-full text-[10px] font-semibold {{ $hasUndanganSource ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300' : 'bg-gray-100 text-gray-500 dark:bg-gray-800 dark:text-gray-400' }}">
                                            @if($hasUndanganSource) ✓ @else 1 @endif
                                        </span>
                                        <div>
                                            <span class="font-medium text-gray-900 dark:text-white">Surat Undangan</span>
                                            <span class="text-gray-500 dark:text-gray-400">
                                                @if($hasUndanganSource)
                                                    &middot; Siap dicetak dari {{ $firstPelatihanKeg['nama'] }}.
                                                @else
                                                    &middot; Buat sub-kegiatan pelatihan di Fase 1 atau unggah undangan ke GDrive.
                                                @endif
                                            </span>
                                        </div>
                                    </div>
                                    @if($hasUndanganSource)
                                        <a
                                            href="{{ route('keuangan.undangan.kegiatan', ['kegiatan' => $firstPelatihanKeg['id']]) }}"
                                            target="_blank"
                                            class="shrink-0 pl-6 text-xs font-medium text-sky-700 hover:underline dark:text-sky-400 sm:pl-0"
                                        >
                                            Cetak Undangan &rarr;
                                        </a>
                                    @endif
                                </div>

                                <div class="flex flex-col gap-1.5 py-2.5 sm:flex-row sm:items-center sm:justify-between">
                                    <div class="flex items-start gap-2.5 text-xs">
                                        <span class="mt-0.5 inline-flex h-4 w-4 shrink-0 items-center justify-center rounded-full bg-gray-100 text-[10px] font-semibold text-gray-500 dark:bg-gray-800 dark:text-gray-400">2</span>
                                        <div>
                                            <span class="font-medium text-gray-900 dark:text-white">Daftar Hadir Asli, Notulensi &amp; Foto Konsumsi</span>
                                            <span class="text-gray-500 dark:text-gray-400">&middot; Arsip PDF di Google Drive (tanpa wajib ST).</span>
                                        </div>
                                    </div>
                                    @if(! empty($firstKonsumsiFp['gdrive_url']))
                                        <a
                                            href="{{ $firstKonsumsiFp['gdrive_url'] }}"
                                            target="_blank"
                                            class="shrink-0 pl-6 text-xs font-medium text-primary-600 hover:underline dark:text-primary-400 sm:pl-0"
                                        >
                                            Buka Folder GDrive &rarr;
                                        </a>
                                    @endif
                                </div>

                                <div class="flex flex-col gap-1.5 py-2.5 sm:flex-row sm:items-center sm:justify-between">
                                    <div class="flex items-start gap-2.5 text-xs">
                                        <span class="mt-0.5 inline-flex h-4 w-4 shrink-0 items-center justify-center rounded-full text-[10px] font-semibold {{ $firstKonsumsiFp !== null ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300' : 'bg-gray-100 text-gray-500 dark:bg-gray-800 dark:text-gray-400' }}">
                                            @if($firstKonsumsiFp !== null) ✓ @else 3 @endif
                                        </span>
                                        <div>
                                            <span class="font-medium text-gray-900 dark:text-white">Kuitansi Rekanan/Katering + KTP/NPWP &amp; Pajak/SSP</span>
                                            <span class="text-gray-500 dark:text-gray-400">
                                                &middot; Default bruto; cek tarif PPh 23 / PPN &amp; NTPN bersama Bendahara sebelum setor.
                                            </span>
                                        </div>
                                    </div>
                                    @if($firstKonsumsiFp !== null)
                                        <button
                                            type="button"
                                            wire:click="mountAction('cetakKuitansiFp', { pengajuan_id: {{ $firstKonsumsiFp['id'] }} })"
                                            class="shrink-0 pl-6 text-left text-xs font-medium text-amber-700 hover:underline dark:text-amber-400 sm:pl-0 sm:text-right"
                                        >
                                            Cetak Kuitansi FP {{ $firstKonsumsiFp['nomor_fp'] }} &rarr;
                                        </button>
                                    @else
                                        <a
                                            href="{{ $ajukanKonsumsiUrl }}"
                                            class="shrink-0 pl-6 text-xs font-medium text-primary-600 hover:underline dark:text-primary-400 sm:pl-0"
                                        >
                                            Ajukan FP Konsumsi &rarr;
                                        </a>
                                    @endif
                                </div>
                            </div>
                        </div>
                    @endif

                    {{-- Pengajuan FP BOS & Pembayaran --}}
                    <div class="px-5 py-4">
                        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                            <div class="flex gap-3">
                                <span class="mt-0.5 inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-xs font-semibold {{ $stepDot($totalPengajuan > 0 ? 'done' : 'pending') }}">
                                    @if($totalPengajuan > 0) ✓ @else 4 @endif
                                </span>
                                <div>
                                    <div class="text-sm font-semibold text-gray-900 dark:text-white">Pengajuan Pembayaran (Unggah PDF FP BOS)</div>
                                    <p class="mt-0.5 text-xs text-gray-600 dark:text-gray-400">
                                        @if($totalPengajuan > 0)
                                            {{ $totalPengajuan }} pengajuan FP bertaut senilai Rp {{ number_format($summary['total_nominal'] ?? 0, 0, ',', '.') }}.
                                        @else
                                            Belum ada pengajuan tertaut. Unggah 1 PDF FP BOS agar No. FP, Detail FA, Uraian &amp; Nominal terisi otomatis.
                                        @endif
                                    </p>
                                </div>
                            </div>
                            <div class="flex shrink-0 flex-wrap gap-2 pl-9 sm:pl-0">
                                <a
                                    href="{{ $links['ajukan_fp'] ?? '#' }}"
                                    class="inline-flex min-h-[34px] items-center rounded-md px-3 py-1.5 text-xs font-medium {{ $primaryKey === 'fp_bos' ? 'bg-primary-600 text-white hover:bg-primary-700' : 'border border-gray-300 bg-white text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200' }}"
                                >
                                    Unggah PDF FP BOS
                                </a>
                            </div>
                        </div>

                        {{-- Tabel hanya dirender ketika sudah ada pengajuan (Calm Data Density) --}}
                        @if(! empty($cases))
                            <div class="mt-4 overflow-x-auto sm:ml-9">
                                <table class="w-full text-left text-xs">
                                    <thead class="border-b border-gray-200 font-medium text-gray-500 dark:border-gray-800">
                                        <tr>
                                            <th class="py-2 pr-3">Jenis Belanja</th>
                                            <th class="px-2 py-2 text-right">Total</th>
                                            <th class="px-2 py-2 text-right">Nilai (Rp)</th>
                                            <th class="px-2 py-2 text-center">Perbaikan</th>
                                            <th class="px-2 py-2 text-center">PPSPM</th>
                                            <th class="px-2 py-2 text-center">Siap Cair</th>
                                            <th class="px-2 py-2 text-center">Cair</th>
                                            <th class="py-2 pl-2 text-right">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                                        @foreach($cases as $case)
                                            <tr>
                                                <td class="py-2 pr-3 font-medium text-gray-900 dark:text-white">{{ $case['nama'] }}</td>
                                                <td class="px-2 py-2 text-right tabular-nums">{{ $case['total'] }}</td>
                                                <td class="px-2 py-2 text-right tabular-nums">{{ number_format($case['nominal'], 0, ',', '.') }}</td>
                                                <td class="px-2 py-2 text-center tabular-nums">{{ $case['pengaju'] }}</td>
                                                <td class="px-2 py-2 text-center font-medium tabular-nums text-amber-600">{{ $case['ppspm'] }}</td>
                                                <td class="px-2 py-2 text-center font-medium tabular-nums text-blue-600">{{ $case['bendahara'] }}</td>
                                                <td class="px-2 py-2 text-center font-medium tabular-nums text-emerald-600">{{ $case['cair'] }}</td>
                                                <td class="py-2 pl-2 text-right">
                                                    <a href="{{ $case['ajukan_url'] }}" class="font-medium text-primary-600 hover:underline dark:text-primary-400">Ajukan</a>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif

                        @if(! empty($pengajuansList))
                            <div class="mt-4 overflow-x-auto border-t border-gray-100 pt-3 dark:border-gray-800 sm:ml-9">
                                <div class="mb-2 text-xs font-medium text-gray-600 dark:text-gray-300">Dokumen per FP BOS ({{ count($pengajuansList) }} FP)</div>
                                <table class="w-full text-left text-xs">
                                    <thead class="border-b border-gray-200 font-medium text-gray-500 dark:border-gray-800">
                                        <tr>
                                            <th class="py-2 pr-2">No. FP / FA</th>
                                            <th class="px-2 py-2">Uraian</th>
                                            <th class="px-2 py-2 text-right">Nilai (Rp)</th>
                                            <th class="px-2 py-2 text-center">Isi FP</th>
                                            <th class="px-2 py-2 text-center">Status</th>
                                            <th class="py-2 pl-2 text-right">Cetak / Kelola</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                                        @foreach($pengajuansList as $fp)
                                            <tr>
                                                <td class="py-2 pr-2 whitespace-nowrap">
                                                    <div class="font-medium text-gray-900 dark:text-white">FP {{ $fp['nomor_fp'] }}</div>
                                                    <div class="text-[11px] text-gray-500">FA {{ $fp['nomor_fa'] }}</div>
                                                </td>
                                                <td class="px-2 py-2 text-gray-700 dark:text-gray-300">{{ $fp['uraian'] }}</td>
                                                <td class="px-2 py-2 text-right font-medium tabular-nums">{{ number_format($fp['nominal'], 0, ',', '.') }}</td>
                                                <td class="px-2 py-2 text-center tabular-nums">
                                                    <div class="inline-flex flex-col items-center gap-0.5">
                                                        @if(($fp['alokasi_honors_count'] ?? 0) > 0)
                                                            <span class="rounded bg-indigo-50 px-1.5 py-0.5 text-[11px] font-medium text-indigo-700 dark:bg-indigo-950/40 dark:text-indigo-300">{{ $fp['alokasi_honors_count'] }} Mitra</span>
                                                        @endif
                                                        @if(($fp['penugasans_count'] ?? 0) > 0)
                                                            <span class="rounded bg-gray-100 px-1.5 py-0.5 text-[11px] font-medium text-gray-700 dark:bg-gray-800 dark:text-gray-300">{{ $fp['penugasans_count'] }} ST</span>
                                                        @endif
                                                        @if(($fp['alokasi_honors_count'] ?? 0) === 0 && ($fp['penugasans_count'] ?? 0) === 0)
                                                            <span class="text-gray-400">-</span>
                                                        @endif
                                                        @if($fp['reconciliation_delta'] !== null)
                                                            @if(abs((float) $fp['reconciliation_delta']) < 1.0)
                                                                <span class="text-[10px] font-medium text-emerald-700 dark:text-emerald-400">✓ Cocok</span>
                                                            @else
                                                                <span class="text-[10px] font-medium text-amber-700 dark:text-amber-400">Selisih {{ number_format(abs((float) $fp['reconciliation_delta']), 0, ',', '.') }}</span>
                                                            @endif
                                                        @endif
                                                    </div>
                                                </td>
                                                <td class="px-2 py-2 text-center whitespace-nowrap">
                                                    <span class="rounded-full px-2 py-0.5 text-[11px] font-medium {{ $fp['bucket'] === 'cair' ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300' : ($fp['bucket'] === 'bendahara' ? 'bg-blue-50 text-blue-700 dark:bg-blue-950/40 dark:text-blue-300' : ($fp['bucket'] === 'ppspm' ? 'bg-amber-50 text-amber-800 dark:bg-amber-950/40 dark:text-amber-300' : 'bg-rose-50 text-rose-700 dark:bg-rose-950/40 dark:text-rose-300')) }}">
                                                        {{ $fp['status_label'] }}
                                                    </span>
                                                </td>
                                                <td class="py-2 pl-2 text-right whitespace-nowrap">
                                                    <div class="inline-flex flex-wrap justify-end gap-2.5">
                                                        <button type="button" wire:click="mountAction('kelolaBatchFp', { pengajuan_id: {{ $fp['id'] }} })" class="font-medium text-indigo-600 hover:underline dark:text-indigo-400">Pilih Penerima</button>
                                                        <a href="{{ $fp['ak_url'] }}" target="_blank" class="text-gray-700 hover:underline dark:text-gray-300">AK</a>
                                                        <a href="{{ $fp['nominatif_pdf_url'] }}" target="_blank" class="text-emerald-700 hover:underline dark:text-emerald-400">Nominatif</a>
                                                        <button type="button" wire:click="mountAction('cetakKuitansiFp', { pengajuan_id: {{ $fp['id'] }} })" class="text-amber-700 hover:underline dark:text-amber-400">Kuitansi</button>
                                                        @if(! empty($fp['gdrive_url']))
                                                            <a href="{{ $fp['gdrive_url'] }}" target="_blank" class="text-primary-600 hover:underline dark:text-primary-400">GDrive</a>
                                                        @endif
                                                        @if(($fp['bucket'] ?? '') !== 'cair')
                                                            <button type="button" wire:click="mountAction('lepasPengajuan', { pengajuan_id: {{ $fp['id'] }} })" class="text-gray-500 hover:text-amber-700 hover:underline dark:text-gray-400 dark:hover:text-amber-400">Lepas</button>
                                                        @endif
                                                    </div>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </div>

                    {{-- Verifikasi PPSPM & Cair Bendahara --}}
                    <div class="flex flex-col gap-3 px-5 py-3.5 sm:flex-row sm:items-center sm:justify-between">
                        <div class="flex gap-3">
                            <span class="mt-0.5 inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-xs font-semibold {{ $stepDot(($totalPengajuan > 0 && $cairCount === $totalPengajuan) ? 'done' : (($ppspmCount > 0 || $bendaharaCount > 0 || $revisiCount > 0) ? 'active' : 'pending')) }}">
                                @if($totalPengajuan > 0 && $cairCount === $totalPengajuan) ✓ @else 5 @endif
                            </span>
                            <div>
                                <div class="text-sm font-semibold text-gray-900 dark:text-white">Verifikasi PPSPM &amp; Cair Bendahara</div>
                                <p class="mt-0.5 text-xs text-gray-600 dark:text-gray-400">
                                    @if($totalPengajuan > 0)
                                        {{ $revisiCount }} perbaikan &middot; {{ $ppspmCount }} PPSPM &middot; {{ $bendaharaCount }} siap cair &middot; {{ $cairCount }} cair.
                                    @else
                                        Menunggu pengajuan FP BOS masuk ke gerbang PPSPM lalu cair massal Bendahara.
                                    @endif
                                </p>
                            </div>
                        </div>
                        <a
                            href="{{ $bendaharaCount > 0 ? $links['tab_bendahara'] : ($ppspmCount > 0 ? $links['tab_ppspm'] : $links['tab_selesai']) }}"
                            class="shrink-0 pl-9 text-xs font-medium text-primary-600 hover:underline dark:text-primary-400 sm:pl-0"
                        >
                            {{ $bendaharaCount > 0 ? 'Buka Tab Bendahara →' : ($ppspmCount > 0 ? 'Buka Tab PPSPM →' : 'Buka Daftar Pengajuan →') }}
                        </a>
                    </div>
                </div>
            </div>
        </div>

        {{-- Arsip Sekunder (Default Collapsed — Progressive Disclosure) --}}
        @if(! empty($agendaSurats))
            <x-filament::section heading="Agenda Nomor Surat & SK KPA ({{ count($agendaSurats) }})" collapsible collapsed>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="border-b border-gray-200 font-medium text-gray-500 dark:border-gray-800">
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
                            @foreach($agendaSurats as $sr)
                                <tr>
                                    <td class="py-2 pr-3 whitespace-nowrap">
                                        <div class="font-mono font-semibold text-gray-900 dark:text-white">{{ $sr['nomor'] }}</div>
                                        @if((int) ($sr['perubahan_ke'] ?? 0) > 0)
                                            <div class="text-[11px] text-amber-700 dark:text-amber-300">Perubahan ke-{{ $sr['perubahan_ke'] }}@if(! empty($sr['parent_nomor'])) dari {{ $sr['parent_nomor'] }}@endif</div>
                                        @endif
                                    </td>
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

        @if($kakRevisionsCount > 0)
            <x-filament::section heading="Riwayat Revisi KAK ({{ $kakRevisionsCount }} versi arsip)" collapsible collapsed>
                <div class="divide-y divide-gray-100 text-xs dark:divide-gray-800">
                    @foreach($kakRevisions as $rev)
                        <div class="flex flex-wrap items-center justify-between gap-2 py-2">
                            <div>
                                <span class="font-medium text-gray-900 dark:text-white">Versi {{ $rev['version'] }}</span>
                                <span class="text-gray-500">&middot; {{ $rev['reason'] }} &middot; POK per {{ $rev['as_of'] }}</span>
                            </div>
                            <div class="flex items-center gap-3 tabular-nums text-gray-600 dark:text-gray-300">
                                <span>Rp {{ number_format($rev['total_pagu'], 0, ',', '.') }} &middot; Diarsipkan {{ $rev['created_at'] }}</span>
                                <button
                                    type="button"
                                    wire:click="mountAction('pulihkanKak', { revision_id: {{ $rev['id'] }} })"
                                    class="font-medium text-primary-600 hover:underline dark:text-primary-400"
                                >
                                    Pulihkan
                                </button>
                            </div>
                        </div>
                    @endforeach
                </div>
            </x-filament::section>
        @endif
    </div>
</x-filament-panels::page>
