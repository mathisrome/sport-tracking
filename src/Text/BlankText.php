<?php

declare(strict_types=1);

namespace App\Text;

/**
 * Optional free text: trimmed, and blank means "not provided" (null).
 */
final class BlankText
{
    public static function toNull(?string $value): ?string
    {
        $value = null === $value ? null : trim($value);

        return '' === $value ? null : $value;
    }
}
