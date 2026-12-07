<?php

declare(strict_types=1);

namespace App\Validator;

use App\Dto\InvitationData;
use App\Entity\CoachAthlete;
use App\Repository\CoachAthleteRepository;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;

final class NotAlreadyLinkedValidator extends ConstraintValidator
{
    public function __construct(private readonly CoachAthleteRepository $coachAthleteRepository)
    {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof NotAlreadyLinked) {
            throw new UnexpectedTypeException($constraint, NotAlreadyLinked::class);
        }

        if (null === $value) {
            return;
        }

        if (!$value instanceof InvitationData) {
            throw new UnexpectedValueException($value, InvitationData::class);
        }

        // A blank email already has its own violation.
        if (null === $value->email || '' === $value->email) {
            return;
        }

        if (mb_strtolower($value->email) === mb_strtolower((string) $value->coach->getEmail())) {
            $this->addViolation($constraint->selfMessage);

            return;
        }

        $link = $this->coachAthleteRepository->findOpenForCoachAndEmail($value->coach, $value->email);
        if (!$link instanceof CoachAthlete) {
            return;
        }

        $this->addViolation($link->isActive() ? $constraint->coachedMessage : $constraint->invitedMessage);
    }

    private function addViolation(string $message): void
    {
        $this->context->buildViolation($message)->atPath('email')->addViolation();
    }
}
