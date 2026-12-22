<?php

declare(strict_types=1);

namespace App\Tests\ValueObject;

use App\ValueObject\ChartScale;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ChartScaleTest extends TestCase
{
    /**
     * @return iterable<string, array{ChartScale, list<float>}>
     */
    public static function scales(): iterable
    {
        yield 'bars start at zero' => [ChartScale::fromZero(1920.0), [0.0, 1000.0, 2000.0]];
        yield 'the highest value on a graduation' => [ChartScale::fromZero(1500.0), [0.0, 500.0, 1000.0, 1500.0]];
        yield 'no volume at all' => [ChartScale::fromZero(0.0), [0.0, 0.5, 1.0]];
        yield 'a line close to its values' => [ChartScale::around(80.0, 90.0), [80.0, 85.0, 90.0]];
        yield 'small steps' => [ChartScale::around(1.1, 1.4), [1.1, 1.2, 1.3, 1.4]];
        yield 'one load' => [ChartScale::around(80.0, 80.0), [70.0, 80.0, 90.0]];
        yield 'one load of zero' => [ChartScale::around(0.0, 0.0), [0.0, 0.5, 1.0]];
    }

    /**
     * @param list<float> $ticks
     */
    #[DataProvider('scales')]
    public function testTheGraduationsAreRoundAndHoldTheValues(ChartScale $scale, array $ticks): void
    {
        self::assertSame($ticks, $scale->ticks);
    }

    public function testAValueIsPlacedBetweenTheLowestAndTheHighestGraduation(): void
    {
        $scale = ChartScale::around(80.0, 90.0);

        self::assertSame([0.0, 25.0, 100.0], [$scale->percent(80.0), $scale->percent(82.5), $scale->percent(90.0)]);
    }
}
