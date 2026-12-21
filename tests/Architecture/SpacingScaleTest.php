<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * The spacing scale of docs/ux-guidelines.md ("Spacing"), an 8 px grid, checked on every template,
 * Stimulus controller and stylesheet, the kit's included: the space between elements, gaps and
 * margins, on the grid, no space-x/y, no arbitrary spacing value (a CSS variable of the kit,
 * `p-(--card-spacing)`, is a token, not an arbitrary value). A padding (a control's inside) and a
 * negative margin (which cancels one) are left free. The kit's components are part of it: their gaps
 * and margins were moved to the grid, to redo after a kit update.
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
        'components/ToggleGroup.html.twig:gap-[--spacing(var(--gap))]' => 'The gap comes from the spacing prop (default 2, 8 px).',
        'components/Avatar/Group.html.twig:-space-x-2' => 'Overlaps the avatars of a group: not a space between them.',
        'components/Trace/Collapsible/Content.html.twig:ms-[calc(--spacing(2)-1px)]' => 'Puts the guide line under the centre of the icon above it.',
    ];

    private const string TEMPLATES = __DIR__.'/../../templates';
    private const string CONTROLLERS = __DIR__.'/../../assets/controllers';
    private const string STYLES = __DIR__.'/../../assets/styles';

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

        self::assertSame([], $breaches, 'Spacing outside the scale of docs/ux-guidelines.md ("Spacing").');
    }

    public function testTheRuleCatchesWhatItShould(): void
    {
        self::assertSame(['gap-1', 'sm:gap-x-3', 'space-y-4', 'sm:mt-[22px]', 'p-[3px]', 'mt-1', 'md:ms-1.5'], $this->breaches('<div class="flex gap-1 sm:gap-x-3 p-(--card-spacing) space-y-4 sm:mt-[22px] p-[3px] gap-2 gap-y-6 md:gap-4 pb-[max(0.75rem,env(safe-area-inset-bottom))] -mb-px mt-1 md:ms-1.5 mt-24 mx-auto -mx-1 px-2.5 py-1">'));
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
        self::assertSame(['gap: --spacing(3);'], $this->cssBreaches('gap: --spacing(3);'));
        self::assertSame([], $this->cssBreaches('margin: 8px 0 0; padding: 1rem; gap: --spacing(2); row-gap: 0;'));
        self::assertSame([], $this->cssBreaches('padding-bottom: env(safe-area-inset-bottom); border-width: 1px; inset: auto;'));
    }

    /**
     * The margin and gap declarations of a stylesheet line whose length is off the 8 px grid
     * (px, rem, or the spacing step through `--spacing()`; `env()` values are the device's).
     *
     * @return list<string>
     */
    private function cssBreaches(string $line): array
    {
        preg_match_all('/(?<![\w-])((?:margin|gap|row-gap|column-gap)(?:-[a-z]+)*)\s*:\s*([^;}]+);?/', $line, $declarations, \PREG_SET_ORDER);

        $breaches = [];
        foreach ($declarations as [$declaration, , $value]) {
            $value = (string) preg_replace('/env\([^)]*\)/', '', $value);
            preg_match_all('/--spacing\(\s*(-?[\d.]+)\s*\)|(-?\d*\.?\d+)(px|rem)\b/', $value, $lengths, \PREG_SET_ORDER);
            foreach ($lengths as $length) {
                $px = '' !== $length[1] ? (float) $length[1] * 4 : (float) $length[2] * ('rem' === $length[3] ? 16 : 1);
                if (0.0 !== fmod(abs($px), 8.0)) {
                    $breaches[] = trim($declaration);
                    break;
                }
            }
        }

        return $breaches;
    }

    /**
     * Whether a step value is on the 8 px grid (an even Tailwind step, 4 px each); a word (`auto`, `px`,
     * `full`) is no spacing step.
     */
    private function onTheGrid(string $value): bool
    {
        return !is_numeric($value) || 0.0 === fmod((float) $value, 2.0);
    }

    /**
     * The classes of a line that break the scale.
     *
     * @return list<string>
     */
    private function breaches(string $line): array
    {
        preg_match_all('/(?<![\w\-\[])((?:[\w@\/\-\[\]=&>*]+:)*)(-?(?:gap(?:-[xy])?|space-[xy]|[pm][xytrbse]?)-(\[[^\]\s]*\]|\([^)\s]*\)|[\w.\/]+))(?![\w\-])/', $line, $matches, \PREG_SET_ORDER);

        $breaches = [];
        foreach ($matches as [$class, , $utility, $value]) {
            $breach = match (true) {
                str_starts_with($value, '(') => false,
                str_starts_with($value, '[') => !str_contains($value, 'env('),
                str_starts_with($utility, 'space-') => true,
                str_starts_with($utility, 'gap'), str_starts_with($utility, 'm') => !$this->onTheGrid($value),
                default => false,
            };
            if ($breach) {
                $breaches[] = $class;
            }
        }

        return $breaches;
    }

    /**
     * Every template (path relative to templates/ => contents), but the bundles' overrides, and every
     * Stimulus controller, whose class strings build HTML too.
     *
     * @return array<string, string>
     */
    private function templates(): array
    {
        $templates = [];
        foreach (new Finder()->files()->in(self::TEMPLATES)->name('*.twig')->exclude('bundles') as $file) {
            $templates[str_replace('\\', '/', $file->getRelativePathname())] = $file->getContents();
        }
        foreach (new Finder()->files()->in(self::CONTROLLERS)->name('*.js') as $file) {
            $templates['assets/controllers/'.str_replace('\\', '/', $file->getRelativePathname())] = $file->getContents();
        }

        return $templates;
    }
}
