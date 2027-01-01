<?php

namespace App\Services\Sipancong;

use App\Models\Sipancong\Pengajuan;
use App\Models\User;
use App\Models\Pegawai;
use App\Models\Setting;
use App\Services\WhatsappNotifier;
use App\Models\ActionToken;
use Illuminate\Support\Str;
use App\Supports\SipancongConstants as Constants; // Ganti nama alias jika perlu
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;


class PengajuanServices {
    // =========================================================================
    // BULK APPROVE METHODS (Tanpa Notifikasi WhatsApp)
    // =========================================================================

    /**
     * Bulk approve semua pengajuan yang menunggu aksi PPK.
     * Hanya yang posisinya ada di PPK (pengajuan baru atau revisi yang SUDAH disubmit ulang).
     * @param int|null $year Tahun pengajuan (opsional, default tahun sekarang)
     * @return int Jumlah record yang di-update
     */
    public static function bulkApprovePpk(?int $year = null): int {
        $year = $year ?? now()->year;
        return Pengajuan::whereYear('created_at', $year)
            ->where('posisi_dokumen_id', Constants::POSISI_PPK)
            ->update([
                'status_pengajuan_ppk_id' => Constants::STATUS_DISETUJUI_TANPA_CATATAN,
                'catatan_ppk' => 'Disetujui massal oleh sistem.',
                'posisi_dokumen_id' => Constants::POSISI_PPSPM,
                'updated_at' => now(),
            ]);
    }

    /**
     * Bulk approve khusus pengajuan yang masih berstatus 'Perlu Perbaikan' (Ditolak PPK).
     * Ini akan 'menarik paksa' dokumen dari meja Pengaju dan langsung menyetujuinya.
     * @param int|null $year Tahun pengajuan
     * @return int Jumlah record yang di-update
     */
    public static function bulkApproveRevisiPpk(?int $year = null): int {
        $year = $year ?? now()->year;
        return Pengajuan::whereYear('created_at', $year)
            ->where('posisi_dokumen_id', Constants::POSISI_PENGAJU)
            ->where('status_pengajuan_ppk_id', Constants::STATUS_DITOLAK)
            ->update([
                'status_pengajuan_ppk_id' => Constants::STATUS_DISETUJUI_TANPA_CATATAN,
                'catatan_ppk' => 'Disetujui massal oleh sistem (Bypass Revisi).',
                'posisi_dokumen_id' => Constants::POSISI_PPSPM,
                'updated_at' => now(),
            ]);
    }

    public static function countPendingRevisiPpk(?int $year = null): int {
        $year = $year ?? now()->year;
        return Pengajuan::whereYear('created_at', $year)
            ->where('posisi_dokumen_id', Constants::POSISI_PENGAJU)
            ->where('status_pengajuan_ppk_id', Constants::STATUS_DITOLAK)
            ->count();
    }

    /**
     * Bulk approve semua pengajuan yang menunggu aksi PPSPM.
     * @param int|null $year Tahun pengajuan
     * @return int Jumlah record yang di-update
     */
    public static function bulkApprovePpspm(?int $year = null): int {
        $year = $year ?? now()->year;
        return Pengajuan::where('posisi_dokumen_id', Constants::POSISI_PPSPM)
            ->whereYear('created_at', $year)
            ->update([
                'status_pengajuan_ppspm_id' => Constants::STATUS_DISETUJUI_TANPA_CATATAN,
                'catatan_ppspm' => 'Disetujui massal oleh sistem.',
                'posisi_dokumen_id' => Constants::POSISI_BENDAHARA,
                'updated_at' => now(),
            ]);
    }

    /**
     * Bulk approve khusus pengajuan yang masih berstatus 'Perlu Perbaikan' (Ditolak PPSPM).
     * @param int|null $year Tahun pengajuan
     * @return int Jumlah record yang di-update
     */
    public static function bulkApproveRevisiPpspm(?int $year = null): int {
        $year = $year ?? now()->year;
        return Pengajuan::whereYear('created_at', $year)
            ->where('posisi_dokumen_id', Constants::POSISI_PENGAJU)
            ->where('status_pengajuan_ppspm_id', Constants::STATUS_DITOLAK)
            ->update([
                'status_pengajuan_ppspm_id' => Constants::STATUS_DISETUJUI_TANPA_CATATAN,
                'catatan_ppspm' => 'Disetujui massal oleh sistem (Bypass Revisi).',
                'posisi_dokumen_id' => Constants::POSISI_BENDAHARA,
                'updated_at' => now(),
            ]);
    }

    public static function countPendingRevisiPpspm(?int $year = null): int {
        $year = $year ?? now()->year;
        return Pengajuan::whereYear('created_at', $year)
            ->where('posisi_dokumen_id', Constants::POSISI_PENGAJU)
            ->where('status_pengajuan_ppspm_id', Constants::STATUS_DITOLAK)
            ->count();
    }

    /**
     * Bulk approve semua pengajuan yang menunggu verifikasi Bendahara.
     * Hanya yang belum disetujui bendahara (masih perlu verifikasi, bukan proses bayar).
     * @param int|null $year Tahun pengajuan
     * @return int Jumlah record yang di-update
     */
    public static function bulkApproveBendahara(?int $year = null): int {
        $year = $year ?? now()->year;
        return Pengajuan::where('posisi_dokumen_id', Constants::POSISI_BENDAHARA)
            ->whereYear('created_at', $year)
            ->where(function ($query) {
                $query->whereNull('status_pengajuan_bendahara_id')
                    ->orWhereNotIn('status_pengajuan_bendahara_id', [
                        Constants::STATUS_DISETUJUI_TANPA_CATATAN,
                        Constants::STATUS_DISETUJUI_DENGAN_CATATAN,
                    ]);
            })
            ->update([
                'status_pengajuan_bendahara_id' => Constants::STATUS_DISETUJUI_TANPA_CATATAN,
                'catatan_bendahara' => 'Disetujui massal oleh sistem.',
                'updated_at' => now(),
            ]);
    }

