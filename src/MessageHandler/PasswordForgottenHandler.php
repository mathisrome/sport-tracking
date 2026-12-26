<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Message\PasswordForgotten;
use App\Service\PasswordReset;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class PasswordForgottenHandler
{
    public function __construct(
        private PasswordReset $passwordReset,
    ) {
    }

    public function __invoke(PasswordForgotten $message): void
    {
        $this->passwordReset->sendLink($message->email);
    }
}
