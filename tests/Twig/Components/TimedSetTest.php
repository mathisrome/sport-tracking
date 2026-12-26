<?php

declare(strict_types=1);

namespace App\Tests\Twig\Components;

use App\Entity\Program;
use App\Entity\ProgramDay;
use App\Entity\ProgramExercise;
use App\Entity\SessionExercise;
use App\Entity\User;
use App\Entity\WorkoutSession;
use App\Enum\Muscle;
use App\Enum\SetType;
use App\Tests\Support\CreatesCoachAthleteLinks;
use App\Tests\Support\CreatesExercises;
use App\Tests\Support\CreatesFrenchClient;
use App\Tests\Support\CreatesUsers;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Symfony\UX\LiveComponent\Test\TestLiveComponent;

/**
 * An exercise done against the clock (#127), from the coach's box to the set, the summary and the coach's review. The
 * stopwatch itself runs in the browser: tests/Browser/StopwatchTest.php.
 */
final class TimedSetTest extends WebTestCase
{
    use CreatesCoachAthleteLinks;
    use CreatesExercises;
    use CreatesFrenchClient;
    use CreatesUsers;
    use InteractsWithLiveComponents;

    private KernelBrowser $client;
    private User $coach;
    private User $athlete;
    private ProgramDay $day;

    protected function setUp(): void
    {
        $this->client = self::createFrenchClient();
        $this->coach = self::createUser('coach@timed-set.test', [User::ROLE_COACH]);
        $this->athlete = self::createUser('athlete@timed-set.test', [User::ROLE_ATHLETE]);
        self::createActiveLink($this->coach, $this->athlete);
        $program = new Program($this->athlete, $this->coach, 'Chrono', new \DateTimeImmutable('2026-06-01'));
        $this->day = $program->addWeek()->publish()->addDay('Bas du corps');
        $this->day->addExercise(self::createExercise($this->coach, 'Lunges', Muscle::Quadriceps))->getPrescription()->setSets(1)->setReps(100);
        $program->activate();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->persist($program);
        $em->flush();
    }

    public function testTheCoachChecksForTimeAndTheAthleteSeesIt(): void
    {
        $this->client->loginUser($this->coach);
        $exercise = $this->day->getOrderedExercises()[0];
        $panel = $this->createLiveComponent('ProgramExerciseForm', ['programExercise' => $exercise], $this->client);
        self::assertStringContainsString('Au chrono', $panel->render()->toString());

        $panel->submitForm(['prescription' => ['timed' => '1']], 'save');
        self::assertResponseIsSuccessful();
        self::assertTrue($this->reload(ProgramExercise::class, (int) $exercise->getId())->getPrescription()->isTimed());

        $session = $this->session('now', completed: false);
        $this->client->loginUser($this->athlete);
        $this->client->request('GET', \sprintf('/sessions/%d', $session->getId()));
        self::assertSelectorTextSame('[data-test="exercise-sets-reps"]', '1 × 100 au chrono');
        self::assertSelectorExists('[data-test="set-work-1"][data-controller~="stopwatch"] [data-test="stopwatch-start"]');

        $this->client->loginUser($this->coach);
        $panel = $this->createLiveComponent('ProgramExerciseForm', ['programExercise' => $this->reload(ProgramExercise::class, (int) $exercise->getId())], $this->client);
        $panel->submitForm(['prescription' => ['timed' => null]], 'save');
        self::assertFalse($this->reload(ProgramExercise::class, (int) $exercise->getId())->getPrescription()->isTimed());
    }

    public function testAnExerciseNotTimedIsLoggedAsBefore(): void
    {
        $exercise = $this->session('now', completed: false)->getExercises()[0];
        $this->client->loginUser($this->athlete);

        $html = $this->row($exercise)->render()->toString();

        self::assertStringNotContainsString('stopwatch', $html);
        self::assertStringNotContainsString('set-minutes', $html);
    }

