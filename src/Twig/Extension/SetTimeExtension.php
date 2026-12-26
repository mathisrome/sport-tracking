<?php

declare(strict_types=1);

namespace App\Twig\Extension;

use App\Util\RestDuration;
use Symfony\Component\Translation\TranslatableMessage;
use Twig\Attribute\AsTwigFilter;

/**
 * Shows the time of a timed set (SetLog::getDurationSeconds()), written like a rest.
 */
final readonly class SetTimeExtension
{
    /**
     * {{ set.durationSeconds|set_time|trans }}: "4 min 40", "45 s".
     */
    #[AsTwigFilter('set_time')]
    public function label(int $seconds): TranslatableMessage
    {
        return RestDuration::label($seconds);
    }
}
