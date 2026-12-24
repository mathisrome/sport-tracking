<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * The spacing scale of docs/ux-guidelines.md ("Spacing"). Tailwind's own is removed in
 * assets/styles/app.css, which lists the only steps that exist: a class off the list (`mt-3`, `gap-1.5`,
 * `h-15`) generates nothing, without an error. So this test checks what the build doesn't say:
 *
 * - the scale itself: Tailwind's multiplier stays off, and what a gap or a margin can take is on the
 *   8 px grid;
 * - every spacing or size class of a template, a Stimulus controller or a PHP class, the kit's
 *   included, has its step;
 * - what no theme can remove: no space-x/y, no arbitrary spacing value (a CSS variable of the kit,
 *   `p-(--card-spacing)`, is a token, not an arbitrary value), no `--spacing()`, which needs the
 *   multiplier, and no margin or gap length off the grid in a stylesheet.
 *
 * An exception goes in EXCEPTIONS, with its reason.
 */
final class SpacingScaleTest extends TestCase
{
    /**
     * Allowed occurrences ("template path:class" => reason).
     *
     * @var array<string, string>
     */
    private const array EXCEPTIONS = [
        'components/ToggleGroup.html.twig:gap-[calc(var(--gap)*var(--spacing))]' => 'The gap comes from the spacing prop (default 2, 8 px).',
        'components/Avatar/Group.html.twig:-space-x-2' => 'Overlaps the avatars of a group: not a space between them.',
        'components/Trace/Collapsible/Content.html.twig:ms-[calc(var(--spacing-2)-1px)]' => 'Puts the guide line under the centre of the icon above it.',
    ];

    /**
     * The theme namespaces a utility reads its step from, in Tailwind's order (all fall back on
     * `--spacing-*`). A negative margin takes the padding it cancels (`@utility -mx-*` in app.css).
     *
     * @var array<string, list<string>>
     */
    private const array NAMESPACES = [
        '-?(?:gap(?:-[xy])?)' => ['gap', 'spacing'],
        '-m[xytrblse]?' => ['padding', 'margin', 'spacing'],
        '-?m(?:[xytrblse]|b[se])?' => ['margin', 'spacing'],
        'p(?:[xytrblse]|b[se])?' => ['padding', 'spacing'],
        '-?scroll-m(?:[xytrblse]|b[se])?' => ['scroll-margin', 'spacing'],
        'scroll-p(?:[xytrblse]|b[se])?' => ['scroll-padding', 'spacing'],
        'size' => ['size', 'spacing'],
        'w' => ['width', 'spacing'],
        'h' => ['height', 'spacing'],
        '(?:min|max)-[wh]' => ['$', 'spacing'],
        '-?(?:inset(?:-(?:[xyse]|b[se]))?|top|right|bottom|left|start|end)' => ['inset', 'spacing'],
        '-?translate(?:-[xyz])?' => ['translate', 'spacing'],
        'basis' => ['flex-basis', 'spacing'],
        '-?indent' => ['text-indent', 'spacing'],
        'border-spacing(?:-[xy])?' => ['border-spacing', 'spacing'],
        'leading' => ['leading', 'spacing'],
        'text-(?:xs|sm|base|lg|[2-9]?xl)\/' => ['leading', 'spacing'],
    ];

    private const string PHP = __DIR__.'/../../src';
    private const string TEMPLATES = __DIR__.'/../../templates';
    private const string CONTROLLERS = __DIR__.'/../../assets/controllers';
    private const string STYLES = __DIR__.'/../../assets/styles';

    public function testTailwindsOwnScaleIsRemoved(): void
    {
        self::assertMatchesRegularExpression('/@theme \{\s*--spacing: initial;/', $this->stylesheet(), 'With a `--spacing` multiplier in its theme, Tailwind generates every step again.');
        self::assertDoesNotMatchRegularExpression('/@theme[^{]*\{[^}]*--spacing:(?! initial;)/', $this->stylesheet());
    }

    public function testAGapOrAMarginOnlyHasStepsOfTheGrid(): void
    {
        $offTheGrid = [];
        foreach (['spacing', 'gap', 'margin'] as $namespace) {
            foreach ($this->steps()[$namespace] ?? [] as $step => $px) {
                if (0.0 !== fmod($px, 8.0)) {
                    $offTheGrid[] = \sprintf('--%s-%s: %s px', $namespace, $step, $px);
                }
            }
        }

        self::assertNotEmpty($this->steps()['spacing'] ?? []);
        self::assertSame([], $offTheGrid, 'Every utility falls back on --spacing-*: a step off the 8 px grid goes in the namespace that needs it (--padding-*, --height-*…).');
    }

