<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\SetLog;

/**
 * One exercise on a session's summary (A5): its letter and name, whether it was skipped, its work sets
 * (never the warm-ups) and the record it set, if any.
 */
final readonly class SessionRecapRow
{
    /**
     * @param list<SetLog> $sets the work sets, by number
     */
    public function __construct(
        public int $id,
        public string $letter,
        public string $name,
        public bool $skipped,
        public array $sets,
        public ?PersonalRecord $record = null,
    ) {
    }
}
