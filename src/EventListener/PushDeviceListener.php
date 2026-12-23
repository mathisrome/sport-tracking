<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Entity\User;
use App\Service\PushDevices;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Security\Http\Event\LogoutEvent;

/**
 * Whoever logs out no longer gets notifications on that device, maybe someone else's. The device keeps their
 * choice: the next login registers it again (assets/push_device.js).
 */
final readonly class PushDeviceListener
{
    /** The id of the device this session runs on, once registered (PushDeviceController). */
    public const string SESSION_KEY = 'push_device_id';

    public function __construct(
        private PushDevices $pushDevices,
    ) {
    }

    /** Before the firewall's own listeners, which empty the session. */
    #[AsEventListener(priority: 100)]
    public function onLogout(LogoutEvent $event): void
    {
        $user = $event->getToken()?->getUser();
        $id = $event->getRequest()->getSession()->get(self::SESSION_KEY);
        if ($user instanceof User && \is_int($id)) {
            $this->pushDevices->forget($user, $id);
        }
    }
}
