<?php

declare(strict_types=1);

namespace App\Dto;

use App\Enum\SetType;

/**
 * One set row of an exercise on the session screen (A4): its type and number, and whether its card
 * offers "Delete" under it (the last empty row added past the prescription).
 */
final readonly class SessionSetRow
{
    public function __construct(
        public SetType $type,
        public int $number,
        public bool $removable = false,
    ) {
    }
}
