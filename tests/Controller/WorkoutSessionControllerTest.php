<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Exercise;
use App\Entity\Program;
use App\Entity\ProgramDay;
use App\Entity\ProgramExercise;
use App\Entity\SessionExercise;
use App\Entity\SetDrop;
use App\Entity\User;
use App\Entity\WorkoutSession;
use App\Enum\Muscle;
use App\Enum\SetTechnique;
use App\Enum\SetType;
use App\Enum\WeightUnit;
use App\Enum\WorkoutSessionStatus;
use App\Repository\WorkoutSessionRepository;
use App\Service\RestTimerManager;
use App\Service\RpeRequirement;
use App\Tests\Support\CreatesCoachAthleteLinks;
use App\Tests\Support\CreatesExercises;
use App\Tests\Support\CreatesFrenchClient;
use App\Tests\Support\CreatesUsers;
use App\ValueObject\Load;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Symfony\UX\LiveComponent\Test\TestLiveComponent;

/**
 * A4 · Launching the day's session and logging its sets one by one (#21), then A5 · ending it and giving
 * how it felt on its summary (#25), through HTTP the way the browser does: the launch form, the session
 * page, its Live Components (WorkoutPlayer, SessionExerciseCard, SetLogForm, SessionFeedbackForm) through
 * their own requests, the end-of-session form.
 */
final class WorkoutSessionControllerTest extends WebTestCase
{
    use CreatesCoachAthleteLinks;
    use CreatesExercises;
    use CreatesFrenchClient;
    use CreatesUsers;
    use InteractsWithLiveComponents;

    private KernelBrowser $client;
    private User $coach;
    private User $athlete;
    private User $otherCoach;
    private ProgramDay $day;
    private ?string $startToken = null;

    protected function setUp(): void
    {
        $this->client = self::createFrenchClient();
        // Deleting the users (on re-creation) deletes their programs, sessions and the coach's exercises.
        $this->coach = self::createUser('coach@workout-session.test', [User::ROLE_COACH]);
        $this->athlete = self::createUser('athlete@workout-session.test', [User::ROLE_ATHLETE]);
        $this->otherCoach = self::createUser('other-coach@workout-session.test', [User::ROLE_COACH]);
        self::createActiveLink($this->coach, $this->athlete);
        $this->day = $this->createDay(
            self::createExercise($this->coach, 'Chest Press', Muscle::Chest, 'Développé machine'),
            self::createExercise($this->coach, 'Squat', Muscle::Quadriceps),
            self::createExercise($this->coach, 'Curl', Muscle::Biceps),
        );
    }

    public function testTheAthleteLaunchesTheDayAndSeesItsFirstBlock(): void
    {
        $this->client->loginUser($this->athlete);
        $crawler = $this->client->request('GET', '/');
        self::assertSelectorTextContains(\sprintf('[data-test="workout-day-%d"]', $this->day->getId()), 'Haut du corps');

        $this->client->submit($crawler->filter(\sprintf('[data-test="workout-day-%d"] form', $this->day->getId()))->form());
        $session = $this->sessionInProgress();
        self::assertResponseRedirects(\sprintf('/sessions/%d/check-in', $session->getId()), 303);
        self::assertSame(1, $session->getProgramWeekNumber());
        self::assertCount(3, $session->getExercises());

        // The check-in (A3) comes first: skipped here.
        $crawler = $this->client->followRedirect();
        $this->client->click($crawler->filter('a[data-test="wellness-skip"]')->link());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[data-test="workout-progress"]', 'Bloc 1/3');
        self::assertSelectorExists('[data-controller~="wake-lock"]');
        // Played full screen: the day's name shows once, in the page's heading, and moving on is pinned to the bottom.
        self::assertSelectorExists('[data-slot="sidebar-inset"] [data-focus-mode]');
        self::assertSelectorTextContains('h1[data-test="workout-day"]', 'Haut du corps');
        self::assertSelectorExists('.sticky.bottom-0 nav [data-test="workout-next"]');
        $card = \sprintf('[data-test="session-exercise-%d"]', $session->getExercises()[0]->getId());
        self::assertSelectorTextContains($card.' [data-test="exercise-letter"]', 'A');
        self::assertSelectorTextContains($card.' [data-test="exercise-name"]', 'Développé machine');
        self::assertSelectorTextContains($card.' [data-test="exercise-muscle"]', 'Pectoraux');
        self::assertSelectorTextContains($card.' [data-test="exercise-technique"]', 'Top set');
        self::assertSelectorTextContains($card.' [data-test="exercise-muscle"]', 'Pectoraux, Top set', 'Grey text under the name, joined by a comma.');
        self::assertSelectorNotExists($card.' [data-test="exercise-muscle"] [data-slot="badge"]');
        self::assertSelectorTextContains($card.' [data-test="exercise-warmup"]', '2-3');
        self::assertSelectorTextContains($card.' [data-test="exercise-sets-reps"]', '3 × 6–8');
        self::assertSelectorTextContains($card.' [data-test="exercise-tempo"]', '3-1-1');
        self::assertSelectorTextContains($card.' [data-test="exercise-rest"]', '2 min');
        self::assertSelectorTextContains($card.' [data-test="exercise-target-rpe"]', '8,5');
        self::assertSelectorTextSame($card.' [data-test="exercise-percent-rm"]', "75\u{A0}%");
        self::assertSelectorTextContains($card.' [data-test="exercise-coach-notes"]', 'Siège = 3');
        // Its warm-up "2-3": the two expected are asked for, the third is up to the athlete.
        self::assertSelectorExists($card.' [data-test="set-warmup-2"] input[data-test="set-reps"]');
        self::assertSelectorNotExists($card.' [data-test="set-warmup-3"]');
        self::assertSelectorNotExists($card.' [data-test^="set-remove-warmup-"]');
        // Three work rows (the prescribed sets), numeric keyboards.
        self::assertSelectorExists($card.' [data-test="set-work-3"]');
        self::assertSelectorNotExists($card.' [data-test="set-work-4"]');
        self::assertSelectorExists($card.' [data-test="set-work-1"] input[data-test="set-load"][inputmode="decimal"]');
        self::assertSelectorExists($card.' [data-test="set-work-1"] input[data-test="set-reps"][inputmode="numeric"][placeholder="6–8"]');
    }

    public function testASetIsSavedAsSoonAsItIsValidatedWithADecimalCommaOrALabel(): void
    {
        $this->client->loginUser($this->athlete);
        $press = $this->start()->getExercises()[0];

        $row = $this->setRow($press, SetType::Work, 1);
        $row->submitForm([$this->formName($press, SetType::Work, 1) => ['reps' => '8', 'load' => '82,5', 'rpe' => '8,5']], 'save');
        self::assertResponseIsSuccessful();
        $set = $this->reloadExercise($press)->getSetLog(SetType::Work, 1) ?? self::fail('The set was not stored.');
        self::assertSame([8, '82.5', WeightUnit::Kg, '8.5'], [$set->getReps(), $set->getLoad()?->value, $set->getLoad()?->unit, $set->getRpe()]);
        // Locked once validated: its values, no field, an "Edit" button.
        self::assertSelectorNotExists('[data-test="set-work-1"] input');
        self::assertSelectorTextContains('[data-test="set-work-1"] [data-test="set-load"]', '82,5 kg');
        self::assertSelectorExists('[data-test="set-work-1"] [data-test="set-edit"][aria-label="Modifier la série 1"]');
        self::assertSelectorTextSame('[data-test="set-work-1"] [data-test="set-saved"]', 'Série 1 enregistrée');
        // "Edit" opens the fields, shown back as typed, in French.
        $row->call('edit');
        self::assertSelectorExists('input[data-test="set-load"][value="82,5"]');

        $row2 = $this->setRow($press, SetType::Work, 2);
        $row2->submitForm([$this->formName($press, SetType::Work, 2) => ['reps' => '12', 'load' => 'PDC', 'rpe' => '9']], 'save');
        $set = $this->reloadExercise($press)->getSetLog(SetType::Work, 2) ?? self::fail('The set was not stored.');
        self::assertSame(['PDC', null], [$set->getLoadLabel(), $set->getLoad()]);
        $row2->call('edit');
        self::assertSelectorExists('input[data-test="set-load"][inputmode="text"][value="PDC"]');

        // Corrected the same way, then locked again.
        $row = $this->setRow($press, SetType::Work, 1);
        $row->call('edit');
        $row->submitForm([$this->formName($press, SetType::Work, 1) => ['reps' => '7', 'load' => '80', 'rpe' => '9']], 'save');
        self::assertSame(7, $this->reloadExercise($press)->getSetLog(SetType::Work, 1)?->getReps());
        self::assertSelectorNotExists('[data-test="set-work-1"] input');
        self::assertCount(2, $this->reloadExercise($press)->getSetLogs(SetType::Work));
    }

    public function testAWorkSetIsSavedWithoutAnRpeAndItsRestIsOffered(): void
    {
        $this->client->loginUser($this->athlete);
        $session = $this->start();
        $press = $session->getExercises()[0];

        // The coach's target stays in sight, in the empty field.
        $row = $this->setRow($press, SetType::Work, 1);
        $row->render();
        self::assertSelectorExists('[data-test="set-work-1"] input[data-test="set-rpe"][placeholder="8,5"]:not([required])');
        self::assertSelectorTextSame(\sprintf('label[for="%s_rpe"]', $this->formName($press, SetType::Work, 1)), 'RPE');
        $row->submitForm([$this->formName($press, SetType::Work, 1) => ['reps' => '8', 'load' => '80', 'rpe' => '']], 'save');
        self::assertResponseIsSuccessful();
        $set = $this->reloadExercise($press)->getSetLog(SetType::Work, 1) ?? self::fail('The set was not stored.');
        self::assertSame([8, null], [$set->getReps(), $set->getRpe()]);
        self::assertNotNull(self::getContainer()->get(RestTimerManager::class)->current($this->reloadSession($session))->offered, 'Its rest is offered, as after any work set.');

        // Typed, it is still checked.
        try {
            $this->setRow($press, SetType::Work, 2)->submitForm([$this->formName($press, SetType::Work, 2) => ['reps' => '8', 'load' => '80', 'rpe' => '8,3']], 'save');
        } catch (\Throwable) {
            // submitForm() throws on the 422 of an invalid form when exceptions are not caught.
        }
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[data-test="set-errors"]', 'Le RPE va de 1 à 10, par pas de 0,5.');
        self::assertNull($this->reloadExercise($press)->getSetLog(SetType::Work, 2));
    }

