<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\Exercise;
use App\Entity\Prescription;
use App\Entity\Program;
use App\Entity\ProgramDay;
use App\Entity\ProgramExercise;
use App\Entity\User;
use App\Enum\Muscle;
use App\Enum\ProgramStatus;
use App\Enum\SetTechnique;
use App\Service\ExerciseUsage;
use App\Tests\Support\CreatesExercises;
use App\Tests\Support\CreatesUsers;
use App\ValueObject\Tempo;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Validator\ConstraintViolationInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Program → weeks → days → prescribed exercises (§5.3, §5.4) and their validation rules (§7).
 */
final class ProgramTest extends KernelTestCase
{
    use CreatesExercises;
    use CreatesUsers;

    private User $coach;
    private User $athlete;
    private Exercise $exercise;

    protected function setUp(): void
    {
        self::bootKernel();
        // In memory: most cases only build and validate the model. Database cases call useDatabase().
        $this->coach = new User()->setEmail('coach@program-model.test')->setRoles([User::ROLE_COACH]);
        $this->athlete = new User()->setEmail('athlete@program-model.test')->setRoles([User::ROLE_ATHLETE]);
        $this->exercise = new Exercise(null, Muscle::Chest)->setNameEn('Machine Chest Press');
    }

    /**
     * Replaces the in-memory users and exercise with persisted ones.
     */
    private function useDatabase(): void
    {
        // Deleting the users first removes their programs, which pin the test exercises.
        $this->coach = self::createUser('coach@program-model.test', [User::ROLE_COACH]);
        $this->athlete = self::createUser('athlete@program-model.test', [User::ROLE_ATHLETE]);
        self::purgeTestExercises();
        $this->exercise = self::createExercise(null, self::GLOBAL_PREFIX.'Machine Chest Press', Muscle::Chest);
    }

    public function testAFullProgramIsValidAndPersistedInOrder(): void
    {
        $this->useDatabase();
        $program = $this->program();
        $program->setGoal('  Hypertrophy  ');
        $week = $program->addWeek();
        $upper = $week->addDay('Full Body / Upper')->setSuggestedWeekday(1);
        $lower = $week->addDay('Lower');

        $pressA = $upper->addExercise($this->exercise);
        $pressA->getPrescription()
            ->setTechnique(SetTechnique::TopSet)
            ->setWarmup('2-3')
            ->setReps(6, 8)
            ->setTempo('control')
            ->setRestSeconds(120)
            ->setTargetRpe('8')
            ->setCoachNotes('Siège = 3, profondeur = 4');
        $pressB = $upper->addExercise($this->exercise);
        $pressB->getPrescription()->setAmrap(true)->setTempo(' 3 - 1 - 1 - 0 ')->setTargetRpe('9,5');
        $lower->addExercise($this->exercise)->getPrescription()->setReps(100)->setSets(10)->setRestSeconds(600);

        self::assertCount(0, $this->validator()->validate($program));

        $em = $this->em();
        $em->persist($program);
        $em->flush();
        $em->clear();

        $reloaded = $em->find(Program::class, $program->getId());
        self::assertNotNull($reloaded);
        self::assertSame(ProgramStatus::Draft, $reloaded->getStatus());
        self::assertSame('Hypertrophy', $reloaded->getGoal());
        self::assertSame(4, $reloaded->getPlannedWeeks());

        $reloadedWeek = $reloaded->getWeeks()->first();
        self::assertNotFalse($reloadedWeek);
        self::assertSame(1, $reloadedWeek->getNumber());
        self::assertFalse($reloadedWeek->isPublished());
        self::assertSame(['Full Body / Upper', 'Lower'], $reloadedWeek->getDays()->map(static fn (ProgramDay $day): string => $day->getName())->getValues());

        $exercises = $reloadedWeek->getDays()->first()->getExercises();
        self::assertSame(['A', 'B'], $exercises->map(static fn (ProgramExercise $e): string => $e->getLetter())->getValues());

        $first = $exercises->first()->getPrescription();
        self::assertSame(Muscle::Chest, $first->getTargetMuscle(), 'The slot defaults to the exercise primary muscle.');
        self::assertSame(SetTechnique::TopSet, $first->getTechnique());
        self::assertSame([6, 8, false], [$first->getRepsMin(), $first->getRepsMax(), $first->isAmrap()]);
        self::assertSame('8.0', $first->getTargetRpe());
        self::assertSame('control', (string) $first->getTempo());

        $second = $exercises->get(1)->getPrescription();
        self::assertSame([null, null, true], [$second->getRepsMin(), $second->getRepsMax(), $second->isAmrap()]);
        self::assertSame('9.5', $second->getTargetRpe());
        self::assertEquals(Tempo::fromString('3-1-1-0'), $second->getTempo());
    }

