<?php

declare(strict_types=1);

namespace App\Tests\MessageHandler;

use App\Entity\Program;
use App\Entity\User;
use App\Enum\Locale;
use App\Enum\NotificationChannel;
use App\Enum\NotificationEvent;
use App\Message\PublicationNotice;
use App\MessageHandler\PublicationNoticeHandler;
use App\Service\ProgramEditor;
use App\Tests\Support\CreatesCoachAthleteLinks;
use App\Tests\Support\CreatesUsers;
use App\Tests\Support\RegistersPushDevices;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

/**
 * What an athlete receives when their coach publishes their program or a week of it (§8, #31): from the
 * publication to the push service, simulated, and to the queued mail.
 */
final class PublicationNoticeTest extends WebTestCase
{
    use CreatesCoachAthleteLinks;
    use CreatesUsers;
    use RegistersPushDevices;

    private KernelBrowser $client;
    private User $coach;
    private User $athlete;
    private Program $program;
    /** @var list<array{url: string, headers: list<string>, body: string}> */
    private array $requests = [];

    protected function setUp(): void
    {
        $this->client = self::createClient();
        // One container for the whole test: its messages, its mails and its push service.
        $this->client->disableReboot();
        $this->coach = self::createUser('coach@publication-notice.test', [User::ROLE_COACH], firstName: 'Camille', lastName: 'Coach');
        $this->athlete = self::createUser('athlete@publication-notice.test', [User::ROLE_ATHLETE], Locale::Fr, firstName: 'Alex', lastName: 'Athlete');
        self::createActiveLink($this->coach, $this->athlete);
        $this->program = $this->program($this->athlete);
        self::registerDevice($this->athlete, 'publication-phone');
        self::mockPushServices($this->requests);
    }

    public function testTheCoachPublishesAWeekAndTheAthleteOpensItFromTheirNotification(): void
    {
        $this->follow();
        $this->client->loginUser($this->coach);
        $crawler = $this->client->request('GET', '/programs/'.$this->program->getId().'/edit?week=2');
        $this->client->submit($crawler->filter('[data-test="week-publish"]')->form());
        self::assertResponseRedirects('/programs/'.$this->program->getId().'/edit?week=2');

        $this->work();

        $path = '/programs/'.$this->program->getId().'?week=2';
        self::assertCount(1, $this->requests);
        self::assertContains('TTL: 604800', $this->requests[0]['headers']);
        self::assertSame([
            'title' => 'Semaine 2 publiée',
            'body' => "Camille Coach a publié la semaine 2 de votre programme «\u{a0}Force & <Volume>\u{a0}».",
            'path' => $path,
            'tag' => 'program-'.$this->program->getId(),
        ], self::decrypt($this->requests[0]['body']));

        $mail = $this->mail();
        self::assertEmailAddressContains($mail, 'To', 'athlete@publication-notice.test');
        self::assertEmailAddressContains($mail, 'Reply-To', 'coach@publication-notice.test');
        self::assertEmailSubjectContains($mail, 'Semaine 2 publiée');
        self::assertEmailTextBodyContains($mail, "votre programme «\u{a0}Force & <Volume>\u{a0}».");
        self::assertEmailTextBodyContains($mail, 'http://localhost'.$path);
        self::assertEmailHtmlBodyContains($mail, 'Force &amp; &lt;Volume&gt;');
        self::assertEmailHtmlBodyContains($mail, 'href="http://localhost'.$path.'"');
        self::assertEmailHtmlBodyContains($mail, 'href="http://localhost/profile"');

        $this->client->loginUser($this->athlete);
        $this->client->request('GET', $path);
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('[data-test="week-link-2"][aria-current="page"]');
    }

    public function testThePublicationOfTheProgramTellsItOnceWithItsWeeks(): void
    {
        $this->publishWeek(1);
        self::assertSame([], $this->notices(), 'Nothing to follow before the program is published.');

        $this->editor()->publish($this->program);
        $this->work();

        self::assertCount(1, $this->requests);
        $notification = self::decrypt($this->requests[0]['body']);
        self::assertSame('Votre programme est publié', $notification['title']);
        self::assertSame("Camille Coach a publié votre programme «\u{a0}Force & <Volume>\u{a0}».", $notification['body']);
        self::assertSame('/programs/'.$this->program->getId().'?week=1', $notification['path']);
        self::assertEmailSubjectContains($this->mail(), 'Votre programme est publié');
    }

