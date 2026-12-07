<?php

declare(strict_types=1);

namespace App\Tests\Twig\Extension;

use App\Entity\User;
use App\Enum\Locale;
use App\Enum\WeightUnit;
use App\Tests\Support\AuthenticatesAs;
use App\ValueObject\Load;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Translation\LocaleSwitcher;
use Twig\Environment;

/**
 * {{ load|load }} shows a load in the unit of whoever is looking at it (§8).
 */
final class LoadExtensionTest extends KernelTestCase
{
    use AuthenticatesAs;

    /**
     * @return iterable<string, array{Load, ?WeightUnit, Locale, string}>
     */
    public static function displays(): iterable
    {
        $kg = Load::fromInput('16,25', WeightUnit::Kg);
        $lb = Load::fromInput('45', WeightUnit::Lb);

        yield 'typed value shown as-is, fr' => [$kg, WeightUnit::Kg, Locale::Fr, '16,25 kg'];
        yield 'typed value shown as-is, en' => [$kg, WeightUnit::Kg, Locale::En, '16.25 kg'];
        yield 'kg seen by a lb viewer' => [$kg, WeightUnit::Lb, Locale::Fr, '35,8 lb'];
        yield 'lb seen by a kg viewer' => [$lb, WeightUnit::Kg, Locale::En, '20.4 kg'];
        yield 'lb seen by its author' => [$lb, WeightUnit::Lb, Locale::En, '45 lb'];
        yield 'anonymous viewer: kg' => [$lb, null, Locale::Fr, '20,4 kg'];
    }

    #[DataProvider('displays')]
    public function testShowsTheLoadInTheViewerUnitAndLanguage(Load $load, ?WeightUnit $viewerUnit, Locale $locale, string $expected): void
    {
        self::bootKernel();
        $container = self::getContainer();

        if ($viewerUnit instanceof WeightUnit) {
            self::authenticateAs(new User()->setEmail('viewer@example.test')->setRoles([User::ROLE_ATHLETE])->setWeightUnit($viewerUnit));
        }

        $template = $container->get(Environment::class)->createTemplate('{{ load|load }}');
        $rendered = $container->get(LocaleSwitcher::class)
            ->runWithLocale($locale->value, static fn (): string => $template->render(['load' => $load]));

        self::assertSame($expected, $rendered);
    }
}
