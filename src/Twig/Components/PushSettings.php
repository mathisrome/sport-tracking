<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Controller\PushDeviceController;
use App\Entity\User;
use App\EventListener\PushDeviceListener;
use App\Service\PushDevices;
use App\Service\VapidKeys;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * What assets/push_device.js needs to turn notifications on, on every signed-in page. Empty for who gets none
 * (the admin) and on a server without keys: nothing then offers them.
 */
#[AsTwigComponent]
final readonly class PushSettings
{
    public string $tokenId;
    public string $tokenHeader;

    public function __construct(
        private VapidKeys $vapidKeys,
        private PushDevices $pushDevices,
        private Security $security,
        private RequestStack $requestStack,
    ) {
        $this->tokenId = PushDeviceController::TOKEN_ID;
        $this->tokenHeader = PushDeviceController::TOKEN_HEADER;
    }

    public function getPublicKey(): ?string
    {
        return $this->security->isGranted(User::ROLE_ATHLETE) ? $this->vapidKeys->getPublicKey() : null;
    }

    /**
     * Whether this session's device is registered: if not, one the user had turned on registers again.
     */
    public function isRegistered(): bool
    {
        $user = $this->security->getUser();
        $id = $this->requestStack->getSession()->get(PushDeviceListener::SESSION_KEY);

        return $user instanceof User && \is_int($id) && $this->pushDevices->isRegistered($user, $id);
    }
}