    /**
     * Bulk approve khusus pengajuan yang masih berstatus 'Perlu Perbaikan' (Ditolak Bendahara).
     * @param int|null $year Tahun pengajuan
     * @return int Jumlah record yang di-update
     */
    public static function bulkApproveRevisiBendahara(?int $year = null): int {
        $year = $year ?? now()->year;
        return Pengajuan::whereYear('created_at', $year)
            ->where('posisi_dokumen_id', Constants::POSISI_PENGAJU)
            ->where('status_pengajuan_bendahara_id', Constants::STATUS_DITOLAK)
            ->update([
                'status_pengajuan_bendahara_id' => Constants::STATUS_DISETUJUI_TANPA_CATATAN,
                'catatan_bendahara' => 'Disetujui massal oleh sistem (Bypass Revisi).',
                'updated_at' => now(),
                // Tetap di bendahara (tapi status verified), siap bayar. 
                // Namun karena ini bypass, kita anggap dia sudah balik ke meja bendahara (Posisi 4)
                'posisi_dokumen_id' => Constants::POSISI_BENDAHARA,
            ]);
    }

    public static function countPendingRevisiBendahara(?int $year = null): int {
        $year = $year ?? now()->year;
        return Pengajuan::whereYear('created_at', $year)
            ->where('posisi_dokumen_id', Constants::POSISI_PENGAJU)
            ->where('status_pengajuan_bendahara_id', Constants::STATUS_DITOLAK)
            ->count();
    }

    /**
     * Hitung jumlah pengajuan yang menunggu aksi untuk role tertentu dan tahun tertentu.
     * Digunakan untuk menampilkan konfirmasi sebelum bulk approve.
     */
    public static function countPendingForRole(string $role, ?int $year = null): int {
        $year = $year ?? now()->year;
        $query = match ($role) {
            'ppk' => Pengajuan::where('posisi_dokumen_id', Constants::POSISI_PPK),
            'ppspm' => Pengajuan::where('posisi_dokumen_id', Constants::POSISI_PPSPM),
            'bendahara' => Pengajuan::where('posisi_dokumen_id', Constants::POSISI_BENDAHARA)
                ->where(function ($query) {
                    $query->whereNull('status_pengajuan_bendahara_id')
                        ->orWhereNotIn('status_pengajuan_bendahara_id', [
                            Constants::STATUS_DISETUJUI_TANPA_CATATAN,
                            Constants::STATUS_DISETUJUI_DENGAN_CATATAN,
                        ]);
                }),
            default => null,
        };

        return $query ? $query->whereYear('created_at', $year)->count() : 0;
    }

    /**
     * Hitung jumlah pengajuan yang sudah diverifikasi dan siap dibayar oleh Bendahara.
     */
    public static function countPendingPaymentBendahara(?int $year = null): int {
        $year = $year ?? now()->year;
        return Pengajuan::where('posisi_dokumen_id', Constants::POSISI_BENDAHARA)
            ->whereYear('created_at', $year)
            ->whereIn('status_pengajuan_ppk_id', [Constants::STATUS_DISETUJUI_TANPA_CATATAN, Constants::STATUS_DISETUJUI_DENGAN_CATATAN])
            ->whereIn('status_pengajuan_ppspm_id', [Constants::STATUS_DISETUJUI_TANPA_CATATAN, Constants::STATUS_DISETUJUI_DENGAN_CATATAN])
            ->whereIn('status_pengajuan_bendahara_id', [Constants::STATUS_DISETUJUI_TANPA_CATATAN, Constants::STATUS_DISETUJUI_DENGAN_CATATAN])
            ->count();
    }

    /**
     * Bulk pay / cairkan semua pengajuan yang sudah terverifikasi di meja Bendahara untuk tahun tertentu.
     */
    public static function bulkPayBendahara(?int $year = null, array $data = [], bool $sendNotification = false): int {
        $year = $year ?? now()->year;
        $statusPembayaranId = $data['status_pembayaran_id'] ?? Constants::PEMBAYARAN_SUDAH_CMS;
        $tanggalPembayaran = $data['tanggal_pembayaran'] ?? now()->toDateString();

        if (\Illuminate\Support\Carbon::parse($tanggalPembayaran)->isFuture()) {
            throw new \InvalidArgumentException('Tanggal pembayaran tidak boleh di masa depan.');
        }

        $query = Pengajuan::where('posisi_dokumen_id', Constants::POSISI_BENDAHARA)
            ->whereYear('created_at', $year)
            ->whereIn('status_pengajuan_ppk_id', [Constants::STATUS_DISETUJUI_TANPA_CATATAN, Constants::STATUS_DISETUJUI_DENGAN_CATATAN])
            ->whereIn('status_pengajuan_ppspm_id', [Constants::STATUS_DISETUJUI_TANPA_CATATAN, Constants::STATUS_DISETUJUI_DENGAN_CATATAN])
            ->whereIn('status_pengajuan_bendahara_id', [Constants::STATUS_DISETUJUI_TANPA_CATATAN, Constants::STATUS_DISETUJUI_DENGAN_CATATAN]);

        $records = $query->get();
        $processed = 0;

        DB::transaction(function () use ($records, $statusPembayaranId, $tanggalPembayaran, $sendNotification, &$processed) {
            foreach ($records as $record) {
                $record->nominal_dibayarkan = $record->nominal_pengajuan;
                $record->nominal_dikembalikan = 0;
                $record->status_pembayaran_id = $statusPembayaranId;
                $record->tanggal_pembayaran = $tanggalPembayaran;

                if (Constants::isSelesaiDibayar($statusPembayaranId)) {
                    $record->posisi_dokumen_id = Constants::POSISI_SELESAI;
                }

                $record->save();
                if (Constants::isSelesaiDibayar($statusPembayaranId)) {
                    self::syncDisbursedToUpstream($record);
                }
                $processed++;

                if ($sendNotification && Constants::isSelesaiDibayar($statusPembayaranId)) {
                    self::pemrosesanBendaharaNotifier($record);
                }
            }
        });

        return $processed;
    }

