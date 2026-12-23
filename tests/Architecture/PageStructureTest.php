<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * The page rules of docs/ux-guidelines.md that the templates show ("Page structure", "Lists", "Badges",
 * "Corners"), on the app's own templates; the kit's parts (components/Card/…) are left out.
 */
final class PageStructureTest extends TestCase
{
    /**
     * Small parts inside a control or a line of text, rounder than their size allows with the controls'
     * radius ("path:class" => reason). A mark of 28 px or less (`size-6`, `size-7`) needs no exception.
     *
     * @var array<string, string>
     */
    private const array SMALL_PARTS = [
        'components/LocaleSwitcher.html.twig:rounded-md' => 'A segment inside the switcher, whose own corners are the controls\'.',
        'progress/_chart.html.twig:rounded-xs' => 'An 8 px square of the chart\'s legend.',
    ];

    /** The kit's single-file components keep their own radii: only the app's components are read. */
    private const array KIT_FILES = ['Alert', 'Attachment', 'Bubble', 'Button', 'ButtonGroup', 'Calendar', 'Checkbox', 'CodeBlock', 'Command', 'Kbd', 'Menubar', 'NativeSelect', 'NavigationMenu', 'Skeleton', 'Toast', 'Toggle', 'ToggleGroup', 'Trace', 'Badge'];

    public function testTheWayBackIsTheFirstThingOfThePage(): void
    {
        $breaches = [];
        foreach ($this->templates() as $path => $contents) {
            if (str_contains($contents, 'lucide:arrow-left') && !\in_array($path, ['components/BackLink.html.twig', 'components/ProgramDays.html.twig'], true)) {
                $breaches[] = $path.' draws its own back arrow: <twig:BackLink>.';
            }
            $back = strpos($contents, '<twig:BackLink');
            $title = strpos($contents, '<twig:PageTitle');
            if (false !== $back && false !== $title && $title < $back) {
                $breaches[] = $path.' has its back link under the title.';
            }
        }

        self::assertSame([], $breaches);
    }

    public function testARowThatOpensAPageEndsWithAChevron(): void
    {
        $lists = 0;
        foreach ($this->templates() as $path => $contents) {
            $links = preg_match_all('/^\s*data-row-link$/m', $contents);
            $lists += $links;
            self::assertSame($links, substr_count($contents, '<twig:RowChevron />'), $path.': one <twig:RowChevron> per row opened by a data-row-link.');
        }

        self::assertGreaterThan(0, $lists, 'No list row found: the rule checks nothing.');
    }

    public function testABadgeNamesItsMeaning(): void
    {
        foreach ($this->templates() as $path => $contents) {
            preg_match_all('/<twig:Badge\b[^>]*>/', $contents, $badges);
            foreach ($badges[0] as $badge) {
                self::assertStringContainsString('variant=', $badge, $path.': a badge without a variant is solid like a button.');
                self::assertStringNotContainsString("'default'", $badge, $path.': the solid badge looks like a button.');
            }
        }
    }

    public function testThereAreTwoCornerRadii(): void
    {
        $breaches = [];
        $found = [];
        foreach ($this->templates() as $path => $contents) {
            foreach (explode("\n", $contents) as $index => $line) {
                preg_match_all('/(?<![\w-])rounded(?:-[trbles]{1,2})?(?:-(?:xs|sm|md|2xl|3xl|4xl))?(?![\w-])/', $line, $matches);
                foreach ($matches[0] as $class) {
                    if (isset(self::SMALL_PARTS[$path.':'.$class])) {
                        $found[$path.':'.$class] = true;
                    } elseif (1 !== preg_match('/\bsize-[67]\b/', $line)) {
                        $breaches[] = \sprintf('%s:%d %s', $path, $index + 1, $class);
                    }
                }
            }
        }

        self::assertSame([], $breaches, 'rounded-xl for a block on the page, rounded-lg for a control or a box inside a block.');
        self::assertSame([], array_keys(array_diff_key(self::SMALL_PARTS, $found)), 'No longer there: remove it from SMALL_PARTS.');
    }

    public function testFrenchQuotesHoldTheirText(): void
    {
        $french = (string) file_get_contents(\dirname(__DIR__, 2).'/translations/messages.fr.yaml');

        self::assertStringContainsString("«\u{a0}", $french);
        self::assertDoesNotMatchRegularExpression('/«(?!\x{a0})|(?<!\x{a0})»/u', $french, 'A non-breaking space inside « », so that a quote never ends a line alone.');
    }

    /**
     * @return array<string, string> path relative to templates/ => contents without the Twig comments' text
     */
    private function templates(): array
    {
        $root = \dirname(__DIR__, 2).'/templates';
        $templates = [];
        foreach (new Finder()->files()->in($root)->name('*.twig')->exclude(['bundles', 'email']) as $file) {
            $path = str_replace('\\', '/', $file->getRelativePathname());
            if (1 === preg_match('#^components/(?:[^/]+/|(?:'.implode('|', self::KIT_FILES).')\.)#', $path)) {
                continue;
            }
            $templates[$path] = (string) preg_replace_callback('/\{#.*?#\}/s', static fn (array $comment): string => str_repeat("\n", substr_count($comment[0], "\n")), $file->getContents());
        }

        return $templates;
    }
}
