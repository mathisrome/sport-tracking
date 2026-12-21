<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Dto\SetLogData;
use App\Entity\CoachAthlete;
use App\Entity\Exercise;
use App\Entity\ProgramDay;
use App\Entity\User;
use App\Enum\Muscle;
use App\Enum\SetType;
use App\Enum\WeightUnit;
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
 * private library, with a video and French instructions), with two sessions completed on it (the coach's
 * review, C4, compares the second with the first) and one started. The program is built by ProgramEditor
 * and the sessions by WorkoutSessionRecorder, as the app does.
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

        $data = $this->programEditor->newData($coach);
        $data->athlete = $athlete;
        $data->name = 'Browser check';
        $program = $this->programEditor->create($coach, $data);
        $week = $program->getWeeks()->first() ?: throw new \LogicException('A new program has its week 1.');
        $day = $this->programEditor->addDay($week);
        $this->programEditor->addExercise($day, $exercise);
        $this->programEditor->publishWeek($week);
        $this->programEditor->publish($program);
        // Two sessions completed (the second reviewed against the first, C4), then one in progress (the session screen, A4).
        $this->complete($day, [[8, '80', '8'], [8, '80', '8,5'], [10, 'PDC', '9']]);
        $this->complete($day, [[8, '82,5', '8,5'], [7, '80', '9'], [10, 'PDC', '9'], [6, '80', '9,5']], 'Épaule un peu raide au début.');
        $this->workoutSessionRecorder->start($day);
    }

    /**
     * A session of $day played to its end: a warm-up, then the work sets of its exercise, $note on it.
     *
     * @param list<array{int, string, string}> $sets reps, load and RPE of each work set, as typed
     */
    private function complete(ProgramDay $day, array $sets, ?string $note = null): void
    {
        $session = $this->workoutSessionRecorder->start($day);
        $exercise = $session->getExercises()[0];
        foreach ([[SetType::Warmup, [[12, '40', '']]], [SetType::Work, $sets]] as [$type, $typed]) {
            foreach ($typed as $index => [$reps, $load, $rpe]) {
                $data = new SetLogData($type);
                $data->reps = $reps;
                $data->load = $load;
                $data->rpe = $rpe;
                $this->workoutSessionRecorder->logSet($exercise, $type, $index + 1, $data, WeightUnit::Kg);
            }
        }
        $this->workoutSessionRecorder->saveNote($exercise, $note);
        $this->workoutSessionRecorder->finish($session);
    }

    private function user(ObjectManager $manager, string $email, string $role, string $lastName): User
    {
        $user = new User()->setEmail($email)->setRoles([$role])->setFirstName('Browser')->setLastName($lastName);
        $user->setPassword($this->passwordHasher->hashPassword($user, UserFixtures::PASSWORD));
        $manager->persist($user);

        return $user;
    }
}
