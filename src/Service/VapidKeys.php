<?php

declare(strict_types=1);

namespace App\Service;

use Minishlink\WebPush\VAPID;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Cache\CacheInterface;

/**
 * The key pair that signs our notifications for the push services (VAPID, §5.7): browsers subscribe with the
 * public one. Production reads it from its environment (docs/production.md); without it, notifications are off
 * and nothing offers them. A development stack makes its own, kept in its cache: no key in the repository.
 */
final readonly class VapidKeys
{
    /** Apple refuses an address on localhost (BadJwtToken), Google doesn't. */
    private const string DEV_SUBJECT = 'mailto:dev@example.com';

    public function __construct(
        #[\SensitiveParameter]
        #[Autowire('%env(default::VAPID_PRIVATE_KEY)%')]
        private ?string $privateKey,
        #[Autowire('%env(default::VAPID_PUBLIC_KEY)%')]
        private ?string $publicKey,
        /** Whom a push service may contact about them: our address, in HTTPS. */
        #[Autowire(env: 'DEFAULT_URI')]
        private string $subject,
        #[Autowire(param: 'kernel.debug')]
        private bool $debug,
        private CacheInterface $cache,
    ) {
    }

    public function getPublicKey(): ?string
    {
        return $this->get()['publicKey'] ?? null;
    }

    /**
     * @return array{subject: string, publicKey: string, privateKey: string}|null
     */
    public function get(): ?array
    {
        if ('' !== (string) $this->publicKey && '' !== (string) $this->privateKey) {
            return ['subject' => $this->subject, 'publicKey' => (string) $this->publicKey, 'privateKey' => (string) $this->privateKey];
        }

        return $this->debug ? ['subject' => self::DEV_SUBJECT, ...$this->cache->get('vapid_keys', self::create(...))] : null;
    }

    /**
     * @return array{publicKey: string, privateKey: string}
     */
    public static function create(): array
    {
        ['publicKey' => $publicKey, 'privateKey' => $privateKey] = VAPID::createVapidKeys();

        return ['publicKey' => $publicKey, 'privateKey' => $privateKey];
    }
}