    public function testTheDropsOfADropSetAreAddedCorrectedAndRemoved(): void
    {
        $this->prescribeDropSet();
        $this->client->loginUser($this->athlete);
        $session = $this->start();
        [$press, $squat] = $session->getExercises();
        $name = $this->formName($press, SetType::Work, 1);

        $this->setRow($squat, SetType::Work, 1)->render();
        self::assertSelectorNotExists('[data-test="set-add-drop"]', 'Not prescribed as a drop set.');
        $this->setRow($press, SetType::Warmup, 1)->render();
        self::assertSelectorNotExists('[data-test="set-add-drop"]', 'Nor on a warm-up.');

        // A first row is open; one more, the first removed: the other keeps its values. Nothing is stored before "Validate".
        $row = $this->setRow($press, SetType::Work, 1);
        $row->render();
        self::assertSelectorExists('[data-test="set-drop-1"][aria-label="Drop 1 de la série 1"]');
        self::assertSelectorNotExists('[data-test="set-drop-2"]');
        $row->call('addDrop');
        self::assertSelectorExists('[data-test="set-drop-2"]');
        self::assertSelectorExists('[data-test="set-add-drop"][data-focus-after-render]');
        $row->set($name.'.drops.1.reps', '5')->set($name.'.drops.1.load', '30');
        $row->call('removeDrop', ['index' => 0]);
        self::assertSelectorExists('[data-test="set-drop-1"] input[data-test="set-drop-reps"][value="5"]');
        self::assertSelectorNotExists('[data-test="set-drop-2"]');
        self::assertNull($this->reloadExercise($press)->getSetLog(SetType::Work, 1));

        // An invalid drop is reported under its own row, and nothing is stored.
        $row->set($name.'.reps', '14')->set($name.'.load', '40')->set($name.'.rpe', '10')->set($name.'.drops.1.reps', '');
        $row->call('save');
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[data-test="set-drop-1"] [data-test="set-drop-errors"]', 'Indiquez');
        self::assertSelectorNotExists('[data-test="set-errors"]');
        // Another row doesn't hide that error, and shows none of its own.
        $row->call('addDrop');
        self::assertSelectorExists('[data-test="set-drop-1"] [data-test="set-drop-errors"]');
        self::assertSelectorNotExists('[data-test="set-drop-2"] [data-test="set-drop-errors"]');

        $row->set($name.'.drops.1.reps', '5')->set($name.'.drops.1.load', '32,5')->set($name.'.drops.1.rpe', '9,5')->set($name.'.drops.2.reps', '8')->set($name.'.drops.2.load', 'PDC');
        $row->call('save');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[data-test="set-drop-1"]', '32,5 kg');
        self::assertSelectorTextSame('[data-test="set-drop-1"] [data-test="set-drop-rpe"]', '9,5');
        self::assertSelectorTextContains('[data-test="set-drop-2"]', 'PDC');
        self::assertCount(1, $this->reloadExercise($press)->getSetLogs(SetType::Work));
        self::assertNotNull(self::getContainer()->get(RestTimerManager::class)->current($this->reloadSession($session))->offered, 'One rest, after the whole set.');

        // Corrected on a fresh page: one more row shows no error while empty, a drop is removed, then all of them.
        $row = $this->setRow($press, SetType::Work, 1);
        $row->call('edit');
        self::assertSelectorExists('[data-test="set-drop-1"] input[data-test="set-drop-load"][value="32,5"]');
        self::assertSelectorExists('[data-test="set-drop-1"] input[data-test="set-drop-rpe"][value="9,5"]');
        self::assertSelectorExists('[data-test="set-drop-2"] input[data-test="set-drop-load"][inputmode="text"][value="PDC"]');
        self::assertSelectorTextContains('[data-test="set-remove"]', 'Supprimer la série');
        $row->call('removeDrop', ['index' => 0]);
        $row->call('save');
        self::assertSame(['PDC'], array_map(static fn (SetDrop $drop): ?string => $drop->getLoadLabel(), $this->reloadExercise($press)->getSetLog(SetType::Work, 1)?->getDrops() ?? []));
        $row->call('edit');
        $row->call('addDrop');
        self::assertSelectorExists('[data-test="set-drop-2"]');
        self::assertSelectorNotExists('[data-test="set-drop-errors"]');
        $row->call('removeDrop', ['index' => 1]);
        $row->call('removeDrop', ['index' => 0]);
        $row->call('save');
        self::assertSame([], $this->reloadExercise($press)->getSetLog(SetType::Work, 1)?->getDrops(), 'A drop set without a drop stays valid.');
    }

    public function testADropLeftEmptyIsNoneAndAFilledOneNeedsItsRpeWhenItIsRequired(): void
    {
        $this->prescribeDropSet();
        $this->requireRpe(true);
        $this->client->loginUser($this->athlete);
        $press = $this->start()->getExercises()[0];
        $row = $this->setRow($press, SetType::Work, 1);
        $name = $this->formName($press, SetType::Work, 1);
        $row->set($name.'.reps', '14')->set($name.'.load', '40')->set($name.'.rpe', '10');
        $row->call('save');
        self::assertResponseIsSuccessful();
        self::assertSame([], $this->reloadExercise($press)->getSetLog(SetType::Work, 1)?->getDrops());
        $row->call('edit');
        self::assertSelectorNotExists('[data-test="set-drop-1"]', 'Reopened as stored.');
        self::assertSelectorExists('input[data-test="set-load"][value="40"]');
        self::assertSelectorExists('input[data-test="set-rpe"][value="10"]');

        $row = $this->setRow($press, SetType::Work, 2);
        $name = $this->formName($press, SetType::Work, 2);
        foreach (['reps' => '14', 'load' => '40', 'rpe' => '10', 'drops.0.reps' => '5', 'drops.0.load' => '30'] as $field => $value) {
            $row->set($name.'.'.$field, $value);
        }
        $row->call('save');
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[data-test="set-drop-errors"]', 'Indiquez le RPE du drop');
        self::assertSelectorNotExists('[data-test="set-errors"]');
        $row->set($name.'.drops.0.rpe', '9');
        $row->call('save');
        self::assertSame(['9.0'], array_map(static fn (SetDrop $drop): ?string => $drop->getRpe(), $this->reloadExercise($press)->getSetLog(SetType::Work, 2)?->getDrops() ?? []));
    }

    public function testATimedDropSetKeepsItsTimeAndItsDrops(): void
    {
        $this->prescribeDropSet(timed: true);
        $this->client->loginUser($this->athlete);
        $press = $this->start()->getExercises()[0];
        $name = $this->formName($press, SetType::Work, 1);
        $row = $this->setRow($press, SetType::Work, 1);
        foreach (['reps' => '12', 'load' => '40', 'minutes' => '1', 'seconds' => '5', 'drops.0.reps' => '6', 'drops.0.load' => '30'] as $field => $value) {
            $row->set($name.'.'.$field, $value);
        }
        $row->call('save');

        $set = $this->reloadExercise($press)->getSetLog(SetType::Work, 1);
        self::assertSame(65, $set?->getDurationSeconds());
        self::assertSame([6], array_map(static fn (SetDrop $drop): int => $drop->getReps(), $set->getDrops()));
        self::assertSelectorExists('[data-test="set-time"]');
        self::assertSelectorExists('[data-test="set-drop-1"]');
    }

    public function testDropsAreShownWithTheirSetWhereverItIsReadBack(): void
    {
        $this->prescribeDropSet();
        $session = $this->completedSession('-3 days', [[12, '40', '9'], [14, '40', '10']]);
        $session->getExercises()[0]->getSetLog(SetType::Work, 2)?->recordDrops([['reps' => 5, 'load' => Load::fromInput('30', WeightUnit::Kg), 'loadLabel' => null, 'rpe' => '9.5'], ['reps' => 8, 'load' => null, 'loadLabel' => 'PDC', 'rpe' => null]]);
        self::getContainer()->get(EntityManagerInterface::class)->flush();
        $recap = \sprintf('/sessions/%d/recap', $session->getId());

        $this->client->loginUser($this->athlete);
        $crawler = $this->client->request('GET', $recap);
        self::assertSame(['12 × 40 kg (RPE 9)', '14 × 40 kg (RPE 10), drop 5 × 30 kg (RPE 9,5), drop 8 × PDC'], $crawler->filter('[data-test="workout-recap-set"]')->each(static fn (Crawler $set): string => $set->text()));
        self::assertSelectorTextSame('[data-test="workout-recap-sets"]', '2');
        $this->client->request('GET', '/progress?exercise='.$session->getExercises()[0]->getExercise()->getId());
        self::assertSelectorTextContains('[data-test="progress-session-sets"]', '14 × 40 kg, drop 5 × 30 kg, drop 8 × PDC');
        $this->card($this->start()->getExercises()[0])->render();
        self::assertSelectorTextContains('[data-test="exercise-previous-sets"] [data-test="set-2-drop-1"]', '30 kg');
        self::assertSelectorTextContains('[data-test="exercise-previous-sets"] [data-test="set-2-drop-1"]', '9,5');
        self::assertSelectorTextContains('[data-test="exercise-previous-sets"] [data-test="set-2-drop-2"]', 'PDC');

        $this->client->loginUser($this->coach);
        $this->client->request('GET', $recap);
        self::assertSelectorTextContains('[data-test="workout-review-set-2"] + [data-test="set-2-drop-1"]', '30 kg');
        self::assertSelectorTextContains('[data-test="workout-review-set-2"] + [data-test="set-2-drop-1"]', '9,5');
        self::assertSelectorTextContains('[data-test="workout-review-set-2"] ~ [data-test="set-2-drop-2"]', 'Non renseigné');
        self::assertSelectorTextSame('[data-test="workout-review-sets"]', '2');
        self::assertSelectorTextSame('[data-test="workout-review-reps"]', '26');
    }

