<?php

declare(strict_types=1);

namespace App\Dto;

/**
 * One athlete on their coach's dashboard (C1): the program they follow, their week and their last session.
 */
final readonly class CoachedAthleteRow
{
    /**
     * @param ?string             $programName   null = no active program
     * @param ?WeekProgress       $week          null = no active program, or no published week
     * @param ?\DateTimeImmutable $lastSessionAt end of their last completed session, null = none yet
     */
    public function __construct(
        public int $athleteId,
        public string $name,
        public ?string $programName = null,
        public ?WeekProgress $week = null,
        public ?\DateTimeImmutable $lastSessionAt = null,
    ) {
    }

    /**
     * Whether an adherence can be shown: a week can be published before it has any day.
     */
    public function hasPlannedDays(): bool
    {
        return $this->week instanceof WeekProgress && $this->week->planned() > 0;
    }
}
