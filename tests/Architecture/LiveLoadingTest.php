<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * A button of a Live Component is disabled during its own actions only (docs/live-components.md, "Forms"):
 * `data-loading="action(save)|addAttribute(disabled)"`. Without an action, any request disables it, the
 * validation started by leaving a field to press it included: the browser then sends no click, and nothing
 * is saved, without a word (tests/Browser/save-after-edit.spec.mjs).
 */
final class LiveLoadingTest extends TestCase
{
    private const string TEMPLATES = __DIR__.'/../../templates';

    public function testNoTemplateDisablesAControlDuringAnyRequest(): void
    {
        $breaches = [];
        foreach (new Finder()->files()->in(self::TEMPLATES)->name('*.twig') as $file) {
            foreach ($this->unscoped($file->getContents()) as $directive) {
                $breaches[] = $file->getRelativePathname().': '.$directive;
            }
        }

        self::assertSame([], $breaches, 'Name the actions that disable the control: data-loading="action(save)|addAttribute(disabled)".');
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('provideDirectives')]
    public function testTheRuleReadsEachDirective(string $template, array $expected): void
    {
        self::assertSame($expected, $this->unscoped($template));
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function provideDirectives(): iterable
    {
        yield 'any request' => ['<b data-loading="addAttribute(disabled)">', ['addAttribute(disabled)']];
        yield 'one action' => ['<b data-loading="action(save)|addAttribute(disabled)">', []];
        yield 'several actions, in a variable' => ["{% set busy = 'action(a)|action(b)|addAttribute(disabled)' %}", []];
        yield 'a delay only' => ['<b data-loading="delay(200)|addAttribute(disabled)">', ['delay(200)|addAttribute(disabled)']];
        yield 'a comment' => ['{#- addAttribute(disabled) removes the attribute -#}', []];
        yield 'the second of two' => ['<b data-loading="action(a)|addClass(x) addAttribute(inert)">', ['addAttribute(inert)']];
    }

    /**
     * @return list<string> the directives that disable (or make inert) without naming an action
     */
    private function unscoped(string $template): array
    {
        $markup = (string) preg_replace('/\{#.*?#\}/s', '', $template);
        preg_match_all('/[\w()|,-]*addAttribute\((?:disabled|inert)\)/', $markup, $matches);

        return array_values(array_filter($matches[0], static fn (string $directive): bool => !str_contains($directive, 'action(')));
    }
}
