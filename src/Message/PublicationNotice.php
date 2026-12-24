<?php

declare(strict_types=1);

namespace App\Message;

use Symfony\Component\Messenger\Attribute\AsMessage;

/**
 * Sent when a coach publishes an athlete's program, or a week of the program they already follow (§8).
 */
#[AsMessage('async')]
final readonly class PublicationNotice
{
    public function __construct(
        public int $programId,
        /** Null: the program itself. */
        public ?int $weekNumber = null,
    ) {
    }
}
