<?php

declare(strict_types=1);

namespace App\Tests\Twig\Components;

use App\Entity\Exercise;
use App\Entity\Program;
use App\Entity\ProgramDay;
use App\Entity\ProgramExercise;
use App\Entity\User;
use App\Enum\Muscle;
use App\Enum\SetTechnique;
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
 * C3 · Prescribing the exercises of a program day (§5.4) through HTTP: added from the library (the new
 * exercise's panel opens), its prescription edited in that panel and validated per field without
 * holding back the other exercises, reordered, removed and restored; read-only for whoever is not the
 * author. The list (ProgramDayExercises) and the panel (ProgramExerciseForm) are Live Components, driven
 * through their own requests (/_components) the way the browser does.
 */
final class ProgramDayExercisesTest extends WebTestCase
{
    use CreatesCoachAthleteLinks;
    use CreatesExercises;
    use CreatesFrenchClient;
    use CreatesUsers;
    use InteractsWithLiveComponents;

    private KernelBrowser $client;
    private User $coach;
    private User $athlete;
    private Exercise $press;
    private Exercise $squat;
    private Exercise $curl;

    protected function setUp(): void
    {
        $this->client = self::createFrenchClient();
        // Users first: deleting them deletes their programs, which reference the global test exercises.
        self::deleteUser('other@program-day-exercises.test');
        $this->coach = self::createUser('coach@program-day-exercises.test', [User::ROLE_COACH]);
        $this->athlete = self::createUser('athlete@program-day-exercises.test', [User::ROLE_ATHLETE]);
        self::purgeTestExercises();
        self::createActiveLink($this->coach, $this->athlete);
        $this->press = self::createExercise(null, self::GLOBAL_PREFIX.'Chest Press', Muscle::Chest, self::GLOBAL_PREFIX.'Développé machine');
        $this->squat = self::createExercise(null, self::GLOBAL_PREFIX.'Squat', Muscle::Quadriceps);
        $this->curl = self::createExercise($this->coach, 'Coach Curl', Muscle::Biceps);
    }

    public function testAnAddedExerciseOpensItsPanelWithSensibleDefaults(): void
    {
        $this->client->loginUser($this->coach);
        $day = $this->createDay($this->athlete, $this->coach);

        // The program page shows the day, and the library (with the coach's own exercises) to add from.
        $this->client->request('GET', '/programs/'.$day->getWeek()->getProgram()->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[data-test="exercises-empty"]', 'ajoutez-en un depuis la bibliothèque');
        self::assertSelectorTextContains(\sprintf('[data-test="exercise-option-%d"]', $this->press->getId()), 'Développé machine');
        self::assertSelectorExists(\sprintf('[data-test="exercise-option-%d"]', $this->curl->getId()));

        $exercises = $this->list($day);
        $exercises->call('add', ['exercise' => $this->press->getId()]);
        $press = $this->exercises($day)[0];
        self::assertSame('A', $press->getLetter());
        $prescription = $press->getPrescription();
        self::assertSame(Muscle::Chest, $prescription->getTargetMuscle(), 'The target muscle is the exercise\'s own.');
        self::assertSame([3, 8, 12, 90], [$prescription->getSets(), $prescription->getRepsMin(), $prescription->getRepsMax(), $prescription->getRestSeconds()], '3 × 8–12, 90 s: valid, and never "no rest" by omission.');

        // Its panel is open, on the sets; the row sums it up.
        self::assertSelectorTextContains('[data-test="exercise-panel"] [data-test="panel-letter"]', 'A');
        self::assertSelectorExists('[data-test="exercise-panel"] input[name="prescription[sets]"][autofocus][value="3"]');
        self::assertSelectorExists('select[name="prescription[targetMuscle]"] option[value="chest"][selected]');
        self::assertSelectorTextContains(\sprintf('#program-exercise-%d [data-test="exercise-sets-reps"]', $press->getId()), '3 × 8–12');
        self::assertSelectorTextContains(\sprintf('#program-exercise-%d [data-test="exercise-rest"]', $press->getId()), '90 s');

        // Closed: the list closes its panel.
        $exercises->emit('exercise:closed');
        self::assertSelectorNotExists('[data-test="exercise-panel"]');
        $exercises->call('edit', ['id' => $press->getId()]);
        self::assertSelectorExists('[data-test="exercise-panel"]');
    }

    public function testThePrescriptionIsEditedInThePanel(): void
    {
        $this->client->loginUser($this->coach);
        $day = $this->createDay($this->athlete, $this->coach);
        $this->list($day)->call('add', ['exercise' => $this->press->getId()]);
        $press = $this->exercises($day)[0];

        $panel = $this->panel($press);
        $panel->submitForm(['prescription' => [
            'targetMuscle' => 'shoulders',
            'technique' => 'top_set',
            'warmup' => '2-3',
            'sets' => '3',
            'repsMin' => '6',
            'repsMax' => '8',
            'tempo' => 'contrôlé',
            'restSeconds' => '120',
            'percentRm' => '75',
            'targetRpe' => '8,5',
            'coachNotes' => 'Siège = 3',
        ]], 'save');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[data-test="panel-saved"]', 'Enregistré à');
        $this->assertComponentEmitEvent($panel, 'exercise:saved');

        $prescription = $this->exercises($day)[0]->getPrescription();
        self::assertSame(Muscle::Shoulders, $prescription->getTargetMuscle());
        self::assertSame(SetTechnique::TopSet, $prescription->getTechnique());
        self::assertSame('2-3', $prescription->getWarmup());
        self::assertSame([3, 6, 8, false], [$prescription->getSets(), $prescription->getRepsMin(), $prescription->getRepsMax(), $prescription->isAmrap()]);
        self::assertSame('control', (string) $prescription->getTempo(), 'A tempo preset is typed by its translated label.');
        self::assertSame(120, $prescription->getRestSeconds());
        self::assertSame(75, $prescription->getPercentRm());
        self::assertSame('8.5', $prescription->getTargetRpe());
        self::assertSame('Siège = 3', $prescription->getCoachNotes());
        // Read back as stored, in the user's language.
        self::assertSelectorExists('input[name="prescription[tempo]"][value="Contrôlé"]');
        self::assertSelectorExists('input[name="prescription[targetRpe]"][value="8,5"]');

        // One-click presets.
        $panel->call('rest', ['seconds' => 0]);
        $panel->call('tempo', ['preset' => 'paused']);
        $prescription = $this->exercises($day)[0]->getPrescription();
        self::assertSame(0, $prescription->getRestSeconds());
        self::assertSame('paused', (string) $prescription->getTempo());
        self::assertSelectorExists('[data-test="rest-preset-0"][aria-pressed="true"]');

        // The reps type is picked first, and only its fields are shown: a range (6–8 here)…
        self::assertSelectorExists('[data-test="reps-mode-range"][aria-checked="true"]');
        self::assertSelectorExists('input[name="prescription[repsMax]"]');
        // …a fixed value: the max goes, the min stays…
        $panel->call('reps', ['mode' => 'fixed']);
        self::assertSelectorExists('[data-test="reps-mode-fixed"][aria-checked="true"]');
        self::assertSelectorNotExists('input[name="prescription[repsMax]"]');
        $prescription = $this->exercises($day)[0]->getPrescription();
        self::assertSame([6, null, false], [$prescription->getRepsMin(), $prescription->getRepsMax(), $prescription->isAmrap()]);
        // …AMRAP: no reps field at all, nothing to clear by surprise…
        $panel->call('reps', ['mode' => 'amrap']);
        self::assertSelectorNotExists('input[name="prescription[repsMin]"]');
        self::assertSelectorTextContains('[data-test="reps-amrap"]', 'Autant de répétitions que possible');
        $prescription = $this->exercises($day)[0]->getPrescription();
        self::assertSame([null, null, true], [$prescription->getRepsMin(), $prescription->getRepsMax(), $prescription->isAmrap()]);
        // …back to a range: empty fields to type, not saved until then.
        $panel->call('reps', ['mode' => 'range']);
        self::assertResponseIsSuccessful('No error before the reps are typed.');
        self::assertSelectorNotExists('[data-slot="field-error"]');
        self::assertSelectorNotExists('[data-test="panel-saved"]', 'No "Saved at" that is no longer true.');
        self::assertSelectorExists('input[name="prescription[repsMin]"][value=""], input[name="prescription[repsMin]"]:not([value])');
        self::assertTrue($this->exercises($day)[0]->getPrescription()->isAmrap(), 'Nothing saved before the reps are typed.');
        // Closing then, reps still to type: the panel stays open on the missing reps, not a silent AMRAP.
        $panel->call('close');
        self::assertSelectorTextContains('[data-slot="field-error"]', 'Indiquez les répétitions, ou choisissez AMRAP.');
        self::assertSelectorExists('[data-test="reps-mode-range"][aria-checked="true"]');
        $panel->submitForm(['prescription' => ['repsMin' => '10', 'repsMax' => '15', 'tempo' => '3 - 1 - 1']], 'save');
        self::assertResponseIsSuccessful();
        $prescription = $this->exercises($day)[0]->getPrescription();
        self::assertSame([10, 15, false], [$prescription->getRepsMin(), $prescription->getRepsMax(), $prescription->isAmrap()]);
        self::assertSame('3-1-1', (string) $prescription->getTempo(), 'A digit tempo is canonicalised.');
        $panel->call('reps', ['mode' => 'amrap']);

        // The list shows the result.
        $list = $this->list($day)->render()->crawler();
        self::assertStringContainsString('3 × AMRAP', $list->filter('[data-test="exercise-sets-reps"]')->text());
        self::assertStringContainsString('Sans repos', $list->filter('[data-test="exercise-rest"]')->text());
    }

    public function testAnInvalidValueIsReportedOnItsFieldAndHoldsBackThisExerciseOnly(): void
    {
        $this->client->loginUser($this->coach);
        $day = $this->createDay($this->athlete, $this->coach);
        $list = $this->list($day);
        $list->call('add', ['exercise' => $this->press->getId()]);
        $list->call('add', ['exercise' => $this->squat->getId()]);
        [$press, $squat] = $this->exercises($day);

        $invalid = [
            'sets' => ['11', 'Cette valeur doit être comprise entre 1 et 10.'],
            'repsMax' => ['4', 'Le maximum de répétitions doit être supérieur ou égal au minimum.'],
            'tempo' => ['vite', 'tempo'],
            'restSeconds' => ['', 'Cette valeur ne doit pas être nulle.'],
            'targetRpe' => ['8.3', 'Le RPE se règle par pas de 0,5.'],
            'percentRm' => ['120', 'Cette valeur doit être comprise entre 1 et 100.'],
        ];
        foreach ($invalid as $field => [$value, $message]) {
            $panel = $this->panel($press);
            $panel->submitForm(['prescription' => ['repsMin' => '6', $field => $value]], 'save');

            self::assertResponseStatusCodeSame(422, $field);
            $error = $this->client->getCrawler()->filter('#prescription_'.$field)->closest('[data-slot="field"]')?->filter('[data-slot="field-error"]');
            self::assertNotNull($error, $field);
            self::assertCount(1, $error, $field.': the error is shown on its own field.');
            self::assertStringContainsStringIgnoringCase($message, $error->text(), $field);
            self::assertSelectorTextContains('[data-test="panel-unsaved"]', 'Non enregistré');
        }
        $prescription = $this->exercises($day)[0]->getPrescription();
        self::assertSame([3, 8, 12, null, 90], [$prescription->getSets(), $prescription->getRepsMin(), $prescription->getRepsMax(), $prescription->getTempo(), $prescription->getRestSeconds()], 'Nothing of it was saved.');

        // The other exercise is saved meanwhile.
        $this->panel($squat)->submitForm(['prescription' => ['sets' => '5']], 'save');
        self::assertResponseIsSuccessful();
        self::assertSame(5, $this->exercises($day)[1]->getPrescription()->getSets());

        // Closing on an invalid value opens the panel again on the error, without telling the list.
        $panel = $this->panel($press);
        $panel->submitForm(['prescription' => ['sets' => '11']], 'save');
        $panel->call('close');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[data-test="panel-unsaved"]', 'Non enregistré');
        self::assertSelectorExists(\sprintf('#exercise-sheet-%d-1', $press->getId()), 'A new panel element: it opens again.');
        self::assertSelectorExists('#prescription_sets[aria-invalid="true"]');
        $this->assertComponentNotEmitEvent($panel, 'exercise:closed');
        // It opens on the field in error, not on the sets.
        $panel = $this->panel($press);
        $panel->submitForm(['prescription' => ['tempo' => 'vite']], 'save');
        $panel->call('close');
        self::assertSelectorExists('#prescription_tempo[autofocus]');
        self::assertSelectorNotExists('#prescription_sets[autofocus]');
        // Discarding drops the edits: the button closes the list's panel itself, without a save.
        self::assertSelectorExists('[data-test="panel-discard"][data-action="live#emitUp"][data-live-event-param="exercise:closed"]');
        self::assertSame(3, $this->exercises($day)[0]->getPrescription()->getSets());

        // Going to the next exercise stores this one first, then tells the list.
        $panel = $this->panel($press);
        self::assertSelectorExists(\sprintf('[data-test="panel-next"][data-live-id-param="%d"]', $squat->getId()));
        self::assertSelectorExists('[data-test="panel-previous"][disabled]');
        $panel->submitForm(['prescription' => ['sets' => '4']]);
        $panel->call('go', ['id' => $squat->getId()]);
        $this->assertComponentEmitEvent($panel, 'exercise:edit')->withData(['id' => $squat->getId()]);
        self::assertSame(4, $this->exercises($day)[0]->getPrescription()->getSets());
    }

    public function testExercisesAreReorderedRemovedAndRestored(): void
    {
        $this->client->loginUser($this->coach);
        $day = $this->createDay($this->athlete, $this->coach);
        $list = $this->list($day);
        foreach ([$this->press, $this->squat, $this->curl] as $exercise) {
            $list->call('add', ['exercise' => $exercise->getId()]);
        }
        [$press, $squat, $curl] = $this->exercises($day);
        $this->panel($squat)->submitForm(['prescription' => ['sets' => '5', 'coachNotes' => 'Pieds largeur bassin']], 'save');

        // Drag and drop: the letters follow the new order.
        $list = $this->list($day);
        $list->call('reorder', ['order' => [$curl->getId(), $press->getId(), $squat->getId()]]);
        self::assertSame([$curl->getId(), $press->getId(), $squat->getId()], $this->ids($day));
        self::assertSame(['A', 'B', 'C'], $this->letters($day));
        self::assertSelectorTextContains(\sprintf('#program-exercise-%d [data-test="exercise-letter"]', $curl->getId()), 'A');
        $list->call('move', ['id' => $squat->getId(), 'offset' => -1]);
        self::assertSame([$curl->getId(), $squat->getId(), $press->getId()], $this->ids($day));

        // Removed, then restored at its letter with its prescription.
        $list->call('remove', ['id' => $squat->getId()]);
        self::assertSame([$curl->getId(), $press->getId()], $this->ids($day));
        self::assertSame(['A', 'B'], $this->letters($day));
        self::assertSelectorTextContains('[data-test="exercise-removed"]', 'Squat');
        $list->call('undoRemove');
        $restored = $this->exercises($day)[1];
        self::assertSame($this->squat->getId(), $restored->getExercise()->getId());
        self::assertSame('B', $restored->getLetter());
        self::assertSame(5, $restored->getPrescription()->getSets());
        self::assertSame('Pieds largeur bassin', $restored->getPrescription()->getCoachNotes());
        self::assertSelectorNotExists('[data-test="exercise-removed"]');
    }

    public function testOnlyTheAuthorPrescribes(): void
    {
        $day = $this->createDay($this->athlete, $this->coach);
        $this->client->loginUser($this->coach);
        $this->list($day)->call('add', ['exercise' => $this->press->getId()]);
        $press = $this->exercises($day)[0];

        // The athlete reads the prescription, without the library, menus nor panel.
        $this->client->loginUser($this->athlete);
        $this->client->request('GET', '/programs/'.$day->getWeek()->getProgram()->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains(\sprintf('[data-test="exercise-%d"] [data-test="exercise-name"]', $press->getId()), 'Développé machine');
        self::assertSelectorTextContains(\sprintf('[data-test="exercise-%d"] [data-test="exercise-sets-reps"]', $press->getId()), '3 × 8–12');
        self::assertSelectorNotExists('[data-test="exercise-add"]');
        self::assertSelectorNotExists('[data-test="exercise-menu"]');

        foreach ([
            ['add', ['exercise' => $this->squat->getId()]],
            ['edit', ['id' => $press->getId()]],
            ['remove', ['id' => $press->getId()]],
            ['reorder', ['order' => [$press->getId()]]],
        ] as [$action, $args]) {
            $this->list($day)->call($action, $args);
            self::assertResponseStatusCodeSame(403, $action);
        }
        $this->panel($press)->submitForm(['prescription' => ['sets' => '5']], 'save');
        self::assertResponseStatusCodeSame(403);
        self::assertSame([$press->getId()], $this->ids($day));
        self::assertSame(3, $this->exercises($day)[0]->getPrescription()->getSets());
    }

    public function testAnotherCoachsPrivateExerciseCannotBePrescribed(): void
    {
        $other = self::createUser('other@program-day-exercises.test', [User::ROLE_COACH]);
        $hisCurl = self::createExercise($other, 'Other Curl', Muscle::Biceps);
        $this->client->loginUser($this->coach);
        $day = $this->createDay($this->athlete, $this->coach);

        $this->client->request('GET', '/programs/'.$day->getWeek()->getProgram()->getId());
        self::assertSelectorNotExists(\sprintf('[data-test="exercise-option-%d"]', $hisCurl->getId()));

        $this->list($day)->call('add', ['exercise' => $hisCurl->getId()]);
        self::assertResponseStatusCodeSame(403);
        self::assertSame([], $this->ids($day));
    }

    private function createDay(User $athlete, User $author): ProgramDay
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $program = new Program($em->find(User::class, $athlete->getId()) ?? $athlete, $em->find(User::class, $author->getId()) ?? $author, 'Program', new \DateTimeImmutable('today'));
        $day = $program->addWeek()->addDay('Upper');
        $em->persist($program);
        $em->flush();

        return $day;
    }

    private function list(ProgramDay $day): TestLiveComponent
    {
        $component = $this->createLiveComponent('ProgramDayExercises', ['day' => $this->reload($day)], $this->client);
        $this->client->catchExceptions(true);

        return $component;
    }

    private function panel(ProgramExercise $exercise): TestLiveComponent
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        $component = $this->createLiveComponent('ProgramExerciseForm', [
            'programExercise' => $em->find(ProgramExercise::class, $exercise->getId()) ?? self::fail('The exercise is gone.'),
        ], $this->client);
        $this->client->catchExceptions(true);

        return $component;
    }

    /**
     * After a request the kernel has rebooted: read the day again from the current container.
     */
    private function reload(ProgramDay $day): ProgramDay
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em->find(ProgramDay::class, $day->getId()) ?? self::fail('The day is gone.');
    }

    /**
     * @return list<ProgramExercise>
     */
    private function exercises(ProgramDay $day): array
    {
        return $this->reload($day)->getOrderedExercises();
    }

    /**
     * @return list<int>
     */
    private function ids(ProgramDay $day): array
    {
        return array_map(static fn (ProgramExercise $e): int => (int) $e->getId(), $this->exercises($day));
    }

    /**
     * @return list<string>
     */
    private function letters(ProgramDay $day): array
    {
        return array_map(static fn (ProgramExercise $e): string => $e->getLetter(), $this->exercises($day));
    }
}
