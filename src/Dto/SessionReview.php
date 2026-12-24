<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\WellnessCheckIn;
use App\Enum\WellnessCriterion;
use App\Enum\WellnessRating;

/**
 * A completed session as its athlete's coach reviews it (C4): its exercises and its stats, warm-ups
 * excluded.
 */
final readonly class SessionReview
{
    /**
     * @param list<SessionReviewRow> $rows in the session's order
     */
    public function __construct(
        public array $rows,
        /** Minutes: the athlete's correction, else the elapsed time. */
        public ?int $durationMinutes,
        /** Whether the athlete corrected the elapsed time. */
        public bool $durationCorrected,
        /** How the athlete felt before the session; null: they skipped the check-in. */
        public ?WellnessCheckIn $checkIn = null,
    ) {
    }

    public function getSetCount(): int
    {
        return \count($this->sets());
    }

    public function getRepCount(): int
    {
        return array_sum(array_map(static fn (SessionReviewSet $set): int => $set->log->getReps() ?? 0, $this->sets()));
    }

    /**
     * The mean RPE of the sets that have one, to one decimal; null when none has.
     */
    public function getAverageRpe(): ?float
    {
        $rpes = $this->rpes();

        return [] === $rpes ? null : round(array_sum($rpes) / \count($rpes), 1);
    }

    /**
     * How many sets the mean RPE covers: the RPE is optional.
     */
    public function getRatedSetCount(): int
    {
        return \count($this->rpes());
    }

    /**
     * The ratings of the check-in, each criterion's in the order of its screen; none when it was skipped.
     *
     * @return list<array{criterion: WellnessCriterion, rating: ?WellnessRating}>
     */
    public function getRatings(): array
    {
        $checkIn = $this->checkIn;
        if (!$checkIn instanceof WellnessCheckIn) {
            return [];
        }

        return array_map(static fn (WellnessCriterion $criterion): array => ['criterion' => $criterion, 'rating' => $checkIn->getRating($criterion)], WellnessCriterion::cases());
    }

    /**
     * @return list<float> the RPE of each set that has one
     */
    private function rpes(): array
    {
        $rpes = [];
        foreach ($this->sets() as $set) {
            $rpe = $set->log->getRpe();
            if (null !== $rpe) {
                $rpes[] = (float) $rpe;
            }
        }

        return $rpes;
    }

    /**
     * @return list<SessionReviewSet>
     */
    private function sets(): array
    {
        return array_merge(...array_map(static fn (SessionReviewRow $row): array => $row->sets, $this->rows));
    }
}
