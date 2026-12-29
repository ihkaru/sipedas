<?php

namespace Tests\Feature\Api;

use App\Models\Pegawai;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class PwaCachingAndSyncTest extends TestCase
{
    use RefreshDatabase;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        Config::set('pwa.enabled', true);

        Pegawai::create([
            'nama' => 'Test Pegawai',
            'nip' => '199501012020011001',
            'nip9' => '340099001',
            'golongan' => 'a',
            'pangkat' => 'III',
            'jabatan' => 'Statistisi Ahli Pertama',
            'email' => 'cache.test@bps.go.id',
            'unit_kerja' => 'Statistik Produksi',
            'panggilan' => 'Test',
            'nomor_wa' => '081234567899',
        ]);

        $user = User::factory()->create(['email' => 'cache.test@bps.go.id']);
        $this->token = $user->createToken('pwa-cache-test', ['pwa'])->plainTextToken;
    }

    public function test_pwa_get_endpoints_emit_etag_cache_control_vary_and_return_304_on_match(): void
    {
        $headers = ['Authorization' => "Bearer {$this->token}"];

        $first = $this->getJson('/api/pwa/dashboard', $headers)->assertOk();
        $etag = $first->headers->get('ETag');
        $this->assertNotEmpty($etag);
        $this->assertNotEmpty($first->headers->get('X-Server-Time'));
        $this->assertStringContainsString('private', (string) $first->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-cache', (string) $first->headers->get('Cache-Control'));
        $this->assertStringContainsString('Authorization', (string) $first->headers->get('Vary'));

        // Strong match -> 304 empty body
        $second = $this->get('/api/pwa/dashboard', array_merge($headers, [
            'If-None-Match' => $etag,
        ]));
        $second->assertStatus(304);
        $this->assertSame($etag, $second->headers->get('ETag'));
        $this->assertSame('', $second->getContent());

        // Weak ETag & comma-separated list per RFC 9110 -> 304
        $this->get('/api/pwa/dashboard', array_merge($headers, [
            'If-None-Match' => '"other-tag", W/'.$etag,
        ]))->assertStatus(304);
    }

    public function test_pwa_jadwal_translok_supports_since_delta_sync_and_rejects_invalid_timestamp(): void
    {
        $headers = ['Authorization' => "Bearer {$this->token}"];

        $this->getJson('/api/pwa/jadwal-translok?since=2026-12-01T00:00:00Z', $headers)
            ->assertOk()
            ->assertHeader('ETag');

        $this->getJson('/api/pwa/jadwal-translok?since=not-a-date', $headers)
            ->assertStatus(422);
    }

    public function test_cors_exposes_etag_and_server_time_headers(): void
    {
        $exposed = config('cors.exposed_headers', []);
        $this->assertContains('ETag', $exposed);
        $this->assertContains('X-Server-Time', $exposed);
        $this->assertContains('Last-Modified', $exposed);
    }
}
