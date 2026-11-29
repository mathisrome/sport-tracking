<?php

declare(strict_types=1);

namespace App\Twig\Extension;

use App\Entity\User;
use App\Enum\WeightUnit;
use App\ValueObject\Load;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Twig\Attribute\AsTwigFilter;
use Twig\Extra\Intl\IntlExtension;

/**
 * Shows a load in the unit of whoever is looking at it (§8: "semaine précédente", coach
 * review), formatted like format_number in the current language.
 */
final readonly class LoadExtension
{
    public function __construct(
        private Security $security,
        #[Autowire(service: 'twig.extension.intl')]
        private IntlExtension $intl,
    ) {
    }

    /**
     * Profile unit of the logged-in user; kilograms otherwise.
     */
    public function viewerUnit(): WeightUnit
    {
        $user = $this->security->getUser();

        return $user instanceof User ? $user->getWeightUnit() : WeightUnit::Kg;
    }

    /**
     * {{ load|load }}: "16,5 kg" / "36.4 lb", $load in $unit (default: the viewer's unit).
     */
    #[AsTwigFilter('load')]
    public function format(Load $load, ?WeightUnit $unit = null): string
    {
        $unit ??= $this->viewerUnit();

        // in() never has trailing zeros: allowing Load's max scale shows every typed digit.
        $number = $this->intl->formatNumber((float) $load->in($unit), ['max_fraction_digit' => Load::MAX_SCALE]);

        return $number.' '.$unit->value;
    }
}
