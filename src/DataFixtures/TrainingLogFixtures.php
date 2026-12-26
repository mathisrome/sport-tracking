<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Entity\Exercise;
use App\Entity\Prescription;
use App\Entity\Program;
use App\Entity\ProgramDay;
use App\Entity\ProgramExercise;
use App\Entity\User;
use App\Entity\WorkoutSession;
use App\Enum\Muscle;
use App\Enum\SetTechnique;
use App\Enum\SetType;
use App\Enum\WeightUnit;
use App\ValueObject\Load;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\Yaml\Yaml;

/**
 * A real training log for sportif@sportif.com, written by coach@coach.com: three programs over 14 weeks (two archived,
 * one active) and the sessions played, taken from the coach's Excel sheets into training_log.yaml.
 *
 * The sheets hold no session date: the days in the file are estimated (one week after the other), each session
 * lasting an hour from 18:15. A set is [reps, load, RPE], the RPE null when it was left blank, then its time in seconds
 * on a timed exercise, or its drops, each [reps, load]; what an app set can't hold (a split time, half a rep) is in the
 * athlete's note.
 *
 * @phpstan-type PrescriptionRow array{exercise: string, muscle: string, technique: string, warmup?: string, sets: int, reps: int|string, timed?: bool, tempo?: string, rest: int, rpe?: int}
 * @phpstan-type ExerciseRow array{prescription: PrescriptionRow, coachNotes?: string, done?: list<array{0: int, 1: string, 2: ?numeric-string, 3?: int|list<array{int, string}>}>, athleteNote?: string}
 * @phpstan-type DayRow array{name: string, played?: string, exercises: non-empty-list<ExerciseRow>}
 * @phpstan-type ProgramRow array{name: string, start: string, weeks: non-empty-list<list<DayRow>>}
 */
final class TrainingLogFixtures extends Fixture implements DependentFixtureInterface
{
    private const string FILE = __DIR__.'/training_log.yaml';
    private const int PLANNED_WEEKS = 6;

    /** @var array<string, Exercise> by English name */
    private array $exercises = [];

    public function load(ObjectManager $manager): void
    {
        $users = $manager->getRepository(User::class);
        $coach = $users->findOneBy(['email' => 'coach@coach.com']);
        $athlete = $users->findOneBy(['email' => 'sportif@sportif.com']);
        if (null === $coach || null === $athlete) {
            throw new \LogicException('UserFixtures must load the coach and sportif accounts first.');
        }
        foreach ($manager->getRepository(Exercise::class)->findBy(['owner' => null]) as $exercise) {
            $this->exercises[(string) $exercise->getNameEn()] = $exercise;
        }

        /** @var non-empty-list<ProgramRow> $programs */
        $programs = Yaml::parseFile(self::FILE);
        $last = array_key_last($programs);
        foreach ($programs as $index => $row) {
            $program = $this->program($manager, $athlete, $coach, $row);
            $index === $last ? $program->activate() : $program->archive();
        }

        $manager->flush();
    }

    public function getDependencies(): array
    {
        return [UserFixtures::class, CoachAthleteFixtures::class, ExerciseFixtures::class];
    }

    /**
     * @param ProgramRow $row
     */
    private function program(ObjectManager $manager, User $athlete, User $coach, array $row): Program
    {
        $start = new \DateTimeImmutable($row['start']);
        $program = new Program($athlete, $coach, $row['name'], $start, $start)->setPlannedWeeks(self::PLANNED_WEEKS);
        $manager->persist($program);

        foreach ($row['weeks'] as $index => $days) {
            $week = $program->addWeek()->publish($start->modify(\sprintf('+%d weeks', $index)));
            foreach ($days as $dayRow) {
                $day = $week->addDay($dayRow['name']);
                $this->prescribe($day, $dayRow['exercises']);
                if (isset($dayRow['played'])) {
                    $manager->persist($this->play($day, $week->getNumber(), new \DateTimeImmutable($dayRow['played'].' 18:15'), $dayRow['exercises']));
                }
            }
        }

        return $program;
    }

    /**
     * The day's exercises, the neighbours of one block technique (APS, bi-set, giant set) linked together.
     *
     * @param non-empty-list<ExerciseRow> $rows
     */
    private function prescribe(ProgramDay $day, array $rows): void
    {
        /** @var array<string, non-empty-list<ProgramExercise>> $blocks */
        $blocks = [];
        foreach ($rows as $row) {
            $exercise = $day->addExercise($this->exercises[$row['prescription']['exercise']] ?? throw new \LogicException(\sprintf('"%s" is not in the library.', $row['prescription']['exercise'])));
            $this->fill($exercise->getPrescription(), $row);
            $technique = $exercise->getPrescription()->getTechnique();
            if ($technique->isBlockTechnique()) {
                $blocks[$technique->value][] = $exercise;
            }
        }
        foreach ($blocks as $technique => $exercises) {
            if (\count($exercises) > 1) {
                $day->groupExercises($exercises, SetTechnique::from($technique));
            }
        }
        // The coach also writes "Giant set" on an exercise alone (a total of reps in as few sets as possible). Linking the
        // others made it a straight set: put it back, as PrescriptionType keeps it until the coach changes the day's blocks.
        foreach ($blocks as $technique => $exercises) {
            if (1 === \count($exercises)) {
                $exercises[0]->getPrescription()->setTechnique(SetTechnique::from($technique));
            }
        }
    }

    /**
     * @param ExerciseRow $row
     */
    private function fill(Prescription $prescription, array $row): void
    {
        $values = $row['prescription'];
        $prescription
            ->setTargetMuscle(Muscle::from($values['muscle']))
            ->setTechnique(SetTechnique::from($values['technique']))
            ->setWarmup($values['warmup'] ?? null)
            ->setSets($values['sets'])
            ->setTimed($values['timed'] ?? false)
            ->setTempo($values['tempo'] ?? null)
            ->setRestSeconds($values['rest'])
            ->setTargetRpe($values['rpe'] ?? null)
            ->setCoachNotes($row['coachNotes'] ?? null);
        if ('AMRAP' === $values['reps']) {
            $prescription->setAmrap(true);

            return;
        }
        $prescription->setReps(...array_map(intval(...), explode('-', (string) $values['reps'])));
    }

    /**
     * @param non-empty-list<ExerciseRow> $rows
     */
    private function play(ProgramDay $day, int $weekNumber, \DateTimeImmutable $startedAt, array $rows): WorkoutSession
    {
        $finishedAt = $startedAt->modify('+1 hour');
        $session = WorkoutSession::start($day, $weekNumber, $startedAt);
        foreach ($session->getExercises() as $index => $exercise) {
            foreach ($rows[$index]['done'] ?? [] as $number => $done) {
                [$reps, $load, $rpe] = $done;
                $timeOrDrops = $done[3] ?? null;
                $numeric = Load::tryFromInput($load, WeightUnit::Kg);
                $set = $exercise->logSet(SetType::Work, $number + 1, $reps, $numeric, $load, $rpe, $finishedAt, \is_int($timeOrDrops) ? $timeOrDrops : null);
                $set->recordDrops(array_map(
                    static fn (array $drop): array => ['reps' => $drop[0], 'load' => Load::tryFromInput($drop[1], WeightUnit::Kg), 'loadLabel' => $drop[1], 'rpe' => null],
                    \is_array($timeOrDrops) ? $timeOrDrops : [],
                ));
            }
            $exercise->setAthleteNote($rows[$index]['athleteNote'] ?? null);
        }

        return $session->finish($finishedAt)->goToBlock(\count($session->getBlocks()));
    }
}
