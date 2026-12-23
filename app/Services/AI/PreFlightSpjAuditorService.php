<?php

namespace App\Services\AI;

use App\Models\Sipancong\Pengajuan;
use App\Services\Sipancong\GdriveChecklistService;

/**
 * Pre-Flight Auditor deterministik (soft warning) sebelum berkas masuk meja PPSPM.
 */
class PreFlightSpjAuditorService
{
    /**
     * @return array{
     *     ready: bool,
     *     blocking: bool,
     *     checks: list<array{kode: string, label: string, ok: bool, pesan: string}>,
     *     warnings: list<string>
     * }
     */
    public function audit(Pengajuan $pengajuan): array
    {
        $pengajuan->loadMissing(['kegiatan.penugasans', 'aturanJenisBelanja']);
        $checks = [];
        $warnings = [];

        $hasFp = ! empty(trim((string) $pengajuan->nomor_form_pembayaran));
        $checks[] = [
            'kode' => 'fp_bos',
            'label' => 'Nomor Form Permintaan (FP) BOS',
            'ok' => $hasFp,
            'pesan' => $hasFp ? "FP #{$pengajuan->nomor_form_pembayaran}" : 'Nomor FP belum terisi.',
        ];

        $hasFa = ! empty(trim((string) $pengajuan->nomor_detail_fa));
        $checks[] = [
            'kode' => 'detail_fa',
            'label' => 'Nomor Detail FA',
            'ok' => $hasFa,
            'pesan' => $hasFa ? "FA #{$pengajuan->nomor_detail_fa}" : 'Detail FA belum terisi.',
        ];

        $hasGdrive = GdriveChecklistService::isValidGoogleDriveUrl($pengajuan->link_folder_dokumen);
        $checks[] = [
            'kode' => 'gdrive_link',
            'label' => '1 Link Google Drive valid',
            'ok' => $hasGdrive,
            'pesan' => $hasGdrive ? 'Tautan Google Drive valid.' : 'Link folder dokumen bukan URL Google Drive yang valid.',
        ];

        $nominalOk = ((float) ($pengajuan->nominal_pengajuan ?? 0)) > 0;
        $checks[] = [
            'kode' => 'nominal',
            'label' => 'Nominal Pengajuan > 0',
            'ok' => $nominalOk,
            'pesan' => $nominalOk ? 'Nominal valid.' : 'Nominal pengajuan masih kosong atau 0.',
        ];

        $dateOk = true;
        $dateMsg = 'Tidak ada ST pembanding untuk cek tanggal.';
        if ($pengajuan->kegiatan && $pengajuan->tanggal_pengajuan) {
            $earliestSt = $pengajuan->kegiatan->penugasans->min('tgl_mulai_tugas');
            if ($earliestSt) {
                $tglFp = date('Y-m-d', strtotime((string) $pengajuan->tanggal_pengajuan));
                $tglSt = date('Y-m-d', strtotime((string) $earliestSt));
                $dateOk = $tglFp >= $tglSt;
                $dateMsg = $dateOk
                    ? "Tanggal FP ({$tglFp}) ≥ ST paling awal ({$tglSt})."
                    : "Tanggal FP ({$tglFp}) lebih awal dari tanggal mulai ST ({$tglSt}) — mohon periksa!";
            }
        }
        $checks[] = [
            'kode' => 'tanggal_vs_st',
            'label' => 'Konsistensi Tanggal FP vs ST',
            'ok' => $dateOk,
            'pesan' => $dateMsg,
        ];

        $hasRule = $pengajuan->aturanJenisBelanja !== null;
        $checks[] = [
            'kode' => 'jenis_belanja',
            'label' => 'Klasifikasi Jenis Belanja (12 Kasus)',
            'ok' => $hasRule,
            'pesan' => $hasRule
                ? $pengajuan->aturanJenisBelanja->nama
                : 'Jenis belanja belum dipilih (opsional namun membantu guardrail PPSPM).',
        ];

        foreach ($checks as $c) {
            if (! $c['ok']) {
                $warnings[] = $c['pesan'];
            }
        }

        if ($pengajuan->aturanJenisBelanja?->banner_warning_sakti) {
            $warnings[] = $pengajuan->aturanJenisBelanja->banner_warning_sakti;
        }

        return [
            'ready' => empty(array_filter($checks, static fn (array $c): bool => ! $c['ok'])),
            'blocking' => false, // Selalu soft warning!
            'checks' => $checks,
            'warnings' => array_values(array_unique($warnings)),
        ];
    }
}
