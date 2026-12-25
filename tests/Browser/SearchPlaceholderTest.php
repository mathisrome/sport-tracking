<?php

declare(strict_types=1);

namespace App\Tests\Browser;

use App\DataFixtures\BrowserWalkFixtures;
use App\Tests\Support\Browser\BrowserTestCase;
use App\Tests\Support\Browser\Screen;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * The placeholder of a list's search field shows whole, in French and in English, whatever the window: the field has
 * a fixed width from 640 px, and its text is bigger under 768 px.
 */
final class SearchPlaceholderTest extends BrowserTestCase
{
    /** @param list<string> $lists */
    #[TestWith([BrowserWalkFixtures::ADMIN, 'fr', ['/admin/users', '/exercises']])]
    #[TestWith([BrowserWalkFixtures::ADMIN, 'en', ['/admin/users', '/exercises']])]
    #[TestWith([BrowserWalkFixtures::COACH, 'fr', ['/coaching/athletes', '/programs', '/exercises']])]
    #[TestWith([BrowserWalkFixtures::COACH, 'en', ['/coaching/athletes', '/programs', '/exercises']])]
    public function testTheSearchPlaceholdersFitTheirField(string $email, string $locale, array $lists): void
    {
        $this->logIn($email, $locale);
        $cut = [];
        foreach ($lists as $path) {
            foreach (['desktop' => Screen::desktop(), 'tablet' => Screen::tablet(), 'narrow window' => Screen::desktop(640, 800), 'phone' => Screen::phone()] as $name => $screen) {
                $this->page->useScreen($screen);
                $this->page->open($path);
                [$text, $needed, $room] = $this->page->find('main input[type="search"]')->evaluate(<<<'JS'
                    (input) => {
                        const style = getComputedStyle(input);
                        const ruler = document.createElement('span');
                        ruler.textContent = input.placeholder;
                        ruler.style.cssText = 'position: absolute; visibility: hidden; white-space: pre;';
                        ruler.style.font = style.font;
                        ruler.style.letterSpacing = style.letterSpacing;
                        document.body.append(ruler);
                        const { width } = ruler.getBoundingClientRect();
                        ruler.remove();

                        // Chromium's clientWidth already leaves out the clear button of a search field.
                        return [input.placeholder, Math.ceil(width), input.clientWidth - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight)];
                    }
                    JS);
                if ($room < $needed) {
                    $cut[] = "$path, $name: \"$text\" ($needed px for $room px)";
                }
            }
        }
        self::assertSame([], $cut);
    }
}
