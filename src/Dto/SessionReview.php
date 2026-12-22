<?php

declare(strict_types=1);

namespace App\Dto;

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
        $rpes = [];
        foreach ($this->sets() as $set) {
            $rpe = $set->log->getRpe();
            if (null !== $rpe) {
                $rpes[] = (float) $rpe;
            }
        }

        return [] === $rpes ? null : round(array_sum($rpes) / \count($rpes), 1);
    }

    /**
     * @return list<SessionReviewSet>
     */
    private function sets(): array
    {
        return array_merge(...array_map(static fn (SessionReviewRow $row): array => $row->sets, $this->rows));
    }
}
