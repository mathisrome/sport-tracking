<?php

declare(strict_types=1);

namespace App\ValueObject;

/**
 * A YouTube video referenced by an exercise (§5.2). Only the URL is stored: the video ID is
 * extracted when displaying, for the privacy-friendly youtube-nocookie.com embed (§8, RGPD).
 *
 * Accepted URL shapes (§7): youtube.com/watch?v={id}, youtu.be/{id}, youtube.com/shorts/{id},
 * over http(s), with or without "www." / "m.", extra query parameters (list, index, t…) ignored.
 */
final readonly class YouTubeVideo
{
    /** A YouTube video ID: 11 characters of the URL-safe base64 alphabet. */
    private const string ID_PATTERN = '/^[A-Za-z0-9_-]{11}$/';

    private const array HOSTS = ['youtube.com', 'www.youtube.com', 'm.youtube.com'];
    private const string SHORT_HOST = 'youtu.be';

    private function __construct(
        public string $id,
    ) {
    }

    /**
     * The video behind a supported URL, or null when the URL is not a YouTube video link.
     */
    public static function tryFromUrl(string $url): ?self
    {
        $id = self::extractId(trim($url));

        return null !== $id && 1 === preg_match(self::ID_PATTERN, $id) ? new self($id) : null;
    }

    /**
     * For an <iframe> inside the app only: opened as a page of its own, the embed player has no
     * embedding site (no Referer) and YouTube refuses it with "Error 153". Link with watchUrl().
     */
    public function embedUrl(): string
    {
        return 'https://www.youtube-nocookie.com/embed/'.$this->id;
    }

    /**
     * The video page on YouTube, for a link leaving the app.
     */
    public function watchUrl(): string
    {
        return 'https://www.youtube.com/watch?v='.$this->id;
    }

    private static function extractId(string $url): ?string
    {
        $parts = parse_url($url);
        if (false === $parts || !\in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)) {
            return null;
        }

        $host = strtolower($parts['host'] ?? '');
        $path = $parts['path'] ?? '';

        if (self::SHORT_HOST === $host) {
            return self::singleSegment($path, '/');
        }

        if (!\in_array($host, self::HOSTS, true)) {
            return null;
        }

        if ('/watch' === rtrim($path, '/')) {
            parse_str($parts['query'] ?? '', $query);

            return \is_string($query['v'] ?? null) ? $query['v'] : null;
        }

        return self::singleSegment($path, '/shorts/');
    }

    /**
     * "{prefix}{id}" or "{prefix}{id}/" → id.
     */
    private static function singleSegment(string $path, string $prefix): ?string
    {
        if (!str_starts_with($path, $prefix)) {
            return null;
        }

        $segment = rtrim(substr($path, \strlen($prefix)), '/');

        return '' === $segment || str_contains($segment, '/') ? null : $segment;
    }
}