    public function testAWorkSetNeedsItsRpeOnceTheCoachRequiresItButNotAWarmUp(): void
    {
        $this->client->loginUser($this->athlete);
        $press = $this->start()->getExercises()[0];
        $this->setRow($press, SetType::Work, 1)->submitForm([$this->formName($press, SetType::Work, 1) => ['reps' => '8', 'load' => '80', 'rpe' => '']], 'save');
        // The row is on screen when the coach changes their mind: what counts is the choice at the time of the save.
        $row = $this->setRow($press, SetType::Work, 2);
        $this->requireRpe(true);

        try {
            $row->submitForm([$this->formName($press, SetType::Work, 2) => ['reps' => '8', 'load' => '80', 'rpe' => '']], 'save');
        } catch (\Throwable) {
            // submitForm() throws on the 422 of an invalid form when exceptions are not caught.
        }
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[data-test="set-errors"]', 'Indiquez le RPE de la série');
        self::assertSelectorExists('input[data-test="set-rpe"][required]');
        $stored = $this->reloadExercise($press);
        self::assertNull($stored->getSetLog(SetType::Work, 2));
        self::assertNull(($stored->getSetLog(SetType::Work, 1) ?? self::fail('The set logged before is gone.'))->getRpe(), 'A set logged before keeps its missing RPE.');

        $this->setRow($press, SetType::Work, 2)->submitForm([$this->formName($press, SetType::Work, 2) => ['reps' => '8', 'load' => '80', 'rpe' => '8']], 'save');
        self::assertNotNull($this->reloadExercise($press)->getSetLog(SetType::Work, 2));

        $this->setRow($press, SetType::Warmup, 1)->submitForm([$this->formName($press, SetType::Warmup, 1) => ['reps' => '12', 'load' => '40', 'rpe' => '']], 'save');
        self::assertResponseIsSuccessful();
        self::assertNotNull($this->reloadExercise($press)->getSetLog(SetType::Warmup, 1));

        $this->requireRpe(false);
        $this->setRow($press, SetType::Work, 3)->submitForm([$this->formName($press, SetType::Work, 3) => ['reps' => '8', 'load' => '80', 'rpe' => '']], 'save');
        self::assertNotNull($this->reloadExercise($press)->getSetLog(SetType::Work, 3));
    }

    public function testAnInvalidSetIsReportedAndNotStored(): void
    {
        $this->client->loginUser($this->athlete);
        $press = $this->start()->getExercises()[0];

        try {
            $this->setRow($press, SetType::Work, 1)->submitForm([$this->formName($press, SetType::Work, 1) => ['reps' => '8', 'load' => '-5', 'rpe' => '']], 'save');
        } catch (\Throwable) {
            // submitForm() throws on the 422 of an invalid form when exceptions are not caught.
        }
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[data-test="set-work-1"]', 'La charge est un nombre positif');
        self::assertNull($this->reloadExercise($press)->getSetLog(SetType::Work, 1));

        // No load at all (nor a label such as "PDC"): refused too, on a warm-up set as well.
        foreach ([SetType::Work, SetType::Warmup] as $type) {
            try {
                $this->setRow($press, $type, 1)->submitForm([$this->formName($press, $type, 1) => ['reps' => '8', 'load' => '  ', 'rpe' => '8']], 'save');
            } catch (\Throwable) {
            }
            self::assertResponseStatusCodeSame(422);
            self::assertSelectorTextContains('[data-test="set-errors"]', 'Indiquez la charge');
            self::assertNull($this->reloadExercise($press)->getSetLog($type, 1));
        }
    }

    public function testWarmupsAndSetsAreAddedAnExerciseSkippedAndANoteLeft(): void
    {
        $this->client->loginUser($this->athlete);
        $press = $this->start()->getExercises()[0];

        $card = $this->card($press);
        $card->call('addWarmup');
        self::assertSelectorExists('[data-test="set-warmup-3"]');
        $card->call('addSet');
        self::assertSelectorExists('[data-test="set-work-4"]');

        $this->setRow($press, SetType::Warmup, 1)->submitForm([$this->formName($press, SetType::Warmup, 1) => ['reps' => '12', 'load' => '40', 'rpe' => '']], 'save');
        self::assertResponseIsSuccessful();
        self::assertSame(12, $this->reloadExercise($press)->getSetLog(SetType::Warmup, 1)?->getReps(), 'No RPE needed on a warm-up set.');
        // Its French labels agree with "échauffement".
        self::assertSelectorTextSame('[data-test="set-warmup-1"] [data-test="set-saved"]', 'Échauffement 1 enregistré');
        self::assertSelectorExists('[data-test="set-warmup-1"] [data-test="set-edit"][aria-label="Modifier l\'échauffement 1"]');
        $this->setRow($press, SetType::Work, 4)->submitForm([$this->formName($press, SetType::Work, 4) => ['reps' => '8', 'load' => '60', 'rpe' => '8']], 'save');

        // A logged added row is counted once: the next one added is the next number, no phantom row.
        $card = $this->createLiveComponent('SessionExerciseCard', ['exercise' => $this->reloadExercise($press), 'warmupRows' => 3, 'workRows' => 4], $this->client);
        $this->client->catchExceptions(true);
        $card->call('addWarmup');
        self::assertSelectorExists('[data-test="set-warmup-4"]');
        self::assertSelectorNotExists('[data-test="set-warmup-5"]');
        self::assertSelectorExists('[data-test="set-work-4"]');
        self::assertSelectorNotExists('[data-test="set-work-5"]');

        $card = $this->card($press);
        $card->call('skip');
        self::assertTrue($this->reloadExercise($press)->isSkipped());
        self::assertSelectorExists('[data-test="exercise-skipped"]');
        // Each button takes the other's place, and its focus.
        self::assertSelectorExists('[data-test="exercise-unskip"][data-focus-after-render]');
        $card->call('unskip');
        self::assertFalse($this->reloadExercise($press)->isSkipped());
        self::assertSelectorExists('[data-test="exercise-skip"][data-focus-after-render]');

        // Logging a set on a skipped exercise un-skips it, and tells its card.
        $this->card($press)->call('skip');
        $row = $this->setRow($press, SetType::Work, 1);
        $row->submitForm([$this->formName($press, SetType::Work, 1) => ['reps' => '8', 'load' => '80', 'rpe' => '8']], 'save');
        self::assertFalse($this->reloadExercise($press)->isSkipped());
        $this->assertComponentEmitEvent($row, 'exercise:skip-changed');

        $card = $this->card($press);
        $card->set('note', '  Siège trop bas  ');
        $card->call('saveNote');
        self::assertSame('Siège trop bas', $this->reloadExercise($press)->getAthleteNote());
        $card->set('note', str_repeat('a', SessionExercise::NOTE_MAX_LENGTH + 100));
        $card->call('saveNote');
        $capped = $this->reloadExercise($press);
        self::assertSame(SessionExercise::NOTE_MAX_LENGTH, mb_strlen((string) $capped->getAthleteNote()), 'Capped on the server.');
    }

    public function testAGroupedBlockIsEnteredRoundByRound(): void
    {
        $this->groupSquatAndCurl();
        $this->client->loginUser($this->athlete);
        $session = $this->start();
        [, $squat, $curl] = $session->getExercises();

        // An exercise alone keeps its sets on its card.
        $crawler = $this->client->request('GET', '/sessions/'.$session->getId());
        self::assertCount(0, $crawler->filter('[data-test="session-rounds"]'));

        $this->player($session)->call('next');
        $crawler = $this->client->request('GET', '/sessions/'.$session->getId());
        self::assertSelectorTextContains('[data-test="workout-progress"]', 'Bloc 2/2');
        // One compact card per exercise, without its work sets.
        self::assertCount(2, $crawler->filter('[data-test^="session-exercise-"]'));
        self::assertCount(0, $crawler->filter('[data-test^="session-exercise-"] [data-test^="set-work-"]'));
        self::assertSame('Superset', $crawler->filter('[data-test="exercise-technique"]')->first()->text());
        // B S1, C S1, B S2, C S2, then B alone: C only has two sets.
        self::assertSame(
            ['Tour 1' => ['B Squat', 'C Curl'], 'Tour 2' => ['B Squat', 'C Curl'], 'Tour 3' => ['B Squat'], 'Tour 4' => ['B Squat']],
            $this->rounds($crawler),
        );
        self::assertCount(1, $crawler->filter('[data-test="round-step-2-4"] [data-test="set-work-4"]'));
        // The rest after each exercise: none after the squat, a minute after the curl.
        self::assertSame(
            ['Enchaîner avec C', 'Repos : 1 min', 'Enchaîner avec C', 'Repos : 1 min'],
            $crawler->filter('[data-test="round-step-transition"]')->each(static fn (Crawler $text): string => $text->text()),
        );

        // A set of the round is stored on its own exercise.
        $this->setRow($curl, SetType::Work, 1)->submitForm([$this->formName($curl, SetType::Work, 1) => ['reps' => '10', 'load' => '15', 'rpe' => '8']], 'save');
        self::assertSame(10, $this->reloadExercise($curl)->getSetLog(SetType::Work, 1)?->getReps());
        self::assertNull($this->reloadExercise($squat)->getSetLog(SetType::Work, 1));

        // The coach reads the same rounds, without any action.
        $this->client->loginUser($this->coach);
        $view = $this->roundsOf($session)->render()->crawler();
        self::assertCount(4, $view->filter('section'));
        self::assertCount(0, $view->filter('input, button'));
        self::assertSame(403, $this->roundsOf($session)->call('addSet', ['position' => 2])->response()->getStatusCode());
        $this->client->loginUser($this->otherCoach);
        self::assertSame(403, $this->roundsOf($session)->response()->getStatusCode());
    }

    public function testASetIsAddedToOrRemovedFromTheRounds(): void
    {
        $this->groupSquatAndCurl();
        $this->client->loginUser($this->athlete);
        $session = $this->start();
        $curl = $session->getExercises()[2];

        $rounds = $this->roundsOf($session);
        self::assertCount(0, $rounds->render()->crawler()->filter('[data-test^="round-remove-"]'));
        $rounds->call('addSet', ['position' => 3])->call('addSet', ['position' => 3]);
        self::assertSelectorExists('[data-test="round-4"] [data-test="round-step-3-4"]');
        self::assertSelectorExists('[data-test="round-remove-3-4"][aria-label="Supprimer la série 4"]');
        self::assertSelectorNotExists('[data-test="round-remove-3-3"]');
        self::assertSelectorExists('[data-test="round-add-3"][data-focus-after-render]');
        self::assertCount(1, $this->client->getCrawler()->filter('[data-focus-after-render]'));
        // Only the last empty added row goes, the focus following.
        $rounds->call('removeRow', ['position' => 3, 'number' => 2])->call('removeRow', ['position' => 1, 'number' => 3]);
        self::assertSelectorExists('[data-test="round-step-3-4"]');
        $rounds->call('removeRow', ['position' => 3, 'number' => 4]);
        self::assertSelectorNotExists('[data-test="round-step-3-4"]');
        self::assertSelectorExists('[data-test="round-remove-3-3"][data-focus-after-render]');
        $rounds->call('removeRow', ['position' => 3, 'number' => 3]);
        self::assertSelectorNotExists('[data-test="round-step-3-3"]');
        self::assertSelectorExists('[data-test="round-add-3"][data-focus-after-render]');
        // An exercise of another block is not added to.
        $rounds->call('addSet', ['position' => 1]);
        self::assertSelectorNotExists('[data-test^="round-step-1-"]');

        // Logged, the added set is only erased by its own row, which tells the rounds.
        $this->setRow($curl, SetType::Work, 3)->submitForm([$this->formName($curl, SetType::Work, 3) => ['reps' => '10', 'load' => '15', 'rpe' => '8']], 'save');
        $rounds = $this->roundsOf($session, [3 => 3]);
        $rounds->call('removeRow', ['position' => 3, 'number' => 3]);
        self::assertSelectorExists('[data-test="round-step-3-3"]');
        self::assertSelectorNotExists('[data-test="round-remove-3-3"]');
        $row = $this->setRow($curl, SetType::Work, 3);
        $row->call('edit');
        $row->call('remove');
        $this->assertComponentEmitEvent($row, 'set:removed')->withData(['type' => 'work', 'number' => 3, 'position' => 3]);
        $this->roundsOf($session, [3 => 3])->call('onSetRemoved', ['type' => 'work', 'number' => 3, 'position' => 3]);
        self::assertSelectorNotExists('[data-test="round-step-3-3"]');
    }

