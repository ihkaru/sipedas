<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class SamlRelaySecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('app.url', 'https://admin-stg.dvlpid.my.id');
        URL::forceRootUrl('https://admin-stg.dvlpid.my.id');
        URL::forceScheme('https');
        config()->set('pwa.enabled', true);
        config()->set('pwa.url', 'https://dokterv.dvlpid.my.id');
        config()->set('pwa.allowed_redirect_urls', [
            'https://dokterv.dvlpid.my.id',
            'http://localhost:5173',
        ]);
        config()->set('saml.sp.entityId', 'https://admin-stg.dvlpid.my.id/saml/metadata');
        config()->set('saml.sp.assertionConsumerService.url', 'https://admin-stg.dvlpid.my.id/saml/acs');
        config()->set('saml.sp.singleLogoutService.url', 'https://admin-stg.dvlpid.my.id/saml/sls');
    }

    protected function tearDown(): void
    {
        URL::forceScheme(null);
        URL::forceRootUrl(null);
        parent::tearDown();
    }

    public function test_saml_login_rejects_external_and_protocol_relative_return_to(): void
    {
        foreach ([
            'https://evil.example/phish',
            '//evil.example/phish',
            'https://admin-stg.dvlpid.my.id.evil.example/a',
            '/saml/acs',
        ] as $unsafeTarget) {
            $response = $this->get('/saml/login?return_to='.urlencode($unsafeTarget));
            $response->assertStatus(302);

            $location = (string) $response->headers->get('Location');
            parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

            $this->assertSame('https://admin-stg.dvlpid.my.id/a', $query['RelayState'] ?? null);
        }
    }

    public function test_pwa_sso_start_forwards_same_origin_complete_url_and_rejects_unlisted_origin(): void
    {
        $validCallback = 'https://dokterv.dvlpid.my.id/auth/callback';
        $res = $this->get('/pwa/sso/start?redirect_uri='.urlencode($validCallback));
        $res->assertStatus(302);

        $samlLoginUrl = (string) $res->headers->get('Location');
        parse_str((string) parse_url($samlLoginUrl, PHP_URL_QUERY), $loginQuery);
        $this->assertStringContainsString('/pwa/sso/complete', (string) ($loginQuery['return_to'] ?? ''));

        $idpRes = $this->get($samlLoginUrl);
        $idpRes->assertStatus(302);
        $idpLocation = (string) $idpRes->headers->get('Location');
        parse_str((string) parse_url($idpLocation, PHP_URL_QUERY), $idpQuery);

        $this->assertStringStartsWith('https://admin-stg.dvlpid.my.id/pwa/sso/complete', (string) ($idpQuery['RelayState'] ?? ''));

        $this->get('/pwa/sso/start?redirect_uri='.urlencode('https://evil.example/auth/callback'))
            ->assertStatus(400);
    }

    public function test_saml_sls_rejects_external_relay_state(): void
    {
        $res = $this->get('/saml/sls?RelayState='.urlencode('https://evil.example/phish'));
        $res->assertRedirect('/a/login?logged_out=1');
    }

    public function test_saml_acs_error_redirects_to_allowed_pwa_callback_only(): void
    {
        $allowedRelay = 'https://admin-stg.dvlpid.my.id/pwa/sso/complete?redirect_uri='.urlencode('https://dokterv.dvlpid.my.id/auth/callback');
        $resAllowed = $this->post('/saml/acs', ['RelayState' => $allowedRelay]);
        $resAllowed->assertStatus(302);

        $target = (string) $resAllowed->headers->get('Location');
        $this->assertStringStartsWith('https://dokterv.dvlpid.my.id/auth/callback?', $target);
        parse_str((string) parse_url($target, PHP_URL_QUERY), $errQuery);
        $this->assertNotEmpty($errQuery['error'] ?? null);
        $this->assertNotEmpty($errQuery['error_description'] ?? null);

        $disallowedRedirectRelay = 'https://admin-stg.dvlpid.my.id/pwa/sso/complete?redirect_uri='.urlencode('https://evil.example/cb');
        $this->post('/saml/acs', ['RelayState' => $disallowedRedirectRelay])
            ->assertRedirect('/a/login');

        $this->post('/saml/acs', ['RelayState' => 'https://evil.example/phish'])
            ->assertRedirect('/a/login');
    }
}
