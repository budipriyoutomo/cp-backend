<?php

namespace Tests\Feature\Config;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Di produksi setiap request lewat Traefik, jadi REMOTE_ADDR selalu IP
 * Traefik di jaringan Docker. Tanpa daftar trusted proxy, IP tablet di
 * X-Forwarded-For diabaikan. Akibatnya semua outlet berbagi satu bucket
 * throttle login, dan audit (close_day_logs.ip_address) mencatat 172.18.0.2.
 */
class TrustedProxyTest extends TestCase
{
    use RefreshDatabase;

    private const PROXY_IP = '172.18.0.2';

    protected function setUp(): void
    {
        parent::setUp();

        config(['trustedproxy.proxies' => '172.16.0.0/12']);

        Route::get('/__test/client-ip', fn (Request $request) => response()->json([
            'ip' => $request->ip(),
        ]));
    }

    private function viaProxy(string $clientIp): static
    {
        return $this->withServerVariables([
            'REMOTE_ADDR'          => self::PROXY_IP,
            'HTTP_X_FORWARDED_FOR' => $clientIp,
        ]);
    }

    public function test_client_ip_comes_from_x_forwarded_for_when_sent_by_a_trusted_proxy(): void
    {
        $this->viaProxy('203.0.113.5')
            ->getJson('/__test/client-ip')
            ->assertJson(['ip' => '203.0.113.5']);
    }

    public function test_x_forwarded_for_from_an_untrusted_caller_is_ignored(): void
    {
        // Klien yang bisa menembus langsung tidak boleh memalsukan IP-nya.
        $this->withServerVariables([
            'REMOTE_ADDR'          => '198.51.100.7',
            'HTTP_X_FORWARDED_FOR' => '203.0.113.5',
        ])->getJson('/__test/client-ip')
            ->assertJson(['ip' => '198.51.100.7']);
    }

    public function test_login_pin_throttle_is_counted_per_client_not_per_proxy(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $this->viaProxy('203.0.113.5')->postJson('/api/login-pin', ['pin' => '000000']);
        }

        $this->viaProxy('203.0.113.5')
            ->postJson('/api/login-pin', ['pin' => '000000'])
            ->assertStatus(429);

        // Outlet lain di belakang proxy yang sama tidak ikut terkunci.
        $status = $this->viaProxy('198.51.100.9')
            ->postJson('/api/login-pin', ['pin' => '000000'])
            ->status();

        $this->assertNotSame(429, $status, 'Klien lain di belakang proxy yang sama ikut terkunci.');
    }

    public function test_without_trusted_proxies_every_client_shares_the_proxy_bucket(): void
    {
        // Keadaan produksi sebelum perbaikan, dikunci sebagai pembanding:
        // tanpa trusted proxy, dua tablet berbeda terbaca sebagai satu IP.
        config(['trustedproxy.proxies' => null]);

        $this->viaProxy('203.0.113.5')
            ->getJson('/__test/client-ip')
            ->assertJson(['ip' => self::PROXY_IP]);
    }

    public function test_config_reads_trusted_proxies_from_env(): void
    {
        $previous = getenv('TRUSTED_PROXIES');

        try {
            putenv('TRUSTED_PROXIES=10.0.0.0/8,172.16.0.0/12');
            $_ENV['TRUSTED_PROXIES'] = $_SERVER['TRUSTED_PROXIES'] = '10.0.0.0/8,172.16.0.0/12';
            $this->assertSame('10.0.0.0/8,172.16.0.0/12', (require config_path('trustedproxy.php'))['proxies']);

            putenv('TRUSTED_PROXIES=');
            $_ENV['TRUSTED_PROXIES'] = $_SERVER['TRUSTED_PROXIES'] = '';
            $this->assertNull((require config_path('trustedproxy.php'))['proxies']);
        } finally {
            putenv($previous === false ? 'TRUSTED_PROXIES' : "TRUSTED_PROXIES={$previous}");
            unset($_ENV['TRUSTED_PROXIES'], $_SERVER['TRUSTED_PROXIES']);
        }
    }

    public function test_docker_compose_sets_trusted_proxies_for_the_api_container(): void
    {
        // Git di Windows (core.autocrlf=true) checkout berkas ini dengan CRLF.
        $compose = str_replace("\r\n", "\n", file_get_contents(base_path('../docker-compose.yml')));

        // Ambil blok service `api` saja: dari "  api:" sampai service berikutnya.
        $this->assertMatchesRegularExpression('/^  api:\n.*?^  [a-z-]+:\n/ms', $compose);
        preg_match('/^  api:\n(.*?)^  [a-z-]+:\n/ms', $compose, $m);

        $this->assertMatchesRegularExpression(
            '/^\s+TRUSTED_PROXIES:\s*\S+/m',
            $m[1],
            'Service `api` di docker-compose.yml harus mengeset TRUSTED_PROXIES, '
            . 'kalau tidak IP klien di produksi selalu IP Traefik.'
        );
    }
}
