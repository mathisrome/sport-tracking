<?php

declare(strict_types=1);

namespace App\Validator;

use Symfony\Component\Validator\Constraint;

/**
 * The value is a YouTube video link (§7: watch, youtu.be or shorts).
 *
 * Validated through App\ValueObject\YouTubeVideo::tryFromUrl(), the single definition of a supported link.
 */
#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
final class YouTubeUrl extends Constraint
{
    public const string INVALID_YOUTUBE_URL_ERROR = 'a3f0b2d4-6c1e-4f8a-9b7d-2e5c8a1f4d30';

    protected const ERROR_NAMES = [
        self::INVALID_YOUTUBE_URL_ERROR => 'INVALID_YOUTUBE_URL_ERROR',
    ];

    public string $message = 'youtube_url.invalid';

    /**
     * @param string[]|null $groups
     */
    public function __construct(?string $message = null, ?array $groups = null, mixed $payload = null)
    {
        parent::__construct(null, $groups, $payload);

        $this->message = $message ?? $this->message;
    }
}
