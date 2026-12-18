<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * @var list<string>
     */
    private const REDUNDANT_COLUMNS = [
        'foto_path',
        'foto_taken_at',
        'foto_latitude',
        'foto_longitude',
        'foto_lokasi_label',
        'catatan_lapangan',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('jadwal_transloks')) {
            return;
        }

        if (Schema::hasColumn('jadwal_transloks', 'foto_path') && Schema::hasTable('laporan_perjadins')) {
            $this->backfillFieldPhotosToLaporanPerjadin();
        }

        $columnsToDrop = array_values(array_filter(
            self::REDUNDANT_COLUMNS,
            static fn (string $col): bool => Schema::hasColumn('jadwal_transloks', $col)
        ));

        if (! empty($columnsToDrop)) {
            Schema::table('jadwal_transloks', function (Blueprint $table) use ($columnsToDrop): void {
                $table->dropColumn($columnsToDrop);
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('jadwal_transloks')) {
            return;
        }

        Schema::table('jadwal_transloks', function (Blueprint $table): void {
            if (! Schema::hasColumn('jadwal_transloks', 'foto_path')) {
                $table->string('foto_path', 255)->nullable()->after('transportasi');
            }
            if (! Schema::hasColumn('jadwal_transloks', 'foto_taken_at')) {
                $table->timestamp('foto_taken_at')->nullable()->after('foto_path');
            }
            if (! Schema::hasColumn('jadwal_transloks', 'foto_latitude')) {
                $table->decimal('foto_latitude', 10, 7)->nullable()->after('foto_taken_at');
            }
            if (! Schema::hasColumn('jadwal_transloks', 'foto_longitude')) {
                $table->decimal('foto_longitude', 10, 7)->nullable()->after('foto_latitude');
            }
            if (! Schema::hasColumn('jadwal_transloks', 'foto_lokasi_label')) {
                $table->string('foto_lokasi_label', 255)->nullable()->after('foto_longitude');
            }
            if (! Schema::hasColumn('jadwal_transloks', 'catatan_lapangan')) {
                $table->text('catatan_lapangan')->nullable()->after('foto_lokasi_label');
            }
        });
    }

    private function backfillFieldPhotosToLaporanPerjadin(): void
    {
        $rows = DB::table('jadwal_transloks')
            ->whereNotNull('foto_path')
            ->whereNotNull('penugasan_id')
            ->orderBy('id')
            ->get();

        foreach ($rows as $row) {
            $fotoPath = trim((string) $row->foto_path);
            if ($fotoPath === '') {
                continue;
            }

            $penugasan = DB::table('penugasans')
                ->where('id', $row->penugasan_id)
                ->first(['id', 'tgl_mulai_tugas', 'tgl_akhir_tugas']);

            if (! $penugasan) {
                continue;
            }

            $existing = DB::table('laporan_perjadins')
                ->where('penugasan_id', $penugasan->id)
                ->first();

            $koordinat = ($row->foto_latitude !== null && $row->foto_longitude !== null)
                ? "{$row->foto_latitude}, {$row->foto_longitude}"
                : null;

            $metaEntry = [
                'taken_at' => $row->foto_taken_at ? Carbon::parse((string) $row->foto_taken_at)->toIso8601String() : null,
                'latitude' => $row->foto_latitude !== null ? (float) $row->foto_latitude : null,
                'longitude' => $row->foto_longitude !== null ? (float) $row->foto_longitude : null,
                'koordinat' => $koordinat,
                'lokasi_label' => $row->foto_lokasi_label ?: null,
                'tanggal' => $row->tanggal ? Carbon::parse((string) $row->tanggal)->toDateString() : null,
                'catatan' => $row->catatan_lapangan ?: null,
            ];

            if ($existing) {
                $fotos = json_decode((string) ($existing->foto_dokumentasi ?? '[]'), true);
                $fotos = is_array($fotos) ? array_values($fotos) : [];
                if (! in_array($fotoPath, $fotos, true)) {
                    $fotos[] = $fotoPath;
                }

                $isi = json_decode((string) ($existing->isi_kegiatan ?? '[]'), true);
                $isi = is_array($isi) ? $isi : [];
                if (! isset($isi['foto_metadata']) || ! is_array($isi['foto_metadata'])) {
                    $isi['foto_metadata'] = [];
                }
                if (! isset($isi['foto_metadata'][$fotoPath])) {
                    $isi['foto_metadata'][$fotoPath] = $metaEntry;
                }

                DB::table('laporan_perjadins')
                    ->where('id', $existing->id)
                    ->update([
                        'foto_dokumentasi' => json_encode($fotos),
                        'isi_kegiatan' => json_encode($isi),
                        'updated_at' => now(),
                    ]);
            } else {
                $tanggalLaporan = $penugasan->tgl_akhir_tugas
                    ?? $penugasan->tgl_mulai_tugas
                    ?? $row->tanggal
                    ?? now()->toDateString();

                $isi = [
                    'mode_laporan' => 'harian',
                    'foto_metadata' => [
                        $fotoPath => $metaEntry,
                    ],
                ];

                DB::table('laporan_perjadins')->insert([
                    'penugasan_id' => $penugasan->id,
                    'tanggal_laporan' => Carbon::parse((string) $tanggalLaporan)->toDateString(),
                    'isi_kegiatan' => json_encode($isi),
                    'hasil_kegiatan' => null,
                    'foto_dokumentasi' => json_encode([$fotoPath]),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }
};
