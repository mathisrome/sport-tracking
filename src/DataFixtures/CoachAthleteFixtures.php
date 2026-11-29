<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Entity\CoachAthlete;
use App\Entity\User;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;

/**
 * C6 sample data for the developer accounts: coach@coach.com coaches sportif@sportif.com and has an
 * invitation pending. The claude.* accounts stay unlinked, free for the assistant's own scenarios.
 */
final class CoachAthleteFixtures extends Fixture implements DependentFixtureInterface
{
    public function load(ObjectManager $manager): void
    {
        $users = $manager->getRepository(User::class);
        $coach = $users->findOneBy(['email' => 'coach@coach.com']);
        $athlete = $users->findOneBy(['email' => 'sportif@sportif.com']);
        if (null === $coach || null === $athlete) {
            throw new \LogicException('UserFixtures must load the coach and sportif accounts first.');
        }

        $manager->persist((new CoachAthlete($coach, (string) $athlete->getEmail()))->accept($athlete));
        $manager->persist(new CoachAthlete($coach, 'invite@example.com'));
        $manager->flush();
    }

    public function getDependencies(): array
    {
        return [UserFixtures::class];
    }
}