    /**
     * Bulk verifikasi pengajuan yang dipilih via checkbox tabel oleh Bendahara.
     */
    public static function bulkPemeriksaanBendahara(mixed $records): int {
        $ids = self::extractIds($records);
        if (empty($ids)) return 0;

        return Pengajuan::whereIn('id', $ids)
            ->where('posisi_dokumen_id', Constants::POSISI_BENDAHARA)
            ->where(function ($query) {
                $query->whereNull('status_pengajuan_bendahara_id')
                    ->orWhereNotIn('status_pengajuan_bendahara_id', [
                        Constants::STATUS_DISETUJUI_TANPA_CATATAN,
                        Constants::STATUS_DISETUJUI_DENGAN_CATATAN,
                    ]);
            })
            ->update([
                'status_pengajuan_bendahara_id' => Constants::STATUS_DISETUJUI_TANPA_CATATAN,
                'catatan_bendahara' => 'Disetujui massal oleh Bendahara.',
                'updated_at' => now(),
            ]);
    }

    /**
     * Bulk pencairan pengajuan yang dipilih via checkbox tabel oleh Bendahara.
     */
    public static function bulkPemrosesanBendahara(mixed $records, array $data, bool $sendNotification = false): int {
        $ids = self::extractIds($records);
        if (empty($ids)) return 0;

        $statusPembayaranId = $data['status_pembayaran_id'] ?? Constants::PEMBAYARAN_SUDAH_CMS;
        $tanggalPembayaran = $data['tanggal_pembayaran'] ?? now()->toDateString();

        if (\Illuminate\Support\Carbon::parse($tanggalPembayaran)->isFuture()) {
            throw new \InvalidArgumentException('Tanggal pembayaran tidak boleh di masa depan.');
        }

        $query = Pengajuan::whereIn('id', $ids)
            ->where('posisi_dokumen_id', Constants::POSISI_BENDAHARA)
            ->whereIn('status_pengajuan_ppk_id', [Constants::STATUS_DISETUJUI_TANPA_CATATAN, Constants::STATUS_DISETUJUI_DENGAN_CATATAN])
            ->whereIn('status_pengajuan_ppspm_id', [Constants::STATUS_DISETUJUI_TANPA_CATATAN, Constants::STATUS_DISETUJUI_DENGAN_CATATAN])
            ->whereIn('status_pengajuan_bendahara_id', [Constants::STATUS_DISETUJUI_TANPA_CATATAN, Constants::STATUS_DISETUJUI_DENGAN_CATATAN]);

        $items = $query->get();
        $processed = 0;

        DB::transaction(function () use ($items, $statusPembayaranId, $tanggalPembayaran, $sendNotification, &$processed) {
            foreach ($items as $record) {
                $record->nominal_dibayarkan = $record->nominal_pengajuan;
                $record->nominal_dikembalikan = 0;
                $record->status_pembayaran_id = $statusPembayaranId;
                $record->tanggal_pembayaran = $tanggalPembayaran;

                if (Constants::isSelesaiDibayar($statusPembayaranId)) {
                    $record->posisi_dokumen_id = Constants::POSISI_SELESAI;
                }

                $record->save();
                if (Constants::isSelesaiDibayar($statusPembayaranId)) {
                    self::syncDisbursedToUpstream($record);
                }
                $processed++;

                if ($sendNotification && Constants::isSelesaiDibayar($statusPembayaranId)) {
                    self::pemrosesanBendaharaNotifier($record);
                }
            }
        });

        return $processed;
    }

    /**
     * Bulk verifikasi pengajuan yang dipilih via checkbox tabel oleh PPK.
     */
    public static function bulkPemeriksaanPpk(mixed $records): int {
        $ids = self::extractIds($records);
        if (empty($ids)) return 0;

        return Pengajuan::whereIn('id', $ids)
            ->where('posisi_dokumen_id', Constants::POSISI_PPK)
            ->update([
                'status_pengajuan_ppk_id' => Constants::STATUS_DISETUJUI_TANPA_CATATAN,
                'catatan_ppk' => 'Disetujui massal oleh PPK.',
                'posisi_dokumen_id' => Constants::POSISI_PPSPM,
                'updated_at' => now(),
            ]);
    }

    /**
     * Bulk verifikasi pengajuan yang dipilih via checkbox tabel oleh PPSPM.
     */
    public static function bulkPemeriksaanPpspm(mixed $records): int {
        $ids = self::extractIds($records);
        if (empty($ids)) return 0;

        return Pengajuan::whereIn('id', $ids)
            ->where('posisi_dokumen_id', Constants::POSISI_PPSPM)
            ->update([
                'status_pengajuan_ppspm_id' => Constants::STATUS_DISETUJUI_TANPA_CATATAN,
                'catatan_ppspm' => 'Disetujui massal oleh PPSPM.',
                'posisi_dokumen_id' => Constants::POSISI_BENDAHARA,
                'updated_at' => now(),
            ]);
    }

    /**
     * Ekstrak array ID dari Collection, Model, atau Array.
     */
    private static function extractIds(mixed $records): array {
        if ($records instanceof \Illuminate\Support\Collection) {
            return $records->map(fn($r) => is_object($r) ? $r->id : $r)->filter()->values()->all();
        }
        if (is_array($records)) {
            return array_values(array_filter(array_map(fn($r) => is_object($r) ? $r->id : $r, $records)));
        }
        return [];
    }


    private static function generateApprovalLink(Pengajuan $record, string $action): ?string {
        try {
            // Hapus token lama yang belum terpakai untuk aksi dan pengajuan yang sama
            ActionToken::where('pengajuan_id', $record->id)
                ->where('action', $action)
                ->whereNull('used_at')
                ->delete();

            $token = ActionToken::create([
                'pengajuan_id' => $record->id,
                'token' => Str::random(40),
                'action' => $action,
                'expires_at' => now()->addDays(3), // Link berlaku 3 hari
            ]);

            return route('one-click.approve', ['token' => $token->token]);
        } catch (\Throwable $th) {
            Log::error('Gagal membuat approval token', ['error' => $th->getMessage()]);
            return null;
        }
    }
    // =========================================================================
    // HELPER UNTUK MODE TESTING WHATSAPP
    // =========================================================================

