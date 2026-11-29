<?php

declare(strict_types=1);

namespace App\Tests\Twig;

use App\Enum\Locale;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Translation\LocaleSwitcher;
use Twig\Environment;

/**
 * Numbers and dates are formatted in the current language (propagated to Intl by LocaleSwitcher).
 */
final class LocaleFormatsTest extends KernelTestCase
{
    /**
     * @return iterable<string, array{Locale, string, string}>
     */
    public static function formats(): iterable
    {
        yield 'fr' => [Locale::Fr, '16,5', '27 nov. 2026'];
        yield 'en' => [Locale::En, '16.5', 'Nov 27, 2026'];
    }

    #[DataProvider('formats')]
    public function testDecimalsAndDatesFollowTheLocale(Locale $locale, string $decimal, string $date): void
    {
        self::bootKernel();
        $twig = self::getContainer()->get(Environment::class);
        $template = $twig->createTemplate("{{ 16.5|format_number }}|{{ '2026-11-27'|format_date('medium') }}");

        $rendered = self::getContainer()->get(LocaleSwitcher::class)
            ->runWithLocale($locale->value, static fn (): string => $template->render());

        self::assertSame($decimal.'|'.$date, $rendered);
    }
}
