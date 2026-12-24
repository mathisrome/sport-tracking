<?php

declare(strict_types=1);

namespace App\ValueObject;

/**
 * How many warm-up sets a coach prescribes (§5.4): a number ("2") or a range ("2-3"), as in the coaches'
 * spreadsheets. The athlete is asked for the $min first ones, and adds the others if they need them.
 *
 * Stored as a plain string, in its canonical notation ("2 à 3" → "2-3", "2-2" → "2").
 */
final readonly class WarmupSets implements \Stringable
{
    public const int MAX = 10;

    private const string PATTERN = '/^(\d{1,2})(?:\s*(?:-|–|—|à|to)\s*(\d{1,2}))?$/iu';

    private function __construct(
        public int $min,
        public int $max,
    ) {
    }

    /**
     * Null when the value is neither a number nor an ascending range, or goes over MAX.
     */
    public static function tryFromString(string $value): ?self
    {
        if (1 !== preg_match(self::PATTERN, trim($value), $matches)) {
            return null;
        }
        $min = (int) $matches[1];
        $max = (int) ($matches[2] ?? $min);

        return $min <= $max && $max <= self::MAX ? new self($min, $max) : null;
    }

    public function isNone(): bool
    {
        return 0 === $this->max;
    }

    public function __toString(): string
    {
        return $this->min === $this->max ? (string) $this->min : $this->min.'-'.$this->max;
    }
}
