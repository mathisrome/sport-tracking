<?php

declare(strict_types=1);

namespace App\Tests\Controller\Coaching;

use App\Entity\Program;
use App\Entity\User;
use App\Entity\WorkoutSession;
use App\Tests\Support\CreatesCoachAthleteLinks;
use App\Tests\Support\CreatesFrenchClient;
use App\Tests\Support\CreatesUsers;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * C1 · The coach's dashboard through HTTP: their active athletes, the latest completed sessions, and the
 * ways out to an athlete, a session and the invitation.
 */
final class DashboardControllerTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use CreatesCoachAthleteLinks;
    use CreatesFrenchClient;
    use CreatesUsers;

    private KernelBrowser $client;
    private User $coach;

    protected function setUp(): void
    {
        $this->client = self::createFrenchClient();
        $this->coach = self::createUser('coach@dashboard-controller.test', [User::ROLE_COACH], firstName: 'Camille', lastName: 'Coach');
    }

    public function testCoachSeesTheirAthletesAndTheLatestSessions(): void
    {
        // Wednesday of the program's week 1.
        self::mockTime('2026-12-02 10:00');
        $athlete = $this->createAthlete('Sacha');
        self::createActiveLink($this->coach, $athlete);
        $session = $this->createCompletedSession($athlete);

        $this->client->loginUser($this->coach);
        $crawler = $this->client->request('GET', '/coaching');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('main h1', 'Tableau de bord coach');
        $row = $crawler->filter(\sprintf('[data-test="dashboard-athlete-%d"]', $athlete->getId()));
        self::assertSame('Sacha Sportif', $row->filter('[data-test="athlete-name"]')->text());
        self::assertSame('Force', $row->filter('[data-test="athlete-program"]')->text());
        self::assertSame('Jours faits cette semaine : 1 sur 2', $row->filter('[data-test="athlete-week"]')->text());
        self::assertSame('Dernière séance le 1 déc. 2026', $row->filter('[data-test="athlete-last-session"]')->text());
        self::assertSame('/coaching/athletes/'.$athlete->getId(), $row->filter('a')->attr('href'));

        $feed = $crawler->filter(\sprintf('[data-test="dashboard-session-%d"]', $session->getId()));
        foreach (['Sacha Sportif', 'Haut du corps', 'Force', 'Semaine 1', '1 déc. 2026'] as $text) {
            self::assertStringContainsString($text, $feed->text());
        }
        self::assertSame('/sessions/'.$session->getId().'/recap', $feed->filter('a')->attr('href'));

        // The three ways out open for the coach.
        foreach ([$row->filter('a'), $feed->filter('a'), $crawler->filter('[data-test="dashboard-invite"]')] as $link) {
            $this->client->click($link->link());
            self::assertResponseIsSuccessful();
        }
        self::assertRouteSame('app_coaching_athlete_invite');
    }

    public function testAnAthleteWithoutProgramNorSession(): void
    {
        $athlete = $this->createAthlete('Sacha');
        self::createActiveLink($this->coach, $athlete);

        $this->client->loginUser($this->coach);
        $crawler = $this->client->request('GET', '/coaching');

        $row = $crawler->filter(\sprintf('[data-test="dashboard-athlete-%d"]', $athlete->getId()));
        self::assertSame('Aucun programme actif de votre part', $row->filter('[data-test="athlete-program"]')->text());
        self::assertCount(0, $row->filter('[data-test="athlete-week"]'));
        self::assertSame('Aucune séance terminée sur vos programmes', $row->filter('[data-test="athlete-last-session"]')->text());
        self::assertSelectorTextContains('[data-test="dashboard-no-session"]', 'Aucune séance terminée sur vos programmes');
        self::assertSelectorNotExists('[data-test="dashboard-no-athlete"]');
    }

    public function testAProgramWithoutAPublishedWeekPlansNothing(): void
    {
        $athlete = $this->createAthlete('Sacha');
        self::createActiveLink($this->coach, $athlete);
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->persist(new Program($athlete, $this->coach, 'Force', new \DateTimeImmutable('2026-11-30'))->activate());
        $em->flush();

        $this->client->loginUser($this->coach);
        $this->client->request('GET', '/coaching');

        self::assertSelectorTextSame('[data-test="athlete-program"]', 'Force');
        self::assertSelectorTextSame('[data-test="athlete-week"]', 'Aucun jour prévu cette semaine');
    }

    public function testCoachOnlySeesTheirActiveAthletes(): void
    {
        $mine = $this->createAthlete('Sacha');
        self::createActiveLink($this->coach, $mine);
        $otherCoach = self::createUser('other-coach@dashboard-controller.test', [User::ROLE_COACH]);
        $foreign = $this->createAthlete('Autre');
        self::createActiveLink($otherCoach, $foreign);
        $former = $this->createAthlete('Ancien');
        self::persistLink(self::activeLink($this->coach, $former)->end());
        $invited = $this->createAthlete('Invitation');
        self::createInvitation($this->coach, (string) $invited->getEmail());
        $sessions = array_map($this->createCompletedSession(...), [$mine, $foreign, $former, $invited]);

        $this->client->loginUser($this->coach);
        $crawler = $this->client->request('GET', '/coaching');

        self::assertSame(
            ['dashboard-athlete-'.$mine->getId()],
            $crawler->filter('[data-test="dashboard-athletes"] [role="listitem"]')->extract(['data-test']),
        );
        self::assertSame(
            ['dashboard-session-'.$sessions[0]->getId()],
            $crawler->filter('[data-test="dashboard-sessions"] [role="listitem"]')->extract(['data-test']),
        );
        foreach ([$foreign, $former, $invited] as $user) {
            self::assertStringNotContainsString($user->getDisplayName(), $crawler->filter('main')->text());
            self::assertStringNotContainsString((string) $user->getEmail(), $crawler->filter('main')->text());
        }
    }

    public function testACoachWithoutAthleteIsInvitedToAddOne(): void
    {
        $this->client->loginUser($this->coach);
        $this->client->request('GET', '/coaching');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[data-test="dashboard-no-athlete"]', 'Vous ne suivez encore aucun athlète.');
        self::assertSelectorExists('[data-test="dashboard-invite"][href="/coaching/athletes/invite"]');
        self::assertSelectorNotExists('[data-test="dashboard-sessions"]');
    }

    private function createAthlete(string $firstName): User
    {
        return self::createUser(strtolower($firstName).'@dashboard-controller.test', [User::ROLE_ATHLETE], firstName: $firstName, lastName: 'Sportif');
    }

    /**
     * The first of the two days of the athlete's active program, completed on 1 December 2026.
     */
    private function createCompletedSession(User $athlete): WorkoutSession
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $program = new Program($athlete, $this->coach, 'Force', new \DateTimeImmutable('2026-11-30'))->activate();
        $week = $program->addWeek()->publish();
        $day = $week->addDay('Haut du corps');
        $week->addDay('Bas du corps');
        $session = WorkoutSession::start($day, 1, new \DateTimeImmutable('2026-12-01 17:00'))->finish(new \DateTimeImmutable('2026-12-01 18:00'));
        $em->persist($program);
        $em->persist($session);
        $em->flush();

        return $session;
    }
}
