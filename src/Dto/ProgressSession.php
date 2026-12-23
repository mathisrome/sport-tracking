<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\SetLog;
use App\Entity\WorkoutSession;
use App\ValueObject\Load;

/**
 * A completed session on an exercise's progression (A7): its work sets on that exercise.
 */
final readonly class ProgressSession
{
    /**
     * @param non-empty-list<SetLog> $sets the work sets, as they were done
     */
    public function __construct(
        public WorkoutSession $session,
        public array $sets,
        /** The heaviest load lifted at least once, as typed; null when no set has a numeric one. */
        public ?Load $topLoad,
        /** Reps × load of the sets with a numeric load, in the viewer's unit; null when none has. */
        public ?float $volume,
    ) {
    }
}
