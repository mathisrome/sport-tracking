<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Entity\CoachAthlete;
use App\Entity\Exercise;
use App\Entity\ProgramDay;
use App\Entity\User;
use App\Enum\Muscle;
use App\Service\ProgramEditor;
use App\Service\WorkoutSessionRecorder;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Bundle\FixturesBundle\FixtureGroupInterface;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Accounts and data of the CI's page walk (tests/Browser/pages.spec.mjs), kept apart from the
 * developer and claude.* accounts so that nothing else depends on them: browser.coach coaches
 * browser.sportif, who follows a published program (one week, one day, one exercise of browser.coach's
 * private library, with a video and French instructions), with one session completed on it and one
 * started, so that their home page offers to resume it. browser.coach also trains, on a published program
 * of their own (two days, nothing played yet): their home page suggests a day. The programs are built by
 * ProgramEditor and the sessions by WorkoutSessionRecorder, as the app does.
 *
 * Loaded with the other fixtures, or alone on a dev database that already has them (no purge, and
 * nothing done when the accounts are there): bin/console doctrine:fixtures:load --group=browser --append -n
 */
final class BrowserWalkFixtures extends Fixture implements FixtureGroupInterface
{
    public const string ADMIN = 'browser.admin@sport-tracking.test';
    public const string COACH = 'browser.coach@sport-tracking.test';
    public const string ATHLETE = 'browser.sportif@sport-tracking.test';

    public function __construct(
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly ProgramEditor $programEditor,
        private readonly WorkoutSessionRecorder $workoutSessionRecorder,
    ) {
    }

    public static function getGroups(): array
    {
        return ['browser'];
    }

    public function load(ObjectManager $manager): void
    {
        if (null !== $manager->getRepository(User::class)->findOneBy(['email' => self::COACH])) {
            return;
        }

        $this->user($manager, self::ADMIN, User::ROLE_ADMIN, 'Admin');
        $coach = $this->user($manager, self::COACH, User::ROLE_COACH, 'Coach');
        $athlete = $this->user($manager, self::ATHLETE, User::ROLE_ATHLETE, 'Sportif');
        $manager->persist(new CoachAthlete($coach, self::ATHLETE)->accept($athlete));
        $exercise = new Exercise($coach, Muscle::Chest)->setNameEn('Browser check press')->setNameFr('Développé du parcours')
            ->setYoutubeUrl('https://www.youtube.com/watch?v=rT7DgCr-3pg')
            ->setInstructionsFr('Omoplates serrées, pieds au sol.');
        $manager->persist($exercise);
        $manager->flush();

        [$day] = $this->publishedDays($coach, $athlete, 'Browser check', $exercise, 1);
        // One session completed (its summary, A5), then one in progress (the session screen, A4).
        $this->workoutSessionRecorder->finish($this->workoutSessionRecorder->start($day));
        $this->workoutSessionRecorder->start($day);
        // The home page of an athlete with no session in progress (A1): a day suggested, another in the week.
        $this->publishedDays($coach, $coach, 'Browser check (coach)', $exercise, 2);
    }

    /**
     * A program written by $author and followed by $athlete, its week 1 published with $count days of one
     * exercise.
     *
     * @return non-empty-list<ProgramDay>
     */
    private function publishedDays(User $author, User $athlete, string $name, Exercise $exercise, int $count): array
    {
        $data = $this->programEditor->newData($author);
        $data->athlete = $athlete;
        $data->name = $name;
        $program = $this->programEditor->create($author, $data);
        $week = $program->getWeeks()->first() ?: throw new \LogicException('A new program has its week 1.');
        $days = [];
        do {
            $day = $this->programEditor->addDay($week);
            $this->programEditor->addExercise($day, $exercise);
            $days[] = $day;
        } while (\count($days) < $count);
        $this->programEditor->publishWeek($week);
        $this->programEditor->publish($program);

        return $days;
    }

    private function user(ObjectManager $manager, string $email, string $role, string $lastName): User
    {
        $user = new User()->setEmail($email)->setRoles([$role])->setFirstName('Browser')->setLastName($lastName);
        $user->setPassword($this->passwordHasher->hashPassword($user, UserFixtures::PASSWORD));
        $manager->persist($user);

        return $user;
    }
}
