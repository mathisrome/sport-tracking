<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * The design tokens of docs/ux-guidelines.md ("Apple's Human Interface Guidelines"), checked on every
 * template, Stimulus controller and stylesheet, the kit's included:
 *
 * - colours: semantic tokens only (`bg-background`, `text-muted-foreground`, `bg-destructive/10`), so
 *   that light and dark appearances switch together; no Tailwind palette colour (`text-red-600`,
 *   `bg-white`), no colour literal (`#fff`, `rgb()`, `oklch(0.5 0 0)`) outside a token's declaration in a
 *   stylesheet. A colour derived from a token (`oklch(from var(--primary) …)`, `color-mix(… var(--x) …)`)
 *   and the CSS system colours (`Canvas`, `CanvasText`) follow the appearance and are allowed;
 * - text sizes: the type scale's steps only (TEXT_SIZES), no arbitrary size (`text-[13px]`) and no
 *   `font-size` in a stylesheet outside a token;
 * - fonts: the system font (San Francisco on Apple devices) of the theme, `font-mono` for code; no
 *   other family (`font-serif`, `font-[…]`, a `font-family` outside a token).
 *
 * Emails (templates/email/) are left out: a mail client reads inline styles only, not the app's CSS.
 * An exception goes in EXCEPTIONS, with its reason.
 */
final class DesignTokensTest extends TestCase
{
    /**
     * The type scale (text-* steps) a template may use. Changing it is a change to docs/ux-guidelines.md.
     *
     * @var list<string>
     */
    public const array TEXT_SIZES = ['xs', 'sm', 'base', 'lg', 'xl', '2xl'];

    /**
     * Allowed occurrences ("path:class" => reason), the path relative to templates/ (or from
     * assets/controllers/ for a Stimulus controller).
     *
     * @var array<string, string>
     */
    private const array EXCEPTIONS = [
        // A scrim dims the page behind a modal, black in both appearances (Apple's dimming view).
        'components/AlertDialog/Content.html.twig:open:backdrop:bg-black/10' => 'The scrim behind a modal, black in both appearances.',
        'components/Dialog/Content.html.twig:open:backdrop:bg-black/10' => 'The scrim behind a modal, black in both appearances.',
        'components/Drawer/Content.html.twig:backdrop:bg-black/10' => 'The scrim behind a modal, black in both appearances.',
        'components/Sheet/Content.html.twig:backdrop:bg-black/10' => 'The scrim behind a modal, black in both appearances.',
        // A slider's thumb is white in both appearances (UISlider).
        'components/Slider.html.twig:bg-white' => 'A slider\'s thumb, white in both appearances.',
        // The kit's compact controls (size sm) and the calendar's week numbers: 12.8 px, to move to the scale
        // with the iOS foundations.
        'components/Button.html.twig:text-[0.8rem]' => 'Kit size sm: to move to the type scale.',
        'components/Toggle.html.twig:text-[0.8rem]' => 'Kit size sm: to move to the type scale.',
        'components/ToggleGroup/Item.html.twig:text-[0.8rem]' => 'Kit size sm: to move to the type scale.',
        'components/Calendar.html.twig:text-[0.8rem]' => 'Kit week numbers: to move to the type scale.',
    ];

    /**
     * Files left out as a whole, with their reason (path relative to templates/, or from
     * assets/controllers/ for a Stimulus controller => reason).
     *
     * @var array<string, string>
     */
    private const array EXCLUDED_FILES = [
        'components/FlashMessages.html.twig' => 'Success and info flashes in palette colours (emerald, sky): to move to semantic tokens (success, info) with the iOS foundations.',
        'assets/controllers/sonner_controller.js' => 'The kit\'s toasts (unused by the app: flashes are FlashMessages): palette colours to move to semantic tokens with the iOS foundations.',
    ];

    private const string TEMPLATES = __DIR__.'/../../templates';
    private const string CONTROLLERS = __DIR__.'/../../assets/controllers';
    private const string STYLES = __DIR__.'/../../assets/styles';

    private const string PALETTE = 'slate|gray|zinc|neutral|stone|mauve|olive|mist|taupe|red|orange|amber|yellow|lime|green|emerald|teal|cyan|sky|blue|indigo|violet|purple|fuchsia|pink|rose';

    private const string COLOR_UTILITIES = 'text|bg|border(?:-[xytrbse])?|ring|ring-offset|outline|fill|stroke|from|via|to|decoration|divide|accent|caret|shadow|inset-shadow|placeholder';

    public function testTheTemplatesUseTheDesignTokens(): void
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

