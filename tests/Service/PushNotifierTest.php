<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Dto\PushNotification;
use App\Entity\PushSubscription;
use App\Entity\User;
use App\Message\PushRetry;
use App\MessageHandler\PushRetryHandler;
use App\Repository\PushSubscriptionRepository;
use App\Service\PushNotifier;
use App\Tests\Support\CreatesUsers;
use App\Tests\Support\RegistersPushDevices;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\ErrorHandler\BufferingLogger;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

/**
 * What leaves for the push services (§5.7, #30), whose answers are simulated.
 */
final class PushNotifierTest extends KernelTestCase
{
    use CreatesUsers;
    use RegistersPushDevices;

    private User $user;

    protected function setUp(): void
    {
        $this->user = self::createUser('athlete@push-notifier.test', [User::ROLE_ATHLETE]);
    }

    public function testEachDeviceGetsTheNotificationEncryptedAndSigned(): void
    {
        self::registerDevice($this->user, 'notifier-phone');
        self::registerDevice($this->user, 'notifier-tablet');
        $requests = [];
        self::mockPushServices($requests);

        // Symfony turns a notice into an exception on a dev stack, and logs an error in production.
        $errors = [];
        set_error_handler(static function (int $level, string $message) use (&$errors): bool {
            $errors[] = $message;

            return true;
        });
        try {
            $this->send();
        } finally {
            restore_error_handler();
        }
        self::assertSame([], $errors);

        self::assertEqualsCanonicalizing([self::endpoint('notifier-phone'), self::endpoint('notifier-tablet')], array_column($requests, 'url'));
        foreach ($requests as $request) {
            $headers = strtolower(implode("\n", $request['headers']));
            self::assertStringContainsString('ttl: 60', $headers);
            self::assertStringContainsString('urgency: high', $headers);
            // Apple refuses what isn't base64url that decodes, or is over 32 characters.
            self::assertMatchesRegularExpression('/^topic: [\w-]{32}$/m', $headers);
            self::assertStringContainsString('content-encoding: aes128gcm', $headers);
            self::assertStringContainsString('authorization: vapid t=', $headers);
            self::assertStringNotContainsString('Rest over', $request['body'], 'Unreadable for the push service.');
            self::assertSame(['title' => 'Rest over', 'body' => 'A, Squat, set 2', 'path' => '/sessions/1', 'tag' => 'rest-1'], self::decrypt($request['body']));
        }
    }

    public function testADeviceThatIsGoneIsRemovedAndTheOthersAreStillReached(): void
    {
        // The latest registered is sent to first.
        self::registerDevice($this->user, 'notifier-kept');
        self::registerDevice($this->user, 'notifier-down');
        self::registerDevice($this->user, 'notifier-gone');
        $requests = [];
        self::mockPushServices($requests, [410, 500]);

        $this->send();

        self::assertCount(3, $requests);
        self::assertSame([self::endpoint('notifier-down'), self::endpoint('notifier-kept')], $this->endpoints(), 'A push service down for a moment loses nobody.');
    }

    public function testAPushServiceThatDoesNotAnswerStopsNobody(): void
    {
        self::registerDevice($this->user, 'notifier-answers');
        self::registerDevice($this->user, 'notifier-silent');
        $requests = [];
        self::getContainer()->set('http_client', new MockHttpClient(static function (string $method, string $url, array $options) use (&$requests): MockResponse {
            $requests[] = [$url, $options['max_duration'], $options['max_redirects']];

            return str_ends_with($url, 'silent') ? new MockResponse('', ['error' => 'Timeout']) : new MockResponse('', ['http_code' => 201]);
        }));

        $this->send();

        self::assertSame([[self::endpoint('notifier-silent'), 3.0, 0], [self::endpoint('notifier-answers'), 3.0, 0]], $requests);
        self::assertCount(2, $this->endpoints());
    }

    public function testARefusalIsLoggedWithItsReasonAndWithoutTheAddress(): void
    {
        self::registerDevice($this->user, 'notifier-refused');
        self::getContainer()->set('http_client', new MockHttpClient(new MockResponse('BadJwtToken for /fcm/send/notifier-refused', ['http_code' => 403])));
        $logger = new BufferingLogger();
        self::getContainer()->set('logger', $logger);

        $this->send();

        $refusals = array_values(array_filter($logger->cleanLogs(), static fn (array $log): bool => 'warning' === $log[0]));
        self::assertCount(1, $refusals);
        self::assertSame([403, 'BadJwtToken for …'], [$refusals[0][2]['status'], $refusals[0][2]['reason']]);
        self::assertStringNotContainsString('notifier-refused', json_encode($refusals, \JSON_THROW_ON_ERROR));
        self::assertCount(1, $this->endpoints());
    }

