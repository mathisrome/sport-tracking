<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Enum\FlashType;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * Flash messages of the current request as colored alerts (template: components/FlashMessages.html.twig).
 * Messages are translation keys; types other than FlashType are left in the session.
 */
#[AsTwigComponent]
final readonly class FlashMessages
{
    public function __construct(
        private RequestStack $requestStack,
    ) {
    }

    /**
     * @return list<array{type: FlashType, message: string}>
     */
    public function getMessages(): array
    {
        $session = $this->requestStack->getCurrentRequest()?->hasSession() ? $this->requestStack->getSession() : null;
        if (!$session instanceof FlashBagAwareSessionInterface) {
            return [];
        }

        $flashBag = $session->getFlashBag();
        $messages = [];
        foreach (FlashType::cases() as $type) {
            foreach ($flashBag->get($type->value) as $message) {
                $messages[] = ['type' => $type, 'message' => (string) $message];
            }
        }

        return $messages;
    }
}