        self::assertSame([], $breaches, 'A colour, a text size or a font outside the design tokens of docs/ux-guidelines.md ("Apple\'s Human Interface Guidelines").');
    }

    public function testTheExceptionsStillApply(): void
    {
        $found = [];
        foreach ($this->templates() as $path => $contents) {
            foreach ($this->breaches($contents) as $class) {
                $found[$path.':'.$class] = true;
            }
        }

        self::assertSame([], array_keys(array_diff_key(self::EXCEPTIONS, $found)), 'An exception no longer matches anything: remove it from EXCEPTIONS.');
        $templates = $this->templates(withExcluded: true);
        foreach (array_keys(self::EXCLUDED_FILES) as $file) {
            self::assertNotSame([], isset($templates[$file]) ? $this->breaches($templates[$file]) : [], \sprintf('%s no longer exists or keeps to the tokens: remove it from EXCLUDED_FILES.', $file));
        }
    }

    public function testTheRuleCatchesWhatItShould(): void
    {
        self::assertSame(
            ['text-red-600', 'dark:bg-zinc-900', 'bg-white', 'hover:text-black/80', 'bg-[#ff0000]', 'text-[rgb(0,0,0)]', 'border-[oklch(0.9_0_0)]', 'dark:bg-[color-mix(in_oklab,var(--color-red-900)_20%,var(--background))]', 'text-[13px]', 'md:text-3xl', 'font-serif', 'font-[Inter]', 'bg-(--color-red-500)'],
            $this->breaches('<p class="text-red-600 dark:bg-zinc-900 bg-white hover:text-black/80 bg-[#ff0000] text-[rgb(0,0,0)] border-[oklch(0.9_0_0)] dark:bg-[color-mix(in_oklab,var(--color-red-900)_20%,var(--background))] text-[13px] md:text-3xl font-serif font-[Inter] bg-(--color-red-500)">'),
        );
        self::assertSame(['style="color: #333"'], $this->breaches('<span style="color: #333">'));
        self::assertSame(
            [],
            $this->breaches('<p class="text-sm md:text-base text-muted-foreground bg-destructive/10 dark:bg-input/30 text-start text-balance text-ellipsis font-medium font-mono bg-[Canvas] text-[CanvasText] bg-[oklch(from_var(--primary)_0.93_calc(c*0.4)_h)] bg-[color-mix(in_oklch,var(--muted),var(--foreground)_5%)] border-transparent bg-current fill-none text-(--x) font-[600] text-[length:var(--text-sm)] ring-ring/50 to-50% from-10%" href="#main">'),
            'Tokens, derived colours, system colours, alignment and an anchor are allowed.',
        );
    }

    public function testTheStylesheetsKeepColoursSizesAndFontsInTokens(): void
    {
        $breaches = [];
        foreach (new Finder()->files()->in(self::STYLES)->name('*.css') as $file) {
            foreach (explode("\n", $file->getContents()) as $index => $line) {
                foreach ($this->cssBreaches($line) as $declaration) {
                    $breaches[] = \sprintf('assets/styles/%s:%d %s', str_replace('\\', '/', $file->getRelativePathname()), $index + 1, $declaration);
                }
            }
        }

        self::assertSame([], $breaches, 'A colour, a text size or a font outside a token in a stylesheet (docs/ux-guidelines.md, "Apple\'s Human Interface Guidelines").');
    }

    public function testTheStylesheetRuleCatchesWhatItShould(): void
    {
        self::assertSame(['color: #333;'], $this->cssBreaches('    color: #333;'));
        self::assertSame(['background-color: rgb(0 0 0 / 50%);'], $this->cssBreaches('background-color: rgb(0 0 0 / 50%);'));
        self::assertSame(['outline: 2px solid oklch(0.5 0 0);'], $this->cssBreaches('outline: 2px solid oklch(0.5 0 0);'));
        self::assertSame(['font-size: 13px;'], $this->cssBreaches('font-size: 13px;'));
        self::assertSame(['font-family: Inter, sans-serif;'], $this->cssBreaches('font-family: Inter, sans-serif;'));
        self::assertSame([], $this->cssBreaches('    --background: oklch(1 0 0);'), 'A token\'s declaration holds the literal.');
        self::assertSame([], $this->cssBreaches('    --tw-ring-offset-color: #fff;'));
        self::assertSame([], $this->cssBreaches('/* color: #fff */ padding: 0;'), 'A comment is no declaration.');
        self::assertSame([], $this->cssBreaches('outline: 2px solid var(--muted-foreground); color: CanvasText; font-size: var(--text-sm);'));
    }

    /**
     * The colour, size and font declarations of a stylesheet line that aren't tokens: a literal colour, a
     * font size or a font family anywhere but in a custom property (`--name: …`).
     *
     * @return list<string>
     */
    private function cssBreaches(string $line): array
    {
        $line = (string) preg_replace('#/\*.*?\*/#', '', $line);
        preg_match_all('/(?<![\w-])([a-z][a-z-]*)\s*:\s*([^;{}]+);?/', $line, $declarations, \PREG_SET_ORDER);

        $breaches = [];
        foreach ($declarations as [$declaration, $property, $value]) {
            $breach = match (true) {
                'font-size' === $property => !str_contains($value, 'var('),
                'font-family' === $property => !str_contains($value, 'var(') && 'inherit' !== trim($value),
                default => 1 === preg_match('/#[0-9a-f]{3,8}\b|\b(?:rgba?|hsla?|oklch|oklab|lab|lch|hwb)\(\s*[\d.]/i', $value),
            };
            if ($breach) {
                $breaches[] = trim($declaration);
            }
        }

        return $breaches;
    }

    /**
     * The classes and inline styles of a line that leave the design tokens.
     *
     * @return list<string>
     */
    private function breaches(string $line): array
    {
        $breaches = [];
        $prefix = '(?<![\w\-\[\/#])((?:[\w@\/\-\[\]=&>*.]+:)*)';

        // A palette colour, white or black.
        preg_match_all('/'.$prefix.'((?:'.self::COLOR_UTILITIES.')-(?:(?:'.self::PALETTE.')-\d{2,3}|white|black)(?:\/[\w.]+)?)(?![\w\-])/', $line, $matches);
        array_push($breaches, ...$matches[0]);

        // An arbitrary colour: a literal or a palette colour through its variable (`var(--color-red-900)`),
        // not a token (`var(--muted)`), a colour derived from one or a system colour.
        preg_match_all('/'.$prefix.'((?:'.self::COLOR_UTILITIES.')-\[([^\]\s]+)\])(?![\w\-])/', $line, $matches, \PREG_SET_ORDER);
        foreach ($matches as [$class, , , $value]) {
            if (1 === preg_match('/^#[0-9a-f]{3,8}$|^(?:color:)?(?:rgba?|hsla?|oklch|oklab|lab|lch|hwb)\(\s*[\d.]|--color-(?:'.self::PALETTE.'|white|black)\b/i', $value)) {
                $breaches[] = $class;
            }
        }

        // A palette colour through Tailwind's variable shorthand: `bg-(--color-red-500)`.
        preg_match_all('/'.$prefix.'((?:'.self::COLOR_UTILITIES.')-\((?:color:)?--color-(?:'.self::PALETTE.'|white|black)\b[^)\s]*\))(?![\w\-])/', $line, $matches);
        array_push($breaches, ...$matches[0]);

        // A text size off the scale, an arbitrary size.
        preg_match_all('/'.$prefix.'(text-(\d?xl|xs|sm|base|lg|\[[^\]\s]+\]))(?![\w\-])/', $line, $matches, \PREG_SET_ORDER);
        foreach ($matches as [$class, , , $value]) {
            $size = str_starts_with($value, '[') && 1 !== preg_match('/^\[[\d.]+(?:px|rem|em)\]$|^\[length:(?!var\()/', $value) ? null : $value;
            if (null !== $size && !\in_array($size, self::TEXT_SIZES, true)) {
                $breaches[] = $class;
            }
        }

        // A font family other than the system font and code's monospace.
        preg_match_all('/'.$prefix.'(font-(?:serif|\[(?![\d.]+\]|weight:)[^\]\s]+\]))(?![\w\-])/', $line, $matches);
        array_push($breaches, ...$matches[0]);

        // An inline style with a literal colour, size or family.
        preg_match_all('/style="[^"]*(?:#[0-9a-f]{3,8}\b|\b(?:rgba?|hsla?|oklch)\(|font-size|font-family)[^"]*"/i', $line, $matches);
        array_push($breaches, ...$matches[0]);

        // In the order they appear, as the line reads.
        usort($breaches, static fn (string $a, string $b): int => strpos($line, $a) <=> strpos($line, $b));

        return array_values(array_unique($breaches));
    }

    /**
     * Every template (path relative to templates/ => contents), but the bundles' overrides and the
     * emails, and every Stimulus controller, whose class strings build HTML too, but EXCLUDED_FILES.
     *
     * @return array<string, string>
     */
    private function templates(bool $withExcluded = false): array
    {
        $templates = [];
        foreach (new Finder()->files()->in(self::TEMPLATES)->name('*.twig')->exclude(['bundles', 'email']) as $file) {
            $templates[str_replace('\\', '/', $file->getRelativePathname())] = $file->getContents();
        }
        foreach (new Finder()->files()->in(self::CONTROLLERS)->name('*.js') as $file) {
            $templates['assets/controllers/'.str_replace('\\', '/', $file->getRelativePathname())] = $file->getContents();
        }

        return $withExcluded ? $templates : array_diff_key($templates, self::EXCLUDED_FILES);
    }
}
