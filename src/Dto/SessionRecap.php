<?php

declare(strict_types=1);

namespace App\Dto;

/**
 * The summary of a completed session (A5): its exercises with their work sets, how many work sets were
 * done, how long it took and the records it set.
 */
final readonly class SessionRecap
{
    /**
     * @param list<SessionRecapRow> $rows in the session's order
     */
    public function __construct(
        public array $rows,
        /** Minutes: the athlete's correction, else the elapsed time. */
        public ?int $durationMinutes,
        /** Whether the athlete corrected the elapsed time. */
        public bool $durationCorrected,
    ) {
    }

    public function getWorkSetCount(): int
    {
        return array_sum(array_map(static fn (SessionRecapRow $row): int => \count($row->sets), $this->rows));
    }

    /**
     * @return list<SessionRecapRow> the rows that set a record
     */
    public function getRecordRows(): array
    {
        return array_values(array_filter($this->rows, static fn (SessionRecapRow $row): bool => $row->record instanceof PersonalRecord));
    }
}
