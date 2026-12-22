<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\ProgramDay;
use App\Entity\ProgramWeek;

/**
 * How far an athlete is in the week they play (§6.2 A1, §6.3 C1): the days done out of the days planned.
 */
final readonly class WeekProgress
{
    /**
     * @param list<ProgramDay> $doneDays the week's days with a completed session, in the week's order
     */
    public function __construct(
        public ProgramWeek $week,
        public array $doneDays,
    ) {
    }

    public function planned(): int
    {
        return $this->week->getDays()->count();
    }

    public function done(): int
    {
        return \count($this->doneDays);
    }

    public function isDone(ProgramDay $day): bool
    {
        return \in_array($day, $this->doneDays, true);
    }

    /**
     * The first day not done yet, in the week's order; null once the week is over (or has no day).
     */
    public function nextDay(): ?ProgramDay
    {
        return array_find($this->week->getOrderedDays(), fn (ProgramDay $day): bool => !$this->isDone($day));
    }
}
