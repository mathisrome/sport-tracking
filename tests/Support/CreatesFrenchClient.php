<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/**
 * For WebTestCase asserting French UI text: Request::create() defaults to
 * "Accept-Language: en-us,en;q=0.5", which the app would honour.
 */
trait CreatesFrenchClient
{
    /**
     * @param array<string, string> $server
     */
    private static function createFrenchClient(array $server = []): KernelBrowser
    {
        return static::createClient(server: ['HTTP_ACCEPT_LANGUAGE' => 'fr'] + $server);
    }
}
