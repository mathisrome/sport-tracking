<?php

declare(strict_types=1);

namespace App\Tests\Twig\Components;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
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
}
