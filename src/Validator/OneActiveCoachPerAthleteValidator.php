<?php

declare(strict_types=1);

namespace App\Validator;

use App\Entity\CoachAthlete;
use App\Entity\User;
use App\Repository\CoachAthleteRepository;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;

final class OneActiveCoachPerAthleteValidator extends ConstraintValidator
{
    public function __construct(private readonly CoachAthleteRepository $coachAthleteRepository)
    {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof OneActiveCoachPerAthlete) {
            throw new UnexpectedTypeException($constraint, OneActiveCoachPerAthlete::class);
        }

        if (null === $value) {
            return;
        }

        if (!$value instanceof CoachAthlete) {
            throw new UnexpectedValueException($value, CoachAthlete::class);
        }

        $athlete = $value->getAthlete();
        if (!$value->isActive() || !$athlete instanceof User) {
            return;
        }

        $current = $this->coachAthleteRepository->findActiveForAthlete($athlete);
        if (!$current instanceof CoachAthlete || $current === $value) {
            return;
        }

        $this->context->buildViolation($constraint->message)
            ->atPath('athlete')
            ->setCode(OneActiveCoachPerAthlete::ALREADY_COACHED_ERROR)
            ->addViolation();
    }
}
