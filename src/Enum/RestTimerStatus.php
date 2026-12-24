<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Lifecycle of a rest (§5.5): running until its end, or ended before it ("Skip", the next set logged).
 */
enum RestTimerStatus: string
{
    case Running = 'running';
    case Skipped = 'skipped';
    case Finished = 'finished';
}
