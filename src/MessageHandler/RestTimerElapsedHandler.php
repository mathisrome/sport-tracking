<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Entity\RestTimer;
use App\Message\RestTimerElapsed;
use App\Service\RestNotifier;
use App\Service\RestTimerManager;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class RestTimerElapsedHandler
{
    public function __construct(
        private RestTimerManager $restTimerManager,
        private RestNotifier $restNotifier,
    ) {
    }

    public function __invoke(RestTimerElapsed $message): void
    {
        $timer = $this->restTimerManager->elapse($message->restTimerId);
        if ($timer instanceof RestTimer) {
            $this->restNotifier->announceEnd($timer);
        }
    }
}