    public function testATimeBeatenIsSaidOnlyWithTheSameReps(): void
    {
        $this->timed();
        $this->session('2026-06-01 10:00', 280);
        $exercise = $this->session('now', completed: false)->getExercises()[0];
        $this->client->loginUser($this->athlete);
        $crawler = $this->row($exercise)->render()->crawler();
        self::assertSame("Dernière fois : 100 répétitions en 4\u{A0}min\u{A0}40", $crawler->filter('[data-test="set-time-previous"]')->text());

        $this->client->request('GET', \sprintf('/sessions/%d', $exercise->getSession()->getId()));
        self::assertSelectorTextSame('[data-test="exercise-previous-time"]', "4\u{A0}min\u{A0}40", 'In the "Last session" drawer too.');

        // Without an RPE.
        $this->log($exercise, ['reps' => '100', 'load' => 'PDC', 'minutes' => '4', 'seconds' => '39']);
        self::assertResponseIsSuccessful();
        $set = $this->reload(SessionExercise::class, (int) $exercise->getId())->getSetLog(SetType::Work, 1);
        self::assertSame([279, null], [$set?->getDurationSeconds(), $set?->getRpe()]);
        self::assertSelectorTextSame('[data-test="set-time"]', "4\u{A0}min\u{A0}39");
        self::assertSelectorTextSame('[data-test="set-time-beaten"]', 'Temps battu');
        self::assertSelectorTextSame('[data-test="set-saved"]', 'Série 1 enregistrée. Temps battu');

        // The same time, fewer reps or no time at all: nothing is beaten.
        foreach ([['100', '4', '40'], ['90', '3', ''], ['100', '', '']] as [$reps, $minutes, $seconds]) {
            $this->log($exercise, ['reps' => $reps, 'load' => 'PDC', 'minutes' => $minutes, 'seconds' => $seconds]);
            self::assertResponseIsSuccessful();
            self::assertSelectorNotExists('[data-test="set-time-beaten"]');
        }
        self::assertNull($this->reload(SessionExercise::class, (int) $exercise->getId())->getSetLog(SetType::Work, 1)?->getDurationSeconds(), 'A set forgotten by the stopwatch is kept without a time.');
    }

    public function testARequiredRpeIsNotAskedForOnATimedSet(): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $this->reload(User::class, (int) $this->athlete->getId())->setRpeRequired(true);
        $em->flush();
        $exercise = $this->session('now', completed: false)->getExercises()[0];
        $this->client->loginUser($this->athlete);
        $values = ['reps' => '100', 'load' => 'PDC'];
        $this->log($exercise, $values);
        self::assertResponseStatusCodeSame(422, 'Asked for on an exercise not timed.');

        $this->reload(SessionExercise::class, (int) $exercise->getId())->getPrescription()->setTimed(true);
        self::getContainer()->get(EntityManagerInterface::class)->flush();
        $this->log($exercise, $values + ['minutes' => '4', 'seconds' => '40']);

