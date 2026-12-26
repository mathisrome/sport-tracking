<?php

declare(strict_types=1);

namespace App\Tests\Twig\Components;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Twig\Environment;

/**
 * Smoke test: the shadcn kit components installed under templates/components/
 * render through TwigComponent with their Tailwind classes.
 */
final class ShadcnComponentsTest extends KernelTestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function components(): iterable
    {
        yield 'button' => ['<twig:Button variant="outline">Save</twig:Button>', 'Save'];
        yield 'badge' => ['<twig:Badge>New</twig:Badge>', 'New'];
        yield 'card' => [
            '<twig:Card><twig:Card:Header><twig:Card:Title>Run</twig:Card:Title></twig:Card:Header></twig:Card>',
            'Run',
        ];
        yield 'input' => ['<twig:Input name="distance" placeholder="km"/>', 'name="distance"'];
        yield 'alert' => [
            '<twig:Alert><twig:Alert:Title>Heads up</twig:Alert:Title></twig:Alert>',
            'Heads up',
        ];
        yield 'dialog' => [
            '<twig:Dialog id="d"><twig:Dialog:Trigger><twig:Button>Open</twig:Button></twig:Dialog:Trigger><twig:Dialog:Content><twig:Dialog:Title>Hi</twig:Dialog:Title></twig:Dialog:Content></twig:Dialog>',
            'data-controller="dialog"',
        ];
    }

    #[DataProvider('components')]
    public function testComponentRenders(string $template, string $expected): void
    {
        $twig = self::getContainer()->get(Environment::class);

        $html = $twig->createTemplate($template)->render();

        self::assertStringContainsString($expected, (string) $html);
        self::assertMatchesRegularExpression('/class="[^"]+"/', $html);
    }

    /**
     * @return iterable<string, array{string, string|null}>
     */
    public static function buttonTooltips(): iterable
    {
        yield 'an icon alone shows its name' => ['<twig:Button size="icon-sm" aria-label="{{ name }}"/>', 'Edit "L\'été"'];
        yield 'an icon in a field too' => ['<twig:InputGroup:Button size="icon-xs" aria-label="{{ name }}"/>', 'Edit "L\'été"'];
        yield 'its own title wins' => ['<twig:Button size="icon" aria-label="{{ name }}" title="Other"/>', 'Other'];
        yield 'a visible text needs none' => ['<twig:Button aria-label="{{ name }}">Edit</twig:Button>', null];
        yield 'an icon without a name' => ['<twig:Button size="icon"/>', null];
    }

    #[DataProvider('buttonTooltips')]
    public function testAnIconButtonShowsItsNameAsATooltip(string $template, ?string $expected): void
    {
        $twig = self::getContainer()->get(Environment::class);

        $html = $twig->createTemplate($template)->render(['name' => 'Edit "L\'été"']);

        self::assertSame($expected, new Crawler($html)->filter('button')->attr('title'));
    }

    public function testACalendarDayHasNoTooltip(): void
    {
        $twig = self::getContainer()->get(Environment::class);

        $days = new Crawler($twig->createTemplate('<twig:Calendar id="c"/>')->render())->filter('td button, [role=gridcell] button');

        self::assertGreaterThan(27, $days->count());
        self::assertSame([], array_filter($days->extract(['title'])));
    }
}
