<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\PushNotification;
use App\Entity\PushSubscription;
use App\Entity\User;
use App\Message\PushRetry;
use App\Repository\PushSubscriptionRepository;
use Minishlink\WebPush\ContentEncoding;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Nyholm\Psr7\Response as Psr7Response;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface as HttpResponse;

/**
 * Sends a notification to each device of a user (Web Push, §5.7), through the push service of its browser.
 * Symfony Notifier has no Web Push bridge: minishlink/web-push signs and encrypts.
 *
 * Called by the worker, never while a page waits. The devices are reached all at once. One that can't be reached
 * doesn't stop the others, and is tried again later while the notification is still in date: never for the end of a
 * rest, out of date in seconds.
 */
final readonly class PushNotifier
{
    /** For all the devices together: the worker also ends the rests of the others. */
    private const int TIMEOUT_SECONDS = 3;

    /** Before each retry, when the push service is down or doesn't answer. */
    private const array RETRY_DELAYS_SECONDS = [60, 600, 3600];

    public function __construct(
        private VapidKeys $vapidKeys,
        private PushSubscriptionRepository $pushSubscriptionRepository,
        private PushDevices $pushDevices,
        private HttpClientInterface $httpClient,
        private LoggerInterface $logger,
        private MessageBusInterface $messageBus,
    ) {
    }

    public function send(User $user, PushNotification $notification): void
    {
        $this->deliver($this->pushSubscriptionRepository->findForUser($user), $notification);
    }

    public function retry(PushRetry $retry): void
    {
        $device = $this->pushSubscriptionRepository->find($retry->deviceId);
        if ($device instanceof PushSubscription && $device->getUser()->getId() === $retry->userId) {
            $this->deliver([$device], $retry->notification, $retry->attempt);
        }
    }

    /**
     * @param list<PushSubscription> $devices
     * @param int                    $retries how many times it was tried again already
     */
    private function deliver(array $devices, PushNotification $notification, int $retries = 0): void
    {
        $keys = $this->vapidKeys->get();
        if (null === $keys || [] === $devices) {
            return;
        }

        $payload = json_encode([
            'title' => $notification->title,
            'body' => $notification->body,
            'path' => $notification->path,
            'tag' => $notification->tag,
        ], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE);
        $options = ['TTL' => $notification->ttl, 'topic' => $this->topic($notification->tag), 'urgency' => $notification->urgent ? 'high' : 'normal'];

        $responses = [];
        foreach ($devices as $index => $device) {
            try {
                $responses[$index] = $this->post($this->encrypt($keys, $device, $payload, $options));
            } catch (\Throwable $exception) {
                // Keys that encrypt nothing (a point off the curve): typed by hand, no browser gives them.
                $this->logger->warning('A notification could not be encrypted for device {device}.', ['device' => $device->getId(), 'exception' => $exception]);
            }
        }

        foreach ($responses as $index => $response) {
            try {
                $status = $response->getStatusCode();
            } catch (TransportExceptionInterface) {
                $status = null;
            }

            if (\in_array($status, [Response::HTTP_NOT_FOUND, Response::HTTP_GONE], true)) {
                $this->pushDevices->remove($devices[$index]);
            } elseif (null === $status || $status >= 300) {
                // Not the endpoint: whoever knows it is halfway to the device.
                $this->logger->warning('A notification was refused for device {device}: {status} {reason}', ['device' => $devices[$index]->getId(), 'status' => $status ?? 'no answer', 'reason' => null === $status ? '' : $this->reason($response, $devices[$index])]);
                if (null === $status || Response::HTTP_TOO_MANY_REQUESTS === $status || $status >= 500) {
                    $this->tryLater($devices[$index], $notification, $retries);
                }
            }
        }
    }

    private function tryLater(PushSubscription $device, PushNotification $notification, int $retries): void
    {
        $delay = self::RETRY_DELAYS_SECONDS[$retries] ?? null;
        if (null !== $delay && $delay < $notification->ttl) {
            $this->messageBus->dispatch(new PushRetry((int) $device->getId(), (int) $device->getUser()->getId(), $notification, $retries + 1), [new DelayStamp($delay * 1000)]);
        }
    }

    /**
     * What the push service says of its refusal ("BadJwtToken"), without the address of the device.
     */
    private function reason(HttpResponse $response, PushSubscription $device): string
    {
        try {
            $body = $response->getContent(false);
        } catch (TransportExceptionInterface) {
            return '';
        }
        $endpoint = $device->getEndpoint();

        return mb_substr(mb_scrub(str_replace([$endpoint, (string) parse_url($endpoint, \PHP_URL_PATH), basename($endpoint)], '…', $body)), 0, 200);
    }

    /**
     * What makes a notification still waiting give way to the next one. Apple takes only base64url that decodes:
     * "rest-1234", whose length can't, is refused (BadWebPushTopic). 32 characters at most.
     */
    private function topic(string $tag): string
    {
        return substr(hash('sha256', $tag), 0, 32);
    }

    /**
     * The library sends one request after the other: it only prepares them, for Symfony's client to send them together.
     *
     * @param array{subject: string, publicKey: string, privateKey: string} $keys
     * @param array{TTL: int, topic: string, urgency: string}               $options
     */
    private function encrypt(array $keys, PushSubscription $device, string $payload, array $options): RequestInterface
    {
        $client = new class implements ClientInterface {
            public RequestInterface $request;

            public function sendRequest(RequestInterface $request): ResponseInterface
            {
                $this->request = $request;

                return new Psr7Response();
            }
        };
        // With the logger, a missing optional PHP extension is written there instead of raised as an error.
        new WebPush(['VAPID' => $keys], client: $client, logger: $this->logger)->sendOneNotification(
            new Subscription($device->getEndpoint(), $device->getP256dhKey(), $device->getAuthKey(), ContentEncoding::aes128gcm),
            $payload,
            $options,
        );

        return $client->request;
    }

    private function post(RequestInterface $request): HttpResponse
    {
        return $this->httpClient->request('POST', (string) $request->getUri(), [
            'headers' => $request->getHeaders(),
            'body' => (string) $request->getBody(),
            'timeout' => self::TIMEOUT_SECONDS,
            'max_duration' => self::TIMEOUT_SECONDS,
            'max_redirects' => 0,
        ]);
    }
}
