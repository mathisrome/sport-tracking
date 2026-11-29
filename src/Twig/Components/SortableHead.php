<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Enum\SortColumn;
use App\Enum\SortDirection;
use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * A table header that sorts the list of the Live Component around it: a click calls that component's
 * `sort` action with this column, which sorts by it or flips the direction (template:
 * components/SortableHead.html.twig). The arrow and aria-sort tell the current order.
 */
#[AsTwigComponent]
final class SortableHead
{
    public SortColumn $column;

    /** The column the list is sorted by now. */
    public SortColumn $sort;

    public SortDirection $direction;

    /** Translated header text. */
    public string $label;

    public function isActive(): bool
    {
        return $this->column === $this->sort;
    }

    /** The aria-sort value of the header cell. */
    public function getAriaSort(): string
    {
        return match (true) {
            !$this->isActive() => 'none',
            SortDirection::Asc === $this->direction => 'ascending',
            default => 'descending',
        };
    }

    public function getIcon(): string
    {
        return match (true) {
            !$this->isActive() => 'lucide:chevrons-up-down',
            SortDirection::Asc === $this->direction => 'lucide:arrow-up',
            default => 'lucide:arrow-down',
        };
    }
}
