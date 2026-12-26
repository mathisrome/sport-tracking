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
use App\Service\HealthDataConsent;
use App\Tests\Support\CreatesExercises;
use App\Tests\Support\CreatesFrenchClient;
use App\Tests\Support\CreatesUsers;
use App\Tests\Support\LogsWorkoutSessions;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;

/**
 * The consent to the app keeping check-ins and notes (GDPR): asked once, given, refused, withdrawn.
 */
final class HealthDataControllerTest extends WebTestCase
{
    use CreatesExercises;
    use CreatesFrenchClient;
    use CreatesUsers;
    use InteractsWithLiveComponents;
    use LogsWorkoutSessions;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createFrenchClient();
    }

    public function testAnAthleteIsAskedOnceBeforeTheHomePageAndAcceptingLeadsThere(): void
    {
        $athlete = $this->athlete(consent: null);

        $this->client->request('GET', '/');
        self::assertResponseRedirects('/health-data');
        $crawler = $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('[data-test="health-data-back"]');
        self::assertSelectorNotExists('[data-test="health-data-status"]');
        self::assertSelectorExists('[data-test="health-data-refuse"]');

        $this->client->submit($crawler->filter('[data-test="health-data-give"]')->form());
        self::assertResponseRedirects('/', 303);
        self::assertTrue($this->reload($athlete)->hasHealthDataConsent());
        self::assertNotNull($this->reload($athlete)->getHealthDataConsentAnsweredAt());

        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('[data-test="flash-success"]');
    }

    public function testRefusingIsAsEasyAndTheAppGoesOnWithoutCheckInNorNotes(): void
    {
        $athlete = $this->athlete(consent: null);
        $day = $this->day($athlete);

        $crawler = $this->client->request('GET', '/health-data');
        $this->client->submit($crawler->filter('[data-test="health-data-refuse"]')->form());
        self::assertResponseRedirects('/', 303);
        $crawler = $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertFalse($this->reload($athlete)->hasHealthDataConsent());

        // Launched straight to the session: no check-in offered, no note to write.
        $this->client->submit($crawler->filter(\sprintf('form[action="/sessions/start/%d"]', $day->getId()))->first()->form());
        self::assertResponseRedirects();
        self::assertMatchesRegularExpression('#^/sessions/\d+$#', (string) $this->client->getResponse()->headers->get('Location'));
        $this->client->followRedirect();
        self::assertSelectorExists('[data-test="exercise-add-set"]');
        self::assertSelectorNotExists('[data-test="exercise-note"]');
        self::assertSelectorNotExists('[data-test="wellness-open"]');
        $path = $this->client->getRequest()->getPathInfo();
        $this->client->request('GET', $path.'/check-in');
        self::assertResponseRedirects($path);
    }

    public function testWithdrawingErasesCheckInsAndNotesOfThisAthleteOnly(): void
    {
        $other = self::createUser('other@health-data.test', [User::ROLE_ATHLETE]);
        $kept = $this->sessionWithHealthData($other);
        $athlete = $this->athlete(consent: true);
        $session = $this->sessionWithHealthData($athlete);

        $crawler = $this->client->request('GET', '/profile');
        $crawler = $this->client->click($crawler->filter('[data-test="profile-health-data"]')->link());
        self::assertSelectorExists('[data-test="health-data-back"][href="/profile"]');
        self::assertSelectorNotExists('[data-test="health-data-give"]');
        $this->client->submit($crawler->filter('[data-test="health-data-refuse-confirm"]')->form());
        self::assertResponseRedirects('/profile', 303);
        $this->client->followRedirect();
        self::assertSelectorExists('[data-test="flash-destructive"]');

        self::assertFalse($this->reload($athlete)->hasHealthDataConsent());
        [$checkIn, $sessionNote, $exerciseNote, $rpe, $sets] = $this->healthData($session);
        self::assertSame([null, null, null], [$checkIn, $sessionNote, $exerciseNote]);
        $erased = $this->reloadSession($session);
        self::assertSame([null, null], [$erased->getCoachComment(), $erased->getCoachCommentedAt()], 'It may answer a note.');
        self::assertSame('Ménagez ce genou', $this->reloadSession($kept)->getCoachComment());
        self::assertSame([7, 1], [$rpe, $sets], 'The training log stays.');
        self::assertSame(['Nuit courte', 'Fatigué', 'Mal au genou', 7, 1], $this->healthData($kept));
    }

    public function testAPageLeftOpenCanNoLongerWriteOnceTheConsentIsWithdrawn(): void
    {
        $athlete = $this->athlete(consent: false);
        $session = self::logSession($this->day($athlete), 'now', [[8, '80']], completed: false);

        $card = $this->createLiveComponent('SessionExerciseCard', ['exercise' => $session->getExercises()[0]], $this->client);
        $this->client->catchExceptions(true);
        self::assertSame(403, $card->set('note', 'Mal au genou')->call('saveNote')->response()->getStatusCode());

        $form = $this->createLiveComponent('WellnessCheckInForm', ['session' => $this->reloadSession($session)], $this->client);
        $this->client->catchExceptions(true);
        self::assertSame(403, $form->response()->getStatusCode());
        self::assertSame([null, null, null], \array_slice($this->healthData($session), 0, 3));
    }

    public function testTheFeedbackIsStillGivenWithoutANoteAndKeepsOneWrittenBeforeTheQuestion(): void
    {
        $athlete = $this->athlete(consent: null);
        $session = $this->sessionWithHealthData($athlete);

        $crawler = $this->client->request('GET', \sprintf('/sessions/%d/recap', $session->getId()));
        self::assertCount(0, $crawler->filter('[name="session_feedback[note]"]'));
        $this->createLiveComponent('SessionFeedbackForm', ['session' => $this->reloadSession($session)], $this->client)
            ->submitForm(['session_feedback' => ['sessionRpe' => '9']], 'save');

        self::assertSame(['Nuit courte', 'Fatigué', 'Mal au genou', 9, 1], $this->healthData($session));
    }

    public function testAFeedbackPageLeftOpenStillSavesTheRestOnceTheConsentIsWithdrawn(): void
    {
        $athlete = $this->athlete(consent: true);
        $session = self::logSession($this->day($athlete), '-2 hours', [[8, '80']]);
        $form = $this->createLiveComponent('SessionFeedbackForm', ['session' => $session], $this->client);
        $form->render();
        self::getContainer()->get(HealthDataConsent::class)->refuse($this->reload($athlete));

        $form->submitForm(['session_feedback' => ['sessionRpe' => '9', 'note' => 'Fatigué']], 'save');

        self::assertSame([null, null, null, 9, 1], $this->healthData($session));
        $this->client->request('GET', \sprintf('/sessions/%d/recap', $session->getId()));
        self::assertSelectorTextContains('[data-test="flash-info"]', 'sans votre note');
    }

    public function testTheFirstAnswerGivenFromTheProfileLeadsBackThere(): void
    {
        $this->athlete(consent: null);

        $crawler = $this->client->request('GET', '/profile');
        $crawler = $this->client->click($crawler->filter('[data-test="profile-health-data"]')->link());
        self::assertSelectorExists('[data-test="health-data-back"][href="/profile"]');
        $this->client->submit($crawler->filter('[data-test="health-data-give"]')->form());

        self::assertResponseRedirects('/profile', 303);
    }

    public function testTheAdminWhoDoesNotTrainIsNotAsked(): void
    {
        $this->client->loginUser(self::createUser('admin@health-data.test', [User::ROLE_ADMIN], healthDataConsent: null));

        $this->client->request('GET', '/');
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/health-data');
        self::assertResponseStatusCodeSame(403);
    }

    private function athlete(?bool $consent): User
    {
        $athlete = self::createUser('athlete@health-data.test', [User::ROLE_ATHLETE], healthDataConsent: $consent);
        $this->client->loginUser($athlete);

        return $athlete;
    }

    private function day(User $athlete): ProgramDay
    {
        $program = new Program($athlete, $athlete, 'Force', new \DateTimeImmutable('today'));
        $day = $program->addWeek()->publish()->addDay('Haut du corps');
        $day->addExercise(self::createExercise($athlete, 'Health Press'))->getPrescription()->setSets(3)->setReps(8);
        $program->activate();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->persist($program);
        $em->flush();

        return $day;
    }

    private function sessionWithHealthData(User $athlete): WorkoutSession
    {
        $session = self::logSession($this->day($athlete), '-2 hours', [[8, '80']]);
        $session->recordFeedback(7, null, 'Fatigué');
        $session->comment('Ménagez ce genou', new \DateTimeImmutable());
        $session->getExercises()[0]->setAthleteNote('Mal au genou');
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->persist(new WellnessCheckIn($session)->rate(WellnessCriterion::Sleep, WellnessRating::Bad)->setNote('Nuit courte'));
        $em->flush();

        return $session;
    }

    /**
     * @return array{?string, ?string, ?string, ?int, int} notes of the check-in, the session and its exercise, session RPE, sets
     */
    private function healthData(WorkoutSession $session): array
    {
        $session = $this->reloadSession($session);

        return [
            self::getContainer()->get(WellnessCheckInRepository::class)->findForSession($session)?->getNote(),
            $session->getAthleteNote(),
            $session->getExercises()[0]->getAthleteNote(),
            $session->getSessionRpe(),
            \count($session->getExercises()[0]->getSetLogs(SetType::Work)),
        ];
    }

    private function reload(User $user): User
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em->find(User::class, $user->getId()) ?? self::fail('The user is gone.');
    }

    private function reloadSession(WorkoutSession $session): WorkoutSession
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em->find(WorkoutSession::class, $session->getId()) ?? self::fail('The session is gone.');
    }
}
