<?php

declare(strict_types=1);

namespace App\Tests\Support\Browser;

use PHPUnit\Framework\Assert;

/**
 * Elements of a page, looked for each time they are used: the page may have been rendered again since. An action
 * and most checks want exactly one.
 */
final readonly class Locator
{
    /** @param list<array{string, string|int|null}> $steps filters of page.js, applied in turn */
    public function __construct(private Page $page, private array $steps)
    {
    }

    // Narrowing down.

    public function find(string $selector): self
    {
        return $this->with('css', $selector);
    }

    public function first(): self
    {
        return $this->nth(0);
    }

    public function last(): self
    {
        return $this->nth(-1);
    }

    public function nth(int $index): self
    {
        return $this->with('nth', $index);
    }

    public function visible(): self
    {
        return $this->with('visible', null);
    }

    public function having(string $selector): self
    {
        return $this->with('has', $selector);
    }

    public function withText(string $part): self
    {
        return $this->with('text', $part);
    }

    /** By its accessible name: its label, or its text. */
    public function named(string $name): self
    {
        return $this->with('named', $name);
    }

    // Acting.

    /** @param array{x: float, y: float}|null $position from the element's top left corner, its centre by default */
    public function click(?array $position = null, bool $force = false, int $times = 1): void
    {
        ['x' => $x, 'y' => $y] = $this->target($position, $force);
        $this->page->clickAt($x, $y, $times);
    }

    /** @param array{x: float, y: float}|null $position */
    public function tap(?array $position = null): void
    {
        ['x' => $x, 'y' => $y] = $this->target($position);
        $this->page->tapAt($x, $y);
    }

    /** A click as a hand does it: $during happens between the press and the release. */
    public function pressDuring(callable $during): void
    {
        ['x' => $x, 'y' => $y] = $this->target();
        $this->page->moveMouse($x, $y);
        $this->page->mouseDown();
        $during();
        $this->page->mouseUp();
    }

    public function hover(): void
    {
        ['x' => $x, 'y' => $y] = $this->target();
        $this->page->moveMouse($x, $y);
    }

    /** Replaces the field's value, as if pasted. */
    public function fill(string $value): void
    {
        $this->page->waitUntil(fn (): mixed => $this->evaluate(<<<'JS'
            (element) => {
                if (element.disabled || element.readOnly || !browserTest.visible(element)) {
                    return false;
                }
                element.focus();
                element.select();

                return true;
            }
            JS), fn (): string => "a field to fill: {$this->describe()}");
        if ('' === $value) {
            $this->page->press('Delete');
        } elseif ($this->page->webkit) {
            $this->page->type($value);
        } else {
            $this->page->devTools('Input.insertText', ['text' => $value]);
        }
    }

    public function focus(): void
    {
        $this->waitForOne();
        $this->evaluate('(element) => element.focus()');
    }

    public function blur(): void
    {
        $this->evaluate('(element) => element.blur()');
    }

    public function select(string $value): void
    {
        $this->waitForOne();
        $this->evaluate(<<<'JS'
            (element, value) => {
                element.value = value;
                if (element.value !== value) {
                    throw new Error(`no option ${value}`);
                }
                element.dispatchEvent(new Event('input', { bubbles: true }));
                element.dispatchEvent(new Event('change', { bubbles: true }));
            }
            JS, $value);
    }

    /** Chooses a file, made in the page: $content, or $size empty bytes. */
    public function chooseFile(string $name, string $type, string $content = '', int $size = 0): void
    {
        $this->evaluate(<<<'JS'
            (element, name, type, content, size) => {
                const transfer = new DataTransfer();
                const bytes = size > 0 ? new Uint8Array(size) : Uint8Array.from(atob(content), (character) => character.charCodeAt(0));
                transfer.items.add(new File([bytes], name, { type }));
                element.files = transfer.files;
                element.dispatchEvent(new Event('input', { bubbles: true }));
                element.dispatchEvent(new Event('change', { bubbles: true }));
            }
            JS, $name, $type, base64_encode($content), $size);
    }

    // Reading.

    /**
     * Runs a JavaScript function on the element, its first argument.
     *
     * @phpstan-impure
     */
    public function evaluate(string $function, mixed ...$arguments): mixed
    {
        return $this->page->evaluate("(steps, ...rest) => ($function)(browserTest.one(steps), ...rest)", $this->steps, ...$arguments);
    }

    public function count(): int
    {
        return $this->page->evaluate('(steps) => browserTest.find(steps).length', $this->steps);
    }

    /** @return list<string> */
    public function texts(): array
    {
        return $this->page->evaluate('(steps) => browserTest.find(steps).map(browserTest.text)', $this->steps);
    }

    /** @return array{x: float, y: float, width: float, height: float} */
    public function box(): array
    {
        $this->waitForOne();

        return $this->evaluate('(element) => { const { x, y, width, height } = element.getBoundingClientRect(); return { x, y, width, height }; }');
    }

    /**
     * The widths, in pixels, at which the text like $text (a regular expression) is cut over two lines.
     *
     * @return list<int>
     */
    public function widthsThatBreak(string $text, int $from, int $to): array
    {
        return $this->evaluate(<<<'JS'
            (element, value, from, to) => {
                const walker = document.createTreeWalker(element, NodeFilter.SHOW_TEXT);
                while (walker.nextNode() && !new RegExp(value).test(walker.currentNode.data));
                const node = walker.currentNode;
                const { index, 0: { length } } = node.data.match(new RegExp(value));
                const range = document.createRange();
                range.setStart(node, index);
                range.setEnd(node, index + length);
                const broken = [];
                for (let width = from; width <= to; width++) {
                    element.style.width = `${width}px`;
                    if (new Set([...range.getClientRects()].map(({ top }) => Math.round(top))).size !== 1) {
                        broken.push(width);
                    }
                }
                element.style.width = '';

                return broken;
            }
            JS, $text, $from, $to);
    }

    // Checking: each waits until it holds.

    public function assertCount(int $count): void
    {
        $this->check(fn (): bool => $this->count() === $count, fn (): string => "$count element(s), not {$this->count()}");
    }

    public function assertVisible(): void
    {
        $this->check(fn (): bool => $this->is('browserTest.visible(element)'), 'visible');
    }

    /** Out of sight, or not in the page at all. */
    public function assertHidden(): void
    {
        $this->check(fn (): bool => 0 === $this->visible()->count(), 'hidden');
    }

    /** @param string|list<string> $text of the element, or of each one */
    public function assertText(string|array $text): void
    {
        $this->check(fn (): bool => $this->texts() === (array) $text, fn (): string => \sprintf('with the text %s, not %s', json_encode($text, \JSON_UNESCAPED_UNICODE), json_encode($this->texts(), \JSON_UNESCAPED_UNICODE)));
    }

    public function assertContains(string $part): void
    {
        $this->check(fn (): bool => $this->is('browserTest.text(element).includes(value)', $part), fn (): string => \sprintf('with "%s" in %s', $part, json_encode($this->texts(), \JSON_UNESCAPED_UNICODE)));
    }

    public function assertValue(string $value): void
    {
        $this->check(fn (): bool => $this->is('element.value === value', $value), "with the value \"$value\"");
    }

    public function assertAttribute(string $name, string $value): void
    {
        $this->check(fn (): bool => $this->evaluate('(element, name) => element.getAttribute(name)', $name) === $value, "with $name=\"$value\"");
    }

    public function assertNoAttribute(string $name, string $value): void
    {
        $this->check(fn (): bool => $this->evaluate('(element, name) => element.getAttribute(name)', $name) !== $value, "without $name=\"$value\"");
    }

    public function assertStyle(string $property, string $value): void
    {
        $this->check(fn (): bool => $this->evaluate('(element, property) => getComputedStyle(element)[property]', $property) === $value, "with $property: $value");
    }

    public function assertFocused(): void
    {
        $this->check(
            fn (): bool => $this->is('document.activeElement === element'),
            fn (): string => 'with the focus, which is on '.$this->page->evaluate('() => document.activeElement?.outerHTML.slice(0, 200)'),
        );
    }

    public function assertChecked(bool $checked = true): void
    {
        $this->check(fn (): bool => $this->is('element.checked === value', $checked), $checked ? 'checked' : 'not checked');
    }

    public function assertEnabled(): void
    {
        $this->check(fn (): bool => $this->is('!element.disabled'), 'enabled');
    }

    /** At least a part of it on the screen, or all of it. */
    public function assertInViewport(bool $whole = false): void
    {
        $this->check(fn (): bool => $this->visiblePart() >= ($whole ? 0.99 : 0.001), 'on the screen');
    }

    public function assertOutOfViewport(): void
    {
        $this->check(fn (): bool => 0.0 === $this->visiblePart(), 'off the screen');
    }

    /** Apple's smallest target for a finger, in both directions (docs/ux-guidelines.md). */
    public function assertTouchTargets(): void
    {
        $sizes = $this->page->evaluate('(steps) => browserTest.find(steps).map((element) => { const { width, height } = element.getBoundingClientRect(); return Math.min(width, height); })', $this->steps);
        Assert::assertNotEmpty($sizes, $this->describe());
        Assert::assertGreaterThanOrEqual(44, min($sizes), $this->describe());
    }

    /** The part of the element on the screen, from 0 to 1, as the browser sees it (what a parent cuts is out). */
    private function visiblePart(): float
    {
        return (float) $this->evaluate(<<<'JS'
            (element) => new Promise((resolve) => {
                const observer = new IntersectionObserver(([{ intersectionRatio }]) => {
                    observer.disconnect();
                    resolve(intersectionRatio);
                });
                observer.observe(element);
            })
            JS);
    }

    /**
     * @param array{x: float, y: float}|null $position
     *
     * @return array{x: float, y: float}
     */
    private function target(?array $position = null, bool $force = false): array
    {
        $reason = 'not in the page';

        return $this->page->waitUntil(function () use ($position, $force, &$reason): ?array {
            $target = $this->evaluate('(element, options) => browserTest.target(element, options)', ['position' => $position, 'force' => $force]);
            $reason = $target['reason'] ?? null;

            return null === $reason ? $target : null;
        }, function () use (&$reason): string {
            return "to press {$this->describe()}, $reason";
        });
    }

    private function waitForOne(): void
    {
        $this->check(fn (): bool => $this->is('true'), 'in the page');
    }

    private function is(string $expression, mixed $value = null): bool
    {
        return (bool) $this->evaluate("(element, value) => $expression", $value);
    }

    /** @param string|callable(): string $expected */
    private function check(callable $condition, string|callable $expected): void
    {
        $this->page->waitUntil($condition, fn (): string => "{$this->describe()} ".(\is_string($expected) ? $expected : $expected()));
        Assert::assertThat(true, Assert::isTrue()); // Counted: the wait has failed otherwise.
    }

    private function describe(): string
    {
        return implode(' › ', array_map(static fn (array $step): string => 'css' === $step[0] ? (string) $step[1] : trim("$step[0] $step[1]"), $this->steps));
    }

    private function with(string $filter, string|int|null $value): self
    {
        return new self($this->page, [...$this->steps, [$filter, $value]]);
    }
}