    public function testAPrescribedWarmUpIsAskedForOnTheCardOfAGroupedExercise(): void
    {
        $this->groupSquatAndCurl();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $this->reloadDay()->getOrderedExercises()[1]->getPrescription()->setWarmup('1-2');
        $em->flush();
        $this->client->loginUser($this->athlete);

        $rows = $this->groupedCard($this->start()->getExercises()[1])->render()->crawler()->filter('[data-test^="set-w"]');
        self::assertSame(['set-warmup-1'], $rows->extract(['data-test']), 'The work sets are in the rounds.');
    }

    public function testASkippedExerciseLeavesTheRoundsAndItsWarmupStaysOnItsCard(): void
    {
        $this->groupSquatAndCurl();
        $this->client->loginUser($this->athlete);
        $session = $this->start();
        $squat = $session->getExercises()[1];

        $card = $this->groupedCard($squat);
        self::assertCount(1, $card->render()->crawler()->filter('[role="menuitem"][data-test="exercise-skip"]'));
        $card->call('addWarmup');
        self::assertSelectorExists('[data-test="set-warmup-1"]');
        self::assertSelectorNotExists('[data-test^="set-work-"]');
        self::assertSelectorExists('[data-test="exercise-menu"][data-focus-after-render]', 'Added from the menu, whose button takes the focus.');
        $card->call('removeRow', ['type' => 'warmup', 'number' => 1]);
        self::assertSelectorExists('[data-test="exercise-menu"][data-focus-after-render]');

        $card->call('skip');
        $this->assertComponentEmitEvent($card, 'exercise:skip-changed');
        self::assertSelectorExists('[data-test="exercise-unskip"]');
        $rounds = $this->roundsOf($session);
        self::assertSame(['Tour 1' => ['C Curl'], 'Tour 2' => ['C Curl']], $this->rounds($rounds->render()->crawler()));
        self::assertCount(0, $rounds->render()->crawler()->filter('[data-test="round-add-2"]'));

        $this->groupedCard($session->getExercises()[2])->call('skip');
        self::assertSame('Tous les exercices de ce bloc sont ignorés.', $this->roundsOf($session)->render()->crawler()->filter('[data-test="rounds-empty"]')->text());

        $this->groupedCard($squat)->call('unskip');
        self::assertCount(4, $this->rounds($this->roundsOf($session)->render()->crawler()));
    }

    public function testTheVideoAndInstructionsOpenInADrawerThePlayerOnlyOnceOpened(): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        [$press, $squat, $curl] = array_map(
            static fn (ProgramExercise $exercise): Exercise => $exercise->getExercise(),
            $this->reloadDay()->getExercises()->toArray(),
        );
        $press->setYoutubeUrl('https://youtu.be/dQw4w9WgXcQ')->setInstructionsFr('Omoplates serrées.')->setInstructionsEn('Shoulder blades back.');
        $curl->setInstructionsEn('Elbows still.');
        $em->flush();

        $this->client->loginUser($this->athlete);
        $session = $this->start();
        $crawler = $this->client->request('GET', '/sessions/'.$session->getId());
        $card = \sprintf('[data-test="session-exercise-%d"]', $session->getExercises()[0]->getId());
        self::assertSelectorTextSame($card.' [data-test="exercise-video-open"]', 'Vidéo et consignes');
        self::assertSelectorExists($card.' [data-test="exercise-video-open"][commandfor][aria-haspopup="dialog"]');
        self::assertSelectorExists($card.' dialog[data-test="exercise-video-drawer"]:not([open])');
        // The privacy-friendly player, added by exercise-video once the drawer opens: no <iframe>, nothing from YouTube before.
        self::assertSelectorExists($card.' [data-controller="exercise-video"][data-exercise-video-src-value="https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ"]');
        self::assertCount(0, $crawler->filter('iframe'));
        self::assertStringNotContainsString('youtube.com/', (string) $this->client->getResponse()->getContent(), 'Only the nocookie embed URL, as a value.');
        // The instructions in the user's language.
        self::assertSelectorTextSame($card.' [data-test="exercise-instructions"] p', 'Omoplates serrées.');

        // Instructions in the other language only: shown, no player, the button says so.
        $curlCard = $this->card($session->getExercises()[2])->render()->crawler();
        self::assertSame('Consignes', trim($curlCard->filter('[data-test="exercise-video-open"]')->text()));
        self::assertSame('Elbows still.', $curlCard->filter('[data-test="exercise-instructions"] p')->text());
        self::assertCount(0, $curlCard->filter('[data-test="exercise-video-player"]'));

