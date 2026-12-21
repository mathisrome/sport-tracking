<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\SetLog;
use App\ValueObject\Load;

/**
 * A record set during a session (A5): the heaviest work set of an exercise, heavier than any work set
 * of that exercise in the athlete's earlier completed sessions.
 */
final readonly class PersonalRecord
{
    public function __construct(
        /** The set, with a numeric load. */
        public SetLog $set,
        /** The previous best, in the unit it was typed in. */
        public Load $previous,
    ) {
    }

    public function getLoad(): Load
    {
        return $this->set->getLoad() ?? throw new \LogicException('A record has a numeric load.');
    }
}
