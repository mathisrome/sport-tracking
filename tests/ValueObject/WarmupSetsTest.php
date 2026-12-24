<?php

declare(strict_types=1);

namespace App\Tests\ValueObject;

use App\ValueObject\WarmupSets;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class WarmupSetsTest extends TestCase
{
    /**
     * @return iterable<string, array{string, int, int, string}>
     */
    public static function validValues(): iterable
    {
        yield 'range' => ['2-3', 2, 3, '2-3'];
        yield 'optional only' => ['0-1', 0, 1, '0-1'];
        yield 'number' => [' 2 ', 2, 2, '2'];
        yield 'same bounds' => ['2-2', 2, 2, '2'];
        yield 'spaces and en dash' => ['1 – 2', 1, 2, '1-2'];
        yield 'in French' => ['2 à 3', 2, 3, '2-3'];
        yield 'in English' => ['2 TO 3', 2, 3, '2-3'];
        yield 'maximum' => ['10', 10, 10, '10'];
    }

    #[DataProvider('validValues')]
    public function testParsesANumberOrARange(string $input, int $min, int $max, string $stored): void
    {
        $sets = WarmupSets::tryFromString($input) ?? self::fail('Refused.');

        self::assertSame([$min, $max, $stored], [$sets->min, $sets->max, (string) $sets]);
        self::assertFalse($sets->isNone());
    }

    public function testZeroIsNoWarmUp(): void
    {
        self::assertTrue(WarmupSets::tryFromString('0')?->isNone());
    }

    #[DataProvider('invalidValues')]
    public function testRefusesAnythingElse(string $input): void
    {
        self::assertNull(WarmupSets::tryFromString($input));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidValues(): iterable
    {
        yield 'empty' => [''];
        yield 'words' => ['2 light sets'];
        yield 'descending' => ['3-2'];
        yield 'over the maximum' => ['11'];
        yield 'range over the maximum' => ['9-11'];
        yield 'three numbers' => ['1-2-3'];
        yield 'negative' => ['-1'];
    }
}
