<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Dto\SetLogData;
use App\Dto\WellnessCheckInData;
use App\Entity\CoachAthlete;
use App\Entity\Exercise;
use App\Entity\ProgramDay;
use App\Entity\User;
use App\Entity\WorkoutSession;
use App\Enum\Muscle;
use App\Enum\SetTechnique;
use App\Enum\SetType;
use App\Enum\WeightUnit;
use App\Enum\WellnessRating;
use App\Service\ProgramEditor;
use App\Service\SessionCommenter;
use App\Service\WellnessCheckInRecorder;
use App\Service\WorkoutSessionRecorder;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Bundle\FixturesBundle\FixtureGroupInterface;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Accounts and data of the browser tests (tests/Browser/), kept apart from the
 * developer and claude.* accounts so that nothing else depends on them: browser.coach coaches
 * browser.sportif, who follows a published program (one week, one day, one exercise of browser.coach's
 * private library, with a video and French instructions), with two sessions completed on it (the coach's
 * review, C4, compares the second with the first and shows the check-in given before it, A3;
 * a check-in before each of the two gives the curves of the athlete's page, C2;
 * corrected after its end, A6; commented by the coach) and one started,
 * with no check-in yet, so that their home page offers to resume it and the session links to the check-in.
 * browser.coach also trains, on a published program of their own (two days, nothing played yet): their home
 * page suggests a day. browser.superset trains alone and has a session started on a superset of 3 and 2 sets
 * (tests/Browser/GroupedBlockTest.php, which logs sets on it), browser.rest one on an exercise with a 90 s
 * rest (tests/Browser/RestTimerTest.php), after a completed one of two blocks (tests/Browser/TabBarFocusTest.php), browser.timed one on
 * an exercise done against the clock, after a completed one (tests/Browser/StopwatchTest.php), browser.drops one on a
 * drop set, the RPE required (tests/Browser/OfflineSetsTest.php).
 * The programs are built by ProgramEditor and the sessions by WorkoutSessionRecorder, as the app does.
 *
 * Loaded with the other fixtures, or alone on a dev database that already has them (no purge, and
 * nothing done when the accounts are there): bin/console doctrine:fixtures:load --group=browser --append -n
 */
final class BrowserWalkFixtures extends Fixture implements FixtureGroupInterface
{
    public const string ADMIN = 'browser.admin@sport-tracking.test';
    public const string COACH = 'browser.coach@sport-tracking.test';
    public const string SUPERSET = 'browser.superset@sport-tracking.test';
    public const string REST = 'browser.rest@sport-tracking.test';
    public const string TIMED = 'browser.timed@sport-tracking.test';
    public const string DROPS = 'browser.drops@sport-tracking.test';
    public const string ATHLETE = 'browser.sportif@sport-tracking.test';

    public function __construct(
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly ProgramEditor $programEditor,
        private readonly WorkoutSessionRecorder $workoutSessionRecorder,
        private readonly WellnessCheckInRecorder $wellnessCheckInRecorder,
        private readonly SessionCommenter $sessionCommenter,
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
        $day->getOrderedExercises()[0]->getPrescription()->setWarmup('1-2');
        // Two sessions completed (the second reviewed against the first, C4, an RPE left out), then one in progress (the session screen, A4).
        $this->complete($day, [[8, '80', '8'], [8, '80', '8,5'], [10, 'PDC', '9']], checkIn: $this->checkIn(WellnessRating::VeryGood));
        $reviewed = $this->complete($day, [[8, '82,5', '8,5'], [7, '80', '9'], [10, 'PDC', ''], [6, '80', '9,5']], 'Épaule un peu raide au début.', $this->checkIn(WellnessRating::Bad, 'Nuit courte.'));
        // The second one corrected since: marked for the coach and in the athlete's history (A6).
        $this->workoutSessionRecorder->saveNote($reviewed->getExercises()[0], 'Épaule un peu raide au début, puis plus rien.');
        $this->sessionCommenter->save($reviewed, "Belle progression au développé.\nGardez 80 kg la semaine prochaine, en descendant moins vite.");
        $this->workoutSessionRecorder->start($day);
        // The home page of an athlete with no session in progress (A1): a day suggested, another in the week.
        $this->publishedDays($coach, $coach, 'Browser check (coach)', $exercise, 2);
        $this->startSuperset($manager);
        $this->startWithRest($manager);
        $this->startTimed($manager);
        $this->startDropSet($manager);
    }

    /**
     * browser.drops's session in progress: two sets of a drop set, whose RPE they ask of themselves.
     */
    private function startDropSet(ObjectManager $manager): void
    {
        $athlete = $this->user($manager, self::DROPS, User::ROLE_COACH, 'Drop set')->setRpeRequired(true);
        $raise = new Exercise($athlete, Muscle::Shoulders)->setNameEn('Lateral raise')->setNameFr('Élévation latérale');
        $manager->persist($raise);
        $manager->flush();

        [$day] = $this->publishedDays($athlete, $athlete, 'Browser check (drops)', $raise, 1);
        $day->getOrderedExercises()[0]->getPrescription()->setSets(2)->setTechnique(SetTechnique::DropSet);
        $this->workoutSessionRecorder->start($day);
    }

