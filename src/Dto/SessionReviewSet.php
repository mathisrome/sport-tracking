<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\SetLog;
use App\Enum\SetChange;

/**
 * One work set on the coach's session review (C4), with how it compares with the same set last time.
 */
final readonly class SessionReviewSet
{
    public function __construct(
        public SetLog $log,
        /** Null when nothing compares: no such set last time, or a label load ("PDC") against a number or another label. */
        public ?SetChange $change,
    ) {
    }
}