    public function testAStepIsWorthFourPixels(): void
    {
        foreach ($this->steps() as $namespace => $steps) {
            foreach ($steps as $step => $px) {
                self::assertSame((float) $step * 4, $px, \sprintf('--%s-%s', $namespace, $step));
            }
        }
    }

    public function testTheTemplatesKeepToTheSpacingScale(): void
    {
        $breaches = [];
        foreach ($this->templates() as $path => $contents) {
            foreach (explode("\n", $contents) as $index => $line) {
                foreach ($this->breaches($line) as $class) {
                    if (!isset(self::EXCEPTIONS[$path.':'.$class])) {
                        $breaches[] = \sprintf('%s:%d %s', $path, $index + 1, $class);
                    }
                }
            }
        }

        self::assertSame([], $breaches, 'No step of assets/styles/app.css backs these classes, or they go around the scale (docs/ux-guidelines.md, "Spacing").');
    }

    public function testTheRuleCatchesWhatItShould(): void
    {
        self::assertSame(['sm:mt-[22px]', 'p-[3px]', 'gap-1', 'sm:gap-x-3', 'space-y-4', 'mt-1', 'md:ms-1.5', 'ml-1.5', 'px-5', 'h-15', 'pointer-coarse:min-w-13', 'top-13', 'inset-s-5', 'text-sm/7', 'mbs-3'], $this->breaches('<div class="flex gap-1 sm:gap-x-3 p-(--card-spacing) space-y-4 sm:mt-[22px] p-[3px] gap-2 gap-y-6 md:gap-4 pb-[max(0.75rem,env(safe-area-inset-bottom))] -mb-px mt-1 md:ms-1.5 ml-1.5 mt-24 mx-auto -mx-1 -m-1 -ml-1 px-2.5 py-1 px-5 h-15 h-11 pointer-coarse:min-w-13 w-1/2 w-full max-w-3xl top-13 top-1/2 -translate-x-1/2 size-3.5 inset-s-5 inset-s-4 text-sm/7 text-sm/5 text-foreground/60 mbs-3">'));
        self::assertSame(['[--cell-size:--spacing(7)]', 'max-h-[calc(100dvh-(--spacing(4)))]', 'var(--spacing-7)'], $this->breaches('<div class="size-[var(--spacing-7)] w-[var(--size-7)] [--cell-size:--spacing(7)] max-h-[calc(100dvh-(--spacing(4)))] h-[calc(var(--spacing-4)+1px)]">'));
    }

    public function testTheStylesheetsKeepToTheGrid(): void
    {
        $breaches = [];
        foreach (new Finder()->files()->in(self::STYLES)->name('*.css') as $file) {
            foreach (explode("\n", $file->getContents()) as $index => $line) {
                foreach ($this->cssBreaches($line) as $declaration) {
                    $breaches[] = \sprintf('assets/styles/%s:%d %s', str_replace('\\', '/', $file->getRelativePathname()), $index + 1, $declaration);
                }
            }
        }

        self::assertSame([], $breaches, 'Spacing off the 8 px grid of docs/ux-guidelines.md ("Spacing") in a stylesheet.');
    }

    public function testTheStylesheetRuleCatchesWhatItShould(): void
    {
        self::assertSame(['margin: 4px 0 0;'], $this->cssBreaches('    margin: 4px 0 0;'));
        self::assertSame(['margin-inline: 0.75rem;'], $this->cssBreaches('margin-inline: 0.75rem;'));
        self::assertSame([], $this->cssBreaches('padding-inline: 0.75rem;'), 'Padding is a control\'s inside, not the grid.');
        self::assertSame(['gap: var(--padding-3);'], $this->cssBreaches('gap: var(--padding-3);'));
        self::assertSame([], $this->cssBreaches('margin: 8px 0 0; padding: 1rem; gap: var(--spacing-2); row-gap: 0;'));
        self::assertSame([], $this->cssBreaches('padding-bottom: env(safe-area-inset-bottom); border-width: 1px; inset: auto;'));
    }

    /**
     * The margin and gap declarations of a stylesheet line whose length is off the 8 px grid
     * (px, rem, or a step of another namespace than the grid's; `env()` values are the device's).
     *
     * @return list<string>
     */
    private function cssBreaches(string $line): array
    {
        preg_match_all('/(?<![\w-])((?:margin|gap|row-gap|column-gap)(?:-[a-z]+)*)\s*:\s*([^;}]+);?/', $line, $declarations, \PREG_SET_ORDER);

        $breaches = [];
        foreach ($declarations as [$declaration, , $value]) {
            $value = (string) preg_replace('/env\([^)]*\)/', '', $value);
            preg_match_all('/var\(--(?:padding|size|(?:min-|max-)?(?:width|height)|inset|translate|leading|scroll-[a-z]+)-([\d_]+)\)|(-?\d*\.?\d+)(px|rem)\b/', $value, $lengths, \PREG_SET_ORDER);
            foreach ($lengths as $length) {
                $px = '' !== $length[1] ? (float) str_replace('_', '.', $length[1]) * 4 : (float) $length[2] * ('rem' === $length[3] ? 16 : 1);
                if (0.0 !== fmod(abs($px), 8.0)) {
                    $breaches[] = trim($declaration);
                    break;
                }
            }
        }

        return $breaches;
    }

