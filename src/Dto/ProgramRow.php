<?php

declare(strict_types=1);

namespace App\Dto;

use App\Enum\ProgramStatus;

/**
 * One line of the program list, resolved for the viewer: who it is for, who wrote it, and the actions
 * they are allowed (ProgramVoter).
 */
final readonly class ProgramRow
{
    /**
     * @param ?string $athleteName null = the viewer themself
     * @param ?string $authorName  null = written by the viewer
     */
    public function __construct(
        public int $id,
        public string $name,
        public ?string $athleteName,
        public ?string $authorName,
        public ProgramStatus $status,
        public \DateTimeImmutable $startDate,
        public int $plannedWeeks,
        public bool $editable,
        public bool $archivable,
        public bool $duplicable,
    ) {
    }
}
