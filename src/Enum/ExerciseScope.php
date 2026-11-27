<?php

declare(strict_types=1);

namespace App\Enum;

use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * Library filter (C5): global exercises or the viewer's private ones.
 */
enum ExerciseScope: string implements TranslatableInterface
{
    use TranslatableEnum;

    case Global = 'global';
    case Private = 'private';

    public function label(): TranslatableMessage
    {
        return match ($this) {
            self::Global => new TranslatableMessage('exercise.scope.global'),
            self::Private => new TranslatableMessage('exercise.scope.private'),
        };
    }
}
