<?php

namespace Tests\Unit;

use App\Services\AI\AiJsonClient;
use App\Services\AI\VisumSoftVerifierService;
use App\Services\AIService;
use App\Services\Sipancong\FpBosParserService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiJsonClientFailoverTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Config::set('services.ai.base_url', 'https://ai.example.com/v1');
        Config::set('services.ai.api_key', 'test-key');
        Config::set('services.ai.model', 'gemini-3.5-flash-lite');
        Config::set('services.ai.fp_parser_model', null);
        Config::set('services.ai.vision_model', null);
        Config::set('services.ai.fallback_models', 'gemini-4-neon,gemini-3.6-flash');
        Config::set('services.ai.fallback_base_url', null);
        Config::set('services.ai.fallback_api_key', null);
        Config::set('services.ai.fallback_model', null);
        Config::set('services.ai.timeout', 20);
        Config::set('services.ai.execution_time_limit', 120);
    }

    public function test_strips_markdown_fences_and_trailing_sse_done(): void
    {
        $rawEnvelope = json_encode([
            'choices' => [[
                'message' => [
                    'content' => "```json\n{\"nomor_form_pembayaran\":\"1484\",\"nomor_detail_fa\":\"000921\",\"uraian_pengajuan\":\"Test\",\"nominal_pengajuan\":680000,\"tanggal_surat\":\"2026-12-18\",\"confidence\":0.95,\"warnings\":[]}\n```",
                ],
            ]],
        ])."data: [DONE]\n\n";

        Http::fake([
            'https://ai.example.com/v1/chat/completions' => Http::response($rawEnvelope, 200),
        ]);

        $res = app(FpBosParserService::class)->parsePdfBytes("%PDF-1.4\nDummy", 'fp.pdf');

        $this->assertSame('1484', $res['nomor_form_pembayaran']);
        $this->assertSame('921', $res['nomor_detail_fa']);
        $this->assertSame(680000, $res['nominal_pengajuan']);
    }

    public function test_fails_over_on_timeout_and_non_json_prose(): void
    {
        $calls = [];
        Http::fake([
            'https://ai.example.com/v1/chat/completions' => function ($request) use (&$calls) {
                $model = $request->data()['model'] ?? '';
                $calls[] = $model;

                if (count($calls) === 1) {
                    throw new ConnectionException('cURL error 28: Operation timed out');
                }
                if (count($calls) === 2) {
                    return Http::response([
                        'choices' => [['message' => ['content' => 'Berdasarkan gambar ini terlihat tanda tangan.']]],
                    ], 200);
                }

                return Http::response([
                    'choices' => [[
                        'message' => [
                            'content' => json_encode([
                                'has_signature' => true,
                                'has_stamp' => false,
                                'has_official_title' => true,
                                'has_respondent_name' => true,
                                'warnings' => [],
                            ]),
                        ],
                    ]],
                ], 200);
            },
        ]);

        $res = app(VisumSoftVerifierService::class)->inspectImageBytes('fake-img', 'image/png');

        $this->assertSame(['gemini-3.5-flash-lite', 'gemini-4-neon', 'gemini-3.6-flash'], $calls);
        $this->assertTrue($res['checked']);
        $this->assertFalse($res['blocking']);
        $this->assertFalse($res['has_stamp']);
    }

    public function test_ai_service_fails_over_on_unknown_model_http_400(): void
    {
        Config::set('services.ai.model', 'default-low');
        Config::set('services.ai.fallback_models', 'gemini-3.5-flash-lite');

        $modelsTried = [];
        Http::fake([
            'https://ai.example.com/v1/chat/completions' => function ($request) use (&$modelsTried) {
                $model = $request->data()['model'] ?? '';
                $modelsTried[] = $model;

                if ($model === 'default-low') {
                    return Http::response(['error' => ['message' => 'unknown model: default-low']], 400);
                }

                return Http::response([
                    'choices' => [[
                        'message' => [
                            'content' => json_encode([
                                'dasar_pelaksanaan' => 'ST-1',
                                'moda_transportasi' => 'Kendaraan Pribadi',
                                'daerah_dikunjungi' => 'Mempawah',
                                'tabel_kegiatan' => [],
                                'ringkasan' => 'OK failover.',
                                'kesimpulan' => 'OK.',
                                'tindak_lanjut' => '-',
                            ]),
                        ],
                    ]],
                ], 200);
            },
        ]);

        $result = (new AIService)->generateStructuredReport([], [
            'kegiatan_nama' => 'Test',
            'nomor_surat_tugas' => 'ST-1',
        ]);

        $this->assertSame(['default-low', 'gemini-3.5-flash-lite'], $modelsTried);
        $this->assertSame('OK failover.', $result['ringkasan']);
    }

    public function test_preferred_model_comes_first_without_duplicates(): void
    {
        Config::set('services.ai.vision_model', 'gemini-4-neon');
        $targets = (new AiJsonClient)->resolveTargets('vision_model');
        $models = array_column($targets, 'model');

        $this->assertSame(['gemini-4-neon', 'gemini-3.5-flash-lite', 'gemini-3.6-flash'], $models);
    }
}
