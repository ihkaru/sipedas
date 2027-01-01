<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PwaTelemetryApiTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected User $admin;

    protected string $token;

    protected string $adminToken;

    protected function setUp(): void
    {
        parent::setUp();

        config(['pwa.enabled' => true]);

        Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
        $this->user = User::factory()->create();
        $this->admin = User::factory()->create();
        $this->admin->assignRole('super_admin');

        $this->token = $this->user->createToken('pwa-user', ['pwa'])->plainTextToken;
        $this->adminToken = $this->admin->createToken('pwa-admin', ['pwa'])->plainTextToken;
    }

    public function test_ingest_batch_is_idempotent_and_scrubs_sensitive_properties(): void
    {
        $eventId = (string) Str::uuid();
        $sessionId = (string) Str::uuid();

        $payload = [
            'events' => [
                [
                    'client_event_id' => $eventId,
                    'session_id' => $sessionId,
                    'event_type' => 'screen_view',
                    'event_name' => 'screen_viewed',
                    'screen_name' => '/kamera?signature=secret123',
                    'prev_screen' => '/foto-lapangan',
                    'duration_ms' => 4200,
                    'display_mode' => 'standalone',
                    'theme' => 'dark',
                    'platform' => 'android',
                    'viewport_w' => 390,
                    'properties' => [
                        'mode' => 'camera',
                        'token' => 'should-be-removed',
                        'nip' => '199901012020011001',
                        'signed_url' => 'https://example.test/media/1.jpg?signature=abc',
                    ],
                    'occurred_at' => now()->toIso8601String(),
                ],
                [
                    'client_event_id' => (string) Str::uuid(),
                    'session_id' => $sessionId,
                    'event_type' => 'web_vital',
                    'event_name' => 'LCP',
                    'screen_name' => '/',
                    'properties' => ['value' => 1450],
                    'occurred_at' => now()->toIso8601String(),
                ],
            ],
        ];

        $headers = ['Authorization' => "Bearer {$this->token}"];

        $this->withHeaders($headers)
            ->postJson('/api/pwa/telemetry/events', $payload)
            ->assertStatus(202)
            ->assertJsonPath('data.received', 2)
            ->assertJsonPath('data.accepted', 2)
            ->assertJsonPath('data.deduplicated', 0);

        // Retry batch yang sama -> harus idempoten (deduplicated)
        $this->withHeaders($headers)
            ->postJson('/api/pwa/telemetry/events', $payload)
            ->assertStatus(202)
            ->assertJsonPath('data.accepted', 0)
            ->assertJsonPath('data.deduplicated', 2);

        $this->assertDatabaseHas('pwa_telemetry_events', [
            'client_event_id' => $eventId,
            'screen_name' => '/kamera',
        ]);

        $storedProps = json_decode(
            (string) \DB::table('pwa_telemetry_events')->where('client_event_id', $eventId)->value('properties'),
            true
        );
        $this->assertArrayNotHasKey('token', $storedProps);
        $this->assertArrayNotHasKey('nip', $storedProps);
        $this->assertSame('camera', $storedProps['mode']);
        $this->assertSame('https://example.test/media/1.jpg', $storedProps['signed_url']);
    }

    public function test_summary_endpoint_is_restricted_to_admin_and_returns_aggregates(): void
    {
        $sessionId = (string) Str::uuid();
        $this->withHeaders(['Authorization' => "Bearer {$this->token}"])
            ->postJson('/api/pwa/telemetry/events', [
                'events' => [
                    [
                        'client_event_id' => (string) Str::uuid(),
                        'session_id' => $sessionId,
                        'event_type' => 'navigation',
                        'event_name' => 'route_changed',
                        'prev_screen' => '/',
                        'screen_name' => '/jadwal',
                        'display_mode' => 'standalone',
                        'theme' => 'dark',
                    ],
                    [
                        'client_event_id' => (string) Str::uuid(),
                        'session_id' => $sessionId,
                        'event_type' => 'action',
                        'event_name' => 'camera_shutter',
                        'screen_name' => '/kamera',
                    ],
                ],
            ])->assertStatus(202);

        // User biasa ditolak
        $this->withHeaders(['Authorization' => "Bearer {$this->token}"])
            ->getJson('/api/pwa/telemetry/summary')
            ->assertStatus(403);

        // Admin mendapatkan ringkasan (reset cached Sanctum guard in same test)
        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => "Bearer {$this->adminToken}"])
            ->getJson('/api/pwa/telemetry/summary?days=7')
            ->assertOk()
            ->assertJsonPath('data.overview.total_events', 2)
            ->assertJsonPath('data.overview.active_users', 1)
            ->assertJsonPath('data.top_transitions.0.prev_screen', '/')
            ->assertJsonPath('data.top_transitions.0.screen_name', '/jadwal')
            ->assertJsonPath('data.top_actions.0.event_name', 'camera_shutter');
    }
}
