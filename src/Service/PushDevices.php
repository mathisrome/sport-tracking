<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\PushSubscriptionData;
use App\Entity\PushSubscription;
use App\Entity\User;
use App\Repository\PushSubscriptionRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Lock\LockFactory;

/**
 * The devices that receive a user's notifications (§5.7): one is added when its user turns them on, and
 * removed when they turn them off, log out, change their password on another one, or once its push service says it is gone (PushNotifier).
 */
final readonly class PushDevices
{
    /** The oldest go: one user can't have the server post to an endless list of addresses. */
    public const int MAX_BY_USER = 10;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private PushSubscriptionRepository $pushSubscriptionRepository,
        private ClockInterface $clock,
        private LockFactory $lockFactory,
    ) {
    }

    /**
     * A device has one user: the last who registered it.
     */
    public function register(User $user, PushSubscriptionData $data, ?string $userAgent): PushSubscription
    {
        // Two tabs opened at once register the same device.
        $lock = $this->lockFactory->createLock('push-subscription-'.PushSubscription::hash($data->endpoint));
        $lock->acquire(true);

        try {
            $device = $this->pushSubscriptionRepository->findByEndpoint($data->endpoint);
            if ($device instanceof PushSubscription) {
                $device->register($user, $data->p256dh, $data->auth, $userAgent, $this->clock->now());
            } else {
                $device = new PushSubscription($user, $data->endpoint, $data->p256dh, $data->auth, $userAgent, $this->clock->now());
                $this->entityManager->persist($device);
            }
            $this->entityManager->flush();
        } finally {
            $lock->release();
        }

        foreach (\array_slice($this->pushSubscriptionRepository->findForUser($user), self::MAX_BY_USER) as $old) {
            $this->entityManager->remove($old);
        }
        $this->entityManager->flush();

        return $device;
    }

    /**
     * Whether the device with this id still receives $user's notifications.
     */
    public function isRegistered(User $user, int $id): bool
    {
        return $this->pushSubscriptionRepository->find($id)?->getUser() === $user;
    }

    /**
     * Removes the device with this id, if it is still $user's.
     */
    public function forget(User $user, int $id): void
    {
        $device = $this->pushSubscriptionRepository->find($id);
        if ($device instanceof PushSubscription && $device->getUser() === $user) {
            $this->remove($device);
        }
    }

    /**
     * Removes the user's devices but the one with id $keptId: the others lost their session, and register again at
     * their next login.
     */
    public function forgetOthers(User $user, ?int $keptId): void
    {
        foreach ($this->pushSubscriptionRepository->findForUser($user) as $device) {
            if ($device->getId() !== $keptId) {
                $this->entityManager->remove($device);
            }
        }
        $this->entityManager->flush();
    }

    public function forgetEndpoint(User $user, string $endpoint): void
    {
        $device = $this->pushSubscriptionRepository->findByEndpoint($endpoint);
        if ($device instanceof PushSubscription && $device->getUser() === $user) {
            $this->remove($device);
        }
    }

    public function remove(PushSubscription $device): void
    {
        $this->entityManager->remove($device);
        $this->entityManager->flush();
    }
}
