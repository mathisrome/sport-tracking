<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Dto\SessionFeedbackData;
use App\Dto\WellnessCheckInData;
use App\Entity\Program;
use App\Entity\User;
use App\Entity\WorkoutSession;
use App\Repository\WorkoutSessionRepository;
use App\Service\WellnessCheckInRecorder;
use App\Service\WorkoutSessionRecorder;
use App\Tests\Support\CreatesExercises;
use App\Tests\Support\CreatesUsers;
use App\Tests\Support\LogsWorkoutSessions;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * A consent withdrawn on another device after this request read the athlete: nothing is stored any more.
 */
final class HealthDataConsentTest extends KernelTestCase
{
    use CreatesExercises;
    use CreatesUsers;
    use LogsWorkoutSessions;

    private User $athlete;
    private WorkoutSession $session;

    protected function setUp(): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $this->athlete = self::createUser('athlete@health-data-consent.test', [User::ROLE_ATHLETE]);
        $program = new Program($this->athlete, $this->athlete, 'Force', new \DateTimeImmutable('today'));
        $day = $program->addWeek()->publish()->addDay('Upper');
        $day->addExercise(self::createExercise($this->athlete, 'Consent Press'));
        $em->persist($program);
        $em->flush();
        $this->session = self::logSession($day, 'now', [[8, '80']]);

        // Withdrawn in the database, still given on the entity in memory.
        $em->getConnection()->executeStatement('UPDATE `user` SET health_data_consent = 0 WHERE id = ?', [$this->athlete->getId()]);
        self::assertTrue($this->athlete->hasHealthDataConsent());
    }

    public function testACheckInIsRefused(): void
    {
        $data = new WellnessCheckInData();
        $data->note = 'Short night';

        $this->assertRefused(fn () => self::getContainer()->get(WellnessCheckInRecorder::class)->save($this->session, $data));
    }

    public function testAnExerciseNoteIsRefused(): void
    {
        $this->assertRefused(fn () => self::getContainer()->get(WorkoutSessionRecorder::class)->saveNote($this->session->getExercises()[0], 'Sore knee'));
    }

    public function testTheFeedbackIsStoredWithoutItsNote(): void
    {
        $data = new SessionFeedbackData();
        $data->sessionRpe = 8;
        $data->note = 'Tired';

        self::getContainer()->get(WorkoutSessionRecorder::class)->saveFeedback($this->session, $data);

        self::assertSame(8, $this->session->getSessionRpe());
        $this->assertNothingKept();
    }

    private function assertRefused(callable $write): void
    {
        try {
            $write();
            self::fail('Stored without consent.');
        } catch (\LogicException) {
            $this->assertNothingKept();
        }
    }

    private function assertNothingKept(): void
    {
        self::getContainer()->get(EntityManagerInterface::class)->clear();
        self::assertFalse(self::getContainer()->get(WorkoutSessionRepository::class)->hasHealthData($this->athlete));
    }
}
