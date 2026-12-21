<?php

declare(strict_types=1);

namespace App\Dto;

/**
 * The volume recap of a program day (C3 side panel, A2): its sets per muscle, the most worked first.
 */
final readonly class DayVolume
{
    /**
     * @param list<MuscleVolume> $muscles the muscles with at least one set, the most sets first
     */
    public function __construct(
        public int $totalSets,
        public array $muscles,
    ) {
    }

    public function isEmpty(): bool
    {
        return 0 === $this->totalSets;
    }
}