    /**
     * Menentukan nomor WA tujuan berdasarkan mode testing.
     * Jika mode testing aktif (dari .env), akan mengembalikan nomor WA user tes.
     * Jika tidak, akan mengembalikan nomor WA asli.
     *
     * @param string|null $originalTargetWa Nomor WA asli tujuan.
     * @return string|null Nomor WA final yang akan dikirimi pesan.
     */
    private static function getWhatsappTargetNumber(?string $originalTargetWa): ?string {
        // Cek toggle dari config yang membaca file .env.
        if (config('app.whatsapp_test_mode')) {
            $testUser = User::getTestUser(); // Menggunakan metode baru di model User
            // Jika user tes ditemukan, gunakan nomor WA-nya.
            if ($testUser && $testUser->pegawai?->nomor_wa) {
                return $testUser->pegawai->nomor_wa;
            }
            // Jika mode tes aktif tapi user tes tidak ditemukan, jangan kirim ke mana pun.
            return null;
        }

        // Jika mode tes tidak aktif, kembalikan nomor asli.
        return $originalTargetWa;
    }


    public static function toRupiah($angka) {
        return "Rp " . number_format($angka, 0, ',', '.');
    }

    // =========================================================================
    // PROSES PENGAJUAN AWAL
    // =========================================================================

    public static function ajukan(array $data) {
        try {
            $last_pengajuan = Pengajuan::whereBetween("tanggal_pengajuan", [now()->startOfYear(), now()->endOfYear()])
                ->orderBy('tanggal_pengajuan', "desc")->first();

            unset($data['fp_bos_pdf_temp']);
            $data["nomor_pengajuan"] = ($last_pengajuan) ? $last_pengajuan->nomor_pengajuan + 1 : 1;
            $data["posisi_dokumen_id"] = Constants::POSISI_PPK;
            $data["nip_pengaju"] = auth()->user()->pegawai->nip;
            $pengajuan = Pengajuan::create($data);

            // Kirim notifikasi pertama ke PPK
            self::ajukanNotifier($pengajuan);

            // ==========================================================
            // LOGIKA BARU: Cek Auto-Terima Instan
            // ==========================================================
            $instantApproveSetting = Setting::where('key', 'ppk_instant_auto_approve')->first();

            // Cek jika setting ada dan nilainya '1' (dari toggle)
            if ($instantApproveSetting && $instantApproveSetting->value) {
                Log::info("Pengajuan #{$pengajuan->id} diproses dengan auto-approve instan.");

                $dataForApproval = [
                    'status_pengajuan_ppk_id' => Constants::STATUS_DISETUJUI_TANPA_CATATAN,
                    'catatan_ppk' => 'Disetujui otomatis oleh sistem (mode auto-terima instan aktif).',
                ];

                // Panggil fungsi pemeriksaan PPK yang sudah ada secara langsung
                self::pemeriksaanPpk($dataForApproval, $pengajuan);
                // Notifikasi dari `pemeriksaanPpk` akan otomatis terkirim ke PPSPM
            }

            Notification::make()->success()->title("Pengajuan berhasil dikirim")->send();
        } catch (Throwable $th) {
            Notification::make()->danger()->title("Pengajuan gagal: " . $th->getMessage())->send();
        }
    }

    private static function ajukanNotifier(Pengajuan $record) {
        $ppk = Pegawai::getPpkByDate($record->tanggal_pengajuan ?? $record->created_at);
        $userPpk = $ppk?->user;
        if (!$userPpk) return;

        $namaPanggilanPpk = $userPpk->pegawai?->panggilan ?? 'Bapak/Ibu';
        $namaPengaju = $record->pengaju?->panggilan ?? 'Pengaju';
        $linkKeAksi = config("app.url") . "/a/pembayaran/pengajuans?activeTab=PPK";

        // BUAT LINK PERSETUJUAN CEPAT
        $linkCepat = self::generateApprovalLink($record, 'ppk_approve');
        $pesanLinkCepat = $linkCepat ? "\n\n*PILIHAN CEPAT:*\nKlik link ini untuk *menyetujui tanpa catatan*:\n$linkCepat" : "";

        $message = "*Pengajuan Baru | DOKTER-V* \n \nHalo, $namaPanggilanPpk \nAda pengajuan pembayaran baru dari *$namaPengaju* nih! \n\nUraian: {$record->uraian_pengajuan} \nNominal: " . self::toRupiah($record->nominal_pengajuan) . " \n\nBuka link ini untuk memeriksa dan melakukan *Aksi PPK* ya:\n$linkKeAksi" . $pesanLinkCepat . "\n\nSemangat!!";

        $targetWa = self::getWhatsappTargetNumber($userPpk->pegawai?->nomor_wa);
        if ($targetWa) {
            WhatsappNotifier::send($targetWa, $message, 'whatsapp_notify_pengajuan_baru');
        }
    }

    // =========================================================================
    // PROSES TANGGAPAN DARI PENGAJU (SETELAH DITOLAK)
    // =========================================================================

    public static function tanggapi(array $data, Pengajuan $record) {
        try {
            // Tentukan siapa yang menolak sebelumnya untuk dikembalikan kesana
            if ($record->status_pengajuan_ppk_id == Constants::STATUS_DITOLAK) {
                $data["posisi_dokumen_id"] = Constants::POSISI_PPK;
            } else if ($record->status_pengajuan_ppspm_id == Constants::STATUS_DITOLAK) {
                $data["posisi_dokumen_id"] = Constants::POSISI_PPSPM;
            } else if ($record->status_pengajuan_bendahara_id == Constants::STATUS_DITOLAK) {
                $data["posisi_dokumen_id"] = Constants::POSISI_BENDAHARA;
            }

            $allowedAttributes = [
                'posisi_dokumen_id',
                'tanggapan_pengaju_ke_ppk',
                'tanggapan_pengaju_ke_ppspm',
                'tanggapan_pengaju_ke_bendahara',
            ];
            $cleanData = array_intersect_key($data, array_flip($allowedAttributes));
            $record->update($cleanData);
            self::tanggapiNotifier($record, $cleanData); // $data dibutuhkan untuk tanggapan terbaru

            Notification::make()->success()->title("Berhasil memberi tanggapan")->send();
        } catch (Throwable $th) {
            Notification::make()->danger()->title("Tanggapan gagal: " . $th->getMessage())->send();
        }
    }

