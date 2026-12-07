<?php

declare(strict_types=1);

namespace App\Validator;

use App\ValueObject\Tempo;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;

final class ValidTempoValidator extends ConstraintValidator
{
    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof ValidTempo) {
            throw new UnexpectedTypeException($constraint, ValidTempo::class);
        }

        // An empty tempo is allowed (the field is optional); combine with NotBlank otherwise.
        if (null === $value || '' === $value || $value instanceof Tempo) {
            return;
        }

        if (!\is_string($value)) {
            throw new UnexpectedValueException($value, 'string');
        }

        if (!Tempo::tryFromString($value) instanceof Tempo) {
            $this->context->buildViolation($constraint->message)
                ->setParameter('{{ value }}', $this->formatValue($value))
                ->setCode(ValidTempo::INVALID_TEMPO_ERROR)
                ->addViolation();
        }
    }
}
