<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Message\PushRetry;
use App\Service\PushNotifier;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class PushRetryHandler
{
    public function __construct(
        private PushNotifier $pushNotifier,
    ) {
    }

    public function __invoke(PushRetry $message): void
    {
        $this->pushNotifier->retry($message);
    }
}
