<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Entity\RestTimer;
use App\Message\RestTimerReminder;
use App\Service\RestNotifier;
use App\Service\RestTimerManager;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class RestTimerReminderHandler
{
    public function __construct(
        private RestTimerManager $restTimerManager,
        private RestNotifier $restNotifier,
    ) {
    }

    public function __invoke(RestTimerReminder $message): void
    {
        $timer = $this->restTimerManager->findNearlyOver($message->restTimerId);
        if ($timer instanceof RestTimer) {
            $this->restNotifier->remind($timer);
        }
    }
}