    private static function tanggapiNotifier(Pengajuan $record, array $data) {
        $pengaju = $record->pengaju?->panggilan ?? 'Pengaju';
        $message = "";
        $originalTargetWa = null;
        $link = "";
        $pemeriksa = "";
        $jabatan = "";
        $catatanSebelumnya = "";
        $tanggapanPengaju = "";

        if ($record->posisi_dokumen_id == Constants::POSISI_PPK) {
            $ppk = Pegawai::getPpkByDate($record->tanggal_pengajuan ?? $record->created_at);
            $userPemeriksa = $ppk?->user;
            $pemeriksa = $userPemeriksa?->pegawai?->panggilan ?? 'PPK';
            $jabatan = "PPK";
            $originalTargetWa = $userPemeriksa?->pegawai?->nomor_wa;
            $catatanSebelumnya = $record->catatan_ppk;
            $tanggapanPengaju = $data['tanggapan_pengaju_ke_ppk'] ?? $record->tanggapan_pengaju_ke_ppk;
            $link = config("app.url") . "/a/pembayaran/pengajuans?activeTab=PPK";
        } else if ($record->posisi_dokumen_id == Constants::POSISI_PPSPM) {
            $userPemeriksa = User::getPpspm()->first();
            $pemeriksa = $userPemeriksa?->pegawai?->panggilan ?? 'PPSPM';
            $jabatan = "PPSPM";
            $originalTargetWa = $userPemeriksa?->pegawai?->nomor_wa;
            $catatanSebelumnya = $record->catatan_ppspm;
            $tanggapanPengaju = $data['tanggapan_pengaju_ke_ppspm'] ?? $record->tanggapan_pengaju_ke_ppspm;
            $link = config("app.url") . "/a/pembayaran/pengajuans?activeTab=PPSPM";
        } else if ($record->posisi_dokumen_id == Constants::POSISI_BENDAHARA) {
            $userPemeriksa = User::getBendahara()->first();
            $pemeriksa = $userPemeriksa?->pegawai?->panggilan ?? 'Bendahara';
            $jabatan = "Bendahara";
            $originalTargetWa = $userPemeriksa?->pegawai?->nomor_wa;
            $catatanSebelumnya = $record->catatan_bendahara;
            $tanggapanPengaju = $data['tanggapan_pengaju_ke_bendahara'] ?? $record->tanggapan_pengaju_ke_bendahara;
            $link = config("app.url") . "/a/pembayaran/pengajuans?activeTab=Bendahara";
        }

        // MODIFIKASI: Gunakan helper untuk menentukan target WA
        $targetWa = self::getWhatsappTargetNumber($originalTargetWa);
        if ($targetWa) {
            $message = "*Tanggapan Pengaju | DOKTER-V* \n\nHalo, *$pemeriksa*,\nPengajuan dengan uraian '{$record->uraian_pengajuan}' sudah ditanggapi oleh *$pengaju*.\n\nHasil pemeriksaanmu sebelumnya:\n\"*$catatanSebelumnya*\"\n\nTanggapan dari *$pengaju*:\n\"*$tanggapanPengaju*\"\n\nSilakan periksa kembali dan lanjutkan proses dengan *Aksi $jabatan* di link berikut:\n\n$link\n\nSemangat!";
            WhatsappNotifier::send($targetWa, $message, 'whatsapp_notify_tanggapan_pengaju');
        }
    }

    // =========================================================================
    // PROSES PEMERIKSAAN (PPK, PPSPM, BENDAHARA)
    // =========================================================================

    private static function handlePemeriksaan(string $role, array $data, Pengajuan $record) {
        try {
            $statusField = "status_pengajuan_{$role}_id";
            $statusId = $data[$statusField] ?? null;

            if (Constants::isDisetujui($statusId)) {
                $nextPosition = ($role == 'ppk') ? Constants::POSISI_PPSPM : (($role == 'ppspm') ? Constants::POSISI_BENDAHARA : Constants::POSISI_BENDAHARA);
                $data['posisi_dokumen_id'] = $nextPosition;
            } elseif ($statusId == Constants::STATUS_DITOLAK) {
                $data['posisi_dokumen_id'] = Constants::POSISI_PENGAJU;
            }

            $structuredNote = self::buildStructuredChecklistNotes($role, $data);
            if ($structuredNote !== null) {
                $data["catatan_{$role}"] = $structuredNote;
            }

            $allowedAttributes = [
                'posisi_dokumen_id',
                $statusField,
                "catatan_{$role}",
            ];
            $cleanData = array_intersect_key($data, array_flip($allowedAttributes));
            $record->update($cleanData);
            self::pemeriksaanNotifier($role, $record);

            Notification::make()->success()->title("Hasil pemeriksaan berhasil disimpan")->send();
        } catch (Throwable $th) {
            Notification::make()->danger()->title("Gagal menyimpan hasil pemeriksaan: " . $th->getMessage())->send();
        }
    }

    /**
     * Merangkum hasil checklist dokumen (KAK, Nominatif, FP, Bukti Pengeluaran, SK, Bukti Lainnya)
     * beserta catatan tambahan pemeriksa menjadi satu teks terstruktur.
     */
    public static function buildStructuredChecklistNotes(string $role, array $data): ?string
    {
        $checklistLines = [];
        $definitions = \App\Filament\Resources\Sipancong\PengajuanResource\Forms\PengajuanForms::checklistItemDefinitions();

        foreach ($definitions as $key => $config) {
            $status = $data["checklist_{$key}"] ?? null;
            if (! $status || ! in_array($status, $config['note_triggers'], true)) {
                continue;
            }

            $statusLabel = $config['options'][$status] ?? $status;
            $itemNote = trim((string) ($data["catatan_checklist_{$key}"] ?? ''));
            $checklistLines[] = $itemNote !== ''
                ? "- {$config['label']} ({$statusLabel}): {$itemNote}"
                : "- {$config['label']} ({$statusLabel})";
        }

        $generalNote = trim((string) ($data["catatan_{$role}"] ?? ''));

        if ($checklistLines === [] && $generalNote === '') {
            return null;
        }

        $parts = [];
        if ($checklistLines !== []) {
            $parts[] = "Rincian Checklist:\n" . implode("\n", $checklistLines);
        }
        if ($generalNote !== '') {
            $parts[] = $checklistLines !== [] ? "Catatan Tambahan: {$generalNote}" : $generalNote;
        }

        return implode("\n\n", $parts);
    }

