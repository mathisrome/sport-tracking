<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Dto\PushNotification;
use App\Entity\PushSubscription;
use App\Entity\User;
use App\Repository\PushSubscriptionRepository;
use App\Service\PushNotifier;
use App\Tests\Support\CreatesUsers;
use App\Tests\Support\RegistersPushDevices;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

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
            self::assertStringContainsString('topic: rest-1', $headers);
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

    public function testNothingIsSentToAUserWithoutADevice(): void
    {
        $requests = [];
        self::mockPushServices($requests);

        $this->send();

        self::assertSame([], $requests);
    }

    private function send(): void
    {
        self::getContainer()->get(PushNotifier::class)->send($this->user, new PushNotification('Rest over', 'A, Squat, set 2', '/sessions/1', 'rest-1', 60, urgent: true));
    }

    /**
     * @return list<string>
     */
    private function endpoints(): array
    {
        return array_map(static fn (PushSubscription $device): string => $device->getEndpoint(), self::getContainer()->get(PushSubscriptionRepository::class)->findForUser($this->user));
    }
}
