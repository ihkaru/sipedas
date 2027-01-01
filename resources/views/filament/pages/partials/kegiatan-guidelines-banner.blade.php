@php
    $storageKey = 'dokterv_kegiatan_guide_dismissed_v1';
    $pwaUrl = rtrim((string) config('pwa.url', ''), '/');
@endphp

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
    <div x-show="dismissed" x-cloak class="flex justify-end mb-2">
        <button
            type="button"
            @click="reopen()"
            class="text-xs font-medium text-gray-500 hover:text-gray-800 dark:text-gray-400 dark:hover:text-gray-100 underline underline-offset-2 py-1"
        >
            Tampilkan petunjuk alur Kegiatan &amp; ST
        </button>
    </div>

    <section
        x-show="!dismissed"
        class="rounded-xl bg-white dark:bg-gray-900 ring-1 ring-gray-950/10 dark:ring-white/10 overflow-hidden"
    >
        <div class="flex flex-wrap items-start justify-between gap-3 px-4 py-3 border-b border-gray-950/10 dark:border-white/10">
            <div class="min-w-0">
                <h3 class="text-sm font-semibold text-gray-950 dark:text-white leading-5">
                    Petunjuk Pengisian Kegiatan &amp; Surat Tugas
                </h3>
                <p class="text-xs text-gray-600 dark:text-gray-400 mt-0.5 leading-4">
                    Isi sesuai kondisi biaya sebenarnya agar jadwal anti-bentrok, kuota translok, dan laporan berjalan otomatis.
                </p>
            </div>
            <button
                type="button"
                @click="dismiss()"
                class="shrink-0 px-2.5 py-1 min-h-[34px] text-xs font-medium text-gray-600 hover:text-gray-950 dark:text-gray-300 dark:hover:text-white rounded-lg hover:bg-gray-100 dark:hover:bg-white/5 transition-colors"
            >
                Tutup
            </button>
        </div>

        <ol class="divide-y divide-gray-950/10 dark:divide-white/10 text-xs text-gray-800 dark:text-gray-200">
            <li class="px-4 py-2.5 leading-5">
                <strong class="font-semibold text-gray-950 dark:text-white">PJ Kegiatan:</strong>
                Buat kegiatannya lebih dulu di menu ini (Jenis ST, Ada/Tidak Translok, Rentang Tanggal, &amp; peserta di Matriks Translok) sebelum membagikan jatah ke tim.
            </li>
            <li class="px-4 py-2.5 leading-5">
                <strong class="font-semibold text-gray-950 dark:text-white">Pegawai:</strong>
                Jangan membuat kegiatan sendiri untuk tugas yang ada uang transloknya. Bila belum muncul di <strong>Monitoring Translok</strong>
                @if ($pwaUrl !== '')
                    atau <a href="{{ $pwaUrl }}/laporan" target="_blank" rel="noopener noreferrer" class="underline underline-offset-2 font-medium text-primary-700 dark:text-primary-400">Dokter V Mobile</a>,
                @else
                    ,
                @endif
                hubungi PJ Kegiatan (atau Operator Umum bila mendesak).
            </li>
            <li class="px-4 py-2.5 leading-5">
                <strong class="font-semibold text-gray-950 dark:text-white">Aturan Non-SPPD:</strong>
                Pilih <strong>Non-SPPD + Tidak — Tanpa Translok</strong> hanya bila benar-benar nol biaya (mis. Zoom / tugas dalam kantor). Jika ada uang translok meski Non-SPPD, wajib pilih <strong>Ya — Ada Translok</strong>.
            </li>
            <li class="px-4 py-2.5 leading-5">
                <strong class="font-semibold text-gray-950 dark:text-white">Transparansi &amp; Manfaat:</strong>
                Pengajuan Non-SPPD tanpa translok terbit otomatis namun <strong>tetap tercatat &amp; dinotifikasi ke PJ/PPSPM</strong>. Mengisi lewat jalur yang benar otomatis mencegah jadwal bentrok dan mengamankan foto GPS serta draf laporan.
            </li>
        </ol>
    </section>
</div>
