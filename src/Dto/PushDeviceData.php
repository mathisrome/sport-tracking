<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\PushSubscription;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The address of a device whose notifications are turned off, sent by assets/push_device.js.
 */
final readonly class PushDeviceData
{
    public function __construct(
        #[Assert\Length(min: 1, max: PushSubscription::ENDPOINT_MAX_LENGTH)]
        public string $endpoint,
    ) {
    }
}
