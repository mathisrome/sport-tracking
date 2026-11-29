<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\User;
use App\Enum\NotificationChannel;
use App\Enum\NotificationEvent;
use App\Enum\Role;
use PHPUnit\Framework\TestCase;

/**
 * Profile values of User (§6.1) read by the rest of the app: name shown in the menu, avatar
 * initials, notification channels per event.
 */
final class UserTest extends TestCase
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

    public function testMainRoleIsTheHighestOne(): void
    {
        self::assertSame(Role::Athlete, (new User())->getRole());
        self::assertSame(Role::Coach, (new User())->setRoles([User::ROLE_ATHLETE, User::ROLE_COACH])->getRole());
        self::assertSame(Role::Admin, (new User())->setRoles([User::ROLE_ADMIN])->getRole());
    }

    /**
     * The firewall logs the user out when the reloaded user is not "equal" to the session one (§6.4).
     */
    public function testTheSessionUserNoLongerMatchesOnceChanged(): void
    {
        $user = (new User())->setEmail('jeanne@example.com')->setRoles([User::ROLE_COACH])->setPassword('$2y$hash');
        $reloaded = static fn (): User => (new User())->setEmail('jeanne@example.com')->setRoles([User::ROLE_COACH])->setPassword('$2y$hash');
        /** @var User $sessionCopy as stored in the session: the password reduced to its CRC32C */
        $sessionCopy = unserialize(serialize($user));

        self::assertTrue($user->isEqualTo($reloaded()));
        self::assertTrue($sessionCopy->isEqualTo($reloaded()));
        self::assertFalse($sessionCopy->isEqualTo($reloaded()->setActive(false)), 'Deactivated by an admin.');
        self::assertFalse($sessionCopy->isEqualTo($reloaded()->setPassword('$2y$other')), 'Password changed.');
        self::assertFalse($sessionCopy->isEqualTo($reloaded()->setRoles([User::ROLE_ATHLETE])), 'Roles changed.');
        self::assertFalse($sessionCopy->isEqualTo($reloaded()->setEmail('autre@example.com')), 'Identifier changed.');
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