    private function stylesheet(): string
    {
        return (string) file_get_contents(self::STYLES.'/app.css');
    }

    /**
     * The steps the theme declares, in px, by namespace (`['padding' => ['2.5' => 10.0]]`).
     *
     * @return array<string, array<array-key, float>>
     */
    private function steps(): array
    {
        static $steps = [];
        if ([] === $steps) {
            preg_match_all('/^\s*--([a-z-]+)-(\d+(?:_\d+)?): ([\d.]+)(px|rem);/m', $this->stylesheet(), $declarations, \PREG_SET_ORDER);
            foreach ($declarations as [, $namespace, $step, $length, $unit]) {
                $steps[$namespace][str_replace('_', '.', $step)] = (float) $length * ('rem' === $unit ? 16 : 1);
            }
        }

        return $steps;
    }

    /** Whether the theme has the step a class asks for (`-mx-2.5`); a utility without steps always passes. */
    private function hasStep(string $utility, string $step): bool
    {
        foreach (self::NAMESPACES as $pattern => $namespaces) {
            if (1 === preg_match('/^'.$pattern.'$/', $utility)) {
                return array_any($namespaces, fn (string $namespace): bool => isset($this->steps()['$' === $namespace ? strtr($utility, ['-w' => '-width', '-h' => '-height']) : $namespace][$step]));
            }
        }

        return true;
    }

    /**
     * The classes of a line that break the scale.
     *
     * @return list<string>
     */
    private function breaches(string $line): array
    {
        $breaches = [];

        // A class built on `--spacing()` generates nothing either.
        preg_match_all('/[^\s"\']*--spacing\([^\s"\']*/', $line, $functions);
        array_push($breaches, ...$functions[0]);

        // Neither does a variable the theme doesn't declare (`var(--spacing-7)`).
        preg_match_all('/var\(--(spacing|gap|margin|padding|size|(?:min-|max-)?(?:width|height)|inset|translate|leading|scroll-(?:margin|padding))-(\d+(?:_\d+)?)\)/', $line, $variables, \PREG_SET_ORDER);
        foreach ($variables as [$variable, $namespace, $step]) {
            if (!isset($this->steps()[$namespace][str_replace('_', '.', $step)])) {
                $breaches[] = $variable;
            }
        }

        preg_match_all('/(?<![\w\-\[.#])((?:[\w@\/\-\[\]=&>*]+:)*)(-?(?:gap(?:-[xy])?|space-[xy]|[pm][xytrblse]?))-(\[[^\]\s]*\]|\([^)\s]*\))(?![\w\-])/', $line, $matches, \PREG_SET_ORDER);
        foreach ($matches as [$class, , , $value]) {
            if (str_starts_with($value, '[') && !str_contains($value, 'env(') && !str_contains($value, '--spacing(')) {
                $breaches[] = $class;
            }
        }

        preg_match_all('/(?<![\w\-\[.#])((?:[\w@\/\-\[\]=&>*]+:)*)(-?[a-z]+(?:-[a-z]+)*-|text-(?:xs|sm|base|lg|[2-9]?xl)\/)(\d+(?:\.\d+)?)(?![\w\-\/.%])/', $line, $matches, \PREG_SET_ORDER);
        foreach ($matches as [$class, , $utility, $step]) {
            $utility = rtrim($utility, '-');
            if (1 === preg_match('/^-?space-[xy]$/', $utility) || !$this->hasStep($utility, $step)) {
                $breaches[] = $class;
            }
        }

        return $breaches;
    }

    /**
     * Every template (path relative to templates/ => contents), every
     * Stimulus controller and every PHP class, whose class strings build HTML too.
     *
     * @return array<string, string>
     */
    private function templates(): array
    {
        $templates = [];
        foreach (new Finder()->files()->in(self::TEMPLATES)->name('*.twig') as $file) {
            $templates[str_replace('\\', '/', $file->getRelativePathname())] = $file->getContents();
        }
        foreach (new Finder()->files()->in(self::CONTROLLERS)->name('*.js') as $file) {
            $templates['assets/controllers/'.str_replace('\\', '/', $file->getRelativePathname())] = $file->getContents();
        }

        foreach (new Finder()->files()->in(self::PHP)->name('*.php') as $file) {
            $templates['src/'.str_replace('\\', '/', $file->getRelativePathname())] = $file->getContents();
        }

        return $templates;
    }
}