    public function testWeeksAndDaysAreNumberedAutomatically(): void
    {
        $program = $this->program();
        $first = $program->addWeek();
        $second = $program->addWeek($first);

        self::assertSame(2, $second->getNumber());
        self::assertSame($first, $second->getDuplicatedFrom());

        $monday = $first->addDay('Monday');
        $tuesday = $first->addDay('Tuesday');
        $first->removeDay($monday);

        self::assertSame(1, $tuesday->getPosition(), 'Removing a day closes the gap.');
        self::assertSame(2, $first->addDay('New Monday')->getPosition());
    }

    public function testPublishingAWeekKeepsTheFirstPublicationDate(): void
    {
        $week = $this->program()->addWeek();
        $publishedAt = new \DateTimeImmutable('2026-11-30 08:00');

        $week->publish($publishedAt)->publish(new \DateTimeImmutable('2026-12-07 08:00'));

        self::assertTrue($week->isPublished());
        self::assertSame($publishedAt, $week->getPublishedAt());
    }

    public function testDuplicatingAWeekCopiesItDeeplyAndLeavesTheSourceUnchanged(): void
    {
        $this->useDatabase();
        $program = $this->program();
        $source = $program->addWeek()->publish(new \DateTimeImmutable('2026-11-30 08:00'));
        $program->addWeek();
        $upper = $source->addDay('Upper')->setSuggestedWeekday(1);
        $source->addDay('Lower');
        $press = $upper->addExercise($this->exercise);
        $press->getPrescription()->setSets(4)->setReps(6, 8)->setRestSeconds(120)->setCoachNotes('Siège = 3');
        $this->persist($program);

        $copy = $program->duplicateWeek($source);
        // Adapting the copy (next week's progression) must not reach the source.
        $copiedPress = $copy->getOrderedDays()[0]->getOrderedExercises()[0];
        $copiedPress->getPrescription()->setSets(5)->setCoachNotes('Siège = 4');
        $copy->getOrderedDays()[1]->setName('Legs');
        $this->em()->flush();
        $this->em()->clear();

        $program = $this->em()->find(Program::class, $program->getId()) ?? self::fail('The program is gone.');
        [$source, , $copy] = $program->getWeeks()->getValues();
        self::assertSame(3, $copy->getNumber(), 'Numbered after the last week.');
        self::assertFalse($copy->isPublished(), 'The copy is a draft.');
        self::assertSame($source->getId(), $copy->getDuplicatedFrom()?->getId());
        self::assertNotSame($source->getOrderedDays()[0]->getId(), $copy->getOrderedDays()[0]->getId());

        self::assertTrue($source->isPublished());
        self::assertSame(['Upper', 'Lower'], array_map(static fn (ProgramDay $day): string => $day->getName(), $source->getOrderedDays()));
        $sourcePress = $source->getOrderedDays()[0]->getOrderedExercises()[0];
        self::assertSame(4, $sourcePress->getPrescription()->getSets());
        self::assertSame('Siège = 3', $sourcePress->getPrescription()->getCoachNotes());

        self::assertSame(['Upper', 'Legs'], array_map(static fn (ProgramDay $day): string => $day->getName(), $copy->getOrderedDays()));
        self::assertSame(1, $copy->getOrderedDays()[0]->getSuggestedWeekday());
        $copiedPress = $copy->getOrderedDays()[0]->getOrderedExercises()[0];
        self::assertSame($this->exercise->getId(), $copiedPress->getExercise()->getId());
        self::assertSame(5, $copiedPress->getPrescription()->getSets());
        self::assertSame(120, $copiedPress->getPrescription()->getRestSeconds());
    }

    public function testOnlyAWeekOfTheProgramIsDuplicated(): void
    {
        $otherWeek = $this->program('Other program')->addWeek();

        $this->expectException(\DomainException::class);
        $this->program()->duplicateWeek($otherWeek);
    }

    #[DataProvider('letters')]
    public function testTheLetterIsComputedFromThePosition(int $position, string $letter): void
    {
        $day = $this->program()->addWeek()->addDay('Day 1');

        self::assertSame($letter, new ProgramExercise($day, $this->exercise, $position)->getLetter());
    }

    /**
     * @return iterable<array{int, string}>
     */
    public static function letters(): iterable
    {
        yield [1, 'A'];
        yield [16, 'P'];
        yield [26, 'Z'];
        yield [27, 'AA'];
        yield [53, 'BA'];
    }

