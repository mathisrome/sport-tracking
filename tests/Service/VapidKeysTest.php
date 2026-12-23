<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Service\VapidKeys;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

final class VapidKeysTest extends TestCase
{
    #[TestWith([null, null])]
    #[TestWith(['private', ''])]
    #[TestWith(['', 'public'])]
    public function testProductionWithoutBothKeysHasNone(?string $private, ?string $public): void
    {
        $keys = new VapidKeys($private, $public, 'https://app.test', false, new ArrayAdapter());

        self::assertNull($keys->get());
        self::assertNull($keys->getPublicKey());
    }

    public function testProductionReadsItsEnvironment(): void
    {
        $keys = new VapidKeys('private', 'public', 'https://app.test', false, new ArrayAdapter());

        self::assertSame(['subject' => 'https://app.test', 'publicKey' => 'public', 'privateKey' => 'private'], $keys->get());
        self::assertSame('public', $keys->getPublicKey());
    }

    public function testADevelopmentStackMakesItsOwnOnce(): void
    {
        $keys = new VapidKeys(null, null, 'http://app.test', true, new ArrayAdapter());

        self::assertSame(87, \strlen((string) $keys->getPublicKey()));
        self::assertSame($keys->get(), $keys->get());
        self::assertStringStartsWith('mailto:', $keys->get()['subject'] ?? '', 'Apple refuses the address of a dev stack.');
    }
}
