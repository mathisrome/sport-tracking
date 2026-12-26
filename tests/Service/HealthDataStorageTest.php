<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Dto\SessionFeedbackData;
use App\Dto\WellnessCheckInData;
use App\Entity\Program;
use App\Entity\User;
use App\Entity\WellnessCheckIn;
use App\Entity\WorkoutSession;
use App\Enum\Muscle;
use App\Enum\WellnessCriterion;
use App\Enum\WellnessRating;
use App\Repository\WellnessCheckInRepository;
use App\Service\PersonalDataExporter;
use App\Service\SessionCommenter;
use App\Service\WellnessCheckInRecorder;
use App\Service\WorkoutSessionRecorder;
use App\Tests\Support\CreatesExercises;
use App\Tests\Support\CreatesUsers;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * What an athlete says about their body is encrypted in the database, and in clear everywhere the app shows it.
 */
final class HealthDataStorageTest extends KernelTestCase
{
    use CreatesExercises;
    use CreatesUsers;

    private EntityManagerInterface $em;
    private User $athlete;
    private WorkoutSession $session;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->athlete = self::createUser('athlete@health-data-storage.test', [User::ROLE_COACH]);
        $program = new Program($this->athlete, $this->athlete, 'Force', new \DateTimeImmutable('today'));
        $day = $program->addWeek()->publish()->addDay('Haut du corps');
        $day->addExercise(self::createExercise($this->athlete, 'Chest Press', Muscle::Chest));
        $program->activate();
        $this->em->persist($program);
        $this->em->flush();

        $recorder = self::getContainer()->get(WorkoutSessionRecorder::class);
        $this->session = $recorder->start($day);
        $recorder->saveNote($this->session->getExercises()[0], 'Épaule douloureuse');

        $checkIn = new WellnessCheckInData();
        foreach (WellnessCriterion::cases() as $criterion) {
            $checkIn->{$criterion->value} = WellnessRating::Bad;
        }
        $checkIn->note = 'Nuit courte';
        self::getContainer()->get(WellnessCheckInRecorder::class)->save($this->session, $checkIn);

        $recorder->finish($this->session);
        $feedback = new SessionFeedbackData();
        $feedback->sessionRpe = 8;
        $feedback->note = 'Genou qui tire';
        $recorder->saveFeedback($this->session, $feedback);
        self::getContainer()->get(SessionCommenter::class)->save($this->session, 'Ménagez ce genou');
    }

    public function testTheDatabaseHoldsNoneOfItInClear(): void
    {
        $connection = self::getContainer()->get(Connection::class);
        $id = $this->session->getId();
        $checkIn = $connection->fetchAssociative('SELECT * FROM wellness_check_in WHERE session_id = ?', [$id]);
        self::assertIsArray($checkIn);
        unset($checkIn['id'], $checkIn['session_id']);
        self::assertCount(\count(WellnessCriterion::cases()) + 1, $checkIn);

        foreach ([
            ...$checkIn,
            'session' => $connection->fetchOne('SELECT athlete_note_encrypted FROM workout_session WHERE id = ?', [$id]),
            'comment' => $connection->fetchOne('SELECT coach_comment FROM workout_session WHERE id = ?', [$id]),
            'exercise' => $connection->fetchOne('SELECT athlete_note_encrypted FROM session_exercise WHERE session_id = ?', [$id]),
        ] as $column => $value) {
            self::assertMatchesRegularExpression('~^v1:[A-Za-z0-9+/]{50,}=*$~', (string) $value, $column);
        }
    }

    public function testItIsReadBackInClear(): void
    {
        $this->em->clear();
        $checkIn = self::getContainer()->get(WellnessCheckInRepository::class)->findForSession($this->session);
        $session = $this->em->find(WorkoutSession::class, $this->session->getId());

        self::assertInstanceOf(WellnessCheckIn::class, $checkIn);
        self::assertInstanceOf(WorkoutSession::class, $session);
        foreach (WellnessCriterion::cases() as $criterion) {
            self::assertSame(WellnessRating::Bad, $checkIn->getRating($criterion));
        }
        self::assertSame(
            ['Nuit courte', 'Genou qui tire', 'Épaule douloureuse', 'Ménagez ce genou'],
            [$checkIn->getNote(), $session->getAthleteNote(), $session->getExercises()[0]->getAthleteNote(), $session->getCoachComment()],
        );
    }

    public function testTheAthletesExportIsReadable(): void
    {
        $this->em->clear();
        $athlete = $this->em->find(User::class, $this->athlete->getId());
        self::assertInstanceOf(User::class, $athlete);
        $export = (string) self::getContainer()->get(PersonalDataExporter::class)->export($athlete);

        foreach (['Nuit courte', 'Genou qui tire', 'Épaule douloureuse', 'Ménagez ce genou', 'coachCommentedAt'] as $note) {
            self::assertStringContainsString($note, $export);
        }
        self::assertStringNotContainsString('"v1:', $export);
        self::assertSame(WellnessRating::Bad->value, json_decode($export, true, 512, \JSON_THROW_ON_ERROR)['wellnessCheckIns'][0][WellnessCriterion::Mood->value] ?? null);
    }
}
