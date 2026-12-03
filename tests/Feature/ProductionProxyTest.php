<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\InteractsWithTenant;
use Tests\TestCase;

/**
 * Production runs behind Caddy (deploy/Caddyfile): these check the pieces that depend on it —
 * trusted proxy headers, the on-demand certificate check, and the CORS limit.
 */
final class ProductionProxyTest extends TestCase
{
    use InteractsWithTenant;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTenant();

        Route::get('/_proxy-probe', fn (Request $request) => [
            'ip' => $request->ip(),
            'secure' => $request->isSecure(),
            'url' => $request->fullUrl(),
        ]);
    }

    protected function tearDown(): void
    {
        $this->tearDownTenant();
        parent::tearDown();
    }

    public function test_trusted_proxy_headers_give_real_ip_https_and_prefix(): void
    {
        config(['trustedproxy.proxies' => ['172.30.0.0/24']]);

        $this->withServerVariables(['REMOTE_ADDR' => '172.30.0.5'])
            ->withHeaders([
                'X-Forwarded-For' => '203.0.113.7',
                'X-Forwarded-Proto' => 'https',
                'X-Forwarded-Prefix' => '/backend',
            ])
            ->getJson('http://example.test/_proxy-probe')
            ->assertOk()
            ->assertJson([
                'ip' => '203.0.113.7',
                'secure' => true,
                'url' => 'https://example.test/backend/_proxy-probe',
            ]);
    }

    public function test_headers_from_untrusted_address_are_ignored(): void
    {
        config(['trustedproxy.proxies' => ['172.30.0.0/24']]);

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.9'])
            ->withHeaders(['X-Forwarded-For' => '203.0.113.7', 'X-Forwarded-Proto' => 'https'])
            ->getJson('http://example.test/_proxy-probe')
            ->assertOk()
            ->assertJson(['ip' => '198.51.100.9', 'secure' => false]);
    }

    public function test_tls_check_allows_central_and_tenant_domains_only(): void
    {
        $check = fn (string $domain) => $this->get('/api/internal/tls-check?domain='.urlencode($domain));

        $check(config('tenancy.central_domains')[0])->assertOk();
        $check($this->tenantDomain)->assertOk();
        $check(strtoupper($this->tenantDomain))->assertOk();
        $check('not-a-tenant.localhost')->assertNotFound();
        $check('')->assertNotFound();
    }

    public function test_cors_with_root_domain_allows_only_that_domain_and_subdomains(): void
    {
        putenv('CORS_ROOT_DOMAIN=1-2-3-4.sslip.io');

        try {
            config(['cors' => require config_path('cors.php')]);
        } finally {
            putenv('CORS_ROOT_DOMAIN');
        }

        $preflight = fn (string $origin) => $this->call('OPTIONS', '/api/health', [], [], [], [
            'HTTP_ORIGIN' => $origin,
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET',
        ]);

        $this->assertSame('https://acme.1-2-3-4.sslip.io', $preflight('https://acme.1-2-3-4.sslip.io')->headers->get('Access-Control-Allow-Origin'));
        $this->assertSame('https://1-2-3-4.sslip.io', $preflight('https://1-2-3-4.sslip.io')->headers->get('Access-Control-Allow-Origin'));
        $this->assertNull($preflight('https://evil.example.com')->headers->get('Access-Control-Allow-Origin'));
        $this->assertNull($preflight('http://acme.1-2-3-4.sslip.io')->headers->get('Access-Control-Allow-Origin'));
    }
}
