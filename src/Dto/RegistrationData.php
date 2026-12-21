<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\User;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Account creation from an invitation link (§6.1, App\Form\RegistrationType).
 */
#[UniqueEntity(fields: ['email'], message: 'registration.email.taken', entityClass: User::class)]
final class RegistrationData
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

    #[Assert\NotBlank(message: 'user.password.required')]
    #[Assert\Length(min: 8, max: 4096, minMessage: 'user.password.too_short')]
    public ?string $plainPassword = null;
}
