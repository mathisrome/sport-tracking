<?php

declare(strict_types=1);

namespace App\Enum;

use Symfony\Component\Intl\Languages;

/**
 * Languages the interface is translated into (§8), mirrored by framework.enabled_locales.
 */
enum Locale: string
{
    case Fr = 'fr';
    case En = 'en';

    /**
     * Name of the language in that language ("Français", "English"), as shown by the switcher.
     */
    public function nativeName(): string
    {
        return mb_ucfirst(Languages::getName($this->value, $this->value));
    }

    /**
     * The supported locale for a locale code (LocaleSwitcher::getLocale()), French when it is not one.
     */
    public static function resolve(string $locale): self
    {
        return self::tryFrom($locale) ?? self::Fr;
    }

    /**
     * What to write to a user in when no page tells: the language of their profile, French until they choose one.
     */
    public static function ofProfile(?self $chosen): self
    {
        return $chosen ?? self::Fr;
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $locale): string => $locale->value, self::cases());
    }
}
