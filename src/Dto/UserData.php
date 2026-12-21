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
    #[Assert\NotBlank(message: 'user.first_name.required')]
    #[Assert\Length(max: 100)]
    public ?string $firstName = null;

    #[Assert\NotBlank(message: 'user.last_name.required')]
    #[Assert\Length(max: 100)]
    public ?string $lastName = null;

    #[Assert\NotBlank(message: 'user.email.required')]
    #[Assert\Email(message: 'user.email.invalid', mode: Assert\Email::VALIDATION_MODE_STRICT)]
    #[Assert\Length(max: 180)]
    public ?string $email = null;

    #[Assert\NotNull]
    public ?Role $role = Role::Athlete;

    #[Assert\NotBlank(message: 'user.password.required')]
    #[Assert\Length(min: 8, max: 4096, minMessage: 'user.password.too_short')]
    public ?string $plainPassword = null;
}
