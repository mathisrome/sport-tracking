<?php

declare(strict_types=1);

namespace App\Dto;

use App\ValueObject\Load;

/**
 * A calendar week with at least one numeric load, on the chart of an exercise's progression (A7).
 */
final readonly class ProgressWeek
{
    public function __construct(
        public \DateTimeImmutable $monday,
        /** Its place on the time axis: the weeks since the first one shown. */
        public int $index,
        /** The heaviest load of the week, as typed. */
        public Load $topLoad,
        /** Reps × load of the week, in the viewer's unit. */
        public float $volume,
    ) {
    }
}
