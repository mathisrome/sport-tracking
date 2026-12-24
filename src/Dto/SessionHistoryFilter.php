<?php

declare(strict_types=1);

namespace App\Dto;

use App\Enum\WorkoutSessionStatus;

/**
 * Filters of the athlete's history (A6), from the props of App\Twig\Components\SessionHistory. Null means "all".
 */
final readonly class SessionHistoryFilter
{
    public function __construct(
        public ?WorkoutSessionStatus $status = null,
        /** The id of one of the athlete's programs; another one's matches nothing. */
        public ?int $program = null,
    ) {
    }

    /** A filter hides sessions: "no match" instead of "no session yet". */
    public function isFiltered(): bool
    {
        return $this->status instanceof WorkoutSessionStatus || null !== $this->program;
    }

    /**
     * The filters as the history's URL query, for the sessions opened from it. Read back by
     * App\ValueResolver\ListQueryValueResolver.
     *
     * @return array<string, string>
     */
    public function toQuery(): array
    {
        return array_filter(
            ['status' => $this->status?->value, 'program' => null === $this->program ? null : (string) $this->program],
            static fn (?string $value): bool => null !== $value,
        );
    }
}
