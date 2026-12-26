<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Exercise;
use App\Entity\Program;
use App\Entity\ProgramDay;
use App\Entity\SessionExercise;
use App\Entity\User;
use App\Entity\WorkoutSession;
use App\Enum\Muscle;
use App\Enum\SetType;
use App\Enum\WeightUnit;
use App\Enum\WorkoutSessionStatus;
use App\Service\PreviousSetsProvider;
use App\Tests\Support\CreatesExercises;
use App\Tests\Support\CreatesUsers;
use App\ValueObject\Load;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * "Semaine précédente" (§5.8, #23): the work sets of the latest completed session holding the same
 * exercise, on the same day at the same letter first, else anywhere; never the warm-ups.
 */
final class PreviousSetsProviderTest extends KernelTestCase
{
    use CreatesExercises;
    use CreatesUsers;

    private EntityManagerInterface $em;
    private User $athlete;
    private User $coach;
    private Exercise $press;
    private Exercise $curl;
    private Program $program;

    protected function setUp(): void
    {
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        // Deleting the users (on re-creation) deletes their programs, sessions and the coach's exercises.
        $this->coach = self::createUser('coach@previous-sets.test', [User::ROLE_COACH]);
        $this->athlete = self::createUser('athlete@previous-sets.test', [User::ROLE_ATHLETE]);
        $this->press = self::createExercise($this->coach, 'Bench Press');
        $this->curl = self::createExercise($this->coach, 'Curl', Muscle::Biceps);
        $this->program = $this->program($this->athlete);
    }

    public function testTheSameDayAndLetterComeFirstForATopSetAndABackOffSet(): void
    {
        // Week 1, day 1: A = Top Set, B = Back Off Set of the same exercise.
        $day1 = $this->program->getWeek(1)?->getOrderedDays()[0] ?? self::fail('No day 1.');
        $last = $this->session($day1, '-8 days');
        $this->log($last->getExercises()[0], [[5, '100'], [5, '100']]);
        $this->log($last->getExercises()[1], [[8, '80'], [8, '80'], [8, '80']]);
        $this->complete($last, '-8 days');
        // Later, on day 2: the same exercise, at A.
        $other = $this->session($this->program->getWeek(1)?->getOrderedDays()[1] ?? self::fail('No day 2.'), '-6 days');
        $this->log($other->getExercises()[0], [[6, '90']]);
        $this->complete($other, '-6 days');

        // Week 2, day 1: each letter finds its own sets, not the more recent day 2.
        $current = $this->session($this->program->getWeek(2)?->getOrderedDays()[0] ?? self::fail('No day 1 in week 2.'), 'now');

        self::assertSame([1 => [5, '100'], 2 => [5, '100']], $this->values($current->getExercises()[0]));
        self::assertSame([1 => [8, '80'], 2 => [8, '80'], 3 => [8, '80']], $this->values($current->getExercises()[1]));
    }

    public function testElseTheLatestOccurrenceInAnyProgramOrDay(): void
    {
        $day1 = $this->program->getWeek(1)?->getOrderedDays()[0] ?? self::fail('No day 1.');
        $older = $this->session($day1, '-8 days');
        $this->log($older->getExercises()[0], [[5, '100']]);
        $this->complete($older, '-8 days');
        // The latest one, in another (earlier) program of the athlete: its first letter holding the exercise.
        $otherProgram = $this->program($this->athlete, archived: true);
        $latest = $this->session($otherProgram->getWeek(1)?->getOrderedDays()[0] ?? self::fail('No day 1.'), '-2 days');
        $this->log($latest->getExercises()[0], [[4, '105']]);
        $this->log($latest->getExercises()[1], [[9, '75']]);
        $this->complete($latest, '-2 days');

        // Day 2 was never played: the latest session wins, whatever its program.
        $current = $this->session($this->program->getWeek(2)?->getOrderedDays()[1] ?? self::fail('No day 2 in week 2.'), 'now');

        self::assertSame([1 => [4, '105']], $this->values($current->getExercises()[0]));
    }

    public function testWarmupsAreNeverTakenNorAnOccurrenceWithWarmupsOnly(): void
    {
        $day1 = $this->program->getWeek(1)?->getOrderedDays()[0] ?? self::fail('No day 1.');
        $older = $this->session($day1, '-8 days');
        $this->log($older->getExercises()[0], [[5, '100']], warmups: [[10, '40'], [5, '60']]);
        $this->complete($older, '-8 days');
        // More recent, same slot, but only warm-ups logged (the work sets skipped): not "last time".
        $warmupsOnly = $this->session($day1, '-4 days');
        $this->log($warmupsOnly->getExercises()[0], [], warmups: [[10, '40']]);
        $this->complete($warmupsOnly, '-4 days');

        $current = $this->session($this->program->getWeek(2)?->getOrderedDays()[0] ?? self::fail('No day 1 in week 2.'), 'now');

        self::assertSame([1 => [5, '100']], $this->values($current->getExercises()[0]));
    }

    public function testOnlyTheAthletesCompletedSessionsCount(): void
    {
        $day1 = $this->program->getWeek(1)?->getOrderedDays()[0] ?? self::fail('No day 1.');
        $abandoned = $this->session($day1, '-3 days');
        $this->log($abandoned->getExercises()[0], [[3, '110']]);
        $abandoned->abandon(new \DateTimeImmutable('-3 days'));
        $inProgress = $this->session($day1, '-1 day');
        $this->log($inProgress->getExercises()[0], [[2, '115']]);
        // Another athlete, same exercise and coach.
        $other = self::createUser('other-athlete@previous-sets.test', [User::ROLE_ATHLETE]);
        $theirs = $this->session($this->program($other)->getWeek(1)?->getOrderedDays()[0] ?? self::fail('No day 1.'), '-2 days');
        $this->log($theirs->getExercises()[0], [[1, '200']]);
        $this->complete($theirs, '-2 days');
        $this->em->flush();

        $current = $this->session($this->program->getWeek(2)?->getOrderedDays()[0] ?? self::fail('No day 1 in week 2.'), 'now');

        self::assertSame([], $this->values($current->getExercises()[0]), 'Nothing completed yet: the first time.');
        self::assertSame([], $this->values($current->getExercises()[2]), 'Never played: nothing.');
    }

    public function testOnlySessionsLaunchedBeforeItCountForAPastSession(): void
    {
        $day1 = $this->program->getWeek(1)?->getOrderedDays()[0] ?? self::fail('No day 1.');
        // The last two launched in the same second: the id settles their order.
        $sessions = [];
        foreach ([['2026-06-01 10:00', '90'], ['2026-06-08 10:00', '100'], ['2026-06-08 10:00', '110']] as [$at, $load]) {
            $session = $this->session($day1, $at);
            $this->log($session->getExercises()[0], [[5, $load]]);
            $this->complete($session, $at);
            $sessions[] = $session;
        }

        self::assertSame([], $this->values($sessions[0]->getExercises()[0]));
        self::assertSame([1 => [5, '90']], $this->values($sessions[1]->getExercises()[0]));
        self::assertSame([1 => [5, '100']], $this->values($sessions[2]->getExercises()[0]));
    }

    /**
     * A program for $athlete by the coach, active unless $archived, weeks 1 and 2 alike: day 1 = A
     * Bench Press (Top Set), B Bench Press (Back Off Set), C Curl; day 2 = A Bench Press, B Curl.
     */
    private function program(User $athlete, bool $archived = false): Program
    {
        $program = new Program($athlete, $this->coach, 'Force', new \DateTimeImmutable('-14 days'));
        $week = $program->addWeek()->publish();
        $day1 = $week->addDay('Haut du corps');
        $day1->addExercise($this->press)->getPrescription()->setSets(2)->setReps(5);
        $day1->addExercise($this->press)->getPrescription()->setSets(3)->setReps(8);
        $day1->addExercise($this->curl)->getPrescription()->setSets(2)->setReps(12);
        $day2 = $week->addDay('Full body');
        $day2->addExercise($this->press)->getPrescription()->setSets(3)->setReps(6);
        $day2->addExercise($this->curl)->getPrescription()->setSets(2)->setReps(12);
        $program->duplicateWeek($week)->publish();
        $program->activate();
        if ($archived) {
            $program->archive();
        }
        $this->em->persist($program);
        $this->em->flush();

        return $program;
    }

    private function session(ProgramDay $day, string $startedAt): WorkoutSession
    {
        $session = WorkoutSession::start($day, $day->getWeek()->getNumber(), new \DateTimeImmutable($startedAt));
        $this->em->persist($session);
        $this->em->flush();

        return $session;
    }

    /**
     * @param list<array{int, string}> $work    reps and load in kg of each work set
     * @param list<array{int, string}> $warmups the same for the warm-up sets
     */
    private function log(SessionExercise $exercise, array $work, array $warmups = []): void
    {
        foreach ([[SetType::Warmup, $warmups], [SetType::Work, $work]] as [$type, $sets]) {
            foreach ($sets as $index => [$reps, $load]) {
                $exercise->logSet($type, $index + 1, $reps, Load::fromInput($load, WeightUnit::Kg), null, '8', new \DateTimeImmutable());
            }
        }
        $this->em->flush();
    }

    /**
     * Ended with "Fin de séance" (not built yet: written straight to the database).
     */
    private function complete(WorkoutSession $session, string $finishedAt): void
    {
        $this->em->createQuery(\sprintf('UPDATE %s s SET s.status = :status, s.finishedAt = :at WHERE s.id = :id', WorkoutSession::class))
            ->setParameter('status', WorkoutSessionStatus::Completed)
            ->setParameter('at', new \DateTimeImmutable($finishedAt.' +1 hour'))
            ->setParameter('id', $session->getId())
            ->execute();
    }

    /**
     * @return array<int, array{?int, ?string}> reps and load of each previous work set, by number
     */
    private function values(SessionExercise $exercise): array
    {
        $values = [];
        foreach (self::getContainer()->get(PreviousSetsProvider::class)->getPreviousPerformance($exercise, $exercise->getSession()->getAthlete())->sets ?? [] as $set) {
            $values[$set->getSetNumber()] = [$set->getReps(), $set->getLoad()?->value];
        }

        return $values;
    }
}