    /**
     * @param list<NotificationChannel> $channels
     */
    #[DataProvider('channels')]
    public function testOnTheChannelsOfTheProfileOnly(array $channels, int $pushes, int $mails): void
    {
        $this->athlete->setNotificationChannels(NotificationEvent::WeekPublished, $channels);
        $this->follow();

        $this->publishWeek(2);
        $this->work();

        self::assertCount($pushes, $this->requests);
        self::assertQueuedEmailCount($mails);
    }

    /**
     * @return iterable<string, array{list<NotificationChannel>, int, int}>
     */
    public static function channels(): iterable
    {
        yield 'push only' => [[NotificationChannel::Push], 1, 0];
        yield 'mail only' => [[NotificationChannel::Email], 0, 1];
        yield 'both' => [NotificationChannel::cases(), 1, 1];
        yield 'none' => [[], 0, 0];
    }

    public function testInTheLanguageOfTheAthlete(): void
    {
        $this->athlete->setLocale(Locale::En);
        $this->follow();

        $this->publishWeek(2);
        $this->work();

        self::assertSame('Week 2 published', self::decrypt($this->requests[0]['body'])['title']);
        self::assertEmailSubjectContains($this->mail(), 'Week 2 published');
        self::assertEmailHtmlBodyContains($this->mail(), 'View the program');
    }

    public function testPublishingAgainTellsNothing(): void
    {
        $this->follow();

        $this->publishWeek(1);
        $this->editor()->publish($this->program);

        self::assertSame([], $this->notices());
    }

    public function testWhoeverPublishesTheirOwnProgramIsToldNothing(): void
    {
        $own = $this->program($this->coach);
        $this->editor()->publishWeek($own->getWeeks()[0] ?? self::fail());
        $this->editor()->publish($own);
        $this->editor()->publishWeek($own->getWeeks()[1] ?? self::fail());

        self::assertSame([], $this->notices());
    }

    public function testNothingIsSentOnceTheProgramIsArchivedOrTheAccountDeactivated(): void
    {
        $this->follow();
        $this->publishWeek(2);
        $this->athlete->setActive(false);
        $this->work();

        $this->athlete->setActive(true);
        $this->editor()->archive($this->program);
        $this->work();
        self::getContainer()->get(PublicationNoticeHandler::class)(new PublicationNotice(\PHP_INT_MAX));

        self::assertSame([], $this->requests);
        self::assertQueuedEmailCount(0);
    }

    /** A draft program by the coach, with two draft weeks. */
    private function program(User $athlete): Program
    {
        $program = new Program($athlete, $this->coach, 'Force & <Volume>', new \DateTimeImmutable('today'));
        $program->addWeek()->addDay('Upper');
        $program->addWeek()->addDay('Upper');
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->persist($program);
        $em->flush();

        return $program;
    }

    /** The athlete already follows the program, on its week 1. */
    private function follow(): void
    {
        ($this->program->getWeek(1) ?? self::fail())->publish();
        $this->program->activate();
        self::getContainer()->get(EntityManagerInterface::class)->flush();
    }

    private function publishWeek(int $number): void
    {
        $this->editor()->publishWeek($this->program->getWeek($number) ?? self::fail());
    }

    /** What the worker does with the notices waiting. */
    private function work(): void
    {
        $notices = $this->notices();
        self::assertNotSame([], $notices);
        foreach ($notices as $notice) {
            self::getContainer()->get(PublicationNoticeHandler::class)($notice);
        }
    }

    /**
     * @return list<PublicationNotice>
     */
    private function notices(): array
    {
        $transport = self::getContainer()->get('messenger.transport.async');
        self::assertInstanceOf(InMemoryTransport::class, $transport);
        $messages = [];
        foreach ($transport->getSent() as $envelope) {
            if ($envelope->getMessage() instanceof PublicationNotice) {
                $messages[] = $envelope->getMessage();
            }
        }

        return $messages;
    }

    private function mail(): TemplatedEmail
    {
        $mail = self::getMailerMessage();
        self::assertInstanceOf(TemplatedEmail::class, $mail);

        return $mail;
    }

    private function editor(): ProgramEditor
    {
        return self::getContainer()->get(ProgramEditor::class);
    }
}
