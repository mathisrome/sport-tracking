<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\ProfileData;
use App\Entity\User;
use App\Enum\Locale;
use App\Enum\NotificationEvent;
use App\EventListener\LocaleListener;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Saves a valid profile form (§6.1) onto the user.
 *
 * The user is the one of the security token: it is serialized into the session with its new email
 * and password hash, so the change does not log them out.
 */
final readonly class ProfileEditor
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private UserPasswordHasherInterface $passwordHasher,
        private AvatarStorage $avatarStorage,
        private RequestStack $requestStack,
    ) {
    }

    public function save(User $user, ProfileData $data): void
    {
        $user
            ->setFirstName($data->firstName)
            ->setLastName($data->lastName)
            ->setEmail((string) $data->email)
            ->setLocale($data->locale)
            ->setWeightUnit($data->weightUnit)
            ->setAutoStartRest($data->autoStartRest);

        foreach (NotificationEvent::cases() as $event) {
            $user->setNotificationChannels($event, $data->notifications[$event->value] ?? []);
        }

        if (null !== $data->newPassword) {
            $user->setPassword($this->passwordHasher->hashPassword($user, $data->newPassword));
        }

        if ($data->avatar instanceof UploadedFile) {
            $this->avatarStorage->replace($user, $data->avatar);
        } elseif ($data->removeAvatar) {
            $this->avatarStorage->remove($user);
        }

        $this->entityManager->flush();

        // The interface switches language from the next request on (LocaleListener).
        if ($data->locale instanceof Locale) {
            $this->requestStack->getSession()->set(LocaleListener::SESSION_KEY, $data->locale->value);
        }
    }
}
