<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Enum\Locale;
use Symfony\Component\Translation\LocaleSwitcher as TranslationLocaleSwitcher;
use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * Language selector (template: components/LocaleSwitcher.html.twig): one link per Locale.
 */
#[AsTwigComponent]
final class LocaleSwitcher
{
    public function __construct(
        private readonly TranslationLocaleSwitcher $localeSwitcher,
    ) {
    }

    /**
     * @return list<Locale>
     */
    public function getLocales(): array
    {
        return Locale::cases();
    }

    public function isCurrent(Locale $locale): bool
    {
        return $locale->value === $this->localeSwitcher->getLocale();
    }
}
