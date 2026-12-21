<?php

declare(strict_types=1);

namespace App\Dto;

use App\Enum\Muscle;

/**
 * The sets a program day prescribes for one muscle, and their share of the day's sets (the Excel's
 * "Volume / muscle" table, §2).
 */
final readonly class MuscleVolume
{
    /**
     * @param int $percent share of the day's sets, rounded to a whole percent (0–100)
     */
    public function __construct(
        public Muscle $muscle,
        public int $sets,
        public int $percent,
    ) {
    }
}
