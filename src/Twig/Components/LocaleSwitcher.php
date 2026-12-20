<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Enum\Locale;
use Symfony\Component\Translation\LocaleSwitcher as TranslationLocaleSwitcher;
use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * Language selector (template: components/LocaleSwitcher.html.twig): one submit button per Locale.
 */
#[AsTwigComponent]
final readonly class LocaleSwitcher
{
    public function __construct(
        private TranslationLocaleSwitcher $localeSwitcher,
    ) {
    }

    /**
     * @return list<Locale>
     */
    public function getLocales(): array
    {
        return Locale::cases();
    }

    public function getCurrentLocale(): Locale
    {
        return Locale::from($this->localeSwitcher->getLocale());
    }
}
