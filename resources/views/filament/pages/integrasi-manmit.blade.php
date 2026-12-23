<x-filament-panels::page>
    @php
        $summary = $this->summary;
        $counts = $summary['counts'];
        $satker = $summary['satker'];
        $latest = $summary['latest_run'];
    @endphp

    <div class="space-y-6">
        {{-- Tujuan Halaman (Bahasa Sederhana untuk Operator) --}}
        <div class="rounded-xl border border-teal-200 bg-teal-50 p-5 text-sm text-teal-950 dark:border-teal-800 dark:bg-teal-950/40 dark:text-teal-100">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div class="max-w-2xl">
                    <h2 class="text-base font-semibold">Perbarui daftar kegiatan langsung dari Manajemen Mitra — tanpa input manual</h2>
                    <p class="mt-1 text-teal-900/80 dark:text-teal-100/80">
                        Halaman ini menggantikan tambah manual, impor Excel, dan salin-tempel JSON. Cukup buka <strong>manajemen-mitra.bps.go.id</strong> saat VPN aktif, lalu kirim daftar kegiatan terbaru ke Dokter-V lewat satu klik di ekstensi Chrome.
                    </p>
                    <p class="mt-2 text-xs text-teal-800/80 dark:text-teal-200/80">
                        Data lama, rincian honor, alokasi mitra, dan kegiatan Surat Tugas <strong>tetap aman dan tidak ditimpa otomatis</strong>.
                    </p>
                </div>
                <div class="rounded-lg bg-white/80 px-3 py-2 text-xs text-teal-900 dark:bg-black/25 dark:text-teal-100">
                    <div class="text-teal-700/80 dark:text-teal-300/80">Sinkronisasi terakhir</div>
                    @if($latest && !empty($latest['finished_at']))
                        <div class="mt-0.5 font-semibold">{{ \Illuminate\Support\Carbon::parse($latest['finished_at'])->diffForHumans() }}</div>
                        <div class="text-[11px] opacity-75">{{ $latest['mode'] === 'sync' ? 'Sync penuh' : 'Preview' }} · v{{ $latest['extension_version'] ?? '-' }}</div>
                    @else
                        <div class="mt-0.5 font-semibold">Belum pernah</div>
                    @endif
                </div>
            </div>
        </div>

        {{-- Alur 3 Langkah yang Jelas --}}
        <div class="grid gap-4 lg:grid-cols-3">
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-900">
                <div class="flex items-center gap-2">
                    <span class="inline-flex h-6 w-6 items-center justify-center rounded-full bg-teal-100 text-xs font-bold text-teal-700 dark:bg-teal-900/50 dark:text-teal-300">1</span>
                    <h3 class="text-sm font-semibold text-gray-900 dark:text-white">Pasang Ekstensi Chrome</h3>
                </div>
                <p class="mt-2 text-xs leading-relaxed text-gray-600 dark:text-gray-400">
                    Cukup dipasang sekali di komputer Anda. Unduh file zip, ekstrak ke folder tetap, lalu buka <code>chrome://extensions</code> → aktifkan <strong>Developer mode</strong> → <strong>Load unpacked</strong>.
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
                    Buat kunci akses pribadi untuk ekstensi, lalu tempel pada menu pengaturan di popup ekstensi.
                </p>

                <div class="mt-3 rounded-lg bg-gray-50 p-2.5 text-[11px] text-gray-700 dark:bg-gray-800 dark:text-gray-300">
                    <div><strong>Alamat:</strong> <code>{{ rtrim(url('/'), '/') }}</code></div>
                    <div><strong>Kode Satker:</strong> <code>{{ $satker['kode'] }}</code> (Prov <code>{{ $satker['kd_prov'] }}</code>, Kab <code>{{ $satker['kd_kab'] }}</code>)</div>
                </div>

                @if($this->canManageIntegration())
                    <button type="button"
                            wire:click="generateExtensionApiKey"
                            class="mt-3 inline-flex items-center gap-2 rounded-lg border border-gray-300 bg-white px-3.5 py-2 text-xs font-semibold text-gray-800 hover:bg-gray-50 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-100 dark:hover:bg-gray-700">
                        Buat Kunci Akses (API Key)
                    </button>
                @else
                    <p class="mt-3 text-[11px] text-gray-500 dark:text-gray-400">Minta admin/operator umum jika Anda memerlukan kunci akses.</p>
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
                    <h3 class="text-sm font-semibold text-gray-900 dark:text-white">Tarik Data &amp; Tinjau</h3>
                </div>
                <ol class="mt-2 list-decimal space-y-1.5 pl-4 text-xs leading-relaxed text-gray-600 dark:text-gray-400">
                    <li>Aktifkan VPN &amp; login seperti biasa ke <strong>manajemen-mitra.bps.go.id</strong>.</li>
                    <li>Klik ikon ekstensi → pilih <strong>Preview Diff</strong> untuk melihat perubahan, lalu klik <strong>Sync ke Dokter-V</strong>.</li>
                    <li>Kembali ke tabel di bawah untuk meninjau kegiatan baru atau menautkannya ke kegiatan lama.</li>
                </ol>
            </div>
        </div>

        {{-- Catatan Teknis (Disembunyikan agar UI utama tetap bersih) --}}
        <details class="rounded-xl border border-gray-200 bg-white px-4 py-3 text-xs text-gray-600 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-400">
            <summary class="cursor-pointer font-semibold text-gray-800 dark:text-gray-200">
                Catatan Teknis &amp; Keamanan Data (untuk Admin)
            </summary>
            <ul class="mt-2 list-disc space-y-1 pl-5 leading-relaxed">
                <li><strong>Record lama tetap utuh:</strong> Sinkronisasi tidak pernah mengubah, me-rename, atau menghapus record <code>kegiatan_manmits</code> lama beserta relasi <code>honors</code> / <code>alokasi_honors</code>.</li>
                <li><strong>Diterima ≠ Dialokasikan Honor:</strong> Roster peserta disimpan terpisah di <code>manmit_pesertas</code> dan tidak pernah membuat <code>alokasi_honors</code> otomatis.</li>
                <li><strong>Kegiatan Surat Tugas independen:</strong> Tabel <code>kegiatans</code> tidak disentuh oleh proses sinkronisasi Manmit.</li>
                <li><strong>Zero-JWT BPS di server:</strong> Token SSO BPS hanya disimpan sementara di memori browser (<code>chrome.storage.session</code>) dan tidak pernah dikirim ke Dokter-V. Data dikirim tanpa NIK penuh, foto KTP, ijazah, atau rekening.</li>
                <li><strong>Endpoint API:</strong> <code>POST /api/v1/integrations/manmit/preview</code> &amp; <code>POST /api/v1/integrations/manmit/sync</code> (header <code>X-API-KEY</code>).</li>
            </ul>
        </details>

        {{-- Ringkasan Statistik --}}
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
                        <button type="button"
                                @click="open = !open"
                                aria-label="Penjelasan Diterima tapi Belum Dialokasikan"
                                class="inline-flex h-4 w-4 items-center justify-center rounded-full border border-amber-500/60 text-[10px] font-bold leading-none text-amber-700 hover:bg-amber-100 dark:border-amber-400/60 dark:text-amber-300 dark:hover:bg-amber-900/50">?</button>
                        <span x-show="open"
                              x-cloak
                              class="absolute right-0 top-6 z-30 w-64 rounded-lg border border-gray-200 bg-white p-2.5 text-left text-[11px] font-normal leading-relaxed text-gray-700 shadow-lg dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200">
                            Mitra berstatus <strong>Diterima</strong> di Manmit belum tentu mendapat alokasi honor di Dokter-V (bisa cadangan, beda tahap, atau belum diinput). Angka ini hanya pengingat, tidak membuat alokasi otomatis.
                        </span>
                    </span>
                </div>
                <div class="mt-1 text-2xl font-bold text-amber-700 dark:text-amber-300">{{ $counts['pesertas_diterima_belum_dialokasikan'] }}</div>
                <div class="mt-1 text-xs text-amber-700/80 dark:text-amber-300/80">Indikator saja — bukan error</div>
            </div>
        </div>

        {{-- Laporan 3-Lapis Peserta (jika dipilih) --}}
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

        {{-- Daftar Mirror Kegiatan Manmit --}}
        <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-900">
            <h3 class="text-base font-semibold text-gray-900 dark:text-white">Daftar Mirror Kegiatan Manmit (50 terbaru)</h3>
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
                                        <button type="button"
                                                @click="open = !open"
                                                aria-label="Penjelasan Status Mapping"
                                                class="inline-flex h-4 w-4 items-center justify-center rounded-full border border-gray-400 text-[10px] font-bold leading-none text-gray-600 hover:bg-gray-100 dark:border-gray-500 dark:text-gray-300 dark:hover:bg-gray-800">?</button>
                                        <span x-show="open"
                                              x-cloak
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
                                        <button type="button"
                                                @click="open = !open"
                                                aria-label="Penjelasan Aksi Mapping"
                                                class="inline-flex h-4 w-4 items-center justify-center rounded-full border border-gray-400 text-[10px] font-bold leading-none text-gray-600 hover:bg-gray-100 dark:border-gray-500 dark:text-gray-300 dark:hover:bg-gray-800">?</button>
                                        <span x-show="open"
                                              x-cloak
                                              class="absolute right-0 top-6 z-30 w-72 rounded-lg border border-gray-200 bg-white p-3 text-left text-[11px] font-normal leading-relaxed text-gray-700 shadow-lg dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200">
                                            <span class="block"><strong>Hubungkan ke Legacy:</strong> Hanya menautkan referensi ke kegiatan lama agar roster peserta Manmit bisa dibandingkan dengan alokasi honornya. Nama, tanggal, dan honor record lama <strong>tetap utuh</strong>.</span>
                                            <span class="mt-1 block"><strong>Buat Kegiatan Baru:</strong> Membuat record baru di <code>kegiatan_manmits</code> tanpa menyentuh data lama.</span>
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
                                                <button type="button"
                                                        wire:click="linkLegacyCandidate({{ $item->id }})"
                                                        title="Tautkan referensi ke {{ $item->legacy_candidate_id }} untuk cek peserta vs honor tanpa mengubah data lama"
                                                        class="rounded bg-amber-600 px-2 py-1 text-white hover:bg-amber-700">
                                                    Hubungkan ke Legacy
                                                </button>
                                            @else
                                                <button type="button"
                                                        wire:click="createNewFromMirror({{ $item->id }})"
                                                        class="rounded bg-teal-600 px-2 py-1 text-white hover:bg-teal-700">
                                                    Buat Kegiatan Baru
                                                </button>
                                            @endif
                                            <button type="button"
                                                    wire:click="ignoreMirror({{ $item->id }})"
                                                    class="rounded border border-gray-300 px-2 py-1 hover:bg-gray-50 dark:border-gray-600 dark:hover:bg-gray-800">
                                                Abaikan
                                            </button>
                                        </div>
                                    @else
                                        <span class="text-gray-400">—</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="py-6 text-center text-gray-500">
                                    Belum ada data hasil sinkronisasi dari Chrome Extension.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Riwayat Sinkronisasi --}}
        <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-700 dark:bg-gray-900">
            <h3 class="text-base font-semibold text-gray-900 dark:text-white">Riwayat Sinkronisasi Terbaru</h3>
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
    </div>
</x-filament-panels::page>
