<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Message\RestTimerElapsed;
use App\Service\RestTimerManager;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class RestTimerElapsedHandler
{
    public function __construct(
        private RestTimerManager $restTimerManager,
    ) {
    }

    public function __invoke(RestTimerElapsed $message): void
    {
        $this->restTimerManager->elapse($message->restTimerId);
    }
}
