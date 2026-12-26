<?php

declare(strict_types=1);

namespace App\Dto;

use App\Enum\NotificationEvent;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * Something an athlete's coach did, to tell them by push and mail (App\Service\AthleteNotifier).
 */
final readonly class CoachNews
{
    /**
     * @param array<string, int|string|null> $routeParameters
     */
    public function __construct(
        /** The athlete chooses its channels in their profile. */
        public NotificationEvent $event,
        public TranslatableInterface $title,
        public TranslatableInterface $body,
        /** The mail's button, which opens the page. */
        public TranslatableInterface $cta,
        /** The page it opens. */
        public string $route,
        public array $routeParameters,
        /** PushNotification::$tag. */
        public string $tag,
    ) {
    }
}