    public static function pemeriksaanPpk(array $data, Pengajuan $record) {
        self::handlePemeriksaan('ppk', $data, $record);
    }

    public static function pemeriksaanPpspm(array $data, Pengajuan $record) {
        self::handlePemeriksaan('ppspm', $data, $record);
    }

    public static function pemeriksaanBendahara(array $data, Pengajuan $record) {
        self::handlePemeriksaan('bendahara', $data, $record);
    }

    private static function pemeriksaanNotifier(string $role, Pengajuan $record) {
        $statusField = "status_pengajuan_{$role}_id";
        $catatanField = "catatan_{$role}";
        $statusId = $record->$statusField;
        $catatan = $record->$catatanField;
        $uraian = $record->uraian_pengajuan;
        $nominal = self::toRupiah($record->nominal_pengajuan);
        $pengaju = $record->pengaju?->panggilan ?? 'Pengaju';
        $originalTargetWa = null;
        $message = "";

        $pemeriksaUser = ($role == 'ppk') ? (Pegawai::getPpkByDate($record->tanggal_pengajuan ?? $record->created_at)?->user) : (($role == 'ppspm') ? User::getPpspm()->first() : User::getBendahara()->first());
        $namaPemeriksa = $pemeriksaUser?->pegawai?->panggilan ?? strtoupper($role);

        if ($statusId == Constants::STATUS_DITOLAK) {
            $originalTargetWa = $record->pengaju?->nomor_wa;
            $link = config("app.url") . "/a/pembayaran/pengajuans?activeTab=Pengaju";
            $message = "*Perlu Perbaikan | DOKTER-V* \n\nHalo, *$pengaju*,\nPengajuanmu '$uraian' (Nominal: $nominal) telah diperiksa oleh *$namaPemeriksa* sebagai " . strtoupper($role) . ".\n\nCatatan dari beliau:\n\"*$catatan*\"\n\nSilakan buka link berikut untuk melakukan *Perbaikan* atau memberi *Tanggapan*:\n\n$link\n\nSemangat!!";
        } elseif (Constants::isDisetujui($statusId)) {
            $catatanTambahan = "";
            if ($statusId == Constants::STATUS_DISETUJUI_DENGAN_CATATAN) {
                $catatanTambahan = "\n\n*Dengan Catatan*:\n\"*$catatan*\"";
            }

            if ($role == 'ppk') {
                $userPenerima = User::getPpspm()->first();
                $namaPenerima = $userPenerima?->pegawai?->panggilan ?? 'PPSPM';
                $originalTargetWa = $userPenerima?->pegawai?->nomor_wa;
                $link = config("app.url") . "/a/pembayaran/pengajuans?activeTab=PPSPM";

                // BUAT LINK PERSETUJUAN CEPAT UNTUK PPSPM
                $linkCepat = self::generateApprovalLink($record, 'ppspm_approve');
                $pesanLinkCepat = $linkCepat ? "\n\n*PILIHAN CEPAT:*\nKlik link ini untuk *menyetujui tanpa catatan*:\n$linkCepat" : "";

                $message = "*Pengajuan Baru | DOKTER-V* \n\nHalo, $namaPenerima,\nAda pengajuan dari *$pengaju* yang sudah disetujui PPK.\n\nUraian: $uraian\nNominal: $nominal" . $catatanTambahan . "\n\nSilakan lanjutkan proses dengan *Aksi PPSPM*:\n$link" . $pesanLinkCepat . "\n\nSemangat!";
            } elseif ($role == 'ppspm') {
                $userPenerima = User::getBendahara()->first();
                $namaPenerima = $userPenerima?->pegawai?->panggilan ?? 'Bendahara';
                $originalTargetWa = $userPenerima?->pegawai?->nomor_wa;
                $link = config("app.url") . "/a/pembayaran/pengajuans?activeTab=Bendahara";

                // --- PERBAIKAN DIMULAI ---
                // BUAT LINK PERSETUJUAN CEPAT UNTUK BENDAHARA
                $linkCepat = self::generateApprovalLink($record, 'bendahara_approve');
                $pesanLinkCepat = $linkCepat ? "\n\n*PILIHAN CEPAT:*\nKlik link ini untuk *menyetujui tanpa catatan*:\n$linkCepat" : "";
                // --- PERBAIKAN SELESAI ---

                $message = "*Pengajuan Baru | DOKTER-V* \n\nHalo, $namaPenerima,\nAda pengajuan dari *$pengaju* yang sudah disetujui PPSPM.\n\nUraian: $uraian\nNominal: $nominal" . $catatanTambahan . "\n\nSilakan lanjutkan proses dengan *Aksi Bendahara*:\n$link" . $pesanLinkCepat . "\n\nSemangat!";
            } elseif ($role == 'bendahara') {
                $originalTargetWa = $record->pengaju?->nomor_wa;
                $pesanFinalCatatan = "";
                if (
                    $record->status_pengajuan_ppk_id == Constants::STATUS_DISETUJUI_DENGAN_CATATAN ||
                    $record->status_pengajuan_ppspm_id == Constants::STATUS_DISETUJUI_DENGAN_CATATAN ||
                    $record->status_pengajuan_bendahara_id == Constants::STATUS_DISETUJUI_DENGAN_CATATAN
                ) {
                    $pesanFinalCatatan = "\n\n*PENTING:*\nWalaupun pengajuan sudah disetujui, masih terdapat beberapa catatan yang perlu Anda penuhi. Pengajuan ini baru dianggap benar-benar selesai setelah semua catatan terpenuhi.";
                }
                $message = "*Pengajuan Selesai Diperiksa! | DOKTER-V* \n\nHalo, *$pengaju*,\nKabar baik! Pengajuanmu '$uraian' (Nominal: $nominal) *sudah disetujui Bendahara*! \n\nSelanjutnya, pengajuanmu akan diproses untuk pembayaran." . $catatanTambahan . "\n\nAku akan kabari lagi kalau dananya sudah dicairkan ya." . $pesanFinalCatatan . "\n\nSemangat!!";
            }
        }

        $targetWa = self::getWhatsappTargetNumber($originalTargetWa);
        if ($targetWa && $message) {
            WhatsappNotifier::send($targetWa, $message, 'whatsapp_notify_hasil_pemeriksaan');
        }
    }

