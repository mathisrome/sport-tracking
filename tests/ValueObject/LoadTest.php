<?php

declare(strict_types=1);

namespace App\Tests\ValueObject;

use App\Enum\WeightUnit;
use App\ValueObject\Load;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LoadTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function validInputs(): iterable
    {
        yield 'integer' => ['20', '20'];
        yield 'dot' => ['16.5', '16.5'];
        yield 'comma' => ['16,5', '16.5'];
        yield 'useless zeros' => ['016,50', '16.5'];
        yield 'zero' => ['0', '0'];
        yield 'zero decimals' => ['12.000', '12'];
        yield 'three decimals, spaces' => [' 1 000,125 ', '1000.125'];
    }

    #[DataProvider('validInputs')]
    public function testParsesTypedDecimals(string $input, string $value): void
    {
        self::assertSame($value, Load::fromInput($input, WeightUnit::Kg)->value);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidInputs(): iterable
    {
        yield 'empty' => [''];
        yield 'negative' => ['-5'];
        yield 'text' => ['PDC'];
        yield 'two separators' => ['1.2.3'];
        yield 'too many decimals' => ['16.1234'];
        yield 'too large' => ['12345'];
    }

    #[DataProvider('invalidInputs')]
    public function testRejectsWhatIsNotANonNegativeDecimal(string $input): void
    {
        self::assertNull(Load::tryFromInput($input, WeightUnit::Kg));

        $this->expectException(\InvalidArgumentException::class);
        Load::fromInput($input, WeightUnit::Kg);
    }

    public function testConvertsPoundsToKilogramsWithTheExactFactor(): void
    {
        self::assertEqualsWithDelta(45.359237, Load::fromInput('100', WeightUnit::Lb)->kg(), 1e-9);
        self::assertSame(WeightUnit::KG_PER_LB, Load::fromInput('1', WeightUnit::Lb)->kg());
        self::assertSame(16.5, Load::fromInput('16,5', WeightUnit::Kg)->kg());
    }

    public function testConvertsToTheViewerUnitRoundedToATenth(): void
    {
        self::assertSame('44.1', Load::fromInput('20', WeightUnit::Kg)->in(WeightUnit::Lb));
        self::assertSame('20.4', Load::fromInput('45', WeightUnit::Lb)->in(WeightUnit::Kg));
        self::assertSame('100', Load::fromInput('45.359', WeightUnit::Kg)->in(WeightUnit::Lb));
    }

    /**
     * @return iterable<string, array{string, WeightUnit}>
     */
    public static function typedLoads(): iterable
    {
        foreach (['0.5', '1.25', '16.5', '22.75', '45', '102.5', '137.125', '315'] as $value) {
            foreach (WeightUnit::cases() as $unit) {
                yield $value.' '.$unit->value => [$value, $unit];
            }
        }
    }

    /**
     * kg ↔ lb round trip: the athlete gets back exactly what they typed (the stored value,
     * never a conversion), and the on-the-fly kilograms convert back to it.
     */
    #[DataProvider('typedLoads')]
    public function testTypedValueSurvivesTheRoundTripThroughKilograms(string $typed, WeightUnit $unit): void
    {
        $load = Load::fromInput($typed, $unit);

        self::assertSame($typed, $load->in($unit));
        self::assertEqualsWithDelta((float) $typed, $unit->fromKg($load->kg()), 1e-9);
    }
}
