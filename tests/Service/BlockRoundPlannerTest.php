<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Dto\SessionRoundStep;
use App\Entity\Exercise;
use App\Entity\Program;
use App\Entity\ProgramExercise;
use App\Entity\SessionExercise;
use App\Entity\SetLog;
use App\Entity\User;
use App\Entity\WorkoutSession;
use App\Enum\Muscle;
use App\Enum\SetTechnique;
use App\Enum\SetType;
use App\Service\BlockRoundPlanner;
use PHPUnit\Framework\TestCase;

/**
 * The order of the sets of a grouped block (§5.6): A1 B1 A2 B2…, whatever the number of sets of each exercise.
 */
final class BlockRoundPlannerTest extends TestCase
{
    public function testTheExercisesAlternateRoundByRound(): void
    {
        self::assertSame([1 => ['A1', 'B1'], 2 => ['A2', 'B2'], 3 => ['A3', 'B3']], $this->order($this->block([3, 0], [3, 120])));
    }

    public function testARoundLeavesOutAnExerciseWithNoSetLeft(): void
    {
        self::assertSame([1 => ['A1', 'B1', 'C1'], 2 => ['A2', 'C2'], 3 => ['A3'], 4 => ['A4']], $this->order($this->block([4, 0], [1, 60], [2, 60])));
        self::assertSame([1 => ['A1', 'B1'], 2 => ['B2']], $this->order($this->block([1, 0], [2, 60])));
    }

    public function testASetAddedOrLoggedPastThePrescriptionMakesTheExerciseLonger(): void
    {
        $block = $this->block([1, 0], [1, 60]);
        self::assertSame([1 => ['A1', 'B1'], 2 => ['B2']], $this->order($block, [2 => 2]), 'Added on the screen.');

        $block[0]->logSet(SetType::Work, 2, 8, null, 'PDC', null, new \DateTimeImmutable());
        self::assertSame([1 => ['A1', 'B1'], 2 => ['A2']], $this->order($block), 'Logged.');

        $block[1]->logSet(SetType::Warmup, 3, 8, null, 'PDC', null, new \DateTimeImmutable());
        self::assertSame([1 => ['A1', 'B1'], 2 => ['A2']], $this->order($block), 'A warm-up is no round.');
    }

    public function testASkippedExerciseKeepsItsLoggedSetsOnly(): void
    {
        $block = $this->block([3, 0], [3, 60]);
        $block[0]->logSet(SetType::Work, 2, 8, null, 'PDC', null, new \DateTimeImmutable());
        $block[0]->setSkipped(true);
        self::assertSame([1 => ['B1'], 2 => ['A2', 'B2'], 3 => ['B3']], $this->order($block));

        $block = $this->block([2, 0], [2, 60]);
        $block[0]->setSkipped(true);
        $block[1]->setSkipped(true);
        self::assertSame([], $this->order($block));
    }

    public function testEachSetIsFollowedByItsPrescribedRestOrTheNextExercise(): void
    {
        self::assertSame([
            ['workout.round.chain', 'B'], ['workout.round.rest', null],
            ['workout.round.chain', 'B'], ['workout.round.rest', null],
            ['workout.round.rest', null],
        ], $this->transitions($this->block([2, 0], [3, 120])));

        // No rest: to the exercise that really comes next, and nothing before another set of the same one nor after the last set.
        self::assertSame([['workout.round.chain', 'B'], null, null], $this->transitions($this->block([1, 0], [2, 0])));
    }

    public function testTheNextSetFollowsTheRoundsAndLeavesOutWhatIsDoneOrSkipped(): void
    {
        $block = $this->block([2, 0], [2, 120]);
        $session = $block[0]->getSession();
        self::assertSame('A1', $this->next($session, null), 'Nothing done yet.');

        $a1 = $block[0]->logSet(SetType::Work, 1, 8, null, 'PDC', null, new \DateTimeImmutable());
        self::assertSame('B1', $this->next($session, $a1));
        self::assertSame('B1', $this->next($session, null), 'The set done was deleted since.');
        $b1 = $block[1]->logSet(SetType::Work, 1, 8, null, 'PDC', null, new \DateTimeImmutable());
        self::assertSame('A2', $this->next($session, $b1));

        $block[0]->setSkipped(true);
        self::assertSame('B2', $this->next($session, $b1));
        $b2 = $block[1]->logSet(SetType::Work, 2, 8, null, 'PDC', null, new \DateTimeImmutable());
        self::assertNull($this->next($session, $b2));
    }

