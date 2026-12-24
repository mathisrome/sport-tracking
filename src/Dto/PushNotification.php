<?php

declare(strict_types=1);

namespace App\Dto;

/**
 * A notification for a user's devices (PushNotifier), shown by public/sw.js.
 */
final readonly class PushNotification
{
    public function __construct(
        public string $title,
        public string $body,
        /**
         * The path of the page it opens. A session already on screen at that path stands in for the notification;
         * with a query, the notification is always shown, and its page loaded anew (push_sync_controller.js).
         */
        public string $path,
        /** It replaces the one shown, or still waiting for the device, with the same tag: 32 characters at most, [A-Za-z0-9_-]. */
        public string $tag,
        /** How long the push service keeps it for a device it can't reach, in seconds: then it is out of date. */
        public int $ttl,
        /** Worth waking a sleeping phone up for. */
        public bool $urgent = false,
    ) {
    }
}
