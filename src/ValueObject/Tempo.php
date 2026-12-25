<?php

declare(strict_types=1);

namespace App\ValueObject;

use App\Enum\TempoPreset;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Tempo of a prescribed exercise (§2): a named preset (Control, Paused) or a digit
 * notation such as "3-1-1-0" (eccentric-pause-concentric[-pause], "X" = explosive).
 *
 * Stored as a plain string (the preset value or the notation); a preset is translated,
 * a notation is displayed as-is.
 */
final readonly class Tempo implements TranslatableInterface, \Stringable
{
    private const string NOTATION_PATTERN = '/^[0-9X](-[0-9X]){2,3}$/';

    private function __construct(
        public TempoPreset|string $value,
    ) {
    }

    /**
     * @throws \InvalidArgumentException when the value is neither a preset nor a valid notation
     */
    public static function fromString(string $value): self
    {
        return self::tryFromString($value)
            ?? throw new \InvalidArgumentException(\sprintf('"%s" is not a valid tempo.', $value));
    }

    public static function tryFromString(string $value): ?self
    {
        $value = trim($value);

        if (null !== $preset = TempoPreset::tryFrom(strtolower($value))) {
            return new self($preset);
        }

        $notation = mb_strtoupper(str_replace(' ', '', $value));

        return 0 !== preg_match(self::NOTATION_PATTERN, $notation) ? new self($notation) : null;
    }

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $this->value instanceof TempoPreset ? $this->value->trans($translator, $locale) : $this->value;
    }

    public function __toString(): string
    {
        return $this->value instanceof TempoPreset ? $this->value->value : $this->value;
    }
}
