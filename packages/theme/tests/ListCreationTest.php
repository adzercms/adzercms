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

    #[Group('ACMS-FLOW-0001')]
    #[Group('ACMS-UI-0277')]
    public function testToolsOfAListKeepItsOnlyCreationAndActOnThePickedRows(): void
    {
        $this->client->loginUser($this->record('+7 900 000-00-03'));
        $link = \sprintf('a[href="%s"]', ListController::CREATE);
        $page = $this->client->request('GET', '/fixture/list/tooled');

        self::assertSame([1, 1], [$page->filter('.table-tools > '.$link)->count(), $page->filter($link)->count()]);
        self::assertSame([['edit', 'button', null], ['remove', 'submit', 'remove']],
            $page->filter('form.table-tools button[disabled]')->each(static fn (Crawler $tool): array => [$tool->attr('data-tool'), $tool->attr('type'), $tool->attr('value')]),
            'the tools wait for a picked row, a tool of many rows is sent with their ids');
        self::assertSame(array_map(static fn (array $row): array => ['ids[]', (string) $row['id'], $page->filter('form.table-tools')->attr('id')], ListController::ROWS),
            $page->filter('tbody [data-pick]')->extract(['name', 'value', 'form']));
        self::assertCount(\count(ListController::ROWS), $page->filter('tbody button[hx-get][data-act="edit"]'), 'a dialog of a row carries the key of its tool');

        $page = $this->client->request('GET', '/fixture/list/tooled?none=1');
        self::assertSame([1, 1, 0], [$page->filter('.table-tools > '.$link)->count(), $page->filter($link)->count(), $page->filter('[data-tool]')->count()], 'an empty list has its creation in the tools only');
    }
}
