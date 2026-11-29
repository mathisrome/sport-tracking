<?php

declare(strict_types=1);

namespace App\Twig\Extension;

use App\Entity\User;
use App\Service\AvatarStorage;
use Twig\Attribute\AsTwigFunction;

/**
 * Profile photos in templates (§6.1).
 */
final readonly class AvatarExtension
{
    public function __construct(
        private AvatarStorage $avatarStorage,
    ) {
    }

    /**
     * {{ avatar_url(user) }}: public URL of the user's photo, null without one.
     */
    #[AsTwigFunction('avatar_url')]
    public function url(User $user): ?string
    {
        return $this->avatarStorage->url($user);
    }
}
