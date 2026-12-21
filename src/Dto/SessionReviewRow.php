<?php

declare(strict_types=1);

namespace App\Dto;

/**
 * One exercise on the coach's session review (C4): what was prescribed, whether it was skipped, the work
 * sets done (never the warm-ups), when it was done before and the athlete's note.
 */
final readonly class SessionReviewRow
{
    /**
     * @param list<SessionReviewSet> $sets the work sets, by number
     */
    public function __construct(
        public PrescribedExerciseRow $exercise,
        public bool $skipped,
        public array $sets,
        /** The session the sets are compared with (§5.8), null when there is none (or no set to compare). */
        public ?\DateTimeImmutable $previousDate,
        public ?string $note,
    ) {
    }
}
