<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\ProgramDay;

/**
 * About how long a program day takes (§6.2 A1 "durée estimée"): for each prescribed set, a fixed time to
 * perform it plus the rest its coach prescribed after it, rounded to the nearest 5 minutes.
 *
 * The exercises of a block (§5.6) need no rule of their own: the rest is set per exercise, and is 0 when
 * the athlete goes straight to the next one. Warm-up sets are not counted: light, without rest, and
 * their number is up to the athlete within the prescribed range.
 */
final class WorkoutDurationEstimator
{
    /** Performing one set and getting in place: about 10 repetitions at 3 to 4 seconds each. */
    public const int SECONDS_PER_SET = 45;
    /** An estimate says no more than this: it is rounded to a multiple of it, never under one. */
    public const int ROUNDING_MINUTES = 5;

    /**
     * Minutes, a multiple of ROUNDING_MINUTES; null for a day without exercises.
     */
    public function minutes(ProgramDay $day): ?int
    {
        $seconds = 0;
        foreach ($day->getExercises() as $exercise) {
            $prescription = $exercise->getPrescription();
            $seconds += $prescription->getSets() * (self::SECONDS_PER_SET + $prescription->getRestSeconds());
        }
        if (0 === $seconds) {
            return null;
        }

        return max(1, (int) round($seconds / 60 / self::ROUNDING_MINUTES)) * self::ROUNDING_MINUTES;
    }
}
