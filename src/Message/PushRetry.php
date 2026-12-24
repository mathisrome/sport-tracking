<?php

declare(strict_types=1);

namespace App\Message;

use App\Dto\PushNotification;
use Symfony\Component\Messenger\Attribute\AsMessage;

/**
 * A notification its push service could not take for now, sent with a delay (App\Service\PushNotifier).
 */
#[AsMessage('async')]
final readonly class PushRetry
{
    public function __construct(
        public int $deviceId,
        /** The device may have changed hands since. */
        public int $userId,
        public PushNotification $notification,
        /** 1 for the first retry. */
        public int $attempt,
    ) {
    }
}
