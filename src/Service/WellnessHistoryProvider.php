<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\WellnessCurve;
use App\Dto\WellnessHistory;
use App\Entity\User;
use App\Entity\WellnessCheckIn;
use App\Enum\WellnessCriterion;
use App\Enum\WellnessRating;
use App\Repository\WellnessCheckInRepository;

/**
 * How an athlete felt before each session, over time (C2): every check-in before a session $coach may read,
 * finished or not. The ratings are encrypted in the database: they are sorted out here, not in SQL.
 */
final readonly class WellnessHistoryProvider
{
    public function __construct(
        private WellnessCheckInRepository $wellnessCheckInRepository,
    ) {
    }

    public function build(User $athlete, User $coach): WellnessHistory
    {
        $checkIns = $this->wellnessCheckInRepository->findForCoach($coach, $athlete);
        if ([] === $checkIns) {
            return new WellnessHistory([], []);
        }

        $oldestFirst = array_reverse($checkIns);
        $dates = array_map(static fn (WellnessCheckIn $checkIn): \DateTimeImmutable => $checkIn->getSession()->getStartedAt(), $oldestFirst);
        $days = array_map(static fn (WellnessCheckIn $checkIn): string => $checkIn->getSession()->getProgramDay()->getName(), $oldestFirst);

        return new WellnessHistory($checkIns, array_map(
            static fn (WellnessCriterion $criterion): WellnessCurve => new WellnessCurve($criterion, $dates, $days, array_filter(
                array_map(static fn (WellnessCheckIn $checkIn): ?WellnessRating => $checkIn->getRating($criterion), $oldestFirst),
            )),
            WellnessCriterion::cases(),
        ));
    }
}
