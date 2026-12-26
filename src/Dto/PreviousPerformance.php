<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\SetLog;

/**
 * What the athlete did last time on an exercise (§5.8 "semaine précédente"), shown in the session's
 * "Last session" drawer and compared with on the coach's review: when, the work sets (never the warm-ups) and the note they left.
 */
final readonly class PreviousPerformance
{
    /**
     * @param list<SetLog> $sets the work sets, by number
     */
    public function __construct(
        public \DateTimeImmutable $date,
        public array $sets,
        public ?string $note = null,
    ) {
    }

    /**
     * The set an athlete's set $number compares with: the one of the same number.
     */
    public function getSet(int $number): ?SetLog
    {
        return array_find($this->sets, static fn (SetLog $set): bool => $set->getSetNumber() === $number);
    }
}