        self::assertResponseIsSuccessful();
        self::assertSame(280, $this->reload(SessionExercise::class, (int) $exercise->getId())->getSetLog(SetType::Work, 1)?->getDurationSeconds());
    }

    public function testATimedSetIsReopenedWithItsMinutesAndSeconds(): void
    {
        $this->timed();
        foreach ([[299, '4', '59'], [300, '5', '0']] as [$duration, $minutes, $seconds]) {
            $session = $this->session('today 10:00', $duration);
            $exercise = $session->getExercises()[0];
            $this->client->loginUser($this->athlete);
            $crawler = $this->row($exercise)->render()->crawler();

            foreach (['minutes' => [$minutes, '99'], 'seconds' => [$seconds, '59']] as $field => [$value, $max]) {
                $input = $crawler->filter(\sprintf('[name="set_%d_work_1[%s]"]', $exercise->getId(), $field));
                self::assertSame([$value, 'numeric', '0', $max, null], [$input->attr('value'), $input->attr('inputmode'), $input->attr('min'), $input->attr('max'), $input->attr('required')]);
            }
        }
    }

    public function testAFinishedSessionIsCorrectedWithoutAStopwatch(): void
    {
        $this->timed();
        $exercise = $this->session('now', 280)->getExercises()[0];
        $this->client->loginUser($this->athlete);
        $row = $this->row($exercise);
        self::assertStringContainsString('set-minutes', $row->render()->toString());

        $html = $row->call('remove')->render()->toString();

        self::assertStringContainsString('set-minutes', $html, 'The time is typed.');
        self::assertStringNotContainsString('stopwatch-start', $html);
        self::assertDoesNotMatchRegularExpression('/data-controller="[^"]*stopwatch/', $html);
    }

    public function testAnInvalidTimeIsReportedAndNotStored(): void
    {
        $this->timed();
        $exercise = $this->session('now', completed: false)->getExercises()[0];
        $this->client->loginUser($this->athlete);

        $this->log($exercise, ['reps' => '100', 'load' => 'PDC', 'minutes' => '4', 'seconds' => '75']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[data-test="set-time-errors"]', 'Indiquez de 0 à 59 secondes.');
        self::assertNull($this->reload(SessionExercise::class, (int) $exercise->getId())->getSetLog(SetType::Work, 1));
    }

    public function testTheTimeIsOnTheSummaryTheProgressAndTheCoachsReview(): void
    {
        $this->timed();
        $this->session('2026-06-01 10:00', 280);
        $session = $this->session('2026-06-08 10:00', 275);
        $recap = \sprintf('/sessions/%d/recap', $session->getId());

        $this->client->loginUser($this->athlete);
        $this->client->request('GET', $recap);
        self::assertSelectorTextSame('[data-test="workout-recap-set"]', "100 × PDC, 4\u{A0}min\u{A0}35");
        self::assertSelectorNotExists('[data-test="workout-recap-missing-rpe"]', 'A timed set is not asked for its RPE.');
        $this->client->request('GET', \sprintf('/progress?exercise=%d', $session->getExercises()[0]->getExercise()->getId()));
        self::assertSelectorTextContains(\sprintf('[data-test="progress-session-%d"]', $session->getId()), "100 × PDC (4\u{A0}min\u{A0}35)");

        $this->client->loginUser($this->coach);
        $this->client->request('GET', $recap);
        self::assertSelectorTextSame('[data-test="workout-review-time"]', "4\u{A0}min\u{A0}35");
        self::assertSelectorExists('[data-test="workout-review-change-up"]', 'As many reps, faster.');
    }

    private function timed(): void
    {
        $this->day->getOrderedExercises()[0]->getPrescription()->setTimed(true);
        self::getContainer()->get(EntityManagerInterface::class)->flush();
    }

    /**
     * A session of the day; completed, its set done in $seconds.
     */
    private function session(string $startedAt, ?int $seconds = null, bool $completed = true): WorkoutSession
    {
        $start = new \DateTimeImmutable($startedAt);
        $session = WorkoutSession::start($this->reload(ProgramDay::class, (int) $this->day->getId()), 1, $start);
        if ($completed) {
            $session->getExercises()[0]->logSet(SetType::Work, 1, 100, null, 'PDC', null, $start, $seconds);
            $session->finish($start->modify('+1 hour'));
        }
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->persist($session);
        $em->flush();

        return $session;
    }

    private function row(SessionExercise $exercise): TestLiveComponent
    {
        $component = $this->createLiveComponent('SetLogForm', ['exercise' => $this->reload(SessionExercise::class, (int) $exercise->getId()), 'type' => SetType::Work, 'number' => 1, 'editing' => true], $this->client);
        $this->client->catchExceptions(true);

        return $component;
    }

    /**
     * @param array<string, string> $values
     */
    private function log(SessionExercise $exercise, array $values): void
    {
        $this->row($exercise)->submitForm([\sprintf('set_%d_work_1', $exercise->getId()) => $values], 'save');
    }

    /**
     * After a request the kernel has rebooted: read again from the current container.
     *
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function reload(string $class, int $id): object
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em->find($class, $id) ?? self::fail('It is gone.');
    }
}
