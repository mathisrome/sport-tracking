<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Encrypts what athletes say about their body before it reaches the database, with libsodium's authenticated
 * encryption (secretbox). The key stays in the environment, out of the database and its backups: without it, or
 * with another one, what was written can't be read again (docs/production.md).
 */
final readonly class HealthDataCipher
{
    /** Tells how the value was encrypted, for the day the key or the algorithm changes. */
    private const string PREFIX = 'v1:';

    public function __construct(
        #[\SensitiveParameter]
        #[Autowire(env: 'base64:HEALTH_DATA_KEY')]
        private string $key,
    ) {
        if (\SODIUM_CRYPTO_SECRETBOX_KEYBYTES !== \strlen($key)) {
            throw new \InvalidArgumentException(\sprintf('HEALTH_DATA_KEY must be %d random bytes in base64: openssl rand -base64 %1$d.', \SODIUM_CRYPTO_SECRETBOX_KEYBYTES));
        }
    }

    public function encrypt(#[\SensitiveParameter] string $plain): string
    {
        $nonce = random_bytes(\SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        return self::PREFIX.base64_encode($nonce.sodium_crypto_secretbox($plain, $nonce, $this->key));
    }

    /**
     * Never returns a value it can't authenticate: one stored in clear, altered, or written with another key.
     */
    public function decrypt(string $encrypted): string
    {
        $bytes = str_starts_with($encrypted, self::PREFIX) ? (string) base64_decode(substr($encrypted, \strlen(self::PREFIX)), true) : '';
        $plain = \strlen($bytes) < \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + \SODIUM_CRYPTO_SECRETBOX_MACBYTES ? false : sodium_crypto_secretbox_open(
            substr($bytes, \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            substr($bytes, 0, \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            $this->key,
        );
        if (false === $plain) {
            throw new \RuntimeException('Health data that HEALTH_DATA_KEY cannot decrypt: not encrypted, altered, or written with another key.');
        }

        return $plain;
    }
}
