<?php

declare(strict_types=1);

// Adds to the fixtures what the page walk (pages.spec.mjs) needs so that every page has a link to
// follow: claude.coach coaches claude.sportif, who follows a published program (one week, one day,
// one exercise) and has a session started on it, and claude.coach has a private exercise. Writes to
// the dev database only, never the test one, and runs again without duplicates or clashes: an active
// coach or program already there is kept. Run by the CI's `browser` job:
//
//   docker compose exec -T php php tests/Browser/seed.php

use App\Entity\CoachAthlete;
use App\Entity\Exercise;
use App\Entity\Program;
use App\Entity\User;
use App\Entity\WorkoutSession;
use App\Enum\Muscle;
use App\Kernel;
use App\Service\ProgramEditor;
use Symfony\Component\Dotenv\Dotenv;

require __DIR__.'/../../vendor/autoload.php';

new Dotenv()->bootEnv(__DIR__.'/../../.env');

const COACH = 'claude.coach@sport-tracking.test';
const ATHLETE = 'claude.sportif@sport-tracking.test';
const PROGRAM = 'Browser check';
const EXERCISE = 'Browser check press';

$environment = $_SERVER['APP_ENV'] ?? 'dev';
if ('test' === $environment) {
    fwrite(STDERR, "seed.php writes to the dev database: run it without APP_ENV=test.\n");
    exit(1);
}
$kernel = new Kernel(is_string($environment) ? $environment : 'dev', (bool) ($_SERVER['APP_DEBUG'] ?? false));
$kernel->boot();
$entityManager = $kernel->getContainer()->get('doctrine.orm.entity_manager');

$users = $entityManager->getRepository(User::class);
$coach = $users->findOneBy(['email' => COACH]);
$athlete = $users->findOneBy(['email' => ATHLETE]);
if (!$coach instanceof User || !$athlete instanceof User) {
    fwrite(STDERR, 'The fixtures have no '.COACH.' or '.ATHLETE.": load them first (doctrine:fixtures:load).\n");
    exit(1);
}

// An athlete has one active coach at most (CoachAthlete::UNIQUE_ACTIVE_ATHLETE): a link ended earlier
// doesn't count, and another coach's active link (a dev database used by hand) is left alone.
$link = $entityManager->getRepository(CoachAthlete::class)->findActiveForAthlete($athlete);
if (null === $link) {
    $entityManager->persist(new CoachAthlete($coach, ATHLETE)->accept($athlete));
} elseif ($link->getCoach() !== $coach) {
    fwrite(STDERR, ATHLETE.' already has another active coach: the coaching pages will show no athlete.'."\n");
}

if (null === $entityManager->getRepository(Exercise::class)->findOneBy(['owner' => $coach, 'nameEn' => EXERCISE])) {
    $entityManager->persist(new Exercise($coach, Muscle::Chest)->setNameEn(EXERCISE)->setNameFr(EXERCISE));
}

// An athlete follows one active program at most: the one already there (written by hand on a dev
// database, or by an earlier run) serves the walk as well.
$program = $entityManager->getRepository(Program::class)->findActiveFor($athlete);
if (!$program instanceof Program) {
    $exercise = $entityManager->getRepository(Exercise::class)->findOneBy(['owner' => null]);
    if (!$exercise instanceof Exercise) {
        fwrite(STDERR, "The fixtures have no global exercise: load them first (doctrine:fixtures:load).\n");
        exit(1);
    }
    // What ProgramEditor does (create, addDay, addExercise, publishWeek, publish), without its
    // services, which the container keeps private.
    $program = new Program($athlete, $coach, PROGRAM, new DateTimeImmutable('today'));
    $week = $program->addWeek();
    $day = $week->addDay('Day 1');
    $day->addExercise($exercise)->getPrescription()
        ->setSets(ProgramEditor::DEFAULT_SETS)
        ->setReps(...ProgramEditor::DEFAULT_REPS)
        ->setRestSeconds(ProgramEditor::DEFAULT_REST_SECONDS);
    $week->publish();
    $program->activate();
    $entityManager->persist($program);
    $entityManager->persist(WorkoutSession::start($day, 1, new DateTimeImmutable()));
}

$entityManager->flush();
echo 'Browser walk data ready: '.ATHLETE.' follows the program "'.$program->getName().'".'."\n";
