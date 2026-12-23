<?php

declare(strict_types=1);

namespace App\Tests\Command;

use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class CreateVapidKeysCommandTest extends KernelTestCase
{
    public function testItPrintsTheLinesOfTheServersEnv(): void
    {
        $tester = new CommandTester(new Application(self::bootKernel())->find('app:push:create-keys'));

        self::assertSame(0, $tester->execute([]));
        self::assertMatchesRegularExpression('/^VAPID_PUBLIC_KEY=[\w-]{87}\nVAPID_PRIVATE_KEY=[\w-]{43}\n$/D', $tester->getDisplay(true));
    }
}
