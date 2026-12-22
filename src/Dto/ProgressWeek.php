<?php

declare(strict_types=1);

namespace App\Dto;

use App\ValueObject\Load;

/**
 * A calendar week with at least one numeric load, on the chart of an exercise's progression (A7). The
 * positions are percentages of the plot, from its start and from its bottom.
 */
final readonly class ProgressWeek
{
    public function __construct(
        public \DateTimeImmutable $monday,
        /** The heaviest load of the week, as typed. */
        public Load $topLoad,
        /** Reps × load of the week, in the viewer's unit. */
        public float $volume,
        /** The middle of the week on the time axis. */
        public float $x,
        public float $loadY,
        public float $volumeY,
    ) {
    }
}
