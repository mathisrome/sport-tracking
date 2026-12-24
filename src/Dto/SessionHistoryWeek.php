<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\WorkoutSession;

/**
 * One calendar week of the athlete's history (A6): its Monday and the sessions launched in it, the latest first.
 */
final readonly class SessionHistoryWeek
{
    /**
     * @param non-empty-list<WorkoutSession> $sessions
     */
    public function __construct(
        public \DateTimeImmutable $monday,
        public array $sessions,
    ) {
    }
}
