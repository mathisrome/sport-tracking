<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\User;
use App\Validator\NotAlreadyLinked;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * C6 · "Invite an athlete" form data (§7: a valid email, not already linked to the coach).
 */
#[NotAlreadyLinked]
final class InvitationData
{
    #[Assert\NotBlank(message: 'user.email.required')]
    #[Assert\Email(message: 'user.email.invalid', mode: Assert\Email::VALIDATION_MODE_STRICT)]
    #[Assert\Length(max: 180)]
    public ?string $email = null;

    public function __construct(
        public readonly User $coach,
    ) {
    }
}
