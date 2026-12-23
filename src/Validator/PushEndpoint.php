<?php

declare(strict_types=1);

namespace App\Validator;

use Symfony\Component\Validator\Constraint;

/**
 * The address of a device at a browser vendor's push service: the server posts to it, so any other host is
 * refused (a request forged towards the internal network). The message is for whoever calls the route by hand.
 */
#[\Attribute(\Attribute::TARGET_PROPERTY)]
final class PushEndpoint extends Constraint
{
    public string $message = 'This is not the address of a known push service.';
}
