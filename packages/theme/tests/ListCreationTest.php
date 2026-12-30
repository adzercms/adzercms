<?php

declare(strict_types=1);

namespace AdzerCMS\Theme\Tests;

use AdzerCMS\Core\Tests\Accounts;
use AdzerCMS\Core\Tests\Browser;
use AdzerCMS\Core\Tests\SchemaTestCase;
use AdzerCMS\Core\Tests\Ui\Fixture\ListController;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\DomCrawler\Crawler;

final class ListCreationTest extends SchemaTestCase
{
    use Accounts;
    use Browser;

    /** @return iterable<string, array{string, string, string, list<string>, int}> */
    public static function sets(): iterable
    {
        foreach (['section' => ['headed', '.section-head'], 'page' => ['paged', '.card-head']] as $place => [$list, $title]) {
            yield $place.' records' => [$list, $title, '', [], 0];
            yield $place.' empty set' => [$list, $title, '?none=1', ['theme.empty'], 1];
            yield $place.' refused source' => [$list, $title, '?refused=1', [ListController::REFUSAL], 0];
        }
    }

    /** @param list<string> $texts */
    #[Group('ACMS-FLOW-0001')]
    #[Group('ACMS-UI-0263')]
    #[DataProvider('sets')]
    public function testCreationStaysInTheTitleAndUnderTheEmptySet(string $list, string $title, string $query, array $texts, int $repeated): void
    {
        $this->client->loginUser($this->record('+7 900 000-00-03'));
        $page = $this->client->request('GET', '/fixture/list/'.$list.$query);
        $link = \sprintf(' a[href="%s"]', ListController::CREATE);

        self::assertSame([1, $repeated, 1 + $repeated], [$page->filter($title.$link)->count(), $page->filter('.empty-state'.$link)->count(), $page->filter($link)->count()]);
        self::assertSame(array_map(self::phrase(...), $texts), $page->filter('.empty-state p')->each(static fn (Crawler $text): string => trim($text->text())));
    }
}