    // =========================================================================
    // PROSES PEMBAYARAN OLEH BENDAHARA
    // =========================================================================

    public static function pemrosesanBendahara(array $data, Pengajuan $record) {
        try {
            $statusPembayaranId = $data['status_pembayaran_id'] ?? null;
            $tanggalPembayaran = $data['tanggal_pembayaran'] ?? now()->toDateString();

            if (\Illuminate\Support\Carbon::parse($tanggalPembayaran)->isFuture()) {
                Notification::make()->danger()->title("Tanggal pembayaran tidak boleh di masa depan.")->send();
                return;
            }

            if (Constants::isSelesaiDibayar($statusPembayaranId)) {
                $data['posisi_dokumen_id'] = Constants::POSISI_SELESAI;
                $data['nominal_dibayarkan'] = $data['nominal_dibayarkan'] ?? $record->nominal_pengajuan;
                $data['nominal_dikembalikan'] = $data['nominal_dikembalikan'] ?? 0;
            } else {
                $data['posisi_dokumen_id'] = Constants::POSISI_BENDAHARA;
            }

            $data['tanggal_pembayaran'] = $tanggalPembayaran;

            $allowedAttributes = [
                'status_pembayaran_id',
                'posisi_dokumen_id',
                'nominal_dibayarkan',
                'nominal_dikembalikan',
                'jenis_dokumen_id',
                'nomor_dokumen',
                'tanggal_pembayaran',
            ];
            $cleanData = array_intersect_key($data, array_flip($allowedAttributes));
            $record->update($cleanData);

            if (Constants::isSelesaiDibayar($statusPembayaranId)) {
                self::syncDisbursedToUpstream($record);
                self::pemrosesanBendaharaNotifier($record);
            }

            Notification::make()->success()->title("Status pembayaran berhasil diperbarui")->send();
        } catch (Throwable $th) {
            Notification::make()->danger()->title("Gagal menyimpan status pembayaran: " . $th->getMessage())->send();
        }
    }

    /**
     * Sinkronkan status cair ke Penugasan/Matriks hulu bila pengajuan pembayaran terhubung ke `kegiatan_id`.
     */
    public static function syncDisbursedToUpstream(Pengajuan $record): int {
        if (empty($record->kegiatan_id)) {
            return 0;
        }

        return DB::table('riwayat_pengajuans')
            ->whereIn('penugasan_id', function ($sub) use ($record) {
                $sub->select('id')->from('penugasans')->where('kegiatan_id', $record->kegiatan_id);
            })
            ->where('status', \App\Supports\Constants::STATUS_PENGAJUAN_DIKUMPULKAN)
            ->update([
                'status' => \App\Supports\Constants::STATUS_PENGAJUAN_DICAIRKAN,
                'tgl_pencairan' => $record->tanggal_pembayaran ?? now(),
                'updated_at' => now(),
            ]);
    }

    /**
     * Default toggle kirim WA saat pencairan massal (diambil dari tabel settings).
     */
    public static function defaultKirimWa(): bool {
        return (bool) Setting::get('sipancong_default_kirim_wa', false);
    }

    private static function pemrosesanBendaharaNotifier(Pengajuan $record) {
        $namaPengaju = $record->pengaju?->panggilan ?? 'Pengaju';
        $originalTargetWa = $record->pengaju?->nomor_wa;
        $uraian = $record->uraian_pengajuan;
        $nominal = self::toRupiah($record->nominal_dibayarkan ?? $record->nominal_pengajuan);

        // MODIFIKASI: Gunakan helper untuk menentukan target WA
        $targetWa = self::getWhatsappTargetNumber($originalTargetWa);
        if ($targetWa) {
            $message = "*Pengajuan Cair! | DOKTER-V* \n \nHalo, *$namaPengaju*,\nPengajuanmu dengan uraian '$uraian' sebesar *$nominal* sudah dicairkan oleh Bendahara!\n\nTerima kasih sudah menggunakan Dokter-V untuk memperlancar proses pembayaran ini.\n\nSemangat!!";
            WhatsappNotifier::send($targetWa, $message, 'whatsapp_notify_pencairan');
        }
    }

    // =========================================================================
    // FUNGSI LAIN-LAIN (TIDAK ADA PERUBAHAN DI SINI)
    // =========================================================================

    // ... (Sisa kode dari ubahPengajuan sampai akhir tidak perlu diubah) ...
    public static function ubahPengajuan(array $data, Pengajuan $record) {
        try {
            $allowedAttributes = [
                'nip_penanggung_jawab',
                'sub_fungsi_id',
                'kegiatan_manmit_id',
                'kegiatan_id',
                'jenis_belanja_kode',
                'uraian_pengajuan',
                'nomor_form_pembayaran',
                'nomor_detail_fa',
                'nominal_pengajuan',
                'tanggal_pengajuan',
                'link_folder_dokumen',
            ];
            $cleanData = array_intersect_key($data, array_flip($allowedAttributes));
            $record->update($cleanData);
            Notification::make()->success()->title("Berhasil menyimpan perubahan")->send();
        } catch (Throwable $th) {
            Notification::make()->danger()->title("Gagal menyimpan perubahan: " . $th->getMessage())->send();
        }
    }

    public static function canShowPengajuActions(Pengajuan $record): bool {
        $user = auth()->user();
        return ($user->pegawai?->nip == $record->nip_pengaju) && $record->posisi_dokumen_id == Constants::POSISI_PENGAJU;
    }

    public static function canShowPpkActions(Pengajuan $record): bool {
        return $record->posisi_dokumen_id == Constants::POSISI_PPK;
    }

