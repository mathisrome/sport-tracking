<?php

declare(strict_types=1);

namespace App\Message;

use Symfony\Component\Messenger\Attribute\AsMessage;

/**
 * Sent when a coach comments a session of their athlete (§8).
 */
#[AsMessage('async')]
final readonly class CoachCommentNotice
{
    public function __construct(
        public int $sessionId,
    ) {
    }
}
