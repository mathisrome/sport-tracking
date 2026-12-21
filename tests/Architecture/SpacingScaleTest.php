<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * The spacing scale of docs/ux-guidelines.md ("Spacing"), checked on the app's templates: a gap from
 * the scale, no space-x/y, no arbitrary spacing value. The shadcn kit's components keep their own
 * spacing: they are found from the kit installed in vendor/, so a component added with ux:install is
 * excepted without a list to update.
 *
 * An exception goes in EXCEPTIONS, with its reason.
 */
final class SpacingScaleTest extends TestCase
{
    /** Gap steps of the scale. */
    private const array GAPS = ['0', '0.5', '1', '2', '4', '6'];

    /**
     * Allowed occurrences ("template path:class" => reason).
     *
     * @var array<string, string>
     */
    private const array EXCEPTIONS = [
        'components/LocaleSwitcher.html.twig:p-[3px]' => 'Drawn as the kit\'s Tabs/List, whose padding it copies.',
    ];

    private const string KIT = __DIR__.'/../../vendor/symfony/ux-toolkit/kits/shadcn';
    private const string TEMPLATES = __DIR__.'/../../templates';

    public function testTheAppsTemplatesKeepToTheSpacingScale(): void
    {
        $breaches = [];
        foreach ($this->appTemplates() as $path => $contents) {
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
        self::assertSame(['gap-3', 'sm:gap-x-1.5', 'space-y-4', 'sm:mt-[22px]', 'p-[3px]'], $this->breaches('<div class="flex gap-3 sm:gap-x-1.5 space-y-4 sm:mt-[22px] p-[3px] gap-2 gap-y-6 md:gap-4 pb-[max(0.75rem,env(safe-area-inset-bottom))] -mb-px">'));
    }

    /**
     * The classes of a line that break the scale.
     *
     * @return list<string>
     */
    private function breaches(string $line): array
    {
        preg_match_all('/(?<![\w\-\[])((?:[\w@\/\-\[\]=&>*]+:)*)(-?(?:gap(?:-[xy])?|space-[xy]|[pm][xytrbse]?)-(\[[^\]\s]*\]|[\w.\/]+))(?![\w\-])/', $line, $matches, \PREG_SET_ORDER);

        $breaches = [];
        foreach ($matches as [$class, , $utility, $value]) {
            $arbitrary = str_starts_with($value, '[');
            $breach = match (true) {
                $arbitrary => !str_contains($value, 'env('),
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
     * The app's templates (path relative to templates/ => contents), without the kit's components.
     *
     * @return array<string, string>
     */
    private function appTemplates(): array
    {
        $kit = [];
        foreach (new Finder()->directories()->in(self::KIT)->depth(0) as $directory) {
            $kit[] = str_replace('-', '', ucwords($directory->getFilename(), '-'));
        }
        self::assertNotEmpty($kit, 'The shadcn kit is installed in vendor/.');

        $templates = [];
        foreach (new Finder()->files()->in(self::TEMPLATES)->name('*.twig')->exclude('bundles') as $file) {
            $path = str_replace('\\', '/', $file->getRelativePathname());
            if (1 === preg_match('#^components/([^/.]+)[/.]#', $path, $match) && \in_array($match[1], $kit, true)) {
                continue;
            }
            $templates[$path] = $file->getContents();
        }

        return $templates;
    }
}
