<?php

declare(strict_types=1);

namespace App\Tests\ValueObject;

use App\ValueObject\YouTubeVideo;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * YouTube video ID extraction (§5.2, §7): watch, youtu.be and shorts links.
 */
final class YouTubeVideoTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function supportedUrls(): iterable
    {
        yield 'watch' => ['https://www.youtube.com/watch?v=ycQUlFj-KjI', 'ycQUlFj-KjI'];
        yield 'watch with playlist (Excel)' => ['https://www.youtube.com/watch?v=ycQUlFj-KjI&list=PLBGM9JaTEmzeafmCYBWDdMzWGFTvsyXtA&index=2', 'ycQUlFj-KjI'];
        yield 'watch, v not first' => ['https://www.youtube.com/watch?feature=share&v=-qR5xBYpkOo', '-qR5xBYpkOo'];
        yield 'watch without www' => ['https://youtube.com/watch?v=S_5qQHrgPrY', 'S_5qQHrgPrY'];
        yield 'mobile watch' => ['https://m.youtube.com/watch?v=S_5qQHrgPrY', 'S_5qQHrgPrY'];
        yield 'http' => ['http://www.youtube.com/watch?v=S_5qQHrgPrY', 'S_5qQHrgPrY'];
        yield 'youtu.be' => ['https://youtu.be/XOIG-pDKiag', 'XOIG-pDKiag'];
        yield 'youtu.be with timestamp' => ['https://youtu.be/XOIG-pDKiag?t=42', 'XOIG-pDKiag'];
        yield 'shorts' => ['https://www.youtube.com/shorts/UnJz9FDQXig', 'UnJz9FDQXig'];
        yield 'shorts with share parameter' => ['https://youtube.com/shorts/UnJz9FDQXig?si=abc', 'UnJz9FDQXig'];
        yield 'surrounding spaces' => ['  https://youtu.be/XOIG-pDKiag  ', 'XOIG-pDKiag'];
    }

    #[DataProvider('supportedUrls')]
    public function testExtractsTheVideoId(string $url, string $id): void
    {
        $video = YouTubeVideo::tryFromUrl($url);

        self::assertNotNull($video);
        self::assertSame($id, $video->id);
        self::assertSame('https://www.youtube-nocookie.com/embed/'.$id, $video->embedUrl());
        self::assertSame('https://www.youtube.com/watch?v='.$id, $video->watchUrl());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unsupportedUrls(): iterable
    {
        yield 'not a URL' => ['ycQUlFj-KjI'];
        yield 'other host' => ['https://vimeo.com/123456789'];
        yield 'lookalike host' => ['https://www.youtube.com.evil.test/watch?v=ycQUlFj-KjI'];
        yield 'no scheme' => ['www.youtube.com/watch?v=ycQUlFj-KjI'];
        yield 'javascript scheme' => ['javascript://www.youtube.com/watch?v=ycQUlFj-KjI'];
        yield 'watch without v' => ['https://www.youtube.com/watch?list=PLBGM9JaTEmzeafmCYBWDdMzWGFTvsyXtA'];
        yield 'v as array' => ['https://www.youtube.com/watch?v[]=ycQUlFj-KjI'];
        yield 'id too short' => ['https://youtu.be/abc'];
        yield 'id with invalid characters' => ['https://youtu.be/ycQUlFj+KjI'];
        yield 'playlist page' => ['https://www.youtube.com/playlist?list=PLBGM9JaTEmzeafmCYBWDdMzWGFTvsyXtA'];
        yield 'channel' => ['https://www.youtube.com/@channel'];
        yield 'shorts without id' => ['https://www.youtube.com/shorts/'];
        yield 'youtu.be nested path' => ['https://youtu.be/XOIG-pDKiag/extra'];
    }

    #[DataProvider('unsupportedUrls')]
    public function testRejectsOtherUrls(string $url): void
    {
        self::assertNull(YouTubeVideo::tryFromUrl($url));
    }
}
