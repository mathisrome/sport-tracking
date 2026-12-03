<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Program;
use App\Entity\ProgramWeek;
use Psr\Clock\ClockInterface;

/**
 * Where an athlete stands in their program today (§5.3): the current week, counted from the start
 * date, and the week they play, the last published one when the current week is not ready yet.
 */
final readonly class ProgramSchedule
{
    public function __construct(
        private ClockInterface $clock,
    ) {
    }

    public function currentWeekNumber(Program $program): int
    {
        return $program->weekNumberOn($this->clock->now());
    }

    public function playedWeek(Program $program): ?ProgramWeek
    {
        return $program->playedWeekOn($this->clock->now());
    }
}
