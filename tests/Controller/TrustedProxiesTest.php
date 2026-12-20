<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * In production, HTTPS ends at the reverse proxy (compose.prod.yaml): Symfony learns it from
 * X-Forwarded-Proto, only when the request comes from a proxy listed in TRUSTED_PROXIES.
 */
final class TrustedProxiesTest extends WebTestCase
{
    protected function tearDown(): void
    {
        unset($_SERVER['TRUSTED_PROXIES'], $_ENV['TRUSTED_PROXIES']);
        // Set statically at kernel boot: reset it for the next tests.
        Request::setTrustedProxies([], 0);

        parent::tearDown();
    }

    public function testATrustedProxyMakesTheRequestHttps(): void
    {
        $_SERVER['TRUSTED_PROXIES'] = $_ENV['TRUSTED_PROXIES'] = '127.0.0.1';
        $client = self::createClient();

        $client->request('GET', '/', server: ['HTTP_X_FORWARDED_PROTO' => 'https']);

        self::assertResponseRedirects('https://localhost/login');
    }

    public function testWithoutTrustedProxiesTheForwardedHeaderIsIgnored(): void
    {
        $client = self::createClient();

        $client->request('GET', '/', server: ['HTTP_X_FORWARDED_PROTO' => 'https']);

        self::assertResponseRedirects('http://localhost/login');
    }
}
