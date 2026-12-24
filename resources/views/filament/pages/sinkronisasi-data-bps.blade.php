<x-filament-panels::page>
    @php
        $summary = $this->summary;
        $counts = $summary['counts'];
        $satker = $summary['satker'];
        $latest = $summary['latest_run'];
        $pokSummary = $this->pokSummary;
        $pokSnap = $this->pokSnapshot;
    @endphp

    <div class="space-y-5">
        {{-- Intro Ringkas + Navigasi Tab Terpadu --}}
        <div class="rounded-xl border border-teal-200 bg-teal-50 p-5 text-sm text-teal-950 dark:border-teal-800 dark:bg-teal-950/40 dark:text-teal-100">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div class="max-w-2xl">
                    <h2 class="text-base font-semibold">Satu tempat untuk memperbarui data dari sistem internal BPS</h2>
                    <p class="mt-1 text-teal-900/80 dark:text-teal-100/80">
                        Tarik daftar kegiatan dari <strong>Manajemen Mitra</strong> dan snapshot anggaran <strong>POK Backoffice</strong> langsung lewat satu ekstensi Chrome (<strong>Dokter-V BPS Sync</strong>) saat VPN aktif — tanpa input manual.
                    </p>
                </div>
                <div class="flex flex-wrap gap-2 text-xs">
                    <span class="rounded-lg bg-white/80 px-3 py-1.5 dark:bg-black/25">
                        <span class="opacity-70">Manmit:</span>
                        <strong>{{ $latest && !empty($latest['finished_at']) ? \Illuminate\Support\Carbon::parse($latest['finished_at'])->diffForHumans() : 'belum' }}</strong>
                    </span>
                    <span class="rounded-lg bg-white/80 px-3 py-1.5 dark:bg-black/25">
                        <span class="opacity-70">POK:</span>
                        <strong>{{ $pokSnap?->synced_at ? $pokSnap->synced_at->diffForHumans() : 'belum' }}</strong>
                    </span>
                </div>
            </div>
        </div>

        {{-- Tabs --}}
        <div class="flex flex-wrap gap-2 border-b border-gray-200 pb-2 dark:border-gray-700">
            <button type="button" wire:click="setTab('manmit')"
                class="rounded-lg px-4 py-2 text-sm font-semibold transition {{ $activeTab === 'manmit' ? 'bg-teal-600 text-white' : 'bg-white text-gray-700 hover:bg-gray-100 dark:bg-gray-900 dark:text-gray-200 dark:hover:bg-gray-800' }}">
                Manajemen Mitra
                <span class="ml-1 rounded-full px-1.5 py-0.5 text-[11px] {{ $activeTab === 'manmit' ? 'bg-white/20 text-white' : 'bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-300' }}">{{ $counts['total_manmit_kegiatans'] }}</span>
            </button>
            <button type="button" wire:click="setTab('pok')"
                class="rounded-lg px-4 py-2 text-sm font-semibold transition {{ $activeTab === 'pok' ? 'bg-teal-600 text-white' : 'bg-white text-gray-700 hover:bg-gray-100 dark:bg-gray-900 dark:text-gray-200 dark:hover:bg-gray-800' }}">
                POK Backoffice
                <span class="ml-1 rounded-full px-1.5 py-0.5 text-[11px] {{ $activeTab === 'pok' ? 'bg-white/20 text-white' : 'bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-300' }}">{{ $pokSnap?->items_count ?? 0 }}</span>
            </button>
            <button type="button" wire:click="setTab('setup')"
                class="rounded-lg px-4 py-2 text-sm font-semibold transition {{ $activeTab === 'setup' ? 'bg-teal-600 text-white' : 'bg-white text-gray-700 hover:bg-gray-100 dark:bg-gray-900 dark:text-gray-200 dark:hover:bg-gray-800' }}">
                Setup Ekstensi
            </button>
        </div>

        {{-- ================= TAB 1: MANAJEMEN MITRA ================= --}}
        @if($activeTab === 'manmit')
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
                    <div class="text-xs text-gray-500 dark:text-gray-400">Kegiatan Mirror Manmit</div>
                    <div class="mt-1 text-2xl font-bold text-gray-900 dark:text-white">{{ $counts['total_manmit_kegiatans'] }}</div>
                    <div class="mt-1 text-xs text-gray-500 dark:text-gray-400">Baru: {{ $counts['new_unlinked'] }} · Legacy terlindungi: {{ $counts['legacy_protected'] }}</div>
                </div>
                <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
                    <div class="text-xs text-gray-500 dark:text-gray-400">Sudah Terhubung</div>
                    <div class="mt-1 text-2xl font-bold text-teal-600 dark:text-teal-400">{{ $counts['linked_manual'] + $counts['created_new'] }}</div>
                    <div class="mt-1 text-xs text-gray-500 dark:text-gray-400">Manual: {{ $counts['linked_manual'] }} · Baru dari Manmit: {{ $counts['created_new'] }}</div>
                </div>
                <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
                    <div class="text-xs text-gray-500 dark:text-gray-400">Peserta Diterima (Manmit)</div>
                    <div class="mt-1 text-2xl font-bold text-gray-900 dark:text-white">{{ $counts['pesertas_diterima'] }}</div>
                    <div class="mt-1 text-xs text-gray-500 dark:text-gray-400">Sudah dialokasikan honor: {{ $counts['pesertas_diterima_dialokasikan'] }}</div>
                </div>
                <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 dark:border-amber-800 dark:bg-amber-950/30">
                    <div class="flex items-center gap-1.5 text-xs text-amber-700 dark:text-amber-300">
                        <span>Diterima tapi Belum Dialokasikan</span>
                        <span class="relative inline-flex" x-data="{ open: false }" @click.outside="open = false">
                            <button type="button" @click="open = !open" aria-label="Penjelasan Diterima tapi Belum Dialokasikan"
                                class="inline-flex h-4 w-4 items-center justify-center rounded-full border border-amber-500/60 text-[10px] font-bold leading-none text-amber-700 hover:bg-amber-100 dark:border-amber-400/60 dark:text-amber-300 dark:hover:bg-amber-900/50">?</button>
                            <span x-show="open" x-cloak
                                class="absolute right-0 top-6 z-30 w-64 rounded-lg border border-gray-200 bg-white p-2.5 text-left text-[11px] font-normal leading-relaxed text-gray-700 shadow-lg dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200">
                                Mitra berstatus <strong>Diterima</strong> di Manmit belum tentu mendapat alokasi honor di Dokter-V (bisa cadangan, beda tahap, atau belum diinput). Angka ini hanya pengingat, tidak membuat alokasi otomatis.
                            </span>
                        </span>
                    </div>
                    <div class="mt-1 text-2xl font-bold text-amber-700 dark:text-amber-300">{{ $counts['pesertas_diterima_belum_dialokasikan'] }}</div>
                    <div class="mt-1 text-xs text-amber-700/80 dark:text-amber-300/80">Indikator saja — bukan error</div>
                </div>
            </div>

            @if($selectedPesertaReport)
                <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-900">
                    <div class="flex items-center justify-between gap-4">
                        <div>
                            <h3 class="text-base font-semibold text-gray-900 dark:text-white">
                                Status Peserta vs Alokasi Honor: {{ $selectedPesertaReport['manmit_kegiatan']['kd_survei'] }} — {{ $selectedPesertaReport['manmit_kegiatan']['nama_kegiatan'] }}
                            </h3>
                            <p class="text-xs text-gray-500 dark:text-gray-400">
                                Diterima: {{ $selectedPesertaReport['summary']['diterima_count'] }} ·
                                Dialokasikan: {{ $selectedPesertaReport['summary']['dialokasikan_count'] }} ·
                                Belum dialokasikan: {{ $selectedPesertaReport['summary']['diterima_belum_dialokasikan_count'] }} ·
                                Mitra belum cocok: {{ $selectedPesertaReport['summary']['belum_terdaftar_mitra_count'] }}
                            </p>
                        </div>
                        <button type="button" wire:click="closePesertaReport" class="rounded border border-gray-300 px-3 py-1 text-xs hover:bg-gray-50 dark:border-gray-600 dark:hover:bg-gray-800">Tutup</button>
                    </div>
                    <div class="mt-3 overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200 text-xs dark:divide-gray-700">
                            <thead>
                                <tr class="text-left text-gray-500 dark:text-gray-400">
                                    <th class="py-2 pr-3">Nama Mitra</th>
                                    <th class="py-2 pr-3">Sobat ID</th>
                                    <th class="py-2 pr-3">Posisi</th>
                                    <th class="py-2 pr-3">Status Manmit</th>
                                    <th class="py-2 pr-3">Status Honor Dokter-V</th>
                                    <th class="py-2 text-right">Total Honor</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                                @forelse($selectedPesertaReport['pesertas'] as $p)
                                    <tr>
                                        <td class="py-2 pr-3 font-medium text-gray-900 dark:text-white">{{ $p['nama_lengkap'] }}</td>
                                        <td class="py-2 pr-3 font-mono">{{ $p['sobat_id'] ?? '-' }}</td>
                                        <td class="py-2 pr-3">{{ $p['nama_pos'] ?? '-' }}</td>
                                        <td class="py-2 pr-3">{{ $p['ket_status'] ?? '-' }}</td>
                                        <td class="py-2 pr-3">
                                            @if($p['status_honor'] === 'dialokasikan')
                                                <span class="rounded bg-teal-100 px-2 py-0.5 text-teal-800 dark:bg-teal-900/50 dark:text-teal-200">Sudah Dialokasikan</span>
                                            @elseif($p['status_honor'] === 'diterima_belum_dialokasikan')
                                                <span class="rounded bg-amber-100 px-2 py-0.5 text-amber-800 dark:bg-amber-900/50 dark:text-amber-200">Diterima — Belum Dialokasikan</span>
                                            @elseif($p['status_honor'] === 'belum_terdaftar_mitra')
                                                <span class="rounded bg-red-100 px-2 py-0.5 text-red-800 dark:bg-red-900/50 dark:text-red-200">Mitra Belum Ada di Dokter-V</span>
                                            @elseif($p['status_honor'] === 'belum_terhubung_kegiatan')
                                                <span class="rounded bg-gray-100 px-2 py-0.5 text-gray-700 dark:bg-gray-800 dark:text-gray-300">Kegiatan Belum Dihubungkan</span>
                                            @else
                                                <span class="rounded bg-gray-100 px-2 py-0.5 text-gray-600 dark:bg-gray-800 dark:text-gray-400">Lainnya</span>
                                            @endif
                                        </td>
                                        <td class="py-2 text-right font-mono">{{ number_format($p['total_honor'], 0, ',', '.') }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="6" class="py-4 text-center text-gray-500">Belum ada roster peserta tersinkronisasi untuk kegiatan ini.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif

            @php
                $splitGroups = collect($this->splitCreatedGroups)->where('can_consolidate', true);
            @endphp
            @if($this->canManageIntegration() && $splitGroups->isNotEmpty())
                <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-200 bg-amber-50 p-4 text-xs text-amber-950 dark:border-amber-800 dark:bg-amber-950/30 dark:text-amber-100">
                    <div class="max-w-3xl">
                        <div class="font-semibold">{{ $splitGroups->count() }} survei hasil sinkronisasi terpecah per tahap (Pendataan / Pengolahan)</div>
                        <p class="mt-0.5 text-amber-900/80 dark:text-amber-100/80">
                            Belum ada Honor, ST, pengajuan, atau KAK pada record tersebut. Gabungkan agar 1 survei + periode memakai 1 induk <code>KegiatanManmit</code> (seperti pola lama HD26/SHP26/UBINAN26) tanpa menghapus mirror Manmit.
                        </p>
                    </div>
                    <button type="button" wire:click="consolidateSplitCreatedGroups"
                        wire:confirm="Gabungkan {{ $splitGroups->count() }} pasang survei kosong ke masing-masing 1 KegiatanManmit induk? Data mirror Manmit dan record legacy tidak tersentuh."
                        class="rounded-lg bg-amber-600 px-3.5 py-2 text-xs font-semibold text-white hover:bg-amber-700">
                        Gabungkan {{ $splitGroups->count() }} Pasang Tahap
                    </button>
                </div>
            @endif

            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-900">
                <div class="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h3 class="text-base font-semibold text-gray-900 dark:text-white">Daftar Mirror Kegiatan Manmit</h3>
                        <p class="text-[11px] text-gray-500">Menampilkan {{ $this->manmitKegiatans->count() }} dari {{ $counts['total_manmit_kegiatans'] }} total (maks. 250 hasil filter · diurutkan dari tanggal mulai terbaru).</p>
                    </div>
                    <div class="flex flex-wrap items-end gap-2">
                        <input type="text" wire:model.live.debounce.300ms="manmitSearch" placeholder="Cari kode/nama survei..."
                            class="w-56 rounded-lg border border-gray-300 px-3 py-1.5 text-xs dark:border-gray-600 dark:bg-gray-800 dark:text-white" />
                        <select wire:model.live="manmitStatusFilter"
                            class="rounded-lg border border-gray-300 px-2.5 py-1.5 text-xs dark:border-gray-600 dark:bg-gray-800 dark:text-white">
                            <option value="">Semua status</option>
                            @foreach(\App\Models\ManmitKegiatan::statusLabels() as $val => $lbl)
                                <option value="{{ $val }}">{{ $lbl }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="mt-3 overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-xs dark:divide-gray-700">
                        <thead>
                            <tr class="text-left text-gray-500 dark:text-gray-400">
                                <th class="py-2 pr-3">Survei / Tahap</th>
                                <th class="py-2 pr-3">Tanggal Manmit</th>
                                <th class="py-2 pr-3">
                                    <span class="inline-flex items-center gap-1">
                                        <span>Status Mapping</span>
                                        <span class="relative inline-flex" x-data="{ open: false }" @click.outside="open = false">
                                            <button type="button" @click="open = !open" aria-label="Penjelasan Status Mapping"
                                                class="inline-flex h-4 w-4 items-center justify-center rounded-full border border-gray-400 text-[10px] font-bold leading-none text-gray-600 hover:bg-gray-100 dark:border-gray-500 dark:text-gray-300 dark:hover:bg-gray-800">?</button>
                                            <span x-show="open" x-cloak
                                                class="absolute left-0 top-6 z-30 w-72 rounded-lg border border-gray-200 bg-white p-3 text-left text-[11px] font-normal leading-relaxed text-gray-700 shadow-lg dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200">
                                                <span class="block"><strong>Terdeteksi Legacy:</strong> Ada kegiatan lama yang mirip di Dokter-V; tidak ditimpa otomatis.</span>
                                                <span class="mt-1 block"><strong>Baru:</strong> Belum ada padanan kegiatan lama.</span>
                                                <span class="mt-1 block"><strong>Terhubung Manual:</strong> Sudah ditautkan ke kegiatan legacy untuk perbandingan peserta vs honor.</span>
                                                <span class="mt-1 block"><strong>Dibuat Baru:</strong> Record baru dibuat di <code>kegiatan_manmits</code> dari data Manmit.</span>
                                            </span>
                                        </span>
                                    </span>
                                </th>
                                <th class="py-2 pr-3">Peserta</th>
                                <th class="py-2">
                                    <span class="inline-flex items-center gap-1">
                                        <span>Aksi</span>
                                        <span class="relative inline-flex" x-data="{ open: false }" @click.outside="open = false">
                                            <button type="button" @click="open = !open" aria-label="Penjelasan Aksi Mapping"
                                                class="inline-flex h-4 w-4 items-center justify-center rounded-full border border-gray-400 text-[10px] font-bold leading-none text-gray-600 hover:bg-gray-100 dark:border-gray-500 dark:text-gray-300 dark:hover:bg-gray-800">?</button>
                                            <span x-show="open" x-cloak
                                                class="absolute right-0 top-6 z-30 w-72 rounded-lg border border-gray-200 bg-white p-3 text-left text-[11px] font-normal leading-relaxed text-gray-700 shadow-lg dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200">
                                                <span class="block"><strong>Hubungkan ke Legacy:</strong> Hanya menautkan referensi ke kegiatan lama agar roster peserta Manmit bisa dibandingkan dengan alokasi honornya. Record lama <strong>tetap utuh</strong>.</span>
                                                <span class="mt-1 block"><strong>Buat Kegiatan Baru:</strong> Membuat record baru tanpa menyentuh data lama.</span>
                                                <span class="mt-1 block"><strong>Abaikan:</strong> Tidak ditautkan dan tidak dibuatkan record baru.</span>
                                            </span>
                                        </span>
                                    </span>
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            @forelse($this->manmitKegiatans as $item)
                                <tr>
                                    <td class="py-2.5 pr-3 align-top">
                                        <div class="font-semibold text-gray-900 dark:text-white">{{ $item->kd_survei }} <span class="font-normal text-gray-500">(#{{ $item->id_kegiatan }})</span></div>
                                        <div class="text-gray-700 dark:text-gray-300">{{ $item->nama_kegiatan }}</div>
                                        <div class="text-gray-500">{{ $item->nama_survei }}</div>
                                    </td>
                                    <td class="py-2.5 pr-3 align-top whitespace-nowrap">
                                        {{ $item->tgl_mulai?->format('Y-m-d') ?? '-' }} s.d. {{ $item->tgl_selesai?->format('Y-m-d') ?? '-' }}
                                    </td>
                                    <td class="py-2.5 pr-3 align-top">
                                        <div class="font-medium">{{ \App\Models\ManmitKegiatan::statusLabels()[$item->match_status] ?? $item->match_status }}</div>
                                        @if($item->kegiatan_manmit_id)
                                            <div class="font-mono text-teal-700 dark:text-teal-300">→ {{ $item->kegiatan_manmit_id }}</div>
                                        @elseif($item->legacy_candidate_id)
                                            <div class="font-mono text-amber-700 dark:text-amber-300">Kandidat legacy: {{ $item->legacy_candidate_id }}</div>
                                        @endif
                                    </td>
                                    <td class="py-2.5 pr-3 align-top whitespace-nowrap">
                                        <div>{{ $item->diterima_count }} diterima / {{ $item->pesertas_count }} total</div>
                                        @if($item->pesertas_count > 0)
                                            <button type="button" wire:click="viewPesertaReport({{ $item->id }})" class="mt-1 text-teal-600 underline hover:text-teal-800 dark:text-teal-400">
                                                Cek vs Alokasi Honor
                                            </button>
                                        @endif
                                    </td>
                                    <td class="py-2.5 align-top">
                                        @if($this->canManageIntegration() && !$item->kegiatan_manmit_id && $item->match_status !== 'ignored')
                                            <div class="flex flex-wrap gap-1.5">
                                                @if($item->legacy_candidate_id)
                                                    <button type="button" wire:click="linkLegacyCandidate({{ $item->id }})"
                                                        title="Tautkan referensi ke {{ $item->legacy_candidate_id }} untuk cek peserta vs honor tanpa mengubah data lama"
                                                        class="rounded bg-amber-600 px-2 py-1 text-white hover:bg-amber-700">
                                                        Hubungkan ke Legacy
                                                    </button>
                                                @else
                                                    <button type="button" wire:click="createNewFromMirror({{ $item->id }}, false)"
                                                        title="Buat 1 KegiatanManmit per survei + periode (otomatis gabung dengan tahap lain pada periode sama)"
                                                        class="rounded bg-teal-600 px-2 py-1 text-white hover:bg-teal-700">
                                                        Buat / Gabung Induk
                                                    </button>
                                                    <button type="button" wire:click="createNewFromMirror({{ $item->id }}, true)"
                                                        title="Gunakan hanya bila KAK/SK/SPK tahap ini memang dipisah dari tahap lain"
                                                        class="rounded border border-teal-300 px-2 py-1 text-teal-700 hover:bg-teal-50 dark:border-teal-700 dark:text-teal-300 dark:hover:bg-teal-950/40">
                                                        Pisah Tahap
                                                    </button>
                                                @endif
                                                <button type="button" wire:click="ignoreMirror({{ $item->id }})"
                                                    class="rounded border border-gray-300 px-2 py-1 hover:bg-gray-50 dark:border-gray-600 dark:hover:bg-gray-800">
                                                    Abaikan
                                                </button>
                                            </div>
                                        @elseif($this->canManageIntegration() && $item->match_status === \App\Models\ManmitKegiatan::STATUS_LINKED_MANUAL)
                                            <button type="button" wire:click="unlinkMirror({{ $item->id }})"
                                                title="Lepas tautan referensi dari {{ $item->kegiatan_manmit_id }} tanpa menghapus atau mengubah record lama"
                                                class="rounded border border-gray-300 px-2 py-1 text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-800">
                                                Putus Tautan
                                            </button>
                                        @elseif($this->canManageIntegration() && $item->match_status === \App\Models\ManmitKegiatan::STATUS_IGNORED)
                                            <button type="button" wire:click="restoreMirror({{ $item->id }})"
                                                title="Kembalikan status item agar bisa ditindaklanjuti"
                                                class="rounded border border-gray-300 px-2 py-1 text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-800">
                                                Pulihkan
                                            </button>
                                        @else
                                            <span class="text-gray-400">—</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="py-6 text-center text-gray-500">
                                        Belum ada data Manmit. Buka tab <strong>Setup Ekstensi</strong> untuk memasang ekstensi dan mulai sinkronisasi.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-900">
                <h3 class="text-base font-semibold text-gray-900 dark:text-white">Riwayat Sinkronisasi Manmit</h3>
                <div class="mt-3 overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-xs dark:divide-gray-700">
                        <thead>
                            <tr class="text-left text-gray-500 dark:text-gray-400">
                                <th class="py-2 pr-3">Waktu</th>
                                <th class="py-2 pr-3">Mode</th>
                                <th class="py-2 pr-3">Operator / Key</th>
                                <th class="py-2">Ringkasan</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            @forelse($this->recentRuns as $run)
                                <tr>
                                    <td class="py-2 pr-3 whitespace-nowrap">{{ $run->finished_at?->format('Y-m-d H:i:s') ?? $run->created_at?->format('Y-m-d H:i:s') }}</td>
                                    <td class="py-2 pr-3 font-medium uppercase">{{ $run->mode }}</td>
                                    <td class="py-2 pr-3">{{ $run->user?->name ?? $run->apiKey?->name ?? '-' }}</td>
                                    <td class="py-2">
                                        Baru: {{ $run->stats['kegiatan_new'] ?? 0 }},
                                        Update: {{ $run->stats['kegiatan_updated'] ?? 0 }},
                                        Legacy dilindungi: {{ $run->stats['kegiatan_legacy_protected'] ?? 0 }},
                                        @if(($run->stats['kegiatan_grouped_in_dokterv'] ?? 0) > 0)
                                            Digabung ke induk: {{ $run->stats['kegiatan_grouped_in_dokterv'] }},
                                        @endif
                                        Peserta diterima: {{ $run->stats['peserta_diterima'] ?? 0 }}
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="py-4 text-center text-gray-500">Belum ada riwayat run.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        {{-- ================= TAB 2: POK BACKOFFICE ================= --}}
        @if($activeTab === 'pok')
            @if($pokSnap)
                @php
                    $pagu = max((float) $pokSnap->total_pagu, 1);
                    $pctRealisasi = round(((float) $pokSnap->total_realisasi / $pagu) * 100, 1);
                    $pctBooked = round(((float) $pokSnap->total_booked / $pagu) * 100, 1);
                @endphp

                <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-gray-200 bg-white px-4 py-3 text-xs dark:border-gray-700 dark:bg-gray-900">
                    <div>
                        <strong class="text-sm text-gray-900 dark:text-white">{{ $pokSnap->judul ?? 'POK Backoffice TA '.$pokSnap->tahun }}</strong>
                        <span class="ml-2 text-gray-500 dark:text-gray-400">Satker {{ $pokSnap->satker_kode }} · {{ $pokSnap->items_count }} item detail · Snapshot read-only</span>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        @if(count($this->pokAvailableYears) > 1)
                            <select wire:model.live="pokTahunFilter"
                                class="rounded-lg border border-gray-300 px-2.5 py-1 text-xs font-medium dark:border-gray-600 dark:bg-gray-800 dark:text-white">
                                <option value="">TA Terbaru</option>
                                @foreach($this->pokAvailableYears as $yr)
                                    <option value="{{ $yr }}">TA {{ $yr }}</option>
                                @endforeach
                            </select>
                        @endif
                        <div class="rounded bg-gray-100 px-2.5 py-1 text-gray-700 dark:bg-gray-800 dark:text-gray-300">
                            Cut-off: <strong>{{ $pokSnap->as_of_date?->format('Y-m-d') ?? '-' }}</strong> · Disinkronkan {{ $pokSnap->synced_at?->diffForHumans() ?? '-' }}
                        </div>
                    </div>
                </div>

                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                    <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
                        <div class="text-xs text-gray-500 dark:text-gray-400">Pagu Efektif</div>
                        <div class="mt-1 text-lg font-bold text-gray-900 dark:text-white">Rp {{ number_format((float) $pokSnap->total_pagu, 0, ',', '.') }}</div>
                        <div class="mt-1 text-[11px] text-gray-500">Awal: Rp {{ number_format((float) $pokSnap->total_pagu_awal, 0, ',', '.') }}</div>
                    </div>
                    <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
                        <div class="text-xs text-gray-500 dark:text-gray-400">Self Blocking</div>
                        <div class="mt-1 text-lg font-bold text-gray-900 dark:text-white">Rp {{ number_format((float) $pokSnap->total_self_blocking, 0, ',', '.') }}</div>
                    </div>
                    <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 dark:border-amber-800 dark:bg-amber-950/30">
                        <div class="text-xs text-amber-700 dark:text-amber-300">Booked (Dalam Proses)</div>
                        <div class="mt-1 text-lg font-bold text-amber-700 dark:text-amber-300">Rp {{ number_format((float) $pokSnap->total_booked, 0, ',', '.') }}</div>
                        <div class="mt-1 text-[11px] text-amber-700/80">{{ $pctBooked }}% dari pagu</div>
                    </div>
                    <div class="rounded-xl border border-teal-200 bg-teal-50 p-4 dark:border-teal-800 dark:bg-teal-950/30">
                        <div class="text-xs text-teal-700 dark:text-teal-300">Realisasi</div>
                        <div class="mt-1 text-lg font-bold text-teal-700 dark:text-teal-300">Rp {{ number_format((float) $pokSnap->total_realisasi, 0, ',', '.') }}</div>
                        <div class="mt-1 text-[11px] text-teal-700/80">{{ $pctRealisasi }}% dari pagu</div>
                    </div>
                    <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
                        <div class="text-xs text-gray-500 dark:text-gray-400">Sisa Anggaran</div>
                        <div class="mt-1 text-lg font-bold text-gray-900 dark:text-white">Rp {{ number_format((float) $pokSnap->total_sisa, 0, ',', '.') }}</div>
                    </div>
                </div>

                @php
                    $pokDiff = $this->pokRevisionDiff;
                    $pokDiffTotal = ($pokDiff['counts']['new'] ?? 0) + ($pokDiff['counts']['changed'] ?? 0) + ($pokDiff['counts']['removed'] ?? 0);
                @endphp
                @if(!empty($pokDiff['has_previous']) && $pokDiffTotal > 0)
                    <details class="rounded-xl border border-amber-200 bg-amber-50/70 p-4 text-xs text-amber-950 dark:border-amber-800 dark:bg-amber-950/30 dark:text-amber-100">
                        <summary class="cursor-pointer font-semibold">
                            Perubahan vs Snapshot Sebelumnya ({{ $pokDiff['previous_as_of'] ?? '-' }}):
                            <span class="ml-1 font-normal">
                                +{{ $pokDiff['counts']['new'] }} baru ·
                                {{ $pokDiff['counts']['changed'] }} berubah ·
                                -{{ $pokDiff['counts']['removed'] }} hilang/digeser
                            </span>
                        </summary>
                        <div class="mt-3 overflow-x-auto rounded-lg border border-amber-200 bg-white dark:border-amber-900 dark:bg-gray-900">
                            <table class="min-w-full divide-y divide-gray-200 text-xs dark:divide-gray-700">
                                <thead>
                                    <tr class="text-left text-gray-500 dark:text-gray-400">
                                        <th class="px-3 py-2">Jenis</th>
                                        <th class="px-3 py-2">Kode POK &amp; Uraian</th>
                                        <th class="px-3 py-2">Perubahan (Semula → Menjadi)</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                                    @foreach($pokDiff['items'] as $dItem)
                                        <tr>
                                            <td class="px-3 py-2 align-top whitespace-nowrap font-semibold">
                                                @if($dItem['type'] === 'new')
                                                    <span class="text-teal-700 dark:text-teal-300">Baru</span>
                                                @elseif($dItem['type'] === 'removed')
                                                    <span class="text-rose-700 dark:text-rose-300">Hilang</span>
                                                @else
                                                    <span class="text-amber-700 dark:text-amber-300">Berubah</span>
                                                @endif
                                            </td>
                                            <td class="px-3 py-2 align-top">
                                                <div class="font-mono text-[11px] text-gray-600 dark:text-gray-300">{{ $dItem['kode_pok'] }}</div>
                                                <div class="text-gray-900 dark:text-gray-100">{{ $dItem['uraian'] }}</div>
                                            </td>
                                            <td class="px-3 py-2 align-top text-gray-700 dark:text-gray-300">
                                                @foreach($dItem['fields'] as $line)
                                                    <div>{{ $line }}</div>
                                                @endforeach
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                            @if($pokDiffTotal > count($pokDiff['items']))
                                <div class="px-3 py-2 text-[11px] text-gray-500">Menampilkan {{ count($pokDiff['items']) }} dari {{ $pokDiffTotal }} perubahan.</div>
                            @endif
                        </div>
                    </details>
                @endif

                {{-- Filter & Pencarian Item POK --}}
                <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-900">
                    <div class="flex flex-wrap items-end gap-3">
                        <div class="min-w-[220px] flex-1">
                            <label class="mb-1 block text-[11px] font-medium text-gray-500">Cari kode POK / uraian / RO</label>
                            <input type="text" wire:model.live.debounce.300ms="pokSearch" placeholder="cth: 524113, honor petugas, BMA..."
                                class="w-full rounded-lg border border-gray-300 px-3 py-1.5 text-xs dark:border-gray-600 dark:bg-gray-800 dark:text-white" />
                        </div>
                        <div class="w-36">
                            <label class="mb-1 block text-[11px] font-medium text-gray-500">Akun</label>
                            <select wire:model.live="pokAkunFilter"
                                class="w-full rounded-lg border border-gray-300 px-2.5 py-1.5 text-xs dark:border-gray-600 dark:bg-gray-800 dark:text-white">
                                <option value="">Semua akun</option>
                                @foreach($this->pokAkunOptions as $akun)
                                    <option value="{{ $akun }}">{{ $akun }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="w-28">
                            <label class="mb-1 block text-[11px] font-medium text-gray-500">Kode IB</label>
                            <select wire:model.live="pokIbFilter"
                                class="w-full rounded-lg border border-gray-300 px-2.5 py-1.5 text-xs dark:border-gray-600 dark:bg-gray-800 dark:text-white">
                                <option value="">Semua</option>
                                <option value="00">00</option>
                                <option value="9A">9A</option>
                            </select>
                        </div>
                        <label class="inline-flex items-center gap-1.5 pb-1.5 text-xs text-gray-700 dark:text-gray-300">
                            <input type="checkbox" wire:model.live="pokOnlyWithSisa" class="rounded border-gray-300 text-teal-600" />
                            <span>Hanya yang ada sisa</span>
                        </label>
                    </div>

                    <div class="mt-4 overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200 text-xs dark:divide-gray-700">
                            <thead>
                                <tr class="text-left text-gray-500 dark:text-gray-400">
                                    <th class="py-2 pr-3">Kode POK &amp; Uraian</th>
                                    <th class="py-2 pr-3">IB</th>
                                    <th class="py-2 pr-3 whitespace-nowrap">Volume</th>
                                    <th class="py-2 pr-3 text-right">Harga</th>
                                    <th class="py-2 pr-3 text-right">Pagu</th>
                                    <th class="py-2 pr-3 text-right">Booked</th>
                                    <th class="py-2 pr-3 text-right">Realisasi</th>
                                    <th class="py-2 text-right">Sisa</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                                @forelse($this->pokItems as $item)
                                    <tr>
                                        <td class="py-2 pr-3 align-top">
                                            <div class="font-mono text-[11px] text-teal-700 dark:text-teal-300">{{ $item->kode_pok }}</div>
                                            <div class="text-gray-900 dark:text-gray-100">{{ $item->uraian }}</div>
                                        </td>
                                        <td class="py-2 pr-3 align-top font-mono">{{ $item->kode_ib ?? '-' }}</td>
                                        <td class="py-2 pr-3 align-top whitespace-nowrap">{{ $item->volume_label ?? '-' }}</td>
                                        <td class="py-2 pr-3 align-top text-right font-mono">{{ number_format((float) $item->harga_satuan, 0, ',', '.') }}</td>
                                        <td class="py-2 pr-3 align-top text-right font-mono">{{ number_format((float) $item->pagu, 0, ',', '.') }}</td>
                                        <td class="py-2 pr-3 align-top text-right font-mono text-amber-700 dark:text-amber-300">{{ number_format((float) $item->booked, 0, ',', '.') }}</td>
                                        <td class="py-2 pr-3 align-top text-right font-mono text-teal-700 dark:text-teal-300">{{ number_format((float) $item->realisasi, 0, ',', '.') }}</td>
                                        <td class="py-2 align-top text-right font-mono font-semibold">{{ number_format((float) $item->sisa, 0, ',', '.') }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="8" class="py-6 text-center text-gray-500">Tidak ada item POK yang cocok dengan filter.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                        <div class="mt-2 text-[11px] text-gray-500">Menampilkan maksimal 150 baris hasil pencarian. Data bersifat read-only dari Backoffice BPS.</div>
                    </div>
                </div>
            @else
                <div class="rounded-xl border border-gray-200 bg-white p-8 text-center text-sm text-gray-600 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-400">
                    <div class="font-semibold text-gray-900 dark:text-white">Belum ada snapshot POK Backoffice</div>
                    <p class="mt-1">Pasang <strong>Dokter-V BPS Sync</strong> di tab <strong>Setup Ekstensi</strong>, buka <code>backoffice.bps.go.id/#/anggaran/report-pok</code> saat VPN aktif, lalu klik <strong>Sync POK</strong> dari popup ekstensi.</p>
                </div>
            @endif

            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-900">
                <h3 class="text-base font-semibold text-gray-900 dark:text-white">Riwayat Sinkronisasi POK</h3>
                <div class="mt-3 overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-xs dark:divide-gray-700">
                        <thead>
                            <tr class="text-left text-gray-500 dark:text-gray-400">
                                <th class="py-2 pr-3">Waktu</th>
                                <th class="py-2 pr-3">Mode</th>
                                <th class="py-2 pr-3">TA</th>
                                <th class="py-2 pr-3">Operator / Key</th>
                                <th class="py-2">Ringkasan</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            @forelse($this->pokRecentRuns as $run)
                                <tr>
                                    <td class="py-2 pr-3 whitespace-nowrap">{{ $run->finished_at?->format('Y-m-d H:i:s') ?? $run->created_at?->format('Y-m-d H:i:s') }}</td>
                                    <td class="py-2 pr-3 font-medium uppercase">{{ $run->mode }}</td>
                                    <td class="py-2 pr-3">{{ $run->tahun ?? '-' }}</td>
                                    <td class="py-2 pr-3">{{ $run->user?->name ?? $run->apiKey?->name ?? '-' }}</td>
                                    <td class="py-2">
                                        Item: {{ $run->stats['items_valid'] ?? 0 }}
                                        (baru: {{ $run->stats['diff']['new'] ?? 0 }},
                                        berubah: {{ $run->stats['diff']['changed'] ?? 0 }},
                                        hapus: {{ $run->stats['diff']['removed'] ?? 0 }})
                                        @if(!empty($run->stats['unchanged']))
                                            · Tidak berubah
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="py-4 text-center text-gray-500">Belum ada riwayat sync POK.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        {{-- ================= TAB 3: SETUP EKSTENSI ================= --}}
        @if($activeTab === 'setup')
            <div class="grid gap-4 lg:grid-cols-3">
                <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-900">
                    <div class="flex items-center gap-2">
                        <span class="inline-flex h-6 w-6 items-center justify-center rounded-full bg-teal-100 text-xs font-bold text-teal-700 dark:bg-teal-900/50 dark:text-teal-300">1</span>
                        <h3 class="text-sm font-semibold text-gray-900 dark:text-white">Pasang Ekstensi Terpadu</h3>
                    </div>
                    <p class="mt-2 text-xs leading-relaxed text-gray-600 dark:text-gray-400">
                        Satu ekstensi (<strong>Dokter-V BPS Sync v2.0</strong>) untuk <strong>Manajemen Mitra</strong> dan <strong>POK Backoffice</strong>. Ekstrak zip ke folder tetap, lalu buka <code>chrome://extensions</code> → aktifkan <strong>Developer mode</strong> → <strong>Load unpacked</strong>.
                    </p>
                    <div class="mt-4">
                        <a href="{{ route('download.manmit-extension') }}"
                           class="inline-flex items-center gap-2 rounded-lg bg-teal-600 px-3.5 py-2 text-xs font-semibold text-white hover:bg-teal-700">
                            Download Ekstensi (.zip)
                        </a>
                    </div>
                </div>

                <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-900">
                    <div class="flex items-center gap-2">
                        <span class="inline-flex h-6 w-6 items-center justify-center rounded-full bg-teal-100 text-xs font-bold text-teal-700 dark:bg-teal-900/50 dark:text-teal-300">2</span>
                        <h3 class="text-sm font-semibold text-gray-900 dark:text-white">Hubungkan ke Dokter-V</h3>
                    </div>
                    <p class="mt-2 text-xs leading-relaxed text-gray-600 dark:text-gray-400">
                        Buat kunci akses pribadi untuk ekstensi, lalu tempel di pengaturan popup ekstensi.
                    </p>
                    <div class="mt-3 rounded-lg bg-gray-50 p-2.5 text-[11px] text-gray-700 dark:bg-gray-800 dark:text-gray-300">
                        <div><strong>Alamat:</strong> <code>{{ rtrim(url('/'), '/') }}</code></div>
                        <div><strong>Kode Satker:</strong> <code>{{ $satker['kode'] }}</code> (Prov <code>{{ $satker['kd_prov'] }}</code>, Kab <code>{{ $satker['kd_kab'] }}</code>)</div>
                    </div>
                    @if($this->canManageIntegration())
                        <button type="button" wire:click="generateExtensionApiKey"
                            class="mt-3 inline-flex items-center gap-2 rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-xs font-semibold text-gray-800 hover:bg-gray-50 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-100 dark:hover:bg-gray-700">
                            Buat Kunci Akses (API Key)
                        </button>
                    @else
                        <p class="mt-3 text-[11px] text-gray-500">Minta admin/operator umum jika Anda memerlukan kunci akses.</p>
                    @endif
                    @if($generatedApiKey)
                        <div class="mt-3 rounded-lg border border-amber-300 bg-amber-50 p-2.5 text-xs text-amber-900 dark:border-amber-700 dark:bg-amber-950/40 dark:text-amber-100">
                            <div class="font-semibold">Salin sekarang (hanya tampil sekali):</div>
                            <code class="mt-1 block break-all rounded bg-white/80 px-2 py-1 font-mono text-[11px] dark:bg-black/30">{{ $generatedApiKey }}</code>
                        </div>
                    @endif
                </div>

                <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-900">
                    <div class="flex items-center gap-2">
                        <span class="inline-flex h-6 w-6 items-center justify-center rounded-full bg-teal-100 text-xs font-bold text-teal-700 dark:bg-teal-900/50 dark:text-teal-300">3</span>
                        <h3 class="text-sm font-semibold text-gray-900 dark:text-white">Tarik Data Sesuai Kebutuhan</h3>
                    </div>
                    <ol class="mt-2 list-decimal space-y-1.5 pl-4 text-xs leading-relaxed text-gray-600 dark:text-gray-400">
                        <li>Aktifkan VPN &amp; login normal ke <strong>manajemen-mitra.bps.go.id</strong> atau <strong>backoffice.bps.go.id/#/anggaran/report-pok</strong>.</li>
                        <li>Klik ikon ekstensi → pilih tab <strong>Manmit</strong> atau <strong>POK Backoffice</strong>.</li>
                        <li>Klik <strong>Preview</strong> untuk cek perubahan, lalu <strong>Sync ke Dokter-V</strong>.</li>
                    </ol>
                </div>
            </div>

            <details class="rounded-xl border border-gray-200 bg-white px-4 py-3 text-xs text-gray-600 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-400">
                <summary class="cursor-pointer font-semibold text-gray-800 dark:text-gray-200">
                    Catatan Teknis &amp; Keamanan Data (untuk Admin)
                </summary>
                <ul class="mt-2 list-disc space-y-1 pl-5 leading-relaxed">
                    <li><strong>Record lama tetap utuh:</strong> Sinkronisasi Manmit tidak mengubah/menghapus <code>kegiatan_manmits</code> lama, <code>honors</code>, atau <code>alokasi_honors</code>. Kegiatan Surat Tugas (<code>kegiatans</code>) 100% independen.</li>
                    <li><strong>Diterima ≠ Dialokasikan Honor:</strong> Roster peserta disimpan terpisah di <code>manmit_pesertas</code> tanpa membuat alokasi honor otomatis.</li>
                    <li><strong>POK Read-Only Snapshot:</strong> Snapshot disimpan di <code>backoffice_pok_snapshots</code> &amp; <code>backoffice_pok_items</code> (diverifikasi 1:1 terhadap ekspor Excel Backoffice: Pagu Awal, Pagu, Self Blocking, Booked, Realisasi, Sisa, Kode IB, Volume, Satuan, Harga) tanpa menyentuh <code>sp_pengajuan</code>.</li>
                    <li><strong>Zero-JWT BPS di server:</strong> Token SSO Manmit &amp; Backoffice hanya disimpan sementara di <code>chrome.storage.session</code> (memori browser) dan tidak pernah dikirim ke Dokter-V.</li>
                    <li><strong>Endpoint API:</strong> <code>/api/v1/integrations/manmit/*</code> &amp; <code>/api/v1/integrations/backoffice/pok/*</code> (header <code>X-API-KEY</code>).</li>
                </ul>
            </details>
        @endif
    </div>
</x-filament-panels::page>
