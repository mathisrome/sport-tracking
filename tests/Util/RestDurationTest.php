<?php

declare(strict_types=1);

namespace App\Tests\Util;

use App\Util\RestDuration;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Contracts\Translation\TranslatorInterface;

final class RestDurationTest extends KernelTestCase
{
    /**
     * @return iterable<string, array{int, string, string}>
     */
    public static function durations(): iterable
    {
        yield 'no rest' => [0, 'Sans repos', 'No rest'];
        yield 'under a minute' => [59, '59 s', '59 s'];
        yield 'a minute' => [60, '1 min', '1 min'];
        yield 'just over a minute' => [65, '1 min 05', '1 min 05 s'];
        yield 'a minute and a half' => [90, '1 min 30', '1 min 30 s'];
        yield 'whole minutes' => [180, '3 min', '3 min'];
    }

    #[DataProvider('durations')]
    public function testARestIsWrittenInMinutesFromSixtySeconds(int $seconds, string $fr, string $en): void
    {
        $translator = self::getContainer()->get(TranslatorInterface::class);
        $label = RestDuration::label($seconds);

        self::assertSame([$fr, $en], [$label->trans($translator, 'fr'), $label->trans($translator, 'en')]);
    }
}
