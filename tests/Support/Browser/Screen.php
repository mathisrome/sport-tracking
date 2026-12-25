<?php

declare(strict_types=1);

namespace App\Tests\Support\Browser;

/**
 * The screen a browser test runs on. `mobile` is a phone's or a tablet's browser: the viewport meta tag is
 * followed, and the main pointer is a finger.
 */
final readonly class Screen
{
    public function __construct(
        public int $width,
        public int $height,
        public bool $touch = false,
        public bool $mobile = false,
        public ?string $userAgent = null,
    ) {
    }

    public static function desktop(int $width = 1280, int $height = 800): self
    {
        return new self($width, $height);
    }

    /** The smallest iPhone the app supports. */
    public static function phone(int $width = 375, int $height = 667): self
    {
        return new self($width, $height, touch: true, mobile: true);
    }

    /** From 768 px, the sidebar is shown and the `md:` layouts begin. */
    public static function tablet(): self
    {
        return new self(768, 1024, touch: true, mobile: true);
    }

    /** Under 768 px: laid out as a phone. */
    public static function smallTablet(): self
    {
        return new self(744, 1133, touch: true, mobile: true);
    }
}