    /**
     * browser.timed's session in progress: one set of 100 reps done as fast as possible, in 4 min 40 last time.
     */
    private function startTimed(ObjectManager $manager): void
    {
        $athlete = $this->user($manager, self::TIMED, User::ROLE_COACH, 'Chrono');
        $lunges = new Exercise($athlete, Muscle::Quadriceps)->setNameEn('Walking lunges')->setNameFr('Fentes marchées');
        $manager->persist($lunges);
        $manager->flush();

        [$day] = $this->publishedDays($athlete, $athlete, 'Browser check (timed)', $lunges, 1);
        $day->getOrderedExercises()[0]->getPrescription()->setSets(1)->setReps(100)->setTimed(true)->setRestSeconds(0);
        $this->complete($day, [[100, 'PDC', '', 280]]);
        $this->workoutSessionRecorder->start($day);
    }

    /**
     * browser.rest's session in progress: an exercise with 90 s of rest after each set. Before it, one of two blocks
     * just completed, still open to corrections (A6).
     */
    private function startWithRest(ObjectManager $manager): void
    {
        $athlete = $this->user($manager, self::REST, User::ROLE_COACH, 'Repos');
        $row = new Exercise($athlete, Muscle::Back)->setNameEn('Seated row')->setNameFr('Tirage assis');
        $manager->persist($row);
        $manager->flush();

        $days = $this->publishedDays($athlete, $athlete, 'Browser check (rest)', $row, 2);
        $day = $days[0];
        $completed = $days[1] ?? throw new \LogicException('Two days were asked for.');
        $day->getOrderedExercises()[0]->getPrescription()->setSets(3)->setRestSeconds(90);
        $this->programEditor->addExercise($completed, $row);
        $this->complete($completed, [[10, '40', '8']]);
        $this->workoutSessionRecorder->start($day);
    }

    /**
     * browser.superset's session in progress: a block of two exercises, 3 sets straight to 2 sets, then a rest, and a
     * block of one.
     */
    private function startSuperset(ObjectManager $manager): void
    {
        $athlete = $this->user($manager, self::SUPERSET, User::ROLE_COACH, 'Superset');
        $curl = new Exercise($athlete, Muscle::Biceps)->setNameEn('Hammer curl')->setNameFr('Curl marteau');
        $extension = new Exercise($athlete, Muscle::Triceps)->setNameEn('Overhead extension')->setNameFr('Extension au-dessus de la tête');
        $manager->persist($curl);
        $manager->persist($extension);
        $manager->flush();

        [$day] = $this->publishedDays($athlete, $athlete, 'Browser check (superset)', $curl, 1);
        $first = $day->getOrderedExercises()[0];
        $second = $this->programEditor->addExercise($day, $extension);
        $this->programEditor->addExercise($day, $curl);
        $first->getPrescription()->setSets(3)->setRestSeconds(0);
        $second->getPrescription()->setSets(2)->setRestSeconds(90);
        $this->programEditor->groupExercises($day, [$first, $second], SetTechnique::Superset);
        $this->workoutSessionRecorder->start($day);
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

    /**
     * A session of $day played to its end: a warm-up, then the work sets of its exercise, $note on it, $checkIn before it.
     *
     * @param list<array{0: int, 1: string, 2: string, 3?: int}> $sets reps, load and RPE of each work set, as typed, then its time in seconds
     */
    private function complete(ProgramDay $day, array $sets, ?string $note = null, ?WellnessCheckInData $checkIn = null): WorkoutSession
    {
        $session = $this->workoutSessionRecorder->start($day);
        if ($checkIn instanceof WellnessCheckInData) {
            $this->wellnessCheckInRecorder->save($session, $checkIn);
        }
        $exercise = $session->getExercises()[0];
        foreach ([[SetType::Warmup, [[12, '40', '']]], [SetType::Work, $sets]] as [$type, $typed]) {
            foreach ($typed as $index => $set) {
                [$reps, $load, $rpe] = $set;
                $data = new SetLogData($type);
                $data->reps = $reps;
                $data->load = $load;
                $data->rpe = $rpe;
                if (isset($set[3])) {
                    [$data->minutes, $data->seconds] = [intdiv($set[3], 60), $set[3] % 60];
                }
                $this->workoutSessionRecorder->logSet($exercise, $type, $index + 1, $data, WeightUnit::Kg);
            }
        }
        $this->workoutSessionRecorder->saveNote($exercise, $note);
        $this->workoutSessionRecorder->finish($session);

        return $session;
    }

    private function checkIn(WellnessRating $sleep, ?string $note = null): WellnessCheckInData
    {
        $data = new WellnessCheckInData();
        $data->mood = WellnessRating::Good;
        $data->sleep = $sleep;
        $data->energy = WellnessRating::Average;
        $data->sorenessUpper = WellnessRating::VeryGood;
        $data->stress = WellnessRating::Good;
        $data->note = $note;

        return $data;
    }

    private function user(ObjectManager $manager, string $email, string $role, string $lastName): User
    {
        $user = new User()->setEmail($email)->setRoles([$role])->setFirstName('Browser')->setLastName($lastName);
        if (User::ROLE_ADMIN !== $role) {
            $user->answerHealthDataConsent(true, new \DateTimeImmutable());
        }
        $user->setPassword($this->passwordHasher->hashPassword($user, UserFixtures::PASSWORD));
        $manager->persist($user);

        return $user;
    }
}