    #[DataProvider('programNames')]
    public function testProgramNameIs3To100Characters(string $name, bool $valid): void
    {
        $violations = $this->validator()->validate($this->program($name));

        self::assertSame($valid, 0 === \count($violations), (string) $violations);
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function programNames(): iterable
    {
        yield 'blank' => ['   ', false];
        yield '2 characters' => ['P2', false];
        yield '3 characters' => ['PR2', true];
        yield '100 characters' => [str_repeat('a', 100), true];
        yield '101 characters' => [str_repeat('a', 101), false];
    }

    /**
     * @param callable(Prescription): mixed $configure
     */
    #[DataProvider('prescriptions')]
    public function testPrescriptionRules(callable $configure, ?string $invalidPath): void
    {
        $prescription = new Prescription(Muscle::Chest)->setReps(8, 12);
        $configure($prescription);

        $violations = $this->validator()->validate($prescription);

        if (null === $invalidPath) {
            self::assertCount(0, $violations, (string) $violations);
        } else {
            self::assertCount(1, $violations, (string) $violations);
            self::assertSame($invalidPath, $violations[0]->getPropertyPath());
        }
    }

    /**
     * @return iterable<string, array{callable(Prescription): mixed, ?string}>
     */
    public static function prescriptions(): iterable
    {
        yield '1 set' => [static fn (Prescription $p): Prescription => $p->setSets(1), null];
        yield '10 sets' => [static fn (Prescription $p): Prescription => $p->setSets(10), null];
        yield '0 sets' => [static fn (Prescription $p): Prescription => $p->setSets(0), 'sets'];
        yield '11 sets' => [static fn (Prescription $p): Prescription => $p->setSets(11), 'sets'];

        yield 'fixed reps' => [static fn (Prescription $p): Prescription => $p->setReps(100), null];
        yield 'equal min and max' => [static fn (Prescription $p): Prescription => $p->setRepsMin(10)->setRepsMax(10), null];
        yield 'min above max' => [static fn (Prescription $p): Prescription => $p->setRepsMin(12)->setRepsMax(8), 'repsMax'];
        yield 'no reps, no AMRAP' => [static fn (Prescription $p): Prescription => $p->setRepsMin(null)->setRepsMax(null), 'repsMin'];
        yield 'AMRAP' => [static fn (Prescription $p): Prescription => $p->setRepsMin(null)->setRepsMax(null)->setAmrap(true), null];
        yield 'AMRAP with reps min' => [static fn (Prescription $p): Prescription => $p->setRepsMax(null)->setAmrap(true), 'repsMin'];
        yield 'AMRAP with reps max' => [static fn (Prescription $p): Prescription => $p->setRepsMin(null)->setAmrap(true), 'repsMax'];

        yield 'RPE 1' => [static fn (Prescription $p): Prescription => $p->setTargetRpe('1'), null];
        yield 'RPE 7.5' => [static fn (Prescription $p): Prescription => $p->setTargetRpe('7.5'), null];
        yield 'RPE 8,5' => [static fn (Prescription $p): Prescription => $p->setTargetRpe('8,5'), null];
        yield 'RPE 10' => [static fn (Prescription $p): Prescription => $p->setTargetRpe(10), null];
        yield 'RPE 0.5' => [static fn (Prescription $p): Prescription => $p->setTargetRpe('0.5'), 'targetRpe'];
        yield 'RPE 10.5' => [static fn (Prescription $p): Prescription => $p->setTargetRpe('10.5'), 'targetRpe'];
        yield 'RPE 8.3' => [static fn (Prescription $p): Prescription => $p->setTargetRpe('8.3'), 'targetRpe'];

        yield 'rest 0 s' => [static fn (Prescription $p): Prescription => $p->setRestSeconds(0), null];
        yield 'rest 600 s' => [static fn (Prescription $p): Prescription => $p->setRestSeconds(600), null];
        yield 'rest 601 s' => [static fn (Prescription $p): Prescription => $p->setRestSeconds(601), 'restSeconds'];
        yield 'negative rest' => [static fn (Prescription $p): Prescription => $p->setRestSeconds(-1), 'restSeconds'];

        yield 'tempo notation' => [static fn (Prescription $p): Prescription => $p->setTempo('3-1-1'), null];
        yield 'invalid tempo' => [static fn (Prescription $p): Prescription => $p->setTempo('slow'), 'tempo'];
        yield '%RM 101' => [static fn (Prescription $p): Prescription => $p->setPercentRm(101), 'percentRm'];
    }

    public function testAWeekHasAtMost7Days(): void
    {
        $program = $this->program();
        $week = $program->addWeek();
        for ($i = 1; $i <= 7; ++$i) {
            $week->addDay('Day '.$i);
        }
        self::assertCount(0, $this->validator()->validate($program));

        $week->getDays()->add(new ProgramDay($week, 8, 'Day 8'));
        $paths = array_map(static fn (ConstraintViolationInterface $v): string => $v->getPropertyPath(), iterator_to_array($this->validator()->validate($program)));

        self::assertContains('weeks[0].days', $paths);
        self::assertContains('weeks[0].days[7].position', $paths);
    }

    public function testTwoDaysCannotShareAPosition(): void
    {
        $program = $this->program();
        $week = $program->addWeek();
        $week->addDay('Upper');
        $week->addDay('Lower')->setPosition(1);

        $violations = $this->validator()->validate($program);

        self::assertCount(1, $violations);
        self::assertSame('weeks[0].days[1].position', $violations[0]->getPropertyPath());
        self::assertSame('Deux jours ne peuvent pas occuper la même position dans la semaine.', $violations[0]->getMessage());
    }

    public function testTwoExercisesCannotShareAPosition(): void
    {
        $program = $this->program();
        $day = $program->addWeek()->addDay('Upper');
        $day->addExercise($this->exercise)->getPrescription()->setReps(8);
        $day->addExercise($this->exercise)->setPosition(1)->getPrescription()->setReps(8);

        $violations = $this->validator()->validate($program);

        self::assertCount(1, $violations);
        self::assertSame('weeks[0].days[0].exercises[1].position', $violations[0]->getPropertyPath());
    }

    public function testPrescriptionsAreValidatedThroughTheProgram(): void
    {
        $program = $this->program();
        $program->addWeek()->addDay('Upper')->addExercise($this->exercise)->getPrescription()->setReps(8)->setSets(0);

        $violations = $this->validator()->validate($program);

        self::assertCount(1, $violations);
        self::assertSame('weeks[0].days[0].exercises[0].prescription.sets', $violations[0]->getPropertyPath());
    }

    public function testTheDatabaseRejectsADayPositionOutside1To7(): void
    {
        $this->useDatabase();
        $program = $this->program();
        $week = $program->addWeek();
        $week->getDays()->add(new ProgramDay($week, 8, 'Day 8'));

        try {
            $this->em()->persist($program);
            $this->em()->flush();
            self::fail('The CHECK constraint should reject a day at position 8.');
        } catch (DriverException $e) {
            self::assertStringContainsStringIgnoringCase(ProgramDay::CHECK_POSITION, $e->getMessage());
        }
    }

    public function testTheDatabaseRejectsASecondActiveProgram(): void
    {
        $this->useDatabase();
        $this->em()->persist($this->program()->activate());
        $this->persist($this->program('Second program')->archive());

        $this->expectException(UniqueConstraintViolationException::class);
        $this->persist($this->program('Third program')->activate());
    }

    public function testAnActiveProgramGivenToAnotherAthleteTakesTheirSlot(): void
    {
        $this->useDatabase();
        $other = self::createUser('other-athlete@program-model.test', [User::ROLE_ATHLETE]);
        $moved = $this->program()->activate();
        $this->persist($moved);

        $moved->setAthlete($other);
        $this->em()->flush();
        // The first athlete's slot is free again.
        $this->persist($this->program('Second program')->activate());

        $this->expectException(UniqueConstraintViolationException::class);
        $this->persist(new Program($other, $this->coach, 'Third program', new \DateTimeImmutable('2026-11-30'))->activate());
    }

    public function testAnArchivedProgramCannotBeActivatedAgain(): void
    {
        $this->expectException(\LogicException::class);
        $this->program()->archive()->activate();
    }

    public function testAPrescribedExerciseIsInUseAndCannotBeDeleted(): void
    {
        $this->useDatabase();
        $unused = self::createExercise(null, self::GLOBAL_PREFIX.'Unused', Muscle::Back);
        $program = $this->program();
        $program->addWeek()->addDay('Upper')->addExercise($this->exercise)->getPrescription()->setReps(8);
        $this->persist($program);

        $usage = self::getContainer()->get(ExerciseUsage::class);
        self::assertTrue($usage->isUsed($this->exercise));
        self::assertFalse($usage->isUsed($unused));

        $this->expectException(ForeignKeyConstraintViolationException::class);
        $this->em()->remove($this->exercise);
        $this->em()->flush();
    }

    public function testDeletingTheAthleteDeletesTheirPrograms(): void
    {
        $this->useDatabase();
        $private = self::createExercise($this->coach, 'Coach private press');
        $program = new Program($this->coach, $this->coach, 'Coach own program', new \DateTimeImmutable('2026-11-30'));
        $program->addWeek()->addDay('Upper')->addExercise($private)->getPrescription()->setReps(8);
        $this->persist($program);
        $programId = $program->getId();

        // The coach's private exercise goes away with them although their own program uses it.
        $this->em()->remove($this->coach);
        $this->em()->flush();
        $this->em()->clear();

        self::assertNull($this->em()->find(Program::class, $programId));
    }

    private function program(string $name = 'PROG 2'): Program
    {
        return new Program($this->athlete, $this->coach, $name, new \DateTimeImmutable('2026-11-30'));
    }

    private function persist(Program $program): void
    {
        $this->em()->persist($program);
        $this->em()->flush();
    }

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    private function validator(): ValidatorInterface
    {
        return self::getContainer()->get(ValidatorInterface::class);
    }
}
