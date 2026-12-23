<?php

declare(strict_types=1);

namespace App\Validator;

use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

final class PushEndpointValidator extends ConstraintValidator
{
    /** Chrome, Edge on Android, Samsung Internet; Firefox; Safari; Edge on Windows. */
    private const string HOSTS = '/^(fcm\.googleapis\.com|([a-z0-9-]+\.)+push\.services\.mozilla\.com|([a-z0-9-]+\.)*push\.apple\.com|([a-z0-9-]+\.)+notify\.windows\.com)$/D';

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof PushEndpoint) {
            throw new UnexpectedTypeException($constraint, PushEndpoint::class);
        }

        // The characters of a URL only: parse_url() and the HTTP client may read anything else differently.
        $url = \is_string($value) && 1 === preg_match('~^https://[a-z0-9.-]+/[\w./:%?&=+\~-]*$~iD', $value) ? parse_url($value) : false;
        if (!\is_array($url) || 1 !== preg_match(self::HOSTS, strtolower($url['host'] ?? ''))) {
            $this->context->buildViolation($constraint->message)->addViolation();
        }
    }
}
