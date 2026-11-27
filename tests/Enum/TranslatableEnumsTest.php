<?php

declare(strict_types=1);

namespace App\Tests\Enum;

use App\Enum\Locale;
use App\Enum\Muscle;
use App\Enum\SetTechnique;
use App\Enum\TempoPreset;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Translation\TranslatorBagInterface;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Every case of the translatable enums (§2, §8) has its own FR and EN translation.
 */
final class TranslatableEnumsTest extends KernelTestCase
{
    /**
     * @return iterable<string, array{Locale}>
     */
    public static function locales(): iterable
    {
        foreach (Locale::cases() as $locale) {
            yield $locale->value => [$locale];
        }
    }

    #[DataProvider('locales')]
    public function testEveryEnumCaseIsTranslated(Locale $locale): void
    {
        $translator = self::getContainer()->get(TranslatorInterface::class);
        self::assertInstanceOf(TranslatorBagInterface::class, $translator);
        // defines() ignores fallback catalogues: the key must exist in this very language.
        $catalogue = $translator->getCatalogue($locale->value);

        $missing = [];
        foreach (self::translatableEnums() as $enum) {
            foreach ($enum::cases() as $case) {
                $key = $case->label()->getMessage();
                if (!$catalogue->defines($key)) {
                    $missing[] = $key;
                }
            }
        }

        self::assertSame([], $missing, \sprintf('Missing "%s" translations.', $locale->value));
    }

    /**
     * @return iterable<string, array{Muscle|SetTechnique|TempoPreset, string, string}>
     */
    public static function labels(): iterable
    {
        yield 'muscle' => [Muscle::Chest, 'Pectoraux', 'Chest'];
        yield 'technique' => [SetTechnique::StraightSet, 'Séries classiques', 'Straight set'];
        yield 'tempo' => [TempoPreset::Paused, 'Avec pause', 'Paused'];
    }

    #[DataProvider('labels')]
    public function testCaseIsRenderedInTheRequestedLanguage(Muscle|SetTechnique|TempoPreset $case, string $fr, string $en): void
    {
        $translator = self::getContainer()->get(TranslatorInterface::class);

        self::assertSame($fr, $case->trans($translator, 'fr'));
        self::assertSame($en, $case->trans($translator, 'en'));
    }

    /**
     * Every TranslatableInterface enum of src/Enum, so a new one is checked without listing it.
     *
     * @return list<class-string<\UnitEnum&TranslatableInterface>>
     */
    private static function translatableEnums(): array
    {
        $enums = [];
        foreach (glob(\dirname(__DIR__, 2).'/src/Enum/*.php') ?: [] as $file) {
            $class = 'App\\Enum\\'.basename($file, '.php');
            if (enum_exists($class) && is_subclass_of($class, TranslatableInterface::class)) {
                $enums[] = $class;
            }
        }

        self::assertNotEmpty($enums);

        return $enums;
    }
}
