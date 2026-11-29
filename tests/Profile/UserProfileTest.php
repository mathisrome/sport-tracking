<?php

declare(strict_types=1);

namespace App\Tests\Profile;

use App\Entity\User;
use App\Enum\NotificationChannel;
use App\Enum\NotificationEvent;
use PHPUnit\Framework\TestCase;

/**
 * Profile values of User (§6.1) read by the rest of the app: name shown in the menu, avatar
 * initials, notification channels per event.
 */
final class UserProfileTest extends TestCase
{
    public function testDisplayNameAndInitialsFallBackOnTheEmail(): void
    {
        $user = (new User())->setEmail('jeanne.dupont@example.com');

        self::assertSame('jeanne.dupont', $user->getDisplayName());
        self::assertSame('JE', $user->getInitials());

        $user->setFirstName('Élise')->setLastName('Dupont');
        self::assertSame('Élise Dupont', $user->getDisplayName());
        self::assertSame('ÉD', $user->getInitials());
    }

    public function testNotificationChannelsDefaultToPushAndEmail(): void
    {
        $user = new User();

        foreach (NotificationEvent::cases() as $event) {
            self::assertSame([NotificationChannel::Push, NotificationChannel::Email], $user->getNotificationChannels($event));
        }
        self::assertFalse($user->isAutoStartRest());
    }

    public function testNotificationChannelsAreChosenPerEvent(): void
    {
        $user = (new User())
            ->setNotificationChannels(NotificationEvent::WeekPublished, [NotificationChannel::Email, NotificationChannel::Email])
            ->setNotificationChannels(NotificationEvent::CoachComment, []);

        self::assertSame([NotificationChannel::Email], $user->getNotificationChannels(NotificationEvent::WeekPublished));
        self::assertSame([], $user->getNotificationChannels(NotificationEvent::CoachComment));
    }
}
