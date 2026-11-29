<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\UX\LiveComponent\Test\TestLiveComponent;

/**
 * Drives a list Live Component (ExerciseList, UserList…) and reads its rows in display order, for the
 * test classes that use InteractsWithLiveComponents and keep their client in $this->client, and the
 * ids of their own rows by name in $this->ids.
 *
 * @property KernelBrowser     $client
 * @property array<string,int> $ids
 */
trait ReadsListRows
{
    private function liveList(string $name): TestLiveComponent
    {
        $component = $this->createLiveComponent($name, client: $this->client);
        $this->client->catchExceptions(true);

        return $component;
    }

    /**
     * @return list<int>
     */
    private function idsOf(string ...$names): array
    {
        return array_map(fn (string $name): int => $this->ids[$name], array_values($names));
    }

    /**
     * Ids of the rows marked data-test="<$prefix><id>", top to bottom.
     *
     * @return list<int>
     */
    private static function rowIds(TestLiveComponent|Crawler $list, string $prefix): array
    {
        $crawler = $list instanceof Crawler ? $list : $list->render()->crawler();

        return $crawler->filter(\sprintf('[data-test^="%s"]', $prefix))
            ->each(static fn (Crawler $row): int => (int) substr((string) $row->attr('data-test'), \strlen($prefix)));
    }
}