    public function testADeviceThatIsGoneIsRemovedEvenIfTheAnswerIsCut(): void
    {
        self::registerDevice($this->user, 'notifier-refused-cut');
        self::registerDevice($this->user, 'notifier-gone-cut');
        self::getContainer()->set('http_client', new MockHttpClient(static fn (string $method, string $url): MockResponse => new MockResponse((static function (): iterable {
            yield 'Gone';
            throw new TransportException('Reset.');
        })(), ['http_code' => str_contains($url, 'gone') ? 410 : 403])));

        $this->send();

        self::assertSame([self::endpoint('notifier-refused-cut')], $this->endpoints());
    }

    public function testANotificationReplacesOnlyTheOneOfTheSameSession(): void
    {
        self::registerDevice($this->user, 'notifier-replaced');
        $requests = [];
        self::mockPushServices($requests);
        $this->send();
        $this->send();
        $this->send('rest-2');

        $topics = array_map(static fn (array $request): string => implode('', array_filter($request['headers'], static fn (string $header): bool => str_starts_with(strtolower($header), 'topic:'))), $requests);
        self::assertSame($topics[0], $topics[1]);
        self::assertNotSame($topics[0], $topics[2]);
    }

    public function testKeysThatEncryptNothingDontStopTheOtherDevices(): void
    {
        self::registerDevice($this->user, 'notifier-valid');
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->persist(new PushSubscription($this->user, self::endpoint('notifier-forged'), str_repeat('A', 87), self::AUTH, null, new \DateTimeImmutable('+1 hour')));
        $em->flush();
        $requests = [];
        self::mockPushServices($requests);

        $this->send();

        self::assertSame([self::endpoint('notifier-valid')], array_column($requests, 'url'));
    }

    public function testAPushServiceThatIsDownIsTriedAgainWhileTheNotificationIsInDate(): void
    {
        self::registerDevice($this->user, 'notifier-phone');
        self::registerDevice($this->user, 'notifier-tablet');
        $requests = [];
        self::mockPushServices($requests, [503, 201, 429, 500, 503]);

        self::getContainer()->get(PushNotifier::class)->send($this->user, new PushNotification('Week 2 published', '', '/programs/1?week=2', 'program-1', 604800));

        // Only the device that missed it, 1 min, 10 min then 1 h later.
        foreach ([60, 600, 3600] as $index => $delay) {
            $retries = $this->retries();
            self::assertCount($index + 1, $retries);
            self::assertSame($delay * 1000, $retries[$index]->last(DelayStamp::class)?->getDelay());
            $message = $retries[$index]->getMessage();
            self::assertInstanceOf(PushRetry::class, $message);
            self::getContainer()->get(PushRetryHandler::class)($message);
            self::assertCount($index + 3, $requests);
            self::assertSame($requests[0]['url'], $requests[$index + 2]['url']);
        }
        self::assertCount(3, $this->retries(), 'Given up.');
        self::assertSame('/programs/1?week=2', self::decrypt($requests[4]['body'])['path']);
    }

    public function testTheEndOfARestAndARefusalAreNotTriedAgain(): void
    {
        self::registerDevice($this->user, 'notifier-phone');
        $requests = [];
        self::mockPushServices($requests, [503, 403]);

        $this->send();
        self::getContainer()->get(PushNotifier::class)->send($this->user, new PushNotification('Week 2 published', '', '/', 'program-1', 604800));

        self::assertCount(2, $requests);
        self::assertSame([], $this->retries());
    }

    public function testADeviceThatChangedHandsIsLeftAlone(): void
    {
        $device = self::registerDevice($this->user, 'notifier-phone');
        $requests = [];
        self::mockPushServices($requests);
        $retry = new PushRetry((int) $device->getId(), (int) $this->user->getId(), new PushNotification('Week 2 published', '', '/', 'program-1', 604800), 1);
        self::registerDevice(self::createUser('other@push-notifier.test', [User::ROLE_ATHLETE]), 'notifier-phone');

        self::getContainer()->get(PushRetryHandler::class)($retry);

        self::assertSame([], $requests);
    }

    /**
     * @return list<Envelope>
     */
    private function retries(): array
    {
        $transport = self::getContainer()->get('messenger.transport.async');
        self::assertInstanceOf(InMemoryTransport::class, $transport);

        return array_values(array_filter($transport->getSent(), static fn (Envelope $envelope): bool => $envelope->getMessage() instanceof PushRetry));
    }

    public function testNothingIsSentToAUserWithoutADevice(): void
    {
        $requests = [];
        self::mockPushServices($requests);

        $this->send();

        self::assertSame([], $requests);
    }

    private function send(string $tag = 'rest-1'): void
    {
        self::getContainer()->get(PushNotifier::class)->send($this->user, new PushNotification('Rest over', 'A, Squat, set 2', '/sessions/1', $tag, 60, urgent: true));
    }

    /**
     * @return list<string>
     */
    private function endpoints(): array
    {
        return array_map(static fn (PushSubscription $device): string => $device->getEndpoint(), self::getContainer()->get(PushSubscriptionRepository::class)->findForUser($this->user));
    }
}
