<?php

declare(strict_types=1);

namespace App\Enum;

use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * Named tempos; any other tempo is written in digit notation (see App\Prescription\Tempo).
 */
enum TempoPreset: string implements TranslatableInterface
{
    use TranslatableEnum;

    case Control = 'control';
    case Paused = 'paused';

    public function label(): TranslatableMessage
    {
        return match ($this) {
            self::Control => new TranslatableMessage('tempo.control'),
            self::Paused => new TranslatableMessage('tempo.paused'),
        };
    }
}
