<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\WellnessCheckIn;

/**
 * An athlete's check-ins as their coach follows them (C2): a curve per criterion, and the figures behind them.
 */
final readonly class WellnessHistory
{
    /**
     * @param list<WellnessCheckIn> $checkIns the latest session's first
     * @param list<WellnessCurve>   $curves   one per criterion, in the order of the check-in; none without a check-in
     */
    public function __construct(
        public array $checkIns,
        public array $curves,
    ) {
    }
}
