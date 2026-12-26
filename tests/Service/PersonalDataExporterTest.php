<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Program;
use App\Entity\RestTimer;
use App\Entity\User;
use App\Entity\WellnessCheckIn;
use App\Entity\WorkoutSession;
use App\Enum\RestTimerStatus;
use App\Enum\SetType;
use App\Enum\WeightUnit;
use App\Enum\WellnessCriterion;
use App\Enum\WellnessRating;
use App\Service\PersonalDataExporter;
use App\Tests\Support\CreatesCoachAthleteLinks;
use App\Tests\Support\CreatesExercises;
use App\Tests\Support\CreatesUsers;
use App\Tests\Support\RegistersPushDevices;
use App\ValueObject\Load;
use App\ValueObject\Tempo;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The data export (GDPR, #34): what the user's file holds, and what it must not.
 */
final class PersonalDataExporterTest extends KernelTestCase
{
    use CreatesCoachAthleteLinks;
    use CreatesExercises;
    use CreatesUsers;
    use RegistersPushDevices;

    private User $coach;
    private User $athlete;
    private string $token;

    protected function setUp(): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        // Deleting the users (on re-creation) deletes their programs, sessions, links and exercises.
        $this->coach = self::createUser('coach@data-exporter.test', [User::ROLE_COACH]);
        $this->athlete = self::createUser('athlete@data-exporter.test', [User::ROLE_ATHLETE]);
        $this->token = self::createActiveLink($this->coach, $this->athlete)->getToken();
        $press = self::createExercise($this->coach, 'Exporter Press', nameFr: 'Développé export');

        $program = new Program($this->athlete, $this->coach, 'Export block', new \DateTimeImmutable('-7 days'));
        $day = $program->addWeek()->publish()->addDay('Upper');
        $day->addExercise($press)->getPrescription()->setSets(2)->setReps(5)->setTimed(true)->setTempo(Tempo::fromString('3-0-1-0'))->setCoachNotes('Pause at the chest');
        $draft = $program->addWeek()->addDay('Draft day');
        $draft->addExercise($press)->getPrescription()->setCoachNotes('Not published yet');
        $program->activate();
        $em->persist($program);

        $session = WorkoutSession::start($day, 1, new \DateTimeImmutable('-1 day'));
        $session->finish(new \DateTimeImmutable('2026-12-07 19:00'));
        $session->markCorrected(new \DateTimeImmutable('2026-12-08 08:30'));
        $em->persist($session);
        $em->persist(new WellnessCheckIn($session)->rate(WellnessCriterion::Sleep, WellnessRating::Bad)->setNote('Short night'));
        $line = $session->getExercises()[0];
        $line->logSet(SetType::Warmup, 1, 10, Load::fromInput('40', WeightUnit::Kg), null, null, new \DateTimeImmutable('-1 day'));
        $set = $line->logSet(SetType::Work, 1, 5, Load::fromInput('82.5', WeightUnit::Kg), null, '8', new \DateTimeImmutable('-1 day'), 95);
        $set->recordDrops([['reps' => 4, 'load' => null, 'loadLabel' => 'PDC', 'rpe' => '9.5']]);
        $rest = new RestTimer($set, 120, new \DateTimeImmutable('-1 day'));
        $rest->stop(new \DateTimeImmutable());
        $em->persist($rest);
        $em->flush();
    }

    public function testTheDevicesNotifiedAreListedWithoutTheirSecrets(): void
    {
        $device = self::registerDevice($this->athlete, 'exported', 'Phone browser');

        $data = self::getContainer()->get(PersonalDataExporter::class)->data($this->athlete);

        self::assertSame([['browser' => 'Phone browser', 'registeredAt' => $device->getRegisteredAt()]], $data['notificationDevices']);
    }

    public function testTheAthleteGetsTheirSessionsAndOnlyThePublishedWeeks(): void
    {
        $exporter = self::getContainer()->get(PersonalDataExporter::class);
        $data = $exporter->data($this->athlete);

        self::assertSame(['given' => true, 'answeredAt' => $this->athlete->getHealthDataConsentAnsweredAt()], $data['profile']['healthDataConsent']);
        self::assertSame($this->athlete->getLastActiveAt(), $data['profile']['lastActiveAt']);
        self::assertFalse($data['profile']['rpeRequired']);
        self::assertSame([false], array_column($data['coaching'], 'rpeRequired'));
        self::assertSame(['Export block'], array_column($data['programs'], 'name'));
        $program = $data['programs'][0];
        self::assertFalse($program['writtenByMe']);
        self::assertSame($this->coach->getDisplayName(), $program['author']);
        self::assertSame([1], array_column($program['weeks'], 'number'), 'A draft week is not the athlete\'s to read.');
        $prescription = $program['weeks'][0]['days'][0]['exercises'][0]['prescription'];
        self::assertSame(['fr' => 'Développé export', 'en' => 'Exporter Press'], $program['weeks'][0]['days'][0]['exercises'][0]['exercise']);
        self::assertSame([2, 5, '3-0-1-0', 'Pause at the chest'], [$prescription['sets'], $prescription['repsMin'], $prescription['tempo'], $prescription['coachNotes']]);

        self::assertCount(1, $data['workoutSessions']);
        $session = $data['workoutSessions'][0];
        self::assertSame(['Export block', 'Upper', 1], [$session['program'], $session['day'], $session['programWeekNumber']]);
        self::assertEquals(new \DateTimeImmutable('2026-12-08 08:30'), $session['correctedAt']);
        $sets = $session['exercises'][0]['sets'];
        self::assertSame([[SetType::Warmup, 10, '40'], [SetType::Work, 5, '82.5']], array_map(static fn (array $set): array => [$set['type'], $set['reps'], $set['load']], $sets));
        self::assertSame(WeightUnit::Kg, $sets[1]['loadUnit']);
        self::assertSame([['reps' => 4, 'load' => null, 'loadUnit' => null, 'loadLabel' => 'PDC', 'rpe' => '9.5']], $sets[1]['drops']);
        self::assertSame([null, 95], array_column($sets, 'durationSeconds'));
        self::assertTrue($prescription['timed']);

        self::assertCount(1, $data['wellnessCheckIns']);
        $checkIn = $data['wellnessCheckIns'][0];
        self::assertSame(['Upper', WellnessRating::Bad, null, 'Short night'], [$checkIn['day'], $checkIn['sleep'], $checkIn['mood'], $checkIn['note']]);
        self::assertSame($session['startedAt'], $checkIn['sessionStartedAt']);

        self::assertSame([[$session['startedAt'], RestTimerStatus::Finished, 120]], array_map(static fn (array $rest): array => [$rest['sessionStartedAt'], $rest['status'], $rest['endsAt']->getTimestamp() - $rest['startedAt']->getTimestamp()], $data['restTimers']));

        self::assertSame([['role' => 'athlete', 'coach' => $this->coach->getDisplayName()]], array_map(static fn (array $link): array => ['role' => $link['role'], 'coach' => $link['coach']], $data['coaching']));

        $json = $exporter->export($this->athlete);
        self::assertStringNotContainsString($this->token, (string) $json, 'The invitation token stays out.');
        self::assertStringNotContainsString((string) $this->athlete->getPassword(), (string) $json);
        self::assertStringNotContainsString('Not published yet', (string) $json);
    }

    public function testTheCoachGetsEveryWeekTheyWroteAndNoSessionOfTheirAthlete(): void
    {
        $data = self::getContainer()->get(PersonalDataExporter::class)->data($this->coach);

        self::assertTrue($data['programs'][0]['writtenByMe']);
        self::assertSame($this->athlete->getDisplayName(), $data['programs'][0]['athlete']);
        self::assertSame([1, 2], array_column($data['programs'][0]['weeks'], 'number'));
        self::assertSame([], $data['workoutSessions']);
        self::assertSame([], $data['wellnessCheckIns']);
        self::assertSame([], $data['restTimers']);
        self::assertSame(['Exporter Press'], array_column($data['privateExercises'], 'nameEn'));
        self::assertSame('coach', $data['coaching'][0]['role']);
    }
}
