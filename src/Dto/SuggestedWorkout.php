<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\ProgramDay;
use App\Enum\Muscle;

/**
 * The day the home page suggests to launch (§6.2 A1 "Séance du jour"), summed up.
 */
final readonly class SuggestedWorkout
{
    /**
     * @param list<Muscle> $muscles the day's target muscles, the most sets first
     * @param ?int         $minutes its estimated duration, null for a day without exercises
     */
    public function __construct(
        public ProgramDay $day,
        public int $exerciseCount,
        public array $muscles,
        public ?int $minutes,
    ) {
    }
}
