<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Entity\CoachAthlete;
use App\Entity\User;
use App\Repository\CoachAthleteRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * For WebTestCase/KernelTestCase: coach ↔ athlete links. Removing a user (CreatesUsers) removes their links.
 */
trait CreatesCoachAthleteLinks
{
    /**
     * An accepted (active) link, not persisted: long ago unless $since says otherwise, a coach reading no
     * session from before it.
     */
    private static function activeLink(User $coach, User $athlete, string $since = '2026-01-01'): CoachAthlete
    {
        $since = new \DateTimeImmutable($since);

        return new CoachAthlete($coach, (string) $athlete->getEmail(), $since)->accept($athlete, $since);
    }

    private static function persistLink(CoachAthlete $link): CoachAthlete
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->persist($link);
        $em->flush();

        return $link;
    }

    private static function createActiveLink(User $coach, User $athlete, string $since = '2026-01-01'): CoachAthlete
    {
        return self::persistLink(self::activeLink($coach, $athlete, $since));
    }

    private static function createInvitation(User $coach, string $email): CoachAthlete
    {
        return self::persistLink(new CoachAthlete($coach, $email));
    }

    /** An invitation whose link has just stopped working. */
    private static function createExpiredInvitation(User $coach, string $email): CoachAthlete
    {
        return self::persistLink(new CoachAthlete($coach, $email, new \DateTimeImmutable(\sprintf('-%d days', CoachAthlete::INVITATION_DAYS))));
    }

    /**
     * The repository of the current container: after a request the kernel has rebooted, so compare
     * the links and users it returns by id.
     */
    private static function links(): CoachAthleteRepository
    {
        return static::getContainer()->get(CoachAthleteRepository::class);
    }
}
