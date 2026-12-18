@php
    $statusTenggat = $deadlineEval['status_tenggat'] ?? 'AMAN';
    $isLate = (bool) ($deadlineEval['is_terlambat'] ?? false);
    $isSubmitted = ! empty($deadlineEval['diajukan_pencairan_at']) || $statusTenggat === 'SELESAI_DIAJUKAN';
    $statusDispensasi = (string) ($deadlineEval['status_dispensasi'] ?? 'NONE');
    $sisaHari = $deadlineEval['sisa_hari'] ?? null;

    $cardClasses = match ($statusTenggat) {
        'TERLAMBAT' => 'bg-red-50/90 dark:bg-red-950/30 border-red-200 dark:border-red-900/60',
        'MENDEKATI_BATAS' => 'bg-amber-50/90 dark:bg-amber-950/30 border-amber-200 dark:border-amber-900/60',
        'SELESAI_DIAJUKAN' => 'bg-emerald-50/80 dark:bg-emerald-950/30 border-emerald-200 dark:border-emerald-900/60',
        default => 'bg-sky-50/80 dark:bg-sky-950/30 border-sky-200 dark:border-sky-900/60',
    };

    $badgeClasses = match ($statusTenggat) {
        'TERLAMBAT' => 'bg-red-100 text-red-800 dark:bg-red-900/60 dark:text-red-200',
        'MENDEKATI_BATAS' => 'bg-amber-100 text-amber-800 dark:bg-amber-900/60 dark:text-amber-200',
        'SELESAI_DIAJUKAN' => 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/60 dark:text-emerald-200',
        default => 'bg-sky-100 text-sky-800 dark:bg-sky-900/60 dark:text-sky-200',
    };
@endphp

<div class="no-print rounded-2xl border p-4 md:p-5 shadow-sm {{ $cardClasses }}">
    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-3">
        <div class="space-y-1">
            <div class="flex flex-wrap items-center gap-2">
                <span class="text-xs font-bold uppercase tracking-wider text-gray-700 dark:text-gray-200">
                    Kepatuhan Tenggat Pengajuan (1 Bulan)
                </span>
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold {{ $badgeClasses }}">
                    {{ str_replace('_', ' ', $statusTenggat) }}
                </span>
                @if($statusDispensasi !== 'NONE')
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-gray-100 text-gray-800 dark:bg-gray-800 dark:text-gray-200">
                        Dispensasi PPK: {{ str_replace('_', ' ', $statusDispensasi) }}
                    </span>
                @endif
            </div>
            <p class="text-xs text-gray-600 dark:text-gray-300">
                Batas pengajuan: <b>{{ $deadlineEval['batas_pengajuan_at'] ?? '-' }}</b>
                @if($sisaHari !== null && !$isSubmitted)
                    @if($sisaHari >= 0)
                        (sisa <b>{{ $sisaHari }} hari</b>)
                    @else
                        (terlambat <b>{{ abs($sisaHari) }} hari</b> — wajib mengisi alasan & melampirkan SPTJM keterlambatan)
                    @endif
                @elseif($isSubmitted)
                    @if(! empty($deadlineEval['diajukan_pencairan_at']))
                        — Diajukan pencairan pada <b>{{ \Illuminate\Support\Carbon::parse($deadlineEval['diajukan_pencairan_at'])->translatedFormat('d M Y H:i') }}</b>
                    @else
                        — Berkas sudah selesai diproses (sudah dicairkan / riwayat sebelum transisi)
                    @endif
                @endif
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @if(!$isSubmitted)
                <button type="button"
                    wire:click="ajukanPencairan"
                    class="inline-flex items-center gap-1.5 rounded-xl bg-teal-600 hover:bg-teal-700 text-white text-xs font-semibold px-3.5 py-2 shadow-sm transition">
                    Ajukan Pencairan
                </button>
            @endif

            @if($canApproveDispensasi && $statusDispensasi === 'MENUNGGU_PPK')
                <button type="button"
                    wire:click="putuskanDispensasi('DISETUJUI')"
                    class="inline-flex items-center gap-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold px-3.5 py-2 shadow-sm transition">
                    Setujui Dispensasi
                </button>
                <button type="button"
                    wire:click="putuskanDispensasi('DITOLAK')"
                    class="inline-flex items-center gap-1.5 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-semibold px-3.5 py-2 shadow-sm transition">
                    Tolak Dispensasi
                </button>
            @endif
        </div>
    </div>

    @if($isLate || !empty($alasanKeterlambatan) || !empty($sptjmFilePath))
        <div class="mt-4 pt-4 border-t border-black/10 dark:border-white/10 grid grid-cols-1 md:grid-cols-2 gap-4">
            <div class="space-y-1.5">
                <label class="block text-xs font-semibold text-gray-700 dark:text-gray-200">
                    Alasan Keterlambatan (untuk SPTJM)
                </label>
                <textarea
                    wire:model="alasanKeterlambatan"
                    rows="3"
                    placeholder="Jelaskan alasan keterlambatan pengajuan pencairan melewati batas 1 bulan..."
                    class="w-full text-xs"></textarea>
            </div>

            <div class="space-y-2.5">
                <div class="space-y-1">
                    <label class="block text-xs font-semibold text-gray-700 dark:text-gray-200">
                        Unggah Scan SPTJM Bertanda Tangan (PDF / JPG / PNG, maks 5 MB)
                    </label>
                    <input type="file"
                        wire:model="sptjmUpload"
                        accept=".pdf,.jpg,.jpeg,.png"
                        class="block w-full text-xs text-gray-700 dark:text-gray-200 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-white dark:file:bg-gray-800 file:text-gray-700 dark:file:text-gray-200" />
                    @if($sptjmFilePath)
                        <div class="text-[11px] text-emerald-700 dark:text-emerald-300">
                            Berkas tersimpan:
                            <a href="{{ \Illuminate\Support\Facades\Storage::url($sptjmFilePath) }}" target="_blank" class="underline font-semibold">
                                Lihat Scan SPTJM
                            </a>
                        </div>
                    @endif
                </div>

                <div class="flex flex-wrap items-center gap-2 pt-1">
                    <a href="{{ route('cetak.laporan-perjadin.sptjm', ['penugasan_id' => $penugasanTenggat->id, 'format' => 'pdf', 'alasan' => $alasanKeterlambatan]) }}"
                        target="_blank"
                        class="inline-flex items-center gap-1.5 rounded-xl bg-white dark:bg-gray-800 border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700 text-xs font-semibold px-3 py-1.5 transition">
                        Cetak SPTJM (PDF)
                    </a>
                    <button type="button"
                        wire:click="simpanSptjm"
                        class="inline-flex items-center gap-1.5 rounded-xl bg-gray-900 dark:bg-gray-100 text-white dark:text-gray-900 hover:opacity-90 text-xs font-semibold px-3.5 py-1.5 transition">
                        Simpan SPTJM
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