    public static function canShowPpspmActions(Pengajuan $record): bool {
        return $record->posisi_dokumen_id == Constants::POSISI_PPSPM;
    }

    private static function areAllVerificationsApproved(Pengajuan $record): bool {
        return Constants::isDisetujui($record->status_pengajuan_ppk_id) &&
            Constants::isDisetujui($record->status_pengajuan_ppspm_id) &&
            Constants::isDisetujui($record->status_pengajuan_bendahara_id);
    }

    public static function canShowBendaharaVerificationAction(Pengajuan $record): bool {
        return
            $record->posisi_dokumen_id == Constants::POSISI_BENDAHARA &&
            !self::areAllVerificationsApproved($record);
    }

    public static function canShowBendaharaPaymentAction(Pengajuan $record): bool {
        return
            $record->posisi_dokumen_id == Constants::POSISI_BENDAHARA &&
            self::areAllVerificationsApproved($record);
    }

    public static function jumlahPerluPerbaikanPengaju() {
        return Pengajuan::where('posisi_dokumen_id', Constants::POSISI_PENGAJU)->count();
    }
    public static function jumlahPerluPemeriksaanPpk() {
        return Pengajuan::where('posisi_dokumen_id', Constants::POSISI_PPK)->count();
    }
    public static function jumlahPerluPemeriksaanPpspm() {
        return Pengajuan::where('posisi_dokumen_id', Constants::POSISI_PPSPM)->count();
    }
    public static function jumlahPerluPemeriksaanAtauProsesBendahara() {
        return Pengajuan::where('posisi_dokumen_id', Constants::POSISI_BENDAHARA)->count();
    }

    public static function rawPerluPerbaikanPengaju(): string {
        return "posisi_dokumen_id = " . Constants::POSISI_PENGAJU;
    }

    public static function rawPerluPemeriksaanPpk(): string {
        return "posisi_dokumen_id = " . Constants::POSISI_PPK;
    }

    public static function rawPerluPemeriksaanPpspm(): string {
        return "posisi_dokumen_id = " . Constants::POSISI_PPSPM;
    }

    public static function rawPerluAksiBendahara(): string {
        return "posisi_dokumen_id = " . Constants::POSISI_BENDAHARA;
    }

    public static function rawPerluPemeriksaanBendahara(): string {
        return "posisi_dokumen_id = " . Constants::POSISI_BENDAHARA . " AND ( " .
            "status_pengajuan_ppk_id NOT IN (" . Constants::STATUS_DISETUJUI_DENGAN_CATATAN . "," . Constants::STATUS_DISETUJUI_TANPA_CATATAN . ") OR " .
            "status_pengajuan_ppspm_id NOT IN (" . Constants::STATUS_DISETUJUI_DENGAN_CATATAN . "," . Constants::STATUS_DISETUJUI_TANPA_CATATAN . ") OR " .
            "status_pengajuan_bendahara_id NOT IN (" . Constants::STATUS_DISETUJUI_DENGAN_CATATAN . "," . Constants::STATUS_DISETUJUI_TANPA_CATATAN . ") )";
    }

    public static function rawPerluProsesBendahara(): string {
        return "posisi_dokumen_id = " . Constants::POSISI_BENDAHARA . " AND " .
            "status_pengajuan_ppk_id IN (" . Constants::STATUS_DISETUJUI_DENGAN_CATATAN . "," . Constants::STATUS_DISETUJUI_TANPA_CATATAN . ") AND " .
            "status_pengajuan_ppspm_id IN (" . Constants::STATUS_DISETUJUI_DENGAN_CATATAN . "," . Constants::STATUS_DISETUJUI_TANPA_CATATAN . ") AND " .
            "status_pengajuan_bendahara_id IN (" . Constants::STATUS_DISETUJUI_DENGAN_CATATAN . "," . Constants::STATUS_DISETUJUI_TANPA_CATATAN . ")";
    }

    public static function rawSelesai(): string {
        return "posisi_dokumen_id = " . Constants::POSISI_SELESAI;
    }

    public static function jumlahPerluPemeriksaanBendahara(): int {
        return Pengajuan::where('posisi_dokumen_id', Constants::POSISI_BENDAHARA)
            ->where(function ($query) {
                $query->where('status_pengajuan_ppk_id', '!=', Constants::STATUS_DISETUJUI_TANPA_CATATAN)
                    ->where('status_pengajuan_ppk_id', '!=', Constants::STATUS_DISETUJUI_DENGAN_CATATAN)
                    ->orWhere('status_pengajuan_ppspm_id', '!=', Constants::STATUS_DISETUJUI_TANPA_CATATAN)
                    ->orWhere('status_pengajuan_ppspm_id', '!=', Constants::STATUS_DISETUJUI_DENGAN_CATATAN)
                    ->orWhereNull('status_pengajuan_bendahara_id');
            })
            ->count();
    }

    public static function jumlahPerluProsesBendahara(): int {
        return Pengajuan::where('posisi_dokumen_id', Constants::POSISI_BENDAHARA)
            ->whereIn('status_pengajuan_ppk_id', [Constants::STATUS_DISETUJUI_TANPA_CATATAN, Constants::STATUS_DISETUJUI_DENGAN_CATATAN])
            ->whereIn('status_pengajuan_ppspm_id', [Constants::STATUS_DISETUJUI_TANPA_CATATAN, Constants::STATUS_DISETUJUI_DENGAN_CATATAN])
            ->whereIn('status_pengajuan_bendahara_id', [Constants::STATUS_DISETUJUI_TANPA_CATATAN, Constants::STATUS_DISETUJUI_DENGAN_CATATAN])
            ->count();
    }

    public static function jumlahSelesaiSubfungsi(string $namaSubfungsi): int {
        $query = Pengajuan::whereHas("subfungsi", function ($q) use ($namaSubfungsi) {
            $q->where("nama", $namaSubfungsi);
        });

        $total = (clone $query)->count();
        if ($total === 0) {
            return 0;
        }

        $selesai = (clone $query)->where('posisi_dokumen_id', Constants::POSISI_SELESAI)->count();

        return round(($selesai / $total) * 100);
    }
}
