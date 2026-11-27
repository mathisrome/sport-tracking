<?php

declare(strict_types=1);

namespace App\Enum;

use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Makes an enum TranslatableInterface (§8) through its label().
 *
 * label() spells each key out in full so translation:extract / debug:translation see them.
 */
trait TranslatableEnum
{
    abstract public function label(): TranslatableMessage;

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $this->label()->trans($translator, $locale);
    }
}
