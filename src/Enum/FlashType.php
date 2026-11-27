<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Kind of flash message, rendered by App\Twig\Components\FlashMessages (one color and icon per
 * kind): Success for a creation, Info for an update, Destructive for a deletion.
 *
 * Usage: $this->addFlash(FlashType::Success->value, 'translation.key').
 */
enum FlashType: string
{
    case Success = 'success';
    case Info = 'info';
    case Destructive = 'destructive';
}
