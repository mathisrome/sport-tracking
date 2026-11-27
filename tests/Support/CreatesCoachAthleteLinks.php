<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Entity\CoachAthlete;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

/**
 * For WebTestCase/KernelTestCase: coach ↔ athlete links. Removing a user (CreatesUsers) removes their links.
 */
trait CreatesCoachAthleteLinks
{
    /**
     * An accepted (active) link, not persisted.
     */
    private static function activeLink(User $coach, User $athlete): CoachAthlete
    {
        return (new CoachAthlete($coach, (string) $athlete->getEmail()))->accept($athlete);
    }

    private static function persistLink(CoachAthlete $link): CoachAthlete
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->persist($link);
        $em->flush();

        return $link;
    }

    private static function createActiveLink(User $coach, User $athlete): CoachAthlete
    {
        return self::persistLink(self::activeLink($coach, $athlete));
    }
}
