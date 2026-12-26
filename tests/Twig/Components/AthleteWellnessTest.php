<?php

declare(strict_types=1);

namespace App\Tests\Twig\Components;

use App\Entity\Program;
use App\Entity\ProgramDay;
use App\Entity\User;
use App\Entity\WellnessCheckIn;
use App\Entity\WorkoutSession;
use App\Enum\WellnessCriterion;
use App\Enum\WellnessRating;
use App\Service\HealthDataConsent;
use App\Tests\Support\CreatesCoachAthleteLinks;
use App\Tests\Support\CreatesExercises;
use App\Tests\Support\CreatesFrenchClient;
use App\Tests\Support\CreatesUsers;
use App\Tests\Support\LogsWorkoutSessions;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * C2 · The "Bien-être" tab of an athlete's page (#36): a curve per criterion over every session with a check-in.
 * Which sessions the coach may read: CoachAccessScopeTest.
 */
final class AthleteWellnessTest extends WebTestCase
{
    use CreatesCoachAthleteLinks;
    use CreatesExercises;
    use CreatesFrenchClient;
    use CreatesUsers;
    use LogsWorkoutSessions;

    private KernelBrowser $client;
    private User $coach;
    private User $athlete;
    private ProgramDay $day;

    protected function setUp(): void
    {
        $this->client = self::createFrenchClient();
        // First: deleting the athlete deletes the sessions that hold the coach's exercise.
        $this->athlete = self::createUser('athlete@athlete-wellness.test', [User::ROLE_ATHLETE]);
        $this->coach = self::createUser('coach@athlete-wellness.test', [User::ROLE_COACH]);
        self::createActiveLink($this->coach, $this->athlete, '2026-06-01');

        $program = new Program($this->athlete, $this->coach, 'Force', new \DateTimeImmutable('2026-06-01'));
        $this->day = $program->addWeek()->publish()->addDay('Push');
        $this->day->addExercise(self::createExercise($this->coach, 'Bench Press'))->getPrescription()->setSets(3)->setReps(6, 8);
        $program->activate();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->persist($program);
        $em->flush();
    }

    public function testEachCriterionHasItsCurveOverEverySessionWithACheckIn(): void
    {
        $first = $this->checkIn('2026-06-02 18:00', [WellnessCriterion::Sleep->value => WellnessRating::Good, WellnessCriterion::Stress->value => WellnessRating::VeryGood]);
        self::logSession($this->day, '2026-06-04 18:00', [[10, '80']]);
        $second = $this->checkIn('2026-06-06 18:00', [WellnessCriterion::Stress->value => WellnessRating::Average]);
        // Not finished: its check-in counts too.
        $last = $this->checkIn('2026-06-08 18:00', [WellnessCriterion::Sleep->value => WellnessRating::Bad], completed: false);

        $tab = $this->openTab();

        self::assertSame(
            array_map(static fn (WellnessCriterion $criterion): string => 'wellness-curve-'.$criterion->value, WellnessCriterion::cases()),
            $tab->filter('[data-test^="wellness-curve-"]')->extract(['data-test']),
        );
        $sleep = $tab->filter('[data-test="wellness-curve-sleep"]');
        self::assertSame('2/5, mauvais 8 juin 2026, Push', $sleep->filter('[data-test="wellness-readout"]')->text());
        self::assertSame(
            [['0', '2 juin 2026, Push : 4/5, bon'], ['2', '8 juin 2026, Push : 2/5, mauvais']],
            $sleep->filter('[data-progress-chart-target="point"]')->extract(['data-index', 'data-text']),
        );
        $view = json_decode((string) $sleep->filter('canvas')->attr('data-symfony--ux-chartjs--chart-view-value'), true, flags: \JSON_THROW_ON_ERROR);
        self::assertSame([4, null, 2], $view['data']['datasets'][0]['data']);
        self::assertSame('Non renseigné', $tab->filter('[data-test="wellness-curve-mood"] [data-test="wellness-unrated"]')->text());
        self::assertCount(0, $tab->filter('[data-test="wellness-curve-mood"] canvas'));

        // The figures: the latest session first, not the one without a check-in.
        self::assertSame(
            array_map(static fn (WorkoutSession $session): string => 'wellness-session-'.$session->getId(), [$last, $second, $first]),
            $tab->filter('[data-test^="wellness-session-"]')->extract(['data-test']),
        );
        self::assertSame(['—', '2/5', '—', '—', '—', '—', '—', '—', ''], $tab->filter('[data-test="wellness-session-'.$last->getId().'"] td:not(:first-child)')->each(static fn (Crawler $cell): string => $cell->text()));
    }

    public function testASessionOpenedFromItsCheckInLeadsBackToTheTab(): void
    {
        $this->checkIn('2026-06-02 18:00', [WellnessCriterion::Sleep->value => WellnessRating::Good]);
        // In progress: no review yet, its page opens instead.
        $this->checkIn('2026-06-08 18:00', [WellnessCriterion::Sleep->value => WellnessRating::Bad], completed: false);

        $links = $this->openTab()->filter('[data-test="wellness-open"]')->extract(['href']);

        self::assertCount(2, $links);
        $this->client->followRedirects();
        foreach ($links as $link) {
            $crawler = $this->client->request('GET', $link);
            self::assertResponseIsSuccessful();
            self::assertCount(1, $crawler->filter(\sprintf('main a[href="/coaching/athletes/%d?tab=wellness"]', $this->athlete->getId())), $link);
        }
        // Another way in keeps its own way back.
        $crawler = $this->client->request('GET', (string) strtok($links[1], '?'));
        self::assertCount(1, $crawler->filter(\sprintf('main a[href="/coaching/athletes/%d?tab=sessions"]', $this->athlete->getId())));
    }

    public function testNothingIsLeftOnceTheAthleteWithdrawsTheirConsent(): void
    {
        $this->checkIn('2026-06-02 18:00', [WellnessCriterion::Sleep->value => WellnessRating::Good]);
        self::getContainer()->get(HealthDataConsent::class)->refuse($this->athlete);

        $tab = $this->openTab();

        self::assertCount(1, $tab->filter('[data-test="wellness-empty"]'));
        self::assertCount(0, $tab->filter('canvas'));
    }

    private function openTab(): Crawler
    {
        $this->client->loginUser($this->coach);
        $crawler = $this->client->request('GET', '/coaching/athletes/'.$this->athlete->getId().'?tab=wellness');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('[data-test="athlete-tab-wellness"][aria-selected="true"]');

        return $crawler->filter('[data-test="athlete-wellness"]');
    }

    /**
     * A session with a check-in before it.
     *
     * @param array<string, WellnessRating> $ratings by criterion
     */
    private function checkIn(string $startedAt, array $ratings, bool $completed = true): WorkoutSession
    {
        $session = self::logSession($this->day, $startedAt, [[10, '80']], completed: $completed);
        $checkIn = new WellnessCheckIn($session);
        foreach ($ratings as $criterion => $rating) {
            $checkIn->rate(WellnessCriterion::from($criterion), $rating);
        }
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->persist($checkIn);
        $em->flush();

        return $session;
    }
}
