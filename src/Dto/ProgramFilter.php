<?php

declare(strict_types=1);

namespace App\Dto;

use App\Enum\ProgramSort;
use App\Enum\ProgramStatus;
use App\Enum\SortDirection;
use App\Util\BlankText;

/**
 * Filters and order of the program list, from the props of App\Twig\Components\ProgramList. A null
 * status means "all".
 */
final readonly class ProgramFilter
{
    public function __construct(
        public ?string $q,
        public ?ProgramStatus $status,
        public ProgramSort $sort,
        public SortDirection $direction,
    ) {
    }

    /** A search or a status hides programs: "no match" instead of "no program yet". */
    public function isFiltered(): bool
    {
        return null !== $this->search() || $this->status instanceof ProgramStatus;
    }

    /**
     * The trimmed search text, null when empty.
     */
    public function search(): ?string
    {
        return BlankText::toNull($this->q);
    }
}
