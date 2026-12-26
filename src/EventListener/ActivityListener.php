<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Entity\User;
use App\Enum\FlashType;
use App\Service\ActivityRecorder;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

/**
 * Any request of a logged-in person counts as using the app, not only a login: a session can stay open.
 */
final readonly class ActivityListener
{
    public function __construct(
        private Security $security,
        private ActivityRecorder $activityRecorder,
    ) {
    }

    /** After the firewall (8). */
    #[AsEventListener(event: KernelEvents::REQUEST)]
    public function onKernelRequest(RequestEvent $event): void
    {
        // Without a session nobody is logged in: don't start one to find out.
        if (!$event->isMainRequest() || !$event->getRequest()->hasPreviousSession()) {
            return;
        }

        $user = $this->security->getUser();
        if ($user instanceof User) {
            $this->activityRecorder->record($user);
        }
    }

    /** The login form answers from the firewall, before onKernelRequest(). */
    #[AsEventListener]
    public function onLoginSuccess(LoginSuccessEvent $event): void
    {
        $user = $event->getUser();
        if (!$user instanceof User) {
            return;
        }

        // Read before record(), which clears it: whoever signs in because of the mail is told that it worked.
        $warned = $user->getInactivityWarnedAt() instanceof \DateTimeImmutable;
        $this->activityRecorder->record($user);

        $session = $event->getRequest()->getSession();
        if ($warned && $session instanceof FlashBagAwareSessionInterface) {
            $session->getFlashBag()->add(FlashType::Info->value, 'inactivity.flash.kept');
        }
    }
}
