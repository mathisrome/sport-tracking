<?php

declare(strict_types=1);

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * The new password chosen from a reset link (§6.1, App\Form\NewPasswordType).
 */
final class NewPasswordData
{
    #[Assert\NotBlank(message: 'user.password.required')]
    #[Assert\Length(min: 8, max: 4096, minMessage: 'user.password.too_short')]
    public ?string $plainPassword = null;
}
