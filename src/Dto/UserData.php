<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\User;
use App\Enum\Role;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Account created by the admin (§6.4, App\Form\UserType): identity, role and a first password the
 * admin passes on to the user.
 */
#[UniqueEntity(fields: ['email'], message: 'registration.email.taken', entityClass: User::class)]
final class UserData
{
    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    public ?string $firstName = null;

    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    public ?string $lastName = null;

    #[Assert\NotBlank]
    #[Assert\Email(mode: Assert\Email::VALIDATION_MODE_STRICT)]
    #[Assert\Length(max: 180)]
    public ?string $email = null;

    #[Assert\NotNull]
    public ?Role $role = Role::Athlete;

    #[Assert\NotBlank]
    #[Assert\Length(min: 8, max: 4096)]
    public ?string $plainPassword = null;
}
