<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Dto\PushSubscriptionData;
use App\Entity\PushSubscription;
use App\Entity\User;
use App\Service\PushDevices;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * For KernelTestCase/WebTestCase: devices with real keys, and push services that answer without a network.
 */
trait RegistersPushDevices
{
    /** A browser's public key and secret (example of RFC 8291, §5). */
    private const string P256DH = 'BCVxsr7N_eNgVRqvHtD0zTZsEc6-VV-JvLexhqUzORcxaOzi6-AYWXvTBHm4bjyPjs7Vd8pZGH6SRpkNtoIAiw4';
    private const string AUTH = 'BTBZMqHH6r4Tts7J_aSIgg';
    private const string PRIVATE_KEY = 'q1dXpw3UpT5VOmu_cf_v6ih07Aems3njxI-JWgLcM94';

    private static function endpoint(string $device): string
    {
        return 'https://fcm.googleapis.com/fcm/send/'.$device;
    }

    private static function registerDevice(User $user, string $device, ?string $userAgent = null): PushSubscription
    {
        return static::getContainer()->get(PushDevices::class)->register($user, new PushSubscriptionData(self::endpoint($device), self::P256DH, self::AUTH), $userAgent);
    }

    /**
     * Answers $statuses in turn (201 once they run out). To call before a service that sends is used.
     *
     * @param list<int>                                                     $statuses
     * @param list<array{url: string, headers: list<string>, body: string}> $requests what was sent, filled as it goes
     */
    private static function mockPushServices(array &$requests, array $statuses = []): void
    {
        static::getContainer()->set('http_client', new MockHttpClient(static function (string $method, string $url, array $options) use (&$requests, &$statuses): MockResponse {
            $requests[] = ['url' => $url, 'headers' => $options['headers'], 'body' => $options['body']];

            return new MockResponse('', ['http_code' => array_shift($statuses) ?? 201]);
        }));
    }

    /**
     * What the browser reads from a request's body (RFC 8291).
     *
     * @return array<string, string>
     */
    private static function decrypt(string $body): array
    {
        $decode = static fn (string $value): string => (string) base64_decode(strtr($value, '-_', '+/'), true);
        $pem = static fn (string $label, string $der): string => "-----BEGIN {$label}-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END {$label}-----\n";
        $public = $decode(self::P256DH);
        [$salt, $serverPublic, $encrypted] = [substr($body, 0, 16), substr($body, 21, 65), substr($body, 86)];

        $shared = openssl_pkey_derive(
            $pem('PUBLIC KEY', hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200').$serverPublic),
            $pem('EC PRIVATE KEY', hex2bin('30770201010420').$decode(self::PRIVATE_KEY).hex2bin('a00a06082a8648ce3d030107a144034200').$public),
        );
        self::assertIsString($shared);
        $key = hash_hkdf('sha256', $shared, 32, "WebPush: info\0".$public.$serverPublic, $decode(self::AUTH));
        $clear = openssl_decrypt(
            substr($encrypted, 0, -16),
            'aes-128-gcm',
            hash_hkdf('sha256', $key, 16, "Content-Encoding: aes128gcm\0", $salt),
            \OPENSSL_RAW_DATA,
            hash_hkdf('sha256', $key, 12, "Content-Encoding: nonce\0", $salt),
            substr($encrypted, -16),
        );
        self::assertIsString($clear);

        return json_decode(rtrim($clear, "\0\2"), true, flags: \JSON_THROW_ON_ERROR);
    }
}
