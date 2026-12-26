<?php

declare(strict_types=1);

namespace App\Twig\Extension;

use App\Util\RestDuration;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Attribute\AsTwigFilter;

/**
 * Shows the time of a timed set (SetLog::getDurationSeconds()), written like a rest, never cut at the end of a line.
 */
final readonly class SetTimeExtension
{
    public function __construct(private TranslatorInterface $translator)
    {
    }

    /**
     * {{ set.durationSeconds|set_time }}: "4 min 40", "45 s", with non-breaking spaces.
     */
    #[AsTwigFilter('set_time')]
    public function label(int $seconds): string
    {
        return str_replace(' ', "\u{A0}", RestDuration::label($seconds)->trans($this->translator));
    }
}
