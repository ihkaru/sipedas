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
        $previousLimit = (int) ini_get('max_execution_time');

        try {
            @set_time_limit(0);
            @ini_set('max_execution_time', '0');

            $service = new AIService();
            $effectiveTimeout = $service->prepareExecutionEnvironment();

            // Effective timeout should be positive and <= configured timeout
            $this->assertGreaterThan(0, $effectiveTimeout);
            $this->assertLessThanOrEqual(25, $effectiveTimeout);

            // Must NEVER downgrade unlimited (0) execution time into a finite worker-poisoning timer
            $this->assertSame(
                0,
                (int) ini_get('max_execution_time'),
                'prepareExecutionEnvironment() must preserve unlimited (0) max_execution_time'
            );
        } finally {
            @set_time_limit($previousLimit);
            @ini_set('max_execution_time', (string) $previousLimit);
        }
    }

    public function test_aiservice_does_not_mutate_execution_time_inside_frankenphp_worker(): void
    {
        $previousLimit = (int) ini_get('max_execution_time');
        $hadFrankenphpFlag = array_key_exists('FRANKENPHP_WORKER', $_SERVER);
        $previousFrankenphpFlag = $_SERVER['FRANKENPHP_WORKER'] ?? null;

        try {
            $_SERVER['FRANKENPHP_WORKER'] = '1';
            @set_time_limit(30);
            @ini_set('max_execution_time', '30');

            Config::set('services.ai.timeout', 60);
            Config::set('services.ai.execution_time_limit', 120);

            $service = new AIService();
            $effectiveTimeout = $service->prepareExecutionEnvironment();

            $this->assertSame(30, (int) ini_get('max_execution_time'));
            $this->assertSame(27, $effectiveTimeout);
        } finally {
            if ($hadFrankenphpFlag) {
                $_SERVER['FRANKENPHP_WORKER'] = $previousFrankenphpFlag;
            } else {
                unset($_SERVER['FRANKENPHP_WORKER']);
            }
            @set_time_limit($previousLimit);
            @ini_set('max_execution_time', (string) $previousLimit);
        }
    }

    public function test_aiservice_extends_smaller_finite_limit_on_non_worker_sapi_without_lowering_higher_limit(): void
    {
        $previousLimit = (int) ini_get('max_execution_time');
        $hadFrankenphpFlag = array_key_exists('FRANKENPHP_WORKER', $_SERVER);
        $previousFrankenphpFlag = $_SERVER['FRANKENPHP_WORKER'] ?? null;
        $hadOctaneFlag = array_key_exists('LARAVEL_OCTANE', $_SERVER);
        $previousOctaneFlag = $_SERVER['LARAVEL_OCTANE'] ?? null;

        try {
            unset($_SERVER['FRANKENPHP_WORKER'], $_SERVER['LARAVEL_OCTANE']);

            // Case 1: smaller finite limit (30s) should be extended to executionTimeLimit (120s)
            @set_time_limit(30);
            @ini_set('max_execution_time', '30');
            Config::set('services.ai.timeout', 60);
            Config::set('services.ai.execution_time_limit', 120);

            $service = new AIService();
            $effectiveTimeout = $service->prepareExecutionEnvironment();

            $this->assertSame(120, (int) ini_get('max_execution_time'));
            $this->assertSame(60, $effectiveTimeout);

            // Case 2: higher finite limit (300s) must NOT be lowered to 120s
            @set_time_limit(300);
            @ini_set('max_execution_time', '300');

            $serviceHigher = new AIService();
            $serviceHigher->prepareExecutionEnvironment();

            $this->assertSame(300, (int) ini_get('max_execution_time'));
        } finally {
            if ($hadFrankenphpFlag) {
                $_SERVER['FRANKENPHP_WORKER'] = $previousFrankenphpFlag;
            }
            if ($hadOctaneFlag) {
                $_SERVER['LARAVEL_OCTANE'] = $previousOctaneFlag;
            }
            @set_time_limit($previousLimit);
            @ini_set('max_execution_time', (string) $previousLimit);
        }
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
}
