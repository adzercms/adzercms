<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Tests\Ui;

use AdzerCMS\Core\Ui\PlaceNames;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

final class PlaceNamesTest extends TestCase
{
    #[Group('ACMS-UI-0237')]
    public function testTemplateKeepsTheRecordsAndShowsTheirNames(): void
    {
        $names = new PlaceNames([7 => 'Load', '7.unit' => 'Load, t', 9 => 'Подъём']);

        $kept = $names->kept('Crane {load, T} - { подъем } - {}');

        self::assertSame('Crane {7.unit} - {9} - {}', $kept, 'the case and the dots of ё are not told apart');
        self::assertSame('Crane {Weight, t} - {} - {}', (new PlaceNames([7 => 'Weight', '7.unit' => 'Weight, t']))->shown($kept), 'a renamed record follows, a dropped one leaves its place empty');
        self::assertSame([null, 'Height'], [$names->unknown('{Load} {}'), $names->unknown('{Load} {Height} {Depth}')]);
    }
}
