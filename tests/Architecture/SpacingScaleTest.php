<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * The spacing scale of docs/ux-guidelines.md ("Spacing"), an 8 px grid, checked on every
 * template and Stimulus controller, the kit's included: a gap from the scale, no space-x/y, no arbitrary spacing
 * value (a CSS variable of the kit, `p-(--card-spacing)`, is a token, not an arbitrary value). The
 * kit's components are part of it: their gaps were moved to the scale, to redo after a kit update.
 *
 * An exception goes in EXCEPTIONS, with its reason.
 */
final class SpacingScaleTest extends TestCase
{
    /** Gap steps of the scale: multiples of 8 px (Tailwind's step is 4 px). */
    private const array GAPS = ['0', '2', '4', '6', '8', '10', '12', '16'];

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
        self::assertSame(['gap-1', 'sm:gap-x-3', 'space-y-4', 'sm:mt-[22px]', 'p-[3px]'], $this->breaches('<div class="flex gap-1 sm:gap-x-3 p-(--card-spacing) space-y-4 sm:mt-[22px] p-[3px] gap-2 gap-y-6 md:gap-4 pb-[max(0.75rem,env(safe-area-inset-bottom))] -mb-px">'));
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
                str_starts_with($utility, 'gap') => !\in_array($value, self::GAPS, true),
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
