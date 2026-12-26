<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Dto\SessionFeedbackData;
use App\Dto\SetDropData;
use App\Dto\SetLogData;
use App\Entity\Program;
use App\Entity\RestTimer;
use App\Entity\SessionExercise;
use App\Entity\User;
use App\Entity\WorkoutSession;
use App\Enum\Muscle;
use App\Enum\SetType;
use App\Enum\WeightUnit;
use App\Service\RestTimerManager;
use App\Service\WorkoutSessionRecorder;
use App\Tests\Support\CreatesExercises;
use App\Tests\Support\CreatesUsers;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * A6 · What marks a session as corrected: a change to what was logged, made after its end. (Playing it is covered
 * by WorkoutSessionControllerTest.).
 */
final class WorkoutSessionRecorderTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use CreatesExercises;
    use CreatesUsers;

    private WorkoutSessionRecorder $recorder;
    private WorkoutSession $session;

    protected function setUp(): void
    {
        self::bootKernel();
        self::mockTime('2026-12-07 18:00');
        $athlete = self::createUser('athlete@workout-session-recorder.test', [User::ROLE_COACH]);
        $program = new Program($athlete, $athlete, 'Force', new \DateTimeImmutable('2026-12-07'));
        $day = $program->addWeek()->publish()->addDay('Haut du corps');
        $day->addExercise(self::createExercise($athlete, 'Chest Press', Muscle::Chest));
        $program->activate();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->persist($program);
        $em->flush();

        $this->recorder = self::getContainer()->get(WorkoutSessionRecorder::class);
        $this->session = $this->recorder->start($day);
        self::log($this->recorder, $this->exercise(), 1, 8, '80', '8');
        $this->recorder->saveNote($this->exercise(), 'Siège bas');
    }

    /**
     * @return iterable<string, array{\Closure(WorkoutSessionRecorder, SessionExercise): void, bool}>
     */
    public static function changes(): iterable
    {
        yield 'other reps' => [static fn (WorkoutSessionRecorder $r, SessionExercise $e) => self::log($r, $e, 1, 9, '80', '8'), true];
        yield 'another load' => [static fn (WorkoutSessionRecorder $r, SessionExercise $e) => self::log($r, $e, 1, 8, '82,5', '8'), true];
        yield 'a label instead of the load' => [static fn (WorkoutSessionRecorder $r, SessionExercise $e) => self::log($r, $e, 1, 8, 'PDC', '8'), true];
        yield 'another RPE' => [static fn (WorkoutSessionRecorder $r, SessionExercise $e) => self::log($r, $e, 1, 8, '80', '8,5'), true];
        yield 'a time alone' => [static fn (WorkoutSessionRecorder $r, SessionExercise $e) => self::log($r, $e, 1, 8, '80', '8', seconds: 45), true];
        yield 'a set forgotten' => [static fn (WorkoutSessionRecorder $r, SessionExercise $e) => self::log($r, $e, 2, 8, '80', '8'), true];
        yield 'the same set validated again' => [static fn (WorkoutSessionRecorder $r, SessionExercise $e) => self::log($r, $e, 1, 8, '80', '8'), false];
        yield 'an empty drop' => [static fn (WorkoutSessionRecorder $r, SessionExercise $e) => self::log($r, $e, 1, 8, '80', '8', drops: [[null, null]]), false];
        yield 'a drop added' => [static fn (WorkoutSessionRecorder $r, SessionExercise $e) => self::log($r, $e, 1, 8, '80', '8', drops: [[5, '60']]), true];
        yield 'a set deleted' => [static fn (WorkoutSessionRecorder $r, SessionExercise $e) => $r->removeSet($e, SetType::Work, 1), true];
        yield 'an empty set deleted' => [static fn (WorkoutSessionRecorder $r, SessionExercise $e) => $r->removeSet($e, SetType::Work, 3), false];
        yield 'the exercise skipped' => [static fn (WorkoutSessionRecorder $r, SessionExercise $e) => $r->setSkipped($e, true), true];
        yield 'an exercise that was not skipped' => [static fn (WorkoutSessionRecorder $r, SessionExercise $e) => $r->setSkipped($e, false), false];
        yield 'another note' => [static fn (WorkoutSessionRecorder $r, SessionExercise $e) => $r->saveNote($e, 'Siège haut'), true];
        yield 'the same note' => [static fn (WorkoutSessionRecorder $r, SessionExercise $e) => $r->saveNote($e, ' Siège bas '), false];
    }

    /**
     * @param \Closure(WorkoutSessionRecorder, SessionExercise): void $change
     */
    #[DataProvider('changes')]
    public function testOnlyAChangeMadeAfterTheEndMarksTheSession(\Closure $change, bool $marked): void
    {
        self::assertFalse($this->stored()->isCorrected(), 'Logged while it was played.');
        self::mockTime('2026-12-07 19:00');
        $this->recorder->finish($this->session);
        self::assertFalse($this->stored()->isCorrected(), 'Ending it is not a correction.');

        // Read back from the database, as a later request does.
        self::mockTime('2026-12-07 20:00');
        $change($this->recorder, $this->exercise());

        self::assertEquals($marked ? new \DateTimeImmutable('2026-12-07 20:00') : null, $this->stored()->getCorrectedAt());
    }

    public function testValidatingASetOfASkippedExerciseAgainIsACorrection(): void
    {
        $this->recorder->setSkipped($this->exercise(), true);
        $this->recorder->finish($this->session);
        self::assertFalse($this->stored()->isCorrected());

        self::log($this->recorder, $this->exercise(), 1, 8, '80', '8');

        self::assertFalse($this->exercise()->isSkipped());
        self::assertTrue($this->stored()->isCorrected(), 'The exercise is no longer skipped.');
    }

    public function testASetShownInAnotherUnitAndValidatedUntouchedIsNoCorrection(): void
    {
        $this->recorder->finish($this->session);

        self::log($this->recorder, $this->exercise(), 1, 8, '176.4', '8', WeightUnit::Lb);
        self::assertFalse($this->stored()->isCorrected(), '80 kg is shown as 176.4 lb.');

        self::log($this->recorder, $this->exercise(), 1, 8, '180', '8', WeightUnit::Lb);
        self::assertTrue($this->stored()->isCorrected());
    }

    public function testASetDoneWithoutANetworkEndsTheRestBeforeItAndStartsNone(): void
    {
        $exercise = $this->exercise();
        $exercise->getPrescription()->setRestSeconds(90);
        $this->session->getAthlete()->setAutoStartRest(true);
        self::log($this->recorder, $exercise, 2, 8, '80', '8');
        $rests = self::getContainer()->get(RestTimerManager::class);
        self::assertInstanceOf(RestTimer::class, $rests->current($this->session)->running);

        $data = new SetLogData();
        $data->reps = 8;
        $data->load = '80';
        self::mockTime('2026-12-07 18:01');
        $this->recorder->logOfflineSet($exercise, SetType::Work, 3, $data, WeightUnit::Kg, new \DateTimeImmutable('2026-12-07 18:00:30'));

        self::assertNotNull($exercise->getSetLog(SetType::Work, 3));
        self::assertNull($rests->current($this->session)->running);
    }

    public function testASetThatComesLateLeavesTheRestAndTheBlockAlone(): void
    {
        $exercise = $this->exercise();
        $exercise->getPrescription()->setRestSeconds(90);
        $this->session->getAthlete()->setAutoStartRest(true);
        self::mockTime('2026-12-07 18:05');
        self::log($this->recorder, $exercise, 3, 8, '80', '8');

        $data = new SetLogData();
        $data->reps = 8;
        $data->load = '80';
        $this->recorder->logOfflineSet($exercise, SetType::Work, 2, $data, WeightUnit::Kg, new \DateTimeImmutable('2026-12-07 18:02'));

        self::assertNotNull($exercise->getSetLog(SetType::Work, 2));
        self::assertInstanceOf(RestTimer::class, self::getContainer()->get(RestTimerManager::class)->current($this->session)->running);
    }

    public function testDropsAreStoredWithTheirSetAndCorrected(): void
    {
        self::log($this->recorder, $this->exercise(), 2, 14, '40', '10', drops: [[5, '30', '9,5'], [8, 'PDC']]);
        self::assertSame([[5, '30', null, 9.5], [8, null, 'PDC', null]], $this->drops(2));
        self::assertCount(2, $this->exercise()->getSetLogs(SetType::Work), 'A set and its drops are one set.');
        $this->recorder->finish($this->session);

        self::log($this->recorder, $this->exercise(), 2, 14, '40', '10', drops: [[5, '30', '9,5'], [8, 'PDC']]);
        self::assertFalse($this->stored()->isCorrected(), 'The same drops.');

        self::log($this->recorder, $this->exercise(), 2, 14, '40', '10', drops: [[6, '30', '9,5'], [8, 'PDC'], [3, '10']]);
        self::assertSame([[6, '30', null, 9.5], [8, null, 'PDC', null], [3, '10', null, null]], $this->drops(2));
        self::assertTrue($this->stored()->isCorrected(), 'A drop corrected.');

        self::log($this->recorder, $this->exercise(), 2, 14, '40', '10', drops: [[8, 'PDC']]);
        self::assertSame([[8, null, 'PDC', null]], $this->drops(2), 'The first and the last drops removed.');

        $this->recorder->removeSet($this->exercise(), SetType::Work, 2);
        self::assertNull($this->exercise()->getSetLog(SetType::Work, 2), 'Its drops go with it.');
    }

    public function testGivingTheFeedbackIsNoCorrectionChangingItIs(): void
    {
        $this->recorder->finish($this->session);

        $this->feedback(8, null, null);
        self::assertFalse($this->stored()->isCorrected(), 'The first answer.');
        $this->feedback(8, 55, 'Bonne séance');
        self::assertFalse($this->stored()->isCorrected(), 'An answer left empty until then.');
        $this->feedback(8, 55, 'Bonne séance');
        self::assertFalse($this->stored()->isCorrected(), 'The same answers.');
        $this->feedback(8, 55, null);
        self::assertTrue($this->stored()->isCorrected(), 'An answer taken back.');
    }

    private function feedback(?int $rpe, ?int $minutes, ?string $note): void
    {
        $data = new SessionFeedbackData();
        $data->sessionRpe = $rpe;
        $data->durationMinutes = $minutes;
        $data->note = $note;
        $this->recorder->saveFeedback($this->stored(), $data);
    }

    /**
     * @return list<array{int, ?string, ?string, ?float}> reps, load, label and RPE of each drop of work set $number
     */
    private function drops(int $number): array
    {
        return $this->exercise()->getSetLog(SetType::Work, $number)?->getPerformance(WeightUnit::Kg)[5] ?? self::fail('The set is gone.');
    }

    /**
     * @param list<array{0: ?int, 1: ?string, 2?: string}> $drops
     */
    private static function log(WorkoutSessionRecorder $recorder, SessionExercise $exercise, int $number, int $reps, string $load, string $rpe, WeightUnit $unit = WeightUnit::Kg, ?int $seconds = null, array $drops = []): void
    {
        $data = new SetLogData(SetType::Work);
        $data->reps = $reps;
        $data->load = $load;
        $data->rpe = $rpe;
        $data->seconds = $seconds;
        foreach ($drops as $index => $drop) {
            $data->drops[$index] = new SetDropData();
            $data->drops[$index]->reps = $drop[0];
            $data->drops[$index]->load = $drop[1];
            $data->drops[$index]->rpe = $drop[2] ?? null;
        }
        $recorder->logSet($exercise, SetType::Work, $number, $data, $unit);
    }

    private function exercise(): SessionExercise
    {
        return $this->stored()->getExercises()[0];
    }

    /**
     * The session as the database has it.
     */
    private function stored(): WorkoutSession
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $this->session = $em->find(WorkoutSession::class, $this->session->getId()) ?? self::fail('The session is gone.');
    }
}
