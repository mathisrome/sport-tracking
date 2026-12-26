<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Dto\SetDropData;
use App\Dto\SetLogData;
use App\Entity\Program;
use App\Entity\RestTimer;
use App\Entity\SetLog;
use App\Entity\User;
use App\Entity\WorkoutSession;
use App\Enum\RestTimerStatus;
use App\Enum\SetType;
use App\Enum\WeightUnit;
use App\Message\RestTimerElapsed;
use App\Message\RestTimerReminder;
use App\MessageHandler\RestTimerElapsedHandler;
use App\Repository\RestTimerRepository;
use App\Service\RestTimerManager;
use App\Service\WorkoutSessionRecorder;
use App\Tests\Support\CreatesExercises;
use App\Tests\Support\CreatesUsers;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

/**
 * The rests of a session, kept by the server (§5.7, #28), and the handler that ends them.
 */
final class RestTimerManagerTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use CreatesExercises;
    use CreatesUsers;

    private EntityManagerInterface $em;
    private User $athlete;
    private WorkoutSession $session;

    protected function setUp(): void
    {
        self::mockTime('2026-12-02 10:00:00.400');
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->athlete = self::createUser('athlete@rest-timer-manager.test', [User::ROLE_ATHLETE]);
        $program = new Program($this->athlete, $this->athlete, 'Program', new \DateTimeImmutable('2026-11-30'));
        $day = $program->addWeek()->publish()->addDay('Push');
        // A straight to B, then 2 minutes.
        $day->addExercise(self::createExercise($this->athlete, 'Rest press'))->getPrescription()->setSets(3)->setRestSeconds(0);
        $day->addExercise(self::createExercise($this->athlete, 'Rest row'))->getPrescription()->setSets(3)->setRestSeconds(120);
        $this->em->persist($program);
        $this->em->flush();
        $this->session = self::getContainer()->get(WorkoutSessionRecorder::class)->start($day);
    }

    public function testTheRestOfTheLastWorkSetIsOfferedThenStartedOnce(): void
    {
        self::assertNull($this->manager()->current($this->session)->offered, 'No set yet.');
        $this->log(1, 1, SetType::Warmup);
        self::assertNull($this->manager()->current($this->session)->offered, 'A warm-up has no prescribed rest.');
        $this->log(0, 1);
        self::assertNull($this->manager()->current($this->session)->offered, 'Straight to the next exercise.');
        $set = $this->log(1, 1);
        self::assertSame($set, $this->manager()->current($this->session)->offered);
        self::assertSame([], $this->sent(), 'Manual by default.');

        $this->manager()->start($this->session);
        $this->manager()->start($this->session);

        self::assertCount(1, $this->timers());
        $timer = $this->manager()->current($this->session)->running ?? self::fail('No rest is running.');
        self::assertSame(['10:00:00', '10:02:00'], [$timer->getStartedAt()->format('H:i:s'), $timer->getEndsAt()->format('H:i:s')]);
        // The end is on a whole second, 119.6 s away.
        self::assertSame([[$timer->getId(), 119600]], $this->sent());
        self::assertSame([[$timer->getId(), 109600]], $this->sent(RestTimerReminder::class));
    }

    public function testTheRestStartsByItselfWhenTheAthleteChoseSo(): void
    {
        $this->athlete->setAutoStartRest(true);
        $this->em->flush();

        $this->log(0, 1);
        self::assertSame([], $this->timers());
        $set = $this->log(1, 1);
        self::assertSame($set, $this->manager()->current($this->session)->running?->getTriggerSetLog());

        // Correcting that set doesn't start another one.
        $this->manager()->skip($this->session);
        $this->log(1, 1);
        self::assertNull($this->manager()->current($this->session)->running);
        self::assertCount(1, $this->timers());
    }

    public function testANewSetEndsTheRestBeforeIt(): void
    {
        $this->log(1, 1);
        $this->manager()->start($this->session);
        self::mockTime('2026-12-02 10:01');
        $set = $this->log(1, 2);

        self::assertSame([RestTimerStatus::Skipped], $this->statuses());
        self::assertSame($set, $this->manager()->current($this->session)->offered);
        $this->manager()->start($this->session);
        self::assertSame([RestTimerStatus::Skipped, RestTimerStatus::Running], $this->statuses());
    }

    public function testAnAutomaticRestReplacesTheOneStillRunning(): void
    {
        $this->athlete->setAutoStartRest(true);
        $this->em->flush();

        $this->log(1, 1);
        $second = $this->log(1, 2);

        self::assertSame([RestTimerStatus::Skipped, RestTimerStatus::Running], $this->statuses());
        self::assertSame($second, $this->manager()->current($this->session)->running?->getTriggerSetLog());
    }

    public function testADropAddedToAValidatedSetStartsItsRunningRestAgain(): void
    {
        $this->athlete->setAutoStartRest(true);
        $this->em->flush();
        $set = $this->log(1, 1, drops: 1);
        self::assertCount(1, $this->timers(), 'One rest after the set and its drop.');

        self::mockTime('2026-12-02 10:00:30');
        $this->log(1, 1, drops: 1);
        self::assertSame([RestTimerStatus::Running], $this->statuses(), 'Nothing added: the rest goes on.');
        $this->log(1, 1, drops: 2);
        $running = $this->manager()->current($this->session)->running ?? self::fail('No rest is running.');
        self::assertSame([$set, '10:02:30'], [$running->getTriggerSetLog(), $running->getEndsAt()->format('H:i:s')]);
        self::assertSame([RestTimerStatus::Skipped, RestTimerStatus::Running], $this->statuses());

        $this->manager()->skip($this->session);
        $this->log(1, 1, drops: 3);
        self::assertNull($this->manager()->current($this->session)->running, 'A rest skipped stays so.');
    }

    public function testAWarmUpSetLeavesTheRunningRestAlone(): void
    {
        $timer = $this->startRest();

        $this->log(0, 1, SetType::Warmup);

        self::assertSame($timer, $this->manager()->current($this->session)->running);
        self::assertSame([RestTimerStatus::Running], $this->statuses());
    }

    public function testTheHandlerFinishesTheRestAtItsEnd(): void
    {
        $timer = $this->startRest();

        self::mockTime('2026-12-02 10:01:59');
        $this->handle($timer);
        self::assertTrue($timer->isRunning(), 'Too early.');

        self::mockTime('2026-12-02 10:02:00');
        self::assertTrue($this->manager()->current($this->session)->over, 'Over on the screen, even if the worker is late.');
        $this->handle($timer);
        self::assertSame(RestTimerStatus::Finished, $timer->getStatus());
        self::assertTrue($this->manager()->current($this->session)->over);
        self::assertNull($this->manager()->current($this->session)->offered);
    }

    public function testTheHandlerIgnoresTheFirstMessageOfAnExtendedRest(): void
    {
        $timer = $this->startRest();
        self::mockTime('2026-12-02 10:01:00');
        $this->manager()->extend($this->session);
        self::assertSame('10:02:15', $timer->getEndsAt()->format('H:i:s'));
        self::assertSame([$timer->getId(), 75000], $this->sent()[1]);
        self::assertSame([$timer->getId(), 65000], $this->sent(RestTimerReminder::class)[1]);

        self::mockTime('2026-12-02 10:02:00');
        $this->handle($timer);
        self::assertTrue($timer->isRunning());

        self::mockTime('2026-12-02 10:02:15');
        $this->handle($timer);
        self::assertSame(RestTimerStatus::Finished, $timer->getStatus());

        // Too late for 15 more seconds.
        $this->manager()->extend($this->session);
        self::assertSame('10:02:15', $timer->getEndsAt()->format('H:i:s'));
        self::assertCount(2, $this->sent());
    }

    public function testTheHandlerIgnoresASkippedOrDeletedRest(): void
    {
        $timer = $this->startRest();
        $this->manager()->skip($this->session);
        self::mockTime('2026-12-02 10:02:00');
        $this->handle($timer);
        self::assertSame(RestTimerStatus::Skipped, $timer->getStatus());
        $rest = $this->manager()->current($this->session);
        self::assertSame([null, null, false], [$rest->running, $rest->offered, $rest->over]);

        self::getContainer()->get(RestTimerElapsedHandler::class)(new RestTimerElapsed(\PHP_INT_MAX));
    }

    public function testALateWorkerDoesNotTurnAFinishedRestIntoASkippedOne(): void
    {
        $this->startRest();
        self::mockTime('2026-12-02 10:05');
        $this->manager()->extend($this->session);
        self::assertCount(1, $this->sent());
        $this->log(1, 2);

        self::assertSame([RestTimerStatus::Finished], $this->statuses());
    }

    public function testDeletingItsSetKeepsTheRestAndEndingTheSessionEndsIt(): void
    {
        $timer = $this->startRest();
        self::getContainer()->get(WorkoutSessionRecorder::class)->removeSet($this->session->getExercises()[1], SetType::Work, 1);
        $this->em->refresh($timer);
        self::assertNull($timer->getTriggerSetLog());
        self::assertSame($timer, $this->manager()->current($this->session)->running);

        self::getContainer()->get(WorkoutSessionRecorder::class)->finish($this->session);
        self::assertSame(RestTimerStatus::Skipped, $timer->getStatus());
    }

    public function testASetAddedOnceTheSessionIsOverStartsNoRest(): void
    {
        $this->athlete->setAutoStartRest(true);
        $this->em->flush();
        self::getContainer()->get(WorkoutSessionRecorder::class)->finish($this->session);

        $this->log(1, 1);

        self::assertNotNull($this->session->getCorrectedAt());
        self::assertSame([], $this->timers());
        self::assertSame([], $this->sent());
    }

    public function testDeletingTheSetOfTheLastRestDoesNotBringBackTheOneBefore(): void
    {
        $this->log(1, 1);
        self::mockTime('2026-12-02 10:03');
        $this->log(1, 2);
        $this->manager()->start($this->session);
        self::getContainer()->get(WorkoutSessionRecorder::class)->removeSet($this->session->getExercises()[1], SetType::Work, 2);
        $this->em->refresh($this->timers()[0]);
        $this->manager()->skip($this->session);
        self::assertNull($this->manager()->current($this->session)->offered);

        self::mockTime('2026-12-02 10:04');
        $set = $this->log(1, 2);
        self::assertSame($set, $this->manager()->current($this->session)->offered);
    }

    private function startRest(): RestTimer
    {
        $this->log(1, 1);
        $this->manager()->start($this->session);

        return $this->manager()->current($this->session)->running ?? self::fail('No rest is running.');
    }

    private function log(int $exercise, int $number, SetType $type = SetType::Work, int $drops = 0): SetLog
    {
        $data = new SetLogData($type);
        $data->reps = 8;
        $data->load = '80';
        $data->rpe = '8';
        for ($index = 0; $index < $drops; ++$index) {
            $data->drops[$index] = new SetDropData();
            $data->drops[$index]->reps = 5;
            $data->drops[$index]->load = '60';
        }

        return self::getContainer()->get(WorkoutSessionRecorder::class)->logSet($this->session->getExercises()[$exercise], $type, $number, $data, WeightUnit::Kg);
    }

    private function handle(RestTimer $timer): void
    {
        self::getContainer()->get(RestTimerElapsedHandler::class)(new RestTimerElapsed((int) $timer->getId()));
    }

    private function manager(): RestTimerManager
    {
        return self::getContainer()->get(RestTimerManager::class);
    }

    /**
     * @return list<RestTimer>
     */
    private function timers(): array
    {
        return self::getContainer()->get(RestTimerRepository::class)->findForAthlete($this->athlete);
    }

    /**
     * @return list<RestTimerStatus>
     */
    private function statuses(): array
    {
        return array_map(static fn (RestTimer $timer): RestTimerStatus => $timer->getStatus(), $this->timers());
    }

    /**
     * @param class-string<RestTimerElapsed|RestTimerReminder> $class
     *
     * @return list<array{int, ?int}> rest and delay (ms) of each message of $class sent to the worker
     */
    private function sent(string $class = RestTimerElapsed::class): array
    {
        $transport = self::getContainer()->get('messenger.transport.async');
        self::assertInstanceOf(InMemoryTransport::class, $transport);
        $sent = [];
        foreach ($transport->getSent() as $envelope) {
            $message = $envelope->getMessage();
            if ($message instanceof $class) {
                $sent[] = [$message->restTimerId, $envelope->last(DelayStamp::class)?->getDelay()];
            }
        }

        return $sent;
    }
}
