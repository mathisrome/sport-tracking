<?php

declare(strict_types=1);

namespace App\Tests\Prescription;

use App\Prescription\Tempo;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Contracts\Translation\TranslatorInterface;

final class TempoTest extends KernelTestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function validTempos(): iterable
    {
        yield 'preset' => ['control', 'control'];
        yield 'preset, any case' => [' Paused ', 'paused'];
        yield 'three phases' => ['3-1-1', '3-1-1'];
        yield 'four phases' => ['3-1-1-0', '3-1-1-0'];
        yield 'explosive, spaces' => ['2 - 0 - x - 1', '2-0-X-1'];
    }

    #[DataProvider('validTempos')]
    public function testParsesPresetsAndNotations(string $input, string $stored): void
    {
        self::assertSame($stored, (string) Tempo::fromString($input));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidTempos(): iterable
    {
        yield 'empty' => [''];
        yield 'unknown word' => ['slow'];
        yield 'too few phases' => ['3-1'];
        yield 'too many phases' => ['3-1-1-0-2'];
        yield 'two digits' => ['10-1-1'];
    }

    #[DataProvider('invalidTempos')]
    public function testRejectsInvalidValues(string $input): void
    {
        self::assertNull(Tempo::tryFromString($input));

        $this->expectException(\InvalidArgumentException::class);
        Tempo::fromString($input);
    }

    public function testPresetIsTranslatedAndNotationIsShownAsIs(): void
    {
        $translator = self::getContainer()->get(TranslatorInterface::class);

        self::assertSame('Contrôlé', Tempo::fromString('control')->trans($translator, 'fr'));
        self::assertSame('Control', Tempo::fromString('Control')->trans($translator, 'en'));
        self::assertSame('3-1-1-0', Tempo::fromString('3-1-1-0')->trans($translator, 'fr'));
    }
}