        // Neither: no menu item, no drawer.
        $squatCard = $this->card($session->getExercises()[1])->render()->crawler();
        self::assertCount(0, $squatCard->filter('[data-test="exercise-video-open"], dialog[data-test="exercise-video-drawer"]'));
    }

    public function testASetAddedOrLoggedByMistakeIsRemoved(): void
    {
        $this->client->loginUser($this->athlete);
        $press = $this->start()->getExercises()[0];

        // An empty added row (past the 3 prescribed sets) offers "Delete", on its card; a prescribed one does not.
        $card = $this->card($press);
        $card->call('addSet');
        $card->call('addSet');
        self::assertSelectorExists('[data-test="set-remove-work-5"][aria-label="Supprimer la série 5"]');
        // A large touch target on the session screen (about 44 px, docs/DESIGN.md).
        self::assertSelectorExists('[data-test="set-remove-work-5"].h-11');
        self::assertSelectorNotExists('[data-test="set-remove-work-4"]');
        self::assertSelectorExists('[data-test="exercise-add-set"][data-focus-after-render]', 'The button pressed, disabled meanwhile, keeps the focus.');
        self::assertCount(1, $this->client->getCrawler()->filter('[data-focus-after-render]'));
        self::assertSelectorNotExists('[data-test="set-work-5"] [data-test="set-remove"]');
        // Removed: the row before it, now the last one, offers "Delete" in the same render.
        $card->call('removeRow', ['type' => 'work', 'number' => 5]);
        self::assertSelectorNotExists('[data-test="set-work-5"]');
        self::assertSelectorExists('[data-test="set-remove-work-4"]');
        // The focus, gone with the button pressed, goes to the next "Delete" up.
        self::assertSelectorExists('[data-test="set-remove-work-4"][data-focus-after-render]');
        self::assertSelectorNotExists('[data-test="exercise-add-set"][data-focus-after-render]');
        // Only the removable row goes: a prescribed one, or a stale number, is ignored.
        $card->call('removeRow', ['type' => 'work', 'number' => 3]);
        $card->call('removeRow', ['type' => 'nope', 'number' => 4]);
        self::assertSelectorExists('[data-test="set-work-4"]');
        $card->call('removeRow', ['type' => 'work', 'number' => 4]);
        self::assertSelectorNotExists('[data-test="set-work-4"]');
        self::assertSelectorExists('[data-test="set-work-3"]');
        self::assertSelectorNotExists('[data-test^="set-remove-"]');
        // None left: the focus goes to "Add a set".
        self::assertSelectorExists('[data-test="exercise-add-set"][data-focus-after-render]');
        // A warm-up row too, past the two prescribed ("2-3"). Its French label agrees with "échauffement".
        $card->call('addWarmup');
        self::assertSelectorExists('[data-test="set-remove-warmup-3"][aria-label="Supprimer l\'échauffement 3"]');
        $card->call('removeRow', ['type' => 'warmup', 'number' => 3]);
        self::assertSelectorNotExists('[data-test="set-warmup-3"]');
        self::assertSelectorExists('[data-test="exercise-add-warmup"][data-focus-after-render]');
        self::assertCount(1, $this->client->getCrawler()->filter('[data-focus-after-render]'));
        $card->call('removeRow', ['type' => 'warmup', 'number' => 2]);
        self::assertSelectorExists('[data-test="set-warmup-2"]');

        // A prescribed row whose logged set is deleted stays, and so does the focus.
        $card = $this->createLiveComponent('SessionExerciseCard', ['exercise' => $this->reloadExercise($press), 'warmupRows' => 2, 'workRows' => 3], $this->client);
        $this->client->catchExceptions(true);
        foreach ([['warmup', 2], ['work', 3]] as [$type, $number]) {
            $card->call('onSetRemoved', ['type' => $type, 'number' => $number]);
            self::assertSelectorExists(\sprintf('[data-test="set-%s-%d"]', $type, $number));
            self::assertSelectorNotExists('[data-focus-after-render]');
        }

        // Logging an added row tells the card, which no longer offers "Delete" under it.
        $card->call('addSet');
        self::assertSelectorExists('[data-test="set-remove-work-4"]');
        $row = $this->setRow($press, SetType::Work, 4);
        $row->submitForm([$this->formName($press, SetType::Work, 4) => ['reps' => '8', 'load' => '60', 'rpe' => '8']], 'save');
        $this->assertComponentEmitEvent($row, 'set:logged');
        $card = $this->createLiveComponent('SessionExerciseCard', ['exercise' => $this->reloadExercise($press), 'workRows' => 4], $this->client);
        $this->client->catchExceptions(true);
        $card->call('refresh');
        self::assertSelectorExists('[data-test="set-work-4"]');
        self::assertSelectorNotExists('[data-test="set-remove-work-4"]');
        // Nor removes it: only "Edit" then "Delete" on the row erases a logged set.
        $card->call('removeRow', ['type' => 'work', 'number' => 4]);
        self::assertNotNull($this->reloadExercise($press)->getSetLog(SetType::Work, 4));
        $row = $this->setRow($press, SetType::Work, 4);
        $row->call('edit');
        $row->call('remove');
        $this->assertComponentEmitEvent($row, 'set:removed')->withData(['type' => 'work', 'number' => 4, 'position' => 1]);
        self::assertNull($this->reloadExercise($press)->getSetLog(SetType::Work, 4));
        // The card hears it and drops the row.
        $card = $this->createLiveComponent('SessionExerciseCard', ['exercise' => $this->reloadExercise($press), 'workRows' => 4], $this->client);
        $this->client->catchExceptions(true);
        // emit() hydrates the component outside a request, without the logged-in user: call its listener.
        $card->call('onSetRemoved', ['type' => 'work', 'number' => 4]);
        self::assertSelectorNotExists('[data-test="set-work-4"]');
        self::assertSelectorExists('[data-test="set-work-3"]');

        // A logged set: "Edit", then "Delete" erases it.
        $row = $this->setRow($press, SetType::Work, 2);
        $row->submitForm([$this->formName($press, SetType::Work, 2) => ['reps' => '8', 'load' => '60', 'rpe' => '8']], 'save');
        self::assertSelectorNotExists('[data-test="set-work-2"] [data-test="set-remove"]');
        // The focus, gone with the button pressed, stays on the row: "Edit" once locked, else its form.
        self::assertSelectorExists('[data-test="set-work-2"] [data-test="set-edit"][data-focus-after-render]');
        $row = $this->setRow($press, SetType::Work, 2);
        $row->call('edit');
        self::assertSelectorExists('[data-test="set-work-2"] [data-test="set-remove"].h-11');
        self::assertSelectorExists('[data-test="set-work-2"] form[tabindex="-1"][data-focus-after-render]');
        $row->call('remove');
        self::assertSelectorExists('[data-test="set-work-2"] form[data-focus-after-render]');
        self::assertNull($this->reloadExercise($press)->getSetLog(SetType::Work, 2));
        // The row stays, emptied: its card moves no focus away from it.
        $this->card($press)->call('onSetRemoved', ['type' => 'work', 'number' => 2]);
        self::assertSelectorNotExists('[data-focus-after-render]');
        self::assertSelectorExists('[data-test="set-work-2"] input[data-test="set-load"][value=""], [data-test="set-work-2"] input[data-test="set-load"]:not([value])');
    }

    public function testACorrectionShowsTheLoadInTheCurrentProfileUnit(): void
    {
        $this->client->loginUser($this->athlete);
        $press = $this->start()->getExercises()[0];
        $this->setRow($press, SetType::Work, 1)->submitForm([$this->formName($press, SetType::Work, 1) => ['reps' => '8', 'load' => '82,5', 'rpe' => '8']], 'save');

        $em = self::getContainer()->get(EntityManagerInterface::class);
        $athlete = $em->find(User::class, $this->athlete->getId()) ?? self::fail('The athlete is gone.');
        $athlete->setWeightUnit(WeightUnit::Lb);
        $em->flush();
        $this->client->loginUser($athlete);

        $this->setRow($press, SetType::Work, 1)->call('edit');
        self::assertSelectorExists('input[data-test="set-load"][value="181,9"]');
    }

    public function testLastSessionIsShownFromTheCardsMenuInTheProfileUnit(): void
    {
        $this->client->loginUser($this->athlete);
        $last = $this->start();
        $press = $last->getExercises()[0];
        $this->setRow($press, SetType::Warmup, 1)->submitForm([$this->formName($press, SetType::Warmup, 1) => ['reps' => '10', 'load' => '40']], 'save');
        $this->setRow($press, SetType::Work, 1)->submitForm([$this->formName($press, SetType::Work, 1) => ['reps' => '8', 'load' => '82,5', 'rpe' => '8,5']], 'save');
        $this->setRow($press, SetType::Work, 2)->submitForm([$this->formName($press, SetType::Work, 2) => ['reps' => '7', 'load' => 'PDC', 'rpe' => '9']], 'save');
        $this->card($press)->set('note', 'Siège trop haut')->call('saveNote');
        // Ended with "Fin de séance", written straight to the database to date it.
        self::getContainer()->get(EntityManagerInterface::class)
            ->createQuery(\sprintf('UPDATE %s s SET s.status = :status, s.finishedAt = :at WHERE s.id = :id', WorkoutSession::class))
            ->setParameter('status', WorkoutSessionStatus::Completed)
            ->setParameter('at', new \DateTimeImmutable('2026-12-13 10:00'))
            ->setParameter('id', $last->getId())
            ->execute();

        $press = $this->start()->getExercises()[0];
        self::assertNotSame($last->getId(), $press->getSession()->getId());
        $crawler = $this->card($press)->render()->crawler();
        // In the card's menu, opening its own drawer; nothing in the fields being typed.
        self::assertSame('Dernière séance', trim($crawler->filter('[data-test="exercise-previous-open"]')->text()));
        self::assertCount(1, $crawler->filter(\sprintf('[data-test="exercise-previous-open"][commandfor="drawer-exercise-previous-%d"]', $press->getId())));
        self::assertCount(1, $crawler->filter('dialog[data-test="exercise-previous-drawer"]:not([open])'));
        self::assertCount(0, $crawler->filter('[data-test="set-work-1"] input[data-test="set-load"][placeholder]'));
        self::assertSame('Développé machine, dimanche 13 décembre 2026', $crawler->filter('[data-test="exercise-previous-date"]')->text());
        // The work sets only, the load in the profile unit or as typed for a label, and the note left.
        self::assertSame(['1', '8', '82,5 kg', '8,5'], $crawler->filter('[data-test="exercise-previous-set-1"] th, [data-test="exercise-previous-set-1"] td')->each(static fn ($cell): string => trim($cell->text())));
        self::assertSame(['2', '7', 'PDC', '9'], $crawler->filter('[data-test="exercise-previous-set-2"] th, [data-test="exercise-previous-set-2"] td')->each(static fn ($cell): string => trim($cell->text())));
        self::assertCount(2, $crawler->filter('[data-test="exercise-previous-sets"] tbody tr'), 'Never the warm-up.');
        self::assertSame('Siège trop haut', $crawler->filter('[data-test="exercise-previous-note"] p')->text());

        // Another exercise, never done: the drawer says so.
        $squat = $this->card($press->getSession()->getExercises()[1])->render()->crawler();
        self::assertSame("Aucune séance terminée avec cet exercice : c'est la première fois.", $squat->filter('[data-test="exercise-previous-empty"]')->text());
        self::assertCount(0, $squat->filter('[data-test="exercise-previous-sets"]'));

        // In the athlete's current unit.
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $athlete = $em->find(User::class, $this->athlete->getId()) ?? self::fail('The athlete is gone.');
        $athlete->setWeightUnit(WeightUnit::Lb);
        $em->flush();
        $this->client->loginUser($athlete);
        $crawler = $this->card($press)->render()->crawler();
        self::assertSame('181,9 lb', trim($crawler->filter('[data-test="exercise-previous-set-1"] td')->eq(1)->text()));

        // The coach reviewing the session: no such menu item, nothing read.
        $this->client->loginUser($this->coach);
        $coachView = $this->card($press)->render()->crawler();
        self::assertCount(0, $coachView->filter('[data-test^="set-warmup-"]'), 'No empty warm-up row: nothing to read.');
        self::assertCount(0, $coachView->filter('[data-test="exercise-previous-open"], [data-test="exercise-previous-drawer"]'));
        $done = $this->card($this->reloadExercise($last->getExercises()[0]))->render()->crawler()->filter('[data-test^="set-warmup-"]');
        self::assertSame(['set-warmup-1'], $done->extract(['data-test']), 'The warm-up done, not the second one asked for and left empty.');
    }

    public function testASessionLeftInProgressOnAnEarlierDayIsAbandonedAtTheNextLaunch(): void
    {
        $this->client->loginUser($this->athlete);
        $this->startToken();
        $old = $this->start();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->createQuery('UPDATE '.WorkoutSession::class.' s SET s.startedAt = :yesterday WHERE s.id = :id')
            ->setParameter('yesterday', new \DateTimeImmutable('-1 day'))
            ->setParameter('id', $old->getId())
            ->execute();

        // Not offered any more: the home page offers the days again.
        $this->client->request('GET', '/');
        self::assertSelectorNotExists('[data-test="workout-resume"]');
        self::assertSelectorExists('[data-test="workout-suggested"]');
        self::assertAnySelectorTextContains('[data-test="today-workout"] p', 'Force, semaine 1');

        $new = $this->start();
        self::assertNotSame($old->getId(), $new->getId());
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertSame(WorkoutSessionStatus::Abandoned, $em->find(WorkoutSession::class, $old->getId())?->getStatus());
    }

    public function testThePausedSessionResumesFromTheHomePageWhereItWas(): void
    {
        $this->client->loginUser($this->athlete);
        $this->startToken();
        $session = $this->start();

        $player = $this->player($session);
        $player->call('next');
        self::assertSelectorTextContains('[data-test="workout-progress"]', 'Bloc 2/3');
        $player->call('next');
        $player->call('previous');

        // "Pause" leads home: the session is still in progress, offered to resume.
        $this->client->request('GET', '/sessions/'.$session->getId());
        self::assertSelectorExists('a[data-test="workout-pause"][href="/"]');
        $crawler = $this->client->request('GET', '/');
        self::assertSelectorNotExists('[data-test="workout-start"]');
        $this->client->click($crawler->filter('[data-test="workout-resume"]')->link());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[data-test="workout-progress"]', 'Bloc 2/3');
        // Played full screen: "Pause" stands for the way back, no back link besides.
        self::assertSelectorTextContains('a[data-test="workout-pause"]', 'Pause');
        self::assertSelectorNotExists('[data-test="workout-back"]');

        // Launching any day meanwhile resumes it rather than starting another one.
        $other = $this->reloadDay()->getWeek()->addDay('Bas du corps');
        self::getContainer()->get(EntityManagerInterface::class)->flush();
        $this->client->request('POST', '/sessions/start/'.$other->getId(), ['_token' => $this->startToken()]);
        self::assertResponseRedirects('/sessions/'.$session->getId(), 303);
    }

    public function testTheSessionKeepsThePrescriptionItWasLaunchedWith(): void
    {
        $this->client->loginUser($this->athlete);
        $session = $this->start();

        $em = self::getContainer()->get(EntityManagerInterface::class);
        $prescribed = $em->find(ProgramExercise::class, $session->getExercises()[0]->getSourceProgramExercise()?->getId()) ?? self::fail('No source row.');
        $prescribed->getPrescription()->setSets(5)->setReps(3)->setCoachNotes('Plus lourd');
        $em->flush();

        $this->client->request('GET', '/sessions/'.$session->getId());
        self::assertSelectorTextContains('[data-test="exercise-sets-reps"]', '3 × 6–8');
        self::assertSelectorTextContains('[data-test="exercise-coach-notes"]', 'Siège = 3');
        self::assertSelectorNotExists('[data-test="set-work-4"]');
    }

    public function testTheCoachSeesTheSessionReadOnlyAnotherCoachDoesNot(): void
    {
        $this->client->loginUser($this->athlete);
        $session = $this->start();
        $press = $session->getExercises()[0];
        $this->setRow($press, SetType::Work, 1)->submitForm([$this->formName($press, SetType::Work, 1) => ['reps' => '8', 'load' => '82,5', 'rpe' => '8']], 'save');

        $this->client->loginUser($this->coach);
        $this->client->request('GET', '/sessions/'.$session->getId());
        self::assertResponseIsSuccessful();
        // Not theirs to play: the app bar stays, and the way back leads to the athlete's sessions.
        self::assertSelectorNotExists('[data-focus-mode]');
        self::assertSelectorNotExists('[data-test="workout-pause"]');
        self::assertSelectorExists(\sprintf('a[data-test="workout-back"][href="/coaching/athletes/%d?tab=sessions"]', $this->athlete->getId()));
        self::assertSelectorNotExists('[data-test="workout-player"] form');
        self::assertSelectorNotExists('[data-test="exercise-add-set"]');
        self::assertSelectorTextContains('[data-test="set-work-1"] [data-test="set-load"]', '82,5 kg');
        // Nor may they log through the component's own requests.
        $row = $this->setRow($press, SetType::Work, 2);
        self::assertSame(403, $row->call('save')->response()->getStatusCode());
        self::assertNull($this->reloadExercise($press)->getSetLog(SetType::Work, 2));
        $card = $this->createLiveComponent('SessionExerciseCard', ['exercise' => $this->reloadExercise($press), 'workRows' => 4], $this->client);
        $this->client->catchExceptions(true);
        self::assertSelectorNotExists('[data-test="set-remove-work-4"]');
        self::assertSame(403, $card->call('removeRow', ['type' => 'work', 'number' => 4])->response()->getStatusCode());

        $this->client->loginUser($this->otherCoach);
        $this->client->request('GET', '/sessions/'.$session->getId());
        self::assertResponseStatusCodeSame(403);
        self::assertSame(403, $this->player($session)->response()->getStatusCode());
    }

    public function testTheAthleteFinishesOnTheLastBlockThenGivesHowItFelt(): void
    {
        $this->client->loginUser($this->athlete);
        $session = $this->start();
        $press = $session->getExercises()[0];
        $this->setRow($press, SetType::Work, 1)->submitForm([$this->formName($press, SetType::Work, 1) => ['reps' => '8', 'load' => '80', 'rpe' => '8']], 'save');
        $this->setRow($press, SetType::Work, 2)->submitForm([$this->formName($press, SetType::Work, 2) => ['reps' => '6', 'load' => 'PDC', 'rpe' => '9']], 'save');

        // "Fin de séance" on the last block only, in place of "Next block".
        $this->client->request('GET', '/sessions/'.$session->getId());
        self::assertSelectorNotExists('[data-test="workout-finish"]');
        $player = $this->player($session);
        $player->call('next');
        self::assertSelectorNotExists('[data-test="workout-finish"]');
        $player->call('next');
        self::assertSelectorTextContains('[data-test="workout-progress"]', 'Bloc 3/3');
        self::assertSelectorNotExists('[data-test="workout-next"]');
        self::assertSelectorTextContains('[data-test="workout-finish"]', 'Fin de séance');
        self::assertSelectorTextSame('[data-test="workout-finish-confirm"]', 'Terminer la séance');
        // Confirmed first: what follows is said, the session can go on.
        self::assertSelectorTextContains('[data-test="workout-finish-dialog"]', 'Vous pourrez encore corriger la séance pendant 24 h');
        self::assertSelectorTextContains('[data-test="workout-finish-dialog"]', 'Continuer la séance');

        $crawler = $this->client->request('GET', '/sessions/'.$session->getId());
        $finish = $crawler->filter('[data-test="workout-finish-form"]')->form();
        self::assertSame('POST', $finish->getMethod());
        $this->client->submit($finish);
        self::assertResponseRedirects(\sprintf('/sessions/%d/recap', $session->getId()), 303);
        $finished = $this->reloadSession($session);
        self::assertSame(WorkoutSessionStatus::Completed, $finished->getStatus());
        self::assertNotNull($finished->getFinishedAt());

        // The summary: the work sets, the duration (launched and ended within the test: 1 min at least), no record the first time.
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h1', 'Récap de séance');
        self::assertSelectorTextContains('[data-test="flash-success"]', 'Séance terminée');
        // Its athlete goes to their history from it (a page, not a modal view: no close button).
        self::assertSelectorTextContains('a[data-test="workout-recap-back"][href="/sessions"]', 'Mes séances');
        self::assertSelectorTextContains('[data-test="workout-recap-session"]', 'Haut du corps, Force, semaine 1');
        self::assertSelectorTextContains('[data-test="workout-recap-finished"]', 'Terminée le ');
        self::assertSelectorTextSame('[data-test="workout-recap-sets"]', '2');
        self::assertSelectorTextSame('[data-test="workout-recap-duration"]', '1 min');
        self::assertSelectorTextSame('[data-test="workout-recap-record-count"]', '0');
        self::assertSelectorNotExists('[data-test="workout-recap-records"]');
        $row = \sprintf('[data-test="workout-recap-exercise-%d"]', $press->getId());
        self::assertSame(['8 × 80 kg (RPE 8)', '6 × PDC (RPE 9)'], $this->client->getCrawler()->filter($row.' [data-test="workout-recap-set"]')->each(static fn ($set): string => trim($set->text())));
        self::assertSelectorTextContains(\sprintf('[data-test="workout-recap-exercise-%d"]', $session->getExercises()[1]->getId()), 'Aucune série enregistrée.');
        // The elapsed time is the duration's placeholder: left empty, it stays.
        self::assertSelectorExists('input#session_feedback_durationMinutes[inputmode="numeric"][placeholder="1"]');

        // Over: corrected at most (SessionCorrectionTest), not played nor ended again.
        $this->client->request('GET', '/sessions/'.$session->getId());
        self::assertSelectorNotExists('[data-test="workout-finish"]');
        self::assertSelectorNotExists('[data-controller~="wake-lock"]');
        self::assertSelectorExists(\sprintf('a[data-test="workout-recap-link"][href="/sessions/%d/recap"]', $session->getId()));
        // A second tap on "Fin de séance" (or a resent form) lands on the summary, ending nothing again.
        $this->client->request('POST', \sprintf('/sessions/%d/finish', $session->getId()), ['_token' => $finish->get('_token')->getValue()]);
        self::assertResponseRedirects(\sprintf('/sessions/%d/recap', $session->getId()), 303);
        self::assertEquals($finished->getFinishedAt(), $this->reloadSession($session)->getFinishedAt());
        // The home page offers the days again.
        $this->client->request('GET', '/');
        self::assertSelectorNotExists('[data-test="workout-resume"]');

        // How it felt: everything optional, the note trimmed; the duration corrected.
        $feedback = $this->feedbackForm($session);
        $feedback->submitForm(['session_feedback' => ['sessionRpe' => '8', 'durationMinutes' => '55', 'note' => '  Bonne séance  ']], 'save');
        self::assertResponseRedirects(\sprintf('/sessions/%d/recap', $session->getId()), 303);
        $felt = $this->reloadSession($session);
        self::assertSame([8, 55, 'Bonne séance'], [$felt->getSessionRpe(), $felt->getDurationMinutes(), $felt->getAthleteNote()]);
        $this->client->followRedirect();
        self::assertSelectorTextContains('[data-test="flash-info"]', 'Ressenti enregistré');
        self::assertSelectorTextSame('[data-test="workout-recap-duration"]', '55 min');
        self::assertSelectorExists('[data-test="workout-recap-duration-corrected"]');
        self::assertSelectorExists('select#session_feedback_sessionRpe option[value="8"][selected]');

        // Emptied: the elapsed time again.
        $this->feedbackForm($session)->submitForm(['session_feedback' => ['sessionRpe' => '', 'durationMinutes' => '', 'note' => '']], 'save');
        $felt = $this->reloadSession($session);
        self::assertSame([null, null, null], [$felt->getSessionRpe(), $felt->getDurationMinutes(), $felt->getAthleteNote()]);
        self::assertSame(1, $felt->getDuration());
    }

    public function testFeedbackOutOfItsRangesIsRefused(): void
    {
        $this->client->loginUser($this->athlete);
        $session = $this->finish($this->start());

        foreach ([
            ['durationMinutes' => '0'],
            ['durationMinutes' => '301'],
            ['sessionRpe' => '11'],
            ['note' => str_repeat('a', WorkoutSession::NOTE_MAX_LENGTH + 1)],
        ] as $values) {
            try {
                $this->feedbackForm($session)->submitForm(['session_feedback' => $values], 'save');
            } catch (\Throwable) {
                // submitForm() throws on the 422 of an invalid form when exceptions are not caught.
            }
            self::assertResponseStatusCodeSame(422, json_encode($values, \JSON_THROW_ON_ERROR));
            self::assertSelectorExists('[data-slot="field"][data-invalid="true"]');
        }
        $session = $this->reloadSession($session);
        self::assertSame([null, null, null], [$session->getSessionRpe(), $session->getDurationMinutes(), $session->getAthleteNote()]);
    }

    public function testARecordIsAHeavierWorkSetThanEveryEarlierCompletedSession(): void
    {
        $this->client->loginUser($this->athlete);
        // Last time: 80 kg on the press, 100 kg on the squat.
        $first = $this->start();
        [$press, $squat] = $first->getExercises();
        $this->setRow($press, SetType::Work, 1)->submitForm([$this->formName($press, SetType::Work, 1) => ['reps' => '8', 'load' => '80', 'rpe' => '8']], 'save');
        $this->setRow($squat, SetType::Work, 1)->submitForm([$this->formName($squat, SetType::Work, 1) => ['reps' => '5', 'load' => '100', 'rpe' => '8']], 'save');
        $this->finish($first);
        self::getContainer()->get(EntityManagerInterface::class)
            ->createQuery(\sprintf('UPDATE %s s SET s.startedAt = :at WHERE s.id = :id', WorkoutSession::class))
            ->setParameter('at', new \DateTimeImmutable('-1 day'))
            ->setParameter('id', $first->getId())
            ->execute();

        // Today: 82,5 kg on the press (a record, beyond a heavier warm-up that does not count), 100 kg on the squat (equal: no record).
        $second = $this->start();
        self::assertNotSame($first->getId(), $second->getId());
        [$press, $squat] = $second->getExercises();
        $this->setRow($press, SetType::Warmup, 1)->submitForm([$this->formName($press, SetType::Warmup, 1) => ['reps' => '1', 'load' => '90']], 'save');
        $this->setRow($press, SetType::Work, 1)->submitForm([$this->formName($press, SetType::Work, 1) => ['reps' => '6', 'load' => '82,5', 'rpe' => '9']], 'save');
        $this->setRow($press, SetType::Work, 2)->submitForm([$this->formName($press, SetType::Work, 2) => ['reps' => '8', 'load' => '80', 'rpe' => '8']], 'save');
        $this->setRow($squat, SetType::Work, 1)->submitForm([$this->formName($squat, SetType::Work, 1) => ['reps' => '5', 'load' => '100', 'rpe' => '8']], 'save');
        $this->finish($second);

        $this->client->request('GET', \sprintf('/sessions/%d/recap', $second->getId()));
        self::assertSelectorTextSame('[data-test="workout-recap-record-count"]', '1');
        self::assertSelectorTextContains(\sprintf('[data-test="workout-recap-record-%d"]', $press->getId()), "Développé machine\u{a0}: 82,5 kg (précédent\u{a0}: 80 kg)");
        self::assertSelectorExists(\sprintf('[data-test="workout-recap-exercise-%d"] [data-test="workout-recap-record-badge"]', $press->getId()));
        self::assertSelectorNotExists(\sprintf('[data-test="workout-recap-record-%d"]', $squat->getId()));
        self::assertSelectorNotExists(\sprintf('[data-test="workout-recap-exercise-%d"] [data-test="workout-recap-record-badge"]', $squat->getId()));

        // Compared in kg whatever the unit: 182 lb (82,55 kg) beats 82,5 kg… shown in the viewer's unit.
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $athlete = $em->find(User::class, $this->athlete->getId()) ?? self::fail('The athlete is gone.');
        $athlete->setWeightUnit(WeightUnit::Lb);
        $em->flush();
        $this->client->loginUser($athlete);
        $em->createQuery(\sprintf('UPDATE %s s SET s.startedAt = :at WHERE s.id = :id', WorkoutSession::class))
            ->setParameter('at', new \DateTimeImmutable('-1 hour'))
            ->setParameter('id', $second->getId())
            ->execute();
        $third = $this->start();
        $press = $third->getExercises()[0];
        $this->setRow($press, SetType::Work, 1)->submitForm([$this->formName($press, SetType::Work, 1) => ['reps' => '5', 'load' => '182', 'rpe' => '9']], 'save');
        $this->finish($third);
        $this->client->request('GET', \sprintf('/sessions/%d/recap', $third->getId()));
        self::assertSelectorTextContains(\sprintf('[data-test="workout-recap-record-%d"]', $press->getId()), "182 lb (précédent\u{a0}: 181,9 lb)");
    }

    public function testTheCoachReadsTheSummaryButNeitherEndsNorFillsIt(): void
    {
        $this->client->loginUser($this->athlete);
        $session = $this->start();
        // A session in progress has no summary yet.
        $this->client->request('GET', \sprintf('/sessions/%d/recap', $session->getId()));
        self::assertResponseRedirects('/sessions/'.$session->getId());

        // Not theirs to end: the coach browsing the last block is offered no "Fin de séance".
        $this->client->loginUser($this->coach);
        $this->player($session)->call('next')->call('next');
        self::assertSelectorTextContains('[data-test="workout-progress"]', 'Bloc 3/3');
        self::assertSelectorNotExists('[data-test="workout-finish"]');
        // Nor by a forged form: a valid token, taken from the athlete's screen, sent by the coach.
        $this->client->loginUser($this->athlete);
        $this->player($session)->call('next')->call('next');
        $token = $this->client->request('GET', '/sessions/'.$session->getId())->filter('[data-test="workout-finish-form"]')->form()->get('_token')->getValue();
        $this->client->loginUser($this->coach);
        $this->client->request('POST', \sprintf('/sessions/%d/finish', $session->getId()), ['_token' => $token]);
        self::assertResponseStatusCodeSame(403);
        self::assertTrue($this->reloadSession($session)->isInProgress());

        $this->client->loginUser($this->athlete);
        $this->finish($session);
        $this->feedbackForm($session)->submitForm(['session_feedback' => ['sessionRpe' => '9', 'note' => 'Dure']], 'save');

        $this->client->loginUser($this->coach);
        $this->client->request('GET', \sprintf('/sessions/%d/recap', $session->getId()));
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('[data-test="session-feedback-form"]');
        self::assertSelectorExists(\sprintf('a[data-test="workout-recap-back"][href="/coaching/athletes/%d?tab=sessions"]', $this->athlete->getId()));
        self::assertSelectorTextContains('[data-test="workout-recap-feedback"]', 'Dure');
        self::assertSelectorTextContains('[data-test="workout-recap-feedback"]', '9');
        // The coach can't even render the form: rendered for the athlete, then sent by the coach.
        $this->client->loginUser($this->athlete);
        $feedback = $this->feedbackForm($session);
        $feedback->render();
        $this->client->loginUser($this->coach);
        self::assertSame(403, $feedback->call('save')->response()->getStatusCode());
        self::assertSame(9, $this->reloadSession($session)->getSessionRpe());

        $this->client->loginUser($this->otherCoach);
        $this->client->request('GET', \sprintf('/sessions/%d/recap', $session->getId()));
        self::assertResponseStatusCodeSame(403);
    }

    public function testTheCoachReviewsACompletedSessionAgainstThePreviousOne(): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $this->coach->setWeightUnit(WeightUnit::Lb);
        // A later week: "Adjust the program" still opens the week of the session.
        $program = $this->day->getWeek()->getProgram();
        $program->duplicateWeek($this->day->getWeek());
        $this->completedSession('2026-06-01 10:00', [[8, '80', '8'], [8, '80', '8'], [8, '80', '8']]);
        $session = $this->completedSession('2026-06-08 10:00', [[8, '82.5', '8'], [7, '80', '8.5'], [8, '80', '8.5'], [10, 'PDC', null]]);
        [$press, $squat, $curl] = $session->getExercises();
        $press->logSet(SetType::Warmup, 1, 12, Load::fromInput('40', WeightUnit::Kg), null, null, new \DateTimeImmutable());
        $press->setAthleteNote('Siège trop bas');
        $squat->setSkipped(true);
        $curl->logSet(SetType::Work, 1, 12, Load::fromInput('10', WeightUnit::Kg), null, null, new \DateTimeImmutable());
        $session->recordFeedback(9, 45, 'Dure');
        $em->flush();
        $url = \sprintf('/sessions/%d/recap', $session->getId());

        $this->client->loginUser($this->coach);
        $crawler = $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h1', 'Revue de séance');
        self::assertSelectorNotExists('[data-test="workout-recap"]');
        self::assertSelectorExists(\sprintf('a[data-test="workout-recap-back"][href="/coaching/athletes/%d?tab=sessions"]', $this->athlete->getId()));
        // The stats, without the warm-up, and what the athlete felt.
        self::assertSelectorTextSame('[data-test="workout-review-sets"]', '5');
        self::assertSelectorTextSame('[data-test="workout-review-reps"]', '45');
        self::assertSelectorTextSame('[data-test="workout-review-rpe"]', '8,3');
        self::assertSelectorTextSame('[data-test="workout-review-rpe-coverage"]', 'sur 3 des 5 séries');
        self::assertSelectorTextSame('[data-test="workout-review-duration"]', '45 min');
        self::assertSelectorTextSame('[data-test="workout-review-duration-corrected"]', 'corrigée');
        self::assertSelectorTextContains('[data-test="workout-recap-feedback"]', '9');
        self::assertSelectorTextContains('[data-test="workout-recap-feedback"]', 'Dure');

        // The press: its prescription, its sets in the coach's unit with their change, the note.
        $card = \sprintf('[data-test="workout-review-exercise-%d"]', $press->getId());
        self::assertSelectorTextSame($card.' [data-test="workout-review-name"]', 'A Développé machine');
        self::assertSelectorTextSame($card.' [data-test="exercise-sets-reps"]', '3 × 6–8');
        self::assertSelectorTextSame($card.' [data-test="exercise-target-rpe"]', '8,5');
        self::assertSelectorTextSame($card.' [data-test="exercise-coach-notes"]', 'Siège = 3');
        self::assertSame([
            ['1', '8', '181,9 lb', '8', 'En hausse'],
            ['2', '7', '176,4 lb', '8,5', 'En baisse'],
            ['3', '8', '176,4 lb', '8,5', 'Identique'],
            ['4', '10', 'PDC', 'Non renseigné', '—Pas de comparaison'],
        ], $crawler->filter($card.' tbody tr')->each(static fn (Crawler $row): array => $row->filter('th, td')->each(static fn (Crawler $cell): string => trim($cell->text()))));
        // Never colour alone: an icon hidden from screen readers, and its text.
        self::assertCount(1, $crawler->filter($card.' [data-test="workout-review-set-1"] [data-test="workout-review-change-up"] svg[aria-hidden="true"]'));
        self::assertCount(1, $crawler->filter($card.' [data-test="workout-review-set-2"] [data-test="workout-review-change-down"] svg[aria-hidden="true"]'));
        self::assertCount(1, $crawler->filter($card.' [data-test="workout-review-set-3"] [data-test="workout-review-change-equal"] svg[aria-hidden="true"]'));
        self::assertSelectorTextSame($card.' [data-test="workout-review-previous"]', 'Évolution par rapport à la séance du 1 juin 2026.');
        self::assertSelectorTextContains($card.' [data-test="workout-review-note"]', 'Siège trop bas');
        self::assertSelectorNotExists($card.' [data-test="workout-review-skipped"]');

        // The squat, skipped; the curl, done for the first time: no change column.
        $card = \sprintf('[data-test="workout-review-exercise-%d"]', $squat->getId());
        self::assertSelectorTextSame($card.' [data-test="workout-review-skipped"]', 'Ignoré');
        self::assertSelectorTextSame($card.' [data-test="workout-review-no-set"]', 'Aucune série enregistrée.');
        self::assertSelectorNotExists($card.' table');
        self::assertSelectorNotExists($card.' [data-test="workout-review-note"]');
        $card = \sprintf('[data-test="workout-review-exercise-%d"]', $curl->getId());
        self::assertSelectorTextSame($card.' [data-test="workout-review-previous"]', 'Aucune séance précédente à comparer pour cet exercice.');
        self::assertCount(4, $crawler->filter($card.' thead th'));

        // "Adjust the program": the editor, on the week and day played.
        $adjust = $crawler->filter('a[data-test="workout-review-adjust"]');
        self::assertSame('Ajuster le programme', trim($adjust->text()));
        self::assertSame(\sprintf('/programs/%d/edit?week=1&day=%d', $program->getId(), $this->day->getId()), $adjust->attr('href'));
        $this->client->click($adjust->link());
        self::assertResponseIsSuccessful();
        self::assertSelectorExists(\sprintf('[data-test="day-tab-%d"][aria-selected="true"]', $this->day->getId()));

        // From the blocks, the same page under the same name.
        $this->client->request('GET', '/sessions/'.$session->getId());
        self::assertSelectorTextSame(\sprintf('a[data-test="workout-recap-link"][href="%s"]', $url), 'Voir la revue');

        // The athlete keeps their summary, in their own unit.
        $this->client->loginUser($this->athlete);
        $this->client->request('GET', $url);
        self::assertSelectorTextSame('h1', 'Récap de séance');
        self::assertSelectorNotExists('[data-test="workout-review"], [data-test="workout-review-adjust"]');
        self::assertSelectorTextContains('[data-test="workout-recap-set"]', '82,5 kg');
        $this->client->request('GET', '/sessions/'.$session->getId());
        self::assertSelectorTextSame('a[data-test="workout-recap-link"]', 'Voir le récap');

        $this->client->loginUser($this->otherCoach);
        $this->client->request('GET', $url);
        self::assertResponseStatusCodeSame(403);
    }

    public function testTheReviewShowsTheAverageRpeAloneWhenEveryWorkSetHasOne(): void
    {
        $session = $this->completedSession('2026-06-01 10:00', [[8, '80', '8'], [8, '80', '9']]);
        // A warm-up without an RPE counts in neither number.
        $session->getExercises()[0]->logSet(SetType::Warmup, 1, 12, Load::fromInput('40', WeightUnit::Kg), null, null, new \DateTimeImmutable('2026-06-01 10:00'));
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        $this->client->loginUser($this->coach);
        $this->client->request('GET', \sprintf('/sessions/%d/recap', $session->getId()));
        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('[data-test="workout-review-rpe"]', '8,5');
        self::assertSelectorNotExists('[data-test="workout-review-rpe-coverage"]');
    }

    public function testTheReviewOffersNoAdjustmentOfAnArchivedProgramNorAnAverageWithoutRpe(): void
    {
        $session = $this->completedSession('2026-06-01 10:00', [[8, '80', null]]);
        $this->day->getWeek()->getProgram()->archive();
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        $this->client->loginUser($this->coach);
        $this->client->request('GET', \sprintf('/sessions/%d/recap', $session->getId()));
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('[data-test="workout-review-adjust"]');
        self::assertSelectorTextSame('[data-test="workout-review-rpe"]', 'Non renseigné');
        self::assertSelectorNotExists('[data-test="workout-review-rpe-coverage"]');
        self::assertSelectorTextSame('[data-test="workout-recap-feedback-empty"]', "L'athlète n'a pas encore donné son ressenti.");
    }

    public function testAPlayedDayCannotBeRemovedFromTheEditor(): void
    {
        $this->client->loginUser($this->athlete);
        $this->start();

        $this->client->loginUser($this->coach);
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        $day = $this->reloadDay();
        $days = $this->createLiveComponent('ProgramDays', ['week' => $day->getWeek(), 'editMode' => true], $this->client);
        $this->client->catchExceptions(true);
        $days->call('remove', ['day' => $day->getId()]);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[data-test="days-refused"]', 'déjà été joué');
        $em->clear();
        self::assertNotNull($em->find(ProgramDay::class, $day->getId()));
    }

    /**
     * Program by the coach for the athlete, active, its week 1 published: "Haut du corps" with A (a
     * detailed prescription), B and C.
     */
    private function requireRpe(bool $required): void
    {
        $link = self::links()->findOneBy(['coach' => $this->coach->getId(), 'athlete' => $this->athlete->getId()]);
        self::assertNotNull($link);
        self::getContainer()->get(RpeRequirement::class)->saveCoachChoice($link, $required);
    }

    private function createDay(Exercise $press, Exercise $squat, Exercise $curl): ProgramDay
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $program = new Program($this->athlete, $this->coach, 'Force', new \DateTimeImmutable('today'));
        $day = $program->addWeek()->publish()->addDay('Haut du corps');
        $day->addExercise($press)->getPrescription()
            ->setTechnique(SetTechnique::TopSet)
            ->setWarmup('2-3')
            ->setSets(3)
            ->setReps(6, 8)
            ->setTempo('3-1-1')
            ->setRestSeconds(120)
            ->setTargetRpe('8,5')
            ->setPercentRm(75)
            ->setCoachNotes('Siège = 3');
        $day->addExercise($squat)->getPrescription()->setSets(4)->setReps(5)->setRestSeconds(180);
        $day->addExercise($curl)->getPrescription()->setSets(2)->setReps(10, 12)->setRestSeconds(60);
        $program->activate();
        $em->persist($program);
        $em->flush();

        return $day;
    }

    /**
     * A session of the day completed an hour after $startedAt, written straight to the database, with these
     * work sets on its first exercise.
     *
     * @param list<array{int, string, numeric-string|null}> $sets reps, load (kg, or a label) and RPE
     */
    private function completedSession(string $startedAt, array $sets): WorkoutSession
    {
        $start = new \DateTimeImmutable($startedAt);
        $session = WorkoutSession::start($this->day, 1, $start);
        foreach ($sets as $index => [$reps, $load, $rpe]) {
            $value = Load::tryFromInput($load, WeightUnit::Kg);
            $session->getExercises()[0]->logSet(SetType::Work, $index + 1, $reps, $value, $value instanceof Load ? null : $load, $rpe, $start);
        }
        $session->finish($start->modify('+1 hour'));
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->persist($session);
        $em->flush();

        return $session;
    }

    /**
     * The day's first exercise, as a drop set.
     */
    private function prescribeDropSet(bool $timed = false): void
    {
        $this->day->getOrderedExercises()[0]->getPrescription()->setTechnique(SetTechnique::DropSet)->setTimed($timed);
        self::getContainer()->get(EntityManagerInterface::class)->flush();
    }

    private function start(): WorkoutSession
    {
        $this->client->request('POST', '/sessions/start/'.$this->day->getId(), ['_token' => $this->startToken()]);
        self::assertResponseRedirects();

        return $this->sessionInProgress();
    }

    /**
     * The athlete's CSRF token of the launch form, read once from the home page while it offers the
     * days (the session keeps it).
     */
    private function startToken(): string
    {
        if (null === $this->startToken) {
            $crawler = $this->client->request('GET', '/');
            $this->startToken = (string) $crawler->filter('[data-test="today-workout"] form input[name="_token"]')->first()->attr('value');
        }

        return $this->startToken;
    }

    private function sessionInProgress(): WorkoutSession
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        $athlete = $em->find(User::class, $this->athlete->getId()) ?? self::fail('The athlete is gone.');

        return self::getContainer()->get(WorkoutSessionRepository::class)->findInProgressFor($athlete) ?? self::fail('No session in progress.');
    }

    /**
     * "Fin de séance" as the browser sends it, from the last block's form (its CSRF token read from the page).
     */
    private function finish(WorkoutSession $session): WorkoutSession
    {
        $this->player($session)->call('next')->call('next');
        $crawler = $this->client->request('GET', '/sessions/'.$session->getId());
        $this->client->submit($crawler->filter('[data-test="workout-finish-form"]')->form());
        self::assertResponseRedirects(\sprintf('/sessions/%d/recap', $session->getId()), 303);

        return $this->reloadSession($session);
    }

    private function feedbackForm(WorkoutSession $session): TestLiveComponent
    {
        $component = $this->createLiveComponent('SessionFeedbackForm', ['session' => $this->reloadSession($session)], $this->client);
        $this->client->catchExceptions(true);

        return $component;
    }

    private function reloadSession(WorkoutSession $session): WorkoutSession
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em->find(WorkoutSession::class, $session->getId()) ?? self::fail('The session is gone.');
    }

    private function player(WorkoutSession $session): TestLiveComponent
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        $component = $this->createLiveComponent('WorkoutPlayer', [
            'session' => $em->find(WorkoutSession::class, $session->getId()) ?? self::fail('The session is gone.'),
        ], $this->client);
        $this->client->catchExceptions(true);

        return $component;
    }

    private function card(SessionExercise $exercise): TestLiveComponent
    {
        $component = $this->createLiveComponent('SessionExerciseCard', ['exercise' => $this->reloadExercise($exercise)], $this->client);
        $this->client->catchExceptions(true);

        return $component;
    }

    /**
     * The day's second and third exercises (B, C) in a superset: 4 squats straight to 2 curls, then a minute.
     */
    private function groupSquatAndCurl(): void
    {
        [, $squat, $curl] = $this->day->getOrderedExercises();
        $squat->getPrescription()->setRestSeconds(0);
        $this->day->groupExercises([$squat, $curl], SetTechnique::Superset);
        self::getContainer()->get(EntityManagerInterface::class)->flush();
    }

    /**
     * @return array<string, list<string>> letter and name of each step, by round title
     */
    private function rounds(Crawler $crawler): array
    {
        $rounds = [];
        $crawler->filter('[data-test="session-rounds"] section')->each(static function (Crawler $round) use (&$rounds): void {
            $rounds[$round->filter('h2')->text()] = $round->filter('[role="group"] > p[id$="-name"]')->each(static fn (Crawler $name): string => $name->text());
        });

        return $rounds;
    }

    /**
     * @param array<int, int> $workRows
     */
    private function roundsOf(WorkoutSession $session, array $workRows = []): TestLiveComponent
    {
        $component = $this->createLiveComponent('SessionBlockRounds', ['session' => $this->reloadSession($session), 'blockNumber' => 2, 'workRows' => $workRows], $this->client);
        $this->client->catchExceptions(true);

        return $component;
    }

    private function groupedCard(SessionExercise $exercise): TestLiveComponent
    {
        $component = $this->createLiveComponent('SessionExerciseCard', ['exercise' => $this->reloadExercise($exercise), 'grouped' => true], $this->client);
        $this->client->catchExceptions(true);

        return $component;
    }

    private function setRow(SessionExercise $exercise, SetType $type, int $number): TestLiveComponent
    {
        $component = $this->createLiveComponent('SetLogForm', [
            'exercise' => $this->reloadExercise($exercise),
            'type' => $type,
            'number' => $number,
        ], $this->client);
        $this->client->catchExceptions(true);

        return $component;
    }

    private function formName(SessionExercise $exercise, SetType $type, int $number): string
    {
        return \sprintf('set_%d_%s_%d', $exercise->getId(), $type->value, $number);
    }

    /**
     * After a request the kernel has rebooted: read the exercise again from the current container.
     */
    private function reloadExercise(SessionExercise $exercise): SessionExercise
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em->find(SessionExercise::class, $exercise->getId()) ?? self::fail('The exercise is gone.');
    }

    private function reloadDay(): ProgramDay
    {
        return self::getContainer()->get(EntityManagerInterface::class)->find(ProgramDay::class, $this->day->getId()) ?? self::fail('The day is gone.');
    }
}
