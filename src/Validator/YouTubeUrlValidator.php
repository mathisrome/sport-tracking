<?php

declare(strict_types=1);

namespace App\Validator;

use App\ValueObject\YouTubeVideo;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;

final class YouTubeUrlValidator extends ConstraintValidator
{
    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof YouTubeUrl) {
            throw new UnexpectedTypeException($constraint, YouTubeUrl::class);
        }

        // An empty URL is allowed (the video is optional); combine with NotBlank otherwise.
        if (null === $value || '' === $value) {
            return;
        }

        if (!\is_string($value)) {
            throw new UnexpectedValueException($value, 'string');
        }

        if (!YouTubeVideo::tryFromUrl($value) instanceof YouTubeVideo) {
            $this->context->buildViolation($constraint->message)
                ->setParameter('{{ value }}', $this->formatValue($value))
                ->setCode(YouTubeUrl::INVALID_YOUTUBE_URL_ERROR)
                ->addViolation();
        }
    }
}
