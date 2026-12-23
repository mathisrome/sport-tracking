<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Program;
use App\Entity\ProgramDay;
use App\Entity\User;
use App\Entity\WellnessCheckIn;
use App\Entity\WorkoutSession;
use App\Enum\SetType;
use App\Enum\WellnessCriterion;
use App\Enum\WellnessRating;
use App\Repository\WellnessCheckInRepository;
use App\Repository\WorkoutSessionRepository;
use App\Service\WellnessCheckInRecorder;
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
 * A3 · How the athlete feels before a session (#35): offered at launch, filled or skipped, read by their
 * coach in the session's review.
 */
final class WellnessCheckInTest extends WebTestCase
{
    use CreatesCoachAthleteLinks;
    use CreatesExercises;
    use CreatesFrenchClient;
    use CreatesUsers;
    use InteractsWithLiveComponents;

    private KernelBrowser $client;
    private User $coach;
    private User $athlete;
    private ProgramDay $day;

    protected function setUp(): void
    {
        $this->client = self::createFrenchClient();
        $this->coach = self::createUser('coach@wellness-check-in.test', [User::ROLE_COACH]);
        $this->athlete = self::createUser('athlete@wellness-check-in.test', [User::ROLE_ATHLETE]);
        self::createActiveLink($this->coach, $this->athlete);
        $program = new Program($this->athlete, $this->coach, 'Force', new \DateTimeImmutable('today'));
        $this->day = $program->addWeek()->publish()->addDay('Haut du corps');
        $this->day->addExercise(self::createExercise($this->coach, 'Wellness Press'))->getPrescription()->setSets(3)->setReps(8);
        $program->activate();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->persist($program);
        $em->flush();
    }

    public function testLaunchingASessionOffersEightSlidersAndANoteNoneOfThemSet(): void
    {
        $session = $this->launch();

        $crawler = $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h1', 'Ma forme du jour');
        self::assertSelectorExists('[data-focus-mode]');
        $sliders = $crawler->filter('[data-test="wellness-form"] [role="slider"]');
        self::assertSame(
            ['Humeur', 'Sommeil', 'Énergie', 'Courbatures (haut du corps)', 'Courbatures (bas du corps)', 'Nutrition', 'Stress', 'Motivation'],
            $sliders->each(static fn ($slider): ?string => $slider->attr('aria-label')),
        );
        self::assertSame(['0'], array_values(array_unique($sliders->each(static fn ($slider): ?string => $slider->attr('aria-valuenow')))), 'Nothing is rated for the athlete.');
        self::assertSame('5', $sliders->first()->attr('aria-valuemax'));
        self::assertSelectorTextSame('[data-test="rating-mood"] [data-rating-target="output"]', 'Non renseigné');
        self::assertSame(
            ['Non renseigné', '1/5, très mauvais', '2/5, mauvais', '3/5, moyen', '4/5, bon', '5/5, très bon'],
            json_decode((string) $crawler->filter('[data-test="rating-mood"]')->attr('data-rating-texts-value'), true),
        );
        self::assertSelectorExists('textarea[name="wellness_check_in[note]"]');
        self::assertSelectorExists(\sprintf('a[data-test="wellness-skip"][href="/sessions/%d"]', $session->getId()));
    }

    public function testTheCheckInIsStoredAndLeadsToTheSession(): void
    {
        $session = $this->launch();

        $this->form($session)->submitForm(['wellness_check_in' => ['mood' => '4', 'sleep' => '1', 'energy' => '0', 'sorenessUpper' => '5', 'note' => '  Nuit courte  ']], 'save');
        self::assertResponseRedirects('/sessions/'.$session->getId(), 303);

        $checkIn = $this->checkIn($session) ?? self::fail('The check-in was not stored.');
        self::assertSame(
            [WellnessRating::Good, WellnessRating::VeryBad, null, WellnessRating::VeryGood, null, null, null, null],
            array_map($checkIn->getRating(...), WellnessCriterion::cases()),
        );
        self::assertSame('Nuit courte', $checkIn->getNote());

        $this->client->request('GET', '/sessions/'.$session->getId());
        self::assertSelectorTextContains('[data-test="flash-info"]', 'Forme du jour enregistrée.');
        self::assertSelectorExists('[data-test="workout-player"]');
        self::assertSelectorTextSame('[data-test="wellness-open"]', 'Modifier ma forme');

        // Not opened by a new launch any more. It opens as given, and is corrected in place.
        self::assertFalse(self::getContainer()->get(WellnessCheckInRecorder::class)->isOffered($this->reload($session)));
        $crawler = $this->client->request('GET', \sprintf('/sessions/%d/check-in', $session->getId()));
        self::assertSame('4', $crawler->filter('[data-test="rating-mood"] [role="slider"]')->attr('aria-valuenow'));
        self::assertSelectorTextSame('[data-test="wellness-skip"]', 'Annuler');
        $this->form($session)->submitForm(['wellness_check_in' => ['mood' => '2', 'note' => '']], 'save');
        self::assertSame(WellnessRating::Bad, $this->checkIn($session)?->getRating(WellnessCriterion::Mood));
    }

    public function testTheCheckInCanBeSkippedThenGivenDuringTheSession(): void
    {
        $session = $this->launch();
        $crawler = $this->client->followRedirect();
        $this->client->click($crawler->filter('a[data-test="wellness-skip"]')->link());
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('[data-test="workout-player"]');
        self::assertNull($this->checkIn($session));
        self::assertSelectorExists(\sprintf('a[data-test="wellness-open"][href="/sessions/%d/check-in"]', $session->getId()));
        self::assertSelectorTextSame('[data-test="wellness-open"]', 'Indiquer ma forme');

        // Confirmed with nothing in it: the same as skipping, without a message.
        $this->form($session)->submitForm(['wellness_check_in' => ['mood' => '0', 'note' => '   ']], 'save');
        self::assertResponseRedirects('/sessions/'.$session->getId(), 303);
        self::assertNull($this->checkIn($session));
        $this->client->request('GET', '/sessions/'.$session->getId());
        self::assertSelectorNotExists('[data-test="flash-info"]');

        $this->reload($session)->getExercises()[0]->logSet(SetType::Warmup, 1, 10, null, 'PDC', null, new \DateTimeImmutable());
        self::getContainer()->get(EntityManagerInterface::class)->flush();
        $this->client->request('GET', '/sessions/'.$session->getId());
        self::assertSelectorTextSame('[data-test="wellness-open"]', 'Indiquer ma forme');
        self::assertFalse(self::getContainer()->get(WellnessCheckInRecorder::class)->isOffered($this->reload($session)), 'The session has begun: launching it again goes straight to it.');
    }

    public function testEmptyingACheckInRemovesIt(): void
    {
        $session = $this->launch();
        $this->form($session)->submitForm(['wellness_check_in' => ['stress' => '3']], 'save');
        self::assertNotNull($this->checkIn($session));
        $this->client->request('GET', '/sessions/'.$session->getId());

        $this->form($session)->submitForm(['wellness_check_in' => ['stress' => '0']], 'save');
        self::assertNull($this->checkIn($session));
        $this->client->request('GET', '/sessions/'.$session->getId());
        self::assertSelectorTextContains('[data-test="flash-info"]', 'Forme du jour effacée.');
    }

    public function testARatingOutOfTheScaleOrATooLongNoteIsRefused(): void
    {
        $session = $this->launch();

        foreach ([['mood' => '6'], ['note' => str_repeat('a', WellnessCheckIn::NOTE_MAX_LENGTH + 1)]] as $values) {
            try {
                $this->form($session)->submitForm(['wellness_check_in' => $values], 'save');
            } catch (\Throwable) {
                // submitForm() throws on the 422 of an invalid form when exceptions are not caught.
            }
            self::assertResponseStatusCodeSame(422);
            self::assertNull($this->checkIn($session));
            if (isset($values['mood'])) {
                self::assertSelectorTextContains('[data-test="rating-mood"]', 'Choisissez une note de 1 à 5.');
            }
        }
    }

    public function testTheCoachReadsTheCheckInInTheReviewButCannotFillIt(): void
    {
        $session = $this->launch();
        $this->form($session)->submitForm(['wellness_check_in' => ['mood' => '4', 'sleep' => '1', 'note' => 'Nuit courte']], 'save');

        $this->client->loginUser($this->coach);
        $this->client->request('GET', \sprintf('/sessions/%d/check-in', $session->getId()));
        self::assertResponseRedirects('/sessions/'.$session->getId());
        $this->client->followRedirect();
        self::assertSelectorNotExists('[data-test="wellness-open"]');
        self::assertSame(403, $this->form($session)->response()->getStatusCode());

        $this->end($session);
        $this->client->request('GET', \sprintf('/sessions/%d/recap', $session->getId()));
        self::assertSelectorTextContains('[data-test="workout-review-rating-mood"]', '4/5, bon');
        self::assertSelectorTextContains('[data-test="workout-review-rating-sleep"]', '1/5, très mauvais');
        self::assertSelectorTextContains('[data-test="workout-review-rating-stress"]', 'Non renseigné');
        self::assertSelectorTextContains('[data-test="workout-review-check-in-note"]', 'Nuit courte');
        self::assertSelectorTextContains('[data-test="workout-review-check-in-scale"]', '5 veut dire aucune gêne');
        self::assertSelectorNotExists('[data-test="workout-review-check-in-empty"]');
    }

    public function testTheReviewSaysWhenTheCheckInWasSkipped(): void
    {
        $session = $this->launch();
        $this->end($session);

        $this->client->loginUser($this->coach);
        $this->client->request('GET', \sprintf('/sessions/%d/recap', $session->getId()));
        self::assertSelectorTextSame('[data-test="workout-review-check-in-empty"]', "L'athlète n'a pas indiqué sa forme avant cette séance.");
    }

    public function testAnotherCoachReachesNothingAndASessionOverIsNoLongerFilled(): void
    {
        $session = $this->launch();
        $this->end($session);
        $this->client->request('GET', \sprintf('/sessions/%d/check-in', $session->getId()));
        self::assertResponseRedirects('/sessions/'.$session->getId());
        self::assertSame(403, $this->form($session)->response()->getStatusCode());

        $this->client->loginUser(self::createUser('other@wellness-check-in.test', [User::ROLE_COACH]));
        $this->client->request('GET', \sprintf('/sessions/%d/check-in', $session->getId()));
        self::assertResponseStatusCodeSame(403);
    }

    /**
     * Launches the day from the home page, as the athlete.
     */
    private function launch(): WorkoutSession
    {
        $this->client->loginUser($this->athlete);
        $crawler = $this->client->request('GET', '/');
        $this->client->submit($crawler->filter(\sprintf('form[action="/sessions/start/%d"]', $this->day->getId()))->first()->form());
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        $athlete = $em->find(User::class, $this->athlete->getId()) ?? self::fail('The athlete is gone.');
        $session = self::getContainer()->get(WorkoutSessionRepository::class)->findInProgressFor($athlete) ?? self::fail('No session in progress.');
        self::assertResponseRedirects(\sprintf('/sessions/%d/check-in', $session->getId()), 303);

        return $session;
    }

    private function form(WorkoutSession $session): TestLiveComponent
    {
        $component = $this->createLiveComponent('WellnessCheckInForm', ['session' => $this->reload($session)], $this->client);
        $this->client->catchExceptions(true);

        return $component;
    }

    private function end(WorkoutSession $session): void
    {
        $this->reload($session)->finish(new \DateTimeImmutable());
        self::getContainer()->get(EntityManagerInterface::class)->flush();
    }

    private function reload(WorkoutSession $session): WorkoutSession
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em->find(WorkoutSession::class, $session->getId()) ?? self::fail('The session is gone.');
    }

    private function checkIn(WorkoutSession $session): ?WellnessCheckIn
    {
        return self::getContainer()->get(WellnessCheckInRepository::class)->findForSession($this->reload($session));
    }
}
