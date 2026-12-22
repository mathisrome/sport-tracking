<?php

declare(strict_types=1);

namespace App\Dto;

/**
 * A round of a grouped block (§5.6): set $number of each exercise that has one, in the block's order.
 */
final readonly class SessionRound
{
    /**
     * @param non-empty-list<SessionRoundStep> $steps
     */
    public function __construct(
        public int $number,
        public array $steps,
    ) {
    }
}
