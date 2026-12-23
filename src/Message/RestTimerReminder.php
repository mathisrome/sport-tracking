<?php

declare(strict_types=1);

namespace App\Message;

use Symfony\Component\Messenger\Attribute\AsMessage;

/**
 * Sent when a rest long enough starts or is extended, delayed until 10 s before its end (§5.7).
 */
#[AsMessage('async')]
final readonly class RestTimerReminder
{
    public function __construct(
        public int $restTimerId,
    ) {
    }
}
