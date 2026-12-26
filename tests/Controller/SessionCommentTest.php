<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Program;
use App\Entity\User;
use App\Entity\WorkoutSession;
use App\Enum\Locale;
use App\Enum\NotificationChannel;
use App\Enum\NotificationEvent;
use App\Message\CoachCommentNotice;
use App\MessageHandler\CoachCommentNoticeHandler;
use App\Tests\Support\CreatesCoachAthleteLinks;
use App\Tests\Support\CreatesExercises;
use App\Tests\Support\CreatesFrenchClient;
use App\Tests\Support\CreatesUsers;
use App\Tests\Support\LogsWorkoutSessions;
use App\Tests\Support\RegistersPushDevices;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Symfony\UX\LiveComponent\Test\TestLiveComponent;

/**
 * A coach comments a session from its review (C4, #39): stored, told to the athlete on their channels (§8), and
 * read by them on their home page, in their history and on the session's summary.
 */
final class SessionCommentTest extends WebTestCase
{
    use CreatesCoachAthleteLinks;
    use CreatesExercises;
    use CreatesFrenchClient;
    use CreatesUsers;
    use InteractsWithLiveComponents;
    use LogsWorkoutSessions;
    use RegistersPushDevices;

    private const string COMMENT = 'Descendez <b>moins</b> vite.';

    private KernelBrowser $client;
    private User $coach;
    private User $athlete;
    private WorkoutSession $session;
    /** @var list<array{url: string, headers: list<string>, body: string}> */
    private array $requests = [];

    protected function setUp(): void
    {
        $this->client = self::createFrenchClient();
        // One container for the whole test: its messages, its mails and its push service.
        $this->client->disableReboot();
        $this->coach = self::createUser('coach@session-comment.test', [User::ROLE_COACH], firstName: 'Camille', lastName: 'Coach');
        $this->athlete = self::createUser('athlete@session-comment.test', [User::ROLE_ATHLETE], Locale::Fr);
        self::createActiveLink($this->coach, $this->athlete);
        $program = new Program($this->athlete, $this->coach, 'Force', new \DateTimeImmutable('today'));
        $day = $program->addWeek()->publish()->addDay('Haut du corps');
        $day->addExercise(self::createExercise($this->coach, 'Comment Press'));
        $program->activate();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->persist($program);
        $em->flush();
        $this->session = self::logSession($day, 'now', [[8, '80']]);
        self::registerDevice($this->athlete, 'comment-phone');
        self::mockPushServices($this->requests);
    }

    public function testTheCoachCommentsAndTheAthleteIsToldAndFindsIt(): void
    {
        $this->client->loginUser($this->coach);
        $this->client->request('GET', $this->recap());
        self::assertSelectorTextSame('[data-test="session-comment-save"]', 'Envoyer le commentaire');

        $this->save($this->form(), '  '.self::COMMENT."\n");
        self::assertResponseRedirects($this->recap(), 303);
        $notices = $this->notices();
        $this->client->followRedirect();
        self::assertSelectorTextContains('[data-test="flash-success"]', 'Votre commentaire est envoyé.');
        self::assertSelectorTextSame('[data-test="session-comment-form"] textarea', self::COMMENT);

        $this->work($notices);
        $path = $this->recap().'?from=comment';
        self::assertCount(1, $this->requests);
        self::assertSame([
            'title' => 'Votre coach a commenté une séance',
            'body' => "Camille Coach a commenté votre séance «\u{a0}Haut du corps\u{a0}».",
            'path' => $path,
            'tag' => 'comment-'.$this->session->getId(),
        ], self::decrypt($this->requests[0]['body']));
        $mail = self::getMailerMessage();
        self::assertInstanceOf(TemplatedEmail::class, $mail);
        self::assertEmailAddressContains($mail, 'To', 'athlete@session-comment.test');
        self::assertEmailAddressContains($mail, 'Reply-To', 'coach@session-comment.test');
        self::assertEmailHtmlBodyContains($mail, 'href="http://localhost'.$path.'"');
        self::assertEmailHtmlBodyContains($mail, 'Lire le commentaire');
        self::assertEmailTextBodyContains($mail, 'http://localhost'.$path);
        // It may speak of their health: read in the app only.
        self::assertEmailTextBodyNotContains($mail, 'moins');
        self::assertEmailHtmlBodyNotContains($mail, 'moins');

        $this->client->loginUser($this->athlete);
        $this->client->request('GET', '/');
        self::assertSelectorTextSame('[data-test="last-session-comment"]', self::COMMENT);
        $this->client->request('GET', '/sessions');
        self::assertSelectorTextSame(\sprintf('[data-test="history-row-%d"] [data-test="history-commented"]', $this->session->getId()), 'Commentaire du coach');
        $this->client->request('GET', $path);
        self::assertSelectorTextSame('[data-test="workout-recap-comment-text"]', self::COMMENT);
        self::assertSelectorExists('[data-test="workout-recap-comment-date"]');
        self::assertSelectorNotExists('[data-test="session-comment-form"]', 'The athlete only reads it.');
    }

