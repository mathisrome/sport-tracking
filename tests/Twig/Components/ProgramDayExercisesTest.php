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
use App\Service\ProgramEditor;
use App\Tests\Support\CreatesCoachAthleteLinks;
use App\Tests\Support\CreatesExercises;
use App\Tests\Support\CreatesFrenchClient;
use App\Tests\Support\CreatesUsers;
use App\Twig\Components\ProgramDayExercises;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Validator\Validator\ValidatorInterface;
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

    protected function tearDown(): void
    {
        // Their programs reference the global test exercises, which other test classes purge.
        self::deleteUser('athlete@program-day-exercises.test');
        parent::tearDown();
    }

    public function testAnAddedExerciseOpensItsPanelWithSensibleDefaults(): void
    {
        $this->client->loginUser($this->coach);
        $day = $this->createDay($this->athlete, $this->coach);

        // The program page shows the day, and the library (with the coach's own exercises) to add from.
        $this->client->request('GET', '/programs/'.$day->getWeek()->getProgram()->getId().'/edit');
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
        self::assertSelectorTextContains(\sprintf('#program-exercise-%d [data-test="exercise-rest"]', $press->getId()), '1 min 30');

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
            'warmup' => '2 à 3',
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

        // The warm-up as in the coaches' spreadsheet: a range, or none.
        self::assertSelectorExists('[data-test="warmup-preset-2-3"][aria-pressed="true"]');
        $panel->call('warmup', ['sets' => '0-1']);
        self::assertSame('0-1', $this->exercises($day)[0]->getPrescription()->getWarmup());
        self::assertSame(['warmup-preset-0-1'], $this->client->getCrawler()->filter('[data-test^="warmup-preset-"][aria-pressed="true"]')->extract(['data-test']), 'One choice at a time.');
        $panel->call('warmup', ['sets' => '']);
        self::assertNull($this->exercises($day)[0]->getPrescription()->getWarmup());
        self::assertSelectorTextSame('[data-test="warmup-preset-none"][aria-pressed="true"]', 'Aucun');
        $panel->call('warmup', ['sets' => '2-3']);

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
        self::assertStringContainsString('Épaules, Top set, Échauffement 2-3', $list->filter('[data-test="exercise-meta"]')->text(), 'The muscle, technique and warm-up are grey text under the name.');
        self::assertSame('Échauffement 2-3', $list->filter('[data-test="exercise-meta"] .inline-block')->eq(2)->text(), 'A range never breaks at its hyphen.');
        self::assertCount(0, $list->filter('[data-test="exercise-meta"] [data-slot="badge"]'), 'No badge under the name.');
    }

    public function testAWarmUpStoredAsFreeTextHoldsBackNeitherItsExerciseNorItsDay(): void
    {
        $this->client->loginUser($this->coach);
        $day = $this->createDay($this->athlete, $this->coach);
        $this->list($day)->call('add', ['exercise' => $this->press->getId()]);
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->createQuery('UPDATE '.ProgramExercise::class.' e SET e.prescription.warmup = :text WHERE e.id = :id')
            ->execute(['text' => '2 séries légères', 'id' => $this->exercises($day)[0]->getId()]);
        $em->clear();
        $press = $this->exercises($day)[0];
        self::assertCount(0, self::getContainer()->get(ValidatorInterface::class)->validate($press->getDay()), 'Its day can still be renamed.');

        // Another field is saved, the text kept…
        $this->panel($press)->submitForm(['prescription' => ['warmup' => '2 séries légères', 'restSeconds' => '75']], 'save');
        self::assertResponseIsSuccessful();
        $prescription = $this->exercises($day)[0]->getPrescription();
        self::assertSame(['2 séries légères', 75], [$prescription->getWarmup(), $prescription->getRestSeconds()]);
        // …but a new text is refused.
        $this->panel($press)->submitForm(['prescription' => ['warmup' => '3 séries légères']], 'save');
        self::assertResponseStatusCodeSame(422);
        self::assertSame('2 séries légères', $this->exercises($day)[0]->getPrescription()->getWarmup());
    }

    public function testAnInvalidValueIsReportedOnItsFieldAndHoldsBackThisExerciseOnly(): void
    {
        $this->client->loginUser($this->coach);
        $day = $this->createDay($this->athlete, $this->coach);
        $list = $this->list($day);
        $list->call('add', ['exercise' => $this->press->getId()]);
        $list->call('add', ['exercise' => $this->squat->getId()]);
        [$press, $squat] = $this->exercises($day);

        foreach ([
            ['warmup', '3-2', 'Indiquez un nombre de séries (2) ou une fourchette (2-3), 10 au maximum.'],
            ['sets', '11', 'Indiquez de 1 à 10 séries.'],
            ['repsMin', '0', 'Indiquez de 1 à 200 répétitions.'],
            ['repsMax', '201', 'Indiquez de 1 à 200 répétitions.'],
            ['repsMax', '4', 'Le maximum de répétitions doit être supérieur ou égal au minimum.'],
            ['tempo', 'vite', 'tempo'],
            ['targetRpe', '8.3', 'Le RPE se règle par pas de 0,5.'],
            ['targetRpe', '11', 'Indiquez un RPE de 1 à 10.'],
            ['percentRm', '120', 'Indiquez un %RM de 1 à 100.'],
            ['restSeconds', '700', 'Indiquez un repos de 0 à 600 secondes.'],
        ] as [$field, $value, $message]) {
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
        // The keyboard follows: "Undo" takes the focus of the row gone, then the menu of the row restored.
        self::assertSelectorExists('[data-test="exercise-undo"][data-focus-after-render]');
        self::assertSelectorCount(1, '[data-focus-after-render]');
        $list->call('undoRemove');
        $restored = $this->exercises($day)[1];
        self::assertSame($this->squat->getId(), $restored->getExercise()->getId());
        self::assertSame('B', $restored->getLetter());
        self::assertSame(5, $restored->getPrescription()->getSets());
        self::assertSame('Pieds largeur bassin', $restored->getPrescription()->getCoachNotes());
        self::assertSelectorNotExists('[data-test="exercise-removed"]');
        self::assertSelectorExists(\sprintf('[data-test="exercise-%d"] [data-test="exercise-menu"][data-focus-after-render]', $restored->getId()));
        self::assertSelectorCount(1, '[data-focus-after-render]');

        // Any other action leaves the focus where it is.
        $list->call('move', ['id' => $restored->getId(), 'offset' => 1]);
        self::assertSelectorNotExists('[data-focus-after-render]');
    }

    public function testTheDayIsToldOfAnExerciseMoreOrLess(): void
    {
        $this->client->loginUser($this->coach);
        $day = $this->createDay($this->athlete, $this->coach);
        $list = $this->list($day);

        $list->call('add', ['exercise' => $this->press->getId()]);
        $this->assertComponentEmitEvent($list, ProgramDayExercises::COUNT_CHANGED);
        $list->call('remove', ['id' => $this->exercises($day)[0]->getId()]);
        $this->assertComponentEmitEvent($list, ProgramDayExercises::COUNT_CHANGED);
        $list->call('undoRemove');
        $this->assertComponentEmitEvent($list, ProgramDayExercises::COUNT_CHANGED);

        // Opening an exercise changes no count: no request more for the day.
        $list->call('edit', ['id' => $this->exercises($day)[0]->getId()]);
        $this->assertComponentNotEmitEvent($list, ProgramDayExercises::COUNT_CHANGED);
    }

    public function testTheDialogThatRemovesADayCountsTheExercisesAddedSince(): void
    {
        $this->client->loginUser($this->coach);
        $day = $this->createDay($this->athlete, $this->coach);
        $days = $this->days($day);
        self::assertStringContainsString('Ce jour ne contient aucun exercice.', (string) $days->render());

        // Added by the list, while the day around it stays as it was rendered.
        $added = $this->reload($day);
        self::getContainer()->get(ProgramEditor::class)->addExercise($added, self::getContainer()->get(EntityManagerInterface::class)->find(Exercise::class, $this->press->getId()) ?? self::fail('The exercise is gone.'));
        $days->emit(ProgramDayExercises::COUNT_CHANGED);
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Son exercice sera supprimé aussi.', (string) $days->render());

        // The day's own request: refused to whoever may not edit the program.
        $this->client->loginUser($this->athlete);
        $this->days($day)->emit(ProgramDayExercises::COUNT_CHANGED);
        self::assertResponseStatusCodeSame(403);
    }

    public function testConsecutiveExercisesAreGroupedIntoABlock(): void
    {
        $this->client->loginUser($this->coach);
        $day = $this->createDay($this->athlete, $this->coach);
        $list = $this->list($day);
        foreach ([$this->press, $this->squat, $this->curl] as $exercise) {
            $list->call('add', ['exercise' => $exercise->getId()]);
        }
        $list->emit('exercise:closed');
        [$press, $squat, $curl] = $this->exercises($day);
        self::assertSelectorTextContains('[data-test="block-help"]', 'Enchaîner avec…');
        self::assertSelectorTextContains(\sprintf('#program-exercise-%d [data-test="exercise-group"]', $press->getId()), 'Enchaîner avec B…');
        self::assertSelectorNotExists('[data-test="exercise-block"]');

        // Not consecutive (A + C): refused, nothing grouped.
        $list = $this->list($day);
        $list->call('group', ['id' => $press->getId(), 'with' => $curl->getId()]);
        self::assertResponseStatusCodeSame(422);
        self::assertSame([null, null, null], $this->groupKeys($day));

        // B + C: one block, under one header just before B; C is no longer offered to B, and A is offered B's block.
        $list = $this->list($day);
        $list->call('group', ['id' => $squat->getId(), 'with' => $curl->getId()]);
        self::assertResponseIsSuccessful();
        [, $squatKey, $curlKey] = $this->groupKeys($day);
        self::assertNotNull($squatKey);
        self::assertSame($squatKey, $curlKey);
        self::assertSelectorCount(1, '[data-test="exercise-block"]');
        self::assertSelectorTextContains(\sprintf('#program-block-%d [data-test="exercise-block-type"]', $squat->getId()), 'Choisir le type');
        self::assertSelectorNotExists('[data-test="block-help"]', 'Shown only until the day has a block.');
        self::assertSelectorTextContains(\sprintf('#program-block-%d [data-test="exercise-block-summary"]', $squat->getId()), 'B + C (séries en alternance)');
        self::assertSelectorExists(\sprintf('#program-exercise-%d + #program-block-%d + #program-exercise-%d', $press->getId(), $squat->getId(), $squat->getId()));
        self::assertSelectorNotExists('[data-test="exercise-block"][data-sortable-target]');
        foreach ([$squat, $curl] as $exercise) {
            self::assertSelectorExists(\sprintf('#program-exercise-%d [data-test="exercise-ungroup"]', $exercise->getId()));
        }
        self::assertSelectorNotExists(\sprintf('#program-exercise-%d [data-test="exercise-group"]', $squat->getId()));
        self::assertSelectorNotExists(\sprintf('#program-exercise-%d [data-test="exercise-group"]', $curl->getId()));

        // Each exercise keeps its own rest; empty means none (go straight on).
        $this->panel($squat)->submitForm(['prescription' => ['restSeconds' => '']], 'save');
        self::assertResponseIsSuccessful();
        self::assertSame(0, $this->exercises($day)[1]->getPrescription()->getRestSeconds());
        self::assertSame(90, $this->exercises($day)[2]->getPrescription()->getRestSeconds());

        // Ungrouped: a block of one is no block.
        $list = $this->list($day);
        $list->call('ungroup', ['id' => $curl->getId()]);
        self::assertSame([null, null, null], $this->groupKeys($day));
        self::assertSelectorNotExists('[data-test="exercise-block"]');

        // A + B + C, then "Ungroup" in the header: the whole block is undone.
        $list = $this->list($day);
        $list->call('group', ['id' => $press->getId(), 'with' => $squat->getId()]);
        $list->call('group', ['id' => $squat->getId(), 'with' => $curl->getId()]);
        self::assertSelectorTextContains('[data-test="exercise-block-summary"]', 'A + B + C');
        $list->call('ungroupBlock', ['id' => $squat->getId()]);
        self::assertResponseIsSuccessful();
        self::assertSame([null, null, null], $this->groupKeys($day));
        self::assertSelectorNotExists('[data-test="exercise-block"]');
        // The button pressed went away with the block's header.
        self::assertSelectorExists(\sprintf('[data-test="exercise-%d"] [data-test="exercise-menu"][data-focus-after-render]', $squat->getId()));
    }

    public function testABlockTakesOneTechniqueForAllItsExercises(): void
    {
        $this->client->loginUser($this->coach);
        $day = $this->createDay($this->athlete, $this->coach);
        $list = $this->list($day);
        foreach ([$this->press, $this->squat, $this->curl] as $exercise) {
            $list->call('add', ['exercise' => $exercise->getId()]);
        }
        $list->emit('exercise:closed');
        [$press, $squat] = $this->exercises($day);

        // Not a block yet: refused.
        $list = $this->list($day);
        $list->call('blockTechnique', ['id' => $press->getId(), 'technique' => SetTechnique::Superset->value]);
        self::assertResponseStatusCodeSame(422);

        // Grouped with a technique that is no block technique: refused, nothing grouped.
        $list = $this->list($day);
        $list->call('group', ['id' => $press->getId(), 'with' => $squat->getId(), 'technique' => SetTechnique::DropSet->value]);
        self::assertResponseStatusCodeSame(422);
        self::assertSame([null, null, null], $this->groupKeys($day));

        // Grouped "without a type": the techniques are kept, the header asks to choose one.
        $list = $this->list($day);
        $list->call('group', ['id' => $press->getId(), 'with' => $squat->getId()]);
        self::assertSelectorTextContains('[data-test="exercise-block-type"]', 'Choisir le type');
        self::assertSelectorExists('[data-test="exercise-block-type"][data-variant="outline"]');
        self::assertSelectorTextContains('[data-test="exercise-block-summary"]', 'A + B (séries en alternance)');
        self::assertSame([SetTechnique::StraightSet, SetTechnique::StraightSet, SetTechnique::StraightSet], $this->techniques($day));

        $list->call('blockTechnique', ['id' => $squat->getId(), 'technique' => SetTechnique::Superset->value]);
        self::assertResponseIsSuccessful();
        self::assertSame([SetTechnique::Superset, SetTechnique::Superset, SetTechnique::StraightSet], $this->techniques($day));
        self::assertSelectorTextContains('[data-test="exercise-block-type"]', 'Superset');
        self::assertSelectorExists('[data-test="block-technique-superset"][aria-checked="true"]');
        self::assertStringNotContainsString('Superset', $list->render()->crawler()->filter(\sprintf('#program-exercise-%d [data-test="exercise-meta"]', $press->getId()))->text(), 'The type is in the header, not repeated on each row.');

        // Only the block techniques: a top set, or an unknown one, is refused.
        foreach (['top_set', 'nonsense'] as $technique) {
            $list = $this->list($day);
            $list->call('blockTechnique', ['id' => $press->getId(), 'technique' => $technique]);
            self::assertResponseStatusCodeSame(422, $technique);
        }
        self::assertSame([SetTechnique::Superset, SetTechnique::Superset, SetTechnique::StraightSet], $this->techniques($day));

        // In its panel, an exercise of a block shows the block's type, read-only: a technique sent anyway is ignored.
        $panel = $this->panel($press);
        self::assertCount(1, $panel->render()->crawler()->filter('select[name="prescription[technique]"][disabled]'));
        $panel->submitForm(['prescription' => ['technique' => SetTechnique::BiSet->value]], 'save');
        self::assertSame([SetTechnique::Superset, SetTechnique::Superset, SetTechnique::StraightSet], $this->techniques($day));

        // An exercise alone is offered no block type.
        $options = $this->panel($this->exercises($day)[2])->render()->crawler()->filter('select[name="prescription[technique]"] option')->extract(['value']);
        self::assertContains(SetTechnique::TopSet->value, $options);
        self::assertNotContains(SetTechnique::Superset->value, $options);

        // The athlete reads the type, without the menu, and may not change it.
        $list = $this->list($day);
        $list->call('blockTechnique', ['id' => $press->getId(), 'technique' => SetTechnique::GiantSet->value]);
        $this->client->loginUser($this->athlete);
        $this->client->request('GET', '/programs/'.$day->getWeek()->getProgram()->getId());
        self::assertSelectorTextContains('[data-test="exercise-block"]', 'Giant set A + B');
        self::assertSelectorNotExists('[data-test="block-technique-giant_set"]');
        self::assertSelectorNotExists('[data-test="exercise-ungroup-block"]');
        $this->list($day)->call('blockTechnique', ['id' => $press->getId(), 'technique' => SetTechnique::Aps->value]);
        self::assertResponseStatusCodeSame(403);
        self::assertSame(SetTechnique::GiantSet, $this->techniques($day)[0]);
    }

    public function testABlockIsTypedWhenGroupedAndLosesItsTypeWhenUndone(): void
    {
        $this->client->loginUser($this->coach);
        $day = $this->createDay($this->athlete, $this->coach);
        $list = $this->list($day);
        foreach ([$this->press, $this->squat, $this->curl] as $exercise) {
            $list->call('add', ['exercise' => $exercise->getId()]);
        }
        $list->emit('exercise:closed');
        [$press, $squat, $curl] = $this->exercises($day);

        // "Chain with B… → Superset": one click, a typed block.
        $list = $this->list($day);
        $list->call('group', ['id' => $press->getId(), 'with' => $squat->getId(), 'technique' => SetTechnique::Superset->value]);
        self::assertResponseIsSuccessful();
        self::assertSame([SetTechnique::Superset, SetTechnique::Superset, SetTechnique::StraightSet], $this->techniques($day));
        self::assertSelectorTextContains('[data-test="exercise-block-type"]', 'Superset');
        self::assertSelectorExists('[data-test="exercise-block-type"][data-variant="secondary"]');

        // C joins as a giant set: the whole block takes the type.
        $list->call('group', ['id' => $squat->getId(), 'with' => $curl->getId(), 'technique' => SetTechnique::GiantSet->value]);
        self::assertSame([SetTechnique::GiantSet, SetTechnique::GiantSet, SetTechnique::GiantSet], $this->techniques($day));

        // Out of the block, an exercise keeps no block type: plain sets again.
        $list->call('ungroup', ['id' => $curl->getId()]);
        self::assertSame([SetTechnique::GiantSet, SetTechnique::GiantSet, SetTechnique::StraightSet], $this->techniques($day));
        $list->call('ungroupBlock', ['id' => $press->getId()]);
        self::assertSame([SetTechnique::StraightSet, SetTechnique::StraightSet, SetTechnique::StraightSet], $this->techniques($day));
        self::assertSelectorExists('[data-test="block-help"]');
    }

    /**
     * @return list<SetTechnique>
     */
    private function techniques(ProgramDay $day): array
    {
        return array_map(static fn (ProgramExercise $e): SetTechnique => $e->getPrescription()->getTechnique(), $this->exercises($day));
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

        // Neither the athlete it is written for nor another coach changes anything of it.
        $other = self::createUser('other@program-day-exercises.test', [User::ROLE_COACH]);
        foreach ([$this->athlete, $other] as $user) {
            $this->client->loginUser($user);
            foreach ([
                ['add', ['exercise' => $this->squat->getId()]],
                ['edit', ['id' => $press->getId()]],
                ['remove', ['id' => $press->getId()]],
                ['undoRemove', []],
                ['move', ['id' => $press->getId(), 'offset' => 1]],
                ['reorder', ['order' => [$press->getId()]]],
                ['group', ['id' => $press->getId(), 'with' => $press->getId()]],
                ['group', ['id' => $press->getId(), 'with' => $press->getId(), 'technique' => SetTechnique::Superset->value]],
                ['ungroup', ['id' => $press->getId()]],
                ['ungroupBlock', ['id' => $press->getId()]],
                ['blockTechnique', ['id' => $press->getId(), 'technique' => SetTechnique::Superset->value]],
            ] as [$action, $args]) {
                $this->list($day)->call($action, $args);
                self::assertResponseStatusCodeSame(403, \sprintf('%s by %s', $action, $user->getEmail()));
            }
            $this->panel($press)->submitForm(['prescription' => ['sets' => '5']], 'save');
            self::assertResponseStatusCodeSame(403);
        }
        self::assertSame([$press->getId()], $this->ids($day));
        self::assertSame(3, $this->exercises($day)[0]->getPrescription()->getSets());
        self::assertSame([null], $this->groupKeys($day));
    }

    public function testAComponentCannotBePointedAtAnotherProgram(): void
    {
        // The coach's day, and another coach's own day.
        $this->client->loginUser($this->coach);
        $day = $this->createDay($this->athlete, $this->coach);
        $this->list($day)->call('add', ['exercise' => $this->press->getId()]);
        $press = $this->exercises($day)[0];
        $other = self::createUser('other@program-day-exercises.test', [User::ROLE_COACH]);
        $this->client->loginUser($other);
        $otherDay = $this->createDay($other, $other);
        $this->list($otherDay)->call('add', ['exercise' => $this->press->getId()]);
        $otherPress = $this->exercises($otherDay)[0];

        // The other coach rewrites the props of their own components to the coach's day / exercise: refused,
        // the props being signed (checksum) and not writable.
        foreach ([
            ['ProgramDayExercises', ['day' => $otherDay, 'editMode' => true], 'day', $day->getId(), 'edit', ['id' => $otherPress->getId()]],
            ['ProgramExerciseForm', ['programExercise' => $otherPress], 'programExercise', $press->getId(), 'close', []],
        ] as [$name, $mount, $prop, $victimId, $action, $args]) {
            $component = $this->createLiveComponent($name, $mount, $this->client);
            $props = json_decode($component->render()->crawler()->filter('[data-live-props-value]')->attr('data-live-props-value') ?? '', true, flags: \JSON_THROW_ON_ERROR);
            self::assertIsArray($props);
            $this->client->catchExceptions(true);
            $send = fn (array $props): Crawler => $this->client->request('POST', '/_components/'.$name.'/'.$action, ['data' => json_encode(['props' => $props, 'args' => $args], \JSON_THROW_ON_ERROR)]);

            // As sent by the page: accepted.
            $send($props);
            self::assertResponseIsSuccessful($name);

            // Rewritten to the coach's day / exercise: refused.
            $props[$prop] = $victimId;
            $send($props);
            self::assertResponseStatusCodeSame(400, $name);
            // Because of the checksum: the page says so in debug mode only.
            $this->client->catchExceptions(false);
            try {
                $send($props);
                self::fail($name);
            } catch (BadRequestHttpException $refusal) {
                self::assertStringContainsString('Invalid checksum', $refusal->getMessage());
            }
        }
        self::assertSame([$press->getId()], $this->ids($day));
    }

    public function testAnotherCoachsPrivateExerciseCannotBePrescribed(): void
    {
        $other = self::createUser('other@program-day-exercises.test', [User::ROLE_COACH]);
        $hisCurl = self::createExercise($other, 'Other Curl', Muscle::Biceps);
        $this->client->loginUser($this->coach);
        $day = $this->createDay($this->athlete, $this->coach);

        $this->client->request('GET', '/programs/'.$day->getWeek()->getProgram()->getId().'/edit');
        self::assertSelectorNotExists(\sprintf('[data-test="exercise-option-%d"]', $hisCurl->getId()));

        $this->list($day)->call('add', ['exercise' => $hisCurl->getId()]);
        self::assertResponseStatusCodeSame(403);
        self::assertSame([], $this->ids($day));
    }

    public function testTheVolumePerMuscleFollowsTheDayAsItIsEdited(): void
    {
        $this->client->loginUser($this->coach);
        $day = $this->createDay($this->athlete, $this->coach);
        $list = $this->list($day);
        self::assertStringNotContainsString('data-test="day-volume"', (string) $list->render(), 'No recap for a day without exercises.');

        // 3 sets each by default: half and half.
        $list->call('add', ['exercise' => $this->press->getId()]);
        $list->call('add', ['exercise' => $this->squat->getId()]);
        // Folded to one line on top of the day: the total and the most worked muscles.
        self::assertSelectorTextContains('[data-test="day-volume-toggle"]', 'Volume par muscle');
        self::assertSelectorExists('[data-test="day-volume-toggle"][aria-expanded="false"]');
        // Tied: the muscles' order (Muscle::cases()).
        self::assertSelectorTextContains('[data-test="day-volume-summary"]', '6 séries au total : Quadriceps 3, Pectoraux 3');
        self::assertSelectorExists('[data-test="day-volume"] [data-slot="collapsible-content"][hidden]');
        self::assertSelectorTextContains('[data-test="day-volume-chest"]', 'Pectoraux');
        self::assertSelectorTextContains('[data-test="day-volume-chest"] [data-test="day-volume-percent"]', "50\u{A0}%");
        self::assertSelectorTextContains('[data-test="day-volume-chest"] [data-test="day-volume-sets"]', '3 séries');
        self::assertSelectorTextContains('[data-test="day-volume-quadriceps"] [data-test="day-volume-percent"]', "50\u{A0}%");

        // A block counts each of its exercises normally (§5.6).
        [$press, $squat] = $this->exercises($day);
        $list->call('group', ['id' => $press->getId(), 'with' => $squat->getId(), 'technique' => SetTechnique::Superset->value]);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[data-test="day-volume-total"]', '6 séries au total');

        // A prescription saved in the panel: the list re-renders (exercise:saved), the recap with it, the most worked first.
        $this->panel($press)->submitForm(['prescription' => ['sets' => '5']], 'save');
        self::assertResponseIsSuccessful();
        $list = $this->list($day);
        $list->emit('exercise:saved');
        self::assertSelectorTextContains('[data-test="day-volume-total"]', '8 séries au total');
        self::assertSelectorTextContains('[data-test="day-volume-chest"] [data-test="day-volume-percent"]', "63\u{A0}%");
        self::assertSelectorTextContains('[data-test="day-volume-quadriceps"] [data-test="day-volume-percent"]', "38\u{A0}%");
        self::assertSelectorExists('[data-test="day-volume-chest"] + [data-test="day-volume-quadriceps"]');

        // Unfolded, it stays so while the day changes.
        $list->call('toggleVolume');
        self::assertSelectorExists('[data-test="day-volume-toggle"][aria-expanded="true"]');
        self::assertSelectorNotExists('[data-test="day-volume"] [data-slot="collapsible-content"][hidden]');

        // Removed: gone from the recap.
        $list->call('remove', ['id' => $squat->getId()]);
        self::assertSelectorExists('[data-test="day-volume-toggle"][aria-expanded="true"]');
        self::assertSelectorNotExists('[data-test="day-volume-quadriceps"]');
        self::assertSelectorTextContains('[data-test="day-volume-chest"] [data-test="day-volume-percent"]', "100\u{A0}%");
    }

    public function testTheAthleteSeesTheVolumePerMuscleOfTheirProgram(): void
    {
        $day = $this->createDay($this->athlete, $this->coach);
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $day->addExercise($em->find(Exercise::class, $this->press->getId()) ?? self::fail('No press.'))->getPrescription()->setSets(4);
        $day->addExercise($em->find(Exercise::class, $this->curl->getId()) ?? self::fail('No curl.'))->getPrescription()->setSets(3);
        $em->flush();

        // A2 · "My program", read-only.
        $this->client->loginUser($this->athlete);
        $this->client->request('GET', '/programs/'.$day->getWeek()->getProgram()->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[data-test="day-volume-total"]', '7 séries au total');
        self::assertSelectorTextContains('[data-test="day-volume-chest"] [data-test="day-volume-percent"]', "57\u{A0}%");
        self::assertSelectorTextContains('[data-test="day-volume-biceps"] [data-test="day-volume-sets"]', '3 séries');
        self::assertSelectorTextContains('[data-test="day-volume-biceps"] [data-test="day-volume-percent"]', "43\u{A0}%");

        // Read-only, the athlete unfolds and folds it too.
        $view = $this->createLiveComponent('ProgramDayExercises', ['day' => $this->reload($day)], $this->client);
        $this->client->catchExceptions(true);
        $view->call('toggleVolume');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('[data-test="day-volume-toggle"][aria-expanded="true"][data-live-action-param="toggleVolume"]');
        $view->call('toggleVolume');
        self::assertSelectorExists('[data-test="day-volume-toggle"][aria-expanded="false"]');
    }

    private function createDay(User $athlete, User $author): ProgramDay
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $program = new Program($em->find(User::class, $athlete->getId()) ?? $athlete, $em->find(User::class, $author->getId()) ?? $author, 'Program', new \DateTimeImmutable('today'));
        // Published: the athlete only sees published weeks; its author still edits it.
        $day = $program->addWeek()->publish()->addDay('Upper');
        $em->persist($program);
        $em->flush();

        return $day;
    }

    private function list(ProgramDay $day): TestLiveComponent
    {
        $component = $this->createLiveComponent('ProgramDayExercises', ['day' => $this->reload($day), 'editMode' => true], $this->client);
        $this->client->catchExceptions(true);

        return $component;
    }

    private function days(ProgramDay $day): TestLiveComponent
    {
        $component = $this->createLiveComponent('ProgramDays', ['week' => $this->reload($day)->getWeek(), 'editMode' => true], $this->client);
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
     * @return list<?int>
     */
    private function groupKeys(ProgramDay $day): array
    {
        return array_map(static fn (ProgramExercise $e): ?int => $e->getPrescription()->getGroupKey(), $this->exercises($day));
    }

    /**
     * @return list<string>
     */
    private function letters(ProgramDay $day): array
    {
        return array_map(static fn (ProgramExercise $e): string => $e->getLetter(), $this->exercises($day));
    }
}
