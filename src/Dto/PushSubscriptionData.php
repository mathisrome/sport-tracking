<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\PushSubscription;
use App\Validator\PushEndpoint;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A device's push subscription as the browser gives it (PushSubscription.toJSON()), sent by
 * assets/push_device.js: its address, its public key (65 bytes) and its secret (16 bytes), in base64url.
 */
final readonly class PushSubscriptionData
{
    public function __construct(
        #[Assert\Length(max: PushSubscription::ENDPOINT_MAX_LENGTH)]
        #[PushEndpoint]
        public string $endpoint,
        #[Assert\Length(exactly: 87)]
        #[Assert\Regex('/^[\w-]+$/D')]
        public string $p256dh,
        #[Assert\Length(exactly: 22)]
        #[Assert\Regex('/^[\w-]+$/D')]
        public string $auth,
    ) {
    }
}
