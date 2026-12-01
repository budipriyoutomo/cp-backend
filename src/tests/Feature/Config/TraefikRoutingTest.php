<?php

namespace Tests\Feature\Config;

use Tests\TestCase;

/**
 * Frontend production (https://cps.maharasa.id) memanggil
 * api.cps.maharasa.id. Selama domain itu tidak ada di router Traefik,
 * preflight dijawab Traefik sendiri dengan "404 page not found" tanpa header
 * CORS. Request tidak pernah sampai ke Laravel, dan browser melaporkannya
 * sebagai error CORS, jadi config/cors.php tampak salah padahal tidak.
 */
class TraefikRoutingTest extends TestCase
{
    private const API_HOSTS = [
        'api.maharasa.calira.my.id', // build tablet lama
        'api.cps.maharasa.id',       // frontend production
    ];

    private function label(string $key): string
    {
        // Git di Windows (core.autocrlf=true) checkout berkas ini dengan CRLF.
        $compose = str_replace("\r\n", "\n", file_get_contents(base_path('../docker-compose.yml')));

        $this->assertMatchesRegularExpression(
            '/^\s+- "' . preg_quote($key, '/') . '=(.+)"$/m',
            $compose,
            "Label `{$key}` tidak ada di docker-compose.yml."
        );
        preg_match('/^\s+- "' . preg_quote($key, '/') . '=(.+)"$/m', $compose, $m);

        return $m[1];
    }

    public function test_https_router_serves_every_api_domain(): void
    {
        $rule = $this->label('traefik.http.routers.api.rule');

        foreach (self::API_HOSTS as $host) {
            $this->assertStringContainsString("Host(`{$host}`)", $rule, "{$host} tidak dirutekan ke api.");
        }
    }

    public function test_http_redirect_router_serves_every_api_domain(): void
    {
        $rule = $this->label('traefik.http.routers.api-redirect.rule');

        foreach (self::API_HOSTS as $host) {
            $this->assertStringContainsString("Host(`{$host}`)", $rule, "{$host} tidak dialihkan ke HTTPS.");
        }
    }

    public function test_frontend_origin_is_allowed_by_cors(): void
    {
        $this->call('OPTIONS', '/api/login', [], [], [], [
            'HTTP_ORIGIN'                        => 'https://cps.maharasa.id',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
        ])->assertHeader('Access-Control-Allow-Origin', 'https://cps.maharasa.id');
    }
}
