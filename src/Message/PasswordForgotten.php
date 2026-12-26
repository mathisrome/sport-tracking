<?php

declare(strict_types=1);

namespace App\Message;

use Symfony\Component\Messenger\Attribute\AsMessage;

/**
 * Someone asked for a new password with this email, which may have no account (§6.1).
 */
#[AsMessage('async')]
final readonly class PasswordForgotten
{
    public function __construct(
        public string $email,
    ) {
    }
}
