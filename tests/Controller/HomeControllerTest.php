<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Program;
use App\Entity\ProgramDay;
use App\Entity\User;
use App\Entity\WorkoutSession;
use App\Enum\Muscle;
use App\Tests\Support\CreatesExercises;
use App\Tests\Support\CreatesFrenchClient;
use App\Tests\Support\CreatesUsers;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;

final class HomeControllerTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use CreatesExercises;
    use CreatesFrenchClient;
    use CreatesUsers;

    public function testAuthenticatedHomeRendersSidebarLayout(): void
    {
        $client = self::createFrenchClient();
        $user = self::createUser('sidebar-test@sport-tracking.test', [User::ROLE_ATHLETE]);
        $client->loginUser($user);

        $client->request('GET', '/');

        self::assertResponseIsSuccessful();
        // sidebar-05 block: provider, sidebar, inset with trigger and breadcrumb.
        self::assertSelectorExists('[data-slot="sidebar-provider"] [data-slot="sidebar"]');
        self::assertSelectorExists('[data-slot="sidebar-inset"] [data-slot="sidebar-trigger"]');
        self::assertSelectorTextContains('[data-slot="breadcrumb-page"]', 'Accueil');
        // Current route is highlighted in the collapsible menu.
        self::assertSelectorTextContains('[data-slot="sidebar-menu-sub-button"][data-active="true"]', 'Accueil');
        // Footer shows the user and a working logout form.
        self::assertSelectorTextContains('[data-test="current-user"]', 'sidebar-test@sport-tracking.test');
        // sidebar-16 style user menu: avatar with initials, dropdown with a submitting logout item.
        self::assertSelectorTextContains('[data-slot="sidebar-footer"] [data-slot="avatar-fallback"]', 'SI');
        self::assertSelectorTextContains('[data-slot="sidebar-footer"] [data-slot="dropdown-menu-content"]', 'Sportif');
        self::assertSelectorExists('[data-slot="dropdown-menu-content"] form[action="/logout"] [data-slot="dropdown-menu-item"][type="submit"]');
        // The page is named in its title; no names in the profile yet: greeted by the start of the email.
        self::assertSelectorTextSame('main h1', 'Accueil');
        self::assertSelectorTextContains('[data-test="home-greeting"]', 'sidebar-test');
        // The phone's tab bar, its home tab current; an athlete has no coaching nor admin card.
        self::assertSelectorTextContains('[data-test="tab-bar"] [data-test="tab-home"][aria-current="page"]', 'Accueil');
        self::assertSelectorNotExists('[data-test="home-coaching"]');
        self::assertSelectorNotExists('[data-test="home-admin"]');
    }

    public function testACoachReachesTheirAthletesFromHome(): void
    {
        $client = self::createFrenchClient();
        $client->loginUser(self::createUser('home-coach@sport-tracking.test', [User::ROLE_COACH]));

        $crawler = $client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('[data-test="today-workout"]');
        $client->click($crawler->filter('[data-test="home-coaching-athletes"]')->link());
        self::assertResponseIsSuccessful();
        self::assertRouteSame('app_coaching_athlete_index');
        self::assertSelectorExists('[data-test="tab-athletes"][aria-current="page"]');
    }

    /**
     * The tab bar has no room for it either.
     */
    public function testACoachReachesTheirOwnSessionsFromHome(): void
    {
        $client = self::createFrenchClient();
        $client->loginUser(self::createUser('home-coach@sport-tracking.test', [User::ROLE_COACH]));

        $link = $client->request('GET', '/')->filter('[data-test="home-sessions"]');

        self::assertSame('Mes séances', $link->text());
        $client->click($link->link());
        self::assertResponseIsSuccessful();
        self::assertRouteSame('app_workout_session_index');
    }

    /**
     * The tab bar has no room for it: the home page is the only way there on a phone.
     */
    public function testACoachReachesTheirDashboardFromHome(): void
    {
        $client = self::createFrenchClient();
        $client->loginUser(self::createUser('home-coach@sport-tracking.test', [User::ROLE_COACH]));

        $crawler = $client->request('GET', '/');
        $link = $crawler->filter('[data-test="home-coaching-dashboard"]');

        self::assertSame('Tableau de bord coach', $link->text());
        $client->click($link->link());
        self::assertResponseIsSuccessful();
        self::assertRouteSame('app_coaching_dashboard');
    }

    public function testAnAdminReachesTheirTrainingCoachingAndAdministrationFromHome(): void
    {
        $client = self::createFrenchClient();
        $client->loginUser(self::createUser('home-admin@sport-tracking.test', [User::ROLE_ADMIN]));

        $crawler = $client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('[data-test="today-workout"]');
        self::assertSelectorExists('[data-test="home-coaching"]');
        self::assertSame('/admin/users', $crawler->filter('[data-test="home-admin-users"]')->attr('href'));
        self::assertSame('/exercises', $crawler->filter('[data-test="home-admin-exercises"]')->attr('href'));
    }

    public function testTheNextDayNotDoneIsSuggestedThenResumedThenTheFollowingOne(): void
    {
        $client = self::createFrenchClient();
        // Wednesday of week 1.
        self::mockTime('2026-12-02 10:00');
        $athlete = self::createUser('home-week@sport-tracking.test', [User::ROLE_ATHLETE]);
        [$push, $pull, $legs] = $this->createWeek($athlete);
        $client->loginUser($athlete);

        // Push first, summed up: 3 × 45 s + 4 × 165 s = 13 min 15 s; its muscles, the most sets first.
        $crawler = $client->request('GET', '/');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('[data-test="workout-suggested"] h3', 'Push');
        self::assertSelectorTextSame('[data-test="workout-summary"]', '2 exercices, environ 15 min');
        self::assertSelectorTextSame('[data-test="workout-muscles"]', 'Dos, Pectoraux');
        self::assertSelectorTextSame('[data-test="workout-suggested"] [data-test="workout-start"]', 'Lancer');
        self::assertSelectorNotExists('[data-test="workout-resume"]');
        // The other days can be launched too.
        self::assertSame([$pull->getId(), $legs->getId()], $this->otherDayIds($crawler));
        self::assertSelectorExists(\sprintf('[data-test="workout-day-%d"] [data-test="workout-start"][aria-label="Lancer Pull"]', $pull->getId()));
        self::assertSelectorNotExists('[data-test="workout-day-done"]');
        $this->assertWeekProgress('Aucun jour fait sur 3', 0);
        self::assertSelectorNotExists('[data-test="last-session"]');

        // Launched, then left on pause: resumed, not launched, the progress still there.
        $client->submit($crawler->filter('[data-test="workout-suggested"] form')->form());
        self::assertResponseRedirects();
        $crawler = $client->request('GET', '/');
        self::assertAnySelectorTextSame('[data-test="today-workout"] p', 'Séance en pause : Push (Split)');
        self::assertSelectorTextSame('[data-test="workout-resume"]', 'Reprendre la séance');
        self::assertSelectorNotExists('[data-test="workout-start"]');
        self::assertSelectorNotExists('[data-test="workout-suggested"]');
        $this->assertWeekProgress('Aucun jour fait sur 3', 0);

        // Finished: Pull is next, Push is done and can be played again.
        $crawler = $client->click($crawler->filter('[data-test="workout-resume"]')->link());
        $client->submit($crawler->filter('[data-test="workout-finish-form"]')->form());
        self::assertResponseRedirects();
        $recap = $client->getResponse()->headers->get('Location');
        $crawler = $client->request('GET', '/');
        self::assertSelectorTextSame('[data-test="workout-suggested"] h3', 'Pull');
        self::assertSelectorTextSame('[data-test="workout-summary"]', '1 exercice, environ 5 min');
        self::assertSelectorTextSame('[data-test="workout-muscles"]', 'Biceps');
        self::assertSame([$push->getId(), $legs->getId()], $this->otherDayIds($crawler));
        self::assertSelectorCount(1, '[data-test="workout-day-done"]');
        self::assertSelectorTextSame(\sprintf('[data-test="workout-day-%d"] [data-test="workout-day-done"]', $push->getId()), 'Fait');
        self::assertSelectorExists(\sprintf('[data-test="workout-day-%d"] [data-test="workout-start"]', $push->getId()));
        $this->assertWeekProgress('1 jour fait sur 3', 33);

        // It is the last session, without a comment yet.
        self::assertSelectorTextContains('[data-test="last-session-recap"]', 'Push');
        self::assertSelectorTextSame('[data-test="last-session-date"]', 'Terminée le 2 décembre 2026');
        self::assertSame($recap, $crawler->filter('[data-test="last-session-recap"]')->attr('href'));
        self::assertSelectorNotExists('[data-test="last-session-comment"]');
    }

    public function testADayWithoutExercisesIsSuggestedWithoutAnEstimate(): void
    {
        $client = self::createFrenchClient();
        self::mockTime('2026-12-02 10:00');
        $athlete = self::createUser('home-week@sport-tracking.test', [User::ROLE_ATHLETE]);
        [$push, $pull] = $this->createWeek($athlete);
        $this->play($push, '2026-12-01 10:00', 'finish');
        $this->play($pull, '2026-12-01 18:00', 'finish');
        $client->loginUser($athlete);

        $client->request('GET', '/');

        self::assertSelectorTextSame('[data-test="workout-suggested"] h3', 'Legs');
        self::assertSelectorTextSame('[data-test="workout-summary"]', 'Aucun exercice');
        self::assertSelectorNotExists('[data-test="workout-muscles"]');
        $this->assertWeekProgress('2 jours faits sur 3', 67);
    }

    public function testAWeekDoneSaysSoAndItsDaysCanBePlayedAgain(): void
    {
        $client = self::createFrenchClient();
        self::mockTime('2026-12-04 10:00');
        $athlete = self::createUser('home-week@sport-tracking.test', [User::ROLE_ATHLETE]);
        [$push, $pull, $legs] = $this->createWeek($athlete);
        // The latest one ended is stored first; the one abandoned after it is not a last session.
        $last = $this->play($legs, '2026-12-03 10:00', 'finish', 'Descendez <b>moins</b> vite.');
        $this->play($push, '2026-12-01 10:00', 'finish', 'Un ancien commentaire.');
        $this->play($pull, '2026-12-02 10:00', 'finish');
        $this->play($pull, '2026-12-03 18:00', 'abandon');
        $client->loginUser($athlete);

        $crawler = $client->request('GET', '/');

        self::assertSelectorTextSame('[data-test="workout-week-done"]', 'Tous les jours de la semaine sont faits. Vous pouvez en refaire un.');
        self::assertSelectorNotExists('[data-test="workout-suggested"]');
        self::assertSelectorNotExists('[data-test="workout-none"]');
        self::assertSame([$push->getId(), $pull->getId(), $legs->getId()], $this->otherDayIds($crawler));
        self::assertSelectorCount(3, '[data-test="workout-day-done"]');
        $this->assertWeekProgress('3 jours faits sur 3', 100);
        self::assertSelectorTextContains('[data-test="last-session-recap"]', 'Legs');
        self::assertSame(\sprintf('/sessions/%d/recap', $last->getId()), $crawler->filter('[data-test="last-session-recap"]')->attr('href'));
        self::assertSelectorTextSame('[data-test="last-session-date"]', 'Terminée le 3 décembre 2026');
        // The coach's comment as plain text.
        self::assertSelectorTextSame('[data-test="last-session-comment"]', 'Descendez <b>moins</b> vite.');

        $client->submit($crawler->filter(\sprintf('[data-test="workout-day-%d"] form', $push->getId()))->form());
        self::assertResponseRedirects();
        // Its check-in first (A3), skipped.
        $client->click($client->followRedirect()->filter('a[data-test="wellness-skip"]')->link());
        self::assertSelectorTextSame('h1[data-test="workout-day"]', 'Push');
    }

    public function testNothingToLaunchWithoutADayInThePublishedWeek(): void
    {
        $client = self::createFrenchClient();
        $athlete = self::createUser('home-week@sport-tracking.test', [User::ROLE_ATHLETE]);
        $program = new Program($athlete, $athlete, 'Split', new \DateTimeImmutable('today'));
        $program->addWeek()->publish();
        $program->activate();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->persist($program);
        $em->flush();
        $client->loginUser($athlete);

        $client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('[data-test="workout-none"]', 'Aucune séance à lancer pour le moment.');
        self::assertSelectorNotExists('[data-test="workout-week-done"]');
        self::assertSelectorNotExists('[data-test="workout-week"]');
        self::assertSelectorNotExists('[data-test="last-session"]');
    }

    /**
     * An active program from Monday 30 November 2026, its week 1 published: Push (a block of two exercises),
     * Pull (one) and Legs (none).
     *
     * @return array{ProgramDay, ProgramDay, ProgramDay}
     */
    private function createWeek(User $athlete): array
    {
        $program = new Program($athlete, $athlete, 'Split', new \DateTimeImmutable('2026-11-30'));
        $week = $program->addWeek()->publish();
        [$push, $pull, $legs] = [$week->addDay('Push'), $week->addDay('Pull'), $week->addDay('Legs')];
        $press = $push->addExercise(self::createExercise($athlete, 'Press', Muscle::Chest));
        $press->getPrescription()->setSets(3)->setReps(8)->setRestSeconds(0);
        $row = $push->addExercise(self::createExercise($athlete, 'Row', Muscle::Back));
        $row->getPrescription()->setSets(4)->setReps(8)->setRestSeconds(120);
        // One block: the session ends on its first screen.
        $push->groupExercises([$press, $row]);
        $pull->addExercise(self::createExercise($athlete, 'Curl', Muscle::Biceps))->getPrescription()->setSets(3)->setReps(10)->setRestSeconds(60);
        $program->activate();

        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->persist($program);
        $em->flush();

        return [$push, $pull, $legs];
    }

    /**
     * A session of week 1, ended an hour after $startedAt.
     *
     * @param 'finish'|'abandon' $end
     */
    private function play(ProgramDay $day, string $startedAt, string $end, ?string $coachComment = null): WorkoutSession
    {
        $start = new \DateTimeImmutable($startedAt);
        $session = WorkoutSession::start($day, 1, $start);
        $session->{$end}($start->modify('+1 hour'));
        // No screen writes it yet (#39).
        new \ReflectionProperty(WorkoutSession::class, 'coachComment')->setValue($session, $coachComment);
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->persist($session);
        $em->flush();

        return $session;
    }

    /**
     * @return list<int> the days listed under the week's progress, in their order
     */
    private function otherDayIds(Crawler $crawler): array
    {
        return $crawler->filter('[data-test="workout-week"] [data-slot="item"][data-test^="workout-day-"]')
            ->each(static fn (Crawler $row): int => (int) substr((string) $row->attr('data-test'), \strlen('workout-day-')));
    }

    private function assertWeekProgress(string $text, int $percent): void
    {
        self::assertSelectorTextSame('[data-test="workout-week-progress"]', $text);
        self::assertSelectorExists(\sprintf('[data-test="workout-week"] [role="progressbar"][aria-valuenow="%d"]', $percent));
    }
}
