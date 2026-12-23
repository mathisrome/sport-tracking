<?php

declare(strict_types=1);

namespace App\Tests\Util;

use App\Util\RemainingTime;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RemainingTimeTest extends TestCase
{
    /**
     * @return iterable<string, array{int, string, array<string, int>}>
     */
    public static function durations(): iterable
    {
        yield 'a day' => [86_400, 'remaining_time.hours', ['%hours%' => 24]];
        yield 'never more than what is left' => [86_399, 'remaining_time.hours', ['%hours%' => 23]];
        yield 'an hour' => [3600, 'remaining_time.hours', ['%hours%' => 1]];
        yield 'under an hour' => [3599, 'remaining_time.minutes', ['%minutes%' => 59]];
        yield 'two minutes' => [120, 'remaining_time.minutes', ['%minutes%' => 2]];
        yield 'the last seconds' => [5, 'remaining_time.minutes', ['%minutes%' => 1]];
    }

    /**
     * @param array<string, int> $parameters
     */
    #[DataProvider('durations')]
    public function testLabel(int $seconds, string $key, array $parameters): void
    {
        $label = RemainingTime::label($seconds);

        self::assertSame([$key, $parameters], [$label->getMessage(), $label->getParameters()]);
    }
}
