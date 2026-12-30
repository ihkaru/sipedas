<?php

namespace Tests\Feature;

use App\Http\Middleware\FilamentTelemetryMiddleware;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class FilamentTelemetryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
    }

    public function test_filament_web_session_can_ingest_telemetry_events_and_admin_can_view_summary(): void
    {
        $user = User::factory()->create();
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');

        $eventId = (string) Str::uuid();
        $this->actingAs($user)
            ->postJson('/a/telemetry/events', [
                'events' => [
                    [
                        'client_event_id' => $eventId,
                        'session_id' => 'web-sess-1',
                        'event_type' => 'action',
                        'event_name' => 'fi_action_click',
                        'screen_name' => '/a/penugasans/42/edit',
                        'platform' => 'web_filament',
                        'app_version' => 'filament-5',
                        'properties' => ['channel' => 'filament', 'label' => 'Simpan'],
                    ],
                ],
            ])
            ->assertStatus(202)
            ->assertJsonPath('data.accepted', 1);

        $this->actingAs($user)
            ->getJson('/a/telemetry/summary?days=7')
            ->assertStatus(403);

        $this->actingAs($admin)
            ->getJson('/a/telemetry/summary?days=7')
            ->assertOk()
            ->assertJsonPath('data.overview.total_events', 1)
            ->assertJsonPath('data.top_actions.0.event_name', 'fi_action_click');
    }

    public function test_terminable_middleware_logs_filament_request_without_blocking_response(): void
    {
        $user = User::factory()->create();
        $request = Request::create('/a/penugasans/123/edit', 'GET');
        $request->setUserResolver(fn () => $user);

        $middleware = app(FilamentTelemetryMiddleware::class);
        $response = $middleware->handle($request, fn () => new Response('ok', 200));
        $this->assertSame(200, $response->getStatusCode());

        $middleware->terminate($request, $response);

        $this->assertDatabaseHas('pwa_telemetry_events', [
            'user_id' => $user->id,
            'event_type' => 'api_perf',
            'screen_name' => '/a/penugasans/:id/edit',
            'platform' => 'web_filament',
        ]);
    }
}