    public function testTheNextSetIsLookedForInTheBlocksAfter(): void
    {
        $athlete = new User()->setEmail('athlete@round-planner.test');
        $day = new Program($athlete, $athlete, 'Program', new \DateTimeImmutable('today'))->addWeek()->publish()->addDay('Arms');
        foreach (['Curl', 'Dip', 'Row'] as $name) {
            $day->addExercise(new Exercise(null, Muscle::Biceps)->setNameEn($name))->getPrescription()->setSets(1);
        }
        $session = WorkoutSession::start($day, 1, new \DateTimeImmutable());
        [$curl, $dip, $row] = $session->getExercises();
        $set = $curl->logSet(SetType::Work, 1, 8, null, 'PDC', null, new \DateTimeImmutable());
        self::assertSame('B1', $this->next($session, $set));
        $dip->setSkipped(true);
        self::assertSame('C1', $this->next($session, $set));

        $dip->setSkipped(false);
        $session->goToBlock(3);
        self::assertSame('C1', $this->next($session, null), 'From the block on screen.');

        // Left behind, not forgotten: the last one done, the ones before come back.
        $set = $row->logSet(SetType::Work, 1, 8, null, 'PDC', null, new \DateTimeImmutable());
        self::assertSame('B1', $this->next($session, $set));
        $dip->setSkipped(true);
        self::assertNull($this->next($session, $set));
    }

    private function next(WorkoutSession $session, ?SetLog $done): ?string
    {
        $next = new BlockRoundPlanner()->next($session, $done);

        return $next instanceof SessionRoundStep ? $next->exercise->getLetter().$next->number : null;
    }

    /**
     * @param array{int, int} ...$prescriptions sets and rest of each exercise
     *
     * @return list<SessionExercise>
     */
    private function block(array ...$prescriptions): array
    {
        $athlete = new User()->setEmail('athlete@round-planner.test');
        $day = new Program($athlete, $athlete, 'Program', new \DateTimeImmutable('today'))->addWeek()->publish()->addDay('Arms');
        $exercises = array_map(static function (array $values) use ($day): ProgramExercise {
            $exercise = $day->addExercise(new Exercise(null, Muscle::Biceps)->setNameEn('Curl'));
            $exercise->getPrescription()->setSets($values[0])->setReps(10)->setRestSeconds($values[1]);

            return $exercise;
        }, array_values($prescriptions));
        $day->groupExercises($exercises, SetTechnique::BiSet);

        return WorkoutSession::start($day, 1, new \DateTimeImmutable())->getBlocks()[0];
    }

    /**
     * @param list<SessionExercise> $block
     * @param array<int, int>       $shown
     *
     * @return array<int, list<string>> "A1", "B1"… by round
     */
    private function order(array $block, array $shown = []): array
    {
        $order = [];
        foreach (new BlockRoundPlanner()->rounds($block, $shown) as $round) {
            $order[$round->number] = array_map(static fn (SessionRoundStep $step): string => $step->exercise->getLetter().$step->number, $round->steps);
        }

        return $order;
    }

    /**
     * @param list<SessionExercise> $block
     *
     * @return list<array{string, mixed}|null> message and next letter
     */
    private function transitions(array $block): array
    {
        $transitions = [];
        foreach (new BlockRoundPlanner()->rounds($block) as $round) {
            foreach ($round->steps as $step) {
                $message = $step->transition();
                $transitions[] = null === $message ? null : [$message->getMessage(), $message->getParameters()['%letter%'] ?? null];
            }
        }

        return $transitions;
    }
}
