<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\ProgramDay;
use App\Entity\WorkoutSession;

/**
 * What the home page offers an athlete to train (§4 journey 2, §6.2 A1): the paused session to resume, or
 * otherwise the next day to launch; how far they are in the week; their last completed session.
 */
final readonly class TodayWorkout
{
    /**
     * @param ?WeekProgress     $progress  the played week, null when it has no day (or there is no week to play)
     * @param ?SuggestedWorkout $suggested null while a session is paused, or once every day is done
     */
    public function __construct(
        public ?WorkoutSession $inProgress = null,
        public ?WeekProgress $progress = null,
        public ?SuggestedWorkout $suggested = null,
        public ?WorkoutSession $lastSession = null,
    ) {
    }

    /**
     * The week's days to launch besides the suggested one, done or not; none while a session is paused
     * (one session at a time).
     *
     * @return list<ProgramDay>
     */
    public function otherDays(): array
    {
        if ($this->inProgress instanceof WorkoutSession || !$this->progress instanceof WeekProgress) {
            return [];
        }

        return array_values(array_filter(
            $this->progress->week->getOrderedDays(),
            fn (ProgramDay $day): bool => $day !== $this->suggested?->day,
        ));
    }

    public function isWeekDone(): bool
    {
        return $this->progress instanceof WeekProgress && !$this->progress->nextDay() instanceof ProgramDay;
    }

    /**
     * The days done as a whole percent of the days planned (0–100): the length of the progress bar.
     */
    public function weekPercent(): int
    {
        return $this->progress instanceof WeekProgress ? (int) round(100 * $this->progress->done() / $this->progress->planned()) : 0;
    }
}
