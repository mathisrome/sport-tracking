<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\PushSubscription;
use App\Entity\User;
use App\Repository\PushSubscriptionRepository;
use App\Service\PushDevices;
use App\Tests\Support\CreatesUsers;
use App\Tests\Support\RegistersPushDevices;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * Notifications turned on and off on a device (§5.7, #30), the way assets/push_device.js does.
 */
final class PushDeviceControllerTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use CreatesUsers;
    use RegistersPushDevices;

    private KernelBrowser $client;
    private User $athlete;

    protected function setUp(): void
    {
        $this->client = self::createClient(server: ['HTTP_ORIGIN' => 'http://localhost']);
        $this->athlete = self::createUser('athlete@push-device.test', [User::ROLE_ATHLETE]);
        $this->client->loginUser($this->athlete);
    }

    public function testADeviceIsRegisteredThenForgotten(): void
    {
        self::assertFalse($this->isKnown());
        $this->post('register', $this->device('phone'), ['HTTP_USER_AGENT' => "Phone \xff".str_repeat('x', 300)]);
        self::assertResponseStatusCodeSame(204);

        $device = $this->devices()[0];
        self::assertSame([self::endpoint('phone'), self::P256DH, self::AUTH], [$device->getEndpoint(), $device->getP256dhKey(), $device->getAuthKey()]);
        self::assertStringStartsWith('Phone', (string) $device->getUserAgent());
        self::assertSame(255, mb_strlen((string) $device->getUserAgent()));
        self::assertTrue($this->isKnown());

        // The same device again (the next login): still one.
        $this->post('register', $this->device('phone'));
        self::assertCount(1, $this->devices());

        $this->post('forget', ['endpoint' => self::endpoint('phone')]);
        self::assertResponseStatusCodeSame(204);
        self::assertSame([], $this->devices());
        self::assertFalse($this->isKnown());
    }

    public function testADeviceFollowsWhoeverUsesIt(): void
    {
        $other = self::createUser('other@push-device.test', [User::ROLE_ATHLETE]);
        self::registerDevice($other, 'shared');

        $this->post('forget', ['endpoint' => self::endpoint('shared')]);
        self::assertCount(1, $this->devices($other), "Someone else's device is left alone.");

        $this->post('register', $this->device('shared'));
        self::assertSame([], $this->devices($other));
        self::assertCount(1, $this->devices());
    }

    public function testLoggingOutTurnsTheDeviceOffAndLeavesTheOthers(): void
    {
        self::registerDevice($this->athlete, 'at-home');
        $this->post('register', $this->device('at-the-gym'));
        self::assertCount(2, $this->devices());

        $crawler = $this->client->request('GET', '/profile');
        $this->client->submit($crawler->filter('[data-test="profile-logout"]')->form());

        self::assertResponseRedirects('/login');
        self::assertSame([self::endpoint('at-home')], array_map(static fn (PushSubscription $device): string => $device->getEndpoint(), $this->devices()));
    }

    public function testLoggingOutLeavesADeviceTakenOverByAnotherUser(): void
    {
        $this->post('register', $this->device('lent'));
        $crawler = $this->client->request('GET', '/profile');
        $other = self::createUser('other@push-device.test', [User::ROLE_ATHLETE]);
        self::registerDevice($other, 'lent');
        self::assertFalse($this->isKnown());

        $this->client->submit($crawler->filter('[data-test="profile-logout"]')->form());

        self::assertCount(1, $this->devices($other));
    }

    public function testTheOldestDevicesGoPastTheLimit(): void
    {
        for ($i = 0; $i <= PushDevices::MAX_BY_USER; ++$i) {
            self::mockTime(\sprintf('2026-12-02 10:%02d:00', $i));
            self::registerDevice($this->athlete, 'device-'.$i);
        }

        $endpoints = array_map(static fn (PushSubscription $device): string => $device->getEndpoint(), $this->devices());
        self::assertCount(PushDevices::MAX_BY_USER, $endpoints);
        self::assertSame(self::endpoint('device-'.PushDevices::MAX_BY_USER), $endpoints[0]);
        self::assertNotContains(self::endpoint('device-0'), $endpoints);
    }

    /**
     * @param array<string, string|null> $change
     */
    #[TestWith([['endpoint' => 'https://database:3306/']])]
    #[TestWith([['endpoint' => '']])]
    #[TestWith([['p256dh' => 'short']])]
    #[TestWith([['p256dh' => '']])]
    #[TestWith([['auth' => 'not base64url, no way']])]
    #[TestWith([['auth' => null]])]
    public function testAnInvalidSubscriptionIsRefused(array $change): void
    {
        $this->post('register', [...$this->device('invalid'), ...$change]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([], $this->devices());
    }

    /**
     * @param array<string, mixed> $data
     */
    #[TestWith([[]])]
    #[TestWith([['endpoint' => '']])]
    #[TestWith([['endpoint' => ['phone']]])]
    public function testForgettingNeedsAnAddress(array $data): void
    {
        $this->post('forget', $data);

        self::assertResponseStatusCodeSame(422);
    }

    #[TestWith(['register'])]
    #[TestWith(['forget'])]
    public function testBothNeedTheTokenAndALogin(string $action): void
    {
        self::registerDevice($this->athlete, 'phone');

        $this->client->jsonRequest('POST', '/push-devices/'.$action, $this->device('phone'), ['HTTP_X_CSRF_TOKEN' => 'forged']);
        self::assertNotSame(204, $this->client->getResponse()->getStatusCode());
        self::assertCount(1, $this->devices());

        $this->client->restart();
        $this->client->jsonRequest('POST', '/push-devices/'.$action, $this->device('phone'));
        self::assertNotSame(204, $this->client->getResponse()->getStatusCode());
        self::assertCount(1, $this->devices());
    }

    public function testAnAdminIsOfferedNoNotification(): void
    {
        $this->client->loginUser(self::createUser('admin@push-device.test', [User::ROLE_ADMIN]));
        $this->client->request('GET', '/profile');

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('#push-settings');
    }

    /**
     * @param array<string, mixed>  $data
     * @param array<string, string> $server
     */
    private function post(string $action, array $data, array $server = []): void
    {
        $settings = $this->client->request('GET', '/profile')->filter('#push-settings');
        self::assertSame('/push-devices/'.$action, $settings->attr(\sprintf('data-%s-url', $action)));
        $this->client->jsonRequest('POST', '/push-devices/'.$action, $data, ['HTTP_X_CSRF_TOKEN' => (string) $settings->attr('data-token'), ...$server]);
    }

    /**
     * Whether the page tells the browser that its device is registered.
     */
    private function isKnown(): bool
    {
        return null !== $this->client->request('GET', '/profile')->filter('#push-settings')->attr('data-registered');
    }

    /**
     * @return array{endpoint: string, p256dh: string, auth: string}
     */
    private function device(string $name): array
    {
        return ['endpoint' => self::endpoint($name), 'p256dh' => self::P256DH, 'auth' => self::AUTH];
    }

    /**
     * @return list<PushSubscription>
     */
    private function devices(?User $user = null): array
    {
        return self::getContainer()->get(PushSubscriptionRepository::class)->findForUser($user ?? $this->athlete);
    }
}
