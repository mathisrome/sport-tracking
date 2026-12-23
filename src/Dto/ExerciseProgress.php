<?php

declare(strict_types=1);

namespace App\Dto;

/**
 * An athlete's progression on an exercise (A7), over their completed sessions, warm-ups excluded.
 */
final readonly class ExerciseProgress
{
    /**
     * @param list<ProgressSession> $sessions the latest first
     */
    public function __construct(
        public array $sessions,
        /** Null when no set has a numeric load ("PDC", a band). */
        public ?ProgressChart $chart,
    ) {
    }
}
