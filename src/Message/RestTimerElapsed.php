<?php

declare(strict_types=1);

namespace App\Message;

use Symfony\Component\Messenger\Attribute\AsMessage;

/**
 * Sent when a rest starts or is extended, delayed until its end (§5.7).
 */
#[AsMessage('async')]
final readonly class RestTimerElapsed
{
    public function __construct(
        public int $restTimerId,
    ) {
    }
}