    public function testACommentIsCorrectedWithoutTellingAgainThenRemoved(): void
    {
        $this->client->loginUser($this->coach);
        $this->save($this->form(), self::COMMENT);
        $sent = $this->notices();
        $this->save($this->form(), 'Descendez en 3 secondes.');
        self::assertSame([], $this->notices());
        $this->client->followRedirect();
        self::assertSelectorTextContains('[data-test="flash-info"]', 'Votre commentaire est modifié.');

        $this->save($this->form(), ' ');
        $this->client->followRedirect();
        self::assertSelectorTextContains('[data-test="flash-info"]', 'Votre commentaire est retiré.');
        // Removed before the worker took it: nothing to read any more, nothing is sent.
        $this->work($sent);
        self::assertSame([], $this->requests);
        self::assertQueuedEmailCount(0);

        $this->client->loginUser($this->athlete);
        $this->client->request('GET', $this->recap());
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('[data-test="workout-recap-comment"]');
        $this->client->request('GET', '/sessions');
        self::assertSelectorNotExists('[data-test="history-commented"]');
    }

    public function testAnEmptyOrTooLongCommentIsRefused(): void
    {
        $this->client->loginUser($this->coach);

        $this->save($this->form(), ' ');
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('Écrivez votre commentaire.', (string) $this->client->getResponse()->getContent());
        $this->save($this->form(), str_repeat('a', WorkoutSession::NOTE_MAX_LENGTH + 1));
        self::assertResponseStatusCodeSame(422);
        self::assertSame([], $this->notices());
    }

    /**
     * @param list<NotificationChannel> $channels
     */
    #[DataProvider('channels')]
    public function testOnTheChannelsOfTheProfileOnly(array $channels, int $pushes, int $mails): void
    {
        $this->athlete->setNotificationChannels(NotificationEvent::CoachComment, $channels);
        self::getContainer()->get(EntityManagerInterface::class)->flush();
        $this->client->loginUser($this->coach);
        $this->save($this->form(), self::COMMENT);

        $this->work($this->notices());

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
        yield 'none' => [[], 0, 0];
    }

    public function testNobodyElseSendsTheCoachsForm(): void
    {
        $otherCoach = self::createUser('other-coach@session-comment.test', [User::ROLE_COACH]);

        foreach ([$otherCoach, $this->athlete] as $user) {
            // Rendered for the coach, sent by someone else.
            $this->client->loginUser($this->coach);
            $form = $this->form();
            $this->client->loginUser($user);
            self::assertSame(403, $form->call('save')->response()->getStatusCode());
            self::assertSame([], $this->notices());
        }
    }

    private function recap(): string
    {
        return \sprintf('/sessions/%d/recap', $this->session->getId());
    }

    private function form(): TestLiveComponent
    {
        $session = self::getContainer()->get(EntityManagerInterface::class)->find(WorkoutSession::class, $this->session->getId());
        $form = $this->createLiveComponent('SessionCommentForm', ['session' => $session], $this->client);
        // Its first rendering.
        $form->render();
        $this->client->catchExceptions(true);

        return $form;
    }

    private function save(TestLiveComponent $form, string $comment): void
    {
        $form->submitForm(['session_comment' => ['comment' => $comment]], 'save');
    }

    /**
     * What the worker does with the notices waiting.
     *
     * @param list<CoachCommentNotice> $notices
     */
    private function work(array $notices): void
    {
        self::assertCount(1, $notices);
        self::getContainer()->get(CoachCommentNoticeHandler::class)($notices[0]);
    }

    /**
     * Those of the last request: the next one empties the transport.
     *
     * @return list<CoachCommentNotice>
     */
    private function notices(): array
    {
        $transport = self::getContainer()->get('messenger.transport.async');
        self::assertInstanceOf(InMemoryTransport::class, $transport);

        return array_values(array_filter(
            array_map(static fn (Envelope $envelope): object => $envelope->getMessage(), $transport->getSent()),
            static fn (object $message): bool => $message instanceof CoachCommentNotice,
        ));
    }
}
