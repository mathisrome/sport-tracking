<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\RestTimer;
use App\Entity\SetLog;

/**
 * Where a session is with its rests (§5.7), after its last work set: a rest running, one to start, one over,
 * or none of them (no set yet, no rest prescribed, a rest skipped).
 */
final readonly class SessionRest
{
    public function __construct(
        public ?RestTimer $running = null,
        /** The set just done, whose prescribed rest may be started. */
        public ?SetLog $offered = null,
        public bool $over = false,
    ) {
    }
}
