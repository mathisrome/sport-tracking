<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Controller\WorkoutSessionController;
use App\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * On every page of an athlete: sends the sets this browser kept while it had no network (assets/offline_sets.js),
 * and says which ones the server refused. Empty for who logs no set (the admin).
 */
#[AsTwigComponent]
final readonly class OfflineSets
{
    public string $tokenId;
    public string $tokenHeader;

    public function __construct(
        private Security $security,
    ) {
        $this->tokenId = WorkoutSessionController::OFFLINE_TOKEN_ID;
        $this->tokenHeader = WorkoutSessionController::OFFLINE_TOKEN_HEADER;
    }

    /**
     * Whose sets to send: a browser may be shared, and one athlete's never go to another's account.
     */
    public function getUserId(): ?int
    {
        $user = $this->security->getUser();

        return $user instanceof User && $this->security->isGranted(User::ROLE_ATHLETE) ? $user->getId() : null;
    }
}
