<?php

declare(strict_types=1);

namespace App\Util;

use Symfony\Component\Translation\TranslatableMessage;

/**
 * A rest between sets as shown in lists and presets: "2 min", "90 s", or "No rest" for 0
 * (straight to the next exercise).
 */
final class RestDuration
{
    public static function label(int $seconds): TranslatableMessage
    {
        return match (true) {
            0 === $seconds => new TranslatableMessage('program.exercise.rest_none'),
            0 === $seconds % 60 => new TranslatableMessage('program.exercise.rest_minutes', ['%minutes%' => intdiv($seconds, 60)]),
            default => new TranslatableMessage('program.exercise.rest_seconds', ['%seconds%' => $seconds]),
        };
    }

    /**
     * On the button that starts it, minutes from 60 s on, as its countdown shows it: "1 min 30", "45 s".
     */
    public static function inMinutes(int $seconds): TranslatableMessage
    {
        return $seconds > 60 && 0 !== $seconds % 60
            ? new TranslatableMessage('program.exercise.rest_minutes_seconds', ['%minutes%' => intdiv($seconds, 60), '%seconds%' => \sprintf('%02d', $seconds % 60)])
            : self::label($seconds);
    }
}
