<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\SetLog;
use App\Enum\SetType;

/**
 * One set row of an exercise on the session screen (A4): its type and number, and whether its card
 * offers "Delete" under it (the last empty row added past the prescription), focused after a removal,
 * and the set of the same number done last time on that exercise (§5.8), for a work row.
 */
final readonly class SessionSetRow
{
    public function __construct(
        public SetType $type,
        public int $number,
        public bool $removable = false,
        /** Its "Delete" takes the focus, after the row below it was removed. */
        public bool $focused = false,
        /** Shown greyed in its empty fields: what to aim for. */
        public ?SetLog $previous = null,
    ) {
    }
}
