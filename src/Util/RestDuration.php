<?php

declare(strict_types=1);

namespace App\Util;

use Symfony\Component\Translation\TranslatableMessage;

/**
 * A rest between sets as shown everywhere (list rows, presets, the session and its button): minutes from 60 s on,
 * like its countdown ("2 min", "1 min 30", "45 s"), or "No rest" for 0 (straight to the next exercise). The time of a
 * timed set, never 0, is written the same way (App\Twig\Extension\SetTimeExtension).
 */
final class RestDuration
{
    public static function label(int $seconds): TranslatableMessage
    {
        return match (true) {
            0 === $seconds => new TranslatableMessage('program.exercise.rest_none'),
            0 === $seconds % 60 => new TranslatableMessage('program.exercise.rest_minutes', ['%minutes%' => intdiv($seconds, 60)]),
            $seconds < 60 => new TranslatableMessage('program.exercise.rest_seconds', ['%seconds%' => $seconds]),
            default => new TranslatableMessage('program.exercise.rest_minutes_seconds', ['%minutes%' => intdiv($seconds, 60), '%seconds%' => \sprintf('%02d', $seconds % 60)]),
        };
    }
}
