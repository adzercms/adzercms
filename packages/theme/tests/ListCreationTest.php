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
        foreach (['section' => ['headed', '.section-head'], 'page' => ['paged', '.card-head'], 'page with tools' => ['tooled', '.card-head']] as $place => [$list, $title]) {
            yield $place.' records' => [$list, $title, '', [], 0];
            yield $place.' empty set' => [$list, $title, '?none=1', ['theme.empty'], 1];
            yield $place.' refused source' => [$list, $title, '?refused=1', [ListController::REFUSAL], 0];
        }
    }

    /** @param list<string> $texts */
    #[Group('ACMS-FLOW-0001')]
    #[Group('ACMS-UI-0263')]
    #[DataProvider('sets')]
    public function testCreationStaysInItsPlaceAndUnderTheEmptySet(string $list, string $title, string $query, array $texts, int $repeated): void
    {
        $this->client->loginUser($this->record('+7 900 000-00-03'));
        $page = $this->client->request('GET', '/fixture/list/'.$list.$query);
        $link = \sprintf(' a[href="%s"]', ListController::CREATE);

        self::assertSame([1, $repeated, 1 + $repeated], [$page->filter($title.$link)->count(), $page->filter('.empty-state'.$link)->count(), $page->filter($link)->count()]);
        self::assertSame(array_map(self::phrase(...), $texts), $page->filter('.empty-state p')->each(static fn (Crawler $text): string => trim($text->text())));
    }

    #[Group('ACMS-UI-0287')]
    public function testSeveralCreationsAreOneMenuOfTheTitle(): void
    {
        $this->client->loginUser($this->record('+7 900 000-00-03'));
        $page = $this->client->request('GET', '/fixture/list/kinds');
        $menu = $page->filter('.card-head nav.menu');

        self::assertSame(array_column(ListController::KINDS, 'href'), $menu->filter('a')->extract(['href']));
        self::assertSame([[$menu->attr('id'), '+ '.self::phrase(ListController::KIND).' ▾']], $page->filter('.card-head button')->extract(['popovertarget', '_text']));
        self::assertCount(\count(ListController::KINDS), $page->filter('.card-head a'), 'no creation stands beside its menu');
    }

    #[Group('ACMS-UI-0277')]
    #[Group('ACMS-UI-0279')]
    #[Group('ACMS-UI-0284')]
    #[Group('ACMS-UI-0285')]
    public function testToolsOfAListActOnThePickedRows(): void
    {
        $this->client->loginUser($this->record('+7 900 000-00-03'));
        $page = $this->client->request('GET', '/fixture/list/tooled');

        $search = $page->filter('.card-head input[type="search"]');
        $filters = $page->filter('#rows form.table-filters[hidden]');
        self::assertSame([$filters->attr('id'), '#'.$filters->attr('id'), '/fixture/list/tooled', '#rows'], array_map($search->attr(...), ['form', 'hx-include', 'hx-get', 'hx-target']));
        self::assertSame([['sort', 'name'], ['order', 'asc']], $filters->filter('input')->extract(['name', 'value']), 'the search out of the list takes the order from its form');
        self::assertCount(1, $page->filter('input[type="search"]'));

        $menu = $page->filter('form.table-tools nav.menu');
        self::assertSame(['open'], $menu->filter('[data-tool]')->extract(['data-tool']));
        self::assertCount(1, $page->filter(\sprintf('form.table-tools button[popovertarget="%s"][disabled]', $menu->attr('id'))), 'a group waits for its tools');
        self::assertSame([['edit', 'button', null], ['remove', 'submit', 'remove'], ['open', 'button', null]],
            $page->filter('form.table-tools button[data-tool][disabled]')->each(static fn (Crawler $tool): array => [$tool->attr('data-tool'), $tool->attr('type'), $tool->attr('value')]),
            'the tools wait for a picked row, a tool of many rows is sent with their ids');
        self::assertSame(array_map(static fn (array $row): array => ['ids[]', (string) $row['id'], $page->filter('form.table-tools')->attr('id')], ListController::ROWS),
            $page->filter('tbody [data-pick]')->extract(['name', 'value', 'form']));
        self::assertCount(\count(ListController::ROWS), $page->filter('tbody button[hx-get][data-act="edit"]'), 'a dialog of a row carries the key of its tool');

        $empty = $this->client->request('GET', '/fixture/list/tooled?none=1');
        $links = static fn (Crawler $list): array => $list->filter('.table-tools a')->extract(['href']);
        self::assertSame([['/fixture/list'], ['/fixture/list'], 0], [$links($page), $links($empty), $empty->filter('.table-tools button')->count()], 'an empty list keeps the links of its tools only');

        $linked = $this->client->request('GET', '/fixture/list/linked');
        self::assertSame([ListController::CREATE], $linked->filter('.table-tools button')->extract(['data-record']), 'a window of the whole list opens without a picked row');
        self::assertSame([['/fixture/list'], 0, 1], [$links($linked), $linked->filter('[data-tools], form.table-tools, .row-pick')->count(), $linked->filter('.card-head input[type="search"]')->count()],
            'the rows under the links alone are not picked');
    }
}
