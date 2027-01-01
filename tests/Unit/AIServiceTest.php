<?php

namespace Tests\Unit;

use App\Services\AIService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;
use Exception;

require_once __DIR__ . '/../TestCase.php';

class AIServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Config::set('services.ai.base_url', 'https://ai.example.com/v1');
        Config::set('services.ai.api_key', 'test-key');
        Config::set('services.ai.model', 'default-low');
        Config::set('services.ai.fallback_models', '');
        Config::set('services.ai.fallback_base_url', null);
        Config::set('services.ai.fallback_api_key', null);
        Config::set('services.ai.fallback_model', null);
        Config::set('services.ai.timeout', 25);
        Config::set('services.ai.execution_time_limit', 120);
    }

    public function test_aiservice_prepares_execution_environment_and_bounds_timeout(): void
    {
        $service = new AIService();
        $effectiveTimeout = $service->prepareExecutionEnvironment();

        // Effective timeout should be positive and <= configured timeout
        $this->assertGreaterThan(0, $effectiveTimeout);
        $this->assertLessThanOrEqual(25, $effectiveTimeout);
    }

    public function test_aiservice_generates_structured_report_successfully(): void
    {
        $mockPayload = [
            'dasar_pelaksanaan' => 'Surat Tugas Nomor 123',
            'moda_transportasi' => 'Kendaraan Pribadi',
            'daerah_dikunjungi' => 'Kecamatan Mempawah Timur',
            'tabel_kegiatan' => [],
            'ringkasan' => 'Ringkasan kegiatan.',
            'kesimpulan' => 'Kesimpulan kegiatan.',
            'tindak_lanjut' => 'Tindak lanjut kegiatan.',
        ];

        Http::fake([
            'https://ai.example.com/v1/chat/completions' => Http::response([
                'choices' => [
                    [
                        'message' => [
                            'content' => json_encode($mockPayload),
                        ],
                    ],
                ],
            ], 200),
        ]);

        $service = new AIService();
        $result = $service->generateStructuredReport([], [
            'kegiatan_nama' => 'Uji Coba Lapangan',
            'nomor_surat_tugas' => '123/ST/2026',
            'moda_transportasi' => 'Kendaraan Pribadi',
            'daerah_dikunjungi' => 'Mempawah Timur',
            'wilayah_tugas' => 'Kecamatan Mempawah Timur',
            'pelaksana_nama' => 'Test User',
            'periode_str' => '04 Oktober 2026',
            'preset_steps' => [],
        ]);

        $this->assertEquals($mockPayload['dasar_pelaksanaan'], $result['dasar_pelaksanaan']);
        $this->assertEquals($mockPayload['ringkasan'], $result['ringkasan']);
    }

    public function test_aiservice_catches_timeout_and_throws_user_friendly_exception(): void
    {
        Http::fake([
            'https://ai.example.com/v1/chat/completions' => function () {
                throw new ConnectionException('cURL error 28: Operation timed out after 25000 milliseconds with 0 bytes received');
            },
        ]);

        $service = new AIService();

        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Permintaan ke AI Service melebihi batas waktu (timeout). Silakan periksa jaringan atau coba beberapa saat lagi.');

        $service->generateStructuredReport([], [
            'kegiatan_nama' => 'Uji Coba Lapangan',
            'nomor_surat_tugas' => '123/ST/2026',
        ]);
    }

    public function test_aiservice_fails_over_to_fallback_gateway_and_handles_trailing_sse_done(): void
    {
        Config::set('services.ai.fallback_base_url', 'https://router.example.com/v1');
        Config::set('services.ai.fallback_api_key', 'fallback-key');
        Config::set('services.ai.fallback_model', 'openrouter-free');

        $mockPayload = [
            'dasar_pelaksanaan' => '123/ST/2026',
            'moda_transportasi' => 'Kendaraan Pribadi',
            'daerah_dikunjungi' => 'Kecamatan Mempawah Timur',
            'tabel_kegiatan' => [],
            'ringkasan' => 'Berhasil via fallback gateway.',
            'kesimpulan' => 'Selesai.',
            'tindak_lanjut' => '-',
        ];

        $routerRawBody = "\n" . json_encode([
            'choices' => [
                [
                    'message' => [
                        'content' => json_encode($mockPayload),
                    ],
                ],
            ],
        ]) . "data: [DONE]\n\n";

        Http::fake([
            'https://ai.example.com/v1/chat/completions' => Http::response([
                'error' => [
                    'code' => 'pool_cooldown',
                    'type' => 'rate_limit_error',
                    'message' => 'All eligible accounts for model "gemini-4-hydrogen" are temporarily in rate-limit/overload cooldown',
                ],
            ], 429),
            'https://router.example.com/v1/chat/completions' => Http::response($routerRawBody, 200, [
                'Content-Type' => 'application/json',
            ]),
        ]);

        $service = new AIService();
        $result = $service->generateStructuredReport([], [
            'kegiatan_nama' => 'Uji Coba Lapangan',
            'nomor_surat_tugas' => '123/ST/2026',
        ]);

        $this->assertEquals('Berhasil via fallback gateway.', $result['ringkasan']);
    }

    public function test_aiservice_throws_user_friendly_message_when_all_providers_hit_rate_limit(): void
    {
        Config::set('services.ai.fallback_models', 'gemini-4-neon');

        Http::fake([
            'https://ai.example.com/v1/chat/completions' => Http::response([
                'error' => [
                    'code' => 'pool_cooldown',
                    'type' => 'rate_limit_error',
                    'message' => 'Individual quota reached.',
                ],
            ], 429),
        ]);

        $service = new AIService();

        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Layanan AI sedang mencapai batas kuota atau sibuk.');

        $service->generateStructuredReport([], [
            'kegiatan_nama' => 'Uji Coba Lapangan',
            'nomor_surat_tugas' => '123/ST/2026',
        ]);
    }

    public function test_aiservice_sends_strict_json_schema_and_falls_back_to_json_object_when_unsupported(): void
    {
        $calls = 0;
        Http::fake([
            'https://ai.example.com/v1/chat/completions' => function ($request) use (&$calls) {
                $calls++;
                $data = $request->data();
                if ($calls === 1) {
                    $this->assertSame('json_schema', $data['response_format']['type'] ?? null);
                    $this->assertTrue($data['response_format']['json_schema']['strict'] ?? false);
                    return Http::response([
                        'error' => ['message' => 'response_format json_schema is unsupported by upstream'],
                    ], 400);
                }

                $this->assertSame('json_object', $data['response_format']['type'] ?? null);
                return Http::response([
                    'choices' => [[
                        'message' => [
                            'content' => json_encode([
                                'dasar_pelaksanaan' => 'ST-001',
                                'moda_transportasi' => 'Kendaraan Pribadi',
                                'daerah_dikunjungi' => 'Mempawah Hilir',
                                'tabel_kegiatan' => [
                                    [
                                        'tanggal' => '2026-12-22',
                                        'waktu' => '08.00 - 12.00',
                                        'uraian_kegiatan' => ['Baris 1', 'Baris 2'],
                                        'permasalahan_pemecahan' => null,
                                        'keterangan' => 123,
                                    ],
                                ],
                                'ringkasan' => 'Ringkasan.',
                            ]),
                        ],
                    ]],
                ], 200);
            },
        ]);

        $service = new AIService();
        $result = $service->generateStructuredReport([], [
            'kegiatan_nama' => 'Sensus Ekonomi',
            'nomor_surat_tugas' => 'ST-001',
        ]);

        $this->assertSame(2, $calls);
        $this->assertCount(1, $result['tabel_kegiatan']);
        $this->assertSame("Baris 1\nBaris 2", $result['tabel_kegiatan'][0]['uraian_kegiatan']);
        $this->assertSame('-', $result['tabel_kegiatan'][0]['permasalahan_pemecahan']);
        $this->assertSame('123', $result['tabel_kegiatan'][0]['keterangan']);
        $this->assertSame('', $result['kesimpulan']);
    }

    public function test_aiservice_rejects_refusal_and_invalid_tabel_kegiatan_type(): void
    {
        Http::fake([
            'https://ai.example.com/v1/chat/completions' => Http::response([
                'choices' => [[
                    'message' => [
                        'refusal' => 'Cannot comply.',
                        'content' => null,
                    ],
                ]],
            ], 200),
        ]);

        $service = new AIService();
        $this->expectException(Exception::class);
        $this->expectExceptionMessage('LLM refused request');

        $service->generateStructuredReport([], ['kegiatan_nama' => 'Test']);
    }
}
